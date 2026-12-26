<?php
declare(strict_types=1);

/*
 * Página de retorno tras redirección de Stripe o Binance Pay.
 * REGLA OBLIGATORIA: esta página NUNCA confirma pagos por parámetros GET.
 * Solo lee el estado verificado en la BD y permite consultar al proveedor.
 */

require __DIR__ . '/../src/bootstrap.php';

$user = require_auth();
$referencia = isset($_GET['orden']) && is_string($_GET['orden']) ? trim($_GET['orden']) : '';
$orden = preg_match('/^[A-Za-z0-9_-]{8,32}$/', $referencia) === 1
    ? get_order_by_reference($referencia)
    : null;

if ($orden === null || (int) $orden['usuario_id'] !== (int) $user['id']) {
    http_response_code(404);
    $pageTitle = 'Orden no encontrada | Cursos SolveIT';
    $activeNav = 'mis-cursos';
    require RAIZ . '/templates/header.php';
    ?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card auth-card-center">
          <span class="eyebrow">Estado de compra</span>
          <h1>No encontramos esta orden</h1>
          <p class="auth-sub">Verifica tu panel Mis Cursos para revisar el estado real de tus inscripciones.</p>
          <a href="/mis-cursos.php" class="btn btn-cyan">Ir a Mis Cursos</a>
        </div>
      </div>
    </section>
    <?php
    require RAIZ . '/templates/footer.php';
    exit;
}

$estado = (string) $orden['estado'];
$esPagada = ($estado === 'pagada');
$aulaUrl = '/aula.php?curso=' . rawurlencode((string) $orden['curso_slug']);
$pageTitle = 'Estado de tu orden | Cursos SolveIT';
$activeNav = 'mis-cursos';
$extraScripts = !$esPagada ? "\n  " . '<script src="/assets/js/order-status.js" defer></script>' : '';

require RAIZ . '/templates/header.php';
?>
    <section class="auth-section">
      <div class="container">
        <div class="auth-card auth-card-wide" id="order-status-root"
             data-referencia="<?= e((string) $orden['referencia']) ?>"
             data-estado="<?= e($estado) ?>"
             data-status-url="/api/orders/status.php">
          <span class="eyebrow">Confirmación verificada en servidor</span>
          <h1 id="order-status-title">
<?php if ($estado === 'pagada'): ?>
            ¡Pago confirmado! Ya tienes acceso
<?php elseif ($estado === 'vencida'): ?>
            Esta orden venció sin cargo
<?php elseif ($estado === 'fallida'): ?>
            El pago no pudo completarse
<?php elseif ($estado === 'en_disputa'): ?>
            Orden en revisión (en disputa)
<?php else: ?>
            Verificando confirmación de tu pago...
<?php endif; ?>
          </h1>

          <p class="auth-sub" id="order-status-message">
<?php if ($estado === 'pagada'): ?>
            El proveedor confirmó tu pago y el acceso a <strong><?= e((string) $orden['curso_titulo']) ?></strong> ya está activo.
<?php elseif ($estado === 'vencida'): ?>
            La orden expiró antes de completarse. Puedes generar una nueva desde la ficha del curso.
<?php elseif ($estado === 'fallida'): ?>
            La transacción fue cancelada o falló. Verifica antes de volver a intentarlo.
<?php elseif ($estado === 'en_disputa'): ?>
            Recibimos un aviso de disputa del proveedor de pago. Nuestro equipo revisará tu caso.
<?php else: ?>
            Esta página no activa el curso por sí sola. Estamos esperando el webhook firmado del proveedor antes de confirmar tu inscripción.
<?php endif; ?>
          </p>

          <div class="order-summary-grid">
            <div class="order-summary-item">
              <span>Referencia</span>
              <strong><?= e((string) $orden['referencia']) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Método</span>
              <strong><?= e(provider_label((string) $orden['proveedor'])) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Monto</span>
              <strong><?= e(format_price((int) $orden['monto_centavos'], (string) $orden['moneda'])) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Estado</span>
              <strong id="order-status-badge"><span class="badge badge-status-<?= e($estado) ?>"><?= e(order_status_label($estado)) ?></span></strong>
            </div>
          </div>

          <div class="inline-actions" id="order-status-actions">
<?php if ($esPagada): ?>
            <a href="<?= e($aulaUrl) ?>" class="btn btn-cyan btn-lg">Entrar al aula privada</a>
            <a href="/mis-cursos.php" class="btn btn-outline">Ir a Mis Cursos</a>
<?php else: ?>
            <button type="button" id="btn-check-order" class="btn btn-cyan">Consultar estado ahora</button>
            <a href="/curso.php?slug=<?= rawurlencode((string) $orden['curso_slug']) ?>" class="btn btn-outline">Volver al curso</a>
<?php endif; ?>
          </div>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
