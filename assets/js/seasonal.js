(() => {
  const mode = document.currentScript?.dataset?.mode || 'none'; // none | snow | snow_love
  if (!['snow', 'snow_love'].includes(mode) ||
      matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const c = document.createElement('canvas'), x = c.getContext('2d');
  c.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:9999';
  document.body.appendChild(c);
  const resize = () => { c.width = innerWidth; c.height = innerHeight; };
  resize(); addEventListener('resize', resize);

  const flakes = Array.from({ length: innerWidth < 600 ? 35 : 80 }, (_, i) => ({
    x: Math.random() * innerWidth, y: Math.random() * innerHeight,
    r: 1.5 + Math.random() * 2.5, v: 0.4 + Math.random(),
    heart: mode === 'snow_love' && i % 4 === 0
  }));

  (function draw() {
    x.clearRect(0, 0, c.width, c.height);
    for (const f of flakes) {
      f.y += f.v; f.x += Math.sin(f.y / 40) * 0.4;
      if (f.y > c.height + 20) { f.y = -20; f.x = Math.random() * c.width; }
      if (f.heart) {
        x.fillStyle = '#e8487a'; x.font = `${f.r * 5}px serif`; x.fillText('♥', f.x, f.y);
      } else {
        x.fillStyle = 'rgba(170,205,235,.85)';
        x.beginPath(); x.arc(f.x, f.y, f.r, 0, 7); x.fill();
      }
    }
    requestAnimationFrame(draw);
  })();
})();

