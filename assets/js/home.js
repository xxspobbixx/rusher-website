// rusher2510 v8.5.0 — Startseite: Server-Adresse kopieren + Event-Countdown.
// Der Countdown nutzt dieselbe data-countdown-Konvention wie das
// Countdown-Plugin (assets/js/countdown.js läuft zusätzlich im Footer;
// hier steht die Logik, damit die Startseite auch ohne Plugin tickt —
// beide schreiben denselben Text in [data-countdown-text]).
(function () {
  'use strict';

  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy') || '';
      var done = function () {
        var old = btn.textContent;
        btn.textContent = '✓ Kopiert!';
        setTimeout(function () { btn.textContent = old; }, 2000);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () { fallback(); });
      } else {
        fallback();
      }
      function fallback() {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); done(); } catch (e) { /* Adresse steht daneben */ }
        ta.remove();
      }
    });
  });

  document.querySelectorAll('[data-stream-countdown]').forEach(function (out) {
    var target = parseInt(out.getAttribute('data-stream-countdown'), 10) * 1000;
    function tickStream() {
      var diff = target - Date.now();
      if (diff <= 0) { out.textContent = 'Stream startet jetzt! 🎉'; return; }
      var d = Math.floor(diff / 86400000), h = Math.floor(diff % 86400000 / 3600000), m = Math.floor(diff % 3600000 / 60000);
      out.textContent = 'noch ' + (d > 0 ? d + ' Tage, ' : '') + h + ' Std. ' + m + ' Min.';
    }
    tickStream(); setInterval(tickStream, 30000);
  });
  document.querySelectorAll('.home-event-card[data-countdown]').forEach(function (box) {
    var target = new Date(box.getAttribute('data-countdown')).getTime();
    var out = box.querySelector('[data-countdown-text]');
    if (!out || isNaN(target)) { return; }
    function tick() {
      var diff = target - Date.now();
      if (diff <= 0) { out.textContent = 'Das Event startet jetzt! 🎉'; return; }
      var d = Math.floor(diff / 86400000);
      var h = Math.floor(diff % 86400000 / 3600000);
      var m = Math.floor(diff % 3600000 / 60000);
      var s = Math.floor(diff % 60000 / 1000);
      out.textContent = '⏳ Noch ' + d + ' Tage · ' + h + ' Std. · ' + m + ' Min. · ' + s + ' Sek.';
    }
    tick();
    setInterval(tick, 1000);
  });
})();

// v9.3.0: Reveal-Animation + Count-up (reduced-motion respektiert).
(function () {
  'use strict';
  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var els = document.querySelectorAll('.reveal');
  if (reduced || !('IntersectionObserver' in window)) {
    els.forEach(function (el) { el.classList.add('is-visible'); });
  } else {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); }
      });
    }, { threshold: 0.08 });
    els.forEach(function (el) { io.observe(el); });
  }
  document.querySelectorAll('[data-countup]').forEach(function (el) {
    var target = parseInt(el.getAttribute('data-countup'), 10) || 0;
    if (reduced || target <= 0) { el.textContent = String(target); return; }
    var start = null;
    function step(ts) {
      if (!start) start = ts;
      var p = Math.min(1, (ts - start) / 900);
      el.textContent = String(Math.round(target * p));
      if (p < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  });
})();
