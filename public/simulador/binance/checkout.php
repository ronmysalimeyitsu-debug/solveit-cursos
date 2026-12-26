<?php
declare(strict_types=1);

require __DIR__ . '/../../../src/bootstrap.php';

if (!binance_sim_enabled()) {
    http_response_code(404);
    exit;
}

$prepayId = isset($_POST['prepay']) && is_string($_POST['prepay'])
    ? trim($_POST['prepay'])
    : (isset($_GET['prepay']) && is_string($_GET['prepay']) ? trim($_GET['prepay']) : '');

$query = $prepayId !== '' ? binance_sim_query_order($prepayId, null) : ['status' => 'FAIL'];
$simOrder = ($query['status'] ?? '') === 'SUCCESS' && is_array($query['data'] ?? null) ? $query['data'] : null;

if ($simOrder === null) {
    http_response_code(404);
    $pageTitle = 'Orden simulada no encontrada | Cursos SolveIT';
    require RAIZ . '/templates/header.php';
    ?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card auth-card-center">
          <span class="eyebrow">Simulador local</span>
          <h1>Orden no encontrada</h1>
          <p class="auth-sub">No existe una orden simulada con ese identificador.</p>
          <a href="/" class="btn btn-cyan">Volver al catálogo</a>
        </div>
      </div>
    </section>
    <?php
    require RAIZ . '/templates/footer.php';
    exit;
}

$mensaje = null;
$webhookDebug = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? $_POST['accion'] : '';

    if (!csrf_verify($csrf)) {
        $mensaje = 'Token CSRF inválido. Recarga la página.';
    } else {
        if ($accion === 'pagar' || $accion === 'pagar_sin_volver') {
            $updated = binance_sim_update_order_status($prepayId, 'PAID');
            if ($updated !== null) {
                $signed = binance_sim_build_signed_webhook($updated, 'PAY_SUCCESS');
                // Reutiliza el mismo procesador real de webhooks (firma BinancePay-Signature-New + order/query).
                process_binance_webhook_payload($signed['headers'], $signed['body']);
                if ($accion === 'pagar') {
                    redirect('/gracias.php?orden=' . rawurlencode((string) $updated['merchantTradeNo']));
                }
                $simOrder = $updated;
                $webhookDebug = 'Simulación aplicada: pago PAID y webhook firmado BinancePay-Signature-New procesado sin redirigir al usuario (simula corte de red).';
            }
        } elseif ($accion === 'vencer') {
            $updated = binance_sim_update_order_status($prepayId, 'EXPIRED');
            if ($updated !== null) {
                $signed = binance_sim_build_signed_webhook($updated, 'PAY_CLOSED');
                process_binance_webhook_payload($signed['headers'], $signed['body']);
                redirect('/gracias.php?orden=' . rawurlencode((string) $updated['merchantTradeNo']));
            }
        }
    }
}

$pageTitle = 'Simulador Binance Pay (USDT) | Cursos SolveIT';
$activeNav = 'cursos';

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card auth-card-wide">
          <span class="eyebrow">Entorno de prueba local</span>
          <h1>Simulador de Binance Pay (USDT)</h1>
          <p class="auth-sub">
            Binance Merchant no ofrece sandbox público. Este simulador replica la API v3, firma webhooks con RSA-SHA256 (<code>BinancePay-Signature-New</code>) y nunca se activa en producción.
          </p>

<?php if ($mensaje !== null): ?>
          <div class="alert alert-error" role="alert"><span><?= e($mensaje) ?></span></div>
<?php endif; ?>
<?php if ($webhookDebug !== null): ?>
          <div class="alert alert-success" role="status"><span><?= e($webhookDebug) ?></span></div>
<?php endif; ?>

          <div class="order-summary-grid">
            <div class="order-summary-item">
              <span>Referencia</span>
              <strong><?= e((string) $simOrder['merchantTradeNo']) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Prepay ID</span>
              <strong><?= e((string) $simOrder['prepayId']) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Monto</span>
              <strong><?= e((string) $simOrder['orderAmount']) ?> USDT</strong>
            </div>
            <div class="order-summary-item">
              <span>Estado simulado</span>
              <strong><?= e((string) $simOrder['status']) ?></strong>
            </div>
          </div>

          <div class="sim-box">
            <form method="post" action="/simulador/binance/checkout.php">
              <?= csrf_field() ?>
              <input type="hidden" name="prepay" value="<?= e($prepayId) ?>">
              <div class="inline-actions">
                <button type="submit" name="accion" value="pagar" class="btn btn-cyan">Simular pago PAID</button>
                <button type="submit" name="accion" value="vencer" class="btn btn-outline">Simular orden vencida (EXPIRED)</button>
                <button type="submit" name="accion" value="pagar_sin_volver" class="btn btn-primary btn-sm">Simular corte de red tras pago</button>
              </div>
            </form>
          </div>

          <div class="auth-footer-links">
            <a class="text-link" href="/gracias.php?orden=<?= rawurlencode((string) $simOrder['merchantTradeNo']) ?>">Ir a pantalla de estado (/gracias.php)</a>
          </div>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
