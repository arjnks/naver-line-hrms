<?php

namespace App\Domains\Attendance\Models;

use Illuminate\Database\Eloquent\Model;

class BiometricDevice extends Model
{
    protected $fillable = [
        'device_sn',
        'device_name',
        'location',
        'last_heartbeat_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'last_heartbeat_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
