<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $salesDept;
    private Department $opsDept;
    private Designation $salesExec;
    private Designation $opsExec;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class]);

        $this->salesDept = Department::query()->where('code', 'SALES')->firstOrFail();
        $this->opsDept = Department::query()->where('code', 'CSOPS')->firstOrFail();
        $this->salesExec = Designation::query()->where('department_id', $this->salesDept->id)->where('title', 'Sales Executive')->firstOrFail();
        $this->opsExec = Designation::query()->where('department_id', $this->opsDept->id)->where('title', 'Operations Executive')->firstOrFail();
    }

    public function test_hr_can_create_update_and_change_status_with_employment_history(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $createRes = $this->postJson('/api/v1/employees', [
            'employee_code' => 'NL-0101',
            'biometric_pin' => '101',
            'full_name' => 'Tariq Al Mansoori',
            'department_id' => $this->salesDept->id,
            'designation_id' => $this->salesExec->id,
            'employment_type' => 'permanent',
            'date_of_joining' => '2026-01-15',
            'passport_number' => 'P998877',
            'passport_expiry' => '2028-05-20',
            'visa_type' => 'Employment',
            'visa_expiry' => '2028-01-14',
            'emirates_id_number' => '784-1990-1234567-1',
            'emirates_id_expiry' => '2028-01-14',
            'bank_name' => 'Emirates NBD',
            'iban' => 'AE070331234567890123456',
        ])->assertCreated();

        $empId = $createRes->json('data.id');

        $this->assertDatabaseHas('employee_employment_history', [
            'employee_id' => $empId,
            'change_type' => 'hired',
            'department_id' => $this->salesDept->id,
        ]);

        // Transfer department
        $this->patchJson("/api/v1/employees/{$empId}", [
            'department_id' => $this->opsDept->id,
            'designation_id' => $this->opsExec->id,
            'effective_from' => '2026-06-01',
        ])->assertOk();

        $this->assertSame(2, Employee::query()->findOrFail($empId)->employmentHistory()->count());

        // Resign without deleting historical record
        $this->patchJson("/api/v1/employees/{$empId}/status", [
            'employment_status' => 'resigned',
            'last_working_day' => '2026-12-31',
            'notes' => 'Resignation accepted',
        ])->assertOk()
            ->assertJsonPath('data.employment_status', 'resigned');

        $this->assertDatabaseHas('employees', [
            'id' => $empId,
            'employment_status' => 'resigned',
        ]);
    }

    public function test_circular_reporting_manager_is_rejected(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $empA = Employee::query()->create([
            'employee_code' => 'NL-A1',
            'full_name' => 'Manager A',
            'department_id' => $this->opsDept->id,
            'designation_id' => $this->opsExec->id,
            'date_of_joining' => '2025-01-01',
        ]);

        $empB = Employee::query()->create([
            'employee_code' => 'NL-B1',
            'full_name' => 'Report B',
            'department_id' => $this->opsDept->id,
            'designation_id' => $this->opsExec->id,
            'reporting_manager_id' => $empA->id,
            'date_of_joining' => '2025-02-01',
        ]);

        // Self-cycle
        $this->patchJson("/api/v1/employees/{$empA->id}", [
            'reporting_manager_id' => $empA->id,
        ])->assertStatus(422);

        // Indirect cycle A -> B -> A
        $this->patchJson("/api/v1/employees/{$empA->id}", [
            'reporting_manager_id' => $empB->id,
        ])->assertStatus(422);
    }

    public function test_team_and_self_scoping_enforced_across_roles(): void
    {
        $managerEmp = Employee::query()->create([
            'employee_code' => 'NL-M1',
            'full_name' => 'Ops Manager',
            'department_id' => $this->opsDept->id,
            'designation_id' => $this->opsExec->id,
            'date_of_joining' => '2025-01-01',
        ]);

        $teamEmp = Employee::query()->create([
            'employee_code' => 'NL-T1',
            'full_name' => 'Team Member',
            'department_id' => $this->opsDept->id,
            'designation_id' => $this->opsExec->id,
            'reporting_manager_id' => $managerEmp->id,
            'date_of_joining' => '2025-03-01',
        ]);

        $otherEmp = Employee::query()->create([
            'employee_code' => 'NL-S1',
            'full_name' => 'Sales Rep',
            'department_id' => $this->salesDept->id,
            'designation_id' => $this->salesExec->id,
            'date_of_joining' => '2025-04-01',
        ]);

        $deptMgrUser = User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create(['employee_id' => $managerEmp->id]);
        $teamUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $teamEmp->id]);

        // Dept manager sees manager + direct report only, 403 on otherEmp
        Sanctum::actingAs($deptMgrUser);
        $listRes = $this->getJson('/api/v1/employees')->assertOk();
        $codes = collect($listRes->json('data'))->pluck('employee_code')->all();
        $this->assertEqualsCanonicalizing(['NL-M1', 'NL-T1'], $codes);
        $this->getJson("/api/v1/employees/{$teamEmp->id}")->assertOk();
        $this->getJson("/api/v1/employees/{$otherEmp->id}")->assertForbidden();
        $this->postJson('/api/v1/employees', [])->assertForbidden();

        // Employee sees only self, 403 on colleagues
        Sanctum::actingAs($teamUser);
        $empList = $this->getJson('/api/v1/employees')->assertOk();
        $this->assertSame(['NL-T1'], collect($empList->json('data'))->pluck('employee_code')->all());
        $this->getJson("/api/v1/employees/{$otherEmp->id}")->assertForbidden();
    }

    public function test_csv_import_creates_employees_atomically_and_rejects_bad_batches(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $goodCsv = "employee_code,biometric_pin,full_name,department_code,designation_title,date_of_joining\n"
            ."NL-501,5501,Driver One,TRANS,Driver,2026-02-01\n"
            ."NL-502,5502,Forklift Two,WHSE,Warehouse Forklift Operator,2026-02-02\n";

        $this->post('/api/v1/employees/import-csv', [
            'file' => UploadedFile::fake()->createWithContent('employees.csv', $goodCsv),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.imported_count', 2);

        $this->assertDatabaseHas('employees', ['employee_code' => 'NL-502', 'biometric_pin' => '5502']);

        // Bad batch with 1 valid row and 1 invalid department should roll back completely
        $badCsv = "employee_code,full_name,department_code,designation_title,date_of_joining\n"
            ."NL-503,Should Rollback,TRANS,Driver,2026-02-03\n"
            ."NL-504,Bad Dept,NOPE,Driver,2026-02-04\n";

        $this->post('/api/v1/employees/import-csv', [
            'file' => UploadedFile::fake()->createWithContent('bad.csv', $badCsv),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertDatabaseMissing('employees', ['employee_code' => 'NL-503']);
    }

    public function test_admin_can_filter_unlinked_employees_and_create_employee_login(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN)->create();
        $empRoleId = Role::query()->where('name', Role::EMPLOYEE)->value('id');

        $emp = Employee::query()->create([
            'employee_code' => 'NL-USR-1',
            'full_name' => 'Portal User Staff',
            'department_id' => $this->salesDept->id,
            'designation_id' => $this->salesExec->id,
            'date_of_joining' => '2026-01-01',
            'email' => 'portal.staff@naverline.ae',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/employees?unlinked_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson('/api/v1/users', [
            'username' => 'nl-usr-1',
            'name' => 'Portal User Staff',
            'email' => 'portal.staff@naverline.ae',
            'password' => 'NaverLine@2026',
            'role_id' => $empRoleId,
            'employee_id' => $emp->id,
        ])->assertCreated();

        $this->getJson('/api/v1/employees?unlinked_only=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_case_insensitive_search_promotion_and_salary_component_crud(): void
    {
        $admin = User::factory()->withRole(Role::ADMIN)->create();
        $this->seed(\Database\Seeders\SalaryComponentSeeder::class);

        Sanctum::actingAs($admin);

        $empRes = $this->postJson('/api/v1/employees', [
            'employee_code' => 'NL-SRCH-1',
            'full_name' => 'Zayd Al Mansoori',
            'department_id' => $this->salesDept->id,
            'designation_id' => $this->salesExec->id,
            'date_of_joining' => '2026-01-01',
            'email' => 'contact@company.ae',
        ])->assertCreated();
        $emp = Employee::query()->findOrFail($empRes->json('data.id'));

        // Lowercase query must match capitalized full_name regardless of email
        $this->getJson('/api/v1/employees?search=zayd')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee_code', 'NL-SRCH-1');

        // Promotion updates designation and logs history with effective_from
        $this->patchJson("/api/v1/employees/{$emp->id}", [
            'department_id' => $this->opsDept->id,
            'designation_id' => $this->opsExec->id,
            'effective_from' => '2026-07-01',
            'change_notes' => 'Promoted to Operations Executive',
        ])->assertOk()->assertJsonPath('data.designation.id', $this->opsExec->id);

        $this->assertDatabaseHas('employee_employment_history', [
            'employee_id' => $emp->id,
            'designation_id' => $this->opsExec->id,
            'notes' => 'Promoted to Operations Executive',
        ]);

        // Custom salary component create + delete
        $compRes = $this->postJson('/api/v1/salary-components', [
            'name' => 'Medical Allowance',
            'component_type' => 'earning',
        ])->assertCreated();

        $compId = $compRes->json('data.id');
        $this->deleteJson("/api/v1/salary-components/{$compId}")->assertOk();
        $this->assertDatabaseMissing('salary_components', ['id' => $compId]);

        // BioTime PIN search & descriptive conflict error
        $second = Employee::query()->create([
            'employee_code' => 'NL-CASE-2',
            'biometric_pin' => '7712',
            'full_name' => 'Reshmi Existing',
            'department_id' => $this->salesDept->id,
            'designation_id' => $this->salesExec->id,
            'date_of_joining' => '2026-01-01',
        ]);

        $this->getJson('/api/v1/employees?search=7712')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee_code', 'NL-CASE-2');

        $this->patchJson("/api/v1/employees/{$emp->id}", [
            'biometric_pin' => '7712',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['biometric_pin']);
        $this->assertNotNull($second->id);

        // Date of joining update is strictly restricted to Admin
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);
        $this->patchJson("/api/v1/employees/{$emp->id}", [
            'date_of_joining' => '2024-05-15',
        ])->assertForbidden();

        // Non-admin can still update allowed fields even if unchanged date_of_joining is omitted
        $this->patchJson("/api/v1/employees/{$emp->id}", [
            'phone' => '0501234567',
        ])->assertOk();

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/employees/{$emp->id}", [
            'date_of_joining' => '2024-05-15',
        ])->assertOk();

        $this->assertSame('2024-05-15', $emp->fresh()->date_of_joining->toDateString());
        $this->assertDatabaseHas('employee_employment_history', [
            'employee_id' => $emp->id,
            'change_type' => 'hired',
            'effective_from' => '2024-05-15 00:00:00',
        ]);

        // Residential address & emergency contact persist on create and update
        $contactCreate = $this->postJson('/api/v1/employees', [
            'employee_code' => 'NL-EC-1',
            'full_name' => 'Amina Hassan',
            'department_id' => $this->salesDept->id,
            'designation_id' => $this->salesExec->id,
            'date_of_joining' => '2026-02-01',
            'residential_address' => 'Al Barsha 1, Dubai, UAE',
            'emergency_contact_name' => 'Omar Hassan',
            'emergency_contact_phone' => '+971501112233',
        ])->assertCreated()
            ->assertJsonPath('data.residential_address', 'Al Barsha 1, Dubai, UAE')
            ->assertJsonPath('data.emergency_contact_name', 'Omar Hassan')
            ->assertJsonPath('data.emergency_contact_phone', '+971501112233');

        $contactEmpId = $contactCreate->json('data.id');
        $this->patchJson("/api/v1/employees/{$contactEmpId}", [
            'residential_address' => 'Business Bay, Dubai, UAE',
            'emergency_contact_name' => 'Layla Hassan',
            'emergency_contact_phone' => '+971509998877',
        ])->assertOk()
            ->assertJsonPath('data.residential_address', 'Business Bay, Dubai, UAE')
            ->assertJsonPath('data.emergency_contact_name', 'Layla Hassan')
            ->assertJsonPath('data.emergency_contact_phone', '+971509998877');

        $this->assertDatabaseHas('employees', [
            'id' => $contactEmpId,
            'residential_address' => 'Business Bay, Dubai, UAE',
            'emergency_contact_name' => 'Layla Hassan',
            'emergency_contact_phone' => '+971509998877',
        ]);

        // Employee ID / number can be edited, trims whitespace, rejects duplicates and empty values
        $this->patchJson("/api/v1/employees/{$contactEmpId}", [
            'employee_code' => '  NL-EC-2  ',
        ])->assertOk()
            ->assertJsonPath('data.employee_code', 'NL-EC-2');

        // Saving the same employee's own code still passes
        $this->patchJson("/api/v1/employees/{$contactEmpId}", [
            'employee_code' => 'NL-EC-2',
        ])->assertOk();

        // Duplicate employee_code belonging to another employee returns descriptive 422
        $dupRes = $this->patchJson("/api/v1/employees/{$contactEmpId}", [
            'employee_code' => 'NL-CASE-2',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['employee_code']);
        $this->assertStringContainsString('Reshmi Existing', (string) $dupRes->json('errors.employee_code.0'));

        // Empty/whitespace-only employee_code is rejected
        $this->patchJson("/api/v1/employees/{$contactEmpId}", [
            'employee_code' => '   ',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['employee_code']);

        // Updated employee_code persists in DB and previous value is free
        $this->assertDatabaseHas('employees', [
            'id' => $contactEmpId,
            'employee_code' => 'NL-EC-2',
        ]);
    }
}
