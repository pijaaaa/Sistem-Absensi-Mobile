<?php

namespace Tests\Feature\Web;

use App\Models\AuditLog;
use Carbon\Carbon;
use Database\Seeders\MenuSeeder;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class, MenuSeeder::class]);
        $this->actingAs($this->makeUser('superadmin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_renders_from_serialized_cache(): void
    {
        // Seperti cache database/redis produksi: nilai diserialisasi, objek tidak boleh.
        config(['cache.stores.array.serialize' => true]);
        \Illuminate\Support\Facades\Cache::forgetDriver('array');
        AuditLog::create(['action' => 'created', 'entity_type' => 'x', 'entity_id' => 1]);

        $this->get('/dashboard')->assertOk();
        $this->get('/dashboard')->assertOk()->assertSee('menambahkan data'); // dari cache
    }

    public function test_audit_log_time_shown_in_wib(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 05:22:00', 'UTC'));
        AuditLog::create(['action' => 'created', 'entity_type' => 'x', 'entity_id' => 1]);

        $this->get('/audit-logs')->assertOk()->assertSee('12:22')->assertDontSee('05:22');
    }

    public function test_employee_list_search_and_filters(): void
    {
        $it = \App\Models\Department::create(['name' => 'Teknologi']);
        $finance = \App\Models\Department::create(['name' => 'Keuangan']);
        $budi = $this->makeEmployeeUser('karyawan', $it, ['name' => 'Budi Santoso']);
        $this->makeEmployeeUser('karyawan', $finance, ['name' => 'Andi Wijaya']);
        $budi->employee->update(['nip' => 'KRW-TEK-009']);
        $nonaktif = $this->makeEmployeeUser('karyawan', $finance, ['name' => 'Citra Lama']);
        $nonaktif->employee->update(['is_active' => false]);

        $this->get('/employees?q=TEK-009')->assertOk()->assertSee('Budi Santoso')->assertDontSee('Andi Wijaya');
        $this->get('/employees?department_id='.$finance->id)->assertSee('Andi Wijaya')->assertDontSee('Budi Santoso');
        $this->get('/employees?status=nonaktif')->assertSee('Citra Lama')->assertDontSee('Andi Wijaya');
        $this->get('/employees?q=zzz')->assertSee('Tidak ada karyawan yang cocok dengan filter');
    }

    public function test_department_and_location_in_use_cannot_be_deleted(): void
    {
        // employees.department_id & work_location_id memakai cascadeOnDelete.
        $department = \App\Models\Department::create(['name' => 'Teknologi']);
        $karyawan = $this->makeEmployeeUser('karyawan', $department);
        $location = $karyawan->employee->workLocation;

        $this->delete("/departments/{$department->id}")->assertSessionHas('error');
        $this->delete("/locations/{$location->id}")->assertSessionHas('error');
        $this->assertModelExists($department);
        $this->assertModelExists($location);
        $this->assertModelExists($karyawan->employee);

        $empty = \App\Models\Department::create(['name' => 'Kosong']);
        $this->delete("/departments/{$empty->id}")->assertRedirect(route('departments.index'));
        $this->assertModelMissing($empty);
    }

    public function test_monitoring_shows_status_per_employee(): void
    {
        $it = \App\Models\Department::create(['name' => 'Teknologi']);
        $telat = $this->makeEmployeeUser('karyawan', $it, ['name' => 'Budi Telat']);
        $cuti = $this->makeEmployeeUser('karyawan', $it, ['name' => 'Citra Cuti']);
        $this->makeEmployeeUser('karyawan', $it, ['name' => 'Dodi Belum']);
        \App\Models\Attendance::create([
            'employee_id' => $telat->employee->id, 'date' => '2026-12-04',
            'check_in_at' => Carbon::create(2026, 12, 4, 8, 30, 0, 'Asia/Jakarta'), 'late_minutes' => 30, 'late_level' => 'red',
        ]);
        \App\Models\LeaveRequest::create([
            'employee_id' => $cuti->employee->id, 'type' => 'cuti', 'status' => 'approved',
            'start_date' => '2026-12-04', 'end_date' => '2026-12-04',
        ]);

        // Jumat 4 Des (hari kerja) vs Sabtu 5 Des (libur).
        $this->get('/attendance-monitoring?date=2026-12-04')->assertOk()
            ->assertSee('Telat 30 menit')->assertSee('08:30')->assertSee('Cuti')->assertSee('Belum absen');
        $this->get('/attendance-monitoring?date=2026-12-05')->assertOk()->assertSee('Libur')->assertDontSee('Telat 30 menit');
    }

    public function test_employee_quick_filter_without_face(): void
    {
        $it = \App\Models\Department::create(['name' => 'Teknologi']);
        $withFace = $this->makeEmployeeUser('karyawan', $it, ['name' => 'Sudah Daftar']);
        $this->makeEmployeeUser('karyawan', $it, ['name' => 'Belum Daftar']);
        \App\Models\FaceTemplate::create(['employee_id' => $withFace->employee->id, 'embedding' => array_fill(0, 128, 0.1), 'model_version' => 'x']);

        $this->get('/employees?status=aktif&face=belum')->assertOk()->assertSee('Belum Daftar')->assertDontSee('Sudah Daftar');
    }

    public function test_department_and_location_cards_render(): void
    {
        $it = \App\Models\Department::create(['name' => 'Teknologi']);
        $this->makeEmployeeUser('manager_department', $it, ['name' => 'Rudi Manager']);
        \App\Models\Department::create(['name' => 'Gudang']);
        \App\Models\WorkLocation::create(['name' => 'Kantor Pusat', 'mode' => 'point', 'lat' => -6.2, 'lng' => 106.8, 'radius_m' => 150]);

        $this->get('/departments')->assertOk()->assertSee('Rudi Manager')->assertSee('Belum ada manager');
        $this->get('/locations')->assertOk()->assertSee('Kantor Pusat')->assertSee('Radius 150 m');
    }

    public function test_holiday_list_grouped_with_next_holiday(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 9, 0, 0, 'Asia/Jakarta'));
        \App\Models\Holiday::create(['date' => '2026-12-25', 'name' => 'Hari Natal']);
        \App\Models\Holiday::create(['date' => '2026-08-17', 'name' => 'Hari Kemerdekaan']);

        $this->get('/holidays?year=2026')->assertOk()
            ->assertSeeInOrder(['Agustus', 'Hari Kemerdekaan', 'Desember', 'Hari Natal'])
            ->assertSee('20 hari lagi')
            ->assertSee('sudah lewat');
    }

    public function test_manager_leave_request_card_with_attachment_and_working_reject_form(): void
    {
        \Illuminate\Support\Facades\Storage::disk('local')->put('leave_attachments/surat.jpg', 'jpg-bytes');
        $manager = $this->makeEmployeeUser('manager_department', \App\Models\Department::create(['name' => 'Teknologi']), ['name' => 'Rudi Manager']);
        $leave = \App\Models\LeaveRequest::create([
            'employee_id' => $manager->employee->id, 'type' => 'sakit', 'status' => 'pending',
            'start_date' => '2026-12-07', 'end_date' => '2026-12-08', 'reason' => 'Demam',
            'attachment_path' => 'leave_attachments/surat.jpg',
        ]);

        $html = $this->get('/leave-requests')->assertOk()
            ->assertSee('Rudi Manager')->assertSee('2 hari kerja')->assertSee('Lihat lampiran')
            ->getContent();
        // Tombol Tolak di slot aksi modal harus terhubung ke form alasan lewat atribut form="".
        $this->assertStringContainsString('form="reject-leave-'.$leave->id.'"', $html);
        $this->assertStringContainsString('id="reject-leave-'.$leave->id.'"', $html);

        $this->get("/leave-requests/{$leave->id}/attachment")->assertOk();
    }

    public function test_review_shows_reasons_and_report_shows_totals(): void
    {
        $budi = $this->makeEmployeeUser('karyawan', \App\Models\Department::create(['name' => 'Teknologi']), ['name' => 'Budi Offline']);
        \App\Models\Attendance::create([
            'employee_id' => $budi->employee->id, 'date' => '2026-11-26',
            'check_in_at' => Carbon::create(2026, 11, 26, 14, 44, 0, 'Asia/Jakarta'),
            'is_offline' => true, 'review_flag' => true, 'time_trust' => 'suspect', 'face_score_server' => 0.64,
        ]);

        $this->get('/review')->assertOk()
            ->assertSee('Budi Offline')->assertSee('Absen offline')->assertSee('Waktu di HP tidak bisa dipastikan')
            ->assertSee('Perangkat tidak terdaftar')->assertSee('64%');
        $this->get('/reports?from=2026-11-01&to=2026-11-30')->assertOk()->assertSee('Hari hadir')->assertSee('Budi Offline');
    }

    public function test_sidebar_groups_and_pending_badge(): void
    {
        $manager = $this->makeEmployeeUser('manager_department', \App\Models\Department::create(['name' => 'Teknologi']));
        \App\Models\LeaveRequest::create([
            'employee_id' => $manager->employee->id, 'type' => 'cuti', 'status' => 'pending',
            'start_date' => '2026-12-21', 'end_date' => '2026-12-21',
        ]);

        $html = $this->get('/employees')->assertOk()
            ->assertSeeInOrder(['Kehadiran', 'Persetujuan', 'Data Master', 'Cuti &amp; Libur', 'Sistem'], false)
            ->getContent();
        // Menu Pengajuan di grup Persetujuan membawa badge jumlah yang menunggu.
        $this->assertMatchesRegularExpression('/Pengajuan<\/span>\s*<span[^>]*title="1 menunggu"/', $html);
    }

    public function test_sidebar_has_monitoring_and_no_duplicate_settings_pages(): void
    {
        $this->get('/dashboard')->assertOk()
            ->assertSee('Monitoring Absensi')
            ->assertDontSee('Jadwal Kerja')
            ->assertDontSee('Keterlambatan');
    }
}
