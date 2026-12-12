<?php

namespace App\Domains\Attendance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceCorrection extends Model
{
    protected $fillable = [
        'attendance_daily_record_id',
        'original_snapshot',
        'proposed_snapshot',
        'reason',
        'status',
        'requested_by',
        'reviewed_by',
        'review_notes',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'original_snapshot' => 'array',
            'proposed_snapshot' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function dailyRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceDailyRecord::class, 'attendance_daily_record_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
