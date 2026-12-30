@echo off
rem Double-click to run a development copy of The Six Pocket on this PC.
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\dev-copy.ps1" %*
if errorlevel 1 pause
