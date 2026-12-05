<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Device;
use App\Models\Employee;
use App\Models\LatenessRule;
use App\Models\LeaveRequest;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class OfflineSyncService
{
    public function __construct(
        private GeofenceService $geofence,
        private ScheduleService $schedule,
        private LatenessService $lateness,
        private DinasService $dinas,
        private Face\FaceServiceClient $face,
        private EarlyLeaveService $earlyLeave,
    ) {}

    public function serverTime(int $userId): array
    {
        $schedule = WorkSchedule::current();
        $tz = $schedule?->timezone ?? config('app.timezone');
        $now = Carbon::now($tz);

        // Catat anchor yang benar-benar dikeluarkan server; sync hanya percaya anchor ini.
        Cache::put($this->anchorKey($userId, $now->timestamp), true, now()->addDays(30));

        return [
            'server_time' => $now->toIso8601String(),
            'timezone' => $tz,
        ];
    }

    /**
     * Proses batch absen offline. Setiap item independen & idempotent via client_uuid.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sync(Employee $employee, array $payload): array
    {
        $schedule = WorkSchedule::current();
        $tz = $schedule?->timezone ?? config('app.timezone');
        $anchor = $payload['anchor'];
        $anchorServer = Carbon::parse($anchor['server_time']);
        // Anchor yang tidak dikeluarkan /time (jam HP, hasil edit) tidak bisa dipercaya.
        $anchorTrusted = Cache::has($this->anchorKey($employee->user_id, $anchorServer->timestamp));
        if ($anchorServer->year < 2024) {
            $anchorServer = Carbon::now($tz);
        }
        $timeSuspect = ! $anchorTrusted
            || (int) $payload['boot_count'] !== (int) $anchor['boot_count'];

        $results = [];

        foreach ($payload['items'] as $item) {
            $results[] = $this->syncItem($employee, $item, $anchor, $anchorServer, $timeSuspect, $schedule, $tz);
        }

        return $results;
    }

    private function syncItem(
        Employee $employee,
        array $item,
        array $anchor,
        Carbon $anchorServer,
        bool $timeSuspect,
        ?WorkSchedule $schedule,
        string $tz,
    ): array {
        $uuid = $item['client_uuid'];

        $duplicate = Attendance::where('client_uuid', $uuid)->first();
        if ($duplicate) {
            return $this->result($duplicate, 'duplicate');
        }

        $recomputed = $anchorServer->copy()->addMilliseconds(
            (int) $item['elapsed_realtime'] - (int) $anchor['elapsed_realtime']
        )->setTimezone($tz);

        // elapsed_realtime dari klien: absen tidak mungkin terjadi setelah saat sinkron
        // (toleransi 2 menit), jadi item seperti itu ditolak dan tidak disimpan.
        if ($recomputed->greaterThan(Carbon::now($tz)->addMinutes(2))) {
            return [
                'client_uuid' => $uuid,
                'status' => 'rejected',
                'message' => 'Waktu absen tidak valid (setelah waktu sinkron).',
                'attendance_id' => null,
                'review_flag' => null,
                'time_trust' => 'suspect',
            ];
        }

        // Absen sebelum anchor diterbitkan tidak bisa dibuktikan waktunya → perlu review.
        $timeSuspect = $timeSuspect || $recomputed->lessThan($anchorServer->copy()->subMinute());

        $date = $recomputed->toDateString();

        $existing = Attendance::where('employee_id', $employee->id)
            ->whereDate('date', $date)
            ->first();

        $isUpdate = $existing
            && $item['type'] === 'out'
            && $existing->check_in_at !== null
            && $existing->check_out_at === null;

        // Alfa otomatis (job 00:05) boleh ditimpa absen offline yang telat tersinkron.
        $replacesAbsent = $existing && $existing->is_absent;

        if ($existing && ! $isUpdate && ! $replacesAbsent) {
            return $this->result($existing, 'skipped_existing');
        }

        $device = Device::where('employee_id', $employee->id)
            ->where('device_uid', $item['device_uid'])
            ->where('status', 'active')
            ->first();

        $isBackup = $device && $device->type === 'backup';

        $isDinas = $this->isDinas($employee, $recomputed);

        $insideArea = $isDinas || $this->insideArea($employee, (float) $item['lat'], (float) $item['lng']);

        // Hari libur: jalur online menolak, offline tidak bisa menolak → wajib review.
        $offDay = $item['type'] === 'in' && ! $this->schedule->isWorkday($recomputed);

        $reviewFlag = $timeSuspect || ! $insideArea || $device === null || $replacesAbsent || $offDay;

        if ($isUpdate && $existing->review_flag) {
            $reviewFlag = true;
        }

        $late = null;

        if ($item['type'] === 'in' && $schedule) {
            $start = Carbon::parse($date.' '.$schedule->start_time, $tz);
            $late = $this->lateness->evaluate($recomputed, $start, LatenessRule::orderBy('from_minute')->get());
        }

        [$scoreServer, $match] = $this->verifyFace($employee, $item['photo'] ?? null);

        if (! $match) {
            $reviewFlag = true;
        }

        $attributes = [
            'date' => $date,
            'is_offline' => true,
            'time_trust' => $timeSuspect ? 'suspect' : 'ok',
            'client_uuid' => $uuid,
            'device_id' => $device?->id,
            'is_backup_device' => (bool) $isBackup,
            'approval_status' => $isBackup ? 'pending' : 'none',
            'is_dinas' => $isDinas,
            'face_score_local' => $item['face_score_local'] ?? null,
            'face_score_server' => $scoreServer,
            'review_flag' => $reviewFlag,
        ];

        if ($item['type'] === 'in') {
            $attributes += [
                'check_in_at' => $recomputed,
                'in_lat' => $item['lat'],
                'in_lng' => $item['lng'],
                'location_id' => $employee->work_location_id,
                'late_minutes' => $late?->minutes ?? 0,
                'late_level' => $late?->level() ?? 'green',
            ];
        } else {
            $attributes += [
                'check_out_at' => $recomputed,
                'out_lat' => $item['lat'],
                'out_lng' => $item['lng'],
                'early_leave_minutes' => $schedule
                    ? $this->earlyLeave->minutes($recomputed, Carbon::parse($date.' '.$schedule->end_time, $tz))
                    : 0,
            ];
        }

        if ($isUpdate) {
            // Absen pulang hanya mengisi kolom pulang: perangkat, status approval,
            // dinas & skor wajah tetap milik absen masuk.
            unset(
                $attributes['device_id'],
                $attributes['is_backup_device'],
                $attributes['approval_status'],
                $attributes['is_dinas'],
                $attributes['face_score_local'],
                $attributes['face_score_server'],
                $attributes['date'],
                $attributes['client_uuid'],
                $attributes['check_in_at'],
                $attributes['in_lat'],
                $attributes['in_lng'],
                $attributes['location_id'],
                $attributes['late_minutes'],
                $attributes['late_level'],
            );
            $attributes['time_trust'] = $timeSuspect ? 'suspect' : $existing->time_trust;
            $attributes['review_flag'] = $reviewFlag;

            $existing->fill($attributes)->save();
            $attendance = $existing->refresh();
            $status = 'updated';
        } elseif ($replacesAbsent) {
            $existing->fill($attributes + ['is_absent' => false])->save();
            $attendance = $existing->refresh();
            $status = 'updated';
        } else {
            $attendance = $employee->attendances()->create($attributes);
            $status = 'created';
        }

        if (! empty($item['photo'])) {
            $this->storeCapture($attendance, $item['type'], $item['photo']);
        }

        return $this->result($attendance, $status, $reviewFlag);
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Attendance $attendance, string $status, ?bool $reviewFlag = null): array
    {
        return [
            'client_uuid' => $attendance->client_uuid,
            'status' => $status,
            'attendance_id' => $attendance->id,
            'date' => $attendance->date?->toDateString(),
            'check_in' => $attendance->check_in_at?->format('H:i'),
            'check_out' => $attendance->check_out_at?->format('H:i'),
            'review_flag' => $reviewFlag ?? $attendance->review_flag,
            'time_trust' => $attendance->time_trust,
        ];
    }

    private function anchorKey(?int $userId, int $timestamp): string
    {
        return "time_anchor:{$userId}:{$timestamp}";
    }

    private function isDinas(Employee $employee, Carbon $moment): bool
    {
        $ranges = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', 'dinas')
            ->where('status', 'approved')
            ->get(['start_date', 'end_date'])
            ->map(fn ($r) => ['start' => $r->start_date, 'end' => $r->end_date]);

        return $this->dinas->coversDate($moment, $ranges);
    }

    private function insideArea(Employee $employee, float $lat, float $lng): bool
    {
        $location = $employee->workLocation;

        if (! $location || $location->mode === 'off') {
            return true;
        }

        return $this->geofence->check($location, $lat, $lng);
    }

    /**
     * @return array{0: float|null, 1: bool}
     */
    private function verifyFace(Employee $employee, ?string $photo): array
    {
        $templates = $employee->faceTemplates()->get();

        if ($templates->isEmpty() || ! $photo) {
            return [null, false];
        }

        $bytes = $this->decodePhoto($photo);
        $best = null;

        try {
            foreach ($templates as $template) {
                $result = $this->face->verify($bytes, $template->embedding, 'offline.jpg');

                if ($best === null || $result['score'] > $best['score']) {
                    $best = $result;
                }
            }
        } catch (\App\Exceptions\FaceException) {
            // no_face / service mati: jangan gagalkan seluruh batch; item masuk review.
            return [null, false];
        }

        return [$best['score'], $best['match']];
    }

    private function decodePhoto(string $photo): string
    {
        if (str_contains($photo, 'base64,')) {
            $photo = explode('base64,', $photo, 2)[1];
        }

        return base64_decode($photo, true) ?: '';
    }

    private function storeCapture(Attendance $attendance, string $type, string $photo): void
    {
        $bytes = $this->decodePhoto($photo);

        if ($bytes === '') {
            return;
        }

        $path = 'face_captures/'.$attendance->id.'-'.$type.'.jpg';
        Storage::disk('local')->put($path, $bytes);

        $attendance->faceCaptures()->create([
            'type' => $type,
            'path' => $path,
            'expires_at' => now()->addDays(30),
        ]);
    }
}
