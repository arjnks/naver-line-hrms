<?php

namespace App\Domains\Settlement\Models;

use App\Domains\Organization\Models\Department;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Resignation extends Model
{
    protected $fillable = [
        'employee_id',
        'exit_type',
        'submitted_date',
        'notice_period_days',
        'last_working_day',
        'reason',
        'status',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'submitted_date' => 'date',
            'last_working_day' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function assetClearances(): HasMany
    {
        return $this->hasMany(AssetClearance::class);
    }

    public function finalSettlement(): HasOne
    {
        return $this->hasOne(FinalSettlement::class);
    }
}
