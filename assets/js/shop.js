// v8.6.0 Punkte-Shop: Geschenk-Formular je Karte auf-/zuklappen.
(function () {
  'use strict';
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
})();
