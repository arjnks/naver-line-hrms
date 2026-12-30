<?php

namespace Tests\Feature;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Attendance\Models\BiometricRawPunch;
use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $opsDept;
    private Department $whseDept;
    private Employee $opsEmp;
    private Employee $whseEmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class, AttendanceSeeder::class]);

        $this->opsDept = Department::query()->where('code', 'CSOPS')->firstOrFail();
        $this->whseDept = Department::query()->where('code', 'WHSE')->firstOrFail();
        $opsDes = Designation::query()->where('department_id', $this->opsDept->id)->firstOrFail();
        $whseDes = Designation::query()->where('department_id', $this->whseDept->id)->firstOrFail();

        $this->opsEmp = Employee::query()->create([
            'employee_code' => 'NL-OPS-1',
            'biometric_pin' => '1001',
            'full_name' => 'Amina Ops',
            'department_id' => $this->opsDept->id,
            'designation_id' => $opsDes->id,
            'date_of_joining' => '2026-01-01',
        ]);

        $this->whseEmp = Employee::query()->create([
            'employee_code' => 'NL-WH-1',
            'biometric_pin' => '2001',
            'full_name' => 'Bilal Warehouse',
            'department_id' => $this->whseDept->id,
            'designation_id' => $whseDes->id,
            'date_of_joining' => '2026-01-01',
        ]);
    }

    public function test_configurable_shift_computes_late_worked_and_overtime_and_overnight_shift(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        // Create Ops day shift (09:00 - 18:00, 15m grace)
        $this->postJson('/api/v1/attendance/shifts', [
            'name' => 'Ops Day Shift',
            'department_id' => $this->opsDept->id,
            'start_time' => '09:00',
            'end_time' => '18:00',
            'grace_late_minutes' => 15,
            'grace_early_minutes' => 0,
            'weekly_off_days' => ['sunday'],
        ])->assertCreated();

        // Check in 09:20 (20m late > 15m grace), Check out 19:00 (60m OT)
        $res = $this->postJson('/api/v1/attendance/daily', [
            'employee_id' => $this->opsEmp->id,
            'attendance_date' => '2026-12-10',
            'check_in_dubai' => '09:20',
            'check_out_dubai' => '19:00',
        ])->assertCreated();

        $this->assertSame(580, $res->json('data.worked_minutes'));
        $this->assertSame(20, $res->json('data.late_minutes'));
        $this->assertSame(60, $res->json('data.overtime_minutes'));
        $this->assertSame('late', $res->json('data.status'));

        // Overnight Warehouse shift (22:00 - 06:00)
        $this->postJson('/api/v1/attendance/shifts', [
            'name' => 'Warehouse Night Shift',
            'department_id' => $this->whseDept->id,
            'start_time' => '22:00',
            'end_time' => '06:00',
            'is_overnight' => true,
            'grace_late_minutes' => 10,
            'weekly_off_days' => ['sunday'],
        ])->assertCreated();

        $nightRes = $this->postJson('/api/v1/attendance/daily', [
            'employee_id' => $this->whseEmp->id,
            'attendance_date' => '2026-12-10',
            'check_in_dubai' => '22:00',
            'check_out_dubai' => '06:30',
        ])->assertCreated();

        $this->assertSame(510, $nightRes->json('data.worked_minutes'));
        $this->assertSame(30, $nightRes->json('data.overtime_minutes'));
        $this->assertSame('present', $nightRes->json('data.status'));
    }

    public function test_correction_approval_locks_record_and_reject_requires_notes(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $this->postJson('/api/v1/attendance/shifts', [
            'name' => 'Default Shift',
            'start_time' => '09:00',
            'end_time' => '18:00',
            'weekly_off_days' => ['sunday'],
            'is_default' => true,
        ])->assertCreated();

        $daily = $this->postJson('/api/v1/attendance/daily', [
            'employee_id' => $this->opsEmp->id,
            'attendance_date' => '2026-12-11',
            'check_in_dubai' => '09:45',
            'check_out_dubai' => '18:00',
        ])->assertCreated();

        $recordId = $daily->json('data.id');

        $corrRes = $this->postJson('/api/v1/attendance/corrections', [
            'attendance_daily_record_id' => $recordId,
            'check_in_dubai' => '09:00',
            'check_out_dubai' => '18:00',
            'reason' => 'Client port visit before office check-in',
        ])->assertCreated();

        $corrId = $corrRes->json('data.id');

        // Reject without notes fails
        $this->postJson("/api/v1/attendance/corrections/{$corrId}/review", [
            'decision' => 'rejected',
        ])->assertStatus(422);

        // Approve locks record and updates times
        $this->postJson("/api/v1/attendance/corrections/{$corrId}/review", [
            'decision' => 'approved',
            'review_notes' => 'Verified with Ops Manager',
        ])->assertOk();

        $updatedRecord = AttendanceDailyRecord::query()->findOrFail($recordId);
        $this->assertTrue($updatedRecord->is_locked);
        $this->assertSame('present', $updatedRecord->status);
        $this->assertSame(0, $updatedRecord->late_minutes);

        // Direct edit on locked record blocked
        $this->postJson('/api/v1/attendance/daily', [
            'employee_id' => $this->opsEmp->id,
            'attendance_date' => '2026-12-11',
            'check_in_dubai' => '10:00',
        ])->assertStatus(422);
    }

    public function test_csv_punch_import_deduplicates_double_taps_and_preserves_raw_punches(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $csv = "pin_or_code,punch_time_dubai,device_sn,punch_state\n"
            ."1001,2026-12-09 08:55:00,SA40-DXB-1,check_in\n"
            ."1001,2026-12-09 08:56:00,SA40-DXB-1,check_in\n"
            ."1001,2026-12-09 18:05:00,SA40-DXB-1,check_out\n"
            ."2001,2026-12-09 09:05:00,SA40-DXB-1,check_in\n";

        $firstImport = $this->post('/api/v1/attendance/import-punches-csv', [
            'file' => UploadedFile::fake()->createWithContent('punches.csv', $csv),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(4, $firstImport->json('data.sync_log.records_inserted'));
        $this->assertSame(0, $firstImport->json('data.sync_log.records_duplicate'));

        // Double tap 08:56 marked ignored_duplicate
        $this->assertSame(1, BiometricRawPunch::query()->where('processing_status', 'ignored_duplicate')->count());

        // Single punch for 2001 marked incomplete
        $whseDaily = AttendanceDailyRecord::query()
            ->where('employee_id', $this->whseEmp->id)
            ->whereDate('attendance_date', '2026-12-09')
            ->firstOrFail();
        $this->assertSame('incomplete', $whseDaily->status);

        // Re-importing same CSV skips all 4 duplicates
        $secondImport = $this->post('/api/v1/attendance/import-punches-csv', [
            'file' => UploadedFile::fake()->createWithContent('punches.csv', $csv),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(0, $secondImport->json('data.sync_log.records_inserted'));
        $this->assertSame(4, $secondImport->json('data.sync_log.records_duplicate'));
    }

    public function test_attendance_rbac_scoping_and_monthly_summary(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $this->postJson('/api/v1/attendance/daily', [
            'employee_id' => $this->opsEmp->id,
            'attendance_date' => '2026-12-08',
            'check_in_dubai' => '09:00',
            'check_out_dubai' => '17:00',
        ])->assertCreated();

        $opsUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->opsEmp->id]);
        $whseUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->whseEmp->id]);

        // Employee sees only own monthly summary & cannot record/approve attendance
        Sanctum::actingAs($opsUser);
        $summary = $this->getJson('/api/v1/attendance/monthly-summary?year=2026&month=12')->assertOk();
        $this->assertCount(1, $summary->json('data'));
        $this->assertSame(480, $summary->json('data.0.total_worked_minutes'));

        $this->postJson('/api/v1/attendance/daily', [])->assertForbidden();
        $this->getJson('/api/v1/attendance/sync-logs')->assertForbidden();

        // Whse employee sees 0 records for opsEmp
        Sanctum::actingAs($whseUser);
        $whseDaily = $this->getJson('/api/v1/attendance/daily')->assertOk();
        $this->assertCount(0, $whseDaily->json('data'));
    }

    public function test_biotime_relay_poll_push_refresh_request_and_token_lifecycle(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        // Issue relay token and verify sync-logs reflects offline before first heartbeat
        $tokenRes = $this->postJson('/api/v1/attendance/biotime-relay/token')
            ->assertOk()
            ->assertJsonPath('data.default_since_date', '2026-12-01');
        $this->assertNotEmpty($tokenRes->json('data.token'));

        // Initial poll triggers initial backfill from 2026-12-01 and marks relay online
        $poll = $this->getJson('/api/v1/attendance/biotime-relay/poll?agent_host=DXB-BIOTIME-PC&device_sn=JJA1235101746')
            ->assertOk()
            ->assertJsonPath('data.should_sync_now', true)
            ->assertJsonPath('data.mode', 'initial')
            ->assertJsonPath('data.sync_since_date', '2026-12-01');

        $this->getJson('/api/v1/attendance/sync-logs')
            ->assertOk()
            ->assertJsonPath('biotime_live_agent_status', 'online')
            ->assertJsonPath('relay.agent_host', 'DXB-BIOTIME-PC');

        // Push punches (both Check In states as sent by BioPro SA40)
        $push = $this->postJson('/api/v1/attendance/biotime-push', [
            'punches' => [
                [
                    'external_id' => '501',
                    'pin_or_code' => '1001',
                    'punch_time_dubai' => '2026-12-10 08:55:00',
                    'device_sn' => 'JJA1235101746',
                    'punch_state' => 'check in',
                ],
                [
                    'external_id' => '502',
                    'pin_or_code' => '1001',
                    'punch_time_dubai' => '2026-12-10 18:05:00',
                    'device_sn' => 'JJA1235101746',
                    'punch_state' => 'check in',
                ],
            ],
        ])->assertCreated();

        $this->assertSame(2, $push->json('data.sync_log.records_inserted'));
        $daily = AttendanceDailyRecord::query()
            ->where('employee_id', $this->opsEmp->id)
            ->whereDate('attendance_date', '2026-12-10')
            ->firstOrFail();
        $this->assertSame('biometric', $daily->source);
        $this->assertSame('501', BiometricRawPunch::query()->where('external_punch_id', '501')->value('external_punch_id'));

        // Polling again right away says idle
        $this->getJson('/api/v1/attendance/biotime-relay/poll')
            ->assertOk()
            ->assertJsonPath('data.should_sync_now', false)
            ->assertJsonPath('data.reason', 'idle');

        // HR clicks Refresh BioTime Now -> poll flips should_sync_now true with request_id
        $reqRes = $this->postJson('/api/v1/attendance/biotime-sync-request')
            ->assertOk()
            ->assertJsonPath('data.pending_request.status', 'pending');
        $requestId = $reqRes->json('data.pending_request.id');

        $pollManual = $this->getJson('/api/v1/attendance/biotime-relay/poll')
            ->assertOk()
            ->assertJsonPath('data.should_sync_now', true)
            ->assertJsonPath('data.reason', 'manual_refresh')
            ->assertJsonPath('data.request_id', $requestId);

        $this->assertSame($requestId, $pollManual->json('data.request_id'));

        // Relay marks completion
        $this->postJson('/api/v1/attendance/biotime-relay/complete', [
            'request_id' => $requestId,
            'received' => 2,
            'inserted' => 0,
            'duplicates' => 2,
            'days_processed' => 0,
            'unmapped_pins' => [],
        ])->assertOk()->assertJsonPath('data.pending_request.status', 'completed');

        // Unmapped punches wait in biometric_raw_punches and auto-process when PIN is mapped on employee
        $this->postJson('/api/v1/attendance/biotime-push', [
            'punches' => [
                [
                    'external_id' => '601',
                    'pin_or_code' => '9999',
                    'punch_time_dubai' => '2026-12-11 08:50:00',
                    'device_sn' => 'JJA1235101746',
                    'punch_state' => 'check in',
                ],
                [
                    'external_id' => '602',
                    'pin_or_code' => '9999',
                    'punch_time_dubai' => '2026-12-11 18:10:00',
                    'device_sn' => 'JJA1235101746',
                    'punch_state' => 'check in',
                ],
            ],
        ])->assertCreated()->assertJsonPath('data.days_processed', 0);

        $this->getJson('/api/v1/attendance/sync-logs')
            ->assertOk()
            ->assertJsonPath('unmapped_pins.0.biometric_pin', '9999')
            ->assertJsonPath('unmapped_pins.0.punch_count', 2);

        $this->patchJson("/api/v1/employees/{$this->whseEmp->id}", [
            'biometric_pin' => '9999',
        ])->assertOk();

        $this->getJson('/api/v1/attendance/sync-logs')
            ->assertOk()
            ->assertJsonCount(0, 'unmapped_pins');

        $reprocessedDaily = AttendanceDailyRecord::query()
            ->where('employee_id', $this->whseEmp->id)
            ->whereDate('attendance_date', '2026-12-11')
            ->firstOrFail();
        $this->assertSame('biometric', $reprocessedDaily->source);
        $this->assertSame(560, $reprocessedDaily->worked_minutes);

        // Search filter on daily records matches employee name or BioTime PIN
        $this->getJson('/api/v1/attendance/daily?search=9999')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee.id', $this->whseEmp->id);

        // Changing a wrongly assigned PIN (e.g. 9999 -> 8888) releases old punches & cleans stale daily row
        $this->patchJson("/api/v1/employees/{$this->whseEmp->id}", [
            'biometric_pin' => '8888',
        ])->assertOk();

        $this->assertDatabaseMissing('attendance_daily_records', [
            'employee_id' => $this->whseEmp->id,
            'attendance_date' => '2026-12-11',
        ]);

        // Assigning released PIN 9999 to another employee attaches those historical punches automatically
        $this->patchJson("/api/v1/employees/{$this->opsEmp->id}", [
            'biometric_pin' => '9999',
        ])->assertOk();

        $reassigned = AttendanceDailyRecord::query()
            ->where('employee_id', $this->opsEmp->id)
            ->whereDate('attendance_date', '2026-12-11')
            ->firstOrFail();
        $this->assertSame('biometric', $reassigned->source);
        $this->assertSame(560, $reassigned->worked_minutes);
    }

    public function test_daily_attendance_csv_export_respects_filters_and_permissions(): void
    {
        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        $this->postJson('/api/v1/attendance/daily', [
            'employee_id' => $this->opsEmp->id,
            'attendance_date' => '2026-12-15',
            'check_in_dubai' => '09:00',
            'check_out_dubai' => '18:00',
            'status' => 'present',
        ])->assertCreated();

        $this->postJson('/api/v1/attendance/daily', [
            'employee_id' => $this->whseEmp->id,
            'attendance_date' => '2026-12-16',
            'check_in_dubai' => '09:00',
            'check_out_dubai' => '17:00',
            'status' => 'present',
        ])->assertCreated();

        $res = $this->get('/api/v1/attendance/daily/export?date_from=2026-12-15&date_to=2026-12-15')
            ->assertOk();

        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));
        $csv = $res->streamedContent();
        $this->assertStringContainsString('Employee ID', $csv);
        $this->assertStringContainsString($this->opsEmp->employee_code, $csv);
        $this->assertStringNotContainsString($this->whseEmp->employee_code, $csv);

        // Employee can only export their own daily attendance rows
        $opsUser = User::factory()->withRole(Role::EMPLOYEE)->create(['employee_id' => $this->opsEmp->id]);
        Sanctum::actingAs($opsUser);

        $empCsv = $this->get('/api/v1/attendance/daily/export')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString($this->opsEmp->employee_code, $empCsv);
        $this->assertStringNotContainsString($this->whseEmp->employee_code, $empCsv);
    }
}
