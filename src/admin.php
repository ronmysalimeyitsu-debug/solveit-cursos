<?php
declare(strict_types=1);

/*
 * Funciones de consulta, filtros, auditoría y gestión manual para el Panel de Administración.
 * Nunca selecciona ni expone password_hash, tokens ni datos de tarjetas.
 */

function admin_log(int $adminId, string $accion, string $entidad, ?int $entidadId = null, ?string $motivo = null, ?string $detalle = null): void
{
    db()->prepare(
        'INSERT INTO admin_auditoria (admin_id, accion, entidad, entidad_id, motivo, detalle, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $adminId,
        substr($accion, 0, 80),
        substr($entidad, 0, 60),
        $entidadId,
        $motivo !== null ? mb_substr($motivo, 0, 255, 'UTF-8') : null,
        $detalle !== null ? mb_substr($detalle, 0, 500, 'UTF-8') : null,
        client_ip(),
    ]);
}

function admin_dashboard_metrics(): array
{
    $pdo = db();
    $stats = $pdo->query(
        'SELECT
           (SELECT COUNT(*) FROM usuarios WHERE rol = \'estudiante\') AS total_clientes,
           (SELECT COUNT(*) FROM cursos WHERE activo = 1) AS cursos_activos,
           (SELECT COUNT(*) FROM ordenes WHERE estado = \'pagada\') AS ordenes_pagadas,
           (SELECT COUNT(*) FROM ordenes WHERE estado = \'pendiente\') AS ordenes_pendientes,
           (SELECT COUNT(*) FROM ordenes WHERE estado = \'en_disputa\') AS ordenes_disputa,
           (SELECT COALESCE(SUM(monto_centavos), 0) FROM ordenes WHERE estado = \'pagada\' AND moneda = \'USD\') AS ingresos_usd_centavos,
           (SELECT COALESCE(SUM(monto_centavos), 0) FROM ordenes WHERE estado = \'pagada\' AND moneda = \'USDT\') AS ingresos_usdt_centavos'
    )->fetch();

    return is_array($stats) ? $stats : [];
}

/** Construye filtro parametrizado para listado y exportación CSV de órdenes. */
function admin_query_orders(array $filters, ?int $limit = 100): array
{
    $where = [];
    $params = [];

    $desde = trim((string) ($filters['desde'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) === 1) {
        $where[] = 'o.created_at >= ?';
        $params[] = $desde . ' 00:00:00';
    }

    $hasta = trim((string) ($filters['hasta'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) === 1) {
        $where[] = 'o.created_at <= ?';
        $params[] = $hasta . ' 23:59:59';
    }

    $estado = trim((string) ($filters['estado'] ?? ''));
    if (in_array($estado, ['pendiente', 'pagada', 'vencida', 'fallida', 'en_disputa'], true)) {
        $where[] = 'o.estado = ?';
        $params[] = $estado;
    }

    $proveedor = trim((string) ($filters['metodo'] ?? ''));
    if (in_array($proveedor, ['paypal', 'stripe', 'binance'], true)) {
        $where[] = 'o.proveedor = ?';
        $params[] = $proveedor;
    }

    $cursoId = strict_positive_int($filters['curso_id'] ?? null);
    if ($cursoId !== null) {
        $where[] = 'o.curso_id = ?';
        $params[] = $cursoId;
    }

    $sql = 'SELECT o.id, o.referencia, o.proveedor, o.id_externo, o.transaccion_externa_id,
                   o.monto_centavos, o.moneda, o.estado, o.proveedor_estado_raw,
                   o.created_at, o.pagada_at, o.disputa_at, o.expires_at,
                   u.id AS usuario_id, u.nombre AS cliente_nombre, u.email AS cliente_email, u.telefono AS cliente_telefono,
                   c.id AS curso_id, c.titulo AS curso_titulo, c.slug AS curso_slug
              FROM ordenes o
              JOIN usuarios u ON u.id = o.usuario_id
              JOIN cursos c ON c.id = o.curso_id';

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY o.created_at DESC, o.id DESC';
    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(1, min(500, $limit));
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Lista clientes (nunca password_hash ni tokens) con conteos de cursos y compras. */
function admin_list_clients(string $search = ''): array
{
    $sql = 'SELECT u.id, u.nombre, u.email, u.telefono, u.email_verificado_at, u.created_at,
                   (SELECT COUNT(*) FROM inscripciones i WHERE i.usuario_id = u.id AND i.estado = \'ACTIVA\') AS cursos_activos,
                   (SELECT COUNT(*) FROM ordenes o WHERE o.usuario_id = u.id AND o.estado = \'pagada\') AS compras_pagadas,
                   (SELECT COUNT(*) FROM ordenes o2 WHERE o2.usuario_id = u.id) AS total_ordenes
              FROM usuarios u
             WHERE u.rol = \'estudiante\'';
    $params = [];
    $q = trim($search);
    if ($q !== '') {
        $like = '%' . $q . '%';
        $sql .= ' AND (u.nombre LIKE ? OR u.email LIKE ? OR u.telefono LIKE ?)';
        $params = [$like, $like, $like];
    }
    $sql .= ' ORDER BY u.created_at DESC, u.id DESC LIMIT 200';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function admin_get_client(int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT id, nombre, email, telefono, rol, email_verificado_at, created_at
           FROM usuarios
          WHERE id = ?
          LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function admin_get_client_orders(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT o.id, o.referencia, o.proveedor, o.id_externo, o.monto_centavos, o.moneda,
                o.estado, o.created_at, o.pagada_at, c.titulo AS curso_titulo
           FROM ordenes o
           JOIN cursos c ON c.id = o.curso_id
          WHERE o.usuario_id = ?
          ORDER BY o.created_at DESC, o.id DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function admin_get_client_enrollments(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT i.id, i.curso_id, i.orden_id, i.origen, i.estado, i.motivo, i.activada_at, i.suspendida_at,
                c.titulo AS curso_titulo, c.slug AS curso_slug,
                a.nombre AS admin_nombre, a.email AS admin_email
           FROM inscripciones i
           JOIN cursos c ON c.id = i.curso_id
           LEFT JOIN usuarios a ON a.id = i.admin_id
          WHERE i.usuario_id = ?
          ORDER BY i.updated_at DESC, i.id DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/** Otorga o suspende acceso manualmente exigiendo motivo y registrando quién lo hizo. */
function admin_set_manual_enrollment(int $adminId, int $usuarioId, int $cursoId, string $nuevoEstado, string $motivo): array
{
    $estado = strtoupper(trim($nuevoEstado));
    if (!in_array($estado, ['ACTIVA', 'SUSPENDIDA'], true)) {
        return ['ok' => false, 'error' => 'Estado de acceso inválido.'];
    }
    $motivoClean = trim($motivo);
    if (mb_strlen($motivoClean, 'UTF-8') < 4) {
        return ['ok' => false, 'error' => 'Debes indicar un motivo claro (mínimo 4 caracteres).'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($estado === 'ACTIVA') {
            $pdo->prepare(
                'INSERT INTO inscripciones (usuario_id, curso_id, orden_id, origen, estado, motivo, admin_id, activada_at, suspendida_at)
                 VALUES (?, ?, NULL, \'manual\', \'ACTIVA\', ?, ?, NOW(), NULL)
                 ON DUPLICATE KEY UPDATE
                   origen = \'manual\',
                   estado = \'ACTIVA\',
                   motivo = VALUES(motivo),
                   admin_id = VALUES(admin_id),
                   activada_at = NOW(),
                   suspendida_at = NULL'
            )->execute([$usuarioId, $cursoId, mb_substr($motivoClean, 0, 255, 'UTF-8'), $adminId]);
        } else {
            $pdo->prepare(
                'INSERT INTO inscripciones (usuario_id, curso_id, orden_id, origen, estado, motivo, admin_id, activada_at, suspendida_at)
                 VALUES (?, ?, NULL, \'manual\', \'SUSPENDIDA\', ?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                   estado = \'SUSPENDIDA\',
                   motivo = VALUES(motivo),
                   admin_id = VALUES(admin_id),
                   suspendida_at = NOW()'
            )->execute([$usuarioId, $cursoId, mb_substr($motivoClean, 0, 255, 'UTF-8'), $adminId]);
        }

        $accion = $estado === 'ACTIVA' ? 'acceso_manual_otorgado' : 'acceso_manual_suspendido';
        admin_log($adminId, $accion, 'inscripcion', $cursoId, $motivoClean, 'usuario_id=' . $usuarioId);
        $pdo->commit();
        return ['ok' => true];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function admin_recent_audit(int $limit = 40, ?string $entidad = null, ?int $entidadId = null): array
{
    $sql = 'SELECT a.id, a.accion, a.entidad, a.entidad_id, a.motivo, a.detalle, a.ip_address, a.created_at,
                   u.nombre AS admin_nombre, u.email AS admin_email
              FROM admin_auditoria a
              JOIN usuarios u ON u.id = a.admin_id';
    $where = [];
    $params = [];
    if ($entidad !== null) {
        $where[] = 'a.entidad = ?';
        $params[] = $entidad;
    }
    if ($entidadId !== null) {
        $where[] = 'a.entidad_id = ?';
        $params[] = $entidadId;
    }
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY a.created_at DESC, a.id DESC LIMIT ' . max(1, min(200, $limit));

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
