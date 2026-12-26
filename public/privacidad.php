<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$pageTitle = 'Política de Privacidad | Cursos SolveIT';
$pageDescription = 'Cómo protegemos los datos personales de los estudiantes en Cursos SolveIT Venezuela.';
$activeNav = 'cursos';

require RAIZ . '/templates/header.php';
?>
    <section class="hero hero-compact">
      <div class="hero-grid-bg" aria-hidden="true"></div>
      <div class="container-narrow hero-content-wrap">
        <span class="eyebrow">Documentación legal</span>
        <h1>Política de Privacidad</h1>
        <p class="hero-sub hero-sub-compact">SolveIT Venezuela &middot; Módulo de Cursos</p>
      </div>
    </section>

    <section class="section">
      <div class="container-narrow">
        <div class="legal-card">
          <p>En <strong>SolveIT Venezuela</strong> protegemos los datos de nuestros estudiantes con estricta responsabilidad. La información recopilada se utiliza exclusivamente para gestionar tu cuenta, validar tus compras y darte acceso al aula privada.</p>

          <h2>¿Qué datos recopilamos?</h2>
          <ul>
            <li>Nombre, correo electrónico y teléfono opcional proporcionados al registrarte.</li>
            <li>Referencias técnicas de transacción emitidas por Stripe, PayPal o Binance Pay (identificador de orden y transacción, monto, moneda y estado).</li>
            <li>Progreso de lecciones dentro de los cursos en los que tienes inscripción activa.</li>
          </ul>

          <h2>¿Qué datos NO recopilamos ni almacenamos?</h2>
          <p>Nunca capturamos, almacenamos ni mostramos en paneles o logs contraseñas en texto plano, números de tarjetas, códigos CVV ni credenciales bancarias.</p>

          <h2>Seguridad y protección de cuentas</h2>
          <ul>
            <li>Las contraseñas se resguardan mediante hash criptográfico seguro (<code>password_hash()</code>).</li>
            <li>Los tokens de verificación y recuperación son de un solo uso y se almacenan únicamente como hash SHA-256.</li>
            <li>Los videos y guías PDF se almacenan fuera de <code>public/</code> y se entregan solo con sesión activa, inscripción vigente y enlace firmado temporal.</li>
            <li>El panel de administración exige rol validado en servidor, verificación en dos pasos (2FA) y sesión corta.</li>
          </ul>

          <h2>Contacto</h2>
          <p>Para actualizar o solicitar la eliminación de tu cuenta, escríbenos a <a class="text-link" href="mailto:ventas@solveitvzla.com">ventas@solveitvzla.com</a>.</p>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
