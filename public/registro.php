<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$next = safe_next_url(
    isset($_POST['next']) && is_string($_POST['next']) ? $_POST['next'] : (isset($_GET['next']) && is_string($_GET['next']) ? $_GET['next'] : null),
    '/mis-cursos.php'
);

if (current_user() !== null) {
    redirect($next);
}

$error = null;
$nombre = '';
$email = '';
$telefono = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $nombre = isset($_POST['nombre']) && is_string($_POST['nombre']) ? trim($_POST['nombre']) : '';
    $email = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
    $telefono = isset($_POST['telefono']) && is_string($_POST['telefono']) ? trim($_POST['telefono']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $passwordConfirm = isset($_POST['password_confirm']) && is_string($_POST['password_confirm']) ? $_POST['password_confirm'] : '';
    $ip = client_ip();

    if (!csrf_verify($csrf)) {
        $error = 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.';
    } elseif (rate_limit_exceeded('registro', $email !== '' ? $email : 'anon', $ip, 3, 5, 60)) {
        $error = 'Se alcanzó el límite de registros temporales. Espera 1 hora antes de intentar de nuevo.';
    } elseif (mb_strlen($nombre, 'UTF-8') < 2 || mb_strlen($nombre, 'UTF-8') > 120) {
        $error = 'Ingresa tu nombre completo (entre 2 y 120 caracteres).';
    } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
        $error = 'Ingresa un correo electrónico válido.';
    } elseif ($telefono !== '' && preg_match('/^[0-9+\-\s()]{7,25}$/', $telefono) !== 1) {
        $error = 'Ingresa un número de teléfono válido (o déjalo vacío).';
    } elseif (strlen($password) < 8 || strlen($password) > 128) {
        $error = 'La contraseña debe tener entre 8 y 128 caracteres.';
    } elseif (!hash_equals($password, $passwordConfirm)) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        rate_limit_record('registro', $email, $ip);
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = db()->prepare(
                'INSERT INTO usuarios (nombre, email, telefono, password_hash, rol, session_version)
                 VALUES (?, ?, ?, ?, \'estudiante\', 1)'
            );
            $stmt->execute([$nombre, $email, $telefono !== '' ? $telefono : null, $passwordHash]);
            $usuarioId = (int) db()->lastInsertId();

            $verifyToken = create_verification_token($usuarioId);
            $verifyUrl = app_url('/verificar-email.php?token=' . rawurlencode($verifyToken));
            $correoEnviado = send_verification_email($email, $nombre, $verifyUrl);

            login_user(['id' => $usuarioId, 'rol' => 'estudiante', 'session_version' => 1]);
            if ($correoEnviado) {
                flash_set('success', '¡Cuenta creada! Revisa tu correo y confirma tu dirección para habilitar las compras.');
            } else {
                flash_set('warning', 'Cuenta creada. No pudimos enviar el correo de verificación en este momento; puedes reenviarlo desde Mis Cursos.');
            }
            redirect($next);
        } catch (PDOException $ex) {
            if ((string) $ex->getCode() === '23000') {
                $error = 'Ya existe una cuenta registrada con ese correo. Inicia sesión o recupera tu contraseña.';
            } else {
                error_log('Error al registrar usuario: ' . $ex->getMessage());
                $error = 'Ocurrió un error al crear tu cuenta. Intenta nuevamente.';
            }
        }
    }
}

$pageTitle = 'Crear cuenta | Cursos SolveIT';
$pageDescription = 'Regístrate en Cursos SolveIT para acceder al catálogo y tu aula privada.';
$activeNav = 'registro';

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card">
          <span class="eyebrow">Registro de estudiantes</span>
          <h1>Crea tu cuenta</h1>
          <p class="auth-sub">Verifica tu correo al registrarte para comprar cursos y recibir tus comprobantes.</p>

<?php if ($error !== null): ?>
          <div class="alert alert-error" role="alert">
            <span><?= e($error) ?></span>
          </div>
<?php endif; ?>

          <form method="post" action="/registro.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">

            <div class="form-group">
              <label for="nombre">Nombre y apellido</label>
              <input type="text" id="nombre" name="nombre" class="form-control" value="<?= e($nombre) ?>" autocomplete="name" maxlength="120" required>
            </div>

            <div class="form-group">
              <label for="email">Correo electrónico</label>
              <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>" autocomplete="email" maxlength="190" required>
            </div>

            <div class="form-group">
              <label for="telefono">Teléfono / WhatsApp <span class="text-muted">(opcional)</span></label>
              <input type="tel" id="telefono" name="telefono" class="form-control" value="<?= e($telefono) ?>" autocomplete="tel" maxlength="25" placeholder="+58 412 0000000">
            </div>

            <div class="form-group">
              <label for="password">Contraseña</label>
              <input type="password" id="password" name="password" class="form-control" autocomplete="new-password" minlength="8" required>
              <span class="form-hint">Mínimo 8 caracteres.</span>
            </div>

            <div class="form-group">
              <label for="password_confirm">Confirmar contraseña</label>
              <input type="password" id="password_confirm" name="password_confirm" class="form-control" autocomplete="new-password" minlength="8" required>
            </div>

            <button type="submit" class="btn btn-cyan btn-lg btn-block">Crear cuenta</button>
          </form>

          <div class="auth-footer-links">
            ¿Ya tienes cuenta? <a href="/login.php?next=<?= rawurlencode($next) ?>" class="text-link">Inicia sesión</a>
          </div>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
