// v9.1.0 Forum: Beitrags-Reaktionen per AJAX + Zitat in Antwortfeld.
(function () {
  'use strict';
  var csrfEl = document.getElementById('forumCsrf');
  var csrf = csrfEl ? csrfEl.value : '';
  document.querySelectorAll('[data-forum-reaction]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var fd = new FormData();
      fd.append('csrf_token', csrf);
      fd.append('action', 'reaktion');
      fd.append('post_id', btn.getAttribute('data-post-id'));
      fd.append('emoji', btn.getAttribute('data-forum-reaction'));
      btn.disabled = true;
      fetch(location.pathname + location.search, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          btn.disabled = false;
          if (!res.ok) return;
          var wrap = btn.closest('[data-forum-reactions]');
          if (!wrap) return;
          wrap.querySelectorAll('[data-forum-reaction]').forEach(function (b) {
            var e = b.getAttribute('data-forum-reaction');
            var info = res.reactions[e] || { count: 0, mine: false };
            b.textContent = e + (info.count ? ' ' + info.count : '');
            b.classList.toggle('wall-btn-active', !!info.mine);
          });
        })
        .catch(function () { btn.disabled = false; });
    });
  });
  document.querySelectorAll('[data-forum-quote]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var ta = document.getElementById('forumReplyText');
      if (!ta) return;
      var quote = '💬 ' + btn.getAttribute('data-forum-quote') + ' schrieb:\n> ' +
        (btn.getAttribute('data-quote-text') || '').split('\n').join('\n> ') + '\n\n';
      ta.value = quote + ta.value;
      ta.focus();
      ta.scrollIntoView({ behavior: 'smooth', block: 'center' });
      ta.dispatchEvent(new Event('input'));
    });
  });
})();
