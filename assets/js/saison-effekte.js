// Saison-Effekte (v7.3) — Schneeflocken im Winter + Konfetti bei Erfolgen.
// Reines JS, keine externe Lib. window.R2510_SAISON wird im Footer gesetzt.
(function () {
  'use strict';
  var cfg = window.R2510_SAISON || {};
  function snow() {
    var canvas = document.createElement('canvas');
    canvas.id = 'saison-schnee';
    canvas.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:9998;';
    document.body.appendChild(canvas);
    var ctx = canvas.getContext('2d');
    function size() { canvas.width = window.innerWidth; canvas.height = window.innerHeight; }
    size();
    window.addEventListener('resize', size);
    var flakes = [];
    for (var i = 0; i < 60; i++) {
      flakes.push({ x: Math.random() * canvas.width, y: Math.random() * canvas.height, r: 1 + Math.random() * 3, s: 0.5 + Math.random() * 1.5, d: Math.random() * Math.PI * 2 });
    }
    (function tick() {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      ctx.fillStyle = 'rgba(255,255,255,0.9)';
      flakes.forEach(function (f) {
        ctx.beginPath();
        ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
        ctx.fill();
        f.y += f.s;
        f.x += Math.sin(f.d += 0.01) * 0.5;
        if (f.y > canvas.height) { f.y = -5; f.x = Math.random() * canvas.width; }
      });
      requestAnimationFrame(tick);
    })();
  }
  function confetti() {
    var colors = ['#7c3aed', '#2563eb', '#06b6d4', '#22c55e', '#f59e0b', '#ef4444'];
    for (var i = 0; i < 80; i++) {
      var el = document.createElement('div');
      el.style.cssText = 'position:fixed;top:-10px;left:' + (Math.random() * 100) + 'vw;width:8px;height:12px;background:' + colors[i % colors.length] + ';z-index:9999;pointer-events:none;transition:transform 2.5s ease-in,opacity 2.5s;';
      document.body.appendChild(el);
      (function (node) {
        requestAnimationFrame(function () {
          node.style.transform = 'translateY(105vh) rotate(' + (Math.random() * 720 - 360) + 'deg)';
          node.style.opacity = '0';
        });
        setTimeout(function () { node.remove(); }, 2600);
      })(el);
    }
  }
  if (cfg.schnee) { snow(); }
  if (cfg.konfetti) { confetti(); }
})();
