<?php

namespace App\Domains\Attendance\Http\Controllers;

use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Attendance\Models\AttendanceStatus;
use App\Domains\Attendance\Models\BiometricDevice;
use App\Domains\Attendance\Models\BiometricSyncLog;
use App\Domains\Attendance\Services\AttendanceService;
use App\Domains\Organization\Models\Employee;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    public function daily(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = AttendanceDailyRecord::query()
            ->with(['employee:id,employee_code,full_name,department_id', 'employee.department:id,name', 'shift:id,name'])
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
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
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

        $paginated = $query->paginate(min($request->integer('per_page', 20), 100));
        $paginated->getCollection()->transform(fn (AttendanceDailyRecord $r) => $this->formatRecord($r));

        return response()->json($paginated);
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
        return response()->json([
            'biotime_live_agent_status' => 'gated_pending_dubai_inspection',
            'devices' => BiometricDevice::query()->orderBy('device_sn')->get(),
            'logs' => BiometricSyncLog::query()->with('triggeredBy:id,username,name')->orderByDesc('id')->limit(30)->get(),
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
