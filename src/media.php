<?php
declare(strict_types=1);

/*
 * Protección y gestión de archivos multimedia (videos y PDFs) fuera de public/.
 * Los archivos viven en storage/media/ y solo se sirven a través de public/media.php
 * previa validación de sesión, inscripción ACTIVA y token HMAC temporal ligado a la sesión.
 */

function media_base_dir(): string
{
    $dir = RAIZ . '/storage/media';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

/** Clave de firma HMAC derivada de sesión + entorno (nunca expuesta al cliente). */
function media_signing_secret(): string
{
    start_session();
    if (!isset($_SESSION['media_secret']) || !is_string($_SESSION['media_secret']) || strlen($_SESSION['media_secret']) < 32) {
        $_SESSION['media_secret'] = bin2hex(random_bytes(32));
    }
    $envSalt = (string) env('DB_PASSWORD', '') . '|' . (string) env('APP_URL', '');
    return hash('sha256', $_SESSION['media_secret'] . '|' . $envSalt);
}

/** Genera un token HMAC temporal (ventana de 2 horas) ligado al usuario, sesión, lección y tipo. */
function media_access_token(int $userId, int $leccionId, string $tipo, ?int $bucket = null): string
{
    start_session();
    $slot = $bucket ?? (int) floor(time() / 3600);
    $payload = implode('|', [session_id(), $userId, $leccionId, $tipo, $slot]);
    return hash_hmac('sha256', $payload, media_signing_secret());
}

/** Verifica el token HMAC aceptando la ventana horaria actual y la inmediatamente anterior. */
function verify_media_access_token(int $userId, int $leccionId, string $tipo, string $token): bool
{
    $token = trim($token);
    if (strlen($token) !== 64) {
        return false;
    }
    $currentSlot = (int) floor(time() / 3600);
    foreach ([$currentSlot, $currentSlot - 1] as $slot) {
        $expected = media_access_token($userId, $leccionId, $tipo, $slot);
        if (hash_equals($expected, $token)) {
            return true;
        }
    }
    return false;
}

/** Construye la URL protegida servida por /media.php. */
function protected_media_url(int $userId, int $leccionId, string $tipo, bool $download = false): string
{
    $token = media_access_token($userId, $leccionId, $tipo);
    $params = [
        'leccion' => $leccionId,
        'tipo'    => $tipo,
        'token'   => $token,
    ];
    if ($download) {
        $params['dl'] = '1';
    }
    return '/media.php?' . http_build_query($params);
}

/** Resuelve una ruta relativa dentro de storage/media/ impidiendo path traversal. */
function resolve_media_path(?string $relativePath): ?string
{
    if ($relativePath === null) {
        return null;
    }
    $clean = trim(str_replace('\\', '/', $relativePath));
    if ($clean === '' || str_contains($clean, "\0") || str_starts_with($clean, '/') || str_contains($clean, '..')) {
        return null;
    }
    $baseReal = realpath(media_base_dir());
    if ($baseReal === false) {
        return null;
    }
    $full = realpath($baseReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean));
    if ($full === false || !is_file($full)) {
        return null;
    }
    $basePrefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($full, $basePrefix)) {
        return null;
    }
    return $full;
}

/**
 * Almacena un archivo subido desde el panel admin en storage/media/uploads/.
 * Valida extensión y MIME real (finfo) para aceptar solo MP4, WebM o PDF.
 */
function store_uploaded_media(array $file, string $tipo): array
{
    if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'No se pudo recibir el archivo subido.'];
    }
    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Archivo temporal inválido.'];
    }

    $size = (int) ($file['size'] ?? 0);
    $maxBytes = ($tipo === 'video') ? (250 * 1024 * 1024) : (25 * 1024 * 1024);
    if ($size <= 0 || $size > $maxBytes) {
        return ['ok' => false, 'error' => $tipo === 'video' ? 'El video supera el máximo permitido (250 MB).' : 'El PDF supera el máximo permitido (25 MB).'];
    }

    $allowed = ($tipo === 'video')
        ? ['mp4' => 'video/mp4', 'webm' => 'video/webm']
        : ['pdf' => 'application/pdf'];

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!array_key_exists($ext, $allowed)) {
        return ['ok' => false, 'error' => $tipo === 'video' ? 'Solo se permiten videos MP4 o WebM.' : 'Solo se permiten archivos PDF.'];
    }

    $detectedMime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
    } else {
        $detectedMime = $allowed[$ext];
    }

    $validMimes = ($tipo === 'video')
        ? ['video/mp4', 'video/webm', 'application/octet-stream']
        : ['application/pdf'];

    if (!in_array($detectedMime, $validMimes, true)) {
        return ['ok' => false, 'error' => 'El tipo de contenido del archivo no coincide con el formato esperado.'];
    }

    $subdir = 'uploads';
    $targetDir = media_base_dir() . DIRECTORY_SEPARATOR . $subdir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true)) {
        return ['ok' => false, 'error' => 'No se pudo preparar la carpeta privada de medios.'];
    }

    $filename = $tipo . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'No se pudo guardar el archivo en el servidor.'];
    }
    @chmod($destPath, 0640);

    return ['ok' => true, 'relative_path' => $subdir . '/' . $filename];
}
