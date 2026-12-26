<?php
declare(strict_types=1);

require __DIR__ . '/../../../src/bootstrap.php';

if (!stripe_sim_enabled()) {
    http_response_code(404);
    exit;
}

$sessionId = isset($_POST['session']) && is_string($_POST['session'])
    ? trim($_POST['session'])
    : (isset($_GET['session']) && is_string($_GET['session']) ? trim($_GET['session']) : '');

$session = $sessionId !== '' ? stripe_sim_get_session($sessionId) : null;

if ($session === null) {
    http_response_code(404);
    $pageTitle = 'Sesión simulada no encontrada | Cursos SolveIT';
    require RAIZ . '/templates/header.php';
    ?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card auth-card-center">
          <span class="eyebrow">Simulador local Stripe</span>
          <h1>Sesión no encontrada</h1>
          <p class="auth-sub">No existe una Checkout Session simulada con ese identificador.</p>
          <a href="/" class="btn btn-cyan">Volver al catálogo</a>
        </div>
      </div>
    </section>
    <?php
    require RAIZ . '/templates/footer.php';
    exit;
}

$error = null;
$info = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? $_POST['accion'] : '';

    if (!csrf_verify($csrf)) {
        $error = 'Token CSRF inválido. Recarga la página.';
    } else {
        if ($accion === 'pagar') {
            $updated = stripe_sim_update_session($sessionId, [
                'status'         => 'complete',
                'payment_status' => 'paid',
            ]);
            if ($updated !== null) {
                $signed = stripe_sim_build_signed_webhook('checkout.session.completed', $updated);
                process_stripe_webhook_payload($signed['signature'], $signed['body']);
                redirect('/gracias.php?orden=' . rawurlencode((string) $updated['client_reference_id']));
            }
        } elseif ($accion === 'ir_gracias_sin_pago') {
            redirect('/gracias.php?orden=' . rawurlencode((string) $session['client_reference_id']));
        } elseif ($accion === 'webhook_unpaid') {
            $updated = stripe_sim_update_session($sessionId, [
                'status'         => 'complete',
                'payment_status' => 'unpaid',
            ]);
            if ($updated !== null) {
                $signed = stripe_sim_build_signed_webhook('checkout.session.completed', $updated);
                $res = process_stripe_webhook_payload($signed['signature'], $signed['body']);
                $session = $updated;
                $info = 'Webhook checkout.session.completed (payment_status=unpaid) procesado. Resultado: '
                    . (string) ($res['body']['resultado'] ?? 'ok') . '. El curso NO debe liberarse.';
            }
        } elseif ($accion === 'corte_red_cobrado') {
            $updated = stripe_sim_update_session($sessionId, [
                'status'         => 'complete',
                'payment_status' => 'paid',
            ]);
            if ($updated !== null) {
                $session = $updated;
                $info = 'Pago marcado como PAID en Stripe simulado SIN entregar aún el webhook. Ahora revisa /gracias.php para verificar que detecta el cargo sin liberar el curso antes del webhook firmado.';
            }
        } elseif ($accion === 'entregar_webhook_paid') {
            $updated = stripe_sim_update_session($sessionId, [
                'status'         => 'complete',
                'payment_status' => 'paid',
            ]);
            if ($updated !== null) {
                $signed = stripe_sim_build_signed_webhook('checkout.session.completed', $updated);
                $res = process_stripe_webhook_payload($signed['signature'], $signed['body']);
                $session = $updated;
                $info = 'Webhook firmado checkout.session.completed (paid) entregado. Resultado: '
                    . (string) ($res['body']['resultado'] ?? 'ok') . '.';
            }
        } elseif ($accion === 'vencer') {
            $updated = stripe_sim_update_session($sessionId, [
                'status'     => 'expired',
                'expires_at' => time() - 60,
            ]);
            if ($updated !== null) {
                $signed = stripe_sim_build_signed_webhook('checkout.session.expired', $updated);
                process_stripe_webhook_payload($signed['signature'], $signed['body']);
                redirect('/gracias.php?orden=' . rawurlencode((string) $updated['client_reference_id']));
            }
        } elseif ($accion === 'disputa') {
            $disputeObj = [
                'id'             => 'dp_sim_' . bin2hex(random_bytes(8)),
                'object'         => 'dispute',
                'charge'         => (string) ($session['charge_id'] ?? ''),
                'payment_intent' => (string) ($session['payment_intent'] ?? ''),
                'reason'         => 'fraudulent',
                'metadata'       => ['referencia' => (string) ($session['client_reference_id'] ?? '')],
            ];
            $signed = stripe_sim_build_signed_webhook('charge.dispute.created', $disputeObj);
            $res = process_stripe_webhook_payload($signed['signature'], $signed['body']);
            $info = 'Webhook firmado charge.dispute.created procesado. Resultado: '
                . (string) ($res['body']['resultado'] ?? 'ok') . '.';
        }
    }
}

$pageTitle = 'Simulador Stripe Checkout | Cursos SolveIT';
$activeNav = 'cursos';
$montoFmt = format_price((int) ($session['amount_total'] ?? 0), strtoupper((string) ($session['currency'] ?? 'USD')));
$cancelPath = (string) (parse_url((string) ($session['cancel_url'] ?? '/'), PHP_URL_PATH) ?: '/');
$cancelQuery = (string) (parse_url((string) ($session['cancel_url'] ?? ''), PHP_URL_QUERY) ?: '');
$cancelHref = $cancelPath . ($cancelQuery !== '' ? '?' . $cancelQuery : '');

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card auth-card-wide">
          <span class="eyebrow">Entorno de prueba local</span>
          <h1>Simulador de Stripe Checkout</h1>
          <p class="auth-sub">
            Reemplaza temporalmente a <code>checkout.stripe.com</code> sin claves reales. Firma todos los webhooks con HMAC-SHA256 real (<code>Stripe-Signature</code>) y nunca se activa en producción.
          </p>

<?php if ($error !== null): ?>
          <div class="alert alert-error" role="alert"><span><?= e($error) ?></span></div>
<?php endif; ?>
<?php if ($info !== null): ?>
          <div class="alert alert-info" role="status"><span><?= e($info) ?></span></div>
<?php endif; ?>

          <div class="order-summary-grid">
            <div class="order-summary-item">
              <span>Referencia</span>
              <strong><?= e((string) $session['client_reference_id']) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Session ID</span>
              <strong><?= e((string) $session['id']) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Monto</span>
              <strong><?= e($montoFmt) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Estado simulado</span>
              <strong><?= e((string) $session['status']) ?> / <?= e((string) $session['payment_status']) ?></strong>
            </div>
          </div>

          <div class="sim-box">
            <form method="post" action="/simulador/stripe/checkout.php">
              <?= csrf_field() ?>
              <input type="hidden" name="session" value="<?= e($sessionId) ?>">
              <div class="sim-actions-grid">
                <button type="submit" name="accion" value="pagar" class="btn btn-cyan">1. Pagar + webhook paid</button>
                <button type="submit" name="accion" value="ir_gracias_sin_pago" class="btn btn-outline">2. Ir a /gracias sin pagar</button>
                <button type="submit" name="accion" value="webhook_unpaid" class="btn btn-outline">3. Webhook unpaid (no libera)</button>
                <button type="submit" name="accion" value="corte_red_cobrado" class="btn btn-primary btn-sm">4. Corte de red (paid sin webhook)</button>
                <button type="submit" name="accion" value="entregar_webhook_paid" class="btn btn-primary btn-sm">5. Entregar webhook paid pendiente</button>
                <button type="submit" name="accion" value="vencer" class="btn btn-outline">6. Simular sesión vencida</button>
                <button type="submit" name="accion" value="disputa" class="btn btn-coral btn-sm">7. Simular disputa (charge.dispute.created)</button>
              </div>
            </form>
          </div>

          <div class="inline-actions">
            <a class="text-link" href="/gracias.php?orden=<?= rawurlencode((string) $session['client_reference_id']) ?>">Ir a pantalla de estado (/gracias.php)</a>
            <a class="text-link" href="<?= e($cancelHref) ?>">Cancelar y volver al curso</a>
          </div>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
