<?php

namespace Database\Seeders;

use App\Domains\Attendance\Models\AttendanceStatus;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $statuses = [
            ['code' => 'present', 'label' => 'Present', 'is_paid' => true, 'is_system' => true],
            ['code' => 'absent', 'label' => 'Absent', 'is_paid' => false, 'is_system' => true],
            ['code' => 'late', 'label' => 'Late', 'is_paid' => true, 'is_system' => true],
            ['code' => 'half_day', 'label' => 'Half-Day', 'is_paid' => true, 'is_system' => true],
            ['code' => 'on_leave', 'label' => 'On Leave', 'is_paid' => true, 'is_system' => true],
            ['code' => 'holiday', 'label' => 'Holiday', 'is_paid' => true, 'is_system' => true],
            ['code' => 'weekly_off', 'label' => 'Weekly Off', 'is_paid' => true, 'is_system' => true],
            ['code' => 'incomplete', 'label' => 'Incomplete Punch', 'is_paid' => true, 'is_system' => true],
        ];

        foreach ($statuses as $item) {
            AttendanceStatus::query()->updateOrCreate(
                ['code' => $item['code']],
                [
                    'label' => $item['label'],
                    'is_paid' => $item['is_paid'],
                    'is_system' => $item['is_system'],
                    'is_active' => true,
                ],
            );
        }
    }
}
