<?php
declare(strict_types=1);

/*
 * Arranque común. Todo archivo de public/ empieza con:
 *
 *     require __DIR__ . '/../src/bootstrap.php';
 *
 * Carga .env, fija cómo se muestran los errores, endurece la cookie de sesión
 * y deja a mano env(), db() y e().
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

define('RAIZ', dirname(__DIR__));

cargar_env(RAIZ . '/.env');

$esLocal = env('APP_ENV') === 'local';

// Salvavidas: PayPal en modo real (live) solo se permite en producción.
if (env('PAYPAL_MODE') !== 'sandbox' && env('APP_ENV') !== 'production') {
    http_response_code(500);
    exit('Configuración inválida: PAYPAL_MODE debe ser "sandbox" fuera de producción.');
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
