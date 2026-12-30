@echo off
rem Double-click to show the whole system on this PC and on an iPad on the same Wi-Fi.
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\dev-copy.ps1" -Demo -Share %*
if errorlevel 1 pause
