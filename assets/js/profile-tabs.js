// v9.0.0 Profil-Tabs: Übersicht / Wall / Galerie / Badges / Aktivitäten.
// Karten werden per Überschrift einem Tab zugeordnet, Deep-Link #tab-<name>.
(function () {
  'use strict';
  var nav = document.querySelector('[data-profile-tabs]');
  if (!nav) return;
  var cards = Array.prototype.slice.call(document.querySelectorAll('.profile-container .profile-card, .profile-container .card'));
  function tabOf(card) {
    var h = card.querySelector('h2');
    var t = h ? h.textContent : '';
    if (/Wall von|Wall-Beiträge/.test(t)) return 'wall';
    if (/Galerie/.test(t)) return 'galerie';
    if (/Badges/.test(t)) return 'badges';
    if (/Aktivitäten/.test(t)) return 'aktivitaeten';
    return 'uebersicht';
  }
  cards.forEach(function (c) { c.setAttribute('data-profile-tab', tabOf(c)); });
  function show(tab) {
    cards.forEach(function (c) {
      c.hidden = tab !== 'uebersicht' && c.getAttribute('data-profile-tab') !== tab;
      if (tab === 'uebersicht') c.hidden = c.getAttribute('data-profile-tab') !== 'uebersicht';
    });
    nav.querySelectorAll('button').forEach(function (b) {
      var active = b.getAttribute('data-tab') === tab;
      b.classList.toggle('is-active', active);
      b.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    try { history.replaceState(null, '', '#tab-' + tab); } catch (e) {}
  }
  nav.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-tab]');
    if (btn) show(btn.getAttribute('data-tab'));
  });
  var initial = (location.hash.match(/#tab-([a-z]+)/) || [])[1] || 'uebersicht';
  show(['uebersicht', 'wall', 'galerie', 'badges', 'aktivitaeten'].indexOf(initial) >= 0 ? initial : 'uebersicht');
})();
