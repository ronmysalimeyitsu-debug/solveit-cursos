<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin();
$stats = admin_dashboard_metrics();
$auditoria = admin_recent_audit(12);

$pageTitle = 'Panel de Administración | Cursos SolveIT';
$activeNav = 'admin';
$adminSection = 'dashboard';

require RAIZ . '/templates/header.php';
require RAIZ . '/templates/admin-nav.php';
?>
    <section class="section-tight">
      <div class="container-wide">
        <div class="admin-header-row">
          <div>
            <span class="eyebrow">Administración</span>
            <h1>Resumen operativo</h1>
            <p class="text-muted">Sesión activa de <strong><?= e((string) $admin['nombre']) ?></strong> (<?= e((string) $admin['email']) ?>).</p>
          </div>
          <div class="inline-actions">
            <a href="/admin/ordenes.php" class="btn btn-cyan btn-sm">Ver órdenes</a>
            <a href="/admin/curso-editar.php" class="btn btn-primary btn-sm">Crear curso</a>
          </div>
        </div>

        <div class="admin-kpi-grid">
          <div class="kpi-card kpi-card-green">
            <div class="kpi-label">Órdenes pagadas</div>
            <div class="kpi-value"><?= (int) ($stats['ordenes_pagadas'] ?? 0) ?></div>
          </div>
          <div class="kpi-card">
            <div class="kpi-label">Ingresos USD</div>
            <div class="kpi-value"><?= e(format_price((int) ($stats['ingresos_usd_centavos'] ?? 0), 'USD')) ?></div>
          </div>
          <div class="kpi-card kpi-card-navy">
            <div class="kpi-label">Ingresos USDT</div>
            <div class="kpi-value"><?= e(format_price((int) ($stats['ingresos_usdt_centavos'] ?? 0), 'USDT')) ?></div>
          </div>
          <div class="kpi-card kpi-card-amber">
            <div class="kpi-label">Pendientes / Disputa</div>
            <div class="kpi-value"><?= (int) ($stats['ordenes_pendientes'] ?? 0) ?> / <?= (int) ($stats['ordenes_disputa'] ?? 0) ?></div>
          </div>
        </div>

        <div class="admin-card">
          <h2>Actividad reciente de administración</h2>
<?php if ($auditoria === []): ?>
          <p class="text-muted">Aún no hay acciones registradas en la bitácora.</p>
<?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Admin</th>
                  <th>Acción</th>
                  <th>Entidad</th>
                  <th>Motivo / Detalle</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($auditoria as $row): ?>
                <tr>
                  <td><?= e(substr((string) $row['created_at'], 0, 16)) ?></td>
                  <td><?= e((string) $row['admin_nombre']) ?></td>
                  <td><code><?= e((string) $row['accion']) ?></code></td>
                  <td><?= e((string) $row['entidad']) ?><?= $row['entidad_id'] !== null ? ' #' . (int) $row['entidad_id'] : '' ?></td>
                  <td><?= e((string) ($row['motivo'] ?: $row['detalle'] ?: '—')) ?></td>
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
