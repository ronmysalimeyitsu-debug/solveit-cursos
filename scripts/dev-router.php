<?php
declare(strict_types=1);

/*
 * Router para el servidor PHP embebido local (php -S 127.0.0.1:8080 -t public scripts/dev-router.php).
 * Replica las reglas clave de public/.htaccess:
 *  - Bloquea archivos/carpetas ocultas (como /.env o /.git), excepto /.well-known/.
 *  - Enruta los endpoints del simulador de Binance Pay API v3.
 *  - Sirve archivos estáticos o scripts .php existentes dentro de public/.
 */

$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = rawurldecode((string) (parse_url($uri, PHP_URL_PATH) ?: '/'));

// Bloqueo de dotfiles (/.env, /.git, etc.) igual que Apache RewriteRule.
if (preg_match('#(^|/)\.(?!well-known/)#', $path) === 1) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden\n";
    return true;
}

// Rewrites del simulador local de Binance Pay.
$binanceMap = [
    '#^/simulador/binance/binancepay/openapi/v3/order/?$#'         => 'create',
    '#^/simulador/binance/binancepay/openapi/v2/order/query/?$#'   => 'query',
    '#^/simulador/binance/binancepay/openapi/certificates-new/?$#' => 'certs',
];
foreach ($binanceMap as $regex => $ep) {
    if (preg_match($regex, $path) === 1) {
        $_GET['ep'] = $ep;
        require __DIR__ . '/../public/simulador/binance/api.php';
        return true;
    }
}

$publicDir = realpath(__DIR__ . '/../public');
if ($publicDir === false) {
    http_response_code(500);
    echo "public/ no encontrado\n";
    return true;
}

$candidate = realpath($publicDir . $path);
if ($candidate !== false && str_starts_with($candidate, $publicDir)) {
    if (is_file($candidate)) {
        return false; // Servidor embebido lo sirve o ejecuta directamente.
    }
    if (is_dir($candidate) && is_file($candidate . DIRECTORY_SEPARATOR . 'index.php')) {
        if (!str_ends_with($path, '/')) {
            header('Location: ' . $path . '/', true, 302);
            return true;
        }
        require $candidate . DIRECTORY_SEPARATOR . 'index.php';
        return true;
    }
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "404 Not Found\n";
return true;
