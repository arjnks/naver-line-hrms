<?php

namespace App\Domains\Audit\Services;

use App\Domains\Audit\Models\SystemSetting;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
     * Read-only inspection of an uploaded NAVER LINE HRMS backup ZIP archive.
     * Does not extract files to disk and does not mutate application data.
     *
     * @return array<string, mixed>
     */
    public function summarizeZipArchive(UploadedFile $file, User $actor): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is not available.');
        }

        $zip = new ZipArchive();
        if ($zip->open($file->getRealPath()) !== true) {
            throw ValidationException::withMessages([
                'file' => ['Unable to open ZIP archive. Ensure the file is a valid .zip backup.'],
            ]);
        }

        try {
            $manifest = null;
            $documentFiles = [];
            $tableFiles = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! is_array($stat)) {
                    continue;
                }
                $entry = str_replace('\\', '/', (string) $stat['name']);
                if (str_contains($entry, '..') || str_ends_with($entry, '/')) {
                    continue;
                }

                if ($entry === 'manifest.json') {
                    $raw = $this->readSafeZipJson($zip, $i, (int) ($stat['size'] ?? 0));
                    if (is_array($raw)) {
                        $manifest = $raw;
                    }
                } elseif (str_starts_with($entry, 'database/') && str_ends_with($entry, '.json')) {
                    $tableName = basename($entry, '.json');
                    $tableFiles[$tableName] = ['index' => $i, 'size' => (int) ($stat['size'] ?? 0)];
                } elseif (str_starts_with($entry, 'documents/')) {
                    $documentFiles[] = [
                        'path' => substr($entry, strlen('documents/')),
                        'size_bytes' => (int) ($stat['size'] ?? 0),
                    ];
                }
            }

            if ($manifest === null && $tableFiles === []) {
                throw ValidationException::withMessages([
                    'file' => ['This ZIP file does not look like a NAVER LINE HRMS backup (missing manifest.json and database/*.json).'],
                ]);
            }

            $readTable = function (string $name) use ($zip, $tableFiles): array {
                if (! isset($tableFiles[$name])) {
                    return [];
                }
                $decoded = $this->readSafeZipJson($zip, $tableFiles[$name]['index'], $tableFiles[$name]['size']);

                return is_array($decoded) ? $decoded : [];
            };

            // Read row counts for every table present in archive
            $backupTableCounts = [];
            foreach ($tableFiles as $tableName => $meta) {
                $rows = $this->readSafeZipJson($zip, $meta['index'], $meta['size']);
                $backupTableCounts[$tableName] = is_array($rows) ? count($rows) : 0;
            }
            ksort($backupTableCounts);

            // Live comparison
            $liveTables = array_flip($this->applicationTableNames());
            $tableComparison = [];
            $changedTablesCount = 0;
            foreach ($backupTableCounts as $tableName => $backupCount) {
                $liveCount = isset($liveTables[$tableName]) ? (int) DB::table($tableName)->count() : null;
                $delta = $liveCount !== null ? $liveCount - $backupCount : null;
                if ($delta !== null && $delta !== 0) {
                    $changedTablesCount++;
                }
                $tableComparison[] = [
                    'table' => $tableName,
                    'backup_count' => $backupCount,
                    'live_count' => $liveCount,
                    'delta' => $delta,
                ];
            }

            // Domain summaries
            $departments = $readTable('departments');
            $deptNameById = [];
            foreach ($departments as $d) {
                if (is_array($d) && isset($d['id'])) {
                    $deptNameById[(int) $d['id']] = (string) ($d['name'] ?? 'Unknown');
                }
            }

            $employees = $readTable('employees');
            $empStatusCounts = [];
            $deptCounts = [];
            $mappedPins = 0;
            foreach ($employees as $e) {
                if (! is_array($e)) {
                    continue;
                }
                $st = (string) ($e['employment_status'] ?? 'unknown');
                $empStatusCounts[$st] = ($empStatusCounts[$st] ?? 0) + 1;
                if (! empty($e['biometric_pin'])) {
                    $mappedPins++;
                }
                $deptLabel = $deptNameById[(int) ($e['department_id'] ?? 0)] ?? 'Unassigned';
                $deptCounts[$deptLabel] = ($deptCounts[$deptLabel] ?? 0) + 1;
            }
            arsort($deptCounts);

            $attendance = $readTable('attendance_daily_records');
            $attStatusCounts = [];
            $attMinDate = null;
            $attMaxDate = null;
            $totalWorkedMinutes = 0;
            $totalOtMinutes = 0;
            foreach ($attendance as $a) {
                if (! is_array($a)) {
                    continue;
                }
                $st = (string) ($a['status'] ?? 'unknown');
                $attStatusCounts[$st] = ($attStatusCounts[$st] ?? 0) + 1;
                $dt = substr((string) ($a['attendance_date'] ?? ''), 0, 10);
                if ($dt !== '') {
                    if ($attMinDate === null || $dt < $attMinDate) {
                        $attMinDate = $dt;
                    }
                    if ($attMaxDate === null || $dt > $attMaxDate) {
                        $attMaxDate = $dt;
                    }
                }
                $totalWorkedMinutes += (int) ($a['worked_minutes'] ?? 0);
                $totalOtMinutes += (int) ($a['overtime_minutes'] ?? 0);
            }
            arsort($attStatusCounts);

            $rawPunches = $readTable('biometric_raw_punches');
            $punchStatusCounts = [];
            foreach ($rawPunches as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $st = (string) ($p['processing_status'] ?? 'unknown');
                $punchStatusCounts[$st] = ($punchStatusCounts[$st] ?? 0) + 1;
            }

            $leaves = $readTable('leave_applications');
            $leaveStatusCounts = [];
            $approvedLeaveDays = 0.0;
            foreach ($leaves as $lv) {
                if (! is_array($lv)) {
                    continue;
                }
                $st = (string) ($lv['status'] ?? 'unknown');
                $leaveStatusCounts[$st] = ($leaveStatusCounts[$st] ?? 0) + 1;
                if ($st === 'approved') {
                    $approvedLeaveDays += (float) ($lv['total_days'] ?? 0);
                }
            }

            $payrollRuns = $readTable('payroll_runs');
            $runStatusCounts = [];
            $latestRun = null;
            foreach ($payrollRuns as $pr) {
                if (! is_array($pr)) {
                    continue;
                }
                $st = (string) ($pr['status'] ?? 'unknown');
                $runStatusCounts[$st] = ($runStatusCounts[$st] ?? 0) + 1;
                if ($latestRun === null || (int) ($pr['id'] ?? 0) > (int) ($latestRun['id'] ?? 0)) {
                    $latestRun = $pr;
                }
            }
            $payrollRecords = $readTable('payroll_records');

            $loans = $readTable('loans');
            $loanStatusCounts = [];
            $outstandingLoanAed = 0.0;
            foreach ($loans as $ln) {
                if (! is_array($ln)) {
                    continue;
                }
                $st = (string) ($ln['status'] ?? 'unknown');
                $loanStatusCounts[$st] = ($loanStatusCounts[$st] ?? 0) + 1;
                $outstandingLoanAed += (float) ($ln['outstanding_balance'] ?? 0);
            }

            $resignations = $readTable('resignations');
            $settlements = $readTable('final_settlements');

            $users = $readTable('users');
            $userNameById = [];
            $activeUsers = 0;
            foreach ($users as $u) {
                if (! is_array($u)) {
                    continue;
                }
                if (isset($u['id'])) {
                    $userNameById[(int) $u['id']] = (string) ($u['name'] ?? $u['username'] ?? 'User #'.$u['id']);
                }
                if (! empty($u['is_active'])) {
                    $activeUsers++;
                }
            }

            $auditLogs = $readTable('audit_logs');
            $auditEventCounts = [];
            $auditMin = null;
            $auditMax = null;
            foreach ($auditLogs as $log) {
                if (! is_array($log)) {
                    continue;
                }
                $ev = (string) ($log['event_type'] ?? 'unknown');
                $auditEventCounts[$ev] = ($auditEventCounts[$ev] ?? 0) + 1;
                $ts = (string) ($log['created_at'] ?? '');
                if ($ts !== '') {
                    if ($auditMin === null || $ts < $auditMin) {
                        $auditMin = $ts;
                    }
                    if ($auditMax === null || $ts > $auditMax) {
                        $auditMax = $ts;
                    }
                }
            }
            arsort($auditEventCounts);
            $topEvents = [];
            foreach (array_slice($auditEventCounts, 0, 10, true) as $event => $count) {
                $topEvents[] = ['event_type' => $event, 'count' => $count];
            }

            usort($auditLogs, fn ($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
            $recentActivity = array_map(fn (array $log) => [
                'event_type' => (string) ($log['event_type'] ?? 'unknown'),
                'actor' => $userNameById[(int) ($log['actor_user_id'] ?? 0)] ?? 'System',
                'auditable_type' => ! empty($log['auditable_type']) ? class_basename((string) $log['auditable_type']) : null,
                'auditable_id' => $log['auditable_id'] ?? null,
                'created_at' => (string) ($log['created_at'] ?? ''),
            ], array_slice(array_filter($auditLogs, 'is_array'), 0, 15));

            $result = [
                'uploaded_filename' => $file->getClientOriginalName(),
                'uploaded_size_bytes' => (int) $file->getSize(),
                'manifest' => [
                    'app' => $manifest['app'] ?? 'NAVER LINE HRMS',
                    'company' => $manifest['company'] ?? 'NAVER LINE',
                    'created_at_utc' => $manifest['created_at_utc'] ?? null,
                    'created_at_dubai' => $manifest['created_at_dubai'] ?? null,
                    'created_by' => $manifest['created_by'] ?? 'Unknown',
                    'database_driver' => $manifest['database_driver'] ?? 'Unknown',
                    'documents_warning' => $manifest['documents_warning'] ?? null,
                ],
                'totals' => [
                    'tables' => count($backupTableCounts),
                    'total_rows' => array_sum($backupTableCounts),
                    'documents' => count($documentFiles),
                    'changed_tables_vs_live' => $changedTablesCount,
                ],
                'employees' => [
                    'total' => count($employees),
                    'by_status' => $empStatusCounts,
                    'with_biometric_pin' => $mappedPins,
                    'by_department' => $deptCounts,
                ],
                'attendance' => [
                    'daily_records' => count($attendance),
                    'date_from' => $attMinDate,
                    'date_to' => $attMaxDate,
                    'by_status' => $attStatusCounts,
                    'total_worked_hours' => round($totalWorkedMinutes / 60, 1),
                    'total_overtime_hours' => round($totalOtMinutes / 60, 1),
                    'raw_punches' => count($rawPunches),
                    'punches_by_status' => $punchStatusCounts,
                ],
                'leave' => [
                    'applications' => count($leaves),
                    'by_status' => $leaveStatusCounts,
                    'approved_days' => round($approvedLeaveDays, 2),
                ],
                'payroll' => [
                    'runs' => count($payrollRuns),
                    'runs_by_status' => $runStatusCounts,
                    'payslips' => count($payrollRecords),
                    'latest_run' => $latestRun ? [
                        'id' => $latestRun['id'] ?? null,
                        'status' => $latestRun['status'] ?? null,
                        'total_net' => (string) ($latestRun['total_net'] ?? '0.00'),
                    ] : null,
                ],
                'loans_and_exit' => [
                    'loans' => count($loans),
                    'loans_by_status' => $loanStatusCounts,
                    'outstanding_balance_aed' => round($outstandingLoanAed, 2),
                    'resignations' => count($resignations),
                    'final_settlements' => count($settlements),
                ],
                'security' => [
                    'users_total' => count($users),
                    'users_active' => $activeUsers,
                    'audit_events' => count($auditLogs),
                    'audit_from' => $auditMin,
                    'audit_to' => $auditMax,
                    'top_events' => $topEvents,
                    'recent_activity' => $recentActivity,
                ],
                'documents' => array_slice($documentFiles, 0, 100),
                'table_comparison' => $tableComparison,
            ];

            $this->auditLogger->record(
                eventType: 'backup.inspected',
                newValues: [
                    'filename' => $file->getClientOriginalName(),
                    'backup_created_at_utc' => $manifest['created_at_utc'] ?? null,
                    'tables' => count($backupTableCounts),
                    'total_rows' => array_sum($backupTableCounts),
                    'documents' => count($documentFiles),
                ],
                actorUserId: $actor->id,
            );

            return $result;
        } finally {
            @$zip->close();
        }
    }

    /**
     * Safely read and decode a bounded JSON entry from an open ZipArchive.
     */
    private function readSafeZipJson(ZipArchive $zip, int $index, int $size): mixed
    {
        if ($size > 30 * 1024 * 1024) {
            return null;
        }
        $raw = $zip->getFromIndex($index);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        return json_decode($raw, true);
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
