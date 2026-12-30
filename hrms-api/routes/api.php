<?php

use App\Domains\Attendance\Http\Controllers\AttendanceController;
use App\Domains\Attendance\Http\Controllers\AttendanceCorrectionController;
use App\Domains\Attendance\Http\Controllers\AttendancePolicyController;
use App\Domains\Audit\Http\Controllers\AuditLogController;
use App\Domains\Audit\Http\Controllers\BackupController;
use App\Domains\Audit\Http\Controllers\SystemSettingController;
use App\Domains\Dashboard\Http\Controllers\DashboardController;
use App\Domains\Employees\Http\Controllers\EmployeeController;
use App\Domains\Employees\Http\Controllers\EmployeeDocumentController;
use App\Domains\Employees\Http\Controllers\ExpiryReportController;
use App\Domains\Employees\Http\Controllers\SalaryStructureController;
use App\Domains\Identity\Http\Controllers\AuthController;
use App\Domains\Identity\Http\Controllers\RoleController;
use App\Domains\Identity\Http\Controllers\UserController;
use App\Domains\Incentives\Http\Controllers\SalesIncentiveController;
use App\Domains\Leave\Http\Controllers\LeaveController;
use App\Domains\Loans\Http\Controllers\LoanController;
use App\Domains\Organization\Http\Controllers\DepartmentController;
use App\Domains\Organization\Http\Controllers\DesignationController;
use App\Domains\Payroll\Http\Controllers\PayrollController;
use App\Domains\Performance\Http\Controllers\PerformanceController;
use App\Domains\Recruitment\Http\Controllers\RecruitmentController;
use App\Domains\Reporting\Http\Controllers\ReportController;
use App\Domains\Settlement\Http\Controllers\SettlementController;
use App\Support\DubaiTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        DB::connection()->getPdo();

        return response()->json([
            'status' => 'ok',
            'app' => config('hrms.company.name'),
            'branch_name' => config('hrms.branch_name', 'Dubai Operations'),
            'region' => config('hrms.region', 'uae'),
            'currency' => config('hrms.currency', 'AED'),
            'timezone' => DubaiTime::timezone(),
            'dubai_time' => DubaiTime::now()->toIso8601String(),
        ]);
    });

    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'active.user'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);

        // Identity & RBAC
        Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view,users.manage');
        Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.manage');
        Route::patch('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.manage');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.manage');

        Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view');

        // Organization Structure
        Route::get('/departments', [DepartmentController::class, 'index'])->middleware('permission:departments.view,departments.manage');
        Route::post('/departments', [DepartmentController::class, 'store'])->middleware('permission:departments.manage');
        Route::patch('/departments/{department}', [DepartmentController::class, 'update'])->middleware('permission:departments.manage');

        Route::get('/designations', [DesignationController::class, 'index'])->middleware('permission:departments.view,departments.manage');
        Route::post('/designations', [DesignationController::class, 'store'])->middleware('permission:departments.manage');
        Route::patch('/designations/{designation}', [DesignationController::class, 'update'])->middleware('permission:departments.manage');

        // Employee Profiles & History (Module 1)
        Route::get('/employees', [EmployeeController::class, 'index'])->middleware('permission:employees.view_all,employees.view_team,employees.view_own');
        Route::post('/employees', [EmployeeController::class, 'store'])->middleware('permission:employees.manage');
        Route::post('/employees/import-csv', [EmployeeController::class, 'importCsv'])->middleware('permission:employees.manage');
        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->middleware('permission:employees.view_all,employees.view_team,employees.view_own');
        Route::patch('/employees/{employee}', [EmployeeController::class, 'update'])->middleware('permission:employees.manage');
        Route::patch('/employees/{employee}/status', [EmployeeController::class, 'changeStatus'])->middleware('permission:employees.manage');

        // Employee Private Document Vault
        Route::get('/employees/{employee}/documents', [EmployeeDocumentController::class, 'index'])->middleware('permission:documents.view_all,documents.view_own');
        Route::post('/employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->middleware('permission:documents.manage');
        Route::post('/employees/{employee}/documents/{document}/replace', [EmployeeDocumentController::class, 'replace'])->middleware('permission:documents.manage');
        Route::get('/employees/{employee}/documents/{document}/download', [EmployeeDocumentController::class, 'download'])->middleware('permission:documents.view_all,documents.view_own');

        // Employee Salary Structures (Strict Confidentiality Isolation)
        Route::get('/salary-components', [SalaryStructureController::class, 'components'])->middleware('permission:salary.view,salary.manage');
        Route::post('/salary-components', [SalaryStructureController::class, 'storeComponent'])->middleware('permission:salary.manage');
        Route::delete('/salary-components/{component}', [SalaryStructureController::class, 'destroyComponent'])->middleware('permission:salary.manage');
        Route::get('/employees/{employee}/salary-structures', [SalaryStructureController::class, 'index']);
        Route::post('/employees/{employee}/salary-structures', [SalaryStructureController::class, 'store'])->middleware('permission:salary.manage');

        // HR Expiry Reports, Alerts & Unified Reporting Center (Module 8)
        Route::get('/reports/expiries', [ExpiryReportController::class, 'index'])->middleware('permission:reports.hr');
        Route::get('/reports/expiry-alerts', [ExpiryReportController::class, 'alerts'])->middleware('permission:reports.hr');
        Route::post('/reports/expiry-alerts/scan', [ExpiryReportController::class, 'scanAlerts'])->middleware('permission:reports.hr');
        Route::post('/reports/expiry-alerts/{alert}/acknowledge', [ExpiryReportController::class, 'acknowledgeAlert'])->middleware('permission:reports.hr');
        Route::get('/reports/{reportKey}', [ReportController::class, 'show'])->middleware('permission:reports.hr,reports.financial');

        // Attendance & Biometric Fallback (Module 2)
        Route::get('/attendance/statuses', [AttendancePolicyController::class, 'statuses'])->middleware('permission:attendance.view_all,attendance.view_team,attendance.view_own');
        Route::post('/attendance/statuses', [AttendancePolicyController::class, 'storeStatus'])->middleware('permission:attendance.manage');
        Route::get('/attendance/shifts', [AttendancePolicyController::class, 'shifts'])->middleware('permission:attendance.view_all,attendance.view_team,attendance.manage');
        Route::post('/attendance/shifts', [AttendancePolicyController::class, 'storeShift'])->middleware('permission:attendance.manage');
        Route::get('/attendance/holidays', [AttendancePolicyController::class, 'holidays'])->middleware('permission:attendance.view_all,attendance.view_team,attendance.view_own');
        Route::post('/attendance/holidays', [AttendancePolicyController::class, 'storeHoliday'])->middleware('permission:attendance.manage');

        Route::get('/attendance/daily', [AttendanceController::class, 'daily'])->middleware('permission:attendance.view_all,attendance.view_team,attendance.view_own');
        Route::get('/attendance/daily/export', [AttendanceController::class, 'exportDaily'])->middleware('permission:attendance.view_all,attendance.view_team,attendance.view_own');
        Route::post('/attendance/daily', [AttendanceController::class, 'storeManual'])->middleware('permission:attendance.manage');
        Route::get('/attendance/monthly-summary', [AttendanceController::class, 'monthlySummary'])->middleware('permission:attendance.view_all,attendance.view_team,attendance.view_own');
        Route::post('/attendance/import-punches-csv', [AttendanceController::class, 'importPunchesCsv'])->middleware('permission:attendance.manage');
        Route::post('/attendance/biotime-push', [AttendanceController::class, 'biotimePush'])->middleware('permission:attendance.manage');
        Route::post('/attendance/biotime-sync-request', [AttendanceController::class, 'requestBioTimeSync'])->middleware('permission:attendance.manage');
        Route::get('/attendance/biotime-relay/poll', [AttendanceController::class, 'pollBioTimeRelay'])->middleware('permission:attendance.manage');
        Route::post('/attendance/biotime-relay/complete', [AttendanceController::class, 'completeBioTimeRelay'])->middleware('permission:attendance.manage');
        Route::post('/attendance/biotime-relay/token', [AttendanceController::class, 'issueBioTimeRelayToken'])->middleware('permission:attendance.manage');
        Route::post('/attendance/reprocess-unmapped', [AttendanceController::class, 'reprocessUnmapped'])->middleware('permission:attendance.manage');
        Route::get('/attendance/sync-logs', [AttendanceController::class, 'syncLogs'])->middleware('permission:biotime.view,attendance.manage');

        Route::get('/attendance/corrections', [AttendanceCorrectionController::class, 'index'])->middleware('permission:attendance.view_all,attendance.view_team,attendance.view_own');
        Route::post('/attendance/corrections', [AttendanceCorrectionController::class, 'store'])->middleware('permission:attendance.manage,attendance.view_team,attendance.view_own');
        Route::post('/attendance/corrections/{correction}/review', [AttendanceCorrectionController::class, 'review'])->middleware('permission:attendance.correct_approve');

        // Leave Management (Module 3)
        Route::get('/leave/types', [LeaveController::class, 'types'])->middleware('permission:leave.view_all,leave.view_team,leave.view_own');
        Route::post('/leave/types', [LeaveController::class, 'storeType'])->middleware('permission:leave.manage');
        Route::get('/leave/policies', [LeaveController::class, 'policies'])->middleware('permission:leave.view_all,leave.manage');
        Route::post('/leave/policies', [LeaveController::class, 'storePolicy'])->middleware('permission:leave.manage');
        Route::get('/leave/balances', [LeaveController::class, 'balances'])->middleware('permission:leave.view_all,leave.view_team,leave.view_own');
        Route::post('/leave/balances/adjust', [LeaveController::class, 'postBalanceAdjustment'])->middleware('permission:leave.manage');
        Route::post('/leave/accruals/run', [LeaveController::class, 'runAccrual'])->middleware('permission:leave.manage');
        Route::get('/leave/applications', [LeaveController::class, 'applications'])->middleware('permission:leave.view_all,leave.view_team,leave.view_own');
        Route::post('/leave/applications', [LeaveController::class, 'apply'])->middleware('permission:leave.apply,leave.manage');
        Route::post('/leave/applications/{application}/review', [LeaveController::class, 'review'])->middleware('permission:leave.approve_team,leave.manage');
        Route::post('/leave/applications/{application}/cancel', [LeaveController::class, 'cancel'])->middleware('permission:leave.apply,leave.manage');
        Route::get('/leave/monthly-report', [LeaveController::class, 'monthlyReport'])->middleware('permission:leave.view_all,leave.view_team');

        // Payroll Management (Module 4)
        Route::get('/payroll/policies', [PayrollController::class, 'policies'])->middleware('permission:payroll.view_summary,payroll.prepare');
        Route::post('/payroll/policies', [PayrollController::class, 'storePolicy'])->middleware('permission:payroll.prepare');

        Route::get('/payroll/overtime', [PayrollController::class, 'overtimeList'])->middleware('permission:payroll.view_summary,payroll.prepare,attendance.manage');
        Route::post('/payroll/overtime', [PayrollController::class, 'storeOvertime'])->middleware('permission:payroll.prepare,attendance.manage');
        Route::post('/payroll/overtime/sync-attendance', [PayrollController::class, 'syncAttendanceOvertime'])->middleware('permission:payroll.prepare,attendance.manage');
        Route::post('/payroll/overtime/approve-pending', [PayrollController::class, 'approvePendingOvertime'])->middleware('permission:payroll.prepare,attendance.correct_approve');
        Route::post('/payroll/overtime/{overtime}/review', [PayrollController::class, 'approveOvertime'])->middleware('permission:payroll.prepare,attendance.correct_approve');

        Route::get('/payroll/bonuses', [PayrollController::class, 'bonuses'])->middleware('permission:payroll.view_summary,payroll.prepare');
        Route::post('/payroll/bonuses', [PayrollController::class, 'storeBonus'])->middleware('permission:payroll.prepare');
        Route::post('/payroll/bonuses/{bonus}/review', [PayrollController::class, 'approveBonus'])->middleware('permission:payroll.approve');

        Route::get('/payroll/adjustments', [PayrollController::class, 'adjustments'])->middleware('permission:payroll.view_summary,payroll.prepare');
        Route::post('/payroll/adjustments', [PayrollController::class, 'storeAdjustment'])->middleware('permission:payroll.prepare');
        Route::post('/payroll/adjustments/{adjustment}/review', [PayrollController::class, 'reviewAdjustment'])->middleware('permission:payroll.approve');

        Route::get('/payroll/runs', [PayrollController::class, 'runs'])->middleware('permission:payroll.view_summary,payroll.prepare');
        Route::post('/payroll/runs', [PayrollController::class, 'storeRun'])->middleware('permission:payroll.prepare');
        Route::get('/payroll/runs/{run}', [PayrollController::class, 'showRun'])->middleware('permission:payroll.view_summary,payroll.prepare');
        Route::delete('/payroll/runs/{run}', [PayrollController::class, 'destroyRun'])->middleware('permission:payroll.prepare');
        Route::post('/payroll/runs/{run}/calculate', [PayrollController::class, 'calculateRun'])->middleware('permission:payroll.prepare');
        Route::post('/payroll/runs/{run}/transition', [PayrollController::class, 'transitionRun'])->middleware('permission:payroll.prepare,payroll.approve');
        Route::get('/payroll/runs/{run}/bank-transfer-export', [PayrollController::class, 'bankTransferExport'])->middleware('permission:bank_transfer.generate');
        Route::get('/payroll/runs/{run}/payslips-zip', [PayrollController::class, 'downloadAllPayslipsZip'])->middleware('permission:payroll.view_summary,payroll.prepare');

        Route::get('/payroll/my-payslips', [PayrollController::class, 'myPayslips'])->middleware('permission:payslips.view_own');
        Route::get('/payroll/records/{record}/payslip', [PayrollController::class, 'downloadPayslip']);
        Route::get('/payroll/department-costs', [SalesIncentiveController::class, 'departmentCosts'])->middleware('permission:reports.financial');

        // Sales Incentives (Module 5)
        Route::get('/incentives/rules', [SalesIncentiveController::class, 'rules'])->middleware('permission:incentives.recommend,incentives.verify,incentives.approve');
        Route::post('/incentives/rules', [SalesIncentiveController::class, 'storeRule'])->middleware('permission:incentives.verify,incentives.approve');
        Route::get('/incentives/targets', [SalesIncentiveController::class, 'targets'])->middleware('permission:incentives.recommend,incentives.verify,incentives.approve');
        Route::post('/incentives/targets', [SalesIncentiveController::class, 'storeTarget'])->middleware('permission:incentives.recommend,incentives.verify');
        Route::get('/incentives/records', [SalesIncentiveController::class, 'records'])->middleware('permission:incentives.recommend,incentives.verify,incentives.approve');
        Route::post('/incentives/calculate', [SalesIncentiveController::class, 'calculate'])->middleware('permission:incentives.recommend,incentives.verify');
        Route::post('/incentives/records/{record}/transition', [SalesIncentiveController::class, 'transition'])->middleware('permission:incentives.recommend,incentives.verify,incentives.approve');

        // Loans & Salary Advances (Module 6)
        Route::get('/loans', [LoanController::class, 'index'])->middleware('permission:loans.request_own,loans.recommend,loans.approve,loans.process,reports.financial');
        Route::post('/loans', [LoanController::class, 'store'])->middleware('permission:loans.request_own,loans.process');
        Route::post('/loans/{loan}/transition', [LoanController::class, 'transition'])->middleware('permission:loans.recommend,loans.approve,loans.process');

        // Resignations & Final Settlements (Module 7)
        Route::get('/settlements/eos-policies', [SettlementController::class, 'eosPolicies'])->middleware('permission:settlement.prepare,settlement.verify,settlement.approve');
        Route::post('/settlements/eos-policies', [SettlementController::class, 'storeEosPolicy'])->middleware('permission:settlement.verify,settlement.approve');
        Route::get('/resignations', [SettlementController::class, 'resignations'])->middleware('permission:settlement.prepare,settlement.verify,settlement.approve,employees.view_own');
        Route::post('/resignations', [SettlementController::class, 'submitResignation'])->middleware('permission:employees.view_own,settlement.prepare');
        Route::post('/resignations/{resignation}/approve', [SettlementController::class, 'approveResignation'])->middleware('permission:settlement.prepare,settlement.approve');
        Route::post('/resignations/{resignation}/assets', [SettlementController::class, 'addAssetClearance'])->middleware('permission:settlement.prepare');
        Route::patch('/asset-clearances/{asset}', [SettlementController::class, 'resolveAssetClearance'])->middleware('permission:settlement.prepare,settlement.verify');
        Route::post('/resignations/{resignation}/settlement', [SettlementController::class, 'prepareSettlement'])->middleware('permission:settlement.prepare,settlement.verify');
        Route::post('/final-settlements/{settlement}/transition', [SettlementController::class, 'transitionSettlement'])->middleware('permission:settlement.verify,settlement.approve');
        Route::get('/final-settlements/{settlement}/pdf', [SettlementController::class, 'downloadSettlementPdf']);

        // Recruitment & Applicant Tracking
        Route::get('/recruitment/openings', [RecruitmentController::class, 'openings'])->middleware('permission:recruitment.view,recruitment.manage');
        Route::post('/recruitment/openings', [RecruitmentController::class, 'storeOpening'])->middleware('permission:recruitment.manage');
        Route::patch('/recruitment/openings/{opening}', [RecruitmentController::class, 'updateOpening'])->middleware('permission:recruitment.manage');
        Route::get('/recruitment/candidates', [RecruitmentController::class, 'candidates'])->middleware('permission:recruitment.view,recruitment.manage');
        Route::post('/recruitment/candidates', [RecruitmentController::class, 'storeCandidate'])->middleware('permission:recruitment.manage');
        Route::patch('/recruitment/candidates/{candidate}', [RecruitmentController::class, 'updateCandidate'])->middleware('permission:recruitment.manage');
        Route::post('/recruitment/candidates/{candidate}/hire', [RecruitmentController::class, 'hireCandidate'])->middleware('permission:recruitment.manage');

        // Performance Appraisals
        Route::get('/appraisals/cycles', [PerformanceController::class, 'cycles'])->middleware('permission:appraisals.view_own,appraisals.view_team,appraisals.view_all,appraisals.manage');
        Route::post('/appraisals/cycles', [PerformanceController::class, 'storeCycle'])->middleware('permission:appraisals.manage');
        Route::patch('/appraisals/cycles/{cycle}', [PerformanceController::class, 'updateCycle'])->middleware('permission:appraisals.manage');
        Route::post('/appraisals/cycles/{cycle}/initialize', [PerformanceController::class, 'initializeCycle'])->middleware('permission:appraisals.manage');
        Route::get('/appraisals', [PerformanceController::class, 'index'])->middleware('permission:appraisals.view_own,appraisals.view_team,appraisals.view_all');
        Route::post('/appraisals/{appraisal}/self-submit', [PerformanceController::class, 'selfSubmit'])->middleware('permission:appraisals.view_own,appraisals.manage');
        Route::post('/appraisals/{appraisal}/manager-review', [PerformanceController::class, 'managerReview'])->middleware('permission:appraisals.review');

        // Audit Logs & Settings
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit_logs.view');
        Route::get('/settings', [SystemSettingController::class, 'index'])->middleware('permission:settings.view,settings.manage');
        Route::put('/settings', [SystemSettingController::class, 'update'])->middleware('permission:settings.manage');

        // Admin-Only Downloadable Weekly Backups
        Route::get('/backup/status', [BackupController::class, 'status']);
        Route::get('/backup/download', [BackupController::class, 'download']);
        Route::post('/backup/token', [BackupController::class, 'issueToken']);
        Route::post('/backup/summarize', [BackupController::class, 'summarize']);
    });
});
