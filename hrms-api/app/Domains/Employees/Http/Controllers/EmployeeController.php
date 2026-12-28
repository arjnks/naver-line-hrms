<?php

namespace App\Domains\Employees\Http\Controllers;

use App\Domains\Employees\Services\EmployeeService;
use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Employee;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class EmployeeController extends Controller
{
    public function __construct(private readonly EmployeeService $employeeService) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Employee::query()
            ->with([
                'department:id,code,name',
                'designation:id,title',
                'reportingManager:id,employee_code,full_name',
            ])
            ->orderBy('employee_code');

        if ($user->hasPermission('employees.view_all')) {
            // Full directory access (still zero salary data)
        } elseif ($user->hasPermission('employees.view_team')) {
            $query->where(function ($q) use ($user) {
                $q->where('reporting_manager_id', $user->employee_id ?? -1);
                if ($user->employee_id) {
                    $q->orWhere('id', $user->employee_id);
                }
            });
        } elseif ($user->hasPermission('employees.view_own')) {
            $query->where('id', $user->employee_id ?? -1);
        } else {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if ($search = $request->string('search')->trim()->value()) {
            $needle = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($needle) {
                $q->whereRaw('LOWER(employee_code) LIKE ?', [$needle])
                    ->orWhereRaw("LOWER(COALESCE(biometric_pin, '')) LIKE ?", [$needle])
                    ->orWhereRaw('LOWER(full_name) LIKE ?', [$needle])
                    ->orWhereRaw("LOWER(COALESCE(email, '')) LIKE ?", [$needle])
                    ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$needle]);
            });
        }

        if ($departmentId = $request->integer('department_id')) {
            $query->where('department_id', $departmentId);
        }

        if ($designationId = $request->integer('designation_id')) {
            $query->where('designation_id', $designationId);
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('employment_status', $status);
        }

        if ($empType = $request->string('employment_type')->trim()->value()) {
            $query->where('employment_type', $empType);
        }

        if ($request->boolean('unlinked_only')) {
            $query->whereDoesntHave('user');
        }

        return response()->json($query->paginate(min($request->integer('per_page', 15), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_code' => ['required', 'string', 'max:40', 'unique:employees,employee_code'],
            'biometric_pin' => ['nullable', 'string', 'max:40', $this->uniqueBiometricPinRule()],
            'full_name' => ['required', 'string', 'max:150'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'designation_id' => ['required', 'integer', 'exists:designations,id'],
            'reporting_manager_id' => ['nullable', 'integer', 'exists:employees,id'],
            'employment_type' => ['sometimes', 'string', 'max:40'],
            'employment_status' => ['sometimes', 'string', Rule::in(['active', 'resigned', 'terminated'])],
            'date_of_joining' => ['required', 'date'],
            'passport_number' => ['nullable', 'string', 'max:60'],
            'passport_expiry' => ['nullable', 'date'],
            'visa_type' => ['nullable', 'string', 'max:60'],
            'visa_expiry' => ['nullable', 'date'],
            'emirates_id_number' => ['nullable', 'string', 'max:60'],
            'emirates_id_expiry' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'residential_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'iban' => ['nullable', 'string', 'max:50'],
        ]);

        $employee = $this->employeeService->create($validated, $request->user());

        return response()->json(['data' => $employee], Response::HTTP_CREATED);
    }

    public function show(Request $request, Employee $employee): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->canViewEmployee($user, $employee)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $employee->load([
            'department:id,code,name',
            'designation:id,title',
            'reportingManager:id,employee_code,full_name',
            'user:id,employee_id,username,is_active,role_id',
            'employmentHistory.department:id,name',
            'employmentHistory.designation:id,title',
            'employmentHistory.reportingManager:id,employee_code,full_name',
            'employmentHistory.changedBy:id,username,name',
        ]);

        return response()->json(['data' => $employee]);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        if ($request->has('employee_code') && is_string($request->input('employee_code'))) {
            $request->merge(['employee_code' => trim($request->input('employee_code'))]);
        }

        $validated = $request->validate([
            'employee_code' => ['sometimes', 'required', 'string', 'max:40', $this->uniqueEmployeeCodeRule($employee->id)],
            'biometric_pin' => ['nullable', 'string', 'max:40', $this->uniqueBiometricPinRule($employee->id)],
            'full_name' => ['sometimes', 'string', 'max:150'],
            'department_id' => ['sometimes', 'integer', 'exists:departments,id'],
            'designation_id' => ['sometimes', 'integer', 'exists:designations,id'],
            'reporting_manager_id' => ['nullable', 'integer', 'exists:employees,id'],
            'employment_type' => ['sometimes', 'string', 'max:40'],
            'date_of_joining' => ['sometimes', 'required', 'date'],
            'passport_number' => ['nullable', 'string', 'max:60'],
            'passport_expiry' => ['nullable', 'date'],
            'visa_type' => ['nullable', 'string', 'max:60'],
            'visa_expiry' => ['nullable', 'date'],
            'emirates_id_number' => ['nullable', 'string', 'max:60'],
            'emirates_id_expiry' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'residential_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'iban' => ['nullable', 'string', 'max:50'],
            'effective_from' => ['nullable', 'date'],
            'change_notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (array_key_exists('date_of_joining', $validated)) {
            $incomingDoj = CarbonImmutable::parse((string) $validated['date_of_joining'])->toDateString();
            $currentDoj = $employee->date_of_joining?->toDateString();
            if ($incomingDoj !== $currentDoj) {
                if (! $request->user()->isRole(Role::ADMIN)) {
                    return response()->json([
                        'message' => 'Only an Admin can edit an employee date of joining.',
                    ], Response::HTTP_FORBIDDEN);
                }
                $validated['date_of_joining'] = $incomingDoj;
            } else {
                unset($validated['date_of_joining']);
            }
        }

        $effectiveFrom = $validated['effective_from'] ?? null;
        $notes = $validated['change_notes'] ?? null;
        unset($validated['effective_from'], $validated['change_notes']);

        $updated = $this->employeeService->update($employee, $validated, $request->user(), $effectiveFrom, $notes);

        return response()->json(['data' => $updated]);
    }

    public function changeStatus(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'employment_status' => ['required', 'string', Rule::in(['active', 'resigned', 'terminated'])],
            'last_working_day' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->employeeService->changeStatus(
            $employee,
            $validated['employment_status'],
            $validated['last_working_day'] ?? null,
            $validated['notes'] ?? null,
            $request->user(),
        );

        return response()->json(['data' => $updated]);
    }

    public function importCsv(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $result = $this->employeeService->importCsv($request->file('file'), $request->user());

        return response()->json(['data' => $result], Response::HTTP_CREATED);
    }

    private function canViewEmployee(User $user, Employee $employee): bool
    {
        if ($user->hasPermission('employees.view_all')) {
            return true;
        }

        if ($user->hasPermission('employees.view_team') && $user->employee_id) {
            if ($employee->id === $user->employee_id || $employee->reporting_manager_id === $user->employee_id) {
                return true;
            }
        }

        return $user->hasPermission('employees.view_own') && $user->employee_id === $employee->id;
    }

    private function uniqueEmployeeCodeRule(?int $ignoreId = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId): void {
            $code = trim((string) ($value ?? ''));
            if ($code === '') {
                return;
            }

            $existing = Employee::query()
                ->where('employee_code', $code)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->first(['id', 'employee_code', 'full_name']);

            if ($existing) {
                $fail("Employee ID '{$code}' is already assigned to {$existing->full_name}.");
            }
        };
    }

    private function uniqueBiometricPinRule(?int $ignoreId = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId): void {
            $pin = trim((string) ($value ?? ''));
            if ($pin === '') {
                return;
            }

            $existing = Employee::query()
                ->where('biometric_pin', $pin)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->first(['id', 'employee_code', 'full_name']);

            if ($existing) {
                $fail("BioTime PIN '{$pin}' is already assigned to {$existing->employee_code} ({$existing->full_name}).");
            }
        };
    }
}
