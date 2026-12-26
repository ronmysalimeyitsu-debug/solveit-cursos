<?php
declare(strict_types=1);

/*
 * Simulador local de correo electrónico (solo activo fuera de producción con MAIL_MODE=simulator).
 * Guarda los mensajes enviados en storage/mail_sim/inbox.json para probar verificación de correo,
 * recuperación de contraseña, comprobantes de compra y códigos 2FA sin Mailpit ni SMTP real.
 */

function mail_sim_enabled(): bool
{
    return env('APP_ENV') !== 'production' && (string) env('MAIL_MODE', 'smtp') === 'simulator';
}

function mail_sim_dir(): string
{
    $dir = RAIZ . '/storage/mail_sim';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

function mail_sim_inbox_file(): string
{
    return mail_sim_dir() . '/inbox.json';
}

/** Extrae enlaces locales y códigos 2FA de 6 dígitos presentes en el mensaje. */
function mail_sim_extract_helpers(string $textBody, string $htmlBody): array
{
    $links = [];
    $appBase = rtrim((string) env('APP_URL', 'http://localhost:8080'), '/');

    if (preg_match_all('#https?://[^\s"\'<>]+#i', $textBody, $matches)) {
        foreach ($matches[0] as $url) {
            $clean = rtrim($url, '.,;)');
            if (
                str_starts_with($clean, $appBase)
                || str_starts_with($clean, 'http://localhost:8080')
                || str_starts_with($clean, 'http://127.0.0.1:8080')
            ) {
                $path = (string) (parse_url($clean, PHP_URL_PATH) ?: '/');
                $query = (string) (parse_url($clean, PHP_URL_QUERY) ?: '');
                $relative = $path . ($query !== '' ? '?' . $query : '');
                if (!in_array($relative, $links, true)) {
                    $links[] = $relative;
                }
            }
        }
    }

    $code2fa = null;
    if (preg_match('/(?:c[oó]digo.*?)(\b\d{6}\b)/iu', $textBody, $cm)) {
        $code2fa = $cm[1];
    } elseif (preg_match('/>(\d{6})</', $htmlBody, $cm)) {
        $code2fa = $cm[1];
    }

    return ['links' => $links, 'code_2fa' => $code2fa];
}

function mail_sim_list(): array
{
    $file = mail_sim_inbox_file();
    if (!is_file($file)) {
        return [];
    }
    $raw = (string) file_get_contents($file);
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function mail_sim_store(
    string $toEmail,
    string $toName,
    string $fromEmail,
    string $fromName,
    string $subject,
    string $htmlBody,
    string $textBody
): bool {
    $file = mail_sim_inbox_file();
    $fh = @fopen($file, 'c+');
    if ($fh === false) {
        error_log('No se pudo abrir la bandeja local simulada: ' . $file);
        return false;
    }

    try {
        flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh);
        $messages = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : [];
        if (!is_array($messages)) {
            $messages = [];
        }

        $helpers = mail_sim_extract_helpers($textBody, $htmlBody);
        array_unshift($messages, [
            'id'         => 'mail_' . bin2hex(random_bytes(8)),
            'created_at' => gmdate('Y-m-d H:i:s') . ' UTC',
            'to_email'   => $toEmail,
            'to_name'    => $toName,
            'from_email' => $fromEmail,
            'from_name'  => $fromName,
            'subject'    => $subject,
            'html_body'  => $htmlBody,
            'text_body'  => $textBody,
            'links'      => $helpers['links'],
            'code_2fa'   => $helpers['code_2fa'],
        ]);

        // Conservar los 100 mensajes más recientes.
        $messages = array_slice($messages, 0, 100);

        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, (string) json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        return true;
    } catch (Throwable $ex) {
        error_log('Error guardando correo simulado: ' . $ex->getMessage());
        @flock($fh, LOCK_UN);
        fclose($fh);
        return false;
    }
}

function mail_sim_clear(): void
{
    $file = mail_sim_inbox_file();
    file_put_contents($file, '[]', LOCK_EX);
}
