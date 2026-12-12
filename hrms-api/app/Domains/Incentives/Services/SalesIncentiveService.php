<?php

namespace App\Domains\Incentives\Services;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Incentives\Models\SalesIncentiveRecord;
use App\Domains\Incentives\Models\SalesIncentiveRule;
use App\Domains\Incentives\Models\SalesTarget;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesIncentiveService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function calculate(SalesTarget $target, SalesIncentiveRule $rule, User $actor): SalesIncentiveRecord
    {
        $config = $rule->config_json;
        $minTarget = number_format((float) ($config['min_target'] ?? 0), 2, '.', '');

        $eligibleAmount = match ($rule->calculation_basis) {
            'invoiced_revenue' => (string) $target->invoiced_amount,
            'collected_revenue', 'tiered' => (string) $target->collected_amount,
            'milestone' => (string) $target->milestone_bonus_amount,
            default => (string) $target->collected_amount,
        };

        $calculated = '0.00';

        if ($rule->calculation_basis === 'milestone') {
            $calculated = number_format((float) $target->milestone_bonus_amount, 2, '.', '');
        } elseif (bccomp($eligibleAmount, $minTarget, 2) >= 0) {
            if ($rule->calculation_basis === 'tiered' && ! empty($config['tiers']) && is_array($config['tiers'])) {
                foreach ($config['tiers'] as $tier) {
                    $tierMin = (string) ($tier['min_amount'] ?? 0);
                    $tierMax = isset($tier['max_amount']) && $tier['max_amount'] !== null ? (string) $tier['max_amount'] : null;
                    $rate = (string) ($tier['rate_percent'] ?? 0);

                    if (bccomp($eligibleAmount, $tierMin, 2) >= 0 && ($tierMax === null || bccomp($eligibleAmount, $tierMax, 2) <= 0)) {
                        $calculated = bcmul($eligibleAmount, bcdiv($rate, '100', 6), 2);
                        break;
                    }
                }
            } else {
                $pct = (string) ($config['commission_percent'] ?? 0);
                $calculated = bcmul($eligibleAmount, bcdiv($pct, '100', 6), 2);
            }
        }

        $record = SalesIncentiveRecord::query()->create([
            'employee_id' => $target->employee_id,
            'rule_id' => $rule->id,
            'sales_target_id' => $target->id,
            'period_year' => $target->period_year,
            'period_month' => $target->period_month,
            'eligible_amount' => $eligibleAmount,
            'calculated_incentive' => $calculated,
            'status' => 'draft',
            'notes' => "Calculated via rule '{$rule->name}'",
        ]);

        $this->auditLogger->record('sales_incentive.calculated', $record, null, $record->toArray(), $actor->id);

        return $record->load(['employee:id,employee_code,full_name', 'rule:id,name,calculation_basis', 'target']);
    }

    public function transition(SalesIncentiveRecord $record, string $action, ?string $approvedAmount, ?string $notes, User $actor): SalesIncentiveRecord
    {
        $map = [
            'recommend' => ['from' => ['draft'], 'to' => 'recommended'],
            'verify' => ['from' => ['recommended'], 'to' => 'verified'],
            'approve' => ['from' => ['verified'], 'to' => 'approved'],
            'reject' => ['from' => ['draft', 'recommended', 'verified'], 'to' => 'rejected'],
        ];

        if (! isset($map[$action]) || ! in_array($record->status, $map[$action]['from'], true)) {
            throw ValidationException::withMessages([
                'action' => ["Invalid incentive transition '{$action}' from '{$record->status}'."],
            ]);
        }

        return DB::transaction(function () use ($record, $action, $map, $approvedAmount, $notes, $actor) {
            $oldStatus = $record->status;
            $update = ['status' => $map[$action]['to']];
            if ($notes) {
                $update['notes'] = $notes;
            }
            if ($action === 'recommend') {
                $update['recommended_by'] = $actor->id;
            } elseif ($action === 'verify') {
                $update['verified_by'] = $actor->id;
            } elseif ($action === 'approve') {
                $update['approved_by'] = $actor->id;
                $update['approved_incentive'] = $approvedAmount !== null
                    ? number_format((float) $approvedAmount, 2, '.', '')
                    : $record->calculated_incentive;
            }

            $record->update($update);

            $this->auditLogger->record(
                "sales_incentive.{$action}",
                $record,
                ['status' => $oldStatus],
                $update,
                $actor->id,
            );

            return $record->fresh(['employee:id,employee_code,full_name', 'rule:id,name', 'recommendedBy:id,username,name', 'verifiedBy:id,username,name', 'approvedBy:id,username,name']);
        });
    }
}
