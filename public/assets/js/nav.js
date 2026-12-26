(() => {
  'use strict';

  const header = document.getElementById('header');
  const openBtn = document.getElementById('navOpenBtn');
  const closeBtn = document.getElementById('navCloseBtn');
  const mobileNav = document.getElementById('mobileNav');

  if (header) {
    const syncHeaderShadow = () => {
      header.classList.toggle('scrolled', window.scrollY > 12);
    };
    window.addEventListener('scroll', syncHeaderShadow, { passive: true });
    syncHeaderShadow();
  }

  if (openBtn && closeBtn && mobileNav) {
    const setMenuOpen = (isOpen) => {
      mobileNav.classList.toggle('open', isOpen);
      mobileNav.setAttribute('aria-hidden', String(!isOpen));
      openBtn.setAttribute('aria-expanded', String(isOpen));
      document.body.style.overflow = isOpen ? 'hidden' : '';
      if (isOpen) {
        closeBtn.focus();
      }
    };

    openBtn.addEventListener('click', () => setMenuOpen(true));
    closeBtn.addEventListener('click', () => {
      setMenuOpen(false);
      openBtn.focus();
    });

    mobileNav.querySelectorAll('a').forEach((link) => {
      link.addEventListener('click', () => setMenuOpen(false));
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && mobileNav.classList.contains('open')) {
        setMenuOpen(false);
        openBtn.focus();
      }
    });
  }
})();
