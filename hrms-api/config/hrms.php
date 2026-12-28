<?php

return [
    'company' => [
        'name' => env('HRMS_COMPANY_NAME', 'NAVER LINE'),
        'tagline' => env('HRMS_COMPANY_TAGLINE', 'We bring you the World.'),
    ],

    'branch_name' => env('HRMS_BRANCH_NAME', 'Dubai Operations'),

    'region' => env('HRMS_REGION', 'uae'),

    'timezone' => env('HRMS_BUSINESS_TIMEZONE', 'Asia/Dubai'),

    'currency' => env('HRMS_CURRENCY', 'AED'),

    'documents_disk' => env('HRMS_DOCUMENTS_DISK', 'private_documents'),

    /*
     * Pending client confirmation defaults (do not hardcode business assumptions).
     */
    'policy_flags' => [
        'hr_onboarding_salary_entry' => (bool) env('HRMS_HR_ONBOARDING_SALARY_ENTRY', false),
        'employee_can_request_attendance_correction' => (bool) env('HRMS_EMP_ATTENDANCE_CORRECTION_REQ', false),
    ],
];
