<?php

namespace App\Domains\Settlement\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Organization\Models\Employee;
use App\Domains\Settlement\Models\AssetClearance;
use App\Domains\Settlement\Models\EosPolicy;
use App\Domains\Settlement\Models\FinalSettlement;
use App\Domains\Settlement\Models\Resignation;
use App\Domains\Settlement\Services\SettlementService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class SettlementController extends Controller
{
    public function __construct(
        private readonly SettlementService $settlementService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function eosPolicies(): JsonResponse
    {
        return response()->json(['data' => EosPolicy::query()->orderBy('id')->get()]);
    }

    public function storeEosPolicy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:eos_policies,name'],
            'min_service_years' => ['required', 'numeric', 'min:0'],
            'first_tier_years' => ['required', 'numeric', 'min:0'],
            'first_tier_days_per_year' => ['required', 'numeric', 'min:0'],
            'subsequent_days_per_year' => ['required', 'numeric', 'min:0'],
            'daily_divisor' => ['required', 'numeric', 'min:1'],
            'exclude_unpaid_leave' => ['sometimes', 'boolean'],
            'is_confirmed_by_client' => ['sometimes', 'boolean'],
        ]);

        $policy = EosPolicy::query()->create($validated);
        $this->auditLogger->record('eos_policy.created', $policy, null, $policy->toArray(), request: $request);

        return response()->json(['data' => $policy], Response::HTTP_CREATED);
    }

    public function resignations(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Resignation::query()
            ->with(['employee:id,employee_code,full_name,department_id', 'assetClearances', 'finalSettlement.lines'])
            ->orderByDesc('id');

        if ($user->hasPermission('settlement.prepare') || $user->hasPermission('settlement.verify') || $user->hasPermission('settlement.approve')) {
            // Full view
        } elseif ($user->employee_id) {
            $query->where('employee_id', $user->employee_id);
        } else {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function submitResignation(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'exit_type' => ['sometimes', 'string', Rule::in(['resignation', 'termination'])],
            'submitted_date' => ['nullable', 'date'],
            'notice_period_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'last_working_day' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $targetEmpId = $validated['employee_id'] ?? $user->employee_id;
        if (! $targetEmpId) {
            return response()->json(['message' => 'No employee profile linked to account.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($targetEmpId !== $user->employee_id && ! $user->hasPermission('settlement.prepare')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $employee = Employee::query()->findOrFail($targetEmpId);
        $resignation = $this->settlementService->submitResignation($employee, $validated, $user);

        return response()->json(['data' => $resignation], Response::HTTP_CREATED);
    }

    public function approveResignation(Request $request, Resignation $resignation): JsonResponse
    {
        $resignation->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now('UTC'),
        ]);

        $this->auditLogger->record('resignation.approved', $resignation, null, ['status' => 'approved'], request: $request);

        return response()->json(['data' => $resignation->fresh(['employee:id,employee_code,full_name'])]);
    }

    public function addAssetClearance(Request $request, Resignation $resignation): JsonResponse
    {
        $validated = $request->validate([
            'asset_name' => ['required', 'string', 'max:150'],
            'asset_tag' => ['nullable', 'string', 'max:80'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        $asset = AssetClearance::query()->create(array_merge($validated, [
            'resignation_id' => $resignation->id,
            'status' => 'pending',
        ]));

        return response()->json(['data' => $asset], Response::HTTP_CREATED);
    }

    public function resolveAssetClearance(Request $request, AssetClearance $asset): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['cleared', 'deduction_required'])],
            'deduction_amount' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $asset->update([
            'status' => $validated['status'],
            'deduction_amount' => $validated['status'] === 'deduction_required' ? ($validated['deduction_amount'] ?? 0) : 0,
            'cleared_by' => $request->user()->id,
            'cleared_at' => now('UTC'),
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->auditLogger->record('asset_clearance.updated', $asset, null, $asset->toArray(), request: $request);

        return response()->json(['data' => $asset]);
    }

    public function prepareSettlement(Request $request, Resignation $resignation): JsonResponse
    {
        $validated = $request->validate([
            'eos_policy_id' => ['nullable', 'integer', 'exists:eos_policies,id'],
            'manual_gratuity_amount' => ['nullable', 'numeric', 'min:0'],
            'pending_salary_amount' => ['sometimes', 'numeric', 'min:0'],
            'unpaid_salary_amount' => ['sometimes', 'numeric', 'min:0'],
            'leave_encashment_days' => ['nullable', 'numeric', 'min:0'],
            'leave_encashment_basis' => ['sometimes', 'string', Rule::in(['basic_salary', 'gross_salary'])],
            'other_adjustments' => ['sometimes', 'numeric'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $settlement = $this->settlementService->prepareSettlement($resignation, $validated, $request->user());

        return response()->json(['data' => $settlement], Response::HTTP_CREATED);
    }

    public function transitionSettlement(Request $request, FinalSettlement $settlement): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['verify', 'approve'])],
        ]);

        if ($validated['action'] === 'verify' && ! $user->hasPermission('settlement.verify')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }
        if ($validated['action'] === 'approve' && ! $user->hasPermission('settlement.approve')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->settlementService->transitionSettlement($settlement, $validated['action'], $user);

        return response()->json(['data' => $updated]);
    }

    public function downloadSettlementPdf(Request $request, FinalSettlement $settlement): Response
    {
        /** @var User $user */
        $user = $request->user();

        $allowed = $user->hasPermission('settlement.verify')
            || $user->hasPermission('settlement.approve')
            || $user->hasPermission('settlement.prepare')
            || ($user->employee_id && $user->employee_id === $settlement->employee_id && $settlement->status === 'approved');

        if (! $allowed) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $settlement->load(['employee.department', 'resignation', 'lines']);
        $logoPath = storage_path('app/branding/logo_new.jpg');
        $logoBase64 = is_file($logoPath) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logoPath)) : null;

        $pdf = Pdf::loadView('pdf.final-settlement', [
            'settlement' => $settlement,
            'logoBase64' => $logoBase64,
        ]);

        return $pdf->download("final-settlement-{$settlement->employee->employee_code}.pdf");
    }
}
