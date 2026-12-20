/* v8.0 Punkt 5: Chat-App (chat.php) — WhatsApp-Stil.
   Liste + Unterhaltung, Polling alle 4 s (neue Nachrichten, Tipp-Status,
   Lesebestätigung, Liste), Senden per fetch an chat-api.php (Text, Bild,
   Sprachnachricht per MediaRecorder mit Datei-Fallback), Emoji-Picker,
   Reaktionen (6, privat), Antworten, Melden, Löschen nach den Regeln
   (privat nur ausblenden, Gruppe nur Mod/Admin — serverseitig erzwungen).
   Alle Nutzer-Texte werden per textContent gesetzt (kein innerHTML-XSS). */
(function () {
  'use strict';
  var app = document.getElementById('chatApp');
  if (!app) return;
  var csrf = app.dataset.csrf || '';
  var meId = parseInt(app.dataset.me || '0', 10);
  var REACTIONS = [
    ['like', '👍'], ['liebe', '❤️'], ['haha', '😂'],
    ['wow', '😮'], ['traurig', '😢'], ['wuetend', '😡']
  ];
  var EMOJIS = ['😀','😂','🤣','😊','😍','😘','😎','🤔','😴','😢','😭','😡','🥳','😱','🙄','😏','👍','👎','👏','🙏','💪','🔥','❤️','💯','🎉','🎮','🏆','⚽','🍕','🍔','☕','🍺','🚀','⭐','✅','❌','❓','💬','👀','🤝','🎧','📷','🐶','🐱','🌞','🌙','💤','🤖'];

  var els = {};
  ['chatList','chatListStatus','chatSearch','chatPlaceholder','chatConv','chatConvAvatar',
   'chatConvTitle','chatConvSubtitle','chatMessages','chatTyping','chatError','chatComposer',
   'chatInput','chatSendBtn','chatEmojiBtn','chatEmojiPicker','chatImageBtn','chatImageInput',
   'chatMicBtn','chatAudioInput','chatReplyBar','chatReplyTitle','chatReplyText','chatReplyCancel',
   'chatAttachBar','chatAttachName','chatAttachCancel','chatRecordBar','chatRecordDot',
   'chatRecordLabel','chatRecordPreview','chatRecordSend','chatRecordDiscard','chatBackBtn',
   'chatMembersBtn','chatMembersPanel','chatMembersList','chatMuteBtn','chatHideBtn',
   'chatNewBtn','chatNewGroupBtn','chatNewModal','chatNewSearch','chatNewResults',
   'chatGroupModal','chatGroupName','chatGroupSearch','chatGroupResults','chatGroupSelected',
   'chatGroupCreate','chatReportModal','chatReportReason','chatReportSend'
  ].forEach(function (id) { els[id] = document.getElementById(id); });

  var state = {
    chats: [], openTarget: '', openKind: '', openId: 0, meta: null,
    lastId: 0, readUpTo: 0, replyTo: null, imageFile: null,
    voiceBlob: null, voiceName: '', reportTarget: null,
    groupSelected: {}, sending: false, lastTypingSent: 0, pollTimer: null
  };

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function initials(name) {
    var parts = String(name || '?').trim().split(/[\s\-_]+/).filter(Boolean);
    var out = '';
    for (var i = 0; i < parts.length && out.length < 2; i++) out += parts[i].charAt(0).toUpperCase();
    return out || '?';
  }
  function avatarEl(url, name, group) {
    if (url) {
      var img = document.createElement('img');
      img.className = 'chat-avatar'; img.src = url; img.alt = '';
      img.loading = 'lazy';
      img.onerror = function () { img.replaceWith(avatarEl('', name, group)); };
      return img;
    }
    var span = document.createElement('span');
    span.className = 'chat-avatar'; span.setAttribute('aria-hidden', 'true');
    span.textContent = group ? '👥' : initials(name);
    return span;
  }
  function showError(msg) {
    if (!msg) { els.chatError.hidden = true; els.chatError.textContent = ''; return; }
    els.chatError.textContent = msg;
    els.chatError.hidden = false;
  }

  function apiGet(action, params) {
    var qs = new URLSearchParams(Object.assign({ action: action }, params || {}));
    return fetch('chat-api.php?' + qs.toString(), { credentials: 'same-origin' })
      .then(parseResponse);
  }
  function apiPost(action, fields, files) {
    var fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('action', action);
    Object.keys(fields || {}).forEach(function (k) {
      var v = fields[k];
      if (Array.isArray(v)) v.forEach(function (item) { fd.append(k + '[]', item); });
      else if (v != null) fd.append(k, v);
    });
    Object.keys(files || {}).forEach(function (k) {
      if (files[k]) fd.append(k, files[k].blob || files[k], files[k].name || undefined);
    });
    return fetch('chat-api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(parseResponse);
  }
  function parseResponse(res) {
    return res.text().then(function (text) {
      var data = null;
      try { data = JSON.parse(text); } catch (e) { /* z. B. CSRF-Text */ }
      if (!res.ok || !data || data.ok === false) {
        throw new Error((data && data.error) || text.trim() || ('Fehler ' + res.status));
      }
      return data;
    });
  }

  /* ---------- Chat-Liste ---------- */
  function renderList() {
    var q = (els.chatSearch.value || '').trim().toLowerCase();
    els.chatList.innerHTML = '';
    var visible = state.chats.filter(function (c) {
      return !q || c.title.toLowerCase().indexOf(q) !== -1 ||
        (c.preview || '').toLowerCase().indexOf(q) !== -1;
    });
    els.chatListStatus.textContent = state.chats.length === 0
      ? 'Noch keine Chats — starte oben rechts einen neuen Chat oder eine Gruppe. 👋'
      : (visible.length === 0 ? 'Kein Chat passt zur Suche.' : '');
    els.chatListStatus.hidden = els.chatListStatus.textContent === '';
    visible.forEach(function (c) {
      var li = document.createElement('li');
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'chat-list-item' + (c.target === state.openTarget ? ' active' : '');
      btn.appendChild(avatarEl(c.avatar, c.title, c.kind === 'group'));
      var main = document.createElement('span'); main.className = 'chat-list-main';
      var top = document.createElement('span'); top.className = 'chat-list-top';
      var title = document.createElement('span'); title.className = 'chat-list-title';
      title.textContent = (c.kind === 'group' ? '👥 ' : '') + c.title + (c.muted ? ' 🔕' : '');
      var time = document.createElement('span');
      time.className = 'chat-list-time' + (c.unread > 0 ? ' unread' : '');
      time.textContent = c.time || '';
      top.appendChild(title); top.appendChild(time);
      var bottom = document.createElement('span'); bottom.className = 'chat-list-bottom';
      var preview = document.createElement('span'); preview.className = 'chat-list-preview';
      preview.textContent = c.preview || '';
      bottom.appendChild(preview);
      if (c.unread > 0) {
        var badge = document.createElement('span');
        badge.className = 'chat-unread-badge' + (c.muted ? ' muted' : '');
        badge.textContent = c.unread > 99 ? '99+' : String(c.unread);
        bottom.appendChild(badge);
      }
      main.appendChild(top); main.appendChild(bottom);
      btn.appendChild(main);
      btn.addEventListener('click', function () { openChat(c.target, c); });
      li.appendChild(btn);
      els.chatList.appendChild(li);
    });
  }
  function refreshList() {
    return apiGet('list').then(function (data) {
      state.chats = data.chats || [];
      renderList();
    }).catch(function () { /* Polling versucht es erneut */ });
  }
  els.chatSearch.addEventListener('input', renderList);

  /* ---------- Unterhaltung öffnen ---------- */
  function setUrl(target) {
    try {
      var url = target ? 'chat.php?chat=' + encodeURIComponent(target) : 'chat.php';
      history.replaceState(null, '', url);
    } catch (e) { /* egal */ }
  }
  function openChat(target, hint) {
    var m = /^(user|group):(\d+)$/.exec(target || '');
    if (!m) return;
    state.openTarget = target;
    state.openKind = m[1];
    state.openId = parseInt(m[2], 10);
    state.lastId = 0; state.readUpTo = 0; state.meta = null;
    clearReply(); clearImage(); discardVoice();
    app.classList.add('has-open');
    els.chatPlaceholder.hidden = true;
    els.chatConv.hidden = false;
    els.chatMessages.innerHTML = '';
    els.chatTyping.hidden = true;
    showError('');
    els.chatConvTitle.textContent = hint ? hint.title : 'Chat wird geladen …';
    els.chatConvSubtitle.textContent = '';
    els.chatConvAvatar.replaceWith(avatarEl(hint ? hint.avatar : '', hint ? hint.title : '?', state.openKind === 'group'));
    els.chatConvAvatar = els.chatConv.querySelector('.chat-avatar');
    els.chatMembersBtn.hidden = state.openKind !== 'group';
    els.chatHideBtn.hidden = state.openKind !== 'user';
    els.chatMembersPanel.hidden = true;
    setUrl(target);
    renderList();
    loadMessages(true);
    els.chatInput.focus();
  }
  function closeChat() {
    state.openTarget = ''; state.openKind = ''; state.openId = 0; state.meta = null;
    app.classList.remove('has-open');
    els.chatConv.hidden = true;
    els.chatPlaceholder.hidden = false;
    setUrl('');
    renderList();
    refreshList();
  }
  els.chatBackBtn.addEventListener('click', closeChat);

  function applyMeta(meta) {
    if (!meta) return;
    state.meta = meta;
    els.chatConvTitle.textContent = meta.title;
    if (!els.chatTyping.hidden && els.chatTyping.textContent) {
      els.chatConvSubtitle.textContent = els.chatTyping.textContent;
    } else {
      els.chatConvSubtitle.textContent = meta.subtitle || '';
    }
    var av = avatarEl(meta.avatar, meta.title, meta.kind === 'group');
    av.id = 'chatConvAvatar';
    els.chatConvAvatar.replaceWith(av);
    els.chatConvAvatar = av;
    els.chatMuteBtn.textContent = meta.muted ? '🔔' : '🔕';
    els.chatMuteBtn.title = meta.muted ? 'Stummschalten aufheben' : 'Stummschalten (keine Glocke)';
    if (meta.kind === 'group' && meta.members) renderMembers(meta.members);
  }
  function renderMembers(members) {
    els.chatMembersList.innerHTML = '';
    members.forEach(function (m) {
      var li = document.createElement('li');
      li.appendChild(avatarEl(m.avatar, m.display_name, false));
      var name = document.createElement('span');
      name.textContent = m.display_name + (m.id === meId ? ' (du)' : '');
      li.appendChild(name);
      if (m.online) {
        var dot = document.createElement('span');
        dot.className = 'chat-online-dot'; dot.title = 'Online';
        li.appendChild(dot);
      }
      var role = document.createElement('span');
      role.className = 'chat-member-role';
      role.textContent = '@' + m.username + (m.role === 'admin' ? ' · Gruppen-Admin' : '');
      li.appendChild(role);
      els.chatMembersList.appendChild(li);
    });
  }
  els.chatMembersBtn.addEventListener('click', function () {
    els.chatMembersPanel.hidden = !els.chatMembersPanel.hidden;
  });
  els.chatMuteBtn.addEventListener('click', function () {
    if (!state.openTarget) return;
    var fields = state.openKind === 'user' ? { partner_id: state.openId } : { group_id: state.openId };
    apiPost('mute', fields).then(function (data) {
      if (state.meta) { state.meta.muted = !!data.on; applyMeta(state.meta); }
      refreshList();
    }).catch(function (e) { showError(e.message); });
  });
  els.chatHideBtn.addEventListener('click', function () {
    if (state.openKind !== 'user') return;
    if (!confirm('Chat für dich ausblenden? Die Nachrichten bleiben für dein Gegenüber sichtbar.')) return;
    apiPost('delete', { target: state.openTarget }).then(function () {
      closeChat();
    }).catch(function (e) { showError(e.message); });
  });

  /* ---------- Nachrichten rendern ---------- */
  var lastDateLabel = '';
  function dateLabel(ts) {
    var d = new Date(ts * 1000);
    var today = new Date(); var yest = new Date(Date.now() - 86400000);
    var same = function (a, b) { return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate(); };
    if (same(d, today)) return 'Heute';
    if (same(d, yest)) return 'Gestern';
    return d.toLocaleDateString('de-DE');
  }
  function reactionChips(msg, container) {
    container.innerHTML = '';
    var reactions = msg.reactions || {};
    REACTIONS.forEach(function (r) {
      var count = reactions[r[0]] || 0;
      if (!count) return;
      var chip = document.createElement('button');
      chip.type = 'button';
      chip.className = 'chat-reaction-chip' + (msg.my_reaction === r[0] ? ' mine' : '');
      chip.textContent = r[1] + ' ' + count;
      chip.title = 'Reaktion ' + r[1] + (msg.my_reaction === r[0] ? ' (deine — antippen zum Zurücknehmen)' : '');
      chip.addEventListener('click', function () { react(msg, r[0], container); });
      container.appendChild(chip);
    });
    container.hidden = container.children.length === 0;
  }
  function react(msg, reaction, container) {
    apiPost('react', { kind: 'private', id: msg.id, reaktion: reaction }).then(function (data) {
      msg.my_reaction = msg.my_reaction === reaction ? '' : reaction;
      msg.reactions = data.reactions || {};
      reactionChips(msg, container);
    }).catch(function (e) { showError(e.message); });
  }
  function appendMessage(msg) {
    if (document.getElementById('chat-msg-' + msg.id + '-' + state.openKind)) return;
    var label = dateLabel(msg.ts || Math.floor(Date.now() / 1000));
    if (label !== lastDateLabel) {
      lastDateLabel = label;
      var sep = document.createElement('div');
      sep.className = 'chat-date-sep'; sep.textContent = label;
      els.chatMessages.appendChild(sep);
    }
    var row = document.createElement('div');
    row.className = 'chat-msg-row' + (msg.mine ? ' mine' : '');
    row.id = 'chat-msg-' + msg.id + '-' + state.openKind;
    if (!msg.mine && state.openKind === 'group') row.appendChild(avatarEl(msg.avatar, msg.sender, false));

    var bubble = document.createElement('div'); bubble.className = 'chat-bubble';
    if (msg.chat_color) bubble.style.borderColor = msg.chat_color;
    if (!msg.mine && state.openKind === 'group') {
      var sender = document.createElement('span');
      sender.className = 'chat-bubble-sender'; sender.textContent = msg.sender;
      bubble.appendChild(sender);
    }
    if (msg.quote) {
      var quote = document.createElement('div'); quote.className = 'chat-bubble-quote';
      var qName = document.createElement('strong'); qName.textContent = msg.quote.sender;
      var qText = document.createElement('span'); qText.textContent = msg.quote.text;
      quote.appendChild(qName); quote.appendChild(qText);
      bubble.appendChild(quote);
    }
    if (msg.image) {
      var link = document.createElement('a');
      link.href = msg.image; link.target = '_blank'; link.rel = 'noopener';
      var img = document.createElement('img');
      img.className = 'chat-bubble-img'; img.src = msg.image;
      img.alt = 'Bild von ' + msg.sender; img.loading = 'lazy';
      link.appendChild(img); bubble.appendChild(link);
    }
    if (msg.voice) {
      var audio = document.createElement('audio');
      audio.controls = true; audio.preload = 'metadata'; audio.src = msg.voice;
      bubble.appendChild(audio);
    }
    if (msg.text) {
      var text = document.createElement('div');
      text.className = 'chat-bubble-text'; text.textContent = msg.text;
      bubble.appendChild(text);
    }
    var chips = document.createElement('div'); chips.className = 'chat-reactions';
    if (state.openKind === 'user') { reactionChips(msg, chips); bubble.appendChild(chips); }

    var meta = document.createElement('div'); meta.className = 'chat-bubble-meta';
    if (msg.edited) {
      var ed = document.createElement('span'); ed.textContent = 'bearbeitet';
      meta.appendChild(ed);
    }
    var time = document.createElement('span'); time.textContent = msg.time || '';
    time.title = msg.at || '';
    meta.appendChild(time);
    if (msg.mine && state.openKind === 'user') {
      var ticks = document.createElement('span');
      ticks.className = 'chat-ticks';
      ticks.dataset.msgId = msg.id;
      var read = msg.read || msg.id <= state.readUpTo;
      ticks.textContent = read ? '✓✓' : '✓';
      if (read) ticks.classList.add('read');
      ticks.title = read ? ('Gelesen' + (msg.read_at ? ' um ' + msg.read_at : '')) : 'Gesendet';
      meta.appendChild(ticks);
    }
    bubble.appendChild(meta);

    var actions = document.createElement('div'); actions.className = 'chat-msg-actions';
    var replyBtn = document.createElement('button');
    replyBtn.type = 'button'; replyBtn.textContent = '↩ Antworten';
    replyBtn.addEventListener('click', function () { setReply(msg); });
    actions.appendChild(replyBtn);
    if (state.openKind === 'user') {
      var reactBtn = document.createElement('button');
      reactBtn.type = 'button'; reactBtn.textContent = '😊';
      reactBtn.title = 'Reagieren';
      reactBtn.addEventListener('click', function () {
        var old = bubble.querySelector('.chat-reaction-picker');
        if (old) { old.remove(); return; }
        var picker = document.createElement('div'); picker.className = 'chat-reaction-picker';
        REACTIONS.forEach(function (r) {
          var b = document.createElement('button');
          b.type = 'button'; b.textContent = r[1]; b.title = r[0];
          b.addEventListener('click', function () { picker.remove(); react(msg, r[0], chips); });
          picker.appendChild(b);
        });
        bubble.appendChild(picker);
      });
      actions.appendChild(reactBtn);
    }
    if (!msg.mine) {
      var reportBtn = document.createElement('button');
      reportBtn.type = 'button'; reportBtn.textContent = '⚑ Melden';
      reportBtn.addEventListener('click', function () {
        state.reportTarget = { kind: state.openKind === 'user' ? 'private' : 'group', id: msg.id };
        els.chatReportReason.value = '';
        openModal(els.chatReportModal);
        els.chatReportReason.focus();
      });
      actions.appendChild(reportBtn);
    }
    if (state.openKind === 'group' && state.meta && state.meta.can_delete_messages) {
      var delBtn = document.createElement('button');
      delBtn.type = 'button'; delBtn.textContent = '🗑️ Löschen';
      delBtn.title = 'Nur Moderation: Gruppen-Nachricht löschen';
      delBtn.addEventListener('click', function () {
        if (!confirm('Diese Gruppen-Nachricht als Moderation löschen?')) return;
        apiPost('delete', { kind: 'group', id: msg.id }).then(function () {
          row.remove(); refreshList();
        }).catch(function (e) { showError(e.message); });
      });
      actions.appendChild(delBtn);
    }
    bubble.appendChild(actions);
    row.appendChild(bubble);
    els.chatMessages.appendChild(row);
    if (msg.id > state.lastId) state.lastId = msg.id;
  }
  function scrollToBottom() { els.chatMessages.scrollTop = els.chatMessages.scrollHeight; }
  function nearBottom() {
    return els.chatMessages.scrollHeight - els.chatMessages.scrollTop - els.chatMessages.clientHeight < 160;
  }
  function updateTicks() {
    els.chatMessages.querySelectorAll('.chat-ticks').forEach(function (t) {
      if (parseInt(t.dataset.msgId, 10) <= state.readUpTo) {
        t.textContent = '✓✓'; t.classList.add('read'); t.title = 'Gelesen';
      }
    });
  }
  function loadMessages(initial) {
    if (!state.openTarget) return Promise.resolve();
    var target = state.openTarget;
    return apiGet('messages', { target: target, after_id: initial ? 0 : state.lastId })
      .then(function (data) {
        if (state.openTarget !== target) return;
        if (initial) { els.chatMessages.innerHTML = ''; lastDateLabel = ''; state.lastId = 0; }
        if (typeof data.read_up_to === 'number') state.readUpTo = data.read_up_to;
        var stick = initial || nearBottom();
        (data.messages || []).forEach(appendMessage);
        if ((data.messages || []).length === 0 && initial) {
          var empty = document.createElement('p');
          empty.className = 'chat-date-sep';
          empty.textContent = 'Noch keine Nachrichten — schreib die erste! 👋';
          empty.id = 'chatEmptyHint';
          els.chatMessages.appendChild(empty);
        } else {
          var hint = document.getElementById('chatEmptyHint');
          if (hint) hint.remove();
        }
        updateTicks();
        els.chatTyping.textContent = data.typing || '';
        els.chatTyping.hidden = !data.typing;
        applyMeta(data.meta);
        if (stick) scrollToBottom();
        showError('');
      })
      .catch(function (e) { if (initial) showError(e.message); });
  }

  /* ---------- Senden ---------- */
  function setReply(msg) {
    state.replyTo = msg.id;
    els.chatReplyTitle.textContent = 'Antwort an ' + msg.sender;
    els.chatReplyText.textContent = msg.text || (msg.voice ? '🎤 Sprachnachricht' : '📷 Bild');
    els.chatReplyBar.hidden = false;
    els.chatInput.focus();
  }
  function clearReply() { state.replyTo = null; els.chatReplyBar.hidden = true; }
  els.chatReplyCancel.addEventListener('click', clearReply);
  function clearImage() {
    state.imageFile = null;
    els.chatImageInput.value = '';
    els.chatAttachBar.hidden = true;
  }
  els.chatAttachCancel.addEventListener('click', clearImage);
  els.chatImageBtn.addEventListener('click', function () { els.chatImageInput.click(); });
  els.chatImageInput.addEventListener('change', function () {
    var file = els.chatImageInput.files && els.chatImageInput.files[0];
    if (!file) return;
    if (file.size > 8 * 1024 * 1024) { showError('Das Bild darf höchstens 8 MB groß sein.'); clearImage(); return; }
    state.imageFile = file;
    els.chatAttachName.textContent = '📷 ' + file.name;
    els.chatAttachBar.hidden = false;
    els.chatInput.focus();
  });

  function sendMessage(extraFiles) {
    if (!state.openTarget || state.sending) return Promise.resolve();
    var text = els.chatInput.value.trim();
    var files = extraFiles || {};
    if (!text && !state.imageFile && !files.voice) return Promise.resolve();
    state.sending = true;
    els.chatSendBtn.disabled = true;
    showError('');
    var fields = { target: state.openTarget, text: text };
    if (state.replyTo) fields.reply_to = state.replyTo;
    if (state.imageFile) files.bild = state.imageFile;
    return apiPost('send', fields, files).then(function (data) {
      els.chatInput.value = '';
      autoGrow();
      clearReply(); clearImage();
      if (data.message) {
        var hint = document.getElementById('chatEmptyHint');
        if (hint) hint.remove();
        appendMessage(data.message);
        scrollToBottom();
      } else {
        loadMessages(false);
      }
      refreshList();
    }).catch(function (e) {
      showError(e.message);
    }).then(function () {
      state.sending = false;
      els.chatSendBtn.disabled = false;
      els.chatInput.focus();
    });
  }
  els.chatComposer.addEventListener('submit', function (ev) {
    ev.preventDefault();
    sendMessage();
  });
  function autoGrow() {
    els.chatInput.style.height = 'auto';
    els.chatInput.style.height = Math.min(els.chatInput.scrollHeight, 130) + 'px';
  }
  els.chatInput.addEventListener('input', function () {
    autoGrow();
    var now = Date.now();
    if (state.openTarget && now - state.lastTypingSent > 2500) {
      state.lastTypingSent = now;
      apiPost('typing', { target: state.openTarget }).catch(function () {});
    }
  });
  els.chatInput.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && !ev.shiftKey) {
      ev.preventDefault();
      sendMessage();
    }
  });

  /* ---------- Emoji-Picker ---------- */
  EMOJIS.forEach(function (emoji) {
    var b = document.createElement('button');
    b.type = 'button'; b.textContent = emoji;
    b.addEventListener('click', function () {
      var input = els.chatInput;
      var start = input.selectionStart || input.value.length;
      input.value = input.value.slice(0, start) + emoji + input.value.slice(input.selectionEnd || start);
      input.focus();
      input.selectionStart = input.selectionEnd = start + emoji.length;
      autoGrow();
    });
    els.chatEmojiPicker.appendChild(b);
  });
  els.chatEmojiBtn.addEventListener('click', function () {
    els.chatEmojiPicker.hidden = !els.chatEmojiPicker.hidden;
  });

  /* ---------- Sprachnachrichten ---------- */
  var recorder = null, recordChunks = [], recordStream = null, recordTimer = null, recordStarted = 0;
  function recordSupported() {
    return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
  }
  function pickMime() {
    var candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4', 'audio/mpeg'];
    for (var i = 0; i < candidates.length; i++) {
      if (window.MediaRecorder && MediaRecorder.isTypeSupported(candidates[i])) return candidates[i];
    }
    return '';
  }
  function extForMime(mime) {
    if (mime.indexOf('ogg') !== -1) return 'ogg';
    if (mime.indexOf('mp4') !== -1) return 'm4a';
    if (mime.indexOf('mpeg') !== -1) return 'mp3';
    return 'webm';
  }
  function fmtSecs(s) { return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }
  function stopStream() {
    if (recordStream) { recordStream.getTracks().forEach(function (t) { t.stop(); }); recordStream = null; }
    if (recordTimer) { clearInterval(recordTimer); recordTimer = null; }
    els.chatMicBtn.classList.remove('chat-mic-recording');
    els.chatMicBtn.textContent = '🎤';
  }
  function showVoicePreview(blob, name) {
    state.voiceBlob = blob; state.voiceName = name;
    els.chatRecordBar.hidden = false;
    els.chatRecordDot.hidden = true;
    els.chatRecordLabel.textContent = '🎤 Sprachnachricht bereit (' + Math.max(1, Math.round(blob.size / 1024)) + ' KB)';
    els.chatRecordPreview.src = URL.createObjectURL(blob);
    els.chatRecordPreview.hidden = false;
    els.chatRecordSend.hidden = false;
  }
  function discardVoice() {
    state.voiceBlob = null; state.voiceName = '';
    els.chatRecordBar.hidden = true;
    els.chatRecordPreview.hidden = true;
    els.chatRecordPreview.removeAttribute('src');
    els.chatRecordSend.hidden = true;
    els.chatAudioInput.value = '';
  }
  els.chatRecordDiscard.addEventListener('click', function () {
    if (recorder && recorder.state === 'recording') { recorder.onstop = null; recorder.stop(); }
    stopStream();
    discardVoice();
  });
  els.chatRecordSend.addEventListener('click', function () {
    if (!state.voiceBlob) return;
    var voice = { blob: state.voiceBlob, name: state.voiceName || 'sprachnachricht.webm' };
    discardVoice();
    sendMessage({ voice: voice });
  });
  els.chatMicBtn.addEventListener('click', function () {
    if (recorder && recorder.state === 'recording') { recorder.stop(); return; }
    if (!recordSupported()) {
      showError('Aufnehmen geht in diesem Browser nicht — bitte eine Audio-Datei wählen (WebM, Ogg, MP3, M4A, MP4, max. 10 MB).');
      els.chatAudioInput.click();
      return;
    }
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
      recordStream = stream;
      recordChunks = [];
      var mime = pickMime();
      recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
      recorder.ondataavailable = function (ev) { if (ev.data && ev.data.size) recordChunks.push(ev.data); };
      recorder.onstop = function () {
        stopStream();
        var type = recorder.mimeType || mime || 'audio/webm';
        var blob = new Blob(recordChunks, { type: type });
        if (blob.size === 0) { showError('Die Aufnahme war leer — bitte erneut versuchen.'); discardVoice(); return; }
        if (blob.size > 10 * 1024 * 1024) { showError('Die Sprachnachricht darf höchstens 10 MB groß sein.'); discardVoice(); return; }
        showVoicePreview(blob, 'sprachnachricht.' + extForMime(type));
      };
      recorder.start();
      recordStarted = Date.now();
      els.chatRecordBar.hidden = false;
      els.chatRecordDot.hidden = false;
      els.chatRecordPreview.hidden = true;
      els.chatRecordSend.hidden = true;
      els.chatRecordLabel.textContent = 'Aufnahme läuft … 0:00 (🎤 antippen zum Stoppen, max. 2:00)';
      els.chatMicBtn.classList.add('chat-mic-recording');
      els.chatMicBtn.textContent = '⏹️';
      recordTimer = setInterval(function () {
        var secs = Math.floor((Date.now() - recordStarted) / 1000);
        els.chatRecordLabel.textContent = 'Aufnahme läuft … ' + fmtSecs(secs) + ' (🎤 antippen zum Stoppen, max. 2:00)';
        if (secs >= 120 && recorder && recorder.state === 'recording') recorder.stop();
      }, 500);
    }).catch(function () {
      showError('Mikrofon-Zugriff nicht erlaubt — bitte im Browser erlauben oder eine Audio-Datei wählen.');
      els.chatAudioInput.click();
    });
  });
  els.chatAudioInput.addEventListener('change', function () {
    var file = els.chatAudioInput.files && els.chatAudioInput.files[0];
    if (!file) return;
    if (file.size > 10 * 1024 * 1024) { showError('Die Sprachnachricht darf höchstens 10 MB groß sein.'); discardVoice(); return; }
    if (!/\.(webm|ogg|mp3|m4a|mp4)$/i.test(file.name)) {
      showError('Nur Audio als WebM, Ogg, MP3, M4A oder MP4 ist erlaubt.');
      discardVoice(); return;
    }
    showVoicePreview(file, file.name);
  });

  /* ---------- Modals: neuer Chat / Gruppe / Melden ---------- */
  function openModal(modal) { if (modal) modal.hidden = false; }
  function closeModal(modal) { if (modal) modal.hidden = true; }
  app.querySelectorAll('[data-close-modal]').forEach(function (btn) {
    btn.addEventListener('click', function () { closeModal(btn.closest('.chat-modal')); });
  });
  app.querySelectorAll('.chat-modal').forEach(function (modal) {
    modal.addEventListener('click', function (ev) { if (ev.target === modal) closeModal(modal); });
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      app.querySelectorAll('.chat-modal').forEach(closeModal);
      els.chatEmojiPicker.hidden = true;
    }
  });
  function memberSearch(input, resultsEl, onPick) {
    var timer = null;
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { resultsEl.innerHTML = ''; return; }
      timer = setTimeout(function () {
        apiGet('search_members', { q: q }).then(function (data) {
          resultsEl.innerHTML = '';
          (data.members || []).forEach(function (m) {
            var li = document.createElement('li');
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.appendChild(avatarEl(m.avatar, m.display_name, false));
            var label = document.createElement('span');
            label.textContent = m.display_name + (m.online ? ' 🟢' : '');
            var small = document.createElement('small');
            small.textContent = '@' + m.username;
            label.appendChild(small);
            btn.appendChild(label);
            btn.addEventListener('click', function () { onPick(m); });
            li.appendChild(btn);
            resultsEl.appendChild(li);
          });
          if (!data.members || data.members.length === 0) {
            var li = document.createElement('li');
            li.textContent = 'Kein Mitglied gefunden.';
            resultsEl.appendChild(li);
          }
        }).catch(function (e) { showError(e.message); });
      }, 300);
    });
  }
  els.chatNewBtn.addEventListener('click', function () {
    openModal(els.chatNewModal);
    els.chatNewSearch.value = ''; els.chatNewResults.innerHTML = '';
    els.chatNewSearch.focus();
  });
  memberSearch(els.chatNewSearch, els.chatNewResults, function (m) {
    closeModal(els.chatNewModal);
    openChat('user:' + m.id, { title: m.display_name, avatar: m.avatar });
  });

  function renderGroupSelected() {
    els.chatGroupSelected.innerHTML = '';
    Object.keys(state.groupSelected).forEach(function (id) {
      var chip = document.createElement('span');
      chip.className = 'chat-selected-chip';
      chip.textContent = state.groupSelected[id];
      var x = document.createElement('button');
      x.type = 'button'; x.textContent = '✕'; x.setAttribute('aria-label', 'Entfernen');
      x.addEventListener('click', function () {
        delete state.groupSelected[id];
        renderGroupSelected();
      });
      chip.appendChild(x);
      els.chatGroupSelected.appendChild(chip);
    });
  }
  if (els.chatNewGroupBtn) {
    els.chatNewGroupBtn.addEventListener('click', function () {
      state.groupSelected = {};
      renderGroupSelected();
      els.chatGroupName.value = '';
      els.chatGroupSearch.value = '';
      els.chatGroupResults.innerHTML = '';
      openModal(els.chatGroupModal);
      els.chatGroupName.focus();
    });
    memberSearch(els.chatGroupSearch, els.chatGroupResults, function (m) {
      state.groupSelected[m.id] = m.display_name;
      renderGroupSelected();
      els.chatGroupSearch.value = '';
      els.chatGroupResults.innerHTML = '';
      els.chatGroupSearch.focus();
    });
    els.chatGroupCreate.addEventListener('click', function () {
      var name = els.chatGroupName.value.trim();
      var ids = Object.keys(state.groupSelected);
      if (!name) { alert('Bitte einen Gruppennamen angeben.'); return; }
      if (ids.length === 0) { alert('Bitte mindestens ein weiteres Mitglied wählen.'); return; }
      els.chatGroupCreate.disabled = true;
      apiPost('create_group', { name: name, member_ids: ids }).then(function (data) {
        closeModal(els.chatGroupModal);
        refreshList().then(function () { openChat(data.target, { title: name, avatar: '' }); });
      }).catch(function (e) {
        alert(e.message);
      }).then(function () { els.chatGroupCreate.disabled = false; });
    });
  }
  els.chatReportSend.addEventListener('click', function () {
    if (!state.reportTarget) return;
    var reason = els.chatReportReason.value.trim();
    if (reason.length < 5) { alert('Bitte einen Grund angeben (mind. 5 Zeichen).'); return; }
    apiPost('report', { kind: state.reportTarget.kind, id: state.reportTarget.id, grund: reason })
      .then(function (data) {
        closeModal(els.chatReportModal);
        alert(data.msg || 'Meldung gesendet.');
      })
      .catch(function (e) { alert(e.message); });
  });

  /* ---------- Polling + Start ---------- */
  function poll() {
    refreshList();
    if (state.openTarget) loadMessages(false);
  }
  state.pollTimer = setInterval(poll, 4000);
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) poll();
  });
  refreshList().then(function () {
    var initial = app.dataset.initial || '';
    if (initial) {
      var hint = state.chats.filter(function (c) { return c.target === initial; })[0];
      openChat(initial, hint);
    }
  });
})();
