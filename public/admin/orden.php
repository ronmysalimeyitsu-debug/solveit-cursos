<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin();
$ordenId = strict_positive_int($_GET['id'] ?? null);
$orden = $ordenId !== null ? get_order_by_id($ordenId) : null;

if ($orden === null) {
    http_response_code(404);
    exit('Orden no encontrada.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!csrf_verify($csrf)) {
        flash_set('error', 'Token CSRF inválido.');
    } else {
        try {
            $res = reconcile_order_with_provider($orden);
            admin_log(
                (int) $admin['id'],
                'orden_reconciliada',
                'orden',
                (int) $orden['id'],
                $res['mensaje'],
                'estado=' . $res['estado']
            );
            flash_set('info', 'Estado verificado con el proveedor: ' . $res['mensaje']);
        } catch (Throwable $ex) {
            error_log('Error reconciliando orden desde admin: ' . $ex->getMessage());
            flash_set('error', 'No se pudo consultar al proveedor en este momento.');
        }
    }
    redirect('/admin/orden.php?id=' . (int) $orden['id']);
}

$pageTitle = 'Detalle de Orden ' . (string) $orden['referencia'] . ' — Admin | Cursos SolveIT';
$activeNav = 'admin';
$adminSection = 'ordenes';

$stmtWh = db()->prepare(
    'SELECT proveedor, evento_id, tipo_evento, recurso_id, resultado, procesado_at
       FROM webhook_eventos
      WHERE proveedor = ? AND (recurso_id = ? OR recurso_id = ?)
      ORDER BY procesado_at DESC, id DESC
      LIMIT 30'
);
$stmtWh->execute([
    (string) $orden['proveedor'],
    (string) $orden['id_externo'],
    (string) ($orden['transaccion_externa_id'] ?: $orden['id_externo']),
]);
$webhookLog = $stmtWh->fetchAll();

require RAIZ . '/templates/header.php';
require RAIZ . '/templates/admin-nav.php';
?>
    <section class="section-tight">
      <div class="container">
        <div class="admin-header-row">
          <div>
            <span class="eyebrow">Detalle de orden</span>
            <h1><?= e((string) $orden['referencia']) ?></h1>
          </div>
          <div class="inline-actions">
            <form method="post" action="/admin/orden.php?id=<?= (int) $orden['id'] ?>">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-cyan btn-sm">Reconsultar al proveedor</button>
            </form>
            <a href="/admin/ordenes.php" class="btn btn-outline btn-sm">Volver a órdenes</a>
          </div>
        </div>

        <div class="admin-card">
          <div class="order-summary-grid">
            <div class="order-summary-item">
              <span>Estado</span>
              <strong><span class="badge badge-status-<?= e((string) $orden['estado']) ?>"><?= e(order_status_label((string) $orden['estado'])) ?></span></strong>
            </div>
            <div class="order-summary-item">
              <span>Proveedor</span>
              <strong><?= e(provider_label((string) $orden['proveedor'])) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Monto / Moneda</span>
              <strong><?= e(format_price((int) $orden['monto_centavos'], (string) $orden['moneda'])) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Estado crudo proveedor</span>
              <strong><?= e((string) ($orden['proveedor_estado_raw'] ?: '—')) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>ID externo</span>
              <strong><code><?= e((string) $orden['id_externo']) ?></code></strong>
            </div>
            <div class="order-summary-item">
              <span>ID transacción / captura</span>
              <strong><code><?= e((string) ($orden['transaccion_externa_id'] ?: '—')) ?></code></strong>
            </div>
            <div class="order-summary-item">
              <span>Cliente</span>
              <strong><a class="text-link" href="/admin/cliente.php?id=<?= (int) $orden['usuario_id'] ?>"><?= e((string) $orden['usuario_nombre']) ?></a> (<?= e((string) $orden['usuario_email']) ?>)</strong>
            </div>
            <div class="order-summary-item">
              <span>Curso</span>
              <strong><?= e((string) $orden['curso_titulo']) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Creada</span>
              <strong><?= e((string) $orden['created_at']) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Pagada</span>
              <strong><?= e((string) ($orden['pagada_at'] ?: '—')) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Disputa</span>
              <strong><?= e((string) ($orden['disputa_at'] ?: '—')) ?></strong>
            </div>
            <div class="order-summary-item">
              <span>Correo de compra enviado</span>
              <strong><?= e((string) ($orden['correo_compra_enviado_at'] ?: 'No')) ?></strong>
            </div>
          </div>
        </div>

        <div class="admin-card">
          <h2>Eventos de webhook registrados (<?= count($webhookLog) ?>)</h2>
<?php if ($webhookLog === []): ?>
          <p class="text-muted">No hay avisos de webhook asociados a esta orden todavía.</p>
<?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Tipo</th>
                  <th>Evento ID</th>
                  <th>Resultado</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($webhookLog as $wh): ?>
                <tr>
                  <td><?= e(substr((string) $wh['procesado_at'], 0, 19)) ?></td>
                  <td><code><?= e((string) $wh['tipo_evento']) ?></code></td>
                  <td><code><?= e((string) $wh['evento_id']) ?></code></td>
                  <td><?= e((string) $wh['resultado']) ?></td>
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
