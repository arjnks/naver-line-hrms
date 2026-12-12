<?php

namespace App\Domains\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollPolicy extends Model
{
    protected $fillable = [
        'name',
        'daily_rate_basis',
        'fixed_days_divisor',
        'overtime_base',
        'overtime_monthly_hours',
        'overtime_rate_multiplier',
        'unpaid_leave_deduction_basis',
        'absent_deduction_basis',
        'prorate_mid_month',
        'is_confirmed_by_client',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'fixed_days_divisor' => 'decimal:2',
            'overtime_monthly_hours' => 'decimal:2',
            'overtime_rate_multiplier' => 'decimal:2',
            'prorate_mid_month' => 'boolean',
            'is_confirmed_by_client' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
