/* Réplica local de solveitvzla.com.
   Reemplaza a analytics.js: NO carga Microsoft Clarity, para no mezclar
   visitas de prueba con las reales. Solo muestra un aviso en pantalla. */
(function () {
  'use strict';
  function aviso() {
    var d = document.createElement('div');
    d.textContent = 'Réplica local de solveitvzla.com · chat y analíticas desactivados';
    d.setAttribute('style',
      'position:fixed;left:12px;bottom:12px;z-index:2147483647;background:#111;color:#fff;' +
      'font:12px/1.4 system-ui,sans-serif;padding:6px 10px;border-radius:6px;opacity:.85;pointer-events:none');
    document.body.appendChild(d);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', aviso);
  } else {
    aviso();
  }
})();
