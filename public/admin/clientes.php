<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin();
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$clientes = admin_list_clients($search);

$pageTitle = 'Clientes — Admin | Cursos SolveIT';
$activeNav = 'admin';
$adminSection = 'clientes';

require RAIZ . '/templates/header.php';
require RAIZ . '/templates/admin-nav.php';
?>
    <section class="section-tight">
      <div class="container-wide">
        <div class="admin-header-row">
          <div>
            <span class="eyebrow">Panel de administración</span>
            <h1>Clientes</h1>
            <p class="text-muted">Nombre, correo, teléfono, registro, cursos y compras. Nunca contraseñas ni datos de tarjeta.</p>
          </div>
        </div>

        <div class="admin-card">
          <form method="get" action="/admin/clientes.php" class="inline-actions">
            <label for="q" class="sr-only">Buscar cliente</label>
            <input type="search" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Buscar por nombre, correo o teléfono...">
            <button type="submit" class="btn btn-primary btn-sm">Buscar</button>
            <?php if ($search !== ''): ?>
            <a href="/admin/clientes.php" class="btn btn-outline btn-sm">Limpiar</a>
            <?php endif; ?>
          </form>
        </div>

        <div class="admin-card">
          <h2>Clientes registrados (<?= count($clientes) ?>)</h2>
<?php if ($clientes === []): ?>
          <p class="text-muted">No se encontraron clientes.</p>
<?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Nombre</th>
                  <th>Correo</th>
                  <th>Teléfono</th>
                  <th>Registro</th>
                  <th>Cursos activos</th>
                  <th>Compras pagadas</th>
                  <th>Acción</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($clientes as $cli): ?>
                <tr>
                  <td><strong><?= e((string) $cli['nombre']) ?></strong></td>
                  <td>
                    <?= e((string) $cli['email']) ?>
                    <div class="form-hint"><?= $cli['email_verificado_at'] !== null ? 'Verificado' : 'Sin verificar' ?></div>
                  </td>
                  <td><?= e((string) ($cli['telefono'] ?: '—')) ?></td>
                  <td><?= e(substr((string) $cli['created_at'], 0, 10)) ?></td>
                  <td><?= (int) $cli['cursos_activos'] ?></td>
                  <td><?= (int) $cli['compras_pagadas'] ?></td>
                  <td><a class="btn btn-outline btn-sm" href="/admin/cliente.php?id=<?= (int) $cli['id'] ?>">Ver ficha</a></td>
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
