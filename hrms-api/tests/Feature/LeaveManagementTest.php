<?php

namespace Tests\Feature;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Identity\Models\Role;
use App\Domains\Leave\Jobs\RunMonthlyLeaveAccrualJob;
use App\Domains\Leave\Models\LeaveType;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LeaveManagementTest extends TestCase
{
    use RefreshDatabase;

    private Employee $managerEmp;
    private Employee $staffEmp;
    private Employee $otherDeptEmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class, AttendanceSeeder::class, LeaveTypeSeeder::class]);

        $opsDept = Department::query()->where('code', 'CSOPS')->firstOrFail();
        $salesDept = Department::query()->where('code', 'SALES')->firstOrFail();
        $opsDes = Designation::query()->where('department_id', $opsDept->id)->firstOrFail();
        $salesDes = Designation::query()->where('department_id', $salesDept->id)->firstOrFail();

        $this->managerEmp = Employee::query()->create([
            'employee_code' => 'NL-LM-1',
            'full_name' => 'Manager One',
            'department_id' => $opsDept->id,
            'designation_id' => $opsDes->id,
            'date_of_joining' => '2025-01-01',
        ]);

        $this->staffEmp = Employee::query()->create([
            'employee_code' => 'NL-LS-1',
            'full_name' => 'Staff One',
            'department_id' => $opsDept->id,
            'designation_id' => $opsDes->id,
            'reporting_manager_id' => $this->managerEmp->id,
            'date_of_joining' => '2025-02-01',
        ]);

        $this->otherDeptEmp = Employee::query()->create([
            'employee_code' => 'NL-LS-2',
            'full_name' => 'Sales Two',
            'department_id' => $salesDept->id,
            'designation_id' => $salesDes->id,
            'date_of_joining' => '2025-03-01',
        ]);
    }

    public function test_leave_ledger_accrual_apply_approve_attendance_sync_and_cancel_reversal(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $managerUser = User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create(['employee_id' => $this->managerEmp->id]);
        $staffUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->staffEmp->id]);

        $annual = LeaveType::query()->where('code', 'annual')->firstOrFail();

        // HR configures policy (30 days annual, monthly accrual)
        Sanctum::actingAs($hr);
        $this->postJson('/api/v1/leave/policies', [
            'leave_type_id' => $annual->id,
            'employment_type' => 'permanent',
            'annual_entitlement_days' => 30,
            'accrual_method' => 'monthly',
        ])->assertCreated();

        // Grant 10 opening days
        $this->postJson('/api/v1/leave/balances/adjust', [
            'employee_id' => $this->staffEmp->id,
            'leave_type_id' => $annual->id,
            'leave_year' => 2026,
            'transaction_type' => 'opening',
            'delta_days' => 10,
            'notes' => 'Opening 2026 balance',
        ])->assertCreated();

        // Staff applies for 3 days (Dec 14-16)
        Sanctum::actingAs($staffUser);
        $appRes = $this->postJson('/api/v1/leave/applications', [
            'leave_type_id' => $annual->id,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-16',
            'reason' => 'Family travel',
        ])->assertCreated();

        $appId = $appRes->json('data.id');
        $this->assertSame('3.00', $appRes->json('data.total_days'));

        // Overlapping application rejected
        $this->postJson('/api/v1/leave/applications', [
            'leave_type_id' => $annual->id,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-17',
            'reason' => 'Overlap test',
        ])->assertStatus(422);

        // Staff cannot self-approve
        $this->postJson("/api/v1/leave/applications/{$appId}/review", ['decision' => 'approved'])->assertForbidden();

        // Reporting Manager approves
        Sanctum::actingAs($managerUser);
        $this->postJson("/api/v1/leave/applications/{$appId}/review", ['decision' => 'approved'])->assertOk();

        // Remaining balance is now 7.00 and attendance records marked on_leave
        $balRes = $this->getJson("/api/v1/leave/balances?year=2026&employee_id={$this->staffEmp->id}")->assertOk();
        $annualRow = collect($balRes->json('data.0.balances'))->firstWhere('code', 'annual');
        $this->assertSame('7.00', $annualRow['remaining_days']);

        $this->assertSame(
            3,
            AttendanceDailyRecord::query()
                ->where('employee_id', $this->staffEmp->id)
                ->where('status', 'on_leave')
                ->count(),
        );

        // HR cancels approved leave -> reverses 3.00 days back to 10.00
        Sanctum::actingAs($hr);
        $this->postJson("/api/v1/leave/applications/{$appId}/cancel")->assertOk();

        $balAfter = $this->getJson("/api/v1/leave/balances?year=2026&employee_id={$this->staffEmp->id}")->assertOk();
        $annualAfter = collect($balAfter->json('data.0.balances'))->firstWhere('code', 'annual');
        $this->assertSame('10.00', $annualAfter['remaining_days']);
    }

    public function test_department_manager_cannot_approve_other_department_leave_and_unpaid_leave_allowed(): void
    {
        $managerUser = User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create(['employee_id' => $this->managerEmp->id]);
        $otherUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->otherDeptEmp->id]);

        $unpaid = LeaveType::query()->where('code', 'unpaid')->firstOrFail();

        Sanctum::actingAs($otherUser);
        $appRes = $this->postJson('/api/v1/leave/applications', [
            'leave_type_id' => $unpaid->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'reason' => 'Personal matter',
        ])->assertCreated();

        $appId = $appRes->json('data.id');

        Sanctum::actingAs($managerUser);
        $this->postJson("/api/v1/leave/applications/{$appId}/review", ['decision' => 'approved'])->assertForbidden();
    }

    public function test_monthly_leave_accrual_job_is_idempotent(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $annual = LeaveType::query()->where('code', 'annual')->firstOrFail();

        Sanctum::actingAs($hr);
        $this->postJson('/api/v1/leave/policies', [
            'leave_type_id' => $annual->id,
            'employment_type' => 'permanent',
            'annual_entitlement_days' => 30,
            'accrual_method' => 'monthly',
        ])->assertCreated();

        RunMonthlyLeaveAccrualJob::dispatchSync(2026, 12);
        RunMonthlyLeaveAccrualJob::dispatchSync(2026, 12); // Duplicate run must not double-credit

        $bal = $this->getJson("/api/v1/leave/balances?year=2026&employee_id={$this->staffEmp->id}")->assertOk();
        $annualRow = collect($bal->json('data.0.balances'))->firstWhere('code', 'annual');
        $this->assertSame('2.50', $annualRow['remaining_days']);
    }
}
