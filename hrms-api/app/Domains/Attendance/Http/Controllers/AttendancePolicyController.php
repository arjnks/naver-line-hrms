<?php

namespace App\Domains\Attendance\Http\Controllers;

use App\Domains\Attendance\Models\AttendanceStatus;
use App\Domains\Attendance\Models\Holiday;
use App\Domains\Attendance\Models\ShiftSchedule;
use App\Domains\Audit\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AttendancePolicyController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function statuses(): JsonResponse
    {
        return response()->json([
            'data' => AttendanceStatus::query()->orderByDesc('is_system')->orderBy('label')->get(),
        ]);
    }

    public function storeStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:attendance_statuses,code'],
            'label' => ['required', 'string', 'max:80'],
            'is_paid' => ['sometimes', 'boolean'],
        ]);

        $status = AttendanceStatus::query()->create([
            'code' => strtolower($validated['code']),
            'label' => $validated['label'],
            'is_paid' => $validated['is_paid'] ?? true,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->auditLogger->record('attendance_status.created', $status, null, $status->toArray(), request: $request);

        return response()->json(['data' => $status], Response::HTTP_CREATED);
    }

    public function shifts(): JsonResponse
    {
        return response()->json([
            'data' => ShiftSchedule::query()->with('department:id,code,name')->orderBy('name')->get(),
        ]);
    }

    public function storeShift(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:shift_schedules,name'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'is_overnight' => ['sometimes', 'boolean'],
            'grace_late_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'grace_early_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'duplicate_punch_window_minutes' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'weekly_off_days' => ['required', 'array'],
            'weekly_off_days.*' => ['string', Rule::in(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'])],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        if ($validated['is_default'] ?? false) {
            ShiftSchedule::query()->where('is_default', true)->update(['is_default' => false]);
        }

        $shift = ShiftSchedule::query()->create([
            'name' => $validated['name'],
            'department_id' => $validated['department_id'] ?? null,
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'is_overnight' => $validated['is_overnight'] ?? false,
            'grace_late_minutes' => $validated['grace_late_minutes'] ?? 0,
            'grace_early_minutes' => $validated['grace_early_minutes'] ?? 0,
            'duplicate_punch_window_minutes' => $validated['duplicate_punch_window_minutes'] ?? 2,
            'weekly_off_days' => $validated['weekly_off_days'],
            'is_default' => $validated['is_default'] ?? false,
            'is_active' => true,
        ]);

        $this->auditLogger->record('shift_schedule.created', $shift, null, $shift->toArray(), request: $request);

        return response()->json(['data' => $shift->load('department:id,code,name')], Response::HTTP_CREATED);
    }

    public function holidays(): JsonResponse
    {
        return response()->json([
            'data' => Holiday::query()->with('department:id,code,name')->orderBy('holiday_date')->get(),
        ]);
    }

    public function storeHoliday(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'holiday_date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:150'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        $holiday = Holiday::query()->create([
            'holiday_date' => $validated['holiday_date'],
            'name' => $validated['name'],
            'department_id' => $validated['department_id'] ?? null,
            'is_active' => true,
        ]);

        $this->auditLogger->record('holiday.created', $holiday, null, $holiday->toArray(), request: $request);

        return response()->json(['data' => $holiday->load('department:id,code,name')], Response::HTTP_CREATED);
    }
}
