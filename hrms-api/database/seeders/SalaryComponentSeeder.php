<?php

namespace Database\Seeders;

use App\Domains\Employees\Models\SalaryComponent;
use Illuminate\Database\Seeder;

class SalaryComponentSeeder extends Seeder
{
    public function run(): void
    {
        $components = [
            ['code' => 'BASIC', 'name' => 'Basic Salary', 'component_type' => 'earning', 'is_basic' => true, 'is_fixed' => true],
            ['code' => 'ACCOM', 'name' => 'Accommodation Allowance', 'component_type' => 'earning', 'is_basic' => false, 'is_fixed' => true],
            ['code' => 'TRANS', 'name' => 'Transport Allowance', 'component_type' => 'earning', 'is_basic' => false, 'is_fixed' => true],
            ['code' => 'OTHER_ALLOW', 'name' => 'Other Allowance', 'component_type' => 'earning', 'is_basic' => false, 'is_fixed' => true],
        ];

        foreach ($components as $item) {
            SalaryComponent::query()->updateOrCreate(
                ['code' => $item['code']],
                [
                    'name' => $item['name'],
                    'component_type' => $item['component_type'],
                    'is_basic' => $item['is_basic'],
                    'is_fixed' => $item['is_fixed'],
                    'is_active' => true,
                ],
            );
        }
    }
}
