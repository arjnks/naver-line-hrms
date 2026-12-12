<?php

namespace Tests\Feature;

use App\Domains\Employees\Models\SalaryComponent;
use App\Domains\Employees\Services\SalaryStructureService;
use App\Domains\Identity\Models\Role;
use App\Domains\Leave\Models\LeaveType;
use App\Domains\Leave\Services\LeaveService;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Domains\Payroll\Models\PayrollPolicy;
use App\Models\User;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SalaryComponentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoansAndSettlementTest extends TestCase
{
    use RefreshDatabase;

    private Employee $emp;
    private Employee $manager;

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

        $dept = Department::query()->where('code', 'WHSE')->firstOrFail();
        $des = Designation::query()->where('department_id', $dept->id)->firstOrFail();

        $this->manager = Employee::query()->create([
            'employee_code' => 'NL-WM-1',
            'full_name' => 'Warehouse Sup',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2022-01-01',
        ]);

        $this->emp = Employee::query()->create([
            'employee_code' => 'NL-WS-1',
            'full_name' => 'Exiting Staff',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'reporting_manager_id' => $this->manager->id,
            'date_of_joining' => '2024-01-01',
        ]);
    }

    public function test_loan_repayment_deducts_in_payroll_and_remaining_clears_on_final_settlement(): void
    {
        $empUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->emp->id]);
        $deptMgr = User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create(['employee_id' => $this->manager->id]);
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        $gm = User::factory()->withRole(Role::GENERAL_MANAGER)->create();

        $basic = SalaryComponent::query()->where('code', 'BASIC')->firstOrFail();
        app(SalaryStructureService::class)->assignStructure($this->emp, '2024-01-01', [
            ['salary_component_id' => $basic->id, 'amount' => 3000],
        ], 'Base', $accountant);

        // Give 10 annual leave days in 2026
        $annual = LeaveType::query()->where('code', 'annual')->firstOrFail();
        app(LeaveService::class)->postLedgerEntry($this->emp->id, $annual->id, 2026, 'opening', '10', 'Opening', $hr);

        // Employee requests 1000 AED loan over 3 months (333.33, 333.33, 333.34)
        Sanctum::actingAs($empUser);
        $loanRes = $this->postJson('/api/v1/loans', [
            'request_type' => 'loan',
            'requested_amount' => 1000,
            'repayment_months' => 3,
            'reason' => 'Medical expense',
        ])->assertCreated();
        $loanId = $loanRes->json('data.id');

        Sanctum::actingAs($deptMgr);
        $this->postJson("/api/v1/loans/{$loanId}/transition", ['action' => 'recommend'])->assertOk();

        Sanctum::actingAs($gm);
        $this->postJson("/api/v1/loans/{$loanId}/transition", ['action' => 'approve'])->assertOk();

        Sanctum::actingAs($accountant);
        $disburse = $this->postJson("/api/v1/loans/{$loanId}/transition", [
            'action' => 'disburse',
            'start_year' => 2026,
            'start_month' => 11,
        ])->assertOk();
        $this->assertSame('1000.00', $disburse->json('data.outstanding_balance'));

        // Run Nov 2026 Payroll -> deducts 333.33, leaves 666.67 outstanding
        $policy = PayrollPolicy::query()->create(['name' => 'Loan Test Policy', 'is_active' => true]);
        $runRes = $this->postJson('/api/v1/payroll/runs', [
            'period_year' => 2026,
            'period_month' => 11,
            'cutoff_date' => '2026-11-30',
            'payroll_policy_id' => $policy->id,
        ])->assertCreated();
        $runId = $runRes->json('data.id');

        $this->postJson("/api/v1/payroll/runs/{$runId}/calculate")
            ->assertOk()
            ->assertJsonPath('data.total_deductions', '333.33');

        Sanctum::actingAs($gm);
        $this->postJson("/api/v1/payroll/runs/{$runId}/transition", ['action' => 'approve'])->assertOk();
        Sanctum::actingAs($accountant);
        $this->postJson("/api/v1/payroll/runs/{$runId}/transition", ['action' => 'finalize'])->assertOk();

        // Resignation & Final Settlement in Dec 2026
        Sanctum::actingAs($empUser);
        $resignRes = $this->postJson('/api/v1/resignations', [
            'last_working_day' => '2026-12-31',
            'reason' => 'Relocating',
        ])->assertCreated();
        $resignId = $resignRes->json('data.id');

        Sanctum::actingAs($hr);
        $this->postJson("/api/v1/resignations/{$resignId}/approve")->assertOk();
        $assetRes = $this->postJson("/api/v1/resignations/{$resignId}/assets", ['asset_name' => 'Warehouse Handheld Scanner'])->assertCreated();

        // Configure EOS policy
        Sanctum::actingAs($accountant);
        $eosRes = $this->postJson('/api/v1/settlements/eos-policies', [
            'name' => 'Configurable EOS Policy',
            'min_service_years' => 1,
            'first_tier_years' => 5,
            'first_tier_days_per_year' => 21,
            'subsequent_days_per_year' => 30,
            'daily_divisor' => 30,
        ])->assertCreated();

        Sanctum::actingAs($hr);
        $setRes = $this->postJson("/api/v1/resignations/{$resignId}/settlement", [
            'eos_policy_id' => $eosRes->json('data.id'),
            'pending_salary_amount' => 1500,
        ])->assertCreated();
        $settlementId = $setRes->json('data.id');
        $this->assertSame('666.67', $setRes->json('data.loan_deduction_amount'));

        // Accountant verifies; GM approval blocked while asset is still pending!
        Sanctum::actingAs($accountant);
        $this->postJson("/api/v1/final-settlements/{$settlementId}/transition", ['action' => 'verify'])->assertOk();

        Sanctum::actingAs($gm);
        $this->postJson("/api/v1/final-settlements/{$settlementId}/transition", ['action' => 'approve'])->assertStatus(422);

        // Clear asset -> GM approves -> loan cleared, employee marked resigned, PDF generated
        Sanctum::actingAs($hr);
        $this->patchJson('/api/v1/asset-clearances/'.$assetRes->json('data.id'), ['status' => 'cleared'])->assertOk();

        Sanctum::actingAs($gm);
        $this->postJson("/api/v1/final-settlements/{$settlementId}/transition", ['action' => 'approve'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('employees', ['id' => $this->emp->id, 'employment_status' => 'resigned']);
        $this->assertDatabaseHas('loans_and_advances', ['id' => $loanId, 'status' => 'settled', 'outstanding_balance' => '0.00']);

        $pdfRes = $this->get("/api/v1/final-settlements/{$settlementId}/pdf")->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
    }
}
