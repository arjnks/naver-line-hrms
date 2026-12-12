<?php

namespace App\Domains\Reporting\Http\Controllers;

use App\Domains\Audit\Models\SystemSetting;
use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Reporting\Services\ReportService;
use App\Http\Controllers\Controller;
use App\Support\DubaiTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function show(Request $request, string $reportKey): Response
    {
        $user = $request->user();
        $report = $this->reportService->build($reportKey, $request, $user);
        $format = strtolower($request->string('format')->trim()->value() ?: 'json');

        $this->auditLogger->record(
            eventType: 'report.accessed',
            newValues: ['report' => $reportKey, 'format' => $format, 'rows' => count($report['rows'])],
            actorUserId: $user->id,
            request: $request,
        );

        if ($format === 'pdf') {
            $logoPath = storage_path('app/branding/logo_new.jpg');
            $logoBase64 = is_file($logoPath) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logoPath)) : null;
            $companySettings = SystemSetting::query()->where('group_key', 'company')->get()->keyBy('setting_key');
            $legalName = (string) ($companySettings->get('legal_name')?->value_json['value']
                ?? $companySettings->get('name')?->value_json['value']
                ?? 'NAVER LINE');
            $companyAddress = (string) ($companySettings->get('address')?->value_json['value']
                ?? $companySettings->get('location')?->value_json['value']
                ?? 'Dubai, UAE');
            $trnVal = $companySettings->get('trn')?->value_json['value'] ?? null;
            $companyTrn = is_string($trnVal) && trim($trnVal) !== '' ? trim($trnVal) : null;

            $pdf = Pdf::loadView('pdf.report-table', [
                'title' => $report['title'],
                'columns' => $report['columns'],
                'rows' => $report['rows'],
                'logoBase64' => $logoBase64,
                'legalName' => $legalName !== '' ? $legalName : 'NAVER LINE',
                'companyAddress' => $companyAddress !== '' ? $companyAddress : 'Dubai, UAE',
                'companyTrn' => $companyTrn,
                'generatedDubai' => DubaiTime::now()->format('Y-m-d H:i:s'),
            ])->setPaper('a4', 'landscape');

            return $pdf->download("naver-line-{$reportKey}.pdf");
        }

        if ($format === 'xlsx') {
            $tmpPath = $this->reportService->generateXlsxTempFile(
                $report['title'],
                $report['columns'],
                $report['rows'],
            );

            return response()
                ->download($tmpPath, "naver-line-{$reportKey}.xlsx", [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])
                ->deleteFileAfterSend(true);
        }

        return response()->json([
            'title' => $report['title'],
            'columns' => $report['columns'],
            'count' => count($report['rows']),
            'data' => $report['rows'],
        ]);
    }
}
