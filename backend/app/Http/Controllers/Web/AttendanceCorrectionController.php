<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AttendanceCorrection;
use App\Services\AttendanceCorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Koreksi absen milik manager diputuskan HR/superadmin (karyawan oleh manager di app). */
class AttendanceCorrectionController extends Controller
{
    public function __construct(private AttendanceCorrectionService $corrections) {}

    public function index(Request $request): View
    {
        $status = $request->input('status', 'pending');

        $managerCorrections = fn () => AttendanceCorrection::whereHas('employee.user', fn ($u) => $u->where('role', 'manager_department'));

        $corrections = $managerCorrections()->with('employee.department', 'approver')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()
            ->get();
        $counts = $managerCorrections()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('attendance-corrections.index', compact('corrections', 'status', 'counts'));
    }

    public function approve(AttendanceCorrection $correction): RedirectResponse
    {
        $this->ensureManagerCorrection($correction);
        $this->corrections->approve($correction, auth()->id());

        \App\Support\PendingCounts::flush();

        return back()->with('status', 'Koreksi absen disetujui.');
    }

    public function reject(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:500']], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
        ]);
        $this->ensureManagerCorrection($correction);
        $this->corrections->reject($correction, auth()->id(), $data['rejection_reason']);

        \App\Support\PendingCounts::flush();

        return back()->with('status', 'Koreksi absen ditolak.');
    }

    private function ensureManagerCorrection(AttendanceCorrection $correction): void
    {
        if ($correction->employee?->user?->role->value !== 'manager_department') {
            abort(403, 'Halaman ini untuk koreksi absen manager.');
        }
    }
}
