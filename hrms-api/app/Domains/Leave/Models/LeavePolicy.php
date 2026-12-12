<?php

namespace App\Domains\Leave\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeavePolicy extends Model
{
    protected $fillable = [
        'leave_type_id',
        'employment_type',
        'annual_entitlement_days',
        'accrual_method',
        'max_carry_forward_days',
        'allow_encashment',
        'exclude_weekly_offs',
        'exclude_holidays',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'annual_entitlement_days' => 'decimal:2',
            'max_carry_forward_days' => 'decimal:2',
            'allow_encashment' => 'boolean',
            'exclude_weekly_offs' => 'boolean',
            'exclude_holidays' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
