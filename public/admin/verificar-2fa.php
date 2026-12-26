<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin_pending_2fa();
$next = safe_next_url(
    isset($_POST['next']) && is_string($_POST['next']) ? $_POST['next'] : (isset($_GET['next']) && is_string($_GET['next']) ? $_GET['next'] : null),
    '/admin/'
);
if (!str_starts_with($next, '/admin')) {
    $next = '/admin/';
}

if (is_admin_2fa_verified()) {
    redirect($next);
}

$error = null;
$info = null;
$ip = client_ip();

// Si llega por GET y no hay un código enviado recientemente en sesión, genera y envía uno.
start_session();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $lastSent = isset($_SESSION['admin_2fa_last_sent']) ? (int) $_SESSION['admin_2fa_last_sent'] : 0;
    if ((time() - $lastSent) > 30) {
        if (!rate_limit_exceeded('admin_2fa_envio', (string) $admin['id'], $ip, 5, 10, 15)) {
            rate_limit_record('admin_2fa_envio', (string) $admin['id'], $ip);
            $codigo = create_admin_2fa_code((int) $admin['id'], $ip);
            send_admin_2fa_email((string) $admin['email'], (string) $admin['nombre'], $codigo);
            $_SESSION['admin_2fa_last_sent'] = time();
            $info = 'Enviamos un código de 6 dígitos a tu correo administrador (vence en 5 minutos).';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? $_POST['accion'] : 'verificar';

    if (!csrf_verify($csrf)) {
        $error = 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.';
    } elseif ($accion === 'reenviar') {
        if (rate_limit_exceeded('admin_2fa_envio', (string) $admin['id'], $ip, 5, 10, 15)) {
            $error = 'Ya enviamos varios códigos recientemente. Espera 15 minutos antes de reintentar.';
        } else {
            rate_limit_record('admin_2fa_envio', (string) $admin['id'], $ip);
            $codigo = create_admin_2fa_code((int) $admin['id'], $ip);
            send_admin_2fa_email((string) $admin['email'], (string) $admin['nombre'], $codigo);
            $_SESSION['admin_2fa_last_sent'] = time();
            $info = 'Te enviamos un nuevo código de 6 dígitos. Los códigos anteriores fueron invalidados.';
        }
    } else {
        $codigoInput = isset($_POST['codigo']) && is_string($_POST['codigo']) ? trim($_POST['codigo']) : '';
        if (rate_limit_exceeded('admin_2fa', (string) $admin['id'], $ip, 5, 5, 15)) {
            $error = 'Demasiados intentos fallidos de verificación. Espera 15 minutos antes de intentar de nuevo.';
        } elseif (!verify_admin_2fa_code((int) $admin['id'], $codigoInput)) {
            rate_limit_record('admin_2fa', (string) $admin['id'], $ip);
            $error = 'Código inválido o vencido.';
        } else {
            rate_limit_clear('admin_2fa', (string) $admin['id'], $ip);
            unset($_SESSION['admin_2fa_last_sent']);
            mark_admin_2fa_verified();
            admin_log((int) $admin['id'], 'admin_2fa_verificado', 'usuario', (int) $admin['id'], 'Inicio de sesión administrador con 2FA');
            redirect($next);
        }
    }
}

$pageTitle = 'Verificación 2FA — Admin | Cursos SolveIT';
$activeNav = 'admin';

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card">
          <span class="eyebrow">Seguridad del panel</span>
          <h1>Verificación en dos pasos</h1>
          <p class="auth-sub">
            Ingresa el código de 6 dígitos enviado a <strong><?= e((string) $admin['email']) ?></strong>.
            <?php if (mail_sim_enabled()): ?> En local revisa la <a class="text-link" href="/simulador/correos.php" target="_blank" rel="noopener">bandeja de correos simulada</a>.<?php elseif (env('APP_ENV') === 'local'): ?> En local revisa Mailpit en <code>http://localhost:8025</code>.<?php endif; ?>
          </p>

<?php if ($error !== null): ?>
          <div class="alert alert-error" role="alert"><span><?= e($error) ?></span></div>
<?php endif; ?>
<?php if ($info !== null): ?>
          <div class="alert alert-info" role="status"><span><?= e($info) ?></span></div>
<?php endif; ?>

          <form method="post" action="/admin/verificar-2fa.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <input type="hidden" name="accion" value="verificar">

            <div class="form-group">
              <label for="codigo">Código de 6 dígitos</label>
              <input
                type="text"
                id="codigo"
                name="codigo"
                class="form-control"
                inputmode="numeric"
                pattern="[0-9]{6}"
                maxlength="6"
                autocomplete="one-time-code"
                required
              >
            </div>

            <button type="submit" class="btn btn-cyan btn-lg btn-block">Verificar y entrar</button>
          </form>

          <div class="auth-footer-links">
            <form method="post" action="/admin/verificar-2fa.php" class="alert-inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="next" value="<?= e($next) ?>">
              <input type="hidden" name="accion" value="reenviar">
              <button type="submit" class="alert-inline-btn">Reenviar código 2FA</button>
            </form>
          </div>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
