<?php

namespace App\Domains\Organization\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Organization\Models\Department;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class DepartmentController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(): JsonResponse
    {
        $departments = Department::query()
            ->with('designations:id,department_id,title,is_active')
            ->withCount('employees')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $departments]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash', 'unique:departments,code'],
            'name' => ['required', 'string', 'max:120', 'unique:departments,name'],
            'legacy_category' => ['nullable', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $department = Department::query()->create([
            'code' => strtoupper($validated['code']),
            'name' => $validated['name'],
            'legacy_category' => $validated['legacy_category'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $this->auditLogger->record('department.created', $department, null, $department->toArray(), request: $request);

        return response()->json(['data' => $department], Response::HTTP_CREATED);
    }

    public function update(Request $request, Department $department): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', 'alpha_dash', Rule::unique('departments', 'code')->ignore($department->id)],
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('departments', 'name')->ignore($department->id)],
            'legacy_category' => ['nullable', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['code'])) {
            $validated['code'] = strtoupper($validated['code']);
        }

        $oldValues = $department->only(['code', 'name', 'legacy_category', 'is_active']);
        $department->update($validated);

        $this->auditLogger->record(
            'department.updated',
            $department,
            $oldValues,
            $department->only(['code', 'name', 'legacy_category', 'is_active']),
            request: $request,
        );

        return response()->json(['data' => $department]);
    }
}
