<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$slug = isset($_GET['slug']) && is_string($_GET['slug']) ? trim($_GET['slug']) : '';
$curso = $slug !== '' ? get_course_by_slug($slug) : null;

if ($curso === null) {
    http_response_code(404);
    $pageTitle = 'Curso no encontrado | Cursos SolveIT';
    $activeNav = 'cursos';
    require RAIZ . '/templates/header.php';
    ?>
    <section class="section">
      <div class="container">
        <div class="empty-featured-card">
          <div class="empty-featured-inner">
            <div class="empty-pill">404</div>
            <h2>No encontramos este curso</h2>
            <p>El curso que buscas no está disponible o el enlace es incorrecto.</p>
            <a href="/" class="btn btn-cyan">Volver al catálogo</a>
          </div>
        </div>
      </div>
    </section>
    <?php
    require RAIZ . '/templates/footer.php';
    exit;
}

$user = current_user();
$modulos = get_course_syllabus((int) $curso['id']);
$inscripcion = $user !== null ? get_user_enrollment((int) $user['id'], (int) $curso['id']) : null;
$tieneAccesoActivo = $inscripcion !== null && $inscripcion['estado'] === 'ACTIVA';
$inscripcionSuspendida = $inscripcion !== null && $inscripcion['estado'] === 'SUSPENDIDA';
$correoVerificado = $user !== null && $user['email_verificado_at'] !== null;
$cancelado = isset($_GET['cancelado']) && is_string($_GET['cancelado']) ? $_GET['cancelado'] : '';

$beneficios = array_values(array_filter(array_map(
    'trim',
    explode("\n", str_replace(["\r\n", "\r"], "\n", (string) ($curso['beneficios'] ?? '')))
), static fn(string $l): bool => $l !== ''));

$totalLecciones = 0;
foreach ($modulos as $mod) {
    $totalLecciones += count($mod['lecciones']);
}

$precioUsd = format_price((int) $curso['precio_centavos'], 'USD');
$precioUsdt = format_price((int) $curso['precio_centavos'], 'USDT');

$mostrarCheckout = ($user !== null && !$tieneAccesoActivo && $correoVerificado);
$paypalListo = paypal_is_configured();
$stripeListo = stripe_is_configured();
$binanceListo = binance_is_configured();
$ultimaOrden = ($user !== null && !$tieneAccesoActivo)
    ? get_latest_user_order_for_course((int) $user['id'], (int) $curso['id'])
    : null;

$pageTitle = (string) $curso['titulo'] . ' | Cursos SolveIT';
$pageDescription = (string) $curso['subtitulo'];
$activeNav = 'cursos';
$allowPayPalCsp = ($mostrarCheckout && $paypalListo && !paypal_sim_enabled());

$extraScripts = '';
if ($mostrarCheckout) {
    if ($paypalListo) {
        if (paypal_sim_enabled()) {
            $extraScripts .= "\n  " . '<script src="/assets/js/paypal-sdk-simulator.js" defer></script>';
        } else {
            $sdkUrl = 'https://www.paypal.com/sdk/js?' . http_build_query([
                'client-id' => (string) env('PAYPAL_CLIENT_ID', ''),
                'currency'  => 'USD',
                'intent'    => 'capture',
            ]);
            $extraScripts .= "\n  " . '<script src="' . e($sdkUrl) . '"></script>';
        }
    }
    $extraScripts .= "\n  " . '<script src="/assets/js/checkout.js" defer></script>';
}

require RAIZ . '/templates/header.php';
?>
    <section class="hero hero-compact">
      <div class="hero-grid-bg" aria-hidden="true"></div>
      <div class="container hero-content-wrap">
        <nav class="breadcrumb" aria-label="Ruta de navegación">
          <a href="/">Cursos</a>
          <span aria-hidden="true">/</span>
          <span><?= e((string) $curso['titulo']) ?></span>
        </nav>

        <div class="hero-badge-row">
          <span class="badge badge-outline"><?= e((string) $curso['categoria']) ?></span>
          <span class="badge badge-outline"><?= e((string) $curso['nivel']) ?></span>
          <span class="badge badge-outline"><?= e((string) $curso['duracion']) ?></span>
          <span class="badge badge-outline"><?= count($modulos) ?> módulos · <?= $totalLecciones ?> lecciones</span>
<?php if ($tieneAccesoActivo): ?>
          <span class="badge badge-enrolled">Ya inscrito</span>
<?php endif; ?>
        </div>

        <h1><?= e((string) $curso['titulo']) ?></h1>
        <p class="hero-sub hero-sub-compact"><?= e((string) $curso['subtitulo']) ?></p>
      </div>
    </section>

    <section class="section">
      <div class="container course-detail-layout">
        <div>
          <div class="detail-block">
            <span class="eyebrow">Acerca de este programa</span>
            <h2>Qué vas a lograr</h2>
            <p class="detail-lead"><?= e((string) $curso['descripcion']) ?></p>
          </div>

          <div class="detail-block">
            <span class="eyebrow">Temario</span>
            <h2>Contenido del curso (<?= count($modulos) ?> módulos)</h2>
            <div class="accordion-list">
<?php foreach ($modulos as $idx => $mod): ?>
              <details class="acc-details" <?= $idx === 0 ? 'open' : '' ?>>
                <summary>
                  <span class="acc-num"><?= sprintf('%02d', (int) $mod['orden']) ?></span>
                  <span class="acc-summary-text">
                    <?= e((string) $mod['titulo']) ?>
                    <span class="acc-summary-meta"><?= count($mod['lecciones']) ?> lecciones</span>
                  </span>
                  <span class="acc-chevron" aria-hidden="true">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
                  </span>
                </summary>
                <div class="acc-content">
<?php if (!empty($mod['resumen'])): ?>
                  <p class="acc-resumen"><?= e((string) $mod['resumen']) ?></p>
<?php endif; ?>
                  <ul class="syllabus-lessons">
<?php foreach ($mod['lecciones'] as $lec): ?>
                    <li class="syllabus-lesson">
                      <span class="syllabus-lesson-title">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
                        <?= e((string) $lec['titulo']) ?>
                      </span>
                      <span class="syllabus-lesson-meta">
                        <span><?= e((string) $lec['duracion']) ?></span>
                      </span>
                    </li>
<?php endforeach; ?>
                  </ul>
                </div>
              </details>
<?php endforeach; ?>
            </div>
          </div>

          <div class="detail-block">
            <span class="eyebrow">Preguntas de pago</span>
            <h2>Dudas sobre la compra y el acceso</h2>
            <div class="faq-list faq-list-full">
              <details class="faq-details">
                <summary>
                  <span>¿El precio mostrado es el monto final?</span>
                  <span class="acc-chevron" aria-hidden="true">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
                  </span>
                </summary>
                <div class="faq-answer">
                  Sí. El servidor crea la orden directamente en Stripe, PayPal o Binance Pay con el precio oficial de <strong><?= e($precioUsd) ?></strong> (o <strong><?= e($precioUsdt) ?></strong> en Binance Pay) en pago único.
                </div>
              </details>

              <details class="faq-details">
                <summary>
                  <span>¿Cómo protegen mi compra y mi contenido?</span>
                  <span class="acc-chevron" aria-hidden="true">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
                  </span>
                </summary>
                <div class="faq-answer">
                  Nunca guardamos datos de tarjetas. El acceso se libera únicamente tras validar la firma criptográfica del proveedor y que el monto y moneda coincidan con la orden guardada. Los videos y PDFs se sirven desde rutas privadas protegidas.
                </div>
              </details>

              <details class="faq-details">
                <summary>
                  <span>¿Qué pasa si se interrumpe la conexión durante el pago?</span>
                  <span class="acc-chevron" aria-hidden="true">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
                  </span>
                </summary>
                <div class="faq-answer">
                  El sistema consulta directamente al proveedor antes de afirmar que no hubo cargo. Así evitamos cobros duplicados.
                </div>
              </details>
            </div>
          </div>
        </div>

        <aside class="checkout-aside" aria-label="Resumen de compra">
          <div class="checkout-card" id="checkout-root"
               data-course-id="<?= (int) $curso['id'] ?>"
               data-csrf-token="<?= e(csrf_token()) ?>"
               data-status-url="/api/orders/status.php">
            <div class="checkout-top-pill">
              <?= $tieneAccesoActivo ? 'Acceso activo' : 'Pago único · 3 métodos seguros' ?>
            </div>

            <div class="checkout-price"><?= e($precioUsd) ?></div>
            <div class="checkout-mode">
              <?= $tieneAccesoActivo ? 'Ya eres estudiante de este curso' : 'Equivalente a ' . e($precioUsdt) . ' con Binance Pay' ?>
            </div>

<?php if ($cancelado !== ''): ?>
            <div class="alert alert-warning" role="status">
              <span>Saliste del proceso de pago antes de finalizar. Puedes consultar tu orden pendiente o intentarlo de nuevo.</span>
            </div>
<?php endif; ?>

<?php if ($ultimaOrden !== null && in_array((string) $ultimaOrden['estado'], ['pendiente', 'en_disputa'], true)): ?>
            <div class="alert alert-info" role="status">
              <span>
                Tienes una orden <?= e(strtolower(order_status_label((string) $ultimaOrden['estado']))) ?> (<strong><?= e((string) $ultimaOrden['referencia']) ?></strong>).
                <a class="text-link" href="/gracias.php?orden=<?= rawurlencode((string) $ultimaOrden['referencia']) ?>">Verificar estado antes de pagar de nuevo</a>.
              </span>
            </div>
<?php endif; ?>

<?php if ($tieneAccesoActivo): ?>
            <a href="/aula.php?curso=<?= rawurlencode((string) $curso['slug']) ?>" class="btn btn-cyan btn-lg btn-block">Entrar al curso</a>
            <p class="checkout-trust">También disponible en <a class="text-link" href="/mis-cursos.php">Mis Cursos</a>.</p>
<?php elseif ($user === null): ?>
            <a href="/login.php?next=<?= rawurlencode('/curso.php?slug=' . (string) $curso['slug']) ?>" class="btn btn-cyan btn-lg btn-block">Inicia sesión para comprar</a>
            <p class="checkout-trust">
              ¿No tienes cuenta? <a class="text-link" href="/registro.php?next=<?= rawurlencode('/curso.php?slug=' . (string) $curso['slug']) ?>">Crea tu cuenta</a> en menos de un minuto.
            </p>
<?php elseif (!$correoVerificado): ?>
            <div class="alert alert-warning" role="status">
              <span>
                Debes verificar tu correo (<strong><?= e((string) $user['email']) ?></strong>) antes de iniciar una compra.
                <form method="post" action="/verificar-email.php" class="alert-inline-form">
                  <?= csrf_field() ?>
                  <button type="submit" class="alert-inline-btn">Reenviar correo de verificación</button>
                </form>
              </span>
            </div>
<?php else: ?>
<?php if ($inscripcionSuspendida): ?>
            <div class="alert alert-warning" role="status">
              <span>Tu acceso actual a este curso se encuentra suspendido. Contáctanos si necesitas revisión.</span>
            </div>
<?php endif; ?>

            <div id="checkout-feedback" class="checkout-feedback" role="status" aria-live="polite" hidden></div>

            <span class="payment-methods-label">Elige tu método de pago</span>
            <div class="payment-tabs" role="tablist" aria-label="Métodos de pago disponibles">
              <button type="button" role="tab" id="tab-stripe" class="payment-tab is-active" aria-selected="true" aria-controls="panel-stripe" data-method="stripe">Stripe</button>
              <button type="button" role="tab" id="tab-paypal" class="payment-tab" aria-selected="false" aria-controls="panel-paypal" data-method="paypal">PayPal</button>
              <button type="button" role="tab" id="tab-binance" class="payment-tab" aria-selected="false" aria-controls="panel-binance" data-method="binance">USDT</button>
            </div>

            <!-- Panel Stripe Checkout Sessions -->
            <div id="panel-stripe" class="payment-panel" role="tabpanel" aria-labelledby="tab-stripe">
              <p class="payment-panel-note">
                Pago seguro con tarjeta en <strong><?= e($precioUsd) ?></strong> vía <strong>Stripe Checkout</strong>. El curso se activa al confirmarse el webhook firmado.
                <?php if (stripe_sim_enabled()): ?>
                  <em>(Modo simulador local activo)</em>
                <?php endif; ?>
              </p>
<?php if ($stripeListo): ?>
              <button type="button" id="btn-stripe-checkout" class="btn btn-cyan btn-lg btn-block" data-create-url="/api/stripe/create-session.php">
                Pagar con tarjeta (Stripe)
              </button>
<?php else: ?>
              <div class="alert alert-warning" role="status">
                <span><strong>Stripe test pendiente:</strong> agrega <code>STRIPE_SECRET_KEY</code> (prefijo <code>sk_test_</code>) en tu <code>.env</code>.</span>
              </div>
<?php endif; ?>
            </div>

            <!-- Panel PayPal Smart Buttons -->
            <div id="panel-paypal" class="payment-panel" role="tabpanel" aria-labelledby="tab-paypal" hidden>
              <p class="payment-panel-note">
                Pago único en <strong><?= e($precioUsd) ?></strong> dentro de la ventana oficial de <strong>PayPal</strong>.
                <?php if (paypal_sim_enabled()): ?>
                  <em>(Modo simulador local activo)</em>
                <?php endif; ?>
              </p>
<?php if ($paypalListo): ?>
              <div
                id="paypal-button-container"
                class="paypal-button-slot"
                data-course-id="<?= (int) $curso['id'] ?>"
                data-csrf-token="<?= e(csrf_token()) ?>"
                data-create-url="/api/paypal/create-order.php"
                data-capture-url="/api/paypal/capture-order.php"
              ></div>
<?php else: ?>
              <div class="alert alert-warning" role="status">
                <span><strong>PayPal Sandbox pendiente:</strong> agrega <code>PAYPAL_CLIENT_ID</code> y <code>PAYPAL_CLIENT_SECRET</code> en tu <code>.env</code>.</span>
              </div>
<?php endif; ?>
            </div>

            <!-- Panel Binance Pay USDT -->
            <div id="panel-binance" class="payment-panel" role="tabpanel" aria-labelledby="tab-binance" hidden>
              <p class="payment-panel-note">
                Pago en <strong><?= e($precioUsdt) ?></strong> mediante <strong>Binance Pay API v3</strong>.
                <?php if (binance_sim_enabled()): ?>
                  <em>(Modo simulador local activo)</em>
                <?php endif; ?>
              </p>
<?php if ($binanceListo): ?>
              <button type="button" id="btn-binance-checkout" class="btn btn-primary btn-lg btn-block" data-create-url="/api/binance/create-order.php">
                Pagar <?= e($precioUsdt) ?> (Binance Pay)
              </button>
<?php else: ?>
              <div class="alert alert-warning" role="status">
                <span><strong>Binance Pay no configurado:</strong> agrega las claves en tu <code>.env</code> de producción.</span>
              </div>
<?php endif; ?>
            </div>

            <p class="checkout-trust">
              Nunca almacenamos datos de tarjetas. Revisa nuestras condiciones en <a class="text-link" href="/garantia.php">Política de Garantía</a>.
            </p>

            <div id="checkout-support" class="checkout-support" hidden>
              <h3>¿Necesitas ayuda con tu pago?</h3>
              <?php require RAIZ . '/templates/support-cards.php'; ?>
            </div>
<?php endif; ?>

<?php if ($beneficios !== []): ?>
            <div class="checkout-divider"></div>
            <ul class="checklist">
<?php foreach ($beneficios as $beneficio): ?>
              <li>
                <span class="check-dot" aria-hidden="true">
                  <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6 9 17l-5-5"/></svg>
                </span>
                <span><?= e($beneficio) ?></span>
              </li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
          </div>
        </aside>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
