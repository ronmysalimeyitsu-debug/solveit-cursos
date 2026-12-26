<?php
declare(strict_types=1);

/*
 * Consultas de catálogo, temario, inscripciones y progreso con sentencias preparadas.
 */

function get_active_courses(): array
{
    $stmt = db()->prepare(
        'SELECT c.*,
                (SELECT COUNT(*) FROM curso_modulos m WHERE m.curso_id = c.id) AS total_modulos,
                (SELECT COUNT(*) FROM curso_lecciones l
                   JOIN curso_modulos m2 ON m2.id = l.modulo_id
                  WHERE m2.curso_id = c.id) AS total_lecciones
           FROM cursos c
          WHERE c.activo = 1
          ORDER BY c.id ASC'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function get_all_courses_admin(): array
{
    $stmt = db()->prepare(
        'SELECT c.*,
                (SELECT COUNT(*) FROM curso_modulos m WHERE m.curso_id = c.id) AS total_modulos,
                (SELECT COUNT(*) FROM curso_lecciones l
                   JOIN curso_modulos m2 ON m2.id = l.modulo_id
                  WHERE m2.curso_id = c.id) AS total_lecciones,
                (SELECT COUNT(*) FROM inscripciones i WHERE i.curso_id = c.id AND i.estado = \'ACTIVA\') AS total_inscritos
           FROM cursos c
          ORDER BY c.id DESC'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function get_course_by_slug(string $slug, bool $onlyActive = true): ?array
{
    $sql = $onlyActive
        ? 'SELECT * FROM cursos WHERE slug = ? AND activo = 1 LIMIT 1'
        : 'SELECT * FROM cursos WHERE slug = ? LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute([trim($slug)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_course_by_id(int $id, bool $onlyActive = true): ?array
{
    $sql = $onlyActive
        ? 'SELECT * FROM cursos WHERE id = ? AND activo = 1 LIMIT 1'
        : 'SELECT * FROM cursos WHERE id = ? LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Devuelve el temario completo estructurado: módulos con sus lecciones ordenadas. */
function get_course_syllabus(int $cursoId): array
{
    $modStmt = db()->prepare(
        'SELECT id, curso_id, orden, titulo, resumen
           FROM curso_modulos
          WHERE curso_id = ?
          ORDER BY orden ASC'
    );
    $modStmt->execute([$cursoId]);
    $modulos = $modStmt->fetchAll();
    if ($modulos === []) {
        return [];
    }

    $lecStmt = db()->prepare(
        'SELECT l.id, l.modulo_id, l.orden, l.titulo, l.duracion,
                l.video_archivo, l.pdf_titulo, l.pdf_archivo, l.contenido
           FROM curso_lecciones l
           JOIN curso_modulos m ON m.id = l.modulo_id
          WHERE m.curso_id = ?
          ORDER BY m.orden ASC, l.orden ASC'
    );
    $lecStmt->execute([$cursoId]);
    $leccionesPorModulo = [];
    foreach ($lecStmt->fetchAll() as $lec) {
        $leccionesPorModulo[(int) $lec['modulo_id']][] = $lec;
    }

    foreach ($modulos as &$mod) {
        $mod['lecciones'] = $leccionesPorModulo[(int) $mod['id']] ?? [];
    }
    unset($mod);

    return $modulos;
}

/** Obtiene una lección junto con el curso al que pertenece (para validación de acceso). */
function get_lesson_with_course(int $leccionId): ?array
{
    $stmt = db()->prepare(
        'SELECT l.*, m.curso_id, c.slug AS curso_slug, c.titulo AS curso_titulo
           FROM curso_lecciones l
           JOIN curso_modulos m ON m.id = l.modulo_id
           JOIN cursos c ON c.id = m.curso_id
          WHERE l.id = ?
          LIMIT 1'
    );
    $stmt->execute([$leccionId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Obtiene la inscripción de un usuario a un curso (ACTIVA o SUSPENDIDA) o null. */
function get_user_enrollment(int $usuarioId, int $cursoId): ?array
{
    $stmt = db()->prepare(
        'SELECT id, usuario_id, curso_id, orden_id, origen, estado, motivo, admin_id, activada_at, suspendida_at
           FROM inscripciones
          WHERE usuario_id = ? AND curso_id = ?
          LIMIT 1'
    );
    $stmt->execute([$usuarioId, $cursoId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Mapa de curso_id => true para inscripciones ACTIVAS del usuario. */
function get_user_active_course_ids(int $usuarioId): array
{
    $stmt = db()->prepare(
        'SELECT curso_id
           FROM inscripciones
          WHERE usuario_id = ? AND estado = ?'
    );
    $stmt->execute([$usuarioId, 'ACTIVA']);
    $ids = [];
    foreach ($stmt->fetchAll() as $row) {
        $ids[(int) $row['curso_id']] = true;
    }
    return $ids;
}

/** Lista las inscripciones del usuario (activas y suspendidas) junto con datos y progreso. */
function get_user_enrollments_with_courses(int $usuarioId): array
{
    $stmt = db()->prepare(
        'SELECT i.id AS inscripcion_id,
                i.estado AS inscripcion_estado,
                i.origen,
                i.motivo,
                i.activada_at,
                i.suspendida_at,
                c.id AS curso_id,
                c.slug,
                c.titulo,
                c.subtitulo,
                c.categoria,
                c.nivel,
                c.duracion,
                c.precio_centavos,
                c.moneda,
                (SELECT COUNT(*)
                   FROM curso_lecciones l
                   JOIN curso_modulos m ON m.id = l.modulo_id
                  WHERE m.curso_id = c.id) AS total_lecciones,
                (SELECT COUNT(*)
                   FROM leccion_progreso p
                   JOIN curso_lecciones l2 ON l2.id = p.leccion_id
                   JOIN curso_modulos m2 ON m2.id = l2.modulo_id
                  WHERE p.usuario_id = i.usuario_id
                    AND m2.curso_id = c.id) AS lecciones_completadas
           FROM inscripciones i
           JOIN cursos c ON c.id = i.curso_id
          WHERE i.usuario_id = ?
          ORDER BY (i.estado = \'ACTIVA\') DESC, i.activada_at DESC'
    );
    $stmt->execute([$usuarioId]);
    return $stmt->fetchAll();
}

/** Mapa de leccion_id => true de lecciones completadas en un curso. */
function get_user_completed_lesson_ids(int $usuarioId, int $cursoId): array
{
    $stmt = db()->prepare(
        'SELECT p.leccion_id
           FROM leccion_progreso p
           JOIN curso_lecciones l ON l.id = p.leccion_id
           JOIN curso_modulos m ON m.id = l.modulo_id
          WHERE p.usuario_id = ? AND m.curso_id = ?'
    );
    $stmt->execute([$usuarioId, $cursoId]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(int) $row['leccion_id']] = true;
    }
    return $map;
}

/** Marca o desmarca una lección como completada verificando que pertenezca al curso. */
function toggle_lesson_completion(int $usuarioId, int $cursoId, int $leccionId, bool $completada): bool
{
    $check = db()->prepare(
        'SELECT l.id
           FROM curso_lecciones l
           JOIN curso_modulos m ON m.id = l.modulo_id
          WHERE l.id = ? AND m.curso_id = ?
          LIMIT 1'
    );
    $check->execute([$leccionId, $cursoId]);
    if (!$check->fetch()) {
        return false;
    }

    if ($completada) {
        db()->prepare('INSERT IGNORE INTO leccion_progreso (usuario_id, leccion_id) VALUES (?, ?)')
            ->execute([$usuarioId, $leccionId]);
    } else {
        db()->prepare('DELETE FROM leccion_progreso WHERE usuario_id = ? AND leccion_id = ?')
            ->execute([$usuarioId, $leccionId]);
    }
    return true;
}
