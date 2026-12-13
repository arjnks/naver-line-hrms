<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Audit\Models\SystemSetting;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Payroll\Models\Bonus;
use App\Domains\Payroll\Models\OvertimeRecord;
use App\Domains\Payroll\Models\PayrollAdjustment;
use App\Domains\Payroll\Models\PayrollPolicy;
use App\Domains\Payroll\Models\PayrollRecord;
use App\Domains\Payroll\Models\PayrollRun;
use App\Domains\Payroll\Services\PayrollService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollService $payrollService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function policies(): JsonResponse
    {
        return response()->json(['data' => PayrollPolicy::query()->orderBy('id')->get()]);
    }

    public function storePolicy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:payroll_policies,name'],
            'daily_rate_basis' => ['required', 'string', Rule::in(['calendar_days', 'fixed_days'])],
            'fixed_days_divisor' => ['sometimes', 'numeric', 'min:1', 'max:31'],
            'overtime_base' => ['required', 'string', Rule::in(['basic_salary', 'gross_salary'])],
            'overtime_monthly_hours' => ['required', 'numeric', 'min:1', 'max:400'],
            'overtime_rate_multiplier' => ['required', 'numeric', 'min:1', 'max:5'],
            'unpaid_leave_deduction_basis' => ['required', 'string', Rule::in(['gross_daily', 'basic_daily'])],
            'absent_deduction_basis' => ['required', 'string', Rule::in(['gross_daily', 'basic_daily', 'none'])],
            'prorate_mid_month' => ['sometimes', 'boolean'],
            'is_confirmed_by_client' => ['sometimes', 'boolean'],
        ]);

        $policy = PayrollPolicy::query()->create($validated);
        $this->auditLogger->record('payroll_policy.created', $policy, null, $policy->toArray(), request: $request);

        return response()->json(['data' => $policy], Response::HTTP_CREATED);
    }

    public function overtimeList(Request $request): JsonResponse
    {
        $query = OvertimeRecord::query()->with(['employee:id,employee_code,full_name', 'approvedBy:id,username,name'])->orderByDesc('work_date');
        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function storeOvertime(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'work_date' => ['required', 'date'],
            'approved_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'rate_multiplier' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $ot = OvertimeRecord::query()->create([
            'employee_id' => $validated['employee_id'],
            'work_date' => $validated['work_date'],
            'raw_minutes' => $validated['approved_minutes'],
            'approved_minutes' => $validated['approved_minutes'],
            'rate_multiplier' => $validated['rate_multiplier'] ?? null,
            'source' => 'manual_adjustment',
            'status' => 'pending',
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->auditLogger->record('overtime.created', $ot, null, $ot->toArray(), request: $request);

        return response()->json(['data' => $ot->load('employee:id,employee_code,full_name')], Response::HTTP_CREATED);
    }

    public function approveOvertime(Request $request, OvertimeRecord $overtime): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['approved', 'rejected'])],
            'approved_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
        ]);

        $overtime->update([
            'status' => $validated['decision'],
            'approved_minutes' => $validated['approved_minutes'] ?? $overtime->approved_minutes,
            'approved_by' => $request->user()->id,
        ]);

        $this->auditLogger->record('overtime.reviewed', $overtime, null, ['status' => $overtime->status], request: $request);

        return response()->json(['data' => $overtime->fresh('employee:id,employee_code,full_name')]);
    }

    public function syncAttendanceOvertime(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $summary = $this->payrollService->syncAttendanceOvertime(
            (int) $validated['year'],
            (int) $validated['month'],
            $request->user(),
        );

        return response()->json(['data' => $summary]);
    }

    public function approvePendingOvertime(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $count = $this->payrollService->approvePendingOvertime(
            (int) $validated['year'],
            (int) $validated['month'],
            $request->user(),
        );

        return response()->json(['data' => ['approved_count' => $count]]);
    }

    public function adjustments(Request $request): JsonResponse
    {
        $query = PayrollAdjustment::query()
            ->with(['employee:id,employee_code,full_name', 'createdBy:id,username,name', 'approvedBy:id,username,name'])
            ->orderByDesc('id');

        if ($year = $request->integer('year')) {
            $query->where('period_year', $year);
        }
        if ($month = $request->integer('month')) {
            $query->where('period_month', $month);
        }
        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function storeAdjustment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'period_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'period_month' => ['required', 'integer', 'min:1', 'max:12'],
            'adjustment_type' => ['required', 'string', Rule::in(['earning', 'deduction'])],
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $adjustment = PayrollAdjustment::query()->create(array_merge($validated, [
            'status' => 'pending',
            'created_by' => $request->user()->id,
        ]));

        $this->auditLogger->record('payroll_adjustment.created', $adjustment, null, $adjustment->toArray(), request: $request);

        return response()->json([
            'data' => $adjustment->load(['employee:id,employee_code,full_name', 'createdBy:id,username,name']),
        ], Response::HTTP_CREATED);
    }

    public function reviewAdjustment(Request $request, PayrollAdjustment $adjustment): JsonResponse
    {
        if ($adjustment->status === 'applied') {
            return response()->json([
                'message' => 'Applied adjustments cannot be modified after payroll finalization.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['approved', 'cancelled'])],
        ]);

        $adjustment->update([
            'status' => $validated['decision'],
            'approved_by' => $request->user()->id,
        ]);

        $this->auditLogger->record('payroll_adjustment.reviewed', $adjustment, null, ['status' => $adjustment->status], request: $request);

        return response()->json([
            'data' => $adjustment->fresh(['employee:id,employee_code,full_name', 'createdBy:id,username,name', 'approvedBy:id,username,name']),
        ]);
    }

    public function bonuses(Request $request): JsonResponse
    {
        $query = Bonus::query()->with(['employee:id,employee_code,full_name', 'approvedBy:id,username,name'])->orderByDesc('id');
        if ($year = $request->integer('year')) {
            $query->where('period_year', $year);
        }
        if ($month = $request->integer('month')) {
            $query->where('period_month', $month);
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 100)));
    }

    public function storeBonus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'period_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'period_month' => ['required', 'integer', 'min:1', 'max:12'],
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $bonus = Bonus::query()->create(array_merge($validated, ['status' => 'pending']));
        $this->auditLogger->record('bonus.created', $bonus, null, $bonus->toArray(), request: $request);

        return response()->json(['data' => $bonus->load('employee:id,employee_code,full_name')], Response::HTTP_CREATED);
    }

    public function approveBonus(Request $request, Bonus $bonus): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(['approved', 'cancelled'])],
        ]);

        $bonus->update([
            'status' => $validated['decision'],
            'approved_by' => $request->user()->id,
        ]);

        $this->auditLogger->record('bonus.reviewed', $bonus, null, ['status' => $bonus->status], request: $request);

        return response()->json(['data' => $bonus->fresh('employee:id,employee_code,full_name')]);
    }

    public function runs(): JsonResponse
    {
        $runs = PayrollRun::query()
            ->with(['policy:id,name,is_confirmed_by_client', 'preparedBy:id,username,name'])
            ->withCount('records')
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $runs]);
    }

    public function showRun(PayrollRun $run): JsonResponse
    {
        return response()->json([
            'data' => $run->load([
                'policy',
                'preparedBy:id,username,name',
                'records.lines',
                'approvals.actedBy:id,username,name',
            ]),
        ]);
    }

    public function storeRun(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'period_month' => ['required', 'integer', 'min:1', 'max:12'],
            'cutoff_date' => ['required', 'date'],
            'payroll_policy_id' => ['required', 'integer', 'exists:payroll_policies,id'],
            'run_type' => ['sometimes', 'string', Rule::in(['regular', 'adjustment'])],
            'parent_payroll_run_id' => ['nullable', 'integer', 'exists:payroll_runs,id'],
        ]);

        $policy = PayrollPolicy::query()->findOrFail($validated['payroll_policy_id']);
        $run = $this->payrollService->createRun(
            $validated['period_year'],
            $validated['period_month'],
            $validated['cutoff_date'],
            $policy,
            $validated['run_type'] ?? 'regular',
            $validated['parent_payroll_run_id'] ?? null,
            $request->user(),
        );

        return response()->json(['data' => $run], Response::HTTP_CREATED);
    }

    public function calculateRun(Request $request, PayrollRun $run): JsonResponse
    {
        $updated = $this->payrollService->calculateRun($run, $request->user());

        return response()->json(['data' => $updated]);
    }

    public function destroyRun(Request $request, PayrollRun $run): JsonResponse
    {
        if ($run->status !== 'draft') {
            return response()->json([
                'message' => 'Only draft payroll runs can be deleted.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $snapshot = $run->toArray();
        $run->approvals()->delete();
        $run->delete();
        $this->auditLogger->record('payroll.run_deleted', null, $snapshot, null, $request->user()->id, $request);

        return response()->json(['message' => 'Draft payroll run deleted.']);
    }

    public function transitionRun(Request $request, PayrollRun $run): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['review', 'approve', 'finalize', 'reject'])],
            'comments' => ['nullable', 'string', 'max:500'],
        ]);

        $action = $validated['action'];
        if (in_array($action, ['approve', 'reject'], true) && ! $user->hasPermission('payroll.approve')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if (in_array($action, ['review', 'finalize'], true) && ! $user->hasPermission('payroll.prepare') && ! $user->hasPermission('payroll.approve')) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->payrollService->transitionStage($run, $action, $validated['comments'] ?? null, $user);

        return response()->json(['data' => $updated]);
    }

    public function myPayslips(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->employee_id) {
            return response()->json(['data' => []]);
        }

        $records = PayrollRecord::query()
            ->with(['payrollRun:id,period_year,period_month,status,finalized_at', 'lines'])
            ->where('employee_id', $user->employee_id)
            ->whereHas('payrollRun', fn ($q) => $q->whereIn('status', ['approved', 'finalized']))
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $records]);
    }

    public function downloadPayslip(Request $request, PayrollRecord $record): Response
    {
        /** @var User $user */
        $user = $request->user();

        $record->load(['payrollRun', 'lines']);

        $isPayrollViewer = $user->hasPermission('payroll.view_summary');
        $isOwnApprovedPayslip = $user->employee_id !== null
            && (int) $user->employee_id === (int) $record->employee_id
            && in_array($record->payrollRun?->status, ['approved', 'finalized'], true);

        if (! $isPayrollViewer && ! $isOwnApprovedPayslip) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }
        $branding = $this->brandingContext();

        $this->auditLogger->record('payslip.downloaded', $record, null, ['employee_id' => $record->employee_id], $user->id, $request);

        $pdf = Pdf::loadView('pdf.payslip', array_merge([
            'record' => $record,
            'run' => $record->payrollRun,
        ], $branding));

        $filename = sprintf('payslip-%s-%04d-%02d.pdf', $record->employee_code_snap, $record->payrollRun->period_year, $record->payrollRun->period_month);

        return $pdf->download($filename);
    }

    public function downloadAllPayslipsZip(Request $request, PayrollRun $run): BinaryFileResponse|JsonResponse
    {
        $run->load('records.lines');
        if ($run->records->isEmpty()) {
            return response()->json([
                'message' => 'No calculated payslip records found for this payroll run.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $tmpBase = tempnam(sys_get_temp_dir(), 'hrms_payslips_');
        if ($tmpBase === false) {
            return response()->json(['message' => 'Unable to allocate temporary ZIP file.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $zipPath = $tmpBase.'.zip';
        @unlink($tmpBase);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return response()->json(['message' => 'Unable to initialize ZIP archive.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $branding = $this->brandingContext();
        foreach ($run->records as $record) {
            $pdfBytes = Pdf::loadView('pdf.payslip', array_merge([
                'record' => $record,
                'run' => $run,
            ], $branding))->output();

            $entryName = sprintf(
                'payslip-%s-%04d-%02d.pdf',
                $record->employee_code_snap,
                $run->period_year,
                $run->period_month,
            );
            $zip->addFromString($entryName, $pdfBytes);
        }

        $zip->close();

        $this->auditLogger->record(
            'payroll.payslips_zip_downloaded',
            $run,
            null,
            ['record_count' => $run->records->count()],
            $request->user()->id,
            $request,
        );

        $downloadName = sprintf('naver-line-payslips-%04d-%02d.zip', $run->period_year, $run->period_month);

        return response()
            ->download($zipPath, $downloadName, ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }

    /**
     * @return array{logoBase64: ?string, legalName: string, companyAddress: string, companyTrn: ?string}
     */
    private function brandingContext(): array
    {
        $logoPath = storage_path('app/branding/logo_new.jpg');
        $logoBase64 = is_file($logoPath)
            ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logoPath))
            : null;

        $companySettings = SystemSetting::query()
            ->where('group_key', 'company')
            ->get()
            ->keyBy('setting_key');

        $legalName = (string) ($companySettings->get('legal_name')?->value_json['value']
            ?? $companySettings->get('name')?->value_json['value']
            ?? 'NAVER LINE');
        $address = (string) ($companySettings->get('address')?->value_json['value']
            ?? $companySettings->get('location')?->value_json['value']
            ?? 'Dubai, UAE');
        $trn = $companySettings->get('trn')?->value_json['value'] ?? null;

        return [
            'logoBase64' => $logoBase64,
            'legalName' => $legalName !== '' ? $legalName : 'NAVER LINE',
            'companyAddress' => $address !== '' ? $address : 'Dubai, UAE',
            'companyTrn' => is_string($trn) && trim($trn) !== '' ? trim($trn) : null,
        ];
    }

    public function bankTransferExport(Request $request, PayrollRun $run): StreamedResponse|JsonResponse
    {
        if (! in_array($run->status, ['approved', 'finalized'], true)) {
            return response()->json([
                'message' => 'Bank transfer file can only be exported for approved or finalized payroll runs.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $run->load('records');
        $this->auditLogger->record('payroll.bank_file_exported', $run, null, ['record_count' => $run->records->count()], $request->user()->id, $request);

        $filename = sprintf('naver-line-bank-transfer-%04d-%02d-GENERIC.csv', $run->period_year, $run->period_month);

        return response()->streamDownload(function () use ($run) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['# FORMAT_NOTE: GENERIC_NON_WPS_TEMPLATE_PENDING_CLIENT_BANK_SPEC']);
            fputcsv($out, ['Employee Code', 'Employee Name', 'Bank Name', 'IBAN', 'Currency', 'Net Salary', 'Payment Reference']);

            foreach ($run->records as $rec) {
                fputcsv($out, [
                    $rec->employee_code_snap,
                    $rec->employee_name_snap,
                    $rec->bank_name_snap ?? '',
                    $rec->iban_snap ?? '',
                    config('hrms.currency', 'AED'),
                    $rec->net_salary,
                    sprintf('SAL-%04d%02d-%s', $run->period_year, $run->period_month, $rec->employee_code_snap),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
