<?php

namespace App\Domains\Loans\Services;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Loans\Models\LoanAndAdvance;
use App\Domains\Loans\Models\LoanRepaymentSchedule;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoanService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function request(Employee $employee, array $data, User $actor): LoanAndAdvance
    {
        $repaymentMonths = $data['request_type'] === 'salary_advance' ? 1 : (int) ($data['repayment_months'] ?? 1);

        $loan = LoanAndAdvance::query()->create([
            'employee_id' => $employee->id,
            'request_type' => $data['request_type'],
            'requested_amount' => number_format((float) $data['requested_amount'], 2, '.', ''),
            'repayment_months' => max(1, $repaymentMonths),
            'outstanding_balance' => '0.00',
            'reason' => $data['reason'],
            'status' => 'pending',
        ]);

        $this->auditLogger->record('loan.requested', $loan, null, $loan->toArray(), $actor->id);

        return $loan->load('employee:id,employee_code,full_name,department_id');
    }

    public function transition(
        LoanAndAdvance $loan,
        string $action,
        User $actor,
        ?string $approvedAmount = null,
        ?int $repaymentMonths = null,
        ?int $startYear = null,
        ?int $startMonth = null,
        ?string $notes = null,
    ): LoanAndAdvance {
        $map = [
            'recommend' => ['from' => ['pending'], 'to' => 'recommended'],
            'approve' => ['from' => ['pending', 'recommended'], 'to' => 'approved'],
            'disburse' => ['from' => ['approved'], 'to' => 'disbursed'],
            'reject' => ['from' => ['pending', 'recommended', 'approved'], 'to' => 'rejected'],
        ];

        if (! isset($map[$action]) || ! in_array($loan->status, $map[$action]['from'], true)) {
            throw ValidationException::withMessages([
                'action' => ["Cannot '{$action}' loan from status '{$loan->status}'."],
            ]);
        }

        return DB::transaction(function () use ($loan, $action, $map, $actor, $approvedAmount, $repaymentMonths, $startYear, $startMonth, $notes) {
            $oldStatus = $loan->status;

            if ($action === 'recommend') {
                $loan->update([
                    'status' => 'recommended',
                    'recommended_by' => $actor->id,
                    'notes' => $notes ?? $loan->notes,
                ]);
            } elseif ($action === 'approve') {
                $amt = $approvedAmount !== null
                    ? number_format((float) $approvedAmount, 2, '.', '')
                    : (string) $loan->requested_amount;
                $months = max(1, $repaymentMonths ?? $loan->repayment_months);
                $inst = bcdiv($amt, (string) $months, 2);

                $loan->update([
                    'status' => 'approved',
                    'approved_amount' => $amt,
                    'repayment_months' => $months,
                    'instalment_amount' => $inst,
                    'approved_by' => $actor->id,
                    'notes' => $notes ?? $loan->notes,
                ]);
            } elseif ($action === 'disburse') {
                $amt = (string) ($loan->approved_amount ?? $loan->requested_amount);
                $months = max(1, (int) $loan->repayment_months);
                $now = DubaiTime::now();
                $yr = $startYear ?? $now->year;
                $mo = $startMonth ?? $now->month;

                $baseInst = bcdiv($amt, (string) $months, 2);
                $allocated = '0.00';
                $cursor = CarbonImmutable::create($yr, $mo, 1, 0, 0, 0, DubaiTime::timezone());

                for ($i = 1; $i <= $months; $i++) {
                    $dueAmt = ($i === $months) ? bcsub($amt, $allocated, 2) : $baseInst;
                    $allocated = bcadd($allocated, $dueAmt, 2);

                    LoanRepaymentSchedule::query()->create([
                        'loan_id' => $loan->id,
                        'instalment_number' => $i,
                        'due_year' => $cursor->year,
                        'due_month' => $cursor->month,
                        'scheduled_amount' => $dueAmt,
                        'paid_amount' => '0.00',
                        'status' => 'pending',
                    ]);

                    $cursor = $cursor->addMonth();
                }

                $loan->update([
                    'status' => 'disbursed',
                    'outstanding_balance' => $amt,
                    'disbursed_by' => $actor->id,
                    'disbursed_at' => now('UTC'),
                ]);
            } else {
                $loan->update([
                    'status' => 'rejected',
                    'notes' => $notes ?? $loan->notes,
                ]);
            }

            $this->auditLogger->record(
                "loan.{$action}",
                $loan,
                ['status' => $oldStatus],
                ['status' => $map[$action]['to'], 'approved_amount' => $loan->approved_amount],
                $actor->id,
            );

            return $loan->fresh(['employee:id,employee_code,full_name,department_id', 'schedules']);
        });
    }
}
