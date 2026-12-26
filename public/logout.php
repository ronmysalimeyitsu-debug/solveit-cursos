<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}

$csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
if (!csrf_verify($csrf)) {
    http_response_code(403);
    exit('Token CSRF inválido.');
}

logout_user();
flash_set('info', 'Sesión cerrada correctamente.');
redirect('/');
