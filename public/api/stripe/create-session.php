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

if (!stripe_is_configured()) {
    json_response(['ok' => false, 'error' => 'Stripe no está configurado en este entorno.'], 500);
}

$userId = (int) $user['id'];
$montoCentavos = (int) $curso['precio_centavos'];
$moneda = strtoupper((string) $curso['moneda']);
$referencia = generate_order_reference();

session_write_close();

try {
    $resp = stripe_create_checkout_session($curso, $user, $referencia);
    if ($resp['status'] < 200 || $resp['status'] >= 300 || empty($resp['data']['id']) || empty($resp['data']['url'])) {
        error_log('Stripe create-session HTTP ' . $resp['status']);
        json_response(['ok' => false, 'error' => 'No se pudo iniciar la sesión de pago en Stripe.'], 500);
    }

    $sessionId = (string) $resp['data']['id'];
    $checkoutUrl = (string) $resp['data']['url'];
    if (!is_allowed_checkout_redirect($checkoutUrl)) {
        json_response(['ok' => false, 'error' => 'URL de checkout inválida recibida de Stripe.'], 500);
    }

    $expiresAtTs = isset($resp['data']['expires_at']) ? (int) $resp['data']['expires_at'] : (time() + 1800);
    create_order_record(
        $referencia,
        $userId,
        $cursoId,
        'stripe',
        $sessionId,
        $montoCentavos,
        $moneda,
        $checkoutUrl,
        (string) ($resp['data']['status'] ?? 'open'),
        gmdate('Y-m-d H:i:s', $expiresAtTs)
    );

    json_response([
        'ok'           => true,
        'referencia'   => $referencia,
        'checkout_url' => $checkoutUrl,
    ], 200);
} catch (Throwable $ex) {
    error_log('Error en stripe/create-session.php: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'Error interno al crear la sesión de pago con Stripe.'], 500);
}
