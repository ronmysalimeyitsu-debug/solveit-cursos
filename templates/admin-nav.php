<?php
declare(strict_types=1);

/*
 * Sub-navegación del Panel de Administración (siempre tras require_admin()).
 */
$adminSection = $adminSection ?? 'dashboard';
?>
<div class="admin-subnav">
  <div class="container-wide admin-subnav-inner">
    <nav class="admin-links" aria-label="Navegación de administración">
      <a href="/admin/" class="<?= $adminSection === 'dashboard' ? 'is-active' : '' ?>">Resumen</a>
      <a href="/admin/ordenes.php" class="<?= $adminSection === 'ordenes' ? 'is-active' : '' ?>">Órdenes</a>
      <a href="/admin/clientes.php" class="<?= $adminSection === 'clientes' ? 'is-active' : '' ?>">Clientes</a>
      <a href="/admin/cursos.php" class="<?= $adminSection === 'cursos' ? 'is-active' : '' ?>">Cursos</a>
    </nav>
    <span class="admin-session-tag">2FA activo &middot; Sesión corta (15 min inactividad)</span>
  </div>
</div>
