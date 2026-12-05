<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\FaceCapture;
use App\Services\GeofenceService;
use App\Services\ScheduleService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReviewController extends Controller
{
    public function index(Request $request, GeofenceService $geofence, ScheduleService $schedule): View
    {
        $status = $request->input('status', 'pending');
        $flagged = fn () => Attendance::where(fn ($q) => $q->where('review_flag', true)->orWhere('time_trust', 'suspect'));

        $attendances = $flagged()->with(['employee.department', 'employee.workLocation', 'faceCaptures', 'device'])
            ->when($status === 'pending', fn ($q) => $q->whereNull('review_status'))
            ->when(in_array($status, ['valid', 'invalid'], true), fn ($q) => $q->where('review_status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        // Alasan tidak disimpan saat absen ditandai; disusun ulang dari datanya untuk peninjau.
        $reasons = $attendances->getCollection()->mapWithKeys(function (Attendance $a) use ($geofence, $schedule) {
            $location = $a->employee?->workLocation;
            $list = [];
            if ($a->time_trust === 'suspect') {
                $list[] = 'Waktu di HP tidak bisa dipastikan';
            }
            if ($a->is_offline) {
                $list[] = 'Absen offline';
            }
            if (! $a->device_id) {
                $list[] = 'Perangkat tidak terdaftar';
            }
            if (! $a->is_dinas && $location && $location->mode !== 'off' && $a->in_lat !== null
                && ! $geofence->check($location, (float) $a->in_lat, (float) $a->in_lng)) {
                $list[] = 'Di luar area '.$location->name;
            }
            if (! $schedule->isWorkday($a->date)) {
                $list[] = 'Hari libur';
            }
            if ($a->face_score_server === null) {
                $list[] = 'Wajah tidak terverifikasi server';
            }

            return [$a->id => $list];
        });

        $counts = [
            'pending' => $flagged()->whereNull('review_status')->count(),
            'valid' => $flagged()->where('review_status', 'valid')->count(),
            'invalid' => $flagged()->where('review_status', 'invalid')->count(),
        ];

        return view('review.index', compact('attendances', 'status', 'reasons', 'counts'));
    }

    public function photo(FaceCapture $faceCapture): StreamedResponse
    {
        abort_unless($faceCapture->expires_at->isFuture(), 404, 'Foto sudah kedaluwarsa.');
        abort_unless(Storage::disk('local')->exists($faceCapture->path), 404);

        return Storage::disk('local')->response($faceCapture->path);
    }

    public function mark(Request $request, Attendance $attendance): RedirectResponse
    {
        $data = $request->validate([
            'review_status' => ['required', 'in:valid,invalid'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        $old = ['review_status' => $attendance->review_status];

        $attendance->update([
            'review_status' => $data['review_status'],
            'review_note' => $data['review_note'] ?? null,
        ]);

        AuditLogger::record('review.marked', $attendance, $old, ['review_status' => $data['review_status']]);

        \App\Support\PendingCounts::flush();

        return back()->with('status', 'Status review disimpan.');
    }
}
