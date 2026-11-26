/* ================================================================
   SolveIT Venezuela — Custom Chat Widget v2.0
   Solvito AI responde en tiempo real dentro del chat.
   Conversación se guarda como nota en Kommo (lead + historial).
   ================================================================ */
(function () {
  'use strict';

  /* ── CONFIGURACIÓN ─────────────────────────────────────────────── */
  var CFG = {
    webhook:  '/_replica/chat.php',
    waUrl:    '/wa',
    title:    'Soy Solvito',
    subtitle: 'Respondemos en minutos',
    avatar:   '/logos_clean/solvito.webp',
    msgs: {
      g1:      '¡Hola! 👋 Bienvenido a SolveIT Venezuela.',
      g2:      '¿Cómo prefieres comunicarte con nosotros?',
      err:     'Hubo un error al enviar. Por favor intenta de nuevo.',
      offline: 'Sin conexión. Verifica tu red e intenta de nuevo.',
    }
  };

  /* ── SESSION ID ─────────────────────────────────────────────────── */
  var SID = (function () {
    var k = 'sv_cw_sid';
    try {
      var v = sessionStorage.getItem(k);
      if (!v) { v = Math.random().toString(36).slice(2) + Date.now().toString(36); sessionStorage.setItem(k, v); }
      return v;
    } catch (e) { return Math.random().toString(36).slice(2); }
  })();

  /* ── STATE ──────────────────────────────────────────────────────── */
  var uName = '', uPhone = '', sending = false;
  var convId = '', leadId = 0, msgsSent = 0;
  var STATE_KEY = 'sv_cw_state';
  (function restoreState(){
    try {
      var raw = sessionStorage.getItem(STATE_KEY);
      if (raw){ var st = JSON.parse(raw);
        convId=st.convId||''; leadId=st.leadId||0; msgsSent=st.msgsSent||0;
        uName=st.uName||''; uPhone=st.uPhone||''; }
    } catch(e){}
  })();
  function persistState(){
    try {
      sessionStorage.setItem(STATE_KEY, JSON.stringify({
        convId:convId, leadId:leadId, msgsSent:msgsSent, uName:uName, uPhone:uPhone }));
    } catch(e){}
  }

  /* ── CSS ────────────────────────────────────────────────────────── */
  var css = document.createElement('style');
  css.textContent = [
    /* Bubble */
    '.cw-bubble{position:fixed;bottom:24px;right:24px;z-index:99998;width:58px;height:58px;',
    'border-radius:50%;background:#282E6A;border:none;cursor:pointer;',
    'display:flex;align-items:center;justify-content:center;',
    'box-shadow:0 4px 20px rgba(40,46,106,.4);transition:transform .22s,box-shadow .22s;',
    'outline:none;}',
    '.cw-bubble:hover{transform:scale(1.08);box-shadow:0 6px 28px rgba(40,46,106,.5);}',
    '.cw-bubble svg{width:26px;height:26px;fill:#fff;transition:opacity .2s;}',
    '.cw-bubble.is-open svg.icon-chat{opacity:0;position:absolute;}',
    '.cw-bubble.is-open svg.icon-close{opacity:1 !important;}',
    '.cw-bubble svg.icon-close{opacity:0;position:absolute;}',

    /* Pulse ring */
    '.cw-pulse{position:fixed;bottom:24px;right:24px;z-index:99997;',
    'width:58px;height:58px;border-radius:50%;pointer-events:none;}',
    '.cw-pulse::before,.cw-pulse::after{content:"";position:absolute;inset:0;border-radius:50%;',
    'border:2px solid rgba(0,176,240,.55);animation:cwPulse 2.4s ease-out infinite;}',
    '.cw-pulse::after{animation-delay:1.2s;}',
    '@keyframes cwPulse{0%{transform:scale(1);opacity:.7}100%{transform:scale(1.75);opacity:0}}',

    /* Badge */
    '.cw-badge{position:absolute;top:-3px;right:-3px;background:#FF6B47;color:#fff;',
    'border-radius:50%;width:18px;height:18px;font-size:10px;font-weight:700;',
    'display:flex;align-items:center;justify-content:center;',
    'font-family:system-ui,sans-serif;border:2px solid #fff;',
    'transition:opacity .2s,transform .2s;}',
    '.cw-badge.hidden{opacity:0;transform:scale(0);}',

    /* Window */
    '.cw-win{position:fixed;bottom:96px;right:20px;z-index:99999;',
    'width:360px;max-height:580px;',
    'background:#fff;border-radius:18px;',
    'box-shadow:0 12px 48px rgba(13,16,51,.18);',
    'display:flex;flex-direction:column;overflow:hidden;',
    'transform:scale(.92) translateY(12px);opacity:0;pointer-events:none;',
    'transition:transform .28s cubic-bezier(.34,1.46,.64,1),opacity .22s ease;}',
    '.cw-win.open{transform:scale(1) translateY(0);opacity:1;pointer-events:auto;}',
    '@media(max-width:420px){.cw-win{width:calc(100vw - 16px);right:8px;bottom:86px;max-height:75vh;}}',

    /* Header */
    '.cw-hdr{background:linear-gradient(135deg,#1a1f50,#282E6A);padding:14px 16px;',
    'display:flex;align-items:center;gap:10px;flex-shrink:0;}',
    '.cw-av{width:38px;height:38px;border-radius:50%;object-fit:cover;',
    'background:#1a1f50;border:2px solid rgba(0,176,240,.4);flex-shrink:0;}',
    '.cw-av-fb{width:38px;height:38px;border-radius:50%;background:#1a1f50;',
    'border:2px solid rgba(0,176,240,.4);display:flex;align-items:center;',
    'justify-content:center;font-size:1.3rem;flex-shrink:0;}',
    '.cw-hdr-info{flex:1;min-width:0;}',
    '.cw-hdr-name{color:#fff;font-weight:700;font-size:.92rem;',
    'font-family:"Sora",system-ui,sans-serif;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}',
    '.cw-hdr-status{display:flex;align-items:center;gap:5px;margin-top:2px;}',
    '.cw-hdr-dot{width:7px;height:7px;border-radius:50%;background:#10B981;',
    'box-shadow:0 0 0 2px rgba(16,185,129,.3);animation:cwBlink 2.5s infinite;}',
    '@keyframes cwBlink{0%,100%{opacity:1}50%{opacity:.45}}',
    '.cw-hdr-sub{color:rgba(255,255,255,.72);font-size:.72rem;font-family:system-ui,sans-serif;}',
    '.cw-hdr-close{margin-left:auto;background:none;border:none;color:rgba(255,255,255,.7);',
    'cursor:pointer;font-size:1rem;padding:4px;border-radius:50%;',
    'width:28px;height:28px;display:flex;align-items:center;justify-content:center;',
    'transition:background .18s;flex-shrink:0;}',
    '.cw-hdr-close:hover{background:rgba(255,255,255,.15);color:#fff;}',

    /* Body / messages */
    '.cw-body{flex:1;overflow-y:auto;padding:16px 14px;display:flex;flex-direction:column;gap:10px;',
    'background:#F7F9FD;scroll-behavior:smooth;}',
    '.cw-body::-webkit-scrollbar{width:4px;}',
    '.cw-body::-webkit-scrollbar-track{background:transparent;}',
    '.cw-body::-webkit-scrollbar-thumb{background:#d1d5e8;border-radius:4px;}',

    /* Message bubbles */
    '.cw-msg{display:flex;flex-direction:column;max-width:82%;}',
    '.cw-msg.bot{align-self:flex-start;}',
    '.cw-msg.usr{align-self:flex-end;}',
    '.cw-bubble-txt{padding:10px 13px;border-radius:14px;font-size:.875rem;',
    'line-height:1.5;font-family:"Plus Jakarta Sans",system-ui,sans-serif;word-break:break-word;}',
    '.cw-msg.bot .cw-bubble-txt{background:#fff;color:#0D1033;',
    'border:1px solid #E4E8F5;border-bottom-left-radius:4px;}',
    '.cw-msg.usr .cw-bubble-txt{background:#282E6A;color:#fff;border-bottom-right-radius:4px;}',
    '.cw-msg-time{font-size:.67rem;color:#7880A4;margin-top:3px;font-family:system-ui,sans-serif;}',
    '.cw-msg.usr .cw-msg-time{text-align:right;}',

    /* Typing indicator */
    '.cw-typing{align-self:flex-start;}',
    '.cw-typing .cw-bubble-txt{display:flex;align-items:center;gap:4px;padding:12px 14px;}',
    '.cw-typing span{width:6px;height:6px;border-radius:50%;background:#7880A4;',
    'animation:cwDot .9s infinite ease-in-out;}',
    '.cw-typing span:nth-child(2){animation-delay:.15s;}',
    '.cw-typing span:nth-child(3){animation-delay:.3s;}',
    '@keyframes cwDot{0%,60%,100%{transform:translateY(0)}30%{transform:translateY(-5px)}}',

    /* Options screen */
    '.cw-opts{padding:14px;display:flex;flex-direction:column;gap:9px;flex-shrink:0;',
    'background:#F7F9FD;border-top:1px solid #E4E8F5;}',
    '.cw-opt{display:flex;align-items:center;justify-content:center;gap:8px;',
    'padding:13px 16px;border-radius:12px;font-size:.88rem;font-weight:600;',
    'font-family:"Sora",system-ui,sans-serif;cursor:pointer;transition:all .2s;border:2px solid;}',
    '.cw-opt-chat{background:#282E6A;color:#fff;border-color:#282E6A;}',
    '.cw-opt-chat:hover{background:#1a1f50;border-color:#1a1f50;transform:translateY(-1px);}',
    '.cw-opt-wa{background:#fff;color:#128C7E;border-color:#25D366;}',
    '.cw-opt-wa:hover{background:#f0fdf4;transform:translateY(-1px);}',
    '.cw-opt svg{width:18px;height:18px;flex-shrink:0;}',

    /* Form */
    '.cw-form{padding:14px;display:flex;flex-direction:column;gap:9px;flex-shrink:0;',
    'background:#F7F9FD;border-top:1px solid #E4E8F5;}',
    '.cw-finput{width:100%;padding:11px 13px;border:2px solid #E4E8F5;border-radius:10px;',
    'font-size:1rem;font-family:"Plus Jakarta Sans",system-ui,sans-serif;color:#0D1033;',
    'background:#fff;outline:none;transition:border-color .18s;-webkit-appearance:none;}',
    '.cw-finput:focus{border-color:#00B0F0;}',
    '.cw-finput::placeholder{color:#7880A4;}',
    '.cw-finput.err{border-color:#ef4444;}',
    '.cw-ferr{color:#ef4444;font-size:.76rem;margin-top:-4px;display:none;',
    'font-family:system-ui,sans-serif;}',
    '.cw-ferr.show{display:block;}',
    '.cw-fsubmit{padding:13px;border-radius:10px;background:#00B0F0;color:#fff;border:none;',
    'font-size:.88rem;font-weight:700;font-family:"Sora",system-ui,sans-serif;',
    'cursor:pointer;transition:background .2s,transform .2s;}',
    '.cw-fsubmit:hover:not(:disabled){background:#0098d4;transform:translateY(-1px);}',
    '.cw-fsubmit:disabled{opacity:.6;cursor:not-allowed;}',

    /* Input row */
    '.cw-irow{display:flex;align-items:flex-end;gap:8px;padding:10px 12px;',
    'background:#fff;border-top:1px solid #E4E8F5;flex-shrink:0;}',
    '.cw-itxt{flex:1;border:2px solid #E4E8F5;border-radius:10px;padding:9px 12px;',
    'font-size:.9rem;font-family:"Plus Jakarta Sans",system-ui,sans-serif;color:#0D1033;',
    'resize:none;outline:none;max-height:100px;line-height:1.4;',
    'transition:border-color .18s;-webkit-appearance:none;}',
    '.cw-itxt:focus{border-color:#00B0F0;}',
    '.cw-itxt::placeholder{color:#7880A4;}',
    '.cw-isend{width:38px;height:38px;border-radius:10px;background:#282E6A;border:none;',
    'cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0;',
    'transition:background .18s,transform .18s;}',
    '.cw-isend:hover:not(:disabled){background:#1a1f50;transform:scale(1.05);}',
    '.cw-isend:disabled{opacity:.5;cursor:not-allowed;}',
    '.cw-isend svg{width:18px;height:18px;fill:#fff;}',

    /* Spinner on send */
    '.cw-isend .cw-spin{display:none;width:16px;height:16px;',
    'border:2.5px solid rgba(255,255,255,.3);border-top-color:#fff;',
    'border-radius:50%;animation:cwSpin .6s linear infinite;}',
    '@keyframes cwSpin{to{transform:rotate(360deg)}}',
    '.cw-isend.loading .cw-spin{display:block;}',
    '.cw-isend.loading .cw-isend-icon{display:none;}',

    /* Launcher propio oculto — se usa la imagen de Solvito (solvitoFloat) como disparador */
    '.cw-bubble,.cw-pulse{display:none!important;}',
  ].join('');
  document.head.appendChild(css);

  /* ── HTML ───────────────────────────────────────────────────────── */
  var wrap = document.createElement('div');
  wrap.innerHTML = [
    /* Pulse ring */
    '<div class="cw-pulse" id="cwPulse"></div>',

    /* Bubble button */
    '<button class="cw-bubble" id="cwBubble" aria-label="Abrir chat">',
    '  <span class="cw-badge" id="cwBadge">1</span>',
    '  <svg class="icon-chat" viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>',
    '  <svg class="icon-close" viewBox="0 0 24 24" style="opacity:0"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>',
    '</button>',

    /* Chat window */
    '<div class="cw-win" id="cwWin" role="dialog" aria-label="Chat SolveIT Venezuela">',

    '  <!-- Header -->',
    '  <div class="cw-hdr">',
    '    <img class="cw-av" id="cwAvImg" src="' + CFG.avatar + '" alt="SolveIT" onerror="this.style.display=\'none\';document.getElementById(\'cwAvFb\').style.display=\'flex\'">',
    '    <div class="cw-av-fb" id="cwAvFb" style="display:none">🤖</div>',
    '    <div class="cw-hdr-info">',
    '      <div class="cw-hdr-name">' + CFG.title + '</div>',
    '      <div class="cw-hdr-status"><span class="cw-hdr-dot"></span><span class="cw-hdr-sub">' + CFG.subtitle + '</span></div>',
    '    </div>',
    '    <button class="cw-hdr-close" id="cwClose" aria-label="Cerrar chat">✕</button>',
    '  </div>',

    '  <!-- Messages body -->',
    '  <div class="cw-body" id="cwBody"></div>',

    '  <!-- Options (WhatsApp / Chat) -->',
    '  <div class="cw-opts" id="cwOpts">',
    '    <button class="cw-opt cw-opt-chat" id="cwOptChat">',
    '      <svg viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>',
    '      Continuar en el chat',
    '    </button>',
    '    <button class="cw-opt cw-opt-wa" id="cwOptWa">',
    '      <svg viewBox="0 0 24 24" fill="#25D366"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/><path d="M12 0C5.373 0 0 5.373 0 12c0 2.125.554 4.122 1.523 5.855L.057 23.885a.5.5 0 00.611.611l6.03-1.466A11.945 11.945 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.818a9.808 9.808 0 01-4.98-1.358l-.356-.212-3.695.897.914-3.596-.232-.37A9.813 9.813 0 012.182 12C2.182 6.57 6.57 2.182 12 2.182S21.818 6.57 21.818 12 17.43 21.818 12 21.818z"/></svg>',
    '      Ir a WhatsApp',
    '    </button>',
    '  </div>',

    '  <!-- Form (name + phone) -->',
    '  <div class="cw-form" id="cwForm" style="display:none">',
    '    <input class="cw-finput" id="cwFname" type="text" placeholder="Tu nombre" autocomplete="given-name" maxlength="80">',
    '    <span class="cw-ferr" id="cwErrName">Ingresa tu nombre.</span>',
    '    <input class="cw-finput" id="cwFphone" type="tel" placeholder="Tu WhatsApp (ej: 04121234567)" autocomplete="tel" maxlength="20">',
    '    <span class="cw-ferr" id="cwErrPhone">Ingresa un número válido.</span>',
    '    <button class="cw-fsubmit" id="cwFsubmit">Comenzar chat →</button>',
    '  </div>',

    '  <!-- Input row (after form) -->',
    '  <div class="cw-irow" id="cwIrow" style="display:none">',
    '    <textarea class="cw-itxt" id="cwItxt" placeholder="Escribe tu mensaje..." rows="1" maxlength="1000"></textarea>',
    '    <button class="cw-isend" id="cwIsend" aria-label="Enviar">',
    '      <svg class="cw-isend-icon" viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>',
    '      <div class="cw-spin"></div>',
    '    </button>',
    '  </div>',

    '</div>',
  ].join('');
  document.body.appendChild(wrap);

  /* ── DOM REFS ─────────────────────────────────────────────────── */
  var elBubble  = document.getElementById('cwBubble');
  var elPulse   = document.getElementById('cwPulse');
  var elBadge   = document.getElementById('cwBadge');
  var elWin     = document.getElementById('cwWin');
  var elClose   = document.getElementById('cwClose');
  var elBody    = document.getElementById('cwBody');
  var elOpts    = document.getElementById('cwOpts');
  var elOptChat = document.getElementById('cwOptChat');
  var elOptWa   = document.getElementById('cwOptWa');
  var elForm    = document.getElementById('cwForm');
  var elFname   = document.getElementById('cwFname');
  var elFphone  = document.getElementById('cwFphone');
  var elFsubmit = document.getElementById('cwFsubmit');
  var elErrName = document.getElementById('cwErrName');
  var elErrPh   = document.getElementById('cwErrPhone');
  var elIrow    = document.getElementById('cwIrow');
  var elItxt    = document.getElementById('cwItxt');
  var elIsend   = document.getElementById('cwIsend');

  /* ── UTILS ────────────────────────────────────────────────────── */
  function now() {
    var d = new Date();
    return d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0');
  }

  function sanitize(s) {
    return String(s).replace(/[<>&"]/g, function(c) {
      return {'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c];
    }).trim().slice(0, 1000);
  }

  function scrollBottom() {
    elBody.scrollTop = elBody.scrollHeight;
  }

  /* ── ADD MESSAGE BUBBLE ──────────────────────────────────────── */
  function addMsg(text, from, skipTime) {
    var div = document.createElement('div');
    div.className = 'cw-msg ' + from;
    var time = skipTime ? '' : '<div class="cw-msg-time">' + now() + '</div>';
    div.innerHTML = '<div class="cw-bubble-txt">' + sanitize(text).replace(/\n/g, '<br>') + '</div>' + time;
    elBody.appendChild(div);
    scrollBottom();
    return div;
  }

  /* ── TYPING INDICATOR ─────────────────────────────────────────── */
  function showTyping(ms) {
    var el = document.createElement('div');
    el.className = 'cw-msg bot cw-typing';
    el.innerHTML = '<div class="cw-bubble-txt"><span></span><span></span><span></span></div>';
    elBody.appendChild(el);
    scrollBottom();
    return new Promise(function (res) {
      setTimeout(function () { el.remove(); res(); }, ms || 1400);
    });
  }

  /* ── OPEN / CLOSE ─────────────────────────────────────────────── */
  function openChat() {
    elWin.classList.add('open');
    elBubble.classList.add('is-open');
    elPulse.style.display = 'none';
    elBadge.classList.add('hidden');
    // Primera apertura: saludo + acceso directo a escribir (nombre/WhatsApp opcionales).
    // La IA pide los datos de forma conversacional cuando hace falta agendar.
    if (elBody.children.length === 0) {
      addMsg('¡Hola! 👋 Soy Solvito, de SolveIT Venezuela.\nEscríbeme tu duda aquí mismo y te ayudo al instante. 😊\nSi prefieres, también puedes comunicarte con nosotros por WhatsApp 👇', 'bot');
      elOptChat.style.display = 'none';   // sin formulario previo: el chat ya está abierto
      elOpts.style.display    = 'flex';   // deja visible solo el botón de WhatsApp
      elIrow.style.display    = 'flex';   // input disponible de inmediato
      setTimeout(function () { elItxt.focus(); }, 120);
    }
  }

  function closeChat() {
    elWin.classList.remove('open');
    elBubble.classList.remove('is-open');
  }

  /* ── SWITCH TO FORM ──────────────────────────────────────────── */
  function goToForm() {
    elOpts.style.display = 'none';
    elForm.style.display = 'flex';
    addMsg('Perfecto. ¿Cuál es tu nombre y tu WhatsApp para responderte?', 'bot');
    setTimeout(function () { elFname.focus(); }, 100);
  }

  /* ── SWITCH TO CHAT INPUT ────────────────────────────────────── */
  function goToChat() {
    elForm.style.display = 'none';
    elIrow.style.display = 'flex';
    addMsg('¡Hola, ' + sanitize(uName) + '! 😊 Cuéntame, ¿en qué te puedo ayudar?', 'bot');
    setTimeout(function () { elItxt.focus(); }, 100);
  }

  /* ── FORM SUBMIT ─────────────────────────────────────────────── */
  function validateForm() {
    var ok = true;
    var name = elFname.value.trim();
    var phone = elFphone.value.trim();

    if (!name) {
      elFname.classList.add('err'); elErrName.classList.add('show'); ok = false;
    } else {
      elFname.classList.remove('err'); elErrName.classList.remove('show');
    }
    if (!phone || !/^[\d\s\-+()]{7,20}$/.test(phone)) {
      elFphone.classList.add('err'); elErrPh.classList.add('show'); ok = false;
    } else {
      elFphone.classList.remove('err'); elErrPh.classList.remove('show');
    }
    return ok;
  }

  elFsubmit.addEventListener('click', function () {
    if (!validateForm()) return;
    uName  = elFname.value.trim();
    uPhone = elFphone.value.trim();
    persistState();
    goToChat();
  });

  /* ── SEND MESSAGE ─────────────────────────────────────────────── */
  function sendMessage() {
    if (sending) return;
    var text = elItxt.value.trim();
    if (!text) return;

    elItxt.value = '';
    elItxt.style.height = 'auto';
    addMsg(text, 'usr');
    sending = true;
    elIsend.disabled = true;
    elIsend.classList.add('loading');

    // Show typing indicator while waiting for Solvito
    var typingEl = document.createElement('div');
    typingEl.className = 'cw-msg bot cw-typing';
    typingEl.innerHTML = '<div class="cw-bubble-txt"><span></span><span></span><span></span></div>';
    elBody.appendChild(typingEl);
    scrollBottom();

    var payload = {
      session_id:    SID,
      name:          uName,
      phone:         uPhone,
      message:       text,
      msg_index:     msgsSent + 1,
      conv_id:       convId,
      lead_id:       leadId,
      source:        'web-chat',
      url:           window.location.href,
      timestamp:     new Date().toISOString(),
    };

    fetch(CFG.webhook, {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify(payload),
    })
    .then(function (res) {
      if (!res.ok) throw new Error('HTTP ' + res.status);
      return res.json();
    })
    .then(function (data) {
      typingEl.remove();
      msgsSent++;

      // Store IDs for conversation threading
      if (data.conversation_id) convId = data.conversation_id;
      if (data.lead_id)         leadId = data.lead_id;
      persistState();

      // Display Solvito's actual reply
      var reply = (data.reply || '').trim();
      if (reply) {
        addMsg(reply, 'bot');
      }

      elIsend.disabled = false;
      elIsend.classList.remove('loading');
      sending = false;
    })
    .catch(function () {
      typingEl.remove();
      elIsend.disabled = false;
      elIsend.classList.remove('loading');
      sending = false;
      var msg = navigator.onLine ? CFG.msgs.err : CFG.msgs.offline;
      addMsg(msg, 'bot');
    });
  }

  /* ── AUTO-RESIZE TEXTAREA ─────────────────────────────────────── */
  elItxt.addEventListener('input', function () {
    this.style.height = 'auto';
    this.style.height = Math.min(this.scrollHeight, 96) + 'px';
  });

  /* ── KEYBOARD SHORTCUTS ──────────────────────────────────────── */
  elItxt.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
  });
  elFname.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') elFphone.focus();
  });
  elFphone.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') elFsubmit.click();
  });

  /* ── EVENT LISTENERS ─────────────────────────────────────────── */
  elBubble.addEventListener('click', function () {
    elWin.classList.contains('open') ? closeChat() : openChat();
  });
  elClose.addEventListener('click', closeChat);
  elOptChat.addEventListener('click', goToForm);
  elOptWa.addEventListener('click', function () {
    window.open(CFG.waUrl, '_blank', 'noopener,noreferrer');
  });
  elIsend.addEventListener('click', sendMessage);

  /* Close on Escape */
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && elWin.classList.contains('open')) closeChat();
  });

  /* ── API PÚBLICA ─────────────────────────────────────────────
     Permite abrir/cerrar el chat desde la imagen de Solvito (main.js). */
  window.SolveITChat = {
    open:   openChat,
    close:  closeChat,
    toggle: function () { elWin.classList.contains('open') ? closeChat() : openChat(); }
  };

})();
