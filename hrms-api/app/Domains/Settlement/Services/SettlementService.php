<?php

namespace App\Domains\Settlement\Services;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Models\EmployeeSalaryStructure;
use App\Domains\Employees\Services\EmployeeService;
use App\Domains\Leave\Models\LeaveBalanceTransaction;
use App\Domains\Leave\Models\LeaveType;
use App\Domains\Loans\Models\LoanAndAdvance;
use App\Domains\Loans\Models\LoanRepaymentSchedule;
use App\Domains\Organization\Models\Employee;
use App\Domains\Settlement\Models\AssetClearance;
use App\Domains\Settlement\Models\EosPolicy;
use App\Domains\Settlement\Models\FinalSettlement;
use App\Domains\Settlement\Models\FinalSettlementLine;
use App\Domains\Settlement\Models\Resignation;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SettlementService
{
    public function __construct(
        private readonly EmployeeService $employeeService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function submitResignation(Employee $employee, array $data, User $actor): Resignation
    {
        $hasActive = Resignation::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['submitted', 'approved'])
            ->exists();

        if ($hasActive) {
            throw ValidationException::withMessages([
                'employee_id' => ['An active resignation or exit process already exists for this employee.'],
            ]);
        }

        $resignation = Resignation::query()->create([
            'employee_id' => $employee->id,
            'exit_type' => $data['exit_type'] ?? 'resignation',
            'submitted_date' => $data['submitted_date'] ?? DubaiTime::todayDate(),
            'notice_period_days' => (int) ($data['notice_period_days'] ?? 30),
            'last_working_day' => $data['last_working_day'],
            'reason' => $data['reason'],
            'status' => 'submitted',
        ]);

        $this->auditLogger->record('resignation.submitted', $resignation, null, $resignation->toArray(), $actor->id);

        return $resignation->load('employee:id,employee_code,full_name,department_id');
    }

    public function prepareSettlement(Resignation $resignation, array $inputs, User $actor): FinalSettlement
    {
        if ($resignation->finalSettlement()->exists() && $resignation->finalSettlement->status === 'approved') {
            throw ValidationException::withMessages([
                'resignation_id' => ['Final settlement has already been approved and locked.'],
            ]);
        }

        $employee = $resignation->employee()->firstOrFail();
        $activeSalary = EmployeeSalaryStructure::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'active')
            ->latest('effective_from')
            ->first();

        $basicSalary = (string) ($activeSalary?->basic_salary ?? '0.00');
        $grossSalary = (string) ($activeSalary?->gross_salary ?? '0.00');

        $joinDate = CarbonImmutable::parse($employee->date_of_joining->toDateString(), DubaiTime::timezone());
        $lwd = CarbonImmutable::parse($resignation->last_working_day->toDateString(), DubaiTime::timezone());
        $serviceDays = max(0, $joinDate->diffInDays($lwd) + 1);
        $serviceYears = bcdiv((string) $serviceDays, '365', 3);

        // Configurable EOS gratuity calculation
        $eosPolicy = ! empty($inputs['eos_policy_id']) ? EosPolicy::query()->find($inputs['eos_policy_id']) : null;
        $gratuity = '0.00';

        if ($eosPolicy && bccomp($serviceYears, (string) $eosPolicy->min_service_years, 3) >= 0) {
            $dailyBasic = bcdiv($basicSalary, (string) $eosPolicy->daily_divisor, 4);
            $tier1Cap = (string) $eosPolicy->first_tier_years;

            if (bccomp($serviceYears, $tier1Cap, 3) <= 0) {
                $gratuityDays = bcmul($serviceYears, (string) $eosPolicy->first_tier_days_per_year, 4);
            } else {
                $tier1Days = bcmul($tier1Cap, (string) $eosPolicy->first_tier_days_per_year, 4);
                $remainingYears = bcsub($serviceYears, $tier1Cap, 3);
                $tier2Days = bcmul($remainingYears, (string) $eosPolicy->subsequent_days_per_year, 4);
                $gratuityDays = bcadd($tier1Days, $tier2Days, 4);
            }
            $gratuity = bcmul($dailyBasic, $gratuityDays, 2);
        } elseif (isset($inputs['manual_gratuity_amount'])) {
            $gratuity = number_format((float) $inputs['manual_gratuity_amount'], 2, '.', '');
        }

        // Leave encashment from annual leave ledger (or override)
        $annualType = LeaveType::query()->where('code', 'annual')->first();
        $computedLeaveDays = $annualType
            ? max(0, (float) LeaveBalanceTransaction::query()
                ->where('employee_id', $employee->id)
                ->where('leave_type_id', $annualType->id)
                ->where('leave_year', $lwd->year)
                ->sum('delta_days'))
            : 0.0;

        $leaveDays = isset($inputs['leave_encashment_days'])
            ? number_format((float) $inputs['leave_encashment_days'], 2, '.', '')
            : number_format($computedLeaveDays, 2, '.', '');

        $leaveBase = ($inputs['leave_encashment_basis'] ?? 'basic_salary') === 'gross_salary' ? $grossSalary : $basicSalary;
        $leaveDailyRate = bcdiv($leaveBase, '30.00', 4);
        $leaveAmount = bcmul($leaveDailyRate, $leaveDays, 2);

        $pendingSalary = number_format((float) ($inputs['pending_salary_amount'] ?? 0), 2, '.', '');
        $unpaidSalary = number_format((float) ($inputs['unpaid_salary_amount'] ?? 0), 2, '.', '');
        $otherAdj = number_format((float) ($inputs['other_adjustments'] ?? 0), 2, '.', '');

        // Outstanding loans & advances
        $loanDeduction = number_format((float) LoanAndAdvance::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['disbursed', 'repaying'])
            ->sum('outstanding_balance'), 2, '.', '');

        // Asset clearance deductions
        $assetDeduction = number_format((float) AssetClearance::query()
            ->where('resignation_id', $resignation->id)
            ->where('status', 'deduction_required')
            ->sum('deduction_amount'), 2, '.', '');

        $totalEarnings = bcadd(bcadd($pendingSalary, $unpaidSalary, 2), bcadd($leaveAmount, $gratuity, 2), 2);
        if (bccomp($otherAdj, '0.00', 2) > 0) {
            $totalEarnings = bcadd($totalEarnings, $otherAdj, 2);
        }

        $totalDeductions = bcadd($loanDeduction, $assetDeduction, 2);
        if (bccomp($otherAdj, '0.00', 2) < 0) {
            $totalDeductions = bcadd($totalDeductions, ltrim($otherAdj, '-'), 2);
        }

        $netSettlement = bcsub($totalEarnings, $totalDeductions, 2);

        return DB::transaction(function () use (
            $resignation,
            $employee,
            $eosPolicy,
            $basicSalary,
            $serviceYears,
            $pendingSalary,
            $unpaidSalary,
            $leaveDays,
            $leaveAmount,
            $gratuity,
            $loanDeduction,
            $assetDeduction,
            $otherAdj,
            $netSettlement,
            $inputs,
            $actor,
        ) {
            $resignation->finalSettlement()?->delete();

            $settlement = FinalSettlement::query()->create([
                'resignation_id' => $resignation->id,
                'employee_id' => $employee->id,
                'eos_policy_id' => $eosPolicy?->id,
                'basic_salary_snap' => $basicSalary,
                'service_years' => $serviceYears,
                'pending_salary_amount' => $pendingSalary,
                'unpaid_salary_amount' => $unpaidSalary,
                'leave_encashment_days' => $leaveDays,
                'leave_encashment_amount' => $leaveAmount,
                'gratuity_amount' => $gratuity,
                'loan_deduction_amount' => $loanDeduction,
                'asset_deduction_amount' => $assetDeduction,
                'other_adjustments' => $otherAdj,
                'net_settlement_amount' => $netSettlement,
                'calculation_breakdown_json' => [
                    'eos_policy' => $eosPolicy?->name ?? 'Manual',
                    'service_years' => $serviceYears,
                    'leave_basis' => $inputs['leave_encashment_basis'] ?? 'basic_salary',
                ],
                'status' => 'draft',
                'prepared_by' => $actor->id,
                'notes' => $inputs['notes'] ?? null,
            ]);

            $lines = [
                ['line_type' => 'earning', 'label' => 'Pending Salary', 'amount' => $pendingSalary],
                ['line_type' => 'earning', 'label' => 'Unpaid Salary', 'amount' => $unpaidSalary],
                ['line_type' => 'earning', 'label' => "Leave Settlement ({$leaveDays} days)", 'amount' => $leaveAmount],
                ['line_type' => 'earning', 'label' => 'End-of-Service Gratuity', 'amount' => $gratuity],
                ['line_type' => 'deduction', 'label' => 'Outstanding Loans & Advances Clearance', 'amount' => $loanDeduction],
                ['line_type' => 'deduction', 'label' => 'Unreturned Asset Deductions', 'amount' => $assetDeduction],
            ];

            foreach ($lines as $l) {
                if (bccomp($l['amount'], '0.00', 2) > 0) {
                    FinalSettlementLine::query()->create(array_merge($l, ['final_settlement_id' => $settlement->id]));
                }
            }

            $this->auditLogger->record('final_settlement.prepared', $settlement, null, $settlement->toArray(), $actor->id);

            return $settlement->load(['employee.department', 'employee.designation', 'lines', 'resignation']);
        });
    }

    public function transitionSettlement(FinalSettlement $settlement, string $action, User $actor): FinalSettlement
    {
        if ($action === 'verify' && $settlement->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Settlement must be in draft to verify.']]);
        }
        if ($action === 'approve' && ! in_array($settlement->status, ['draft', 'verified'], true)) {
            throw ValidationException::withMessages(['status' => ['Settlement must be verified/draft to approve.']]);
        }

        return DB::transaction(function () use ($settlement, $action, $actor) {
            if ($action === 'verify') {
                $settlement->update([
                    'status' => 'verified',
                    'verified_by' => $actor->id,
                ]);
            } elseif ($action === 'approve') {
                // Ensure no pending asset clearances remain
                $pendingAssets = AssetClearance::query()
                    ->where('resignation_id', $settlement->resignation_id)
                    ->where('status', 'pending')
                    ->exists();

                if ($pendingAssets) {
                    throw ValidationException::withMessages([
                        'asset_clearances' => ['All company asset clearances must be resolved before final settlement approval.'],
                    ]);
                }

                $settlement->update([
                    'status' => 'approved',
                    'approved_by' => $actor->id,
                    'approved_at' => now('UTC'),
                ]);

                // Clear active loans/schedules
                $activeLoans = LoanAndAdvance::query()
                    ->where('employee_id', $settlement->employee_id)
                    ->whereIn('status', ['disbursed', 'repaying'])
                    ->get();

                foreach ($activeLoans as $loan) {
                    LoanRepaymentSchedule::query()
                        ->where('loan_id', $loan->id)
                        ->where('status', 'pending')
                        ->update([
                            'status' => 'settled_on_exit',
                            'final_settlement_id' => $settlement->id,
                            'paid_at' => now('UTC'),
                        ]);

                    $loan->update([
                        'outstanding_balance' => '0.00',
                        'status' => 'settled',
                    ]);
                }

                // Transition employee status & complete resignation
                $resignation = $settlement->resignation()->firstOrFail();
                $resignation->update(['status' => 'completed']);

                $targetEmpStatus = $resignation->exit_type === 'termination' ? 'terminated' : 'resigned';
                $this->employeeService->changeStatus(
                    $settlement->employee,
                    $targetEmpStatus,
                    $resignation->last_working_day->toDateString(),
                    "Exit completed via Final Settlement #{$settlement->id}",
                    $actor,
                );
            }

            $this->auditLogger->record("final_settlement.{$action}", $settlement, null, ['status' => $settlement->status], $actor->id);

            return $settlement->fresh(['employee.department', 'employee.designation', 'lines', 'resignation', 'preparedBy:id,username,name', 'verifiedBy:id,username,name', 'approvedBy:id,username,name']);
        });
    }
}
