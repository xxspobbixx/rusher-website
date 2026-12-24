// v8.7.0 Badges: Filter, Suche, Sortierung (rein clientseitig).
(function () {
  var cards = Array.prototype.slice.call(document.querySelectorAll('[data-badge-card]'));
  if (!cards.length) return;
  var filter = 'alle';
  var search = document.getElementById('badgeSearch');
  var sort = document.getElementById('badgeSort');
  var empty = document.getElementById('badgeEmpty');
  function apply() {
    var q = (search && search.value || '').toLowerCase().trim();
    var visible = 0;
    cards.forEach(function (card) {
      var ok = true;
      if (filter === 'verdient' || filter === 'offen') ok = card.dataset.state === filter;
      else if (filter !== 'alle') ok = card.dataset.category === filter;
      if (ok && q) ok = (card.dataset.name || '').indexOf(q) !== -1;
      card.hidden = !ok;
      if (ok) visible++;
    });
    document.querySelectorAll('[data-badge-section]').forEach(function (sec) {
      var any = sec.querySelector('[data-badge-card]:not([hidden])');
      sec.hidden = !any;
    });
    if (empty) empty.hidden = visible !== 0;
  }
  document.querySelectorAll('[data-badge-filter]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      filter = btn.dataset.badgeFilter;
      document.querySelectorAll('[data-badge-filter]').forEach(function (b) {
        b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
      });
      apply();
    });
  });
  if (search) search.addEventListener('input', apply);
  if (sort) sort.addEventListener('change', function () {
    var mode = sort.value;
    document.querySelectorAll('.badge-grid').forEach(function (grid) {
      var items = Array.prototype.slice.call(grid.querySelectorAll('[data-badge-card]'));
      items.sort(function (a, b) {
        if (mode === 'fortschritt') return (+b.dataset.progress) - (+a.dataset.progress);
        if (mode === 'punkte') return (+b.dataset.points) - (+a.dataset.points);
        if (mode === 'name') return (a.dataset.name || '').localeCompare(b.dataset.name || '');
        return 0;
      });
      items.forEach(function (item) { grid.appendChild(item); });
    });
  });
})();
