<?php

namespace App\Domains\Settlement\Models;

use App\Domains\Organization\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetClearance extends Model
{
    protected $fillable = [
        'resignation_id',
        'asset_name',
        'asset_tag',
        'department_id',
        'status',
        'deduction_amount',
        'cleared_by',
        'cleared_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'deduction_amount' => 'decimal:2',
            'cleared_at' => 'datetime',
        ];
    }

    public function resignation(): BelongsTo
    {
        return $this->belongsTo(Resignation::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function clearedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cleared_by');
    }
}
