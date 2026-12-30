<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\Role;
use App\Domains\Leave\Models\LeaveType;
use App\Domains\Leave\Services\LeaveService;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpiryAlertsRecruitmentPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;
    private Designation $designation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolePermissionSeeder::class,
            OrganizationSeeder::class,
            AttendanceSeeder::class,
            LeaveTypeSeeder::class,
        ]);

        $this->dept = Department::query()->where('code', 'CSOPS')->firstOrFail();
        $this->designation = Designation::query()->where('department_id', $this->dept->id)->firstOrFail();
    }

    public function test_expiry_alerts_scan_acknowledge_and_dashboard_leave_balances(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $today = CarbonImmutable::parse(DubaiTime::todayDate(), DubaiTime::timezone());

        $emp = Employee::query()->create([
            'employee_code' => 'NL-EXP-1',
            'full_name' => 'Expiring Doc Staff',
            'department_id' => $this->dept->id,
            'designation_id' => $this->designation->id,
            'date_of_joining' => '2025-01-01',
            'passport_number' => 'P998877',
            'passport_expiry' => $today->addDays(20)->toDateString(),
            'visa_type' => 'Employment',
            'visa_expiry' => $today->addDays(5)->toDateString(),
        ]);

        $empUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $emp->id]);

        // Post 15.00 annual leave opening balance
        $annual = LeaveType::query()->where('code', 'annual')->firstOrFail();
        app(LeaveService::class)->postLedgerEntry($emp->id, $annual->id, $today->year, 'opening', '15.00', 'Opening', $hr);

        Sanctum::actingAs($hr);

        $scan1 = $this->postJson('/api/v1/reports/expiry-alerts/scan')->assertOk();
        $this->assertSame(2, $scan1->json('data.alerts_created'));

        // Idempotent second scan creates 0 duplicate alerts
        $scan2 = $this->postJson('/api/v1/reports/expiry-alerts/scan')->assertOk();
        $this->assertSame(0, $scan2->json('data.alerts_created'));

        $alerts = $this->getJson('/api/v1/reports/expiry-alerts')->assertOk();
        $this->assertSame(2, $alerts->json('unread_count'));

        $firstAlertId = $alerts->json('data.0.id');
        $this->postJson("/api/v1/reports/expiry-alerts/{$firstAlertId}/acknowledge")
            ->assertOk()
            ->assertJsonPath('data.status', 'acknowledged');

        $hrDash = $this->getJson('/api/v1/dashboard/summary')->assertOk();
        $this->assertSame(1, $hrDash->json('data.expiry_alerts_unread'));
        $this->assertSame('15.00', $hrDash->json('data.leave_balance_overview.total_remaining_annual_days'));

        // Employee dashboard includes own leave balances and zero unauthorized alerts
        Sanctum::actingAs($empUser);
        $empDash = $this->getJson('/api/v1/dashboard/summary')->assertOk();
        $this->assertNotEmpty($empDash->json('data.my_leave_balances'));
        $this->assertNull($empDash->json('data.expiry_alerts_unread'));
    }

    public function test_recruitment_pipeline_converts_hired_candidate_to_employee(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $empUser = User::factory()->withRole(Role::EMPLOYEE)->create();

        Sanctum::actingAs($empUser);
        $this->getJson('/api/v1/recruitment/openings')->assertForbidden();

        Sanctum::actingAs($hr);
        $openingRes = $this->postJson('/api/v1/recruitment/openings', [
            'code' => 'REQ-OPS-01',
            'title' => 'Operations Coordinator',
            'department_id' => $this->dept->id,
            'designation_id' => $this->designation->id,
            'headcount' => 2,
        ])->assertCreated();

        $candRes = $this->postJson('/api/v1/recruitment/candidates', [
            'job_opening_id' => $openingRes->json('data.id'),
            'full_name' => 'Samir Haddad',
            'email' => 'samir@example.com',
            'phone' => '+971501234567',
            'expected_salary_aed' => 5500,
        ])->assertCreated();

        $candId = $candRes->json('data.id');
        $this->patchJson("/api/v1/recruitment/candidates/{$candId}", ['stage' => 'interview'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'interview');

        $hireRes = $this->postJson("/api/v1/recruitment/candidates/{$candId}/hire", [
            'employee_code' => 'NL-REC-99',
            'date_of_joining' => '2026-12-20',
        ])->assertCreated();

        $this->assertSame('hired', $hireRes->json('data.candidate.stage'));
        $this->assertSame('NL-REC-99', $hireRes->json('data.employee.employee_code'));
        $this->assertDatabaseHas('employees', ['employee_code' => 'NL-REC-99', 'full_name' => 'Samir Haddad']);
    }

    public function test_performance_appraisal_self_and_manager_workflow(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        $managerEmp = Employee::query()->create([
            'employee_code' => 'NL-MGR-1',
            'full_name' => 'Ops Lead',
            'department_id' => $this->dept->id,
            'designation_id' => $this->designation->id,
            'date_of_joining' => '2024-01-01',
        ]);
        $managerUser = User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create(['employee_id' => $managerEmp->id]);

        $staffEmp = Employee::query()->create([
            'employee_code' => 'NL-STF-1',
            'full_name' => 'Coordinator Staff',
            'department_id' => $this->dept->id,
            'designation_id' => $this->designation->id,
            'reporting_manager_id' => $managerEmp->id,
            'date_of_joining' => '2025-01-01',
        ]);
        $staffUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $staffEmp->id]);

        Sanctum::actingAs($hr);
        $cycleRes = $this->postJson('/api/v1/appraisals/cycles', [
            'name' => 'FY 2026 Annual Review',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
        ])->assertCreated();

        $cycleId = $cycleRes->json('data.id');
        $initRes = $this->postJson("/api/v1/appraisals/cycles/{$cycleId}/initialize", [
            'employee_ids' => [$staffEmp->id],
            'goals_summary' => 'Maintain >98% customs SLA.',
        ])->assertOk();
        $this->assertSame(1, $initRes->json('data.created'));

        // Staff submits self-review
        Sanctum::actingAs($staffUser);
        $listRes = $this->getJson('/api/v1/appraisals')->assertOk();
        $appraisalId = $listRes->json('data.0.id');

        $this->postJson("/api/v1/appraisals/{$appraisalId}/self-submit", [
            'self_rating' => 4,
            'self_comments' => 'Met shipment turnarounds all year.',
        ])->assertOk()->assertJsonPath('data.status', 'pending_review');

        // Staff cannot complete own manager review
        $this->postJson("/api/v1/appraisals/{$appraisalId}/manager-review", [
            'manager_rating' => 5,
            'manager_feedback' => 'Self-approved',
        ])->assertForbidden();

        // Reporting manager reviews and completes
        Sanctum::actingAs($managerUser);
        $this->postJson("/api/v1/appraisals/{$appraisalId}/manager-review", [
            'manager_rating' => 5,
            'manager_feedback' => 'Consistent execution and zero delays.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.overall_score', '4.50');

        // HR downloads appraisal report as PDF and XLSX; employee forbidden
        Sanctum::actingAs($hr);
        $pdfRes = $this->get('/api/v1/reports/performance_appraisals?year=2026&format=pdf')->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
        $xlsxRes = $this->get('/api/v1/reports/performance_appraisals?year=2026&format=xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsxRes->headers->get('content-type'));

        Sanctum::actingAs($staffUser);
        $this->get('/api/v1/reports/performance_appraisals?year=2026&format=pdf')->assertForbidden();
    }

    public function test_biotime_json_push_endpoint_ingests_and_deduplicates_punches(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Employee::query()->create([
            'employee_code' => 'NL-BIO-1',
            'biometric_pin' => '1001',
            'full_name' => 'Biometric Driver',
            'department_id' => $this->dept->id,
            'designation_id' => $this->designation->id,
            'date_of_joining' => '2026-01-01',
        ]);

        Sanctum::actingAs($hr);
        $payload = [
            'punches' => [
                ['pin_or_code' => '1001', 'punch_time_dubai' => '2026-12-10 08:55:00', 'device_sn' => 'SA40-DXB-01', 'punch_state' => 'in'],
                ['pin_or_code' => '1001', 'punch_time_dubai' => '2026-12-10 18:15:00', 'device_sn' => 'SA40-DXB-01', 'punch_state' => 'out'],
            ],
        ];

        $res1 = $this->postJson('/api/v1/attendance/biotime-push', $payload)->assertCreated();
        $this->assertSame(2, $res1->json('data.sync_log.records_inserted'));
        $this->assertSame(1, $res1->json('data.days_processed'));

        // Re-sending same batch deduplicates punches cleanly
        $res2 = $this->postJson('/api/v1/attendance/biotime-push', $payload)->assertCreated();
        $this->assertSame(0, $res2->json('data.sync_log.records_inserted'));
        $this->assertSame(2, $res2->json('data.sync_log.records_duplicate'));
    }

    public function test_duplicate_candidate_is_rejected_for_same_job_opening(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $openingRes = $this->postJson('/api/v1/recruitment/openings', [
            'code' => 'REQ-DUP-1',
            'title' => 'Operations Coordinator',
            'department_id' => $this->dept->id,
            'designation_id' => $this->designation->id,
            'headcount' => 1,
        ])->assertCreated();

        $openingId = $openingRes->json('data.id');

        $this->postJson('/api/v1/recruitment/candidates', [
            'job_opening_id' => $openingId,
            'full_name' => 'Fathima Noor',
            'email' => 'fathima@example.com',
            'phone' => '+919876543210',
        ])->assertCreated();

        // Duplicate name + email (case-insensitive) for same opening must fail with 422
        $this->postJson('/api/v1/recruitment/candidates', [
            'job_opening_id' => $openingId,
            'full_name' => 'fathima noor',
            'email' => 'FATHIMA@example.com',
            'phone' => '+919876543210',
        ])->assertStatus(422)
            ->assertJsonPath('message', "Candidate 'fathima noor' is already added to this job opening.");

        // Same name with no email/phone: first allowed, second rejected
        $this->postJson('/api/v1/recruitment/candidates', [
            'job_opening_id' => $openingId,
            'full_name' => 'Arjun Menon',
        ])->assertCreated();

        $this->postJson('/api/v1/recruitment/candidates', [
            'job_opening_id' => $openingId,
            'full_name' => 'Arjun Menon',
        ])->assertStatus(422);
    }
}
