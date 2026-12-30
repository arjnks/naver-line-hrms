<?php

namespace App\Domains\Attendance\Http\Controllers;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Attendance\Models\AttendanceStatus;
use App\Domains\Attendance\Models\BiometricDevice;
use App\Domains\Attendance\Models\BiometricRawPunch;
use App\Domains\Attendance\Models\BiometricSyncLog;
use App\Domains\Attendance\Services\AttendanceService;
use App\Domains\Organization\Models\Employee;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    public function daily(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = $this->buildDailyQuery($request, $user);
        if (! $query) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $paginated = $query->paginate(min($request->integer('per_page', 20), 100));
        $paginated->getCollection()->transform(fn (AttendanceDailyRecord $r) => $this->formatRecord($r));

        return response()->json($paginated);
    }

    public function exportDaily(Request $request): StreamedResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = $this->buildDailyQuery($request, $user, includeBiometricPin: true);
        if (! $query) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $dateFrom = $request->string('date_from')->trim()->value();
        $dateTo = $request->string('date_to')->trim()->value();
        $filenameParts = ['daily-attendance'];
        if ($dateFrom !== '' && $dateTo !== '') {
            $filenameParts[] = "{$dateFrom}-to-{$dateTo}";
        } elseif ($dateFrom !== '') {
            $filenameParts[] = "from-{$dateFrom}";
        } elseif ($dateTo !== '') {
            $filenameParts[] = "until-{$dateTo}";
        } else {
            $filenameParts[] = DubaiTime::todayDate();
        }
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '-', implode('-', $filenameParts)).'.csv';

        $tz = DubaiTime::timezone();
        $csvCell = static function (mixed $value): string {
            $str = (string) ($value ?? '');
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'".$str;
            }

            return $str;
        };

        return response()->streamDownload(function () use ($query, $tz, $csvCell) {
            $out = fopen('php://output', 'w');
            if (! $out) {
                return;
            }

            // UTF-8 BOM for Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Date',
                'Employee ID',
                'BioTime PIN',
                'Employee Name',
                'Department',
                'Shift',
                "Check-In ({$tz})",
                "Check-Out ({$tz})",
                'Worked (mins)',
                'Worked (hrs)',
                'Late (mins)',
                'Early Exit (mins)',
                'Overtime (mins)',
                'Status',
                'Source',
                'Locked',
                'Notes',
            ]);

            foreach ($query->cursor() as $record) {
                $row = $this->formatRecord($record);
                $workedMins = (int) ($row['worked_minutes'] ?? 0);
                fputcsv($out, [
                    $row['attendance_date'],
                    $csvCell($record->employee?->employee_code),
                    $csvCell($record->employee?->biometric_pin),
                    $csvCell($record->employee?->full_name),
                    $csvCell($record->employee?->department?->name),
                    $csvCell($record->shift?->name),
                    $row['check_in_dubai'] ?? '',
                    $row['check_out_dubai'] ?? '',
                    $workedMins,
                    number_format($workedMins / 60, 2, '.', ''),
                    (int) ($row['late_minutes'] ?? 0),
                    (int) ($row['early_departure_minutes'] ?? 0),
                    (int) ($row['overtime_minutes'] ?? 0),
                    $row['status'],
                    $row['source'],
                    $row['is_locked'] ? 'Yes' : 'No',
                    $csvCell($row['notes']),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildDailyQuery(Request $request, User $user, bool $includeBiometricPin = false): ?Builder
    {
        $employeeColumns = $includeBiometricPin
            ? 'employee:id,employee_code,biometric_pin,full_name,department_id'
            : 'employee:id,employee_code,full_name,department_id';

        $query = AttendanceDailyRecord::query()
            ->with([$employeeColumns, 'employee.department:id,name', 'shift:id,name'])
            ->orderByDesc('attendance_date')
            ->orderBy('employee_id');

        if ($user->hasPermission('attendance.view_all')) {
            // All company attendance
        } elseif ($user->hasPermission('attendance.view_team')) {
            $query->whereHas('employee', function ($q) use ($user) {
                $q->where('reporting_manager_id', $user->employee_id ?? -1);
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            });
        } elseif ($user->hasPermission('attendance.view_own')) {
            $query->where('employee_id', $user->employee_id ?? -1);
        } else {
            return null;
        }

        if ($dateFrom = $request->string('date_from')->trim()->value()) {
            $query->whereDate('attendance_date', '>=', $dateFrom);
        }

        if ($dateTo = $request->string('date_to')->trim()->value()) {
            $query->whereDate('attendance_date', '<=', $dateTo);
        }

        if ($departmentId = $request->integer('department_id')) {
            $query->whereHas('employee', fn ($q) => $q->where('department_id', $departmentId));
        }

        if ($employeeId = $request->integer('employee_id')) {
            $query->where('employee_id', $employeeId);
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        if ($search = $request->string('search')->trim()->value()) {
            $needle = '%'.mb_strtolower($search).'%';
            $query->whereHas('employee', function ($q) use ($needle) {
                $q->whereRaw('LOWER(employee_code) LIKE ?', [$needle])
                    ->orWhereRaw("LOWER(COALESCE(biometric_pin, '')) LIKE ?", [$needle])
                    ->orWhereRaw('LOWER(full_name) LIKE ?', [$needle]);
            });
        }

        return $query;
    }

    public function storeManual(Request $request): JsonResponse
    {
        $validStatuses = AttendanceStatus::query()->where('is_active', true)->pluck('code')->all();

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'attendance_date' => ['required', 'date'],
            'shift_schedule_id' => ['nullable', 'integer', 'exists:shift_schedules,id'],
            'check_in_dubai' => ['nullable', 'date_format:H:i'],
            'check_out_dubai' => ['nullable', 'date_format:H:i'],
            'status' => ['nullable', 'string', Rule::in($validStatuses)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $employee = Employee::query()->findOrFail($validated['employee_id']);

        if (isset($validated['check_in_dubai'])) {
            $validated['check_in_dubai'] .= ':00';
        }
        if (isset($validated['check_out_dubai'])) {
            $validated['check_out_dubai'] .= ':00';
        }

        $record = $this->attendanceService->recordManual($employee, $validated, $request->user());

        return response()->json(['data' => $this->formatRecord($record)], Response::HTTP_CREATED);
    }

    public function monthlySummary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $nowDubai = DubaiTime::now();
        $year = $request->integer('year', $nowDubai->year);
        $month = $request->integer('month', $nowDubai->month);

        $startDate = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->startOfMonth()->toDateString();
        $endDate = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->endOfMonth()->toDateString();

        $empQuery = Employee::query()
            ->with('department:id,code,name')
            ->where('employment_status', 'active')
            ->orderBy('employee_code');

        if ($user->hasPermission('attendance.view_all')) {
            // All
        } elseif ($user->hasPermission('attendance.view_team')) {
            $empQuery->where(function ($q) use ($user) {
                $q->where('reporting_manager_id', $user->employee_id ?? -1);
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            });
        } elseif ($user->hasPermission('attendance.view_own')) {
            $empQuery->where('id', $user->employee_id ?? -1);
        } else {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if ($departmentId = $request->integer('department_id')) {
            $empQuery->where('department_id', $departmentId);
        }

        $employees = $empQuery->get();
        $records = AttendanceDailyRecord::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->get()
            ->groupBy('employee_id');

        $summary = $employees->map(function (Employee $emp) use ($records) {
            $empRecords = $records->get($emp->id, collect());

            return [
                'employee_id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'full_name' => $emp->full_name,
                'department' => $emp->department?->name,
                'days_recorded' => $empRecords->count(),
                'present_days' => $empRecords->where('status', 'present')->count(),
                'late_days' => $empRecords->where('status', 'late')->count(),
                'absent_days' => $empRecords->where('status', 'absent')->count(),
                'half_days' => $empRecords->where('status', 'half_day')->count(),
                'leave_days' => $empRecords->where('status', 'on_leave')->count(),
                'holiday_days' => $empRecords->where('status', 'holiday')->count(),
                'weekly_off_days' => $empRecords->where('status', 'weekly_off')->count(),
                'incomplete_days' => $empRecords->where('status', 'incomplete')->count(),
                'total_worked_minutes' => (int) $empRecords->sum('worked_minutes'),
                'total_late_minutes' => (int) $empRecords->sum('late_minutes'),
                'total_early_departure_minutes' => (int) $empRecords->sum('early_departure_minutes'),
                'total_overtime_minutes' => (int) $empRecords->sum('overtime_minutes'),
            ];
        })->values();

        return response()->json([
            'year' => $year,
            'month' => $month,
            'period_start' => $startDate,
            'period_end' => $endDate,
            'data' => $summary,
        ]);
    }

    public function importPunchesCsv(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $result = $this->attendanceService->importPunchesCsv($request->file('file'), $request->user());

        return response()->json(['data' => $result], Response::HTTP_CREATED);
    }

    public function biotimePush(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'punches' => ['required', 'array', 'min:1', 'max:1000'],
            'punches.*.external_id' => ['nullable', 'string', 'max:100'],
            'punches.*.pin_or_code' => ['required', 'string', 'max:40'],
            'punches.*.punch_time_dubai' => ['required', 'date'],
            'punches.*.device_sn' => ['nullable', 'string', 'max:60'],
            'punches.*.punch_state' => ['nullable', 'string', 'max:30'],
        ]);

        $result = $this->attendanceService->importJsonPunches($validated['punches'], $request->user());

        return response()->json(['data' => $result], Response::HTTP_CREATED);
    }

    public function syncLogs(): JsonResponse
    {
        $relay = $this->attendanceService->getRelayStatus();
        $unmappedPins = BiometricRawPunch::query()
            ->where('processing_status', 'unmapped_employee')
            ->selectRaw('biometric_pin, COUNT(*) as punch_count, MAX(punched_at_utc) as latest_punch_utc')
            ->groupBy('biometric_pin')
            ->orderBy('biometric_pin')
            ->get();

        return response()->json([
            'biotime_live_agent_status' => $relay['agent_online'] ? 'online' : 'offline',
            'relay' => $relay,
            'devices' => BiometricDevice::query()->orderBy('device_sn')->get(),
            'unmapped_pins' => $unmappedPins,
            'logs' => BiometricSyncLog::query()->with('triggeredBy:id,username,name')->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function reprocessUnmapped(Request $request): JsonResponse
    {
        $daysProcessed = $this->attendanceService->reprocessUnmappedPunches($request->user());

        return response()->json([
            'data' => [
                'days_processed' => $daysProcessed,
                'remaining_unmapped' => BiometricRawPunch::query()
                    ->where('processing_status', 'unmapped_employee')
                    ->distinct('biometric_pin')
                    ->count('biometric_pin'),
            ],
        ]);
    }

    public function requestBioTimeSync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'since_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $this->attendanceService->reprocessUnmappedPunches($request->user());

        $relay = $this->attendanceService->requestManualSync(
            $request->user(),
            $validated['since_date'] ?? null,
        );

        return response()->json(['data' => $relay]);
    }

    public function pollBioTimeRelay(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'agent_host' => ['nullable', 'string', 'max:120'],
            'device_sn' => ['nullable', 'string', 'max:80'],
        ]);

        $result = $this->attendanceService->pollRelay(
            $request->user(),
            $validated['agent_host'] ?? null,
            $validated['device_sn'] ?? null,
        );

        return response()->json(['data' => $result]);
    }

    public function completeBioTimeRelay(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'request_id' => ['nullable', 'string', 'max:64'],
            'received' => ['required', 'integer', 'min:0'],
            'inserted' => ['required', 'integer', 'min:0'],
            'duplicates' => ['required', 'integer', 'min:0'],
            'days_processed' => ['required', 'integer', 'min:0'],
            'unmapped_pins' => ['nullable', 'array'],
            'unmapped_pins.*' => ['string', 'max:40'],
        ]);

        $relay = $this->attendanceService->completeRelaySync(
            $request->user(),
            $validated['request_id'] ?? null,
            [
                'received' => $validated['received'],
                'inserted' => $validated['inserted'],
                'duplicates' => $validated['duplicates'],
                'days_processed' => $validated['days_processed'],
                'unmapped_pins' => array_values($validated['unmapped_pins'] ?? []),
            ],
        );

        return response()->json(['data' => $relay]);
    }

    public function issueBioTimeRelayToken(Request $request): JsonResponse
    {
        $token = $this->attendanceService->issueRelayToken($request->user());

        return response()->json([
            'data' => [
                'token' => $token,
                'token_name' => 'biotime-dubai-relay',
                'default_since_date' => '2026-12-01',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRecord(AttendanceDailyRecord $record): array
    {
        return [
            'id' => $record->id,
            'employee_id' => $record->employee_id,
            'employee' => $record->employee,
            'shift' => $record->shift,
            'attendance_date' => $record->attendance_date->toDateString(),
            'check_in_dubai' => $record->check_in_utc ? DubaiTime::toDubai($record->check_in_utc)->format('H:i') : null,
            'check_out_dubai' => $record->check_out_utc ? DubaiTime::toDubai($record->check_out_utc)->format('H:i') : null,
            'worked_minutes' => $record->worked_minutes,
            'late_minutes' => $record->late_minutes,
            'early_departure_minutes' => $record->early_departure_minutes,
            'overtime_minutes' => $record->overtime_minutes,
            'status' => $record->status,
            'source' => $record->source,
            'notes' => $record->notes,
            'is_locked' => $record->is_locked,
        ];
    }
}
