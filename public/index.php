<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = current_user();
$cursos = get_active_courses();
$cursosInscritos = $user !== null ? get_user_active_course_ids((int) $user['id']) : [];

$pageTitle = 'Cursos SolveIT | Formación práctica en IA, CRM y Automatización';
$pageDescription = 'Aprende a implementar inteligencia artificial, Kommo CRM, n8n y Odoo ERP con la metodología práctica de SolveIT Venezuela.';
$activeNav = 'cursos';

require RAIZ . '/templates/header.php';
?>
    <section class="hero">
      <div class="hero-grid-bg" aria-hidden="true"></div>
      <div class="container hero-inner">
        <div>
          <div class="hero-badge">
            <span class="hero-badge-dot" aria-hidden="true"></span>
            Cursos SolveIT Venezuela
          </div>
          <h1>Domina las herramientas que <span class="hero-accent">hacen escalar</span> tu empresa</h1>
          <p class="hero-sub">
            Cursos directos al grano sobre inteligencia artificial, CRM conversacional, automatización con webhooks y ERP. Paga de forma segura con <strong>Stripe (tarjeta)</strong>, <strong>PayPal</strong> o <strong>USDT con Binance Pay</strong>.
          </p>
          <div class="hero-actions">
            <a href="#catalogo" class="btn btn-cyan btn-lg">Ver catálogo de cursos</a>
<?php if ($user !== null): ?>
            <a href="/mis-cursos.php" class="btn btn-outline-light btn-lg">Ir a Mis Cursos</a>
<?php else: ?>
            <a href="/registro.php" class="btn btn-outline-light btn-lg">Crear cuenta</a>
<?php endif; ?>
          </div>
        </div>

        <aside class="hero-panel" aria-label="Cómo funciona la plataforma">
          <div class="hero-panel-title">Así funciona la plataforma</div>
          <div class="hero-stat-list">
            <div class="hero-stat-item">
              <div class="hero-stat-num">1</div>
              <div>
                <strong>Crea y verifica tu cuenta</strong>
                <span>Confirmamos tu correo antes de pagar para proteger tu acceso.</span>
              </div>
            </div>
            <div class="hero-stat-item">
              <div class="hero-stat-num">2</div>
              <div>
                <strong>Elige tu método de pago</strong>
                <span>Stripe, PayPal o Binance Pay (USDT). Montos validados en servidor.</span>
              </div>
            </div>
            <div class="hero-stat-item">
              <div class="hero-stat-num">3</div>
              <div>
                <strong>Contenido protegido en tu aula</strong>
                <span>Videos y guías PDF servidos únicamente con sesión e inscripción activa.</span>
              </div>
            </div>
          </div>
        </aside>
      </div>
    </section>

    <section class="section" id="catalogo">
      <div class="container">
        <div class="catalog-heading-row">
          <div>
            <span class="eyebrow">Catálogo oficial</span>
            <h2>Programas disponibles</h2>
          </div>
          <span class="catalog-count">
            <?= count($cursos) === 1 ? '1 curso disponible' : count($cursos) . ' cursos disponibles' ?>
          </span>
        </div>

<?php if ($cursos === []): ?>
        <div class="empty-featured-card">
          <div class="empty-featured-inner">
            <div class="empty-pill">Catálogo</div>
            <h2>No hay cursos publicados por ahora</h2>
            <p>Estamos preparando nuevo material práctico. Vuelve pronto.</p>
          </div>
        </div>
<?php else: ?>
        <div class="courses-grid">
<?php foreach ($cursos as $curso): ?>
<?php
  $yaInscrito = isset($cursosInscritos[(int) $curso['id']]);
  $precioLabel = format_price((int) $curso['precio_centavos'], (string) $curso['moneda']);
  $slugUrl = '/curso.php?slug=' . rawurlencode((string) $curso['slug']);
?>
          <article class="course-card">
            <div class="course-card-badges">
              <span class="badge badge-cyan"><?= e((string) $curso['categoria']) ?></span>
<?php if ($yaInscrito): ?>
              <span class="badge badge-enrolled">Ya inscrito</span>
<?php endif; ?>
            </div>

            <h3>
              <a href="<?= e($slugUrl) ?>"><?= e((string) $curso['titulo']) ?></a>
            </h3>

            <p><?= e((string) $curso['subtitulo']) ?></p>

            <div class="course-pills">
              <span class="pill"><?= e((string) $curso['nivel']) ?></span>
              <span class="pill"><?= e((string) $curso['duracion']) ?></span>
              <span class="pill pill-price"><?= e($precioLabel) ?></span>
            </div>

            <div class="course-card-footer">
              <div class="course-price-tag"><?= e($precioLabel) ?></div>
<?php if ($yaInscrito): ?>
              <a href="/aula.php?curso=<?= rawurlencode((string) $curso['slug']) ?>" class="btn btn-primary btn-sm">Entrar al curso</a>
<?php else: ?>
              <a href="<?= e($slugUrl) ?>" class="btn btn-cyan btn-sm">Ver curso</a>
<?php endif; ?>
            </div>
          </article>
<?php endforeach; ?>
        </div>
<?php endif; ?>
      </div>
    </section>

    <section class="section section-alt" id="faq">
      <div class="container">
        <div class="section-header">
          <span class="eyebrow">Preguntas Frecuentes</span>
          <h2>Todo claro antes de inscribirte</h2>
          <p>Resolvemos las dudas más comunes sobre pagos, verificación de correo y acceso al aula.</p>
        </div>

        <div class="faq-list">
          <details class="faq-details">
            <summary>
              <span>¿Qué métodos de pago aceptan?</span>
              <span class="acc-chevron" aria-hidden="true">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
              </span>
            </summary>
            <div class="faq-answer">
              Aceptamos pago único en <strong>USD</strong> con <strong>Stripe (tarjeta)</strong> o <strong>PayPal</strong>, y pago en <strong>USDT</strong> con <strong>Binance Pay</strong>. Todos los montos se calculan y validan en el servidor directamente desde la base de datos.
            </div>
          </details>

          <details class="faq-details">
            <summary>
              <span>¿Cuándo se activa mi acceso al curso?</span>
              <span class="acc-chevron" aria-hidden="true">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
              </span>
            </summary>
            <div class="faq-answer">
              Apenas recibimos la confirmación oficial firmada del proveedor de pago (webhook verificado y monto/moneda exactos). La página de retorno nunca habilita el acceso por sí sola.
            </div>
          </details>

          <details class="faq-details">
            <summary>
              <span>¿Por qué debo verificar mi correo antes de comprar?</span>
              <span class="acc-chevron" aria-hidden="true">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
              </span>
            </summary>
            <div class="faq-answer">
              Así garantizamos que recibirás tu comprobante de compra, tus enlaces de recuperación de acceso y cualquier aviso importante sobre tus cursos.
            </div>
          </details>

          <details class="faq-details">
            <summary>
              <span>¿Qué hago si se corta la conexión al momento de pagar?</span>
              <span class="acc-chevron" aria-hidden="true">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
              </span>
            </summary>
            <div class="faq-answer">
              No realices un segundo pago inmediatamente. El sistema consulta directamente al proveedor antes de indicar si hubo cargo o no, y podrás ver el estado real desde tu orden o en <strong>Mis Cursos</strong>.
            </div>
          </details>
        </div>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
