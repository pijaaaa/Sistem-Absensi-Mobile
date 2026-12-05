<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\RolePermission;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Hak akses bawaan. Superadmin selalu semua izin (implisit, tidak disimpan).
     */
    private const DEFAULTS = [
        'karyawan' => [
            'home', 'attendance', 'history', 'profile', 'notifications',
        ],
        'manager_department' => [
            'home', 'attendance', 'history', 'profile', 'notifications', 'team_stats',
        ],
        // HR: operasional harian di web + absen sendiri di aplikasi (HR juga karyawan).
        'hr' => [
            'dashboard', 'attendance_monitoring', 'attendance_reports', 'leave_requests', 'attendance_corrections',
            'attendance_approval', 'review', 'employees', 'departments', 'locations', 'holidays', 'leave_quota',
            'devices', 'audit_logs', 'home', 'attendance', 'history', 'profile', 'notifications',
        ],
    ];

    private const EXTRA = [
        'karyawan' => [
            'leave_requests.view', 'leave_requests.create', 'attendance.create',
            'attendance_corrections.view', 'attendance_corrections.create',
        ],
        'manager_department' => [
            'leave_requests.view', 'leave_requests.create', 'leave_requests.approve',
            'attendance.create',
            'attendance_approval.view', 'attendance_approval.approve',
            'attendance_corrections.view', 'attendance_corrections.create', 'attendance_corrections.approve',
        ],
        // Tanpa hapus karyawan/departemen; pengaturan, akses & menu tetap khusus superadmin.
        'hr' => [
            'attendance_reports.export',
            'leave_requests.approve', 'leave_requests.create',
            'attendance_corrections.approve', 'attendance_corrections.create',
            'attendance_approval.approve',
            'review.update',
            'employees.create', 'employees.update',
            'departments.create', 'departments.update',
            'holidays.create', 'holidays.update', 'holidays.delete',
            'leave_quota.update',
            'devices.update',
            'attendance.create',
        ],
    ];

    /** Daftar izin bawaan satu role (dipakai juga oleh migrasi penyesuaian izin HR). */
    public static function keysFor(string $role): array
    {
        return array_values(array_unique(array_merge(
            array_map(fn ($module) => $module.'.view', self::DEFAULTS[$role] ?? []),
            self::EXTRA[$role] ?? [],
        )));
    }

    public function run(): void
    {
        foreach (self::DEFAULTS as $role => $moduleKeys) {
            $keys = [];

            foreach ($moduleKeys as $moduleKey) {
                $keys[] = $moduleKey.'.view';
            }

            $keys = array_merge($keys, self::EXTRA[$role] ?? []);

            foreach ($keys as $key) {
                $permission = Permission::where('key', $key)->first();

                if ($permission) {
                    RolePermission::firstOrCreate([
                        'role' => $role,
                        'permission_id' => $permission->id,
                    ]);
                }
            }
        }
    }
}
