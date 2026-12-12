<?php

namespace Database\Seeders;

use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            [
                'code' => 'MGMT',
                'name' => 'Management',
                'legacy_category' => 'Management',
                'designations' => ['CEO', 'General Manager'],
            ],
            [
                'code' => 'CSOPS',
                'name' => 'Customer Service and Operations',
                'legacy_category' => 'Operations / Coordination',
                'designations' => [
                    'Operation Manager',
                    'Sales Coordinator',
                    'Sr. Sales Coordinator',
                    'Operations Executive',
                    'Sr. Operations Executive',
                ],
            ],
            [
                'code' => 'DOCS',
                'name' => 'Documentation',
                'legacy_category' => null,
                'designations' => ['Documentation Executive'],
            ],
            [
                'code' => 'CUST',
                'name' => 'Customs',
                'legacy_category' => null,
                'designations' => ['Customs Clearance Executive'],
            ],
            [
                'code' => 'SALES',
                'name' => 'Sales',
                'legacy_category' => 'Sales',
                'designations' => [
                    'Sales Executive',
                    'Sales Executive Supervisor',
                    'Sales Manager',
                    'Sr. Sales Manager',
                ],
            ],
            [
                'code' => 'ACCTS',
                'name' => 'Accounts',
                'legacy_category' => 'Accounts',
                'designations' => ['Accountant', 'Accounts Assistant'],
            ],
            [
                'code' => 'WHSE',
                'name' => 'Warehouse',
                'legacy_category' => 'Warehouse staff',
                'designations' => ['Warehouse Supervisor', 'Warehouse Staff'],
            ],
            [
                'code' => 'TRANS',
                'name' => 'Transport',
                'legacy_category' => 'Messenger (Pending Role Clarification)',
                'designations' => ['Driver', 'Messenger'],
            ],
        ];

        foreach ($departments as $deptData) {
            $department = Department::query()->updateOrCreate(
                ['code' => $deptData['code']],
                [
                    'name' => $deptData['name'],
                    'legacy_category' => $deptData['legacy_category'],
                    'is_active' => true,
                ],
            );

            foreach ($deptData['designations'] as $title) {
                Designation::query()->updateOrCreate(
                    [
                        'department_id' => $department->id,
                        'title' => $title,
                    ],
                    ['is_active' => true],
                );
            }
        }
    }
}
