<?php

namespace App\Domains\Attendance\Http\Controllers;

use App\Domains\Attendance\Models\AttendanceCorrection;
use App\Domains\Attendance\Models\AttendanceDailyRecord;
use App\Domains\Attendance\Models\AttendanceStatus;
use App\Domains\Attendance\Services\AttendanceService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AttendanceCorrectionController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = AttendanceCorrection::query()
            ->with([
                'dailyRecord.employee:id,employee_code,full_name,department_id',
                'requestedBy:id,username,name',
                'reviewedBy:id,username,name',
            ])
            ->orderByDesc('id');

        if ($user->hasPermission('attendance.view_all')) {
            // All corrections
        } elseif ($user->hasPermission('attendance.view_team')) {
            $query->whereHas('dailyRecord.employee', function ($q) use ($user) {
                $q->where('reporting_manager_id', $user->employee_id ?? -1);
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            });
        } elseif ($user->hasPermission('attendance.view_own')) {
            $query->whereHas('dailyRecord', fn ($q) => $q->where('employee_id', $user->employee_id ?? -1));
        } else {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validStatuses = AttendanceStatus::query()->where('is_active', true)->pluck('code')->all();

        $validated = $request->validate([
            'attendance_daily_record_id' => ['required', 'integer', 'exists:attendance_daily_records,id'],
            'check_in_dubai' => ['nullable', 'date_format:H:i'],
            'check_out_dubai' => ['nullable', 'date_format:H:i'],
            'status' => ['nullable', 'string', Rule::in($validStatuses)],
            'notes' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $record = AttendanceDailyRecord::query()->with('employee')->findOrFail($validated['attendance_daily_record_id']);

        // Enforce scope: HR/Admin with attendance.manage, Dept Manager for own team, or Employee if policy enabled
        $allowed = $user->hasPermission('attendance.manage')
            || ($user->hasPermission('attendance.view_team') && $user->employee_id && $record->employee->reporting_manager_id === $user->employee_id)
            || (config('hrms.policy_flags.employee_can_request_attendance_correction') && $user->employee_id === $record->employee_id);

        if (! $allowed) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $proposed = [
            'check_in_dubai' => isset($validated['check_in_dubai']) ? $validated['check_in_dubai'].':00' : null,
            'check_out_dubai' => isset($validated['check_out_dubai']) ? $validated['check_out_dubai'].':00' : null,
            'status' => $validated['status'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        $correction = $this->attendanceService->submitCorrection($record, $proposed, $validated['reason'], $user);

        return response()->json(['data' => $correction], Response::HTTP_CREATED);
    }

    public function review(Request $request, AttendanceCorrection $correction): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['approved', 'rejected'])],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->attendanceService->reviewCorrection(
            $correction,
            $validated['decision'],
            $validated['review_notes'] ?? null,
            $request->user(),
        );

        return response()->json(['data' => $updated]);
    }
}
