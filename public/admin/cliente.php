<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin();
$clienteId = strict_positive_int($_GET['id'] ?? null);
$cliente = $clienteId !== null ? admin_get_client($clienteId) : null;

if ($cliente === null) {
    http_response_code(404);
    exit('Cliente no encontrado.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $cursoId = strict_positive_int($_POST['curso_id'] ?? null);
    $nuevoEstado = isset($_POST['estado']) && is_string($_POST['estado']) ? $_POST['estado'] : '';
    $motivo = isset($_POST['motivo']) && is_string($_POST['motivo']) ? trim($_POST['motivo']) : '';

    if (!csrf_verify($csrf)) {
        flash_set('error', 'Token CSRF inválido.');
    } elseif ($cursoId === null || get_course_by_id($cursoId, false) === null) {
        flash_set('error', 'Selecciona un curso válido.');
    } else {
        $res = admin_set_manual_enrollment((int) $admin['id'], $clienteId, $cursoId, $nuevoEstado, $motivo);
        if ($res['ok']) {
            flash_set('success', $nuevoEstado === 'ACTIVA' ? 'Acceso manual otorgado y registrado en auditoría.' : 'Acceso suspendido y registrado en auditoría.');
        } else {
            flash_set('error', (string) $res['error']);
        }
    }
    redirect('/admin/cliente.php?id=' . $clienteId);
}

$inscripciones = admin_get_client_enrollments($clienteId);
$ordenes = admin_get_client_orders($clienteId);
$cursos = get_all_courses_admin();

$stmtAud = db()->prepare(
    'SELECT a.accion, a.entidad_id, a.motivo, a.detalle, a.created_at,
            u.nombre AS admin_nombre, u.email AS admin_email
       FROM admin_auditoria a
       JOIN usuarios u ON u.id = a.admin_id
      WHERE a.entidad = \'inscripcion\' AND a.detalle = ?
      ORDER BY a.created_at DESC, a.id DESC
      LIMIT 50'
);
$stmtAud->execute(['usuario_id=' . $clienteId]);
$bitacoraAccesos = $stmtAud->fetchAll();

$pageTitle = 'Cliente: ' . (string) $cliente['nombre'] . ' — Admin | Cursos SolveIT';
$activeNav = 'admin';
$adminSection = 'clientes';

require RAIZ . '/templates/header.php';
require RAIZ . '/templates/admin-nav.php';
?>
    <section class="section-tight">
      <div class="container-wide">
        <div class="admin-header-row">
          <div>
            <span class="eyebrow">Ficha de cliente</span>
            <h1><?= e((string) $cliente['nombre']) ?></h1>
            <p class="text-muted"><?= e((string) $cliente['email']) ?> &middot; Tel: <?= e((string) ($cliente['telefono'] ?: 'No registrado')) ?> &middot; Registro: <?= e(substr((string) $cliente['created_at'], 0, 16)) ?></p>
          </div>
          <a href="/admin/clientes.php" class="btn btn-outline btn-sm">Volver a clientes</a>
        </div>

        <div class="admin-card">
          <h2>Dar o suspender acceso manual (con motivo y auditoría)</h2>
          <form method="post" action="/admin/cliente.php?id=<?= (int) $cliente['id'] ?>">
            <?= csrf_field() ?>
            <div class="admin-form-grid">
              <div class="form-group">
                <label for="curso_id">Curso</label>
                <select id="curso_id" name="curso_id" class="form-control" required>
<?php foreach ($cursos as $c): ?>
                  <option value="<?= (int) $c['id'] ?>"><?= e((string) $c['titulo']) ?></option>
<?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label for="estado">Acción</label>
                <select id="estado" name="estado" class="form-control" required>
                  <option value="ACTIVA">Otorgar / Reactivar acceso</option>
                  <option value="SUSPENDIDA">Suspender acceso</option>
                </select>
              </div>
              <div class="form-group admin-form-span2">
                <label for="motivo">Motivo obligatorio (quedará registrado junto con tu usuario)</label>
                <input type="text" id="motivo" name="motivo" class="form-control" maxlength="255" placeholder="Ej. Pago verificado por soporte / Suspensión por disputa..." required>
              </div>
            </div>
            <button type="submit" class="btn btn-cyan btn-sm">Guardar cambio de acceso</button>
          </form>
        </div>

        <div class="admin-card">
          <h2>Cursos asignados (<?= count($inscripciones) ?>)</h2>
<?php if ($inscripciones === []): ?>
          <p class="text-muted">Este cliente aún no tiene inscripciones.</p>
<?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Curso</th>
                  <th>Origen</th>
                  <th>Estado</th>
                  <th>Motivo</th>
                  <th>Responsable</th>
                  <th>Actualizado</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($inscripciones as $ins): ?>
                <tr>
                  <td><?= e((string) $ins['curso_titulo']) ?></td>
                  <td><?= e((string) $ins['origen']) ?></td>
                  <td><span class="badge badge-status-<?= e(strtolower((string) $ins['estado'])) ?>"><?= e((string) $ins['estado']) ?></span></td>
                  <td><?= e((string) ($ins['motivo'] ?: '—')) ?></td>
                  <td><?= e((string) ($ins['admin_nombre'] ? $ins['admin_nombre'] . ' (' . $ins['admin_email'] . ')' : 'Sistema')) ?></td>
                  <td><?= e(substr((string) ($ins['suspendida_at'] ?: $ins['activada_at']), 0, 16)) ?></td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
<?php endif; ?>
        </div>

        <div class="admin-card">
          <h2>Historial de compras / órdenes (<?= count($ordenes) ?>)</h2>
<?php if ($ordenes === []): ?>
          <p class="text-muted">No registra órdenes todavía.</p>
<?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Referencia</th>
                  <th>Curso</th>
                  <th>Método</th>
                  <th>Monto</th>
                  <th>Estado</th>
                  <th>Fecha</th>
                  <th>Ver</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($ordenes as $ord): ?>
                <tr>
                  <td><code><?= e((string) $ord['referencia']) ?></code></td>
                  <td><?= e((string) $ord['curso_titulo']) ?></td>
                  <td><?= e(provider_label((string) $ord['proveedor'])) ?></td>
                  <td><?= e(format_price((int) $ord['monto_centavos'], (string) $ord['moneda'])) ?></td>
                  <td><span class="badge badge-status-<?= e((string) $ord['estado']) ?>"><?= e(order_status_label((string) $ord['estado'])) ?></span></td>
                  <td><?= e(substr((string) $ord['created_at'], 0, 16)) ?></td>
                  <td><a class="text-link" href="/admin/orden.php?id=<?= (int) $ord['id'] ?>">Detalle</a></td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
<?php endif; ?>
        </div>

        <div class="admin-card">
          <h2>Bitácora histórica de cambios de acceso (<?= count($bitacoraAccesos) ?>)</h2>
<?php if ($bitacoraAccesos === []): ?>
          <p class="text-muted">No hay cambios manuales registrados para este cliente.</p>
<?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Acción</th>
                  <th>Curso ID</th>
                  <th>Motivo</th>
                  <th>Administrador</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($bitacoraAccesos as $b): ?>
                <tr>
                  <td><?= e(substr((string) $b['created_at'], 0, 16)) ?></td>
                  <td><code><?= e((string) $b['accion']) ?></code></td>
                  <td>#<?= (int) ($b['entidad_id'] ?? 0) ?></td>
                  <td><?= e((string) ($b['motivo'] ?: '—')) ?></td>
                  <td><?= e((string) $b['admin_nombre']) ?> (<?= e((string) $b['admin_email']) ?>)</td>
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
