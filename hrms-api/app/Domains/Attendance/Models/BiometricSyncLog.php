<?php

namespace App\Domains\Attendance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BiometricSyncLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'sync_batch_uuid',
        'source',
        'started_at',
        'completed_at',
        'records_received',
        'records_inserted',
        'records_duplicate',
        'status',
        'error_message',
        'triggered_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function rawPunches(): HasMany
    {
        return $this->hasMany(BiometricRawPunch::class, 'sync_log_id');
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
