<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $fillable = ['actor_id', 'action', 'entity_type', 'entity_id', 'old_json', 'new_json'];

    protected function casts(): array
    {
        return [
            'old_json' => 'array',
            'new_json' => 'array',
        ];
    }

    /** Kalimat aktivitas untuk manusia, mis. "menyetujui pengajuan cuti" atau "mengubah data karyawan". */
    public function summary(): string
    {
        $entity = [
            'Employee' => 'karyawan', 'Department' => 'departemen', 'WorkLocation' => 'lokasi absen',
            'Holiday' => 'tanggal merah', 'LeaveRequest' => 'pengajuan', 'Attendance' => 'absensi',
            'Device' => 'perangkat', 'User' => 'akun', 'AttendanceCorrection' => 'koreksi absen',
        ][class_basename((string) $this->entity_type)] ?? 'data';

        return match ($this->action) {
            'created' => "menambahkan {$entity}",
            'updated' => "mengubah {$entity}",
            'deleted' => "menghapus {$entity}",
            'leave.approved' => 'menyetujui pengajuan',
            'leave.rejected' => 'menolak pengajuan',
            'leave.cancelled' => 'membatalkan pengajuan',
            'attendance.approved' => 'menyetujui absen perangkat cadangan',
            'attendance.rejected' => 'menolak absen perangkat cadangan',
            'attendance_correction.approved' => 'menyetujui koreksi absen',
            'attendance_correction.rejected' => 'menolak koreksi absen',
            'review.marked' => 'meninjau absensi',
            'device.reset' => 'mereset perangkat',
            'face.enrolled' => 'mendaftarkan wajah',
            'face.reenrolled' => 'mengganti data wajah',
            'face.deleted' => 'menghapus data wajah',
            'leave_quota.updated' => 'mengubah jatah cuti',
            'settings.updated' => 'mengubah pengaturan',
            'schedule.updated' => 'mengubah jadwal kerja',
            'lateness.updated' => 'mengubah aturan keterlambatan',
            'access.updated' => 'mengubah hak akses',
            'menus.updated' => 'mengubah menu',
            default => str_replace(['_', '.'], ' ', (string) $this->action),
        };
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
