<?php

namespace App\Domains\Audit\Services;

use App\Domains\Audit\Models\SystemSetting;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class BackupService
{
    private const EXCLUDED_TABLES = [
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'failed_jobs',
        'job_batches',
        'personal_access_tokens',
        'password_reset_tokens',
    ];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        $setting = SystemSetting::query()
            ->where('group_key', 'backup')
            ->where('setting_key', 'status')
            ->first();

        $state = is_array($setting?->value_json) ? $setting->value_json : [];
        $lastBackupAt = ! empty($state['last_backup_at_utc'])
            ? CarbonImmutable::parse((string) $state['last_backup_at_utc'], 'UTC')
            : null;
        $daysSince = $lastBackupAt ? (int) floor($lastBackupAt->diffInDays(now('UTC'))) : null;

        return [
            'last_backup_at_utc' => $state['last_backup_at_utc'] ?? null,
            'last_backup_by' => $state['last_backup_by'] ?? null,
            'last_backup_filename' => $state['last_backup_filename'] ?? null,
            'last_backup_size_bytes' => $state['last_backup_size_bytes'] ?? null,
            'last_backup_tables_count' => $state['last_backup_tables_count'] ?? null,
            'last_backup_documents_count' => $state['last_backup_documents_count'] ?? null,
            'recommended_interval_days' => 7,
            'days_since_last_backup' => $daysSince,
            'is_overdue' => $lastBackupAt === null || $lastBackupAt->lessThan(now('UTC')->subDays(7)),
        ];
    }

    /**
     * Build a downloadable ZIP archive containing JSON table snapshots + private documents.
     *
     * @return array{path: string, filename: string, size_bytes: int, table_counts: array<string, int>, documents_count: int}
     */
    public function buildZipArchive(User $actor): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is not available.');
        }

        $dubaiNow = DubaiTime::toDubai(now('UTC'));
        $filename = 'naver-line-hrms-backup-'.$dubaiNow->format('Y-m-d-His').'.zip';
        $tempPath = tempnam(sys_get_temp_dir(), 'hrms_bak_');
        if ($tempPath === false) {
            throw new RuntimeException('Unable to allocate temporary backup file.');
        }
        $zipPath = $tempPath.'.zip';
        @unlink($tempPath);

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to open ZIP archive for writing.');
        }

        $tableCounts = [];
        $documentsCount = 0;
        $documentsWarning = null;

        try {
            $tables = $this->applicationTableNames();
            foreach ($tables as $table) {
                $rows = DB::table($table)->get();
                $payload = $rows->map(function (object $row) use ($table): array {
                    $data = (array) $row;
                    if ($table === 'users') {
                        unset($data['password'], $data['remember_token']);
                    }

                    return $data;
                })->values()->all();

                $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                if ($json === false) {
                    throw new RuntimeException("Failed to serialize table '{$table}'.");
                }

                $zip->addFromString("database/{$table}.json", $json);
                $tableCounts[$table] = count($payload);
            }

            $docsDiskName = (string) config('hrms.documents_disk', 'private_documents');
            try {
                $disk = Storage::disk($docsDiskName);
                foreach ($disk->allFiles() as $file) {
                    $stream = $disk->get($file);
                    if ($stream !== null) {
                        $zip->addFromString("documents/{$file}", $stream);
                        $documentsCount++;
                    }
                }
            } catch (\Throwable $e) {
                $documentsWarning = 'Could not read all files from documents disk: '.$e->getMessage();
            }

            $manifest = [
                'app' => config('app.name'),
                'company' => config('hrms.company_name', 'NAVER LINE'),
                'created_at_utc' => now('UTC')->toIso8601String(),
                'created_at_dubai' => $dubaiNow->toIso8601String(),
                'created_by' => $actor->username,
                'database_driver' => DB::connection()->getDriverName(),
                'tables_exported' => count($tableCounts),
                'table_counts' => $tableCounts,
                'documents_disk' => $docsDiskName,
                'documents_count' => $documentsCount,
                'documents_warning' => $documentsWarning,
                'excluded_runtime_tables' => self::EXCLUDED_TABLES,
                'security_note' => 'users.password, users.remember_token, sessions, and API tokens are intentionally excluded.',
            ];
            $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $zip->close();
        } catch (\Throwable $e) {
            @$zip->close();
            @unlink($zipPath);
            throw $e;
        }

        $sizeBytes = (int) filesize($zipPath);

        $state = [
            'last_backup_at_utc' => now('UTC')->toIso8601String(),
            'last_backup_by' => $actor->name ?? $actor->username,
            'last_backup_filename' => $filename,
            'last_backup_size_bytes' => $sizeBytes,
            'last_backup_tables_count' => count($tableCounts),
            'last_backup_documents_count' => $documentsCount,
        ];

        SystemSetting::query()->updateOrCreate(
            ['group_key' => 'backup', 'setting_key' => 'status'],
            ['value_json' => $state, 'updated_by' => $actor->id],
        );

        $this->auditLogger->record(
            eventType: 'backup.downloaded',
            newValues: $state,
            actorUserId: $actor->id,
        );

        return [
            'path' => $zipPath,
            'filename' => $filename,
            'size_bytes' => $sizeBytes,
            'table_counts' => $tableCounts,
            'documents_count' => $documentsCount,
        ];
    }

    public function issueBackupToken(User $actor): string
    {
        $actor->tokens()->where('name', 'hrms-weekly-backup')->delete();
        $plainTextToken = $actor->createToken('hrms-weekly-backup', ['backup:download'])->plainTextToken;

        $this->auditLogger->record(
            eventType: 'backup.token_issued',
            auditable: $actor,
            actorUserId: $actor->id,
        );

        return $plainTextToken;
    }

    /**
     * @return list<string>
     */
    private function applicationTableNames(): array
    {
        $tables = Schema::getTableListing(schemaQualified: false);
        $filtered = [];

        foreach ($tables as $name) {
            $table = (string) $name;
            if (in_array($table, self::EXCLUDED_TABLES, true) || str_starts_with($table, 'sqlite_')) {
                continue;
            }
            $filtered[] = $table;
        }

        sort($filtered);

        return array_values(array_unique($filtered));
    }
}
