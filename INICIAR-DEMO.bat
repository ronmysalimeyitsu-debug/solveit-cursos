@echo off
title Cursos SolveIT - Demo Interactiva Local
echo Iniciando MariaDB aislada y servidores locales de Cursos SolveIT...
echo.
where pwsh >nul 2>nul
if %ERRORLEVEL%==0 (
  pwsh -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\iniciar-pruebas-locales.ps1" -OpenBrowser -Wait
) else (
  powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\iniciar-pruebas-locales.ps1" -OpenBrowser -Wait
)
pause
