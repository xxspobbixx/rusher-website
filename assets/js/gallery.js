// v8.9.0 Galerie: Upload-Vorschau (Drag&Drop), Lightbox mit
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
  // Lightbox
  var lb = document.querySelector('[data-gallery-lightbox]');
  var thumbs = Array.prototype.slice.call(document.querySelectorAll('[data-gallery-open]'));
  if (!lb || !thumbs.length) return;
  var img = lb.querySelector('[data-lb-img]');
  var caption = lb.querySelector('[data-lb-caption]');
  var likeBtn = lb.querySelector('[data-lb-like]');
  var likeCount = lb.querySelector('[data-lb-like-count]');
  var commentsBox = lb.querySelector('[data-lb-comments]');
  var commentForm = lb.querySelector('[data-lb-comment-form]');
  var reportForm = lb.querySelector('[data-lb-report-form]');
  var idx = 0, touchX = null;
  function current() { return thumbs[idx]; }
  function loadComments() {
    commentsBox.innerHTML = '<p class="muted small">Lädt…</p>';
    fetch('galerie.php?ajax=comments&photo_id=' + current().getAttribute('data-photo-id'), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        commentsBox.innerHTML = '';
        if (!res.ok || !res.comments.length) {
          commentsBox.innerHTML = '<p class="muted small">Noch keine Kommentare.</p>';
          return;
        }
        res.comments.forEach(function (c) {
          var div = document.createElement('div');
          div.className = 'gallery-comment';
          var head = document.createElement('strong');
          head.textContent = c.name;
          var body = document.createElement('p');
          body.textContent = c.body;
          div.appendChild(head); div.appendChild(body);
          var actions = document.createElement('p');
          if (c.own) {
            var del = document.createElement('button');
            del.type = 'button'; del.className = 'btn btn-small btn-ghost'; del.textContent = '🗑️ Löschen';
            del.addEventListener('click', function () {
              post('galerie.php?ajax=comment_delete', { photo_id: current().getAttribute('data-photo-id'), comment_id: c.id })
                .then(loadComments);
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
          commentsBox.appendChild(div);
        });
      })
      .catch(function () { commentsBox.innerHTML = '<p class="muted small">Kommentare konnten nicht geladen werden.</p>'; });
  }
  function show(i) {
    idx = (i + thumbs.length) % thumbs.length;
    var t = current();
    img.src = t.getAttribute('data-full');
    img.alt = t.getAttribute('data-caption') || 'Foto';
    caption.textContent = t.getAttribute('data-caption') || '';
    likeCount.textContent = t.getAttribute('data-likes');
    likeBtn.classList.toggle('btn-ghost', t.getAttribute('data-liked') !== '1');
    reportForm.hidden = true;
    reportForm.removeAttribute('data-comment-id');
    loadComments();
  }
  function open(i) {
    lb.hidden = false;
    document.body.style.overflow = 'hidden';
    show(i);
  }
  function close() {
    lb.hidden = true;
    document.body.style.overflow = '';
  }
  thumbs.forEach(function (t, i) { t.addEventListener('click', function () { open(i); }); });
  lb.querySelector('[data-lb-close]').addEventListener('click', close);
  lb.querySelector('[data-lb-prev]').addEventListener('click', function () { show(idx - 1); });
  lb.querySelector('[data-lb-next]').addEventListener('click', function () { show(idx + 1); });
  document.addEventListener('keydown', function (e) {
    if (lb.hidden) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowLeft') show(idx - 1);
    if (e.key === 'ArrowRight') show(idx + 1);
  });
  lb.addEventListener('touchstart', function (e) { touchX = e.changedTouches[0].clientX; }, { passive: true });
  lb.addEventListener('touchend', function (e) {
    if (touchX === null) return;
    var dx = e.changedTouches[0].clientX - touchX;
    if (Math.abs(dx) > 50) show(idx + (dx < 0 ? 1 : -1));
    touchX = null;
  }, { passive: true });
  likeBtn.addEventListener('click', function () {
    post('galerie.php?ajax=like_photo', { photo_id: current().getAttribute('data-photo-id') })
      .then(function (res) {
        if (!res.ok) return;
        current().setAttribute('data-likes', res.count);
        current().setAttribute('data-liked', res.liked ? '1' : '0');
        likeCount.textContent = res.count;
        likeBtn.classList.toggle('btn-ghost', !res.liked);
      });
  });
  commentForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var body = commentForm.querySelector('[name=body]').value.trim();
    if (!body) return;
    post('galerie.php?ajax=comment_add', { photo_id: current().getAttribute('data-photo-id'), body: body })
      .then(function (res) {
        if (res.ok) { commentForm.reset(); loadComments(); }
      });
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
