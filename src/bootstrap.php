<?php
declare(strict_types=1);

/*
 * Arranque común. Todo archivo de public/ empieza con:
 *
 *     require __DIR__ . '/../src/bootstrap.php';
 *
 * Carga .env, valida salvavidas de claves (PayPal, Stripe y Binance),
 * endurece la cookie de sesión y carga los módulos internos de src/.
 */

/** Lee un archivo .env (CLAVE=valor por línea) sin pisar variables ya definidas. */
function cargar_env(string $ruta): void
{
    if (!is_file($ruta)) {
        return;
    }
    foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || $linea[0] === '#' || !str_contains($linea, '=')) {
            continue;
        }
        [$clave, $valor] = array_map('trim', explode('=', $linea, 2));
        $largo = strlen($valor);
        if ($largo >= 2 && ($valor[0] === '"' || $valor[0] === "'") && $valor[$largo - 1] === $valor[0]) {
            $valor = substr($valor, 1, -1);
        }
        if (getenv($clave) === false && !array_key_exists($clave, $_ENV)) {
            $_ENV[$clave] = $valor;
        }
    }
}

/** Valor de configuración, o $porDefecto si no existe o está vacío. */
function env(string $clave, ?string $porDefecto = null): ?string
{
    $valor = $_ENV[$clave] ?? getenv($clave);
    return ($valor === false || $valor === null || $valor === '') ? $porDefecto : (string) $valor;
}

/** Conexión única a la base. Usa SIEMPRE sentencias preparadas: db()->prepare('... WHERE id = ?'). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            env('DB_HOST', 'localhost'),
            env('DB_PORT', '3306'),
            env('DB_NAME', '')
        );
        $pdo = new PDO($dsn, env('DB_USER', ''), env('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

/** Escapa texto para imprimirlo en HTML. Todo dato del usuario o de la base pasa por aquí. */
function e(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Aborta la ejecución si la configuración de entorno no cumple las reglas de seguridad. */
function fail_config(string $mensaje): never
{
    if (PHP_SAPI !== 'cli') {
        http_response_code(500);
    }
    exit('Configuración inválida: ' . $mensaje);
}

define('RAIZ', dirname(__DIR__));

cargar_env(RAIZ . '/.env');

$appEnv = (string) env('APP_ENV', 'local');
$esLocal = $appEnv === 'local';
$esProduccion = $appEnv === 'production';

// Salvavidas obligatorios fuera de producción: jamás permitir modos o claves reales.
if ($esProduccion) {
    foreach (['PAYPAL_MODE', 'STRIPE_MODE', 'BINANCE_MODE', 'MAIL_MODE'] as $modoVar) {
        if ((string) env($modoVar, '') === 'simulator') {
            fail_config($modoVar . ' no puede ser "simulator" en producción.');
        }
    }
} else {
    $paypalMode = (string) env('PAYPAL_MODE', 'sandbox');
    if (!in_array($paypalMode, ['sandbox', 'simulator'], true)) {
        fail_config('PAYPAL_MODE debe ser "sandbox" o "simulator" fuera de producción.');
    }

    $paypalClientId = env('PAYPAL_CLIENT_ID');
    if ($paypalClientId !== null && str_starts_with($paypalClientId, 'live_')) {
        fail_config('PAYPAL_CLIENT_ID real detectado fuera de producción.');
    }
    $paypalClientSecret = env('PAYPAL_CLIENT_SECRET');
    if ($paypalClientSecret !== null && str_starts_with($paypalClientSecret, 'live_')) {
        fail_config('PAYPAL_CLIENT_SECRET real detectado fuera de producción.');
    }

    $stripeMode = (string) env('STRIPE_MODE', 'test');
    if (!in_array($stripeMode, ['test', 'simulator'], true)) {
        fail_config('STRIPE_MODE debe ser "test" o "simulator" fuera de producción.');
    }

    $stripeSecret = env('STRIPE_SECRET_KEY');
    if ($stripeSecret !== null) {
        if (str_starts_with($stripeSecret, 'sk_live_') || str_starts_with($stripeSecret, 'rk_live_')) {
            fail_config('STRIPE_SECRET_KEY real detectada fuera de producción.');
        }
        $secretValido = str_starts_with($stripeSecret, 'sk_test_')
            || str_starts_with($stripeSecret, 'rk_test_')
            || ($stripeMode === 'simulator' && str_starts_with($stripeSecret, 'sim_'));
        if (!$secretValido) {
            fail_config('STRIPE_SECRET_KEY fuera de producción debe iniciar con sk_test_ o rk_test_' . ($stripeMode === 'simulator' ? ' (o sim_ en modo simulator).' : '.'));
        }
    }

    $stripePublic = env('STRIPE_PUBLIC_KEY');
    if ($stripePublic !== null) {
        if (str_starts_with($stripePublic, 'pk_live_')) {
            fail_config('STRIPE_PUBLIC_KEY real detectada fuera de producción.');
        }
        $publicValido = str_starts_with($stripePublic, 'pk_test_')
            || ($stripeMode === 'simulator' && str_starts_with($stripePublic, 'sim_'));
        if (!$publicValido) {
            fail_config('STRIPE_PUBLIC_KEY fuera de producción debe iniciar con pk_test_' . ($stripeMode === 'simulator' ? ' (o sim_ en modo simulator).' : '.'));
        }
    }

    $binanceMode = (string) env('BINANCE_MODE', 'simulator');
    if ($binanceMode !== 'simulator') {
        fail_config('BINANCE_MODE debe ser "simulator" fuera de producción.');
    }

    // Binance Merchant no ofrece sandbox público: cualquier clave que no inicie con sim_ se rechaza.
    $binanceKey = env('BINANCE_API_KEY');
    if ($binanceKey !== null && !str_starts_with($binanceKey, 'sim_')) {
        fail_config('BINANCE_API_KEY real detectada fuera de producción. Usa el simulador (prefijo sim_).');
    }

    $binanceSecret = env('BINANCE_API_SECRET');
    if ($binanceSecret !== null && !str_starts_with($binanceSecret, 'sim_')) {
        fail_config('BINANCE_API_SECRET real detectada fuera de producción. Usa el simulador (prefijo sim_).');
    }

    $mailMode = (string) env('MAIL_MODE', 'smtp');
    if (!in_array($mailMode, ['smtp', 'simulator'], true)) {
        fail_config('MAIL_MODE debe ser "smtp" o "simulator" fuera de producción.');
    }
}

ini_set('display_errors', $esLocal ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Cookie de sesión endurecida (aplica cuando se llame a session_start()).
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
if (!$esLocal) {
    ini_set('session.cookie_secure', '1');
}

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mail_simulator.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/courses.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/paypal_simulator.php';
require_once __DIR__ . '/paypal.php';
require_once __DIR__ . '/stripe_simulator.php';
require_once __DIR__ . '/stripe.php';
require_once __DIR__ . '/binance_simulator.php';
require_once __DIR__ . '/binance.php';
require_once __DIR__ . '/orders.php';
require_once __DIR__ . '/admin.php';
