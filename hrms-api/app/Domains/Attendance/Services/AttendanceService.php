<?php

namespace App\Domains\Attendance\Services;

use App\Domains\Attendance\Models\AttendanceCorrection;
use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Attendance\Models\BiometricDevice;
use App\Domains\Attendance\Models\BiometricRawPunch;
use App\Domains\Attendance\Models\BiometricSyncLog;
use App\Domains\Attendance\Models\ShiftSchedule;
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
     * @param  list<array{pin_or_code: string, punch_time_dubai: string, device_sn?: ?string, punch_state?: ?string}>  $punches
     * @return array{sync_log: BiometricSyncLog, days_processed: int, unmapped_pins: list<string>}
     */
    public function importJsonPunches(array $punches, User $actor): array
    {
        $rows = array_map(fn (array $item) => [
            'pin_or_code' => trim($item['pin_or_code']),
            'punch_time_dubai' => trim($item['punch_time_dubai']),
            'device_sn' => ! empty($item['device_sn']) ? trim((string) $item['device_sn']) : 'BIOTIME-RELAY',
            'punch_state' => ! empty($item['punch_state']) ? trim((string) $item['punch_state']) : 'unknown',
            'raw' => $item,
        ], $punches);

        return $this->ingestPunchRows($rows, 'biotime_agent', 'attendance.biotime_punches_pushed', $actor);
    }

    /**
     * @param  list<array{pin_or_code: string, punch_time_dubai: string, device_sn: string, punch_state: string, raw: array<string, mixed>}>  $rows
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

            BiometricDevice::query()->firstOrCreate(
                ['device_sn' => $deviceSn],
                ['device_name' => $deviceSn === 'CSV-IMPORT' ? 'CSV Fallback Import' : 'BioTime Terminal', 'is_active' => true],
            );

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

        $daysProcessed = $this->processEmployeeDates(array_values($affectedEmployeeDates), $actor);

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
     * @param  list<array{employee: Employee, date: string}>  $pairs
     */
    private function processEmployeeDates(array $pairs, User $actor): int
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
                    'source' => 'csv_import',
                    'recorded_by' => $actor->id,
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
}
