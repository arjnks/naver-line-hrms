<?php

namespace App\Domains\Employees\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryComponent extends Model
{
    protected $fillable = [
        'code',
        'name',
        'component_type',
        'is_basic',
        'is_fixed',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_basic' => 'boolean',
            'is_fixed' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
