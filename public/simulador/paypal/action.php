<?php
declare(strict_types=1);

/*
 * Acciones del simulador local de PayPal Smart Buttons.
 * Solo disponible cuando PAYPAL_MODE=simulator y APP_ENV != production.
 */

require __DIR__ . '/../../../src/bootstrap.php';

if (!paypal_sim_enabled()) {
    http_response_code(404);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$user = require_auth_json();

if (!csrf_verify(csrf_token_from_request())) {
    json_response(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

$body = read_json_body();
$orderId = isset($body['order_id']) && is_string($body['order_id']) ? trim($body['order_id']) : '';
$action = isset($body['action']) && is_string($body['action']) ? trim($body['action']) : '';

if ($orderId === '' || !in_array($action, ['approve', 'void_webhook', 'duplicate_webhook'], true)) {
    json_response(['ok' => false, 'error' => 'Parámetros inválidos.'], 400);
}

$orden = get_order_by_external_id('paypal', $orderId);
if ($orden === null || (int) $orden['usuario_id'] !== (int) $user['id']) {
    json_response(['ok' => false, 'error' => 'Orden PayPal simulada no encontrada.'], 404);
}

if ($action === 'approve') {
    $updated = paypal_sim_approve_order($orderId);
    if ($updated === null) {
        json_response(['ok' => false, 'error' => 'No se pudo aprobar la orden simulada.'], 404);
    }
    json_response(['ok' => true, 'status' => (string) $updated['status'], 'order_id' => $orderId], 200);
}

if ($action === 'void_webhook') {
    $updated = paypal_sim_void_order($orderId);
    if ($updated === null) {
        json_response(['ok' => false, 'error' => 'No se pudo anular la orden simulada.'], 404);
    }
    $signed = paypal_sim_build_signed_webhook('CHECKOUT.ORDER.VOIDED', ['id' => $orderId]);
    $res = process_paypal_webhook_payload($signed['headers'], $signed['body']);
    json_response(['ok' => true, 'status' => 'VOIDED', 'webhook' => $res['body']], 200);
}

// duplicate_webhook: envía un PAYMENT.CAPTURE.COMPLETED firmado para probar idempotencia.
$simOrder = paypal_sim_get_order($orderId);
$capture = $simOrder['purchase_units'][0]['payments']['captures'][0] ?? null;
if (!is_array($capture)) {
    json_response(['ok' => false, 'error' => 'La orden aún no tiene captura registrada.'], 422);
}

$resource = [
    'id'                 => (string) ($capture['id'] ?? ''),
    'status'             => 'COMPLETED',
    'amount'             => $capture['amount'],
    'supplementary_data' => [
        'related_ids' => ['order_id' => $orderId],
    ],
];
$signed = paypal_sim_build_signed_webhook('PAYMENT.CAPTURE.COMPLETED', $resource);
$res = process_paypal_webhook_payload($signed['headers'], $signed['body']);
json_response(['ok' => true, 'webhook' => $res['body']], 200);
