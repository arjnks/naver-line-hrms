<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeRecord extends Model
{
    protected $fillable = [
        'employee_id',
        'attendance_daily_record_id',
        'work_date',
        'raw_minutes',
        'approved_minutes',
        'rate_multiplier',
        'source',
        'status',
        'approved_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'rate_multiplier' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function dailyRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceDailyRecord::class, 'attendance_daily_record_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
