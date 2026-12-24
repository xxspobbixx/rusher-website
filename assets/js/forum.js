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
      var quote = '[quote=' + btn.getAttribute('data-forum-quote') + ']' +
        (btn.getAttribute('data-quote-text') || '') + '[/quote]\n\n';
      ta.value = quote + ta.value;
      ta.focus();
      ta.scrollIntoView({ behavior: 'smooth', block: 'center' });
      ta.dispatchEvent(new Event('input'));
    });
  });
})();

// v9.2.0: Editor-Leiste, Code/Link kopieren, Entwurf-Autosave,
// @Erwähnungen-Autocomplete.
(function () {
  'use strict';
  var csrfEl = document.getElementById('forumCsrf');
  var csrf = csrfEl ? csrfEl.value : '';

  function insertAtCursor(ta, text) {
    var start = ta.selectionStart || 0, end = ta.selectionEnd || 0;
    ta.value = ta.value.slice(0, start) + text + ta.value.slice(end);
    ta.focus();
    ta.selectionStart = ta.selectionEnd = start + text.length;
    ta.dispatchEvent(new Event('input'));
  }
  document.querySelectorAll('[data-editor-insert]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var ta = document.getElementById(btn.getAttribute('data-editor-target'));
      if (ta) insertAtCursor(ta, btn.getAttribute('data-editor-insert'));
    });
  });

  function copyText(text, btn) {
    function done() { if (btn) { var old = btn.textContent; btn.textContent = '✓ Kopiert'; setTimeout(function () { btn.textContent = old; }, 1600); } }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {});
    } else {
      var tmp = document.createElement('textarea');
      tmp.value = text; document.body.appendChild(tmp); tmp.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      tmp.remove();
    }
  }
  document.querySelectorAll('[data-copy-code]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var code = btn.closest('.forum-code');
      var pre = code ? code.querySelector('pre') : null;
      if (pre) copyText(pre.innerText, btn);
    });
  });
  document.querySelectorAll('[data-copy-text]').forEach(function (btn) {
    btn.addEventListener('click', function () { copyText(btn.getAttribute('data-copy-text'), btn); });
  });

  // Entwurf-Autosave + @Autocomplete je Formular.
  document.querySelectorAll('form[data-forum-draft]').forEach(function (form) {
    var key = form.getAttribute('data-forum-draft');
    var draftUrl = form.getAttribute('data-draft-url');
    var mentionUrl = form.getAttribute('data-mention-url');
    var titleEl = form.querySelector('input[name="titel"]');
    var textEl = form.querySelector('textarea[name="text"]');
    var statusEl = form.querySelector('[data-draft-status]');
    if (!textEl) return;
    var timer = null;
    var submitted = false;
    // v9.2.1: Nach Absenden kein Autosave mehr (Entwurf wird serverseitig gelöscht).
    form.addEventListener('submit', function () { submitted = true; clearTimeout(timer); });
    // Zähler beim Laden auf Entwurf-Länge setzen.
    var counterEl = form.querySelector('#themaCounter, #antwortCounter');
    if (counterEl) counterEl.textContent = textEl.value.length + ' / 5000 Zeichen';
    function saveDraft() {
      if (!draftUrl || submitted) return;
      var fd = new FormData();
      fd.append('csrf_token', csrf);
      fd.append('key', key);
      fd.append('titel', titleEl ? titleEl.value : '');
      fd.append('text', textEl.value);
      // v9.2.1: Präfix/Art/Tags/Umfrage in Entwurf-Meta.
      ['praefix', 'typ', 'tags', 'umfrage_frage', 'umfrage_optionen', 'umfrage_tage'].forEach(function (name) {
        var el = form.querySelector('[name="' + name + '"]');
        fd.append(name, el ? el.value : '');
      });
      var multi = form.querySelector('[name="umfrage_mehrfach"]');
      fd.append('umfrage_mehrfach', multi && multi.checked ? '1' : '');
      fetch(draftUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (statusEl && res.ok) statusEl.textContent = 'Entwurf gespeichert ' + (res.saved_at || '');
        }).catch(function () {});
    }
    form.querySelectorAll('input, select, textarea').forEach(function (el) {
      if (!el) return;
      el.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(saveDraft, 1200);
      });
    });

    // @Autocomplete
    var box = document.createElement('div');
    box.className = 'forum-mention-box';
    box.hidden = true;
    textEl.parentNode.appendChild(box);
    var mentionTimer = null;
    textEl.addEventListener('input', function () {
      var before = textEl.value.slice(0, textEl.selectionStart || 0);
      var m = before.match(/@([A-Za-z0-9_.-]{1,30})$/);
      if (!m || !mentionUrl) { box.hidden = true; return; }
      clearTimeout(mentionTimer);
      mentionTimer = setTimeout(function () {
        fetch(mentionUrl + '&q=' + encodeURIComponent(m[1]), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            var members = (res && res.members) || [];
            if (!members.length) { box.hidden = true; return; }
            box.innerHTML = '';
            members.forEach(function (mem) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'forum-mention-item' + (mem.is_group ? ' forum-mention-group-item' : '');
              b.textContent = '@' + mem.username + (mem.display_name && mem.display_name !== mem.username ? ' · ' + mem.display_name : '');
              b.addEventListener('click', function () {
                var pos = textEl.selectionStart || 0;
                var head = textEl.value.slice(0, pos).replace(/@([A-Za-z0-9_.-]{1,30})$/, '@' + mem.username + ' ');
                textEl.value = head + textEl.value.slice(pos);
                box.hidden = true;
                textEl.focus();
                textEl.selectionStart = textEl.selectionEnd = head.length;
                textEl.dispatchEvent(new Event('input'));
              });
              box.appendChild(b);
            });
            box.hidden = false;
          }).catch(function () { box.hidden = true; });
      }, 220);
    });
    document.addEventListener('click', function (ev) {
      if (!box.contains(ev.target) && ev.target !== textEl) box.hidden = true;
    });
  });
})();
