// v8.0.1: Chat-Leiste synchron mit chat.php (gleiche API/Tabellen,
// Polling alle 4 s wie die Chat-Seite) — Voice, Bild, Zitat und
// Reaktionen (privat + Gruppe) werden wie dort gerendert. Shoutbox-
// Kanäle nur, wenn die Shoutbox aktiv ist (data-shoutbox="1").
// v7.0 Paket C: Chat-Leiste — schwebende Chat-Fenster,
// Tipp-Anzeige alle 3 s, Lesebestätigung, Emoji-Auswahl, Bild-Anhang,
// Online-Liste, Kanäle, Sound (WebAudio, kein externes File), Blinken bei
// neuer Nachricht, mobil als runder Chat-Button. Reines Vanilla-JS.
(function () {
  'use strict';
  var bar = document.getElementById('chatbar');
  if (!bar) { return; }
  var csrf = bar.getAttribute('data-csrf') || '';
  var meId = parseInt(bar.getAttribute('data-me') || '0', 10);
  var windowsBox = document.getElementById('chatbarWindows');
  var soundOn = localStorage.getItem('r2510_chat_sound') !== 'off';
  var openWins = {}; // key 'u:12' | 'g:3' -> {el, body, lastId, title, minimized}
  var lastTotal = parseInt(bar.getAttribute('data-unread') || '0', 10);
  var audioCtx = null;

  function $(sel, root) { return (root || document).querySelector(sel); }
  function el(tag, cls, html) {
    var d = document.createElement(tag);
    if (cls) { d.className = cls; }
    if (html !== undefined) { d.innerHTML = html; }
    return d;
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function beep() {
    if (!soundOn || document.hidden) { return; }
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      var o = audioCtx.createOscillator(), g = audioCtx.createGain();
      o.connect(g); g.connect(audioCtx.destination);
      o.frequency.value = 880; g.gain.value = 0.08;
      o.start(); o.stop(audioCtx.currentTime + 0.15);
    } catch (e) { /* kein Audio möglich */ }
  }
  function flashTab() {
    var btn = $('#chatbarChatsBtn');
    if (btn) { btn.classList.add('chatbar-blink'); setTimeout(function () { btn.classList.remove('chatbar-blink'); }, 4000); }
    if (document.hidden) {
      var orig = document.title;
      document.title = '(1) Neue Nachricht · ' + orig.replace(/^\(\d+\) /, '');
      setTimeout(function () { document.title = orig; }, 4000);
    }
  }
  function post(action, data, isForm) {
    var body;
    if (isForm) {
      body = data;
      body.append('csrf_token', csrf);
      body.append('action', action);
    } else {
      body = new URLSearchParams();
      body.append('csrf_token', csrf);
      body.append('action', action);
      Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
    }
    return fetch('chat-api.php', { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function get(action, params) {
    var q = new URLSearchParams(params || {});
    q.append('action', action);
    return fetch('chat-api.php?' + q.toString(), { credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }

  /* ---------- Chat-Fenster ---------- */
  function openWindow(kind, id, title) {
    var key = kind + ':' + id;
    if (openWins[key]) {
      openWins[key].el.classList.remove('chatwin-min');
      openWins[key].el.querySelector('.chatwin-body').scrollTop = openWins[key].el.querySelector('.chatwin-body').scrollHeight;
      return;
    }
    var keys = Object.keys(openWins);
    if (keys.length >= 3) { closeWindow(keys[0]); }
    var win = el('section', 'chatwin');
    win.innerHTML =
      '<div class="chatwin-head"><strong></strong>' +
      '<span class="chatwin-head-btns"><a class="chatwin-open-page" href="chat.php?chat=' + kind + '-' + id + '" title="Auf der Chat-Seite öffnen">↗</a><button type="button" class="chatwin-min-btn" title="Minimieren">–</button>' +
      '<button type="button" class="chatwin-close-btn" title="Schließen">✕</button></span></div>' +
      '<div class="chatwin-typing" hidden></div>' +
      '<div class="chatwin-body"></div>' +
      '<div class="chatwin-emoji" hidden>' +
      ['👍', '❤️', '😂', '😮', '😢', '😡', '🔥', '🎮', '👋', '😀', '😎', '🤔'].map(function (e2) { return '<button type="button" class="chatwin-emoji-btn">' + e2 + '</button>'; }).join('') +
      '</div>' +
      '<form class="chatwin-form"><button type="button" class="chatwin-emoji-toggle" title="Emoji">😀</button>' +
      '<input type="text" maxlength="2000" placeholder="Nachricht schreiben …" autocomplete="off">' +
      '<label class="chatwin-img" title="Bild anhängen">📷<input type="file" accept="image/jpeg,image/png,image/gif,image/webp" hidden></label>' +
      '<button class="btn btn-small" type="submit">Senden</button></form>';
    win.querySelector('.chatwin-head strong').textContent = title;
    var body = win.querySelector('.chatwin-body');
    var input = win.querySelector('input[type="text"]');
    var form = win.querySelector('.chatwin-form');
    win.querySelector('.chatwin-close-btn').addEventListener('click', function () { closeWindow(key); });
    win.querySelector('.chatwin-min-btn').addEventListener('click', function () { win.classList.toggle('chatwin-min'); });
    win.querySelector('.chatwin-emoji-toggle').addEventListener('click', function () {
      win.querySelector('.chatwin-emoji').hidden = !win.querySelector('.chatwin-emoji').hidden;
    });
    win.querySelectorAll('.chatwin-emoji-btn').forEach(function (b) {
      b.addEventListener('click', function () { input.value += b.textContent; input.focus(); });
    });
    var typingTimer = null;
    input.addEventListener('input', function () {
      if (typingTimer) { return; }
      post('typing', { target: key }).catch(function () {});
      typingTimer = setTimeout(function () { typingTimer = null; }, 3000);
    });
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var fd = new FormData();
      fd.append('target', key);
      fd.append('text', input.value);
      var file = win.querySelector('input[type="file"]').files[0];
      if (file) { fd.append('bild', file); }
      if (!input.value.trim() && !file) { return; }
      post('send', fd, true).then(function (d) {
        if (d.ok) {
          input.value = '';
          win.querySelector('input[type="file"]').value = '';
          poll(true);
        } else if (d.error) { alert(d.error); }
      }).catch(function () {});
    });
    windowsBox.appendChild(win);
    openWins[key] = { el: win, body: body, lastId: 0, title: title, kind: kind, id: id };
    poll(true);
  }
  function closeWindow(key) {
    if (openWins[key]) { openWins[key].el.remove(); delete openWins[key]; }
  }
  function renderMessage(m, kind) {
    var d = el('div', 'chatmsg' + (m.mine ? ' chatmsg-mine' : ''));
    // v7.1: Avatar/Initialen-Kreis neben jeder Nachricht (Messenger-Stil).
    var av = '';
    if (m.avatar) {
      av = '<img class="chatmsg-avatar" src="' + esc(m.avatar) + '" alt="">';
    } else {
      var ini = (m.sender || '?').trim().split(/[\s\-_]+/).map(function (w) { return w.charAt(0); }).join('').slice(0, 2).toUpperCase() || '?';
      av = '<span class="chatmsg-avatar" aria-hidden="true">' + esc(ini) + '</span>';
    }
    var html = '<div class="chatmsg-bubble"><div class="chatmsg-head"><strong' + (m.chat_color ? ' style="color:' + esc(m.chat_color) + '"' : '') + '>' + esc(m.sender) + '</strong> <span class="muted small">' + esc(m.at) + '</span></div>';
    if (m.quote) {
      html += '<div class="chatmsg-reply">↩ <strong>' + esc(m.quote.sender) + '</strong>: ' + esc(m.quote.text) + '</div>';
    } else if (m.reply_to) { html += '<div class="chatmsg-reply">↩ Antwort auf Nachricht #' + m.reply_to + '</div>'; }
    if (m.text) { html += '<p>' + esc(m.text) + (m.edited ? ' <span class="muted small">(bearbeitet)</span>' : '') + '</p>'; }
    if (m.image) { html += '<p><a href="' + esc(m.image) + '" target="_blank" rel="noopener"><img src="' + esc(m.image) + '" alt="Bild-Anhang" class="chatmsg-img"></a></p>'; }
    if (m.voice) { html += '<p class="chatmsg-voice"><audio controls preload="metadata" src="' + esc(m.voice) + '"></audio></p>'; }
    if (m.reactions) {
      var reacts = Object.keys(m.reactions).map(function (r) {
        var emoji = { like: '👍', liebe: '❤️', haha: '😂', wow: '😮', traurig: '😢', wuetend: '😡' }[r] || r;
        return '<button type="button" class="chatmsg-reaction-chip' + (m.my_reaction === r ? ' mine' : '') + '" data-react="' + esc(r) + '" data-msg-id="' + m.id + '" title="Reaktion ' + emoji + '">' + emoji + ' ' + m.reactions[r] + '</button>';
      }).join(' ');
      if (reacts) { html += '<p class="chatmsg-reactions">' + reacts + '</p>'; }
    }
    if (m.mine && kind === 'u') {
      html += '<p class="chatmsg-read">' + (m.read ? '✓✓ gelesen' + (m.read_at ? ' ' + esc(m.read_at) : '') : '✓ gesendet') + '</p>';
    }
    html += '</div>';
    d.innerHTML = av + html;
    return d;
  }

  /* ---------- Polling ---------- */
  var polling = false;
  function poll(force) {
    if (polling && !force) { return; }
    polling = true;
    var chats = Object.keys(openWins).join(',');
    var lastIds = Object.keys(openWins).map(function (k) { return k + ':' + openWins[k].lastId; }).join(',');
    var channel = bar.getAttribute('data-shoutbox') === '1' ? (bar.getAttribute('data-channel') || '') : '';
    get('poll', { chats: chats, last_ids: lastIds, channel: channel }).then(function (d) {
      if (!d || !d.ok) { polling = false; return; }
      var total = d.counts ? d.counts.total : 0;
      var badge = $('#chatbarTotalBadge');
      if (badge) { badge.textContent = total > 0 ? total : ''; badge.hidden = total === 0; }
      var chatsBadge = $('#chatbarChatsBadge');
      if (chatsBadge) { chatsBadge.textContent = d.counts.private > 0 ? d.counts.private : ''; chatsBadge.hidden = d.counts.private === 0; }
      if (total > lastTotal) { beep(); flashTab(); }
      lastTotal = total;
      Object.keys(d.messages || {}).forEach(function (key) {
        var w = openWins[key];
        if (!w) { return; }
        (d.messages[key] || []).forEach(function (m) {
          if (m.id > w.lastId) { w.lastId = m.id; }
          if (w.seen && w.seen[m.id]) { return; }
          (w.seen = w.seen || {})[m.id] = true;
          w.body.appendChild(renderMessage(m, w.kind));
        });
        if ((d.messages[key] || []).length) { w.body.scrollTop = w.body.scrollHeight; }
      });
      Object.keys(d.typing || {}).forEach(function (key) {
        var w = openWins[key];
        if (!w) { return; }
        var t = w.el.querySelector('.chatwin-typing');
        t.hidden = false; t.textContent = d.typing[key];
        clearTimeout(w._typingTimeout);
        w._typingTimeout = setTimeout(function () { t.hidden = true; }, 5000);
      });
      if (d.channel_messages) { renderChannel(d.channel_messages); }
      if (d.online) { renderOnline(d.online); }
      polling = false;
    }).catch(function () { polling = false; });
  }
  function renderChannel(msgs) {
    var list = $('#chatbarChannelList');
    if (!list) { return; }
    list.innerHTML = '';
    msgs.forEach(function (m) {
      var li = el('li', '', '<strong>' + esc(m.user) + '</strong> <span class="muted small">' + esc(m.at) + '</span><br>' + esc(m.text));
      list.appendChild(li);
    });
    list.scrollTop = list.scrollHeight;
  }
  function renderOnline(users) {
    var list = $('#chatbarOnlineList');
    if (!list) { return; }
    list.innerHTML = '';
    if (!users.length) { list.innerHTML = '<li class="muted small">Gerade niemand online.</li>'; return; }
    users.forEach(function (u) {
      var li = el('li', '');
      var av;
      if (u.avatar) {
        av = document.createElement('img');
        av.className = 'chatbar-avatar';
        av.src = u.avatar;
        av.alt = '';
      } else {
        av = document.createElement('span');
        av.className = 'chatbar-avatar';
        av.setAttribute('aria-hidden', 'true');
        av.textContent = (u.display_name || '?').trim().split(/[\s\-_]+/).map(function (w) { return w.charAt(0); }).join('').slice(0, 2).toUpperCase() || '?';
      }
      li.appendChild(av);
      var main = el('div', 'chatbar-chat-main');
      var a = el('a', '', '<span class="online-dot"></span> ' + esc(u.display_name));
      a.href = '#';
      a.addEventListener('click', function (ev) { ev.preventDefault(); openWindow('u', u.id, u.display_name); });
      main.appendChild(a);
      li.appendChild(main);
      list.appendChild(li);
    });
  }

  /* ---------- Leisten-Buttons ---------- */
  function togglePanel(id) {
    ['chatbarChatsPanel', 'chatbarChannelsPanel', 'chatbarOnlinePanel', 'chatbarNewPanel'].forEach(function (p) {
      var pEl = document.getElementById(p);
      if (pEl) { pEl.hidden = p !== id ? true : pEl.hidden; }
    });
    var pEl = document.getElementById(id);
    if (pEl) { pEl.hidden = !pEl.hidden; }
  }
  var chatsBtn = $('#chatbarChatsBtn');
  if (chatsBtn) { chatsBtn.addEventListener('click', function () { togglePanel('chatbarChatsPanel'); }); }
  var channelsBtn = $('#chatbarChannelsBtn');
  if (channelsBtn) { channelsBtn.addEventListener('click', function () { togglePanel('chatbarChannelsPanel'); }); }
  var onlineBtn = $('#chatbarOnlineBtn');
  if (onlineBtn) { onlineBtn.addEventListener('click', function () { togglePanel('chatbarOnlinePanel'); poll(true); }); }
  var newBtn = $('#chatbarNewBtn');
  if (newBtn) { newBtn.addEventListener('click', function () { togglePanel('chatbarNewPanel'); }); }
  var soundBtn = $('#chatbarSoundBtn');
  if (soundBtn) {
    soundBtn.textContent = soundOn ? '🔔 Sound an' : '🔕 Sound aus';
    soundBtn.addEventListener('click', function () {
      soundOn = !soundOn;
      localStorage.setItem('r2510_chat_sound', soundOn ? 'on' : 'off');
      soundBtn.textContent = soundOn ? '🔔 Sound an' : '🔕 Sound aus';
    });
  }
  var readAllBtn = $('#chatbarReadAllBtn');
  if (readAllBtn) {
    readAllBtn.addEventListener('click', function () {
      post('mark_all_read', {}).then(function () { poll(true); });
    });
  }
  // Chat aus der Liste öffnen
  document.querySelectorAll('[data-chat-open]').forEach(function (a) {
    a.addEventListener('click', function (ev) {
      ev.preventDefault();
      openWindow(a.getAttribute('data-chat-kind') || 'u', parseInt(a.getAttribute('data-chat-id') || '0', 10), a.getAttribute('data-chat-title') || 'Chat');
    });
  });
  // Kanal-Tabs
  document.querySelectorAll('[data-channel-tab]').forEach(function (b) {
    b.addEventListener('click', function () {
      bar.setAttribute('data-channel', b.getAttribute('data-channel-tab'));
      document.querySelectorAll('[data-channel-tab]').forEach(function (x) { x.classList.toggle('active', x === b); });
      poll(true);
    });
  });
  // Kanal senden
  var channelForm = $('#chatbarChannelForm');
  if (channelForm) {
    channelForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var input = channelForm.querySelector('input[name="text"]');
      if (!input.value.trim()) { return; }
      post('channel_send', { channel: bar.getAttribute('data-channel') || 'allgemein', text: input.value }).then(function (d) {
        if (d.ok) { input.value = ''; poll(true); } else if (d.error) { alert(d.error); }
      }).catch(function () {});
    });
  }
  // Neuer Chat: Mitglied suchen
  var newForm = $('#chatbarNewForm');
  if (newForm) {
    newForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var input = newForm.querySelector('input[name="username"]');
      var name = input.value.trim();
      if (!name) { return; }
      window.location.href = 'chat.php?mit=' + encodeURIComponent(name);
    });
  }
  // Mobil: runder Button öffnet die Leiste
  var fab = $('#chatbarFab');
  if (fab) {
    fab.addEventListener('click', function () {
      bar.classList.toggle('chatbar-open');
      if (bar.classList.contains('chatbar-open')) { togglePanel('chatbarChatsPanel'); }
    });
  }

  // Reaktions-Chips in den Fenstern (privat + Gruppe, gleiche API).
  windowsBox.addEventListener('click', function (ev) {
    var chip = ev.target.closest ? ev.target.closest('[data-react]') : null;
    if (!chip) { return; }
    var winEl = chip.closest('.chatwin');
    var key = Object.keys(openWins).filter(function (k) { return openWins[k].el === winEl; })[0];
    if (!key) { return; }
    post('react', { kind: openWins[key].kind === 'g' ? 'group' : 'private', id: chip.getAttribute('data-msg-id'), reaktion: chip.getAttribute('data-react') })
      .then(function (d) { if (!d.ok && d.error) { alert(d.error); } })
      .catch(function () {});
  });
  setInterval(function () { poll(false); }, 4000);
  poll(true);
})();
