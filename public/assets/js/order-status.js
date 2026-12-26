(() => {
  'use strict';

  const root = document.getElementById('order-status-root');
  const titleEl = document.getElementById('order-status-title');
  const msgEl = document.getElementById('order-status-message');
  const badgeEl = document.getElementById('order-status-badge');
  const actionsEl = document.getElementById('order-status-actions');
  const checkBtn = document.getElementById('btn-check-order');

  if (!root || !checkBtn) {
    return;
  }

  const ref = root.dataset.referencia || '';
  const statusUrl = root.dataset.statusUrl || '/api/orders/status.php';
  let estadoActual = root.dataset.estado || 'pendiente';
  let intentos = 0;

  const isSafeInternal = (url) => typeof url === 'string' && url.startsWith('/') && !url.startsWith('//') && !url.includes('\\');

  const updateBadge = (estado, label) => {
    if (!badgeEl) return;
    while (badgeEl.firstChild) badgeEl.removeChild(badgeEl.firstChild);
    const span = document.createElement('span');
    span.className = `badge badge-status-${estado}`;
    span.textContent = label || estado;
    badgeEl.appendChild(span);
  };

  const checkStatus = async () => {
    if (!ref) return;
    checkBtn.disabled = true;
    try {
      const res = await fetch(`${statusUrl}?orden=${encodeURIComponent(ref)}`, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' },
      });
      const data = await res.json();
      if (!data || !data.ok) {
        if (msgEl && typeof data.error === 'string') {
          msgEl.textContent = data.error;
        }
        return;
      }

      estadoActual = data.estado || estadoActual;
      root.dataset.estado = estadoActual;
      updateBadge(estadoActual, data.estado_label);
      if (msgEl && typeof data.mensaje === 'string') {
        msgEl.textContent = data.mensaje;
      }

      if (data.confirmado_pago === true && isSafeInternal(data.aula_url)) {
        if (titleEl) titleEl.textContent = '¡Pago confirmado! Ya tienes acceso';
        if (actionsEl) {
          while (actionsEl.firstChild) actionsEl.removeChild(actionsEl.firstChild);
          const goAula = document.createElement('a');
          goAula.href = data.aula_url;
          goAula.className = 'btn btn-cyan btn-lg';
          goAula.textContent = 'Entrar al aula privada';
          const goPanel = document.createElement('a');
          goPanel.href = '/mis-cursos.php';
          goPanel.className = 'btn btn-outline';
          goPanel.textContent = 'Ir a Mis Cursos';
          actionsEl.appendChild(goAula);
          actionsEl.appendChild(goPanel);
        }
        return;
      }

      if (estadoActual === 'vencida' && titleEl) {
        titleEl.textContent = 'Esta orden venció sin cargo';
      } else if (estadoActual === 'fallida' && titleEl) {
        titleEl.textContent = 'El pago no pudo completarse';
      } else if (estadoActual === 'en_disputa' && titleEl) {
        titleEl.textContent = 'Orden en revisión (en disputa)';
      }
    } catch {
      if (msgEl) {
        msgEl.textContent = 'No pudimos contactar al servidor en este momento. No realices un segundo pago hasta verificar el estado.';
      }
    } finally {
      checkBtn.disabled = false;
    }
  };

  checkBtn.addEventListener('click', checkStatus);

  // Al cargar con orden pendiente: primera verificación automática inmediata (800 ms) y luego polling suave.
  if (estadoActual === 'pendiente') {
    window.setTimeout(() => {
      if (estadoActual === 'pendiente') {
        checkStatus();
      }
    }, 800);
    const timer = window.setInterval(() => {
      intentos += 1;
      if (estadoActual !== 'pendiente' || intentos >= 6) {
        window.clearInterval(timer);
        return;
      }
      checkStatus();
    }, 5000);
  }
})();
