<?php

namespace App\Domains\Incentives\Models;

use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTarget extends Model
{
    protected $fillable = [
        'employee_id',
        'period_year',
        'period_month',
        'target_amount',
        'invoiced_amount',
        'collected_amount',
        'milestone_bonus_amount',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'invoiced_amount' => 'decimal:2',
            'collected_amount' => 'decimal:2',
            'milestone_bonus_amount' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
