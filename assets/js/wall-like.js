// v9.0.0: Wall-Like/Reaktionen + Kommentar-Likes per AJAX — kein Reload,
// kein Scroll-Sprung, Optimistic UI mit Rollback bei Fehler.
// Delegation auf document: funktioniert auch für autoloadete Beiträge.
(function () {
  'use strict';
  function countEl(btn) { return btn.querySelector('.wall-reaction-count, .wall-like-count'); }
  function setCount(btn, n) {
    var el = countEl(btn);
    if (n > 0) {
      if (!el) { el = document.createElement('span'); el.className = btn.classList.contains('wall-reaction') ? 'wall-reaction-count' : 'wall-like-count'; btn.appendChild(el); }
      el.textContent = n;
    } else if (el) { el.remove(); }
    btn.dataset.count = n;
  }
  function getCount(btn) {
    var el = countEl(btn);
    return el ? (parseInt(el.textContent, 10) || 0) : 0;
  }
  document.addEventListener('submit', function (ev) {
    var form = ev.target.closest ? ev.target.closest('form.wall-ajax-like') : null;
    if (!form) return;
    ev.preventDefault();
    var btn = form.querySelector('button[type="submit"], button');
    if (!btn || btn.disabled) return;
    var isReaction = btn.classList.contains('wall-reaction');
    var activeClass = isReaction ? 'wall-reaction-active' : 'wall-btn-active';
    var group = isReaction ? form.closest('.wall-reactions') : null;
    // Snapshot für Rollback
    var snapshot = [];
    var buttons = group ? group.querySelectorAll('.wall-reaction') : [btn];
    buttons.forEach(function (b) { snapshot.push({ b: b, active: b.classList.contains(activeClass), count: getCount(b) }); });
    // Optimistic: angeklickte Reaktion togglen, andere deaktivieren
    var wasActive = btn.classList.contains(activeClass);
    buttons.forEach(function (b) {
      if (b === btn) {
        b.classList.toggle(activeClass, !wasActive);
        setCount(b, Math.max(0, getCount(b) + (wasActive ? -1 : 1)));
      } else if (b.classList.contains(activeClass)) {
        b.classList.remove(activeClass);
        setCount(b, Math.max(0, getCount(b) - 1));
      }
    });
    btn.disabled = true;
    var data = new FormData(form);
    data.append('ajax_like', '1');
    fetch('wall.php', { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.ok) throw new Error((res && res.error) || 'Fehler');
        if (res.counts && group) {
          group.querySelectorAll('form.wall-ajax-like').forEach(function (f) {
            var key = f.querySelector('input[name="reaktion"]').value;
            var b = f.querySelector('.wall-reaction');
            setCount(b, res.counts[key] || 0);
            b.classList.toggle('wall-reaction-active', res.my_reaction === key);
          });
        } else if (typeof res.count !== 'undefined') {
          setCount(btn, res.count);
          btn.classList.toggle(activeClass, !!res.liked);
        }
      })
      .catch(function () {
        snapshot.forEach(function (s) { s.b.classList.toggle(activeClass, s.active); setCount(s.b, s.count); });
        btn.title = 'Konnte nicht gespeichert werden — bitte erneut versuchen.';
      })
      .finally(function () { btn.disabled = false; });
  });
})();
