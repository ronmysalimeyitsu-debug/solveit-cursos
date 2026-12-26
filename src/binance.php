<?php
declare(strict_types=1);

/*
 * Integración con Binance Pay Merchant API v3 en USDT.
 *  - Fuera de producción trabaja únicamente en modo simulador (BINANCE_MODE=simulator).
 *  - En producción (APP_ENV=production y BINANCE_MODE=live) usa https://bpay.binanceapi.com.
 *  - Verifica webhooks con BinancePay-Signature-New + BinancePay-Certificate-SN-New (RSA-SHA256)
 *    obteniendo la clave pública de /binancepay/openapi/certificates-new.
 *  - Tras verificar la firma, SIEMPRE consulta /v2/order/query: solo PAID libera el curso.
 */

function binance_is_configured(): bool
{
    if (binance_sim_enabled()) {
        return true;
    }
    return env('BINANCE_MODE') === 'live'
        && env('APP_ENV') === 'production'
        && env('BINANCE_API_KEY') !== null
        && env('BINANCE_API_SECRET') !== null;
}

function binance_effective_credentials(): array
{
    if (binance_sim_enabled()) {
        return [
            'api_key'    => (string) (env('BINANCE_API_KEY') ?: 'sim_local_api_key'),
            'api_secret' => (string) (env('BINANCE_API_SECRET') ?: 'sim_local_api_secret'),
        ];
    }
    return [
        'api_key'    => (string) env('BINANCE_API_KEY', ''),
        'api_secret' => (string) env('BINANCE_API_SECRET', ''),
    ];
}

/** Ejecuta una petición firmada (HMAC-SHA512) contra Binance Pay o el simulador local. */
function binance_request(string $path, array $payload): array
{
    $creds = binance_effective_credentials();
    if ($creds['api_key'] === '' || $creds['api_secret'] === '') {
        throw new RuntimeException('Credenciales de Binance Pay no configuradas.');
    }

    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) {
        throw new RuntimeException('No se pudo serializar el cuerpo JSON para Binance Pay.');
    }

    $timestamp = (string) (time() * 1000);
    $nonce = bin2hex(random_bytes(16)); // 32 caracteres
    $signaturePayload = $timestamp . "\n" . $nonce . "\n" . $body . "\n";
    $signature = strtoupper(hash_hmac('sha512', $signaturePayload, $creds['api_secret']));

    $headers = [
        'Content-Type: application/json',
        'BinancePay-Timestamp: ' . $timestamp,
        'BinancePay-Nonce: ' . $nonce,
        'BinancePay-Certificate-SN: ' . $creds['api_key'],
        'BinancePay-Signature: ' . $signature,
    ];

    if (binance_sim_enabled()) {
        // Llamada en proceso al simulador local: evita deadlocks en servidor embebido y valida HMAC real.
        $headersLower = [
            'binancepay-timestamp'      => $timestamp,
            'binancepay-nonce'          => $nonce,
            'binancepay-certificate-sn' => $creds['api_key'],
            'binancepay-signature'      => $signature,
        ];
        if (!binance_sim_verify_merchant_hmac($headersLower, $body, $creds['api_secret'])) {
            return ['status' => 401, 'data' => ['status' => 'FAIL', 'errorMessage' => 'Invalid simulator HMAC']];
        }
        return match ($path) {
            '/binancepay/openapi/v3/order'         => ['status' => 200, 'data' => binance_sim_create_order($payload)],
            '/binancepay/openapi/v2/order/query'   => [
                'status' => 200,
                'data'   => binance_sim_query_order(
                    isset($payload['prepayId']) ? (string) $payload['prepayId'] : null,
                    isset($payload['merchantTradeNo']) ? (string) $payload['merchantTradeNo'] : null
                ),
            ],
            '/binancepay/openapi/certificates-new' => ['status' => 200, 'data' => binance_sim_certificates_response()],
            default                                => ['status' => 404, 'data' => ['status' => 'FAIL', 'errorMessage' => 'Unknown simulator endpoint']],
        };
    }

    $ch = curl_init('https://bpay.binanceapi.com' . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $curlErr !== '') {
        error_log('Binance Pay API cURL error: ' . $curlErr);
        throw new RuntimeException('Error de red al comunicarse con Binance Pay.');
    }

    $data = json_decode($raw, true);
    return [
        'status' => $httpCode,
        'data'   => is_array($data) ? $data : [],
    ];
}

/** Crea una orden en Binance Pay API v3 en USDT con el precio oficial de BD. */
function binance_create_order_v3(array $curso, array $user, string $referencia): array
{
    $montoDecimal = centavos_to_decimal((int) $curso['precio_centavos']);
    $expireMs = (time() + 1800) * 1000; // 30 minutos
    $titulo = mb_substr((string) $curso['titulo'], 0, 120, 'UTF-8');

    $payload = [
        'env' => [
            'terminalType' => 'WEB',
        ],
        'merchantTradeNo' => $referencia,
        'orderAmount'     => $montoDecimal,
        'currency'        => 'USDT',
        'description'     => $titulo,
        'orderExpireTime' => $expireMs,
        'returnUrl'       => app_url('/gracias.php?orden=' . rawurlencode($referencia)),
        'cancelUrl'       => app_url('/curso.php?slug=' . rawurlencode((string) $curso['slug']) . '&cancelado=binance'),
        'webhookUrl'      => app_url('/api/binance/webhook.php'),
        'goodsDetails'    => [
            [
                'goodsType'        => '02', // Virtual goods
                'goodsCategory'    => 'Z000',
                'referenceGoodsId' => 'curso-' . (int) $curso['id'],
                'goodsName'        => $titulo,
                'goodsDetail'      => mb_substr((string) $curso['subtitulo'], 0, 200, 'UTF-8'),
            ],
        ],
    ];

    return binance_request('/binancepay/openapi/v3/order', $payload);
}

/** Consulta una orden existente en Binance Pay (/v2/order/query). */
function binance_query_order(?string $prepayId, ?string $merchantTradeNo): array
{
    $payload = [
        'prepayId'        => ($prepayId !== null && $prepayId !== '') ? $prepayId : null,
        'merchantTradeNo' => ($merchantTradeNo !== null && $merchantTradeNo !== '') ? $merchantTradeNo : null,
    ];
    return binance_request('/binancepay/openapi/v2/order/query', $payload);
}

/** Obtiene la clave pública correspondiente a BinancePay-Certificate-SN-New (con caché local). */
function binance_get_public_certificate(string $certSerial): ?string
{
    $serial = strtoupper(trim($certSerial));
    if ($serial === '' || preg_match('/^[A-F0-9]{16,64}$/', $serial) !== 1) {
        return null;
    }

    $cacheDir = RAIZ . '/storage/cache';
    $cacheFile = $cacheDir . '/binance_certs.json';
    if (!binance_sim_enabled() && is_file($cacheFile) && (time() - filemtime($cacheFile)) < 3600) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached) && isset($cached[$serial]) && is_string($cached[$serial])) {
            return $cached[$serial];
        }
    }

    $resp = binance_request('/binancepay/openapi/certificates-new', []);
    if ($resp['status'] < 200 || $resp['status'] >= 300 || ($resp['data']['status'] ?? '') !== 'SUCCESS') {
        return null;
    }

    $map = [];
    foreach (($resp['data']['data'] ?? []) as $item) {
        if (is_array($item) && !empty($item['certSerial']) && !empty($item['certPublic'])) {
            $map[strtoupper((string) $item['certSerial'])] = (string) $item['certPublic'];
        }
    }

    if (!binance_sim_enabled() && $map !== []) {
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0750, true);
        }
        @file_put_contents($cacheFile, json_encode($map), LOCK_EX);
    }

    return $map[$serial] ?? null;
}

/**
 * Verifica criptográficamente el webhook con BinancePay-Signature-New (RSA-SHA256).
 * Incluye validación de ventana de timestamp (±5 min) para mitigar replay attacks.
 */
function binance_verify_webhook_signature_new(array $headersLower, string $rawBody, int $toleranceSeconds = 300): bool
{
    $timestamp = trim((string) ($headersLower['binancepay-timestamp'] ?? ''));
    $nonce = trim((string) ($headersLower['binancepay-nonce'] ?? ''));
    $certSerial = trim((string) ($headersLower['binancepay-certificate-sn-new'] ?? ''));
    $sigNew = trim((string) ($headersLower['binancepay-signature-new'] ?? ''));

    if ($timestamp === '' || $nonce === '' || $certSerial === '' || $sigNew === '') {
        return false;
    }
    if (preg_match('/^\d{10,16}$/', $timestamp) !== 1) {
        return false;
    }

    $tsSeconds = strlen($timestamp) >= 13 ? (int) floor(((int) $timestamp) / 1000) : (int) $timestamp;
    if (abs(time() - $tsSeconds) > $toleranceSeconds) {
        return false;
    }

    $publicKeyPem = binance_get_public_certificate($certSerial);
    if ($publicKeyPem === null || $publicKeyPem === '') {
        return false;
    }

    $decodedSig = base64_decode($sigNew, true);
    if ($decodedSig === false || $decodedSig === '') {
        return false;
    }

    $payload = $timestamp . "\n" . $nonce . "\n" . $rawBody . "\n";
    $verified = openssl_verify($payload, $decodedSig, $publicKeyPem, OPENSSL_ALGO_SHA256);
    return $verified === 1;
}

/**
 * Procesa de forma unificada e idempotente un webhook de Binance Pay:
 *  1. Verifica la firma RSA-SHA256 (BinancePay-Signature-New).
 *  2. Deduplica el evento en webhook_eventos.
 *  3. Consulta la orden directamente en /v2/order/query: solo PAID libera el curso.
 * Reutilizado tanto por public/api/binance/webhook.php como por el simulador local.
 */
function process_binance_webhook_payload(array $headersLower, string $rawBody): array
{
    if (!binance_verify_webhook_signature_new($headersLower, $rawBody)) {
        return ['http' => 401, 'body' => ['returnCode' => 'FAIL', 'returnMessage' => 'Firma BinancePay-Signature-New inválida.']];
    }

    $event = json_decode($rawBody, true);
    if (!is_array($event) || empty($event['bizStatus']) || !isset($event['data'])) {
        return ['http' => 400, 'body' => ['returnCode' => 'FAIL', 'returnMessage' => 'Payload Binance malformado.']];
    }

    $bizData = is_string($event['data'])
        ? json_decode($event['data'], true)
        : (is_array($event['data']) ? $event['data'] : null);
    if (!is_array($bizData)) {
        return ['http' => 400, 'body' => ['returnCode' => 'FAIL', 'returnMessage' => 'Campo data inválido.']];
    }

    $bizStatus = strtoupper((string) $event['bizStatus']);
    $prepayId = isset($bizData['prepayId']) && is_string($bizData['prepayId']) ? trim($bizData['prepayId']) : '';
    $merchantTradeNo = isset($bizData['merchantTradeNo']) && is_string($bizData['merchantTradeNo']) ? trim($bizData['merchantTradeNo']) : '';
    $eventId = isset($event['bizIdStr']) && is_string($event['bizIdStr'])
        ? substr($event['bizIdStr'] . ':' . $bizStatus, 0, 128)
        : substr(hash('sha256', $rawBody), 0, 64);

    if (webhook_event_exists('binance', $eventId)) {
        return ['http' => 200, 'body' => ['returnCode' => 'SUCCESS', 'returnMessage' => null]];
    }

    $orden = $prepayId !== '' ? get_order_by_external_id('binance', $prepayId) : null;
    if ($orden === null && $merchantTradeNo !== '') {
        $orden = get_order_by_reference($merchantTradeNo);
    }
    if ($orden === null) {
        record_webhook_event('binance', $eventId, $bizStatus, $prepayId ?: $merchantTradeNo, 'orden_no_encontrada');
        return ['http' => 200, 'body' => ['returnCode' => 'SUCCESS', 'returnMessage' => null]];
    }

    // Doble verificación obligatoria consultando la orden: solo PAID libera el curso.
    $queryResp = binance_query_order((string) $orden['id_externo'], (string) $orden['referencia']);
    if ($queryResp['status'] < 200 || $queryResp['status'] >= 300 || ($queryResp['data']['status'] ?? '') !== 'SUCCESS') {
        return ['http' => 503, 'body' => ['returnCode' => 'FAIL', 'returnMessage' => 'No se pudo consultar la orden en Binance Pay.']];
    }

    $qData = is_array($queryResp['data']['data'] ?? null) ? $queryResp['data']['data'] : [];
    $estadoBinance = strtoupper((string) ($qData['status'] ?? ''));
    $amountCentavos = decimal_to_centavos((string) ($qData['orderAmount'] ?? ($qData['totalFee'] ?? '')));
    $currency = strtoupper((string) ($qData['currency'] ?? ''));
    $txId = isset($qData['transactionId']) && is_string($qData['transactionId']) ? $qData['transactionId'] : null;

    if ($estadoBinance === 'PAID') {
        if ($amountCentavos === null || $currency !== 'USDT') {
            $resultadoTexto = 'rechazado_monto_o_moneda';
        } else {
            $res = confirm_paid_order('binance', (string) $orden['id_externo'], $txId, $amountCentavos, $currency, null, 'PAID');
            $resultadoTexto = $res['ok']
                ? ($res['already_processed'] ? 'pagada_previa' : 'pagada_por_webhook')
                : ('rechazado:' . (int) ($res['code'] ?? 422));
        }
    } elseif ($estadoBinance === 'EXPIRED') {
        mark_order_status((int) $orden['id'], 'vencida', 'EXPIRED');
        $resultadoTexto = 'marcada_vencida';
    } elseif (in_array($estadoBinance, ['CANCELED', 'ERROR'], true)) {
        mark_order_status((int) $orden['id'], 'fallida', $estadoBinance);
        $resultadoTexto = 'marcada_fallida';
    } else {
        $resultadoTexto = 'estado_intermedio:' . $estadoBinance;
    }

    record_webhook_event('binance', $eventId, $bizStatus, (string) $orden['id_externo'], $resultadoTexto);
    return ['http' => 200, 'body' => ['returnCode' => 'SUCCESS', 'returnMessage' => null]];
}
