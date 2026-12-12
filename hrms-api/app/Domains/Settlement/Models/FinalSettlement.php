<?php

namespace App\Domains\Settlement\Models;

use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinalSettlement extends Model
{
    protected $fillable = [
        'resignation_id',
        'employee_id',
        'eos_policy_id',
        'basic_salary_snap',
        'service_years',
        'pending_salary_amount',
        'unpaid_salary_amount',
        'leave_encashment_days',
        'leave_encashment_amount',
        'gratuity_amount',
        'loan_deduction_amount',
        'asset_deduction_amount',
        'other_adjustments',
        'net_settlement_amount',
        'calculation_breakdown_json',
        'status',
        'prepared_by',
        'verified_by',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'basic_salary_snap' => 'decimal:2',
            'service_years' => 'decimal:3',
            'pending_salary_amount' => 'decimal:2',
            'unpaid_salary_amount' => 'decimal:2',
            'leave_encashment_days' => 'decimal:2',
            'leave_encashment_amount' => 'decimal:2',
            'gratuity_amount' => 'decimal:2',
            'loan_deduction_amount' => 'decimal:2',
            'asset_deduction_amount' => 'decimal:2',
            'other_adjustments' => 'decimal:2',
            'net_settlement_amount' => 'decimal:2',
            'calculation_breakdown_json' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function resignation(): BelongsTo
    {
        return $this->belongsTo(Resignation::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function eosPolicy(): BelongsTo
    {
        return $this->belongsTo(EosPolicy::class, 'eos_policy_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(FinalSettlementLine::class);
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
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
