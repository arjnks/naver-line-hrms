<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpiryReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, OrganizationSeeder::class]);
    }

    public function test_hr_can_query_expired_and_expiring_documents_and_ids(): void
    {
        $dept = Department::query()->where('code', 'TRANS')->firstOrFail();
        $des = Designation::query()->where('department_id', $dept->id)->firstOrFail();

        $today = CarbonImmutable::parse(DubaiTime::todayDate(), DubaiTime::timezone());

        Employee::query()->create([
            'employee_code' => 'NL-EXP-1',
            'full_name' => 'Expiring Driver',
            'department_id' => $dept->id,
            'designation_id' => $des->id,
            'date_of_joining' => '2024-01-01',
            'passport_number' => 'P111',
            'passport_expiry' => $today->subDays(5)->toDateString(),
            'visa_type' => 'Employment',
            'visa_expiry' => $today->addDays(20)->toDateString(),
            'emirates_id_number' => '784-1990-0000001-1',
            'emirates_id_expiry' => $today->addDays(300)->toDateString(),
        ]);

        $hr = User::factory()->withRole(Role::HR_MANAGER)->create();
        Sanctum::actingAs($hr);

        // 30-day window returns expired passport + 20-day visa (excludes 300-day Emirates ID)
        $res = $this->getJson('/api/v1/reports/expiries?days_ahead=30')->assertOk();
        $this->assertSame(2, $res->json('count'));

        // Expired only (-1) returns just passport
        $expiredOnly = $this->getJson('/api/v1/reports/expiries?days_ahead=-1')->assertOk();
        $this->assertSame(1, $expiredOnly->json('count'));
        $this->assertSame('passport', $expiredOnly->json('data.0.item_type'));

        // Employee & Dept Manager blocked
        Sanctum::actingAs(User::factory()->withRole(Role::EMPLOYEE)->create());
        $this->getJson('/api/v1/reports/expiries')->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole(Role::DEPARTMENT_MANAGER)->create());
        $this->getJson('/api/v1/reports/expiries')->assertForbidden();
    }
}
