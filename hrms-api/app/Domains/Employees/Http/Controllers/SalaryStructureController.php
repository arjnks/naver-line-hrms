<?php

namespace App\Domains\Employees\Http\Controllers;

use App\Domains\Employees\Models\SalaryComponent;
use App\Domains\Employees\Services\SalaryStructureService;
use App\Domains\Organization\Models\Employee;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SalaryStructureController extends Controller
{
    public function __construct(private readonly SalaryStructureService $salaryService) {}

    public function components(): JsonResponse
    {
        $components = SalaryComponent::query()
            ->where('is_active', true)
            ->orderByDesc('is_basic')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $components]);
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
