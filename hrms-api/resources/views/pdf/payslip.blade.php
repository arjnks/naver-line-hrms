<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payslip - {{ $record->employee_code_snap }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1E293B; margin: 24px; }
        .header { background: #F8F8F8; border-bottom: 3px solid #FF6800; padding: 14px 18px; margin-bottom: 18px; }
        .header table { width: 100%; border-collapse: collapse; }
        .title { font-size: 16px; font-weight: bold; color: #0C1744; text-align: right; }
        .subtitle { font-size: 10px; color: #475569; text-align: right; margin-top: 2px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .meta td { padding: 5px 8px; border: 1px solid #E2E8F0; }
        .meta td.label { background: #F8FAFC; font-weight: bold; width: 22%; color: #0C1744; }
        .ledger { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .ledger th { background: #0C1744; color: #FFFFFF; text-align: left; padding: 7px 8px; font-size: 10px; }
        .ledger td { padding: 6px 8px; border-bottom: 1px solid #E2E8F0; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .net-box { background: #FFF4EC; border: 1.5px solid #FF6800; padding: 10px 14px; text-align: right; font-size: 13px; font-weight: bold; color: #0C1744; }
        .footer { margin-top: 24px; font-size: 9px; color: #64748B; text-align: center; }
    </style>
</head>
<body>
<div class="header">
    <table>
        <tr>
            <td>
                @if($logoBase64)
                    <img src="{{ $logoBase64 }}" alt="{{ $legalName ?? 'NAVER LINE' }}" style="height: 40px; width: auto;" />
                @else
                    <strong style="font-size:16px; color:#FF6800;">{{ $legalName ?? 'NAVER LINE' }}</strong>
                @endif
                @if(!empty($legalName) && $legalName !== 'NAVER LINE')
                    <div style="font-size:9px; font-weight:bold; color:#0C1744; margin-top:3px;">{{ $legalName }}</div>
                @endif
                <div style="font-size:8px; color:#64748B; margin-top:2px;">
                    {{ $companyAddress ?? config('hrms.branch_name', 'Dubai, UAE') }}@if(!empty($companyTrn)) | TRN: {{ $companyTrn }}@endif
                </div>
            </td>
            <td>
                <div class="title">EMPLOYEE PAYSLIP</div>
                <div class="subtitle">
                    Period: {{ sprintf('%04d-%02d', $run->period_year, $run->period_month) }} | Currency: {{ config('hrms.currency', 'AED') }} | Paid Days: {{ $record->paid_days }}
                </div>
            </td>
        </tr>
    </table>
</div>

<table class="meta">
    <tr>
        <td class="label">Employee ID</td>
        <td>{{ $record->employee_code_snap }}</td>
        <td class="label">Employee Name</td>
        <td>{{ $record->employee_name_snap }}</td>
    </tr>
    <tr>
        <td class="label">Department</td>
        <td>{{ $record->department_name_snap }}</td>
        <td class="label">Designation</td>
        <td>{{ $record->designation_name_snap }}</td>
    </tr>
    <tr>
        <td class="label">Paid Days / Unpaid</td>
        <td>{{ $record->paid_days }} / {{ $record->unpaid_leave_days }} (OT: {{ $record->overtime_minutes ?? 0 }} mins)</td>
        <td class="label">{{ config('hrms.region', 'uae') === 'india' ? 'Bank / Account & IFSC' : 'Bank / IBAN' }}</td>
        <td>{{ $record->bank_name_snap ?? '-' }} / {{ $record->iban_snap ?? '-' }}</td>
    </tr>
</table>

<table class="ledger">
    <thead>
        <tr>
            <th>Earnings</th>
            <th class="num">Amount ({{ config('hrms.currency', 'AED') }})</th>
            <th>Deductions</th>
            <th class="num">Amount ({{ config('hrms.currency', 'AED') }})</th>
        </tr>
    </thead>
    <tbody>
        @php
            $earnings = $record->lines->where('line_type', 'earning')->values();
            $deductions = $record->lines->where('line_type', 'deduction')->values();
            $maxRows = max($earnings->count(), $deductions->count(), 1);
        @endphp
        @for($i = 0; $i < $maxRows; $i++)
            <tr>
                <td>{{ $earnings[$i]->label ?? '' }}</td>
                <td class="num">{{ isset($earnings[$i]) ? number_format((float)$earnings[$i]->amount, 2) : '' }}</td>
                <td>{{ $deductions[$i]->label ?? '' }}</td>
                <td class="num">{{ isset($deductions[$i]) ? number_format((float)$deductions[$i]->amount, 2) : '' }}</td>
            </tr>
        @endfor
        <tr style="font-weight:bold; background:#F8FAFC;">
            <td>Total Earnings</td>
            <td class="num">{{ number_format((float)$record->total_earnings, 2) }}</td>
            <td>Total Deductions</td>
            <td class="num">{{ number_format((float)$record->total_deductions, 2) }}</td>
        </tr>
    </tbody>
</table>

<div class="net-box">
    NET SALARY PAYABLE: {{ config('hrms.currency', 'AED') }} {{ number_format((float)$record->net_salary, 2) }}
</div>

<div class="footer">
    System-generated payslip by {{ $legalName ?? 'NAVER LINE' }} HR &amp; Payroll Management System (Run #{{ $run->id }}, Status: {{ strtoupper($run->status) }}).
</div>
</body>
</html>
