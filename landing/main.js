/* ===========================================================
   SolveIT Landing — main.js
   Kommo CRM Plugin: el wrapper #amobutton se renderiza
   normalmente para que el chat tenga dimensiones; se oculta
   visualmente con CSS y se muestra solo al abrir Solvito.
   =========================================================== */

'use strict';

/* ── Utilidades ────────────────────────────────────────────── */

/**
 * Sanitiza un string: recorta espacios y limita longitud.
 * No permite caracteres de control.
 */
function sanitizeText(value, maxLen) {
  if (typeof value !== 'string') return '';
  return value.trim().replace(/[\x00-\x1F\x7F]/g, '').slice(0, maxLen || 200);
}

/** Abre URL externa de forma segura (sin tabnabbing). */
function safeOpen(url) {
  var win = window.open(url, '_blank', 'noopener,noreferrer');
  if (win) win.opener = null;
}

/* ── Año dinámico ──────────────────────────────────────────── */
var yrEl = document.getElementById('yr');
if (yrEl) yrEl.textContent = new Date().getFullYear();

/* ── Header scroll ─────────────────────────────────────────── */
var headerEl = document.getElementById('header');
if (headerEl) {
  window.addEventListener('scroll', function () {
    headerEl.classList.toggle('scrolled', window.scrollY > 30);
  }, { passive: true });
}

/* ── Navegación móvil ──────────────────────────────────────── */
var ham       = document.getElementById('ham');
var mobileNav = document.getElementById('mobileNav');
var closeNav  = document.getElementById('closeNav');

if (ham && mobileNav) {
  ham.addEventListener('click', function () { mobileNav.classList.add('open'); });
}
if (closeNav && mobileNav) {
  closeNav.addEventListener('click', function () { mobileNav.classList.remove('open'); });
}
document.querySelectorAll('.mlink').forEach(function (l) {
  l.addEventListener('click', function () {
    if (mobileNav) mobileNav.classList.remove('open');
  });
});

/* ── Accordion (servicios) ─────────────────────────────────── */
function toggleAcc(headerEl) {
  var item   = headerEl.parentElement;
  var isOpen = item.classList.contains('open');
  document.querySelectorAll('.acc-item.open').forEach(function (i) { i.classList.remove('open'); });
  if (!isOpen) item.classList.add('open');
}

document.querySelectorAll('.acc-header').forEach(function (el) {
  el.addEventListener('click', function () { toggleAcc(el); });
});

/* ── FAQ ───────────────────────────────────────────────────── */
function toggleFaq(el) {
  var item   = el.parentElement;
  var isOpen = item.classList.contains('open');
  document.querySelectorAll('.faq-item.open').forEach(function (i) { i.classList.remove('open'); });
  if (!isOpen) item.classList.add('open');
}

document.querySelectorAll('.faq-q').forEach(function (el) {
  el.addEventListener('click', function () { toggleFaq(el); });
});

/* ── Modales ───────────────────────────────────────────────── */
function openModal(id) {
  var el = document.getElementById('modal-' + id);
  if (!el) return;
  el.classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeModal(id) {
  var el = document.getElementById('modal-' + id);
  if (!el) return;
  el.classList.remove('open');
  document.body.style.overflow = '';
}

// Cerrar modal al hacer clic en el overlay
document.querySelectorAll('.modal-overlay').forEach(function (overlay) {
  overlay.addEventListener('click', function (e) {
    if (e.target === overlay) {
      overlay.classList.remove('open');
      document.body.style.overflow = '';
    }
  });
});

// Delegación: data-calendly → popup de Calendly
var CALENDLY_URL = 'https://calendly.com/solveitvenezuela/30min';
document.addEventListener('click', function (e) {
  var trigger = e.target.closest('[data-calendly]');
  if (!trigger) return;
  e.preventDefault();
  if (window.Calendly && typeof window.Calendly.initPopupWidget === 'function') {
    window.Calendly.initPopupWidget({ url: CALENDLY_URL });
  } else {
    // Fallback si el widget aún no cargó: abrir en pestaña nueva
    window.open(CALENDLY_URL, '_blank', 'noopener,noreferrer');
  }
});

// Delegación: data-modal-open="id"
document.addEventListener('click', function (e) {
  var opener = e.target.closest('[data-modal-open]');
  if (opener) {
    e.preventDefault();
    openModal(opener.dataset.modalOpen);
  }
});

// Delegación: data-modal-close="id"
document.addEventListener('click', function (e) {
  var closer = e.target.closest('[data-modal-close]');
  if (closer) {
    closeModal(closer.dataset.modalClose);
  }
});

/* ── Tarjetas de contacto (data-action) ────────────────────── */
document.addEventListener('click', function (e) {
  var card = e.target.closest('[data-action]');
  if (!card) return;

  var action = card.dataset.action;

  if (action === 'open-solvito') {
    if (typeof window.openSolvitoChat === 'function') window.openSolvitoChat();
    return;
  }
  if (action === 'open-email') {
    window.location.href = 'mailto:ventas@solveitvzla.com';
    return;
  }
  if (action === 'open-wa') {
    safeOpen('https://wa.me/584121088384?text=Hola%2C%20quiero%20agendar%20mi%20SCAN%20comercial%20gratuito%20con%20SolveIT%20Venezuela%20%F0%9F%9A%80');
    return;
  }
  if (action === 'open-instagram') {
    safeOpen('https://www.instagram.com/solveitvzla/');
    return;
  }
});

/* ── Formulario de contacto ────────────────────────────────── */

/** Muestra o limpia un mensaje de error en el campo. */
function setFieldError(fieldId, msg) {
  var field  = document.getElementById(fieldId);
  if (!field) return;
  var wrap   = field.closest('.form-field') || field.parentElement;
  var errEl  = wrap.querySelector('.field-error');

  if (msg) {
    field.setAttribute('aria-invalid', 'true');
    if (!errEl) {
      errEl = document.createElement('span');
      errEl.className = 'field-error';
      errEl.setAttribute('role', 'alert');
      wrap.appendChild(errEl);
    }
    errEl.textContent = msg;
  } else {
    field.removeAttribute('aria-invalid');
    if (errEl) errEl.remove();
  }
}

function clearFormErrors() {
  ['f-name', 'f-email', 'f-asesores'].forEach(function (id) { setFieldError(id, ''); });
}

function validateForm() {
  var valid = true;
  var name     = sanitizeText(document.getElementById('f-name')?.value, 100);
  var email    = sanitizeText(document.getElementById('f-email')?.value, 254);
  var asesores = sanitizeText(document.getElementById('f-asesores')?.value, 50);

  if (!name) {
    setFieldError('f-name', 'Por favor ingresa tu nombre.');
    valid = false;
  }
  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) {
    setFieldError('f-email', 'Ingresa un email válido.');
    valid = false;
  }
  if (!asesores) {
    setFieldError('f-asesores', 'Selecciona el tamaño de tu equipo.');
    valid = false;
  }
  return valid;
}

function sendWA() {
  clearFormErrors();
  if (!validateForm()) return;

  var name     = sanitizeText(document.getElementById('f-name')?.value, 100) || 'Cliente';
  var email    = sanitizeText(document.getElementById('f-email')?.value, 254);
  var asesores = sanitizeText(document.getElementById('f-asesores')?.value, 50) || 'no especificado';

  // URLSearchParams construye la URL de forma segura (evita URL injection)
  var params = new URLSearchParams({
    text: 'Hola SolveIT, soy ' + name + '. Me interesa una inspección preliminar para mi negocio. '
        + 'Datos: email ' + (email || 'no indicado') + ', equipo: ' + asesores + '.'
  });

  safeOpen('https://wa.me/584121088384?' + params.toString());
  closeModal('contact');
}

var sendWaBtn = document.getElementById('js-send-wa');
if (sendWaBtn) {
  sendWaBtn.addEventListener('click', sendWA);
}

/* ── Reveal on scroll (IntersectionObserver) ───────────────── */
var revealObserver = new IntersectionObserver(function (entries) {
  entries.forEach(function (e) {
    if (e.isIntersecting) {
      e.target.classList.add('visible');
      revealObserver.unobserve(e.target);
    }
  });
}, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });

document.querySelectorAll('.reveal, .reveal-left, .reveal-right').forEach(function (el) {
  revealObserver.observe(el);
});

/* ── Smooth scroll ─────────────────────────────────────────── */
document.querySelectorAll('a[href^="#"]').forEach(function (a) {
  a.addEventListener('click', function (e) {
    var href = a.getAttribute('href');
    if (!href || href === '#') return; // modal triggers — no hacer scroll
    var target = document.querySelector(href);
    if (target) {
      e.preventDefault();
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });
});

/* ── Solvito — Asistente IA flotante ───────────────────────── */
(function () {
  var solvitoFloat  = document.getElementById('solvitoFloat');
  var solvitoPrompt = document.getElementById('solvitoPrompt');
  if (!solvitoFloat || !solvitoPrompt) return;

  var solvitoClose    = solvitoPrompt.querySelector('.solvito-prompt-close');
  var solvitoOpenChat = document.getElementById('solvitoOpenChat');
  var solvitoDismiss  = document.getElementById('solvitoDismiss');

  function showPrompt() { solvitoPrompt.classList.add('open'); }
  function hidePrompt() {
    solvitoPrompt.classList.remove('open');
    try { sessionStorage.setItem('solvitoPromptDismissed', '1'); } catch (e) { /* privado */ }
  }

  // Auto-show después de 20s si no fue descartado en esta sesión
  var dismissed = false;
  try { dismissed = sessionStorage.getItem('solvitoPromptDismissed') === '1'; } catch (e) {}
  if (!dismissed) setTimeout(showPrompt, 20000);

  // Abre el chat IA propio (chat-widget.js). Si aún no cargó, cae a WhatsApp.
  function openAIChat() {
    if (window.SolveITChat && typeof window.SolveITChat.open === 'function') {
      window.SolveITChat.open();
      return;
    }
    safeOpen('https://wa.me/584121088384?text=Hola%2C%20quiero%20agendar%20mi%20SCAN%20comercial%20gratuito%20con%20SolveIT%20Venezuela%20%F0%9F%9A%80');
  }

  // Clic en la imagen de Solvito → abre el chat directamente (sin popup intermedio)
  solvitoFloat.addEventListener('click', function () {
    hidePrompt();
    openAIChat();
  });

  if (solvitoClose)    solvitoClose.addEventListener('click',    function (e) { e.stopPropagation(); hidePrompt(); });
  if (solvitoDismiss)  solvitoDismiss.addEventListener('click',  hidePrompt);
  if (solvitoOpenChat) solvitoOpenChat.addEventListener('click', function () { hidePrompt(); openAIChat(); });

  // Abrir desde cualquier elemento [data-solvito-open]
  document.querySelectorAll('[data-solvito-open]').forEach(function (el) {
    el.addEventListener('click', openAIChat);
  });

  window.openSolvitoChat = openAIChat;
}());

/* ── Blog: filtros por categoría ───────────────────────────── */
(function () {
  var pills = document.querySelectorAll('.blog-filters .filter-pill');
  var cards = document.querySelectorAll('#blog-grid .article-card');
  if (!pills.length || !cards.length) return;
  function norm(s) { return (s || '').toLowerCase().trim(); }
  pills.forEach(function (pill, idx) {
    pill.addEventListener('click', function () {
      pills.forEach(function (p) { p.classList.remove('active'); });
      pill.classList.add('active');
      var f = norm(pill.textContent);
      var showAll = idx === 0 || f === 'todos' || f === 'all';
      cards.forEach(function (card) {
        var el = card.querySelector('.article-card-cat');
        var cat = norm(el ? el.textContent : '');
        var match = showAll || cat === f || cat.indexOf(f) !== -1 || f.indexOf(cat) !== -1;
        card.style.display = match ? '' : 'none';
      });
    });
  });
})();
