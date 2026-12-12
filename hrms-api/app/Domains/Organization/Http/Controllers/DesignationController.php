<?php

namespace App\Domains\Organization\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Organization\Models\Designation;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class DesignationController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(Request $request): JsonResponse
    {
        $query = Designation::query()->with('department:id,code,name')->orderBy('title');

        if ($departmentId = $request->integer('department_id')) {
            $query->where('department_id', $departmentId);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'title' => [
                'required',
                'string',
                'max:120',
                Rule::unique('designations', 'title')->where(
                    fn ($q) => $q->where('department_id', $request->input('department_id')),
                ),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $designation = Designation::query()->create([
            'department_id' => $validated['department_id'] ?? null,
            'title' => $validated['title'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $this->auditLogger->record('designation.created', $designation, null, $designation->toArray(), request: $request);

        return response()->json(['data' => $designation->load('department:id,code,name')], Response::HTTP_CREATED);
    }

    public function update(Request $request, Designation $designation): JsonResponse
    {
        $validated = $request->validate([
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'title' => [
                'sometimes',
                'string',
                'max:120',
                Rule::unique('designations', 'title')
                    ->where(fn ($q) => $q->where('department_id', $request->input('department_id', $designation->department_id)))
                    ->ignore($designation->id),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $oldValues = $designation->only(['department_id', 'title', 'is_active']);
        $designation->update($validated);

        $this->auditLogger->record(
            'designation.updated',
            $designation,
            $oldValues,
            $designation->only(['department_id', 'title', 'is_active']),
            request: $request,
        );

        return response()->json(['data' => $designation->load('department:id,code,name')]);
    }
}
