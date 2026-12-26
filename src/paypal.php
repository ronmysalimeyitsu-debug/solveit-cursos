<?php
declare(strict_types=1);

/*
 * Integración con PayPal REST API v2 (sin lógica de reembolsos).
 * Reglas:
 *  - Los montos siempre se leen de la BD (nunca del navegador).
 *  - Siempre llamar a session_write_close() antes de ejecutar cURL.
 *  - Jamás registrar secretos ni datos de tarjetas en logs.
 */

function paypal_api_base(): string
{
    $mode = (string) env('PAYPAL_MODE', 'sandbox');
    if ($mode === 'live' && env('APP_ENV') === 'production') {
        return 'https://api-m.paypal.com';
    }
    return 'https://api-m.sandbox.paypal.com';
}

function paypal_is_configured(): bool
{
    if (paypal_sim_enabled()) {
        return true;
    }
    return env('PAYPAL_CLIENT_ID') !== null && env('PAYPAL_CLIENT_SECRET') !== null;
}

/** Obtiene un access token OAuth2 mediante Client Credentials. */
function paypal_get_access_token(): string
{
    $clientId = (string) env('PAYPAL_CLIENT_ID', '');
    $clientSecret = (string) env('PAYPAL_CLIENT_SECRET', '');
    if ($clientId === '' || $clientSecret === '') {
        throw new RuntimeException('Credenciales de PayPal no configuradas en .env.');
    }

    $ch = curl_init(paypal_api_base() . '/v1/oauth2/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => 'grant_type=client_credentials',
        CURLOPT_USERPWD        => $clientId . ':' . $clientSecret,
        CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Accept-Language: en_US'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $curlErr !== '') {
        error_log('PayPal OAuth cURL error: ' . $curlErr);
        throw new RuntimeException('No se pudo conectar con PayPal.');
    }
    $data = json_decode($raw, true);
    if ($httpCode < 200 || $httpCode >= 300 || !is_array($data) || !isset($data['access_token'])) {
        error_log("PayPal OAuth HTTP $httpCode");
        throw new RuntimeException('Error de autenticación con PayPal.');
    }
    return (string) $data['access_token'];
}

/** Ejecuta una petición JSON contra PayPal REST API (o en proceso en modo simulator). */
function paypal_request(string $method, string $path, ?array $payload = null, array $extraHeaders = []): array
{
    if (paypal_sim_enabled()) {
        $upper = strtoupper($method);
        if ($upper === 'POST' && $path === '/v2/checkout/orders') {
            return paypal_sim_create_order($payload ?? []);
        }
        if ($upper === 'GET' && preg_match('#^/v2/checkout/orders/([^/]+)$#', $path, $m) === 1) {
            $order = paypal_sim_get_order(rawurldecode($m[1]));
            return $order !== null
                ? ['status' => 200, 'data' => $order]
                : ['status' => 404, 'data' => ['message' => 'Orden simulada no encontrada']];
        }
        if ($upper === 'POST' && preg_match('#^/v2/checkout/orders/([^/]+)/capture$#', $path, $m) === 1) {
            return paypal_sim_capture_order(rawurldecode($m[1]));
        }
        if ($upper === 'POST' && $path === '/v1/notifications/verify-webhook-signature') {
            return paypal_sim_verify_webhook($payload ?? []);
        }
        return ['status' => 404, 'data' => ['message' => 'Endpoint PayPal simulado desconocido']];
    }

    $token = paypal_get_access_token();
    $headers = array_merge([
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    ], $extraHeaders);

    $ch = curl_init(paypal_api_base() . $path);
    $opts = [
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } elseif (strtoupper($method) === 'POST') {
        $opts[CURLOPT_POSTFIELDS] = '{}';
    }
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $curlErr !== '') {
        error_log('PayPal API cURL error: ' . $curlErr);
        throw new RuntimeException('Error de red al comunicarse con PayPal.');
    }
    $data = json_decode($raw, true);
    return [
        'status' => $httpCode,
        'data'   => is_array($data) ? $data : [],
    ];
}

/** Crea una orden de PayPal usando exclusivamente el precio oficial almacenado en BD. */
function paypal_create_order(array $curso, int $usuarioId, string $referencia, string $requestId): array
{
    $montoDecimal = centavos_to_decimal((int) $curso['precio_centavos']);
    $moneda = strtoupper((string) $curso['moneda']);
    $descripcion = mb_substr((string) $curso['titulo'], 0, 120, 'UTF-8');

    $payload = [
        'intent' => 'CAPTURE',
        'purchase_units' => [
            [
                'reference_id' => $referencia,
                'custom_id'    => $referencia . '|u:' . $usuarioId . '|c:' . (int) $curso['id'],
                'description'  => $descripcion,
                'amount'       => [
                    'currency_code' => $moneda,
                    'value'         => $montoDecimal,
                ],
            ],
        ],
        'payment_source' => [
            'paypal' => [
                'experience_context' => [
                    'brand_name'          => 'Cursos SolveIT',
                    'shipping_preference' => 'NO_SHIPPING',
                    'user_action'         => 'PAY_NOW',
                ],
            ],
        ],
    ];

    return paypal_request('POST', '/v2/checkout/orders', $payload, [
        'PayPal-Request-Id: ' . $requestId,
    ]);
}

/** Captura una orden previamente aprobada por el comprador. */
function paypal_capture_order(string $orderId): array
{
    $safeId = rawurlencode($orderId);
    return paypal_request('POST', "/v2/checkout/orders/{$safeId}/capture", null, [
        'PayPal-Request-Id: cap-' . substr(hash('sha256', $orderId), 0, 24),
    ]);
}

/** Consulta una orden existente en PayPal (para idempotencia y cortes de conexión). */
function paypal_get_order(string $orderId): array
{
    $safeId = rawurlencode($orderId);
    return paypal_request('GET', "/v2/checkout/orders/{$safeId}");
}

/** Extrae resumen de captura desde una respuesta Order v2. */
function paypal_extract_capture_summary(array $orderData): ?array
{
    $unit = $orderData['purchase_units'][0] ?? null;
    if (!is_array($unit)) {
        return null;
    }
    $capture = $unit['payments']['captures'][0] ?? null;
    if (!is_array($capture)) {
        return null;
    }
    $value = (string) ($capture['amount']['value'] ?? '');
    $currency = strtoupper((string) ($capture['amount']['currency_code'] ?? ''));
    $centavos = decimal_to_centavos($value);

    return [
        'order_status'    => strtoupper((string) ($orderData['status'] ?? '')),
        'capture_id'      => (string) ($capture['id'] ?? ''),
        'capture_status'  => strtoupper((string) ($capture['status'] ?? '')),
        'amount_centavos' => $centavos,
        'currency'        => $currency,
        'custom_id'       => (string) ($capture['custom_id'] ?? ($unit['custom_id'] ?? '')),
    ];
}

/** Verifica criptográficamente la firma de un webhook contra la API de PayPal. */
function paypal_verify_webhook_signature(array $headersLower, string $rawBody): bool
{
    $webhookId = paypal_sim_enabled()
        ? paypal_sim_webhook_id()
        : (string) env('PAYPAL_WEBHOOK_ID', '');
    if ($webhookId === '') {
        error_log('PAYPAL_WEBHOOK_ID no configurado: rechazando webhook por seguridad.');
        throw new RuntimeException('PAYPAL_WEBHOOK_ID no está configurado.');
    }

    $required = [
        'paypal-auth-algo',
        'paypal-cert-url',
        'paypal-transmission-id',
        'paypal-transmission-sig',
        'paypal-transmission-time',
    ];
    foreach ($required as $key) {
        if (!isset($headersLower[$key]) || trim((string) $headersLower[$key]) === '') {
            return false;
        }
    }

    $event = json_decode($rawBody, true);
    if (!is_array($event)) {
        return false;
    }

    $payload = [
        'auth_algo'         => (string) $headersLower['paypal-auth-algo'],
        'cert_url'          => (string) $headersLower['paypal-cert-url'],
        'transmission_id'   => (string) $headersLower['paypal-transmission-id'],
        'transmission_sig'  => (string) $headersLower['paypal-transmission-sig'],
        'transmission_time' => (string) $headersLower['paypal-transmission-time'],
        'webhook_id'        => $webhookId,
        'webhook_event'     => $event,
    ];

    $resp = paypal_request('POST', '/v1/notifications/verify-webhook-signature', $payload);
    if ($resp['status'] < 200 || $resp['status'] >= 300) {
        error_log('PayPal webhook verification HTTP ' . $resp['status']);
        return false;
    }
    return strtoupper((string) ($resp['data']['verification_status'] ?? '')) === 'SUCCESS';
}

/**
 * Procesa de forma unificada e idempotente un webhook de PayPal.
 * Reutilizado tanto por public/api/paypal/webhook.php como por el simulador local.
 */
function process_paypal_webhook_payload(array $headersLower, string $rawBody): array
{
    if (!paypal_verify_webhook_signature($headersLower, $rawBody)) {
        return ['http' => 401, 'body' => ['ok' => false, 'error' => 'Firma de webhook inválida.']];
    }

    $event = json_decode($rawBody, true);
    if (!is_array($event) || !isset($event['id'], $event['event_type']) || !is_string($event['id']) || !is_string($event['event_type'])) {
        return ['http' => 400, 'body' => ['ok' => false, 'error' => 'Evento PayPal malformado.']];
    }

    $eventId = substr($event['id'], 0, 128);
    $eventType = substr($event['event_type'], 0, 100);
    $resource = is_array($event['resource'] ?? null) ? $event['resource'] : [];
    $resourceId = isset($resource['id']) && is_string($resource['id']) ? substr($resource['id'], 0, 128) : null;

    if (webhook_event_exists('paypal', $eventId)) {
        return ['http' => 200, 'body' => ['ok' => true, 'status' => 'duplicate']];
    }

    $resultadoTexto = 'ignorado';

    if ($eventType === 'PAYMENT.CAPTURE.COMPLETED') {
        $captureId = (string) ($resource['id'] ?? '');
        $captureStatus = strtoupper((string) ($resource['status'] ?? ''));
        $paypalOrderId = (string) ($resource['supplementary_data']['related_ids']['order_id'] ?? '');
        $amountValue = (string) ($resource['amount']['value'] ?? '');
        $currency = strtoupper((string) ($resource['amount']['currency_code'] ?? ''));
        $centavos = decimal_to_centavos($amountValue);

        if ($captureStatus !== 'COMPLETED' || $paypalOrderId === '' || $centavos === null || $currency === '') {
            return ['http' => 422, 'body' => ['ok' => false, 'error' => 'Evento de captura incompleto.']];
        }

        $res = confirm_paid_order('paypal', $paypalOrderId, $captureId, $centavos, $currency, null, 'COMPLETED');
        $resultadoTexto = $res['ok']
            ? ($res['already_processed'] ? 'pagada_previa' : 'pagada_por_webhook')
            : ('rechazado:' . (int) ($res['code'] ?? 422));
    } elseif ($eventType === 'CHECKOUT.ORDER.VOIDED') {
        $paypalOrderId = (string) ($resource['id'] ?? '');
        $orden = $paypalOrderId !== '' ? get_order_by_external_id('paypal', $paypalOrderId) : null;
        if ($orden !== null) {
            mark_order_status((int) $orden['id'], 'vencida', 'VOIDED');
            $resultadoTexto = 'marcada_vencida';
        }
    }

    record_webhook_event('paypal', $eventId, $eventType, $resourceId, $resultadoTexto);
    return ['http' => 200, 'body' => ['ok' => true, 'resultado' => $resultadoTexto]];
}
