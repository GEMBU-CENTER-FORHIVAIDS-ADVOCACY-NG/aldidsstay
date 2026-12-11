@echo off
rem AldidsStay local workers for Windows/Laragon (no supervisor needed).
rem Double-click to start the queue worker and the scheduler in two windows.
rem Keep both windows open while developing; close them to stop the workers.
setlocal
cd /d "%~dp0.."

set PHP=php
where php >nul 2>&1 || (
    for /d %%D in ("C:\laragon\bin\php\php-*") do set PHP=%%D\php.exe
)

echo Using PHP: %PHP%
start "AldidsStay Queue Worker" cmd /k "%PHP% artisan queue:work --tries=3 --timeout=90"
start "AldidsStay Scheduler" cmd /k "%PHP% artisan schedule:work"
