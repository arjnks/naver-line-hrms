<?php

namespace App\Domains\Settlement\Models;

use Illuminate\Database\Eloquent\Model;

class EosPolicy extends Model
{
    protected $fillable = [
        'name',
        'min_service_years',
        'first_tier_years',
        'first_tier_days_per_year',
        'subsequent_days_per_year',
        'daily_divisor',
        'exclude_unpaid_leave',
        'is_confirmed_by_client',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_service_years' => 'decimal:2',
            'first_tier_years' => 'decimal:2',
            'first_tier_days_per_year' => 'decimal:2',
            'subsequent_days_per_year' => 'decimal:2',
            'daily_divisor' => 'decimal:2',
            'exclude_unpaid_leave' => 'boolean',
            'is_confirmed_by_client' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
