<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$enviado = false;
$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $email = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
    $ip = client_ip();

    if (!csrf_verify($csrf)) {
        $error = 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.';
    } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $error = 'Ingresa un correo electrónico válido.';
    } elseif (rate_limit_exceeded('recuperar', $email, $ip, 3, 8, 15)) {
        $error = 'Demasiadas solicitudes de recuperación en poco tiempo. Espera 15 minutos e intenta de nuevo.';
    } else {
        rate_limit_record('recuperar', $email, $ip);
        // Siempre mostramos el mismo mensaje para evitar enumeración de cuentas.
        $enviado = true;

        $stmt = db()->prepare('SELECT id, nombre, email FROM usuarios WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        if ($usuario) {
            $token = create_password_reset_token((int) $usuario['id']);
            $resetUrl = app_url('/restablecer.php?token=' . rawurlencode($token));
            send_password_reset_email((string) $usuario['email'], (string) $usuario['nombre'], $resetUrl);
        }
    }
}

$pageTitle = 'Recuperar contraseña | Cursos SolveIT';
$pageDescription = 'Solicita un enlace temporal de un solo uso para restablecer tu contraseña.';
$activeNav = 'login';

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card">
          <span class="eyebrow">Recuperación de acceso</span>
          <h1>¿Olvidaste tu contraseña?</h1>

<?php if ($enviado): ?>
          <div class="alert alert-success" role="status">
            <span>Si el correo <strong><?= e($email) ?></strong> está registrado, te enviamos un enlace para restablecer tu contraseña. Es válido por 1 hora y de un solo uso.</span>
          </div>
          <p class="auth-sub">
            Revisa tu bandeja de entrada o spam.<?php if (mail_sim_enabled()): ?> En entorno local, abre la <a class="text-link" href="/simulador/correos.php" target="_blank" rel="noopener">bandeja de correos simulada</a>.<?php elseif (env('APP_ENV') === 'local'): ?> En entorno local, abre Mailpit en <code>http://localhost:8025</code>.<?php endif; ?>
          </p>
          <a href="/login.php" class="btn btn-primary btn-lg btn-block">Volver a iniciar sesión</a>
<?php else: ?>
          <p class="auth-sub">Te enviaremos un enlace temporal (válido 1 hora) para crear una nueva contraseña.</p>

<?php if ($error !== null): ?>
          <div class="alert alert-error" role="alert">
            <span><?= e($error) ?></span>
          </div>
<?php endif; ?>

          <form method="post" action="/recuperar.php" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
              <label for="email">Correo electrónico</label>
              <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>" autocomplete="email" required>
            </div>

            <button type="submit" class="btn btn-cyan btn-lg btn-block">Enviar enlace</button>
          </form>

          <div class="auth-footer-links">
            <a href="/login.php" class="text-link">Volver a iniciar sesión</a>
          </div>
<?php endif; ?>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
