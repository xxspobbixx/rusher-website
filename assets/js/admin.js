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
    document.body.style.overflow = '';
    if (hamburger) hamburger.setAttribute('aria-expanded', 'false');
  }
  if (hamburger) {
    hamburger.addEventListener('click', function () {
      var open = document.body.classList.toggle('sidebar-open');
      document.body.style.overflow = open ? 'hidden' : '';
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

  /* v8.9.2: Tabellen mobil als Karten — Spaltennamen als data-label. */
  document.querySelectorAll('.admin-table').forEach(function (table) {
    var heads = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
      return th.textContent.trim().replace(/\s+/g, ' ');
    });
    if (!heads.length) return;
    table.querySelectorAll('tbody tr').forEach(function (row) {
      Array.prototype.forEach.call(row.children, function (cell, i) {
        if (cell.tagName === 'TD' && heads[i]) cell.setAttribute('data-label', heads[i]);
      });
    });
  });

  /* v8.9.2: Update-Hinweise wegklicken (localStorage + Server-Setting). */
  try {
    localStorage.removeItem('r2510_update_notice_dismissed'); localStorage.removeItem('r2510_plugin_update_notice_dismissed');
    if (document.querySelector('[data-update-notice-reset]')) {
      sessionStorage.removeItem('r2510_update_notice_dismissed');
      sessionStorage.removeItem('r2510_plugin_update_notice_dismissed');
    }
    document.querySelectorAll('[data-update-notice]').forEach(function (box) {
      var kind = box.getAttribute('data-update-notice');
      var key = kind === 'website' ? 'r2510_update_notice_dismissed' : 'r2510_plugin_update_notice_dismissed';
      var value = box.getAttribute(kind === 'website' ? 'data-version' : 'data-key') || '';
      if (value && sessionStorage.getItem(key) === value) { box.remove(); return; }
      var form = box.querySelector('.update-notice-dismiss');
      if (!form) return;
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (value) sessionStorage.setItem(key, value);
        box.remove();
        var data = new FormData(form);
        data.append('ajax', '1');
        fetch(window.location.pathname, { method: 'POST', body: data, credentials: 'same-origin' }).catch(function () {});
      });
    });
  } catch (err) {}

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

// v6.9: EIN-KLICK-UPDATE (admin/update.php) — ein Button startet alle
// 6 Update-Schritte automatisch nacheinander per fetch (POST + CSRF),
// mit Fortschrittsbalken und Schritt-Status. Fallback: Ohne JavaScript
// oder wenn ein fetch fehlschlägt, bleibt der manuelle "Weiter"-Button
// (Schritt für Schritt) sichtbar. Das JS muss auch mit der ALTEN
// Server-Antwort klarkommen (v6.8 liefert HTML statt JSON — erst ab
// v6.9 gibt es JSON mit ajax=1), deshalb wird eine HTML-Antwort
// geparst: Fehlertext suchen, nächsten Schritt aus dem versteckten
// step-Feld lesen, Erfolg am Text "Update auf … erfolgreich" erkennen.
(function () {
  'use strict';
  var progress = document.getElementById('update-progress');
  if (!progress) return; // Nur auf der Update-Seite aktiv.
  var fill = document.getElementById('update-progress-fill');
  var bar = document.getElementById('update-progress-bar');
  var statusEl = document.getElementById('update-progress-status');
  var logEl = document.getElementById('update-progress-log');
  var errorEl = document.getElementById('update-progress-error');
  var doneEl = document.getElementById('update-progress-done');
  var restoreHint = document.getElementById('update-progress-restore-hint');
  var stepItems = {};
  progress.querySelectorAll('#update-progress-steps li[data-step]').forEach(function (li) {
    stepItems[parseInt(li.getAttribute('data-step'), 10)] = li;
  });
  var stepLabels = {
    1: 'Backup wird erstellt…',
    2: 'Release-ZIP wird heruntergeladen…',
    3: 'ZIP wird entpackt und geprüft…',
    4: 'Wartungsmodus an, Dateien werden kopiert…',
    5: 'Datenbank wird aktualisiert…',
    6: 'Prüfung, Cache wird geleert…'
  };
  var running = false;
  var csrfToken = '';
  var startForm = document.getElementById('one-click-install-form');
  if (startForm) {
    var t = startForm.querySelector('input[name="csrf_token"]');
    if (t) csrfToken = t.value;
  }
  var runCard = document.getElementById('update-run-card');
  if (runCard && runCard.getAttribute('data-csrf')) csrfToken = runCard.getAttribute('data-csrf');

  function setStatus(text) { if (statusEl) statusEl.textContent = text; }
  function setProgress(doneSteps) {
    var pct = Math.round((doneSteps / 6) * 100);
    if (fill) fill.style.width = pct + '%';
    if (bar) bar.setAttribute('aria-valuenow', String(pct));
  }
  function markStep(n, cls) {
    var li = stepItems[n];
    if (li) li.className = cls;
  }
  function markDoneUpTo(n) {
    for (var i = 1; i <= 6; i++) {
      if (i < n) markStep(i, 'step-done');
      else if (i === n) markStep(i, 'step-current');
      else markStep(i, 'step-pending');
    }
    setProgress(n - 1);
    setStatus(stepLabels[n] || ('Schritt ' + n + ' läuft…'));
  }
  function addLog(lines) {
    if (!logEl || !lines) return;
    lines.forEach(function (line) {
      var li = document.createElement('li');
      li.textContent = line;
      logEl.appendChild(li);
    });
  }
  function showError(text, serverFailure) {
    if (errorEl) { errorEl.textContent = text; errorEl.hidden = false; }
    setStatus('Update abgebrochen.');
    if (restoreHint) restoreHint.hidden = !serverFailure;
    // Fallback: Manuellen Weiter-Button wieder anzeigen, damit das
    // Update Schritt für Schritt fortgesetzt werden kann (nur sinnvoll,
    // wenn der Lauf serverseitig noch existiert — bei einem Server-
    // Fehler wurde er abgebrochen, dann hilft nur das Backup unten).
    var manual = document.getElementById('update-manual-step-form');
    if (manual && !serverFailure) manual.style.display = '';
    var btn = document.getElementById('one-click-update-btn');
    if (btn) btn.disabled = false;
    running = false;
  }
  function finish(message) {
    for (var i = 1; i <= 6; i++) markStep(i, 'step-done');
    setProgress(6);
    setStatus('Update erfolgreich!');
    if (doneEl) doneEl.hidden = false;
    if (message) addLog([message]);
    var btn = document.getElementById('one-click-update-btn');
    if (btn) btn.disabled = false;
    running = false;
  }
  // v6.9-Fix (B8): „Kein Update nötig" ist kein Erfolg — nur als Status
  // anzeigen, ohne Erfolgs-Häkchen und ohne „Update erfolgreich!".
  function finishInfo(message) {
    setStatus(message || 'Kein Update nötig.');
    if (message) addLog([message]);
    var btn = document.getElementById('one-click-update-btn');
    if (btn) btn.disabled = false;
    running = false;
  }

  // Eine Server-Antwort auswerten — JSON (ab v6.9) oder HTML (v6.8 und
  // älter). Liefert { nextStep, done, noUpdate, message, log, error, serverFailure }.
  // status = HTTP-Status der Antwort (v6.9-Fix B9: 403 = CSRF/Sitzung).
  function parseResponse(text, status) {
    if (status === 403) {
      return { error: 'CSRF-Token ungültig oder Sitzung abgelaufen — bitte die Seite neu laden und es erneut versuchen.', serverFailure: false };
    }
    var trimmed = text.trim();
    if (trimmed.charAt(0) === '{') {
      try {
        var data = JSON.parse(trimmed);
        if (data.ok === false) return { error: data.error || 'Unbekannter Fehler.', serverFailure: true };
        if (data.done) {
          if (data.no_update) return { noUpdate: true, message: data.message || '' };
          return { done: true, message: data.message || '', log: data.log || [] };
        }
        return { nextStep: parseInt(data.step, 10) || 0, message: data.message || '', log: data.log || [] };
      } catch (err) { /* weiter unten als HTML parsen */ }
    }
    var doc = new DOMParser().parseFromString(text, 'text/html');
    // v6.9-Fix (B4): Die Schritt-Meldung hat seit v6.9 die id
    // update-step-message — sie ist eindeutig. Das leere, versteckte
    // #update-progress-error darf nie als Fehler gelesen werden.
    var msgEl = doc.getElementById('update-step-message');
    if (msgEl && msgEl.classList && msgEl.classList.contains('alert-error')) {
      var msgText = msgEl.textContent.trim();
      if (msgText) return { error: msgText, serverFailure: true };
    }
    var errText = '';
    doc.querySelectorAll('.alert-error').forEach(function (el) {
      if (errText) return;
      var t = el.textContent.trim();
      if (t) errText = t;
    });
    if (errText && /abgebrochen|fehlgeschlagen|Fehler/i.test(errText)) {
      return { error: errText, serverFailure: true };
    }
    var bodyText = doc.body ? doc.body.textContent : '';
    if (/Update auf .* erfolgreich/.test(bodyText)) {
      return { done: true, message: 'Update erfolgreich.' };
    }
    var stepInput = doc.querySelector('input[name="step"]');
    var next = stepInput ? parseInt(stepInput.value, 10) : 0;
    if (!next) {
      return { error: 'Die Antwort des Servers konnte nicht ausgewertet werden — bitte mit dem „Weiter"-Button Schritt für Schritt fortfahren.', serverFailure: false };
    }
    return { nextStep: next, message: '', log: [] };
  }

  function postAction(action, step) {
    var fd = new FormData();
    fd.append('csrf_token', csrfToken);
    fd.append('action', action);
    fd.append('ajax', '1');
    if (step) fd.append('step', String(step));
    return fetch('update.php', { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (resp) {
        return resp.text().then(function (text) {
          return parseResponse(text, resp.status);
        });
      });
  }

  function runStep(step) {
    markDoneUpTo(step);
    return postAction('install_step', step).then(function (res) {
      if (res.error) { markStep(step, 'step-error'); showError(res.error, !!res.serverFailure); return false; }
      if (res.message) addLog([res.message]);
      if (res.log) addLog(res.log);
      if (res.done) { finish(res.message); return true; }
      markStep(step, 'step-done');
      setProgress(step);
      var next = res.nextStep || (step + 1);
      if (next > 6) { finish(res.message); return true; }
      return runStep(next);
    }).catch(function () {
      markStep(step, 'step-error');
      showError('Verbindung zum Server abgebrochen (Schritt ' + step + ') — bitte mit dem „Weiter"-Button Schritt für Schritt fortfahren.', false);
      return false;
    });
  }

  function startOneClick() {
    if (running) return;
    running = true;
    var btn = document.getElementById('one-click-update-btn');
    if (btn) btn.disabled = true;
    progress.hidden = false;
    if (errorEl) errorEl.hidden = true;
    if (doneEl) doneEl.hidden = true;
    if (restoreHint) restoreHint.hidden = true;
    setStatus('Update wird gestartet…');
    setProgress(0);
    postAction('install_start').then(function (res) {
      if (res.error) { showError(res.error, !!res.serverFailure); return; }
      if (res.noUpdate) { finishInfo(res.message); return; }
      if (res.done) { finish(res.message); return; }
      var first = res.nextStep || 1;
      runStep(first);
    }).catch(function () {
      showError('Verbindung zum Server abgebrochen — bitte mit dem „Weiter"-Button Schritt für Schritt fortfahren.', false);
    });
  }

  if (startForm) {
    startForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      startOneClick();
    });
  }
  // Laufender Update-Lauf (z. B. nach Neuladen der Seite): automatisch
  // mit dem nächsten Schritt weitermachen, statt zu warten.
  if (runCard) {
    var manual = document.getElementById('update-manual-step-form');
    if (manual) manual.style.display = 'none';
    progress.hidden = false;
    var firstStep = parseInt(runCard.getAttribute('data-step'), 10) || 1;
    setTimeout(function () {
      if (running) return;
      running = true;
      runStep(firstStep);
    }, 500);
  }
})();
