<?php
declare(strict_types=1);

/*
 * Chequeo del entorno local: base de datos, correo (Mailpit) y modo de PayPal.
 * Solo responde con APP_ENV=local; en pruebas y producción devuelve 404.
 */
require __DIR__ . '/../src/bootstrap.php';

if (env('APP_ENV') !== 'local') {
    http_response_code(404);
    exit;
}

$r = ['php' => PHP_VERSION];

try {
    $r['db'] = (string) db()->query('SELECT VERSION()')->fetchColumn();
    $dbOk = true;
} catch (Throwable $ex) {
    $r['db'] = 'ERROR: ' . $ex->getMessage();
    $dbOk = false;
}

$socket = @fsockopen((string) env('SMTP_HOST', 'localhost'), (int) env('SMTP_PORT', '1025'), $errno, $errstr, 3);
$r['smtp'] = $socket ? 'ok' : "ERROR: $errstr";
if ($socket) {
    fclose($socket);
}

$r['paypal_mode'] = env('PAYPAL_MODE');
$r['paypal_credenciales'] = (env('PAYPAL_CLIENT_ID') && env('PAYPAL_CLIENT_SECRET')) ? 'cargadas' : 'faltan (ver README)';

$r['ok'] = $dbOk && $socket !== false && $r['paypal_mode'] === 'sandbox';

http_response_code($r['ok'] ? 200 : 500);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
