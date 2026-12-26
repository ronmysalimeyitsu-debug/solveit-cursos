<?php
declare(strict_types=1);

/*
 * Repositorio y máquina de estados de la tabla única `ordenes`
 * (PayPal, Stripe y Binance Pay USDT — sin reembolsos).
 *
 * Estados permitidos:
 *   pendiente | pagada | vencida | fallida | en_disputa
 */

/** Genera una referencia interna única de 24 chars alfanuméricos (válida para Binance/Stripe/PayPal). */
function generate_order_reference(): string
{
    return 'SVT' . date('Ymd') . strtoupper(bin2hex(random_bytes(6))); // 23 chars [A-Z0-9]
}

/** Inserta una nueva orden pendiente con el precio y moneda definidos por el servidor. */
function create_order_record(
    string $referencia,
    int $usuarioId,
    int $cursoId,
    string $proveedor,
    string $idExterno,
    int $montoCentavos,
    string $moneda,
    ?string $checkoutUrl = null,
    ?string $rawStatus = 'pendiente',
    ?string $expiresAt = null
): int {
    $stmt = db()->prepare(
        'INSERT INTO ordenes
           (referencia, usuario_id, curso_id, proveedor, id_externo, monto_centavos, moneda, estado, checkout_url, proveedor_estado_raw, expires_at)
         VALUES
           (?, ?, ?, ?, ?, ?, ?, \'pendiente\', ?, ?, ?)'
    );
    $stmt->execute([
        $referencia,
        $usuarioId,
        $cursoId,
        $proveedor,
        $idExterno,
        $montoCentavos,
        strtoupper($moneda),
        $checkoutUrl,
        $rawStatus !== null ? substr($rawStatus, 0, 64) : null,
        $expiresAt,
    ]);
    return (int) db()->lastInsertId();
}

function get_order_by_id(int $orderId): ?array
{
    $stmt = db()->prepare(
        'SELECT o.*, c.slug AS curso_slug, c.titulo AS curso_titulo,
                u.nombre AS usuario_nombre, u.email AS usuario_email, u.telefono AS usuario_telefono
           FROM ordenes o
           JOIN cursos c ON c.id = o.curso_id
           JOIN usuarios u ON u.id = o.usuario_id
          WHERE o.id = ?
          LIMIT 1'
    );
    $stmt->execute([$orderId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_order_by_reference(string $referencia): ?array
{
    $stmt = db()->prepare(
        'SELECT o.*, c.slug AS curso_slug, c.titulo AS curso_titulo,
                u.nombre AS usuario_nombre, u.email AS usuario_email
           FROM ordenes o
           JOIN cursos c ON c.id = o.curso_id
           JOIN usuarios u ON u.id = o.usuario_id
          WHERE o.referencia = ?
          LIMIT 1'
    );
    $stmt->execute([trim($referencia)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_order_by_external_id(string $proveedor, string $idExterno): ?array
{
    $stmt = db()->prepare(
        'SELECT o.*, c.slug AS curso_slug, c.titulo AS curso_titulo,
                u.nombre AS usuario_nombre, u.email AS usuario_email
           FROM ordenes o
           JOIN cursos c ON c.id = o.curso_id
           JOIN usuarios u ON u.id = o.usuario_id
          WHERE o.proveedor = ? AND o.id_externo = ?
          LIMIT 1'
    );
    $stmt->execute([$proveedor, trim($idExterno)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_order_by_transaction_id(string $proveedor, string $txId): ?array
{
    $stmt = db()->prepare(
        'SELECT o.*, c.slug AS curso_slug, c.titulo AS curso_titulo,
                u.nombre AS usuario_nombre, u.email AS usuario_email
           FROM ordenes o
           JOIN cursos c ON c.id = o.curso_id
           JOIN usuarios u ON u.id = o.usuario_id
          WHERE o.proveedor = ? AND o.transaccion_externa_id = ?
          LIMIT 1'
    );
    $stmt->execute([$proveedor, trim($txId)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function webhook_event_exists(string $proveedor, string $eventoId): bool
{
    $stmt = db()->prepare(
        'SELECT id FROM webhook_eventos WHERE proveedor = ? AND evento_id = ? LIMIT 1'
    );
    $stmt->execute([$proveedor, substr($eventoId, 0, 128)]);
    return (bool) $stmt->fetch();
}

function record_webhook_event(string $proveedor, string $eventoId, string $tipoEvento, ?string $recursoId, string $resultado): void
{
    db()->prepare(
        'INSERT IGNORE INTO webhook_eventos (proveedor, evento_id, tipo_evento, recurso_id, resultado)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([
        $proveedor,
        substr($eventoId, 0, 128),
        substr($tipoEvento, 0, 100),
        $recursoId !== null ? substr($recursoId, 0, 128) : null,
        mb_substr($resultado, 0, 140, 'UTF-8'),
    ]);
}

/**
 * Envía el correo de confirmación de compra una única vez por orden pagada.
 * Protege contra envíos duplicados si coinciden respuesta directa y webhook.
 */
function maybe_send_purchase_email(int $ordenId): void
{
    $pdo = db();
    $orden = get_order_by_id($ordenId);
    if (!$orden || $orden['estado'] !== 'pagada' || $orden['correo_compra_enviado_at'] !== null) {
        return;
    }

    $lock = $pdo->prepare('UPDATE ordenes SET correo_compra_enviado_at = NOW() WHERE id = ? AND correo_compra_enviado_at IS NULL');
    $lock->execute([$ordenId]);
    if ($lock->rowCount() === 0) {
        return;
    }

    $aulaUrl = app_url('/aula.php?curso=' . rawurlencode((string) $orden['curso_slug']));
    $montoLabel = format_price((int) $orden['monto_centavos'], (string) $orden['moneda']);
    $enviado = send_purchase_confirmation_email(
        (string) $orden['usuario_email'],
        (string) $orden['usuario_nombre'],
        (string) $orden['curso_titulo'],
        $montoLabel,
        provider_label((string) $orden['proveedor']),
        (string) $orden['referencia'],
        $aulaUrl
    );
    if (!$enviado) {
        // Permite reintentar en un evento posterior si el SMTP falló temporalmente.
        $pdo->prepare('UPDATE ordenes SET correo_compra_enviado_at = NULL WHERE id = ?')->execute([$ordenId]);
    }
}

/**
 * Confirma de forma atómica e idempotente una orden como 'pagada' y activa la inscripción.
 * Compara monto en centavos y moneda exactamente contra lo guardado al crear la orden.
 */
function confirm_paid_order(
    string $proveedor,
    string $idExterno,
    ?string $transaccionExternaId,
    int $montoCentavos,
    string $moneda,
    ?int $expectedUsuarioId = null,
    string $rawStatus = 'PAID'
): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT o.*, c.slug AS curso_slug, c.titulo AS curso_titulo
               FROM ordenes o
               JOIN cursos c ON c.id = o.curso_id
              WHERE o.proveedor = ? AND o.id_externo = ?
              LIMIT 1
              FOR UPDATE'
        );
        $stmt->execute([$proveedor, $idExterno]);
        $orden = $stmt->fetch();
        if (!$orden) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 404, 'error' => 'Orden no encontrada en el sistema.'];
        }

        if ($expectedUsuarioId !== null && (int) $orden['usuario_id'] !== $expectedUsuarioId) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 403, 'error' => 'La orden no pertenece a tu cuenta.'];
        }

        if (strtoupper((string) $orden['moneda']) !== strtoupper($moneda) || (int) $orden['monto_centavos'] !== $montoCentavos) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 422, 'error' => 'El monto o la moneda recibidos no coinciden con la orden oficial.'];
        }

        $alreadyPaid = in_array((string) $orden['estado'], ['pagada', 'en_disputa'], true);
        $txValue = ($transaccionExternaId !== null && $transaccionExternaId !== '') ? $transaccionExternaId : null;

        // Si ya estaba en disputa, conservamos 'en_disputa' pero completamos tx_id si faltaba.
        $nuevoEstado = ((string) $orden['estado'] === 'en_disputa') ? 'en_disputa' : 'pagada';

        $pdo->prepare(
            'UPDATE ordenes
                SET transaccion_externa_id = COALESCE(transaccion_externa_id, ?),
                    estado = ?,
                    proveedor_estado_raw = ?,
                    pagada_at = COALESCE(pagada_at, NOW())
              WHERE id = ?'
        )->execute([$txValue, $nuevoEstado, substr($rawStatus, 0, 64), (int) $orden['id']]);

        // Inscripción idempotente:
        // - Compra nueva (!$alreadyPaid): activa o reactiva acceso y limpia suspensión previa.
        // - Aviso repetido ($alreadyPaid): no duplica ni pisa una suspensión manual posterior.
        if (!$alreadyPaid) {
            $pdo->prepare(
                'INSERT INTO inscripciones (usuario_id, curso_id, orden_id, origen, estado, motivo, admin_id, activada_at, suspendida_at)
                 VALUES (?, ?, ?, \'compra\', \'ACTIVA\', NULL, NULL, NOW(), NULL)
                 ON DUPLICATE KEY UPDATE
                   orden_id = VALUES(orden_id),
                   origen = \'compra\',
                   estado = \'ACTIVA\',
                   motivo = NULL,
                   admin_id = NULL,
                   activada_at = NOW(),
                   suspendida_at = NULL'
            )->execute([(int) $orden['usuario_id'], (int) $orden['curso_id'], (int) $orden['id']]);
        }

        $pdo->commit();

        if (!$alreadyPaid) {
            maybe_send_purchase_email((int) $orden['id']);
        }

        return [
            'ok'                => true,
            'already_processed' => $alreadyPaid,
            'orden_id'          => (int) $orden['id'],
            'redirect_url'      => '/aula.php?curso=' . rawurlencode((string) $orden['curso_slug']),
        ];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function mark_order_status(int $ordenId, string $nuevoEstado, string $rawStatus): void
{
    $permitidos = ['pendiente', 'vencida', 'fallida', 'en_disputa'];
    if (!in_array($nuevoEstado, $permitidos, true)) {
        return;
    }

    if ($nuevoEstado === 'en_disputa') {
        db()->prepare(
            'UPDATE ordenes
                SET estado = \'en_disputa\',
                    proveedor_estado_raw = ?,
                    disputa_at = COALESCE(disputa_at, NOW())
              WHERE id = ?'
        )->execute([substr($rawStatus, 0, 64), $ordenId]);
        return;
    }

    // No degradar nunca una orden que ya está pagada o en disputa.
    db()->prepare(
        'UPDATE ordenes
            SET estado = ?,
                proveedor_estado_raw = ?
          WHERE id = ? AND estado IN (\'pendiente\', \'fallida\', \'vencida\')'
    )->execute([$nuevoEstado, substr($rawStatus, 0, 64), $ordenId]);
}

/**
 * Reconcilia una orden consultando directamente al proveedor ante cortes de conexión
 * o revisión desde /gracias.php o el panel de administración.
 *
 * IMPORTANTE: Para Stripe, la consulta NO libera el curso — únicamente el webhook firmado
 * checkout.session.completed libera el acceso. La consulta sirve para evitar decir que
 * "no hubo cargo" cuando el cobro ya entró y el webhook está en tránsito.
 */
function reconcile_order_with_provider(array $orden): array
{
    $proveedor = (string) $orden['proveedor'];
    $estadoActual = (string) $orden['estado'];
    $ordenId = (int) $orden['id'];
    $idExterno = (string) $orden['id_externo'];

    if ($estadoActual === 'pagada' || $estadoActual === 'en_disputa') {
        return [
            'estado'          => $estadoActual,
            'confirmado_pago' => $estadoActual === 'pagada',
            'cargo_detectado' => true,
            'mensaje'         => $estadoActual === 'pagada'
                ? 'Pago confirmado. Tu acceso está activo.'
                : 'La orden está en revisión por disputa con el proveedor de pago.',
        ];
    }

    $expiresTs = !empty($orden['expires_at']) ? strtotime((string) $orden['expires_at'] . ' UTC') : false;
    $ordenExpiradaLocal = ($expiresTs !== false && $expiresTs <= time());

    if ($proveedor === 'paypal' && paypal_is_configured()) {
        $resp = paypal_get_order($idExterno);
        if ($resp['status'] >= 200 && $resp['status'] < 300) {
            $orderStatus = strtoupper((string) ($resp['data']['status'] ?? ''));
            $summary = paypal_extract_capture_summary($resp['data']);

            // Si el usuario aprobó en el modal pero se cortó la red antes de capture-order.php, capturamos ahora.
            if ($summary === null && $orderStatus === 'APPROVED') {
                $capResp = paypal_capture_order($idExterno);
                if ($capResp['status'] >= 200 && $capResp['status'] < 300) {
                    $summary = paypal_extract_capture_summary($capResp['data']);
                    $orderStatus = strtoupper((string) ($capResp['data']['status'] ?? $orderStatus));
                }
            }

            if ($summary !== null && $summary['capture_status'] === 'COMPLETED' && $summary['amount_centavos'] !== null) {
                $res = confirm_paid_order(
                    'paypal',
                    $idExterno,
                    $summary['capture_id'],
                    $summary['amount_centavos'],
                    $summary['currency'],
                    null,
                    'COMPLETED'
                );
                if ($res['ok']) {
                    return [
                        'estado'          => 'pagada',
                        'confirmado_pago' => true,
                        'cargo_detectado' => true,
                        'mensaje'         => 'Pago verificado con PayPal. Acceso habilitado.',
                    ];
                }
            } elseif ($orderStatus === 'VOIDED' || ($orderStatus === 'CREATED' && $ordenExpiradaLocal)) {
                $raw = $orderStatus === 'VOIDED' ? 'VOIDED' : 'EXPIRED';
                mark_order_status($ordenId, 'vencida', $raw);
                return [
                    'estado'          => 'vencida',
                    'confirmado_pago' => false,
                    'cargo_detectado' => false,
                    'mensaje'         => 'La orden de PayPal venció o fue anulada sin cargo.',
                ];
            } elseif ($orderStatus === 'APPROVED') {
                return [
                    'estado'          => 'pendiente',
                    'confirmado_pago' => false,
                    'cargo_detectado' => true,
                    'mensaje'         => 'PayPal registra tu aprobación. Estamos finalizando la verificación antes de confirmar.',
                ];
            }
        }
    } elseif ($proveedor === 'stripe' && stripe_is_configured()) {
        $resp = stripe_get_checkout_session($idExterno);
        if ($resp['status'] >= 200 && $resp['status'] < 300) {
            $sessStatus = strtolower((string) ($resp['data']['status'] ?? ''));
            $payStatus = strtolower((string) ($resp['data']['payment_status'] ?? ''));
            if ($payStatus === 'paid') {
                // No liberar aquí: Stripe libera exclusivamente vía webhook firmado.
                return [
                    'estado'          => 'pendiente',
                    'confirmado_pago' => false,
                    'cargo_detectado' => true,
                    'mensaje'         => 'Stripe confirma el pago recibido. Estamos esperando la confirmación firmada (webhook) para activar tu curso.',
                ];
            }
            if ($sessStatus === 'expired' || ($ordenExpiradaLocal && $payStatus !== 'paid')) {
                mark_order_status($ordenId, 'vencida', 'expired');
                return [
                    'estado'          => 'vencida',
                    'confirmado_pago' => false,
                    'cargo_detectado' => false,
                    'mensaje'         => 'La sesión de Stripe expiró sin realizarse cargo.',
                ];
            }
        }
    } elseif ($proveedor === 'binance' && binance_is_configured()) {
        $resp = binance_query_order($idExterno, (string) $orden['referencia']);
        if ($resp['status'] >= 200 && $resp['status'] < 300 && ($resp['data']['status'] ?? '') === 'SUCCESS') {
            $data = is_array($resp['data']['data'] ?? null) ? $resp['data']['data'] : [];
            $bStatus = strtoupper((string) ($data['status'] ?? ''));
            $amountCentavos = decimal_to_centavos((string) ($data['orderAmount'] ?? ($data['totalFee'] ?? '')));
            $currency = strtoupper((string) ($data['currency'] ?? ''));
            $txId = (string) ($data['transactionId'] ?? '');

            if ($bStatus === 'PAID' && $amountCentavos !== null && $currency === 'USDT') {
                $res = confirm_paid_order('binance', $idExterno, $txId, $amountCentavos, $currency, null, 'PAID');
                if ($res['ok']) {
                    return [
                        'estado'          => 'pagada',
                        'confirmado_pago' => true,
                        'cargo_detectado' => true,
                        'mensaje'         => 'Pago en USDT confirmado con Binance Pay. Acceso habilitado.',
                    ];
                }
            } elseif ($bStatus === 'EXPIRED' || ($ordenExpiradaLocal && in_array($bStatus, ['INITIAL', 'PENDING'], true))) {
                mark_order_status($ordenId, 'vencida', 'EXPIRED');
                return [
                    'estado'          => 'vencida',
                    'confirmado_pago' => false,
                    'cargo_detectado' => false,
                    'mensaje'         => 'La orden de Binance Pay venció sin completarse el pago.',
                ];
            } elseif (in_array($bStatus, ['CANCELED', 'ERROR'], true)) {
                mark_order_status($ordenId, 'fallida', $bStatus);
                return [
                    'estado'          => 'fallida',
                    'confirmado_pago' => false,
                    'cargo_detectado' => false,
                    'mensaje'         => 'La orden de Binance Pay fue cancelada o falló sin cargo.',
                ];
            }
        }
    }

    return [
        'estado'          => $estadoActual,
        'confirmado_pago' => false,
        'cargo_detectado' => false,
        'mensaje'         => 'La orden sigue pendiente de confirmación del proveedor. No vuelvas a pagar hasta verificar el estado.',
    ];
}

/** Devuelve la orden pendiente más reciente de un usuario para un curso (si existe). */
function get_latest_user_order_for_course(int $usuarioId, int $cursoId): ?array
{
    $stmt = db()->prepare(
        'SELECT * FROM ordenes
          WHERE usuario_id = ? AND curso_id = ?
          ORDER BY id DESC
          LIMIT 1'
    );
    $stmt->execute([$usuarioId, $cursoId]);
    $row = $stmt->fetch();
    return $row ?: null;
}
