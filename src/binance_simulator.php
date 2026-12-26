<?php
declare(strict_types=1);

/*
 * Simulador local de Binance Pay API v3 (solo activo fuera de producción y con BINANCE_MODE=simulator).
 * Emula:
 *  - POST /binancepay/openapi/v3/order
 *  - POST /binancepay/openapi/v2/order/query
 *  - POST /binancepay/openapi/certificates-new
 *  - Webhook saliente firmado con RSA-SHA256 (BinancePay-Signature-New + BinancePay-Certificate-SN-New)
 */

function binance_sim_enabled(): bool
{
    return env('APP_ENV') !== 'production' && (string) env('BINANCE_MODE', 'simulator') === 'simulator';
}

function binance_sim_dir(): string
{
    $dir = RAIZ . '/storage/binance_sim';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

function binance_sim_orders_file(): string
{
    return binance_sim_dir() . '/orders.json';
}

/** Obtiene o genera un par RSA-2048 efímero local para firmar webhooks con BinancePay-Signature-New. */
function binance_sim_keys(): array
{
    $dir = binance_sim_dir();
    $privPath = $dir . '/sim_private.pem';
    $pubPath = $dir . '/sim_public.pem';
    $serialPath = $dir . '/sim_serial.txt';

    if (!is_file($privPath) || !is_file($pubPath) || !is_file($serialPath)) {
        $pkeyConfig = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        if (!getenv('OPENSSL_CONF') && is_file('E:/xampp/apache/conf/openssl.cnf')) {
            $pkeyConfig['config'] = 'E:/xampp/apache/conf/openssl.cnf';
        } elseif (!getenv('OPENSSL_CONF') && is_file('C:/xampp/apache/conf/openssl.cnf')) {
            $pkeyConfig['config'] = 'C:/xampp/apache/conf/openssl.cnf';
        }
        $res = openssl_pkey_new($pkeyConfig);
        if ($res === false) {
            throw new RuntimeException('No se pudo generar el par RSA del simulador Binance (revisa extensión openssl).');
        }
        if (!openssl_pkey_export($res, $privPem, null, $pkeyConfig)) {
            throw new RuntimeException('No se pudo exportar la clave privada RSA del simulador Binance.');
        }
        $details = openssl_pkey_get_details($res);
        $pubPem = (string) ($details['key'] ?? '');
        $serial = strtoupper(bin2hex(random_bytes(16)));

        file_put_contents($privPath, $privPem);
        file_put_contents($pubPath, $pubPem);
        file_put_contents($serialPath, $serial);
        @chmod($privPath, 0600);
    }

    return [
        'private' => (string) file_get_contents($privPath),
        'public'  => (string) file_get_contents($pubPath),
        'serial'  => trim((string) file_get_contents($serialPath)),
    ];
}

function binance_sim_load_orders(): array
{
    $file = binance_sim_orders_file();
    if (!is_file($file)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($file), true);
    return is_array($decoded) ? $decoded : [];
}

function binance_sim_save_orders(array $orders): void
{
    file_put_contents(
        binance_sim_orders_file(),
        json_encode($orders, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
}

/** Verifica la firma HMAC-SHA512 saliente usada en las peticiones a la API del simulador. */
function binance_sim_verify_merchant_hmac(array $headersLower, string $rawBody, string $secret): bool
{
    $timestamp = (string) ($headersLower['binancepay-timestamp'] ?? '');
    $nonce = (string) ($headersLower['binancepay-nonce'] ?? '');
    $signature = strtoupper((string) ($headersLower['binancepay-signature'] ?? ''));

    if ($timestamp === '' || $nonce === '' || $signature === '') {
        return false;
    }
    $payload = $timestamp . "\n" . $nonce . "\n" . $rawBody . "\n";
    $expected = strtoupper(hash_hmac('sha512', $payload, $secret));
    return hash_equals($expected, $signature);
}

/** Devuelve el certificado público actual del simulador en formato idéntico a certificates-new. */
function binance_sim_certificates_response(): array
{
    $keys = binance_sim_keys();
    return [
        'status' => 'SUCCESS',
        'code'   => '000000',
        'data'   => [
            [
                'certSerial' => $keys['serial'],
                'certPublic' => $keys['public'],
            ],
        ],
        'errorMessage' => null,
    ];
}

/** Crea una orden USDT simulada con el mismo formato de respuesta de /binancepay/openapi/v3/order. */
function binance_sim_create_order(array $payload): array
{
    $merchantTradeNo = (string) ($payload['merchantTradeNo'] ?? '');
    $orderAmount = (string) ($payload['orderAmount'] ?? '0.00');
    $currency = strtoupper((string) ($payload['currency'] ?? 'USDT'));
    $expireTimeMs = isset($payload['orderExpireTime'])
        ? (int) $payload['orderExpireTime']
        : ((time() + 1800) * 1000);

    if ($merchantTradeNo === '' || $currency !== 'USDT') {
        return [
            'status'       => 'FAIL',
            'code'         => '400001',
            'errorMessage' => 'Parámetros de orden simulada inválidos.',
        ];
    }

    $prepayId = 'SIM' . strtoupper(bin2hex(random_bytes(9)));
    $orders = binance_sim_load_orders();
    $orders[$prepayId] = [
        'prepayId'        => $prepayId,
        'merchantTradeNo' => $merchantTradeNo,
        'transactionId'   => null,
        'orderAmount'     => number_format((float) $orderAmount, 2, '.', ''),
        'currency'        => 'USDT',
        'status'          => 'INITIAL',
        'createTime'      => time() * 1000,
        'expireTime'      => $expireTimeMs,
        'transactTime'    => null,
    ];
    binance_sim_save_orders($orders);

    $checkoutUrl = app_url('/simulador/binance/checkout.php?prepay=' . rawurlencode($prepayId));

    return [
        'status' => 'SUCCESS',
        'code'   => '000000',
        'data'   => [
            'prepayId'     => $prepayId,
            'terminalType' => 'WEB',
            'expireTime'   => $expireTimeMs,
            'checkoutUrl'  => $checkoutUrl,
            'universalUrl' => $checkoutUrl,
            'qrcodeLink'   => $checkoutUrl,
            'totalFee'     => number_format((float) $orderAmount, 2, '.', ''),
            'currency'     => 'USDT',
        ],
        'errorMessage' => null,
    ];
}

/** Busca y devuelve el estado actual de una orden simulada (/v2/order/query). */
function binance_sim_query_order(?string $prepayId, ?string $merchantTradeNo): array
{
    $orders = binance_sim_load_orders();
    $found = null;
    $foundKey = null;

    foreach ($orders as $key => $ord) {
        if ($prepayId !== null && $prepayId !== '' && ($ord['prepayId'] ?? '') === $prepayId) {
            $found = $ord;
            $foundKey = $key;
            break;
        }
        if ($merchantTradeNo !== null && $merchantTradeNo !== '' && ($ord['merchantTradeNo'] ?? '') === $merchantTradeNo) {
            $found = $ord;
            $foundKey = $key;
            break;
        }
    }

    if ($found === null) {
        return [
            'status'       => 'FAIL',
            'code'         => '400202',
            'errorMessage' => 'Order not found',
        ];
    }

    // Marcar automáticamente EXPIRED si venció mientras seguía INITIAL/PENDING.
    if (in_array($found['status'], ['INITIAL', 'PENDING'], true) && (int) $found['expireTime'] <= (time() * 1000)) {
        $found['status'] = 'EXPIRED';
        $orders[$foundKey] = $found;
        binance_sim_save_orders($orders);
    }

    return [
        'status'       => 'SUCCESS',
        'code'         => '000000',
        'data'         => $found,
        'errorMessage' => null,
    ];
}

/** Actualiza el estado de una orden en el simulador (para checkout.php). */
function binance_sim_update_order_status(string $prepayId, string $newStatus): ?array
{
    $orders = binance_sim_load_orders();
    if (!isset($orders[$prepayId])) {
        return null;
    }
    $status = strtoupper($newStatus);
    $orders[$prepayId]['status'] = $status;
    if ($status === 'PAID') {
        $orders[$prepayId]['transactionId'] = 'SIMTX' . strtoupper(bin2hex(random_bytes(8)));
        $orders[$prepayId]['transactTime'] = time() * 1000;
    } elseif ($status === 'EXPIRED') {
        $orders[$prepayId]['expireTime'] = (time() - 60) * 1000;
    }
    binance_sim_save_orders($orders);
    return $orders[$prepayId];
}

/**
 * Construye y firma con RSA-SHA256 un webhook de Binance Pay con las cabeceras
 * oficiales BinancePay-Signature-New y BinancePay-Certificate-SN-New.
 */
function binance_sim_build_signed_webhook(array $order, string $bizStatus): array
{
    $keys = binance_sim_keys();
    $timestamp = (string) (time() * 1000);
    $nonce = bin2hex(random_bytes(16)); // 32 caracteres

    $innerData = json_encode([
        'merchantTradeNo' => (string) $order['merchantTradeNo'],
        'prepayId'        => (string) $order['prepayId'],
        'transactionId'   => (string) ($order['transactionId'] ?? ''),
        'totalFee'        => (string) $order['orderAmount'],
        'currency'        => 'USDT',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $body = json_encode([
        'bizType'   => 'PAY',
        'bizIdStr'  => (string) $order['prepayId'],
        'bizId'     => (string) random_int(100000000, 999999999),
        'bizStatus' => $bizStatus,
        'data'      => $innerData,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $payloadToSign = $timestamp . "\n" . $nonce . "\n" . $body . "\n";
    $rawSig = '';
    if (!openssl_sign($payloadToSign, $rawSig, $keys['private'], OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('No se pudo firmar el webhook simulado de Binance Pay.');
    }

    return [
        'body'    => $body,
        'headers' => [
            'content-type'                  => 'application/json',
            'binancepay-timestamp'          => $timestamp,
            'binancepay-nonce'              => $nonce,
            'binancepay-certificate-sn-new' => $keys['serial'],
            'binancepay-signature-new'      => base64_encode($rawSig),
        ],
    ];
}
