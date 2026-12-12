<?php

namespace App\Domains\Leave\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Leave\Models\LeaveApplication;
use App\Domains\Leave\Models\LeaveBalanceTransaction;
use App\Domains\Leave\Models\LeavePolicy;
use App\Domains\Leave\Models\LeaveType;
use App\Domains\Leave\Services\LeaveService;
use App\Domains\Organization\Models\Employee;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class LeaveController extends Controller
{
    public function __construct(
        private readonly LeaveService $leaveService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function types(): JsonResponse
    {
        return response()->json([
            'data' => LeaveType::query()->orderByDesc('is_system')->orderBy('name')->get(),
        ]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:leave_types,code'],
            'name' => ['required', 'string', 'max:120'],
            'is_paid' => ['sometimes', 'boolean'],
            'requires_attachment' => ['sometimes', 'boolean'],
        ]);

        $type = LeaveType::query()->create([
            'code' => strtolower($validated['code']),
            'name' => $validated['name'],
            'is_paid' => $validated['is_paid'] ?? true,
            'requires_attachment' => $validated['requires_attachment'] ?? false,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->auditLogger->record('leave_type.created', $type, null, $type->toArray(), request: $request);

        return response()->json(['data' => $type], Response::HTTP_CREATED);
    }

    public function policies(): JsonResponse
    {
        return response()->json([
            'data' => LeavePolicy::query()->with('leaveType:id,code,name,is_paid')->orderBy('leave_type_id')->get(),
        ]);
    }

    public function storePolicy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'employment_type' => ['required', 'string', 'max:40'],
            'annual_entitlement_days' => ['required', 'numeric', 'min:0', 'max:365'],
            'accrual_method' => ['required', 'string', Rule::in(['upfront', 'monthly', 'none'])],
            'max_carry_forward_days' => ['sometimes', 'numeric', 'min:0', 'max:365'],
            'allow_encashment' => ['sometimes', 'boolean'],
            'exclude_weekly_offs' => ['sometimes', 'boolean'],
            'exclude_holidays' => ['sometimes', 'boolean'],
        ]);

        $policy = LeavePolicy::query()->updateOrCreate(
            [
                'leave_type_id' => $validated['leave_type_id'],
                'employment_type' => $validated['employment_type'],
            ],
            [
                'annual_entitlement_days' => $validated['annual_entitlement_days'],
                'accrual_method' => $validated['accrual_method'],
                'max_carry_forward_days' => $validated['max_carry_forward_days'] ?? 0,
                'allow_encashment' => $validated['allow_encashment'] ?? false,
                'exclude_weekly_offs' => $validated['exclude_weekly_offs'] ?? false,
                'exclude_holidays' => $validated['exclude_holidays'] ?? false,
                'is_active' => true,
            ],
        );

        $this->auditLogger->record('leave_policy.upserted', $policy, null, $policy->toArray(), request: $request);

        return response()->json(['data' => $policy->load('leaveType:id,code,name,is_paid')], Response::HTTP_CREATED);
    }

    public function balances(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $year = $request->integer('year', DubaiTime::now()->year);
        $employeeId = $request->integer('employee_id');

        $empQuery = Employee::query()
            ->with('department:id,name')
            ->where('employment_status', 'active')
            ->orderBy('employee_code');

        if ($user->hasPermission('leave.view_all')) {
            if ($employeeId) {
                $empQuery->where('id', $employeeId);
            }
        } elseif ($user->hasPermission('leave.view_team')) {
            $empQuery->where(function ($q) use ($user) {
                $q->where('reporting_manager_id', $user->employee_id ?? -1);
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            });
            if ($employeeId) {
                $empQuery->where('id', $employeeId);
            }
        } elseif ($user->hasPermission('leave.view_own')) {
            $empQuery->where('id', $user->employee_id ?? -1);
        } else {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $rows = $this->leaveService->summarizeBalancesForEmployees($empQuery->get(), $year);

        return response()->json(['year' => $year, 'data' => $rows]);
    }

    public function postBalanceAdjustment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'leave_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'transaction_type' => ['required', 'string', Rule::in(['opening', 'accrual', 'carry_forward', 'encashment', 'manual_adjustment'])],
            'delta_days' => ['required', 'numeric'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $entry = $this->leaveService->postLedgerEntry(
            $validated['employee_id'],
            $validated['leave_type_id'],
            $validated['leave_year'],
            $validated['transaction_type'],
            (string) $validated['delta_days'],
            $validated['notes'] ?? null,
            $request->user(),
        );

        return response()->json(['data' => $entry], Response::HTTP_CREATED);
    }

    public function runAccrual(Request $request): JsonResponse
    {
        $now = DubaiTime::now();
        $validated = $request->validate([
            'year' => ['sometimes', 'integer', 'min:2020', 'max:2100'],
            'month' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ]);

        $res = $this->leaveService->runMonthlyAccrual(
            $validated['year'] ?? $now->year,
            $validated['month'] ?? $now->month,
            $request->user(),
        );

        return response()->json(['data' => $res]);
    }

    public function applications(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = LeaveApplication::query()
            ->with([
                'employee:id,employee_code,full_name,department_id',
                'employee.department:id,name',
                'leaveType:id,code,name,is_paid',
                'approvedBy:id,username,name',
            ])
            ->orderByDesc('id');

        if ($user->hasPermission('leave.view_all')) {
            // All
        } elseif ($user->hasPermission('leave.view_team')) {
            $query->whereHas('employee', function ($q) use ($user) {
                $q->where('reporting_manager_id', $user->employee_id ?? -1);
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            });
        } elseif ($user->hasPermission('leave.view_own')) {
            $query->where('employee_id', $user->employee_id ?? -1);
        } else {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        if ($departmentId = $request->integer('department_id')) {
            $query->whereHas('employee', fn ($q) => $q->where('department_id', $departmentId));
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function apply(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $targetEmpId = $validated['employee_id'] ?? $user->employee_id;
        if (! $targetEmpId) {
            return response()->json(['message' => 'No employee profile is linked to your user account.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($targetEmpId !== $user->employee_id && ! $user->hasPermission('leave.manage')) {
            return response()->json(['message' => 'Forbidden. You can only submit leave for yourself.'], Response::HTTP_FORBIDDEN);
        }

        $employee = Employee::query()->findOrFail($targetEmpId);
        $leaveType = LeaveType::query()->findOrFail($validated['leave_type_id']);

        $app = $this->leaveService->apply(
            $employee,
            $leaveType,
            $validated['start_date'],
            $validated['end_date'],
            $validated['reason'],
            $user,
        );

        return response()->json(['data' => $app], Response::HTTP_CREATED);
    }

    public function review(Request $request, LeaveApplication $application): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $canApprove = $user->hasPermission('leave.manage')
            || ($user->hasPermission('leave.approve_team') && $user->employee_id && $application->employee->reporting_manager_id === $user->employee_id);

        if (! $canApprove) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['approved', 'rejected'])],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->leaveService->review(
            $application,
            $validated['decision'],
            $validated['rejection_reason'] ?? null,
            $user,
        );

        return response()->json(['data' => $updated]);
    }

    public function cancel(Request $request, LeaveApplication $application): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $isOwner = $user->employee_id && $user->employee_id === $application->employee_id;
        $canCancel = $user->hasPermission('leave.manage') || ($isOwner && $application->status === 'pending');

        if (! $canCancel) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $cancelled = $this->leaveService->cancel($application, $user);

        return response()->json(['data' => $cancelled]);
    }

    public function monthlyReport(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $now = DubaiTime::now();
        $year = $request->integer('year', $now->year);
        $month = $request->integer('month', $now->month);

        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->startOfMonth()->toDateString();
        $end = CarbonImmutable::create($year, $month, 1, 0, 0, 0, DubaiTime::timezone())->endOfMonth()->toDateString();

        $query = LeaveApplication::query()
            ->with(['employee:id,employee_code,full_name,department_id', 'employee.department:id,name', 'leaveType:id,code,name,is_paid'])
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start);

        if ($user->hasPermission('leave.view_all')) {
            // All
        } elseif ($user->hasPermission('leave.view_team')) {
            $query->whereHas('employee', fn ($q) => $q->where('reporting_manager_id', $user->employee_id ?? -1));
        } else {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if ($departmentId = $request->integer('department_id')) {
            $query->whereHas('employee', fn ($q) => $q->where('department_id', $departmentId));
        }

        return response()->json([
            'year' => $year,
            'month' => $month,
            'data' => $query->orderBy('start_date')->get(),
        ]);
    }
}
