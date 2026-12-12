<?php

namespace App\Domains\Performance\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Organization\Models\Employee;
use App\Domains\Performance\Models\AppraisalCycle;
use App\Domains\Performance\Models\PerformanceAppraisal;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class PerformanceController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function cycles(): JsonResponse
    {
        return response()->json([
            'data' => AppraisalCycle::query()->withCount('appraisals')->orderByDesc('period_start')->orderByDesc('id')->get(),
        ]);
    }

    public function storeCycle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'status' => ['sometimes', 'string', Rule::in(['draft', 'active', 'closed'])],
        ]);

        $cycle = AppraisalCycle::query()->create(array_merge($validated, [
            'status' => $validated['status'] ?? 'active',
            'created_by' => $request->user()->id,
        ]));

        $this->auditLogger->record('appraisal_cycle.created', $cycle, null, $cycle->toArray(), $request->user()->id, $request);

        return response()->json(['data' => $cycle->loadCount('appraisals')], Response::HTTP_CREATED);
    }

    public function updateCycle(Request $request, AppraisalCycle $cycle): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['draft', 'active', 'closed'])],
        ]);

        $cycle->update($validated);
        $this->auditLogger->record('appraisal_cycle.updated', $cycle, null, $validated, $request->user()->id, $request);

        return response()->json(['data' => $cycle->fresh()->loadCount('appraisals')]);
    }

    public function initializeCycle(Request $request, AppraisalCycle $cycle): JsonResponse
    {
        $validated = $request->validate([
            'employee_ids' => ['sometimes', 'array'],
            'employee_ids.*' => ['integer', 'exists:employees,id'],
            'goals_summary' => ['nullable', 'string', 'max:2000'],
        ]);

        $employeesQuery = Employee::query()->where('employment_status', 'active');
        if (! empty($validated['employee_ids'])) {
            $employeesQuery->whereIn('id', $validated['employee_ids']);
        }

        $employees = $employeesQuery->get();
        $managerUserMap = User::query()
            ->whereNotNull('employee_id')
            ->pluck('id', 'employee_id');

        $created = 0;
        foreach ($employees as $emp) {
            $exists = PerformanceAppraisal::query()
                ->where('cycle_id', $cycle->id)
                ->where('employee_id', $emp->id)
                ->exists();

            if ($exists) {
                continue;
            }

            $reviewerUserId = $emp->reporting_manager_id
                ? ($managerUserMap->get($emp->reporting_manager_id) ?? null)
                : null;

            PerformanceAppraisal::query()->create([
                'cycle_id' => $cycle->id,
                'employee_id' => $emp->id,
                'reviewer_user_id' => $reviewerUserId,
                'goals_summary' => $validated['goals_summary'] ?? null,
                'status' => 'pending_self',
            ]);
            $created++;
        }

        $this->auditLogger->record('appraisal_cycle.initialized', $cycle, null, ['created' => $created], $request->user()->id, $request);

        return response()->json(['data' => ['cycle_id' => $cycle->id, 'created' => $created]]);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = PerformanceAppraisal::query()
            ->with([
                'cycle:id,name,period_start,period_end,status',
                'employee:id,employee_code,full_name,department_id,reporting_manager_id',
                'employee.department:id,name',
                'reviewer:id,username,name',
            ])
            ->orderByDesc('id');

        if ($user->hasPermission('appraisals.view_all')) {
            // All appraisals
        } elseif ($user->hasPermission('appraisals.view_team')) {
            $query->whereHas('employee', function ($q) use ($user) {
                $q->where('reporting_manager_id', $user->employee_id ?? -1);
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            });
        } elseif ($user->hasPermission('appraisals.view_own')) {
            $query->where('employee_id', $user->employee_id ?? -1);
        } else {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if ($cycleId = $request->integer('cycle_id')) {
            $query->where('cycle_id', $cycleId);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 30), 100)));
    }

    public function selfSubmit(Request $request, PerformanceAppraisal $appraisal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $isOwner = $user->employee_id !== null && (int) $user->employee_id === (int) $appraisal->employee_id;
        if (! $isOwner && ! $user->hasPermission('appraisals.manage')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if ($appraisal->status === 'completed') {
            return response()->json(['message' => 'Completed appraisals cannot be modified.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validate([
            'self_rating' => ['required', 'integer', 'min:1', 'max:5'],
            'goals_summary' => ['nullable', 'string', 'max:2000'],
            'self_comments' => ['required', 'string', 'max:2000'],
        ]);

        $appraisal->update([
            'self_rating' => $validated['self_rating'],
            'goals_summary' => $validated['goals_summary'] ?? $appraisal->goals_summary,
            'self_comments' => $validated['self_comments'],
            'status' => 'pending_review',
            'submitted_at' => now('UTC'),
        ]);

        $this->auditLogger->record('appraisal.self_submitted', $appraisal, null, ['self_rating' => $validated['self_rating']], $user->id, $request);

        return response()->json(['data' => $appraisal->fresh(['cycle', 'employee:id,employee_code,full_name'])]);
    }

    public function managerReview(Request $request, PerformanceAppraisal $appraisal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasPermission('appraisals.view_all')) {
            $appraisal->loadMissing('employee');
            $isDirectManager = $user->employee_id !== null
                && (int) $appraisal->employee->reporting_manager_id === (int) $user->employee_id;
            if (! $isDirectManager) {
                return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
            }
        }

        if ($appraisal->cycle()->value('status') === 'closed') {
            return response()->json(['message' => 'Closed appraisal cycles cannot be edited.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validate([
            'manager_rating' => ['required', 'integer', 'min:1', 'max:5'],
            'overall_score' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'manager_feedback' => ['required', 'string', 'max:2000'],
        ]);

        $score = $validated['overall_score'] ?? (
            $appraisal->self_rating !== null
                ? round(($appraisal->self_rating + $validated['manager_rating']) / 2, 2)
                : (float) $validated['manager_rating']
        );

        $appraisal->update([
            'reviewer_user_id' => $user->id,
            'manager_rating' => $validated['manager_rating'],
            'overall_score' => number_format((float) $score, 2, '.', ''),
            'manager_feedback' => $validated['manager_feedback'],
            'status' => 'completed',
            'completed_at' => now('UTC'),
        ]);

        $this->auditLogger->record(
            'appraisal.completed',
            $appraisal,
            null,
            ['manager_rating' => $validated['manager_rating'], 'overall_score' => $appraisal->overall_score],
            $user->id,
            $request,
        );

        return response()->json(['data' => $appraisal->fresh(['cycle', 'employee:id,employee_code,full_name', 'reviewer:id,username,name'])]);
    }
}
