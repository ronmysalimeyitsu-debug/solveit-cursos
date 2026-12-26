<?php
declare(strict_types=1);

require __DIR__ . '/../../../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$user = require_auth_json();

if (!csrf_verify(csrf_token_from_request())) {
    json_response(['ok' => false, 'error' => 'Token CSRF inválido. Recarga la página e inténtalo de nuevo.'], 403);
}

$body = read_json_body();
$orderId = isset($body['order_id']) && is_string($body['order_id']) ? trim($body['order_id']) : '';
if (preg_match('/^[A-Za-z0-9_-]{8,64}$/', $orderId) !== 1) {
    json_response(['ok' => false, 'error' => 'Identificador de orden inválido.'], 400);
}

$userId = (int) $user['id'];
$orden = get_order_by_external_id('paypal', $orderId);

if ($orden === null) {
    json_response(['ok' => false, 'error' => 'Orden no encontrada.'], 404);
}
if ((int) $orden['usuario_id'] !== $userId) {
    json_response(['ok' => false, 'error' => 'No tienes permiso para capturar esta orden.'], 403);
}
if ($orden['estado'] === 'pagada') {
    json_response([
        'ok'           => true,
        'referencia'   => (string) $orden['referencia'],
        'redirect_url' => '/aula.php?curso=' . rawurlencode((string) $orden['curso_slug']),
    ], 200);
}

if (!paypal_is_configured()) {
    json_response(['ok' => false, 'error' => 'PayPal no está configurado en este entorno.'], 500);
}

session_write_close();

try {
    $resp = paypal_capture_order($orderId);

    // Idempotencia: si PayPal responde que ya fue capturada, consultamos el estado real.
    if ($resp['status'] === 422) {
        $issue = (string) ($resp['data']['details'][0]['issue'] ?? '');
        if ($issue === 'ORDER_ALREADY_CAPTURED') {
            $resp = paypal_get_order($orderId);
        }
    }

    if ($resp['status'] < 200 || $resp['status'] >= 300) {
        error_log('PayPal capture-order HTTP ' . $resp['status']);
        json_response([
            'ok'         => false,
            'referencia' => (string) $orden['referencia'],
            'error'      => 'No recibimos respuesta definitiva de PayPal. Verificaremos el estado antes de indicar si hubo cargo.',
        ], 422);
    }

    $summary = paypal_extract_capture_summary($resp['data']);
    if ($summary === null || $summary['capture_status'] !== 'COMPLETED' || $summary['amount_centavos'] === null) {
        json_response([
            'ok'         => false,
            'referencia' => (string) $orden['referencia'],
            'error'      => 'El pago aún no figura como COMPLETED en PayPal.',
        ], 422);
    }

    $expectedPrefix = (string) $orden['referencia'] . '|u:' . $userId . '|c:' . (int) $orden['curso_id'];
    if ($summary['custom_id'] !== '' && !hash_equals($expectedPrefix, $summary['custom_id'])) {
        json_response(['ok' => false, 'error' => 'Los metadatos de la orden no coinciden.'], 422);
    }

    $resultado = confirm_paid_order(
        'paypal',
        $orderId,
        $summary['capture_id'],
        $summary['amount_centavos'],
        $summary['currency'],
        $userId,
        'COMPLETED'
    );

    if (!$resultado['ok']) {
        json_response(['ok' => false, 'error' => (string) $resultado['error']], (int) ($resultado['code'] ?? 422));
    }

    json_response([
        'ok'           => true,
        'referencia'   => (string) $orden['referencia'],
        'redirect_url' => (string) $resultado['redirect_url'],
    ], 200);
} catch (Throwable $ex) {
    error_log('Error en paypal/capture-order.php: ' . $ex->getMessage());
    json_response([
        'ok'         => false,
        'referencia' => (string) $orden['referencia'],
        'error'      => 'Se interrumpió la conexión con PayPal. Consulta el estado de tu orden antes de volver a pagar.',
    ], 500);
}
