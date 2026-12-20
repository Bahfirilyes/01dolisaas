@echo off
cd /d "%~dp0"
where php >nul 2>&1
if errorlevel 1 (echo PHP CLI not found in PATH. & pause & exit /b 1)
php receive.php %*
pause
