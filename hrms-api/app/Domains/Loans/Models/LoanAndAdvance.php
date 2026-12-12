<?php

namespace App\Domains\Loans\Models;

use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoanAndAdvance extends Model
{
    protected $table = 'loans_and_advances';

    protected $fillable = [
        'employee_id',
        'request_type',
        'requested_amount',
        'approved_amount',
        'repayment_months',
        'instalment_amount',
        'outstanding_balance',
        'reason',
        'status',
        'recommended_by',
        'approved_by',
        'disbursed_by',
        'disbursed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'instalment_amount' => 'decimal:2',
            'outstanding_balance' => 'decimal:2',
            'disbursed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(LoanRepaymentSchedule::class, 'loan_id')->orderBy('instalment_number');
    }

    public function recommendedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recommended_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function disbursedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }
}
