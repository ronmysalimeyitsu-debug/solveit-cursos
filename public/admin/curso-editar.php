<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin();
$cursoId = strict_positive_int($_GET['id'] ?? null);
$curso = $cursoId !== null ? get_course_by_id($cursoId, false) : null;
$esNuevo = ($curso === null);

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? $_POST['accion'] : 'guardar_curso';

    if (!csrf_verify($csrf)) {
        $error = 'Token CSRF inválido. Recarga la página.';
    } elseif ($accion === 'guardar_curso') {
        $titulo = isset($_POST['titulo']) && is_string($_POST['titulo']) ? trim($_POST['titulo']) : '';
        $slugRaw = isset($_POST['slug']) && is_string($_POST['slug']) ? trim($_POST['slug']) : '';
        $slug = slugify($slugRaw !== '' ? $slugRaw : $titulo);
        $subtitulo = isset($_POST['subtitulo']) && is_string($_POST['subtitulo']) ? trim($_POST['subtitulo']) : '';
        $descripcion = isset($_POST['descripcion']) && is_string($_POST['descripcion']) ? trim($_POST['descripcion']) : '';
        $categoria = isset($_POST['categoria']) && is_string($_POST['categoria']) ? trim($_POST['categoria']) : '';
        $nivel = isset($_POST['nivel']) && is_string($_POST['nivel']) ? trim($_POST['nivel']) : 'Básico';
        $duracion = isset($_POST['duracion']) && is_string($_POST['duracion']) ? trim($_POST['duracion']) : '';
        $precioRaw = isset($_POST['precio_usd']) && is_string($_POST['precio_usd']) ? trim($_POST['precio_usd']) : '';
        $precioCentavos = decimal_to_centavos($precioRaw);
        $beneficios = isset($_POST['beneficios']) && is_string($_POST['beneficios']) ? trim($_POST['beneficios']) : '';
        $activo = isset($_POST['activo']) && $_POST['activo'] === '1' ? 1 : 0;

        if ($titulo === '' || $slug === '' || $subtitulo === '' || $descripcion === '' || $categoria === '' || $duracion === '') {
            $error = 'Completa todos los campos obligatorios del curso.';
        } elseif (!in_array($nivel, ['Básico', 'Intermedio', 'Avanzado'], true)) {
            $error = 'Nivel inválido.';
        } elseif ($precioCentavos === null || $precioCentavos <= 0) {
            $error = 'Ingresa un precio válido mayor a 0 (ej. 49.00).';
        } else {
            try {
                if ($esNuevo) {
                    db()->prepare(
                        'INSERT INTO cursos (slug, titulo, subtitulo, descripcion, categoria, nivel, duracion, precio_centavos, moneda, activo, beneficios)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'USD\', ?, ?)'
                    )->execute([$slug, $titulo, $subtitulo, $descripcion, $categoria, $nivel, $duracion, $precioCentavos, $activo, $beneficios]);
                    $newId = (int) db()->lastInsertId();
                    admin_log((int) $admin['id'], 'curso_creado', 'curso', $newId, 'Curso creado: ' . $titulo, 'precio=' . centavos_to_decimal($precioCentavos));
                    flash_set('success', 'Curso creado correctamente. Ahora puedes agregar módulos y lecciones.');
                    redirect('/admin/curso-editar.php?id=' . $newId);
                } else {
                    $precioAnterior = (int) $curso['precio_centavos'];
                    db()->prepare(
                        'UPDATE cursos
                            SET slug = ?, titulo = ?, subtitulo = ?, descripcion = ?, categoria = ?,
                                nivel = ?, duracion = ?, precio_centavos = ?, activo = ?, beneficios = ?
                          WHERE id = ?'
                    )->execute([$slug, $titulo, $subtitulo, $descripcion, $categoria, $nivel, $duracion, $precioCentavos, $activo, $beneficios, (int) $curso['id']]);
                    $detalle = 'precio ' . centavos_to_decimal($precioAnterior) . ' -> ' . centavos_to_decimal($precioCentavos) . ', activo=' . $activo;
                    admin_log((int) $admin['id'], 'curso_editado', 'curso', (int) $curso['id'], 'Curso actualizado: ' . $titulo, $detalle);
                    flash_set('success', 'Cambios guardados correctamente.');
                    redirect('/admin/curso-editar.php?id=' . (int) $curso['id']);
                }
            } catch (PDOException $ex) {
                if ((string) $ex->getCode() === '23000') {
                    $error = 'Ya existe un curso con ese slug.';
                } else {
                    error_log('Error guardando curso: ' . $ex->getMessage());
                    $error = 'Error al guardar el curso.';
                }
            }
        }
    } elseif ($accion === 'agregar_modulo' && !$esNuevo) {
        $orden = strict_positive_int($_POST['orden'] ?? null) ?? 1;
        $modTitulo = isset($_POST['mod_titulo']) && is_string($_POST['mod_titulo']) ? trim($_POST['mod_titulo']) : '';
        $modResumen = isset($_POST['mod_resumen']) && is_string($_POST['mod_resumen']) ? trim($_POST['mod_resumen']) : '';
        if ($modTitulo === '') {
            $error = 'El título del módulo es obligatorio.';
        } else {
            try {
                db()->prepare('INSERT INTO curso_modulos (curso_id, orden, titulo, resumen) VALUES (?, ?, ?, ?)')
                    ->execute([(int) $curso['id'], $orden, $modTitulo, $modResumen]);
                admin_log((int) $admin['id'], 'modulo_creado', 'curso', (int) $curso['id'], $modTitulo);
                flash_set('success', 'Módulo agregado.');
                redirect('/admin/curso-editar.php?id=' . (int) $curso['id']);
            } catch (PDOException $ex) {
                $error = 'No se pudo agregar el módulo (verifica que el número de orden no esté repetido).';
            }
        }
    } elseif ($accion === 'agregar_leccion' && !$esNuevo) {
        $moduloId = strict_positive_int($_POST['modulo_id'] ?? null);
        $ordenLec = strict_positive_int($_POST['orden_lec'] ?? null) ?? 1;
        $lecTitulo = isset($_POST['lec_titulo']) && is_string($_POST['lec_titulo']) ? trim($_POST['lec_titulo']) : '';
        $lecDuracion = isset($_POST['lec_duracion']) && is_string($_POST['lec_duracion']) ? trim($_POST['lec_duracion']) : '15 min';
        $lecContenido = isset($_POST['lec_contenido']) && is_string($_POST['lec_contenido']) ? trim($_POST['lec_contenido']) : '';
        $pdfTituloNuevo = isset($_POST['pdf_titulo_nuevo']) && is_string($_POST['pdf_titulo_nuevo']) ? trim($_POST['pdf_titulo_nuevo']) : '';

        $modCheck = null;
        if ($moduloId !== null) {
            $stmtM = db()->prepare('SELECT id FROM curso_modulos WHERE id = ? AND curso_id = ? LIMIT 1');
            $stmtM->execute([$moduloId, (int) $curso['id']]);
            $modCheck = $stmtM->fetch() ?: null;
        }

        if ($modCheck === null) {
            $error = 'Selecciona un módulo válido de este curso.';
        } elseif ($lecTitulo === '' || $lecContenido === '') {
            $error = 'El título y el contenido de la lección son obligatorios.';
        } else {
            $videoRel = null;
            $pdfRel = null;
            $uploadOk = true;

            if (isset($_FILES['video_archivo']) && is_array($_FILES['video_archivo']) && (int) ($_FILES['video_archivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upV = store_uploaded_media($_FILES['video_archivo'], 'video');
                if (!$upV['ok']) {
                    $error = (string) $upV['error'];
                    $uploadOk = false;
                } else {
                    $videoRel = (string) $upV['relative_path'];
                }
            }
            if ($uploadOk && isset($_FILES['pdf_archivo']) && is_array($_FILES['pdf_archivo']) && (int) ($_FILES['pdf_archivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upP = store_uploaded_media($_FILES['pdf_archivo'], 'pdf');
                if (!$upP['ok']) {
                    $error = (string) $upP['error'];
                    $uploadOk = false;
                } else {
                    $pdfRel = (string) $upP['relative_path'];
                }
            }

            if ($uploadOk) {
                try {
                    db()->prepare(
                        'INSERT INTO curso_lecciones (modulo_id, orden, titulo, duracion, video_archivo, pdf_titulo, pdf_archivo, contenido)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $moduloId,
                        $ordenLec,
                        $lecTitulo,
                        $lecDuracion !== '' ? $lecDuracion : '15 min',
                        $videoRel,
                        $pdfRel !== null ? ($pdfTituloNuevo !== '' ? $pdfTituloNuevo : 'Guía de estudio (PDF)') : null,
                        $pdfRel,
                        $lecContenido,
                    ]);
                    $newLecId = (int) db()->lastInsertId();
                    admin_log((int) $admin['id'], 'leccion_creada', 'leccion', $newLecId, $lecTitulo, 'curso_id=' . (int) $curso['id']);
                    flash_set('success', 'Lección agregada correctamente al módulo.');
                    redirect('/admin/curso-editar.php?id=' . (int) $curso['id']);
                } catch (PDOException $ex) {
                    $error = 'No se pudo agregar la lección (verifica que el número de orden no esté repetido en ese módulo).';
                }
            }
        }
    } elseif ($accion === 'subir_media' && !$esNuevo) {
        $leccionId = strict_positive_int($_POST['leccion_id'] ?? null);
        $tipo = isset($_POST['tipo']) && is_string($_POST['tipo']) ? $_POST['tipo'] : '';
        $pdfTitulo = isset($_POST['pdf_titulo']) && is_string($_POST['pdf_titulo']) ? trim($_POST['pdf_titulo']) : '';

        if ($leccionId === null || !in_array($tipo, ['video', 'pdf'], true)) {
            $error = 'Parámetros inválidos para subida de archivo.';
        } elseif (!isset($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
            $error = 'Selecciona un archivo para subir.';
        } else {
            $lecInfo = get_lesson_with_course($leccionId);
            if ($lecInfo === null || (int) $lecInfo['curso_id'] !== (int) $curso['id']) {
                $error = 'La lección no pertenece a este curso.';
            } else {
                $upload = store_uploaded_media($_FILES['archivo'], $tipo);
                if (!$upload['ok']) {
                    $error = (string) $upload['error'];
                } else {
                    if ($tipo === 'video') {
                        db()->prepare('UPDATE curso_lecciones SET video_archivo = ? WHERE id = ?')
                            ->execute([$upload['relative_path'], $leccionId]);
                    } else {
                        db()->prepare('UPDATE curso_lecciones SET pdf_archivo = ?, pdf_titulo = ? WHERE id = ?')
                            ->execute([$upload['relative_path'], $pdfTitulo !== '' ? $pdfTitulo : 'Guía de estudio (PDF)', $leccionId]);
                    }
                    admin_log((int) $admin['id'], 'media_protegido_subido', 'leccion', $leccionId, $tipo . ' actualizado');
                    flash_set('success', 'Archivo protegido guardado fuera de public/.');
                    redirect('/admin/curso-editar.php?id=' . (int) $curso['id']);
                }
            }
        }
    }
}

$modulos = !$esNuevo ? get_course_syllabus((int) $curso['id']) : [];

$pageTitle = ($esNuevo ? 'Nuevo curso' : 'Editar curso') . ' — Admin | Cursos SolveIT';
$activeNav = 'admin';
$adminSection = 'cursos';

require RAIZ . '/templates/header.php';
require RAIZ . '/templates/admin-nav.php';
?>
    <section class="section-tight">
      <div class="container-wide">
        <div class="admin-header-row">
          <div>
            <span class="eyebrow">Gestión de cursos</span>
            <h1><?= $esNuevo ? 'Crear nuevo curso' : 'Editar: ' . e((string) $curso['titulo']) ?></h1>
          </div>
          <a href="/admin/cursos.php" class="btn btn-outline btn-sm">Volver a cursos</a>
        </div>

<?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><span><?= e($error) ?></span></div>
<?php endif; ?>

        <div class="admin-card">
          <h2>Datos principales y precio</h2>
          <form method="post" action="/admin/curso-editar.php<?= $esNuevo ? '' : '?id=' . (int) $curso['id'] ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar_curso">
            <div class="admin-form-grid">
              <div class="form-group">
                <label for="titulo">Título</label>
                <input type="text" id="titulo" name="titulo" class="form-control" value="<?= e((string) ($curso['titulo'] ?? '')) ?>" required>
              </div>
              <div class="form-group">
                <label for="slug">Slug (URL)</label>
                <input type="text" id="slug" name="slug" class="form-control" value="<?= e((string) ($curso['slug'] ?? '')) ?>" placeholder="se-genera-automaticamente">
              </div>
              <div class="form-group admin-form-span2">
                <label for="subtitulo">Subtítulo breve</label>
                <input type="text" id="subtitulo" name="subtitulo" class="form-control" value="<?= e((string) ($curso['subtitulo'] ?? '')) ?>" required>
              </div>
              <div class="form-group admin-form-span2">
                <label for="descripcion">Descripción completa</label>
                <textarea id="descripcion" name="descripcion" class="form-control form-textarea" required><?= e((string) ($curso['descripcion'] ?? '')) ?></textarea>
              </div>
              <div class="form-group">
                <label for="categoria">Categoría</label>
                <input type="text" id="categoria" name="categoria" class="form-control" value="<?= e((string) ($curso['categoria'] ?? '')) ?>" required>
              </div>
              <div class="form-group">
                <label for="nivel">Nivel</label>
                <select id="nivel" name="nivel" class="form-control">
<?php foreach (['Básico', 'Intermedio', 'Avanzado'] as $niv): ?>
                  <option value="<?= e($niv) ?>" <?= ((string) ($curso['nivel'] ?? 'Básico')) === $niv ? 'selected' : '' ?>><?= e($niv) ?></option>
<?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label for="duracion">Duración</label>
                <input type="text" id="duracion" name="duracion" class="form-control" value="<?= e((string) ($curso['duracion'] ?? '')) ?>" placeholder="6 horas · 3 módulos" required>
              </div>
              <div class="form-group">
                <label for="precio_usd">Precio oficial (USD / equivalente USDT)</label>
                <input type="text" id="precio_usd" name="precio_usd" class="form-control" value="<?= e($esNuevo ? '49.00' : centavos_to_decimal((int) $curso['precio_centavos'])) ?>" required>
              </div>
              <div class="form-group admin-form-span2">
                <label for="beneficios">Beneficios (uno por línea)</label>
                <textarea id="beneficios" name="beneficios" class="form-control form-textarea"><?= e((string) ($curso['beneficios'] ?? '')) ?></textarea>
              </div>
              <div class="form-group">
                <label for="activo">Visibilidad en catálogo</label>
                <select id="activo" name="activo" class="form-control">
                  <option value="1" <?= ((int) ($curso['activo'] ?? 1)) === 1 ? 'selected' : '' ?>>Activo (visible)</option>
                  <option value="0" <?= ((int) ($curso['activo'] ?? 1)) === 0 ? 'selected' : '' ?>>Inactivo (oculto)</option>
                </select>
              </div>
            </div>
            <button type="submit" class="btn btn-cyan">Guardar curso</button>
          </form>
        </div>

<?php if (!$esNuevo): ?>
        <div class="admin-card">
          <h2>Agregar módulo</h2>
          <form method="post" action="/admin/curso-editar.php?id=<?= (int) $curso['id'] ?>" class="admin-form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="agregar_modulo">
            <div class="form-group">
              <label for="orden">Número de orden</label>
              <input type="number" id="orden" name="orden" class="form-control" value="<?= count($modulos) + 1 ?>" min="1" required>
            </div>
            <div class="form-group">
              <label for="mod_titulo">Título del módulo</label>
              <input type="text" id="mod_titulo" name="mod_titulo" class="form-control" required>
            </div>
            <div class="form-group admin-form-span2">
              <label for="mod_resumen">Resumen (opcional)</label>
              <input type="text" id="mod_resumen" name="mod_resumen" class="form-control">
            </div>
            <div>
              <button type="submit" class="btn btn-primary btn-sm">Agregar módulo</button>
            </div>
          </form>
        </div>

<?php if ($modulos !== []): ?>
        <div class="admin-card">
          <h2>Agregar lección (con video/PDF protegido opcional)</h2>
          <form method="post" action="/admin/curso-editar.php?id=<?= (int) $curso['id'] ?>" enctype="multipart/form-data" class="admin-form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="agregar_leccion">
            <div class="form-group">
              <label for="modulo_id">Módulo</label>
              <select id="modulo_id" name="modulo_id" class="form-control" required>
<?php foreach ($modulos as $modOpt): ?>
                <option value="<?= (int) $modOpt['id'] ?>">Módulo <?= (int) $modOpt['orden'] ?>: <?= e((string) $modOpt['titulo']) ?></option>
<?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label for="orden_lec">Número de orden</label>
              <input type="number" id="orden_lec" name="orden_lec" class="form-control" value="1" min="1" required>
            </div>
            <div class="form-group">
              <label for="lec_titulo">Título de la lección</label>
              <input type="text" id="lec_titulo" name="lec_titulo" class="form-control" required>
            </div>
            <div class="form-group">
              <label for="lec_duracion">Duración estimada</label>
              <input type="text" id="lec_duracion" name="lec_duracion" class="form-control" value="15 min" required>
            </div>
            <div class="form-group admin-form-span2">
              <label for="lec_contenido">Contenido / notas de la lección</label>
              <textarea id="lec_contenido" name="lec_contenido" class="form-control form-textarea" required></textarea>
            </div>
            <div class="form-group">
              <label for="video_archivo">Video MP4/WebM protegido <span class="text-muted">(opcional)</span></label>
              <input type="file" id="video_archivo" name="video_archivo" accept=".mp4,.webm" class="form-control">
            </div>
            <div class="form-group">
              <label for="pdf_archivo">Guía PDF protegida <span class="text-muted">(opcional)</span></label>
              <input type="file" id="pdf_archivo" name="pdf_archivo" accept=".pdf" class="form-control">
            </div>
            <div class="form-group admin-form-span2">
              <label for="pdf_titulo_nuevo">Título de la guía PDF <span class="text-muted">(opcional)</span></label>
              <input type="text" id="pdf_titulo_nuevo" name="pdf_titulo_nuevo" class="form-control" placeholder="Ej. Checklist práctico de la clase">
            </div>
            <div>
              <button type="submit" class="btn btn-cyan btn-sm">Agregar lección</button>
            </div>
          </form>
        </div>
<?php endif; ?>

        <div class="admin-card">
          <h2>Archivos protegidos por lección (videos MP4/WebM y PDFs)</h2>
          <p class="form-hint mb-md">Los archivos se guardan fuera de <code>public/</code> (<code>storage/media/uploads/</code>) y nunca tienen enlace directo.</p>
<?php foreach ($modulos as $mod): ?>
          <div class="aula-sidebar-mod">
            <h3>Módulo <?= (int) $mod['orden'] ?>: <?= e((string) $mod['titulo']) ?></h3>
<?php foreach ($mod['lecciones'] as $lec): ?>
            <form method="post" action="/admin/curso-editar.php?id=<?= (int) $curso['id'] ?>" enctype="multipart/form-data" class="media-upload-row">
              <?= csrf_field() ?>
              <input type="hidden" name="accion" value="subir_media">
              <input type="hidden" name="leccion_id" value="<?= (int) $lec['id'] ?>">
              <div>
                <strong><?= e((string) $lec['titulo']) ?></strong>
                <div class="form-hint">
                  Video: <?= e((string) ($lec['video_archivo'] ?: 'Sin video')) ?> · PDF: <?= e((string) ($lec['pdf_archivo'] ?: 'Sin PDF')) ?>
                </div>
              </div>
              <div class="inline-actions">
                <select name="tipo" class="form-control media-select-auto" aria-label="Tipo de archivo">
                  <option value="video">Video</option>
                  <option value="pdf">PDF</option>
                </select>
                <input type="text" name="pdf_titulo" class="form-control media-input-sm" placeholder="Título PDF">
                <input type="file" name="archivo" accept=".mp4,.webm,.pdf" required>
                <button type="submit" class="btn btn-outline btn-sm">Subir</button>
              </div>
            </form>
<?php endforeach; ?>
          </div>
<?php endforeach; ?>
        </div>
<?php endif; ?>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
