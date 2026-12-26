<?php
declare(strict_types=1);

/*
 * Bandeja visual de correos simulados (solo disponible en APP_ENV=local con MAIL_MODE=simulator).
 * Permite abrir enlaces de verificación, recuperación de contraseña y leer códigos 2FA sin Mailpit.
 */

require __DIR__ . '/../../src/bootstrap.php';

if (env('APP_ENV') !== 'local' || !mail_sim_enabled()) {
    http_response_code(404);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? $_POST['accion'] : '';
    if (!csrf_verify($csrf)) {
        flash_set('error', 'Token CSRF inválido. Recarga la página.');
    } elseif ($accion === 'vaciar') {
        mail_sim_clear();
        flash_set('success', 'Bandeja local simulada vaciada.');
    }
    redirect('/simulador/correos.php');
}

$mensajes = mail_sim_list();
$pageTitle = 'Bandeja de correos simulada | Cursos SolveIT';
$activeNav = 'correos-sim';

require RAIZ . '/templates/header.php';
?>
    <section class="hero hero-compact">
      <div class="hero-grid-bg" aria-hidden="true"></div>
      <div class="container hero-content-wrap">
        <nav class="breadcrumb" aria-label="Ruta de navegación">
          <a href="/simulador/">Simuladores</a>
          <span aria-hidden="true">/</span>
          <span>Bandeja de correos</span>
        </nav>
        <h1>Bandeja de correos local (simulador)</h1>
        <p class="hero-sub hero-sub-compact">
          Todos los correos salientes se guardan aquí en local (<code>storage/mail_sim/inbox.json</code>). Nunca salen a internet y esta página devuelve 404 fuera de entorno local.
        </p>
      </div>
    </section>

    <section class="section">
      <div class="container">
        <div class="sim-toolbar">
          <span class="catalog-count"><?= count($mensajes) ?> mensaje<?= count($mensajes) === 1 ? '' : 's' ?> capturado<?= count($mensajes) === 1 ? '' : 's' ?></span>
          <div class="inline-actions">
            <a href="/simulador/correos.php" class="btn btn-outline btn-sm">Actualizar bandeja</a>
            <a href="/simulador/" class="btn btn-ghost btn-sm">Volver al centro</a>
<?php if ($mensajes !== []): ?>
            <form method="post" action="/simulador/correos.php" class="alert-inline-form">
              <?= csrf_field() ?>
              <button type="submit" name="accion" value="vaciar" class="btn btn-coral btn-sm">Vaciar bandeja</button>
            </form>
<?php endif; ?>
          </div>
        </div>

<?php if ($mensajes === []): ?>
        <div class="admin-card">
          <h2>Bandeja vacía</h2>
          <p class="auth-sub">Registra un usuario, solicita recuperación de contraseña, completa una compra simulada o inicia sesión como administrador para ver los correos aquí.</p>
        </div>
<?php else: ?>
        <div class="mail-inbox-list">
<?php foreach ($mensajes as $msg): ?>
          <article class="mail-card">
            <header class="mail-card-head">
              <div>
                <h2 class="mail-subject"><?= e((string) ($msg['subject'] ?? '')) ?></h2>
                <p class="mail-meta">
                  <strong>Para:</strong> <?= e((string) ($msg['to_email'] ?? '')) ?>
                  <?php if (!empty($msg['to_name'])): ?>(<?= e((string) $msg['to_name']) ?>)<?php endif; ?>
                  · <strong>De:</strong> <?= e((string) ($msg['from_email'] ?? '')) ?>
                  · <strong>Fecha:</strong> <?= e((string) ($msg['created_at'] ?? '')) ?>
                </p>
              </div>
<?php if (!empty($msg['code_2fa'])): ?>
              <div class="mail-2fa-pill" aria-label="Código 2FA detectado">
                <span>Código 2FA</span>
                <strong><?= e((string) $msg['code_2fa']) ?></strong>
              </div>
<?php endif; ?>
            </header>

<?php if (!empty($msg['links']) && is_array($msg['links'])): ?>
            <div class="mail-links-bar">
<?php foreach ($msg['links'] as $link): ?>
<?php if (is_string($link) && str_starts_with($link, '/')): ?>
              <a href="<?= e($link) ?>" class="btn btn-cyan btn-sm">Abrir: <?= e(mb_strimwidth($link, 0, 56, '…', 'UTF-8')) ?></a>
<?php endif; ?>
<?php endforeach; ?>
            </div>
<?php endif; ?>

            <pre class="mail-text-body"><?= e((string) ($msg['text_body'] ?? '')) ?></pre>
          </article>
<?php endforeach; ?>
        </div>
<?php endif; ?>
      </div>
    </section>
<?php
require RAIZ . '/templates/footer.php';
