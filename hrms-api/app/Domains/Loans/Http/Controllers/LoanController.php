<?php

namespace App\Domains\Loans\Http\Controllers;

use App\Domains\Loans\Models\LoanAndAdvance;
use App\Domains\Loans\Services\LoanService;
use App\Domains\Organization\Models\Employee;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class LoanController extends Controller
{
    public function __construct(private readonly LoanService $loanService) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = LoanAndAdvance::query()
            ->with(['employee:id,employee_code,full_name,department_id', 'schedules'])
            ->orderByDesc('id');

        if ($user->hasPermission('loans.process') || $user->hasPermission('loans.approve') || $user->hasPermission('reports.financial')) {
            // Full view
        } elseif ($user->hasPermission('loans.recommend')) {
            $query->whereHas('employee', function ($q) use ($user) {
                $q->where('reporting_manager_id', $user->employee_id ?? -1);
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            });
        } elseif ($user->hasPermission('loans.request_own')) {
            $query->where('employee_id', $user->employee_id ?? -1);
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

        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'request_type' => ['required', 'string', Rule::in(['loan', 'salary_advance'])],
            'requested_amount' => ['required', 'numeric', 'min:1'],
            'repayment_months' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $targetEmpId = $validated['employee_id'] ?? $user->employee_id;
        if (! $targetEmpId) {
            return response()->json(['message' => 'No employee profile linked to account.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($targetEmpId !== $user->employee_id && ! $user->hasPermission('loans.process')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $employee = Employee::query()->findOrFail($targetEmpId);
        $loan = $this->loanService->request($employee, $validated, $user);

        return response()->json(['data' => $loan], Response::HTTP_CREATED);
    }

    public function transition(Request $request, LoanAndAdvance $loan): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['recommend', 'approve', 'disburse', 'reject'])],
            'approved_amount' => ['nullable', 'numeric', 'min:1'],
            'repayment_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'start_year' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'start_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $action = $validated['action'];
        if ($action === 'recommend' && ! $user->hasPermission('loans.recommend')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }
        if ($action === 'approve' && ! $user->hasPermission('loans.approve')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }
        if ($action === 'disburse' && ! $user->hasPermission('loans.process')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }
        if ($action === 'reject' && ! ($user->hasPermission('loans.recommend') || $user->hasPermission('loans.approve') || $user->hasPermission('loans.process'))) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->loanService->transition(
            $loan,
            $action,
            $user,
            isset($validated['approved_amount']) ? (string) $validated['approved_amount'] : null,
            $validated['repayment_months'] ?? null,
            $validated['start_year'] ?? null,
            $validated['start_month'] ?? null,
            $validated['notes'] ?? null,
        );

        return response()->json(['data' => $updated]);
    }
}
