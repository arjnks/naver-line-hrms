param(
    [switch]$Once,
    [switch]$FullBackfill
)

$ErrorActionPreference = "Stop"
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$ConfigPath = Join-Path $ScriptDir "config.json"
$LogPath = Join-Path $ScriptDir "relay.log"

function Write-RelayLog {
    param([string]$Message, [string]$Level = "INFO")
    try {
        if ((Test-Path $LogPath) -and ((Get-Item $LogPath).Length -gt 2MB)) {
            $ArchivePath = Join-Path $ScriptDir "relay.prev.log"
            Move-Item -Path $LogPath -Destination $ArchivePath -Force
        }
        $ts = (Get-Date).ToString("yyyy-MM-dd HH:mm:ss")
        $line = "[$ts] [$Level] $Message"
        Add-Content -Path $LogPath -Value $line -Encoding UTF8
        if ($Once) { Write-Host $line }
    } catch {
        # Keep running if log rotation hits a brief lock
    }
}

if (-not (Test-Path $ConfigPath)) {
    Write-RelayLog "Missing config.json in $ScriptDir. Copy config.example.json to config.json and fill credentials." "ERROR"
    throw "Missing config.json in $ScriptDir"
}

$cfg = Get-Content -Path $ConfigPath -Raw -Encoding UTF8 | ConvertFrom-Json
if ([string]::IsNullOrWhiteSpace($cfg.hrms_relay_token) -or $cfg.hrms_relay_token -like "PASTE_*") {
    Write-RelayLog "hrms_relay_token is not configured in config.json." "ERROR"
    throw "hrms_relay_token is not configured in config.json."
}

$DubaiTz = [System.TimeZoneInfo]::FindSystemTimeZoneById("Arabian Standard Time")
function Get-DubaiNow {
    return [System.TimeZoneInfo]::ConvertTimeFromUtc((Get-Date).ToUniversalTime(), $DubaiTz)
}

function Test-WithinOfficeHours {
    $startStr = if ($cfg.office_hours_start) { $cfg.office_hours_start } else { "07:00" }
    $endStr = if ($cfg.office_hours_end) { $cfg.office_hours_end } else { "22:00" }
    $nowDubai = Get-DubaiNow
    $startSpan = [TimeSpan]::Parse($startStr)
    $endSpan = [TimeSpan]::Parse($endStr)
    $currentSpan = $nowDubai.TimeOfDay
    return ($currentSpan -ge $startSpan -and $currentSpan -le $endSpan)
}

$script:BioTimeJwt = $null
$script:BioTimeJwtObtainedAt = [DateTime]::MinValue

function Get-BioTimeJwt {
    param([switch]$ForceRefresh)
    if (-not $ForceRefresh -and $script:BioTimeJwt -and ((Get-Date) - $script:BioTimeJwtObtainedAt).TotalMinutes -lt 50) {
        return $script:BioTimeJwt
    }
    $body = @{
        username = [string]$cfg.biotime_username
        password = [string]$cfg.biotime_password
    } | ConvertTo-Json -Compress
    $res = Invoke-RestMethod -Uri "$($cfg.biotime_url.TrimEnd('/'))/jwt-api-token-auth/" -Method Post -ContentType "application/json" -Body $body -TimeoutSec 20
    if (-not $res.token) {
        throw "BioTime JWT login returned no token."
    }
    $script:BioTimeJwt = [string]$res.token
    $script:BioTimeJwtObtainedAt = Get-Date
    return $script:BioTimeJwt
}

function Invoke-BioTimeGet {
    param([string]$Url)
    $jwt = Get-BioTimeJwt
    try {
        return Invoke-RestMethod -Uri $Url -Method Get -Headers @{
            "Content-Type"  = "application/json"
            "Authorization" = "JWT $jwt"
        } -TimeoutSec 30
    } catch {
        $statusCode = if ($_.Exception.Response) { $_.Exception.Response.StatusCode.value__ } else { 0 }
        if ($statusCode -eq 401 -or $statusCode -eq 403) {
            $jwt = Get-BioTimeJwt -ForceRefresh
            return Invoke-RestMethod -Uri $Url -Method Get -Headers @{
                "Content-Type"  = "application/json"
                "Authorization" = "JWT $jwt"
            } -TimeoutSec 30
        }
        throw
    }
}

function Invoke-SyncBatch {
    param(
        [string]$SinceDate,
        [string]$Mode,
        [string]$RequestId
    )

    $defaultSince = if ($cfg.sync_since_date) { [string]$cfg.sync_since_date } else { "2026-12-01" }
    $floorDate = if ($SinceDate) { $SinceDate } else { $defaultSince }
    $floorStartStr = "$floorDate 00:00:00"

    if ($Mode -eq "initial" -or $Mode -eq "backfill" -or $FullBackfill) {
        $queryStartStr = $floorStartStr
    } else {
        $lookback = (Get-DubaiNow).AddHours(-48).ToString("yyyy-MM-dd HH:mm:ss")
        $queryStartStr = if ($lookback -gt $floorStartStr) { $lookback } else { $floorStartStr }
    }

    Write-RelayLog "Starting BioTime fetch (mode=$Mode, start_time=$queryStartStr, floor=$floorStartStr)."

    $allPunches = New-Object System.Collections.Generic.List[object]
    $page = 1
    $pageSize = 200
    $maxPages = 500
    $encodedStart = [uri]::EscapeDataString($queryStartStr)

    while ($page -le $maxPages) {
        $url = "$($cfg.biotime_url.TrimEnd('/'))/iclock/api/transactions/?start_time=$encodedStart&page=$page&page_size=$pageSize"
        $resp = Invoke-BioTimeGet -Url $url
        $rows = @($resp.data)
        if ($rows.Count -eq 0) {
            break
        }
        foreach ($row in $rows) {
            $pin = ([string]$row.emp_code).Trim()
            $punchTime = ([string]$row.punch_time).Trim()
            if (-not $pin -or -not $punchTime -or $punchTime -lt $floorStartStr) {
                continue
            }
            $sn = if ([string]::IsNullOrWhiteSpace($row.terminal_sn)) {
                if ($cfg.device_sn) { [string]$cfg.device_sn } else { "BIOTIME-RELAY" }
            } else {
                ([string]$row.terminal_sn).Trim()
            }
            $stateText = if ([string]::IsNullOrWhiteSpace($row.punch_state_display)) { "unknown" } else { ([string]$row.punch_state_display).Trim().ToLower() }
            $allPunches.Add(@{
                external_id      = [string]$row.id
                pin_or_code      = $pin
                punch_time_dubai = $punchTime
                device_sn        = $sn
                punch_state      = $stateText
            })
        }
        if (-not $resp.next) {
            break
        }
        $page++
    }

    $totalReceived = $allPunches.Count
    $totalInserted = 0
    $totalDuplicates = 0
    $totalDays = 0
    $unmappedSet = @{}

    $hrmsHeaders = @{
        "Content-Type"  = "application/json"
        "Accept"        = "application/json"
        "Authorization" = "Bearer $($cfg.hrms_relay_token)"
    }
    $pushUrl = "$($cfg.hrms_api_url.TrimEnd('/'))/attendance/biotime-push"

    $chunkSize = 250
    for ($i = 0; $i -lt $totalReceived; $i += $chunkSize) {
        $end = [Math]::Min($i + $chunkSize - 1, $totalReceived - 1)
        $chunk = @($allPunches.GetRange($i, $end - $i + 1))
        $payloadBytes = [System.Text.Encoding]::UTF8.GetBytes((@{ punches = $chunk } | ConvertTo-Json -Depth 4 -Compress))
        $pushRes = Invoke-RestMethod -Uri $pushUrl -Method Post -Headers $hrmsHeaders -Body $payloadBytes -TimeoutSec 60
        if ($pushRes.data) {
            $totalInserted += [int]$pushRes.data.sync_log.records_inserted
            $totalDuplicates += [int]$pushRes.data.sync_log.records_duplicate
            $totalDays += [int]$pushRes.data.days_processed
            foreach ($pin in @($pushRes.data.unmapped_pins)) {
                if ($pin) { $unmappedSet[[string]$pin] = $true }
            }
        }
    }

    $completePayload = @{
        request_id     = if ($RequestId) { $RequestId } else { $null }
        received       = $totalReceived
        inserted       = $totalInserted
        duplicates     = $totalDuplicates
        days_processed = $totalDays
        unmapped_pins  = @($unmappedSet.Keys)
    } | ConvertTo-Json -Depth 3 -Compress

    $completeUrl = "$($cfg.hrms_api_url.TrimEnd('/'))/attendance/biotime-relay/complete"
    $null = Invoke-RestMethod -Uri $completeUrl -Method Post -Headers $hrmsHeaders -Body ([System.Text.Encoding]::UTF8.GetBytes($completePayload)) -TimeoutSec 65

    Write-RelayLog "Sync finished: received=$totalReceived inserted=$totalInserted duplicates=$totalDuplicates days_processed=$totalDays unmapped=$($unmappedSet.Count)"
}

$hrmsAuthHeaders = @{
    "Accept"        = "application/json"
    "Authorization" = "Bearer $($cfg.hrms_relay_token)"
}
$pollInterval = if ($cfg.command_poll_interval_seconds) { [int]$cfg.command_poll_interval_seconds } else { 30 }
$deviceSnParam = if ($cfg.device_sn) { [uri]::EscapeDataString([string]$cfg.device_sn) } else { "" }
$hostParam = [uri]::EscapeDataString($env:COMPUTERNAME)
$pollUrl = "$($cfg.hrms_api_url.TrimEnd('/'))/attendance/biotime-relay/poll?agent_host=$hostParam&device_sn=$deviceSnParam"

if ($Once) {
    Write-RelayLog "Running single on-demand sync (-Once)."
    $pollRes = Invoke-RestMethod -Uri $pollUrl -Method Get -Headers $hrmsAuthHeaders -TimeoutSec 65
    $reqId = if ($pollRes.data.request_id) { [string]$pollRes.data.request_id } else { $null }
    $mode = if ($FullBackfill) { "backfill" } else { [string]$pollRes.data.mode }
    $sinceDate = if ($pollRes.data.sync_since_date) { [string]$pollRes.data.sync_since_date } else { [string]$cfg.sync_since_date }
    Invoke-SyncBatch -SinceDate $sinceDate -Mode $mode -RequestId $reqId
    exit 0
}

Write-RelayLog "BioTime relay daemon started on $env:COMPUTERNAME (poll=${pollInterval}s, default_since=$($cfg.sync_since_date))."

while ($true) {
    try {
        if (-not (Test-WithinOfficeHours)) {
            Start-Sleep -Seconds 300
            continue
        }

        $pollRes = Invoke-RestMethod -Uri $pollUrl -Method Get -Headers $hrmsAuthHeaders -TimeoutSec 65
        if ($pollRes.data -and $pollRes.data.should_sync_now) {
            Invoke-SyncBatch `
                -SinceDate ([string]$pollRes.data.sync_since_date) `
                -Mode ([string]$pollRes.data.mode) `
                -RequestId ([string]$pollRes.data.request_id)
        }
    } catch {
        Write-RelayLog "Relay cycle error: $($_.Exception.Message)" "ERROR"
    }

    Start-Sleep -Seconds $pollInterval
}
