(() => {
  'use strict';

  /*
   * Checkout multi-pasarela (Stripe Checkout Sessions, PayPal Smart Buttons y Binance Pay USDT).
   * Regla de seguridad: nunca envía montos ni monedas desde el navegador.
   * Resiliencia de red: ante cortes de conexión consulta /api/orders/status.php
   * antes de indicar que no hubo cargo.
   */

  const root = document.getElementById('checkout-root');
  const feedback = document.getElementById('checkout-feedback');
  const support = document.getElementById('checkout-support');

  if (!root || !feedback) {
    return;
  }

  const courseId = Number.parseInt(root.dataset.courseId || '', 10);
  const csrfToken = root.dataset.csrfToken || '';
  const statusUrl = root.dataset.statusUrl || '/api/orders/status.php';

  let lastOrderRef = '';
  let currentState = 'IDLE';

  const setFeedback = (tone, message) => {
    feedback.className = 'checkout-feedback';
    if (!message) {
      feedback.hidden = true;
      feedback.textContent = '';
      return;
    }
    feedback.hidden = false;
    feedback.classList.add(`is-${tone}`);
    feedback.textContent = message;
  };

  const setState = (state, message = '') => {
    currentState = state;
    root.dataset.state = state;
    if (support) {
      support.hidden = state !== 'ERROR' && state !== 'VERIFYING';
    }

    if (state === 'CREATING_ORDER') {
      setFeedback('info', message || 'Preparando tu orden segura en el servidor...');
    } else if (state === 'APPROVAL_MODAL') {
      setFeedback('info', message || 'Completa el pago en la ventana del proveedor.');
    } else if (state === 'CAPTURING' || state === 'VERIFYING') {
      setFeedback('info', message || 'Verificando el estado real con el proveedor antes de concluir...');
    } else if (state === 'SUCCESS') {
      setFeedback('success', message || '¡Pago confirmado! Redirigiendo a tu aula privada...');
    } else if (state === 'CANCELLED') {
      setFeedback('warning', message || 'Pago cancelado. No se realizó ningún cargo; puedes intentarlo de nuevo.');
    } else if (state === 'ERROR') {
      setFeedback('error', message || 'No pudimos completar el proceso de pago. Revisa tu conexión e intenta nuevamente.');
    } else {
      setFeedback('info', '');
    }
  };

  // Tabs de selección de método de pago
  const tabs = Array.from(root.querySelectorAll('.payment-tab'));
  const panels = {
    stripe: document.getElementById('panel-stripe'),
    paypal: document.getElementById('panel-paypal'),
    binance: document.getElementById('panel-binance'),
  };

  const activateTab = (method) => {
    tabs.forEach((tab) => {
      const selected = tab.dataset.method === method;
      tab.classList.toggle('is-active', selected);
      tab.setAttribute('aria-selected', String(selected));
    });
    Object.entries(panels).forEach(([key, panel]) => {
      if (panel) {
        panel.hidden = key !== method;
      }
    });
  };

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      if (currentState !== 'CAPTURING' && currentState !== 'SUCCESS') {
        activateTab(tab.dataset.method || 'stripe');
      }
    });
  });

  const postJson = async (url, payload) => {
    const response = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify(payload),
    });

    let data = {};
    try {
      data = await response.json();
    } catch {
      data = {};
    }

    if (data && typeof data.referencia === 'string' && data.referencia !== '') {
      lastOrderRef = data.referencia;
    }

    if (!response.ok) {
      const errMsg = typeof data.error === 'string' && data.error.trim() !== ''
        ? data.error
        : 'Error de comunicación con el servidor.';
      const err = new Error(errMsg);
      err.status = response.status;
      throw err;
    }

    return data;
  };

  const isSafeInternalPath = (url) => typeof url === 'string' && url.startsWith('/') && !url.startsWith('//') && !url.includes('\\');

  // Si se corta la red, consultar al proveedor antes de afirmar que no hubo cargo.
  const verifyOrderAfterNetworkFailure = async (fallbackMessage) => {
    if (!lastOrderRef) {
      setState('ERROR', fallbackMessage);
      return;
    }
    setState('VERIFYING', 'Se interrumpió la conexión. Consultando directamente con el proveedor antes de indicar si hubo cargo...');
    try {
      const res = await fetch(`${statusUrl}?orden=${encodeURIComponent(lastOrderRef)}`, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' },
      });
      const data = await res.json();
      if (data && data.confirmado_pago === true && isSafeInternalPath(data.aula_url)) {
        setState('SUCCESS', '¡Pago confirmado por el proveedor! Redirigiendo al aula...');
        window.location.assign(data.aula_url);
        return;
      }
      if (data && data.cargo_detectado === true) {
        setState('VERIFYING', data.mensaje || 'El proveedor registra un pago en proceso. No vuelvas a pagar; revisa tu orden en unos instantes.');
        return;
      }
      if (data && typeof data.mensaje === 'string' && (data.estado === 'vencida' || data.estado === 'fallida')) {
        setState('ERROR', data.mensaje);
        return;
      }
      setState('VERIFYING', 'No pudimos confirmar aún el resultado. No realices un segundo pago hasta verificar tu orden en Mis Cursos.');
    } catch {
      setState('VERIFYING', 'Sin conexión para verificar el estado con el proveedor. No vuelvas a pagar hasta revisar Mis Cursos.');
    }
  };

  // ── Flujo Stripe Checkout Sessions (redirección) ──
  const stripeBtn = document.getElementById('btn-stripe-checkout');
  if (stripeBtn) {
    stripeBtn.addEventListener('click', async () => {
      stripeBtn.disabled = true;
      setState('CREATING_ORDER', 'Creando sesión segura en Stripe Checkout...');
      try {
        const result = await postJson(stripeBtn.dataset.createUrl || '/api/stripe/create-session.php', { curso_id: courseId });
        if (!result || result.ok !== true || typeof result.checkout_url !== 'string') {
          throw new Error('Stripe no devolvió una URL de pago válida.');
        }
        window.location.assign(result.checkout_url);
      } catch (err) {
        stripeBtn.disabled = false;
        setState('ERROR', err instanceof Error ? err.message : 'No se pudo iniciar Stripe Checkout.');
      }
    });
  }

  // ── Flujo Binance Pay USDT (redirección a checkout / simulador local) ──
  const binanceBtn = document.getElementById('btn-binance-checkout');
  if (binanceBtn) {
    binanceBtn.addEventListener('click', async () => {
      binanceBtn.disabled = true;
      setState('CREATING_ORDER', 'Creando orden en USDT con Binance Pay...');
      try {
        const result = await postJson(binanceBtn.dataset.createUrl || '/api/binance/create-order.php', { curso_id: courseId });
        if (!result || result.ok !== true || typeof result.checkout_url !== 'string') {
          throw new Error('Binance Pay no devolvió una URL de pago válida.');
        }
        window.location.assign(result.checkout_url);
      } catch (err) {
        binanceBtn.disabled = false;
        setState('ERROR', err instanceof Error ? err.message : 'No se pudo iniciar la orden con Binance Pay.');
      }
    });
  }

  // ── Flujo PayPal Smart Buttons ──
  const paypalContainer = document.getElementById('paypal-button-container');
  if (paypalContainer && typeof window.paypal !== 'undefined' && typeof window.paypal.Buttons === 'function') {
    const createUrl = paypalContainer.dataset.createUrl || '/api/paypal/create-order.php';
    const captureUrl = paypalContainer.dataset.captureUrl || '/api/paypal/capture-order.php';

    window.paypal.Buttons({
      style: {
        layout: 'vertical',
        color: 'blue',
        shape: 'pill',
        label: 'paypal',
        height: 46,
      },

      async createOrder() {
        if (currentState === 'CAPTURING' || currentState === 'SUCCESS') {
          throw new Error('Tu pago ya está siendo procesado.');
        }
        setState('CREATING_ORDER', 'Preparando tu orden segura en PayPal...');
        try {
          const result = await postJson(createUrl, { curso_id: courseId });
          if (!result || typeof result.id !== 'string' || result.id.trim() === '') {
            throw new Error('PayPal no devolvió un identificador de orden válido.');
          }
          setState('APPROVAL_MODAL', 'Completa la aprobación en la ventana de PayPal.');
          return result.id;
        } catch (err) {
          setState('ERROR', err instanceof Error ? err.message : 'No se pudo crear la orden en PayPal.');
          throw err;
        }
      },

      async onApprove(data) {
        const orderId = data && typeof data.orderID === 'string' ? data.orderID : '';
        if (!orderId) {
          setState('ERROR', 'PayPal no envió el identificador de la orden aprobada.');
          return;
        }
        setState('CAPTURING', 'Verificando y capturando tu pago en el servidor...');
        try {
          const result = await postJson(captureUrl, { order_id: orderId });
          if (!result || result.ok !== true || !isSafeInternalPath(result.redirect_url)) {
            throw new Error('No se pudo confirmar la inscripción en el servidor.');
          }
          setState('SUCCESS');
          window.location.assign(result.redirect_url);
        } catch (err) {
          await verifyOrderAfterNetworkFailure(err instanceof Error ? err.message : 'Error verificando el pago en el servidor.');
        }
      },

      onCancel() {
        setState('CANCELLED');
      },

      onError() {
        if (lastOrderRef) {
          verifyOrderAfterNetworkFailure('Ocurrió un inconveniente con PayPal. Verifica tu orden antes de intentar de nuevo.');
        } else if (currentState !== 'ERROR') {
          setState('ERROR', 'Ocurrió un inconveniente con PayPal. Intenta nuevamente.');
        }
      },
    }).render('#paypal-button-container').catch(() => {
      setState('ERROR', 'No se pudieron renderizar los botones de PayPal en este navegador.');
    });
  }
})();
