<?php

namespace App\Domains\Attendance\Services;

use App\Domains\Attendance\Models\AttendanceCorrection;
use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Attendance\Models\BiometricDevice;
use App\Domains\Attendance\Models\BiometricRawPunch;
use App\Domains\Attendance\Models\BiometricSyncLog;
use App\Domains\Attendance\Models\ShiftSchedule;
use App\Domains\Audit\Models\SystemSetting;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function __construct(
        private readonly AttendanceCalculationService $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function recordManual(Employee $employee, array $data, User $actor): AttendanceDailyRecord
    {
        $existing = AttendanceDailyRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $data['attendance_date'])
            ->first();

        if ($existing && $existing->is_locked) {
            throw ValidationException::withMessages([
                'attendance_date' => ['This attendance record is locked. Submit an attendance correction for approval instead.'],
            ]);
        }

        $checkInUtc = ! empty($data['check_in_dubai'])
            ? DubaiTime::toUtc($data['attendance_date'].' '.$data['check_in_dubai'])
            : null;
        $checkOutUtc = ! empty($data['check_out_dubai'])
            ? $this->resolveCheckOutUtc($data['attendance_date'], $data['check_out_dubai'], $checkInUtc)
            : null;

        $shift = ! empty($data['shift_schedule_id'])
            ? ShiftSchedule::query()->find($data['shift_schedule_id'])
            : $this->calculator->resolveShift($employee);

        $metrics = $this->calculator->computeMetrics(
            $employee,
            $data['attendance_date'],
            $checkInUtc,
            $checkOutUtc,
            $shift,
            $data['status'] ?? null,
        );

        return DB::transaction(function () use ($employee, $data, $actor, $existing, $checkInUtc, $checkOutUtc, $metrics) {
            $oldSnapshot = $existing?->toArray();

            $record = AttendanceDailyRecord::query()->updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'attendance_date' => $data['attendance_date'],
                ],
                [
                    'shift_schedule_id' => $metrics['shift_schedule_id'],
                    'check_in_utc' => $checkInUtc?->format('Y-m-d H:i:s'),
                    'check_out_utc' => $checkOutUtc?->format('Y-m-d H:i:s'),
                    'worked_minutes' => $metrics['worked_minutes'],
                    'late_minutes' => $metrics['late_minutes'],
                    'early_departure_minutes' => $metrics['early_departure_minutes'],
                    'overtime_minutes' => $metrics['overtime_minutes'],
                    'status' => $metrics['status'],
                    'source' => 'manual',
                    'notes' => $data['notes'] ?? null,
                    'recorded_by' => $actor->id,
                ],
            );

            $this->auditLogger->record(
                eventType: $existing ? 'attendance.manual_updated' : 'attendance.manual_recorded',
                auditable: $record,
                oldValues: $oldSnapshot,
                newValues: $record->toArray(),
                actorUserId: $actor->id,
            );

            return $record->load(['employee:id,employee_code,full_name,department_id', 'shift:id,name']);
        });
    }

    public function submitCorrection(AttendanceDailyRecord $record, array $proposed, string $reason, User $actor): AttendanceCorrection
    {
        $hasPending = AttendanceCorrection::query()
            ->where('attendance_daily_record_id', $record->id)
            ->where('status', 'pending')
            ->exists();

        if ($hasPending) {
            throw ValidationException::withMessages([
                'attendance_daily_record_id' => ['A pending correction request already exists for this attendance record.'],
            ]);
        }

        $originalSnapshot = [
            'check_in_dubai' => $record->check_in_utc ? DubaiTime::toDubai($record->check_in_utc)->format('H:i:s') : null,
            'check_out_dubai' => $record->check_out_utc ? DubaiTime::toDubai($record->check_out_utc)->format('H:i:s') : null,
            'status' => $record->status,
            'worked_minutes' => $record->worked_minutes,
            'late_minutes' => $record->late_minutes,
            'overtime_minutes' => $record->overtime_minutes,
        ];

        return DB::transaction(function () use ($record, $originalSnapshot, $proposed, $reason, $actor) {
            $correction = AttendanceCorrection::query()->create([
                'attendance_daily_record_id' => $record->id,
                'original_snapshot' => $originalSnapshot,
                'proposed_snapshot' => $proposed,
                'reason' => $reason,
                'status' => 'pending',
                'requested_by' => $actor->id,
            ]);

            $this->auditLogger->record(
                eventType: 'attendance.correction_submitted',
                auditable: $correction,
                oldValues: $originalSnapshot,
                newValues: $proposed,
                actorUserId: $actor->id,
            );

            return $correction->load(['dailyRecord.employee:id,employee_code,full_name', 'requestedBy:id,username,name']);
        });
    }

    public function reviewCorrection(AttendanceCorrection $correction, string $decision, ?string $reviewNotes, User $reviewer): AttendanceCorrection
    {
        if ($correction->status !== 'pending') {
            throw ValidationException::withMessages([
                'decision' => ['This correction request has already been reviewed.'],
            ]);
        }

        if ($decision === 'rejected' && trim((string) $reviewNotes) === '') {
            throw ValidationException::withMessages([
                'review_notes' => ['Review notes are required when rejecting a correction.'],
            ]);
        }

        return DB::transaction(function () use ($correction, $decision, $reviewNotes, $reviewer) {
            $record = $correction->dailyRecord()->lockForUpdate()->firstOrFail();

            if ($decision === 'approved') {
                $proposed = $correction->proposed_snapshot;
                $dateStr = $record->attendance_date->toDateString();

                $checkInUtc = ! empty($proposed['check_in_dubai'])
                    ? DubaiTime::toUtc($dateStr.' '.$proposed['check_in_dubai'])
                    : null;
                $checkOutUtc = ! empty($proposed['check_out_dubai'])
                    ? $this->resolveCheckOutUtc($dateStr, $proposed['check_out_dubai'], $checkInUtc)
                    : null;

                $metrics = $this->calculator->computeMetrics(
                    $record->employee,
                    $dateStr,
                    $checkInUtc,
                    $checkOutUtc,
                    $record->shift,
                    $proposed['status'] ?? null,
                );

                $record->update([
                    'check_in_utc' => $checkInUtc?->format('Y-m-d H:i:s'),
                    'check_out_utc' => $checkOutUtc?->format('Y-m-d H:i:s'),
                    'worked_minutes' => $metrics['worked_minutes'],
                    'late_minutes' => $metrics['late_minutes'],
                    'early_departure_minutes' => $metrics['early_departure_minutes'],
                    'overtime_minutes' => $metrics['overtime_minutes'],
                    'status' => $metrics['status'],
                    'notes' => $proposed['notes'] ?? $record->notes,
                    'is_locked' => true,
                ]);
            }

            $correction->update([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'review_notes' => $reviewNotes,
                'reviewed_at' => now('UTC'),
            ]);

            $this->auditLogger->record(
                eventType: $decision === 'approved' ? 'attendance.correction_approved' : 'attendance.correction_rejected',
                auditable: $correction,
                oldValues: $correction->original_snapshot,
                newValues: array_merge($correction->proposed_snapshot, ['decision' => $decision, 'review_notes' => $reviewNotes]),
                actorUserId: $reviewer->id,
            );

            return $correction->fresh(['dailyRecord.employee:id,employee_code,full_name', 'requestedBy:id,username,name', 'reviewedBy:id,username,name']);
        });
    }

    /**
     * CSV fallback punch importer (preserves raw punches separate from processed attendance).
     *
     * @return array{sync_log: BiometricSyncLog, days_processed: int, unmapped_pins: list<string>}
     */
    public function importPunchesCsv(UploadedFile $file, User $actor): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if (! $handle) {
            throw ValidationException::withMessages(['file' => ['Unable to open CSV file.']]);
        }

        $header = fgetcsv($handle);
        if (! is_array($header)) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => ['CSV file is empty.']]);
        }

        $header = array_map(fn ($c) => strtolower(trim((string) $c)), $header);
        if (! in_array('pin_or_code', $header, true) || ! in_array('punch_time_dubai', $header, true)) {
            fclose($handle);
            throw ValidationException::withMessages([
                'file' => ['CSV must contain headers: pin_or_code, punch_time_dubai (optional: device_sn, punch_state)'],
            ]);
        }

        $rows = [];
        try {
            $line = 1;
            while (($row = fgetcsv($handle)) !== false) {
                $line++;
                if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $assoc = [];
                foreach ($header as $idx => $col) {
                    $assoc[$col] = isset($row[$idx]) ? trim((string) $row[$idx]) : '';
                }

                $pin = $assoc['pin_or_code'] ?? '';
                if ($pin === '' || ($assoc['punch_time_dubai'] ?? '') === '') {
                    throw ValidationException::withMessages(['file' => ["Line {$line}: pin_or_code and punch_time_dubai are required."]]);
                }

                $rows[] = [
                    'pin_or_code' => $pin,
                    'punch_time_dubai' => $assoc['punch_time_dubai'],
                    'device_sn' => ($assoc['device_sn'] ?? '') !== '' ? $assoc['device_sn'] : 'CSV-IMPORT',
                    'punch_state' => ($assoc['punch_state'] ?? '') !== '' ? $assoc['punch_state'] : 'unknown',
                    'external_id' => null,
                    'raw' => $assoc,
                ];
            }
        } finally {
            fclose($handle);
        }

        return $this->ingestPunchRows($rows, 'csv_import', 'attendance.csv_punches_imported', $actor);
    }

    /**
     * Outbound JSON push endpoint for Dubai-side BioTime 9.5 relay agent.
     *
     * @param  list<array{external_id?: ?string, pin_or_code: string, punch_time_dubai: string, device_sn?: ?string, punch_state?: ?string}>  $punches
     * @return array{sync_log: BiometricSyncLog, days_processed: int, unmapped_pins: list<string>}
     */
    public function importJsonPunches(array $punches, User $actor): array
    {
        $rows = array_map(fn (array $item) => [
            'external_id' => ! empty($item['external_id']) ? trim((string) $item['external_id']) : null,
            'pin_or_code' => trim($item['pin_or_code']),
            'punch_time_dubai' => trim($item['punch_time_dubai']),
            'device_sn' => ! empty($item['device_sn']) ? trim((string) $item['device_sn']) : 'BIOTIME-RELAY',
            'punch_state' => ! empty($item['punch_state']) ? trim((string) $item['punch_state']) : 'unknown',
            'raw' => $item,
        ], $punches);

        $result = $this->ingestPunchRows($rows, 'biotime_agent', 'attendance.biotime_punches_pushed', $actor);

        $state = $this->loadRelayState();
        $state['last_sync_at_utc'] = now('UTC')->toIso8601String();
        $this->saveRelayState($state, $actor->id);

        return $result;
    }

    /**
     * @param  list<array{external_id?: ?string, pin_or_code: string, punch_time_dubai: string, device_sn: string, punch_state: string, raw: array<string, mixed>}>  $rows
     * @return array{sync_log: BiometricSyncLog, days_processed: int, unmapped_pins: list<string>}
     */
    private function ingestPunchRows(array $rows, string $source, string $auditEvent, User $actor): array
    {
        $syncLog = BiometricSyncLog::query()->create([
            'sync_batch_uuid' => (string) Str::uuid(),
            'source' => $source,
            'started_at' => now('UTC'),
            'status' => 'partial',
            'triggered_by' => $actor->id,
            'created_at' => now('UTC'),
        ]);

        $received = count($rows);
        $inserted = 0;
        $duplicates = 0;
        $unmappedPins = [];
        $affectedEmployeeDates = [];

        foreach ($rows as $row) {
            $pin = $row['pin_or_code'];
            $deviceSn = $row['device_sn'];
            $punchState = $row['punch_state'];
            $punchedAtUtc = DubaiTime::toUtc($row['punch_time_dubai']);
            $punchedAtStr = $punchedAtUtc->format('Y-m-d H:i:s');

            $device = BiometricDevice::query()->firstOrCreate(
                ['device_sn' => $deviceSn],
                ['device_name' => $deviceSn === 'CSV-IMPORT' ? 'CSV Fallback Import' : 'BioTime Terminal', 'is_active' => true],
            );
            if ($source === 'biotime_agent') {
                $device->forceFill(['last_heartbeat_at' => now('UTC')])->save();
            }

            $alreadyExists = BiometricRawPunch::query()
                ->where('device_sn', $deviceSn)
                ->where('biometric_pin', $pin)
                ->where('punched_at_utc', $punchedAtStr)
                ->exists();

            if ($alreadyExists) {
                $duplicates++;

                continue;
            }

            $employee = Employee::query()
                ->where('biometric_pin', $pin)
                ->orWhere('employee_code', $pin)
                ->first();

            if (! $employee) {
                $unmappedPins[$pin] = $pin;
            }

            BiometricRawPunch::query()->create([
                'sync_log_id' => $syncLog->id,
                'device_sn' => $deviceSn,
                'external_punch_id' => $row['external_id'] ?? null,
                'biometric_pin' => $pin,
                'employee_id' => $employee?->id,
                'punched_at_utc' => $punchedAtStr,
                'punch_state' => $punchState,
                'raw_payload' => $row['raw'],
                'processing_status' => $employee ? 'pending' : 'unmapped_employee',
                'created_at' => now('UTC'),
            ]);

            $inserted++;

            if ($employee) {
                $dubaiDate = DubaiTime::toDubai($punchedAtUtc)->toDateString();
                $affectedEmployeeDates[$employee->id.'|'.$dubaiDate] = [
                    'employee' => $employee,
                    'date' => $dubaiDate,
                ];
            }
        }

        $recordSource = $source === 'biotime_agent' ? 'biometric' : 'csv_import';
        $daysProcessed = $this->processEmployeeDates(array_values($affectedEmployeeDates), $actor, $recordSource);
        $daysProcessed += $this->reprocessUnmappedPunches($actor);

        $syncLog->update([
            'completed_at' => now('UTC'),
            'records_received' => $received,
            'records_inserted' => $inserted,
            'records_duplicate' => $duplicates,
            'status' => $unmappedPins === [] ? 'success' : 'partial',
        ]);

        $this->auditLogger->record(
            eventType: $auditEvent,
            auditable: $syncLog,
            newValues: [
                'received' => $received,
                'inserted' => $inserted,
                'duplicates' => $duplicates,
                'days_processed' => $daysProcessed,
                'unmapped_pins' => array_values($unmappedPins),
            ],
            actorUserId: $actor->id,
        );

        return [
            'sync_log' => $syncLog->fresh(),
            'days_processed' => $daysProcessed,
            'unmapped_pins' => array_values($unmappedPins),
        ];
    }

    /**
     * Detach raw biometric punches assigned under a previous BioTime PIN and clean/recompute stale daily rows.
     */
    public function reconcilePinReassignment(Employee $employee, ?string $oldPin, ?User $actor = null): void
    {
        $oldPin = trim((string) ($oldPin ?? ''));
        if ($oldPin === '' || $oldPin === (string) ($employee->biometric_pin ?? '') || $oldPin === $employee->employee_code) {
            return;
        }

        $stalePunches = BiometricRawPunch::query()
            ->where('employee_id', $employee->id)
            ->where('biometric_pin', $oldPin)
            ->get(['id', 'punched_at_utc']);

        if ($stalePunches->isEmpty()) {
            return;
        }

        $affectedDates = [];
        foreach ($stalePunches as $punch) {
            $affectedDates[DubaiTime::toDubai(CarbonImmutable::parse($punch->punched_at_utc, 'UTC'))->toDateString()] = true;
        }

        BiometricRawPunch::query()
            ->where('employee_id', $employee->id)
            ->where('biometric_pin', $oldPin)
            ->update([
                'employee_id' => null,
                'processing_status' => 'unmapped_employee',
            ]);

        $recomputePairs = [];
        foreach (array_keys($affectedDates) as $date) {
            $daily = AttendanceDailyRecord::query()
                ->where('employee_id', $employee->id)
                ->whereDate('attendance_date', $date)
                ->first();

            if ($daily && $daily->is_locked) {
                continue;
            }

            $startUtc = DubaiTime::toUtc($date.' 00:00:00')->format('Y-m-d H:i:s');
            $endUtc = DubaiTime::toUtc($date.' 23:59:59')->format('Y-m-d H:i:s');

            $hasRemaining = BiometricRawPunch::query()
                ->where('employee_id', $employee->id)
                ->whereBetween('punched_at_utc', [$startUtc, $endUtc])
                ->exists();

            if ($hasRemaining) {
                $recomputePairs[] = ['employee' => $employee, 'date' => $date];
            } elseif ($daily && in_array($daily->source, ['biometric', 'csv_import'], true)) {
                $daily->delete();
            }
        }

        if ($recomputePairs !== []) {
            $this->processEmployeeDates($recomputePairs, $actor, 'biometric');
        }
    }

    /**
     * Re-evaluate stored raw punches marked `unmapped_employee` once HR maps employee BioTime PINs.
     */
    public function reprocessUnmappedPunches(?User $actor = null, ?Employee $onlyEmployee = null): int
    {
        $query = BiometricRawPunch::query()
            ->where(function ($q) {
                $q->where('processing_status', 'unmapped_employee')
                    ->orWhereNull('employee_id');
            });

        if ($onlyEmployee) {
            $codes = array_values(array_filter([$onlyEmployee->biometric_pin, $onlyEmployee->employee_code]));
            if ($codes === []) {
                return 0;
            }
            $query->whereIn('biometric_pin', $codes);
        }

        $unmappedPunches = $query->orderBy('punched_at_utc')->get();
        if ($unmappedPunches->isEmpty()) {
            return 0;
        }

        $employeeCache = [];
        $affectedEmployeeDates = [];

        foreach ($unmappedPunches as $punch) {
            $pin = $punch->biometric_pin;
            if (! array_key_exists($pin, $employeeCache)) {
                $employeeCache[$pin] = $onlyEmployee ?? Employee::query()
                    ->where('biometric_pin', $pin)
                    ->orWhere('employee_code', $pin)
                    ->first();
            }

            /** @var Employee|null $employee */
            $employee = $employeeCache[$pin];
            if (! $employee) {
                continue;
            }

            $punch->update([
                'employee_id' => $employee->id,
                'processing_status' => 'pending',
            ]);

            $dubaiDate = DubaiTime::toDubai(CarbonImmutable::parse($punch->punched_at_utc, 'UTC'))->toDateString();
            $affectedEmployeeDates[$employee->id.'|'.$dubaiDate] = [
                'employee' => $employee,
                'date' => $dubaiDate,
            ];
        }

        if ($affectedEmployeeDates === []) {
            return 0;
        }

        return $this->processEmployeeDates(array_values($affectedEmployeeDates), $actor, 'biometric');
    }

    /**
     * @param  list<array{employee: Employee, date: string}>  $pairs
     */
    private function processEmployeeDates(array $pairs, ?User $actor, string $recordSource = 'csv_import'): int
    {
        $processed = 0;

        foreach ($pairs as $pair) {
            /** @var Employee $employee */
            $employee = $pair['employee'];
            $date = $pair['date'];

            $existingRecord = AttendanceDailyRecord::query()
                ->where('employee_id', $employee->id)
                ->whereDate('attendance_date', $date)
                ->first();

            // Never overwrite approved/locked attendance records
            if ($existingRecord && $existingRecord->is_locked) {
                continue;
            }

            $startUtc = DubaiTime::toUtc($date.' 00:00:00')->format('Y-m-d H:i:s');
            $endUtc = DubaiTime::toUtc($date.' 23:59:59')->format('Y-m-d H:i:s');

            $rawPunches = BiometricRawPunch::query()
                ->where('employee_id', $employee->id)
                ->whereBetween('punched_at_utc', [$startUtc, $endUtc])
                ->orderBy('punched_at_utc')
                ->get();

            if ($rawPunches->isEmpty()) {
                continue;
            }

            $shift = $this->calculator->resolveShift($employee);
            $dedupWindow = $shift?->duplicate_punch_window_minutes ?? 2;

            // Filter double-tap duplicate punches within configurable window
            $distinctPunches = [];
            $lastAccepted = null;

            foreach ($rawPunches as $punch) {
                $ts = CarbonImmutable::parse($punch->punched_at_utc, 'UTC');
                if ($lastAccepted && $lastAccepted->diffInMinutes($ts) <= $dedupWindow) {
                    $punch->update(['processing_status' => 'ignored_duplicate']);
                    continue;
                }
                $distinctPunches[] = $ts;
                $lastAccepted = $ts;
                $punch->update(['processing_status' => 'processed']);
            }

            $checkInUtc = $distinctPunches[0] ?? null;
            $checkOutUtc = count($distinctPunches) > 1 ? $distinctPunches[count($distinctPunches) - 1] : null;

            $metrics = $this->calculator->computeMetrics($employee, $date, $checkInUtc, $checkOutUtc, $shift);

            AttendanceDailyRecord::query()->updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'attendance_date' => $date,
                ],
                [
                    'shift_schedule_id' => $metrics['shift_schedule_id'],
                    'check_in_utc' => $checkInUtc?->format('Y-m-d H:i:s'),
                    'check_out_utc' => $checkOutUtc?->format('Y-m-d H:i:s'),
                    'worked_minutes' => $metrics['worked_minutes'],
                    'late_minutes' => $metrics['late_minutes'],
                    'early_departure_minutes' => $metrics['early_departure_minutes'],
                    'overtime_minutes' => $metrics['overtime_minutes'],
                    'status' => $metrics['status'],
                    'source' => $recordSource,
                    'recorded_by' => $actor?->id,
                ],
            );

            $processed++;
        }

        return $processed;
    }

    private function resolveCheckOutUtc(string $dubaiDate, string $checkOutTime, ?CarbonImmutable $checkInUtc): CarbonImmutable
    {
        $checkOutUtc = DubaiTime::toUtc($dubaiDate.' '.$checkOutTime);
        if ($checkInUtc && $checkOutUtc->lte($checkInUtc)) {
            // Overnight check-out falls on next Dubai calendar day
            $checkOutUtc = $checkOutUtc->addDay();
        }

        return $checkOutUtc;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRelayStatus(): array
    {
        $state = $this->loadRelayState();
        $lastHeartbeat = ! empty($state['last_heartbeat_at_utc'])
            ? CarbonImmutable::parse($state['last_heartbeat_at_utc'], 'UTC')
            : null;
        $agentOnline = $lastHeartbeat !== null && $lastHeartbeat->greaterThanOrEqualTo(now('UTC')->subSeconds(120));

        return [
            'agent_online' => $agentOnline,
            'agent_host' => $state['agent_host'] ?? null,
            'last_heartbeat_at_utc' => $state['last_heartbeat_at_utc'] ?? null,
            'last_sync_at_utc' => $state['last_sync_at_utc'] ?? null,
            'default_since_date' => $state['default_since_date'] ?? '2026-12-01',
            'sync_interval_seconds' => 600,
            'pending_request' => $state['pending_request'] ?? null,
            'last_sync_summary' => $state['last_sync_summary'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function requestManualSync(User $actor, ?string $sinceDate = null): array
    {
        $state = $this->loadRelayState();
        $existingPending = $state['pending_request'] ?? null;

        if (is_array($existingPending) && ($existingPending['status'] ?? null) === 'pending') {
            return $this->getRelayStatus();
        }

        $requestPayload = [
            'id' => (string) Str::uuid(),
            'status' => 'pending',
            'since_date' => $sinceDate ?: ($state['default_since_date'] ?? '2026-12-01'),
            'is_full_backfill' => $sinceDate !== null,
            'requested_at_utc' => now('UTC')->toIso8601String(),
            'requested_by' => $actor->name ?? $actor->username,
            'completed_at_utc' => null,
            'summary' => null,
        ];

        $state['pending_request'] = $requestPayload;
        $this->saveRelayState($state, $actor->id);

        $this->auditLogger->record(
            eventType: 'attendance.biotime_sync_requested',
            newValues: $requestPayload,
            actorUserId: $actor->id,
        );

        return $this->getRelayStatus();
    }

    /**
     * @return array<string, mixed>
     */
    public function pollRelay(User $actor, ?string $agentHost = null, ?string $deviceSn = null): array
    {
        $state = $this->loadRelayState();
        $state['last_heartbeat_at_utc'] = now('UTC')->toIso8601String();
        if ($agentHost) {
            $state['agent_host'] = trim($agentHost);
        }

        if ($deviceSn) {
            $device = BiometricDevice::query()->firstOrCreate(
                ['device_sn' => trim($deviceSn)],
                ['device_name' => 'ZKTeco BioPro SA40', 'is_active' => true],
            );
            $device->forceFill(['last_heartbeat_at' => now('UTC')])->save();
        }

        $this->saveRelayState($state, $actor->id);

        $pending = $state['pending_request'] ?? null;
        $hasPending = is_array($pending) && ($pending['status'] ?? null) === 'pending';

        $lastSyncAt = ! empty($state['last_sync_at_utc'])
            ? CarbonImmutable::parse($state['last_sync_at_utc'], 'UTC')
            : null;
        $isInitial = $lastSyncAt === null;
        $intervalElapsed = $lastSyncAt !== null && $lastSyncAt->lessThanOrEqualTo(now('UTC')->subSeconds(600));

        $shouldSyncNow = $hasPending || $isInitial || $intervalElapsed;
        $defaultSince = $state['default_since_date'] ?? '2026-12-01';

        $sinceDate = $defaultSince;
        $mode = 'incremental';
        if ($hasPending && ! empty($pending['since_date']) && ! empty($pending['is_full_backfill'])) {
            $sinceDate = $pending['since_date'];
            $mode = 'backfill';
        } elseif ($isInitial) {
            $mode = 'initial';
        }

        return [
            'should_sync_now' => $shouldSyncNow,
            'mode' => $mode,
            'sync_since_date' => $sinceDate,
            'request_id' => $hasPending ? ($pending['id'] ?? null) : null,
            'reason' => $hasPending ? 'manual_refresh' : ($isInitial ? 'initial_backfill' : ($intervalElapsed ? 'scheduled_interval' : 'idle')),
            'server_time_utc' => now('UTC')->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    public function completeRelaySync(User $actor, ?string $requestId, array $summary): array
    {
        $state = $this->loadRelayState();
        $nowIso = now('UTC')->toIso8601String();
        $state['last_sync_at_utc'] = $nowIso;
        $state['last_sync_summary'] = $summary;

        $pending = $state['pending_request'] ?? null;
        if (is_array($pending) && ($pending['status'] ?? null) === 'pending') {
            if ($requestId === null || ($pending['id'] ?? null) === $requestId) {
                $pending['status'] = 'completed';
                $pending['completed_at_utc'] = $nowIso;
                $pending['summary'] = $summary;
                $state['pending_request'] = $pending;
            }
        }

        $this->saveRelayState($state, $actor->id);

        $this->auditLogger->record(
            eventType: 'attendance.biotime_sync_completed',
            newValues: array_merge(['request_id' => $requestId], $summary),
            actorUserId: $actor->id,
        );

        return $this->getRelayStatus();
    }

    public function issueRelayToken(User $actor): string
    {
        $actor->tokens()->where('name', 'biotime-dubai-relay')->delete();
        $plainTextToken = $actor->createToken('biotime-dubai-relay', ['biotime:sync'])->plainTextToken;

        $this->auditLogger->record(
            eventType: 'attendance.biotime_relay_token_issued',
            auditable: $actor,
            actorUserId: $actor->id,
        );

        return $plainTextToken;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadRelayState(): array
    {
        $setting = SystemSetting::query()
            ->where('group_key', 'biotime_relay')
            ->where('setting_key', 'state')
            ->first();

        return is_array($setting?->value_json) ? $setting->value_json : [];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function saveRelayState(array $state, ?int $userId = null): void
    {
        SystemSetting::query()->updateOrCreate(
            ['group_key' => 'biotime_relay', 'setting_key' => 'state'],
            ['value_json' => $state, 'updated_by' => $userId],
        );
    }
}
