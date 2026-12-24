$ErrorActionPreference = "Stop"
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$ConfigPath = Join-Path $ScriptDir "backup-config.json"
$LogPath = Join-Path $ScriptDir "backup.log"

function Write-BackupLog {
    param([string]$Message, [string]$Level = "INFO")
    $ts = (Get-Date).ToString("yyyy-MM-dd HH:mm:ss")
    $line = "[$ts] [$Level] $Message"
    Add-Content -Path $LogPath -Value $line -Encoding UTF8
    Write-Host $line
}

if (-not (Test-Path $ConfigPath)) {
    throw "Missing $ConfigPath. Copy backup-config.example.json to backup-config.json and fill hrms_backup_token."
}

$cfg = Get-Content -Path $ConfigPath -Raw -Encoding UTF8 | ConvertFrom-Json
if ([string]::IsNullOrWhiteSpace($cfg.hrms_backup_token) -or $cfg.hrms_backup_token -like "PASTE_*") {
    throw "hrms_backup_token is not configured in backup-config.json."
}

$backupDir = if ($cfg.backup_dir) { [string]$cfg.backup_dir } else { Join-Path $ScriptDir "archives" }
$retentionCount = if ($cfg.retention_count) { [int]$cfg.retention_count } else { 8 }
New-Item -ItemType Directory -Force -Path $backupDir | Out-Null

$filename = "naver-line-hrms-backup-$((Get-Date).ToString('yyyy-MM-dd-HHmmss')).zip"
$outPath = Join-Path $backupDir $filename
$url = "$($cfg.hrms_api_url.TrimEnd('/'))/backup/download"

Write-BackupLog "Requesting weekly backup archive from $url..."
Invoke-WebRequest -Uri $url -Method Get -Headers @{
    "Authorization" = "Bearer $($cfg.hrms_backup_token)"
    "Accept"        = "*/*"
} -OutFile $outPath -TimeoutSec 180 -UseBasicParsing

$sizeKb = [Math]::Round(((Get-Item $outPath).Length / 1KB), 1)
Write-BackupLog "Saved $outPath ($sizeKb KB)."

# Prune older archives beyond retention_count
$archives = Get-ChildItem -Path $backupDir -Filter "naver-line-hrms-backup-*.zip" | Sort-Object LastWriteTime -Descending
if ($archives.Count -gt $retentionCount) {
    $toDelete = $archives | Select-Object -Skip $retentionCount
    foreach ($old in $toDelete) {
        Remove-Item -Path $old.FullName -Force
        Write-BackupLog "Pruned old backup: $($old.Name)"
    }
}
