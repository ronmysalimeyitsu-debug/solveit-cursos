<?php
declare(strict_types=1);

/*
 * Utilidades comunes de URLs, formato monetario (USD / USDT),
 * protección anti Open Redirect, respuestas JSON, CSP y seguridad CSV.
 */

/** URL absoluta dentro del módulo de cursos. */
function app_url(string $path = '/'): string
{
    $base = rtrim((string) env('APP_URL', 'http://localhost:8080'), '/');
    return $base . '/' . ltrim($path, '/');
}

/** URL hacia la landing principal (solveitvzla.com en staging/prod, localhost:8090 en local). */
function landing_url(string $path = '/'): string
{
    $default = env('APP_ENV') === 'local' ? 'http://localhost:8090' : 'https://solveitvzla.com';
    $base = rtrim((string) env('LANDING_URL', $default), '/');
    if ($path === '' || $path === '/') {
        return $base . '/';
    }
    if ($path[0] === '#') {
        return $base . '/' . $path;
    }
    return $base . '/' . ltrim($path, '/');
}

/** Convierte centavos enteros a string decimal exacto (ej. 4900 -> "49.00"). */
function centavos_to_decimal(int $centavos): string
{
    return number_format($centavos / 100, 2, '.', '');
}

/** Convierte string decimal a centavos enteros sin errores de coma flotante. */
function decimal_to_centavos(string $decimal): ?int
{
    $limpio = trim($decimal);
    if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $limpio, $m) !== 1) {
        return null;
    }
    $entero = (int) $m[1];
    $frac = str_pad($m[2] ?? '', 2, '0', STR_PAD_RIGHT);
    return ($entero * 100) + (int) $frac;
}

/** Formatea precio en centavos para mostrar en UI (USD o USDT). */
function format_price(int $centavos, string $moneda = 'USD', bool $mostrarCentavosSiempre = false): string
{
    $code = strtoupper(trim($moneda));
    $tieneCentavos = ($centavos % 100) !== 0;
    $decimales = ($tieneCentavos || $mostrarCentavosSiempre || $code === 'USDT') ? 2 : 0;
    $numero = number_format($centavos / 100, $decimales, '.', ',');

    return match ($code) {
        'USD'   => '$' . $numero . ' USD',
        'USDT'  => $numero . ' USDT',
        'EUR'   => '€' . $numero . ' EUR',
        default => $numero . ' ' . $code,
    };
}

/** Etiqueta legible del proveedor de pago. */
function provider_label(string $proveedor): string
{
    return match (strtolower(trim($proveedor))) {
        'paypal'  => 'PayPal',
        'stripe'  => 'Stripe (Tarjeta)',
        'binance' => 'Binance Pay (USDT)',
        default   => strtoupper($proveedor),
    };
}

/** Etiqueta legible del estado de una orden. */
function order_status_label(string $estado): string
{
    return match (strtolower(trim($estado))) {
        'pendiente'  => 'Pendiente',
        'pagada'     => 'Pagada',
        'vencida'    => 'Vencida',
        'fallida'    => 'Fallida',
        'en_disputa' => 'En disputa',
        default      => $estado,
    };
}

/**
 * Valida una ruta interna para ?next= previniendo ataques Open Redirect.
 * Rechaza esquemas, hosts, puertos, "//", "\", "@", caracteres de control
 * y sus variantes codificadas (%5c, %0d, %0a, %00, etc.).
 */
function safe_next_url(?string $next, string $default = '/mis-cursos.php'): string
{
    if ($next === null) {
        return $default;
    }
    $candidato = trim($next);
    if ($candidato === '' || strlen($candidato) > 500) {
        return $default;
    }

    // Revisar tanto la cadena cruda como la decodificada contra \ y caracteres de control.
    $decodificado = rawurldecode($candidato);
    $dobleDecodificado = rawurldecode($decodificado);
    foreach ([$candidato, $decodificado, $dobleDecodificado] as $muestra) {
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $muestra) === 1) {
            return $default;
        }
        if (str_contains($muestra, '://')) {
            return $default;
        }
    }

    // Debe empezar con exactamente un "/" y nunca con "//" ni "/\" ni conteniendo "@".
    if ($candidato[0] !== '/' || str_starts_with($candidato, '//') || str_starts_with($candidato, '/\\')) {
        return $default;
    }
    if (str_contains(explode('?', $candidato, 2)[0], '@')) {
        return $default;
    }

    $parts = parse_url($candidato);
    if (
        $parts === false
        || isset($parts['scheme'])
        || isset($parts['host'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['port'])
    ) {
        return $default;
    }

    $path = $parts['path'] ?? '/';
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
        return $default;
    }

    $resultado = $path;
    if (isset($parts['query']) && $parts['query'] !== '') {
        $resultado .= '?' . $parts['query'];
    }
    return $resultado;
}

/** Redirección HTTP segura que termina la ejecución. */
function redirect(string $path): never
{
    header('Location: ' . $path, true, 302);
    exit;
}

/** Envía una respuesta JSON sin caché y termina la ejecución. */
function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Lee y decodifica el cuerpo JSON de una petición entrante. */
function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/** Extrae cabeceras HTTP normalizadas en minúsculas (Apache y FastCGI). */
function request_headers_lower(): array
{
    $headers = [];
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $val) {
            $headers[strtolower((string) $key)] = (string) $val;
        }
    }
    foreach ($_SERVER as $key => $val) {
        if (str_starts_with($key, 'HTTP_')) {
            $normalized = strtolower(str_replace('_', '-', substr($key, 5)));
            $headers[$normalized] = (string) $val;
        }
    }
    return $headers;
}

/** Envía cabeceras CSP acordes a la vista (PayPal SDK solo en checkout; iframe propio solo en media.php). */
function send_csp_header(bool $allowPayPal = false, bool $allowSameOriginFrame = false): void
{
    if (headers_sent()) {
        return;
    }
    $scriptSrc = "'self'";
    $connectSrc = "'self'";
    $frameSrc = $allowSameOriginFrame ? "'self'" : "'none'";
    $imgSrc = "'self' data:";
    $formAction = "'self'";

    if ($allowPayPal) {
        $scriptSrc .= ' https://www.paypal.com https://www.sandbox.paypal.com https://*.paypalobjects.com';
        $connectSrc .= ' https://www.paypal.com https://www.sandbox.paypal.com https://api-m.paypal.com https://api-m.sandbox.paypal.com https://*.paypalobjects.com';
        $frameSrc = 'https://www.paypal.com https://www.sandbox.paypal.com https://*.paypal.com';
        $imgSrc .= ' https://www.paypalobjects.com https://*.paypalobjects.com https://*.paypal.com';
        $formAction .= ' https://www.paypal.com https://www.sandbox.paypal.com https://*.paypal.com';
    }

    if ($allowSameOriginFrame) {
        header('X-Frame-Options: SAMEORIGIN', true);
    }

    $frameAncestors = $allowSameOriginFrame ? "'self'" : "'none'";

    $csp = implode('; ', [
        "default-src 'self'",
        "script-src $scriptSrc",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "font-src 'self' https://fonts.gstatic.com",
        "img-src $imgSrc",
        "media-src 'self'",
        "object-src 'none'",
        "connect-src $connectSrc",
        "frame-src $frameSrc",
        "base-uri 'self'",
        "form-action $formAction",
        "frame-ancestors $frameAncestors",
    ]);
    header('Content-Security-Policy: ' . $csp, true);
}

/** Dirección IP del cliente (REMOTE_ADDR, sin confiar en cabeceras falsificables). */
function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return substr($ip, 0, 45);
}

/** Guarda un mensaje flash en sesión. */
function flash_set(string $type, string $message): void
{
    start_session();
    $_SESSION['flash'] = [
        'type'    => in_array($type, ['success', 'error', 'info', 'warning'], true) ? $type : 'info',
        'message' => $message,
    ];
}

/** Obtiene y elimina el mensaje flash pendiente. */
function flash_get(): ?array
{
    start_session();
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    if (!isset($flash['type'], $flash['message'])) {
        return null;
    }
    return $flash;
}

/** Protege celdas exportadas a CSV contra Formula Injection (=, +, -, @, tab, CR). */
function csv_safe_cell(?string $value): string
{
    $str = (string) $value;
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/** Valida que una URL de redirección externa de pasarela sea HTTPS (o local en simulador). */
function is_allowed_checkout_redirect(string $url): bool
{
    $trimmed = trim($url);
    if ($trimmed === '') {
        return false;
    }
    if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
        return true;
    }
    if (filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
    if ($scheme === 'https') {
        return true;
    }
    if ($scheme === 'http' && env('APP_ENV') === 'local') {
        $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
        return in_array($host, ['localhost', '127.0.0.1'], true);
    }
    return false;
}

/** Extrae un entero positivo estricto (rechaza booleanos y arrays). */
function strict_positive_int(mixed $value): ?int
{
    if (is_int($value)) {
        return $value > 0 ? $value : null;
    }
    if (is_string($value) && ctype_digit($value)) {
        $int = (int) $value;
        return $int > 0 ? $int : null;
    }
    return null;
}

/** Genera un slug limpio para URLs de cursos. */
function slugify(string $text): string
{
    $text = trim(mb_strtolower($text, 'UTF-8'));
    $map = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
    ];
    $text = strtr($text, $map);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-');
}

/**
 * Renderiza texto de lecciones escapando TODO con e().
 * Convierte bloques separados por línea en blanco en <p> y listas "- " en <ul>.
 */
function render_lesson_text(string $raw): string
{
    $normalized = str_replace(["\r\n", "\r"], "\n", trim($raw));
    if ($normalized === '') {
        return '';
    }
    $blocks = preg_split('/\n{2,}/', $normalized) ?: [];
    $out = [];
    foreach ($blocks as $block) {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), static fn(string $l): bool => $l !== ''));
        if ($lines === []) {
            continue;
        }
        $listItems = [];
        $paragraphLines = [];
        foreach ($lines as $line) {
            if (str_starts_with($line, '- ')) {
                if ($paragraphLines !== []) {
                    $out[] = '<p>' . implode('<br>', array_map('e', $paragraphLines)) . '</p>';
                    $paragraphLines = [];
                }
                $listItems[] = '<li>' . e(substr($line, 2)) . '</li>';
            } else {
                if ($listItems !== []) {
                    $out[] = '<ul class="lesson-list">' . implode('', $listItems) . '</ul>';
                    $listItems = [];
                }
                $paragraphLines[] = $line;
            }
        }
        if ($paragraphLines !== []) {
            $out[] = '<p>' . implode('<br>', array_map('e', $paragraphLines)) . '</p>';
        }
        if ($listItems !== []) {
            $out[] = '<ul class="lesson-list">' . implode('', $listItems) . '</ul>';
        }
    }
    return implode("\n", $out);
}
