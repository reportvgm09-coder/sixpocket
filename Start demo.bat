@echo off
rem Double-click to show the whole system on this PC: website, counter and lights.
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\dev-copy.ps1" -Demo %*
if errorlevel 1 pause
