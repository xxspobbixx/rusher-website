// Countdown (v7.3) — zählt bis zum nächsten Event (data-countdown ISO-Datum).
(function () {
  'use strict';
  document.querySelectorAll('[data-countdown]').forEach(function (box) {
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
      out.textContent = d + ' Tage · ' + h + ' Std. · ' + m + ' Min. · ' + s + ' Sek.';
    }
    tick();
    setInterval(tick, 1000);
  });
})();
