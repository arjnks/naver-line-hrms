<?php

namespace Tests\Feature;

use App\Domains\Employees\Models\EmployeeSalaryStructure;
use App\Domains\Employees\Models\SalaryComponent;
use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SalaryComponentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalaryConfidentialityTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;
    private Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class, SalaryComponentSeeder::class]);

        $dept = Department::query()->where('code', 'SALES')->firstOrFail();
        $des = Designation::query()->where('department_id', $dept->id)->firstOrFail();

        $this->employee = Employee::query()->create([
            'employee_code' => 'NL-SAL-1',
            'full_name' => 'Sales Executive One',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2026-01-01',
        ]);

        $this->otherEmployee = Employee::query()->create([
            'employee_code' => 'NL-SAL-2',
            'full_name' => 'Sales Executive Two',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2026-01-01',
        ]);
    }

    public function test_accountant_can_assign_and_revise_salary_with_historical_preservation(): void
    {
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        Sanctum::actingAs($accountant);

        $basic = SalaryComponent::query()->where('code', 'BASIC')->firstOrFail();
        $accom = SalaryComponent::query()->where('code', 'ACCOM')->firstOrFail();
        $trans = SalaryComponent::query()->where('code', 'TRANS')->firstOrFail();

        $firstRes = $this->postJson("/api/v1/employees/{$this->employee->id}/salary-structures", [
            'effective_from' => '2026-01-01',
            'revision_reason' => 'Initial compensation',
            'items' => [
                ['salary_component_id' => $basic->id, 'amount' => 3000],
                ['salary_component_id' => $accom->id, 'amount' => 1000],
                ['salary_component_id' => $trans->id, 'amount' => 500],
            ],
        ])->assertCreated();

        $firstId = $firstRes->json('data.id');
        $this->assertSame('3000.00', $firstRes->json('data.basic_salary'));
        $this->assertSame('4500.00', $firstRes->json('data.gross_salary'));

        // Revision supersedes first structure without mutating its amounts
        $secondRes = $this->postJson("/api/v1/employees/{$this->employee->id}/salary-structures", [
            'effective_from' => '2026-07-01',
            'revision_reason' => 'Annual increment',
            'items' => [
                ['salary_component_id' => $basic->id, 'amount' => 3500],
                ['salary_component_id' => $accom->id, 'amount' => 1200],
                ['salary_component_id' => $trans->id, 'amount' => 500],
            ],
        ])->assertCreated();

        $this->assertSame('5200.00', $secondRes->json('data.gross_salary'));

        $old = EmployeeSalaryStructure::query()->findOrFail($firstId);
        $this->assertSame('superseded', $old->status);
        $this->assertSame('2026-06-30', $old->effective_to->toDateString());
        $this->assertSame('4500.00', $old->gross_salary);
    }

    public function test_salary_confidentiality_blocks_hr_dept_manager_and_other_employees(): void
    {
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        $basic = SalaryComponent::query()->where('code', 'BASIC')->firstOrFail();

        Sanctum::actingAs($accountant);
        $this->postJson("/api/v1/employees/{$this->employee->id}/salary-structures", [
            'effective_from' => '2026-01-01',
            'items' => [['salary_component_id' => $basic->id, 'amount' => 4000]],
        ])->assertCreated();

        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $deptMgr = User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create();
        $gm = User::factory()->withRole(Role::GENERAL_MANAGER)->create();
        $selfUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->employee->id]);
        $otherUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->otherEmployee->id]);

        // HR Manager & Dept Manager & Other Employee: 403 on read & write
        foreach ([$hr, $deptMgr, $otherUser] as $blocked) {
            Sanctum::actingAs($blocked);
            $this->getJson("/api/v1/employees/{$this->employee->id}/salary-structures")->assertForbidden();
            $this->postJson("/api/v1/employees/{$this->employee->id}/salary-structures", [
                'effective_from' => '2026-02-01',
                'items' => [['salary_component_id' => $basic->id, 'amount' => 5000]],
            ])->assertForbidden();
        }

        // GM and Own Employee can read, cannot write via Accountant endpoint
        foreach ([$gm, $selfUser] as $readOnly) {
            Sanctum::actingAs($readOnly);
            $this->getJson("/api/v1/employees/{$this->employee->id}/salary-structures")->assertOk();
            $this->postJson("/api/v1/employees/{$this->employee->id}/salary-structures", [
                'effective_from' => '2026-02-01',
                'items' => [['salary_component_id' => $basic->id, 'amount' => 5000]],
            ])->assertForbidden();
        }
    }
}
