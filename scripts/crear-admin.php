<?php
declare(strict_types=1);

/*
 * Script exclusivo de línea de comandos (CLI) para crear o promover
 * al primer usuario administrador sin exponer jamás un formulario web.
 *
 * Uso en local (Docker):
 *   docker compose exec app php scripts/crear-admin.php admin@example.com "Nombre Admin"
 *
 * Uso opcional con contraseña por variable de entorno (no queda en historial):
 *   ADMIN_PASSWORD="..." php scripts/crear-admin.php admin@example.com "Nombre Admin"
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde la línea de comandos (CLI).');
}

require __DIR__ . '/../src/bootstrap.php';

$email = isset($argv[1]) ? strtolower(trim($argv[1])) : '';
$nombre = isset($argv[2]) ? trim($argv[2]) : '';

if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Uso: php scripts/crear-admin.php <correo> \"<nombre>\"\n");
    exit(1);
}

if ($nombre === '' || mb_strlen($nombre, 'UTF-8') < 2) {
    fwrite(STDERR, "Error: proporciona un nombre válido (mínimo 2 caracteres).\n");
    exit(1);
}

$password = getenv('ADMIN_PASSWORD') ?: '';
if ($password === '') {
    fwrite(STDOUT, "Ingresa la contraseña del administrador (mínimo 10 caracteres): ");
    $line = fgets(STDIN);
    $password = $line !== false ? rtrim($line, "\r\n") : '';
}

if (strlen($password) < 10 || strlen($password) > 128) {
    fwrite(STDERR, "Error: la contraseña debe tener entre 10 y 128 caracteres.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$pdo = db();

$stmt = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$existing = $stmt->fetch();

if ($existing) {
    $pdo->prepare(
        'UPDATE usuarios
            SET nombre = ?,
                password_hash = ?,
                rol = \'admin\',
                session_version = session_version + 1,
                email_verificado_at = COALESCE(email_verificado_at, NOW())
          WHERE id = ?'
    )->execute([$nombre, $hash, (int) $existing['id']]);
    fwrite(STDOUT, "Usuario existente promovido a administrador: {$email}\n");
} else {
    $pdo->prepare(
        'INSERT INTO usuarios (nombre, email, password_hash, rol, email_verificado_at)
         VALUES (?, ?, ?, \'admin\', NOW())'
    )->execute([$nombre, $email, $hash]);
    fwrite(STDOUT, "Nuevo administrador creado correctamente: {$email}\n");
}

fwrite(STDOUT, "Al iniciar sesión en /login.php se solicitará verificación en dos pasos (2FA).\n");
