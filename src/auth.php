<?php
declare(strict_types=1);

/*
 * Autenticación, CSRF, límites de intentos unificados (rate_limits),
 * validación de session_version, sesiones cortas y 2FA para administradores.
 */

const STUDENT_IDLE_TIMEOUT_SECONDS = 7200; // 2 horas
const ADMIN_IDLE_TIMEOUT_SECONDS   = 900;  // 15 minutos
const ADMIN_ABS_TIMEOUT_SECONDS    = 7200; // 2 horas

/** Inicia la sesión solo si aún no está activa. */
function start_session(): void
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
        session_start();
    }
}

/** Obtiene o genera el token CSRF de la sesión actual. */
function csrf_token(): string
{
    start_session();
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || strlen($_SESSION['csrf_token']) < 32) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Devuelve el campo hidden HTML con el token CSRF. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Verifica un token CSRF usando comparación en tiempo constante. */
function csrf_verify(?string $token): bool
{
    start_session();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '' || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($sessionToken, $token);
}

/** Extrae el token CSRF enviado por formulario POST o por cabecera X-CSRF-Token. */
function csrf_token_from_request(): ?string
{
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (is_string($header) && $header !== '') {
        return $header;
    }
    $post = $_POST['csrf_token'] ?? null;
    return is_string($post) && $post !== '' ? $post : null;
}

/** Limpia solo los datos de autenticación de la sesión actual. */
function clear_auth_session_data(): void
{
    unset(
        $_SESSION['user_id'],
        $_SESSION['session_version'],
        $_SESSION['auth_started_at'],
        $_SESSION['last_activity_at'],
        $_SESSION['admin_2fa_verified_at'],
        $_SESSION['admin_2fa_pending']
    );
}

/** Devuelve el usuario autenticado (validado en BD, session_version y expiración) o null. */
function current_user(): ?array
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    if (PHP_SAPI === 'cli') {
        return null;
    }

    start_session();
    $userId = $_SESSION['user_id'] ?? null;
    $id = strict_positive_int($userId);
    if ($id === null) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT id, nombre, email, telefono, rol, session_version, email_verificado_at, created_at
           FROM usuarios
          WHERE id = ?
          LIMIT 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        clear_auth_session_data();
        return null;
    }

    // Invalidación global si la contraseña cambió o el admin cerró sesiones.
    $sessVersion = isset($_SESSION['session_version']) ? (int) $_SESSION['session_version'] : 0;
    if ($sessVersion !== (int) $row['session_version']) {
        clear_auth_session_data();
        return null;
    }

    $now = time();
    $lastActivity = isset($_SESSION['last_activity_at']) ? (int) $_SESSION['last_activity_at'] : $now;
    $startedAt = isset($_SESSION['auth_started_at']) ? (int) $_SESSION['auth_started_at'] : $now;
    $isAdmin = ($row['rol'] === 'admin');

    if ($isAdmin) {
        if (($now - $lastActivity) > ADMIN_IDLE_TIMEOUT_SECONDS || ($now - $startedAt) > ADMIN_ABS_TIMEOUT_SECONDS) {
            clear_auth_session_data();
            return null;
        }
    } else {
        if (($now - $lastActivity) > STUDENT_IDLE_TIMEOUT_SECONDS) {
            clear_auth_session_data();
            return null;
        }
    }

    $_SESSION['last_activity_at'] = $now;
    $row['id'] = (int) $row['id'];
    $row['session_version'] = (int) $row['session_version'];
    $user = $row;
    return $user;
}

/** Exige sesión activa en vistas HTML; si no, redirige al login conservando ?next=. */
function require_auth(): array
{
    $user = current_user();
    if ($user !== null) {
        return $user;
    }
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/mis-cursos.php');
    $safeNext = safe_next_url($requestUri, '/mis-cursos.php');
    redirect('/login.php?next=' . rawurlencode($safeNext));
}

/** Exige sesión activa en endpoints JSON; si no, responde 401. */
function require_auth_json(): array
{
    $user = current_user();
    if ($user !== null) {
        return $user;
    }
    json_response(['ok' => false, 'error' => 'Debes iniciar sesión para continuar.'], 401);
}

/** Inicia sesión autenticada regenerando el ID de sesión para prevenir session fixation. */
function login_user(array $user): void
{
    start_session();
    session_regenerate_id(true);
    $now = time();
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['session_version'] = (int) ($user['session_version'] ?? 1);
    $_SESSION['auth_started_at'] = $now;
    $_SESSION['last_activity_at'] = $now;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    unset($_SESSION['admin_2fa_verified_at']);
    if (($user['rol'] ?? 'estudiante') === 'admin') {
        $_SESSION['admin_2fa_pending'] = true;
    } else {
        unset($_SESSION['admin_2fa_pending']);
    }
}

/** Marca el segundo factor de administrador como verificado (sesión corta). */
function mark_admin_2fa_verified(): void
{
    start_session();
    session_regenerate_id(true);
    $now = time();
    $_SESSION['admin_2fa_verified_at'] = $now;
    $_SESSION['auth_started_at'] = $now;
    $_SESSION['last_activity_at'] = $now;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    unset($_SESSION['admin_2fa_pending']);
}

/** Indica si el administrador actual completó el 2FA dentro de la ventana de sesión corta. */
function is_admin_2fa_verified(): bool
{
    start_session();
    $verifiedAt = isset($_SESSION['admin_2fa_verified_at']) ? (int) $_SESSION['admin_2fa_verified_at'] : 0;
    if ($verifiedAt <= 0) {
        return false;
    }
    return (time() - $verifiedAt) <= ADMIN_ABS_TIMEOUT_SECONDS;
}

/** Exige rol admin autenticado (aún sin completar 2FA) para la pantalla de verificación 2FA. */
function require_admin_pending_2fa(): array
{
    $user = require_auth();
    if ($user['rol'] !== 'admin') {
        http_response_code(403);
        exit('Acceso denegado: se requiere rol de administrador.');
    }
    return $user;
}

/** Exige rol admin validado en servidor en cada petición + 2FA activo + sesión corta. */
function require_admin(): array
{
    $user = current_user();
    if ($user === null) {
        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/admin/');
        $safeNext = safe_next_url($requestUri, '/admin/');
        flash_set('info', 'Inicia sesión con tu cuenta administradora para continuar.');
        redirect('/login.php?next=' . rawurlencode($safeNext));
    }

    if ($user['rol'] !== 'admin') {
        http_response_code(403);
        exit('Acceso denegado: se requiere rol de administrador.');
    }

    if (!is_admin_2fa_verified()) {
        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/admin/');
        $safeNext = safe_next_url($requestUri, '/admin/');
        redirect('/admin/verificar-2fa.php?next=' . rawurlencode($safeNext));
    }

    return $user;
}

/** Cierra completamente la sesión y elimina la cookie. */
function logout_user(): void
{
    start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]
        );
    }
    session_destroy();
}

/* ─────────────────────────── LÍMITES DE INTENTOS (rate_limits) ─────────────────────────── */

function rate_limit_exceeded(string $accion, string $identificador, string $ip, int $maxPorId, int $maxPorIp, int $minutos): bool
{
    $idNorm = strtolower(trim($identificador));
    $negMinutos = -max(1, $minutos);
    $stmt = db()->prepare(
        'SELECT
           (SELECT COUNT(*) FROM rate_limits WHERE accion = :accion_id AND identificador = :id AND attempted_at >= TIMESTAMPADD(MINUTE, :min_id, NOW())) AS por_id,
           (SELECT COUNT(*) FROM rate_limits WHERE accion = :accion_ip AND ip_address = :ip AND attempted_at >= TIMESTAMPADD(MINUTE, :min_ip, NOW())) AS por_ip'
    );
    $stmt->bindValue(':accion_id', $accion, PDO::PARAM_STR);
    $stmt->bindValue(':id', $idNorm, PDO::PARAM_STR);
    $stmt->bindValue(':min_id', $negMinutos, PDO::PARAM_INT);
    $stmt->bindValue(':accion_ip', $accion, PDO::PARAM_STR);
    $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
    $stmt->bindValue(':min_ip', $negMinutos, PDO::PARAM_INT);
    $stmt->execute();
    $counts = $stmt->fetch();
    if (!$counts) {
        return false;
    }
    return ((int) $counts['por_id'] >= $maxPorId) || ((int) $counts['por_ip'] >= $maxPorIp);
}

function rate_limit_record(string $accion, string $identificador, string $ip): void
{
    $idNorm = strtolower(trim($identificador));
    db()->prepare('INSERT INTO rate_limits (accion, identificador, ip_address) VALUES (?, ?, ?)')
        ->execute([$accion, $idNorm, $ip]);

    if (random_int(1, 10) === 1) {
        db()->exec('DELETE FROM rate_limits WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)');
    }
}

function rate_limit_clear(string $accion, string $identificador, ?string $ip = null): void
{
    $idNorm = strtolower(trim($identificador));
    if ($ip !== null) {
        db()->prepare('DELETE FROM rate_limits WHERE accion = ? AND identificador = ? AND ip_address = ?')
            ->execute([$accion, $idNorm, $ip]);
    } else {
        db()->prepare('DELETE FROM rate_limits WHERE accion = ? AND identificador = ?')
            ->execute([$accion, $idNorm]);
    }
}

// Wrappers claros para login
function login_rate_limited(string $email, string $ip): bool
{
    return rate_limit_exceeded('login', $email, $ip, 5, 5, 15);
}

function record_failed_login(string $email, string $ip): void
{
    rate_limit_record('login', $email, $ip);
}

function clear_login_attempts(string $email, string $ip): void
{
    rate_limit_clear('login', $email, $ip);
}

/* ─────────────────────────── TOKENS DE VERIFICACIÓN Y RESET ─────────────────────────── */

function create_verification_token(int $usuarioId): string
{
    $pdo = db();
    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);

    $pdo->prepare('UPDATE email_verificaciones SET used_at = NOW() WHERE usuario_id = ? AND used_at IS NULL')
        ->execute([$usuarioId]);

    $pdo->prepare(
        'INSERT INTO email_verificaciones (usuario_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))'
    )->execute([$usuarioId, $tokenHash]);

    return $rawToken;
}

function consume_verification_token(string $rawToken): bool
{
    $token = trim($rawToken);
    if ($token === '' || strlen($token) < 32) {
        return false;
    }
    $hash = hash('sha256', $token);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT id, usuario_id
               FROM email_verificaciones
              WHERE token_hash = ?
                AND used_at IS NULL
                AND expires_at > NOW()
              LIMIT 1
              FOR UPDATE'
        );
        $stmt->execute([$hash]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('UPDATE email_verificaciones SET used_at = NOW() WHERE usuario_id = ? AND used_at IS NULL')
            ->execute([(int) $row['usuario_id']]);
        $pdo->prepare('UPDATE usuarios SET email_verificado_at = COALESCE(email_verificado_at, NOW()) WHERE id = ?')
            ->execute([(int) $row['usuario_id']]);
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function create_password_reset_token(int $usuarioId): string
{
    $pdo = db();
    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);

    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE usuario_id = ? AND used_at IS NULL')
        ->execute([$usuarioId]);

    $pdo->prepare(
        'INSERT INTO password_resets (usuario_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
    )->execute([$usuarioId, $tokenHash]);

    return $rawToken;
}

function find_valid_password_reset(string $rawToken): ?array
{
    $token = trim($rawToken);
    if ($token === '' || strlen($token) < 32) {
        return null;
    }
    $hash = hash('sha256', $token);
    $stmt = db()->prepare(
        'SELECT pr.id, pr.usuario_id, u.email, u.nombre
           FROM password_resets pr
           JOIN usuarios u ON u.id = pr.usuario_id
          WHERE pr.token_hash = ?
            AND pr.used_at IS NULL
            AND pr.expires_at > NOW()
          LIMIT 1'
    );
    $stmt->execute([$hash]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Actualiza contraseña, incrementa session_version y limpia intentos previos de login del correo. */
function consume_password_reset_token(string $rawToken, string $newPassword): bool
{
    $token = trim($rawToken);
    if ($token === '' || strlen($token) < 32) {
        return false;
    }
    $hash = hash('sha256', $token);
    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT pr.id, pr.usuario_id, u.email
               FROM password_resets pr
               JOIN usuarios u ON u.id = pr.usuario_id
              WHERE pr.token_hash = ?
                AND pr.used_at IS NULL
                AND pr.expires_at > NOW()
              LIMIT 1
              FOR UPDATE'
        );
        $stmt->execute([$hash]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return false;
        }
        $usuarioId = (int) $row['usuario_id'];
        $email = (string) $row['email'];

        $pdo->prepare('UPDATE usuarios SET password_hash = ?, session_version = session_version + 1 WHERE id = ?')
            ->execute([$newHash, $usuarioId]);
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE usuario_id = ? AND used_at IS NULL')
            ->execute([$usuarioId]);

        $pdo->commit();
        rate_limit_clear('login', $email);
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/* ─────────────────────────── VERIFICACIÓN EN DOS PASOS (ADMIN 2FA) ─────────────────────────── */

/** Genera un código OTP de 6 dígitos (solo hash SHA-256 en BD, válido 5 min). */
function create_admin_2fa_code(int $adminId, string $ip): string
{
    $pdo = db();
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = hash('sha256', $adminId . ':' . $code);

    $pdo->prepare('UPDATE admin_2fa_codigos SET used_at = NOW() WHERE usuario_id = ? AND used_at IS NULL')
        ->execute([$adminId]);

    $pdo->prepare(
        'INSERT INTO admin_2fa_codigos (usuario_id, codigo_hash, intentos, ip_address, expires_at)
         VALUES (?, ?, 0, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))'
    )->execute([$adminId, $hash, $ip]);

    return $code;
}

/** Verifica un código 2FA de 6 dígitos; invalida el OTP tras 5 intentos fallidos. */
function verify_admin_2fa_code(int $adminId, string $code): bool
{
    $clean = trim($code);
    if (preg_match('/^\d{6}$/', $clean) !== 1) {
        return false;
    }
    $expectedHash = hash('sha256', $adminId . ':' . $clean);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT id, codigo_hash, intentos
               FROM admin_2fa_codigos
              WHERE usuario_id = ?
                AND used_at IS NULL
                AND expires_at > NOW()
              ORDER BY id DESC
              LIMIT 1
              FOR UPDATE'
        );
        $stmt->execute([$adminId]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return false;
        }

        $codigoId = (int) $row['id'];
        $intentos = (int) $row['intentos'];
        if ($intentos >= 5) {
            $pdo->prepare('UPDATE admin_2fa_codigos SET used_at = NOW() WHERE id = ?')->execute([$codigoId]);
            $pdo->commit();
            return false;
        }

        if (!hash_equals((string) $row['codigo_hash'], $expectedHash)) {
            $nuevoIntento = $intentos + 1;
            if ($nuevoIntento >= 5) {
                $pdo->prepare('UPDATE admin_2fa_codigos SET intentos = ?, used_at = NOW() WHERE id = ?')
                    ->execute([$nuevoIntento, $codigoId]);
            } else {
                $pdo->prepare('UPDATE admin_2fa_codigos SET intentos = ? WHERE id = ?')
                    ->execute([$nuevoIntento, $codigoId]);
            }
            $pdo->commit();
            return false;
        }

        $pdo->prepare('UPDATE admin_2fa_codigos SET used_at = NOW() WHERE usuario_id = ? AND used_at IS NULL')
            ->execute([$adminId]);
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}
