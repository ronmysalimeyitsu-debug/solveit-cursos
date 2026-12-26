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

if ($user['email_verificado_at'] === null) {
    json_response(['ok' => false, 'error' => 'Debes verificar tu correo electrónico antes de comprar.'], 403);
}

$body = read_json_body();
$cursoId = strict_positive_int($body['curso_id'] ?? null);
if ($cursoId === null) {
    json_response(['ok' => false, 'error' => 'Identificador de curso inválido.'], 400);
}

$curso = get_course_by_id($cursoId, true);
if ($curso === null) {
    json_response(['ok' => false, 'error' => 'Curso no encontrado o no disponible.'], 404);
}

$inscripcion = get_user_enrollment((int) $user['id'], $cursoId);
if ($inscripcion !== null && $inscripcion['estado'] === 'ACTIVA') {
    json_response(['ok' => false, 'error' => 'Ya tienes una inscripción activa para este curso.'], 400);
}

if (!binance_is_configured()) {
    json_response(['ok' => false, 'error' => 'Binance Pay no está configurado en este entorno.'], 500);
}

$userId = (int) $user['id'];
$montoCentavos = (int) $curso['precio_centavos'];
$referencia = generate_order_reference();

session_write_close();

try {
    $resp = binance_create_order_v3($curso, $user, $referencia);
    if ($resp['status'] < 200 || $resp['status'] >= 300 || ($resp['data']['status'] ?? '') !== 'SUCCESS') {
        error_log('Binance create-order HTTP ' . $resp['status']);
        json_response(['ok' => false, 'error' => 'No se pudo iniciar la orden en Binance Pay.'], 500);
    }

    $data = is_array($resp['data']['data'] ?? null) ? $resp['data']['data'] : [];
    $prepayId = (string) ($data['prepayId'] ?? '');
    $checkoutUrl = (string) ($data['checkoutUrl'] ?? '');
    $expireTimeMs = isset($data['expireTime']) ? (int) $data['expireTime'] : ((time() + 1800) * 1000);

    if ($prepayId === '' || !is_allowed_checkout_redirect($checkoutUrl)) {
        json_response(['ok' => false, 'error' => 'Respuesta incompleta de Binance Pay al crear la orden.'], 500);
    }

    create_order_record(
        $referencia,
        $userId,
        $cursoId,
        'binance',
        $prepayId,
        $montoCentavos,
        'USDT',
        $checkoutUrl,
        'INITIAL',
        gmdate('Y-m-d H:i:s', (int) floor($expireTimeMs / 1000))
    );

    json_response([
        'ok'           => true,
        'referencia'   => $referencia,
        'checkout_url' => $checkoutUrl,
        'simulator'    => binance_sim_enabled(),
    ], 200);
} catch (Throwable $ex) {
    error_log('Error en binance/create-order.php: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'Error interno al crear la orden en Binance Pay.'], 500);
}
