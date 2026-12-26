(() => {
  'use strict';

  /*
   * Simulador local del SDK de PayPal Smart Buttons.
   * Implementa la misma interfaz window.paypal.Buttons({ createOrder, onApprove, onCancel, onError }).render(selector)
   * sin cargar scripts externos de paypal.com ni usar estilos inline.
   */

  const ACTION_URL = '/simulador/paypal/action.php';

  const getCsrfToken = () => {
    const root = document.getElementById('checkout-root');
    return root && root.dataset.csrfToken ? root.dataset.csrfToken : '';
  };

  const postAction = async (orderId, action) => {
    const res = await fetch(ACTION_URL, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': getCsrfToken(),
      },
      body: JSON.stringify({ order_id: orderId, action }),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.ok !== true) {
      throw new Error(data.error || 'Error en el simulador local de PayPal.');
    }
    return data;
  };

  const createModal = (orderId, config) => {
    const existing = document.getElementById('pp-sim-modal');
    if (existing) {
      existing.remove();
    }

    const backdrop = document.createElement('div');
    backdrop.id = 'pp-sim-modal';
    backdrop.className = 'sim-modal-backdrop';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');
    backdrop.setAttribute('aria-labelledby', 'pp-sim-title');

    const card = document.createElement('div');
    card.className = 'sim-modal-card';

    const eyebrow = document.createElement('span');
    eyebrow.className = 'eyebrow';
    eyebrow.textContent = 'Simulador local · PayPal';

    const title = document.createElement('h2');
    title.id = 'pp-sim-title';
    title.textContent = 'Ventana simulada de PayPal';

    const desc = document.createElement('p');
    desc.className = 'auth-sub';
    desc.textContent = `Orden creada en el servidor: ${orderId}. Elige el escenario que deseas probar.`;

    const statusBox = document.createElement('div');
    statusBox.className = 'checkout-feedback is-info';
    statusBox.hidden = true;

    const actions = document.createElement('div');
    actions.className = 'sim-modal-actions';

    const btnApprove = document.createElement('button');
    btnApprove.type = 'button';
    btnApprove.className = 'btn btn-cyan btn-block';
    btnApprove.textContent = '1. Aprobar pago (flujo normal)';

    const btnApproveCut = document.createElement('button');
    btnApproveCut.type = 'button';
    btnApproveCut.className = 'btn btn-primary btn-block';
    btnApproveCut.textContent = '2. Aprobar + simular corte de red antes de capturar';

    const btnVoid = document.createElement('button');
    btnVoid.type = 'button';
    btnVoid.className = 'btn btn-outline btn-block';
    btnVoid.textContent = '3. Simular orden vencida / anulada (VOIDED)';

    const btnCancel = document.createElement('button');
    btnCancel.type = 'button';
    btnCancel.className = 'btn btn-ghost btn-block';
    btnCancel.textContent = '4. Cancelar ventana (onCancel)';

    const setBusy = (busy, message = '') => {
      [btnApprove, btnApproveCut, btnVoid, btnCancel].forEach((b) => {
        b.disabled = busy;
      });
      if (message) {
        statusBox.hidden = false;
        statusBox.className = 'checkout-feedback is-info';
        statusBox.textContent = message;
      }
    };

    const showErr = (err) => {
      [btnApprove, btnApproveCut, btnVoid, btnCancel].forEach((b) => {
        b.disabled = false;
      });
      statusBox.hidden = false;
      statusBox.className = 'checkout-feedback is-error';
      statusBox.textContent = err instanceof Error ? err.message : 'Error en el simulador.';
    };

    const closeModal = () => {
      backdrop.remove();
    };

    btnApprove.addEventListener('click', async () => {
      setBusy(true, 'Aprobando orden simulada...');
      try {
        await postAction(orderId, 'approve');
        closeModal();
        if (typeof config.onApprove === 'function') {
          await config.onApprove({ orderID: orderId });
        }
      } catch (err) {
        showErr(err);
      }
    });

    btnApproveCut.addEventListener('click', async () => {
      setBusy(true, 'Marcando APPROVED sin capturar en navegador...');
      try {
        await postAction(orderId, 'approve');
        closeModal();
        if (typeof config.onError === 'function') {
          config.onError(new Error('Corte de red simulado tras aprobar en PayPal.'));
        }
      } catch (err) {
        showErr(err);
      }
    });

    btnVoid.addEventListener('click', async () => {
      setBusy(true, 'Anulando orden y enviando webhook VOIDED...');
      try {
        await postAction(orderId, 'void_webhook');
        closeModal();
        if (typeof config.onError === 'function') {
          config.onError(new Error('Orden anulada/vencida (VOIDED).'));
        }
      } catch (err) {
        showErr(err);
      }
    });

    btnCancel.addEventListener('click', () => {
      closeModal();
      if (typeof config.onCancel === 'function') {
        config.onCancel({ orderID: orderId });
      }
    });

    actions.append(btnApprove, btnApproveCut, btnVoid, btnCancel);
    card.append(eyebrow, title, desc, statusBox, actions);
    backdrop.appendChild(card);
    document.body.appendChild(backdrop);
  };

  window.paypal = {
    Buttons(config = {}) {
      return {
        render(selector) {
          const container = typeof selector === 'string'
            ? document.querySelector(selector)
            : selector;
          if (!container) {
            return Promise.reject(new Error('Contenedor PayPal no encontrado.'));
          }

          container.innerHTML = '';
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'btn btn-paypal-sim btn-lg btn-block';
          button.textContent = 'Pagar con PayPal (Simulador local)';

          button.addEventListener('click', async () => {
            if (typeof config.createOrder !== 'function') {
              return;
            }
            button.disabled = true;
            try {
              const orderId = await config.createOrder();
              createModal(orderId, config);
            } catch {
              // checkout.js ya muestra el feedback de error.
            } finally {
              button.disabled = false;
            }
          });

          container.appendChild(button);
          return Promise.resolve();
        },
      };
    },
  };
})();
