<?php
declare(strict_types=1);

require __DIR__ . '/../../../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || trim($rawBody) === '') {
    json_response(['ok' => false, 'error' => 'Cuerpo vacío.'], 400);
}

$headersLower = request_headers_lower();
$sigHeader = (string) ($headersLower['stripe-signature'] ?? '');

try {
    $result = process_stripe_webhook_payload($sigHeader, $rawBody);
    json_response($result['body'], (int) $result['http']);
} catch (Throwable $ex) {
    error_log('Error verificando/procesando webhook Stripe: ' . $ex->getMessage());
    json_response(['ok' => false, 'error' => 'Error interno procesando el evento de Stripe.'], 500);
}
