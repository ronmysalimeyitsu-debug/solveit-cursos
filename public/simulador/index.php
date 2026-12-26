<?php
declare(strict_types=1);

/*
 * Estudio de Demo Interactiva Guiada y Centro de Simuladores (solo APP_ENV=local).
 * Permite reiniciar la demo a cero, cambiar de rol en 1 clic, recorrer el guion
 * de 6 escenarios frente al cliente y disparar webhooks duplicados o disputas.
 */

require __DIR__ . '/../../src/bootstrap.php';

if (env('APP_ENV') !== 'local') {
    http_response_code(404);
    exit;
}

/** Garantiza que existan las cuentas locales de demo con sus credenciales conocidas. */
function demo_ensure_base_accounts(): array
{
    $pdo = db();
    $adminEmail = 'admin@solveit.local';
    $studentEmail = 'estudiante@solveit.local';

    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE email = ? LIMIT 1');
    $stmt->execute([$adminEmail]);
    $adminRow = $stmt->fetch();
    if (!$adminRow) {
        $adminHash = password_hash('AdminSolveIT2026!', PASSWORD_DEFAULT);
        $pdo->prepare(
            'INSERT INTO usuarios (nombre, email, telefono, password_hash, rol, email_verificado_at)
             VALUES (?, ?, ?, ?, \'admin\', NOW())'
        )->execute(['Admin SolveIT Local', $adminEmail, '+584120000001', $adminHash]);
        $stmt->execute([$adminEmail]);
        $adminRow = $stmt->fetch();
    }

    $stmt->execute([$studentEmail]);
    $studentRow = $stmt->fetch();
    if (!$studentRow) {
        $studentHash = password_hash('Estudiante2026!', PASSWORD_DEFAULT);
        $pdo->prepare(
            'INSERT INTO usuarios (nombre, email, telefono, password_hash, rol, email_verificado_at)
             VALUES (?, ?, ?, ?, \'estudiante\', NOW())'
        )->execute(['Estudiante Demo', $studentEmail, '+584121234567', $studentHash]);
        $stmt->execute([$studentEmail]);
        $studentRow = $stmt->fetch();
    }

    return ['admin' => $adminRow ?: null, 'student' => $studentRow ?: null];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? $_POST['accion'] : '';

    if (!csrf_verify($csrf)) {
        flash_set('error', 'Token CSRF inválido. Recarga la página.');
        redirect('/simulador/');
    }

    if ($accion === 'reiniciar_demo') {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $pdo->exec('DELETE FROM leccion_progreso');
            $pdo->exec('DELETE FROM inscripciones');
            $pdo->exec('DELETE FROM webhook_eventos');
            $pdo->exec('DELETE FROM ordenes');
            $pdo->exec('DELETE FROM admin_auditoria');
            $pdo->exec('DELETE FROM admin_2fa_codigos');
            $pdo->exec('DELETE FROM email_verificaciones');
            $pdo->exec('DELETE FROM password_resets');
            $pdo->exec('DELETE FROM rate_limits');
            $pdo->exec("DELETE FROM usuarios WHERE email NOT IN ('admin@solveit.local', 'estudiante@solveit.local')");

            // Restaurar estado activo y precios base de los 4 cursos semilla.
            $preciosSeed = [
                1 => 4900,
                2 => 7900,
                3 => 9900,
                4 => 6900,
            ];
            $updCurso = $pdo->prepare('UPDATE cursos SET activo = 1, precio_centavos = ?, moneda = \'USD\' WHERE id = ?');
            foreach ($preciosSeed as $cId => $centavos) {
                $updCurso->execute([$centavos, $cId]);
            }

            // Asegurar correos verificados y roles correctos en las 2 cuentas base.
            $adminHash = password_hash('AdminSolveIT2026!', PASSWORD_DEFAULT);
            $studentHash = password_hash('Estudiante2026!', PASSWORD_DEFAULT);
            $pdo->prepare(
                'UPDATE usuarios
                    SET rol = \'admin\',
                        password_hash = ?,
                        email_verificado_at = COALESCE(email_verificado_at, NOW()),
                        session_version = session_version + 1
                  WHERE email = \'admin@solveit.local\''
            )->execute([$adminHash]);
            $pdo->prepare(
                'UPDATE usuarios
                    SET rol = \'estudiante\',
                        password_hash = ?,
                        email_verificado_at = COALESCE(email_verificado_at, NOW()),
                        session_version = session_version + 1
                  WHERE email = \'estudiante@solveit.local\''
            )->execute([$studentHash]);

            $pdo->commit();

            // Recrear cuentas base si alguna hubiera sido eliminada.
            demo_ensure_base_accounts();

            // Vaciar almacenes de simuladores locales.
            mail_sim_clear();
            stripe_sim_save_sessions([]);
            paypal_sim_save_orders([]);
            binance_sim_save_orders([]);

            clear_auth_session_data();
            flash_set('success', 'Demo reiniciada a cero: cursos disponibles, bandeja vacía y cuentas listas para presentar.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Error reiniciando demo: ' . $ex->getMessage());
            flash_set('error', 'No se pudo reiniciar la demo: ' . $ex->getMessage());
        }
        redirect('/simulador/');
    }

    if ($accion === 'login_estudiante_demo') {
        $accounts = demo_ensure_base_accounts();
        $student = $accounts['student'];
        if (!$student) {
            flash_set('error', 'No se pudo cargar la cuenta estudiante de demo.');
            redirect('/simulador/');
        }
        $destinoRaw = isset($_POST['destino']) && is_string($_POST['destino']) ? $_POST['destino'] : '/simulador/';
        $destino = safe_next_url($destinoRaw, '/simulador/');
        login_user($student);
        flash_set('success', 'Sesión iniciada como Estudiante Demo verificado (estudiante@solveit.local).');
        redirect($destino);
    }

    if ($accion === 'crear_estudiante_sin_verificar') {
        $pdo = db();
        $email = 'demo.sinverificar@solveit.local';
        $hash = password_hash('Estudiante2026!', PASSWORD_DEFAULT);

        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $existing = $stmt->fetch();

        if ($existing) {
            $userId = (int) $existing['id'];
            $pdo->prepare('DELETE FROM inscripciones WHERE usuario_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM email_verificaciones WHERE usuario_id = ?')->execute([$userId]);
            $pdo->prepare(
                'UPDATE usuarios
                    SET nombre = ?,
                        password_hash = ?,
                        rol = \'estudiante\',
                        email_verificado_at = NULL,
                        session_version = session_version + 1
                  WHERE id = ?'
            )->execute(['Invitado Sin Verificar', $hash, $userId]);
        } else {
            $pdo->prepare(
                'INSERT INTO usuarios (nombre, email, telefono, password_hash, rol, email_verificado_at)
                 VALUES (?, ?, ?, ?, \'estudiante\', NULL)'
            )->execute(['Invitado Sin Verificar', $email, '+584129998877', $hash]);
            $userId = (int) $pdo->lastInsertId();
        }

        $stmtUser = $pdo->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
        $stmtUser->execute([$userId]);
        $row = $stmtUser->fetch();

        if ($row) {
            $token = create_verification_token($userId);
            $verifyUrl = app_url('/verificar-email.php?token=' . rawurlencode($token));
            send_verification_email($email, 'Invitado Sin Verificar', $verifyUrl);
            login_user($row);
            flash_set('info', 'Sesión iniciada SIN verificar correo. Observa el bloqueo de compra y abre "Correos" en el menú superior para verificarlo.');
            redirect('/curso.php?slug=ia-chatgpt-para-empresas');
        }

        flash_set('error', 'No se pudo preparar el usuario sin verificar.');
        redirect('/simulador/');
    }

    if ($accion === 'login_admin_demo') {
        $accounts = demo_ensure_base_accounts();
        $admin = $accounts['admin'];
        if (!$admin) {
            flash_set('error', 'No se pudo cargar la cuenta administradora local.');
            redirect('/simulador/');
        }
        // Conserva el flujo real de seguridad: login_user marca admin_2fa_pending=true.
        login_user($admin);
        redirect('/admin/');
    }

    if ($accion === 'logout_demo') {
        clear_auth_session_data();
        flash_set('info', 'Sesión cerrada. Ahora navegas como visitante invitado.');
        redirect('/simulador/');
    }

    // Acciones post-compra sobre órdenes existentes.
    $ordenId = strict_positive_int($_POST['orden_id'] ?? null);
    $orden = $ordenId !== null ? get_order_by_id($ordenId) : null;
    if ($orden === null) {
        flash_set('error', 'Orden no encontrada.');
        redirect('/simulador/');
    }

    $prov = (string) $orden['proveedor'];
    if ($accion === 'reenviar_webhook') {
        if ($prov === 'stripe' && stripe_sim_enabled()) {
            $sess = stripe_sim_get_session((string) $orden['id_externo']);
            if ($sess === null) {
                flash_set('warning', 'No se encontró la sesión simulada de Stripe para esta orden.');
            } else {
                $signed = stripe_sim_build_signed_webhook('checkout.session.completed', $sess);
                $res = process_stripe_webhook_payload($signed['signature'], $signed['body']);
                flash_set('info', 'Webhook Stripe reenviado (' . $orden['referencia'] . '): ' . (string) ($res['body']['resultado'] ?? $res['body']['status'] ?? 'ok'));
            }
        } elseif ($prov === 'paypal' && paypal_sim_enabled()) {
            $simOrd = paypal_sim_get_order((string) $orden['id_externo']);
            $capture = $simOrd['purchase_units'][0]['payments']['captures'][0] ?? null;
            if (!is_array($capture)) {
                flash_set('warning', 'La orden PayPal aún no tiene captura para reenviar webhook.');
            } else {
                $signed = paypal_sim_build_signed_webhook('PAYMENT.CAPTURE.COMPLETED', [
                    'id'                 => (string) ($capture['id'] ?? ''),
                    'status'             => 'COMPLETED',
                    'amount'             => $capture['amount'],
                    'supplementary_data' => ['related_ids' => ['order_id' => (string) $orden['id_externo']]],
                ]);
                $res = process_paypal_webhook_payload($signed['headers'], $signed['body']);
                flash_set('info', 'Webhook PayPal reenviado (' . $orden['referencia'] . '): ' . (string) ($res['body']['resultado'] ?? $res['body']['status'] ?? 'ok'));
            }
        } elseif ($prov === 'binance' && binance_sim_enabled()) {
            $q = binance_sim_query_order((string) $orden['id_externo'], (string) $orden['referencia']);
            if (($q['status'] ?? '') !== 'SUCCESS' || !is_array($q['data'] ?? null)) {
                flash_set('warning', 'No se encontró la orden simulada de Binance para esta referencia.');
            } else {
                $bizStatus = strtoupper((string) ($q['data']['status'] ?? '')) === 'PAID' ? 'PAY_SUCCESS' : 'PAY_CLOSED';
                $signed = binance_sim_build_signed_webhook($q['data'], $bizStatus);
                $res = process_binance_webhook_payload($signed['headers'], $signed['body']);
                flash_set('info', 'Webhook Binance reenviado (' . $orden['referencia'] . '): HTTP ' . (int) $res['http']);
            }
        } else {
            flash_set('warning', 'El simulador para ' . $prov . ' no está activo.');
        }
    } elseif ($accion === 'simular_disputa_stripe' && $prov === 'stripe' && stripe_sim_enabled()) {
        $sess = stripe_sim_get_session((string) $orden['id_externo']);
        $disputeObj = [
            'id'             => 'dp_sim_' . bin2hex(random_bytes(8)),
            'object'         => 'dispute',
            'charge'         => is_array($sess) ? (string) ($sess['charge_id'] ?? '') : '',
            'payment_intent' => (string) ($orden['transaccion_externa_id'] ?? (is_array($sess) ? ($sess['payment_intent'] ?? '') : '')),
            'reason'         => 'fraudulent',
            'metadata'       => ['referencia' => (string) $orden['referencia']],
        ];
        $signed = stripe_sim_build_signed_webhook('charge.dispute.created', $disputeObj);
        $res = process_stripe_webhook_payload($signed['signature'], $signed['body']);
        flash_set('warning', 'Disputa Stripe simulada (' . $orden['referencia'] . '): ' . (string) ($res['body']['resultado'] ?? 'ok'));
    }

    redirect('/simulador/');
}

$sessionUser = current_user();
$sessionRoleLabel = 'Visitante invitado';
$sessionBadgeClass = 'badge-navy';
if ($sessionUser !== null) {
    if ($sessionUser['rol'] === 'admin') {
        $sessionRoleLabel = is_admin_2fa_verified()
            ? 'Admin (2FA verificado): ' . (string) $sessionUser['email']
            : 'Admin (2FA pendiente): ' . (string) $sessionUser['email'];
        $sessionBadgeClass = is_admin_2fa_verified() ? 'badge-status-pagada' : 'badge-status-pendiente';
    } elseif ($sessionUser['email_verificado_at'] === null) {
        $sessionRoleLabel = 'Estudiante sin verificar: ' . (string) $sessionUser['email'];
        $sessionBadgeClass = 'badge-status-pendiente';
    } else {
        $sessionRoleLabel = 'Estudiante verificado: ' . (string) $sessionUser['email'];
        $sessionBadgeClass = 'badge-status-pagada';
    }
}

$dbOk = false;
$dbVersion = '';
$ordenes = [];
try {
    $dbVersion = (string) db()->query('SELECT VERSION()')->fetchColumn();
    $dbOk = true;
    $ordenes = db()->query(
        'SELECT o.id, o.referencia, o.proveedor, o.id_externo, o.monto_centavos, o.moneda, o.estado, o.created_at,
                u.email AS usuario_email, c.titulo AS curso_titulo
           FROM ordenes o
           JOIN usuarios u ON u.id = o.usuario_id
           JOIN cursos c ON c.id = o.curso_id
          ORDER BY o.id DESC
          LIMIT 25'
    )->fetchAll();
} catch (Throwable $ex) {
    $dbVersion = 'Error: ' . $ex->getMessage();
}

$mailCount = mail_sim_enabled() ? count(mail_sim_list()) : 0;
$pageTitle = 'Estudio de Demo Guiada | Cursos SolveIT';
$activeNav = 'simuladores';

require RAIZ . '/templates/header.php';
?>
    <section class="hero hero-compact">
      <div class="hero-grid-bg" aria-hidden="true"></div>
      <div class="container hero-content-wrap">
        <span class="badge badge-outline">Solo entorno local · 404 en producción</span>
        <h1>Estudio de Demo Interactiva</h1>
        <p class="hero-sub hero-sub-compact">
          Recorre la plataforma en vivo frente al cliente con simuladores 100% locales de <strong>Stripe</strong>, <strong>PayPal</strong>, <strong>Binance Pay (USDT)</strong> y <strong>Correo Electrónico</strong>. Cambia de rol en un clic o reinicia todo a cero antes de presentar.
        </p>
      </div>
    </section>

    <section class="section">
      <div class="container">
        <!-- Barra de control rápido en 1 clic -->
        <div class="admin-card demo-control-card">
          <div class="demo-session-row">
            <div>
              <span class="eyebrow">Control de la demostración</span>
              <h2>Acciones rápidas en 1 clic</h2>
            </div>
            <div class="demo-session-pill">
              <span class="demo-session-label">Sesión actual:</span>
              <span class="badge <?= e($sessionBadgeClass) ?>"><?= e($sessionRoleLabel) ?></span>
            </div>
          </div>

          <div class="demo-control-bar">
            <form method="post" action="/simulador/" class="alert-inline-form">
              <?= csrf_field() ?>
              <button type="submit" name="accion" value="reiniciar_demo" class="btn btn-coral btn-sm">Reiniciar Demo a cero</button>
            </form>
            <form method="post" action="/simulador/" class="alert-inline-form">
              <?= csrf_field() ?>
              <button type="submit" name="accion" value="crear_estudiante_sin_verificar" class="btn btn-outline btn-sm">1-Clic: Estudiante sin verificar</button>
            </form>
            <form method="post" action="/simulador/" class="alert-inline-form">
              <?= csrf_field() ?>
              <button type="submit" name="accion" value="login_estudiante_demo" class="btn btn-cyan btn-sm">1-Clic: Estudiante verificado</button>
            </form>
            <form method="post" action="/simulador/" class="alert-inline-form">
              <?= csrf_field() ?>
              <button type="submit" name="accion" value="login_admin_demo" class="btn btn-primary btn-sm">1-Clic: Admin (con 2FA)</button>
            </form>
<?php if ($sessionUser !== null): ?>
            <form method="post" action="/simulador/" class="alert-inline-form">
              <?= csrf_field() ?>
              <button type="submit" name="accion" value="logout_demo" class="btn btn-ghost btn-sm">Cerrar sesión</button>
            </form>
<?php endif; ?>
            <a href="/simulador/correos.php" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Abrir Correos (<?= $mailCount ?>)</a>
          </div>
        </div>

        <!-- Guion interactivo de 6 pasos para presentar al cliente -->
        <div class="sim-section-gap">
          <span class="eyebrow">Guion recomendado</span>
          <h2>Demo paso a paso en 6 escenarios</h2>
          <div class="demo-steps-grid">
            <article class="demo-step-card">
              <div class="demo-step-head">
                <span class="demo-step-num">01</span>
                <h3>Catálogo y Verificación de Correo</h3>
              </div>
              <p>Muestra la portada con la paleta oficial de SolveIT, luego demuestra que un usuario nuevo <strong>no puede comprar</strong> hasta confirmar el enlace único enviado a la bandeja local.</p>
              <div class="inline-actions">
                <a href="/" class="btn btn-outline btn-sm">Ver catálogo</a>
                <form method="post" action="/simulador/" class="alert-inline-form">
                  <?= csrf_field() ?>
                  <button type="submit" name="accion" value="crear_estudiante_sin_verificar" class="btn btn-cyan btn-sm">Probar bloqueo</button>
                </form>
                <a href="/simulador/correos.php" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Correos (<?= $mailCount ?>)</a>
              </div>
            </article>

            <article class="demo-step-card">
              <div class="demo-step-head">
                <span class="demo-step-num">02</span>
                <h3>Stripe Checkout ($49 USD)</h3>
              </div>
              <p>Abre el curso de IA, elige <strong>Stripe</strong> y prueba primero <em>Ir a /gracias sin pagar</em> o <em>Webhook unpaid</em> para demostrar que solo el webhook firmado <code>paid</code> libera el curso.</p>
              <div class="inline-actions">
                <form method="post" action="/simulador/" class="alert-inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="destino" value="/curso.php?slug=ia-chatgpt-para-empresas">
                  <button type="submit" name="accion" value="login_estudiante_demo" class="btn btn-cyan btn-sm">Abrir curso ($49 USD)</button>
                </form>
              </div>
            </article>

            <article class="demo-step-card">
              <div class="demo-step-head">
                <span class="demo-step-num">03</span>
                <h3>PayPal Smart Buttons ($79 USD)</h3>
              </div>
              <p>En Kommo CRM elige <strong>PayPal</strong>. En el modal simulado prueba el flujo normal o <em>Aprobar + corte de red</em> para ver cómo <code>/api/orders/status.php</code> recupera y auto-captura la orden.</p>
              <div class="inline-actions">
                <form method="post" action="/simulador/" class="alert-inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="destino" value="/curso.php?slug=kommo-crm-desde-cero">
                  <button type="submit" name="accion" value="login_estudiante_demo" class="btn btn-cyan btn-sm">Abrir curso ($79 USD)</button>
                </form>
              </div>
            </article>

            <article class="demo-step-card">
              <div class="demo-step-head">
                <span class="demo-step-num">04</span>
                <h3>Binance Pay USDT (99.00 USDT)</h3>
              </div>
              <p>En Automatización n8n elige <strong>USDT</strong>. Simula <em>pago PAID</em> (firma RSA-SHA256 <code>BinancePay-Signature-New</code> + consulta <code>/v2/order/query</code>), corte de red u orden vencida.</p>
              <div class="inline-actions">
                <form method="post" action="/simulador/" class="alert-inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="destino" value="/curso.php?slug=automatizacion-n8n-whatsapp-api">
                  <button type="submit" name="accion" value="login_estudiante_demo" class="btn btn-cyan btn-sm">Abrir curso (99 USDT)</button>
                </form>
              </div>
            </article>

            <article class="demo-step-card">
              <div class="demo-step-head">
                <span class="demo-step-num">05</span>
                <h3>Aula Privada y Media Protegida</h3>
              </div>
              <p>Entra a un curso comprado y reproduce el video MP4 y la guía PDF. Todo pasa por <code>/media.php</code> con token temporal y streaming HTTP <code>206</code> (nunca enlace directo público).</p>
              <div class="inline-actions">
                <a href="/mis-cursos.php" class="btn btn-outline btn-sm">Mis Cursos</a>
                <a href="/aula.php?curso=ia-chatgpt-para-empresas" class="btn btn-cyan btn-sm">Ir al Aula IA</a>
              </div>
            </article>

            <article class="demo-step-card">
              <div class="demo-step-head">
                <span class="demo-step-num">06</span>
                <h3>Admin 2FA, CSV y Suspensión Manual</h3>
              </div>
              <p>Inicia sesión como Admin, lee el código de 6 dígitos en la pestaña <strong>Correos</strong>, revisa filtros/exportación CSV, clientes (sin hashes) y suspende o reactiva accesos dejando auditoría.</p>
              <div class="inline-actions">
                <form method="post" action="/simulador/" class="alert-inline-form">
                  <?= csrf_field() ?>
                  <button type="submit" name="accion" value="login_admin_demo" class="btn btn-primary btn-sm">Entrar Admin (2FA)</button>
                </form>
                <a href="/admin/" class="btn btn-ghost btn-sm">Ver Panel</a>
              </div>
            </article>
          </div>
        </div>

        <!-- Estado de servicios locales -->
        <div class="sim-section-gap">
          <div class="sim-status-grid">
            <article class="sim-status-card">
              <span class="eyebrow">Base de datos</span>
              <h2>MariaDB</h2>
              <p class="sim-status-text"><?= $dbOk ? 'Conectada (' . e($dbVersion) . ')' : e($dbVersion) ?></p>
              <span class="badge <?= $dbOk ? 'badge-status-pagada' : 'badge-status-fallida' ?>"><?= $dbOk ? 'Activa' : 'Error' ?></span>
            </article>

            <article class="sim-status-card">
              <span class="eyebrow">Correo local</span>
              <h2>Bandeja simulada</h2>
              <p class="sim-status-text"><?= mail_sim_enabled() ? ($mailCount . ' correo(s) capturado(s) en disco') : 'Usando SMTP / Mailpit' ?></p>
<?php if (mail_sim_enabled()): ?>
              <a href="/simulador/correos.php" target="_blank" rel="noopener" class="btn btn-cyan btn-sm">Abrir bandeja (<?= $mailCount ?>)</a>
<?php else: ?>
              <span class="badge badge-navy">SMTP</span>
<?php endif; ?>
            </article>

            <article class="sim-status-card">
              <span class="eyebrow">Tarjeta (USD)</span>
              <h2>Stripe Checkout</h2>
              <p class="sim-status-text"><?= stripe_sim_enabled() ? 'HMAC-SHA256 real local (Stripe-Signature)' : 'Modo ' . e((string) env('STRIPE_MODE', 'test')) ?></p>
              <span class="badge <?= stripe_sim_enabled() ? 'badge-status-pagada' : 'badge-navy' ?>"><?= stripe_sim_enabled() ? 'Simulador activo' : 'Test externo' ?></span>
            </article>

            <article class="sim-status-card">
              <span class="eyebrow">Smart Buttons (USD)</span>
              <h2>PayPal v2</h2>
              <p class="sim-status-text"><?= paypal_sim_enabled() ? 'SDK local + modal de escenarios y captura' : 'Modo ' . e((string) env('PAYPAL_MODE', 'sandbox')) ?></p>
              <span class="badge <?= paypal_sim_enabled() ? 'badge-status-pagada' : 'badge-navy' ?>"><?= paypal_sim_enabled() ? 'Simulador activo' : 'Sandbox externo' ?></span>
            </article>

            <article class="sim-status-card">
              <span class="eyebrow">Cripto (USDT)</span>
              <h2>Binance Pay v3</h2>
              <p class="sim-status-text"><?= binance_sim_enabled() ? 'RSA-SHA256 local (BinancePay-Signature-New)' : 'Modo ' . e((string) env('BINANCE_MODE', 'simulator')) ?></p>
              <span class="badge <?= binance_sim_enabled() ? 'badge-status-pagada' : 'badge-navy' ?>"><?= binance_sim_enabled() ? 'Simulador activo' : 'Live' ?></span>
            </article>
          </div>
        </div>

        <!-- Credenciales manuales de respaldo -->
        <div class="admin-card sim-section-gap">
          <span class="eyebrow">Credenciales manuales (opcional)</span>
          <h2>Cuentas locales disponibles</h2>
          <p class="auth-sub">También puedes iniciar sesión manualmente en <a class="text-link" href="/login.php">/login.php</a> o registrar cualquier cuenta nueva en <a class="text-link" href="/registro.php">/registro.php</a>.</p>
          <div class="order-summary-grid">
            <div class="order-summary-item">
              <span>Estudiante verificado</span>
              <strong>estudiante@solveit.local</strong>
              <span>Clave: <code>Estudiante2026!</code></span>
            </div>
            <div class="order-summary-item">
              <span>Administrador (pide 2FA)</span>
              <strong>admin@solveit.local</strong>
              <span>Clave: <code>AdminSolveIT2026!</code></span>
            </div>
          </div>
          <div class="inline-actions">
            <a href="/salud.php" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Ver JSON /salud.php</a>
            <a href="<?= e(landing_url('/')) ?>" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Ver réplica landing</a>
          </div>
        </div>

        <!-- Tabla de órdenes para pruebas post-compra -->
        <div class="admin-card sim-section-gap">
          <span class="eyebrow">Pruebas post-compra</span>
          <h2>Órdenes recientes (webhooks duplicados y disputas)</h2>
<?php if ($ordenes === []): ?>
          <p class="auth-sub">Aún no hay órdenes registradas. Usa los pasos <strong>02</strong>, <strong>03</strong> o <strong>04</strong> para generar tu primera compra simulada.</p>
<?php else: ?>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Referencia</th>
                  <th>Cliente</th>
                  <th>Curso</th>
                  <th>Método</th>
                  <th>Monto</th>
                  <th>Estado</th>
                  <th>Acciones de prueba</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($ordenes as $ord): ?>
                <tr>
                  <td><code><?= e((string) $ord['referencia']) ?></code></td>
                  <td><?= e((string) $ord['usuario_email']) ?></td>
                  <td><?= e((string) $ord['curso_titulo']) ?></td>
                  <td><?= e(provider_label((string) $ord['proveedor'])) ?></td>
                  <td><?= e(format_price((int) $ord['monto_centavos'], (string) $ord['moneda'])) ?></td>
                  <td><span class="badge badge-status-<?= e((string) $ord['estado']) ?>"><?= e(order_status_label((string) $ord['estado'])) ?></span></td>
                  <td>
                    <div class="inline-actions">
                      <a href="/gracias.php?orden=<?= rawurlencode((string) $ord['referencia']) ?>" class="btn btn-ghost btn-sm">Ver estado</a>
                      <form method="post" action="/simulador/" class="alert-inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="orden_id" value="<?= (int) $ord['id'] ?>">
                        <button type="submit" name="accion" value="reenviar_webhook" class="btn btn-outline btn-sm">Reenviar webhook</button>
                      </form>
<?php if ((string) $ord['proveedor'] === 'stripe' && stripe_sim_enabled() && (string) $ord['estado'] === 'pagada'): ?>
                      <form method="post" action="/simulador/" class="alert-inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="orden_id" value="<?= (int) $ord['id'] ?>">
                        <button type="submit" name="accion" value="simular_disputa_stripe" class="btn btn-coral btn-sm">Simular disputa</button>
                      </form>
<?php endif; ?>
                    </div>
                  </td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
<?php endif; ?>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
