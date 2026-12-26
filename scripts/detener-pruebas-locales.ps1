# Detiene los procesos locales de prueba iniciados por scripts/iniciar-pruebas-locales.ps1
$ErrorActionPreference = 'Continue'
$Root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$PidFile = Join-Path $Root 'storage\local_runtime\pids.json'

if (!(Test-Path $PidFile)) {
    Write-Host "No hay archivo pids.json activo."
    exit 0
}

$pids = Get-Content $PidFile -Raw | ConvertFrom-Json
foreach ($entry in @(@('app', $pids.app_pid), @('landing', $pids.landing_pid), @('db', $pids.db_pid))) {
    $name = $entry[0]
    $procId = $entry[1]
    if ($procId) {
        $proc = Get-Process -Id ([int]$procId) -ErrorAction SilentlyContinue
        if ($proc) {
            Stop-Process -Id ([int]$procId) -Force -ErrorAction SilentlyContinue
            Write-Host "Detenido $name (PID $procId)"
        }
    }
}
Remove-Item $PidFile -Force -ErrorAction SilentlyContinue
Write-Host "Entorno local detenido."
