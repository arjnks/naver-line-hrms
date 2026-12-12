<?php

namespace App\Domains\Incentives\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Incentives\Models\SalesIncentiveRecord;
use App\Domains\Incentives\Models\SalesIncentiveRule;
use App\Domains\Incentives\Models\SalesTarget;
use App\Domains\Incentives\Services\SalesIncentiveService;
use App\Domains\Payroll\Models\PayrollRecord;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DubaiTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class SalesIncentiveController extends Controller
{
    public function __construct(
        private readonly SalesIncentiveService $incentiveService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function rules(): JsonResponse
    {
        return response()->json([
            'data' => SalesIncentiveRule::query()->with(['designation:id,title', 'employee:id,employee_code,full_name'])->orderBy('name')->get(),
        ]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:sales_incentive_rules,name'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'calculation_basis' => ['required', 'string', Rule::in(['invoiced_revenue', 'collected_revenue', 'milestone', 'tiered'])],
            'config_json' => ['required', 'array'],
            'effective_from' => ['required', 'date'],
        ]);

        $rule = SalesIncentiveRule::query()->create(array_merge($validated, ['is_active' => true]));
        $this->auditLogger->record('sales_incentive_rule.created', $rule, null, $rule->toArray(), request: $request);

        return response()->json(['data' => $rule], Response::HTTP_CREATED);
    }

    public function targets(Request $request): JsonResponse
    {
        $query = SalesTarget::query()->with('employee:id,employee_code,full_name')->orderByDesc('period_year')->orderByDesc('period_month');
        if ($year = $request->integer('year')) {
            $query->where('period_year', $year);
        }
        if ($month = $request->integer('month')) {
            $query->where('period_month', $month);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function storeTarget(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'period_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'period_month' => ['required', 'integer', 'min:1', 'max:12'],
            'target_amount' => ['required', 'numeric', 'min:0'],
            'invoiced_amount' => ['required', 'numeric', 'min:0'],
            'collected_amount' => ['required', 'numeric', 'min:0'],
            'milestone_bonus_amount' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $target = SalesTarget::query()->updateOrCreate(
            [
                'employee_id' => $validated['employee_id'],
                'period_year' => $validated['period_year'],
                'period_month' => $validated['period_month'],
            ],
            array_merge($validated, ['created_by' => $request->user()->id]),
        );

        $this->auditLogger->record('sales_target.upserted', $target, null, $target->toArray(), request: $request);

        return response()->json(['data' => $target->load('employee:id,employee_code,full_name')], Response::HTTP_CREATED);
    }

    public function records(Request $request): JsonResponse
    {
        $query = SalesIncentiveRecord::query()
            ->with(['employee:id,employee_code,full_name', 'rule:id,name,calculation_basis', 'target'])
            ->orderByDesc('id');

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sales_target_id' => ['required', 'integer', 'exists:sales_targets,id'],
            'rule_id' => ['required', 'integer', 'exists:sales_incentive_rules,id'],
        ]);

        $target = SalesTarget::query()->findOrFail($validated['sales_target_id']);
        $rule = SalesIncentiveRule::query()->findOrFail($validated['rule_id']);

        $record = $this->incentiveService->calculate($target, $rule, $request->user());

        return response()->json(['data' => $record], Response::HTTP_CREATED);
    }

    public function transition(Request $request, SalesIncentiveRecord $record): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['recommend', 'verify', 'approve', 'reject'])],
            'approved_incentive' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $action = $validated['action'];
        if ($action === 'recommend' && ! $user->hasPermission('incentives.recommend')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }
        if ($action === 'verify' && ! $user->hasPermission('incentives.verify')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }
        if ($action === 'approve' && ! $user->hasPermission('incentives.approve')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }
        if ($action === 'reject' && ! ($user->hasPermission('incentives.recommend') || $user->hasPermission('incentives.verify') || $user->hasPermission('incentives.approve'))) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->incentiveService->transition(
            $record,
            $action,
            isset($validated['approved_incentive']) ? (string) $validated['approved_incentive'] : null,
            $validated['notes'] ?? null,
            $user,
        );

        return response()->json(['data' => $updated]);
    }

    public function departmentCosts(Request $request): JsonResponse
    {
        $now = DubaiTime::now();
        $year = $request->integer('year', $now->year);
        $month = $request->integer('month', $now->month);

        $rows = PayrollRecord::query()
            ->whereHas('payrollRun', fn ($q) => $q->where('period_year', $year)->where('period_month', $month)->whereIn('status', ['calculated', 'reviewed', 'approved', 'finalized']))
            ->get()
            ->groupBy('department_name_snap')
            ->map(function ($group, $deptName) {
                return [
                    'department' => $deptName,
                    'employee_count' => $group->count(),
                    'total_basic' => number_format((float) $group->sum('basic_salary'), 2, '.', ''),
                    'total_allowances' => number_format((float) $group->sum('total_allowances'), 2, '.', ''),
                    'total_overtime' => number_format((float) $group->sum('overtime_amount'), 2, '.', ''),
                    'total_bonuses_and_incentives' => number_format((float) $group->sum('bonus_amount') + (float) $group->sum('incentive_amount'), 2, '.', ''),
                    'total_deductions' => number_format((float) $group->sum('total_deductions'), 2, '.', ''),
                    'total_net_cost' => number_format((float) $group->sum('net_salary'), 2, '.', ''),
                ];
            })
            ->values();

        return response()->json([
            'year' => $year,
            'month' => $month,
            'currency' => config('hrms.currency', 'AED'),
            'data' => $rows,
        ]);
    }
}
