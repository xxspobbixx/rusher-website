// v8.8.0 Punkte-Shop: Geschenk-Formulare, Live-Vorschau-Anprobieren,
// Wunschliste (AJAX mit POST-Fallback), Countdowns, Featured-Carousel.
(function () {
  'use strict';
  // Geschenk-Formular je Karte auf-/zuklappen.
  document.querySelectorAll('[data-gift-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var form = document.getElementById('gift-' + btn.getAttribute('data-gift-toggle'));
      if (!form) return;
      var open = form.hasAttribute('hidden');
      document.querySelectorAll('.shop-gift-form').forEach(function (f) { f.setAttribute('hidden', ''); });
      document.querySelectorAll('[data-gift-toggle]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
      if (open) {
        form.removeAttribute('hidden');
        btn.setAttribute('aria-expanded', 'true');
        var input = form.querySelector('input[name="geschenk_an"]');
        if (input) input.focus();
      }
    });
  });

  // Live-Vorschau: Item vorübergehend anprobieren (nur Anzeige).
  var card = document.querySelector('[data-preview-card]');
  var deco = document.querySelector('[data-preview-deco]');
  var nameplate = document.querySelector('[data-preview-nameplate]');
  var nameEl = document.querySelector('[data-preview-name]');
  var avatar = document.querySelector('[data-preview-avatar]');
  var badge = document.querySelector('[data-preview-badge]');
  var label = document.querySelector('[data-preview-label]');
  var resetBtn = document.querySelector('[data-preview-reset]');
  function setClass(el, base, extra) {
    if (!el) return;
    el.className = (base + (extra ? ' ' + extra : '')).trim();
  }
  function applyOwn() {
    if (deco) setClass(deco, 'avatar-decoration', deco.getAttribute('data-own-deco') ? 'avatar-decoration-' + deco.getAttribute('data-own-deco') : '');
    if (nameplate) setClass(nameplate, '', nameplate.getAttribute('data-own-nameplate') ? 'nameplate nameplate-' + nameplate.getAttribute('data-own-nameplate') : '');
    if (nameEl) setClass(nameEl, '', nameEl.getAttribute('data-own-name-class') || '');
    if (avatar) setClass(avatar, 'shop-prev-avatar', avatar.getAttribute('data-own-avatar-class') || '');
    if (card) {
      var own = [];
      if (card.getAttribute('data-own-overlay')) own.push('profile-overlay-' + card.getAttribute('data-own-overlay'));
      if (card.getAttribute('data-own-card-class')) own.push(card.getAttribute('data-own-card-class'));
      setClass(card, 'shop-preview-mock', own.join(' '));
    }
    if (badge) badge.setAttribute('hidden', '');
    if (resetBtn) resetBtn.setAttribute('hidden', '');
    if (label) label.textContent = 'So sieht dein Profil aktuell aus. Tippe bei einem Item auf „Anprobieren“.';
  }
  document.querySelectorAll('[data-tryon]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      applyOwn();
      var d = btn.getAttribute('data-try-deco');
      var o = btn.getAttribute('data-try-overlay');
      var n = btn.getAttribute('data-try-nameplate');
      var ac = btn.getAttribute('data-try-avatar-class');
      var nc = btn.getAttribute('data-try-name-class');
      var cc = btn.getAttribute('data-try-card-class');
      if (d && deco) setClass(deco, 'avatar-decoration', 'avatar-decoration-' + d);
      if (n && nameplate) setClass(nameplate, '', 'nameplate nameplate-' + n);
      if (nc && nameEl) setClass(nameEl, '', nc);
      if (ac && avatar) setClass(avatar, 'shop-prev-avatar', ac);
      if ((o || cc) && card) {
        var extra = [];
        if (o) extra.push('profile-overlay-' + o);
        if (cc) extra.push(cc);
        setClass(card, 'shop-preview-mock', extra.join(' '));
      }
      if (badge) badge.removeAttribute('hidden');
      if (resetBtn) resetBtn.removeAttribute('hidden');
      if (label) label.textContent = 'Vorschau: ' + (btn.getAttribute('data-try-name') || 'Item') + ' — nur Anzeige, noch nicht gekauft.';
      var preview = document.getElementById('shopPreview');
      if (preview && window.innerWidth <= 900) preview.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
  });
  if (resetBtn) resetBtn.addEventListener('click', applyOwn);
  var toggle = document.querySelector('[data-preview-toggle]');
  var body = document.querySelector('[data-preview-body]');
  if (toggle && body) {
    toggle.addEventListener('click', function () {
      var open = !body.hasAttribute('hidden');
      if (open) { body.setAttribute('hidden', ''); toggle.textContent = 'Ausklappen'; toggle.setAttribute('aria-expanded', 'false'); }
      else { body.removeAttribute('hidden'); toggle.textContent = 'Einklappen'; toggle.setAttribute('aria-expanded', 'true'); }
    });
  }

  // Wunschliste per AJAX (Fallback: normales Formular-Submit).
  // v10.3.8: Herz-Button + beschrifteter Button bleiben synchron,
  // dazu Toast-Rückmeldung ohne Neuladen.
  var wishToast = document.querySelector('[data-wish-toast]');
  var wishToastTimer = null;
  function showWishToast(text, isError) {
    if (!wishToast) return;
    wishToast.textContent = text;
    wishToast.classList.toggle('is-error', !!isError);
    wishToast.removeAttribute('hidden');
    if (wishToastTimer) clearTimeout(wishToastTimer);
    wishToastTimer = setTimeout(function () { wishToast.setAttribute('hidden', ''); }, 3200);
  }
  document.querySelectorAll('.shop-wish-form').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.fetch || !window.FormData) return;
      ev.preventDefault();
      var data = new FormData(form);
      data.append('ajax', '1');
      var itemId = data.get('item_id');
      var btns = document.querySelectorAll('[data-wish-btn="' + itemId + '"]');
      btns.forEach(function (b) { b.disabled = true; });
      fetch('shop.php', { method: 'POST', body: data, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          btns.forEach(function (b) { b.disabled = false; });
          if (!res || !res.ok) {
            showWishToast((res && res.error) || 'Wunschliste konnte nicht gespeichert werden.', true);
            return;
          }
          btns.forEach(function (b) {
            b.setAttribute('aria-pressed', res.wished ? 'true' : 'false');
            b.setAttribute('title', res.wished ? 'Von der Wunschliste entfernen' : 'Auf die Wunschliste');
            var heart = b.querySelector('[data-wish-heart]');
            var label = b.querySelector('[data-wish-label]');
            if (heart) heart.textContent = res.wished ? '❤️' : '🤍';
            if (label) label.textContent = res.wished ? 'Auf deiner Wunschliste' : 'Auf die Wunschliste';
            if (!heart && !label) b.textContent = res.wished ? '❤️' : '🤍';
          });
          showWishToast(res.msg || (res.wished ? 'Auf deine Wunschliste gesetzt ❤️' : 'Von der Wunschliste entfernt.'));
        })
        .catch(function () { form.submit(); });
    });
  });

  // Countdowns für limitierte Items.
  function tickCountdowns() {
    document.querySelectorAll('[data-countdown-to]').forEach(function (el) {
      var end = new Date(el.getAttribute('data-countdown-to').replace(' ', 'T'));
      var diff = end.getTime() - Date.now();
      if (isNaN(diff)) return;
      if (diff <= 0) { el.textContent = '⏳ Limitiert — abgelaufen'; return; }
      var days = Math.floor(diff / 86400000);
      var hours = Math.floor((diff % 86400000) / 3600000);
      var mins = Math.floor((diff % 3600000) / 60000);
      el.textContent = '⏳ Nur noch ' + (days > 0 ? days + ' T ' : '') + hours + ' Std ' + mins + ' Min';
    });
  }
  tickCountdowns();
  if (document.querySelector('[data-countdown-to]')) setInterval(tickCountdowns, 60000);

  // Featured-Carousel Pfeile.
  var row = document.querySelector('[data-carousel]');
  var prev = document.querySelector('[data-carousel-prev]');
  var next = document.querySelector('[data-carousel-next]');
  if (row && prev && next) {
    prev.addEventListener('click', function () { row.scrollBy({ left: -300, behavior: 'smooth' }); });
    next.addEventListener('click', function () { row.scrollBy({ left: 300, behavior: 'smooth' }); });
  }
})();
