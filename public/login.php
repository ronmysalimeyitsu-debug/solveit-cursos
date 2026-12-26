<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$next = safe_next_url(
    isset($_POST['next']) && is_string($_POST['next']) ? $_POST['next'] : (isset($_GET['next']) && is_string($_GET['next']) ? $_GET['next'] : null),
    '/mis-cursos.php'
);

$existingUser = current_user();
if ($existingUser !== null) {
    if ($existingUser['rol'] === 'admin' && !is_admin_2fa_verified()) {
        redirect('/admin/verificar-2fa.php');
    }
    redirect($next);
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $email = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $ip = client_ip();

    if (!csrf_verify($csrf)) {
        $error = 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.';
    } elseif ($email === '' || $password === '') {
        $error = 'Correo o contraseña incorrectos.';
    } elseif (login_rate_limited($email, $ip)) {
        $error = 'Demasiados intentos fallidos. Por seguridad, espera 15 minutos antes de volver a intentarlo.';
    } else {
        $stmt = db()->prepare(
            'SELECT id, nombre, email, password_hash, rol, session_version
               FROM usuarios
              WHERE email = ?
              LIMIT 1'
        );
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        $hashAComparar = $usuario
            ? (string) $usuario['password_hash']
            : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

        $passwordValida = password_verify($password, $hashAComparar);

        if (!$usuario || !$passwordValida) {
            record_failed_login($email, $ip);
            $error = 'Correo o contraseña incorrectos.';
        } else {
            clear_login_attempts($email, $ip);
            login_user($usuario);

            if ($usuario['rol'] === 'admin') {
                $codigo = create_admin_2fa_code((int) $usuario['id'], $ip);
                send_admin_2fa_email((string) $usuario['email'], (string) $usuario['nombre'], $codigo);
                $adminNext = str_starts_with($next, '/admin') ? $next : '/admin/';
                redirect('/admin/verificar-2fa.php?next=' . rawurlencode($adminNext));
            }
            redirect($next);
        }
    }
}

$pageTitle = 'Iniciar sesión | Cursos SolveIT';
$pageDescription = 'Accede a tu cuenta de Cursos SolveIT para continuar tus programas.';
$activeNav = 'login';

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card">
          <span class="eyebrow">Área de estudiantes</span>
          <h1>Iniciar sesión</h1>
          <p class="auth-sub">Ingresa con tu correo y contraseña para acceder a tus cursos.</p>

<?php if ($error !== null): ?>
          <div class="alert alert-error" role="alert">
            <span><?= e($error) ?></span>
          </div>
<?php endif; ?>

          <form method="post" action="/login.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">

            <div class="form-group">
              <label for="email">Correo electrónico</label>
              <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>" autocomplete="email" required>
            </div>

            <div class="form-group">
              <div class="form-row-between">
                <label for="password">Contraseña</label>
                <a href="/recuperar.php" class="text-link">¿Olvidaste tu contraseña?</a>
              </div>
              <input type="password" id="password" name="password" class="form-control" autocomplete="current-password" required>
            </div>

            <button type="submit" class="btn btn-cyan btn-lg btn-block">Entrar</button>
          </form>

          <div class="auth-footer-links">
            ¿Aún no tienes cuenta? <a href="/registro.php?next=<?= rawurlencode($next) ?>" class="text-link">Crear cuenta</a>
          </div>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
