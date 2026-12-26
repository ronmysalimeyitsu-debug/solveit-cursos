<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_auth();
$cursoSlug = isset($_GET['curso']) && is_string($_GET['curso']) ? trim($_GET['curso']) : '';
$curso = $cursoSlug !== '' ? get_course_by_slug($cursoSlug, false) : null;

if ($curso === null) {
    http_response_code(404);
    $pageTitle = 'Curso no encontrado | Cursos SolveIT';
    $activeNav = 'mis-cursos';
    require RAIZ . '/templates/header.php';
    ?>
    <section class="section">
      <div class="container">
        <div class="empty-featured-card">
          <div class="empty-featured-inner">
            <div class="empty-pill">404</div>
            <h2>No encontramos este curso</h2>
            <p>Verifica el enlace o revisa tus cursos disponibles en el panel.</p>
            <a href="/mis-cursos.php" class="btn btn-cyan">Ir a Mis Cursos</a>
          </div>
        </div>
      </div>
    </section>
    <?php
    require RAIZ . '/templates/footer.php';
    exit;
}

// Verificación estricta de permiso en servidor en cada petición.
$esAdminAutorizado = ($user['rol'] === 'admin' && is_admin_2fa_verified());
$inscripcion = get_user_enrollment((int) $user['id'], (int) $curso['id']);
if (!$esAdminAutorizado && ($inscripcion === null || $inscripcion['estado'] !== 'ACTIVA')) {
    http_response_code(403);
    $fueSuspendida = ($inscripcion !== null && $inscripcion['estado'] === 'SUSPENDIDA');
    $pageTitle = 'Acceso restringido | Cursos SolveIT';
    $activeNav = 'mis-cursos';
    require RAIZ . '/templates/header.php';
    ?>
    <section class="section">
      <div class="container">
        <div class="empty-featured-card">
          <div class="empty-featured-inner">
            <div class="empty-pill">Acceso 403</div>
            <h2><?= $fueSuspendida ? 'Tu acceso a este curso está suspendido' : 'Aún no tienes acceso a este curso' ?></h2>
            <p>
              <?= $fueSuspendida
                ? e((string) ($inscripcion['motivo'] ?: 'El acceso fue suspendido por administración.'))
                : 'Para entrar al aula privada necesitas contar con una inscripción activa.' ?>
            </p>
            <div class="action-row-center">
<?php if ((int) $curso['activo'] === 1): ?>
              <a href="/curso.php?slug=<?= rawurlencode((string) $curso['slug']) ?>" class="btn btn-cyan">Ver ficha del curso</a>
<?php endif; ?>
              <a href="/mis-cursos.php" class="btn btn-outline-light">Ir a Mis Cursos</a>
            </div>
          </div>
        </div>

        <div class="section-header">
          <span class="eyebrow">Soporte al estudiante</span>
          <h2>¿Crees que es un error? Contáctanos</h2>
        </div>
        <?php require RAIZ . '/templates/support-cards.php'; ?>
      </div>
    </section>
    <?php
    require RAIZ . '/templates/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $leccionIdPost = strict_positive_int($_POST['leccion_id'] ?? null) ?? 0;
    $completadaPost = isset($_POST['completada']) && $_POST['completada'] === '1';

    if (!csrf_verify($csrf)) {
        flash_set('error', 'Token de seguridad inválido. Intenta nuevamente.');
    } elseif ($leccionIdPost > 0) {
        toggle_lesson_completion((int) $user['id'], (int) $curso['id'], $leccionIdPost, $completadaPost);
        flash_set('success', $completadaPost ? 'Lección marcada como completada.' : 'Lección marcada como pendiente.');
    }
    redirect('/aula.php?curso=' . rawurlencode((string) $curso['slug']) . ($leccionIdPost > 0 ? '&leccion=' . $leccionIdPost : ''));
}

$modulos = get_course_syllabus((int) $curso['id']);
$completadasMap = get_user_completed_lesson_ids((int) $user['id'], (int) $curso['id']);

$todasLecciones = [];
foreach ($modulos as $mod) {
    foreach ($mod['lecciones'] as $lec) {
        $lec['modulo_titulo'] = $mod['titulo'];
        $lec['modulo_orden'] = $mod['orden'];
        $todasLecciones[] = $lec;
    }
}

$leccionActiva = null;
$indiceActivo = 0;
$leccionSolicitada = strict_positive_int($_GET['leccion'] ?? null) ?? 0;
if ($todasLecciones !== []) {
    $leccionActiva = $todasLecciones[0];
    if ($leccionSolicitada > 0) {
        foreach ($todasLecciones as $i => $lec) {
            if ((int) $lec['id'] === $leccionSolicitada) {
                $leccionActiva = $lec;
                $indiceActivo = $i;
                break;
            }
        }
    }
}

$totalLecciones = count($todasLecciones);
$totalCompletadas = count($completadasMap);
$progresoPct = $totalLecciones > 0 ? (int) min(100, round(($totalCompletadas / $totalLecciones) * 100)) : 0;

$leccionAnterior = $indiceActivo > 0 ? $todasLecciones[$indiceActivo - 1] : null;
$leccionSiguiente = ($indiceActivo + 1) < $totalLecciones ? $todasLecciones[$indiceActivo + 1] : null;
$leccionEstaCompleta = $leccionActiva !== null && isset($completadasMap[(int) $leccionActiva['id']]);

$pageTitle = (string) $curso['titulo'] . ' — Aula | Cursos SolveIT';
$activeNav = 'mis-cursos';

require RAIZ . '/templates/header.php';
?>
    <section class="hero hero-compact">
      <div class="hero-grid-bg" aria-hidden="true"></div>
      <div class="container hero-content-wrap">
        <nav class="breadcrumb" aria-label="Ruta de navegación">
          <a href="/mis-cursos.php">Mis Cursos</a>
          <span aria-hidden="true">/</span>
          <span><?= e((string) $curso['titulo']) ?></span>
        </nav>
        <div class="aula-hero-row">
          <div>
            <h1><?= e((string) $curso['titulo']) ?></h1>
            <p class="hero-sub hero-sub-compact">Aula privada &middot; <?= $totalCompletadas ?> de <?= $totalLecciones ?> lecciones completadas (<?= $progresoPct ?>%)</p>
          </div>
          <span class="badge badge-enrolled"><?= $esAdminAutorizado ? 'Vista Admin' : 'Inscripción activa' ?></span>
        </div>
      </div>
    </section>

    <section class="section-tight">
      <div class="container aula-layout">
        <aside class="aula-sidebar" aria-label="Temario del curso">
          <div class="progress-wrap">
            <div class="progress-label">
              <span>Tu progreso</span>
              <span><?= $progresoPct ?>%</span>
            </div>
            <progress class="progress-bar" value="<?= $progresoPct ?>" max="100"><?= $progresoPct ?>%</progress>
          </div>

<?php foreach ($modulos as $mod): ?>
          <div class="aula-sidebar-mod">
            <h3>Módulo <?= (int) $mod['orden'] ?>: <?= e((string) $mod['titulo']) ?></h3>
<?php foreach ($mod['lecciones'] as $lec): ?>
<?php
  $lid = (int) $lec['id'];
  $esActiva = $leccionActiva !== null && (int) $leccionActiva['id'] === $lid;
  $estaHecha = isset($completadasMap[$lid]);
  $lecUrl = '/aula.php?curso=' . rawurlencode((string) $curso['slug']) . '&leccion=' . $lid;
?>
            <a href="<?= e($lecUrl) ?>" class="aula-lesson-link <?= $esActiva ? 'is-active' : '' ?>" <?= $esActiva ? 'aria-current="true"' : '' ?>>
              <span class="aula-check-badge <?= $estaHecha ? 'is-done' : '' ?>" aria-hidden="true"><?= $estaHecha ? '✓' : '' ?></span>
              <span><?= e((string) $lec['titulo']) ?></span>
            </a>
<?php endforeach; ?>
          </div>
<?php endforeach; ?>
        </aside>

        <article class="aula-main-card">
<?php if ($leccionActiva === null): ?>
          <h2>Este curso aún no tiene lecciones publicadas</h2>
          <p>El contenido se está cargando. Vuelve pronto o contacta a soporte.</p>
<?php else: ?>
<?php
  $hasVideo = !empty($leccionActiva['video_archivo']) && resolve_media_path((string) $leccionActiva['video_archivo']) !== null;
  $hasPdf = !empty($leccionActiva['pdf_archivo']) && resolve_media_path((string) $leccionActiva['pdf_archivo']) !== null;
  $lidActiva = (int) $leccionActiva['id'];
  $videoSrc = $hasVideo ? protected_media_url((int) $user['id'], $lidActiva, 'video') : null;
  $pdfViewUrl = $hasPdf ? protected_media_url((int) $user['id'], $lidActiva, 'pdf', false) : null;
  $pdfDlUrl = $hasPdf ? protected_media_url((int) $user['id'], $lidActiva, 'pdf', true) : null;
?>
          <span class="eyebrow">Módulo <?= (int) $leccionActiva['modulo_orden'] ?> &middot; <?= e((string) $leccionActiva['modulo_titulo']) ?></span>
          <h2><?= e((string) $leccionActiva['titulo']) ?></h2>
          <p class="lesson-meta">
            Duración estimada: <?= e((string) $leccionActiva['duracion']) ?>
<?php if ($leccionEstaCompleta): ?>
            &middot; <span class="lesson-done-label">Completada</span>
<?php endif; ?>
          </p>

<?php if ($videoSrc !== null): ?>
          <div class="lesson-video-wrap">
            <video class="lesson-video-player" controls controlsList="nodownload" preload="metadata" src="<?= e($videoSrc) ?>">
              Tu navegador no soporta la reproducción de video HTML5.
            </video>
            <div class="lesson-video-caption">
              Reproducción protegida: el archivo no tiene enlace público directo y requiere tu sesión activa.
            </div>
          </div>
<?php endif; ?>

          <div class="lesson-content">
            <?= render_lesson_text((string) $leccionActiva['contenido']) ?>
          </div>

<?php if ($pdfViewUrl !== null && $pdfDlUrl !== null): ?>
          <div class="lesson-resource-box">
            <div>
              <strong><?= e((string) ($leccionActiva['pdf_titulo'] ?: 'Guía de estudio en PDF')) ?></strong>
              <div class="form-hint">Enlace firmado temporalmente y protegido contra acceso directo.</div>
            </div>
            <div class="lesson-resource-actions">
              <a class="btn btn-primary btn-sm" href="<?= e($pdfViewUrl) ?>" target="_blank" rel="noopener noreferrer">Ver PDF</a>
              <a class="btn btn-outline btn-sm" href="<?= e($pdfDlUrl) ?>">Descargar PDF</a>
            </div>
          </div>
<?php endif; ?>

          <div class="lesson-actions">
            <form method="post" action="/aula.php?curso=<?= rawurlencode((string) $curso['slug']) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="leccion_id" value="<?= $lidActiva ?>">
              <input type="hidden" name="completada" value="<?= $leccionEstaCompleta ? '0' : '1' ?>">
              <button type="submit" class="btn <?= $leccionEstaCompleta ? 'btn-outline' : 'btn-cyan' ?> btn-sm">
                <?= $leccionEstaCompleta ? 'Marcar como pendiente' : 'Marcar como completada' ?>
              </button>
            </form>

            <div class="lesson-nav-group">
<?php if ($leccionAnterior !== null): ?>
              <a href="/aula.php?curso=<?= rawurlencode((string) $curso['slug']) ?>&leccion=<?= (int) $leccionAnterior['id'] ?>" class="btn btn-outline btn-sm">&larr; Anterior</a>
<?php endif; ?>
<?php if ($leccionSiguiente !== null): ?>
              <a href="/aula.php?curso=<?= rawurlencode((string) $curso['slug']) ?>&leccion=<?= (int) $leccionSiguiente['id'] ?>" class="btn btn-primary btn-sm">Siguiente &rarr;</a>
<?php endif; ?>
            </div>
          </div>
<?php endif; ?>
        </article>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
