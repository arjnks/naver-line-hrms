<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Final Settlement - {{ $settlement->employee->employee_code }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1E293B; margin: 24px; }
        .header { background: #F8F8F8; border-bottom: 3px solid #FF6800; padding: 14px 18px; margin-bottom: 18px; }
        .header table { width: 100%; border-collapse: collapse; }
        .title { font-size: 15px; font-weight: bold; color: #0C1744; text-align: right; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .meta td { padding: 5px 8px; border: 1px solid #E2E8F0; }
        .meta td.label { background: #F8FAFC; font-weight: bold; width: 24%; color: #0C1744; }
        .ledger { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .ledger th { background: #0C1744; color: #FFFFFF; text-align: left; padding: 7px 8px; font-size: 10px; }
        .ledger td { padding: 6px 8px; border-bottom: 1px solid #E2E8F0; }
        .num { text-align: right; }
        .net-box { background: #FFF4EC; border: 1.5px solid #FF6800; padding: 10px 14px; text-align: right; font-size: 13px; font-weight: bold; color: #0C1744; }
    </style>
</head>
<body>
<div class="header">
    <table>
        <tr>
            <td>
                @if($logoBase64)
                    <img src="{{ $logoBase64 }}" alt="NAVER LINE" style="height: 40px; width: auto;" />
                @else
                    <strong style="font-size:16px; color:#FF6800;">NAVER LINE</strong>
                @endif
            </td>
            <td>
                <div class="title">FINAL SETTLEMENT STATEMENT</div>
                <div style="font-size:10px; color:#475569; text-align:right;">Settlement #{{ $settlement->id }} | Status: {{ strtoupper($settlement->status) }}</div>
            </td>
        </tr>
    </table>
</div>

<table class="meta">
    <tr>
        <td class="label">Employee ID</td>
        <td>{{ $settlement->employee->employee_code }}</td>
        <td class="label">Employee Name</td>
        <td>{{ $settlement->employee->full_name }}</td>
    </tr>
    <tr>
        <td class="label">Department</td>
        <td>{{ $settlement->employee->department?->name }}</td>
        <td class="label">Last Working Day</td>
        <td>{{ $settlement->resignation->last_working_day->toDateString() }}</td>
    </tr>
    <tr>
        <td class="label">Service Years</td>
        <td>{{ $settlement->service_years }} yrs</td>
        <td class="label">Basic Salary Snap</td>
        <td>{{ config('hrms.currency', 'AED') }} {{ number_format((float)$settlement->basic_salary_snap, 2) }}</td>
    </tr>
</table>

<table class="ledger">
    <thead>
        <tr>
            <th>Component</th>
            <th>Type</th>
            <th class="num">Amount ({{ config('hrms.currency', 'AED') }})</th>
        </tr>
    </thead>
    <tbody>
        @foreach($settlement->lines as $line)
            <tr>
                <td>{{ $line->label }}</td>
                <td style="text-transform:capitalize;">{{ $line->line_type }}</td>
                <td class="num">{{ $line->line_type === 'deduction' ? '-' : '' }}{{ number_format((float)$line->amount, 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="net-box">
    NET FINAL SETTLEMENT: {{ config('hrms.currency', 'AED') }} {{ number_format((float)$settlement->net_settlement_amount, 2) }}
</div>
</body>
</html>
