<?php
declare(strict_types=1);

/*
 * Navbar global con estado autenticado/invitado, acceso Admin (solo rol admin) y CSP.
 */

$pageTitle = $pageTitle ?? 'Cursos SolveIT';
$pageDescription = $pageDescription ?? 'Catálogo de cursos prácticos de IA, Kommo CRM, Automatización con n8n y Odoo ERP de SolveIT Venezuela.';
$activeNav = $activeNav ?? 'cursos';
$allowPayPalCsp = $allowPayPalCsp ?? false;
$allowSameOriginFrame = $allowSameOriginFrame ?? false;
$extraHead = $extraHead ?? '';
$authUser = current_user();
$flash = flash_get();

send_csp_header($allowPayPalCsp, $allowSameOriginFrame);
?><!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= e($pageDescription) ?>">
<?php if (env('APP_ENV') !== 'production'): ?>
  <meta name="robots" content="noindex, nofollow">
<?php endif; ?>
  <title><?= e($pageTitle) ?></title>
  <link rel="icon" type="image/svg+xml" href="/favicon.svg">
  <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
  <link rel="icon" sizes="any" href="/favicon.ico">
  <link rel="apple-touch-icon" href="/apple-touch-icon.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/tokens.css">
  <link rel="stylesheet" href="/assets/css/styles.css">
  <?= $extraHead ?>
</head>
<body>
  <a class="skip-link" href="#main-content">Saltar al contenido</a>

  <header id="header">
    <div class="container header-inner">
      <a class="logo-wrap" href="/" aria-label="Cursos SolveIT Venezuela — Inicio">
        <img src="/assets/img/solveit-logo.jpg" alt="SolveIT Venezuela" width="36" height="36">
        <span><span class="logo-solve">SOLVE</span><span class="logo-it">IT</span></span>
        <span class="logo-tag">Venezuela</span>
      </a>

      <nav class="site-nav" aria-label="Navegación principal">
        <a href="<?= e(landing_url('/')) ?>">Inicio</a>
        <a href="<?= e(landing_url('/#metodologia')) ?>">Metodología</a>
        <a href="<?= e(landing_url('/#casos')) ?>">Casos</a>
        <a href="<?= e(landing_url('/blog/')) ?>">Blog</a>
        <a href="/" class="<?= $activeNav === 'cursos' ? 'is-active' : '' ?>" <?= $activeNav === 'cursos' ? 'aria-current="page"' : '' ?>>Cursos</a>
<?php if (env('APP_ENV') === 'local' && (stripe_sim_enabled() || paypal_sim_enabled() || mail_sim_enabled())): ?>
        <a href="/simulador/" class="<?= $activeNav === 'simuladores' ? 'is-active' : '' ?>" <?= $activeNav === 'simuladores' ? 'aria-current="page"' : '' ?>>Simuladores</a>
<?php if (mail_sim_enabled()): ?>
        <a href="/simulador/correos.php" class="<?= $activeNav === 'correos-sim' ? 'is-active' : '' ?>" <?= $activeNav === 'correos-sim' ? 'aria-current="page"' : '' ?>>Correos (<?= count(mail_sim_list()) ?>)</a>
<?php endif; ?>
<?php endif; ?>
<?php if ($authUser !== null): ?>
<?php if ($authUser['rol'] === 'admin'): ?>
        <a href="/admin/" class="<?= $activeNav === 'admin' ? 'is-active' : '' ?>" <?= $activeNav === 'admin' ? 'aria-current="page"' : '' ?>>Admin</a>
<?php endif; ?>
        <a class="nav-cta" href="/mis-cursos.php" <?= $activeNav === 'mis-cursos' ? 'aria-current="page"' : '' ?>>Mis Cursos</a>
        <form class="nav-logout-form" method="post" action="/logout.php">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost">Salir</button>
        </form>
<?php else: ?>
        <a class="nav-cta" href="/login.php" <?= $activeNav === 'login' ? 'aria-current="page"' : '' ?>>Iniciar sesión</a>
<?php endif; ?>
      </nav>

      <button type="button" class="hamburger" id="navOpenBtn" aria-label="Abrir menú" aria-expanded="false" aria-controls="mobileNav">
        <span></span><span></span><span></span>
      </button>
    </div>
  </header>

  <div class="mobile-nav" id="mobileNav" aria-hidden="true">
    <button type="button" class="close-nav" id="navCloseBtn" aria-label="Cerrar menú">&times;</button>
    <a href="<?= e(landing_url('/')) ?>">Inicio</a>
    <a href="<?= e(landing_url('/#metodologia')) ?>">Metodología</a>
    <a href="<?= e(landing_url('/#casos')) ?>">Casos</a>
    <a href="<?= e(landing_url('/blog/')) ?>">Blog</a>
    <a href="/" class="<?= $activeNav === 'cursos' ? 'is-active' : '' ?>">Cursos</a>
<?php if (env('APP_ENV') === 'local' && (stripe_sim_enabled() || paypal_sim_enabled() || mail_sim_enabled())): ?>
    <a href="/simulador/" class="<?= $activeNav === 'simuladores' ? 'is-active' : '' ?>">Simuladores</a>
<?php if (mail_sim_enabled()): ?>
    <a href="/simulador/correos.php" class="<?= $activeNav === 'correos-sim' ? 'is-active' : '' ?>">Correos (<?= count(mail_sim_list()) ?>)</a>
<?php endif; ?>
<?php endif; ?>
<?php if ($authUser !== null): ?>
<?php if ($authUser['rol'] === 'admin'): ?>
    <a href="/admin/" class="<?= $activeNav === 'admin' ? 'is-active' : '' ?>">Panel Admin</a>
<?php endif; ?>
    <a href="/mis-cursos.php" class="btn btn-cyan">Mis Cursos</a>
    <form method="post" action="/logout.php">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-outline">Cerrar sesión</button>
    </form>
<?php else: ?>
    <a href="/login.php" class="btn btn-cyan">Iniciar sesión</a>
    <a href="/registro.php" class="btn btn-outline">Crear cuenta</a>
<?php endif; ?>
  </div>

  <main id="main-content">
<?php if ($flash !== null): ?>
    <div class="container flash-wrap">
      <div class="alert alert-<?= e($flash['type']) ?>" role="status" aria-live="polite">
        <span><?= e($flash['message']) ?></span>
      </div>
    </div>
<?php endif; ?>
