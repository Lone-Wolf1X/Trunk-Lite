/*!
 * TRUNK Seasonal FX v2
 * Realistic, admin-scheduled seasonal effects for Nepal seasons & festivals.
 * - Snow / petals / leaves settle on buttons & cards and slowly melt or fade.
 * - Melting snow and rain leave wet, glossy edges with dripping water ("geela").
 * - Single fixed <canvas>, pointer-events: none, paused when the tab is hidden,
 *   disabled for prefers-reduced-motion.
 */
(() => {
  'use strict';

  const script = document.currentScript || document.querySelector('script[data-config]');
  let cfg = {};
  try { cfg = JSON.parse((script && script.dataset.config) || '{}'); } catch (e) { cfg = {}; }

  const TYPE = cfg.type;
  const TYPES = ['snow', 'valentine', 'spring', 'holi', 'summer', 'monsoon', 'autumn', 'dashain', 'tihar', 'new_year'];
  if (!TYPES.includes(TYPE)) return;

  const mqMobile = matchMedia('(max-width: 768px)');
  if (mqMobile.matches && cfg.mobile === false) return;
  document.body.dataset.seasonalMode = TYPE;
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.body.classList.add('fx-static');
    return;
  }

  /* ---------- basics ---------- */
  const DPR = Math.min(window.devicePixelRatio || 1, 2);
  const TAU = Math.PI * 2;
  const R = (a, b) => a + Math.random() * (b - a);
  const pick = (arr) => arr[(Math.random() * arr.length) | 0];
  const clamp = (v, a, b) => (v < a ? a : v > b ? b : v);
  const INT = ({ low: 0.55, medium: 1, high: 1.6 })[cfg.intensity] || 1;
  const ACC = cfg.accumulate !== false;

  const canvas = document.createElement('canvas');
  canvas.className = 'fx-canvas';
  canvas.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:1040';
  canvas.setAttribute('aria-hidden', 'true');
  document.body.appendChild(canvas);
  const ctx = canvas.getContext('2d');

  let W = 0, H = 0, density = 1, dirty = true, lastScan = 0;

  function resize() {
    W = innerWidth;
    H = innerHeight;
    canvas.width = Math.round(W * DPR);
    canvas.height = Math.round(H * DPR);
    density = INT * clamp((W * H) / (1440 * 900), 0.35, 1.25) * (mqMobile.matches ? 0.75 : 1);
    dirty = true;
  }
  resize();

  const resetT = () => { ctx.setTransform(DPR, 0, 0, DPR, 0, 0); ctx.globalAlpha = 1; };

  /* ---------- sprites (pre-rendered for speed) ---------- */
  function sprite(size, pad, draw) {
    const c = document.createElement('canvas');
    const half = size + pad;
    c.width = c.height = Math.ceil(half * 2 * DPR);
    const g = c.getContext('2d');
    g.scale(DPR, DPR);
    g.translate(half, half);
    draw(g, size);
    return { c, half, r: size };
  }

  function drawSprite(sp, x, y, sc, rot, sy, a) {
    if (a <= 0.01) return;
    const c = Math.cos(rot) * sc, s = Math.sin(rot) * sc;
    ctx.globalAlpha = a > 1 ? 1 : a;
    ctx.setTransform(DPR * c, DPR * s, -DPR * s * sy, DPR * c * sy, DPR * x, DPR * y);
    ctx.drawImage(sp.c, -sp.half, -sp.half, sp.half * 2, sp.half * 2);
  }

  function rgba(hex, a) {
    const n = parseInt(hex.slice(1), 16);
    return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${a})`;
  }

  function heartPath(g, s) {
    g.beginPath();
    g.moveTo(0, s * 0.85);
    g.bezierCurveTo(-s * 1.25, 0, -s * 0.85, -s * 1.0, 0, -s * 0.35);
    g.bezierCurveTo(s * 0.85, -s * 1.0, s * 1.25, 0, 0, s * 0.85);
    g.closePath();
  }

  const heartSprite = (base, light) => sprite(12, 10, (g, s) => {
    const gr = g.createRadialGradient(-s * 0.35, -s * 0.4, s * 0.1, 0, 0, s * 1.2);
    gr.addColorStop(0, light);
    gr.addColorStop(1, base);
    g.shadowColor = rgba(base, 0.7);
    g.shadowBlur = 10;
    g.fillStyle = gr;
    heartPath(g, s);
    g.fill();
    g.shadowBlur = 0;
    g.fillStyle = 'rgba(255,255,255,.6)';
    g.beginPath();
    g.ellipse(-s * 0.42, -s * 0.36, s * 0.2, s * 0.1, -0.7, 0, TAU);
    g.fill();
  });

  const petalSprite = (c1, c2) => sprite(10, 2, (g, s) => {
    const gr = g.createLinearGradient(0, -s, 0, s);
    gr.addColorStop(0, c1);
    gr.addColorStop(1, c2);
    g.fillStyle = gr;
    g.beginPath();
    g.moveTo(0, -s * 0.8);
    g.quadraticCurveTo(s * 0.2, -s, s * 0.45, -s * 0.9);
    g.bezierCurveTo(s * 1.0, -s * 0.5, s * 0.7, s * 0.75, 0, s);
    g.bezierCurveTo(-s * 0.7, s * 0.75, -s * 1.0, -s * 0.5, -s * 0.45, -s * 0.9);
    g.quadraticCurveTo(-s * 0.2, -s, 0, -s * 0.8);
    g.fill();
    g.strokeStyle = 'rgba(255,255,255,.4)';
    g.lineWidth = 0.6;
    g.beginPath();
    g.moveTo(0, -s * 0.6);
    g.quadraticCurveTo(s * 0.12, 0, 0, s * 0.85);
    g.stroke();
  });

  const leafSprite = (c1, c2) => sprite(11, 2, (g, s) => {
    const gr = g.createLinearGradient(-s, -s, s, s);
    gr.addColorStop(0, c1);
    gr.addColorStop(1, c2);
    g.fillStyle = gr;
    g.beginPath();
    g.moveTo(0, -s);
    g.quadraticCurveTo(s * 0.25, -s * 0.55, s * 0.75, -s * 0.6);
    g.quadraticCurveTo(s * 0.5, -s * 0.2, s * 0.95, s * 0.05);
    g.quadraticCurveTo(s * 0.45, s * 0.15, s * 0.5, s * 0.6);
    g.quadraticCurveTo(s * 0.15, s * 0.35, 0, s * 0.8);
    g.quadraticCurveTo(-s * 0.15, s * 0.35, -s * 0.5, s * 0.6);
    g.quadraticCurveTo(-s * 0.45, s * 0.15, -s * 0.95, s * 0.05);
    g.quadraticCurveTo(-s * 0.5, -s * 0.2, -s * 0.75, -s * 0.6);
    g.quadraticCurveTo(-s * 0.25, -s * 0.55, 0, -s);
    g.closePath();
    g.fill();
    g.strokeStyle = 'rgba(80,30,10,.35)';
    g.lineWidth = 0.7;
    g.beginPath();
    g.moveTo(0, s * 1.0);
    g.lineTo(0, -s * 0.8);
    g.moveTo(0, -s * 0.1);
    g.lineTo(s * 0.55, -s * 0.45);
    g.moveTo(0, -s * 0.1);
    g.lineTo(-s * 0.55, -s * 0.45);
    g.moveTo(0, s * 0.25);
    g.lineTo(s * 0.45, s * 0.4);
    g.moveTo(0, s * 0.25);
    g.lineTo(-s * 0.45, s * 0.4);
    g.stroke();
  });

  const glowSprite = (inner, mid, size = 12) => sprite(size, 0, (g, s) => {
    const gr = g.createRadialGradient(0, 0, 0, 0, 0, s);
    gr.addColorStop(0, inner);
    gr.addColorStop(0.3, mid);
    gr.addColorStop(1, 'rgba(0,0,0,0)');
    g.fillStyle = gr;
    g.beginPath();
    g.arc(0, 0, s, 0, TAU);
    g.fill();
  });

  const blobSprite = (hex, size = 18) => sprite(size, 0, (g, s) => {
    const gr = g.createRadialGradient(0, 0, 0, 0, 0, s);
    gr.addColorStop(0, rgba(hex, 0.95));
    gr.addColorStop(0.5, rgba(hex, 0.45));
    gr.addColorStop(1, rgba(hex, 0));
    g.fillStyle = gr;
    g.beginPath();
    g.arc(0, 0, s, 0, TAU);
    g.fill();
  });

  const confettiSprite = (hex, round) => sprite(5, 1, (g, s) => {
    g.fillStyle = hex;
    if (round) { g.beginPath(); g.arc(0, 0, s * 0.7, 0, TAU); g.fill(); }
    else g.fillRect(-s * 0.55, -s, s * 1.1, s * 2);
    g.fillStyle = 'rgba(255,255,255,.35)';
    g.fillRect(-s * 0.55, -s, s * 0.3, s * 2);
  });

  /* ---------- wind + pointer ---------- */
  let wind = 0, gust = 0, gustT = 0;
  function updWind(t, dt) {
    if (t > gustT) { gust = R(-0.7, 0.9); gustT = t + R(3000, 9000); }
    const base = Math.sin(t * 0.00021) * 0.35 + Math.sin(t * 0.00063 + 1.3) * 0.18;
    wind += (base + gust * 0.5 - wind) * 0.004 * dt;
  }

  const ptr = { x: -999, y: -999, on: false };
  addEventListener('pointermove', (e) => { ptr.x = e.clientX; ptr.y = e.clientY; ptr.on = e.pointerType === 'mouse'; }, { passive: true });
  document.addEventListener('pointerleave', () => { ptr.on = false; });
  function repel(p) {
    if (!ptr.on) return;
    const dx = p.x - ptr.x, dy = p.y - ptr.y, d2 = dx * dx + dy * dy;
    if (d2 < 6400 && d2 > 1) {
      const d = Math.sqrt(d2), f = ((80 - d) / 80) * 1.8;
      p.x += (dx / d) * f;
      p.y += (dy / d) * f * 0.4;
    }
  }

  /* ---------- surfaces: things that snow / petals settle on ---------- */
  const COL = 3;
  const KERNEL = [0.12, 0.35, 0.75, 1, 0.75, 0.35, 0.12];
  const SURF_SEL = '.btn, .card, .product-card, .trunk-navbar, .form-control, .form-select, .alert, .badge, .wa-float, .list-group, .campaign-card, .hero-card';
  const store = new WeakMap();
  let surfaces = [];

  function scan() {
    dirty = false;
    const nav = document.querySelector('.trunk-navbar');
    const navB = nav ? nav.getBoundingClientRect().bottom : 0;
    const max = mqMobile.matches ? 16 : 36;
    const list = document.querySelectorAll(SURF_SEL);
    const out = [];
    for (let i = 0; i < list.length && out.length < max; i++) {
      const el = list[i];
      if (el.closest('.modal, .dropdown-menu, .offcanvas, .fx-ignore')) continue;
      const r = el.getBoundingClientRect();
      if (r.width < 44 || r.height < 16 || r.top > H - 8 || r.bottom < 0) continue;
      const isNav = el === nav;
      if (!isNav && r.top < navB + 4) continue;
      const n = Math.max(2, Math.ceil(r.width / COL) + 1);
      let s = store.get(el);
      if (!s) {
        const cs = getComputedStyle(el);
        if (cs.visibility === 'hidden' || parseFloat(cs.opacity) < 0.2) continue;
        s = { n, h: new Float32Array(n), items: [], rad: parseFloat(cs.borderTopLeftRadius) || 0 };
        store.set(el, s);
      } else if (s.n !== n) {
        const h2 = new Float32Array(n);
        for (let k = 0; k < n; k++) h2[k] = s.h[Math.min(s.n - 1, Math.round((k * (s.n - 1)) / (n - 1)))];
        s.h = h2;
        s.n = n;
      }
      s.x = r.left; s.y = r.top; s.w = r.width; s.b = r.bottom;
      s.max = clamp(4 + r.width / 40, 5, isNav ? 9 : 13);
      out.push(s);
    }
    surfaces = out;
  }
  addEventListener('scroll', () => { dirty = true; }, { passive: true, capture: true });

  function capLimit(s, i) {
    const x = i * COL;
    const edge = Math.min(x, s.w - x);
    const inset = Math.min(s.rad, 14) * 0.6 + 2;
    const t = clamp((edge - inset) / 12, 0, 1);
    return s.max * t * t * (3 - 2 * t);
  }

  function deposit(s, x, amt) {
    const c = Math.round((x - s.x) / COL);
    for (let k = -3; k <= 3; k++) {
      const i = c + k;
      if (i < 0 || i >= s.n) continue;
      s.h[i] = Math.min(capLimit(s, i), s.h[i] + amt * KERNEL[k + 3]);
    }
  }

  function hit(x, y0, y1) {
    for (let i = 0; i < surfaces.length; i++) {
      const s = surfaces[i];
      if (x < s.x + 3 || x > s.x + s.w - 3) continue;
      const top = s.y - s.h[Math.round((x - s.x) / COL)];
      if (y0 < top && y1 >= top) return s;
    }
    return null;
  }

  function rest(s, p) {
    if (s.items.length > 9) s.items.shift();
    s.items.push({ ox: clamp(p.x - s.x, 6, s.w - 6), spr: p.spr, sc: p.s, rot: R(-0.5, 0.5) + (Math.random() < 0.5 ? 0 : Math.PI), life: R(1300, 2600), age: 0 });
  }

  function capPoints(s) {
    const pts = [];
    const y0 = s.y + 0.5;
    for (let i = 0; i < s.n; i++) pts.push(Math.min(s.x + i * COL, s.x + s.w), y0 - s.h[i]);
    return pts;
  }

  function traceTop(pts) {
    ctx.moveTo(pts[0], pts[1]);
    for (let i = 2; i < pts.length; i += 2) {
      const px = pts[i - 2], py = pts[i - 1];
      ctx.quadraticCurveTo(px, py, (px + pts[i]) / 2, (py + pts[i + 1]) / 2);
    }
    ctx.lineTo(pts[pts.length - 2], pts[pts.length - 1]);
  }

  function drawSnowCap(s) {
    let mx = 0;
    for (let i = 0; i < s.n; i++) if (s.h[i] > mx) mx = s.h[i];
    if (mx < 0.4) return;
    const pts = capPoints(s);
    const y0 = s.y + 0.5;
    ctx.beginPath();
    ctx.moveTo(s.x, y0);
    traceTop(pts);
    ctx.lineTo(s.x + s.w, y0);
    ctx.closePath();
    const g = ctx.createLinearGradient(0, y0 - mx, 0, y0 + 1);
    g.addColorStop(0, '#ffffff');
    g.addColorStop(0.6, '#f2f7fc');
    g.addColorStop(1, '#c9dcee');
    ctx.fillStyle = g;
    ctx.shadowColor = 'rgba(40,70,110,.3)';
    ctx.shadowBlur = 4;
    ctx.shadowOffsetY = 1.5;
    ctx.fill();
    ctx.shadowColor = 'transparent';
    ctx.shadowBlur = 0;
    ctx.shadowOffsetY = 0;

    // crisp icy outline so snow reads on white cards
    ctx.strokeStyle = 'rgba(130,165,200,.55)';
    ctx.lineWidth = 0.7;
    ctx.beginPath();
    traceTop(pts);
    ctx.stroke();

    // wet glossy highlight just under the crest
    ctx.strokeStyle = 'rgba(255,255,255,.95)';
    ctx.lineWidth = 1.3;
    ctx.save();
    ctx.translate(0, 1.4);
    ctx.beginPath();
    traceTop(pts);
    ctx.stroke();
    ctx.restore();

    // thin melt-water film along the base ("geela")
    ctx.fillStyle = 'rgba(150,195,235,.45)';
    ctx.fillRect(s.x + 4, y0 - 1.1, s.w - 8, 1.5);
    ctx.fillStyle = 'rgba(255,255,255,.7)';
    ctx.fillRect(s.x + 6, y0 - 1.1, s.w - 12, 0.5);
  }

  function drawWater(s) {
    let mx = 0;
    for (let i = 0; i < s.n; i++) if (s.h[i] > mx) mx = s.h[i];
    if (mx < 0.15) return;
    const pts = capPoints(s);
    ctx.strokeStyle = 'rgba(110,160,210,.55)';
    ctx.lineWidth = 1 + mx * 0.7;
    ctx.lineCap = 'round';
    ctx.beginPath();
    traceTop(pts);
    ctx.stroke();
    ctx.strokeStyle = 'rgba(255,255,255,.85)';
    ctx.lineWidth = 0.7;
    ctx.save();
    ctx.translate(0, -0.6);
    ctx.beginPath();
    traceTop(pts);
    ctx.stroke();
    ctx.restore();
  }

  function updateSurfaces(dt) {
    for (const s of surfaces) {
      if (sys.melt) {
        let sum = 0;
        for (let i = 0; i < s.n; i++) {
          if (s.h[i] > 0) { s.h[i] = Math.max(0, s.h[i] - sys.melt * dt); sum += s.h[i]; }
        }
        for (let i = 1; i < s.n - 1; i++) s.h[i] = s.h[i] * 0.96 + (s.h[i - 1] + s.h[i + 1]) * 0.02;
        const avg = sum / s.n;
        const rate = sys.drip === 'snow' ? (avg > 2.2 ? 0.003 : 0) : sys.drip === 'water' ? (avg > 0.35 ? 0.008 : 0) : 0;
        if (rate && s.b < H - 4 && Math.random() < rate * dt) {
          const ex = sys.drip === 'snow' ? (Math.random() < 0.5 ? R(3, 12) : s.w - R(3, 12)) : R(6, s.w - 6);
          fx.push({ k: 'drip', x: s.x + ex, y: s.b, r: 0.4, hang: R(40, 90), vy: 0 });
        }
      }
      for (let i = s.items.length - 1; i >= 0; i--) {
        const it = s.items[i];
        it.age += dt;
        if (it.age > it.life) s.items.splice(i, 1);
      }
    }
  }

  function drawSurfaces() {
    for (const s of surfaces) {
      if (sys.cap === 'snow') drawSnowCap(s);
      else if (sys.cap === 'water') drawWater(s);
      if (s.items.length) {
        for (const it of s.items) {
          const a = Math.min(1, (it.life - it.age) / 150, it.age / 8);
          drawSprite(it.spr, s.x + it.ox, s.y - it.spr.r * it.sc * 0.38, it.sc, it.rot, 0.42, a);
        }
        resetT();
      }
    }
  }

  /* ---------- transient effects: sparks, drips, splashes, bursts ---------- */
  const fx = [];
  const FW_PALETTE = ['#f5a300', '#ff3d6e', '#7b2ff7', '#00a6d6', '#ff6b00', '#22b573', '#e91e63'];

  function firework(x, y, pal = FW_PALETTE) {
    const n = 44 + ((Math.random() * 26) | 0);
    const c1 = pick(pal), c2 = pick(pal);
    for (let i = 0; i < n; i++) {
      const a = (TAU * i) / n + R(-0.06, 0.06), sp = R(1.5, 4.2);
      fx.push({ k: 'spark', x, y, px: x, py: y, vx: Math.cos(a) * sp, vy: Math.sin(a) * sp, life: 0, max: R(50, 85), c: i % 3 ? c1 : c2 });
    }
    fx.push({ k: 'flash', x, y, life: 0, max: 16, c: c1 });
  }

  function rocket(pal) {
    fx.push({ k: 'rocket', x: R(W * 0.15, W * 0.85), y: H + 10, vx: R(-0.6, 0.6), vy: -R(8, 11), pal, life: 0 });
  }

  function splash(x, y, n = 3) {
    for (let i = 0; i < n; i++) fx.push({ k: 'splash', x, y, vx: R(-1.4, 1.4), vy: -R(0.8, 2.2), life: 0, max: R(16, 26) });
  }

  let heartBurstSprites = null;
  function heartBurst(x, y) {
    for (let i = 0; i < 12; i++) {
      const a = R(0, TAU), sp = R(1.2, 3.6);
      fx.push({ k: 'sprite', spr: pick(heartBurstSprites), x, y, vx: Math.cos(a) * sp, vy: Math.sin(a) * sp - 1.5, g: 0.06, rot: R(-0.4, 0.4), s: R(0.35, 0.75), life: 0, max: R(55, 85) });
    }
  }

  let puffSprites = null;
  function holiPuff(x, y) {
    const spr = pick(puffSprites);
    const n = mqMobile.matches ? 12 : 18;
    for (let i = 0; i < n; i++) {
      const a = R(0, TAU), sp = R(0.3, 2.2);
      fx.push({ k: 'puff', spr, x, y, vx: Math.cos(a) * sp, vy: Math.sin(a) * sp - 0.2, s: R(0.9, 1.9), grow: R(0.006, 0.014), life: 0, max: R(100, 160) });
    }
  }

  let flashA = 0;
  function stepFx(dt) {
    for (let i = fx.length - 1; i >= 0; i--) {
      const p = fx[i];
      let alive = true;
      switch (p.k) {
        case 'spark': {
          p.px = p.x; p.py = p.y;
          const drag = Math.pow(0.984, dt);
          p.vx *= drag; p.vy = p.vy * drag + 0.045 * dt;
          p.x += p.vx * dt; p.y += p.vy * dt;
          p.life += dt;
          const a = 1 - p.life / p.max;
          if (a <= 0) { alive = false; break; }
          ctx.globalAlpha = p.life > p.max * 0.6 && Math.random() < 0.3 ? a * 0.3 : a;
          ctx.strokeStyle = p.c;
          ctx.lineWidth = 1.7;
          ctx.beginPath();
          ctx.moveTo(p.px - p.vx * 2, p.py - p.vy * 2);
          ctx.lineTo(p.x, p.y);
          ctx.stroke();
          break;
        }
        case 'flash': {
          p.life += dt;
          const a = 1 - p.life / p.max;
          if (a <= 0) { alive = false; break; }
          ctx.globalAlpha = 1;
          const g = ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, 70);
          g.addColorStop(0, rgba(p.c, 0.45 * a));
          g.addColorStop(1, rgba(p.c, 0));
          ctx.fillStyle = g;
          ctx.fillRect(p.x - 70, p.y - 70, 140, 140);
          break;
        }
        case 'rocket': {
          p.x += p.vx * dt; p.y += p.vy * dt; p.vy += 0.13 * dt; p.life += dt;
          ctx.globalAlpha = 1;
          ctx.fillStyle = 'rgba(255,190,90,.9)';
          ctx.beginPath(); ctx.arc(p.x, p.y, 1.8, 0, TAU); ctx.fill();
          if (Math.random() < 0.8) fx.push({ k: 'ember', x: p.x + R(-1, 1), y: p.y + 4, life: 0, max: R(14, 24) });
          if (p.vy > -1.6) { firework(p.x, p.y, p.pal); alive = false; }
          break;
        }
        case 'ember': {
          p.life += dt; p.y += 0.3 * dt;
          const a = 1 - p.life / p.max;
          if (a <= 0) { alive = false; break; }
          ctx.globalAlpha = a * 0.8;
          ctx.fillStyle = '#ffb347';
          ctx.fillRect(p.x, p.y, 1.4, 1.4);
          break;
        }
        case 'splash': {
          p.vy += 0.16 * dt; p.x += p.vx * dt; p.y += p.vy * dt; p.life += dt;
          const a = 1 - p.life / p.max;
          if (a <= 0) { alive = false; break; }
          ctx.globalAlpha = a * 0.8;
          ctx.fillStyle = 'rgba(120,165,215,1)';
          ctx.beginPath(); ctx.arc(p.x, p.y, 1.1, 0, TAU); ctx.fill();
          break;
        }
        case 'drip': {
          if (p.hang > 0) { p.hang -= dt; p.r = Math.min(2.4, p.r + 0.04 * dt); }
          else { p.vy += 0.3 * dt; p.y += p.vy * dt; }
          if (p.y > H + 6) { alive = false; break; }
          const r = p.r, st = p.hang > 0 ? 1.3 : 2.1;
          ctx.globalAlpha = 0.9;
          ctx.fillStyle = 'rgba(140,190,235,.85)';
          ctx.beginPath();
          ctx.moveTo(p.x, p.y + r - r * st * 1.9);
          ctx.bezierCurveTo(p.x + r * 1.05, p.y + r * 0.2, p.x + r, p.y + r * 1.9, p.x, p.y + r * 1.9);
          ctx.bezierCurveTo(p.x - r, p.y + r * 1.9, p.x - r * 1.05, p.y + r * 0.2, p.x, p.y + r - r * st * 1.9);
          ctx.fill();
          ctx.strokeStyle = 'rgba(70,120,170,.35)';
          ctx.lineWidth = 0.5;
          ctx.stroke();
          ctx.fillStyle = 'rgba(255,255,255,.95)';
          ctx.beginPath(); ctx.arc(p.x - r * 0.35, p.y + r * 0.9, r * 0.28, 0, TAU); ctx.fill();
          break;
        }
        case 'sprite': {
          p.vy += p.g * dt; p.vx *= Math.pow(0.99, dt);
          p.x += p.vx * dt; p.y += p.vy * dt; p.life += dt;
          const a = 1 - p.life / p.max;
          if (a <= 0) { alive = false; break; }
          drawSprite(p.spr, p.x, p.y, p.s, p.rot, 1, a);
          resetT();
          break;
        }
        case 'puff': {
          p.vx *= Math.pow(0.97, dt); p.vy = p.vy * Math.pow(0.97, dt) + 0.004 * dt;
          p.x += p.vx * dt; p.y += p.vy * dt; p.s += p.grow * dt; p.life += dt;
          const a = 1 - p.life / p.max;
          if (a <= 0) { alive = false; break; }
          drawSprite(p.spr, p.x, p.y, p.s, 0, 1, Math.pow(a, 1.4) * 0.45);
          resetT();
          break;
        }
      }
      if (!alive) fx.splice(i, 1);
    }
    resetT();
    if (flashA > 0) {
      ctx.fillStyle = `rgba(255,255,255,${flashA})`;
      ctx.fillRect(0, 0, W, H);
      flashA = Math.max(0, flashA - 0.012);
    }
  }

  /* ---------- falling sprite helper (petals, leaves, confetti) ---------- */
  function faller(spr, sMin, sMax, init, speed = 1) {
    return {
      spr, x: R(-30, W + 30), y: init ? R(-H, H) : R(-60, -10),
      s: R(sMin, sMax), vy: R(0.5, 1.15) * speed,
      ph: R(0, TAU), fr: R(0.5, 1.4), amp: R(0.4, 1.3),
      rot: R(0, TAU), rs: R(-0.03, 0.03), fl: R(0, TAU), fs: R(0.02, 0.07) * speed,
    };
  }

  function updFaller(p, dt, settle) {
    const y0 = p.y;
    p.ph += 0.012 * p.fr * dt;
    p.fl += p.fs * dt;
    p.rot += p.rs * dt;
    p.y += (p.vy + Math.abs(Math.sin(p.fl)) * 0.35) * dt;
    p.x += (Math.sin(p.ph) * p.amp + wind * 1.4) * dt;
    repel(p);
    if (settle && ACC) {
      const s = hit(p.x, y0, p.y);
      if (s && Math.random() < 0.75) { rest(s, p); return false; }
    }
    return !(p.y > H + 30 || p.x < -70 || p.x > W + 70);
  }

  function runFallers(list, dt, settle, make) {
    for (let i = 0; i < list.length; i++) {
      const p = list[i];
      if (!updFaller(p, dt, settle)) { list[i] = make(false); continue; }
      drawSprite(p.spr, p.x, p.y, p.s, p.rot, Math.cos(p.fl), 1);
    }
    resetT();
  }

  /* ---------- effect systems ---------- */
  const systems = {
    snow() {
      const soft = [4, 6, 9].map((sz) => sprite(sz, 3, (g, s) => {
        g.shadowColor = 'rgba(45,90,145,.55)';
        g.shadowBlur = 3;
        g.fillStyle = '#ffffff';
        g.beginPath(); g.arc(0, 0, s * 0.58, 0, TAU); g.fill();
        g.shadowBlur = 0;
        const gr = g.createRadialGradient(0, 0, s * 0.3, 0, 0, s);
        gr.addColorStop(0, 'rgba(235,246,255,.95)');
        gr.addColorStop(0.65, 'rgba(175,215,245,.75)');
        gr.addColorStop(1, 'rgba(175,215,245,0)');
        g.fillStyle = gr;
        g.beginPath(); g.arc(0, 0, s, 0, TAU); g.fill();
      }));
      const crystal = sprite(10, 3, (g, s) => {
        g.strokeStyle = '#ffffff';
        g.lineWidth = 1.3;
        g.lineCap = 'round';
        g.shadowColor = 'rgba(40,85,140,.75)';
        g.shadowBlur = 2.5;
        for (let a = 0; a < 6; a++) {
          g.save();
          g.rotate((a * TAU) / 6);
          g.beginPath();
          g.moveTo(0, 0); g.lineTo(0, -s);
          g.moveTo(0, -s * 0.55); g.lineTo(s * 0.28, -s * 0.8);
          g.moveTo(0, -s * 0.55); g.lineTo(-s * 0.28, -s * 0.8);
          g.moveTo(0, -s * 0.28); g.lineTo(s * 0.18, -s * 0.42);
          g.moveTo(0, -s * 0.28); g.lineTo(-s * 0.18, -s * 0.42);
          g.stroke();
          g.restore();
        }
      });
      const make = (init) => {
        const z = Math.pow(Math.random(), 1.35);
        return {
          x: R(-20, W + 20), y: init ? R(-H, H) : R(-40, -5), z,
          r: 1.4 + z * 3.8, vy: 0.35 + z * 1.4, ph: R(0, TAU), fr: R(0.6, 1.6),
          amp: R(0.2, 0.8) * (0.4 + z), rot: R(0, TAU), rs: R(-0.02, 0.02),
          crystal: z > 0.72 && Math.random() < 0.4,
        };
      };
      const flakes = Array.from({ length: Math.round(180 * density) }, () => make(true));
      return {
        cap: 'snow', drip: 'snow', melt: 0.0022,
        frame(dt) {
          for (let i = 0; i < flakes.length; i++) {
            const p = flakes[i];
            const y0 = p.y;
            p.ph += 0.01 * p.fr * dt;
            p.rot += p.rs * dt;
            p.y += p.vy * dt;
            p.x += (Math.sin(p.ph) * p.amp + wind * (0.4 + p.z * 1.3)) * dt;
            if (p.z > 0.4) repel(p);
            if (ACC && p.z > 0.42) {
              const s = hit(p.x, y0, p.y);
              if (s) { deposit(s, p.x, 0.3 + p.r * 0.14); flakes[i] = make(false); continue; }
            }
            if (p.y > H + 10 || p.x < -40 || p.x > W + 40) { flakes[i] = make(false); continue; }
            const a = 0.45 + p.z * 0.55;
            if (p.crystal) drawSprite(crystal, p.x, p.y, (p.r * 2.1) / 9, p.rot, 1, a);
            else {
              const sp = p.r < 1.8 ? soft[0] : p.r < 3 ? soft[1] : soft[2];
              drawSprite(sp, p.x, p.y, p.r / (sp.r * 0.62), 0, 1, a);
            }
          }
          resetT();
        },
      };
    },

    valentine() {
      const pinks = [['#e5174f', '#ff8fab'], ['#ff4d6d', '#ffc2d1'], ['#c9184a', '#ff758f'], ['#ff6f91', '#ffe0e9']];
      const hearts = pinks.map(([b, l]) => heartSprite(b, l));
      heartBurstSprites = hearts;
      const petals = [petalSprite('#ff4d6d', '#a4133c'), petalSprite('#ff8fab', '#e5174f'), petalSprite('#ffb3c1', '#ff4d6d')];
      const bokehSpr = [blobSprite('#ff8fab', 40), blobSprite('#ffc2d1', 40), blobSprite('#ff4d6d', 40)];
      const mkHeart = (init) => ({ spr: pick(hearts), x: R(0, W), y: init ? R(H * 0.2, H + 200) : H + R(20, 160), s: R(0.45, 1.25), vy: R(0.35, 0.95), ph: R(0, TAU), amp: R(0.3, 1.1), rot: R(-0.3, 0.3) });
      const mkPetal = (init) => faller(pick(petals), 0.6, 1.25, init, 0.9);
      const floaters = Array.from({ length: Math.round(26 * density) }, () => mkHeart(true));
      const falling = Array.from({ length: Math.round(42 * density) }, () => mkPetal(true));
      const bokeh = Array.from({ length: mqMobile.matches ? 5 : 9 }, () => ({ spr: pick(bokehSpr), x: R(0, W), y: R(0, H), s: R(0.8, 2.2), vx: R(-0.15, 0.15), vy: R(-0.12, 0.05), ph: R(0, TAU) }));
      return {
        back(dt, t) {
          for (const b of bokeh) {
            b.x += b.vx * dt; b.y += b.vy * dt;
            if (b.x < -100) b.x = W + 100; if (b.x > W + 100) b.x = -100;
            if (b.y < -100) b.y = H + 100; if (b.y > H + 100) b.y = -100;
            drawSprite(b.spr, b.x, b.y, b.s, 0, 1, 0.1 + 0.05 * Math.sin(t * 0.001 + b.ph));
          }
          resetT();
        },
        frame(dt, t) {
          runFallers(falling, dt, true, mkPetal);
          for (let i = 0; i < floaters.length; i++) {
            const p = floaters[i];
            p.y -= p.vy * dt;
            p.ph += 0.012 * dt;
            p.x += (Math.sin(p.ph) * p.amp + wind * 0.6) * dt;
            if (p.y < -40) { floaters[i] = mkHeart(false); continue; }
            const a = clamp(p.y / (H * 0.45), 0, 1) * clamp((H + 40 - p.y) / 120, 0, 1) * 0.9;
            const beat = 1 + 0.07 * Math.max(0, Math.sin(t * 0.007 + p.ph * 3));
            drawSprite(p.spr, p.x, p.y, p.s * beat, p.rot + Math.sin(p.ph) * 0.15, 1, a);
          }
          resetT();
        },
        tap: heartBurst,
      };
    },

    spring() {
      const petals = [
        petalSprite('#ffd6e0', '#ff8fab'), petalSprite('#ffe5ec', '#ffb3c6'),
        petalSprite('#ff5964', '#c1121f'), petalSprite('#fff0f3', '#ffc2d1'),
      ];
      const make = (init) => faller(pick(petals), 0.5, 1.05, init, 0.85);
      const list = Array.from({ length: Math.round(70 * density) }, () => make(true));
      return { frame(dt) { runFallers(list, dt, true, make); } };
    },

    autumn() {
      const leaves = [
        leafSprite('#f4a259', '#bc4b51'), leafSprite('#f6bd60', '#d95d39'),
        leafSprite('#e76f51', '#8c2f39'), leafSprite('#dda15e', '#9c6644'),
      ];
      const make = (init) => faller(pick(leaves), 0.7, 1.3, init, 0.95);
      const list = Array.from({ length: Math.round(45 * density) }, () => make(true));
      return { frame(dt) { runFallers(list, dt, true, make); } };
    },

    dashain() {
      const leaves = [leafSprite('#f6bd60', '#d95d39'), leafSprite('#e76f51', '#8c2f39')];
      const make = (init) => faller(pick(leaves), 0.6, 1.1, init, 0.95);
      const list = Array.from({ length: Math.round(16 * density) }, () => make(true));
      const COLORS = ['#e63946', '#f4a261', '#2a9d8f', '#457b9d', '#ffb703', '#8338ec', '#fb5607'];
      const kites = Array.from({ length: mqMobile.matches ? 3 : 5 }, () => ({
        x: R(0.1, 0.9) * W, y: R(0.08, 0.38) * H, s: R(15, 26), c1: pick(COLORS), c2: pick(COLORS),
        ph: R(0, TAU), vx: R(-0.12, 0.12), side: Math.random() < 0.5 ? -1 : 1,
      }));
      return {
        back(dt, t) {
          for (const k of kites) {
            k.x += (k.vx + wind * 0.12) * dt;
            if (k.x < -60) k.x = W + 60; if (k.x > W + 60) k.x = -60;
            const kx = k.x + Math.sin(t * 0.0007 + k.ph) * 18 + wind * 20;
            const ky = k.y + Math.sin(t * 0.0011 + k.ph * 1.3) * 10;
            const tilt = Math.sin(t * 0.0013 + k.ph) * 0.25 + wind * 0.3;
            const ax = k.side < 0 ? -30 : W + 30;
            ctx.strokeStyle = 'rgba(50,50,50,.28)';
            ctx.lineWidth = 0.7;
            ctx.beginPath();
            ctx.moveTo(kx, ky + k.s * 0.4);
            ctx.quadraticCurveTo(kx + (ax - kx) * 0.3, ky + (H - ky) * 0.75, ax, H + 40);
            ctx.stroke();
            ctx.save();
            ctx.translate(kx, ky);
            ctx.rotate(tilt);
            const s = k.s;
            ctx.shadowColor = 'rgba(0,0,0,.18)';
            ctx.shadowBlur = 4;
            ctx.fillStyle = k.c1;
            ctx.beginPath(); ctx.moveTo(0, -s); ctx.lineTo(s * 0.72, 0); ctx.lineTo(0, s * 1.25); ctx.closePath(); ctx.fill();
            ctx.fillStyle = k.c2;
            ctx.beginPath(); ctx.moveTo(0, -s); ctx.lineTo(-s * 0.72, 0); ctx.lineTo(0, s * 1.25); ctx.closePath(); ctx.fill();
            ctx.shadowBlur = 0;
            ctx.strokeStyle = 'rgba(0,0,0,.25)';
            ctx.lineWidth = 0.8;
            ctx.beginPath(); ctx.moveTo(0, -s); ctx.lineTo(0, s * 1.25); ctx.moveTo(-s * 0.72, 0); ctx.lineTo(s * 0.72, 0); ctx.stroke();
            ctx.strokeStyle = k.c1;
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            ctx.moveTo(0, s * 1.25);
            for (let i = 1; i <= 7; i++) ctx.lineTo(Math.sin(t * 0.006 + i * 0.9 + k.ph) * 5, s * 1.25 + i * 6);
            ctx.stroke();
            for (let i = 2; i <= 6; i += 2) {
              const bx = Math.sin(t * 0.006 + i * 0.9 + k.ph) * 5, by = s * 1.25 + i * 6;
              ctx.fillStyle = i % 4 ? k.c2 : k.c1;
              ctx.beginPath(); ctx.moveTo(bx, by); ctx.lineTo(bx - 4, by - 2.5); ctx.lineTo(bx - 4, by + 2.5); ctx.closePath();
              ctx.moveTo(bx, by); ctx.lineTo(bx + 4, by - 2.5); ctx.lineTo(bx + 4, by + 2.5); ctx.closePath(); ctx.fill();
            }
            ctx.restore();
          }
        },
        frame(dt) { runFallers(list, dt, true, make); },
      };
    },

    monsoon() {
      const make = (init) => {
        const z = Math.random();
        return { x: R(-50, W + 50), y: init ? R(-H, H) : R(-80, -10), z, len: 9 + z * 14, vy: 11 + z * 9 };
      };
      const drops = Array.from({ length: Math.round(240 * density) }, () => make(true));
      let nextBolt = performance.now() + R(15000, 35000);
      return {
        cap: 'water', drip: 'water', melt: 0.006,
        back(dt, t) {
          const g = ctx.createLinearGradient(0, 0, 0, H * 0.45);
          g.addColorStop(0, 'rgba(40,60,90,.08)');
          g.addColorStop(1, 'rgba(40,60,90,0)');
          ctx.fillStyle = g;
          ctx.fillRect(0, 0, W, H * 0.45);
          if (t > nextBolt) { flashA = 0.16; setTimeout(() => { flashA = 0.1; }, 140); nextBolt = t + R(20000, 45000); }
        },
        frame(dt) {
          const vx = wind * 2.6 - 1.4;
          const far = new Path2D(), near = new Path2D();
          for (let i = 0; i < drops.length; i++) {
            const p = drops[i];
            const y0 = p.y;
            p.y += p.vy * dt;
            p.x += vx * dt * (0.6 + p.z * 0.6);
            if (ACC && p.z > 0.5) {
              const s = hit(p.x, y0, p.y);
              if (s) { deposit(s, p.x, 0.12); if (Math.random() < 0.5) splash(p.x, s.y - 1, 2); drops[i] = make(false); continue; }
            }
            if (p.y > H) { if (p.z > 0.6 && Math.random() < 0.25) splash(p.x, H - 2, 2); drops[i] = make(false); continue; }
            const k = p.len / p.vy;
            const path = p.z > 0.55 ? near : far;
            path.moveTo(p.x, p.y);
            path.lineTo(p.x - vx * k, p.y - p.len);
          }
          ctx.lineCap = 'round';
          ctx.strokeStyle = 'rgba(115,145,185,.28)';
          ctx.lineWidth = 0.8;
          ctx.stroke(far);
          ctx.strokeStyle = 'rgba(95,130,180,.45)';
          ctx.lineWidth = 1.2;
          ctx.stroke(near);
        },
      };
    },

    summer() {
      const mote = glowSprite('rgba(255,245,200,1)', 'rgba(255,205,110,.6)', 6);
      const make = (init) => ({ x: R(0, W), y: init ? R(0, H) : H + 10, vy: -R(0.05, 0.25), vx: R(-0.12, 0.12), s: R(0.3, 0.9), tw: R(0, TAU) });
      const motes = Array.from({ length: Math.round(42 * density) }, () => make(true));
      return {
        back(dt, t) {
          const m = Math.min(W, H);
          const cx = W - m * 0.06, cy = m * 0.05, r0 = m * 0.6;
          const breathe = 1 + 0.04 * Math.sin(t * 0.0012);
          const g = ctx.createRadialGradient(cx, cy, 0, cx, cy, r0 * breathe);
          g.addColorStop(0, 'rgba(255,224,130,.42)');
          g.addColorStop(0.3, 'rgba(255,196,90,.14)');
          g.addColorStop(1, 'rgba(255,196,90,0)');
          ctx.fillStyle = g;
          ctx.fillRect(0, 0, W, H);
          ctx.save();
          ctx.translate(cx, cy);
          ctx.rotate(t * 0.00004);
          ctx.fillStyle = 'rgba(255,215,120,.07)';
          for (let i = 0; i < 14; i++) {
            ctx.rotate(TAU / 14);
            ctx.beginPath();
            ctx.moveTo(0, 0);
            ctx.lineTo(r0 * 1.3, -r0 * 0.045);
            ctx.lineTo(r0 * 1.3, r0 * 0.045);
            ctx.closePath();
            ctx.fill();
          }
          ctx.restore();
          const dx = W * 0.5 - cx, dy = H * 0.55 - cy;
          [[0.35, 26, 'rgba(255,200,120,.10)'], [0.6, 14, 'rgba(160,220,255,.10)'], [0.85, 40, 'rgba(255,170,200,.06)']].forEach(([f, rad, c]) => {
            ctx.fillStyle = c;
            ctx.beginPath(); ctx.arc(cx + dx * f, cy + dy * f, rad, 0, TAU); ctx.fill();
          });
        },
        frame(dt, t) {
          for (let i = 0; i < motes.length; i++) {
            const p = motes[i];
            p.y += p.vy * dt; p.x += (p.vx + wind * 0.2) * dt;
            if (p.y < -10) { motes[i] = make(false); continue; }
            drawSprite(mote, p.x, p.y, p.s, 0, 1, 0.25 + 0.35 * (0.5 + 0.5 * Math.sin(t * 0.003 + p.tw)));
          }
          resetT();
        },
      };
    },

    tihar() {
      const diyo = glowSprite('rgba(255,250,225,1)', 'rgba(255,170,40,.7)', 14);
      const sparkle = glowSprite('rgba(255,255,240,1)', 'rgba(255,215,0,.6)', 5);
      const petals = [petalSprite('#ffb703', '#fb8500'), petalSprite('#ffd166', '#f77f00')];
      const mkPetal = (init) => faller(pick(petals), 0.45, 0.85, init, 0.9);
      const mkDiyo = (init) => ({ x: R(0, W), y: init ? R(H * 0.3, H + 100) : H + R(10, 120), vy: R(0.3, 0.75), s: R(0.45, 1.0), ph: R(0, TAU) });
      const lights = Array.from({ length: Math.round(26 * density) }, () => mkDiyo(true));
      const falling = Array.from({ length: Math.round(22 * density) }, () => mkPetal(true));
      const stars = Array.from({ length: Math.round(30 * density) }, () => ({ x: R(0, W), y: R(0, H * 0.6), ph: R(0, TAU), s: R(0.4, 1) }));
      const pal = ['#ffb703', '#fb8500', '#ff006e', '#ffd60a', '#f72585'];
      let next = performance.now() + 1500;
      return {
        frame(dt, t) {
          for (const s of stars) drawSprite(sparkle, s.x, s.y, s.s, 0, 1, Math.max(0, Math.sin(t * 0.002 + s.ph)) * 0.8);
          for (let i = 0; i < lights.length; i++) {
            const p = lights[i];
            p.y -= p.vy * dt; p.ph += 0.03 * dt;
            p.x += (Math.sin(p.ph * 0.3) * 0.3 + wind * 0.3) * dt;
            if (p.y < -30) { lights[i] = mkDiyo(false); continue; }
            const a = clamp(p.y / (H * 0.5), 0, 1) * 0.85;
            drawSprite(diyo, p.x, p.y, p.s * (1 + 0.12 * Math.sin(p.ph)), 0, 1, a);
          }
          resetT();
          runFallers(falling, dt, true, mkPetal);
          if (t > next) { rocket(pal); next = t + R(2200, 4800) / INT; }
        },
        tap: (x, y) => firework(x, y, pal),
      };
    },

    new_year() {
      const cols = ['#ff006e', '#fb5607', '#ffbe0b', '#3a86ff', '#8338ec', '#06d6a0', '#ef476f'];
      const sprs = cols.flatMap((c) => [confettiSprite(c, false), confettiSprite(c, true)]);
      const make = (init) => faller(pick(sprs), 0.7, 1.3, init, 1.35);
      const list = Array.from({ length: Math.round(110 * density) }, () => make(true));
      let next = performance.now() + 1200;
      return {
        frame(dt, t) {
          runFallers(list, dt, true, make);
          if (t > next) { rocket(FW_PALETTE); next = t + R(1600, 3600) / INT; }
        },
        tap: (x, y) => firework(x, y),
      };
    },

    holi() {
      const cols = ['#ff006e', '#8338ec', '#3a86ff', '#ffbe0b', '#fb5607', '#06d6a0', '#f72585'];
      puffSprites = cols.map((c) => blobSprite(c, 26));
      const dots = cols.map((c) => blobSprite(c, 4));
      const make = (init) => ({ spr: pick(dots), x: R(0, W), y: init ? R(0, H) : H + 10, vx: R(-0.2, 0.2), vy: -R(0.1, 0.4), s: R(0.4, 1.1) });
      const powder = Array.from({ length: Math.round(50 * density) }, () => make(true));
      let next = performance.now() + 600;
      return {
        frame(dt, t) {
          for (let i = 0; i < powder.length; i++) {
            const p = powder[i];
            p.x += (p.vx + wind * 0.4) * dt; p.y += p.vy * dt;
            if (p.y < -10) { powder[i] = make(false); continue; }
            drawSprite(p.spr, p.x, p.y, p.s, 0, 1, 0.55);
          }
          resetT();
          if (t > next) { holiPuff(R(W * 0.05, W * 0.95), R(H * 0.15, H * 0.85)); next = t + R(1000, 2200) / INT; }
        },
        tap: holiPuff,
      };
    },
  };

  const sys = systems[TYPE]();

  /* ---------- tap interactions ---------- */
  if (sys.tap) {
    document.addEventListener('pointerdown', (e) => {
      if (e.target.closest('input, textarea, select, [contenteditable], .modal')) return;
      sys.tap(e.clientX, e.clientY);
    }, { passive: true });
  }

  /* ---------- main loop ---------- */
  let last = performance.now(), raf = 0;
  function frame(t) {
    raf = requestAnimationFrame(frame);
    const dt = Math.min(3, (t - last) / 16.667);
    last = t;
    if (ACC && (dirty || t - lastScan > 700)) { scan(); lastScan = t; }
    updWind(t, dt);
    resetT();
    ctx.clearRect(0, 0, W, H);
    if (sys.back) { sys.back(dt, t); resetT(); }
    if (ACC) { updateSurfaces(dt); drawSurfaces(); resetT(); }
    sys.frame(dt, t);
    resetT();
    stepFx(dt);
  }

  addEventListener('resize', resize);
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) cancelAnimationFrame(raf);
    else { last = performance.now(); raf = requestAnimationFrame(frame); }
  });
  raf = requestAnimationFrame(frame);
})();
