// v9.0.1 Galerie: Upload-Vorschau (Drag&Drop), Lightbox mit
// Swipe/Tastatur, Likes, Kommentare, Melden (AJAX).
(function () {
  'use strict';
  var csrf = (document.getElementById('galleryCsrf') || {}).value || '';
  function post(url, data) {
    var fd = new FormData();
    fd.append('csrf_token', csrf);
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }
  // Album-Like
  document.querySelectorAll('[data-gallery-album-like]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      post('galerie.php?ajax=like_album', { album_id: btn.getAttribute('data-gallery-album-like') })
        .then(function (res) {
          if (res.ok) {
            btn.querySelector('[data-like-count]').textContent = res.count;
            btn.classList.toggle('btn-ghost', !res.liked);
          }
        });
    });
  });
  // Upload-Vorschau + Drag&Drop
  var drop = document.querySelector('[data-gallery-drop]');
  var files = document.querySelector('[data-gallery-files]');
  var preview = document.querySelector('[data-gallery-preview]');
  function showPreview(list) {
    if (!preview) return;
    preview.innerHTML = '';
    Array.prototype.slice.call(list, 0, 20).forEach(function (f) {
      if (!/^image\//.test(f.type)) return;
      var img = document.createElement('img');
      img.alt = f.name;
      img.src = URL.createObjectURL(f);
      img.onload = function () { URL.revokeObjectURL(img.src); };
      preview.appendChild(img);
    });
  }
  if (files) files.addEventListener('change', function () { showPreview(files.files); });
  if (drop) {
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('drag-over'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('drag-over'); });
    });
    drop.addEventListener('drop', function (e) {
      if (files && e.dataTransfer.files.length) {
        try { files.files = e.dataTransfer.files; } catch (err) {}
        showPreview(e.dataTransfer.files);
      }
    });
  }
  // Lightbox v9.0.1: Pfeile/Zähler/Thumbnails/Swipe/Tastatur,
  // Deep-Link, Kommentar-Sheet mit AJAX (schreiben/liken/melden).
  var lb = document.querySelector('[data-gallery-lightbox]');
  var thumbs = Array.prototype.slice.call(document.querySelectorAll('[data-gallery-open][data-photo-id]'));
  if (!lb || !thumbs.length) return;
  var img = lb.querySelector('[data-lb-img]');
  var caption = lb.querySelector('[data-lb-caption]');
  var counter = lb.querySelector('[data-lb-counter]');
  var titleEl = lb.querySelector('[data-lb-title]');
  var stage = lb.querySelector('[data-lb-stage]');
  var thumbsStrip = lb.querySelector('[data-lb-thumbs]');
  var side = lb.querySelector('[data-lb-side]');
  var likeBtn = lb.querySelector('[data-lb-like]');
  var likeCount = lb.querySelector('[data-lb-like-count]');
  var commentCounts = lb.querySelectorAll('[data-lb-comment-count]');
  var commentsBox = lb.querySelector('[data-lb-comments]');
  var commentForm = lb.querySelector('[data-lb-comment-form]');
  var commentMsg = lb.querySelector('[data-lb-comment-msg]');
  var reportForm = lb.querySelector('[data-lb-report-form]');
  var prevBtn = lb.querySelector('[data-lb-prev]');
  var nextBtn = lb.querySelector('[data-lb-next]');
  var idx = 0, touchX = null, touchY = null, commentsSeq = 0;
  function current() { return thumbs[idx]; }
  function setCommentCount(n) {
    commentCounts.forEach(function (el) { el.textContent = n; });
    current().setAttribute('data-comments', n);
    var meta = current().querySelector('.gallery-item-meta');
    if (meta) meta.textContent = '❤️ ' + current().getAttribute('data-likes') + ' · 💬 ' + n;
  }
  // Thumbnail-Leiste bauen
  var stripBtns = thumbs.map(function (t, i) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'gallery-lb-thumb';
    b.setAttribute('aria-label', 'Foto ' + (i + 1) + ' von ' + thumbs.length);
    var im = document.createElement('img');
    im.src = t.getAttribute('data-thumb') || t.getAttribute('data-full');
    im.alt = '';
    im.loading = 'lazy';
    b.appendChild(im);
    b.addEventListener('click', function () { show(i); });
    thumbsStrip.appendChild(b);
    return b;
  });
  function fmtDate(s) {
    var d = new Date(String(s || '').replace(' ', 'T'));
    return isNaN(d) ? '' : d.toLocaleDateString('de-DE') + ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
  }
  function commentNode(c) {
    var div = document.createElement('div');
    div.className = 'gallery-comment';
    var head = document.createElement('div');
    head.className = 'gallery-comment-head';
    var name = document.createElement('strong');
    name.textContent = c.name;
    var when = document.createElement('span');
    when.className = 'muted small';
    when.textContent = fmtDate(c.created);
    head.appendChild(name); head.appendChild(when);
    var body = document.createElement('p');
    body.textContent = c.body;
    div.appendChild(head); div.appendChild(body);
    var actions = document.createElement('p');
    actions.className = 'gallery-comment-actions';
    var like = document.createElement('button');
    like.type = 'button';
    like.className = 'btn btn-small' + (c.liked ? '' : ' btn-ghost');
    like.textContent = '❤️ ' + (c.likes || 0);
    like.setAttribute('aria-label', 'Kommentar liken');
    like.addEventListener('click', function () {
      post('galerie.php?ajax=comment_like', { photo_id: current().getAttribute('data-photo-id'), comment_id: c.id })
        .then(function (res) {
          if (!res.ok) return;
          c.likes = res.count; c.liked = res.liked;
          like.textContent = '❤️ ' + res.count;
          like.classList.toggle('btn-ghost', !res.liked);
        });
    });
    actions.appendChild(like);
    if (c.own) {
      var del = document.createElement('button');
      del.type = 'button'; del.className = 'btn btn-small btn-ghost'; del.textContent = '🗑️ Löschen';
      del.addEventListener('click', function () {
        if (!window.confirm('Kommentar wirklich löschen?')) return;
        post('galerie.php?ajax=comment_delete', { photo_id: current().getAttribute('data-photo-id'), comment_id: c.id })
          .then(function (res) {
            if (res.ok) { div.remove(); setCommentCount(res.count); if (!commentsBox.children.length) showEmptyComments(); }
          });
      });
      actions.appendChild(del);
    } else {
      var rep = document.createElement('button');
      rep.type = 'button'; rep.className = 'btn btn-small btn-ghost'; rep.textContent = '🚩 Melden';
      rep.addEventListener('click', function () {
        reportForm.hidden = false;
        reportForm.setAttribute('data-comment-id', c.id);
        reportForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      });
      actions.appendChild(rep);
    }
    div.appendChild(actions);
    return div;
  }
  function showEmptyComments() {
    commentsBox.innerHTML = '<p class="muted small" data-lb-comments-empty>Noch keine Kommentare. Schreib den ersten Kommentar zu diesem Foto.</p>';
  }
  function loadComments() {
    var seq = ++commentsSeq;
    var pid = current().getAttribute('data-photo-id');
    commentsBox.innerHTML = '<p class="muted small">Kommentare laden…</p>';
    fetch('galerie.php?ajax=comments&photo_id=' + pid, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (seq !== commentsSeq) return; // schon weitergeblättert
        commentsBox.innerHTML = '';
        if (!res.ok) { commentsBox.innerHTML = '<p class="muted small">Kommentare konnten nicht geladen werden.</p>'; return; }
        setCommentCount(res.count);
        if (!res.comments.length) { showEmptyComments(); return; }
        res.comments.forEach(function (c) { commentsBox.appendChild(commentNode(c)); });
      })
      .catch(function () {
        if (seq === commentsSeq) commentsBox.innerHTML = '<p class="muted small">Kommentare konnten nicht geladen werden.</p>';
      });
  }
  function preload(i) {
    var t = thumbs[(i + thumbs.length) % thumbs.length];
    if (t) { var im = new Image(); im.src = t.getAttribute('data-full'); }
  }
  function show(i) {
    idx = (i + thumbs.length) % thumbs.length;
    var t = current();
    img.src = t.getAttribute('data-full');
    img.alt = t.getAttribute('data-caption') || 'Foto';
    caption.textContent = t.getAttribute('data-caption') || '';
    caption.hidden = !caption.textContent;
    counter.textContent = (idx + 1) + ' / ' + thumbs.length;
    titleEl.textContent = t.getAttribute('data-caption') || '';
    likeCount.textContent = t.getAttribute('data-likes');
    likeBtn.classList.toggle('btn-ghost', t.getAttribute('data-liked') !== '1');
    setCommentCount(parseInt(t.getAttribute('data-comments') || '0', 10));
    prevBtn.hidden = nextBtn.hidden = thumbs.length < 2;
    stripBtns.forEach(function (b, bi) {
      b.classList.toggle('is-active', bi === idx);
      if (bi === idx) b.scrollIntoView({ block: 'nearest', inline: 'center' });
    });
    reportForm.hidden = true;
    reportForm.removeAttribute('data-comment-id');
    if (commentMsg) commentMsg.textContent = '';
    // Deep-Link aktualisieren, ohne neu zu laden
    try {
      var url = new URL(location.href);
      url.searchParams.set('foto', t.getAttribute('data-photo-id'));
      history.replaceState(null, '', url);
    } catch (e) {}
    preload(idx + 1); preload(idx - 1);
    loadComments();
  }
  function open(i) {
    lb.hidden = false;
    document.body.classList.add('gallery-lb-open');
    document.body.style.overflow = 'hidden';
    show(i);
  }
  function close() {
    lb.hidden = true;
    document.body.classList.remove('gallery-lb-open');
    document.body.style.overflow = '';
    try {
      var url = new URL(location.href);
      url.searchParams.delete('foto');
      history.replaceState(null, '', url);
    } catch (e) {}
  }
  document.querySelectorAll('[data-gallery-open]').forEach(function (t) {
    t.addEventListener('click', function () { open(parseInt(t.getAttribute('data-gallery-open'), 10) || 0); });
  });
  lb.querySelector('[data-lb-close]').addEventListener('click', close);
  prevBtn.addEventListener('click', function () { show(idx - 1); });
  nextBtn.addEventListener('click', function () { show(idx + 1); });
  lb.querySelector('[data-lb-comments-jump]').addEventListener('click', function () {
    side.scrollIntoView({ behavior: 'smooth', block: 'start' });
    var ta = commentForm.querySelector('[name=body]');
    if (ta) ta.focus({ preventScroll: true });
  });
  document.addEventListener('keydown', function (e) {
    if (lb.hidden) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowLeft') show(idx - 1);
    if (e.key === 'ArrowRight') show(idx + 1);
  });
  // Swipe nur auf der Bild-Bühne, nicht im Kommentar-Bereich
  stage.addEventListener('touchstart', function (e) {
    touchX = e.changedTouches[0].clientX; touchY = e.changedTouches[0].clientY;
  }, { passive: true });
  stage.addEventListener('touchend', function (e) {
    if (touchX === null) return;
    var dx = e.changedTouches[0].clientX - touchX;
    var dy = e.changedTouches[0].clientY - touchY;
    if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.4) show(idx + (dx < 0 ? 1 : -1));
    touchX = null; touchY = null;
  }, { passive: true });
  likeBtn.addEventListener('click', function () {
    post('galerie.php?ajax=like_photo', { photo_id: current().getAttribute('data-photo-id') })
      .then(function (res) {
        if (!res.ok) return;
        current().setAttribute('data-likes', res.count);
        current().setAttribute('data-liked', res.liked ? '1' : '0');
        likeCount.textContent = res.count;
        likeBtn.classList.toggle('btn-ghost', !res.liked);
        setCommentCount(parseInt(current().getAttribute('data-comments') || '0', 10));
      });
  });
  commentForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var ta = commentForm.querySelector('[name=body]');
    var body = ta.value.trim();
    if (!body) return;
    var btn = commentForm.querySelector('[type=submit]');
    btn.disabled = true;
    post('galerie.php?ajax=comment_add', { photo_id: current().getAttribute('data-photo-id'), body: body })
      .then(function (res) {
        btn.disabled = false;
        if (!res.ok) { if (commentMsg) commentMsg.textContent = res.error || 'Kommentar konnte nicht gesendet werden.'; return; }
        commentForm.reset();
        var empty = commentsBox.querySelector('[data-lb-comments-empty]');
        if (empty) empty.remove();
        if (res.comment) commentsBox.appendChild(commentNode(res.comment));
        setCommentCount(res.count);
        commentsBox.scrollTop = commentsBox.scrollHeight;
        if (commentMsg) commentMsg.textContent = 'Kommentar gesendet.';
      })
      .catch(function () { btn.disabled = false; if (commentMsg) commentMsg.textContent = 'Kommentar konnte nicht gesendet werden.'; });
  });
  lb.querySelector('[data-lb-report-toggle]').addEventListener('click', function () {
    reportForm.hidden = !reportForm.hidden;
    reportForm.removeAttribute('data-comment-id');
  });
  reportForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var cid = reportForm.getAttribute('data-comment-id');
    var data = {
      photo_id: current().getAttribute('data-photo-id'),
      category: reportForm.querySelector('[name=category]').value,
      details: reportForm.querySelector('[name=details]').value
    };
    if (cid) data.comment_id = cid;
    post('galerie.php?ajax=' + (cid ? 'report_comment' : 'report_photo'), data)
      .then(function (res) {
        var msg = reportForm.querySelector('[data-lb-report-msg]');
        msg.textContent = res.ok ? (res.message || 'Meldung gesendet.') : (res.error || 'Fehler.');
        if (res.ok) reportForm.reset();
      });
  });
  // Deep-Link ?foto=ID öffnet direkt
  var foto = new URLSearchParams(location.search).get('foto');
  if (foto) {
    var pos = thumbs.findIndex(function (t) { return t.getAttribute('data-photo-id') === foto; });
    if (pos >= 0) open(pos);
  }
})();
