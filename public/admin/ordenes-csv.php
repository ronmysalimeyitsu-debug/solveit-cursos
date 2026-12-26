<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

$admin = require_admin();

$filters = [
    'desde'    => isset($_GET['desde']) && is_string($_GET['desde']) ? trim($_GET['desde']) : '',
    'hasta'    => isset($_GET['hasta']) && is_string($_GET['hasta']) ? trim($_GET['hasta']) : '',
    'estado'   => isset($_GET['estado']) && is_string($_GET['estado']) ? trim($_GET['estado']) : '',
    'metodo'   => isset($_GET['metodo']) && is_string($_GET['metodo']) ? trim($_GET['metodo']) : '',
    'curso_id' => isset($_GET['curso_id']) && is_string($_GET['curso_id']) ? trim($_GET['curso_id']) : '',
];

$ordenes = admin_query_orders($filters, 2000);
admin_log((int) $admin['id'], 'ordenes_exportadas_csv', 'orden', null, 'Exportación CSV (' . count($ordenes) . ' filas)');

$filename = 'ordenes-solveit-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'w');
// BOM UTF-8 para compatibilidad directa con Excel
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, [
    'Referencia', 'Fecha', 'Cliente', 'Correo', 'Teléfono',
    'Curso', 'Método', 'ID Externo', 'ID Transacción', 'Monto', 'Moneda', 'Estado', 'Pagada At',
]);

foreach ($ordenes as $ord) {
    fputcsv($out, [
        csv_safe_cell((string) $ord['referencia']),
        csv_safe_cell((string) $ord['created_at']),
        csv_safe_cell((string) $ord['cliente_nombre']),
        csv_safe_cell((string) $ord['cliente_email']),
        csv_safe_cell((string) ($ord['cliente_telefono'] ?? '')),
        csv_safe_cell((string) $ord['curso_titulo']),
        csv_safe_cell((string) $ord['proveedor']),
        csv_safe_cell((string) $ord['id_externo']),
        csv_safe_cell((string) ($ord['transaccion_externa_id'] ?? '')),
        centavos_to_decimal((int) $ord['monto_centavos']),
        csv_safe_cell((string) $ord['moneda']),
        csv_safe_cell((string) $ord['estado']),
        csv_safe_cell((string) ($ord['pagada_at'] ?? '')),
    ]);
}
fclose($out);
exit;
