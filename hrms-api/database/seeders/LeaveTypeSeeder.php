<?php

namespace Database\Seeders;

use App\Domains\Leave\Models\LeaveType;
use Illuminate\Database\Seeder;

class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'annual', 'name' => 'Annual Leave', 'is_paid' => true, 'requires_attachment' => false],
            ['code' => 'sick', 'name' => 'Sick Leave', 'is_paid' => true, 'requires_attachment' => true],
            ['code' => 'emergency', 'name' => 'Emergency Leave', 'is_paid' => true, 'requires_attachment' => false],
            ['code' => 'unpaid', 'name' => 'Unpaid Leave', 'is_paid' => false, 'requires_attachment' => false],
            ['code' => 'maternity', 'name' => 'Maternity Leave', 'is_paid' => true, 'requires_attachment' => true],
            ['code' => 'statutory_other', 'name' => 'Other Statutory Leave', 'is_paid' => true, 'requires_attachment' => false],
        ];

        foreach ($types as $item) {
            LeaveType::query()->updateOrCreate(
                ['code' => $item['code']],
                [
                    'name' => $item['name'],
                    'is_paid' => $item['is_paid'],
                    'requires_attachment' => $item['requires_attachment'],
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }
    }
}
