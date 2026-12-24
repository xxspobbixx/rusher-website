/* rusher2510 v8.4.0 — Sanfter Schneefall für das Weihnachts-Theme.
   Reines Canvas, keine Lib. Performance-Deckel: max. 70 Flocken,
   DPR max. 1.5, Pause bei verstecktem Tab. Respektiert
   prefers-reduced-motion und läuft nicht über dem Clips-Feed
   (wird dort gar nicht erst geladen) und nicht über dem
   Story-Viewer (body.story-open blendet das Canvas aus). */
(function () {
  'use strict';
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  if (/\/clips\.php$/.test(window.location.pathname)) return;

  var canvas = document.createElement('canvas');
  canvas.id = 'xmasSnow';
  canvas.setAttribute('aria-hidden', 'true');
  document.body.appendChild(canvas);
  var ctx = canvas.getContext('2d');
  if (!ctx) { canvas.remove(); return; }

  var W = 0, H = 0, flakes = [], raf = 0, running = true;
  var MAX_FLAKES = 70;

  function resize() {
    var dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    W = window.innerWidth;
    H = window.innerHeight;
    canvas.width = Math.floor(W * dpr);
    canvas.height = Math.floor(H * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var target = Math.min(MAX_FLAKES, Math.max(24, Math.floor(W / 22)));
    while (flakes.length < target) flakes.push(newFlake(true));
    flakes.length = target;
  }

  function newFlake(anywhere) {
    return {
      x: Math.random() * W,
      y: anywhere ? Math.random() * H : -8,
      r: 1 + Math.random() * 2.6,
      speed: 0.35 + Math.random() * 0.9,
      drift: Math.random() * Math.PI * 2,
      driftSpeed: 0.004 + Math.random() * 0.012,
      alpha: 0.45 + Math.random() * 0.55
    };
  }

  function frame() {
    if (!running) return;
    ctx.clearRect(0, 0, W, H);
    if (!document.body.classList.contains('story-open')) {
      ctx.fillStyle = '#ffffff';
      for (var i = 0; i < flakes.length; i++) {
        var f = flakes[i];
        f.y += f.speed;
        f.drift += f.driftSpeed;
        f.x += Math.sin(f.drift) * 0.45;
        if (f.y > H + 8) { flakes[i] = newFlake(false); continue; }
        if (f.x < -8) f.x = W + 8;
        if (f.x > W + 8) f.x = -8;
        ctx.globalAlpha = f.alpha;
        ctx.beginPath();
        ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
        ctx.fill();
      }
      ctx.globalAlpha = 1;
    }
    raf = window.requestAnimationFrame(frame);
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
      running = false;
      if (raf) window.cancelAnimationFrame(raf);
    } else if (!running) {
      running = true;
      raf = window.requestAnimationFrame(frame);
    }
  });

  var resizeTimer = 0;
  window.addEventListener('resize', function () {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(resize, 160);
  });

  resize();
  raf = window.requestAnimationFrame(frame);
})();
