(() => {
  'use strict';

  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Sidebar toggle (Admin & Seller)
  const sidebarBtn = document.getElementById('sidebarToggle');
  if (sidebarBtn) {
    if (localStorage.getItem('trunk_sidebar_collapsed') === '1' && window.innerWidth >= 992) {
      document.body.classList.add('sidebar-collapsed');
    }
    sidebarBtn.addEventListener('click', () => {
      if (window.innerWidth < 992) {
        document.body.classList.toggle('sidebar-mobile-open');
      } else {
        document.body.classList.toggle('sidebar-collapsed');
        localStorage.setItem('trunk_sidebar_collapsed', document.body.classList.contains('sidebar-collapsed') ? '1' : '0');
      }
    });
  }

  // Cookie & Consent Banner (Non-dark-pattern)
  const banner = document.getElementById('trunkConsentBanner');
  const prefSwitch = document.getElementById('consentPrefSwitch');
  const readConsent = () => {
    try { return JSON.parse(localStorage.getItem('trunk_consent') || 'null'); } catch (e) { return null; }
  };
  const saveConsent = (prefs) => {
    const val = { essential: true, preferences: !!prefs, ts: Date.now() };
    localStorage.setItem('trunk_consent', JSON.stringify(val));
    document.cookie = 'trunk_consent=' + encodeURIComponent(prefs ? 'all' : 'essential') + ';path=/;max-age=15552000;SameSite=Lax';
    if (banner) banner.classList.add('d-none');
    const modalEl = document.getElementById('trunkConsentModal');
    if (modalEl && window.bootstrap) {
      const m = window.bootstrap.Modal.getInstance(modalEl);
      if (m) m.hide();
    }
  };
  const curConsent = readConsent();
  if (banner && !curConsent) {
    banner.classList.remove('d-none');
  }
  if (prefSwitch && curConsent) {
    prefSwitch.checked = !!curConsent.preferences;
  }
  document.getElementById('consentEssentialBtn')?.addEventListener('click', () => saveConsent(false));
  document.getElementById('consentAcceptAllBtn')?.addEventListener('click', () => saveConsent(true));
  document.getElementById('consentModalEssential')?.addEventListener('click', () => saveConsent(false));
  document.getElementById('consentModalSave')?.addEventListener('click', () => saveConsent(!!prefSwitch?.checked));

  // Skeleton Handoff for product images
  document.querySelectorAll('.img-wrap img').forEach((img) => {
    const wrap = img.closest('.img-wrap');
    if (!wrap) return;
    if (img.complete) {
      wrap.classList.add('is-loaded');
    } else {
      img.addEventListener('load', () => wrap.classList.add('is-loaded'), { once: true });
      img.addEventListener('error', () => wrap.classList.add('is-loaded'), { once: true });
    }
  });

  // Button to Progress on form submit
  document.querySelectorAll('form').forEach((form) => {
    form.addEventListener('submit', () => {
      const btn = form.querySelector('.btn-progress');
      if (!btn || btn.classList.contains('is-loading')) return;
      btn.classList.add('is-loading');
      btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Working...';
    });
  });

  // Hold to Confirm for destructive actions
  document.querySelectorAll('[data-hold-confirm]').forEach((btn) => {
    const holdMs = parseInt(btn.dataset.holdMs || '900', 10);
    let timer = null;
    let raf = 0;
    let start = 0;

    const reset = () => {
      clearTimeout(timer);
      cancelAnimationFrame(raf);
      btn.style.setProperty('--hold-progress', '0');
    };
    const tick = () => {
      const p = Math.min(1, (performance.now() - start) / holdMs);
      btn.style.setProperty('--hold-progress', String(p));
      if (p < 1) raf = requestAnimationFrame(tick);
    };
    const begin = () => {
      start = performance.now();
      raf = requestAnimationFrame(tick);
      timer = setTimeout(() => {
        reset();
        const form = btn.closest('form');
        if (form) form.submit();
      }, holdMs);
    };
    btn.addEventListener('pointerdown', begin);
    ['pointerup', 'pointerleave', 'pointercancel'].forEach((ev) => btn.addEventListener(ev, reset));
  });

  // Liquid Heart favorite toggle (stored in localStorage for instant feedback)
  const favKey = 'trunk_liked_products';
  const getFavs = () => {
    try { return JSON.parse(localStorage.getItem(favKey) || '[]'); } catch (e) { return []; }
  };
  document.querySelectorAll('.btn-liquid-heart').forEach((btn) => {
    const pid = String(btn.dataset.productId || '');
    if (pid && getFavs().includes(pid)) {
      btn.classList.add('is-liked');
      btn.setAttribute('aria-pressed', 'true');
    }
    btn.addEventListener('click', () => {
      const favs = getFavs();
      const idx = favs.indexOf(pid);
      if (idx >= 0) {
        favs.splice(idx, 1);
        btn.classList.remove('is-liked');
        btn.setAttribute('aria-pressed', 'false');
      } else {
        if (pid) favs.push(pid);
        btn.classList.add('is-liked');
        btn.setAttribute('aria-pressed', 'true');
      }
      localStorage.setItem(favKey, JSON.stringify(favs));
    });
  });

  if (reduced || window.innerWidth < 992) return;

  // Magnetic Button (desktop)
  document.querySelectorAll('.btn-trunk, .btn-magnetic').forEach((btn) => {
    btn.addEventListener('pointermove', (e) => {
      const r = btn.getBoundingClientRect();
      const dx = Math.max(-5, Math.min(5, ((e.clientX - r.left) / r.width - 0.5) * 10));
      const dy = Math.max(-4, Math.min(4, ((e.clientY - r.top) / r.height - 0.5) * 8));
      btn.style.transform = `translate(${dx}px, ${dy}px)`;
    });
    btn.addEventListener('pointerleave', () => { btn.style.transform = ''; });
  });

  // Velocity Tilt (desktop cards)
  document.querySelectorAll('.cat-card, .trunk-card-clean').forEach((card) => {
    card.addEventListener('pointermove', (e) => {
      const r = card.getBoundingClientRect();
      const rx = ((e.clientY - r.top) / r.height - 0.5) * -5;
      const ry = ((e.clientX - r.left) / r.width - 0.5) * 5;
      card.style.transform = `perspective(700px) rotateX(${rx.toFixed(2)}deg) rotateY(${ry.toFixed(2)}deg) translateY(-3px)`;
    });
    card.addEventListener('pointerleave', () => { card.style.transform = ''; });
  });
})();
