// rusher-website v5 — Admin-JS. Kein Framework, keine externen Libs.
// - Hamburger/Sidebar (Handy), Sidebar-Suche, Live-Suche in Tabellen
// - Bestätigungsdialoge für Lösch-Formulare
// - Diagramme: eigene Canvas-Zeichnung (Balken + Linien) aus data-chart-JSON.
(function () {
  'use strict';

  /* ---------- Sidebar (Handy) ---------- */
  var hamburger = document.getElementById('hamburger');
  var overlay = document.getElementById('sidebarOverlay');
  function closeSidebar() {
    document.body.classList.remove('sidebar-open');
    if (hamburger) hamburger.setAttribute('aria-expanded', 'false');
  }
  if (hamburger) {
    hamburger.addEventListener('click', function () {
      var open = document.body.classList.toggle('sidebar-open');
      hamburger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }
  if (overlay) overlay.addEventListener('click', closeSidebar);
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') closeSidebar();
  });
  // Auf dem Handy: Sidebar nach Klick auf einen Nav-Link schließen.
  document.querySelectorAll('.sidebar-nav .nav-link').forEach(function (link) {
    link.addEventListener('click', closeSidebar);
  });

  /* ---------- Sidebar-Suche ---------- */
  var navSearch = document.getElementById('adminNavSearch');
  if (navSearch) {
    navSearch.addEventListener('input', function () {
      var q = navSearch.value.trim().toLowerCase();
      document.querySelectorAll('.sidebar-nav .nav-group').forEach(function (group) {
        var visible = 0;
        group.querySelectorAll('.nav-link').forEach(function (link) {
          var hit = q === '' || (link.getAttribute('data-label') || '').indexOf(q) !== -1;
          link.style.display = hit ? '' : 'none';
          if (hit) visible++;
        });
        group.style.display = visible > 0 ? '' : 'none';
      });
    });
  }

  /* ---------- Live-Suche in Tabellen ---------- */
  document.querySelectorAll('.table-search').forEach(function (input) {
    var table = document.querySelector(input.getAttribute('data-target') || '.admin-table');
    if (!table) return;
    var emptyNote = null;
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase();
      var shown = 0;
      table.querySelectorAll('tbody tr').forEach(function (row) {
        var hit = q === '' || row.textContent.toLowerCase().indexOf(q) !== -1;
        row.style.display = hit ? '' : 'none';
        if (hit) shown++;
      });
      if (shown === 0 && !emptyNote) {
        emptyNote = document.createElement('p');
        emptyNote.className = 'muted table-search-empty';
        emptyNote.textContent = 'Keine Zeilen für diese Suche.';
        table.parentNode.insertBefore(emptyNote, table.nextSibling);
      } else if (shown > 0 && emptyNote) {
        emptyNote.remove();
        emptyNote = null;
      }
    });
  });

  /* ---------- Lösch-Bestätigung ---------- */
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.getAttribute('data-confirm') || 'Wirklich löschen?')) {
        ev.preventDefault();
      }
    });
  });

  /* ---------- Diagramme (eigene Canvas-Zeichnung) ----------
     <canvas class="admin-chart" data-chart='{"type":"bar"|"line",
       "labels":["01.12.", ...],
       "series":[{"label":"Mitglieder","color":"#22c55e","values":[0,1,2]}]}'>
     Mehrere Serien = gruppierte Balken bzw. mehrere Linien. */
  function drawChart(canvas) {
    var raw = canvas.getAttribute('data-chart');
    if (!raw) return;
    var cfg;
    try { cfg = JSON.parse(raw); } catch (err) { return; }
    var labels = cfg.labels || [];
    var series = cfg.series || [];
    if (labels.length === 0 || series.length === 0) return;

    var dpr = window.devicePixelRatio || 1;
    var cssW = canvas.clientWidth || 600;
    var cssH = canvas.clientHeight || 220;
    canvas.width = Math.round(cssW * dpr);
    canvas.height = Math.round(cssH * dpr);
    var ctx = canvas.getContext('2d');
    ctx.scale(dpr, dpr);
    ctx.clearRect(0, 0, cssW, cssH);

    var padL = 34, padR = 10, padT = 12, padB = 26;
    var plotW = cssW - padL - padR;
    var plotH = cssH - padT - padB;
    var max = 0;
    series.forEach(function (s) {
      (s.values || []).forEach(function (v) { if (v > max) max = v; });
    });
    max = Math.max(max, 1);
    // Runde Obergrenze auf schöne Schritte (1, 2, 5, 10, ...).
    var step = Math.pow(10, Math.floor(Math.log10(max)));
    var nice = [1, 2, 5, 10];
    var top = max;
    for (var i = 0; i < nice.length; i++) {
      if (max <= step * nice[i]) { top = step * nice[i]; break; }
    }
    if (top < max) top = step * 10;

    var dark = document.documentElement.getAttribute('data-theme') === 'dark';
    var gridColor = 'rgba(157, 179, 164, .18)';
    var textColor = '#9db3a4';
    var y = function (v) { return padT + plotH - (v / top) * plotH; };
    var slot = plotW / labels.length;

    // Gitter + Y-Achse (0, Mitte, Max).
    ctx.strokeStyle = gridColor;
    ctx.fillStyle = textColor;
    ctx.font = '11px system-ui, sans-serif';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    [0, top / 2, top].forEach(function (v) {
      ctx.beginPath();
      ctx.moveTo(padL, y(v));
      ctx.lineTo(cssW - padR, y(v));
      ctx.stroke();
      ctx.fillText(String(v % 1 === 0 ? v : v.toFixed(1)), padL - 6, y(v));
    });
    // X-Labels (jedes zweite bei vielen Labels, damit nichts überlappt).
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    var showEvery = labels.length > 10 ? 2 : 1;
    labels.forEach(function (label, i) {
      if (i % showEvery !== 0) return;
      ctx.fillText(label, padL + slot * (i + 0.5), padT + plotH + 7);
    });

    if (cfg.type === 'line') {
      series.forEach(function (s) {
        ctx.strokeStyle = s.color || '#22c55e';
        ctx.lineWidth = 2;
        ctx.beginPath();
        (s.values || []).forEach(function (v, i) {
          var px = padL + slot * (i + 0.5);
          if (i === 0) ctx.moveTo(px, y(v)); else ctx.lineTo(px, y(v));
        });
        ctx.stroke();
        ctx.fillStyle = s.color || '#22c55e';
        (s.values || []).forEach(function (v, i) {
          ctx.beginPath();
          ctx.arc(padL + slot * (i + 0.5), y(v), 3, 0, Math.PI * 2);
          ctx.fill();
        });
      });
    } else {
      // Gruppierte Balken.
      var groupW = Math.min(slot * 0.7, 46);
      var barW = groupW / series.length;
      series.forEach(function (s, si) {
        ctx.fillStyle = s.color || '#22c55e';
        (s.values || []).forEach(function (v, i) {
          var bw = Math.max(barW - 2, 2);
          var bx = padL + slot * i + (slot - groupW) / 2 + si * barW + 1;
          var bh = Math.max((v / top) * plotH, v > 0 ? 2 : 0);
          var by = padT + plotH - bh;
          ctx.beginPath();
          ctx.roundRect(bx, by, bw, bh, [3, 3, 0, 0]);
          ctx.fill();
        });
      });
    }
  }

  function drawAllCharts() {
    document.querySelectorAll('canvas.admin-chart').forEach(drawChart);
  }
  drawAllCharts();
  var resizeTimer = null;
  window.addEventListener('resize', function () {
    if (resizeTimer) clearTimeout(resizeTimer);
    resizeTimer = setTimeout(drawAllCharts, 150);
  });
})();

// v6.4: Passwort-Stärke-Anzeige (einfach, ohne Lib) — hängt sich an die
// Passwort-Felder (Registrierung, Passwort-Änderung, Installer/Admin).
(function () {
  'use strict';
  var labels = ['Sehr schwach', 'Schwach', 'Okay', 'Gut', 'Stark'];
  document.querySelectorAll('input[type="password"][name="password"], input[type="password"][name="new_password"], input[type="password"][name="admin_pass"]').forEach(function (input) {
    if (input.parentElement.querySelector('.pw-strength')) return;
    var meter = document.createElement('div');
    meter.className = 'pw-strength';
    meter.setAttribute('aria-live', 'polite');
    input.insertAdjacentElement('afterend', meter);
    input.addEventListener('input', function () {
      var v = input.value, score = 0;
      if (v.length >= 8) score++;
      if (v.length >= 12) score++;
      if (/[A-Za-z]/.test(v) && /[0-9]/.test(v)) score++;
      if (/[^A-Za-z0-9]/.test(v)) score++;
      meter.textContent = v === '' ? '' : 'Passwort-Stärke: ' + labels[score] + ' (' + score + '/4)';
      meter.setAttribute('data-score', String(score));
    });
  });
})();
