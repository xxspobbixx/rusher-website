// Frontend-JS: Mobile-Menü + Projekt-Filter. Kein Framework, keine Bibliothek.
// v6.8: Countdown zum nächsten Event ([data-countdown] mit Datum).
(function () {
  'use strict';

  var toggle = document.getElementById('menuToggle');
  var nav = document.getElementById('mainNav');
  // v7.9: Mobiles Menü als Overlay (Suche + Icon-Kacheln) statt langer
  // Liste. Auf dem Desktop bleibt die normale Navigation.
  var mobileMenu = document.getElementById('mobileMenu');
  function setMobileMenu(open) {
    if (!mobileMenu) return;
    if (open) {
      // v7.9.1: Overlay immer direkt ans <body> haengen. In einem
      // Vorfahren mit backdrop-filter/transform/filter wuerde
      // position:fixed relativ zu diesem Vorfahren berechnet und
      // das Menue waere nur so hoch wie der Header (transparenter
      // Rest ueber der Seite).
      if (mobileMenu.parentNode !== document.body) {
        document.body.appendChild(mobileMenu);
      }
      mobileMenu.hidden = false;
      requestAnimationFrame(function () { mobileMenu.classList.add('open'); });
      document.body.classList.add('mobile-menu-open');
      var search = document.getElementById('mobileMenuSearch');
      if (search) { search.value = ''; filterMobileMenu(''); }
    } else {
      mobileMenu.classList.remove('open');
      mobileMenu.hidden = true;
      document.body.classList.remove('mobile-menu-open');
    }
    if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  function filterMobileMenu(query) {
    if (!mobileMenu) return;
    var q = (query || '').trim().toLowerCase();
    var anyVisible = false;
    mobileMenu.querySelectorAll('[data-menu-section]').forEach(function (section) {
      var sectionVisible = false;
      section.querySelectorAll('.mobile-tile').forEach(function (tile) {
        var label = tile.getAttribute('data-menu-label') || '';
        var show = q === '' || label.indexOf(q) !== -1;
        tile.style.display = show ? '' : 'none';
        if (show) { sectionVisible = true; anyVisible = true; }
      });
      section.style.display = sectionVisible ? '' : 'none';
      if (q !== '' && sectionVisible) section.classList.remove('closed');
    });
    var empty = document.getElementById('mobileMenuEmpty');
    if (empty) empty.hidden = anyVisible;
  }
  if (toggle && mobileMenu) {
    toggle.addEventListener('click', function () {
      setMobileMenu(mobileMenu.hidden);
    });
    var closeBtn = document.getElementById('mobileMenuClose');
    if (closeBtn) closeBtn.addEventListener('click', function () { setMobileMenu(false); });
    var searchInput = document.getElementById('mobileMenuSearch');
    if (searchInput) searchInput.addEventListener('input', function () { filterMobileMenu(searchInput.value); });
    mobileMenu.querySelectorAll('.mobile-menu-group-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var group = btn.closest('.mobile-menu-group');
        if (!group) return;
        var closed = group.classList.toggle('closed');
        btn.setAttribute('aria-expanded', closed ? 'false' : 'true');
      });
    });
    mobileMenu.querySelectorAll('.mobile-tile').forEach(function (tile) {
      tile.addEventListener('click', function () { setMobileMenu(false); });
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !mobileMenu.hidden) setMobileMenu(false);
    });
    // v7.9.1: Auf Desktop-Breite gedreht/vergroessert -> Menue zu,
    // Scroll-Sperre aufheben.
    window.addEventListener('resize', function () {
      if (window.innerWidth > 720 && !mobileMenu.hidden) setMobileMenu(false);
    });
  } else if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  // v6.3: Menü-Gruppen (Dropdown/Akkordeon). Klick öffnet eine Gruppe und
  // schließt die anderen; Escape oder Klick außerhalb schließt alle.
  // Nach Klick auf einen Menü-Link schließt sich das Handy-Menü.
  (function () {
    if (!nav) return;
    var groups = nav.querySelectorAll('.nav-group');
    function closeAll(except) {
      groups.forEach(function (g) {
        if (g !== except) {
          g.classList.remove('open');
          var b = g.querySelector('.nav-group-btn');
          if (b) b.setAttribute('aria-expanded', 'false');
        }
      });
    }
    groups.forEach(function (group) {
      var btn = group.querySelector('.nav-group-btn');
      if (!btn) return;
      btn.addEventListener('click', function (ev) {
        ev.stopPropagation();
        var willOpen = !group.classList.contains('open');
        closeAll(group);
        group.classList.toggle('open', willOpen);
        btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      });
    });
    nav.querySelectorAll('.nav-sub a, .nav-item > a').forEach(function (link) {
      link.addEventListener('click', function () {
        closeAll(null);
        nav.classList.remove('open');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
      });
    });
    document.addEventListener('click', function (ev) {
      if (nav && !nav.contains(ev.target)) closeAll(null);
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') closeAll(null);
    });
  })();

  // Projekt-Filter: Karten clientseitig filtern, URL-Parameter bleibt optional.
  var bar = document.getElementById('filterBar');
  var grid = document.getElementById('projectGrid');
  if (bar && grid) {
    bar.addEventListener('click', function (ev) {
      var btn = ev.target.closest('.filter-btn');
      if (!btn) return;
      var cat = btn.getAttribute('data-cat') || '';
      bar.querySelectorAll('.filter-btn').forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      grid.querySelectorAll('.project-card').forEach(function (card) {
        var show = cat === '' || card.getAttribute('data-category') === cat;
        card.style.display = show ? '' : 'none';
      });
      var url = new URL(window.location.href);
      if (cat === '') { url.searchParams.delete('cat'); } else { url.searchParams.set('cat', cat); }
      window.history.replaceState(null, '', url.toString());
    });
  }
})();

  // Bestätigungs-Dialog für Formulare mit data-confirm (z. B. Blockieren).
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.confirm(form.getAttribute('data-confirm') || 'Wirklich ausführen?')) {
        ev.preventDefault();
      }
    });
  });

  // v6.7: Kein Theme-Umschalter mehr — nur EIN Theme ist aktiv, das der
  // Admin unter System -> Themes wählt (settings.active_theme). Kein JS
  // nötig: Das CSS kommt serverseitig aus themes/<slug>/style.css.

  // v6.3: Benachrichtigungs-Glocke — Dropdown + Zähler-Polling alle 60 s.
  (function () {
    var bell = document.getElementById('notifBell');
    var drop = document.getElementById('notifDropdown');
    if (!bell || !drop) return;
    function closeDrop() {
      drop.hidden = true;
      bell.setAttribute('aria-expanded', 'false');
    }
    bell.addEventListener('click', function (ev) {
      ev.stopPropagation();
      var open = drop.hidden;
      document.querySelectorAll('.notif-dropdown').forEach(function (d) { d.hidden = true; });
      drop.hidden = !open;
      bell.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (ev) {
      if (!drop.contains(ev.target)) closeDrop();
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') closeDrop();
    });
    // Zähler alle 60 Sekunden aktualisieren (kein Echtzeit-Push).
    function poll() {
      fetch('notifications.php?action=count', { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
          if (!data) return;
          var n = parseInt(data.unread, 10) || 0;
          var badge = document.getElementById('notifCount');
          if (n > 0) {
            if (badge) { badge.textContent = String(n); }
            else {
              var span = document.createElement('span');
              span.className = 'notif-count';
              span.id = 'notifCount';
              span.textContent = String(n);
              bell.appendChild(span);
            }
          } else if (badge) {
            badge.remove();
          }
        })
        .catch(function () {});
    }
    window.setInterval(poll, 60000);
  })();

  // v6.3: Wall-Kommentare auf-/zuklappen (ein Beitrag nach dem anderen).
  document.querySelectorAll('.wall-comments-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var list = document.getElementById(btn.getAttribute('data-target') || '');
      if (!list) return;
      var open = list.hidden;
      list.hidden = !open;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });

  // v6.3: Lightbox für hochgeladene Wall-Bilder (einfach, eigenes JS/CSS).
  document.querySelectorAll('.wall-lightbox-link').forEach(function (link) {
    link.addEventListener('click', function (ev) {
      ev.preventDefault();
      var box = document.createElement('div');
      box.className = 'wall-lightbox';
      box.setAttribute('role', 'dialog');
      box.setAttribute('aria-label', 'Bild vergrößert');
      var img = document.createElement('img');
      img.src = link.getAttribute('href') || '';
      img.alt = 'Wall-Bild, vergrößert';
      box.appendChild(img);
      box.addEventListener('click', function () { box.remove(); });
      document.addEventListener('keydown', function onKey(e) {
        if (e.key === 'Escape') { box.remove(); document.removeEventListener('keydown', onKey); }
      });
      document.body.appendChild(box);
    });
  });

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

// v6.8: Countdown zum nächsten Event — [data-countdown="2026-12-19 19:00:00"].
// Aktualisiert jede Minute, ohne Lib. Datum kommt aus PHP (index.php).
(function () {
  'use strict';
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function tick() {
    document.querySelectorAll('[data-countdown]').forEach(function (el) {
      var target = new Date(el.getAttribute('data-countdown').replace(' ', 'T'));
      if (isNaN(target.getTime())) return;
      var diff = target.getTime() - Date.now();
      if (diff <= 0) {
        el.textContent = 'Das Event läuft jetzt bzw. ist vorbei.';
        return;
      }
      var days = Math.floor(diff / 86400000);
      var hours = Math.floor(diff % 86400000 / 3600000);
      var mins = Math.floor(diff % 3600000 / 60000);
      el.textContent = 'Noch ' + days + (days === 1 ? ' Tag, ' : ' Tage, ') + pad(hours) + ':' + pad(mins) + ' Std. bis zum Event.';
    });
  }
  tick();
  setInterval(tick, 60000);
})();

// v8.0: Farbmodus (Dark Mode) — Header-Button 🌓/☀️/🌙.
// Einstellung auto -> light -> dark -> auto. Das Inline-Script im
// <head> (includes/theme.php: colorModeHeadScript) hat data-color-mode
// schon vor dem ersten Paint gesetzt; hier wird nur noch umgeschaltet,
// gespeichert (localStorage + Cookie + farbe-modus.php per fetch, dort
// für Mitglieder in members.color_mode) und bei "Automatisch" auf
// Systemwechsel reagiert. Ohne JS postet das Formular normal.
(function () {
  'use strict';
  var KEY = 'r2510_color_mode';
  var ORDER = ['auto', 'light', 'dark'];
  var ICONS = { auto: '🌓', light: '☀️', dark: '🌙' };
  var LABELS = { auto: 'Automatisch', light: 'Hell', dark: 'Dunkel' };
  var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

  function valid(mode) { return ORDER.indexOf(mode) !== -1 ? mode : null; }
  function storedPref() {
    var pref = valid(window.R2510_COLOR_MODE_PREF)
      || valid(document.documentElement.getAttribute('data-color-mode-pref'));
    if (!pref) {
      try { pref = valid(window.localStorage.getItem(KEY)); } catch (e) { pref = null; }
    }
    if (!pref) {
      var m = document.cookie.match(/(?:^|;\s*)r2510_color_mode=(auto|light|dark)/);
      pref = m ? m[1] : null;
    }
    return pref || 'auto';
  }
  var pref = storedPref();

  function apply() {
    var dark = pref === 'dark' || (pref === 'auto' && media && media.matches);
    var root = document.documentElement;
    root.setAttribute('data-color-mode', dark ? 'dark' : 'light');
    root.setAttribute('data-color-mode-pref', pref);
    root.classList.toggle('dark', dark);
    root.style.colorScheme = dark ? 'dark' : 'light';
    window.R2510_COLOR_MODE_PREF = pref;
    var btn = document.getElementById('colorModeToggle');
    if (btn) {
      btn.setAttribute('data-color-mode-pref', pref);
      btn.setAttribute('aria-label', 'Farbmodus: ' + LABELS[pref] + '. Klicken zum Wechseln');
      btn.title = 'Farbmodus: ' + LABELS[pref] + ' (klicken zum Wechseln)';
      var icon = document.getElementById('colorModeIcon');
      if (icon) icon.textContent = ICONS[pref];
    }
    var next = document.getElementById('colorModeNext');
    if (next) next.value = ORDER[(ORDER.indexOf(pref) + 1) % ORDER.length];
  }

  function persist() {
    try { window.localStorage.setItem(KEY, pref); } catch (e) {}
    document.cookie = KEY + '=' + pref + '; Max-Age=' + (365 * 24 * 60 * 60)
      + '; Path=/; SameSite=Lax' + (window.location.protocol === 'https:' ? '; Secure' : '');
    var form = document.querySelector('.color-mode-form');
    var csrf = form ? form.querySelector('input[name="csrf_token"]') : null;
    if (!window.fetch || !csrf) return;
    var data = new FormData();
    data.append('csrf_token', csrf.value);
    data.append('mode', pref);
    data.append('ajax', '1');
    fetch('farbe-modus.php', {
      method: 'POST',
      body: data,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    }).catch(function () { /* Cookie/localStorage gelten trotzdem. */ });
  }

  var toggleBtn = document.getElementById('colorModeToggle');
  if (toggleBtn) {
    toggleBtn.addEventListener('click', function (ev) {
      ev.preventDefault();
      pref = ORDER[(ORDER.indexOf(pref) + 1) % ORDER.length];
      apply();
      persist();
    });
  }

  // "Automatisch": Systemwechsel (z. B. Handy schaltet abends um) live folgen.
  if (media) {
    var onSystemChange = function () { if (pref === 'auto') apply(); };
    if (media.addEventListener) media.addEventListener('change', onSystemChange);
    else if (media.addListener) media.addListener(onSystemChange);
  }
  // Andere Tabs synchron halten.
  window.addEventListener('storage', function (ev) {
    if (ev.key === KEY && valid(ev.newValue) && ev.newValue !== pref) {
      pref = ev.newValue;
      apply();
    }
  });

  apply();
})();
