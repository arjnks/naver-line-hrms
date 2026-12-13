<?php

namespace App\Domains\Payroll\Services;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Models\EmployeeSalaryStructure;
use App\Domains\Leave\Models\LeaveApplication;
use App\Domains\Organization\Models\Employee;
use App\Domains\Payroll\Models\Bonus;
use App\Domains\Payroll\Models\OvertimeRecord;
use App\Domains\Payroll\Models\PayrollAdjustment;
use App\Domains\Payroll\Models\PayrollApproval;
use App\Domains\Payroll\Models\PayrollPolicy;
use App\Domains\Payroll\Models\PayrollRecord;
use App\Domains\Payroll\Models\PayrollRecordLine;
use App\Domains\Payroll\Models\PayrollRun;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function createRun(
        int $year,
        int $month,
        string $cutoffDate,
        PayrollPolicy $policy,
        string $runType,
        ?int $parentRunId,
        User $actor,
    ): PayrollRun {
        $tz = DubaiTime::timezone();
        $periodStart = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $tz)->startOfMonth();
        if (CarbonImmutable::parse($cutoffDate, $tz)->startOfDay()->lt($periodStart)) {
            throw ValidationException::withMessages([
                'cutoff_date' => ["Cutoff date ({$cutoffDate}) cannot be earlier than the payroll period start ({$periodStart->toDateString()})."],
            ]);
        }

        if ($runType === 'regular') {
            $exists = PayrollRun::query()
                ->where('period_year', $year)
                ->where('period_month', $month)
                ->where('run_type', 'regular')
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'period_month' => ["A regular payroll run already exists for {$year}-{$month}."],
                ]);
            }
        }

        return DB::transaction(function () use ($year, $month, $cutoffDate, $policy, $runType, $parentRunId, $actor) {
            $run = PayrollRun::query()->create([
                'period_year' => $year,
                'period_month' => $month,
                'cutoff_date' => $cutoffDate,
                'payroll_policy_id' => $policy->id,
                'run_type' => $runType,
                'parent_payroll_run_id' => $parentRunId,
                'status' => 'draft',
                'prepared_by' => $actor->id,
            ]);

            PayrollApproval::query()->create([
                'payroll_run_id' => $run->id,
                'stage' => 'prepared',
                'acted_by' => $actor->id,
                'comments' => 'Payroll run created',
                'acted_at' => now('UTC'),
            ]);

            $this->auditLogger->record('payroll.run_created', $run, null, $run->toArray(), $actor->id);

            return $run->load(['policy', 'preparedBy:id,username,name', 'approvals.actedBy:id,username,name']);
        });
    }

    public function calculateRun(PayrollRun $run, User $actor): PayrollRun
    {
        if ($run->status === 'finalized' || $run->status === 'approved') {
            throw ValidationException::withMessages([
                'status' => ['Approved or finalized payroll runs cannot be recalculated. Create an adjustment run instead.'],
            ]);
        }

        $policy = $run->policy()->firstOrFail();
        $tz = DubaiTime::timezone();
        $periodStart = CarbonImmutable::create($run->period_year, $run->period_month, 1, 0, 0, 0, $tz)->startOfMonth();
        $periodEnd = CarbonImmutable::parse($run->cutoff_date->toDateString(), $tz)->endOfDay();
        if ($periodEnd->lt($periodStart)) {
            throw ValidationException::withMessages([
                'cutoff_date' => ["Run #{$run->id} has cutoff date {$run->cutoff_date->toDateString()}, which is before {$periodStart->toDateString()}. Delete this draft run and recreate it with a valid cutoff date."],
            ]);
        }
        $calendarDaysInMonth = $periodStart->daysInMonth;

        $divisor = $policy->daily_rate_basis === 'fixed_days'
            ? (string) $policy->fixed_days_divisor
            : number_format($calendarDaysInMonth, 2, '.', '');

        return DB::transaction(function () use ($run, $policy, $tz, $periodStart, $periodEnd, $calendarDaysInMonth, $divisor, $actor) {
            $run->records()->delete();

            $employees = Employee::query()
                ->with(['department:id,name', 'designation:id,title'])
                ->whereDate('date_of_joining', '<=', $periodEnd->toDateString())
                ->where(function ($q) use ($periodStart) {
                    $q->where('employment_status', 'active')
                        ->orWhere(function ($q2) use ($periodStart) {
                            $q2->whereIn('employment_status', ['resigned', 'terminated'])
                                ->whereNotNull('last_working_day')
                                ->whereDate('last_working_day', '>=', $periodStart->toDateString());
                        });
                })
                ->orderBy('employee_code')
                ->get();

            $totalGross = '0.00';
            $totalEarnings = '0.00';
            $totalDeductions = '0.00';
            $totalNet = '0.00';

            $hasIncentivesTable = Schema::hasTable('sales_incentive_records');
            $hasLoansTable = Schema::hasTable('loan_repayment_schedules');

            foreach ($employees as $emp) {
                $structure = EmployeeSalaryStructure::query()
                    ->with('items.component')
                    ->where('employee_id', $emp->id)
                    ->whereDate('effective_from', '<=', $periodEnd->toDateString())
                    ->where(function ($q) use ($periodStart) {
                        $q->whereNull('effective_to')
                            ->orWhereDate('effective_to', '>=', $periodStart->toDateString());
                    })
                    ->orderByDesc('effective_from')
                    ->first();

                if (! $structure) {
                    continue;
                }

                $basicSalary = (string) $structure->basic_salary;
                $grossSalary = (string) $structure->gross_salary;
                $totalAllowances = bcsub($grossSalary, $basicSalary, 2);

                // Mid-month joiner / exit proration when enabled in policy
                $periodStartDay = $periodStart->startOfDay();
                $periodEndDay = $periodEnd->startOfDay();
                $nonEmployedDays = 0.0;
                if ($emp->last_working_day && CarbonImmutable::parse($emp->last_working_day->toDateString(), $tz)->startOfDay()->lt($periodStartDay)) {
                    continue;
                }
                if ($policy->prorate_mid_month) {
                    $joinDate = $emp->date_of_joining
                        ? CarbonImmutable::parse($emp->date_of_joining->toDateString(), $tz)->startOfDay()
                        : $periodStartDay;
                    $preJoinDays = $joinDate->gt($periodStartDay) ? (float) $periodStartDay->diffInDays($joinDate) : 0.0;

                    $postExitDays = 0.0;
                    if ($emp->last_working_day) {
                        $lwd = CarbonImmutable::parse($emp->last_working_day->toDateString(), $tz)->startOfDay();
                        if ($lwd->lt($periodEndDay)) {
                            $postExitDays = (float) $lwd->diffInDays($periodEndDay);
                        }
                    }

                    $nonEmployedDays = min((float) $calendarDaysInMonth, $preJoinDays + $postExitDays);
                }

                // Unpaid leave days in period
                $unpaidLeaveDays = $this->countUnpaidLeaveDays($emp->id, $periodStart, $periodEnd);

                // Absent days in period from attendance
                $absentDays = (float) AttendanceDailyRecord::query()
                    ->where('employee_id', $emp->id)
                    ->whereBetween('attendance_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                    ->where('status', 'absent')
                    ->count();

                // Overtime calculation (approved overtime_records OR approved attendance overtime)
                $approvedOtRecords = OvertimeRecord::query()
                    ->where('employee_id', $emp->id)
                    ->where('status', 'approved')
                    ->whereBetween('work_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                    ->get();

                $otMinutes = (int) $approvedOtRecords->sum('approved_minutes');
                $otBaseAmount = $policy->overtime_base === 'gross_salary' ? $grossSalary : $basicSalary;
                $hourlyRate = bcdiv($otBaseAmount, (string) $policy->overtime_monthly_hours, 4);

                $overtimeAmount = '0.00';
                foreach ($approvedOtRecords as $ot) {
                    $hours = bcdiv((string) $ot->approved_minutes, '60', 4);
                    $mult = (string) ($ot->rate_multiplier ?? $policy->overtime_rate_multiplier);
                    $lineAmt = bcmul(bcmul($hourlyRate, $hours, 4), $mult, 2);
                    $overtimeAmount = bcadd($overtimeAmount, $lineAmt, 2);
                }

                // Approved bonuses for period
                $approvedBonuses = Bonus::query()
                    ->where('employee_id', $emp->id)
                    ->where('period_year', $run->period_year)
                    ->where('period_month', $run->period_month)
                    ->where('status', 'approved')
                    ->get();

                $bonusAmount = '0.00';
                foreach ($approvedBonuses as $bonus) {
                    $bonusAmount = bcadd($bonusAmount, (string) $bonus->amount, 2);
                }

                // Approved sales incentives (Phase 6 integration hook)
                $incentiveAmount = '0.00';
                $incentiveRows = collect();
                if ($hasIncentivesTable) {
                    $incentiveRows = DB::table('sales_incentive_records')
                        ->where('employee_id', $emp->id)
                        ->where('period_year', $run->period_year)
                        ->where('period_month', $run->period_month)
                        ->where('status', 'approved')
                        ->get();
                    foreach ($incentiveRows as $inc) {
                        $amt = (string) ($inc->approved_incentive ?? $inc->calculated_incentive);
                        $incentiveAmount = bcadd($incentiveAmount, $amt, 2);
                    }
                }

                // Approved one-off payroll adjustments (earnings and deductions)
                $approvedAdjustments = PayrollAdjustment::query()
                    ->where('employee_id', $emp->id)
                    ->where('period_year', $run->period_year)
                    ->where('period_month', $run->period_month)
                    ->where('status', 'approved')
                    ->get();

                $otherEarningsAmount = '0.00';
                $earningAdjustments = $approvedAdjustments->where('adjustment_type', 'earning')->values();
                $deductionAdjustments = $approvedAdjustments->where('adjustment_type', 'deduction')->values();
                foreach ($earningAdjustments as $adj) {
                    $otherEarningsAmount = bcadd($otherEarningsAmount, (string) $adj->amount, 2);
                }

                $empEarnings = bcadd(
                    bcadd($grossSalary, $overtimeAmount, 2),
                    bcadd(bcadd($bonusAmount, $incentiveAmount, 2), $otherEarningsAmount, 2),
                    2
                );

                // Recurring deductions defined inside employee salary structure + Unpaid Leave + Absent + Loans + Other Adjustments
                $empDeductions = '0.00';
                $deductionLines = [];

                foreach ($structure->items as $sItem) {
                    if ($sItem->component?->component_type === 'deduction' && (float) $sItem->amount > 0) {
                        $amt = number_format((float) $sItem->amount, 2, '.', '');
                        $empDeductions = bcadd($empDeductions, $amt, 2);
                        $deductionLines[] = [
                            'code' => $sItem->component->code,
                            'label' => $sItem->component->name,
                            'amount' => $amt,
                            'source_type' => null,
                            'source_id' => null,
                        ];
                    }
                }

                if ($nonEmployedDays > 0) {
                    $dailyGrossRate = bcdiv($grossSalary, $divisor, 4);
                    $prorationDed = bcmul($dailyGrossRate, number_format($nonEmployedDays, 2, '.', ''), 2);
                    if (bccomp($prorationDed, $grossSalary, 2) > 0) {
                        $prorationDed = $grossSalary;
                    }
                    $empDeductions = bcadd($empDeductions, $prorationDed, 2);
                    $deductionLines[] = [
                        'code' => 'PRORATION_DED',
                        'label' => "Mid-Month Proration ({$nonEmployedDays} non-employed days)",
                        'amount' => $prorationDed,
                        'source_type' => null,
                        'source_id' => null,
                    ];
                }

                if ($unpaidLeaveDays > 0) {
                    $base = $policy->unpaid_leave_deduction_basis === 'basic_daily' ? $basicSalary : $grossSalary;
                    $dailyRate = bcdiv($base, $divisor, 4);
                    $unpaidDed = bcmul($dailyRate, number_format($unpaidLeaveDays, 2, '.', ''), 2);
                    $empDeductions = bcadd($empDeductions, $unpaidDed, 2);
                    $deductionLines[] = [
                        'code' => 'UNPAID_LEAVE',
                        'label' => "Unpaid Leave ({$unpaidLeaveDays} days)",
                        'amount' => $unpaidDed,
                        'source_type' => null,
                        'source_id' => null,
                    ];
                }

                if ($absentDays > 0 && $policy->absent_deduction_basis !== 'none') {
                    $base = $policy->absent_deduction_basis === 'basic_daily' ? $basicSalary : $grossSalary;
                    $dailyRate = bcdiv($base, $divisor, 4);
                    $absentDed = bcmul($dailyRate, number_format($absentDays, 2, '.', ''), 2);
                    $empDeductions = bcadd($empDeductions, $absentDed, 2);
                    $deductionLines[] = [
                        'code' => 'ABSENT_DED',
                        'label' => "Absence Deduction ({$absentDays} days)",
                        'amount' => $absentDed,
                        'source_type' => null,
                        'source_id' => null,
                    ];
                }

                if ($hasLoansTable) {
                    $dueInstalments = DB::table('loan_repayment_schedules')
                        ->join('loans_and_advances', 'loans_and_advances.id', '=', 'loan_repayment_schedules.loan_id')
                        ->where('loans_and_advances.employee_id', $emp->id)
                        ->whereIn('loans_and_advances.status', ['disbursed', 'repaying'])
                        ->where('loan_repayment_schedules.due_year', $run->period_year)
                        ->where('loan_repayment_schedules.due_month', $run->period_month)
                        ->where('loan_repayment_schedules.status', 'pending')
                        ->select('loan_repayment_schedules.*')
                        ->get();

                    foreach ($dueInstalments as $inst) {
                        $amt = number_format((float) $inst->scheduled_amount, 2, '.', '');
                        $empDeductions = bcadd($empDeductions, $amt, 2);
                        $deductionLines[] = [
                            'code' => 'LOAN_INSTALMENT',
                            'label' => "Loan/Advance Instalment #{$inst->instalment_number}",
                            'amount' => $amt,
                            'source_type' => 'loan_repayment_schedules',
                            'source_id' => $inst->id,
                        ];
                    }
                }

                foreach ($deductionAdjustments as $adj) {
                    $amt = number_format((float) $adj->amount, 2, '.', '');
                    $empDeductions = bcadd($empDeductions, $amt, 2);
                    $deductionLines[] = [
                        'code' => 'OTHER_DEDUCTION',
                        'label' => $adj->title,
                        'amount' => $amt,
                        'source_type' => PayrollAdjustment::class,
                        'source_id' => $adj->id,
                    ];
                }

                $netSalary = bcsub($empEarnings, $empDeductions, 2);
                $paidDays = max(0, $calendarDaysInMonth - $nonEmployedDays - $unpaidLeaveDays - ($policy->absent_deduction_basis !== 'none' ? $absentDays : 0));

                $record = PayrollRecord::query()->create([
                    'payroll_run_id' => $run->id,
                    'employee_id' => $emp->id,
                    'salary_structure_id' => $structure->id,
                    'employee_code_snap' => $emp->employee_code,
                    'employee_name_snap' => $emp->full_name,
                    'department_name_snap' => $emp->department?->name ?? 'Unassigned',
                    'designation_name_snap' => $emp->designation?->title ?? 'Unassigned',
                    'bank_name_snap' => $emp->bank_name,
                    'iban_snap' => $emp->iban,
                    'paid_days' => number_format($paidDays, 2, '.', ''),
                    'unpaid_leave_days' => number_format($unpaidLeaveDays, 2, '.', ''),
                    'absent_days' => number_format($absentDays, 2, '.', ''),
                    'overtime_minutes' => $otMinutes,
                    'basic_salary' => $basicSalary,
                    'total_allowances' => $totalAllowances,
                    'gross_salary' => $grossSalary,
                    'overtime_amount' => $overtimeAmount,
                    'bonus_amount' => $bonusAmount,
                    'incentive_amount' => $incentiveAmount,
                    'other_earnings' => $otherEarningsAmount,
                    'total_earnings' => $empEarnings,
                    'total_deductions' => $empDeductions,
                    'net_salary' => $netSalary,
                    'calculation_meta_json' => [
                        'policy_name' => $policy->name,
                        'daily_divisor' => $divisor,
                        'calendar_days' => $calendarDaysInMonth,
                        'pending_ot_count' => OvertimeRecord::query()
                            ->where('employee_id', $emp->id)
                            ->where('status', 'pending')
                            ->whereBetween('work_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                            ->count(),
                        'unsynced_attendance_ot_count' => AttendanceDailyRecord::query()
                            ->where('employee_id', $emp->id)
                            ->where('overtime_minutes', '>', 0)
                            ->whereBetween('attendance_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                            ->whereNotExists(function ($q) {
                                $q->select(DB::raw(1))
                                    ->from('overtime_records')
                                    ->whereColumn('overtime_records.attendance_daily_record_id', 'attendance_daily_records.id');
                            })
                            ->count(),
                    ],
                ]);

                // Itemized Earnings Lines
                foreach ($structure->items as $sItem) {
                    if ($sItem->component?->component_type === 'earning' && (float) $sItem->amount > 0) {
                        PayrollRecordLine::query()->create([
                            'payroll_record_id' => $record->id,
                            'line_type' => 'earning',
                            'code' => $sItem->component->code,
                            'label' => $sItem->component->name,
                            'amount' => $sItem->amount,
                        ]);
                    }
                }

                if (bccomp($overtimeAmount, '0.00', 2) > 0) {
                    PayrollRecordLine::query()->create([
                        'payroll_record_id' => $record->id,
                        'line_type' => 'earning',
                        'code' => 'OVERTIME',
                        'label' => "Overtime ({$otMinutes} mins)",
                        'amount' => $overtimeAmount,
                    ]);
                }

                foreach ($approvedBonuses as $bonus) {
                    PayrollRecordLine::query()->create([
                        'payroll_record_id' => $record->id,
                        'line_type' => 'earning',
                        'code' => 'BONUS',
                        'label' => $bonus->title,
                        'amount' => $bonus->amount,
                        'source_type' => Bonus::class,
                        'source_id' => $bonus->id,
                    ]);
                }

                foreach ($incentiveRows as $inc) {
                    PayrollRecordLine::query()->create([
                        'payroll_record_id' => $record->id,
                        'line_type' => 'earning',
                        'code' => 'SALES_INCENTIVE',
                        'label' => 'Sales Incentive',
                        'amount' => $inc->approved_incentive ?? $inc->calculated_incentive,
                        'source_type' => 'sales_incentive_records',
                        'source_id' => $inc->id,
                    ]);
                }

                foreach ($earningAdjustments as $adj) {
                    PayrollRecordLine::query()->create([
                        'payroll_record_id' => $record->id,
                        'line_type' => 'earning',
                        'code' => 'OTHER_EARNING',
                        'label' => $adj->title,
                        'amount' => $adj->amount,
                        'source_type' => PayrollAdjustment::class,
                        'source_id' => $adj->id,
                    ]);
                }

                foreach ($deductionLines as $dLine) {
                    PayrollRecordLine::query()->create([
                        'payroll_record_id' => $record->id,
                        'line_type' => 'deduction',
                        'code' => $dLine['code'],
                        'label' => $dLine['label'],
                        'amount' => $dLine['amount'],
                        'source_type' => $dLine['source_type'],
                        'source_id' => $dLine['source_id'],
                    ]);
                }

                $totalGross = bcadd($totalGross, $grossSalary, 2);
                $totalEarnings = bcadd($totalEarnings, $empEarnings, 2);
                $totalDeductions = bcadd($totalDeductions, $empDeductions, 2);
                $totalNet = bcadd($totalNet, $netSalary, 2);
            }

            $run->update([
                'status' => 'calculated',
                'total_gross' => $totalGross,
                'total_earnings' => $totalEarnings,
                'total_deductions' => $totalDeductions,
                'total_net' => $totalNet,
            ]);

            PayrollApproval::query()->create([
                'payroll_run_id' => $run->id,
                'stage' => 'calculated',
                'acted_by' => $actor->id,
                'comments' => 'Payroll calculated',
                'acted_at' => now('UTC'),
            ]);

            $this->auditLogger->record('payroll.calculated', $run, null, [
                'total_net' => $totalNet,
                'employee_count' => $run->records()->count(),
            ], $actor->id);

            return $run->fresh(['policy', 'records.lines', 'approvals.actedBy:id,username,name']);
        });
    }

    public function transitionStage(PayrollRun $run, string $action, ?string $comments, User $actor): PayrollRun
    {
        $validTransitions = [
            'review' => ['from' => ['calculated'], 'to' => 'reviewed'],
            'approve' => ['from' => ['calculated', 'reviewed'], 'to' => 'approved'],
            'finalize' => ['from' => ['approved'], 'to' => 'finalized'],
            'reject' => ['from' => ['calculated', 'reviewed', 'approved'], 'to' => 'draft'],
        ];

        if (! isset($validTransitions[$action])) {
            throw ValidationException::withMessages(['action' => ['Unsupported payroll transition.']]);
        }

        $rule = $validTransitions[$action];
        if (! in_array($run->status, $rule['from'], true)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot '{$action}' payroll from status '{$run->status}'."],
            ]);
        }

        return DB::transaction(function () use ($run, $action, $rule, $comments, $actor) {
            $oldStatus = $run->status;
            $newStatus = $rule['to'];

            $update = ['status' => $newStatus];
            if ($newStatus === 'finalized') {
                $update['finalized_at'] = now('UTC');
                $this->lockPeriodDependencies($run);
            }

            $run->update($update);

            PayrollApproval::query()->create([
                'payroll_run_id' => $run->id,
                'stage' => $action === 'reject' ? 'rejected' : $newStatus,
                'acted_by' => $actor->id,
                'comments' => $comments,
                'acted_at' => now('UTC'),
            ]);

            $this->auditLogger->record(
                eventType: "payroll.{$action}",
                auditable: $run,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => $newStatus, 'comments' => $comments],
                actorUserId: $actor->id,
            );

            return $run->fresh(['policy', 'records.lines', 'approvals.actedBy:id,username,name']);
        });
    }

    /**
     * Import daily attendance overtime (> 0 minutes) for a calendar month into overtime_records
     * as pending approvals, skipping days already imported from attendance.
     *
     * @return array{created: int, skipped: int}
     */
    public function syncAttendanceOvertime(int $year, int $month, User $actor): array
    {
        $tz = DubaiTime::timezone();
        $periodStart = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $tz)->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();

        $dailyRows = AttendanceDailyRecord::query()
            ->whereBetween('attendance_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->where('overtime_minutes', '>', 0)
            ->orderBy('attendance_date')
            ->get();

        $created = 0;
        $skipped = 0;

        foreach ($dailyRows as $att) {
            $workDate = $att->attendance_date->toDateString();
            $exists = OvertimeRecord::query()
                ->where(function ($q) use ($att, $workDate) {
                    $q->where('attendance_daily_record_id', $att->id)
                        ->orWhere(function ($q2) use ($att, $workDate) {
                            $q2->where('employee_id', $att->employee_id)
                                ->whereDate('work_date', $workDate)
                                ->where('source', 'attendance');
                        });
                })
                ->exists();

            if ($exists) {
                $skipped++;

                continue;
            }

            OvertimeRecord::query()->create([
                'employee_id' => $att->employee_id,
                'attendance_daily_record_id' => $att->id,
                'work_date' => $workDate,
                'raw_minutes' => $att->overtime_minutes,
                'approved_minutes' => $att->overtime_minutes,
                'source' => 'attendance',
                'status' => 'pending',
                'notes' => 'Synced from daily attendance overtime',
            ]);
            $created++;
        }

        $this->auditLogger->record(
            eventType: 'overtime.synced_from_attendance',
            newValues: ['year' => $year, 'month' => $month, 'created' => $created, 'skipped' => $skipped],
            actorUserId: $actor->id,
        );

        return ['created' => $created, 'skipped' => $skipped];
    }

    public function approvePendingOvertime(int $year, int $month, User $actor): int
    {
        $tz = DubaiTime::timezone();
        $periodStart = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $tz)->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();

        $count = OvertimeRecord::query()
            ->where('status', 'pending')
            ->whereBetween('work_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->update([
                'status' => 'approved',
                'approved_by' => $actor->id,
            ]);

        $this->auditLogger->record(
            eventType: 'overtime.bulk_approved',
            newValues: ['year' => $year, 'month' => $month, 'approved_count' => $count],
            actorUserId: $actor->id,
        );

        return $count;
    }

    private function lockPeriodDependencies(PayrollRun $run): void
    {
        $tz = DubaiTime::timezone();
        $periodStart = CarbonImmutable::create($run->period_year, $run->period_month, 1, 0, 0, 0, $tz)->startOfMonth();
        $periodEnd = CarbonImmutable::parse($run->cutoff_date->toDateString(), $tz)->endOfDay();

        AttendanceDailyRecord::query()
            ->whereBetween('attendance_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->update(['is_locked' => true]);

        OvertimeRecord::query()
            ->whereBetween('work_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->where('status', 'approved')
            ->update(['status' => 'paid']);

        foreach ($run->records()->with('lines')->get() as $record) {
            foreach ($record->lines as $line) {
                if ($line->source_type === Bonus::class && $line->source_id) {
                    Bonus::query()->whereKey($line->source_id)->update(['status' => 'paid']);
                } elseif ($line->source_type === PayrollAdjustment::class && $line->source_id) {
                    PayrollAdjustment::query()->whereKey($line->source_id)->update(['status' => 'applied']);
                } elseif ($line->source_type === 'sales_incentive_records' && $line->source_id && Schema::hasTable('sales_incentive_records')) {
                    DB::table('sales_incentive_records')
                        ->where('id', $line->source_id)
                        ->update(['status' => 'paid', 'payroll_record_id' => $record->id]);
                } elseif ($line->source_type === 'loan_repayment_schedules' && $line->source_id && Schema::hasTable('loan_repayment_schedules')) {
                    $inst = DB::table('loan_repayment_schedules')->where('id', $line->source_id)->first();
                    if ($inst) {
                        DB::table('loan_repayment_schedules')
                            ->where('id', $inst->id)
                            ->update([
                                'status' => 'deducted',
                                'paid_amount' => $inst->scheduled_amount,
                                'payroll_record_id' => $record->id,
                                'paid_at' => now('UTC'),
                            ]);

                        $loan = DB::table('loans_and_advances')->where('id', $inst->loan_id)->first();
                        if ($loan) {
                            $newBalance = bcsub((string) $loan->outstanding_balance, (string) $inst->scheduled_amount, 2);
                            if (bccomp($newBalance, '0.00', 2) <= 0) {
                                $newBalance = '0.00';
                            }
                            DB::table('loans_and_advances')
                                ->where('id', $loan->id)
                                ->update([
                                    'outstanding_balance' => $newBalance,
                                    'status' => bccomp($newBalance, '0.00', 2) === 0 ? 'settled' : 'repaying',
                                ]);
                        }
                    }
                }
            }
        }
    }

    private function countUnpaidLeaveDays(int $employeeId, CarbonImmutable $periodStart, CarbonImmutable $periodEnd): float
    {
        $unpaidApps = LeaveApplication::query()
            ->where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->whereHas('leaveType', fn ($q) => $q->where('is_paid', false))
            ->whereDate('start_date', '<=', $periodEnd->toDateString())
            ->whereDate('end_date', '>=', $periodStart->toDateString())
            ->get();

        $days = 0.0;
        foreach ($unpaidApps as $app) {
            $overlapStart = $app->start_date->gt($periodStart) ? CarbonImmutable::parse($app->start_date->toDateString()) : $periodStart;
            $overlapEnd = $app->end_date->lt($periodEnd) ? CarbonImmutable::parse($app->end_date->toDateString()) : $periodEnd->startOfDay();
            if ($overlapEnd->gte($overlapStart)) {
                $days += (float) ($overlapStart->diffInDays($overlapEnd) + 1);
            }
        }

        return $days;
    }
}
