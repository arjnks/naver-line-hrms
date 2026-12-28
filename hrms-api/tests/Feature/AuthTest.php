<?php

namespace Tests\Feature;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Identity\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_active_user_can_login_with_username_and_receives_permissions(): void
    {
        $user = User::factory()->withRole(Role::HR_MANAGER)->create([
            'username' => 'sara.hr',
            'password' => 'Secret@123',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => 'sara.hr',
            'password' => 'Secret@123',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.username', 'sara.hr')
            ->assertJsonPath('user.role.name', Role::HR_MANAGER)
            ->assertJsonStructure(['user' => ['id', 'username', 'role', 'permissions'], 'token']);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $user->id,
            'event_type' => 'auth.login_succeeded',
        ]);
    }

    public function test_invalid_password_returns_422_and_writes_failed_audit_log(): void
    {
        $user = User::factory()->withRole(Role::EMPLOYEE)->create([
            'username' => 'driver.one',
            'password' => 'Correct@123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'driver.one',
            'password' => 'WrongPassword',
        ])->assertStatus(422);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $user->id,
            'event_type' => 'auth.login_failed',
        ]);
    }

    public function test_inactive_user_cannot_login_or_access_authenticated_routes(): void
    {
        $user = User::factory()->withRole(Role::EMPLOYEE)->inactive()->create([
            'username' => 'resigned.staff',
            'password' => 'Secret@123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'resigned.staff',
            'password' => 'Secret@123',
        ])->assertForbidden();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_authenticated_user_can_logout_and_audit_is_recorded(): void
    {
        $user = User::factory()->withRole(Role::ACCOUNTANT)->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(1, AuditLog::query()->where('event_type', 'auth.logout')->where('actor_user_id', $user->id)->count());
    }

    public function test_health_and_me_expose_branch_region_currency_and_timezone(): void
    {
        config([
            'hrms.branch_name' => 'Palakkad Operations',
            'hrms.region' => 'india',
            'hrms.currency' => 'INR',
            'hrms.timezone' => 'Asia/Kolkata',
        ]);

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('branch_name', 'Palakkad Operations')
            ->assertJsonPath('region', 'india')
            ->assertJsonPath('currency', 'INR')
            ->assertJsonPath('timezone', 'Asia/Kolkata');

        $user = User::factory()->withRole(Role::ADMIN)->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('app.branch_name', 'Palakkad Operations')
            ->assertJsonPath('app.region', 'india')
            ->assertJsonPath('app.currency', 'INR')
            ->assertJsonPath('app.timezone', 'Asia/Kolkata');
    }
}
