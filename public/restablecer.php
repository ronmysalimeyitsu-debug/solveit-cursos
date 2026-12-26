<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (!headers_sent()) {
    header('Referrer-Policy: no-referrer', true);
}

$token = isset($_POST['token']) && is_string($_POST['token'])
    ? trim($_POST['token'])
    : (isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '');

$resetRow = $token !== '' ? find_valid_password_reset($token) : null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $passwordConfirm = isset($_POST['password_confirm']) && is_string($_POST['password_confirm']) ? $_POST['password_confirm'] : '';

    if (!csrf_verify($csrf)) {
        $error = 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.';
    } elseif ($resetRow === null) {
        $error = 'Este enlace expiró o ya fue utilizado. Solicita uno nuevo.';
    } elseif (strlen($password) < 8 || strlen($password) > 128) {
        $error = 'La nueva contraseña debe tener entre 8 y 128 caracteres.';
    } elseif (!hash_equals($password, $passwordConfirm)) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        $actualizado = consume_password_reset_token($token, $password);
        if (!$actualizado) {
            $resetRow = null;
            $error = 'Este enlace expiró o ya fue utilizado. Solicita uno nuevo.';
        } else {
            flash_set('success', 'Contraseña actualizada correctamente. Tus sesiones anteriores se cerraron por seguridad.');
            redirect('/login.php');
        }
    }
}

$pageTitle = 'Restablecer contraseña | Cursos SolveIT';
$activeNav = 'login';

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card">
<?php if ($resetRow === null): ?>
          <span class="eyebrow">Enlace no válido</span>
          <h1>Este enlace expiró o ya se usó</h1>
          <p class="auth-sub">Por seguridad, cada enlace de recuperación dura 1 hora y solo funciona una vez.</p>
          <a href="/recuperar.php" class="btn btn-cyan btn-lg btn-block">Solicitar un nuevo enlace</a>
<?php else: ?>
          <span class="eyebrow">Nueva contraseña</span>
          <h1>Restablecer acceso</h1>
          <p class="auth-sub">Define una nueva contraseña para <strong><?= e((string) $resetRow['email']) ?></strong>.</p>

<?php if ($error !== null): ?>
          <div class="alert alert-error" role="alert">
            <span><?= e($error) ?></span>
          </div>
<?php endif; ?>

          <form method="post" action="/restablecer.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">

            <div class="form-group">
              <label for="password">Nueva contraseña</label>
              <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" minlength="8" required>
              <span class="form-hint">Mínimo 8 caracteres.</span>
            </div>

            <div class="form-group">
              <label for="password_confirm">Confirmar nueva contraseña</label>
              <input type="password" id="password_confirm" name="password_confirm" class="form-control" autocomplete="new-password" minlength="8" required>
            </div>

            <button type="submit" class="btn btn-cyan btn-lg btn-block">Guardar contraseña</button>
          </form>
<?php endif; ?>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
