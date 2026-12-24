$ErrorActionPreference = "Stop"

$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$ConfigPath = Join-Path $ScriptDir "backup-config.json"
$PullScript = Join-Path $ScriptDir "pull-weekly-backup.ps1"
$TaskName = "NAVER-LINE-Weekly-Backup"

if (-not (Test-Path $ConfigPath)) {
    throw "Create $ConfigPath from backup-config.example.json before installing the weekly task."
}

$action = New-ScheduledTaskAction -Execute "powershell.exe" -Argument "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$PullScript`"" -WorkingDirectory $ScriptDir
$trigger = New-ScheduledTaskTrigger -Weekly -DaysOfWeek Monday -At 9:30AM
$settings = New-ScheduledTaskSettingsSet `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -StartWhenAvailable `
    -ExecutionTimeLimit (New-TimeSpan -Minutes 10)

Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Force | Out-Null
Write-Host "Registered weekly task '$TaskName' (every Monday 09:30 AM, StartWhenAvailable enabled). Logs: $ScriptDir\backup.log"
