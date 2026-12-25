<?php

namespace App\Domains\Organization\Models;

use App\Domains\Employees\Models\EmployeeDocument;
use App\Domains\Employees\Models\EmployeeEmploymentHistory;
use App\Domains\Employees\Models\EmployeeSalaryStructure;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    protected $fillable = [
        'employee_code',
        'biometric_pin',
        'full_name',
        'department_id',
        'designation_id',
        'reporting_manager_id',
        'employment_type',
        'employment_status',
        'date_of_joining',
        'last_working_day',
        'passport_number',
        'passport_expiry',
        'visa_type',
        'visa_expiry',
        'emirates_id_number',
        'emirates_id_expiry',
        'phone',
        'email',
        'residential_address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'bank_name',
        'iban',
    ];

    protected function casts(): array
    {
        return [
            'date_of_joining' => 'date',
            'last_working_day' => 'date',
            'passport_expiry' => 'date',
            'visa_expiry' => 'date',
            'emirates_id_expiry' => 'date',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'reporting_manager_id');
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function employmentHistory(): HasMany
    {
        return $this->hasMany(EmployeeEmploymentHistory::class)->orderByDesc('effective_from')->orderByDesc('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function salaryStructures(): HasMany
    {
        return $this->hasMany(EmployeeSalaryStructure::class)->orderByDesc('effective_from')->orderByDesc('id');
    }

    public function activeSalaryStructure(): HasOne
    {
        return $this->hasOne(EmployeeSalaryStructure::class)->where('status', 'active')->latestOfMany('effective_from');
    }
}
