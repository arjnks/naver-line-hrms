<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1E293B; margin: 16px; }
        .header { background: #F8F8F8; border-bottom: 3px solid #FF6800; padding: 10px 14px; margin-bottom: 14px; }
        .header table { width: 100%; border-collapse: collapse; }
        .title { font-size: 13px; font-weight: bold; color: #0C1744; text-align: right; }
        .subtitle { font-size: 8px; color: #475569; text-align: right; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #0C1744; color: #FFFFFF; padding: 6px; text-align: left; font-size: 8px; }
        table.data td { padding: 5px 6px; border-bottom: 1px solid #E2E8F0; }
        table.data tr:nth-child(even) td { background: #F8FAFC; }
    </style>
</head>
<body>
<div class="header">
    <table>
        <tr>
            <td>
                @if($logoBase64)
                    <img src="{{ $logoBase64 }}" alt="{{ $legalName ?? 'NAVER LINE' }}" style="height: 32px; width: auto;" />
                @else
                    <strong style="font-size:14px; color:#FF6800;">{{ $legalName ?? 'NAVER LINE' }}</strong>
                @endif
                <div style="font-size:7px; color:#64748B; margin-top:2px;">
                    {{ $legalName ?? 'NAVER LINE' }} | {{ $companyAddress ?? config('hrms.branch_name', 'Dubai, UAE') }}@if(!empty($companyTrn)) | TRN: {{ $companyTrn }}@endif
                </div>
            </td>
            <td>
                <div class="title">{{ $title }}</div>
                <div class="subtitle">Generated: {{ $generatedDubai }} ({{ config('hrms.timezone', 'Asia/Dubai') }}) | Rows: {{ count($rows) }}</div>
            </td>
        </tr>
    </table>
</div>

<table class="data">
    <thead>
        <tr>
            @foreach($columns as $col)
                <th>{{ $col }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                @foreach($row as $cell)
                    <td>{{ $cell }}</td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($columns) }}" style="text-align:center; padding:14px; color:#64748B;">No records matched the selected criteria.</td>
            </tr>
        @endforelse
    </tbody>
</table>
</body>
</html>
