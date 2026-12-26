<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $cursoId = strict_positive_int($_POST['curso_id'] ?? null);
    $nuevoActivo = isset($_POST['activo']) && $_POST['activo'] === '1' ? 1 : 0;

    if (!csrf_verify($csrf)) {
        flash_set('error', 'Token CSRF inválido.');
    } elseif ($cursoId !== null && get_course_by_id($cursoId, false) !== null) {
        db()->prepare('UPDATE cursos SET activo = ? WHERE id = ?')->execute([$nuevoActivo, $cursoId]);
        admin_log(
            (int) $admin['id'],
            $nuevoActivo === 1 ? 'curso_activado' : 'curso_desactivado',
            'curso',
            $cursoId,
            $nuevoActivo === 1 ? 'Activado en catálogo' : 'Desactivado del catálogo'
        );
        flash_set('success', $nuevoActivo === 1 ? 'Curso activado en el catálogo.' : 'Curso desactivado del catálogo.');
    }
    redirect('/admin/cursos.php');
}

$cursos = get_all_courses_admin();

$pageTitle = 'Cursos — Admin | Cursos SolveIT';
$activeNav = 'admin';
$adminSection = 'cursos';

require RAIZ . '/templates/header.php';
require RAIZ . '/templates/admin-nav.php';
?>
    <section class="section-tight">
      <div class="container-wide">
        <div class="admin-header-row">
          <div>
            <span class="eyebrow">Panel de administración</span>
            <h1>Gestión de cursos</h1>
            <p class="text-muted">Crea, edita, cambia precios y activa o desactiva cursos del catálogo.</p>
          </div>
          <a href="/admin/curso-editar.php" class="btn btn-cyan btn-sm">+ Nuevo curso</a>
        </div>

        <div class="admin-card">
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Curso</th>
                  <th>Categoría</th>
                  <th>Precio (USD)</th>
                  <th>Contenido</th>
                  <th>Inscritos</th>
                  <th>Estado</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
<?php foreach ($cursos as $curso): ?>
                <tr>
                  <td>#<?= (int) $curso['id'] ?></td>
                  <td>
                    <strong><?= e((string) $curso['titulo']) ?></strong>
                    <div class="form-hint"><code><?= e((string) $curso['slug']) ?></code></div>
                  </td>
                  <td><?= e((string) $curso['categoria']) ?></td>
                  <td><strong><?= e(format_price((int) $curso['precio_centavos'], 'USD')) ?></strong></td>
                  <td><?= (int) $curso['total_modulos'] ?> mód. · <?= (int) $curso['total_lecciones'] ?> lec.</td>
                  <td><?= (int) $curso['total_inscritos'] ?></td>
                  <td>
                    <span class="badge <?= (int) $curso['activo'] === 1 ? 'badge-enrolled' : 'badge-status-vencida' ?>">
                      <?= (int) $curso['activo'] === 1 ? 'Activo' : 'Inactivo' ?>
                    </span>
                  </td>
                  <td>
                    <div class="inline-actions">
                      <a href="/admin/curso-editar.php?id=<?= (int) $curso['id'] ?>" class="btn btn-outline btn-sm">Editar</a>
                      <form method="post" action="/admin/cursos.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="curso_id" value="<?= (int) $curso['id'] ?>">
                        <input type="hidden" name="activo" value="<?= (int) $curso['activo'] === 1 ? '0' : '1' ?>">
                        <button type="submit" class="btn <?= (int) $curso['activo'] === 1 ? 'btn-danger' : 'btn-primary' ?> btn-sm">
                          <?= (int) $curso['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
<?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
