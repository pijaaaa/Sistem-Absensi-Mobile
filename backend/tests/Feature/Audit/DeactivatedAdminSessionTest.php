<?php

namespace Tests\Feature\Audit;

use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * QA C-3: is_active is only checked at web login. An HR admin deactivated while
 * logged in (session or remember-me cookie) keeps full web-admin access.
 */
class DeactivatedAdminSessionTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_deactivated_hr_existing_web_session_is_cut_off(): void
    {
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $hr = $this->makeEmployeeUser('hr');

        $this->actingAs($hr)->get('/employees')->assertOk(); // logged in, has access

        $hr->update(['is_active' => false]); // admin deactivates the account

        $status = $this->actingAs($hr->fresh())->get('/employees')->status();
        $this->assertNotSame(200, $status, 'deactivated HR still served the admin page');
    }
}
