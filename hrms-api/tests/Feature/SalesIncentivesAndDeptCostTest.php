<?php

namespace Tests\Feature;

use App\Domains\Employees\Models\SalaryComponent;
use App\Domains\Employees\Services\SalaryStructureService;
use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Domains\Payroll\Models\PayrollPolicy;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SalaryComponentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesIncentivesAndDeptCostTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_incentive_workflow_integrates_into_payroll_and_department_costing(): void
    {
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class, SalaryComponentSeeder::class]);

        $salesDept = Department::query()->where('code', 'SALES')->firstOrFail();
        $salesExecDes = Designation::query()->where('department_id', $salesDept->id)->where('title', 'Sales Executive')->firstOrFail();

        $salesEmp = Employee::query()->create([
            'employee_code' => 'NL-SLS-1',
            'full_name' => 'Rami Sales',
            'department_id' => $salesDept->id,
            'designation_id' => $salesExecDes->id,
            'date_of_joining' => '2025-01-01',
        ]);

        $salesMgr = User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create();
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        $gm = User::factory()->withRole(Role::GENERAL_MANAGER)->create();
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();

        $basic = SalaryComponent::query()->where('code', 'BASIC')->firstOrFail();
        app(SalaryStructureService::class)->assignStructure($salesEmp, '2026-01-01', [
            ['salary_component_id' => $basic->id, 'amount' => 4000],
        ], 'Base', $accountant);

        // Accountant configures tiered/percentage collected revenue rule (2% above 50,000)
        Sanctum::actingAs($accountant);
        $ruleRes = $this->postJson('/api/v1/incentives/rules', [
            'name' => 'Freight Collected 2%',
            'calculation_basis' => 'collected_revenue',
            'config_json' => ['min_target' => 50000, 'commission_percent' => 2.0],
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        // Sales Mgr logs Dec 2026 target & collection (100,000 collected -> 2,000.00 commission)
        Sanctum::actingAs($salesMgr);
        $targetRes = $this->postJson('/api/v1/incentives/targets', [
            'employee_id' => $salesEmp->id,
            'period_year' => 2026,
            'period_month' => 12,
            'target_amount' => 50000,
            'invoiced_amount' => 120000,
            'collected_amount' => 100000,
        ])->assertCreated();

        $calcRes = $this->postJson('/api/v1/incentives/calculate', [
            'sales_target_id' => $targetRes->json('data.id'),
            'rule_id' => $ruleRes->json('data.id'),
        ])->assertCreated();

        $incId = $calcRes->json('data.id');
        $this->assertSame('2000.00', $calcRes->json('data.calculated_incentive'));

        // Recommend (Sales Mgr) -> Verify (Accountant) -> Approve (GM)
        $this->postJson("/api/v1/incentives/records/{$incId}/transition", ['action' => 'recommend'])->assertOk();
        $this->postJson("/api/v1/incentives/records/{$incId}/transition", ['action' => 'verify'])->assertForbidden();

        Sanctum::actingAs($accountant);
        $this->postJson("/api/v1/incentives/records/{$incId}/transition", ['action' => 'verify'])->assertOk();

        Sanctum::actingAs($gm);
        $this->postJson("/api/v1/incentives/records/{$incId}/transition", ['action' => 'approve'])->assertOk();

        // Run Payroll -> automatically pulls 2000.00 incentive into total_earnings = 6000.00
        $policy = PayrollPolicy::query()->create(['name' => 'Default', 'is_active' => true]);
        Sanctum::actingAs($accountant);
        $runRes = $this->postJson('/api/v1/payroll/runs', [
            'period_year' => 2026,
            'period_month' => 12,
            'cutoff_date' => '2026-12-31',
            'payroll_policy_id' => $policy->id,
        ])->assertCreated();

        $runId = $runRes->json('data.id');
        $this->postJson("/api/v1/payroll/runs/{$runId}/calculate")
            ->assertOk()
            ->assertJsonPath('data.total_earnings', '6000.00')
            ->assertJsonPath('data.records.0.incentive_amount', '2000.00');

        // Department costs report reflects Sales cost; HR Manager blocked (403)
        $this->getJson('/api/v1/payroll/department-costs?year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('data.0.department', 'Sales')
            ->assertJsonPath('data.0.total_net_cost', '6000.00');

        Sanctum::actingAs($hr);
        $this->getJson('/api/v1/payroll/department-costs?year=2026&month=12')->assertForbidden();
    }
}
