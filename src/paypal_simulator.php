<?php
declare(strict_types=1);

/*
 * Simulador local de PayPal REST API v2 (solo activo fuera de producción con PAYPAL_MODE=simulator).
 * Emula:
 *  - POST /v2/checkout/orders
 *  - GET  /v2/checkout/orders/{id}
 *  - POST /v2/checkout/orders/{id}/capture
 *  - POST /v1/notifications/verify-webhook-signature
 */

function paypal_sim_enabled(): bool
{
    return env('APP_ENV') !== 'production' && (string) env('PAYPAL_MODE', 'sandbox') === 'simulator';
}

function paypal_sim_webhook_id(): string
{
    return (string) (env('PAYPAL_WEBHOOK_ID') ?: 'WH_SIM_LOCAL_SOLVEIT');
}

function paypal_sim_webhook_secret(): string
{
    return 'sim_placeholder_local';
}

function paypal_sim_dir(): string
{
    $dir = RAIZ . '/storage/paypal_sim';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

function paypal_sim_orders_file(): string
{
    return paypal_sim_dir() . '/orders.json';
}

function paypal_sim_load_orders(): array
{
    $file = paypal_sim_orders_file();
    if (!is_file($file)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($file), true);
    return is_array($decoded) ? $decoded : [];
}

function paypal_sim_save_orders(array $orders): void
{
    file_put_contents(
        paypal_sim_orders_file(),
        (string) json_encode($orders, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
}

/** Crea una orden simulada en estado CREATED. */
function paypal_sim_create_order(array $payload): array
{
    $units = $payload['purchase_units'] ?? [];
    if (!is_array($units) || $units === []) {
        return ['status' => 400, 'data' => ['message' => 'purchase_units requerido']];
    }

    $orderId = 'SIMPP' . strtoupper(bin2hex(random_bytes(8)));
    $order = [
        'id'             => $orderId,
        'intent'         => 'CAPTURE',
        'status'         => 'CREATED',
        'purchase_units' => $units,
        'create_time'    => gmdate('c'),
    ];

    $orders = paypal_sim_load_orders();
    $orders[$orderId] = $order;
    paypal_sim_save_orders($orders);

    return ['status' => 201, 'data' => $order];
}

function paypal_sim_get_order(string $orderId): ?array
{
    $orders = paypal_sim_load_orders();
    return $orders[$orderId] ?? null;
}

function paypal_sim_approve_order(string $orderId): ?array
{
    $orders = paypal_sim_load_orders();
    if (!isset($orders[$orderId])) {
        return null;
    }
    if ($orders[$orderId]['status'] === 'CREATED') {
        $orders[$orderId]['status'] = 'APPROVED';
        $orders[$orderId]['approve_time'] = gmdate('c');
        paypal_sim_save_orders($orders);
    }
    return $orders[$orderId];
}

function paypal_sim_void_order(string $orderId): ?array
{
    $orders = paypal_sim_load_orders();
    if (!isset($orders[$orderId])) {
        return null;
    }
    if (in_array($orders[$orderId]['status'], ['CREATED', 'APPROVED'], true)) {
        $orders[$orderId]['status'] = 'VOIDED';
        $orders[$orderId]['void_time'] = gmdate('c');
        paypal_sim_save_orders($orders);
    }
    return $orders[$orderId];
}

/** Captura una orden simulada e incluye la estructura completa de purchase_units[0].payments.captures[0]. */
function paypal_sim_capture_order(string $orderId): array
{
    $orders = paypal_sim_load_orders();
    if (!isset($orders[$orderId])) {
        return ['status' => 404, 'data' => ['message' => 'Orden simulada no encontrada']];
    }

    $order = $orders[$orderId];
    $status = strtoupper((string) ($order['status'] ?? ''));

    if ($status === 'COMPLETED') {
        return [
            'status' => 422,
            'data'   => [
                'name'    => 'UNPROCESSABLE_ENTITY',
                'details' => [['issue' => 'ORDER_ALREADY_CAPTURED']],
            ],
        ];
    }

    if ($status === 'VOIDED') {
        return [
            'status' => 422,
            'data'   => [
                'name'    => 'UNPROCESSABLE_ENTITY',
                'details' => [['issue' => 'ORDER_ALREADY_VOIDED']],
            ],
        ];
    }

    $unit = $order['purchase_units'][0] ?? [];
    $amount = $unit['amount'] ?? ['currency_code' => 'USD', 'value' => '0.00'];
    $customId = (string) ($unit['custom_id'] ?? '');
    $captureId = 'SIMCAP' . strtoupper(bin2hex(random_bytes(7)));

    $capture = [
        'id'        => $captureId,
        'status'    => 'COMPLETED',
        'amount'    => $amount,
        'custom_id' => $customId,
        'final_capture' => true,
        'create_time'   => gmdate('c'),
    ];

    $order['status'] = 'COMPLETED';
    $order['purchase_units'][0]['payments'] = [
        'captures' => [$capture],
    ];
    $orders[$orderId] = $order;
    paypal_sim_save_orders($orders);

    return ['status' => 201, 'data' => $order];
}

function paypal_sim_signature_digest(string $transmissionId, string $transmissionTime, string $webhookId, array $event): string
{
    $eventJson = (string) json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $message = $transmissionId . '|' . $transmissionTime . '|' . $webhookId . '|' . hash('sha256', $eventJson);
    return hash_hmac('sha256', $message, paypal_sim_webhook_secret());
}

/** Construye un webhook simulado de PayPal firmado localmente con HMAC-SHA256. */
function paypal_sim_build_signed_webhook(string $eventType, array $resource, ?string $eventId = null): array
{
    $event = [
        'id'          => $eventId ?? ('WH-SIM-' . strtoupper(bin2hex(random_bytes(8)))),
        'event_type'  => $eventType,
        'create_time' => gmdate('c'),
        'resource'    => $resource,
    ];
    $transmissionId = 'tx-' . bin2hex(random_bytes(8));
    $transmissionTime = gmdate('c');
    $webhookId = paypal_sim_webhook_id();
    $sig = paypal_sim_signature_digest($transmissionId, $transmissionTime, $webhookId, $event);

    return [
        'body'    => (string) json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'headers' => [
            'content-type'            => 'application/json',
            'paypal-auth-algo'        => 'SHA256withHMAC-SIM',
            'paypal-cert-url'         => app_url('/simulador/paypal/action.php'),
            'paypal-transmission-id'  => $transmissionId,
            'paypal-transmission-sig' => $sig,
            'paypal-transmission-time'=> $transmissionTime,
        ],
    ];
}

/** Verifica la firma del webhook simulado emulando /v1/notifications/verify-webhook-signature. */
function paypal_sim_verify_webhook(array $payload): array
{
    $transmissionId = (string) ($payload['transmission_id'] ?? '');
    $transmissionTime = (string) ($payload['transmission_time'] ?? '');
    $transmissionSig = (string) ($payload['transmission_sig'] ?? '');
    $webhookId = (string) ($payload['webhook_id'] ?? '');
    $event = $payload['webhook_event'] ?? null;

    if ($transmissionId === '' || $transmissionTime === '' || $transmissionSig === '' || $webhookId === '' || !is_array($event)) {
        return ['status' => 200, 'data' => ['verification_status' => 'FAILURE']];
    }

    $expected = paypal_sim_signature_digest($transmissionId, $transmissionTime, $webhookId, $event);
    $ok = hash_equals($expected, $transmissionSig) && hash_equals(paypal_sim_webhook_id(), $webhookId);
    return ['status' => 200, 'data' => ['verification_status' => $ok ? 'SUCCESS' : 'FAILURE']];
}
