<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\Role;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RbacEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolePermissionSeeder::class,
            OrganizationSeeder::class,
            SystemSettingSeeder::class,
        ]);
    }

    public function test_unauthenticated_requests_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
        $this->getJson('/api/v1/audit-logs')->assertUnauthorized();
        $this->getJson('/api/v1/dashboard/summary')->assertUnauthorized();
    }

    public function test_user_management_is_restricted_to_admin_write_and_admin_or_gm_read(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN)->create();
        $gm = User::factory()->withRole(Role::GENERAL_MANAGER)->create();
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        $deptMgr = User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create();
        $employee = User::factory()->withRole(Role::EMPLOYEE)->create();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/users')->assertOk();

        Sanctum::actingAs($gm);
        $this->getJson('/api/v1/users')->assertOk();
        $this->postJson('/api/v1/users', [])->assertForbidden();

        foreach ([$hr, $accountant, $deptMgr, $employee] as $restrictedUser) {
            Sanctum::actingAs($restrictedUser);
            $this->getJson('/api/v1/users')->assertForbidden();
            $this->postJson('/api/v1/users', [])->assertForbidden();
        }
    }

    public function test_audit_logs_are_accessible_only_to_admin_and_general_manager(): void
    {
        foreach ([Role::ADMIN, Role::GENERAL_MANAGER] as $allowedRole) {
            Sanctum::actingAs(User::factory()->withRole($allowedRole)->create());
            $this->getJson('/api/v1/audit-logs')->assertOk();
        }

        foreach ([Role::HR_MANAGER, Role::ACCOUNTANT, Role::DEPARTMENT_MANAGER, Role::EMPLOYEE] as $deniedRole) {
            Sanctum::actingAs(User::factory()->withRole($deniedRole)->create());
            $this->getJson('/api/v1/audit-logs')->assertForbidden();
        }
    }

    public function test_department_creation_is_allowed_for_admin_and_hr_only(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);
        $this->postJson('/api/v1/departments', [
            'code' => 'AIRFR',
            'name' => 'Air Freight',
        ])->assertCreated();

        foreach ([Role::ACCOUNTANT, Role::DEPARTMENT_MANAGER, Role::GENERAL_MANAGER, Role::EMPLOYEE] as $deniedRole) {
            Sanctum::actingAs(User::factory()->withRole($deniedRole)->create());
            $this->postJson('/api/v1/departments', [
                'code' => 'TEST_'.$deniedRole,
                'name' => 'Blocked Dept '.$deniedRole,
            ])->assertForbidden();
        }
    }

    public function test_dashboard_financial_block_is_excluded_from_non_financial_roles(): void
    {
        foreach ([Role::ADMIN, Role::ACCOUNTANT, Role::GENERAL_MANAGER] as $financeRole) {
            Sanctum::actingAs(User::factory()->withRole($financeRole)->create());
            $this->getJson('/api/v1/dashboard/summary')
                ->assertOk()
                ->assertJsonPath('data.financial.currency', 'AED');
        }

        foreach ([Role::HR_MANAGER, Role::DEPARTMENT_MANAGER, Role::EMPLOYEE] as $nonFinanceRole) {
            Sanctum::actingAs(User::factory()->withRole($nonFinanceRole)->create());
            $this->getJson('/api/v1/dashboard/summary')
                ->assertOk()
                ->assertJsonMissingPath('data.financial');
        }
    }
}
