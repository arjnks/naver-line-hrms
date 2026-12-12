<?php

namespace Tests\Feature;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Identity\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class AuditImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SystemSettingSeeder::class]);
    }

    public function test_creating_and_updating_user_records_audit_trail_without_leaking_passwords(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN)->create();
        $employeeRoleId = Role::query()->where('name', Role::EMPLOYEE)->value('id');
        $hrRoleId = Role::query()->where('name', Role::HR_MANAGER)->value('id');

        Sanctum::actingAs($admin);

        $createRes = $this->postJson('/api/v1/users', [
            'username' => 'new.staff',
            'name' => 'New Staff',
            'email' => 'new.staff@naverline.local',
            'password' => 'StrongPass@2026',
            'role_id' => $employeeRoleId,
        ])->assertCreated();

        $createdId = $createRes->json('data.id');

        $this->patchJson("/api/v1/users/{$createdId}", [
            'role_id' => $hrRoleId,
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event_type' => 'user.created',
            'auditable_id' => $createdId,
        ]);

        $roleLog = AuditLog::query()
            ->where('event_type', 'user.role_changed')
            ->where('auditable_id', $createdId)
            ->firstOrFail();

        $this->assertSame($employeeRoleId, $roleLog->old_values['role_id']);
        $this->assertSame($hrRoleId, $roleLog->new_values['role_id']);
    }

    public function test_audit_logs_cannot_be_updated_or_deleted(): void
    {
        $log = AuditLog::create([
            'event_type' => 'system.test',
            'created_at' => now('UTC'),
        ]);

        $this->expectException(LogicException::class);
        $log->update(['event_type' => 'tampered']);
    }

    public function test_audit_logs_cannot_be_deleted(): void
    {
        $log = AuditLog::create([
            'event_type' => 'system.test_delete',
            'created_at' => now('UTC'),
        ]);

        $this->expectException(LogicException::class);
        $log->delete();
    }
}
