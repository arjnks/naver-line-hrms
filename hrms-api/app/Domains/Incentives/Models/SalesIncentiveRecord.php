<?php

namespace App\Domains\Incentives\Models;

use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesIncentiveRecord extends Model
{
    protected $fillable = [
        'employee_id',
        'rule_id',
        'sales_target_id',
        'period_year',
        'period_month',
        'eligible_amount',
        'calculated_incentive',
        'approved_incentive',
        'status',
        'recommended_by',
        'verified_by',
        'approved_by',
        'payroll_record_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'eligible_amount' => 'decimal:2',
            'calculated_incentive' => 'decimal:2',
            'approved_incentive' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(SalesIncentiveRule::class, 'rule_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(SalesTarget::class, 'sales_target_id');
    }

    public function recommendedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommended_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
