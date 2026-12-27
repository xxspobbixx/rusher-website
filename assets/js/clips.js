// v8.3.0: Clips-Feed (TikTok-Style) — Autoplay, Tap/Doppel-Tap,
// Fortschritt, Aktionen, Kommentare-Sheet, Upload mit Cover + Fortschritt.
(function () {
  'use strict';
  var app = document.getElementById('clipsApp');
  var feed = document.getElementById('clipsFeed');
  if (!app || !feed) return;
  var csrf = app.dataset.csrf || '';
  var page = parseInt(app.dataset.page || '1', 10);
  var hasMore = app.dataset.hasMore === '1';
  var loading = false;
  // v8.3.3: Ton-Einstellung merken (Browser erlauben Autoplay nur stumm,
  // erster Tap schaltet den Ton ein, ohne zu pausieren).
  var SOUND_KEY = 'rusher-clips-sound';
  var VOLUME_KEY = 'rusher-clips-volume';
  var soundOn = false;
  var volume = 1;
  try {
    soundOn = window.localStorage.getItem(SOUND_KEY) === 'on';
    var savedVolume = parseFloat(window.localStorage.getItem(VOLUME_KEY) || '1');
    if (!isNaN(savedVolume)) volume = Math.min(1, Math.max(0, savedVolume));
    if (volume === 0) volume = 1;
  } catch (e) {}
  var soundGestureDone = false;
  var currentCard = null;
  var viewed = {};
  var toastTimer = null;

  function toast(text) {
    var el = document.getElementById('clipsToast');
    if (!el) return;
    el.textContent = text;
    el.hidden = false;
    el.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      el.classList.remove('show');
      el.hidden = true;
    }, 3200);
  }

  function post(data) {
    var body = new FormData();
    body.append('csrf_token', csrf);
    Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
    return fetch('clips.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Serverfehler.' }; }); });
  }

  function setCount(card, name, value) {
    var el = card.querySelector('[data-count="' + name + '"]');
    if (el && value !== undefined && value !== null) el.textContent = value;
  }

  /* ---------- Ton (v8.3.3) ---------- */
  function persistSound() {
    try {
      window.localStorage.setItem(SOUND_KEY, soundOn ? 'on' : 'off');
      window.localStorage.setItem(VOLUME_KEY, String(volume));
    } catch (e) {}
  }
  function syncSoundUi() {
    document.querySelectorAll('.clip-sound-btn').forEach(function (b) {
      b.classList.toggle('sound-on', soundOn);
      b.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
      b.setAttribute('aria-label', soundOn ? 'Ton ausschalten' : 'Ton einschalten');
      var label = b.querySelector('.clip-sound-label');
      if (label) label.textContent = soundOn ? '' : 'Ton an';
    });
    var moreLabel = document.querySelector('[data-more-sound-label]');
    if (moreLabel) moreLabel.textContent = soundOn ? 'Ton ausschalten' : 'Ton einschalten';
  }
  function applySound() {
    document.querySelectorAll('.clip-video').forEach(function (v) {
      v.volume = volume;
      v.muted = !soundOn;
    });
    syncSoundUi();
  }
  function setSound(on, card) {
    soundOn = !!on;
    soundGestureDone = true;
    persistSound();
    applySound();
    var target = (card && card.querySelector('.clip-video'))
      || (currentCard && currentCard.querySelector('.clip-video'));
    if (target && target.paused) target.play().catch(function () {});
    if (soundOn) toast('Ton an 🔊');
  }

  /* ---------- Wiedergabe ---------- */
  function playCard(card, userGesture) {
    if (!card) return;
    if (!userGesture && document.body.dataset.autoplayClips !== '1') { currentCard=card; card.classList.add('paused'); return; }
    if (currentCard && currentCard !== card) {
      var prev = currentCard.querySelector('.clip-video');
      if (prev) prev.pause();
      currentCard.classList.add('paused');
    }
    currentCard = card;
    card.classList.remove('paused');
    var video = card.querySelector('.clip-video');
    if (video) {
      video.volume = volume;
      video.muted = !soundOn;
      var p = video.play();
      if (p && p.catch) p.catch(function () {
        // Autoplay mit Ton blockiert: stumm starten, „Ton an“-Pille zeigen.
        // Die gespeicherte Einstellung bleibt, erster Tap entstummt.
        video.muted = true;
        video.play().catch(function () {});
        syncSoundUi();
      });
    }
    syncSoundUi();
    var id = card.dataset.clipId;
    if (id && !viewed[id]) {
      viewed[id] = true;
      post({ action: 'view', id: id }).then(function (res) {
        if (res && res.ok) setCount(card, 'views', res.views);
      }).catch(function () {});
    }
    // Nächsten Clip vorladen.
    var next = card.nextElementSibling;
    if (next && next.classList.contains('clip-card')) {
      var nv = next.querySelector('.clip-video');
      if (nv && nv.preload !== 'auto') { nv.preload = 'auto'; nv.load(); }
    }
  }

  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.intersectionRatio >= 0.65) playCard(entry.target);
      else {
        var v = entry.target.querySelector('.clip-video');
        if (v && !v.paused) v.pause();
      }
    });
  }, { root: feed, threshold: [0, 0.65, 1] });

  function observeCards(scope) {
    (scope || feed).querySelectorAll('.clip-card[data-clip-id]').forEach(function (card) {
      if (!card.dataset.observed) {
        card.dataset.observed = '1';
        observer.observe(card);
        wireProgress(card);
      }
    });
  }

  function wireProgress(card) {
    var video = card.querySelector('.clip-video');
    var bar = card.querySelector('.clip-progress');
    if (!video || !bar) return;
    video.addEventListener('timeupdate', function () {
      if (!video.duration || bar.dataset.seeking) return;
      var pct = (video.currentTime / video.duration) * 100;
      bar.value = String(Math.round(pct * 10));
      bar.style.setProperty('--clip-progress', pct + '%');
    });
    video.addEventListener('volumechange', function () {
      if (!video.muted && video.volume > 0) {
        volume = video.volume;
        persistSound();
      }
    });
    bar.addEventListener('input', function () {
      bar.dataset.seeking = '1';
      bar.style.setProperty('--clip-progress', (bar.value / 10) + '%');
    });
    bar.addEventListener('change', function () {
      if (video.duration) video.currentTime = (bar.value / 1000) * video.duration;
      delete bar.dataset.seeking;
    });
  }

  /* ---------- Nachladen ---------- */
  var sentinel = document.getElementById('clipsSentinel');
  function loadMore() {
    if (loading || !hasMore) return;
    loading = true;
    var nextPage = page + 1;
    var params = new URLSearchParams({
      ajax: 'feed', seite: String(nextPage), tab: app.dataset.tab || 'fuer-dich',
      q: app.dataset.q || '', tag: app.dataset.tag || '', clip: app.dataset.clip || '0'
    });
    fetch('clips.php?' + params.toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        loading = false;
        page = nextPage;
        hasMore = !!res.has_more;
        if (res.html) {
          var tmp = document.createElement('div');
          tmp.innerHTML = res.html;
          var seen = {};
          feed.querySelectorAll('.clip-card[data-clip-id]').forEach(function (c) { seen[c.dataset.clipId] = true; });
          Array.prototype.slice.call(tmp.children).forEach(function (node) {
            if (node.dataset && node.dataset.clipId && seen[node.dataset.clipId]) return;
            feed.insertBefore(node, sentinel);
          });
          observeCards(feed);
        }
      })
      .catch(function () { loading = false; });
  }
  if (sentinel) {
    new IntersectionObserver(function (entries) {
      if (entries.some(function (e) { return e.isIntersecting; })) loadMore();
    }, { root: feed, rootMargin: '120% 0px' }).observe(sentinel);
  }

  /* ---------- Sheets ---------- */
  var backdrop = document.getElementById('clipSheetBackdrop');
  function openSheet(id) {
    closeSheets();
    var sheet = document.getElementById(id);
    if (!sheet) return;
    sheet.hidden = false;
    document.body.classList.add('clips-sheet-open');
    requestAnimationFrame(function () { sheet.classList.add('open'); });
    if (backdrop) { backdrop.hidden = false; backdrop.classList.add('open'); }
  }
  function closeSheets() {
    document.querySelectorAll('.clip-sheet').forEach(function (s) {
      s.classList.remove('open');
      s.hidden = true;
    });
    document.body.classList.remove('clips-sheet-open');
    if (backdrop) { backdrop.hidden = true; backdrop.classList.remove('open'); }
  }
  if (backdrop) backdrop.addEventListener('click', closeSheets);
  document.querySelectorAll('[data-close-sheet]').forEach(function (b) {
    b.addEventListener('click', closeSheets);
  });

  /* ---------- Melden (v8.3.1: Gründe wie Facebook/Reels) ---------- */
  var reportClipId = null;
  function openReportSheet(clipId) {
    reportClipId = clipId;
    var form = document.getElementById('clipReportForm');
    if (form) form.reset();
    var err = document.getElementById('clipReportError');
    if (err) err.hidden = true;
    openSheet('clipReportSheet');
  }
  var reportForm = document.getElementById('clipReportForm');
  if (reportForm) {
    reportForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var checked = reportForm.querySelector('input[name="category"]:checked');
      var details = (document.getElementById('clipReportDetails') || {}).value || '';
      var err = document.getElementById('clipReportError');
      function fail(text) { if (err) { err.textContent = text; err.hidden = false; } }
      if (!checked) { fail('Bitte einen Melde-Grund auswählen.'); return; }
      if (checked.value === 'sonstiges' && details.trim().length < 5) {
        fail('Bitte bei „Sonstiges“ kurz beschreiben, was los ist.');
        return;
      }
      post({ action: 'report', id: reportClipId, category: checked.value, reason: details.trim() })
        .then(function (res) {
          if (res && res.ok) { closeSheets(); toast(res.msg || 'Danke, der Clip wurde gemeldet.'); }
          else fail((res && res.error) || 'Melden fehlgeschlagen.');
        })
        .catch(function () { fail('Melden fehlgeschlagen.'); });
    });
  }

  /* ---------- Kommentare ---------- */
  var commentsClipId = null;
  function esc(text) {
    var d = document.createElement('div');
    d.textContent = text || '';
    return d.innerHTML;
  }
  function loadComments(clipId) {
    commentsClipId = clipId;
    var list = document.getElementById('clipCommentsList');
    list.innerHTML = '<p class="clip-comments-loading">Lade Kommentare …</p>';
    fetch('clips.php?ajax=comments&id=' + encodeURIComponent(clipId), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var comments = (res && res.comments) || [];
        document.getElementById('clipCommentsCount').textContent = comments.length ? '(' + comments.length + ')' : '';
        if (!comments.length) {
          list.innerHTML = '<p class="clip-comments-empty">Noch keine Kommentare — schreib den ersten! 💬</p>';
          return;
        }
        list.innerHTML = comments.map(function (c) {
          var avatar = c.avatar_url
            ? '<img src="' + esc(c.avatar_url) + '" alt="">'
            : esc((c.display_name || '?').slice(0, 1).toUpperCase());
          return '<div class="clip-comment" data-comment-id="' + c.id + '">'
            + '<a class="clip-comment-avatar" href="profil.php?user=' + encodeURIComponent(c.username) + '">' + avatar + '</a>'
            + '<div class="clip-comment-body"><a href="profil.php?user=' + encodeURIComponent(c.username) + '"><strong>' + esc(c.display_name) + '</strong></a>'
            + ' <span class="clip-comment-time">' + esc(c.created_at) + '</span>'
            + '<p>' + esc(c.content) + '</p>'
            + '<p class="clip-comment-actions">'
            + '<button type="button" data-comment-like class="' + (c.liked_by_me ? 'active' : '') + '">♥ <span>' + c.like_count + '</span></button>'
            + (c.can_delete ? '<button type="button" data-comment-delete>Löschen</button>' : '')
            + '</p></div></div>';
        }).join('');
        list.scrollTop = list.scrollHeight;
      })
      .catch(function () { list.innerHTML = '<p class="clip-comments-empty">Kommentare konnten nicht geladen werden.</p>'; });
  }

  var commentForm = document.getElementById('clipCommentForm');
  if (commentForm) {
    commentForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var input = document.getElementById('clipCommentInput');
      var text = input.value.trim();
      if (!text || !commentsClipId) return;
      post({ action: 'comment', id: commentsClipId, kommentar: text }).then(function (res) {
        if (res && res.ok) {
          input.value = '';
          loadComments(commentsClipId);
          var card = feed.querySelector('.clip-card[data-clip-id="' + commentsClipId + '"]');
          if (card) setCount(card, 'comments', res.comments);
        } else {
          toast((res && res.error) || 'Kommentar fehlgeschlagen.');
        }
      });
    });
  }
  document.querySelectorAll('[data-emoji]').forEach(function (b) {
    b.addEventListener('click', function () {
      var input = document.getElementById('clipCommentInput');
      input.value += b.dataset.emoji;
      input.focus();
    });
  });
  var commentsList = document.getElementById('clipCommentsList');
  if (commentsList) {
    commentsList.addEventListener('click', function (ev) {
      var row = ev.target.closest('.clip-comment');
      if (!row) return;
      var commentId = row.dataset.commentId;
      if (ev.target.closest('[data-comment-like]')) {
        post({ action: 'comment_like', comment_id: commentId }).then(function (res) {
          if (res && res.ok) {
            var btn = row.querySelector('[data-comment-like]');
            btn.classList.toggle('active', !!res.liked);
            btn.querySelector('span').textContent = res.likes;
          }
        });
      } else if (ev.target.closest('[data-comment-delete]')) {
        if (!confirm('Kommentar wirklich löschen?')) return;
        post({ action: 'comment_delete', comment_id: commentId }).then(function (res) {
          if (res && res.ok) loadComments(commentsClipId);
        });
      }
    });
  }

  /* ---------- Teilen & mehr (v8.3.3: Repost/Melden/Löschen im Sheet) ---------- */
  var moreCard = null;
  function openMoreSheet(card) {
    moreCard = card;
    var del = document.getElementById('clipMoreDelete');
    if (del) del.hidden = card.dataset.canDelete !== '1';
    syncSoundUi();
    openSheet('clipMoreSheet');
  }
  function clipLink(card) {
    return window.location.origin + window.location.pathname + '?clip=' + card.dataset.clipId;
  }
  document.querySelectorAll('[data-more-action]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!moreCard) return;
      var card = moreCard;
      var id = card.dataset.clipId;
      var act = btn.dataset.moreAction;
      if (act === 'repost') {
        closeSheets();
        post({ action: 'repost', id: id }).then(function (res) {
          toast(res && res.ok ? (res.msg || 'Auf die Wall repostet!') : ((res && res.error) || 'Repost fehlgeschlagen.'));
        });
      } else if (act === 'share-native') {
        closeSheets();
        if (navigator.share) {
          navigator.share({ title: 'Clip auf rusher2510', url: clipLink(card) }).catch(function () {});
        } else if (navigator.clipboard) {
          navigator.clipboard.writeText(clipLink(card)).then(function () { toast('Link kopiert ✓'); });
        }
      } else if (act === 'copy') {
        closeSheets();
        if (navigator.clipboard) {
          navigator.clipboard.writeText(clipLink(card)).then(function () { toast('Link kopiert ✓'); });
        } else {
          toast(clipLink(card));
        }
      } else if (act === 'sound') {
        setSound(!soundOn, card);
      } else if (act === 'report') {
        openReportSheet(id);
      } else if (act === 'delete') {
        if (!confirm('Clip wirklich löschen?')) return;
        closeSheets();
        post({ action: 'delete', id: id }).then(function (res) {
          if (res && res.ok) {
            var next = card.nextElementSibling;
            card.remove();
            toast('Clip gelöscht.');
            if (next && next.classList.contains('clip-card')) {
              next.scrollIntoView({ behavior: 'smooth' });
              playCard(next);
            }
          } else toast((res && res.error) || 'Löschen fehlgeschlagen.');
        });
      }
    });
  });

  /* ---------- Aktionen ---------- */
  function doLike(card, forceOn) {
    var btn = card.querySelector('[data-action="like"]');
    var isActive = btn && btn.classList.contains('active');
    if (forceOn && isActive) return;
    post({ action: 'like', id: card.dataset.clipId }).then(function (res) {
      if (res && res.ok) {
        if (btn) btn.classList.toggle('active', !!res.liked);
        setCount(card, 'likes', res.likes);
      } else {
        toast((res && res.error) || 'Like fehlgeschlagen.');
      }
    });
  }

  feed.addEventListener('click', function (ev) {
    var card = ev.target.closest('.clip-card[data-clip-id]');
    if (!card) return;
    var actionBtn = ev.target.closest('[data-action]');
    if (actionBtn) {
      var action = actionBtn.dataset.action;
      var id = card.dataset.clipId;
      if (action === 'like') doLike(card, false);
      else if (action === 'comments') { openSheet('clipCommentsSheet'); loadComments(id); }
      else if (action === 'save') {
        post({ action: 'save', id: id }).then(function (res) {
          if (res && res.ok) {
            actionBtn.classList.toggle('active', !!res.saved);
            toast(res.saved ? 'Clip gespeichert 🔖' : 'Aus Gespeichert entfernt.');
          } else toast((res && res.error) || 'Speichern fehlgeschlagen.');
        });
      } else if (action === 'follow') {
        post({ action: 'follow', author_id: card.dataset.authorId }).then(function (res) {
          if (res && res.ok) {
            document.querySelectorAll('.clip-card[data-author-id="' + card.dataset.authorId + '"] .clip-follow-btn').forEach(function (b) {
              b.classList.toggle('active', !!res.following);
              b.textContent = res.following ? '✓' : '+';
            });
            toast(res.following ? 'Du folgst jetzt 🎉' : 'Nicht mehr gefolgt.');
          } else toast((res && res.error) || 'Folgen fehlgeschlagen.');
        });
      } else if (action === 'share') {
        openMoreSheet(card);
      } else if (action === 'sound') {
        setSound(!soundOn, card);
      }
      return;
    }
    // Tap auf Video: ist es stumm, schaltet der erste Tap den Ton ein
    // (ohne zu pausieren); danach Tap = Pause/Play. Doppel-Tap = Like.
    if (ev.target.closest('.clip-media') && !ev.target.closest('a') && !ev.target.closest('.clip-progress')) {
      var video2 = card.querySelector('.clip-video');
      if (!video2) return;
      if (video2.muted) {
        setSound(true, card);
        card.classList.remove('paused');
        if (video2.paused) video2.play().catch(function () {});
        return;
      }
      var indicator = card.querySelector('.clip-play-indicator');
      if (video2.paused) {
        video2.play().catch(function () {});
        card.classList.remove('paused');
        if (indicator) { indicator.classList.remove('show-pause'); indicator.classList.add('show'); setTimeout(function () { indicator.classList.remove('show'); }, 500); }
      } else {
        video2.pause();
        card.classList.add('paused');
        if (indicator) { indicator.classList.add('show-pause'); setTimeout(function () { indicator.classList.remove('show-pause'); }, 650); }
      }
    }
  });

  feed.addEventListener('dblclick', function (ev) {
    var card = ev.target.closest('.clip-card[data-clip-id]');
    if (!card || !ev.target.closest('.clip-media')) return;
    var heart = card.querySelector('.clip-heart-pop');
    if (heart) {
      heart.classList.remove('pop');
      void heart.offsetWidth;
      heart.classList.add('pop');
    }
    var dv = card.querySelector('.clip-video');
    if (dv && dv.muted) setSound(true, card);
    doLike(card, true);
  });

  document.addEventListener('keydown', function (ev) {
    if (!currentCard) return;
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
      ev.preventDefault();
      var target = ev.key === 'ArrowDown' ? currentCard.nextElementSibling : currentCard.previousElementSibling;
      if (target && target.classList.contains('clip-card')) target.scrollIntoView({ behavior: 'smooth' });
    } else if (ev.key === ' ' && !/INPUT|TEXTAREA/.test(document.activeElement.tagName)) {
      ev.preventDefault();
      var v = currentCard.querySelector('.clip-video');
      if (v) {
        if (v.muted) { setSound(true, currentCard); if (v.paused) v.play().catch(function () {}); }
        else if (v.paused) v.play().catch(function () {});
        else v.pause();
      }
    } else if (ev.key === 'Escape') {
      closeSheets();
    }
  });

  /* ---------- Upload ---------- */
  var uploadForm = document.getElementById('clipUploadForm');
  var videoInput = document.getElementById('clipVideoInput');
  var preview = document.getElementById('clipUploadPreview');
  var drop = document.getElementById('clipUploadDrop');
  var coverBlob = null;
  var durationSec = 0;

  function openUpload() { openSheet('clipUploadSheet'); }
  var openBtn = document.getElementById('clipUploadOpen');
  if (openBtn) openBtn.addEventListener('click', openUpload);
  document.querySelectorAll('[data-open-upload]').forEach(function (b) { b.addEventListener('click', openUpload); });

  function handleFile(file) {
    if (!file) return;
    if (file.size > 100 * 1024 * 1024) {
      toast('Das Video darf höchstens 100 MB groß sein.');
      return;
    }
    var url = URL.createObjectURL(file);
    preview.src = url;
    var wrap = document.getElementById('clipUploadPreviewWrap');
    if (wrap) wrap.hidden = false;
    if (drop) drop.hidden = true;
    preview.onloadedmetadata = function () {
      durationSec = Math.round(preview.duration || 0);
      // Cover aus der ersten Sekunde greifen.
      preview.currentTime = Math.min(1, (preview.duration || 2) / 2);
    };
    preview.onseeked = function () {
      try {
        var canvas = document.createElement('canvas');
        var scale = Math.min(1, 540 / (preview.videoWidth || 540));
        canvas.width = Math.round((preview.videoWidth || 540) * scale);
        canvas.height = Math.round((preview.videoHeight || 960) * scale);
        canvas.getContext('2d').drawImage(preview, 0, 0, canvas.width, canvas.height);
        canvas.toBlob(function (blob) { coverBlob = blob; }, 'image/jpeg', 0.82);
      } catch (e) { coverBlob = null; }
    };
  }
  if (videoInput) {
    videoInput.addEventListener('change', function () { handleFile(videoInput.files[0]); });
  }
  var changeBtn = document.getElementById('clipUploadChange');
  if (changeBtn && videoInput) {
    changeBtn.addEventListener('click', function () { videoInput.click(); });
  }
  if (drop) {
    ['dragover', 'dragenter'].forEach(function (evt) {
      drop.addEventListener(evt, function (ev) { ev.preventDefault(); drop.classList.add('dragover'); });
    });
    ['dragleave', 'drop'].forEach(function (evt) {
      drop.addEventListener(evt, function (ev) { ev.preventDefault(); drop.classList.remove('dragover'); });
    });
    drop.addEventListener('drop', function (ev) {
      var file = ev.dataTransfer && ev.dataTransfer.files && ev.dataTransfer.files[0];
      if (file) {
        try {
          var dt = new DataTransfer();
          dt.items.add(file);
          videoInput.files = dt.files;
        } catch (e) {}
        handleFile(file);
      }
    });
  }

  if (uploadForm) {
    uploadForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var errorEl = document.getElementById('clipUploadError');
      var progress = document.getElementById('clipUploadProgress');
      var bar = progress.querySelector('i');
      var label = progress.querySelector('span');
      errorEl.hidden = true;
      var data = new FormData(uploadForm);
      data.append('csrf_token', csrf);
      data.append('action', 'upload');
      data.append('dauer', String(durationSec || 0));
      if (!data.get('wall_post')) data.set('wall_post', '0');
      if (coverBlob) data.append('cover', coverBlob, 'cover.jpg');
      progress.hidden = false;
      var xhr = new XMLHttpRequest();
      xhr.open('POST', 'clips.php');
      xhr.upload.onprogress = function (e) {
        if (e.lengthComputable) {
          var pct = Math.round((e.loaded / e.total) * 100);
          bar.style.width = pct + '%';
          label.textContent = pct + ' %';
        }
      };
      xhr.onload = function () {
        progress.hidden = true;
        var res = {};
        try { res = JSON.parse(xhr.responseText); } catch (e) {}
        if (res.ok) {
          toast(res.msg || 'Clip veröffentlicht!');
          window.location.href = 'clips.php?clip=' + res.id;
        } else {
          errorEl.textContent = res.error || 'Upload fehlgeschlagen.';
          errorEl.hidden = false;
        }
      };
      xhr.onerror = function () {
        progress.hidden = true;
        errorEl.textContent = 'Upload fehlgeschlagen (Netzwerk).';
        errorEl.hidden = false;
      };
      xhr.send(data);
    });
  }

  observeCards(feed);
  applySound();
  var first = feed.querySelector('.clip-card[data-clip-id]');
  if (first) playCard(first);
})();
