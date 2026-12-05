<?php

namespace Tests\Feature\Audit;

use App\Models\LatenessRule;
use App\Models\Setting;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * QA C-2: settings form sends nothing for an unchecked checkbox (no hidden "0"),
 * and SettingController only writes keys present in the request => toggles can
 * never be switched off once on.
 */
class SettingsToggleOffTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_unchecking_reminder_and_summary_toggles_disables_them(): void
    {
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $this->actingAs($this->makeUser('superadmin'));
        Setting::put('notif_reminder_enabled', 1);
        Setting::put('notif_summary_enabled', 1);
        $rule = LatenessRule::create(['label' => 'Toleransi', 'from_minute' => 1, 'to_minute' => 5, 'color' => 'green', 'is_counted_late' => false]);

        // Exactly what the browser posts with both checkboxes unticked.
        $this->post('/settings', [
            'max_backdated_days' => 3,
            'work_days' => ['1', '2', '3', '4', '5'],
            'start_time' => '08:00',
            'end_time' => '17:00',
            'timezone' => 'Asia/Jakarta',
            'rules' => [$rule->id => ['label' => 'Toleransi', 'from_minute' => 1, 'to_minute' => 5, 'color' => 'green']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertFalse((bool) Setting::get('notif_reminder_enabled', 1), 'reminder toggle still on');
        $this->assertFalse((bool) Setting::get('notif_summary_enabled', 1), 'summary toggle still on');
    }
}
