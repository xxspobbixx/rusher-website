/* v8.1: Chat-Leiste — Räume + private Chats als Fenster unten rechts,
   synchron zur Chat-Seite über dieselbe API (chat-api.php).
   Fenster-Wechsel/Öffnen leert die Liste, zeigt einen Lade-Spinner
   und verwirft verspätete Antworten über ein Request-Token pro
   Fenster (plus AbortController). Polling: offene Fenster 3 s,
   Liste/Badges 10 s. Leiste liegt per CSS (900er) unter dem mobilen
   Menü-Overlay (1000). */
(function () {
  'use strict';
  var bar = document.getElementById('chatbar');
  if (!bar) return;
  var CSRF = bar.getAttribute('data-csrf') || '';
  var ME = parseInt(bar.getAttribute('data-me') || '0', 10);
  var ME_NAME = bar.getAttribute('data-me-name') || '';
  var EMOJIS = ['😀','😂','🤣','😊','😍','😎','🤔','😅','😴','🤯','🥳','😭','😡','👍','👎','👏','🙏','💪','🔥','❤️','💯','🎉','🎮','🏆','⚽','🍕','☕','🚀','⭐','💡','✅','❌','👀','🙌','🤝','💬','📸','🎵','🌙','☀️','🐱','🐶','🦊','🐼','🍀','💎','🛡️','⚔️','🎯','🧠','👑','💥','🌈','🍔','🍺','🎁','📌','🔔','⏰','📅','💻','📱','🎧','🕹️'];
  var REACTIONS = ['❤️','👍','😂','😮','😢','🔥','🎉'];

  function $(id) { return document.getElementById(id); }
  /* v8.1.1: API-Listen robust normalisieren. Die Bootstrap-API liefert
     conversations als Objekt {rooms, privates, all} (kein Array!) —
     das Iterieren über die Liste knallte deshalb in Chat-Leiste UND Chat-Seite.
     asList akzeptiert Array, {all|items|results:[...]}, {rooms,privates}
     und ID-gekeyte Objekte; alles andere wird []. */
  function asList(v) {
    if (Array.isArray(v)) return v;
    if (v && typeof v === 'object') {
      if (Array.isArray(v.all)) return v.all;
      if (Array.isArray(v.items)) return v.items;
      if (Array.isArray(v.results)) return v.results;
      if (Array.isArray(v.rooms) || Array.isArray(v.privates)) {
        return (v.rooms || []).concat(v.privates || []);
      }
      return Object.keys(v).map(function (k) { return v[k]; })
        .filter(function (x) { return x && typeof x === 'object'; });
    }
    return [];
  }
  function convList(data) {
    return asList(data.conversations || data.chats || data.items);
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function toast(msg) {
    var old = document.querySelector('.chatbar-toast');
    if (old) old.remove();
    var el = document.createElement('div');
    el.className = 'chatbar-toast';
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(function () { el.remove(); }, 4200);
  }
  function parseDate(s) {
    if (!s) return null;
    var d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d.getTime()) ? null : d;
  }
  function fmtTime(s) {
    var d = parseDate(s);
    return d ? d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) : '';
  }
  function fmtListTime(s) {
    var d = parseDate(s);
    if (!d) return '';
    var now = new Date();
    if (d.toDateString() === now.toDateString()) return fmtTime(s);
    var y = new Date(now); y.setDate(now.getDate() - 1);
    if (d.toDateString() === y.toDateString()) return 'Gestern';
    return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' });
  }
  function dayLabel(s) {
    var d = parseDate(s);
    if (!d) return '';
    var now = new Date();
    if (d.toDateString() === now.toDateString()) return 'Heute';
    var y = new Date(now); y.setDate(now.getDate() - 1);
    if (d.toDateString() === y.toDateString()) return 'Gestern';
    return d.toLocaleDateString('de-DE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' });
  }
  function initials(name) {
    var parts = String(name || '?').trim().split(/\s+/);
    return ((parts[0] || '?').charAt(0) + (parts[1] ? parts[1].charAt(0) : '')).toUpperCase();
  }
  function avatarHtml(url, name, icon, online) {
    var inner = url ? '<img src="' + esc(url) + '" alt="">' : esc(icon || initials(name));
    return '<span class="chatbar-avatar">' + inner + (online ? '<span class="chatbar-online-dot"></span>' : '') + '</span>';
  }
  function bodyHtml(text) {
    var html = esc(text);
    html = html.replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>');
    html = html.replace(/@([\p{L}\p{N}_.\-]{2,32})/gu, '<span class="chatbar-mention">@$1</span>');
    return html;
  }

  /* ---------- API ---------- */
  function apiGet(action, params, signal) {
    var qs = new URLSearchParams(params || {});
    qs.set('action', action);
    return fetch('chat-api.php?' + qs.toString(), {
      credentials: 'same-origin', signal: signal,
      headers: { 'Accept': 'application/json' }
    }).then(readJson);
  }
  function apiPost(action, fields) {
    var fd;
    if (fields instanceof FormData) { fd = fields; }
    else {
      fd = new FormData();
      Object.keys(fields || {}).forEach(function (k) {
        if (fields[k] !== undefined && fields[k] !== null) fd.append(k, fields[k]);
      });
    }
    fd.append('action', action);
    fd.append('csrf_token', CSRF);
    return fetch('chat-api.php', {
      method: 'POST', credentials: 'same-origin', body: fd,
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': CSRF }
    }).then(readJson);
  }
  function readJson(res) {
    return res.json().catch(function () { return { ok: false, error: 'Server-Antwort konnte nicht gelesen werden.' }; })
      .then(function (data) {
        if (!res.ok || data.ok === false) throw new Error(data.error || ('Fehler (' + res.status + ')'));
        return data;
      });
  }

  /* ---------- Normalisierung (Contract + tolerante Varianten) ---------- */
  function convKeyOf(c) {
    if (!c) return '';
    var k = c.conv || c.key || c.conv_key || '';
    if (/^(room|user):\d+$/.test(k)) return k;
    if (c.room_id) return 'room:' + parseInt(c.room_id, 10);
    if (c.partner_id) return 'user:' + parseInt(c.partner_id, 10);
    if (c.user_id) return 'user:' + parseInt(c.user_id, 10);
    if ((c.kind === 'room' || c.type === 'room') && c.id) return 'room:' + parseInt(c.id, 10);
    if ((c.kind === 'user' || c.kind === 'private' || c.type === 'private') && c.id) return 'user:' + parseInt(c.id, 10);
    return '';
  }
  function normConv(c, joinedDefault) {
    var key = convKeyOf(c);
    if (!key) return null;
    var kind = key.split(':')[0];
    var partner = c.partner || c.member || c.user || {};
    var last = c.last || c.last_message || {};
    if (typeof last === 'string') last = { body: last };
    return {
      conv: key, kind: kind, id: parseInt(key.split(':')[1], 10),
      title: c.title || c.name || c.display_name || partner.display_name || partner.username || c.username || (kind === 'room' ? 'Raum' : 'Chat'),
      subtitle: c.description || c.subtitle || (partner.username ? '@' + partner.username : ''),
      icon: c.icon || (kind === 'room' ? '💬' : ''),
      avatar: c.avatar_url || c.avatar || partner.avatar_url || '',
      username: c.username || partner.username || '',
      unread: parseInt(c.unread || 0, 10) || 0,
      mentions: parseInt(c.mentions || c.mention_count || c.unread_mentions || 0, 10) || 0,
      lastBody: last.body || last.message || last.preview || last.text || c.preview || '',
      lastAt: last.created_at || c.last_at || c.updated_at || '',
      lastMine: !!(last.mine || (last.sender_id && parseInt(last.sender_id, 10) === ME)),
      online: !!(c.online || partner.online),
      joined: c.joined !== undefined ? !!c.joined : (c.is_member !== undefined ? !!c.is_member : !!joinedDefault),
      isPublic: !!(c.is_public || c.public),
      memberCount: parseInt(c.member_count || c.members_count || 0, 10) || 0,
      muted: !!c.muted, archived: !!c.archived,
      locked: !!(c.is_locked || c.locked),
      slowmode: parseInt(c.slowmode_seconds || c.slowmode || 0, 10) || 0,
      myRole: c.my_role || c.role || '',
      canWrite: c.can_write !== undefined ? !!c.can_write : null,
      canModerate: !!c.can_moderate, pinned: c.pinned || null
    };
  }
  function fmtSize(n) {
    n = parseInt(n, 10) || 0;
    if (!n) return 'Datei';
    if (n < 1024) return n + ' B';
    if (n < 1024 * 1024) return Math.round(n / 1024) + ' KB';
    return (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';
  }
  function normMsg(m) {
    var sender = m.sender || {};
    var sid = parseInt(sender.id || m.sender_id || 0, 10);
    var reply = m.reply_to || null;
    if (reply && typeof reply !== 'object') reply = { id: reply, sender_name: '', body: '' };
    return {
      id: parseInt(m.id, 10), conv: m.conv || '',
      senderId: sid,
      senderName: sender.display_name || sender.username || m.sender_name || m.display_name || m.username || 'Mitglied',
      senderAvatar: sender.avatar_url || m.avatar_url || '',
      senderRole: sender.role || m.role || '',
      source: m.source || 'web',
      body: m.body != null ? m.body : (m.message != null ? m.message : (m.text || '')),
      image: m.image_url || m.image || '',
      voice: m.voice_url || m.voice || m.audio_url || '',
      file: m.file_url || '', fileName: m.file_name || '', fileSize: m.file_size || 0,
      reply: reply ? { id: parseInt(reply.id, 10), name: reply.sender_name || reply.display_name || '', body: reply.body || reply.message || '' } : null,
      reactions: asList(m.reactions),
      edited: !!(m.edited || m.is_edited),
      deleted: !!(m.deleted || m.is_deleted),
      mine: m.mine !== undefined ? !!m.mine : sid === ME,
      createdAt: m.created_at || '',
      mentionsMe: !!(m.mentions_me || (ME_NAME && String(m.body || '').indexOf('@' + ME_NAME) !== -1)),
      canEdit: m.can_edit, canDelete: m.can_delete,
      reported: !!(m.reported || m.is_reported),
      read: !!(m.read || m.seen || m.is_read)
    };
  }
  function normMember(m) {
    return {
      id: parseInt(m.id || m.member_id, 10),
      username: m.username || '',
      name: m.display_name || m.username || 'Mitglied',
      avatar: m.avatar_url || m.avatar || '',
      role: m.role || '', online: !!m.online
    };
  }

  /* ---------- Zustand + Modal ---------- */
  var state = {
    convs: [], publicRooms: [], online: [], meInfo: {},
    windows: {}, tab: 'chats', searchTab: 'chats', searchQ: ''
  };
  var els = {
    panel: $('chatbarPanel'), status: $('chatbarStatus'), search: $('chatbarSearch'),
    searchTabs: $('chatbarSearchTabs'), searchResults: $('chatbarSearchResults'),
    chatList: $('chatbarChatList'), roomList: $('chatbarRoomList'),
    publicList: $('chatbarPublicList'), onlineList: $('chatbarOnlineList'),
    newList: $('chatbarNewList'), badge: $('chatbarBadge'),
    mentionBadge: $('chatbarMentionBadge'), onlineCount: $('chatbarOnlineCount'),
    windows: $('chatbarWindows')
  };
  function showModal(title, bodyHtml, actions) {
    $('chatbarModalTitle').textContent = title;
    $('chatbarModalBody').innerHTML = bodyHtml;
    var box = $('chatbarModalActions');
    box.innerHTML = '';
    (actions || [{ label: 'OK', primary: true }]).forEach(function (a) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn btn-small' + (a.primary ? '' : ' btn-ghost');
      b.textContent = a.label;
      b.addEventListener('click', function () {
        if (!a.keepOpen) closeModal();
        if (a.onClick) a.onClick();
      });
      box.appendChild(b);
    });
    $('chatbarModalBackdrop').hidden = false;
  }
  function closeModal() { $('chatbarModalBackdrop').hidden = true; }
  $('chatbarModalBackdrop').addEventListener('click', function (ev) {
    if (ev.target === this) closeModal();
  });
  function findConv(key) {
    return state.convs.concat(state.publicRooms).filter(function (c) { return c.conv === key; })[0] || null;
  }
  function placeholderConv(key, title, avatar, username) {
    var kind = key.split(':')[0];
    return {
      conv: key, kind: kind, id: parseInt(key.split(':')[1], 10),
      title: title || (kind === 'room' ? 'Raum' : 'Chat'), subtitle: username ? '@' + username : '',
      icon: kind === 'room' ? '💬' : '', avatar: avatar || '', username: username || '',
      unread: 0, mentions: 0, lastBody: '', lastAt: '', lastMine: false,
      online: false, joined: kind === 'user', isPublic: false, memberCount: 0,
      muted: false, archived: false, locked: false, slowmode: 0, myRole: '', canWrite: null
    };
  }
  function canWrite(c) {
    if (!c) return false;
    if (c.canWrite !== null && c.canWrite !== undefined) return c.canWrite;
    if (c.kind === 'room' && !c.joined) return false;
    if (c.locked && !(state.meInfo.is_admin || state.meInfo.is_mod ||
        c.myRole === 'moderator' || c.myRole === 'owner')) return false;
    return true;
  }

  /* ---------- Panel / Liste / Badges ---------- */
  function itemHtml(c, withJoin) {
    var preview = c.lastBody ? (c.lastMine ? 'Du: ' : '') + c.lastBody
      : (c.kind === 'room'
        ? (c.subtitle || (c.memberCount ? c.memberCount + ' Mitglieder' : 'Raum'))
        : (c.online ? '🟢 Online' : 'Privater Chat'));
    var badges = '';
    if (c.mentions > 0) badges += '<span class="chatbar-mention-badge" title="Erwähnungen">@' + c.mentions + '</span>';
    if (c.unread > 0) badges += '<span class="chatbar-badge">' + c.unread + '</span>';
    return '<li><button type="button" class="chatbar-item' + (c.archived ? ' archived' : '') +
      '" data-conv="' + esc(c.conv) + '">' +
      avatarHtml(c.avatar, c.title, c.kind === 'room' ? c.icon : '', c.online) +
      '<span class="chatbar-item-main"><span class="chatbar-item-top">' +
      '<span class="chatbar-item-title">' + esc(c.title) + (c.muted ? ' 🔕' : '') + (c.locked ? ' 🔒' : '') + '</span>' +
      '<span class="chatbar-item-time">' + esc(fmtListTime(c.lastAt)) + '</span></span>' +
      '<span class="chatbar-item-preview">' + esc(preview) + '</span></span>' +
      (withJoin ? '<span class="btn btn-small" data-join="' + esc(c.conv) + '">Beitreten</span>'
        : (badges ? '<span class="chatbar-item-badges">' + badges + '</span>' : '')) +
      '</button></li>';
  }
  function memberItemHtml(m) {
    return '<li><button type="button" class="chatbar-item" data-member="' + m.id +
      '" data-name="' + esc(m.name) + '" data-avatar="' + esc(m.avatar) + '" data-username="' + esc(m.username) + '">' +
      avatarHtml(m.avatar, m.name, '', m.online) +
      '<span class="chatbar-item-main"><span class="chatbar-item-title">' + esc(m.name) + '</span>' +
      '<span class="chatbar-item-preview">' + esc((m.username ? '@' + m.username : '') + (m.online ? ' · 🟢 online' : '')) + '</span></span>' +
      '<span aria-hidden="true">✉️</span></button></li>';
  }
  function renderPanel() {
    var q = state.searchTab === 'chats' ? state.searchQ.toLowerCase() : '';
    function match(c) {
      return !q || c.title.toLowerCase().indexOf(q) !== -1 ||
        c.username.toLowerCase().indexOf(q) !== -1 ||
        String(c.lastBody).toLowerCase().indexOf(q) !== -1;
    }
    var joinedKeys = {};
    state.convs.forEach(function (c) { joinedKeys[c.conv] = true; });
    var chats = state.convs.filter(match);
    var rooms = state.convs.filter(function (c) { return c.kind === 'room' && match(c); });
    var pub = state.publicRooms.filter(function (c) { return !joinedKeys[c.conv] && match(c); });
    els.chatList.innerHTML = chats.map(function (c) { return itemHtml(c, false); }).join('') ||
      '<li class="chatbar-empty">Noch keine Chats — schau bei den Räumen vorbei oder starte einen neuen Chat.</li>';
    els.roomList.innerHTML = rooms.map(function (c) { return itemHtml(c, false); }).join('') ||
      '<li class="chatbar-empty">Du bist noch in keinem Raum.</li>';
    els.publicList.innerHTML = pub.map(function (c) { return itemHtml(c, true); }).join('') ||
      '<li class="chatbar-empty">Keine weiteren öffentlichen Räume.</li>';
    els.onlineList.innerHTML = state.online.map(memberItemHtml).join('') ||
      '<li class="chatbar-empty">Gerade niemand sonst online.</li>';
    els.newList.innerHTML = state.online.map(memberItemHtml).join('') ||
      '<li class="chatbar-empty">Tippe oben einen Namen in die Suche ein.</li>';
    els.onlineCount.textContent = state.online.length;
    var total = state.convs.reduce(function (s, c) { return s + c.unread; }, 0);
    var mentions = state.convs.reduce(function (s, c) { return s + c.mentions; }, 0);
    els.badge.hidden = total === 0;
    els.badge.textContent = total || '';
    els.mentionBadge.hidden = mentions === 0;
    els.mentionBadge.textContent = mentions ? '@' + mentions : '';
    bar.setAttribute('data-unread', total);
    if (!state.searchQ) els.status.textContent = '';
  }
  function applyBootstrap(data) {
    if (data.me) state.meInfo = data.me;
    var convs = convList(data);
    var rooms = asList(data.rooms || data.my_rooms || (data.conversations && data.conversations.rooms));
    var pub = asList(data.public_rooms || data.publicRooms || data.discover);
    var byKey = {};
    convs.forEach(function (c) { var n = normConv(c, true); if (n) byKey[n.conv] = n; });
    rooms.forEach(function (c) {
      var n = normConv(c, true);
      if (n && !byKey[n.conv]) byKey[n.conv] = n;
      else if (n) byKey[n.conv].joined = true;
    });
    state.convs = Object.keys(byKey).map(function (k) { return byKey[k]; })
      .sort(function (a, b) { return String(b.lastAt).localeCompare(String(a.lastAt)); });
    state.publicRooms = pub.map(function (c) { return normConv(c, false); }).filter(Boolean);
    var online = asList(data.online || data.online_members);
    state.online = online.map(normMember)
      .filter(function (m) { return m.id && m.id !== ME; });
    Object.keys(state.windows).forEach(function (key) {
      var win = state.windows[key];
      var fresh = findConv(key);
      if (fresh) { win.conv = fresh; renderWinHead(win); }
    });
    renderPanel();
  }
  function loadBootstrap() {
    return apiGet('bootstrap').then(applyBootstrap).catch(function (err) {
      els.status.textContent = 'Chats konnten nicht geladen werden: ' + err.message;
    });
  }
  function loadBadges() {
    return apiGet('badges').then(function (data) {
      var b = data.badges || data.counts || data;
      var total = parseInt(b.total, 10);
      var mentions = parseInt(b.mentions || b.mention_count, 10);
      if (!isNaN(total)) { els.badge.hidden = total === 0; els.badge.textContent = total || ''; }
      if (!isNaN(mentions)) { els.mentionBadge.hidden = mentions === 0; els.mentionBadge.textContent = mentions ? '@' + mentions : ''; }
    }).catch(function () { /* Bootstrap liefert die Werte auch */ });
  }
  function setTab(tab) {
    state.tab = tab;
    document.querySelectorAll('[data-chatbar-tab]').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-chatbar-tab') === tab);
    });
    $('chatbarTabChats').hidden = tab !== 'chats';
    $('chatbarTabRooms').hidden = tab !== 'rooms';
    $('chatbarTabOnline').hidden = tab !== 'online';
    $('chatbarTabNew').hidden = tab !== 'new';
    if (tab === 'new') els.search.focus();
  }
  function togglePanel(tab) {
    var open = els.panel.hidden;
    els.panel.hidden = !open;
    $('chatbarChatsBtn').setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) { setTab(tab || 'chats'); loadBootstrap(); }
  }
  $('chatbarChatsBtn').addEventListener('click', function () { togglePanel('chats'); });
  $('chatbarOnlineBtn').addEventListener('click', function () {
    if (els.panel.hidden) togglePanel('online'); else setTab('online');
  });
  $('chatbarNewBtn').addEventListener('click', function () {
    if (els.panel.hidden) togglePanel('new'); else setTab('new');
    els.searchTabs.hidden = false;
    setSearchTab('members');
  });
  $('chatbarPanelClose').addEventListener('click', function () {
    els.panel.hidden = true;
    $('chatbarChatsBtn').setAttribute('aria-expanded', 'false');
  });
  document.querySelector('.chatbar-tabs').addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-chatbar-tab]');
    if (b) setTab(b.getAttribute('data-chatbar-tab'));
  });

  /* ---------- Suche ---------- */
  var searchTimer = null;
  function setSearchTab(tab) {
    state.searchTab = tab;
    els.searchTabs.querySelectorAll('[data-chatbar-search-tab]').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-chatbar-search-tab') === tab);
    });
    runSearch();
  }
  els.searchTabs.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-chatbar-search-tab]');
    if (b) setSearchTab(b.getAttribute('data-chatbar-search-tab'));
  });
  els.search.addEventListener('input', function () {
    state.searchQ = els.search.value.trim();
    els.searchTabs.hidden = !(state.searchQ || state.searchTab !== 'chats');
    clearTimeout(searchTimer);
    searchTimer = setTimeout(runSearch, 350);
  });
  function showTabContent(show) {
    ['chatbarTabChats', 'chatbarTabRooms', 'chatbarTabOnline', 'chatbarTabNew'].forEach(function (id) {
      $(id).hidden = !show || id !== 'chatbarTab' + state.tab.charAt(0).toUpperCase() + state.tab.slice(1);
    });
    els.searchResults.hidden = show;
  }
  function runSearch() {
    var q = state.searchQ;
    if (state.searchTab === 'chats') { showTabContent(true); renderPanel(); return; }
    showTabContent(false);
    if (state.searchTab === 'members') {
      if (!q) {
        els.searchResults.innerHTML = '<h3 class="chatbar-section-title">🟢 Gerade online</h3><ul class="chatbar-list">' +
          (state.online.length ? state.online.map(memberItemHtml).join('') : '<li class="chatbar-empty">Gerade niemand online — tippe einen Namen ein.</li>') + '</ul>';
        return;
      }
      els.searchResults.innerHTML = '<p class="chatbar-empty">Mitglieder werden gesucht …</p>';
      apiGet('search_members', { q: q }).then(function (data) {
        if (state.searchTab !== 'members' || state.searchQ !== q) return;
        var list = asList(data.members || data.results || data.items).map(normMember)
          .filter(function (m) { return m.id && m.id !== ME; });
        els.searchResults.innerHTML = list.length
          ? '<ul class="chatbar-list">' + list.map(memberItemHtml).join('') + '</ul>'
          : '<p class="chatbar-empty">Kein Mitglied gefunden.</p>';
      }).catch(function (err) { els.searchResults.innerHTML = '<p class="chatbar-empty">' + esc(err.message) + '</p>'; });
    } else {
      if (q.length < 2) {
        els.searchResults.innerHTML = '<p class="chatbar-empty">Mindestens 2 Zeichen eingeben, um Texte zu durchsuchen.</p>';
        return;
      }
      els.searchResults.innerHTML = '<p class="chatbar-empty">Texte werden durchsucht …</p>';
      apiGet('search_messages', { q: q }).then(function (data) {
        if (state.searchTab !== 'messages' || state.searchQ !== q) return;
        var list = asList(data.messages || data.results || data.items);
        els.searchResults.innerHTML = list.length ? list.map(function (raw) {
          var m = normMsg(raw);
          return '<button type="button" class="chatbar-result-item" data-result-conv="' + esc(m.conv || raw.conv || '') +
            '" data-result-msg="' + m.id + '"><strong>' + esc(m.senderName) + '</strong> · ' +
            esc(fmtListTime(m.createdAt)) + ' ' + esc(fmtTime(m.createdAt)) +
            '<small>' + esc(String(m.body || (m.image ? '📷 Bild' : '🎙️ Sprachaufnahme')).slice(0, 180)) + '</small></button>';
        }).join('') : '<p class="chatbar-empty">Nichts gefunden.</p>';
      }).catch(function (err) { els.searchResults.innerHTML = '<p class="chatbar-empty">' + esc(err.message) + '</p>'; });
    }
  }
  els.panel.addEventListener('click', function (ev) {
    var member = ev.target.closest('[data-member]');
    if (member) {
      openWindow('user:' + parseInt(member.getAttribute('data-member'), 10), {
        title: member.getAttribute('data-name'), avatar: member.getAttribute('data-avatar'),
        username: member.getAttribute('data-username')
      });
      return;
    }
    var result = ev.target.closest('[data-result-conv]');
    if (result && result.getAttribute('data-result-conv')) {
      openWindow(result.getAttribute('data-result-conv'), {
        highlightId: parseInt(result.getAttribute('data-result-msg'), 10) || 0
      });
      return;
    }
    var join = ev.target.closest('[data-join]');
    var item = ev.target.closest('[data-conv]');
    if (!item) return;
    var key = item.getAttribute('data-conv');
    var win = openWindow(key);
    if (join && win) joinRoom(win);
  });

  /* ---------- Chat-Fenster ---------- */
  function windowHtml() {
    return '<div class="chatbar-window-head">' +
      '<span class="chatbar-window-avatar" data-w="avatar">💬</span>' +
      '<div class="chatbar-window-titles"><strong data-w="title">Chat</strong><span data-w="sub"></span></div>' +
      '<a class="chatbar-icon-btn" data-w="expand" href="chat.php" title="Auf der Chat-Seite öffnen" aria-label="Auf der Chat-Seite öffnen">↗</a>' +
      '<button type="button" class="chatbar-icon-btn" data-w="menuBtn" title="Chat-Optionen" aria-label="Chat-Optionen">⋯</button>' +
      '<button type="button" class="chatbar-icon-btn" data-w="minBtn" title="Minimieren" aria-label="Minimieren">–</button>' +
      '<button type="button" class="chatbar-icon-btn" data-w="closeBtn" title="Schließen" aria-label="Schließen">✕</button>' +
      '</div><div class="chatbar-window-body">' +
      '<div class="chatbar-menu" data-w="menu" hidden></div>' +
      '<div class="chatbar-join-banner" data-w="joinBanner" hidden><p>Du bist noch nicht in diesem Raum.</p>' +
      '<button type="button" class="btn btn-small" data-w="joinBtn">Beitreten</button></div>' +
      '<p class="chatbar-locked-banner" data-w="lockedBanner" hidden>🔒 Raum gesperrt — nur Mod/Admin schreibt.</p>' +
      '<div class="chatbar-messages" data-w="messagesBox">' +
      '<button type="button" class="chatbar-older" data-w="olderBtn" hidden>Ältere Einträge laden</button>' +
      '<div class="chatbar-loading" data-w="loading" hidden><span class="chatbar-spinner"></span>Verlauf wird geladen …</div>' +
      '<div data-w="messageList"></div></div>' +
      '<p class="chatbar-typing" data-w="typing"></p>' +
      '<div class="chatbar-reply-bar" data-w="replyBar" hidden><div><strong>Antwort an <span data-w="replyName"></span></strong><br><span data-w="replyText"></span></div>' +
      '<button type="button" class="chatbar-icon-btn" data-w="replyCancel" aria-label="Antwort abbrechen">✕</button></div>' +
      '<div class="chatbar-attach-bar" data-w="attachBar" hidden><img data-w="attachPreview" alt="Bildvorschau"><span data-w="attachName"></span>' +
      '<button type="button" class="chatbar-icon-btn" data-w="attachRemove" aria-label="Bild entfernen">✕</button></div>' +
      '<div class="chatbar-record-bar" data-w="recordBar" hidden><span class="chatbar-record-dot"></span>' +
      '<span>Aufnahme läuft … <strong data-w="recordTime">0:00</strong></span>' +
      '<button type="button" class="btn btn-small btn-ghost" data-w="recordCancel">Abbrechen</button>' +
      '<button type="button" class="btn btn-small" data-w="recordSend">Senden</button></div>' +
      '<div class="chatbar-gif-panel" data-w="gifPanel" hidden>' +
      '<input type="search" data-w="gifSearch" placeholder="GIFs suchen …" aria-label="GIFs suchen">' +
      '<div class="chatbar-gif-grid" data-w="gifGrid"></div>' +
      '<p class="chatbar-gif-credit">Powered by GIPHY</p></div>' +
      '<form class="chatbar-composer" data-w="composer">' +
      '<label class="chatbar-icon-btn" title="Datei oder Bild anhängen" aria-label="Datei oder Bild anhängen">📎<input type="file" data-w="imageInput" accept="image/*,.pdf,.zip,.txt,.md,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.mp3" hidden></label>' +
      '<button type="button" class="chatbar-icon-btn" data-w="micBtn" title="Sprachnachricht" aria-label="Sprachnachricht">🎤</button>' +
      '<button type="button" class="chatbar-icon-btn chatbar-gif-btn" data-w="gifBtn" title="GIF senden" aria-label="GIF senden">GIF</button>' +
      '<div class="chatbar-emoji-wrap"><button type="button" class="chatbar-icon-btn" data-w="emojiBtn" title="Emoji einfügen" aria-label="Emoji einfügen">😊</button>' +
      '<div class="chatbar-emoji-panel" data-w="emojiPanel" hidden></div></div>' +
      '<input type="file" data-w="audioInput" accept="audio/*" hidden>' +
      '<textarea data-w="input" rows="1" maxlength="4000" placeholder="Nachricht schreiben …" aria-label="Nachricht schreiben"></textarea>' +
      '<button type="submit" class="btn btn-small chatbar-send" data-w="sendBtn">Senden</button>' +
      '</form></div>';
  }
  function openWindow(key, opts) {
    opts = opts || {};
    if (state.windows[key]) {
      var existing = state.windows[key];
      existing.el.classList.remove('minimized');
      if (opts.highlightId) {
        existing.highlightId = opts.highlightId;
        renderWinMessages(existing, false);
      }
      existing.els.input.focus();
      return existing;
    }
    var maxWin = window.innerWidth <= 760 ? 1 : 3;
    var keys = Object.keys(state.windows);
    while (keys.length >= maxWin) {
      closeWindow(state.windows[keys[0]]);
      keys = Object.keys(state.windows);
    }
    var conv = findConv(key) || placeholderConv(key, opts.title, opts.avatar, opts.username);
    var el = document.createElement('section');
    el.className = 'chatbar-window';
    el.setAttribute('aria-label', 'Chat: ' + conv.title);
    el.innerHTML = windowHtml();
    els.windows.appendChild(el);
    var win = {
      conv: conv, el: el, messages: [], readUpTo: 0, typing: [],
      token: 0, abort: null, replyTo: null, imageFile: null,
      hasMore: false, loadingOlder: false, highlightId: opts.highlightId || 0,
      lastReadSent: 0, typingAt: 0, els: {}
    };
    el.querySelectorAll('[data-w]').forEach(function (node) {
      win.els[node.getAttribute('data-w')] = node;
    });
    state.windows[key] = win;
    bindWindow(win);
    renderWinHead(win);
    // Öffnen: Liste leeren + Spinner + Token — alte Antworten fallen weg.
    win.token++;
    var token = win.token;
    win.els.messageList.innerHTML = '';
    win.els.loading.hidden = false;
    loadWinMessages(win, token, true);
    win.els.input.focus();
    return win;
  }
  function closeWindow(win) {
    if (!win) return;
    win.token++;
    if (win.abort) win.abort.abort();
    delete state.windows[win.conv.conv];
    win.el.remove();
  }
  function renderWinHead(win) {
    var c = win.conv;
    win.els.title.textContent = c.title;
    win.els.avatar.innerHTML = c.avatar
      ? '<img src="' + esc(c.avatar) + '" alt="">'
      : esc(c.kind === 'room' ? (c.icon || '💬') : initials(c.title));
    win.els.expand.href = 'chat.php?chat=' + encodeURIComponent(c.conv);
    var sub = '';
    if (win.typing.length) sub = win.typing.map(function (t) { return t.name; }).join(', ') + ' schreibt …';
    else if (c.kind === 'room') {
      sub = (c.memberCount ? c.memberCount + ' Mitglieder' : 'Raum') +
        (c.slowmode ? ' · Slowmode ' + c.slowmode + ' s' : '') +
        (c.locked ? ' · 🔒' : '') + (c.muted ? ' · 🔕' : '');
    } else sub = c.online ? '🟢 Online' : (c.username ? '@' + c.username : 'Privater Chat');
    win.els.sub.textContent = sub;
    win.els.joinBanner.hidden = !(c.kind === 'room' && !c.joined);
    win.els.lockedBanner.hidden = !(c.locked && !canWrite(c) && c.joined);
    var writable = canWrite(c);
    win.els.input.disabled = !writable;
    win.els.sendBtn.disabled = !writable;
    win.els.input.placeholder = c.kind === 'room' && !c.joined
      ? 'Tritt dem Raum bei, um zu schreiben …'
      : (writable ? 'Nachricht schreiben … (@Name erwähnt)' : 'Hier kannst du gerade nicht schreiben.');
  }
  function applyWinConvInfo(win, data) {
    var info = data.conv_info || data.conversation || data.room || data.partner || null;
    if (!info) return;
    // v8.1.4: Raumdaten stehen verschachtelt in info.room — entpacken,
    // sonst überschrieb der Platzhalter „Raum“ den echten Raumnamen.
    if (info.room && typeof info.room === 'object') {
      var roomInfo = info.room;
      info = Object.assign({}, roomInfo, info);
      delete info.room;
      if (!info.name && roomInfo.name) info.name = roomInfo.name;
      if (!info.member_count && roomInfo.member_count) info.member_count = roomInfo.member_count;
    }
    var n = normConv(info, win.conv.joined);
    if (n && n.conv === win.conv.conv) {
      Object.keys(n).forEach(function (k) {
        if (n[k] !== '' && n[k] !== 0 && n[k] !== false && n[k] !== null) win.conv[k] = n[k];
      });
      if (info.joined !== undefined || info.is_member !== undefined) win.conv.joined = n.joined;
      win.conv.pinned = info.pinned || null; win.conv.canModerate = !!info.can_moderate;
    } else if (info.display_name || info.username) {
      win.conv.title = info.display_name || info.username;
      win.conv.username = info.username || win.conv.username;
      win.conv.avatar = info.avatar_url || win.conv.avatar;
      win.conv.online = !!info.online;
    }
    renderWinHead(win);
  }
  function loadWinMessages(win, token, initial) {
    if (win.abort) win.abort.abort();
    win.abort = window.AbortController ? new AbortController() : null;
    var signal = win.abort ? win.abort.signal : undefined;
    return apiGet('messages', { conv: win.conv.conv }, signal).then(function (data) {
      if (token !== win.token || state.windows[win.conv.conv] !== win) return; // veraltet
      applyWinConvInfo(win, data);
      var msgs = asList(data.messages || data.items).map(normMsg).filter(function (m) { return m.id; });
      var freshIds = {};
      msgs.forEach(function (m) { freshIds[m.id] = true; });
      var minFresh = msgs.length ? Math.min.apply(null, msgs.map(function (m) { return m.id; })) : Infinity;
      var older = win.messages.filter(function (m) { return m.id < minFresh && !freshIds[m.id]; });
      win.messages = older.concat(msgs).sort(function (a, b) { return a.id - b.id; });
      win.hasMore = data.has_more !== undefined ? !!data.has_more : msgs.length >= 50;
      win.readUpTo = parseInt(data.read_up_to || data.partner_last_read_id || data.last_read_id || win.readUpTo || 0, 10) || 0;
      win.typing = asList(data.typing).map(function (t) {
        if (typeof t === 'string') return { id: 0, name: t };
        return { id: parseInt(t.id || t.member_id || 0, 10), name: t.display_name || t.username || 'Jemand' };
      }).filter(function (t) { return t.id !== ME; });
      win.els.typing.textContent = win.typing.length
        ? win.typing.map(function (t) { return t.name; }).join(', ') + ' schreibt …' : '';
      renderWinHead(win);
      win.els.loading.hidden = true;
      renderWinMessages(win, initial);
      markWinRead(win);
    }).catch(function (err) {
      if (token !== win.token || (err && err.name === 'AbortError')) return;
      win.els.loading.hidden = true;
      if (initial) {
        win.els.messageList.innerHTML = '<p class="chatbar-empty">Verlauf konnte nicht geladen werden: ' + esc(err.message) + '</p>';
      }
    });
  }
  function markWinRead(win) {
    if (!win.messages.length || win.el.classList.contains('minimized')) return;
    var lastId = win.messages[win.messages.length - 1].id;
    if (win.lastReadSent === lastId) return;
    win.lastReadSent = lastId;
    apiPost('read', { conv: win.conv.conv, message_id: lastId }).then(function () {
      win.conv.unread = 0; win.conv.mentions = 0; renderPanel();
    }).catch(function () { /* still */ });
  }
  function canEdit(win, m) {
    if (m.canEdit !== undefined && m.canEdit !== null) return !!m.canEdit;
    if (!m.mine || m.deleted) return false;
    var d = parseDate(m.createdAt);
    return d ? (Date.now() - d.getTime() < 15 * 60 * 1000) : true;
  }
  function canDelete(win, m) {
    if (m.canDelete !== undefined && m.canDelete !== null) return !!m.canDelete;
    if (m.deleted) return false;
    if (m.mine && m.reported) return false;
    if (win.conv.kind === 'user') return m.mine;
    return !!(state.meInfo.is_admin || state.meInfo.is_mod ||
      win.conv.myRole === 'moderator' || win.conv.myRole === 'owner');
  }
  function winMsgHtml(win, m, grouped) {
    var isRoom = win.conv.kind === 'room';
    var html = '<div class="chatbar-msg' + (m.mine ? ' mine' : '') + (grouped ? ' grouped' : '') +
      (m.mentionsMe && !m.mine ? ' mentions-me' : '') +
      (win.highlightId === m.id ? ' highlight' : '') + '" data-msg="' + m.id + '">';
    html += '<span class="chatbar-msg-avatar">' +
      (m.senderAvatar ? '<img src="' + esc(m.senderAvatar) + '" alt="">' : esc(initials(m.senderName))) + '</span>';
    html += '<div class="chatbar-bubble-wrap">';
    if (!m.mine && isRoom && !grouped) {
      html += '<p class="chatbar-msg-name">' + esc(m.senderName) +
        (m.senderRole && m.senderRole !== 'member' && m.source === 'web' ? ' <span class="chatbar-role">· ' + esc(m.senderRole === 'owner' ? 'Besitzer' : m.senderRole === 'moderator' ? 'Moderator' : m.senderRole) + '</span>' : '') +
        (m.source === 'discord' ? ' <span class="chatbar-role">· Discord</span>' : m.source === 'telegram' ? ' <span class="chatbar-role">· Telegram</span>' : '') + '</p>';
    }
    html += '<div class="chatbar-bubble' + (m.voice && !m.deleted ? ' chatbar-bubble-voice' : '') + '">';
    if (m.deleted) {
      html += '<span class="chatbar-deleted">🚫 Diese Nachricht wurde gelöscht.</span>';
    } else {
      if (m.reply && (m.reply.body || m.reply.name)) {
        html += '<div class="chatbar-quote"><strong>' + esc(m.reply.name || 'Antwort') + '</strong><br>' +
          esc(String(m.reply.body).slice(0, 160)) + '</div>';
      }
      if (m.image) { var isGif = /\.gif(\?|$)/i.test(m.image); html += '<a class="chatbar-msg-media" href="' + esc(m.image) + '" target="_blank" rel="noopener"><img class="chatbar-msg-image' + (isGif ? ' is-gif' : '') + '" src="' + esc(m.image) + '" alt="' + (isGif ? 'GIF' : 'Bild') + '" loading="lazy">' + (isGif ? '<span class="chatbar-gif-badge">GIF</span>' : '') + '</a>'; }
      if (m.voice) html += '<span class="chatbar-voice"><span class="chatbar-voice-label">🎤 Sprachnachricht</span><audio controls preload="metadata" src="' + esc(m.voice) + '"></audio></span>';
      if (m.file) html += '<a class="chatbar-file-card" href="' + esc(m.file) + '" download="' + esc(m.fileName || 'Datei') + '"><span>📎</span><span><strong>' + esc(m.fileName || 'Datei') + '</strong><br><small>' + esc(fmtSize(m.fileSize)) + ' · Herunterladen</small></span></a>';
      if (m.body) html += bodyHtml(m.body);
      html += '<div class="chatbar-meta"><span>' + esc(fmtTime(m.createdAt)) + '</span>' +
        (m.edited ? '<span>(bearbeitet)</span>' : '');
      if (m.mine && win.conv.kind === 'user') {
        var seen = m.read || (win.readUpTo && m.id <= win.readUpTo);
        html += '<span class="chatbar-read" title="' + (seen ? 'Gelesen' : 'Gesendet') + '">' + (seen ? '✓✓ gelesen' : '✓') + '</span>';
      }
      html += '</div>';
    }
    html += '</div>';
    if (!m.deleted && m.reactions.length) {
      html += '<div class="chatbar-reactions">' + m.reactions.map(function (r) {
        return '<button type="button" class="chatbar-reaction' + (r.mine ? ' mine' : '') +
          '" data-react="' + esc(r.emoji) + '" data-msg-id="' + m.id + '">' +
          esc(r.emoji) + ' ' + (parseInt(r.count, 10) || 1) + '</button>';
      }).join('') + '</div>';
    }
    html += '<div class="chatbar-react-bar" hidden data-react-bar="' + m.id + '">' +
      REACTIONS.map(function (e) {
        return '<button type="button" data-react="' + e + '" data-msg-id="' + m.id + '" aria-label="Mit ' + e + ' reagieren">' + e + '</button>';
      }).join('') + '</div></div>';
    if (!m.deleted) {
      html += '<div class="chatbar-msg-actions">' +
        '<button type="button" data-act="react" data-msg-id="' + m.id + '" title="Reagieren" aria-label="Reagieren">😊</button>' +
        '<button type="button" data-act="reply" data-msg-id="' + m.id + '" title="Antworten" aria-label="Antworten">↩️</button>' +
        '<button type="button" data-act="menu" data-msg-id="' + m.id + '" title="Mehr" aria-label="Mehr Aktionen">⋯</button></div>';
    }
    return html + '</div>';
  }
  function renderWinMessages(win, scrollBottom) {
    var box = win.els.messagesBox;
    var wasBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 120;
    var oldHeight = box.scrollHeight;
    var html = '';
    var lastDay = '';
    var prev = null;
    if (win.conv && win.conv.pinned) {
      var pin = win.conv.pinned;
      html += '<div class="chatbar-pinned">📌 <strong>Angepinnt:</strong> ' + esc(String(pin.body || '📷 Bild').slice(0, 200)) + '</div>';
    }
    if (!win.messages.length) {
      html = '<p class="chatbar-empty">Noch keine Einträge hier — schreib die erste Nachricht! 💬</p>';
    }
    win.messages.forEach(function (m) {
      var day = dayLabel(m.createdAt);
      if (day && day !== lastDay) {
        html += '<div class="chatbar-day"><span>' + esc(day) + '</span></div>';
        lastDay = day;
        prev = null;
      }
      var grouped = !!(prev && prev.senderId === m.senderId &&
        parseDate(m.createdAt) && parseDate(prev.createdAt) &&
        (parseDate(m.createdAt) - parseDate(prev.createdAt)) < 5 * 60 * 1000);
      html += winMsgHtml(win, m, grouped);
      prev = m;
    });
    win.els.messageList.innerHTML = html;
    win.els.olderBtn.hidden = !win.hasMore || !win.messages.length;
    if (scrollBottom || wasBottom) box.scrollTop = box.scrollHeight;
    else if (win.loadingOlder) box.scrollTop += box.scrollHeight - oldHeight;
    if (win.highlightId) {
      var target = win.els.messageList.querySelector('[data-msg="' + win.highlightId + '"]');
      if (target) target.scrollIntoView({ block: 'center' });
    }
  }

  /* ---------- Fenster-Aktionen ---------- */
  function findWinMsg(win, id) {
    return win.messages.filter(function (m) { return m.id === id; })[0] || null;
  }
  function clearReply(win) { win.replyTo = null; win.els.replyBar.hidden = true; }
  function clearImage(win) {
    win.imageFile = null;
    win.els.attachBar.hidden = true;
    win.els.imageInput.value = '';
  }
  function afterSend(win, data) {
    if (data && data.message) {
      var m = normMsg(data.message);
      if (m.id && !findWinMsg(win, m.id)) {
        win.messages.push(m);
        win.messages.sort(function (a, b) { return a.id - b.id; });
        renderWinMessages(win, true);
      }
    }
    loadWinMessages(win, win.token, false);
    loadBootstrap();
  }
  function sendWin(win) {
    if (!canWrite(win.conv)) {
      toast(win.conv.kind === 'room' && !win.conv.joined ? 'Tritt zuerst dem Raum bei.' : 'Hier kannst du gerade nicht schreiben.');
      return;
    }
    var text = win.els.input.value.trim();
    if (!text && !win.imageFile) return;
    var fd = new FormData();
    fd.append('conv', win.conv.conv);
    fd.append('body', text);
    if (win.replyTo) fd.append('reply_to', win.replyTo.id);
    if (win.imageFile) fd.append(win.imageFile.type.indexOf('image/') === 0 ? 'image' : 'file', win.imageFile);
    win.els.sendBtn.disabled = true;
    apiPost('send', fd).then(function (data) {
      win.els.input.value = '';
      autoGrow(win);
      clearReply(win);
      clearImage(win);
      afterSend(win, data);
    }).catch(function (err) { toast(err.message); })
      .then(function () { win.els.sendBtn.disabled = !canWrite(win.conv); });
  }
  function sendVoiceFile(win, file) {
    if (!canWrite(win.conv)) { toast('Hier kannst du gerade nicht schreiben.'); return; }
    var fd = new FormData();
    fd.append('conv', win.conv.conv);
    fd.append('body', win.els.input.value.trim());
    if (win.replyTo) fd.append('reply_to', win.replyTo.id);
    fd.append('voice', file, file.name || 'sprachnachricht.webm');
    toast('Sprachaufnahme wird gesendet …');
    apiPost('send', fd).then(function (data) {
      win.els.input.value = '';
      autoGrow(win);
      clearReply(win);
      toast('Sprachaufnahme gesendet. 🎙️');
      afterSend(win, data);
    }).catch(function (err) { toast(err.message); });
  }
  function autoGrow(win) {
    win.els.input.style.height = 'auto';
    win.els.input.style.height = Math.min(win.els.input.scrollHeight, 120) + 'px';
  }
  function convAction(win, action, fields, doneMsg) {
    return apiPost(action, fields).then(function () {
      if (doneMsg) toast(doneMsg);
      return loadBootstrap();
    }).catch(function (err) { toast(err.message); });
  }
  function joinRoom(win) {
    return convAction(win, 'join', { conv: win.conv.conv, room_id: win.conv.id }, 'Du bist dem Raum beigetreten. 🎉')
      .then(function () {
        var fresh = findConv(win.conv.conv);
        if (fresh) win.conv = fresh; else win.conv.joined = true;
        renderWinHead(win);
        loadWinMessages(win, win.token, false);
      });
  }
  function msgMenu(win, m) {
    var actions = [{ label: '↩️ Antworten', onClick: function () { startReply(win, m); } }];
    if (canEdit(win, m)) actions.push({ label: '✏️ Bearbeiten', onClick: function () { editMsg(win, m); } });
    if (canDelete(win, m)) actions.push({ label: '🗑️ Löschen', onClick: function () { deleteMsg(win, m); } });
    else if (m.mine && win.conv.kind === 'room') {
      actions.push({ label: 'ℹ️ Löschen im Raum nur durch Mod/Admin', onClick: function () {
        toast('Raum-Einträge löschen nur Moderatoren und Admins.');
      } });
    }
    if (!m.mine) actions.push({ label: '🚩 Melden', onClick: function () { reportMsg(win, m); } });
    if (win.conv.kind === 'room' && win.conv.canModerate) {
      var isPinned = win.conv.pinned && win.conv.pinned.id === m.id;
      actions.push({ label: isPinned ? '📌 Pin entfernen' : '📌 Anpinnen', onClick: function () {
        apiPost('pin', { message_id: m.id, pin: isPinned ? '0' : '1' })
          .then(function () { toast(isPinned ? 'Pin entfernt.' : 'Nachricht angepinnt.'); loadWinMessages(win, win.token, false); })
          .catch(function (err) { toast(err.message); });
      } });
    }
    actions.push({ label: 'Abbrechen' });
    showModal('Nachricht', '<p>' + esc(String(m.body || (m.image ? '📷 Bild' : m.voice ? '🎙️ Sprachaufnahme' : '')).slice(0, 200)) + '</p>', actions);
  }
  function editMsg(win, m) {
    showModal('Nachricht bearbeiten',
      '<textarea id="chatbarEditText" rows="4" maxlength="4000">' + esc(m.body) + '</textarea>' +
      '<p class="chatbar-status" style="padding:6px 0 0">Bearbeiten geht nur innerhalb von 15 Minuten.</p>',
      [{ label: 'Abbrechen' }, { label: 'Speichern', primary: true, onClick: function () {
        var text = (($('chatbarEditText') || {}).value || '').trim();
        if (!text) { toast('Der Text darf nicht leer sein.'); return; }
        apiPost('edit', { message_id: m.id, id: m.id, body: text })
          .then(function () { toast('Nachricht bearbeitet.'); loadWinMessages(win, win.token, false); })
          .catch(function (err) { toast(err.message); });
      } }]);
  }
  function deleteMsg(win, m) {
    showModal('Nachricht löschen?', '<p>Diese Nachricht wird für alle gelöscht. Das kann nicht rückgängig gemacht werden.</p>',
      [{ label: 'Abbrechen' }, { label: 'Löschen', primary: true, onClick: function () {
        apiPost('delete', { message_id: m.id, id: m.id })
          .then(function () { toast('Nachricht gelöscht.'); loadWinMessages(win, win.token, false); })
          .catch(function (err) { toast(err.message); });
      } }]);
  }
  var REPORT_CATEGORIES = [
    ['spam', 'Spam'], ['betrug', 'Betrug / Scam'], ['hassrede', 'Hassrede / Diskriminierung'],
    ['belaestigung', 'Belästigung / Mobbing'], ['gewalt', 'Gewalt'],
    ['nacktheit', 'Nacktheit / sexuelle Inhalte'], ['falschinfo', 'Falschinformationen'],
    ['urheberrecht', 'Urheberrechtsverletzung'], ['gefaehrlich', 'Gefährliche Inhalte / Selbstverletzung'],
    ['illegal', 'Illegale Inhalte'], ['sonstiges', 'Sonstiges']
  ];
  function reportReasonsHtml(name) {
    return '<div style="display:flex;flex-direction:column;max-height:42dvh;overflow-y:auto;margin:8px 0">' +
      REPORT_CATEGORIES.map(function (c) {
        return '<label style="display:flex;align-items:center;gap:10px;padding:10px 8px;min-height:44px;cursor:pointer">' +
          '<input type="radio" name="' + name + '" value="' + c[0] + '" style="width:20px;height:20px;flex:0 0 auto">' +
          '<span>' + c[1] + '</span></label>';
      }).join('') + '</div>';
  }
  function reportMsg(win, m) {
    showModal('Nachricht melden',
      '<p>Die Moderation schaut sich diese Nachricht an. Gemeldete Einträge kann der Autor nicht mehr löschen.</p>' +
      reportReasonsHtml('chatbarReportCategory') +
      '<textarea id="chatbarReportReason" rows="2" maxlength="500" placeholder="Details (optional, bei „Sonstiges“ nötig) …"></textarea>',
      [{ label: 'Abbrechen' }, { label: 'Melden', primary: true, keepOpen: true, onClick: function () {
        var reason = (($('chatbarReportReason') || {}).value || '').trim();
        var catEl = document.querySelector('input[name="chatbarReportCategory"]:checked');
        var category = catEl ? catEl.value : '';
        if (!category) { toast('Bitte einen Melde-Grund auswählen.'); return; }
        if (category === 'sonstiges' && reason.length < 5) { toast('Bitte bei „Sonstiges“ kurz beschreiben, was los ist.'); return; }
        apiPost('report', { message_id: m.id, id: m.id, reason: reason, category: category })
          .then(function () { closeModal(); toast('Danke — die Meldung ist bei der Moderation.'); })
          .catch(function (err) { toast(err.message); });
      } }]);
  }
  function startReply(win, m) {
    win.replyTo = m;
    win.els.replyName.textContent = m.senderName;
    win.els.replyText.textContent = String(m.body || (m.image ? '📷 Bild' : m.voice ? '🎙️ Sprachaufnahme' : '')).slice(0, 140);
    win.els.replyBar.hidden = false;
    win.els.input.focus();
  }

  /* ---------- Sprachnachricht: Tipp -> Browser fragt Mikrofon -> Aufnahme ---------- */
  var recorder = null, recChunks = [], recStream = null, recTimer = null,
      recSeconds = 0, recMime = '', recWin = null;
  function voiceFallback(win, reason) {
    showModal('🎤 Sprachnachricht',
      '<p>' + esc(reason) + '</p>' +
      '<p>So erlaubst du das Mikrofon: Browser-Menü (⋮) → Einstellungen → Website-Einstellungen → Mikrofon → diese Seite auf <strong>„Zulassen“</strong> stellen. Danach hier erneut versuchen.</p>' +
      '<p><button type="button" class="chat-voice-file-link" data-voice-file>Audiodatei stattdessen hochladen</button></p>',
      [{ label: 'Abbrechen' },
       { label: '🎤 Erneut versuchen', primary: true, onClick: function () { startRecording(win); } }]);
    var link = document.querySelector('[data-voice-file]');
    if (link) link.addEventListener('click', function () { win.els.audioInput.click(); });
  }
  function micClicked(win) {
    if (!canWrite(win.conv)) { toast('Hier kannst du gerade nicht schreiben.'); return; }
    if (recorder) { finishRecording(true); return; }
    startRecording(win);
  }
  function startRecording(win) {
    if (!window.isSecureContext) { voiceFallback(win, 'Aufnahmen gehen nur über eine sichere Verbindung (HTTPS).'); return; }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
      voiceFallback(win, 'Dein Browser unterstützt keine Mikrofon-Aufnahme.');
      return;
    }
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
      recWin = win;
      recStream = stream;
      recChunks = [];
      recMime = '';
      ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].forEach(function (t) {
        if (!recMime && window.MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t)) recMime = t;
      });
      try {
        recorder = recMime ? new MediaRecorder(stream, { mimeType: recMime }) : new MediaRecorder(stream);
      } catch (e) {
        stopStream();
        voiceFallback(win, 'Die Aufnahme konnte nicht gestartet werden.');
        return;
      }
      recorder.addEventListener('dataavailable', function (ev) {
        if (ev.data && ev.data.size) recChunks.push(ev.data);
      });
      recorder.start(250);
      recSeconds = 0;
      win.els.recordTime.textContent = '0:00';
      win.els.recordBar.hidden = false;
      recTimer = setInterval(function () {
        recSeconds++;
        win.els.recordTime.textContent = Math.floor(recSeconds / 60) + ':' +
          String(recSeconds % 60).padStart(2, '0');
        if (recSeconds >= 180) finishRecording(true);
      }, 1000);
    }).catch(function (err) {
      if (err && (err.name === 'NotAllowedError' || err.name === 'SecurityError')) {
        voiceFallback(win, 'Der Mikrofon-Zugriff wurde abgelehnt. Du kannst ihn in den Browser-Einstellungen für diese Seite wieder erlauben.');
      } else if (err && (err.name === 'NotFoundError' || err.name === 'OverconstrainedError')) {
        voiceFallback(win, 'Es wurde kein Mikrofon gefunden.');
      } else {
        voiceFallback(win, 'Das Mikrofon konnte nicht geöffnet werden' + (err && err.message ? ' (' + err.message + ')' : '') + '.');
      }
    });
  }
  function stopStream() {
    if (recStream) recStream.getTracks().forEach(function (t) { t.stop(); });
    recStream = null;
    if (recTimer) clearInterval(recTimer);
    recTimer = null;
    if (recWin) recWin.els.recordBar.hidden = true;
  }
  function finishRecording(send) {
    if (!recorder) { stopStream(); return; }
    var rec = recorder;
    var win = recWin;
    recorder = null;
    rec.addEventListener('stop', function () {
      stopStream();
      if (!send) { toast('Aufnahme verworfen.'); return; }
      if (!recChunks.length) { toast('Die Aufnahme war leer.'); return; }
      var type = rec.mimeType || recMime || 'audio/webm';
      var ext = type.indexOf('mp4') !== -1 ? 'm4a' : type.indexOf('ogg') !== -1 ? 'ogg' : 'webm';
      var blob = new Blob(recChunks, { type: type });
      if (win) sendVoiceFile(win, new File([blob], 'sprachnachricht.' + ext, { type: type }));
    });
    try { rec.stop(); } catch (e) { stopStream(); }
  }


  /* ---------- GIFs (Giphy über Server-Proxy) ---------- */
  function loadGifs(win, q) {
    var grid = win.els.gifGrid;
    grid.innerHTML = '<p class="chatbar-gif-state">GIFs werden geladen …</p>';
    apiGet('gifs', q ? { q: q } : {}).then(function (data) {
      if (!data.configured) {
        grid.innerHTML = '<p class="chatbar-gif-state">GIFs sind noch nicht eingerichtet. Du kannst eine GIF-Datei über den Anhang 📎 hochladen.</p>';
        return;
      }
      var list = asList(data.results);
      if (!list.length) {
        grid.innerHTML = '<p class="chatbar-gif-state">Keine GIFs gefunden. Versuch ein anderes Wort.</p>';
        return;
      }
      grid.innerHTML = list.map(function (g) {
        return '<button type="button" class="chatbar-gif-item" data-gif-url="' + esc(g.url) + '" title="' + esc(g.title || 'GIF') + '">' +
          '<img src="' + esc(g.preview || g.url) + '" alt="' + esc(g.title || 'GIF') + '" loading="lazy"></button>';
      }).join('');
      grid.querySelectorAll('[data-gif-url]').forEach(function (btn) {
        btn.addEventListener('click', function () { sendGif(win, btn.getAttribute('data-gif-url')); });
      });
    }).catch(function (err) {
      grid.innerHTML = '<p class="chatbar-gif-state">' + esc(err.message || 'GIFs konnten nicht geladen werden.') + '</p>';
    });
  }
  function sendGif(win, url) {
    if (!canWrite(win.conv)) { toast('Hier kannst du gerade nicht schreiben.'); return; }
    var fd = new FormData();
    fd.append('conv', win.conv.conv);
    fd.append('gif_url', url);
    if (win.replyTo) fd.append('reply_to', win.replyTo.id);
    win.els.gifPanel.hidden = true;
    apiPost('send', fd).then(function (data) {
      clearReply(win);
      afterSend(win, data);
    }).catch(function (err) { toast(err.message); });
  }
  function toggleGifPanel(win) {
    var panel = win.els.gifPanel;
    panel.hidden = !panel.hidden;
    if (!panel.hidden) {
      win.els.gifSearch.value = '';
      loadGifs(win, '');
      win.els.gifSearch.focus();
    }
  }

  function bindWindow(win) {
    var e = win.els;
    e.closeBtn.addEventListener('click', function () { closeWindow(win); });
    e.minBtn.addEventListener('click', function () {
      win.el.classList.toggle('minimized');
      if (!win.el.classList.contains('minimized')) {
        loadWinMessages(win, win.token, false);
        e.input.focus();
      }
    });
    e.joinBtn.addEventListener('click', function () { joinRoom(win); });
    e.menuBtn.addEventListener('click', function () {
      var c = win.conv;
      var items = [
        ['🔕 ' + (c.muted ? 'Stummschaltung aufheben' : 'Stumm schalten'), 'mute'],
        ['🗄️ ' + (c.archived ? 'Aus Archiv holen' : 'Archivieren'), 'archive']
      ];
      if (c.kind === 'user') items.push(['🙈 Chat ausblenden', 'hide']);
      if (c.kind === 'room' && c.joined) items.push(['🚪 Raum verlassen', 'leave']);
      if (c.kind === 'room' && !c.joined) items.push(['➕ Raum beitreten', 'join']);
      e.menu.innerHTML = items.map(function (i) {
        return '<button type="button" data-conv-act="' + i[1] + '"' +
          (i[1] === 'leave' || i[1] === 'hide' ? ' class="danger"' : '') + '>' + esc(i[0]) + '</button>';
      }).join('');
      e.menu.hidden = !e.menu.hidden;
    });
    e.menu.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-conv-act]');
      if (!b) return;
      var c = win.conv;
      var act = b.getAttribute('data-conv-act');
      e.menu.hidden = true;
      if (act === 'mute') convAction(win, 'mute_pref', { conv: c.conv, muted: c.muted ? 0 : 1 }, c.muted ? 'Stummschaltung aufgehoben.' : 'Chat stumm geschaltet. 🔕');
      else if (act === 'archive') convAction(win, 'archive', { conv: c.conv, archived: c.archived ? 0 : 1 }, c.archived ? 'Aus dem Archiv geholt.' : 'Chat archiviert. 🗄️');
      else if (act === 'join') joinRoom(win);
      else if (act === 'hide') {
        showModal('Chat ausblenden?', '<p>Der Chat verschwindet aus deiner Liste. Der Verlauf bleibt erhalten und taucht bei einer neuen Nachricht wieder auf.</p>',
          [{ label: 'Abbrechen' }, { label: 'Ausblenden', primary: true, onClick: function () {
            convAction(win, 'hide', { conv: c.conv }, 'Chat ausgeblendet.').then(function () { closeWindow(win); });
          } }]);
      } else if (act === 'leave') {
        showModal('Raum verlassen?', '<p>Du verlässt „' + esc(c.title) + '“. Öffentliche Räume kannst du später wieder betreten.</p>',
          [{ label: 'Abbrechen' }, { label: 'Verlassen', primary: true, onClick: function () {
            convAction(win, 'leave', { conv: c.conv, room_id: c.id }, 'Raum verlassen.').then(function () { closeWindow(win); });
          } }]);
      }
    });
    e.olderBtn.addEventListener('click', function () {
      if (!win.messages.length || win.loadingOlder) return;
      var token = win.token;
      win.loadingOlder = true;
      e.olderBtn.textContent = 'Wird geladen …';
      apiGet('messages', { conv: win.conv.conv, before: win.messages[0].id }).then(function (data) {
        if (token !== win.token) return;
        var msgs = asList(data.messages).map(normMsg).filter(function (m) { return m.id; });
        var known = {};
        win.messages.forEach(function (m) { known[m.id] = true; });
        win.messages = msgs.filter(function (m) { return !known[m.id]; })
          .concat(win.messages).sort(function (a, b) { return a.id - b.id; });
        win.hasMore = data.has_more !== undefined ? !!data.has_more : msgs.length >= 50;
        renderWinMessages(win, false);
      }).catch(function (err) { toast(err.message); })
        .then(function () {
          win.loadingOlder = false;
          e.olderBtn.textContent = 'Ältere Einträge laden';
        });
    });
    e.messageList.addEventListener('click', function (ev) {
      var reactBtn = ev.target.closest('[data-react]');
      if (reactBtn) {
        var rid = parseInt(reactBtn.getAttribute('data-msg-id'), 10);
        var emoji = reactBtn.getAttribute('data-react');
        apiPost('react', { message_id: rid, id: rid, emoji: emoji, reaction: emoji })
          .then(function () { loadWinMessages(win, win.token, false); })
          .catch(function (err) { toast(err.message); });
        return;
      }
      var btn = ev.target.closest('[data-act]');
      if (!btn) return;
      var m = findWinMsg(win, parseInt(btn.getAttribute('data-msg-id'), 10));
      if (!m) return;
      var act = btn.getAttribute('data-act');
      if (act === 'reply') startReply(win, m);
      else if (act === 'menu') msgMenu(win, m);
      else if (act === 'react') {
        var reactBar = e.messageList.querySelector('[data-react-bar="' + m.id + '"]');
        var wrap = btn.closest('.chatbar-msg');
        if (wrap) wrap.classList.add('actions-open');
        if (reactBar) reactBar.hidden = !reactBar.hidden;
      }
    });
    e.replyCancel.addEventListener('click', function () { clearReply(win); });
    e.attachRemove.addEventListener('click', function () { clearImage(win); });
    e.imageInput.addEventListener('change', function () {
      var file = this.files && this.files[0];
      if (!file) return;
      if (file.size > 20 * 1024 * 1024) { toast('Die Datei ist zu groß (max. 20 MB).'); this.value = ''; return; }
      win.imageFile = file;
      e.attachName.textContent = file.name;
      if (file.type.indexOf('image/') === 0) { e.attachPreview.src = URL.createObjectURL(file); e.attachPreview.hidden = false; }
      else { e.attachPreview.removeAttribute('src'); e.attachPreview.hidden = true; }
      e.attachBar.hidden = false;
      e.input.focus();
    });
    e.audioInput.addEventListener('change', function () {
      var file = this.files && this.files[0];
      this.value = '';
      if (!file) return;
      if (file.size > 20 * 1024 * 1024) { toast('Die Audiodatei ist zu groß (max. 20 MB).'); return; }
      sendVoiceFile(win, file);
    });
    e.micBtn.addEventListener('click', function () { micClicked(win); });
    e.gifBtn.addEventListener('click', function () { toggleGifPanel(win); });
    var gifTimer = null;
    e.gifSearch.addEventListener('input', function () {
      clearTimeout(gifTimer);
      var q = e.gifSearch.value.trim();
      gifTimer = setTimeout(function () { loadGifs(win, q); }, 450);
    });
    e.recordCancel.addEventListener('click', function () { finishRecording(false); });
    e.recordSend.addEventListener('click', function () { finishRecording(true); });
    e.composer.addEventListener('submit', function (ev) {
      ev.preventDefault();
      sendWin(win);
    });
    e.input.addEventListener('input', function () {
      autoGrow(win);
      if (!e.input.value.trim()) return;
      var now = Date.now();
      if (now - win.typingAt < 2500) return;
      win.typingAt = now;
      apiPost('typing', { conv: win.conv.conv }).catch(function () { /* still */ });
    });
    e.input.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' && !ev.shiftKey) {
        ev.preventDefault();
        sendWin(win);
      }
    });
    e.emojiPanel.innerHTML = EMOJIS.map(function (em) {
      return '<button type="button" data-emoji="' + em + '" aria-label="Emoji ' + em + '">' + em + '</button>';
    }).join('');
    e.emojiBtn.addEventListener('click', function () {
      e.emojiPanel.hidden = !e.emojiPanel.hidden;
    });
    e.emojiPanel.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-emoji]');
      if (!b) return;
      var pos = e.input.selectionStart || e.input.value.length;
      e.input.value = e.input.value.slice(0, pos) + b.getAttribute('data-emoji') + e.input.value.slice(pos);
      e.input.focus();
      autoGrow(win);
    });
    win.el.addEventListener('click', function (ev) {
      if (!ev.target.closest('.chatbar-emoji-wrap')) e.emojiPanel.hidden = true;
      if (!ev.target.closest('[data-w="menuBtn"]') && !ev.target.closest('[data-w="menu"]')) e.menu.hidden = true;
    });
  }

  /* ---------- Polling + Start ---------- */
  setInterval(function () {
    if (document.hidden) return;
    Object.keys(state.windows).forEach(function (key) {
      var win = state.windows[key];
      if (!win.el.classList.contains('minimized')) loadWinMessages(win, win.token, false);
    });
  }, 3000);
  setInterval(function () {
    if (document.hidden) return;
    loadBootstrap();
    loadBadges();
  }, 10000);
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) return;
    loadBootstrap();
    Object.keys(state.windows).forEach(function (key) {
      loadWinMessages(state.windows[key], state.windows[key].token, false);
    });
  });
  loadBootstrap();
  loadBadges();
})();
