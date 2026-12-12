<?php

namespace App\Domains\Leave\Services;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Attendance\Models\Holiday;
use App\Domains\Attendance\Services\AttendanceCalculationService;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Leave\Models\LeaveApplication;
use App\Domains\Leave\Models\LeaveBalanceTransaction;
use App\Domains\Leave\Models\LeavePolicy;
use App\Domains\Leave\Models\LeaveType;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public function __construct(
        private readonly AttendanceCalculationService $attendanceCalc,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function resolvePolicy(Employee $employee, LeaveType $leaveType): ?LeavePolicy
    {
        return LeavePolicy::query()
            ->where('leave_type_id', $leaveType->id)
            ->where('employment_type', $employee->employment_type)
            ->where('is_active', true)
            ->first()
            ?? LeavePolicy::query()
                ->where('leave_type_id', $leaveType->id)
                ->where('is_active', true)
                ->first();
    }

    public function calculateDurationDays(Employee $employee, string $startDate, string $endDate, ?LeavePolicy $policy): string
    {
        $tz = DubaiTime::timezone();
        $start = CarbonImmutable::parse($startDate, $tz)->startOfDay();
        $end = CarbonImmutable::parse($endDate, $tz)->startOfDay();

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'end_date' => ['End date must be on or after start date.'],
            ]);
        }

        $shift = $policy?->exclude_weekly_offs ? $this->attendanceCalc->resolveShift($employee) : null;
        $weeklyOffs = $shift ? array_map('strtolower', $shift->weekly_off_days ?? []) : [];

        $holidays = $policy?->exclude_holidays
            ? Holiday::query()
                ->where('is_active', true)
                ->whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
                ->where(function ($q) use ($employee) {
                    $q->whereNull('department_id')->orWhere('department_id', $employee->department_id);
                })
                ->pluck('holiday_date')
                ->map(fn ($d) => $d->toDateString())
                ->all()
            : [];

        $days = 0;
        for ($cursor = $start; $cursor->lte($end); $cursor = $cursor->addDay()) {
            $dateStr = $cursor->toDateString();
            if ($policy?->exclude_holidays && in_array($dateStr, $holidays, true)) {
                continue;
            }
            if ($policy?->exclude_weekly_offs && in_array(strtolower($cursor->format('l')), $weeklyOffs, true)) {
                continue;
            }
            $days++;
        }

        if ($days <= 0) {
            throw ValidationException::withMessages([
                'start_date' => ['Selected range contains zero chargeable leave days under configured policy.'],
            ]);
        }

        return number_format($days, 2, '.', '');
    }

    public function getRemainingBalance(int $employeeId, int $leaveTypeId, int $year): string
    {
        $sum = LeaveBalanceTransaction::query()
            ->where('employee_id', $employeeId)
            ->where('leave_type_id', $leaveTypeId)
            ->where('leave_year', $year)
            ->sum('delta_days');

        return number_format((float) $sum, 2, '.', '');
    }

    public function apply(Employee $employee, LeaveType $leaveType, string $startDate, string $endDate, string $reason, User $actor): LeaveApplication
    {
        $hasOverlap = LeaveApplication::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->exists();

        if ($hasOverlap) {
            throw ValidationException::withMessages([
                'start_date' => ['Leave dates overlap with an existing pending or approved leave application.'],
            ]);
        }

        $policy = $this->resolvePolicy($employee, $leaveType);
        $totalDays = $this->calculateDurationDays($employee, $startDate, $endDate, $policy);
        $leaveYear = (int) CarbonImmutable::parse($startDate, DubaiTime::timezone())->year;

        // Enforce balance check for paid leave types when policy entitlement is configured
        if ($leaveType->is_paid && $policy && bccomp((string) $policy->annual_entitlement_days, '0.00', 2) > 0) {
            $remaining = $this->getRemainingBalance($employee->id, $leaveType->id, $leaveYear);
            if (bccomp($remaining, $totalDays, 2) < 0) {
                throw ValidationException::withMessages([
                    'start_date' => ["Insufficient {$leaveType->name} balance ({$remaining} days available, {$totalDays} requested)."],
                ]);
            }
        }

        return DB::transaction(function () use ($employee, $leaveType, $startDate, $endDate, $totalDays, $reason, $actor) {
            $application = LeaveApplication::query()->create([
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'total_days' => $totalDays,
                'reason' => $reason,
                'status' => 'pending',
            ]);

            $this->auditLogger->record(
                eventType: 'leave.applied',
                auditable: $application,
                newValues: $application->toArray(),
                actorUserId: $actor->id,
            );

            return $application->load(['employee:id,employee_code,full_name,department_id', 'leaveType:id,code,name,is_paid']);
        });
    }

    public function review(LeaveApplication $application, string $decision, ?string $rejectionReason, User $reviewer): LeaveApplication
    {
        if ($application->status !== 'pending') {
            throw ValidationException::withMessages([
                'decision' => ['Only pending leave applications can be reviewed.'],
            ]);
        }

        if ($reviewer->employee_id && $reviewer->employee_id === $application->employee_id && ! $reviewer->isRole('admin')) {
            throw ValidationException::withMessages([
                'decision' => ['Employees cannot approve their own leave applications.'],
            ]);
        }

        if ($decision === 'rejected' && trim((string) $rejectionReason) === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => ['Rejection reason is mandatory.'],
            ]);
        }

        return DB::transaction(function () use ($application, $decision, $rejectionReason, $reviewer) {
            $lockedApp = LeaveApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($decision === 'approved') {
                $leaveYear = (int) $lockedApp->start_date->year;

                LeaveBalanceTransaction::query()->create([
                    'employee_id' => $lockedApp->employee_id,
                    'leave_type_id' => $lockedApp->leave_type_id,
                    'leave_year' => $leaveYear,
                    'transaction_type' => 'consumption',
                    'delta_days' => '-'.number_format((float) $lockedApp->total_days, 2, '.', ''),
                    'reference_type' => LeaveApplication::class,
                    'reference_id' => $lockedApp->id,
                    'notes' => 'Leave approved',
                    'created_by' => $reviewer->id,
                    'created_at' => now('UTC'),
                ]);

                // Sync approved leave into attendance_daily_records unless locked
                $start = CarbonImmutable::parse($lockedApp->start_date->toDateString(), DubaiTime::timezone());
                $end = CarbonImmutable::parse($lockedApp->end_date->toDateString(), DubaiTime::timezone());
                for ($cursor = $start; $cursor->lte($end); $cursor = $cursor->addDay()) {
                    $existingAtt = AttendanceDailyRecord::query()
                        ->where('employee_id', $lockedApp->employee_id)
                        ->whereDate('attendance_date', $cursor->toDateString())
                        ->first();

                    if ($existingAtt && $existingAtt->is_locked) {
                        continue;
                    }

                    AttendanceDailyRecord::query()->updateOrCreate(
                        [
                            'employee_id' => $lockedApp->employee_id,
                            'attendance_date' => $cursor->toDateString(),
                        ],
                        [
                            'status' => 'on_leave',
                            'source' => 'leave',
                            'worked_minutes' => 0,
                            'late_minutes' => 0,
                            'early_departure_minutes' => 0,
                            'overtime_minutes' => 0,
                            'notes' => "Leave #{$lockedApp->id}: {$lockedApp->leaveType->name}",
                            'recorded_by' => $reviewer->id,
                        ],
                    );
                }

                $lockedApp->update([
                    'status' => 'approved',
                    'approved_by' => $reviewer->id,
                    'approved_at' => now('UTC'),
                ]);
            } else {
                $lockedApp->update([
                    'status' => 'rejected',
                    'approved_by' => $reviewer->id,
                    'rejection_reason' => $rejectionReason,
                    'approved_at' => now('UTC'),
                ]);
            }

            $this->auditLogger->record(
                eventType: $decision === 'approved' ? 'leave.approved' : 'leave.rejected',
                auditable: $lockedApp,
                oldValues: ['status' => 'pending'],
                newValues: ['status' => $decision, 'rejection_reason' => $rejectionReason],
                actorUserId: $reviewer->id,
            );

            return $lockedApp->fresh(['employee:id,employee_code,full_name,department_id', 'leaveType:id,code,name,is_paid', 'approvedBy:id,username,name']);
        });
    }

    public function cancel(LeaveApplication $application, User $actor): LeaveApplication
    {
        if (! in_array($application->status, ['pending', 'approved'], true)) {
            throw ValidationException::withMessages([
                'status' => ['This leave application cannot be cancelled.'],
            ]);
        }

        return DB::transaction(function () use ($application, $actor) {
            $lockedApp = LeaveApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $wasApproved = $lockedApp->status === 'approved';

            if ($wasApproved) {
                LeaveBalanceTransaction::query()->create([
                    'employee_id' => $lockedApp->employee_id,
                    'leave_type_id' => $lockedApp->leave_type_id,
                    'leave_year' => (int) $lockedApp->start_date->year,
                    'transaction_type' => 'cancellation_reversal',
                    'delta_days' => number_format((float) $lockedApp->total_days, 2, '.', ''),
                    'reference_type' => LeaveApplication::class,
                    'reference_id' => $lockedApp->id,
                    'notes' => 'Leave cancellation reversal',
                    'created_by' => $actor->id,
                    'created_at' => now('UTC'),
                ]);

                AttendanceDailyRecord::query()
                    ->where('employee_id', $lockedApp->employee_id)
                    ->where('source', 'leave')
                    ->where('is_locked', false)
                    ->whereBetween('attendance_date', [$lockedApp->start_date->toDateString(), $lockedApp->end_date->toDateString()])
                    ->delete();
            }

            $lockedApp->update([
                'status' => 'cancelled',
                'cancelled_at' => now('UTC'),
            ]);

            $this->auditLogger->record(
                eventType: 'leave.cancelled',
                auditable: $lockedApp,
                oldValues: ['status' => $wasApproved ? 'approved' : 'pending'],
                newValues: ['status' => 'cancelled'],
                actorUserId: $actor->id,
            );

            return $lockedApp->fresh(['employee:id,employee_code,full_name', 'leaveType:id,code,name']);
        });
    }

    public function postLedgerEntry(
        int $employeeId,
        int $leaveTypeId,
        int $leaveYear,
        string $transactionType,
        string $deltaDays,
        ?string $notes,
        User $actor,
    ): LeaveBalanceTransaction {
        $entry = LeaveBalanceTransaction::query()->create([
            'employee_id' => $employeeId,
            'leave_type_id' => $leaveTypeId,
            'leave_year' => $leaveYear,
            'transaction_type' => $transactionType,
            'delta_days' => number_format((float) $deltaDays, 2, '.', ''),
            'notes' => $notes,
            'created_by' => $actor->id,
            'created_at' => now('UTC'),
        ]);

        $this->auditLogger->record(
            eventType: 'leave.balance_adjusted',
            auditable: $entry,
            newValues: $entry->toArray(),
            actorUserId: $actor->id,
        );

        return $entry->load(['employee:id,employee_code,full_name', 'leaveType:id,code,name']);
    }

    /**
     * @return array{year: int, month: int, entries_created: int}
     */
    public function runMonthlyAccrual(int $year, int $month, ?User $actor = null): array
    {
        $policies = LeavePolicy::query()
            ->with('leaveType')
            ->where('is_active', true)
            ->where('accrual_method', 'monthly')
            ->get();

        $created = 0;

        DB::transaction(function () use ($policies, $year, $month, $actor, &$created) {
            $activeEmployees = Employee::query()->where('employment_status', 'active')->get();

            foreach ($activeEmployees as $emp) {
                foreach ($policies as $policy) {
                    if ($policy->employment_type !== $emp->employment_type) {
                        continue;
                    }

                    $monthlyDelta = bcdiv((string) $policy->annual_entitlement_days, '12', 2);
                    if (bccomp($monthlyDelta, '0.00', 2) <= 0) {
                        continue;
                    }

                    $periodTag = sprintf('%04d-%02d', $year, $month);
                    $alreadyAccrued = LeaveBalanceTransaction::query()
                        ->where('employee_id', $emp->id)
                        ->where('leave_type_id', $policy->leave_type_id)
                        ->where('leave_year', $year)
                        ->where('transaction_type', 'accrual')
                        ->where('notes', "Monthly accrual {$periodTag}")
                        ->exists();

                    if ($alreadyAccrued) {
                        continue;
                    }

                    LeaveBalanceTransaction::query()->create([
                        'employee_id' => $emp->id,
                        'leave_type_id' => $policy->leave_type_id,
                        'leave_year' => $year,
                        'transaction_type' => 'accrual',
                        'delta_days' => $monthlyDelta,
                        'notes' => "Monthly accrual {$periodTag}",
                        'created_by' => $actor?->id,
                        'created_at' => now('UTC'),
                    ]);

                    $created++;
                }
            }
        });

        return ['year' => $year, 'month' => $month, 'entries_created' => $created];
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, array<string, mixed>>
     */
    public function summarizeBalancesForEmployees(Collection $employees, int $year): Collection
    {
        if ($employees->isEmpty()) {
            return collect();
        }

        $leaveTypes = LeaveType::query()->where('is_active', true)->get();
        $txns = LeaveBalanceTransaction::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->where('leave_year', $year)
            ->get()
            ->groupBy('employee_id');

        return $employees->map(function (Employee $emp) use ($txns, $leaveTypes) {
            $empTxns = $txns->get($emp->id, collect());

            $byType = $leaveTypes->map(function (LeaveType $lt) use ($empTxns) {
                $ltTxns = $empTxns->where('leave_type_id', $lt->id);
                $entitled = $ltTxns->whereIn('transaction_type', ['opening', 'accrual', 'carry_forward', 'manual_adjustment'])->sum('delta_days');
                $consumed = abs((float) $ltTxns->where('transaction_type', 'consumption')->sum('delta_days'))
                    - (float) $ltTxns->where('transaction_type', 'cancellation_reversal')->sum('delta_days');
                $remaining = (float) $ltTxns->sum('delta_days');

                return [
                    'leave_type_id' => $lt->id,
                    'code' => $lt->code,
                    'name' => $lt->name,
                    'is_paid' => $lt->is_paid,
                    'entitled_days' => number_format((float) $entitled, 2, '.', ''),
                    'consumed_days' => number_format(max(0, $consumed), 2, '.', ''),
                    'remaining_days' => number_format($remaining, 2, '.', ''),
                ];
            })->values();

            return [
                'employee_id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'full_name' => $emp->full_name,
                'department' => $emp->department?->name,
                'balances' => $byType,
            ];
        })->values();
    }
}
