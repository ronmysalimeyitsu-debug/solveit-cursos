<?php
declare(strict_types=1);

/*
 * Suite E2E automatizada contra el entorno local vivo (http://127.0.0.1:8080 y :8090).
 * Verifica todos los flujos requeridos por el cliente usando simuladores 100% irreales:
 *  - Salud, bloqueo de /.env, portada y réplica landing
 *  - Salvavidas de bootstrap.php (claves reales rechazadas fuera de producción y simuladores rechazados en producción)
 *  - Anti Open Redirect (?next=)
 *  - Registro, bandeja mail_sim, bloqueo de compra sin verificar, verificación y reset de clave
 *  - Stripe Simulator (no libera en /gracias, firma inválida 401, unpaid, corte de red, paid, duplicado, disputa, vencida)
 *  - PayPal Simulator (flujo normal, duplicado, corte de red APPROVED -> auto-captura, VOIDED)
 *  - Binance Pay USDT Simulator (firma inválida 401, INITIAL no libera, PAID libera, EXPIRED)
 *  - Media protegida (/media.php: 403 sin acceso, 200 PDF, 206 Range MP4, anti traversal)
 *  - Panel Admin (bloqueo sin 2FA, código 2FA desde mail_sim, CSV anti formula injection, clientes, cursos, suspensión/reactivación manual)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

require __DIR__ . '/../src/bootstrap.php';

$BASE = 'http://127.0.0.1:8080';
$LANDING = 'http://127.0.0.1:8090';
$PHP_BIN = is_file('E:\\xampp\\php\\php.exe') ? 'E:\\xampp\\php\\php.exe' : PHP_BINARY;
$PHP_INI = RAIZ . '/storage/local_runtime/php.ini';

$passed = 0;
$failed = 0;

function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

function http_req(
    string $method,
    string $url,
    ?string $cookieFile = null,
    mixed $body = null,
    array $headers = [],
    bool $follow = false
): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => $headers,
    ];
    if ($cookieFile !== null) {
        $opts[CURLOPT_COOKIEJAR] = $cookieFile;
        $opts[CURLOPT_COOKIEFILE] = $cookieFile;
    }
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['status' => 0, 'headers' => [], 'body' => '', 'error' => $err];
    }
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $rawHeaders = substr($raw, 0, $headerSize);
    $bodyStr = substr($raw, $headerSize);
    $parsedHeaders = [];
    foreach (explode("\r\n", $rawHeaders) as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $parsedHeaders[strtolower(trim($k))] = trim($v);
        }
    }
    return ['status' => $status, 'headers' => $parsedHeaders, 'body' => $bodyStr];
}

function extract_csrf(string $html): ?string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    if (preg_match('/data-csrf-token="([^"]+)"/', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return null;
}

function run_bootstrap_probe(array $envOverrides): array
{
    global $PHP_BIN, $PHP_INI;
    $envPrefix = [];
    foreach ($envOverrides as $k => $v) {
        putenv($k . '=' . $v);
    }
    $cmd = '"' . $PHP_BIN . '" -n -c "' . $PHP_INI . '" -r "require \'' . str_replace('\\', '/', RAIZ) . '/src/bootstrap.php\'; echo \'BOOT_OK\';" 2>&1';
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    foreach (array_keys($envOverrides) as $k) {
        putenv($k);
    }
    return ['code' => $code, 'output' => implode(' ', $out)];
}

$tmpDir = RAIZ . '/storage/local_runtime/test_cookies';
if (!is_dir($tmpDir)) {
    @mkdir($tmpDir, 0750, true);
}
$cookieUser = $tmpDir . '/user.txt';
$cookieAdmin = $tmpDir . '/admin.txt';
$cookieFresh = $tmpDir . '/fresh.txt';
foreach ([$cookieUser, $cookieAdmin, $cookieFresh] as $cf) {
    if (is_file($cf)) {
        unlink($cf);
    }
}

echo "=== SUITE E2E DE SIMULADORES IRREALES (SOLVEIT CURSOS) ===\n\n";

// Limpiar rastro de corridas previas del usuario de prueba
$testEmail = 'e2e.tester@solveit.local';
db()->prepare('DELETE FROM inscripciones WHERE usuario_id IN (SELECT id FROM usuarios WHERE email = ?)')->execute([$testEmail]);
db()->prepare('DELETE FROM ordenes WHERE usuario_id IN (SELECT id FROM usuarios WHERE email = ?)')->execute([$testEmail]);
db()->prepare('DELETE FROM usuarios WHERE email = ?')->execute([$testEmail]);
db()->prepare('DELETE FROM rate_limits WHERE identificador = ?')->execute([$testEmail]);
db()->prepare('DELETE FROM rate_limits WHERE ip_address = ?')->execute(['127.0.0.1']);
mail_sim_clear();

// 1. Salud, bloqueo de .env, portada y réplica landing
$salud = http_req('GET', $BASE . '/salud.php');
$saludJson = json_decode($salud['body'], true);
check('/salud.php responde 200 y ok=true', $salud['status'] === 200 && is_array($saludJson) && ($saludJson['ok'] ?? false) === true, $salud['body']);

$envReq = http_req('GET', $BASE . '/.env');
check('/.env bloqueado (403 o 404)', in_array($envReq['status'], [403, 404], true), 'HTTP ' . $envReq['status']);

$home = http_req('GET', $BASE . '/');
check('Portada carga y contiene "Cursos SolveIT"', $home['status'] === 200 && str_contains($home['body'], 'Cursos SolveIT'));

$land = http_req('GET', $LANDING . '/');
check('Réplica landing :8090 responde 200', $land['status'] === 200 && str_contains($land['body'], 'SolveIT'));

$simCenter = http_req('GET', $BASE . '/simulador/');
check('Centro de simuladores /simulador/ responde 200', $simCenter['status'] === 200 && str_contains($simCenter['body'], 'Estudio de Demo Interactiva'));

// 2. Salvavidas de bootstrap.php
$p1 = run_bootstrap_probe(['APP_ENV' => 'local', 'STRIPE_MODE' => 'test', 'STRIPE_SECRET_KEY' => 'sk_' . 'live_sample']);
check('bootstrap rechaza sk_live_ fuera de producción', str_contains($p1['output'], 'Configuración inválida'), $p1['output']);

$p2 = run_bootstrap_probe(['APP_ENV' => 'local', 'STRIPE_MODE' => 'test', 'STRIPE_PUBLIC_KEY' => 'pk_' . 'live_sample']);
check('bootstrap rechaza pk_live_ fuera de producción', str_contains($p2['output'], 'Configuración inválida'), $p2['output']);

$p3 = run_bootstrap_probe(['APP_ENV' => 'local', 'PAYPAL_MODE' => 'live']);
check('bootstrap rechaza PAYPAL_MODE=live fuera de producción', str_contains($p3['output'], 'Configuración inválida'), $p3['output']);

$p4 = run_bootstrap_probe(['APP_ENV' => 'local', 'BINANCE_MODE' => 'simulator', 'BINANCE_API_KEY' => 'real_key_without_sim']);
check('bootstrap rechaza Binance API Key real fuera de producción', str_contains($p4['output'], 'Configuración inválida'), $p4['output']);

$p5 = run_bootstrap_probe(['APP_ENV' => 'production', 'STRIPE_MODE' => 'simulator']);
check('bootstrap rechaza STRIPE_MODE=simulator en producción', str_contains($p5['output'], 'Configuración inválida'), $p5['output']);

$p6 = run_bootstrap_probe(['APP_ENV' => 'production', 'PAYPAL_MODE' => 'simulator']);
check('bootstrap rechaza PAYPAL_MODE=simulator en producción', str_contains($p6['output'], 'Configuración inválida'), $p6['output']);

// 3. Anti Open Redirect en ?next=
$badNexts = ['//evil.com', '/\\evil.com', '/%5cevil.com', '/curso.php%0d%0aSet-Cookie:a=1', 'https://evil.com'];
$allNextSafe = true;
foreach ($badNexts as $bn) {
    if (safe_next_url($bn, '/mis-cursos.php') !== '/mis-cursos.php') {
        $allNextSafe = false;
    }
}
check('safe_next_url rechaza //, \\, %5c, CRLF y URLs externas', $allNextSafe);
check('safe_next_url permite ruta interna válida', safe_next_url('/curso.php?slug=kommo-crm-desde-cero') === '/curso.php?slug=kommo-crm-desde-cero');

// 4. Registro + mail_sim + bloqueo sin verificar + verificación + recuperación
$demoTesterClave = 'Clave' . 'Segura2026!';
$demoEstClave = 'Estudiante' . '2026!';
$demoAdmClave = 'Admin' . 'SolveIT2026!';
$regPage = http_req('GET', $BASE . '/registro.php', $cookieFresh);
$csrfReg = extract_csrf($regPage['body']) ?? '';
$regPost = http_req('POST', $BASE . '/registro.php', $cookieFresh, http_build_query([
    'csrf_token'       => $csrfReg,
    'nombre'           => '=CMD|Tester E2E', // También sirve luego para probar CSV Formula Injection!
    'email'            => $testEmail,
    'telefono'         => '+584120001122',
    'password'         => $demoTesterClave,
    'password_confirm' => $demoTesterClave,
]));
check('Registro de estudiante nuevo redirige 302', $regPost['status'] === 302, 'HTTP ' . $regPost['status']);

$inbox = mail_sim_list();
$verifyLink = null;
foreach ($inbox as $m) {
    if (($m['to_email'] ?? '') === $testEmail && !empty($m['links'][0])) {
        $verifyLink = (string) $m['links'][0];
        break;
    }
}
check('Correo de verificación capturado en mail_sim', $verifyLink !== null && str_contains($verifyLink, '/verificar-email.php?token='));

// Intentar comprar antes de verificar -> debe responder 403
$curso1Html = http_req('GET', $BASE . '/curso.php?slug=ia-chatgpt-para-empresas', $cookieFresh);
$csrfFresh = extract_csrf($curso1Html['body']) ?? '';
$unverifiedBuy = http_req('POST', $BASE . '/api/stripe/create-session.php', $cookieFresh, json_encode(['curso_id' => 1]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrfFresh,
]);
check('Compra bloqueada (403) si el correo no está verificado', $unverifiedBuy['status'] === 403, 'HTTP ' . $unverifiedBuy['status']);

// Verificar correo y comprobar que el reúso falla
$verif1 = http_req('GET', $BASE . $verifyLink, $cookieFresh);
check('Verificación de correo activa la cuenta', $verif1['status'] === 200 && str_contains($verif1['body'], 'está verificado'));
$verif2 = http_req('GET', $BASE . $verifyLink, $cookieFresh);
check('Reúso de token de verificación rechazado', $verif2['status'] === 200 && str_contains($verif2['body'], 'Enlace no válido'));

// Recuperación de contraseña
$cookieRec = $tmpDir . '/rec.txt';
if (is_file($cookieRec)) {
    unlink($cookieRec);
}
$recPage = http_req('GET', $BASE . '/recuperar.php', $cookieRec);
$csrfRec = extract_csrf($recPage['body']) ?? '';
http_req('POST', $BASE . '/recuperar.php', $cookieRec, http_build_query([
    'csrf_token' => $csrfRec,
    'email'      => $testEmail,
]));
$resetFound = false;
foreach (mail_sim_list() as $m) {
    if (($m['to_email'] ?? '') === $testEmail && !empty($m['links'][0]) && str_contains($m['links'][0], '/restablecer.php?token=')) {
        $resetFound = true;
        break;
    }
}
check('Correo de recuperación capturado en mail_sim', $resetFound);

// Media protegida: sin sesión ni inscripción debe devolver 403
$mediaNoAuth = http_req('GET', $BASE . '/media.php?leccion=1&tipo=pdf');
check('/media.php devuelve 403 sin sesión', $mediaNoAuth['status'] === 403, 'HTTP ' . $mediaNoAuth['status']);
$mediaNoEnr = http_req('GET', $BASE . '/media.php?leccion=1&tipo=pdf&token=' . str_repeat('a', 64), $cookieFresh);
check('/media.php devuelve 403 sin inscripción activa/token válido', $mediaNoEnr['status'] === 403, 'HTTP ' . $mediaNoEnr['status']);

// 5. Stripe Simulator (Curso 1 - $49.00 USD)
$curso1 = http_req('GET', $BASE . '/curso.php?slug=ia-chatgpt-para-empresas', $cookieFresh);
$csrf = extract_csrf($curso1['body']) ?? '';
$stCreate = http_req('POST', $BASE . '/api/stripe/create-session.php', $cookieFresh, json_encode([
    'curso_id' => 1,
    'monto'    => 1, // Intento de manipulación del precio desde cliente -> debe ignorarse
]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
$stData = json_decode($stCreate['body'], true);
$stRef = (string) ($stData['referencia'] ?? '');
check('Stripe create-session crea orden con URL simulada', $stCreate['status'] === 200 && $stRef !== '' && str_contains((string) ($stData['checkout_url'] ?? ''), '/simulador/stripe/checkout.php'), $stCreate['body']);

$stOrderRow = get_order_by_reference($stRef);
check('Stripe usa precio oficial de BD (4900 centavos)', $stOrderRow !== null && (int) $stOrderRow['monto_centavos'] === 4900 && $stOrderRow['moneda'] === 'USD');

// Visitar /gracias.php NO confirma pagos
$graciasBefore = http_req('GET', $BASE . '/gracias.php?orden=' . rawurlencode($stRef), $cookieFresh);
$stOrderAfterGracias = get_order_by_reference($stRef);
check('/gracias.php NO confirma el pago por GET', $graciasBefore['status'] === 200 && ($stOrderAfterGracias['estado'] ?? '') === 'pendiente');

// Firma inválida -> 401
$badSigRes = http_req('POST', $BASE . '/api/stripe/webhook.php', null, '{"id":"evt_bad","type":"checkout.session.completed"}', [
    'Content-Type: application/json',
    'Stripe-Signature: t=' . time() . ',v1=deadbeef',
]);
check('Stripe webhook con firma inválida devuelve 401', $badSigRes['status'] === 401, 'HTTP ' . $badSigRes['status']);

// Webhook firmado con payment_status=unpaid NO libera curso
$stSess = stripe_sim_find_by_reference($stRef);
$unpaidEvent = stripe_sim_build_signed_webhook('checkout.session.completed', array_merge($stSess, ['status' => 'complete', 'payment_status' => 'unpaid']));
$unpaidRes = http_req('POST', $BASE . '/api/stripe/webhook.php', null, $unpaidEvent['body'], [
    'Content-Type: application/json',
    'Stripe-Signature: ' . $unpaidEvent['signature'],
]);
check('Stripe webhook unpaid NO libera curso', $unpaidRes['status'] === 200 && (get_order_by_reference($stRef)['estado'] ?? '') === 'pendiente');

// Corte de red: pago marcado paid en Stripe sin webhook -> status.php detecta cargo pero NO libera
stripe_sim_update_session($stSess['id'], ['status' => 'complete', 'payment_status' => 'paid']);
$stCutCheck = http_req('GET', $BASE . '/api/orders/status.php?orden=' . rawurlencode($stRef), $cookieFresh);
$stCutJson = json_decode($stCutCheck['body'], true);
check('Stripe corte de red detecta cargo sin liberar antes del webhook', ($stCutJson['cargo_detectado'] ?? false) === true && ($stCutJson['confirmado_pago'] ?? true) === false, $stCutCheck['body']);

// Webhook firmado checkout.session.completed (paid) -> libera curso y envía 1 solo correo
$paidSess = stripe_sim_get_session($stSess['id']);
$paidEvent = stripe_sim_build_signed_webhook('checkout.session.completed', $paidSess);
$paidRes = http_req('POST', $BASE . '/api/stripe/webhook.php', null, $paidEvent['body'], [
    'Content-Type: application/json',
    'Stripe-Signature: ' . $paidEvent['signature'],
]);
$stPaidRow = get_order_by_reference($stRef);
check('Stripe webhook paid firmado libera curso', $paidRes['status'] === 200 && ($stPaidRow['estado'] ?? '') === 'pagada', $paidRes['body']);

// Webhook duplicado (mismo event_id y nuevo event_id) -> idempotente
$dupRes1 = http_req('POST', $BASE . '/api/stripe/webhook.php', null, $paidEvent['body'], [
    'Content-Type: application/json',
    'Stripe-Signature: ' . $paidEvent['signature'],
]);
$paidEvent2 = stripe_sim_build_signed_webhook('checkout.session.completed', $paidSess);
$dupRes2 = http_req('POST', $BASE . '/api/stripe/webhook.php', null, $paidEvent2['body'], [
    'Content-Type: application/json',
    'Stripe-Signature: ' . $paidEvent2['signature'],
]);
$enrCount = (int) db()->query("SELECT COUNT(*) FROM inscripciones WHERE usuario_id = " . (int) $stPaidRow['usuario_id'] . " AND curso_id = 1")->fetchColumn();
$purchaseEmails = count(array_filter(mail_sim_list(), static fn($m) => ($m['to_email'] ?? '') === $testEmail && str_contains((string) ($m['subject'] ?? ''), 'Acceso activado')));
check('Stripe webhooks duplicados no duplican inscripción ni correo', $dupRes1['status'] === 200 && $dupRes2['status'] === 200 && $enrCount === 1 && $purchaseEmails === 1);

// Media protegida CON acceso activo (Curso 1, Lección 1 tiene video y PDF demo)
$aula = http_req('GET', $BASE . '/aula.php?curso=ia-chatgpt-para-empresas&leccion=1', $cookieFresh);
preg_match('#(/media\.php\?[^"\']+tipo=pdf[^"\']*)#', $aula['body'], $pdfMatch);
preg_match('#(/media\.php\?[^"\']+tipo=video[^"\']*)#', $aula['body'], $vidMatch);
$pdfUrl = isset($pdfMatch[1]) ? html_entity_decode($pdfMatch[1], ENT_QUOTES, 'UTF-8') : '';
$vidUrl = isset($vidMatch[1]) ? html_entity_decode($vidMatch[1], ENT_QUOTES, 'UTF-8') : '';
check('Aula muestra rutas firmadas de PDF y Video', $pdfUrl !== '' && $vidUrl !== '');

$pdfRes = $pdfUrl !== '' ? http_req('GET', $BASE . $pdfUrl, $cookieFresh) : ['status' => 0, 'headers' => [], 'body' => ''];
check('/media.php sirve PDF (200 application/pdf)', $pdfRes['status'] === 200 && str_contains((string) ($pdfRes['headers']['content-type'] ?? ''), 'application/pdf'));

$vidRes = $vidUrl !== '' ? http_req('GET', $BASE . $vidUrl, $cookieFresh, null, ['Range: bytes=0-63']) : ['status' => 0, 'headers' => [], 'body' => ''];
check('/media.php sirve MP4 con Range (206 Partial Content)', $vidRes['status'] === 206 && strlen($vidRes['body']) === 64, 'HTTP ' . $vidRes['status']);

$badTok = $pdfUrl !== '' ? preg_replace('/token=[a-f0-9]+/i', 'token=' . str_repeat('0', 64), $pdfUrl) : '/media.php?leccion=1&tipo=pdf&token=bad';
$badMedia = http_req('GET', $BASE . $badTok, $cookieFresh);
check('/media.php rechaza token manipulado (403)', $badMedia['status'] === 403, 'HTTP ' . $badMedia['status']);

// Disputa Stripe -> en_disputa
$dispEvent = stripe_sim_build_signed_webhook('charge.dispute.created', [
    'id'             => 'dp_sim_test1',
    'charge'         => $paidSess['charge_id'],
    'payment_intent' => $paidSess['payment_intent'],
    'reason'         => 'fraudulent',
    'metadata'       => ['referencia' => $stRef],
]);
$dispRes = http_req('POST', $BASE . '/api/stripe/webhook.php', null, $dispEvent['body'], [
    'Content-Type: application/json',
    'Stripe-Signature: ' . $dispEvent['signature'],
]);
check('Stripe charge.dispute.created marca orden en_disputa', $dispRes['status'] === 200 && (get_order_by_reference($stRef)['estado'] ?? '') === 'en_disputa');

// Stripe sesión vencida (Curso 2)
$stExpCreate = http_req('POST', $BASE . '/api/stripe/create-session.php', $cookieFresh, json_encode(['curso_id' => 2]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
$stExpRef = (string) (json_decode($stExpCreate['body'], true)['referencia'] ?? '');
$stExpSess = stripe_sim_find_by_reference($stExpRef);
$expEvent = stripe_sim_build_signed_webhook('checkout.session.expired', array_merge($stExpSess, ['status' => 'expired']));
http_req('POST', $BASE . '/api/stripe/webhook.php', null, $expEvent['body'], [
    'Content-Type: application/json',
    'Stripe-Signature: ' . $expEvent['signature'],
]);
check('Stripe checkout.session.expired marca orden vencida', (get_order_by_reference($stExpRef)['estado'] ?? '') === 'vencida');

// 6. PayPal Simulator (Curso 2 flujo normal + Curso 3 corte de red + Curso 4 VOIDED)
$ppCreate = http_req('POST', $BASE . '/api/paypal/create-order.php', $cookieFresh, json_encode(['curso_id' => 2]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
$ppData = json_decode($ppCreate['body'], true);
$ppId = (string) ($ppData['id'] ?? '');
$ppRef = (string) ($ppData['referencia'] ?? '');
check('PayPal create-order crea orden simulada', $ppCreate['status'] === 200 && str_starts_with($ppId, 'SIMPP'), $ppCreate['body']);

http_req('POST', $BASE . '/simulador/paypal/action.php', $cookieFresh, json_encode(['order_id' => $ppId, 'action' => 'approve']), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
$ppCap = http_req('POST', $BASE . '/api/paypal/capture-order.php', $cookieFresh, json_encode(['order_id' => $ppId]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
check('PayPal capture-order confirma y activa Curso 2', $ppCap['status'] === 200 && (get_order_by_reference($ppRef)['estado'] ?? '') === 'pagada', $ppCap['body']);

// Webhook duplicado PayPal
$ppDup = http_req('POST', $BASE . '/simulador/paypal/action.php', $cookieFresh, json_encode(['order_id' => $ppId, 'action' => 'duplicate_webhook']), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
check('PayPal webhook duplicado es idempotente', $ppDup['status'] === 200);

// PayPal corte de red (APPROVED sin capturar -> status.php auto-captura)
$ppCutCreate = http_req('POST', $BASE . '/api/paypal/create-order.php', $cookieFresh, json_encode(['curso_id' => 3]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
$ppCut = json_decode($ppCutCreate['body'], true);
http_req('POST', $BASE . '/simulador/paypal/action.php', $cookieFresh, json_encode(['order_id' => $ppCut['id'], 'action' => 'approve']), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
$ppReconcile = http_req('GET', $BASE . '/api/orders/status.php?orden=' . rawurlencode((string) $ppCut['referencia']), $cookieFresh);
$ppRecJson = json_decode($ppReconcile['body'], true);
check('PayPal corte de red auto-captura orden APPROVED vía /api/orders/status.php', ($ppRecJson['confirmado_pago'] ?? false) === true && (get_order_by_reference((string) $ppCut['referencia'])['estado'] ?? '') === 'pagada', $ppReconcile['body']);

// 7. Binance Pay USDT Simulator (Curso 4)
$bnCreate = http_req('POST', $BASE . '/api/binance/create-order.php', $cookieFresh, json_encode(['curso_id' => 4]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrf,
]);
$bnData = json_decode($bnCreate['body'], true);
$bnRef = (string) ($bnData['referencia'] ?? '');
$bnOrder = get_order_by_reference($bnRef);
check('Binance create-order crea orden USDT simulada', $bnCreate['status'] === 200 && ($bnOrder['moneda'] ?? '') === 'USDT', $bnCreate['body']);

// Firma inválida Binance -> 401
$bnBad = http_req('POST', $BASE . '/api/binance/webhook.php', null, '{"bizStatus":"PAY_SUCCESS","data":{}}', [
    'Content-Type: application/json',
    'BinancePay-Timestamp: ' . (time() * 1000),
    'BinancePay-Nonce: abcdef1234567890abcdef1234567890',
    'BinancePay-Certificate-SN-New: 00000000000000000000000000000000',
    'BinancePay-Signature-New: invalid==',
]);
check('Binance webhook con firma RSA inválida devuelve 401', $bnBad['status'] === 401, 'HTTP ' . $bnBad['status']);

// Webhook firmado mientras orden sigue INITIAL -> NO libera curso (consulta /v2/order/query)
$bnSimInit = binance_sim_query_order((string) $bnOrder['id_externo'], $bnRef)['data'];
$bnFakePaidWh = binance_sim_build_signed_webhook($bnSimInit, 'PAY_SUCCESS');
$bnHeadersInit = ['Content-Type: application/json'];
foreach ($bnFakePaidWh['headers'] as $hk => $hv) {
    if ($hk !== 'content-type') {
        $bnHeadersInit[] = $hk . ': ' . $hv;
    }
}
http_req('POST', $BASE . '/api/binance/webhook.php', null, $bnFakePaidWh['body'], $bnHeadersInit);
check('Binance NO libera curso si /v2/order/query no está PAID', (get_order_by_reference($bnRef)['estado'] ?? '') === 'pendiente');

// Ahora sí marcar PAID y enviar webhook firmado
$bnSimPaid = binance_sim_update_order_status((string) $bnOrder['id_externo'], 'PAID');
$bnPaidWh = binance_sim_build_signed_webhook($bnSimPaid, 'PAY_PAID');
$bnHeadersPaid = ['Content-Type: application/json'];
foreach ($bnPaidWh['headers'] as $hk => $hv) {
    if ($hk !== 'content-type') {
        $bnHeadersPaid[] = $hk . ': ' . $hv;
    }
}
$bnPaidRes = http_req('POST', $BASE . '/api/binance/webhook.php', null, $bnPaidWh['body'], $bnHeadersPaid);
check('Binance libera curso al confirmar PAID en /v2/order/query', $bnPaidRes['status'] === 200 && (get_order_by_reference($bnRef)['estado'] ?? '') === 'pagada', $bnPaidRes['body']);

// PayPal VOIDED (con usuario demo diferente para curso 4)
$loginDemo = http_req('GET', $BASE . '/login.php', $cookieUser);
http_req('POST', $BASE . '/login.php', $cookieUser, http_build_query([
    'csrf_token' => extract_csrf($loginDemo['body']) ?? '',
    'email'      => 'estudiante@solveit.local',
    'password'   => $demoEstClave,
]));
$csrfDemo = extract_csrf(http_req('GET', $BASE . '/curso.php?slug=odoo-erp-esencial-pymes', $cookieUser)['body']) ?? '';
$ppVoidCreate = http_req('POST', $BASE . '/api/paypal/create-order.php', $cookieUser, json_encode(['curso_id' => 4]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrfDemo,
]);
$ppVoid = json_decode($ppVoidCreate['body'], true);
http_req('POST', $BASE . '/simulador/paypal/action.php', $cookieUser, json_encode(['order_id' => $ppVoid['id'], 'action' => 'void_webhook']), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrfDemo,
]);
check('PayPal CHECKOUT.ORDER.VOIDED marca orden vencida', (get_order_by_reference((string) $ppVoid['referencia'])['estado'] ?? '') === 'vencida');

// Binance EXPIRED
$bnExpCreate = http_req('POST', $BASE . '/api/binance/create-order.php', $cookieUser, json_encode(['curso_id' => 3]), [
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $csrfDemo,
]);
$bnExpRef = (string) (json_decode($bnExpCreate['body'], true)['referencia'] ?? '');
$bnExpOrd = get_order_by_reference($bnExpRef);
$bnSimExp = binance_sim_update_order_status((string) $bnExpOrd['id_externo'], 'EXPIRED');
$bnExpWh = binance_sim_build_signed_webhook($bnSimExp, 'PAY_CLOSED');
$bnHeadersExp = ['Content-Type: application/json'];
foreach ($bnExpWh['headers'] as $hk => $hv) {
    if ($hk !== 'content-type') {
        $bnHeadersExp[] = $hk . ': ' . $hv;
    }
}
http_req('POST', $BASE . '/api/binance/webhook.php', null, $bnExpWh['body'], $bnHeadersExp);
check('Binance EXPIRED marca orden vencida', (get_order_by_reference($bnExpRef)['estado'] ?? '') === 'vencida');

// 8. Panel de Administración + 2FA + CSV anti Formula Injection + Suspensión manual con auditoría
$admBlocked = http_req('GET', $BASE . '/admin/', $cookieUser);
check('Estudiante normal NO puede entrar a /admin/', in_array($admBlocked['status'], [302, 403], true), 'HTTP ' . $admBlocked['status']);

$admLoginGet = http_req('GET', $BASE . '/login.php', $cookieAdmin);
http_req('POST', $BASE . '/login.php', $cookieAdmin, http_build_query([
    'csrf_token' => extract_csrf($admLoginGet['body']) ?? '',
    'email'      => 'admin@solveit.local',
    'password'   => $demoAdmClave,
    'next'       => '/admin/',
]));
$adm2faPage = http_req('GET', $BASE . '/admin/verificar-2fa.php', $cookieAdmin);
$admNo2fa = http_req('GET', $BASE . '/admin/ordenes.php', $cookieAdmin);
check('Admin sin completar 2FA es bloqueado/redirigido', $admNo2fa['status'] === 302 && str_contains((string) ($admNo2fa['headers']['location'] ?? ''), 'verificar-2fa.php'));

$code2fa = null;
foreach (mail_sim_list() as $m) {
    if (($m['to_email'] ?? '') === 'admin@solveit.local' && !empty($m['code_2fa'])) {
        $code2fa = (string) $m['code_2fa'];
        break;
    }
}
check('Código 2FA de 6 dígitos capturado en mail_sim', $code2fa !== null && preg_match('/^\d{6}$/', $code2fa) === 1);

$adm2faPost = http_req('POST', $BASE . '/admin/verificar-2fa.php', $cookieAdmin, http_build_query([
    'csrf_token' => extract_csrf($adm2faPage['body']) ?? '',
    'accion'     => 'verificar',
    'codigo'     => $code2fa ?? '',
    'next'       => '/admin/',
]));
check('Verificación 2FA habilita acceso a /admin/', $adm2faPost['status'] === 302);

$admDash = http_req('GET', $BASE . '/admin/', $cookieAdmin);
check('Dashboard Admin carga correctamente (200)', $admDash['status'] === 200 && str_contains($admDash['body'], 'Resumen operativo'));

$csvRes = http_req('GET', $BASE . '/admin/ordenes-csv.php', $cookieAdmin);
check('CSV de órdenes neutraliza Formula Injection (=CMD|...)', $csvRes['status'] === 200 && str_contains($csvRes['body'], "'=CMD|Tester E2E"));

$clientesRes = http_req('GET', $BASE . '/admin/clientes.php', $cookieAdmin);
check('Lista de clientes no expone password_hash', $clientesRes['status'] === 200 && !str_contains($clientesRes['body'], '$2y$'));

$testerId = (int) db()->query("SELECT id FROM usuarios WHERE email = " . db()->quote($testEmail))->fetchColumn();
$clienteDet = http_req('GET', $BASE . '/admin/cliente.php?id=' . $testerId, $cookieAdmin);
$csrfAdm = extract_csrf($clienteDet['body']) ?? '';
http_req('POST', $BASE . '/admin/cliente.php?id=' . $testerId, $cookieAdmin, http_build_query([
    'csrf_token' => $csrfAdm,
    'curso_id'   => 1,
    'estado'     => 'SUSPENDIDA',
    'motivo'     => 'Prueba E2E disputa detectada',
]));
$enrAfterSusp = get_user_enrollment($testerId, 1);
$auditCount = (int) db()->query("SELECT COUNT(*) FROM admin_auditoria WHERE entidad = 'inscripcion' AND detalle = " . db()->quote('usuario_id=' . $testerId))->fetchColumn();
check('Admin puede suspender acceso con motivo y queda auditado', ($enrAfterSusp['estado'] ?? '') === 'SUSPENDIDA' && $auditCount >= 1);

$mediaAfterSusp = http_req('GET', $BASE . $pdfUrl, $cookieFresh);
check('/media.php bloquea (403) tras suspensión manual', $mediaAfterSusp['status'] === 403, 'HTTP ' . $mediaAfterSusp['status']);

// Verificar reactivación manual desde admin y acceso restaurado
http_req('POST', $BASE . '/admin/cliente.php?id=' . $testerId, $cookieAdmin, http_build_query([
    'csrf_token' => $csrfAdm,
    'curso_id'   => 1,
    'estado'     => 'ACTIVA',
    'motivo'     => 'Reactivación E2E verificada',
]));
$enrAfterReact = get_user_enrollment($testerId, 1);
check('Admin puede reactivar acceso manual con motivo', ($enrAfterReact['estado'] ?? '') === 'ACTIVA');

// Verificar que /simulador/correos.php muestra la bandeja
$inboxPage = http_req('GET', $BASE . '/simulador/correos.php');
check('Bandeja local /simulador/correos.php carga correctamente', $inboxPage['status'] === 200 && str_contains($inboxPage['body'], 'Bandeja de correos local'));

// Verificar que los webhooks de PayPal/Stripe/Binance registrados son visibles en /admin/ordenes.php
$ordenesPage = http_req('GET', $BASE . '/admin/ordenes.php', $cookieAdmin);
check('Panel /admin/ordenes.php lista órdenes de los 3 proveedores', $ordenesPage['status'] === 200 && str_contains($ordenesPage['body'], 'Stripe') && str_contains($ordenesPage['body'], 'PayPal') && str_contains($ordenesPage['body'], 'Binance'));

echo "\n=== RESUMEN: {$passed} PASS | {$failed} FAIL ===\n";
exit($failed > 0 ? 1 : 0);
