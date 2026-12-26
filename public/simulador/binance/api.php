<?php
declare(strict_types=1);

require __DIR__ . '/../../../src/bootstrap.php';

if (!binance_sim_enabled()) {
    http_response_code(404);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(['status' => 'FAIL', 'errorMessage' => 'Método no permitido.'], 405);
}

$rawBody = file_get_contents('php://input');
$rawBody = $rawBody !== false ? $rawBody : '';
$headersLower = request_headers_lower();
$creds = binance_effective_credentials();

if (!binance_sim_verify_merchant_hmac($headersLower, $rawBody, $creds['api_secret'])) {
    json_response(['status' => 'FAIL', 'code' => '400002', 'errorMessage' => 'Invalid signature'], 401);
}

$ep = isset($_GET['ep']) && is_string($_GET['ep']) ? $_GET['ep'] : '';
$payload = json_decode($rawBody, true);
$payload = is_array($payload) ? $payload : [];

$resp = match ($ep) {
    'create' => binance_sim_create_order($payload),
    'query'  => binance_sim_query_order(
        isset($payload['prepayId']) ? (string) $payload['prepayId'] : null,
        isset($payload['merchantTradeNo']) ? (string) $payload['merchantTradeNo'] : null
    ),
    'certs'  => binance_sim_certificates_response(),
    default  => ['status' => 'FAIL', 'code' => '404', 'errorMessage' => 'Endpoint no encontrado'],
};

json_response($resp, $ep === '' ? 404 : 200);
