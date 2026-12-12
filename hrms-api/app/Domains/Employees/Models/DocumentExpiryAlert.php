<?php

namespace App\Domains\Employees\Models;

use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentExpiryAlert extends Model
{
    protected $fillable = [
        'employee_id',
        'source',
        'item_type',
        'reference',
        'expiry_date',
        'threshold_days',
        'days_remaining',
        'status',
        'notified_at',
        'acknowledged_by',
        'acknowledged_at',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'notified_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
