// v10.3.8: Tap-/Klick-Reaktion der animierten Haustiere (Herz + Sprung).
(function () {
  'use strict';
  document.querySelectorAll('[data-pet-anim]').forEach(function (el) {
    el.addEventListener('click', function () {
      el.classList.remove('pet-react');
      void el.offsetWidth;
      el.classList.add('pet-react');
      setTimeout(function () { el.classList.remove('pet-react'); }, 850);
    });
  });
})();
