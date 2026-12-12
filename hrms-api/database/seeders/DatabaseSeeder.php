<?php

namespace Database\Seeders;

use App\Domains\Identity\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            OrganizationSeeder::class,
            SystemSettingSeeder::class,
            SalaryComponentSeeder::class,
            AttendanceSeeder::class,
            LeaveTypeSeeder::class,
        ]);

        if (app()->environment(['local', 'development', 'testing'])) {
            $demoUsers = [
                ['username' => 'admin', 'name' => 'System Administrator', 'email' => 'admin@naverline.local', 'role' => Role::ADMIN],
                ['username' => 'hr.manager', 'name' => 'HR Manager', 'email' => 'hr@naverline.local', 'role' => Role::HR_MANAGER],
                ['username' => 'accountant', 'name' => 'Chief Accountant', 'email' => 'accounts@naverline.local', 'role' => Role::ACCOUNTANT],
                ['username' => 'ops.manager', 'name' => 'Operations Manager', 'email' => 'ops.manager@naverline.local', 'role' => Role::DEPARTMENT_MANAGER],
                ['username' => 'gm', 'name' => 'General Manager', 'email' => 'gm@naverline.local', 'role' => Role::GENERAL_MANAGER],
                ['username' => 'employee1', 'name' => 'Freight Executive', 'email' => 'employee1@naverline.local', 'role' => Role::EMPLOYEE],
            ];

            foreach ($demoUsers as $userData) {
                $roleId = Role::query()->where('name', $userData['role'])->value('id');
                User::query()->updateOrCreate(
                    ['username' => $userData['username']],
                    [
                        'name' => $userData['name'],
                        'email' => $userData['email'],
                        'password' => Hash::make('NaverLine@2026'),
                        'role_id' => $roleId,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
