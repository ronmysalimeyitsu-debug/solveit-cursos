<?php
declare(strict_types=1);

/*
 * Integración con Stripe Checkout Sessions (cURL nativo, sin SDK pesado).
 * Reglas:
 *  - Fuera de producción bootstrap.php rechaza claves reales (sk_live_/rk_live_/pk_live_).
 *  - Solo el webhook firmado checkout.session.completed (con payment_status === 'paid')
 *    libera el curso. La página /gracias.php nunca confirma pagos.
 *  - También registra charge.dispute.created como estado 'en_disputa'.
 */

function stripe_is_configured(): bool
{
    if (stripe_sim_enabled()) {
        return true;
    }
    return env('STRIPE_SECRET_KEY') !== null;
}

function stripe_webhook_configured(): bool
{
    if (stripe_sim_enabled()) {
        return true;
    }
    return env('STRIPE_WEBHOOK_SECRET') !== null;
}

/** Ejecuta una petición HTTP hacia la API REST de Stripe (o en proceso en modo simulator). */
function stripe_request(string $method, string $path, ?array $formParams = null, array $extraHeaders = []): array
{
    if (stripe_sim_enabled()) {
        $upper = strtoupper($method);
        if ($upper === 'POST' && $path === '/v1/checkout/sessions') {
            return stripe_sim_create_session($formParams ?? []);
        }
        if ($upper === 'GET' && preg_match('#^/v1/checkout/sessions/([^/]+)$#', $path, $m) === 1) {
            $session = stripe_sim_get_session(rawurldecode($m[1]));
            return $session !== null
                ? ['status' => 200, 'data' => $session]
                : ['status' => 404, 'data' => ['error' => ['message' => 'Session not found']]];
        }
        if ($upper === 'GET' && preg_match('#^/v1/charges/([^/]+)$#', $path, $m) === 1) {
            $charge = stripe_sim_get_charge(rawurldecode($m[1]));
            return $charge !== null
                ? ['status' => 200, 'data' => $charge]
                : ['status' => 404, 'data' => ['error' => ['message' => 'Charge not found']]];
        }
        return ['status' => 404, 'data' => ['error' => ['message' => 'Endpoint simulado desconocido']]];
    }

    $secret = (string) env('STRIPE_SECRET_KEY', '');
    if ($secret === '') {
        throw new RuntimeException('STRIPE_SECRET_KEY no configurada en .env.');
    }

    $headers = array_merge([
        'Authorization: Bearer ' . $secret,
        'Accept: application/json',
    ], $extraHeaders);

    $ch = curl_init('https://api.stripe.com' . $path);
    $opts = [
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
    ];
    if ($formParams !== null) {
        $opts[CURLOPT_POSTFIELDS] = http_build_query($formParams);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $curlErr !== '') {
        error_log('Stripe API cURL error: ' . $curlErr);
        throw new RuntimeException('Error de red al comunicarse con Stripe.');
    }

    $data = json_decode($raw, true);
    return [
        'status' => $httpCode,
        'data'   => is_array($data) ? $data : [],
    ];
}

/** Crea una Checkout Session de pago único usando el precio oficial de BD. */
function stripe_create_checkout_session(array $curso, array $user, string $referencia): array
{
    $montoCentavos = (int) $curso['precio_centavos'];
    $moneda = strtolower((string) $curso['moneda']);
    $successUrl = app_url('/gracias.php?orden=' . rawurlencode($referencia));
    $cancelUrl = app_url('/curso.php?slug=' . rawurlencode((string) $curso['slug']) . '&cancelado=stripe');
    $expiresAt = time() + 1800; // 30 minutos (mínimo permitido por Stripe)

    $params = [
        'mode'                => 'payment',
        'client_reference_id' => $referencia,
        'customer_email'      => (string) $user['email'],
        'success_url'         => $successUrl,
        'cancel_url'          => $cancelUrl,
        'expires_at'          => $expiresAt,
        'line_items'          => [
            [
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => $moneda,
                    'unit_amount'  => $montoCentavos,
                    'product_data' => [
                        'name'        => mb_substr((string) $curso['titulo'], 0, 120, 'UTF-8'),
                        'description' => mb_substr((string) $curso['subtitulo'], 0, 200, 'UTF-8'),
                    ],
                ],
            ],
        ],
        'metadata' => [
            'referencia' => $referencia,
            'curso_id'   => (string) (int) $curso['id'],
            'usuario_id' => (string) (int) $user['id'],
        ],
        'payment_intent_data' => [
            'metadata' => [
                'referencia' => $referencia,
                'curso_id'   => (string) (int) $curso['id'],
                'usuario_id' => (string) (int) $user['id'],
            ],
        ],
    ];

    return stripe_request('POST', '/v1/checkout/sessions', $params, [
        'Idempotency-Key: stripe-sess-' . $referencia,
    ]);
}

/** Consulta el estado actual de una Checkout Session en Stripe. */
function stripe_get_checkout_session(string $sessionId): array
{
    return stripe_request('GET', '/v1/checkout/sessions/' . rawurlencode($sessionId));
}

/** Consulta un Charge en Stripe para obtener su payment_intent (utilidad para disputas). */
function stripe_get_charge(string $chargeId): array
{
    return stripe_request('GET', '/v1/charges/' . rawurlencode($chargeId));
}

/**
 * Verifica la cabecera Stripe-Signature (HMAC-SHA256 sobre "{t}.{rawBody}")
 * con tolerancia anti-replay de 300 segundos y comparación en tiempo constante.
 */
function stripe_verify_webhook_signature(string $sigHeader, string $rawBody, int $toleranceSeconds = 300): bool
{
    $secret = stripe_sim_enabled()
        ? stripe_sim_webhook_secret()
        : (string) env('STRIPE_WEBHOOK_SECRET', '');
    if ($secret === '') {
        error_log('STRIPE_WEBHOOK_SECRET no configurado: rechazando webhook por seguridad.');
        throw new RuntimeException('STRIPE_WEBHOOK_SECRET no está configurado.');
    }

    $timestamp = null;
    $signatures = [];
    foreach (explode(',', $sigHeader) as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) !== 2) {
            continue;
        }
        if ($kv[0] === 't' && ctype_digit($kv[1])) {
            $timestamp = (int) $kv[1];
        } elseif ($kv[0] === 'v1' && $kv[1] !== '') {
            $signatures[] = $kv[1];
        }
    }

    if ($timestamp === null || $signatures === []) {
        return false;
    }

    if (abs(time() - $timestamp) > $toleranceSeconds) {
        return false;
    }

    $signedPayload = $timestamp . '.' . $rawBody;
    $expected = hash_hmac('sha256', $signedPayload, $secret);

    foreach ($signatures as $sig) {
        if (hash_equals($expected, $sig)) {
            return true;
        }
    }
    return false;
}

/**
 * Procesa de forma unificada e idempotente un webhook de Stripe.
 * Reutilizado tanto por public/api/stripe/webhook.php como por el simulador local.
 */
function process_stripe_webhook_payload(string $sigHeader, string $rawBody): array
{
    if (!stripe_verify_webhook_signature($sigHeader, $rawBody)) {
        return ['http' => 401, 'body' => ['ok' => false, 'error' => 'Firma de Stripe inválida.']];
    }

    $event = json_decode($rawBody, true);
    if (!is_array($event) || !isset($event['id'], $event['type']) || !is_string($event['id']) || !is_string($event['type'])) {
        return ['http' => 400, 'body' => ['ok' => false, 'error' => 'Evento de Stripe malformado.']];
    }

    $eventId = substr($event['id'], 0, 128);
    $eventType = substr($event['type'], 0, 100);
    $object = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
    $resourceId = isset($object['id']) && is_string($object['id']) ? substr($object['id'], 0, 128) : null;

    if (webhook_event_exists('stripe', $eventId)) {
        return ['http' => 200, 'body' => ['ok' => true, 'status' => 'duplicate']];
    }

    $resultadoTexto = 'ignorado';

    if ($eventType === 'checkout.session.completed') {
        $sessionId = (string) ($object['id'] ?? '');
        $paymentStatus = strtolower((string) ($object['payment_status'] ?? ''));
        $paymentIntent = isset($object['payment_intent']) && is_string($object['payment_intent']) ? $object['payment_intent'] : null;
        $amountTotal = isset($object['amount_total']) && is_int($object['amount_total']) ? $object['amount_total'] : null;
        $currency = strtoupper((string) ($object['currency'] ?? ''));

        // Regla obligatoria: solo liberar el curso si payment_status === 'paid'.
        if ($paymentStatus !== 'paid') {
            $resultadoTexto = 'pendiente_no_pagado:' . $paymentStatus;
        } elseif ($sessionId === '' || $amountTotal === null || $currency === '') {
            return ['http' => 422, 'body' => ['ok' => false, 'error' => 'Datos incompletos en checkout.session.completed.']];
        } else {
            $res = confirm_paid_order('stripe', $sessionId, $paymentIntent, $amountTotal, $currency, null, 'paid');
            $resultadoTexto = $res['ok']
                ? ($res['already_processed'] ? 'pagada_previa' : 'pagada_por_webhook')
                : ('rechazado:' . (int) ($res['code'] ?? 422));
        }
    } elseif ($eventType === 'checkout.session.expired') {
        $sessionId = (string) ($object['id'] ?? '');
        $orden = $sessionId !== '' ? get_order_by_external_id('stripe', $sessionId) : null;
        if ($orden !== null) {
            mark_order_status((int) $orden['id'], 'vencida', 'expired');
            $resultadoTexto = 'marcada_vencida';
        } else {
            $resultadoTexto = 'orden_no_encontrada';
        }
    } elseif ($eventType === 'charge.dispute.created') {
        $paymentIntent = isset($object['payment_intent']) && is_string($object['payment_intent']) ? $object['payment_intent'] : '';
        $chargeId = isset($object['charge']) && is_string($object['charge']) ? $object['charge'] : '';
        $referenciaMeta = isset($object['metadata']['referencia']) && is_string($object['metadata']['referencia'])
            ? $object['metadata']['referencia']
            : '';

        if ($chargeId !== '' && stripe_is_configured() && ($paymentIntent === '' || $referenciaMeta === '')) {
            $chargeResp = stripe_get_charge($chargeId);
            if ($chargeResp['status'] >= 200 && $chargeResp['status'] < 300) {
                if ($paymentIntent === '') {
                    $paymentIntent = (string) ($chargeResp['data']['payment_intent'] ?? '');
                }
                if ($referenciaMeta === '' && isset($chargeResp['data']['metadata']['referencia']) && is_string($chargeResp['data']['metadata']['referencia'])) {
                    $referenciaMeta = $chargeResp['data']['metadata']['referencia'];
                }
            }
        }

        $orden = $paymentIntent !== '' ? get_order_by_transaction_id('stripe', $paymentIntent) : null;
        if ($orden === null && $referenciaMeta !== '') {
            $orden = get_order_by_reference($referenciaMeta);
        }
        if ($orden !== null) {
            $statusRaw = 'dispute:' . (string) ($object['reason'] ?? 'created');
            mark_order_status((int) $orden['id'], 'en_disputa', $statusRaw);
            $resultadoTexto = 'marcada_en_disputa';
        } else {
            $resultadoTexto = 'disputa_sin_orden_local';
        }
    }

    record_webhook_event('stripe', $eventId, $eventType, $resourceId, $resultadoTexto);
    return ['http' => 200, 'body' => ['ok' => true, 'resultado' => $resultadoTexto]];
}
