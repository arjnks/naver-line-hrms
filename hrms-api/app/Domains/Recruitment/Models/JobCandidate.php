<?php

namespace App\Domains\Recruitment\Models;

use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCandidate extends Model
{
    protected $fillable = [
        'job_opening_id',
        'full_name',
        'email',
        'phone',
        'nationality',
        'current_company',
        'expected_salary_aed',
        'stage',
        'interview_notes',
        'hired_employee_id',
        'applied_date',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'expected_salary_aed' => 'decimal:2',
            'applied_date' => 'date',
        ];
    }

    public function opening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    public function hiredEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'hired_employee_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
