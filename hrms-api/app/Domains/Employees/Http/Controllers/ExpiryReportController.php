<?php

namespace App\Domains\Employees\Http\Controllers;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Models\DocumentExpiryAlert;
use App\Domains\Employees\Services\ExpiryAlertService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpiryReportController extends Controller
{
    public function __construct(
        private readonly ExpiryAlertService $expiryAlertService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $type = $request->string('type')->trim()->value() ?: 'all';
        $daysAhead = $request->has('days_ahead') ? $request->integer('days_ahead') : 90;
        $departmentId = $request->integer('department_id') ?: null;

        $report = $this->expiryAlertService->collectExpiries($type, $daysAhead, $departmentId);

        return response()->json([
            'as_of_dubai_date' => $report['as_of_dubai_date'],
            'days_ahead' => $report['days_ahead'],
            'count' => count($report['rows']),
            'data' => $report['rows'],
        ]);
    }

    public function alerts(Request $request): JsonResponse
    {
        $status = $request->string('status')->trim()->value();

        $query = DocumentExpiryAlert::query()
            ->with('employee:id,employee_code,full_name,department_id', 'employee.department:id,name', 'acknowledgedBy:id,username,name')
            ->orderByRaw("CASE WHEN status = 'unread' THEN 0 ELSE 1 END")
            ->orderBy('days_remaining')
            ->orderByDesc('id');

        if ($status !== '') {
            $query->where('status', $status);
        }

        return response()->json([
            'unread_count' => DocumentExpiryAlert::query()->where('status', 'unread')->count(),
            'data' => $query->limit(100)->get(),
        ]);
    }

    public function scanAlerts(Request $request): JsonResponse
    {
        $result = $this->expiryAlertService->scanAndDispatch($request->user());

        return response()->json(['data' => $result]);
    }

    public function acknowledgeAlert(Request $request, DocumentExpiryAlert $alert): JsonResponse
    {
        if ($alert->status !== 'acknowledged') {
            $alert->update([
                'status' => 'acknowledged',
                'acknowledged_by' => $request->user()->id,
                'acknowledged_at' => now('UTC'),
            ]);

            $this->auditLogger->record('expiry_alert.acknowledged', $alert, null, ['status' => 'acknowledged'], $request->user()->id, $request);
        }

        return response()->json([
            'data' => $alert->fresh(['employee:id,employee_code,full_name', 'acknowledgedBy:id,username,name']),
        ]);
    }
}
