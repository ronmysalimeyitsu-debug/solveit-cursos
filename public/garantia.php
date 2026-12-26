<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$pageTitle = 'Política de Garantía | Cursos SolveIT';
$pageDescription = 'Condiciones de acceso, pagos verificados y soporte de Cursos SolveIT Venezuela.';
$activeNav = 'cursos';

require RAIZ . '/templates/header.php';
?>
    <section class="hero hero-compact">
      <div class="hero-grid-bg" aria-hidden="true"></div>
      <div class="container-narrow hero-content-wrap">
        <span class="eyebrow">Transparencia de pagos</span>
        <h1>Política de Garantía y Acceso</h1>
        <p class="hero-sub hero-sub-compact">Condiciones claras para compras realizadas con Stripe, PayPal y Binance Pay (USDT).</p>
      </div>
    </section>

    <section class="section">
      <div class="container-narrow">
        <div class="legal-card">
          <p>Cada curso de <strong>SolveIT Venezuela</strong> se ofrece como un pago único con acceso digital al aula privada una vez confirmado el pago por el proveedor correspondiente.</p>

          <h2>Verificación de pago</h2>
          <ul>
            <li>El precio oficial y la moneda siempre se leen desde la base de datos en el servidor.</li>
            <li>En <strong>Stripe</strong>, el curso se libera únicamente tras recibir el webhook firmado <code>checkout.session.completed</code> con <code>payment_status = paid</code>.</li>
            <li>En <strong>PayPal</strong>, se valida captura <code>COMPLETED</code>, monto, moneda y titularidad de la orden.</li>
            <li>En <strong>Binance Pay (USDT)</strong>, se verifica la firma <code>BinancePay-Signature-New</code> y se consulta la orden directamente: solo el estado <code>PAID</code> libera el curso.</li>
            <li>La página de retorno (<code>/gracias.php</code>) nunca confirma pagos por sí sola.</li>
          </ul>

          <h2>Disputas e incidencias de conexión</h2>
          <p>Si se interrumpe la conexión al pagar, nuestro sistema consulta al proveedor antes de indicar si hubo cargo o no. Ante una disputa notificada por el proveedor (<code>charge.dispute.created</code>), la orden pasa a estado <strong>En disputa</strong> para revisión administrativa manual.</p>

          <h2>Soporte técnico</h2>
          <p>Si presentas alguna incidencia al pagar o ingresar a tu curso, comunícate por cualquiera de nuestros canales oficiales.</p>

          <div class="mt-section">
            <?php require RAIZ . '/templates/support-cards.php'; ?>
          </div>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
