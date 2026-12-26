<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_auth();
$inscripciones = get_user_enrollments_with_courses((int) $user['id']);

$activas = [];
$suspendidas = [];
foreach ($inscripciones as $item) {
    if ($item['inscripcion_estado'] === 'ACTIVA') {
        $activas[] = $item;
    } else {
        $suspendidas[] = $item;
    }
}

$stmtOrd = db()->prepare(
    'SELECT o.referencia, o.proveedor, o.monto_centavos, o.moneda, o.estado, o.created_at, c.titulo AS curso_titulo
       FROM ordenes o
       JOIN cursos c ON c.id = o.curso_id
      WHERE o.usuario_id = ?
      ORDER BY o.created_at DESC, o.id DESC
      LIMIT 15'
);
$stmtOrd->execute([(int) $user['id']]);
$misOrdenes = $stmtOrd->fetchAll();

$pageTitle = 'Mis Cursos | Cursos SolveIT';
$pageDescription = 'Accede a tus cursos inscritos y sigue tu progreso en SolveIT Venezuela.';
$activeNav = 'mis-cursos';

require RAIZ . '/templates/header.php';
?>
    <section class="hero hero-compact">
      <div class="hero-grid-bg" aria-hidden="true"></div>
      <div class="container hero-content-wrap">
        <div class="hero-badge">
          <span class="hero-badge-dot" aria-hidden="true"></span>
          Panel de estudiante
        </div>
        <h1>Hola, <?= e((string) $user['nombre']) ?></h1>
        <p class="hero-sub hero-sub-compact">
          <?= count($activas) === 0
            ? 'Aún no tienes cursos activos en tu cuenta.'
            : (count($activas) === 1 ? 'Tienes 1 curso activo listo para continuar.' : 'Tienes ' . count($activas) . ' cursos activos listos para continuar.') ?>
        </p>
      </div>
    </section>

    <section class="section">
      <div class="container">
<?php if ($user['email_verificado_at'] === null): ?>
        <div class="alert alert-warning" role="status">
          <span>
            Tu correo electrónico (<strong><?= e((string) $user['email']) ?></strong>) aún no está verificado. Verifícalo para poder comprar cursos.
            <form method="post" action="/verificar-email.php" class="alert-inline-form">
              <?= csrf_field() ?>
              <button type="submit" class="alert-inline-btn">Reenviar correo de verificación</button>
            </form>
          </span>
        </div>
<?php endif; ?>

<?php if ($activas === []): ?>
        <div class="empty-featured-card">
          <div class="empty-featured-inner">
            <div class="empty-pill">Tu próximo paso</div>
            <h2>Acá estará tu próximo curso</h2>
            <p>Explora el catálogo práctico de IA, Kommo CRM, Automatización con n8n y Odoo ERP para activar tu primera ruta de aprendizaje.</p>
            <a href="/" class="btn btn-cyan btn-lg">Explorar catálogo</a>
          </div>
        </div>
<?php else: ?>
        <div class="enrolled-grid">
<?php foreach ($activas as $item): ?>
<?php
  $totalLec = (int) $item['total_lecciones'];
  $compLec = (int) $item['lecciones_completadas'];
  $pct = $totalLec > 0 ? (int) min(100, round(($compLec / $totalLec) * 100)) : 0;
  $aulaUrl = '/aula.php?curso=' . rawurlencode((string) $item['slug']);
?>
          <article class="course-card">
            <div class="course-card-badges">
              <span class="badge badge-cyan"><?= e((string) $item['categoria']) ?></span>
              <span class="badge badge-enrolled">Activa</span>
            </div>

            <h3><a href="<?= e($aulaUrl) ?>"><?= e((string) $item['titulo']) ?></a></h3>
            <p><?= e((string) $item['subtitulo']) ?></p>

            <div class="progress-wrap">
              <div class="progress-label">
                <span>Progreso</span>
                <span><?= $compLec ?> / <?= $totalLec ?> lecciones (<?= $pct ?>%)</span>
              </div>
              <progress class="progress-bar" value="<?= $pct ?>" max="100"><?= $pct ?>%</progress>
            </div>

            <div class="course-card-footer">
              <span class="pill"><?= e((string) $item['nivel']) ?></span>
              <a href="<?= e($aulaUrl) ?>" class="btn btn-cyan btn-sm">
                <?= $compLec > 0 ? 'Continuar curso' : 'Empezar curso' ?>
              </a>
            </div>
          </article>
<?php endforeach; ?>
        </div>
<?php endif; ?>

<?php if ($suspendidas !== []): ?>
        <div class="mt-section">
          <h2 class="mb-md">Accesos suspendidos</h2>
          <div class="enrolled-grid">
<?php foreach ($suspendidas as $item): ?>
            <article class="course-card">
              <div class="course-card-badges">
                <span class="badge badge-cyan"><?= e((string) $item['categoria']) ?></span>
                <span class="badge badge-suspended">Suspendida</span>
              </div>
              <h3><?= e((string) $item['titulo']) ?></h3>
              <p><?= e((string) ($item['motivo'] ?: 'Este acceso fue suspendido por administración.')) ?></p>
              <div class="course-card-footer">
                <a href="/curso.php?slug=<?= rawurlencode((string) $item['slug']) ?>" class="btn btn-outline btn-sm btn-block">Ver ficha del curso</a>
              </div>
            </article>
<?php endforeach; ?>
          </div>
        </div>
<?php endif; ?>

<?php if ($misOrdenes !== []): ?>
        <div class="mt-section">
          <div class="admin-card">
            <h2>Mis órdenes recientes</h2>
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
                    <th>Acción</th>
                  </tr>
                </thead>
                <tbody>
<?php foreach ($misOrdenes as $ord): ?>
                  <tr>
                    <td><code><?= e((string) $ord['referencia']) ?></code></td>
                    <td><?= e((string) $ord['curso_titulo']) ?></td>
                    <td><?= e(provider_label((string) $ord['proveedor'])) ?></td>
                    <td><?= e(format_price((int) $ord['monto_centavos'], (string) $ord['moneda'])) ?></td>
                    <td><span class="badge badge-status-<?= e((string) $ord['estado']) ?>"><?= e(order_status_label((string) $ord['estado'])) ?></span></td>
                    <td><?= e(substr((string) $ord['created_at'], 0, 16)) ?></td>
                    <td><a class="text-link" href="/gracias.php?orden=<?= rawurlencode((string) $ord['referencia']) ?>">Ver estado</a></td>
                  </tr>
<?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
<?php endif; ?>
      </div>
    </section>

    <section class="section section-alt">
      <div class="container">
        <div class="section-header">
          <span class="eyebrow">Soporte al estudiante</span>
          <h2>¿Necesitas ayuda con tu acceso o un pago?</h2>
          <p>Escríbenos directamente por cualquiera de nuestros canales oficiales.</p>
        </div>
        <?php require RAIZ . '/templates/support-cards.php'; ?>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
