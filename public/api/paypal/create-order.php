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

// Precio y moneda SIEMPRE se leen desde la BD.
$curso = get_course_by_id($cursoId, true);
if ($curso === null) {
    json_response(['ok' => false, 'error' => 'Curso no encontrado o no disponible.'], 404);
}

$inscripcion = get_user_enrollment((int) $user['id'], $cursoId);
if ($inscripcion !== null && $inscripcion['estado'] === 'ACTIVA') {
    json_response(['ok' => false, 'error' => 'Ya tienes una inscripción activa para este curso.'], 400);
}

if (!paypal_is_configured()) {
    json_response(['ok' => false, 'error' => 'PayPal no está configurado en este entorno.'], 500);
}

$userId = (int) $user['id'];
$montoCentavos = (int) $curso['precio_centavos'];
$moneda = strtoupper((string) $curso['moneda']);
$referencia = generate_order_reference();

session_write_close();

try {
    $requestId = 'ord-' . $referencia;
    $resp = paypal_create_order($curso, $userId, $referencia, $requestId);

    if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data']['id'])) {
        error_log('PayPal create-order HTTP ' . $resp['status']);
        json_response(['ok' => false, 'error' => 'No se pudo iniciar la orden en PayPal. Intenta de nuevo.'], 500);
    }

    $paypalOrderId = (string) $resp['data']['id'];
    $rawStatus = strtoupper((string) ($resp['data']['status'] ?? 'CREATED'));
    $expiresAt = gmdate('Y-m-d H:i:s', time() + 10800);

    create_order_record(
        $referencia,
        $userId,
        $cursoId,
        'paypal',
        $paypalOrderId,
        $montoCentavos,
        $moneda,
        null,
        $rawStatus,
        $expiresAt
    );

    json_response(['id' => $paypalOrderId, 'referencia' => $referencia], 200);
} catch (Throwable $ex) {
    error_log('Error en paypal/create-order.php: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'Error interno al crear la orden de pago.'], 500);
}
