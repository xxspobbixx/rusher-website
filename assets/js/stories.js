// v8.3.2: Stories-Viewer (Bild + Video) — Fortschritts-Segmente,
// Tippen weiter/zurück, Halten = Pause, Ton, Reaktionen, Antwort.
(function () {
  'use strict';
  var dataEl = document.getElementById('storyData');
  var viewer = document.getElementById('storyViewer');
  if (!dataEl || !viewer) return;
  var groups = [];
  try { groups = JSON.parse(dataEl.textContent || '[]'); } catch (e) { groups = []; }
  var csrf = viewer.dataset.csrf || '';
  var meId = parseInt(viewer.dataset.me || '0', 10);
  var gi = 0;
  var si = 0;
  var timer = null;
  var startedAt = 0;
  var remaining = 0;
  var paused = false;
  var soundOn = false;
  var IMAGE_MS = 5000;

  var mediaBox = viewer.querySelector('.story-media');
  var progressBox = viewer.querySelector('.story-progress');
  var headName = viewer.querySelector('.story-head-name');
  var headMeta = viewer.querySelector('.story-head-meta');
  var headAvatar = viewer.querySelector('.story-head-avatar');
  var caption = viewer.querySelector('.story-caption');
  var replyForm = viewer.querySelector('.story-reply');
  var ownBar = viewer.querySelector('.story-own-bar');
  var bgImg = viewer.querySelector('.story-bg');
  var reactions = viewer.querySelector('.story-reactions');

  function post(data) {
    var body = new FormData();
    body.append('csrf_token', csrf);
    Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
    return fetch('wall.php?ajax=1', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
  }

  function relTime(ts) {
    if (!ts) return '';
    var t = new Date(String(ts).replace(' ', 'T')).getTime();
    if (!t) return '';
    var m = Math.max(0, Math.round((Date.now() - t) / 60000));
    if (m < 1) return ' · gerade eben';
    if (m < 60) return ' · vor ' + m + ' Min.';
    var h = Math.round(m / 60);
    return ' · vor ' + h + (h === 1 ? ' Stunde' : ' Stunden');
  }

  function current() {
    var g = groups[gi];
    return g ? g.stories[si] : null;
  }

  function buildProgress() {
    var g = groups[gi];
    progressBox.innerHTML = '';
    if (!g) return;
    g.stories.forEach(function (_, i) {
      var seg = document.createElement('span');
      seg.className = 'story-seg' + (i < si ? ' done' : '');
      seg.innerHTML = '<i style="width:' + (i < si ? '100%' : '0%') + '"></i>';
      progressBox.appendChild(seg);
    });
  }

  function setProgress(pct) {
    var seg = progressBox.children[si];
    if (seg) seg.firstChild.style.width = Math.max(0, Math.min(100, pct)) + '%';
  }

  function stopTimer() {
    if (timer) { cancelAnimationFrame(timer); timer = null; }
  }

  function runTimer(durationMs) {
    stopTimer();
    remaining = durationMs;
    startedAt = performance.now();
    var tick = function (now) {
      if (paused) { startedAt = now; timer = requestAnimationFrame(tick); return; }
      var elapsed = now - startedAt;
      var left = remaining - elapsed;
      setProgress(100 - (left / durationMs) * 100);
      if (left <= 0) { next(); return; }
      timer = requestAnimationFrame(tick);
    };
    timer = requestAnimationFrame(tick);
  }

  function show() {
    var g = groups[gi];
    var story = current();
    if (!g || !story) { close(); return; }
    buildProgress();
    headName.textContent = g.display_name;
    headMeta.textContent = '@' + g.username + relTime(story.created_at);
    headAvatar.innerHTML = g.avatar_url
      ? '<img src="' + g.avatar_url.replace(/"/g, '&quot;') + '" alt="">'
      : (g.display_name || '?').slice(0, 1).toUpperCase();
    caption.textContent = story.text || '';
    caption.hidden = !story.text;
    mediaBox.innerHTML = '';
    if (bgImg) {
      if (story.media_type !== 'video' && story.media_path) { bgImg.src = story.media_path; bgImg.hidden = false; }
      else { bgImg.removeAttribute('src'); bgImg.hidden = true; }
    }
    paused = false;
    viewer.classList.remove('paused');
    var durationMs = IMAGE_MS;
    if (story.media_type === 'video' && story.media_path) {
      var video = document.createElement('video');
      video.src = story.media_path;
      video.playsInline = true;
      video.muted = !soundOn;
      video.autoplay = true;
      mediaBox.appendChild(video);
      video.addEventListener('loadedmetadata', function () {
        durationMs = Math.max(2000, Math.round((video.duration || 10) * 1000));
        runTimer(durationMs);
      });
      video.addEventListener('ended', next);
      video.play().catch(function () { video.muted = true; video.play().catch(function () {}); });
      runTimer(Math.max(2000, (story.duration || 10) * 1000));
    } else if (story.media_path) {
      var img = document.createElement('img');
      img.src = story.media_path;
      img.alt = 'Story von ' + g.display_name;
      mediaBox.appendChild(img);
      runTimer(durationMs);
    } else {
      var card = document.createElement('div');
      card.className = 'story-text-card';
      card.textContent = story.text || '';
      mediaBox.appendChild(card);
      caption.hidden = true;
      runTimer(durationMs);
    }
    var isOwn = g.member_id === meId;
    if (replyForm) replyForm.hidden = isOwn;
    if (reactions) reactions.hidden = isOwn;
    if (ownBar) {
      ownBar.hidden = !isOwn;
      var viewsEl = ownBar.querySelector('.story-own-views');
      if (viewsEl) viewsEl.textContent = '👁 ' + story.views + ' Aufrufe';
    }
    post({ action: 'story_view', id: story.id }).then(function (res) {
      if (res && res.ok) {
        story.views = res.views;
        story.seen = true;
        headMeta.textContent = '@' + g.username + relTime(story.created_at);
        markRingSeen(g.member_id);
      }
    }).catch(function () {});
  }

  function markRingSeen(memberId) {
    var g = groups.find(function (x) { return x.member_id === memberId; });
    if (!g) return;
    g.all_seen = g.stories.every(function (s) { return s.seen; });
    if (!g.all_seen) return;
    document.querySelectorAll('[data-story-group="' + memberId + '"] .wall-story-ring').forEach(function (ring) {
      ring.classList.add('seen');
    });
  }

  function next() {
    stopTimer();
    var g = groups[gi];
    if (!g) { close(); return; }
    if (si < g.stories.length - 1) { si++; show(); }
    else if (gi < groups.length - 1) { gi++; si = 0; show(); }
    else close();
  }
  function prev() {
    stopTimer();
    if (si > 0) { si--; show(); }
    else if (gi > 0) { gi--; si = groups[gi].stories.length - 1; show(); }
    else show();
  }

  function open(memberId) {
    var idx = groups.findIndex(function (g) { return g.member_id === memberId; });
    if (idx < 0) return;
    gi = idx;
    var firstUnseen = groups[gi].stories.findIndex(function (s) { return !s.seen; });
    si = firstUnseen >= 0 && groups[gi].member_id !== meId ? firstUnseen : 0;
    viewer.hidden = false;
    requestAnimationFrame(function () { viewer.classList.add('open'); });
    document.body.classList.add('story-open');
    show();
  }
  function close() {
    stopTimer();
    var video = mediaBox.querySelector('video');
    if (video) video.pause();
    viewer.classList.remove('open');
    viewer.hidden = true;
    document.body.classList.remove('story-open');
  }

  document.querySelectorAll('[data-story-group]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      ev.preventDefault();
      open(parseInt(el.dataset.storyGroup, 10));
    });
  });

  viewer.querySelector('.story-close').addEventListener('click', close);
  viewer.querySelector('.story-nav-prev').addEventListener('click', prev);
  viewer.querySelector('.story-nav-next').addEventListener('click', next);
  var muteBtn = viewer.querySelector('.story-mute');
  if (muteBtn) {
    muteBtn.addEventListener('click', function () {
      soundOn = !soundOn;
      muteBtn.textContent = soundOn ? '🔊' : '🔇';
      var video = mediaBox.querySelector('video');
      if (video) video.muted = !soundOn;
    });
  }
  // Halten = Pause.
  ['pointerdown'].forEach(function (evt) {
    viewer.addEventListener(evt, function (ev) {
      if (ev.target.closest('.story-foot, .story-head, .story-progress')) return;
      paused = true;
      viewer.classList.add('paused');
      var video = mediaBox.querySelector('video');
      if (video) video.pause();
    });
  });
  ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (evt) {
    viewer.addEventListener(evt, function (ev) {
      if (ev.target.closest('.story-foot, .story-head, .story-progress')) return;
      if (!paused) return;
      paused = false;
      viewer.classList.remove('paused');
      var video = mediaBox.querySelector('video');
      if (video) video.play().catch(function () {});
    });
  });
  document.addEventListener('keydown', function (ev) {
    if (viewer.hidden) return;
    if (ev.key === 'Escape') close();
    else if (ev.key === 'ArrowRight') next();
    else if (ev.key === 'ArrowLeft') prev();
  });

  viewer.querySelectorAll('[data-story-emoji]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var story = current();
      if (!story) return;
      btn.classList.add('active');
      var fly = document.createElement('span');
      fly.className = 'story-reaction-fly';
      fly.textContent = btn.dataset.storyEmoji;
      viewer.appendChild(fly);
      setTimeout(function () { fly.remove(); }, 1600);
      post({ action: 'story_reaction', id: story.id, emoji: btn.dataset.storyEmoji }).catch(function () {});
    });
  });

  if (replyForm) {
    replyForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var input = replyForm.querySelector('input');
      var text = input.value.trim();
      var g = groups[gi];
      if (!text || !g) return;
      // Antwort als private Nachricht über den Chat (falls verfügbar), sonst Hinweis.
      post({ action: 'story_reply', member_id: g.member_id, text: text }).then(function (res) {
        input.value = '';
        var toast = viewer.querySelector('.story-toast');
        if (toast) {
          toast.textContent = res && res.ok ? 'Antwort gesendet ✓' : ((res && res.error) || 'Antwort fehlgeschlagen.');
          toast.hidden = false;
          requestAnimationFrame(function () { toast.classList.add('show'); });
          setTimeout(function () { toast.classList.remove('show'); toast.hidden = true; }, 2600);
        }
      });
    });
  }

  var deleteBtn = viewer.querySelector('.story-delete');
  if (deleteBtn) {
    deleteBtn.addEventListener('click', function () {
      var story = current();
      if (!story || !confirm('Diese Story löschen?')) return;
      post({ action: 'story_delete', id: story.id }).then(function (res) {
        if (res && res.ok) window.location.reload();
      });
    });
  }
})();
