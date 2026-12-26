<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin();

$filters = [
    'desde'    => isset($_GET['desde']) && is_string($_GET['desde']) ? trim($_GET['desde']) : '',
    'hasta'    => isset($_GET['hasta']) && is_string($_GET['hasta']) ? trim($_GET['hasta']) : '',
    'estado'   => isset($_GET['estado']) && is_string($_GET['estado']) ? trim($_GET['estado']) : '',
    'metodo'   => isset($_GET['metodo']) && is_string($_GET['metodo']) ? trim($_GET['metodo']) : '',
    'curso_id' => isset($_GET['curso_id']) && is_string($_GET['curso_id']) ? trim($_GET['curso_id']) : '',
];

$ordenes = admin_query_orders($filters, 150);
$cursos = get_all_courses_admin();
$csvUrl = '/admin/ordenes-csv.php?' . http_build_query(array_filter($filters, static fn(string $v): bool => $v !== ''));

$pageTitle = 'Órdenes — Admin | Cursos SolveIT';
$activeNav = 'admin';
$adminSection = 'ordenes';

require RAIZ . '/templates/header.php';
require RAIZ . '/templates/admin-nav.php';
?>
    <section class="section-tight">
      <div class="container-wide">
        <div class="admin-header-row">
          <div>
            <span class="eyebrow">Panel de administración</span>
            <h1>Órdenes de pago</h1>
            <p class="text-muted">Tabla única de Stripe, PayPal y Binance Pay (USDT). Sin reembolsos.</p>
          </div>
          <a href="<?= e($csvUrl) ?>" class="btn btn-cyan btn-sm">Exportar CSV</a>
        </div>

        <div class="admin-card">
          <form method="get" action="/admin/ordenes.php">
            <div class="admin-filter-form">
              <div class="form-group">
                <label for="desde">Desde</label>
                <input type="date" id="desde" name="desde" class="form-control" value="<?= e($filters['desde']) ?>">
              </div>
              <div class="form-group">
                <label for="hasta">Hasta</label>
                <input type="date" id="hasta" name="hasta" class="form-control" value="<?= e($filters['hasta']) ?>">
              </div>
              <div class="form-group">
                <label for="estado">Estado</label>
                <select id="estado" name="estado" class="form-control">
                  <option value="">Todos</option>
<?php foreach (['pendiente', 'pagada', 'vencida', 'fallida', 'en_disputa'] as $st): ?>
                  <option value="<?= e($st) ?>" <?= $filters['estado'] === $st ? 'selected' : '' ?>><?= e(order_status_label($st)) ?></option>
<?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label for="metodo">Método</label>
                <select id="metodo" name="metodo" class="form-control">
                  <option value="">Todos</option>
<?php foreach (['stripe', 'paypal', 'binance'] as $mp): ?>
                  <option value="<?= e($mp) ?>" <?= $filters['metodo'] === $mp ? 'selected' : '' ?>><?= e(provider_label($mp)) ?></option>
<?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label for="curso_id">Curso</label>
                <select id="curso_id" name="curso_id" class="form-control">
                  <option value="">Todos</option>
<?php foreach ($cursos as $curso): ?>
                  <option value="<?= (int) $curso['id'] ?>" <?= $filters['curso_id'] === (string) $curso['id'] ? 'selected' : '' ?>><?= e((string) $curso['titulo']) ?></option>
<?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="admin-filter-actions">
              <button type="submit" class="btn btn-primary btn-sm">Aplicar filtros</button>
              <a href="/admin/ordenes.php" class="btn btn-outline btn-sm">Limpiar</a>
            </div>
          </form>
        </div>

        <div class="admin-card">
          <h2>Resultados (<?= count($ordenes) ?>)</h2>
<?php if ($ordenes === []): ?>
          <p class="text-muted">No hay órdenes que coincidan con los filtros seleccionados.</p>
<?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Referencia</th>
                  <th>Fecha</th>
                  <th>Cliente</th>
                  <th>Curso</th>
                  <th>Método</th>
                  <th>Monto</th>
                  <th>Estado</th>
                  <th>Detalle</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($ordenes as $ord): ?>
                <tr>
                  <td><code><?= e((string) $ord['referencia']) ?></code></td>
                  <td><?= e(substr((string) $ord['created_at'], 0, 16)) ?></td>
                  <td>
                    <a class="text-link" href="/admin/cliente.php?id=<?= (int) $ord['usuario_id'] ?>"><?= e((string) $ord['cliente_nombre']) ?></a>
                    <div class="form-hint"><?= e((string) $ord['cliente_email']) ?></div>
                  </td>
                  <td><?= e((string) $ord['curso_titulo']) ?></td>
                  <td><?= e(provider_label((string) $ord['proveedor'])) ?></td>
                  <td><?= e(format_price((int) $ord['monto_centavos'], (string) $ord['moneda'])) ?></td>
                  <td><span class="badge badge-status-<?= e((string) $ord['estado']) ?>"><?= e(order_status_label((string) $ord['estado'])) ?></span></td>
                  <td><a class="btn btn-outline btn-sm" href="/admin/orden.php?id=<?= (int) $ord['id'] ?>">Ver</a></td>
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
