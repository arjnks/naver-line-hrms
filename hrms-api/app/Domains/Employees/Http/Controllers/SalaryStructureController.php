<?php

namespace App\Domains\Employees\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Models\EmployeeSalaryItem;
use App\Domains\Employees\Models\SalaryComponent;
use App\Domains\Employees\Services\SalaryStructureService;
use App\Domains\Organization\Models\Employee;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class SalaryStructureController extends Controller
{
    public function __construct(
        private readonly SalaryStructureService $salaryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function components(): JsonResponse
    {
        $components = SalaryComponent::query()
            ->where('is_active', true)
            ->orderByDesc('is_basic')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $components]);
    }

    public function storeComponent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40', 'unique:salary_components,code'],
            'component_type' => ['required', 'string', Rule::in(['earning', 'deduction'])],
            'is_fixed' => ['sometimes', 'boolean'],
        ]);

        $baseCode = Str::upper(Str::slug($validated['name'], '_'));
        $code = ! empty($validated['code']) ? Str::upper(trim($validated['code'])) : ($baseCode !== '' ? substr($baseCode, 0, 32) : 'COMP_'.time());
        $suffix = 1;
        $candidate = $code;
        while (SalaryComponent::query()->where('code', $candidate)->exists()) {
            $candidate = substr($code, 0, 32).'_'.$suffix++;
        }

        $component = SalaryComponent::query()->create([
            'code' => $candidate,
            'name' => trim($validated['name']),
            'component_type' => $validated['component_type'],
            'is_basic' => false,
            'is_fixed' => $validated['is_fixed'] ?? true,
            'is_active' => true,
        ]);

        $this->auditLogger->record('salary_component.created', $component, null, $component->toArray(), $request->user()->id, $request);

        return response()->json(['data' => $component], Response::HTTP_CREATED);
    }

    public function destroyComponent(Request $request, SalaryComponent $component): JsonResponse
    {
        if ($component->is_basic) {
            return response()->json([
                'message' => 'Basic Salary component cannot be deleted.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $inUse = EmployeeSalaryItem::query()->where('salary_component_id', $component->id)->exists();
        if ($inUse) {
            $component->update(['is_active' => false]);
            $this->auditLogger->record('salary_component.deactivated', $component, ['is_active' => true], ['is_active' => false], $request->user()->id, $request);

            return response()->json(['message' => 'Salary component deactivated (preserved on historical salary structures).']);
        }

        $snapshot = $component->toArray();
        $component->delete();
        $this->auditLogger->record('salary_component.deleted', null, $snapshot, null, $request->user()->id, $request);

        return response()->json(['message' => 'Salary component deleted.']);
    }

    public function index(Request $request, Employee $employee): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $canView = $user->hasPermission('salary.view')
            || ($user->employee_id !== null && $user->employee_id === $employee->id);

        if (! $canView) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $structures = $employee->salaryStructures()
            ->with(['items.component:id,code,name,component_type,is_basic', 'preparedBy:id,username,name'])
            ->get();

        return response()->json(['data' => $structures]);
    }

    public function store(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'effective_from' => ['required', 'date'],
            'revision_reason' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.salary_component_id' => ['required', 'integer', 'exists:salary_components,id'],
            'items.*.amount' => ['required', 'numeric', 'min:0'],
        ]);

        $structure = $this->salaryService->assignStructure(
            $employee,
            $validated['effective_from'],
            $validated['items'],
            $validated['revision_reason'] ?? null,
            $request->user(),
        );

        return response()->json(['data' => $structure], Response::HTTP_CREATED);
    }
}
