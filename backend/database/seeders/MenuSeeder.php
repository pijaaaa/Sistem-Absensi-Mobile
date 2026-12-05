<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\MenuGroup;
use App\Models\Module;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    // Jadwal kerja & aturan keterlambatan diatur di halaman Pengaturan (tanpa menu sendiri).
    // [modul, label, route, ikon, grup sidebar (null = berdiri sendiri)]
    private const WEB = [
        ['dashboard', 'Dashboard', 'dashboard', 'home', null],
        ['attendance_monitoring', 'Monitoring Absensi', 'attendance-monitoring.index', 'activity', 'Kehadiran'],
        ['attendance_reports', 'Laporan Absensi', 'reports.index', 'bar-chart', 'Kehadiran'],
        ['leave_requests', 'Pengajuan', 'leave-requests.index', 'file-text', 'Persetujuan'],
        ['attendance_corrections', 'Koreksi Absen', 'attendance-corrections.index', 'clock', 'Persetujuan'],
        ['attendance_approval', 'Approval Kehadiran', 'attendance-approval.index', 'check-circle', 'Persetujuan'],
        ['review', 'Perlu Review', 'review.index', 'flag', 'Persetujuan'],
        ['employees', 'Karyawan', 'employees.index', 'users', 'Data Master'],
        ['departments', 'Departemen', 'departments.index', 'building', 'Data Master'],
        ['locations', 'Lokasi Absen', 'locations.index', 'map-pin', 'Data Master'],
        ['devices', 'Perangkat', 'devices.index', 'smartphone', 'Data Master'],
        ['leave_quota', 'Jatah Cuti', 'leave-quota.index', 'calendar-days', 'Cuti & Libur'],
        ['holidays', 'Tanggal Merah', 'holidays.index', 'calendar', 'Cuti & Libur'],
        ['settings', 'Pengaturan', 'settings.index', 'cog', 'Sistem'],
        ['access', 'Manajemen Akses', 'access.index', 'shield', 'Sistem'],
        ['menus', 'Manajemen Menu', 'menus.index', 'menu', 'Sistem'],
        ['audit_logs', 'Audit Log', 'audit-logs.index', 'list', 'Sistem'],
    ];

    /** Grup sidebar web: label → ikon, urutan sesuai daftar. */
    private const WEB_GROUPS = [
        'Kehadiran' => 'activity',
        'Persetujuan' => 'check-circle',
        'Data Master' => 'users',
        'Cuti & Libur' => 'calendar-days',
        'Sistem' => 'settings',
    ];

    private const LOCKED = ['access', 'menus'];

    private const MOBILE = [
        ['home', 'Beranda', 'home', 'home'],
        ['attendance', 'Absensi', 'attendance', 'camera'],
        ['history', 'Riwayat', 'history', 'list'],
        ['leave_requests', 'Pengajuan', 'leave', 'file-text'],
        ['attendance_approval', 'Approval', 'approval', 'check-circle'],
        ['team_stats', 'Statistik Tim', 'team_stats', 'bar-chart'],
        ['notifications', 'Notifikasi', 'notifications', 'bell'],
        ['profile', 'Pengaturan', 'profile', 'settings'],
    ];

    public function run(): void
    {

        $groupIds = [];
        foreach (array_keys(self::WEB_GROUPS) as $i => $groupLabel) {
            $groupIds[$groupLabel] = MenuGroup::updateOrCreate(
                ['platform' => 'web', 'label' => $groupLabel],
                ['icon' => self::WEB_GROUPS[$groupLabel], 'sort_order' => $i + 1],
            )->id;
        }

        $orderInGroup = [];
        foreach (self::WEB as [$moduleKey, $label, $route, $icon, $groupLabel]) {
            // Menu tanpa grup memakai urutan tingkat atas (0 = sebelum grup pertama).
            $sort = $groupLabel === null ? 0 : ($orderInGroup[$groupLabel] = ($orderInGroup[$groupLabel] ?? -1) + 1);
            $this->upsert('web', $moduleKey, $label, $route, $icon, $sort, $groupLabel ? $groupIds[$groupLabel] : null);
        }

        $order = 0;

        foreach (self::MOBILE as [$moduleKey, $label, $feature, $icon]) {
            $this->upsert('mobile', $moduleKey, $label, $feature, $icon, $order++);
        }
    }

    private function upsert(string $platform, string $moduleKey, string $label, string $key, string $icon, int $order, ?int $groupId = null): void
    {
        $module = Module::where('key', $moduleKey)->firstOrFail();

        Menu::updateOrCreate(
            ['platform' => $platform, 'module_id' => $module->id],
            [
                'label' => $label,
                'icon' => $icon,
                'sort_order' => $order,
                'route_or_feature_key' => $key,
                'is_active' => true,
                'is_locked' => $platform === 'web' && in_array($moduleKey, self::LOCKED, true),
                'group_id' => $groupId,
            ]
        );
    }
}
