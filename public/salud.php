<?php
declare(strict_types=1);

/*
 * Chequeo del entorno local: base de datos, correo (Mailpit o simulador) y modos seguros de las 3 pasarelas.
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

if (mail_sim_enabled()) {
    $r['smtp'] = 'simulador local activo';
    $mailOk = true;
} else {
    $socket = @fsockopen((string) env('SMTP_HOST', 'localhost'), (int) env('SMTP_PORT', '1025'), $errno, $errstr, 3);
    $r['smtp'] = $socket ? 'ok' : "ERROR: $errstr";
    $mailOk = $socket !== false;
    if ($socket) {
        fclose($socket);
    }
}

$r['paypal_mode'] = (string) env('PAYPAL_MODE', 'sandbox');
$r['paypal_credenciales'] = paypal_sim_enabled()
    ? 'simulador local activo'
    : (paypal_is_configured() ? 'cargadas' : 'faltan (ver .env.example)');

$r['stripe_mode'] = (string) env('STRIPE_MODE', 'test');
$r['stripe_credenciales'] = stripe_sim_enabled()
    ? 'simulador local activo'
    : (stripe_is_configured() ? 'cargadas' : 'faltan (ver .env.example)');

$r['binance_mode'] = (string) env('BINANCE_MODE', 'simulator');
$r['binance_estado'] = binance_sim_enabled() ? 'simulador local activo' : (binance_is_configured() ? 'configurado' : 'pendiente');

$r['ok'] = $dbOk
    && $mailOk
    && in_array($r['paypal_mode'], ['sandbox', 'simulator'], true)
    && in_array($r['stripe_mode'], ['test', 'simulator'], true)
    && $r['binance_mode'] === 'simulator';

http_response_code($r['ok'] ? 200 : 500);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
