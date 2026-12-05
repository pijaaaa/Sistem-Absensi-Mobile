<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Services\LeaveRequestService;
use App\Services\NotificationService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveRequestController extends Controller
{
    public function __construct(
        private LeaveRequestService $service,
        private NotificationService $notifier,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:cuti,sakit,izin,dinas'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'end_date.after_or_equal' => 'Tanggal selesai harus setelah tanggal mulai.',
        ]);

        $employee = $request->user()->employee;

        if (! $employee) {
            return $this->error('Profil karyawan tidak ditemukan.');
        }

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('leave_attachments', 'local');
        }

        $leave = $this->service->create($employee, $data);

        $this->notifier->sendMany(
            $this->notifier->approversFor($employee),
            'Pengajuan '.$leave->type,
            sprintf('%s mengajukan %s (%s s/d %s).', $employee->name, $leave->type, $leave->start_date->toDateString(), $leave->end_date->toDateString()),
            ['type' => 'leave_request_new', 'id' => $leave->id],
            'leave_request_new_' . $leave->id,
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan terkirim.',
            'data' => $this->payload($leave),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,approved,rejected'],
            'type' => ['nullable', 'in:cuti,sakit,izin,dinas'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $request->user()->employee?->leaveRequests()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->with('approver')
            ->latest('id');

        // Tanpa ?page tetap kembalikan semua (dipakai ringkasan beranda).
        if (! $query || ! $request->has('page')) {
            $requests = $query?->get() ?? collect();
            $hasMore = false;
        } else {
            $paginator = $query->paginate($request->integer('per_page', 20));
            $requests = collect($paginator->items());
            $hasMore = $paginator->hasMorePages();
        }

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $requests->map(fn (LeaveRequest $r) => $this->payload($r)),
            'meta' => ['has_more' => $hasMore],
        ]);
    }

    public function balance(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            return $this->error('Profil karyawan tidak ditemukan.');
        }

        $balance = $this->service->balanceFor($employee, $this->service->currentYear());

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => [
                'year' => $balance->year,
                'quota' => $balance->quota,
                'used' => $balance->used,
                'remaining' => max(0, $balance->quota - $balance->used),
            ],
        ]);
    }

    public function inbox(Request $request): JsonResponse
    {
        $user = $request->user();
        $departmentId = $user->employee?->department_id;

        $requests = LeaveRequest::with('employee')
            ->where('status', 'pending')
            ->when(! $user->isSuperadmin(), fn ($q) => $q
                ->whereHas('employee', fn ($e) => $e
                    ->where('department_id', $departmentId)
                    ->whereHas('user', fn ($u) => $u->where('role', 'karyawan'))))
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $requests->map(fn (LeaveRequest $r) => $this->payload($r) + ['employee' => $r->employee?->name]),
        ]);
    }

    public function approve(Request $request, LeaveRequest $leave): JsonResponse
    {
        $this->authorizeApproval($request, $leave);
        $this->ensurePending($leave);

        $this->service->approve($leave, $request->user()->id);
        AuditLogger::record('leave.approved', $leave, null, ['status' => 'approved']);
        $this->notifyRequester($leave);

        return response()->json(['success' => true, 'message' => 'Pengajuan disetujui.', 'data' => $this->payload($leave->fresh())]);
    }

    public function reject(Request $request, LeaveRequest $leave): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $this->authorizeApproval($request, $leave);
        $this->ensurePending($leave);

        $this->service->reject($leave, $request->user()->id, $data['reason']);
        AuditLogger::record('leave.rejected', $leave, null, ['status' => 'rejected']);
        $this->notifyRequester($leave);

        return response()->json(['success' => true, 'message' => 'Pengajuan ditolak.', 'data' => $this->payload($leave->fresh())]);
    }

    public function destroy(Request $request, LeaveRequest $leave): JsonResponse
    {
        // Authorization: user hanya bisa cancel pengajuan sendiri
        if ($leave->employee_id !== $request->user()->employee?->id) {
            return $this->error('Anda tidak berhak membatalkan pengajuan ini.');
        }

        // Validation: hanya pending yang bisa di-cancel
        if ($leave->status !== 'pending') {
            $message = match ($leave->status) {
                'approved' => 'Pengajuan tidak dapat dibatalkan karena sudah disetujui oleh manager.',
                'rejected' => 'Pengajuan tidak dapat dibatalkan karena sudah ditolak.',
                default => 'Hanya pengajuan yang berstatus pending yang dapat dibatalkan.',
            };
            
            return $this->error($message);
        }

        // Audit log sebelum delete
        AuditLogger::record('leave.cancelled', $leave, null, [
            'type' => $leave->type,
            'start_date' => $leave->start_date->toDateString(),
            'end_date' => $leave->end_date->toDateString(),
            'reason' => $leave->reason,
        ]);

        // Hard delete
        $leave->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil dibatalkan.',
        ]);
    }

    private function notifyRequester(LeaveRequest $leave): void
    {
        if ($user = $leave->employee?->user) {
            $this->notifier->send(
                $user,
                'Pengajuan '.$leave->status,
                sprintf('Pengajuan %s Anda %s.', $leave->type, $leave->status === 'approved' ? 'disetujui' : 'ditolak'),
                ['type' => 'leave_decision', 'id' => $leave->id],
            );
        }
    }

    private function authorizeApproval(Request $request, LeaveRequest $leave): void
    {
        if ($request->user()->isSuperadmin()) {
            return;
        }

        $departmentId = $request->user()->employee?->department_id;
        $requester = $leave->employee;

        $sameDepartment = $departmentId && $requester?->department_id === $departmentId && $requester?->user?->role->value === 'karyawan';

        if (! $sameDepartment) {
            abort(403, 'Hanya manager department yang sama yang boleh memutuskan pengajuan karyawan.');
        }
    }

    private function ensurePending(LeaveRequest $leave): void
    {
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Pengajuan sudah diputuskan.']);
        }
    }

    private function payload(LeaveRequest $leave): array
    {
        return [
            'id' => $leave->id,
            'type' => $leave->type,
            'start_date' => $leave->start_date->toDateString(),
            'end_date' => $leave->end_date->toDateString(),
            'reason' => $leave->reason,
            'status' => $leave->status,
            'rejection_reason' => $leave->rejection_reason,
            'approver_name' => $leave->approver?->name,
            // Pengajuan hanya diubah saat diputuskan, jadi updated_at = waktu keputusan.
            'decided_at' => $leave->status === 'pending' ? null : $leave->updated_at?->toIso8601String(),
            'created_at' => $leave->created_at?->toIso8601String(),
            // Relatif terhadap base URL API; butuh token (lihat attachment()).
            'attachment_url' => $leave->attachment_path ? "/leave-requests/{$leave->id}/attachment" : null,
            'attachment_type' => $leave->attachment_path
                ? (str_ends_with(strtolower($leave->attachment_path), '.pdf') ? 'pdf' : 'image')
                : null,
        ];
    }

    /** Lampiran hanya untuk pemilik pengajuan atau atasan yang berwenang memutuskan. */
    public function attachment(Request $request, LeaveRequest $leave): StreamedResponse
    {
        if ($leave->employee_id !== $request->user()->employee?->id) {
            $this->authorizeApproval($request, $leave);
        }
        abort_unless($leave->attachment_path && Storage::disk('local')->exists($leave->attachment_path), 404);

        return Storage::disk('local')->response($leave->attachment_path, null, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function error(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'errors' => (object) []], 422);
    }
}
