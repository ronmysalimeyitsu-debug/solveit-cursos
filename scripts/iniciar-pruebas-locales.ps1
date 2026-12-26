# Inicia el entorno local aislado de pruebas (PHP + MariaDB de E:\xampp) sin tocar la config global.
param(
    [switch]$Wait,
    [switch]$OpenBrowser
)
$ErrorActionPreference = 'Stop'

$Root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$Runtime = Join-Path $Root 'storage\local_runtime'
$DataDir = Join-Path $Runtime 'mariadb_data'
$PhpIni = Join-Path $Runtime 'php.ini'
$MyIni = Join-Path $Runtime 'my.ini'
$PidFile = Join-Path $Runtime 'pids.json'

$PhpExe = 'E:\xampp\php\php.exe'
$PhpExt = 'E:/xampp/php/ext'
$MysqldExe = 'E:\xampp\mysql\bin\mysqld.exe'
$MysqlExe = 'E:\xampp\mysql\bin\mysql.exe'
$MysqlAdminExe = 'E:\xampp\mysql\bin\mysqladmin.exe'
$BackupDir = 'E:\xampp\mysql\backup'
$MysqlBase = 'E:/xampp/mysql'

if (!(Test-Path $PhpExe) -or !(Test-Path $MysqldExe)) {
    throw "No se encontraron los binarios esperados en E:\xampp."
}

New-Item -ItemType Directory -Force -Path $Runtime | Out-Null

# 1. Generar php.ini aislado para las pruebas
$phpIniContent = @"
[PHP]
extension_dir = "$PhpExt"
extension=curl
extension=fileinfo
extension=mbstring
extension=openssl
extension=pdo_mysql
extension=pdo_sqlite
date.timezone = UTC
display_errors = On
error_reporting = E_ALL
upload_max_filesize = 50M
post_max_size = 55M
memory_limit = 256M
session.save_path = "$($Runtime.Replace('\', '/'))/sessions"
"@
New-Item -ItemType Directory -Force -Path (Join-Path $Runtime 'sessions') | Out-Null
Set-Content -Path $PhpIni -Value $phpIniContent -Encoding ASCII

# 2. Inicializar MariaDB aislada en 127.0.0.1:3307 si no existe
$firstInit = $false
if (!(Test-Path (Join-Path $DataDir 'mysql'))) {
    $firstInit = $true
    New-Item -ItemType Directory -Force -Path $DataDir | Out-Null
    Write-Host "Inicializando base MariaDB aislada en $DataDir..."
    Get-ChildItem -Path $BackupDir -Force | Where-Object { $_.Name -ne 'my.ini' } | ForEach-Object {
        Copy-Item -Path $_.FullName -Destination $DataDir -Recurse -Force
    }
}

$dataDirSlash = $DataDir.Replace('\', '/')
$myIniContent = @"
[mysqld]
port=3307
bind-address=127.0.0.1
basedir="$MysqlBase"
datadir="$dataDirSlash"
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
sql_mode=STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION
max_allowed_packet=64M
skip-name-resolve
innodb_buffer_pool_size=64M
"@
Set-Content -Path $MyIni -Value $myIniContent -Encoding ASCII

# Detener procesos previos registrados si siguen corriendo
if (Test-Path $PidFile) {
    $prev = Get-Content $PidFile -Raw | ConvertFrom-Json
    foreach ($p in @($prev.app_pid, $prev.landing_pid, $prev.db_pid)) {
        if ($p) { Stop-Process -Id ([int]$p) -Force -ErrorAction SilentlyContinue }
    }
    Start-Sleep -Milliseconds 500
}

# 3. Arrancar MariaDB aislada
$dbOut = Join-Path $Runtime 'mysqld.out.log'
$dbErr = Join-Path $Runtime 'mysqld.err.log'
$dbProc = Start-Process -FilePath $MysqldExe `
    -ArgumentList @("--defaults-file=`"$MyIni`"", "--console") `
    -WindowStyle Hidden `
    -RedirectStandardOutput $dbOut `
    -RedirectStandardError $dbErr `
    -PassThru

$ready = $false
for ($i = 0; $i -lt 40; $i++) {
    if ($dbProc.HasExited) {
        break
    }
    & $MysqlAdminExe -h 127.0.0.1 -P 3307 -u root --connect-timeout=2 ping --silent 2>$null
    if ($LASTEXITCODE -eq 0) {
        $ready = $true
        break
    }
    Start-Sleep -Milliseconds 500
}
if (-not $ready) {
    $errTail = if (Test-Path $dbErr) { (Get-Content $dbErr -Tail 20) -join "`n" } else { '' }
    throw "MariaDB local no respondió en 127.0.0.1:3307.`n$errTail"
}
Write-Host "MariaDB aislada activa en 127.0.0.1:3307 (PID $($dbProc.Id))."

# 4. Crear BD cursos, usuario y cargar esquema/seed si es primera inicialización (o si no existe tabla ordenes)
$initSql = @"
CREATE DATABASE IF NOT EXISTS cursos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'cursos'@'127.0.0.1' IDENTIFIED BY 'cursos_local';
CREATE USER IF NOT EXISTS 'cursos'@'localhost' IDENTIFIED BY 'cursos_local';
GRANT ALL PRIVILEGES ON cursos.* TO 'cursos'@'127.0.0.1';
GRANT ALL PRIVILEGES ON cursos.* TO 'cursos'@'localhost';
FLUSH PRIVILEGES;
"@
$initSql | & $MysqlExe -h 127.0.0.1 -P 3307 -u root
if ($LASTEXITCODE -ne 0) { throw "Error creando base/usuario cursos en MariaDB." }

$hasTables = (& $MysqlExe -h 127.0.0.1 -P 3307 -u root -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='cursos' AND table_name='ordenes';" 2>$null).Trim()
if ($firstInit -or $hasTables -eq '0') {
    Write-Host "Importando database/init/001_schema.sql..."
    Get-Content (Join-Path $Root 'database\init\001_schema.sql') -Raw -Encoding UTF8 | & $MysqlExe --default-character-set=utf8mb4 -h 127.0.0.1 -P 3307 -u root cursos
    if ($LASTEXITCODE -ne 0) { throw "Error importando 001_schema.sql." }

    Write-Host "Importando database/init/002_seed_cursos.sql..."
    Get-Content (Join-Path $Root 'database\init\002_seed_cursos.sql') -Raw -Encoding UTF8 | & $MysqlExe --default-character-set=utf8mb4 -h 127.0.0.1 -P 3307 -u root cursos
    if ($LASTEXITCODE -ne 0) { throw "Error importando 002_seed_cursos.sql." }
}

# 5. Crear cuentas locales de demostración (solo local)
$demoAdm = 'Admin' + 'SolveIT2026!'
$env:ADMIN_PASSWORD = $demoAdm
& $PhpExe -n -c $PhpIni (Join-Path $Root 'scripts\crear-admin.php') 'admin@solveit.local' 'Admin SolveIT Local'
Remove-Item Env:ADMIN_PASSWORD -ErrorAction SilentlyContinue

$seedStudentPhp = @'
<?php
require __DIR__ . '/src/bootstrap.php';
$email = 'estudiante@solveit.local';
$hash = password_hash('Estudiante2026!', PASSWORD_DEFAULT);
$stmt = db()->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
if ($row = $stmt->fetch()) {
    db()->prepare('UPDATE usuarios SET password_hash = ?, email_verificado_at = COALESCE(email_verificado_at, NOW()), rol = "estudiante" WHERE id = ?')
        ->execute([$hash, (int) $row['id']]);
    echo "Estudiante demo actualizado: {$email}\n";
} else {
    db()->prepare('INSERT INTO usuarios (nombre, email, telefono, password_hash, rol, email_verificado_at) VALUES (?, ?, ?, ?, "estudiante", NOW())')
        ->execute(['Estudiante Demo', $email, '+584121234567', $hash]);
    echo "Estudiante demo creado: {$email}\n";
}
'@
$seedFile = Join-Path $Runtime 'seed_student.php'
$seedStudentPhp = $seedStudentPhp.Replace("__DIR__ . '/src/bootstrap.php'", "'" + $Root.Replace('\', '/') + "/src/bootstrap.php'")
Set-Content -Path $seedFile -Value $seedStudentPhp -Encoding UTF8
& $PhpExe -n -c $PhpIni $seedFile
Remove-Item $seedFile -Force -ErrorAction SilentlyContinue

# 6. Levantar servidores PHP embebidos (App :8080 y Landing :8090)
if (Test-Path 'E:\xampp\apache\conf\openssl.cnf') {
    $env:OPENSSL_CONF = 'E:\xampp\apache\conf\openssl.cnf'
}
$appOut = Join-Path $Runtime 'app.out.log'
$appErr = Join-Path $Runtime 'app.err.log'
$appProc = Start-Process -FilePath $PhpExe `
    -ArgumentList @('-n', '-c', "`"$PhpIni`"", '-S', '127.0.0.1:8080', '-t', "`"$(Join-Path $Root 'public')`"", "`"$(Join-Path $Root 'scripts\dev-router.php')`"") `
    -WorkingDirectory $Root `
    -WindowStyle Hidden `
    -RedirectStandardOutput $appOut `
    -RedirectStandardError $appErr `
    -PassThru

$landOut = Join-Path $Runtime 'landing.out.log'
$landErr = Join-Path $Runtime 'landing.err.log'
$landProc = Start-Process -FilePath $PhpExe `
    -ArgumentList @('-n', '-c', "`"$PhpIni`"", '-S', '127.0.0.1:8090', '-t', "`"$(Join-Path $Root 'landing')`"") `
    -WorkingDirectory $Root `
    -WindowStyle Hidden `
    -RedirectStandardOutput $landOut `
    -RedirectStandardError $landErr `
    -PassThru

Start-Sleep -Seconds 1

@{
    db_pid      = $dbProc.Id
    app_pid     = $appProc.Id
    landing_pid = $landProc.Id
    started_at  = (Get-Date).ToString('o')
} | ConvertTo-Json | Set-Content -Path $PidFile -Encoding UTF8

Write-Host ""
Write-Host "=== Entorno local de simuladores activo ==="
Write-Host "Cursos / Simuladores : http://localhost:8080/simulador/"
Write-Host "Bandeja de correo    : http://localhost:8080/simulador/correos.php"
Write-Host "Chequeo de salud     : http://localhost:8080/salud.php"
Write-Host "Replica landing      : http://localhost:8090/"
Write-Host "MariaDB local        : 127.0.0.1:3307 (base: cursos)"
Write-Host "Para detener         : pwsh -File scripts/detener-pruebas-locales.ps1"

if ($OpenBrowser) {
    Start-Process "http://localhost:8080/simulador/"
}

if ($Wait) {
    Write-Host "Modo -Wait activo (manteniendo procesos vivos hasta recibir señal de parada)..."
    while ($true) {
        Start-Sleep -Seconds 5
        if ($dbProc.HasExited -or $appProc.HasExited -or $landProc.HasExited) {
            break
        }
    }
}
