@echo off
title Cursos SolveIT - Detener Demo Local
echo Deteniendo servidores locales de Cursos SolveIT...
where pwsh >nul 2>nul
if %ERRORLEVEL%==0 (
  pwsh -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\detener-pruebas-locales.ps1"
) else (
  powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\detener-pruebas-locales.ps1"
)
pause
