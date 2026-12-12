<?php

namespace App\Domains\Employees\Models;

use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends Model
{
    public const UPDATED_AT = null;

    public const CATEGORIES = [
        'passport',
        'emirates_id',
        'visa',
        'contract',
        'certificate',
        'other',
    ];

    protected $fillable = [
        'document_uuid',
        'employee_id',
        'category',
        'title',
        'storage_disk',
        'storage_key',
        'original_filename',
        'mime_type',
        'file_size_bytes',
        'expiry_date',
        'version',
        'replaces_document_id',
        'is_current',
        'uploaded_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'is_current' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_document_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
