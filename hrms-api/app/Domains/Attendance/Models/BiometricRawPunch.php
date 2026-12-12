<?php

namespace App\Domains\Attendance\Models;

use App\Domains\Organization\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiometricRawPunch extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'sync_log_id',
        'device_sn',
        'external_punch_id',
        'biometric_pin',
        'employee_id',
        'punched_at_utc',
        'punch_state',
        'raw_payload',
        'processing_status',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'punched_at_utc' => 'datetime',
            'raw_payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function syncLog(): BelongsTo
    {
        return $this->belongsTo(BiometricSyncLog::class, 'sync_log_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
