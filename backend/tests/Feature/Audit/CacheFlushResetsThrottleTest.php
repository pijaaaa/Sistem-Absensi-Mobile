<?php

namespace Tests\Feature\Audit;

use App\Support\Access\PermissionService;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * QA C-5: PermissionService::flushRole/flushAll (and MenuService::flushAll) call
 * Cache::flush(), wiping unrelated keys incl. rate-limiter counters, so any
 * permission/menu save resets the login brute-force throttle.
 */
class CacheFlushResetsThrottleTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_permission_change_does_not_reset_login_throttle(): void
    {
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $this->makeUser('hr', ['email' => 'victim@example.com']);
        $bad = ['email' => 'victim@example.com', 'password' => 'wrong'];

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', $bad);
        }
        $this->post('/login', $bad)->assertStatus(429); // throttled

        app(PermissionService::class)->grant('hr', 'dashboard.view'); // unrelated admin action

        $this->post('/login', $bad)->assertStatus(429); // should still be throttled
    }
}
