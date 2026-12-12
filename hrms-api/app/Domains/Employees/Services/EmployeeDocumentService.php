<?php

namespace App\Domains\Employees\Services;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Models\EmployeeDocument;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeDocumentService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function upload(Employee $employee, UploadedFile $file, array $meta, ?User $actor = null): EmployeeDocument
    {
        $disk = (string) config('hrms.documents_disk', 'private_documents');
        $uuid = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $storageKey = "employees/{$employee->id}/{$uuid}.{$extension}";

        Storage::disk($disk)->putFileAs(
            "employees/{$employee->id}",
            $file,
            "{$uuid}.{$extension}",
        );

        $doc = EmployeeDocument::query()->create([
            'document_uuid' => $uuid,
            'employee_id' => $employee->id,
            'category' => $meta['category'],
            'title' => $meta['title'],
            'storage_disk' => $disk,
            'storage_key' => $storageKey,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'file_size_bytes' => $file->getSize() ?: 0,
            'expiry_date' => $meta['expiry_date'] ?? null,
            'version' => 1,
            'is_current' => true,
            'uploaded_by' => $actor?->id,
            'created_at' => now('UTC'),
        ]);

        $this->auditLogger->record(
            eventType: 'document.uploaded',
            auditable: $doc,
            newValues: [
                'employee_id' => $employee->id,
                'category' => $doc->category,
                'title' => $doc->title,
                'version' => 1,
                'expiry_date' => $doc->expiry_date?->toDateString(),
            ],
            actorUserId: $actor?->id,
        );

        return $doc->load('uploadedBy:id,username,name');
    }

    public function replace(Employee $employee, EmployeeDocument $existing, UploadedFile $file, array $meta, ?User $actor = null): EmployeeDocument
    {
        $disk = (string) config('hrms.documents_disk', 'private_documents');
        $uuid = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $storageKey = "employees/{$employee->id}/{$uuid}.{$extension}";

        Storage::disk($disk)->putFileAs(
            "employees/{$employee->id}",
            $file,
            "{$uuid}.{$extension}",
        );

        return DB::transaction(function () use ($employee, $existing, $file, $meta, $actor, $disk, $uuid, $storageKey) {
            $existing->update(['is_current' => false]);

            $replacement = EmployeeDocument::query()->create([
                'document_uuid' => $uuid,
                'employee_id' => $employee->id,
                'category' => $meta['category'] ?? $existing->category,
                'title' => $meta['title'] ?? $existing->title,
                'storage_disk' => $disk,
                'storage_key' => $storageKey,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                'file_size_bytes' => $file->getSize() ?: 0,
                'expiry_date' => $meta['expiry_date'] ?? null,
                'version' => $existing->version + 1,
                'replaces_document_id' => $existing->id,
                'is_current' => true,
                'uploaded_by' => $actor?->id,
                'created_at' => now('UTC'),
            ]);

            $this->auditLogger->record(
                eventType: 'document.replaced',
                auditable: $replacement,
                oldValues: ['previous_document_id' => $existing->id, 'previous_version' => $existing->version],
                newValues: ['new_version' => $replacement->version, 'category' => $replacement->category],
                actorUserId: $actor?->id,
            );

            return $replacement->load('uploadedBy:id,username,name');
        });
    }

    public function download(EmployeeDocument $document, User $actor): StreamedResponse
    {
        $this->auditLogger->record(
            eventType: 'document.downloaded',
            auditable: $document,
            newValues: [
                'employee_id' => $document->employee_id,
                'category' => $document->category,
                'version' => $document->version,
            ],
            actorUserId: $actor->id,
        );

        return Storage::disk($document->storage_disk)->download(
            $document->storage_key,
            $document->original_filename,
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }
}
