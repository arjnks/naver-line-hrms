<?php

namespace Database\Seeders;

use App\Domains\Identity\Models\Permission;
use App\Domains\Identity\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Identity, Audit & Settings (Phase 1)
            ['code' => 'users.view', 'module' => 'identity', 'description' => 'View user accounts'],
            ['code' => 'users.manage', 'module' => 'identity', 'description' => 'Create, update, and deactivate user accounts'],
            ['code' => 'roles.view', 'module' => 'identity', 'description' => 'View roles and permission matrix'],
            ['code' => 'audit_logs.view', 'module' => 'audit', 'description' => 'View immutable system audit trail'],
            ['code' => 'settings.view', 'module' => 'settings', 'description' => 'View system configuration'],
            ['code' => 'settings.manage', 'module' => 'settings', 'description' => 'Modify configurable system policies'],

            // Organization & Employees (Phase 1 / 2)
            ['code' => 'departments.view', 'module' => 'organization', 'description' => 'View departments and designations'],
            ['code' => 'departments.manage', 'module' => 'organization', 'description' => 'Create and update departments and designations'],
            ['code' => 'employees.view_all', 'module' => 'employees', 'description' => 'View all employee profiles'],
            ['code' => 'employees.view_team', 'module' => 'employees', 'description' => 'View reporting team profiles'],
            ['code' => 'employees.view_own', 'module' => 'employees', 'description' => 'View own profile'],
            ['code' => 'employees.manage', 'module' => 'employees', 'description' => 'Create and edit non-salary employee profiles'],
            ['code' => 'documents.view_all', 'module' => 'documents', 'description' => 'Access all employee documents'],
            ['code' => 'documents.view_own', 'module' => 'documents', 'description' => 'Access own documents'],
            ['code' => 'documents.manage', 'module' => 'documents', 'description' => 'Upload and replace employee documents'],

            // Attendance & Biometric (Phase 3)
            ['code' => 'attendance.view_all', 'module' => 'attendance', 'description' => 'View company-wide attendance'],
            ['code' => 'attendance.view_team', 'module' => 'attendance', 'description' => 'View team attendance'],
            ['code' => 'attendance.view_own', 'module' => 'attendance', 'description' => 'View own attendance'],
            ['code' => 'attendance.manage', 'module' => 'attendance', 'description' => 'Manual attendance entry and corrections'],
            ['code' => 'attendance.correct_approve', 'module' => 'attendance', 'description' => 'Approve manual attendance corrections'],
            ['code' => 'biotime.view', 'module' => 'attendance', 'description' => 'View biometric sync logs and device health'],

            // Leave (Phase 4)
            ['code' => 'leave.view_all', 'module' => 'leave', 'description' => 'View all employee leave records and balances'],
            ['code' => 'leave.view_team', 'module' => 'leave', 'description' => 'View department team leave calendar'],
            ['code' => 'leave.view_own', 'module' => 'leave', 'description' => 'View own leave applications and balances'],
            ['code' => 'leave.apply', 'module' => 'leave', 'description' => 'Submit own leave applications'],
            ['code' => 'leave.approve_team', 'module' => 'leave', 'description' => 'Approve or reject team leave applications'],
            ['code' => 'leave.manage', 'module' => 'leave', 'description' => 'Configure leave types and policies'],

            // Payroll & Compensation (Phase 5 - Proposed Default Confidentiality)
            ['code' => 'salary.view', 'module' => 'payroll', 'description' => 'View employee salary structures'],
            ['code' => 'salary.manage', 'module' => 'payroll', 'description' => 'Enter and revise employee salary structures'],
            ['code' => 'payroll.view_summary', 'module' => 'payroll', 'description' => 'View monthly payroll totals and runs'],
            ['code' => 'payroll.prepare', 'module' => 'payroll', 'description' => 'Prepare and calculate monthly payroll'],
            ['code' => 'payroll.approve', 'module' => 'payroll', 'description' => 'Approve and finalize monthly payroll'],
            ['code' => 'payslips.view_own', 'module' => 'payroll', 'description' => 'Download own PDF payslips'],
            ['code' => 'bank_transfer.generate', 'module' => 'payroll', 'description' => 'Generate non-WPS bank salary transfer files'],

            // Sales Incentives (Phase 6)
            ['code' => 'incentives.recommend', 'module' => 'incentives', 'description' => 'Recommend sales incentives for sales team'],
            ['code' => 'incentives.verify', 'module' => 'incentives', 'description' => 'Verify sales incentive calculations'],
            ['code' => 'incentives.approve', 'module' => 'incentives', 'description' => 'Approve sales incentives for payout'],

            // Loans & Final Settlement (Phase 7)
            ['code' => 'loans.request_own', 'module' => 'loans', 'description' => 'Submit own loan or salary advance request'],
            ['code' => 'loans.recommend', 'module' => 'loans', 'description' => 'Recommend team loan or advance requests'],
            ['code' => 'loans.approve', 'module' => 'loans', 'description' => 'Approve loan and advance requests'],
            ['code' => 'loans.process', 'module' => 'loans', 'description' => 'Disburse and manage loan repayment schedules'],
            ['code' => 'settlement.prepare', 'module' => 'settlement', 'description' => 'Prepare resignation and exit clearance'],
            ['code' => 'settlement.verify', 'module' => 'settlement', 'description' => 'Verify financial final settlement calculations'],
            ['code' => 'settlement.approve', 'module' => 'settlement', 'description' => 'Approve final settlements'],

            // Reporting & Dashboard (Phase 8 / Core)
            ['code' => 'reports.hr', 'module' => 'reports', 'description' => 'Generate HR, attendance, leave, and expiry reports'],
            ['code' => 'reports.financial', 'module' => 'reports', 'description' => 'Generate payroll, salary cost, and loan reports'],
            ['code' => 'dashboard.financial', 'module' => 'dashboard', 'description' => 'View salary expense KPIs on dashboard'],

            // Recruitment & Performance Appraisals
            ['code' => 'recruitment.view', 'module' => 'recruitment', 'description' => 'View job openings and candidate pipeline'],
            ['code' => 'recruitment.manage', 'module' => 'recruitment', 'description' => 'Manage job openings, candidates, and hiring'],
            ['code' => 'appraisals.view_own', 'module' => 'performance', 'description' => 'View and submit own performance appraisal'],
            ['code' => 'appraisals.view_team', 'module' => 'performance', 'description' => 'View direct team appraisals'],
            ['code' => 'appraisals.view_all', 'module' => 'performance', 'description' => 'View company-wide performance appraisals'],
            ['code' => 'appraisals.manage', 'module' => 'performance', 'description' => 'Create and manage performance appraisal cycles'],
            ['code' => 'appraisals.review', 'module' => 'performance', 'description' => 'Submit manager appraisal reviews and scores'],
        ];

        $permissionMap = [];
        foreach ($permissions as $item) {
            $perm = Permission::query()->updateOrCreate(
                ['code' => $item['code']],
                ['module' => $item['module'], 'description' => $item['description']],
            );
            $permissionMap[$perm->code] = $perm->id;
        }

        // Proposed Default RBAC Matrix (Pending Client Approval)
        $roles = [
            Role::ADMIN => [
                'label' => 'Admin',
                'description' => 'Full system administration, RBAC, configuration, and audit access',
                'permissions' => array_keys($permissionMap),
            ],
            Role::HR_MANAGER => [
                'label' => 'HR Manager',
                'description' => 'Employee lifecycle, documents, attendance corrections, leave, and exit preparation (salary excluded by default)',
                'permissions' => [
                    'settings.view', 'departments.view', 'departments.manage',
                    'employees.view_all', 'employees.view_own', 'employees.manage',
                    'documents.view_all', 'documents.view_own', 'documents.manage',
                    'attendance.view_all', 'attendance.view_own', 'attendance.manage', 'attendance.correct_approve', 'biotime.view',
                    'leave.view_all', 'leave.view_own', 'leave.apply', 'leave.manage',
                    'payslips.view_own', 'loans.request_own',
                    'settlement.prepare', 'reports.hr',
                    'recruitment.view', 'recruitment.manage',
                    'appraisals.view_all', 'appraisals.view_own', 'appraisals.manage', 'appraisals.review',
                ],
            ],
            Role::ACCOUNTANT => [
                'label' => 'Accountant',
                'description' => 'Salary structures, payroll preparation, loans processing, sales incentive verification, and financial reports',
                'permissions' => [
                    'settings.view', 'departments.view',
                    'employees.view_all', 'employees.view_own',
                    'documents.view_own',
                    'attendance.view_all', 'attendance.view_own',
                    'leave.view_all', 'leave.view_own', 'leave.apply',
                    'salary.view', 'salary.manage',
                    'payroll.view_summary', 'payroll.prepare', 'payslips.view_own', 'bank_transfer.generate',
                    'incentives.verify', 'loans.request_own', 'loans.process',
                    'settlement.verify', 'reports.hr', 'reports.financial', 'dashboard.financial',
                    'appraisals.view_own',
                ],
            ],
            Role::DEPARTMENT_MANAGER => [
                'label' => 'Department Manager',
                'description' => 'Team attendance visibility, leave approvals, and team loan/incentive recommendations',
                'permissions' => [
                    'departments.view',
                    'employees.view_team', 'employees.view_own',
                    'documents.view_own',
                    'attendance.view_team', 'attendance.view_own',
                    'leave.view_team', 'leave.view_own', 'leave.apply', 'leave.approve_team',
                    'payslips.view_own',
                    'incentives.recommend', 'loans.request_own', 'loans.recommend',
                    'recruitment.view',
                    'appraisals.view_team', 'appraisals.view_own', 'appraisals.review',
                ],
            ],
            Role::GENERAL_MANAGER => [
                'label' => 'General Manager',
                'description' => 'Executive oversight, audit logs, and final approvals for payroll, revisions, loans, incentives, and settlements',
                'permissions' => [
                    'users.view', 'roles.view', 'audit_logs.view', 'settings.view',
                    'departments.view', 'employees.view_all', 'employees.view_own',
                    'documents.view_all', 'documents.view_own',
                    'attendance.view_all', 'attendance.view_own',
                    'leave.view_all', 'leave.view_own', 'leave.apply', 'leave.approve_team',
                    'salary.view', 'payroll.view_summary', 'payroll.approve', 'payslips.view_own',
                    'incentives.approve', 'loans.request_own', 'loans.approve',
                    'settlement.approve', 'reports.hr', 'reports.financial', 'dashboard.financial',
                    'recruitment.view',
                    'appraisals.view_all', 'appraisals.view_own', 'appraisals.review',
                ],
            ],
            Role::EMPLOYEE => [
                'label' => 'Employee',
                'description' => 'Self-service access for own profile, attendance, leave requests, and own payslips',
                'permissions' => [
                    'employees.view_own', 'documents.view_own',
                    'attendance.view_own',
                    'leave.view_own', 'leave.apply',
                    'payslips.view_own', 'loans.request_own',
                    'appraisals.view_own',
                ],
            ],
        ];

        foreach ($roles as $name => $config) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                [
                    'label' => $config['label'],
                    'description' => $config['description'],
                    'is_system' => true,
                ],
            );

            $ids = array_values(array_intersect_key($permissionMap, array_flip($config['permissions'])));
            $role->permissions()->sync($ids);
        }
    }
}
