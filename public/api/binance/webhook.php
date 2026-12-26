<?php
declare(strict_types=1);

require __DIR__ . '/../../../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(['returnCode' => 'FAIL', 'returnMessage' => 'Método no permitido.'], 405);
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || trim($rawBody) === '') {
    json_response(['returnCode' => 'FAIL', 'returnMessage' => 'Cuerpo vacío.'], 400);
}

try {
    $result = process_binance_webhook_payload(request_headers_lower(), $rawBody);
    json_response($result['body'], (int) $result['http']);
} catch (Throwable $ex) {
    error_log('Error procesando webhook Binance Pay: ' . $ex->getMessage());
    json_response(['returnCode' => 'FAIL', 'returnMessage' => 'Error interno.'], 500);
}
