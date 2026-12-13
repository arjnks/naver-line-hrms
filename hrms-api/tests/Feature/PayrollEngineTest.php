<?php

namespace Tests\Feature;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Employees\Models\SalaryComponent;
use App\Domains\Employees\Services\SalaryStructureService;
use App\Domains\Identity\Models\Role;
use App\Domains\Leave\Models\LeaveType;
use App\Domains\Leave\Services\LeaveService;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Domains\Payroll\Models\OvertimeRecord;
use App\Domains\Payroll\Models\PayrollAdjustment;
use App\Models\User;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SalaryComponentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PayrollEngineTest extends TestCase
{
    use RefreshDatabase;

    private Employee $empA;
    private Employee $empB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolePermissionSeeder::class,
            OrganizationSeeder::class,
            SalaryComponentSeeder::class,
            AttendanceSeeder::class,
            LeaveTypeSeeder::class,
        ]);

        $dept = Department::query()->where('code', 'ACCTS')->firstOrFail();
        $des = Designation::query()->where('department_id', $dept->id)->firstOrFail();

        $this->empA = Employee::query()->create([
            'employee_code' => 'NL-PAY-1',
            'full_name' => 'Accountant Staff',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2025-01-01',
            'bank_name' => 'Emirates NBD',
            'iban' => 'AE110000000000000000001',
        ]);

        $this->empB = Employee::query()->create([
            'employee_code' => 'NL-PAY-2',
            'full_name' => 'Other Staff',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2025-01-01',
        ]);
    }

    public function test_payroll_calculates_gross_overtime_bonuses_unpaid_leave_locks_snapshot_and_generates_pdf_and_bank_file(): void
    {
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        $gm = User::factory()->withRole(Role::GENERAL_MANAGER)->create();
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $empAUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->empA->id]);
        $empBUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->empB->id]);

        $basic = SalaryComponent::query()->where('code', 'BASIC')->firstOrFail();
        $accom = SalaryComponent::query()->where('code', 'ACCOM')->firstOrFail();

        // Assign salary: Basic 3000 + Accom 1500 = Gross 4500
        $salaryService = app(SalaryStructureService::class);
        $salaryService->assignStructure($this->empA, '2026-01-01', [
            ['salary_component_id' => $basic->id, 'amount' => 3000],
            ['salary_component_id' => $accom->id, 'amount' => 1500],
        ], 'Initial', $accountant);

        // Approved 2 days unpaid leave in Dec 2026 (fixed 30-day divisor -> 4500 / 30 * 2 = 300.00)
        $unpaid = LeaveType::query()->where('code', 'unpaid')->firstOrFail();
        $leaveService = app(LeaveService::class);
        $leaveApp = $leaveService->apply($this->empA, $unpaid, '2026-12-03', '2026-12-04', 'Unpaid', $empAUser);
        $leaveService->review($leaveApp, 'approved', null, $hr);

        Sanctum::actingAs($accountant);

        // Create policy (30-day basis, 240 monthly OT hrs, 1.25x basic OT)
        $policyRes = $this->postJson('/api/v1/payroll/policies', [
            'name' => 'Standard Configurable Policy',
            'daily_rate_basis' => 'fixed_days',
            'fixed_days_divisor' => 30,
            'overtime_base' => 'basic_salary',
            'overtime_monthly_hours' => 240,
            'overtime_rate_multiplier' => 1.25,
            'unpaid_leave_deduction_basis' => 'gross_daily',
            'absent_deduction_basis' => 'none',
        ])->assertCreated();

        // Approved 8h OT (480 mins -> 3000/240 * 8 * 1.25 = 125.00)
        $otRes = $this->postJson('/api/v1/payroll/overtime', [
            'employee_id' => $this->empA->id,
            'work_date' => '2026-12-05',
            'approved_minutes' => 480,
        ])->assertCreated();
        $this->postJson('/api/v1/payroll/overtime/'.$otRes->json('data.id').'/review', ['decision' => 'approved'])->assertOk();

        // Approved bonus 200.00
        $bonusRes = $this->postJson('/api/v1/payroll/bonuses', [
            'employee_id' => $this->empA->id,
            'period_year' => 2026,
            'period_month' => 12,
            'title' => 'Year-end bonus',
            'amount' => 200,
        ])->assertCreated();

        Sanctum::actingAs($gm);
        $this->postJson('/api/v1/payroll/bonuses/'.$bonusRes->json('data.id').'/review', ['decision' => 'approved'])->assertOk();

        // Accountant creates and calculates Dec 2026 run
        Sanctum::actingAs($accountant);
        $runRes = $this->postJson('/api/v1/payroll/runs', [
            'period_year' => 2026,
            'period_month' => 12,
            'cutoff_date' => '2026-12-31',
            'payroll_policy_id' => $policyRes->json('data.id'),
        ])->assertCreated();

        $runId = $runRes->json('data.id');
        $calcRes = $this->postJson("/api/v1/payroll/runs/{$runId}/calculate")->assertOk();

        // Gross 4500 + OT 125 + Bonus 200 = 4825; Unpaid ded 300; Net = 4525.00
        $this->assertSame('4500.00', $calcRes->json('data.total_gross'));
        $this->assertSame('4825.00', $calcRes->json('data.total_earnings'));
        $this->assertSame('300.00', $calcRes->json('data.total_deductions'));
        $this->assertSame('4525.00', $calcRes->json('data.total_net'));

        $recordId = $calcRes->json('data.records.0.id');

        // Accountant cannot approve (GM approves)
        $this->postJson("/api/v1/payroll/runs/{$runId}/transition", ['action' => 'approve'])->assertForbidden();

        // GM approves -> Accountant finalizes
        Sanctum::actingAs($gm);
        $this->postJson("/api/v1/payroll/runs/{$runId}/transition", ['action' => 'approve'])->assertOk();

        Sanctum::actingAs($accountant);
        $this->postJson("/api/v1/payroll/runs/{$runId}/transition", ['action' => 'finalize'])
            ->assertOk()
            ->assertJsonPath('data.status', 'finalized');

        // Locked: cannot recalculate finalized run
        $this->postJson("/api/v1/payroll/runs/{$runId}/calculate")->assertStatus(422);

        // Salary revision in 2027 must NOT alter Dec 2026 snapshot
        $salaryService->assignStructure($this->empA, '2027-01-01', [
            ['salary_component_id' => $basic->id, 'amount' => 5000],
        ], '2027 increment', $accountant);

        $this->getJson("/api/v1/payroll/runs/{$runId}")
            ->assertOk()
            ->assertJsonPath('data.records.0.basic_salary', '3000.00')
            ->assertJsonPath('data.records.0.net_salary', '4525.00');

        // Bank transfer CSV export works for Accountant, blocked for HR
        $this->get("/api/v1/payroll/runs/{$runId}/bank-transfer-export")->assertOk();

        Sanctum::actingAs($hr);
        $this->get("/api/v1/payroll/runs/{$runId}/bank-transfer-export")->assertForbidden();
        $this->get("/api/v1/payroll/records/{$recordId}/payslip")->assertForbidden();

        // Employee B cannot download Employee A's PDF payslip
        Sanctum::actingAs($empBUser);
        $this->get("/api/v1/payroll/records/{$recordId}/payslip")->assertForbidden();

        // Employee A downloads own PDF payslip
        Sanctum::actingAs($empAUser);
        $pdfRes = $this->get("/api/v1/payroll/records/{$recordId}/payslip")->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
    }

    public function test_sync_attendance_overtime_is_idempotent(): void
    {
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();

        AttendanceDailyRecord::query()->create([
            'employee_id' => $this->empA->id,
            'attendance_date' => '2026-11-10',
            'worked_minutes' => 570,
            'overtime_minutes' => 90,
            'status' => 'present',
            'source' => 'manual',
            'recorded_by' => $accountant->id,
        ]);

        Sanctum::actingAs($accountant);

        $first = $this->postJson('/api/v1/payroll/overtime/sync-attendance', [
            'year' => 2026,
            'month' => 11,
        ])->assertOk();

        $this->assertSame(1, $first->json('data.created'));
        $this->assertSame(0, $first->json('data.skipped'));

        $second = $this->postJson('/api/v1/payroll/overtime/sync-attendance', [
            'year' => 2026,
            'month' => 11,
        ])->assertOk();

        $this->assertSame(0, $second->json('data.created'));
        $this->assertSame(1, $second->json('data.skipped'));

        $this->assertDatabaseHas('overtime_records', [
            'employee_id' => $this->empA->id,
            'raw_minutes' => 90,
            'approved_minutes' => 90,
            'source' => 'attendance',
            'status' => 'pending',
        ]);
        $this->assertSame(1, OvertimeRecord::query()->where('employee_id', $this->empA->id)->where('source', 'attendance')->count());
    }

    public function test_mid_month_joiner_proration_and_adjustments_and_bulk_zip_download(): void
    {
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        $gm = User::factory()->withRole(Role::GENERAL_MANAGER)->create();
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $empAUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->empA->id]);

        // Joiner on Nov 16 (Nov has 30 days -> 15 pre-join non-employed days; 3000/30 * 15 = 1500.00 proration deduction)
        $this->empA->update(['date_of_joining' => '2026-11-16']);

        $basic = SalaryComponent::query()->where('code', 'BASIC')->firstOrFail();
        $salaryService = app(SalaryStructureService::class);
        $salaryService->assignStructure($this->empA, '2026-11-01', [
            ['salary_component_id' => $basic->id, 'amount' => 3000],
        ], 'Mid-month joiner', $accountant);

        Sanctum::actingAs($accountant);

        $policyRes = $this->postJson('/api/v1/payroll/policies', [
            'name' => 'Prorated Fixed 30 Policy',
            'daily_rate_basis' => 'fixed_days',
            'fixed_days_divisor' => 30,
            'overtime_base' => 'basic_salary',
            'overtime_monthly_hours' => 240,
            'overtime_rate_multiplier' => 1.25,
            'unpaid_leave_deduction_basis' => 'gross_daily',
            'absent_deduction_basis' => 'none',
            'prorate_mid_month' => true,
        ])->assertCreated();

        // Create 1 earning adjustment (+400) and 1 deduction adjustment (-100)
        $earnAdj = $this->postJson('/api/v1/payroll/adjustments', [
            'employee_id' => $this->empA->id,
            'period_year' => 2026,
            'period_month' => 11,
            'adjustment_type' => 'earning',
            'title' => 'Relocation Reimbursement',
            'amount' => 400,
        ])->assertCreated();

        $dedAdj = $this->postJson('/api/v1/payroll/adjustments', [
            'employee_id' => $this->empA->id,
            'period_year' => 2026,
            'period_month' => 11,
            'adjustment_type' => 'deduction',
            'title' => 'Traffic Fine Recovery',
            'amount' => 100,
        ])->assertCreated();

        // GM approves adjustments
        Sanctum::actingAs($gm);
        $this->postJson('/api/v1/payroll/adjustments/'.$earnAdj->json('data.id').'/review', ['decision' => 'approved'])->assertOk();
        $this->postJson('/api/v1/payroll/adjustments/'.$dedAdj->json('data.id').'/review', ['decision' => 'approved'])->assertOk();

        // Accountant creates & calculates Nov 2026 run
        Sanctum::actingAs($accountant);
        $runRes = $this->postJson('/api/v1/payroll/runs', [
            'period_year' => 2026,
            'period_month' => 11,
            'cutoff_date' => '2026-11-30',
            'payroll_policy_id' => $policyRes->json('data.id'),
        ])->assertCreated();

        $runId = $runRes->json('data.id');
        $calcRes = $this->postJson("/api/v1/payroll/runs/{$runId}/calculate")->assertOk();

        // Gross 3000 + Other Earning 400 = 3400 total earnings
        // Proration 1500 + Other Deduction 100 = 1600 total deductions
        // Net = 1800.00
        $this->assertSame('3000.00', $calcRes->json('data.total_gross'));
        $this->assertSame('3400.00', $calcRes->json('data.total_earnings'));
        $this->assertSame('1600.00', $calcRes->json('data.total_deductions'));
        $this->assertSame('1800.00', $calcRes->json('data.total_net'));
        $this->assertSame('400.00', $calcRes->json('data.records.0.other_earnings'));

        // GM approves -> Accountant finalizes -> Adjustments lock to 'applied'
        Sanctum::actingAs($gm);
        $this->postJson("/api/v1/payroll/runs/{$runId}/transition", ['action' => 'approve'])->assertOk();

        Sanctum::actingAs($accountant);
        $this->postJson("/api/v1/payroll/runs/{$runId}/transition", ['action' => 'finalize'])->assertOk();

        $this->assertSame('applied', PayrollAdjustment::query()->findOrFail($earnAdj->json('data.id'))->status);
        $this->assertSame('applied', PayrollAdjustment::query()->findOrFail($dedAdj->json('data.id'))->status);

        // Bulk ZIP payslip export: Accountant allowed, HR & Employee forbidden
        $zipRes = $this->get("/api/v1/payroll/runs/{$runId}/payslips-zip")->assertOk();
        $this->assertStringContainsString('application/zip', (string) $zipRes->headers->get('content-type'));

        Sanctum::actingAs($hr);
        $this->get("/api/v1/payroll/runs/{$runId}/payslips-zip")->assertForbidden();

        Sanctum::actingAs($empAUser);
        $this->get("/api/v1/payroll/runs/{$runId}/payslips-zip")->assertForbidden();
    }

    public function test_cutoff_validation_and_draft_run_deletion(): void
    {
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        Sanctum::actingAs($accountant);

        $policyRes = $this->postJson('/api/v1/payroll/policies', [
            'name' => 'Cutoff Guard Policy',
            'daily_rate_basis' => 'fixed_days',
            'fixed_days_divisor' => 30,
            'overtime_base' => 'basic_salary',
            'overtime_monthly_hours' => 240,
            'overtime_rate_multiplier' => 1.25,
            'unpaid_leave_deduction_basis' => 'gross_daily',
            'absent_deduction_basis' => 'none',
        ])->assertCreated();

        // Cutoff before period start must be rejected
        $this->postJson('/api/v1/payroll/runs', [
            'period_year' => 2027,
            'period_month' => 2,
            'cutoff_date' => '2026-12-31',
            'payroll_policy_id' => $policyRes->json('data.id'),
        ])->assertStatus(422);

        // Valid draft run can be deleted
        $draftRes = $this->postJson('/api/v1/payroll/runs', [
            'period_year' => 2027,
            'period_month' => 2,
            'cutoff_date' => '2027-02-28',
            'payroll_policy_id' => $policyRes->json('data.id'),
        ])->assertCreated();

        $draftId = $draftRes->json('data.id');
        $this->deleteJson("/api/v1/payroll/runs/{$draftId}")->assertOk();
        $this->assertDatabaseMissing('payroll_runs', ['id' => $draftId]);
    }

    public function test_bulk_approve_overtime_and_deduction_salary_component(): void
    {
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        $basic = SalaryComponent::query()->where('code', 'BASIC')->firstOrFail();

        Sanctum::actingAs($accountant);
        $dedComp = $this->postJson('/api/v1/salary-components', [
            'name' => 'Staff Housing Co-Pay',
            'component_type' => 'deduction',
        ])->assertCreated();

        app(SalaryStructureService::class)->assignStructure($this->empA, '2026-10-01', [
            ['salary_component_id' => $basic->id, 'amount' => 4800],
            ['salary_component_id' => $dedComp->json('data.id'), 'amount' => 200],
        ], 'With deduction component', $accountant);

        $this->postJson('/api/v1/payroll/overtime', [
            'employee_id' => $this->empA->id,
            'work_date' => '2026-10-10',
            'approved_minutes' => 120,
        ])->assertCreated();

        // Bulk approve pending OT for 2026-10
        $this->postJson('/api/v1/payroll/overtime/approve-pending', [
            'year' => 2026,
            'month' => 10,
        ])->assertOk()->assertJsonPath('data.approved_count', 1);

        $polRes = $this->postJson('/api/v1/payroll/policies', [
            'name' => 'OT + Deduction Test Policy',
            'daily_rate_basis' => 'fixed_days',
            'fixed_days_divisor' => 30,
            'overtime_base' => 'basic_salary',
            'overtime_monthly_hours' => 240,
            'overtime_rate_multiplier' => 1.25,
            'unpaid_leave_deduction_basis' => 'gross_daily',
            'absent_deduction_basis' => 'none',
        ])->assertCreated();

        $runRes = $this->postJson('/api/v1/payroll/runs', [
            'period_year' => 2026,
            'period_month' => 10,
            'cutoff_date' => '2026-10-31',
            'payroll_policy_id' => $polRes->json('data.id'),
        ])->assertCreated();

        // Basic 4800 / 240 * 2h * 1.25 = 50.00 OT; Net = 4800 + 50 - 200 = 4650.00
        $calcRes = $this->postJson('/api/v1/payroll/runs/'.$runRes->json('data.id').'/calculate')->assertOk();
        $this->assertSame('50.00', $calcRes->json('data.records.0.overtime_amount'));
        $this->assertSame('200.00', $calcRes->json('data.total_deductions'));
        $this->assertSame('4650.00', $calcRes->json('data.total_net'));
    }
}
