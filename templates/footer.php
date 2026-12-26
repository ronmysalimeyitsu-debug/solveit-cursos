<?php
declare(strict_types=1);

/*
 * Footer oficial de 3 columnas + barra legal alineado con solveitvzla.com.
 * Sin iframes de Calendly, sin banners de cookies de terceros ni widget de Solvito.
 */
$extraScripts = $extraScripts ?? '';
?>
  </main>

  <footer class="site-footer">
    <div class="container">
      <div class="footer-inner">
        <div>
          <div class="footer-logo">SOLVE<span>IT</span> Venezuela</div>
          <div class="footer-tagline">Resolviendo<br>tus necesidades tecnológicas</div>
          <div class="footer-social">
            <a aria-label="Instagram" href="https://www.instagram.com/solveitvzla/" target="_blank" rel="noopener noreferrer">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/></svg>
            </a>
            <a aria-label="Email" href="mailto:ventas@solveitvzla.com">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
            </a>
            <a aria-label="WhatsApp" href="https://wa.me/584121088384?text=Hola%2C%20tengo%20una%20consulta%20sobre%20Cursos%20SolveIT" target="_blank" rel="noopener noreferrer">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 20l1.2-5.4A8.4 8.4 0 1 1 21 11.5Z"/></svg>
            </a>
          </div>
        </div>

        <div class="footer-col">
          <h4>Servicios</h4>
          <ul>
            <li><a href="<?= e(landing_url('/#metodologia')) ?>">Diagnóstico SCAN</a></li>
            <li><a href="<?= e(landing_url('/#metodologia')) ?>">Implementación SOLVE</a></li>
            <li><a href="<?= e(landing_url('/#metodologia')) ?>">Retainer SCALE</a></li>
            <li><a href="<?= e(landing_url('/#servicios')) ?>">IA con ChatGPT</a></li>
          </ul>
        </div>

        <div class="footer-col">
          <h4>Recursos</h4>
          <ul>
            <li><a href="/">Cursos</a></li>
            <li><a href="<?= e(landing_url('/#casos')) ?>">Casos de éxito</a></li>
            <li><a href="<?= e(landing_url('/blog/')) ?>">Blog</a></li>
            <li><a href="/privacidad.php">Política de Privacidad</a></li>
            <li><a href="/garantia.php">Política de Garantía</a></li>
          </ul>
        </div>
      </div>

      <div class="footer-bottom">
        <span>&copy; <?= e(date('Y')) ?> SolveIT Venezuela &middot; Todos los derechos reservados</span>
        <div class="footer-legal">
          <a href="/privacidad.php">Privacidad</a>
          <a href="/garantia.php">Garantía</a>
        </div>
      </div>
    </div>
  </footer>

  <script src="/assets/js/nav.js" defer></script>
  <?= $extraScripts ?>
</body>
</html>
