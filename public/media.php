<?php
declare(strict_types=1);

/*
 * Entrega protegida de videos y PDFs fuera de public/ (storage/media/).
 * Valida en CADA petición:
 *  1. Sesión activa
 *  2. Token HMAC temporal ligado a sesión + usuario + lección + tipo
 *  3. Inscripción ACTIVA en el curso (o rol admin con 2FA activo)
 *  4. Confinamiento realpath() dentro de storage/media/
 * Soporta HTTP 206 Partial Content (Range) para reproducción de video HTML5.
 */

require __DIR__ . '/../src/bootstrap.php';

$user = current_user();
if ($user === null) {
    http_response_code(403);
    exit('Acceso denegado.');
}

$leccionId = strict_positive_int($_GET['leccion'] ?? null);
$tipo = isset($_GET['tipo']) && is_string($_GET['tipo']) ? trim($_GET['tipo']) : '';
$token = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';
$descargar = isset($_GET['dl']) && $_GET['dl'] === '1';

if ($leccionId === null || !in_array($tipo, ['video', 'pdf'], true) || $token === '') {
    http_response_code(400);
    exit('Solicitud de archivo inválida.');
}

if (!verify_media_access_token((int) $user['id'], $leccionId, $tipo, $token)) {
    http_response_code(403);
    exit('Enlace de recurso inválido o vencido.');
}

$leccion = get_lesson_with_course($leccionId);
if ($leccion === null) {
    http_response_code(404);
    exit('Recurso no encontrado.');
}

$esAdminAutorizado = ($user['rol'] === 'admin' && is_admin_2fa_verified());
if (!$esAdminAutorizado) {
    $inscripcion = get_user_enrollment((int) $user['id'], (int) $leccion['curso_id']);
    if ($inscripcion === null || $inscripcion['estado'] !== 'ACTIVA') {
        http_response_code(403);
        exit('No tienes acceso activo a este curso.');
    }
}

$relative = $tipo === 'video' ? ($leccion['video_archivo'] ?? null) : ($leccion['pdf_archivo'] ?? null);
$filePath = resolve_media_path(is_string($relative) ? $relative : null);
if ($filePath === null) {
    http_response_code(404);
    exit('Archivo no disponible.');
}

$fileSize = (int) filesize($filePath);
$ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
$contentType = match ($ext) {
    'mp4'  => 'video/mp4',
    'webm' => 'video/webm',
    'pdf'  => 'application/pdf',
    default => 'application/octet-stream',
};

$downloadName = $tipo === 'pdf'
    ? (slugify((string) ($leccion['pdf_titulo'] ?: $leccion['titulo'])) ?: 'guia') . '.pdf'
    : 'leccion-' . $leccionId . '.' . $ext;

// Liberar lock de sesión antes de transmitir el archivo.
session_write_close();

while (ob_get_level() > 0) {
    ob_end_clean();
}

$disposition = ($descargar || ($tipo === 'pdf' && $descargar)) ? 'attachment' : 'inline';
header('Content-Type: ' . $contentType);
header('Content-Disposition: ' . $disposition . '; filename="' . $downloadName . '"');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Accept-Ranges: bytes');

if ($tipo === 'pdf' && !$descargar) {
    header('X-Frame-Options: SAMEORIGIN', true);
}

$start = 0;
$end = max(0, $fileSize - 1);

if (isset($_SERVER['HTTP_RANGE']) && is_string($_SERVER['HTTP_RANGE'])) {
    if (preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m) === 1) {
        if ($m[1] !== '') {
            $start = (int) $m[1];
        }
        if ($m[2] !== '') {
            $end = (int) $m[2];
        }
        if ($m[1] === '' && $m[2] !== '') {
            $suffix = (int) $m[2];
            $start = max(0, $fileSize - $suffix);
            $end = max(0, $fileSize - 1);
        }
        if ($start > $end || $start >= $fileSize) {
            http_response_code(416);
            header('Content-Range: bytes */' . $fileSize);
            exit;
        }
        $end = min($end, $fileSize - 1);
        http_response_code(206);
        header("Content-Range: bytes {$start}-{$end}/{$fileSize}");
    }
}

$length = ($fileSize === 0) ? 0 : ($end - $start + 1);
header('Content-Length: ' . $length);

if ($_SERVER['REQUEST_METHOD'] === 'HEAD' || $length === 0) {
    exit;
}

$fp = fopen($filePath, 'rb');
if ($fp === false) {
    http_response_code(500);
    exit;
}
if ($start > 0) {
    fseek($fp, $start);
}

$chunkSize = 65536;
$remaining = $length;
while (!feof($fp) && $remaining > 0 && connection_status() === CONNECTION_NORMAL) {
    $read = $remaining > $chunkSize ? $chunkSize : $remaining;
    $buffer = fread($fp, $read);
    if ($buffer === false || $buffer === '') {
        break;
    }
    echo $buffer;
    flush();
    $remaining -= strlen($buffer);
}
fclose($fp);
exit;
