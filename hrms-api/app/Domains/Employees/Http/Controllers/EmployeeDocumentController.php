<?php

namespace App\Domains\Employees\Http\Controllers;

use App\Domains\Employees\Models\EmployeeDocument;
use App\Domains\Employees\Services\EmployeeDocumentService;
use App\Domains\Organization\Models\Employee;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeDocumentController extends Controller
{
    public function __construct(private readonly EmployeeDocumentService $documentService) {}

    public function index(Request $request, Employee $employee): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->canAccessDocuments($user, $employee)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $query = $employee->documents()->with('uploadedBy:id,username,name');

        if (! $request->boolean('include_history', false)) {
            $query->where('is_current', true);
        }

        if ($category = $request->string('category')->trim()->value()) {
            $query->where('category', $category);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(EmployeeDocument::CATEGORIES)],
            'title' => ['required', 'string', 'max:160'],
            'expiry_date' => ['nullable', 'date'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:10240'],
        ]);

        $doc = $this->documentService->upload(
            $employee,
            $request->file('file'),
            $validated,
            $request->user(),
        );

        return response()->json(['data' => $doc], Response::HTTP_CREATED);
    }

    public function replace(Request $request, Employee $employee, EmployeeDocument $document): JsonResponse
    {
        if ($document->employee_id !== $employee->id) {
            return response()->json(['message' => 'Document does not belong to this employee.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'category' => ['sometimes', 'string', Rule::in(EmployeeDocument::CATEGORIES)],
            'title' => ['sometimes', 'string', 'max:160'],
            'expiry_date' => ['nullable', 'date'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:10240'],
        ]);

        $doc = $this->documentService->replace(
            $employee,
            $document,
            $request->file('file'),
            $validated,
            $request->user(),
        );

        return response()->json(['data' => $doc], Response::HTTP_CREATED);
    }

    public function download(Request $request, Employee $employee, EmployeeDocument $document): StreamedResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($document->employee_id !== $employee->id) {
            return response()->json(['message' => 'Document does not belong to this employee.'], Response::HTTP_NOT_FOUND);
        }

        if (! $this->canAccessDocuments($user, $employee)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        return $this->documentService->download($document, $user);
    }

    private function canAccessDocuments(User $user, Employee $employee): bool
    {
        if ($user->hasPermission('documents.view_all')) {
            return true;
        }

        return $user->hasPermission('documents.view_own') && $user->employee_id === $employee->id;
    }
}
