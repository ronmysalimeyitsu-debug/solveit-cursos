<?php
declare(strict_types=1);

/*
 * Cliente SMTP ligero sin dependencias externas.
 * Compatible con Mailpit en local (sin auth ni TLS) y con SMTP autenticado (STARTTLS/SSL) en hosting.
 */

function smtp_sanitize_header(string $value): string
{
    return trim(str_replace(["\r", "\n"], '', $value));
}

function smtp_write_all($socket, string $data): void
{
    $total = strlen($data);
    $written = 0;
    while ($written < $total) {
        $bytes = @fwrite($socket, substr($data, $written));
        if ($bytes === false || $bytes === 0) {
            throw new RuntimeException('No se pudo escribir datos en el socket SMTP.');
        }
        $written += $bytes;
    }
}

function smtp_read_response($socket): string
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function smtp_expect($socket, array $expectedCodes, string $step): string
{
    $response = smtp_read_response($socket);
    $code = (int) substr($response, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException("SMTP error en $step (código $code)");
    }
    return $response;
}

function smtp_send_command($socket, string $command, array $expectedCodes, string $step): string
{
    smtp_write_all($socket, $command . "\r\n");
    return smtp_expect($socket, $expectedCodes, $step);
}

/** Envía un correo multipart (texto plano + HTML) usando la configuración SMTP de .env. */
function send_mail(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): bool
{
    $toEmail = smtp_sanitize_header($toEmail);
    if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }

    $fromEmail = smtp_sanitize_header((string) env('MAIL_FROM', 'cursos@localhost'));
    $fromName = smtp_sanitize_header((string) env('MAIL_FROM_NAME', 'Cursos SolveIT'));
    $toName = smtp_sanitize_header($toName);
    $subject = smtp_sanitize_header($subject);

    if (mail_sim_enabled()) {
        return mail_sim_store($toEmail, $toName, $fromEmail, $fromName, $subject, $htmlBody, $textBody);
    }

    $host = (string) env('SMTP_HOST', 'localhost');
    $port = (int) env('SMTP_PORT', '1025');
    $user = (string) env('SMTP_USER', '');
    $pass = (string) env('SMTP_PASSWORD', '');
    $appHost = smtp_sanitize_header((string) (parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'));

    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer'      => env('APP_ENV') !== 'local',
            'verify_peer_name' => env('APP_ENV') !== 'local',
        ],
    ]);

    $socket = @stream_socket_client($remote, $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $context);
    if ($socket === false) {
        error_log("No se pudo conectar al servidor SMTP ($errno): $errstr");
        return false;
    }

    stream_set_timeout($socket, 10);

    try {
        smtp_expect($socket, [220], 'banner');
        $ehloResp = smtp_send_command($socket, "EHLO $appHost", [250], 'EHLO');

        if ($port === 587 && stripos($ehloResp, 'STARTTLS') !== false) {
            smtp_send_command($socket, 'STARTTLS', [220], 'STARTTLS');
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo activar TLS en SMTP.');
            }
            smtp_send_command($socket, "EHLO $appHost", [250], 'EHLO TLS');
        }

        if ($user !== '' && $pass !== '') {
            smtp_send_command($socket, 'AUTH LOGIN', [334], 'AUTH LOGIN');
            smtp_send_command($socket, base64_encode($user), [334], 'AUTH USER');
            smtp_send_command($socket, base64_encode($pass), [235], 'AUTH PASS');
        }

        $boundary = 'solveit_' . bin2hex(random_bytes(12));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $encodedToName = $toName !== '' ? '=?UTF-8?B?' . base64_encode($toName) . '?= ' : '';

        $headers = [
            "Date: " . date(DATE_RFC2822),
            "From: $encodedFromName <$fromEmail>",
            "To: {$encodedToName}<$toEmail>",
            "Subject: $encodedSubject",
            "Message-ID: <" . bin2hex(random_bytes(12)) . "@$appHost>",
            "MIME-Version: 1.0",
            "Content-Type: multipart/alternative; boundary=\"$boundary\"",
        ];

        $body = "--$boundary\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($textBody)) . "\r\n"
            . "--$boundary\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($htmlBody)) . "\r\n"
            . "--$boundary--\r\n";

        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        $message = preg_replace('/^\./m', '..', $message) ?? $message;

        smtp_send_command($socket, "MAIL FROM:<$fromEmail>", [250], 'MAIL FROM');
        smtp_send_command($socket, "RCPT TO:<$toEmail>", [250, 251], 'RCPT TO');
        smtp_send_command($socket, 'DATA', [354], 'DATA');
        smtp_write_all($socket, $message . "\r\n.\r\n");
        smtp_expect($socket, [250], 'DATA END');
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);
        return true;
    } catch (Throwable $ex) {
        error_log('Fallo al enviar correo SMTP: ' . $ex->getMessage());
        if (is_resource($socket)) {
            fclose($socket);
        }
        return false;
    }
}

/** Envuelve un correo HTML en la plantilla visual oficial de SolveIT Venezuela. */
function render_email_layout(string $eyebrow, string $title, string $introHtml, string $ctaLabel, string $ctaUrl, string $footerNote): string
{
    $safeEyebrow = e($eyebrow);
    $safeTitle = e($title);
    $safeCtaLabel = e($ctaLabel);
    $safeCtaUrl = e($ctaUrl);
    $safeFooterNote = e($footerNote);
    $year = date('Y');

    $ctaBlock = '';
    if ($ctaLabel !== '' && $ctaUrl !== '') {
        $ctaBlock = <<<HTML
              <p style="margin:0 0 24px;">
                <a href="{$safeCtaUrl}" style="display:inline-block;background:#00B0F0;color:#FFFFFF;text-decoration:none;font-weight:700;font-size:14px;padding:12px 24px;border-radius:9999px;">{$safeCtaLabel}</a>
              </p>
              <p style="margin:0;font-size:12px;line-height:1.6;color:#7880A4;word-break:break-all;">
                Si el botón no funciona, copia y pega este enlace en tu navegador:<br>
                <a href="{$safeCtaUrl}" style="color:#0091C8;">{$safeCtaUrl}</a>
              </p>
HTML;
    }

    return <<<HTML
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>{$safeTitle}</title>
</head>
<body style="margin:0;padding:0;background:#F7F9FD;font-family:'Plus Jakarta Sans',Arial,sans-serif;color:#3B4068;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="560" cellspacing="0" cellpadding="0" style="max-width:560px;width:100%;background:#FFFFFF;border:1px solid #E4E8F5;border-radius:20px;overflow:hidden;">
          <tr>
            <td style="background:#11153A;padding:24px 32px;">
              <span style="font-size:18px;font-weight:800;color:#FFFFFF;letter-spacing:0.02em;">SOLVE<span style="color:#00B0F0;">IT</span></span>
              <span style="font-size:11px;font-weight:700;color:#7DD8F7;letter-spacing:0.16em;margin-left:8px;padding-left:8px;border-left:1px solid #00B0F0;">CURSOS</span>
            </td>
          </tr>
          <tr>
            <td style="padding:32px;">
              <p style="margin:0 0 8px;font-size:11px;font-weight:800;letter-spacing:0.14em;text-transform:uppercase;color:#FF6B47;">{$safeEyebrow}</p>
              <h1 style="margin:0 0 16px;font-size:22px;line-height:1.25;color:#0D1033;">{$safeTitle}</h1>
              <div style="font-size:15px;line-height:1.65;color:#3B4068;margin-bottom:24px;">
                {$introHtml}
              </div>
{$ctaBlock}
            </td>
          </tr>
          <tr>
            <td style="background:#F7F9FD;border-top:1px solid #E4E8F5;padding:16px 32px;font-size:12px;color:#7880A4;">
              {$safeFooterNote}<br>© {$year} SolveIT Venezuela
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
}

function send_verification_email(string $toEmail, string $toName, string $verifyUrl): bool
{
    $safeName = e($toName);
    $html = render_email_layout(
        'VERIFICACIÓN DE CUENTA',
        'Confirma tu correo electrónico',
        "<p style='margin:0 0 12px;'>Hola <strong>{$safeName}</strong>,</p>"
        . "<p style='margin:0;'>Gracias por crear tu cuenta en Cursos SolveIT. Para habilitar las compras y proteger tu cuenta, confirma tu correo con el botón inferior. Este enlace vence en 24 horas y es de un solo uso.</p>",
        'Verificar mi correo',
        $verifyUrl,
        'Si no creaste esta cuenta, puedes ignorar este correo de forma segura.'
    );
    $text = "Hola {$toName},\n\n"
        . "Confirma tu correo electrónico en Cursos SolveIT abriendo este enlace (válido 24 horas, un solo uso):\n"
        . "{$verifyUrl}\n\n"
        . "Si no creaste esta cuenta, ignora este mensaje.";

    return send_mail($toEmail, $toName, 'Verifica tu correo en Cursos SolveIT', $html, $text);
}

function send_password_reset_email(string $toEmail, string $toName, string $resetUrl): bool
{
    $safeName = e($toName);
    $html = render_email_layout(
        'RECUPERACIÓN DE ACCESO',
        'Restablece tu contraseña',
        "<p style='margin:0 0 12px;'>Hola <strong>{$safeName}</strong>,</p>"
        . "<p style='margin:0;'>Recibimos una solicitud para restablecer tu contraseña en Cursos SolveIT. Este enlace es de un solo uso y vence en <strong>1 hora</strong>.</p>",
        'Cambiar mi contraseña',
        $resetUrl,
        'Si no solicitaste cambiar tu contraseña, no hagas nada: tu clave actual sigue segura.'
    );
    $text = "Hola {$toName},\n\n"
        . "Para restablecer tu contraseña en Cursos SolveIT abre este enlace (válido 1 hora, un solo uso):\n"
        . "{$resetUrl}\n\n"
        . "Si no realizaste esta solicitud, ignora este mensaje.";

    return send_mail($toEmail, $toName, 'Restablece tu contraseña - Cursos SolveIT', $html, $text);
}

function send_purchase_confirmation_email(
    string $toEmail,
    string $toName,
    string $cursoTitulo,
    string $montoFormateado,
    string $proveedorLabel,
    string $referencia,
    string $aulaUrl
): bool {
    $safeName = e($toName);
    $safeCurso = e($cursoTitulo);
    $safeMonto = e($montoFormateado);
    $safeProv = e($proveedorLabel);
    $safeRef = e($referencia);

    $html = render_email_layout(
        'INSCRIPCIÓN ACTIVA',
        'Tu compra fue confirmada',
        "<p style='margin:0 0 12px;'>Hola <strong>{$safeName}</strong>,</p>"
        . "<p style='margin:0 0 14px;'>Confirmamos tu pago por el curso <strong>{$safeCurso}</strong>. Ya tienes acceso completo a tu aula privada.</p>"
        . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background:#F7F9FD;border:1px solid #E4E8F5;border-radius:12px;padding:12px 16px;font-size:14px;'>"
        . "<tr><td style='padding:4px 0;color:#7880A4;'>Referencia:</td><td style='padding:4px 0;text-align:right;font-weight:700;color:#0D1033;'>{$safeRef}</td></tr>"
        . "<tr><td style='padding:4px 0;color:#7880A4;'>Método de pago:</td><td style='padding:4px 0;text-align:right;font-weight:700;color:#0D1033;'>{$safeProv}</td></tr>"
        . "<tr><td style='padding:4px 0;color:#7880A4;'>Monto confirmado:</td><td style='padding:4px 0;text-align:right;font-weight:700;color:#0D1033;'>{$safeMonto}</td></tr>"
        . "</table>",
        'Entrar al curso',
        $aulaUrl,
        'Comprobante informativo de acceso. SolveIT nunca almacena datos de tarjetas.'
    );
    $text = "Hola {$toName},\n\n"
        . "Confirmamos tu pago por el curso: {$cursoTitulo}.\n"
        . "Referencia: {$referencia}\n"
        . "Método de pago: {$proveedorLabel}\n"
        . "Monto confirmado: {$montoFormateado}\n\n"
        . "Ingresa al aula privada aquí:\n{$aulaUrl}\n\n"
        . "SolveIT Venezuela";

    return send_mail($toEmail, $toName, 'Acceso activado: ' . $cursoTitulo, $html, $text);
}

function send_admin_2fa_email(string $toEmail, string $toName, string $codigo): bool
{
    $safeName = e($toName);
    $safeCode = e($codigo);
    $html = render_email_layout(
        'VERIFICACIÓN EN DOS PASOS',
        'Tu código de acceso al panel',
        "<p style='margin:0 0 12px;'>Hola <strong>{$safeName}</strong>,</p>"
        . "<p style='margin:0 0 16px;'>Usa el siguiente código de un solo uso para ingresar al Panel de Administración. Vence en <strong>5 minutos</strong>.</p>"
        . "<p style='margin:0;text-align:center;font-size:32px;font-weight:800;letter-spacing:0.28em;color:#11153A;background:#EEF7FF;border:1px solid #00B0F0;border-radius:12px;padding:16px;'>{$safeCode}</p>",
        '',
        '',
        'Si no intentaste ingresar al panel de administración, cambia tu contraseña de inmediato.'
    );
    $text = "Hola {$toName},\n\n"
        . "Tu código de verificación en dos pasos para el Panel de Administración SolveIT es: {$codigo}\n"
        . "Vence en 5 minutos y es de un solo uso.\n\n"
        . "Si no realizaste este intento, cambia tu contraseña de inmediato.";

    return send_mail($toEmail, $toName, 'Código 2FA de administración - Cursos SolveIT', $html, $text);
}
