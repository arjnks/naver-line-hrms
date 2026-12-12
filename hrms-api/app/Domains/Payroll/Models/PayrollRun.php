<?php

namespace App\Domains\Payroll\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    protected $fillable = [
        'period_year',
        'period_month',
        'cutoff_date',
        'payroll_policy_id',
        'run_type',
        'parent_payroll_run_id',
        'status',
        'total_gross',
        'total_earnings',
        'total_deductions',
        'total_net',
        'prepared_by',
        'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'cutoff_date' => 'date',
            'total_gross' => 'decimal:2',
            'total_earnings' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'total_net' => 'decimal:2',
            'finalized_at' => 'datetime',
        ];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(PayrollPolicy::class, 'payroll_policy_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(PayrollRecord::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(PayrollApproval::class)->orderBy('acted_at');
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function parentRun(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_payroll_run_id');
    }
}
