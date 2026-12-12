<?php

namespace App\Domains\Dashboard\Http\Controllers;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Employees\Models\DocumentExpiryAlert;
use App\Domains\Leave\Models\LeaveApplication;
use App\Domains\Leave\Services\LeaveService;
use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Employee;
use App\Domains\Payroll\Models\PayrollRun;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DubaiTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly LeaveService $leaveService) {}

    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $nowDubai = DubaiTime::now();
        $todayStr = $nowDubai->toDateString();

        $payload = [
            'dubai_time' => $nowDubai->format('Y-m-d H:i:s'),
            'timezone' => DubaiTime::timezone(),
            'role' => $user->role?->name,
            'modules_ready' => [
                'foundation_rbac' => true,
                'employees' => true,
                'attendance' => true,
                'leave' => true,
                'payroll' => true,
                'incentives' => true,
                'loans_and_settlement' => true,
                'reports' => true,
            ],
        ];

        if ($user->hasPermission('employees.view_all')) {
            $payload['organization'] = [
                'active_departments' => Department::query()->where('is_active', true)->count(),
                'active_employees' => Employee::query()->where('employment_status', 'active')->count(),
            ];
        } elseif ($user->hasPermission('employees.view_team')) {
            $managerEmpId = $user->employee_id;
            $payload['team'] = [
                'direct_reports' => $managerEmpId
                    ? Employee::query()->where('reporting_manager_id', $managerEmpId)->where('employment_status', 'active')->count()
                    : 0,
            ];
        }

        if ($user->hasPermission('attendance.view_all')) {
            $todayRecords = AttendanceDailyRecord::query()->whereDate('attendance_date', $todayStr)->get();
            $payload['attendance_today'] = [
                'date' => $todayStr,
                'present' => $todayRecords->whereIn('status', ['present', 'late'])->count(),
                'absent' => $todayRecords->where('status', 'absent')->count(),
                'late' => $todayRecords->where('status', 'late')->count(),
            ];
        }

        if ($user->hasPermission('leave.view_all')) {
            $payload['leave_overview'] = [
                'pending_requests' => LeaveApplication::query()->where('status', 'pending')->count(),
            ];
        } elseif ($user->hasPermission('leave.approve_team') && $user->employee_id) {
            $payload['leave_overview'] = [
                'pending_requests' => LeaveApplication::query()
                    ->where('status', 'pending')
                    ->whereHas('employee', fn ($q) => $q->where('reporting_manager_id', $user->employee_id))
                    ->count(),
            ];
        }

        // Strict backend confidentiality enforcement: financial KPIs exist ONLY for authorized roles
        if ($user->hasPermission('dashboard.financial')) {
            $latestRun = PayrollRun::query()
                ->where('period_year', $nowDubai->year)
                ->where('period_month', $nowDubai->month)
                ->latest('id')
                ->first();

            $payload['financial'] = [
                'currency' => config('hrms.currency', 'AED'),
                'monthly_payroll_expense' => $latestRun ? (string) $latestRun->total_net : '0.00',
                'payroll_status' => $latestRun?->status ?? 'not_initiated',
            ];
        }

        if ($user->employee_id) {
            $ownEmp = Employee::query()->whereKey($user->employee_id)->get();
            $ownRow = $this->leaveService->summarizeBalancesForEmployees($ownEmp, $nowDubai->year)->first();
            $payload['my_leave_balances'] = $ownRow ? $ownRow['balances'] : [];
        }

        if ($user->hasPermission('leave.view_all') || $user->hasPermission('leave.view_team')) {
            $scopeQuery = Employee::query()->where('employment_status', 'active');
            if (! $user->hasPermission('leave.view_all')) {
                $scopeQuery->where('reporting_manager_id', $user->employee_id ?? -1);
            }
            $summaryRows = $this->leaveService->summarizeBalancesForEmployees($scopeQuery->get(), $nowDubai->year);
            $totalAnnualRemaining = 0.0;
            foreach ($summaryRows as $row) {
                $annual = collect($row['balances'])->firstWhere('code', 'annual');
                $totalAnnualRemaining += (float) ($annual['remaining_days'] ?? 0);
            }
            $payload['leave_balance_overview'] = [
                'year' => $nowDubai->year,
                'employees_tracked' => $summaryRows->count(),
                'total_remaining_annual_days' => number_format($totalAnnualRemaining, 2, '.', ''),
            ];
        }

        if ($user->hasPermission('reports.hr')) {
            $payload['expiry_alerts_unread'] = DocumentExpiryAlert::query()->where('status', 'unread')->count();
        }

        return response()->json(['data' => $payload]);
    }
}
