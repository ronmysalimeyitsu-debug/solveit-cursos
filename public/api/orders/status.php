<?php
declare(strict_types=1);

require __DIR__ . '/../../../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    json_response(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$user = require_auth_json();
$referencia = isset($_GET['orden']) && is_string($_GET['orden']) ? trim($_GET['orden']) : '';
if (preg_match('/^[A-Za-z0-9_-]{8,32}$/', $referencia) !== 1) {
    json_response(['ok' => false, 'error' => 'Referencia de orden inválida.'], 400);
}

$orden = get_order_by_reference($referencia);
if ($orden === null) {
    json_response(['ok' => false, 'error' => 'Orden no encontrada.'], 404);
}
if ((int) $orden['usuario_id'] !== (int) $user['id']) {
    json_response(['ok' => false, 'error' => 'No tienes permiso para consultar esta orden.'], 403);
}

session_write_close();

try {
    $sync = reconcile_order_with_provider($orden);
    json_response([
        'ok'              => true,
        'referencia'      => (string) $orden['referencia'],
        'proveedor'       => (string) $orden['proveedor'],
        'estado'          => (string) $sync['estado'],
        'estado_label'    => order_status_label((string) $sync['estado']),
        'confirmado_pago' => (bool) $sync['confirmado_pago'],
        'cargo_detectado' => (bool) $sync['cargo_detectado'],
        'mensaje'         => (string) $sync['mensaje'],
        'aula_url'        => $sync['confirmado_pago']
            ? '/aula.php?curso=' . rawurlencode((string) $orden['curso_slug'])
            : null,
    ], 200);
} catch (Throwable $ex) {
    error_log('Error en orders/status.php: ' . $ex->getMessage());
    json_response([
        'ok'              => false,
        'referencia'      => (string) $orden['referencia'],
        'estado'          => (string) $orden['estado'],
        'cargo_detectado' => false,
        'error'           => 'No pudimos contactar al proveedor en este momento. No vuelvas a pagar todavía; reintenta en unos segundos.',
    ], 503);
}
