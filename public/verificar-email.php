<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (!headers_sent()) {
    header('Referrer-Policy: no-referrer', true);
}

// Reenvío autenticado de correo de verificación (solo POST con CSRF + rate limit).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_auth();
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!csrf_verify($csrf)) {
        flash_set('error', 'Token de seguridad inválido. Intenta nuevamente.');
        redirect('/mis-cursos.php');
    }
    if ($user['email_verificado_at'] !== null) {
        flash_set('info', 'Tu correo electrónico ya está verificado.');
        redirect('/mis-cursos.php');
    }

    $ip = client_ip();
    if (rate_limit_exceeded('reenviar_verificacion', (string) $user['id'], $ip, 3, 6, 15)) {
        flash_set('warning', 'Ya enviamos varios correos de verificación recientemente. Espera 15 minutos antes de pedir otro.');
        redirect('/mis-cursos.php');
    }
    rate_limit_record('reenviar_verificacion', (string) $user['id'], $ip);

    $token = create_verification_token((int) $user['id']);
    $verifyUrl = app_url('/verificar-email.php?token=' . rawurlencode($token));
    $enviado = send_verification_email((string) $user['email'], (string) $user['nombre'], $verifyUrl);

    if ($enviado) {
        flash_set('success', 'Te enviamos un nuevo correo de verificación. Revisa tu bandeja.');
    } else {
        flash_set('error', 'No pudimos enviar el correo en este momento. Intenta más tarde.');
    }
    redirect('/mis-cursos.php');
}

$token = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';
$verificado = $token !== '' ? consume_verification_token($token) : false;

$pageTitle = 'Verificación de correo | Cursos SolveIT';
$activeNav = 'cursos';

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card auth-card-center">
<?php if ($verificado): ?>
          <span class="eyebrow">Correo confirmado</span>
          <h1>¡Listo! Tu correo está verificado</h1>
          <p class="auth-sub">Ya puedes realizar compras de forma segura y recibir tus comprobantes en Cursos SolveIT.</p>
          <a href="/" class="btn btn-cyan btn-lg btn-block">Explorar cursos</a>
<?php else: ?>
          <span class="eyebrow">Enlace no válido</span>
          <h1>No pudimos verificar tu correo</h1>
          <p class="auth-sub">El enlace expiró, ya fue utilizado o está incompleto. Puedes solicitar uno nuevo desde tu panel.</p>
          <a href="<?= current_user() !== null ? '/mis-cursos.php' : '/login.php' ?>" class="btn btn-primary btn-lg btn-block">
            <?= current_user() !== null ? 'Ir a Mis Cursos' : 'Iniciar sesión' ?>
          </a>
<?php endif; ?>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
