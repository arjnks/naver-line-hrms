@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0biotime-relay.ps1" -Once
pause
