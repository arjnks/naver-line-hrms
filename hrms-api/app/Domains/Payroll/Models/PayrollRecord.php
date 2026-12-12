<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Employees\Models\EmployeeSalaryStructure;
use App\Domains\Organization\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRecord extends Model
{
    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'salary_structure_id',
        'employee_code_snap',
        'employee_name_snap',
        'department_name_snap',
        'designation_name_snap',
        'bank_name_snap',
        'iban_snap',
        'paid_days',
        'unpaid_leave_days',
        'absent_days',
        'overtime_minutes',
        'basic_salary',
        'total_allowances',
        'gross_salary',
        'overtime_amount',
        'bonus_amount',
        'incentive_amount',
        'other_earnings',
        'total_earnings',
        'total_deductions',
        'net_salary',
        'calculation_meta_json',
    ];

    protected function casts(): array
    {
        return [
            'paid_days' => 'decimal:2',
            'unpaid_leave_days' => 'decimal:2',
            'absent_days' => 'decimal:2',
            'basic_salary' => 'decimal:2',
            'total_allowances' => 'decimal:2',
            'gross_salary' => 'decimal:2',
            'overtime_amount' => 'decimal:2',
            'bonus_amount' => 'decimal:2',
            'incentive_amount' => 'decimal:2',
            'other_earnings' => 'decimal:2',
            'total_earnings' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'net_salary' => 'decimal:2',
            'calculation_meta_json' => 'array',
        ];
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function salaryStructure(): BelongsTo
    {
        return $this->belongsTo(EmployeeSalaryStructure::class, 'salary_structure_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollRecordLine::class);
    }
}
