<?php

namespace App\Domains\Attendance\Models;

use App\Domains\Organization\Models\Department;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftSchedule extends Model
{
    protected $fillable = [
        'name',
        'department_id',
        'start_time',
        'end_time',
        'is_overnight',
        'grace_late_minutes',
        'grace_early_minutes',
        'duplicate_punch_window_minutes',
        'weekly_off_days',
        'is_default',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_overnight' => 'boolean',
            'weekly_off_days' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
