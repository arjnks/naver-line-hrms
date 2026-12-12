<?php

namespace App\Domains\Loans\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanRepaymentSchedule extends Model
{
    protected $fillable = [
        'loan_id',
        'instalment_number',
        'due_year',
        'due_month',
        'scheduled_amount',
        'paid_amount',
        'status',
        'payroll_record_id',
        'final_settlement_id',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(LoanAndAdvance::class, 'loan_id');
    }
}
