<?php

namespace App\Domains\Employees\Services;

use App\Domains\Audit\Services\AuditLogger;
use App\Domains\Employees\Models\DocumentExpiryAlert;
use App\Domains\Employees\Models\EmployeeDocument;
use App\Domains\Identity\Models\Role;
use App\Domains\Organization\Models\Employee;
use App\Models\User;
use App\Support\DubaiTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

class ExpiryAlertService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Collect upcoming or already expired IDs, visas, passports, and vault documents.
     *
     * @return array{as_of_dubai_date: string, days_ahead: int, rows: list<array<string, mixed>>}
     */
    public function collectExpiries(string $type = 'all', int $daysAhead = 90, ?int $departmentId = null): array
    {
        $today = CarbonImmutable::parse(DubaiTime::todayDate(), DubaiTime::timezone())->startOfDay();
        $cutoff = $daysAhead < 0 ? $today->subDay() : $today->addDays($daysAhead);
        $rows = [];

        $empQuery = Employee::query()
            ->with('department:id,code,name')
            ->where('employment_status', 'active')
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId));

        foreach ($empQuery->get() as $emp) {
            $profileExpiries = [
                'passport' => ['number' => $emp->passport_number, 'date' => $emp->passport_expiry],
                'visa' => ['number' => $emp->visa_type, 'date' => $emp->visa_expiry],
                'emirates_id' => ['number' => $emp->emirates_id_number, 'date' => $emp->emirates_id_expiry],
            ];

            foreach ($profileExpiries as $itemType => $info) {
                if ($type !== 'all' && $type !== $itemType) {
                    continue;
                }
                if (! $info['date']) {
                    continue;
                }

                $expDate = CarbonImmutable::parse($info['date']->toDateString(), DubaiTime::timezone())->startOfDay();
                if ($expDate->lte($cutoff)) {
                    $rows[] = [
                        'source' => 'profile',
                        'item_type' => $itemType,
                        'reference' => $info['number'],
                        'employee_id' => $emp->id,
                        'employee_code' => $emp->employee_code,
                        'full_name' => $emp->full_name,
                        'department' => $emp->department?->name,
                        'expiry_date' => $expDate->toDateString(),
                        'days_remaining' => (int) $today->diffInDays($expDate, false),
                        'status' => $expDate->lt($today) ? 'expired' : 'expiring_soon',
                    ];
                }
            }
        }

        if ($type === 'all' || $type === 'document') {
            $docQuery = EmployeeDocument::query()
                ->with('employee.department:id,code,name')
                ->where('is_current', true)
                ->whereNotNull('expiry_date')
                ->whereDate('expiry_date', '<=', $cutoff->toDateString())
                ->whereHas('employee', function ($q) use ($departmentId) {
                    $q->where('employment_status', 'active');
                    if ($departmentId) {
                        $q->where('department_id', $departmentId);
                    }
                });

            foreach ($docQuery->get() as $doc) {
                $expDate = CarbonImmutable::parse($doc->expiry_date->toDateString(), DubaiTime::timezone())->startOfDay();
                $rows[] = [
                    'source' => 'document_vault',
                    'item_type' => $doc->category,
                    'reference' => $doc->title,
                    'employee_id' => $doc->employee_id,
                    'employee_code' => $doc->employee?->employee_code,
                    'full_name' => $doc->employee?->full_name,
                    'department' => $doc->employee?->department?->name,
                    'expiry_date' => $expDate->toDateString(),
                    'days_remaining' => (int) $today->diffInDays($expDate, false),
                    'status' => $expDate->lt($today) ? 'expired' : 'expiring_soon',
                ];
            }
        }

        usort($rows, fn ($a, $b) => strcmp($a['expiry_date'], $b['expiry_date']));

        return [
            'as_of_dubai_date' => $today->toDateString(),
            'days_ahead' => $daysAhead,
            'rows' => $rows,
        ];
    }

    /**
     * Evaluate expiry thresholds (90, 60, 30, 7, 0 days) and create non-duplicate alerts.
     *
     * @return array{scanned_items: int, alerts_created: int, emailed_recipients: int}
     */
    public function scanAndDispatch(?User $actor = null): array
    {
        $report = $this->collectExpiries('all', 90);
        $thresholds = [0, 7, 30, 60, 90];
        $createdAlerts = [];

        foreach ($report['rows'] as $row) {
            $daysRem = (int) $row['days_remaining'];
            $crossedThreshold = null;

            foreach ($thresholds as $t) {
                if ($daysRem <= $t) {
                    $crossedThreshold = $t;
                    break;
                }
            }

            if ($crossedThreshold === null) {
                continue;
            }

            $exists = DocumentExpiryAlert::query()
                ->where('employee_id', $row['employee_id'])
                ->where('source', $row['source'])
                ->where('item_type', $row['item_type'])
                ->whereDate('expiry_date', $row['expiry_date'])
                ->where('threshold_days', $crossedThreshold)
                ->exists();

            if ($exists) {
                continue;
            }

            $alert = DocumentExpiryAlert::query()->create([
                'employee_id' => $row['employee_id'],
                'source' => $row['source'],
                'item_type' => $row['item_type'],
                'reference' => $row['reference'],
                'expiry_date' => $row['expiry_date'],
                'threshold_days' => $crossedThreshold,
                'days_remaining' => $daysRem,
                'status' => 'unread',
                'notified_at' => now('UTC'),
            ]);

            $createdAlerts[] = $alert;
        }

        $emailed = 0;
        if ($createdAlerts !== []) {
            $recipients = User::query()
                ->where('is_active', true)
                ->whereHas('role', fn ($q) => $q->whereIn('name', [Role::ADMIN, Role::HR_MANAGER]))
                ->pluck('email')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($recipients !== []) {
                $lines = array_map(
                    fn (DocumentExpiryAlert $a) => sprintf(
                        '- Emp #%d | %s (%s) | Expiry: %s (%d days remaining)',
                        $a->employee_id,
                        strtoupper($a->item_type),
                        $a->reference ?? '-',
                        $a->expiry_date->toDateString(),
                        $a->days_remaining
                    ),
                    $createdAlerts
                );

                $tz = config('hrms.timezone', 'Asia/Dubai');
                $body = "NAVER LINE HRMS Automated Document Expiry Alerts ({$report['as_of_dubai_date']} {$tz}):\n\n".implode("\n", $lines);

                try {
                    Mail::raw($body, function ($message) use ($recipients) {
                        $message->to($recipients)->subject('NAVER LINE HRMS: Document & Visa Expiry Alert');
                    });
                    $emailed = count($recipients);
                } catch (\Throwable) {
                    // Mail transport failures must not block in-app alert persistence
                }
            }
        }

        $this->auditLogger->record(
            eventType: 'expiry_alerts.scanned',
            newValues: [
                'scanned_items' => count($report['rows']),
                'alerts_created' => count($createdAlerts),
                'emailed_recipients' => $emailed,
            ],
            actorUserId: $actor?->id,
        );

        return [
            'scanned_items' => count($report['rows']),
            'alerts_created' => count($createdAlerts),
            'emailed_recipients' => $emailed,
        ];
    }
}
