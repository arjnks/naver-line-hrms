<?php

namespace App\Domains\Incentives\Models;

use App\Domains\Organization\Models\Designation;
use App\Domains\Organization\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesIncentiveRule extends Model
{
    protected $fillable = [
        'name',
        'designation_id',
        'employee_id',
        'calculation_basis',
        'config_json',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'config_json' => 'array',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
