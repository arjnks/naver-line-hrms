<?php

namespace App\Domains\Reporting\Services;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Employees\Models\EmployeeSalaryStructure;
use App\Domains\Leave\Models\LeaveApplication;
use App\Domains\Loans\Models\LoanAndAdvance;
use App\Domains\Organization\Models\Employee;
use App\Domains\Payroll\Models\OvertimeRecord;
use App\Domains\Payroll\Models\PayrollRecord;
use App\Domains\Payroll\Models\PayrollRun;
use App\Domains\Performance\Models\PerformanceAppraisal;
use App\Domains\Settlement\Models\FinalSettlement;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ReportService
{
    /**
     * @return array{title: string, columns: list<string>, rows: list<list<string|int|float>>, permission: string}
     */
    public function build(string $reportKey, Request $request, User $user): array
    {
        $now = DubaiTime::now();
        $year = $request->integer('year', $now->year);
        $month = $request->integer('month', $now->month);
        $deptId = $request->integer('department_id');
        $empId = $request->integer('employee_id');

        $definition = match ($reportKey) {
            'employee_master' => $this->employeeMaster($deptId, $empId, false),
            'department_employees' => $this->employeeMaster($deptId, $empId, true),
            'monthly_attendance' => $this->monthlyAttendance($year, $month, $deptId, $empId),
            'monthly_leave' => $this->monthlyLeave($year, $month, $deptId, $empId),
            'overtime' => $this->overtimeReport($year, $month, $deptId, $empId),
            'visa_expiry' => $this->idExpiryReport('visa', $deptId),
            'passport_expiry' => $this->idExpiryReport('passport', $deptId),
            'monthly_payroll_summary' => $this->monthlyPayrollSummary($year, $month, $deptId, $empId),
            'loan_and_advance' => $this->loanAndAdvanceReport($deptId, $empId),
            'salary_increments' => $this->salaryIncrementReport($deptId, $empId),
            'end_of_service' => $this->endOfServiceReport($deptId),
            'department_salary_cost' => $this->departmentSalaryCostReport($year, $month),
            'annual_payroll_summary' => $this->annualPayrollSummary($year),
            'performance_appraisals' => $this->performanceAppraisalsReport($year, $deptId, $empId),
            default => throw new NotFoundHttpException("Unknown report '{$reportKey}'."),
        };

        if (! $user->hasPermission($definition['permission'])) {
            throw new AccessDeniedHttpException('Forbidden. You do not have permission for this report.');
        }

        return $definition;
    }

    public function generateXlsxTempFile(string $title, array $columns, array $rows): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'nl_report_').'.xlsx';
        $writer = new Writer();
        $writer->openToFile($tmpPath);
        $writer->addRow(Row::fromValues([$title]));
        $writer->addRow(Row::fromValues($columns));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return $tmpPath;
    }

    private function employeeMaster(?int $deptId, ?int $empId, bool $groupByDept): array
    {
        $query = Employee::query()
            ->with(['department:id,name', 'designation:id,title', 'reportingManager:id,full_name'])
            ->when($deptId, fn ($q) => $q->where('department_id', $deptId))
            ->when($empId, fn ($q) => $q->where('id', $empId));

        if ($groupByDept) {
            $query->orderBy('department_id')->orderBy('employee_code');
        } else {
            $query->orderBy('employee_code');
        }

        $rows = $query->get()->map(fn (Employee $e) => [
            $e->employee_code,
            $e->full_name,
            $e->department?->name ?? '-',
            $e->designation?->title ?? '-',
            $e->date_of_joining->toDateString(),
            $e->employment_type,
            $e->employment_status,
            $e->reportingManager?->full_name ?? '-',
            $e->phone ?? '-',
            $e->email ?? '-',
        ])->all();

        return [
            'title' => $groupByDept ? 'Department-Wise Employee List' : 'Employee Master List',
            'permission' => 'reports.hr',
            'columns' => ['Emp ID', 'Full Name', 'Department', 'Designation', 'Joined', 'Type', 'Status', 'Manager', 'Phone', 'Email'],
            'rows' => $rows,
        ];
    }

    private function monthlyAttendance(int $year, int $month, ?int $deptId, ?int $empId): array
    {
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->startOfMonth()->toDateString();
        $end = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->endOfMonth()->toDateString();

        $employees = Employee::query()
            ->with('department:id,name')
            ->where('employment_status', 'active')
            ->when($deptId, fn ($q) => $q->where('department_id', $deptId))
            ->when($empId, fn ($q) => $q->where('id', $empId))
            ->orderBy('employee_code')
            ->get();

        $records = AttendanceDailyRecord::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('attendance_date', [$start, $end])
            ->get()
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $emp) use ($records) {
            $recs = $records->get($emp->id, collect());

            return [
                $emp->employee_code,
                $emp->full_name,
                $emp->department?->name ?? '-',
                $recs->where('status', 'present')->count(),
                $recs->where('status', 'late')->count(),
                $recs->where('status', 'absent')->count(),
                $recs->where('status', 'on_leave')->count(),
                $recs->where('status', 'incomplete')->count(),
                round(((int) $recs->sum('worked_minutes')) / 60, 2),
                round(((int) $recs->sum('overtime_minutes')) / 60, 2),
            ];
        })->all();

        return [
            'title' => sprintf('Monthly Attendance Report (%04d-%02d)', $year, $month),
            'permission' => 'reports.hr',
            'columns' => ['Emp ID', 'Name', 'Department', 'Present', 'Late', 'Absent', 'On Leave', 'Incomplete', 'Worked Hrs', 'OT Hrs'],
            'rows' => $rows,
        ];
    }

    private function monthlyLeave(int $year, int $month, ?int $deptId, ?int $empId): array
    {
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->startOfMonth()->toDateString();
        $end = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->endOfMonth()->toDateString();

        $rows = LeaveApplication::query()
            ->with(['employee.department:id,name', 'leaveType:id,name,is_paid'])
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->when($deptId, fn ($q) => $q->whereHas('employee', fn ($sq) => $sq->where('department_id', $deptId)))
            ->when($empId, fn ($q) => $q->where('employee_id', $empId))
            ->orderBy('start_date')
            ->get()
            ->map(fn (LeaveApplication $a) => [
                $a->employee?->employee_code ?? '-',
                $a->employee?->full_name ?? '-',
                $a->employee?->department?->name ?? '-',
                $a->leaveType?->name ?? '-',
                $a->leaveType?->is_paid ? 'Paid' : 'Unpaid',
                $a->start_date->toDateString(),
                $a->end_date->toDateString(),
                (string) $a->total_days,
            ])
            ->all();

        return [
            'title' => sprintf('Monthly Leave Report (%04d-%02d)', $year, $month),
            'permission' => 'reports.hr',
            'columns' => ['Emp ID', 'Name', 'Department', 'Leave Type', 'Paid/Unpaid', 'Start Date', 'End Date', 'Days'],
            'rows' => $rows,
        ];
    }

    private function overtimeReport(int $year, int $month, ?int $deptId, ?int $empId): array
    {
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->startOfMonth()->toDateString();
        $end = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->endOfMonth()->toDateString();

        $rows = OvertimeRecord::query()
            ->with(['employee.department:id,name'])
            ->whereBetween('work_date', [$start, $end])
            ->when($deptId, fn ($q) => $q->whereHas('employee', fn ($sq) => $sq->where('department_id', $deptId)))
            ->when($empId, fn ($q) => $q->where('employee_id', $empId))
            ->orderBy('work_date')
            ->get()
            ->map(fn (OvertimeRecord $ot) => [
                $ot->employee?->employee_code ?? '-',
                $ot->employee?->full_name ?? '-',
                $ot->employee?->department?->name ?? '-',
                $ot->work_date->toDateString(),
                round($ot->approved_minutes / 60, 2),
                (string) ($ot->rate_multiplier ?? 'Policy Default'),
                $ot->status,
            ])
            ->all();

        return [
            'title' => sprintf('Overtime Report (%04d-%02d)', $year, $month),
            'permission' => 'reports.hr',
            'columns' => ['Emp ID', 'Name', 'Department', 'Work Date', 'Approved Hours', 'Multiplier', 'Status'],
            'rows' => $rows,
        ];
    }

    private function idExpiryReport(string $field, ?int $deptId): array
    {
        $col = $field === 'passport' ? 'passport_expiry' : 'visa_expiry';
        $numCol = $field === 'passport' ? 'passport_number' : 'visa_type';
        $today = CarbonImmutable::parse(DubaiTime::todayDate(), DubaiTime::timezone());

        $rows = Employee::query()
            ->with('department:id,name')
            ->where('employment_status', 'active')
            ->whereNotNull($col)
            ->when($deptId, fn ($q) => $q->where('department_id', $deptId))
            ->orderBy($col)
            ->get()
            ->map(function (Employee $e) use ($col, $numCol, $today) {
                $exp = CarbonImmutable::parse($e->{$col}->toDateString(), DubaiTime::timezone());
                $days = (int) $today->diffInDays($exp, false);

                return [
                    $e->employee_code,
                    $e->full_name,
                    $e->department?->name ?? '-',
                    (string) ($e->{$numCol} ?? '-'),
                    $exp->toDateString(),
                    $days < 0 ? 'Expired' : "{$days} days",
                ];
            })
            ->all();

        return [
            'title' => $field === 'passport' ? 'Passport Expiry Report' : 'Visa Expiry Report',
            'permission' => 'reports.hr',
            'columns' => ['Emp ID', 'Name', 'Department', $field === 'passport' ? 'Passport No' : 'Visa Type', 'Expiry Date', 'Status'],
            'rows' => $rows,
        ];
    }

    private function monthlyPayrollSummary(int $year, int $month, ?int $deptId, ?int $empId): array
    {
        $rows = PayrollRecord::query()
            ->whereHas('payrollRun', fn ($q) => $q->where('period_year', $year)->where('period_month', $month))
            ->when($deptId, fn ($q) => $q->whereHas('employee', fn ($sq) => $sq->where('department_id', $deptId)))
            ->when($empId, fn ($q) => $q->where('employee_id', $empId))
            ->orderBy('employee_code_snap')
            ->get()
            ->map(fn (PayrollRecord $r) => [
                $r->employee_code_snap,
                $r->employee_name_snap,
                $r->department_name_snap,
                $r->basic_salary,
                $r->total_allowances,
                $r->overtime_amount,
                $r->bonus_amount,
                $r->incentive_amount,
                $r->total_deductions,
                $r->net_salary,
            ])
            ->all();

        $currency = config('hrms.currency', 'AED');

        return [
            'title' => sprintf('Monthly Payroll Summary (%04d-%02d) - %s', $year, $month, $currency),
            'permission' => 'reports.financial',
            'columns' => ['Emp ID', 'Name', 'Department', 'Basic', 'Allowances', 'OT', 'Bonus', 'Incentive', 'Deductions', 'Net Salary'],
            'rows' => $rows,
        ];
    }

    private function loanAndAdvanceReport(?int $deptId, ?int $empId): array
    {
        $rows = LoanAndAdvance::query()
            ->with('employee.department:id,name')
            ->when($deptId, fn ($q) => $q->whereHas('employee', fn ($sq) => $sq->where('department_id', $deptId)))
            ->when($empId, fn ($q) => $q->where('employee_id', $empId))
            ->orderByDesc('id')
            ->get()
            ->map(fn (LoanAndAdvance $l) => [
                $l->employee?->employee_code ?? '-',
                $l->employee?->full_name ?? '-',
                $l->employee?->department?->name ?? '-',
                strtoupper($l->request_type),
                $l->requested_amount,
                $l->approved_amount ?? '-',
                $l->repayment_months,
                $l->outstanding_balance,
                $l->status,
            ])
            ->all();

        $currency = config('hrms.currency', 'AED');

        return [
            'title' => "Loan and Salary Advance Report ({$currency})",
            'permission' => 'reports.financial',
            'columns' => ['Emp ID', 'Name', 'Department', 'Type', 'Requested', 'Approved', 'Months', 'Outstanding', 'Status'],
            'rows' => $rows,
        ];
    }

    private function salaryIncrementReport(?int $deptId, ?int $empId): array
    {
        $rows = EmployeeSalaryStructure::query()
            ->with(['employee.department:id,name'])
            ->when($deptId, fn ($q) => $q->whereHas('employee', fn ($sq) => $sq->where('department_id', $deptId)))
            ->when($empId, fn ($q) => $q->where('employee_id', $empId))
            ->orderByDesc('effective_from')
            ->get()
            ->map(fn (EmployeeSalaryStructure $s) => [
                $s->employee?->employee_code ?? '-',
                $s->employee?->full_name ?? '-',
                $s->employee?->department?->name ?? '-',
                $s->effective_from->toDateString(),
                $s->basic_salary,
                $s->gross_salary,
                $s->status,
                $s->revision_reason ?? '-',
            ])
            ->all();

        $currency = config('hrms.currency', 'AED');

        return [
            'title' => "Salary Increment & Revision Report ({$currency})",
            'permission' => 'reports.financial',
            'columns' => ['Emp ID', 'Name', 'Department', 'Effective From', 'Basic', 'Gross', 'Status', 'Reason'],
            'rows' => $rows,
        ];
    }

    private function endOfServiceReport(?int $deptId): array
    {
        $rows = FinalSettlement::query()
            ->with(['employee.department:id,name', 'resignation'])
            ->when($deptId, fn ($q) => $q->whereHas('employee', fn ($sq) => $sq->where('department_id', $deptId)))
            ->orderByDesc('id')
            ->get()
            ->map(fn (FinalSettlement $s) => [
                $s->employee?->employee_code ?? '-',
                $s->employee?->full_name ?? '-',
                $s->employee?->department?->name ?? '-',
                $s->resignation?->last_working_day?->toDateString() ?? '-',
                $s->service_years,
                $s->gratuity_amount,
                $s->leave_encashment_amount,
                $s->loan_deduction_amount,
                $s->net_settlement_amount,
                $s->status,
            ])
            ->all();

        $currency = config('hrms.currency', 'AED');

        return [
            'title' => "End-of-Service & Final Settlement Report ({$currency})",
            'permission' => 'reports.financial',
            'columns' => ['Emp ID', 'Name', 'Department', 'LWD', 'Service Yrs', 'Gratuity', 'Leave Encash', 'Loan Clear', 'Net Settlement', 'Status'],
            'rows' => $rows,
        ];
    }

    private function departmentSalaryCostReport(int $year, int $month): array
    {
        $rows = PayrollRecord::query()
            ->whereHas('payrollRun', fn ($q) => $q->where('period_year', $year)->where('period_month', $month))
            ->get()
            ->groupBy('department_name_snap')
            ->map(fn ($g, $dept) => [
                $dept,
                $g->count(),
                number_format((float) $g->sum('basic_salary'), 2, '.', ''),
                number_format((float) $g->sum('total_allowances'), 2, '.', ''),
                number_format((float) $g->sum('overtime_amount'), 2, '.', ''),
                number_format((float) $g->sum('bonus_amount') + (float) $g->sum('incentive_amount'), 2, '.', ''),
                number_format((float) $g->sum('total_deductions'), 2, '.', ''),
                number_format((float) $g->sum('net_salary'), 2, '.', ''),
            ])
            ->values()
            ->all();

        $currency = config('hrms.currency', 'AED');

        return [
            'title' => sprintf('Department-Wise Salary Cost Report (%04d-%02d) - %s', $year, $month, $currency),
            'permission' => 'reports.financial',
            'columns' => ['Department', 'Headcount', 'Basic', 'Allowances', 'OT', 'Bonus & Incentives', 'Deductions', 'Net Cost'],
            'rows' => $rows,
        ];
    }

    private function annualPayrollSummary(int $year): array
    {
        $rows = PayrollRun::query()
            ->where('period_year', $year)
            ->orderBy('period_month')
            ->get()
            ->map(fn (PayrollRun $r) => [
                sprintf('%04d-%02d', $r->period_year, $r->period_month),
                ucfirst($r->run_type),
                $r->records()->count(),
                $r->total_gross,
                $r->total_earnings,
                $r->total_deductions,
                $r->total_net,
                $r->status,
            ])
            ->all();

        $currency = config('hrms.currency', 'AED');

        return [
            'title' => "Annual Payroll Summary ({$year}) - {$currency}",
            'permission' => 'reports.financial',
            'columns' => ['Period', 'Type', 'Employees', 'Total Gross', 'Total Earnings', 'Total Deductions', 'Total Net', 'Status'],
            'rows' => $rows,
        ];
    }

    private function performanceAppraisalsReport(int $year, ?int $deptId, ?int $empId): array
    {
        $rows = PerformanceAppraisal::query()
            ->with(['cycle:id,name,period_start,period_end', 'employee.department:id,name'])
            ->whereHas('cycle', fn ($q) => $q->whereDate('period_end', '>=', "{$year}-01-01")->whereDate('period_start', '<=', "{$year}-12-31"))
            ->when($deptId, fn ($q) => $q->whereHas('employee', fn ($sq) => $sq->where('department_id', $deptId)))
            ->when($empId, fn ($q) => $q->where('employee_id', $empId))
            ->orderByDesc('id')
            ->get()
            ->map(fn (PerformanceAppraisal $a) => [
                $a->employee?->employee_code ?? '-',
                $a->employee?->full_name ?? '-',
                $a->employee?->department?->name ?? '-',
                $a->cycle?->name ?? '-',
                $a->cycle ? ($a->cycle->period_start->toDateString().' to '.$a->cycle->period_end->toDateString()) : '-',
                $a->self_rating !== null ? "{$a->self_rating}/5" : '-',
                $a->manager_rating !== null ? "{$a->manager_rating}/5" : '-',
                $a->overall_score ?? '-',
                str_replace('_', ' ', ucfirst($a->status)),
            ])
            ->all();

        return [
            'title' => "Performance Appraisal Report ({$year})",
            'permission' => 'reports.hr',
            'columns' => ['Emp ID', 'Name', 'Department', 'Cycle', 'Period', 'Self Rating', 'Manager Rating', 'Overall Score', 'Status'],
            'rows' => $rows,
        ];
    }
}
