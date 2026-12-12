<?php

namespace Tests\Feature;

use App\Domains\Employees\Models\SalaryComponent;
use App\Domains\Employees\Services\SalaryStructureService;
use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Domains\Payroll\Models\PayrollPolicy;
use App\Domains\Payroll\Services\PayrollService;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SalaryComponentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportingAndExportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_support_json_pdf_and_xlsx_with_strict_rbac(): void
    {
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class, SalaryComponentSeeder::class]);

        $dept = Department::query()->where('code', 'CSOPS')->firstOrFail();
        $des = Designation::query()->where('department_id', $dept->id)->firstOrFail();
        $emp = Employee::query()->create([
            'employee_code' => 'NL-REP-1',
            'full_name' => 'Report Staff',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2026-01-01',
        ]);

        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $empUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $emp->id]);

        $basic = SalaryComponent::query()->where('code', 'BASIC')->firstOrFail();
        app(SalaryStructureService::class)->assignStructure($emp, '2026-01-01', [
            ['salary_component_id' => $basic->id, 'amount' => 3500],
        ], 'Initial', $accountant);

        $policy = PayrollPolicy::query()->create(['name' => 'Rep Policy', 'is_active' => true]);
        $payrollService = app(PayrollService::class);
        $run = $payrollService->createRun(2026, 12, '2026-12-31', $policy, 'regular', null, $accountant);
        $payrollService->calculateRun($run, $accountant);

        // HR can export HR reports (JSON, PDF, XLSX), blocked from financial reports
        Sanctum::actingAs($hr);
        $this->getJson('/api/v1/reports/employee_master')->assertOk()->assertJsonPath('count', 1);

        $pdfRes = $this->get('/api/v1/reports/employee_master?format=pdf')->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));

        $xlsxRes = $this->get('/api/v1/reports/employee_master?format=xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsxRes->headers->get('content-type'));

        $this->getJson('/api/v1/reports/monthly_payroll_summary?year=2026&month=12')->assertForbidden();
        $this->get('/api/v1/reports/department_salary_cost?year=2026&month=12&format=xlsx')->assertForbidden();

        // Accountant can access financial reports (JSON, PDF, XLSX)
        Sanctum::actingAs($accountant);
        $this->getJson('/api/v1/reports/monthly_payroll_summary?year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('count', 1);
        $this->getJson('/api/v1/reports/annual_payroll_summary?year=2026')->assertOk();
        $this->get('/api/v1/reports/department_salary_cost?year=2026&month=12&format=pdf')->assertOk();

        // Employee blocked from all management reports
        Sanctum::actingAs($empUser);
        $this->getJson('/api/v1/reports/employee_master')->assertForbidden();
        $this->getJson('/api/v1/reports/monthly_payroll_summary')->assertForbidden();
    }
}
