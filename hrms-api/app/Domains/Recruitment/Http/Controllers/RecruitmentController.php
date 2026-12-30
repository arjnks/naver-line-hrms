<?php

namespace App\Domains\Recruitment\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Services\EmployeeService;
use App\Domains\Recruitment\Models\JobCandidate;
use App\Domains\Recruitment\Models\JobOpening;
use App\Http\Controllers\Controller;
use App\Support\DubaiTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class RecruitmentController extends Controller
{
    public function __construct(
        private readonly EmployeeService $employeeService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function openings(Request $request): JsonResponse
    {
        $query = JobOpening::query()
            ->with(['department:id,code,name', 'designation:id,title'])
            ->withCount('candidates')
            ->orderByDesc('id');

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeOpening(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:job_openings,code'],
            'title' => ['required', 'string', 'max:150'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'employment_type' => ['sometimes', 'string', 'max:40'],
            'headcount' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $opening = JobOpening::query()->create(array_merge($validated, [
            'employment_type' => $validated['employment_type'] ?? 'permanent',
            'headcount' => $validated['headcount'] ?? 1,
            'status' => 'open',
            'created_by' => $request->user()->id,
        ]));

        $this->auditLogger->record('recruitment.opening_created', $opening, null, $opening->toArray(), $request->user()->id, $request);

        return response()->json(['data' => $opening->load(['department:id,code,name', 'designation:id,title'])->loadCount('candidates')], Response::HTTP_CREATED);
    }

    public function updateOpening(Request $request, JobOpening $opening): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:150'],
            'status' => ['sometimes', 'string', Rule::in(['open', 'on_hold', 'closed'])],
            'headcount' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $opening->update($validated);
        $this->auditLogger->record('recruitment.opening_updated', $opening, null, $validated, $request->user()->id, $request);

        return response()->json(['data' => $opening->fresh(['department:id,code,name', 'designation:id,title'])->loadCount('candidates')]);
    }

    public function candidates(Request $request): JsonResponse
    {
        $query = JobCandidate::query()
            ->with([
                'opening:id,code,title,department_id,designation_id',
                'opening.department:id,name',
                'hiredEmployee:id,employee_code,full_name',
            ])
            ->orderByDesc('id');

        if ($openingId = $request->integer('job_opening_id')) {
            $query->where('job_opening_id', $openingId);
        }
        if ($stage = $request->string('stage')->trim()->value()) {
            $query->where('stage', $stage);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 30), 100)));
    }

    public function storeCandidate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'job_opening_id' => ['required', 'integer', 'exists:job_openings,id'],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'current_company' => ['nullable', 'string', 'max:150'],
            'expected_salary_aed' => ['nullable', 'numeric', 'min:0'],
            'interview_notes' => ['nullable', 'string', 'max:2000'],
            'applied_date' => ['nullable', 'date'],
        ]);

        $fullName = trim($validated['full_name']);
        $email = isset($validated['email']) ? trim((string) $validated['email']) : '';
        $phone = isset($validated['phone']) ? trim((string) $validated['phone']) : '';

        $duplicateExists = JobCandidate::query()
            ->where('job_opening_id', $validated['job_opening_id'])
            ->where(function ($q) use ($fullName, $email, $phone) {
                $q->where(function ($nameQ) use ($fullName, $email, $phone) {
                    $nameQ->whereRaw('LOWER(TRIM(full_name)) = ?', [mb_strtolower($fullName)]);
                    if ($email !== '') {
                        $nameQ->whereRaw("LOWER(COALESCE(TRIM(email), '')) = ?", [mb_strtolower($email)]);
                    } elseif ($phone !== '') {
                        $nameQ->whereRaw("COALESCE(TRIM(phone), '') = ?", [$phone]);
                    } else {
                        $nameQ->whereRaw("COALESCE(TRIM(email), '') = ''")
                            ->whereRaw("COALESCE(TRIM(phone), '') = ''");
                    }
                });
                if ($email !== '') {
                    $q->orWhereRaw("LOWER(COALESCE(TRIM(email), '')) = ?", [mb_strtolower($email)]);
                }
            })
            ->exists();

        if ($duplicateExists) {
            return response()->json([
                'message' => "Candidate '{$fullName}' is already added to this job opening.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $candidate = JobCandidate::query()->create(array_merge($validated, [
            'full_name' => $fullName,
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
            'stage' => 'applied',
            'applied_date' => $validated['applied_date'] ?? DubaiTime::todayDate(),
            'created_by' => $request->user()->id,
        ]));

        $this->auditLogger->record('recruitment.candidate_added', $candidate, null, $candidate->toArray(), $request->user()->id, $request);

        return response()->json([
            'data' => $candidate->load(['opening:id,code,title,department_id', 'opening.department:id,name']),
        ], Response::HTTP_CREATED);
    }

    public function updateCandidate(Request $request, JobCandidate $candidate): JsonResponse
    {
        $validated = $request->validate([
            'stage' => ['sometimes', 'string', Rule::in(['applied', 'screening', 'interview', 'offer', 'hired', 'rejected'])],
            'interview_notes' => ['nullable', 'string', 'max:2000'],
            'expected_salary_aed' => ['nullable', 'numeric', 'min:0'],
        ]);

        $candidate->update($validated);
        $this->auditLogger->record('recruitment.candidate_updated', $candidate, null, $validated, $request->user()->id, $request);

        return response()->json([
            'data' => $candidate->fresh(['opening:id,code,title,department_id', 'opening.department:id,name', 'hiredEmployee:id,employee_code,full_name']),
        ]);
    }

    public function hireCandidate(Request $request, JobCandidate $candidate): JsonResponse
    {
        if ($candidate->hired_employee_id !== null) {
            return response()->json([
                'message' => 'This candidate has already been converted to an employee.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validate([
            'employee_code' => ['required', 'string', 'max:30', 'unique:employees,employee_code'],
            'date_of_joining' => ['required', 'date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'biometric_pin' => ['nullable', 'string', 'max:30', 'unique:employees,biometric_pin'],
        ]);

        $opening = $candidate->opening()->firstOrFail();
        $deptId = $validated['department_id'] ?? $opening->department_id;
        $desigId = $validated['designation_id'] ?? $opening->designation_id;
        if (! $desigId) {
            return response()->json([
                'message' => 'A designation is required when onboarding the hired candidate.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $employee = DB::transaction(function () use ($candidate, $opening, $validated, $deptId, $desigId, $request) {
            $emp = $this->employeeService->create([
                'employee_code' => $validated['employee_code'],
                'biometric_pin' => $validated['biometric_pin'] ?? null,
                'full_name' => $candidate->full_name,
                'department_id' => $deptId,
                'designation_id' => $desigId,
                'employment_type' => $opening->employment_type,
                'employment_status' => 'active',
                'date_of_joining' => $validated['date_of_joining'],
                'email' => $candidate->email,
                'phone' => $candidate->phone,
            ], $request->user());

            $candidate->update([
                'stage' => 'hired',
                'hired_employee_id' => $emp->id,
            ]);

            $this->auditLogger->record(
                'recruitment.candidate_hired',
                $candidate,
                null,
                ['hired_employee_id' => $emp->id, 'employee_code' => $emp->employee_code],
                $request->user()->id,
                $request,
            );

            return $emp;
        });

        return response()->json([
            'data' => [
                'candidate' => $candidate->fresh(['opening:id,code,title', 'hiredEmployee:id,employee_code,full_name']),
                'employee' => $employee,
            ],
        ], Response::HTTP_CREATED);
    }
}
