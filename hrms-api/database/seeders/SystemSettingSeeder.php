<?php

namespace Database\Seeders;

use App\Domains\Audit\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['group_key' => 'company', 'setting_key' => 'name', 'value_json' => ['value' => 'NAVER LINE']],
            ['group_key' => 'company', 'setting_key' => 'legal_name', 'value_json' => ['value' => '']],
            ['group_key' => 'company', 'setting_key' => 'address', 'value_json' => ['value' => 'Dubai, UAE']],
            ['group_key' => 'company', 'setting_key' => 'trn', 'value_json' => ['value' => '']],
            ['group_key' => 'company', 'setting_key' => 'tagline', 'value_json' => ['value' => 'We bring you the World.']],
            ['group_key' => 'company', 'setting_key' => 'location', 'value_json' => ['value' => 'Dubai, UAE']],
            ['group_key' => 'general', 'setting_key' => 'currency', 'value_json' => ['value' => 'AED']],
            ['group_key' => 'general', 'setting_key' => 'timezone', 'value_json' => ['value' => 'Asia/Dubai']],
            ['group_key' => 'payroll', 'setting_key' => 'wps_enabled', 'value_json' => ['value' => false]],
            ['group_key' => 'policy_flags', 'setting_key' => 'hr_onboarding_salary_entry', 'value_json' => ['value' => false, 'status' => 'pending_client_approval']],
            ['group_key' => 'policy_flags', 'setting_key' => 'rbac_matrix_approved', 'value_json' => ['value' => false, 'status' => 'pending_client_approval']],
        ];

        foreach ($settings as $item) {
            SystemSetting::query()->updateOrCreate(
                [
                    'group_key' => $item['group_key'],
                    'setting_key' => $item['setting_key'],
                ],
                ['value_json' => $item['value_json']],
            );
        }
    }
}
