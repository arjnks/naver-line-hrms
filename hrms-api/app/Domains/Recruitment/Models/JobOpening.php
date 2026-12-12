<?php

namespace App\Domains\Recruitment\Models;

use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Designation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobOpening extends Model
{
    protected $fillable = [
        'code',
        'title',
        'department_id',
        'designation_id',
        'employment_type',
        'headcount',
        'status',
        'description',
        'created_by',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(JobCandidate::class);
    }
}
