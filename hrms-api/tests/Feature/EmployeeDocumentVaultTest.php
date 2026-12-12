<?php

namespace Tests\Feature;

use App\Domains\Employees\Models\EmployeeDocument;
use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmployeeDocumentVaultTest extends TestCase
{
    use RefreshDatabase;

    private Employee $empA;
    private Employee $empB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private_documents');
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class]);

        $dept = Department::query()->where('code', 'DOCS')->firstOrFail();
        $des = Designation::query()->where('department_id', $dept->id)->firstOrFail();

        $this->empA = Employee::query()->create([
            'employee_code' => 'NL-DOC-1',
            'full_name' => 'Staff A',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2026-01-01',
        ]);

        $this->empB = Employee::query()->create([
            'employee_code' => 'NL-DOC-2',
            'full_name' => 'Staff B',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2026-01-02',
        ]);
    }

    public function test_hr_can_upload_replace_and_download_versioned_documents(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $upload = $this->post("/api/v1/employees/{$this->empA->id}/documents", [
            'category' => 'passport',
            'title' => 'Passport Copy',
            'expiry_date' => '2029-01-15',
            'file' => UploadedFile::fake()->create('passport_v1.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $v1Id = $upload->json('data.id');
        $v1Key = EmployeeDocument::query()->findOrFail($v1Id)->storage_key;
        Storage::disk('private_documents')->assertExists($v1Key);

        // Replace with v2
        $replace = $this->post("/api/v1/employees/{$this->empA->id}/documents/{$v1Id}/replace", [
            'title' => 'Renewed Passport Copy',
            'expiry_date' => '2034-01-15',
            'file' => UploadedFile::fake()->create('passport_v2.pdf', 150, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $v2Id = $replace->json('data.id');
        $this->assertSame(2, $replace->json('data.version'));
        $this->assertFalse(EmployeeDocument::query()->findOrFail($v1Id)->is_current);
        $this->assertTrue(EmployeeDocument::query()->findOrFail($v2Id)->is_current);

        // Current list shows 1; history list shows 2
        $this->getJson("/api/v1/employees/{$this->empA->id}/documents")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/employees/{$this->empA->id}/documents?include_history=1")->assertOk()->assertJsonCount(2, 'data');

        // Authenticated download logs audit trail
        $this->get("/api/v1/employees/{$this->empA->id}/documents/{$v2Id}/download")->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'event_type' => 'document.downloaded',
            'auditable_id' => $v2Id,
            'actor_user_id' => $hr->id,
        ]);
    }

    public function test_cross_employee_and_unauthorized_document_access_returns_403(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $docRes = $this->post("/api/v1/employees/{$this->empA->id}/documents", [
            'category' => 'emirates_id',
            'title' => 'Emirates ID',
            'file' => UploadedFile::fake()->create('eid.pdf', 80, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $docId = $docRes->json('data.id');

        $userA = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->empA->id]);
        $userB = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->empB->id]);
        $accountant = User::factory()->withRole(Role::ACCOUNTANT)->create();

        // Own access works
        Sanctum::actingAs($userA);
        $this->getJson("/api/v1/employees/{$this->empA->id}/documents")->assertOk();
        $this->get("/api/v1/employees/{$this->empA->id}/documents/{$docId}/download")->assertOk();

        // Cross-employee access blocked
        Sanctum::actingAs($userB);
        $this->getJson("/api/v1/employees/{$this->empA->id}/documents")->assertForbidden();
        $this->get("/api/v1/employees/{$this->empA->id}/documents/{$docId}/download")->assertForbidden();

        // Accountant blocked from HR private documents by default
        Sanctum::actingAs($accountant);
        $this->getJson("/api/v1/employees/{$this->empA->id}/documents")->assertForbidden();
    }

    public function test_s3_compatible_disk_document_upload_and_download(): void
    {
        Storage::fake('s3');
        config(['hrms.documents_disk' => 's3']);

        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $upload = $this->post("/api/v1/employees/{$this->empA->id}/documents", [
            'category' => 'visa',
            'title' => 'UAE Employment Visa',
            'expiry_date' => '2028-06-30',
            'file' => UploadedFile::fake()->create('uae_visa.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $docId = $upload->json('data.id');
        $doc = EmployeeDocument::query()->findOrFail($docId);

        $this->assertSame('s3', $doc->storage_disk);
        Storage::disk('s3')->assertExists($doc->storage_key);

        $this->get("/api/v1/employees/{$this->empA->id}/documents/{$docId}/download")->assertOk();
    }
}
