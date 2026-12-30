/* v8.1: Chat-Seite — Räume + private Chats, synchron zur Chat-Leiste
   über dieselbe API (chat-api.php). Unterhaltungs-Wechsel leert die
   Liste, zeigt einen Lade-Spinner und verwirft verspätete Antworten
   des alten Chats über ein Request-Token (plus AbortController) —
   der alte „Einträge aus dem vorherigen Chat“-Fehler ist damit
   ausgeschlossen. Polling: offene Unterhaltung 3 s, Liste/Badges 10 s. */
(function () {
  'use strict';
  var app = document.getElementById('chatApp');
  if (!app) return;
  var CSRF = app.getAttribute('data-csrf') || '';
  var ME = parseInt(app.getAttribute('data-me') || '0', 10);
  var ME_NAME = app.getAttribute('data-me-name') || '';
  var INITIAL = app.getAttribute('data-initial') || '';
  var EMOJIS = ['😀','😂','🤣','😊','😍','😎','🤔','😅','😴','🤯','🥳','😭','😡','👍','👎','👏','🙏','💪','🔥','❤️','💯','🎉','🎮','🏆','⚽','🍕','☕','🚀','⭐','💡','✅','❌','👀','🙌','🤝','💬','📸','🎵','🌙','☀️','🐱','🐶','🦊','🐼','🍀','💎','🛡️','⚔️','🎯','🧠','👑','💥','🌈','🍔','🍺','🎁','📌','🔔','⏰','📅','💻','📱','🎧','🕹️'];
  var REACTIONS = ['❤️','👍','😂','😮','😢','🔥','🎉'];
  /* v11.0.0: Sticker-Pakete kommen aus includes/v11_chat.php (data-stickers),
     gesendet wird der Textcode :code:. */
  var STICKER_PACKS = {};
  try { STICKER_PACKS = JSON.parse(app.getAttribute('data-stickers') || '{}') || {}; } catch (e) { STICKER_PACKS = {}; }
  var STICKER_MAP = {};
  Object.keys(STICKER_PACKS).forEach(function (pack) {
    Object.keys(STICKER_PACKS[pack] || {}).forEach(function (code) {
      var pair = STICKER_PACKS[pack][code];
      STICKER_MAP[code] = Array.isArray(pair) ? pair[0] : pair;
    });
  });
  function renderStickers(html, big) {
    if (!Object.keys(STICKER_MAP).length || html.indexOf(':') === -1) return html;
    return html.split(/(<[^>]+>)/g).map(function (part) {
      if (part.charAt(0) === '<') return part;
      return part.replace(/:([a-z0-9_]+):/g, function (whole, code) {
        if (!STICKER_MAP[code]) return whole;
        return '<span class="chat-sticker' + (big ? ' chat-sticker-big' : '') + '" title=":' + code + ':">' + STICKER_MAP[code] + '</span>';
      });
    }).join('');
  }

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
    var old = document.querySelector('.chat-toast');
    if (old) old.remove();
    var el = document.createElement('div');
    el.className = 'chat-toast';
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
    return '<span class="chat-avatar">' + inner + (online ? '<span class="chat-online-dot"></span>' : '') + '</span>';
  }
  function bodyHtml(text, serverHtml, stickerOnly) {
    var html = serverHtml || esc(text).replace(/@([\p{L}\p{N}_.\-]{2,32})/gu, '<span class="chat-mention">@$1</span>');
    return renderStickers(html, !!stickerOnly);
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
        if (!res.ok || data.ok === false) {
          throw new Error(data.error || ('Fehler (' + res.status + ')'));
        }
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
    var title = c.title || c.name || c.display_name || partner.display_name || partner.username || c.username || (kind === 'room' ? 'Raum' : 'Chat');
    return {
      conv: key, kind: kind, id: parseInt(key.split(':')[1], 10),
      title: title,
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
      id: parseInt(m.id, 10),
      conv: m.conv || '',
      senderId: sid,
      senderName: sender.display_name || sender.username || m.sender_name || m.display_name || m.username || 'Mitglied',
      senderUsername: sender.username || m.username || '',
      senderAvatar: sender.avatar_url || m.avatar_url || '',
      senderRole: sender.role || m.role || '',
      senderDeco: String(sender.avatar_decoration || '').replace(/[^a-z0-9-]/g, ''),
      senderNameplate: String(sender.nameplate || '').replace(/[^a-z0-9-]/g, ''),
      source: m.source || 'web',
      body: m.body != null ? m.body : (m.message != null ? m.message : (m.text || '')),
      bodyHtml: m.body_html || '',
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
      read: !!(m.read || m.seen || m.is_read),
      poll: m.poll || null,
      bookmarked: !!m.bookmarked,
      threadCount: parseInt(m.thread_count || 0, 10) || 0,
      linkPreview: m.link_preview || null,
      stickerOnly: !!m.sticker_only,
      convName: m.conv_name || ''
    };
  }
  function normMember(m) {
    return {
      id: parseInt(m.id || m.member_id, 10),
      username: m.username || '',
      name: m.display_name || m.username || 'Mitglied',
      avatar: m.avatar_url || m.avatar || '',
      role: m.role || '',
      online: !!m.online
    };
  }

  /* ---------- Zustand ---------- */
  var state = {
    convs: [], publicRooms: [], online: [], meInfo: {},
    current: null, messages: [], readUpTo: 0, typing: [],
    token: 0, abort: null, membersToken: 0,
    replyTo: null, imageFile: null, searchTab: 'chats', searchQ: '',
    members: [], highlightId: 0, hasMore: false, loadingOlder: false,
    unreadNew: 0, seenReminders: {}
  };
  var els = {
    listStatus: $('chatListStatus'), roomList: $('chatRoomList'), privateList: $('chatPrivateList'),
    publicList: $('chatPublicList'), archivedList: $('chatArchivedList'),
    roomsTitle: $('chatRoomsTitle'), privateTitle: $('chatPrivateTitle'),
    publicTitle: $('chatPublicTitle'), archivedTitle: $('chatArchivedTitle'),
    convWrap: $('chatConvWrap'), searchResults: $('chatSearchResults'),
    search: $('chatSearch'), searchTabs: $('chatSearchTabs'), totalBadge: $('chatTotalBadge'),
    placeholder: $('chatPlaceholder'), conv: $('chatConv'),
    convAvatar: $('chatConvAvatar'), convTitle: $('chatConvTitle'), convSub: $('chatConvSub'),
    joinBanner: $('chatJoinBanner'), lockedBanner: $('chatLockedBanner'),
    messagesBox: $('chatMessages'), messageList: $('chatMessageList'),
    loading: $('chatLoading'), olderBtn: $('chatOlderBtn'), typing: $('chatTyping'),
    input: $('chatInput'), composer: $('chatComposer'), sendBtn: $('chatSendBtn'),
    replyBar: $('chatReplyBar'), replyName: $('chatReplyName'), replyText: $('chatReplyText'),
    attachBar: $('chatAttachBar'), attachPreview: $('chatAttachPreview'), attachName: $('chatAttachName'),
    recordBar: $('chatRecordBar'), recordTime: $('chatRecordTime'),
    emojiPanel: $('chatEmojiPanel'), convMenu: $('chatConvMenu'),
    membersPane: $('chatMembersPane'), memberList: $('chatMemberList'),
    membersStatus: $('chatMembersStatus'), memberSearch: $('chatMemberSearch'),
    membersTitle: $('chatMembersTitle'), unreadJump: $('chatUnreadJump')
  };
  /* v11.0.0: fällige Erinnerungen als Toast (genau einmal je ID). */
  function showRemindersDue(list) {
    asList(list).forEach(function (r) {
      if (!r || !r.id || state.seenReminders[r.id]) return;
      state.seenReminders[r.id] = true;
      toast(r.text || '⏰ Erinnerung an eine Nachricht.');
    });
  }

  /* ---------- Modal ---------- */
  function showModal(title, bodyHtml, actions) {
    $('chatModalTitle').textContent = title;
    $('chatModalBody').innerHTML = bodyHtml;
    var box = $('chatModalActions');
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
    $('chatModalBackdrop').hidden = false;
    var first = box.querySelector('button');
    if (first) first.focus();
  }
  function closeModal() { $('chatModalBackdrop').hidden = true; }
  $('chatModalBackdrop').addEventListener('click', function (ev) {
    if (ev.target === this) closeModal();
  });

  /* ---------- Liste ---------- */
  function findConv(key) {
    return state.convs.concat(state.publicRooms).filter(function (c) { return c.conv === key; })[0] || null;
  }
  function convItemHtml(c) {
    var preview = c.lastBody ? (c.lastMine ? 'Du: ' : '') + c.lastBody
      : (c.kind === 'room'
        ? (c.subtitle || (c.memberCount ? c.memberCount + ' Mitglieder' : 'Raum'))
        : (c.online ? '🟢 Online' : 'Privater Chat'));
    var badges = '';
    if (c.mentions > 0) badges += '<span class="chat-mention-badge" title="Erwähnungen">@' + c.mentions + '</span>';
    if (c.unread > 0) badges += '<span class="chat-badge">' + c.unread + '</span>';
    var flags = (c.muted ? ' 🔕' : '') + (c.locked ? ' 🔒' : '');
    return '<li><button type="button" class="chat-item' +
      (state.current && state.current.conv === c.conv ? ' active' : '') +
      (c.archived ? ' archived' : '') + '" data-conv="' + esc(c.conv) + '">' +
      avatarHtml(c.avatar, c.title, c.kind === 'room' ? c.icon : '', c.online) +
      '<span class="chat-item-main"><span class="chat-item-top">' +
      '<span class="chat-item-title">' + esc(c.title) + flags + '</span>' +
      '<span class="chat-item-time">' + esc(fmtListTime(c.lastAt)) + '</span></span>' +
      '<span class="chat-item-preview">' + esc(preview) + '</span></span>' +
      (badges ? '<span class="chat-item-badges">' + badges + '</span>' : '') +
      '</button></li>';
  }
  function renderList() {
    var q = state.searchTab === 'chats' ? state.searchQ.toLowerCase() : '';
    function match(c) {
      return !q || c.title.toLowerCase().indexOf(q) !== -1 ||
        c.username.toLowerCase().indexOf(q) !== -1 ||
        String(c.lastBody).toLowerCase().indexOf(q) !== -1;
    }
    var rooms = state.convs.filter(function (c) { return c.kind === 'room' && !c.archived && match(c); });
    var privates = state.convs.filter(function (c) { return c.kind === 'user' && !c.archived && match(c); });
    var archived = state.convs.filter(function (c) { return c.archived && match(c); });
    var joinedKeys = {};
    state.convs.forEach(function (c) { joinedKeys[c.conv] = true; });
    var pub = state.publicRooms.filter(function (c) { return !joinedKeys[c.conv] && match(c); });
    els.roomList.innerHTML = rooms.map(convItemHtml).join('');
    els.privateList.innerHTML = privates.map(convItemHtml).join('');
    els.archivedList.innerHTML = archived.map(convItemHtml).join('');
    els.publicList.innerHTML = pub.map(function (c) {
      return '<li><button type="button" class="chat-item" data-conv="' + esc(c.conv) + '">' +
        avatarHtml(c.avatar, c.title, c.icon, false) +
        '<span class="chat-item-main"><span class="chat-item-top"><span class="chat-item-title">' +
        esc(c.title) + (c.locked ? ' 🔒' : '') + '</span></span>' +
        '<span class="chat-item-preview">' + esc(c.subtitle || (c.memberCount ? c.memberCount + ' Mitglieder' : 'Öffentlicher Raum')) + '</span></span>' +
        '<span class="btn btn-small chat-join-btn" data-join="' + esc(c.conv) + '">Beitreten</span></button></li>';
    }).join('');
    els.roomsTitle.hidden = rooms.length === 0;
    els.privateTitle.hidden = privates.length === 0;
    els.archivedTitle.hidden = archived.length === 0;
    els.publicTitle.hidden = pub.length === 0;
    if (!rooms.length && !privates.length && !pub.length && !archived.length) {
      els.listStatus.textContent = q ? 'Kein Chat gefunden.' :
        'Noch keine Chats — tritt einem öffentlichen Raum bei oder starte einen privaten Chat über ✉️.';
    } else {
      els.listStatus.textContent = '';
    }
    var total = state.convs.reduce(function (s, c) { return s + c.unread; }, 0);
    var mentions = state.convs.reduce(function (s, c) { return s + c.mentions; }, 0);
    els.totalBadge.hidden = total === 0;
    els.totalBadge.textContent = total > 0 ? total + (mentions ? ' · @' + mentions : '') : '';
    document.title = (total > 0 ? '(' + total + ') ' : '') + 'Chat | rusher2510';
  }
  function applyBootstrap(data) {
    if (data.me) state.meInfo = data.me;
    if (data.reminders_due) showRemindersDue(data.reminders_due);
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
    state.online = online.map(normMember).filter(function (m) { return m.id && m.id !== ME; });
    // Offene Unterhaltung mit frischen Daten abgleichen (Titel, Sperre …).
    if (state.current) {
      var fresh = findConv(state.current.conv);
      if (fresh) { state.current = fresh; renderConvHead(); }
    }
    renderList();
  }
  function loadBootstrap() {
    return apiGet('bootstrap').then(applyBootstrap).catch(function (err) {
      els.listStatus.textContent = 'Chats konnten nicht geladen werden: ' + err.message;
    });
  }

  /* ---------- Unterhaltung öffnen / wechseln ---------- */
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
  function renderConvHead() {
    var c = state.current;
    if (!c) return;
    els.convTitle.textContent = c.title;
    els.convAvatar.innerHTML = c.avatar
      ? '<img src="' + esc(c.avatar) + '" alt="">'
      : esc(c.kind === 'room' ? (c.icon || '💬') : initials(c.title));
    var sub = '';
    if (state.typing.length) {
      sub = state.typing.map(function (t) { return t.name; }).join(', ') + ' schreibt …';
    } else if (c.kind === 'room') {
      sub = (c.memberCount ? c.memberCount + ' Mitglieder' : 'Raum') +
        (c.slowmode ? ' · 🐌 Slowmode ' + c.slowmode + ' s' + (c.slowWait ? ' (noch ' + c.slowWait + ' s warten)' : '') : '') +
        (c.locked ? ' · 🔒 gesperrt' : '') + (c.muted ? ' · 🔕 stumm' : '');
    } else {
      sub = c.online ? '🟢 Online' : (c.username ? '@' + c.username : 'Privater Chat');
    }
    els.convSub.textContent = sub;
    els.joinBanner.hidden = !(c.kind === 'room' && !c.joined);
    els.lockedBanner.hidden = !(c.locked && !canWrite(c) && c.joined);
    var writable = canWrite(c);
    els.input.disabled = !writable;
    els.sendBtn.disabled = !writable;
    els.input.placeholder = !c.joined && c.kind === 'room'
      ? 'Tritt dem Raum bei, um zu schreiben …'
      : (writable ? 'Nachricht schreiben … (@Name erwähnt ein Mitglied)' : 'Hier kannst du gerade nicht schreiben.');
  }
  function openConv(key, opts) {
    opts = opts || {};
    var conv = findConv(key) || placeholderConv(key, opts.title, opts.avatar, opts.username);
    // Wechsel: Token erhöhen + laufende Anfrage abbrechen, Liste leeren,
    // Lade-Spinner zeigen — Antworten des alten Chats werden verworfen.
    state.token++;
    var token = state.token;
    if (state.abort) state.abort.abort();
    state.abort = window.AbortController ? new AbortController() : null;
    state.current = conv;
    state.messages = [];
    state.readUpTo = 0;
    state.typing = [];
    state.hasMore = false;
    state.unreadNew = 0;
    if (els.unreadJump) els.unreadJump.hidden = true;
    state.highlightId = opts.highlightId || 0;
    clearReply();
    clearImage();
    els.messageList.innerHTML = '';
    els.olderBtn.hidden = true;
    els.loading.hidden = false;
    els.typing.textContent = '';
    els.placeholder.hidden = true;
    els.conv.hidden = false;
    app.classList.add('show-conv');
    renderConvHead();
    renderList();
    try {
      history.replaceState(null, '', 'chat.php?chat=' + encodeURIComponent(key));
    } catch (e) { /* egal */ }
    loadMessages(token, true);
    if (app.classList.contains('show-members')) loadMembers();
  }
  function closeConvMobile() {
    app.classList.remove('show-conv');
  }
  function applyConvInfo(data) {
    var info = data.conv_info || data.conversation || data.room || data.partner || null;
    if (!info || !state.current) return;
    if (info.room && typeof info.room === 'object') {
      var roomInfo = info.room;
      info = Object.assign({}, roomInfo, info);
      delete info.room;
      if (!info.name && roomInfo.name) info.name = roomInfo.name;
      if (!info.member_count && roomInfo.member_count) info.member_count = roomInfo.member_count;
    }
    var n = normConv(info, state.current.joined);
    if (n && n.conv === state.current.conv) {
      // Platzhalter-Titel/-Avatar durch echte Daten ersetzen.
      Object.keys(n).forEach(function (k) {
        if (n[k] !== '' && n[k] !== 0 && n[k] !== false && n[k] !== null) state.current[k] = n[k];
      });
      if (info.joined !== undefined || info.is_member !== undefined) state.current.joined = n.joined;
      if (info.slowmode_seconds !== undefined) state.current.slowmode = parseInt(info.slowmode_seconds, 10) || 0;
      state.current.slowWait = parseInt(info.slowmode_wait || 0, 10) || 0;
      state.current.pinned = info.pinned || null; state.current.canModerate = !!info.can_moderate;
      renderConvHead();
    } else if (info.display_name || info.username) {
      state.current.title = info.display_name || info.username;
      state.current.username = info.username || state.current.username;
      state.current.avatar = info.avatar_url || state.current.avatar;
      state.current.online = !!info.online;
      renderConvHead();
    }
  }
  function loadMessages(token, initial) {
    var conv = state.current;
    if (!conv) return Promise.resolve();
    var signal = state.abort ? state.abort.signal : undefined;
    return apiGet('messages', { conv: conv.conv }, signal).then(function (data) {
      if (token !== state.token || !state.current || state.current.conv !== conv.conv) return; // veraltet
      if (data.reminders_due) showRemindersDue(data.reminders_due);
      var prevMaxId = state.messages.length ? state.messages[state.messages.length - 1].id : 0;
      var box = els.messagesBox;
      var wasNearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 160;
      applyConvInfo(data);
      var msgs = asList(data.messages || data.items).map(normMsg).filter(function (m) { return m.id; });
      // Ältere, bereits geladene Einträge behalten, Rest frisch mergen
      // (so kommen auch Reaktionen/Bearbeitungen/Löschungen an).
      var freshIds = {};
      msgs.forEach(function (m) { freshIds[m.id] = true; });
      var minFresh = msgs.length ? Math.min.apply(null, msgs.map(function (m) { return m.id; })) : Infinity;
      var older = state.messages.filter(function (m) { return m.id < minFresh && !freshIds[m.id]; });
      state.messages = older.concat(msgs).sort(function (a, b) { return a.id - b.id; });
      state.hasMore = data.has_more !== undefined ? !!data.has_more : msgs.length >= 50;
      state.readUpTo = parseInt(data.read_up_to || data.partner_last_read_id || data.last_read_id || state.readUpTo || 0, 10) || 0;
      setTyping(data.typing || []);
      els.loading.hidden = true;
      renderMessages(initial);
      /* v11.0.0: Ungelesen-Sprung — neue Nachrichten, während man oben liest. */
      if (!initial && prevMaxId && !wasNearBottom) {
        var fresh = state.messages.filter(function (m) { return m.id > prevMaxId && !m.mine; }).length;
        if (fresh > 0) {
          state.unreadNew += fresh;
          els.unreadJump.textContent = '↓ ' + state.unreadNew + (state.unreadNew === 1 ? ' neue Nachricht' : ' neue Nachrichten');
          els.unreadJump.hidden = false;
        }
      } else if (wasNearBottom || initial) {
        state.unreadNew = 0;
        els.unreadJump.hidden = true;
      }
      markRead();
    }).catch(function (err) {
      if (token !== state.token || (err && err.name === 'AbortError')) return;
      els.loading.hidden = true;
      if (initial) {
        els.messageList.innerHTML = '<p class="chat-empty">Verlauf konnte nicht geladen werden: ' + esc(err.message) + '</p>';
      }
    });
  }
  function setTyping(list) {
    state.typing = asList(list).map(function (t) {
      if (typeof t === 'string') return { id: 0, name: t };
      return { id: parseInt(t.id || t.member_id || 0, 10), name: t.display_name || t.username || 'Jemand' };
    }).filter(function (t) { return t.id !== ME; });
    els.typing.textContent = state.typing.length
      ? state.typing.map(function (t) { return t.name; }).join(', ') + ' schreibt …' : '';
    renderConvHead();
  }
  var lastReadSent = {};
  function markRead() {
    var c = state.current;
    if (!c || !state.messages.length) return;
    var lastId = state.messages[state.messages.length - 1].id;
    if (lastReadSent[c.conv] === lastId) return;
    lastReadSent[c.conv] = lastId;
    apiPost('read', { conv: c.conv, message_id: lastId }).then(function () {
      c.unread = 0; c.mentions = 0; renderList();
    }).catch(function () { /* still */ });
  }

  /* ---------- Verlauf rendern ---------- */
  function canEdit(m) {
    if (m.canEdit !== undefined && m.canEdit !== null) return !!m.canEdit;
    if (!m.mine || m.deleted) return false;
    var d = parseDate(m.createdAt);
    return d ? (Date.now() - d.getTime() < 15 * 60 * 1000) : true;
  }
  function canDelete(m) {
    if (m.canDelete !== undefined && m.canDelete !== null) return !!m.canDelete;
    if (m.deleted) return false;
    if (m.mine && m.reported) return false; // gemeldet = für Autor gesperrt
    if (state.current && state.current.kind === 'user') return m.mine;
    // Raum: nur Mod/Admin (bzw. Raum-Moderator/Besitzer).
    return !!(state.meInfo.is_admin || state.meInfo.is_mod ||
      (state.current && (state.current.myRole === 'moderator' || state.current.myRole === 'owner')));
  }
  /* v11.0.0: Umfrage-Karte (Abstimmen per Klick auf eine Option). */
  function pollHtml(m) {
    var poll = m.poll;
    if (!poll) return '';
    var html = '<div class="chat-poll" data-poll="' + poll.id + '">' +
      '<p class="chat-poll-question">📊 ' + esc(poll.question) + '</p>';
    (poll.options || []).forEach(function (o) {
      html += '<button type="button" class="chat-poll-option' + (o.mine ? ' mine' : '') + '"' +
        ' data-poll-vote="' + poll.id + '" data-option="' + o.id + '"' + (poll.ended ? ' disabled' : '') + '>' +
        '<span class="chat-poll-bar" style="width:' + (parseInt(o.percent, 10) || 0) + '%"></span>' +
        '<span class="chat-poll-label">' + (o.mine ? '✓ ' : '') + esc(o.label) + '</span>' +
        '<span class="chat-poll-count">' + (parseInt(o.votes, 10) || 0) + ' · ' + (parseInt(o.percent, 10) || 0) + '%</span>' +
        '</button>';
    });
    html += '<p class="chat-poll-meta">' + (parseInt(poll.total_votes, 10) || 0) + ' Stimmen' +
      (poll.ended ? ' · beendet' : (poll.ends_at ? ' · endet ' + esc(fmtListTime(poll.ends_at)) + ' ' + esc(fmtTime(poll.ends_at)) + ' Uhr' : '')) +
      (poll.my_vote && !poll.ended ? ' · Tippen ändert deine Stimme' : '') + '</p></div>';
    return html;
  }
  /* v11.0.0: Sichere Link-Vorschau (Allowlist, Server ruft nichts ab). */
  function linkPreviewHtml(m) {
    var lp = m.linkPreview;
    if (!lp || !lp.url) return '';
    return '<a class="chat-link-preview" href="' + esc(lp.url) + '" target="_blank" rel="noopener noreferrer">' +
      (lp.thumbnail ? '<img src="' + esc(lp.thumbnail) + '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '') +
      '<span class="chat-link-preview-main"><strong>' + esc(lp.icon || '🔗') + ' ' + esc(lp.title || lp.provider || 'Link') + '</strong>' +
      '<small>' + esc(lp.subtitle || '') + '</small></span></a>';
  }
  function msgHtml(m, grouped) {
    var isRoom = state.current && state.current.kind === 'room';
    var html = '<div class="chat-msg' + (m.mine ? ' mine' : '') + (grouped ? ' grouped' : '') +
      (m.mentionsMe && !m.mine ? ' mentions-me' : '') +
      (state.highlightId === m.id ? ' highlight' : '') + '" data-msg="' + m.id + '">';
    html += '<span class="chat-msg-avatar avatar-deco-wrap">' +
      (m.senderAvatar ? '<img src="' + esc(m.senderAvatar) + '" alt="">' : esc(initials(m.senderName))) +
      (m.senderDeco ? '<span class="avatar-decoration avatar-decoration-' + m.senderDeco + '" aria-hidden="true"></span>' : '') + '</span>';
    html += '<div class="chat-bubble-wrap">';
    if (!m.mine && isRoom && !grouped) {
      html += '<p class="chat-msg-name">' + (m.senderNameplate ? '<span class="nameplate nameplate-' + m.senderNameplate + '">' + esc(m.senderName) + '</span>' : esc(m.senderName)) +
        (m.senderRole && m.senderRole !== 'member' && m.source === 'web' ? ' <span class="chat-role">· ' + esc(m.senderRole === 'owner' ? 'Besitzer' : m.senderRole === 'moderator' ? 'Moderator' : m.senderRole) + '</span>' : '') +
        (m.source === 'discord' ? ' <span class="chat-role">· Discord</span>' : m.source === 'telegram' ? ' <span class="chat-role">· Telegram</span>' : '') + '</p>';
    }
    html += '<div class="chat-bubble' + (m.voice && !m.deleted ? ' chat-bubble-voice' : '') + '">';
    if (m.deleted) {
      html += '<span class="chat-deleted">🚫 Diese Nachricht wurde gelöscht.</span>';
    } else {
      if (m.reply && (m.reply.body || m.reply.name)) {
        html += '<div class="chat-quote"><strong>' + esc(m.reply.name || 'Antwort') + '</strong><br>' +
          esc(String(m.reply.body).slice(0, 160)) + '</div>';
      }
      if (m.image) { var isGif = /\.gif(\?|$)/i.test(m.image); html += '<a class="chat-msg-media" href="' + esc(m.image) + '" target="_blank" rel="noopener"><img class="chat-msg-image' + (isGif ? ' is-gif' : '') + '" src="' + esc(m.image) + '" alt="' + (isGif ? 'GIF' : 'Bild') + '" loading="lazy">' + (isGif ? '<span class="chat-gif-badge">GIF</span>' : '') + '</a>'; }
      if (m.voice) html += '<span class="chat-voice"><span class="chat-voice-label">🎤 Sprachnachricht</span><audio controls preload="metadata" src="' + esc(m.voice) + '"></audio></span>';
      if (m.file) html += '<a class="chat-file-card" href="' + esc(m.file) + '" download="' + esc(m.fileName || 'Datei') + '"><span>📎</span><span><strong>' + esc(m.fileName || 'Datei') + '</strong><br><small>' + esc(fmtSize(m.fileSize)) + ' · Herunterladen</small></span></a>';
      if (m.body) html += bodyHtml(m.body, m.bodyHtml, m.stickerOnly);
      html += pollHtml(m);
      html += linkPreviewHtml(m);
      html += '<div class="chat-meta">' + (m.bookmarked ? '<span title="Gespeichert">🔖</span>' : '') +
        '<span>' + esc(fmtTime(m.createdAt)) + '</span>' +
        (m.edited ? '<span>(bearbeitet)</span>' : '');
      if (m.mine && state.current && state.current.kind === 'user') {
        var seen = m.read || (state.readUpTo && m.id <= state.readUpTo);
        html += '<span class="chat-read" title="' + (seen ? 'Gelesen' : 'Gesendet') + '">' + (seen ? '✓✓ gelesen' : '✓') + '</span>';
      }
      html += '</div>';
    }
    html += '</div>';
    if (!m.deleted && m.threadCount > 0) {
      html += '<button type="button" class="chat-thread-btn" data-act="thread" data-msg-id="' + m.id + '">🧵 ' +
        m.threadCount + (m.threadCount === 1 ? ' Antwort' : ' Antworten') + ' · Thread ansehen</button>';
    }
    if (!m.deleted && m.reactions.length) {
      html += '<div class="chat-reactions">' + m.reactions.map(function (r) {
        return '<button type="button" class="chat-reaction' + (r.mine ? ' mine' : '') +
          '" data-react="' + esc(r.emoji) + '" data-msg-id="' + m.id + '" title="Reaktion umschalten">' +
          esc(r.emoji) + ' ' + (parseInt(r.count, 10) || 1) + '</button>';
      }).join('') + '</div>';
    }
    html += '<div class="chat-react-bar" hidden data-react-bar="' + m.id + '">' +
      REACTIONS.map(function (e) {
        return '<button type="button" data-react="' + e + '" data-msg-id="' + m.id + '" aria-label="Mit ' + e + ' reagieren">' + e + '</button>';
      }).join('') + '</div>';
    html += '</div>';
    if (!m.deleted) {
      html += '<div class="chat-msg-actions">' +
        '<button type="button" data-act="react" data-msg-id="' + m.id + '" title="Reagieren" aria-label="Reagieren">😊</button>' +
        '<button type="button" data-act="reply" data-msg-id="' + m.id + '" title="Antworten" aria-label="Antworten">↩️</button>' +
        '<button type="button" data-act="menu" data-msg-id="' + m.id + '" title="Mehr" aria-label="Mehr Aktionen">⋯</button>' +
        '</div>';
    }
    return html + '</div>';
  }
  function renderMessages(scrollBottom) {
    var box = els.messagesBox;
    var wasBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 120;
    var oldHeight = box.scrollHeight;
    var html = '';
    var lastDay = '';
    var prev = null;
    if (state.current && state.current.pinned) {
      var pin = state.current.pinned;
      var pinBody = pin.body || (pin.image_url ? '📷 Bild' : pin.voice_url ? '🎤 Sprachnachricht' : '');
      html += '<div class="chat-pinned">📌 <strong>Angepinnt:</strong> ' + esc(pinBody.slice(0, 200)) +
        (state.current.canModerate ? ' <button type="button" data-unpin="' + pin.id + '">Pin entfernen</button>' : '') + '</div>';
    }
    if (!state.messages.length) {
      html = '<p class="chat-empty">Noch keine Einträge hier — schreib die erste Nachricht! 💬</p>';
    }
    state.messages.forEach(function (m) {
      var day = dayLabel(m.createdAt);
      if (day && day !== lastDay) {
        html += '<div class="chat-day"><span>' + esc(day) + '</span></div>';
        lastDay = day;
        prev = null;
      }
      var grouped = !!(prev && prev.senderId === m.senderId &&
        parseDate(m.createdAt) && parseDate(prev.createdAt) &&
        (parseDate(m.createdAt) - parseDate(prev.createdAt)) < 5 * 60 * 1000);
      html += msgHtml(m, grouped);
      prev = m;
    });
    els.messageList.innerHTML = html;
    els.olderBtn.hidden = !state.hasMore || !state.messages.length;
    if (scrollBottom || wasBottom) {
      box.scrollTop = box.scrollHeight;
    } else if (state.loadingOlder) {
      box.scrollTop += box.scrollHeight - oldHeight;
    }
    if (state.highlightId) {
      var target = els.messageList.querySelector('[data-msg="' + state.highlightId + '"]');
      if (target) target.scrollIntoView({ block: 'center' });
    }
  }
  els.olderBtn.addEventListener('click', function () {
    if (!state.current || !state.messages.length || state.loadingOlder) return;
    var token = state.token;
    var conv = state.current;
    var before = state.messages[0].id;
    state.loadingOlder = true;
    els.olderBtn.textContent = 'Wird geladen …';
    apiGet('messages', { conv: conv.conv, before: before }).then(function (data) {
      if (token !== state.token) return;
      var msgs = asList(data.messages).map(normMsg).filter(function (m) { return m.id; });
      var known = {};
      state.messages.forEach(function (m) { known[m.id] = true; });
      state.messages = msgs.filter(function (m) { return !known[m.id]; })
        .concat(state.messages).sort(function (a, b) { return a.id - b.id; });
      state.hasMore = data.has_more !== undefined ? !!data.has_more : msgs.length >= 50;
      renderMessages(false);
    }).catch(function (err) { toast(err.message); })
      .then(function () {
        state.loadingOlder = false;
        els.olderBtn.textContent = 'Ältere Einträge laden';
      });
  });

  /* v11.0.0: Ungelesen-Sprung-Button */
  els.unreadJump.addEventListener('click', function () {
    els.messagesBox.scrollTop = els.messagesBox.scrollHeight;
    state.unreadNew = 0;
    els.unreadJump.hidden = true;
  });
  els.messagesBox.addEventListener('scroll', function () {
    var box = els.messagesBox;
    if (box.scrollHeight - box.scrollTop - box.clientHeight < 80) {
      state.unreadNew = 0;
      els.unreadJump.hidden = true;
    }
  });

  /* ---------- Aktionen an einer Nachricht ---------- */
  function findMsg(id) {
    return state.messages.filter(function (m) { return m.id === id; })[0] || null;
  }
  function doReact(id, emoji) {
    apiPost('react', { message_id: id, id: id, emoji: emoji, reaction: emoji })
      .then(function () { loadMessages(state.token, false); })
      .catch(function (err) { toast(err.message); });
  }
  /* ===== v11.0.0: Umfrage / Planen / Erinnern / Thread / Gespeichert ===== */
  function localInputValue(d) {
    function pad(n) { return String(n).padStart(2, '0'); }
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
      'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }
  function pollCreateModal() {
    var c = state.current;
    if (!c || c.kind !== 'room') { toast('Umfragen gehen nur in Räumen.'); return; }
    if (!c.joined) { toast('Tritt zuerst dem Raum bei.'); return; }
    showModal('📊 Umfrage erstellen',
      '<label>Frage<input type="text" id="chatPollQuestion" maxlength="200" placeholder="z. B. Wann spielen wir am Wochenende?"></label>' +
      '<label>Antworten (eine pro Zeile, 2–8)<textarea id="chatPollOptions" rows="4" maxlength="700" placeholder="Samstag&#10;Sonntag"></textarea></label>' +
      '<label>Laufzeit<select id="chatPollDuration">' +
      '<option value="0">Offen (kein Ende)</option><option value="1">1 Stunde</option>' +
      '<option value="6">6 Stunden</option><option value="24" selected>24 Stunden</option>' +
      '<option value="72">3 Tage</option><option value="168">7 Tage</option></select></label>',
      [{ label: 'Abbrechen' }, { label: 'Umfrage starten', primary: true, keepOpen: true, onClick: function () {
        var question = (($('chatPollQuestion') || {}).value || '').trim();
        var options = (($('chatPollOptions') || {}).value || '').split('\n')
          .map(function (o) { return o.trim(); }).filter(Boolean);
        if (question.length < 3) { toast('Bitte eine Frage eingeben (mind. 3 Zeichen).'); return; }
        if (options.length < 2 || options.length > 8) { toast('Bitte 2 bis 8 Antworten eingeben (eine pro Zeile).'); return; }
        apiPost('poll_create', { conv: c.conv, question: question,
          options_json: JSON.stringify(options),
          duration_hours: ($('chatPollDuration') || {}).value || '0' })
          .then(function (data) {
            closeModal();
            toast(data.msg || 'Umfrage erstellt. 📊');
            if (data.message) afterSend(data); else loadMessages(state.token, false);
          })
          .catch(function (err) { toast(err.message); });
      } }]);
  }
  function scheduleModal() {
    var c = state.current;
    if (!c) { toast('Wähle zuerst einen Chat.'); return; }
    if (!canWrite(c)) { toast('Hier kannst du gerade nicht schreiben.'); return; }
    var when = new Date(Date.now() + 60 * 60 * 1000);
    showModal('🕐 Nachricht planen',
      '<p>Die Nachricht wird zum gewählten Zeitpunkt automatisch gesendet, sobald jemand den Chat öffnet (kein Cron nötig).</p>' +
      '<label>Nachricht<textarea id="chatScheduleBody" rows="3" maxlength="2000">' + esc(els.input.value.trim()) + '</textarea></label>' +
      '<label>Senden am<input type="datetime-local" id="chatScheduleAt" value="' + localInputValue(when) + '"></label>',
      [{ label: 'Abbrechen' }, { label: 'Planen', primary: true, keepOpen: true, onClick: function () {
        var body = (($('chatScheduleBody') || {}).value || '').trim();
        var at = new Date((($('chatScheduleAt') || {}).value || ''));
        if (!body) { toast('Bitte einen Text eingeben.'); return; }
        if (isNaN(at.getTime()) || at.getTime() < Date.now() + 30000) { toast('Der Zeitpunkt muss in der Zukunft liegen.'); return; }
        apiPost('schedule_create', { conv: c.conv, body: body, send_at_ts: Math.floor(at.getTime() / 1000) })
          .then(function (data) {
            closeModal();
            if (els.input.value.trim() === body) { els.input.value = ''; autoGrow(); }
            toast(data.msg || 'Nachricht geplant. 🕐');
          })
          .catch(function (err) { toast(err.message); });
      } }]);
  }
  function reminderModal(m) {
    function setReminder(ts) {
      apiPost('reminder_create', { message_id: m.id, remind_at_ts: Math.floor(ts / 1000) })
        .then(function (data) { toast(data.msg || 'Erinnerung gesetzt. ⏰'); })
        .catch(function (err) { toast(err.message); });
    }
    var tomorrow = new Date(); tomorrow.setDate(tomorrow.getDate() + 1); tomorrow.setHours(9, 0, 0, 0);
    showModal('⏰ An diese Nachricht erinnern',
      '<p>' + esc(String(m.body || 'Nachricht').slice(0, 160)) + '</p><p>Wann soll ich dich erinnern?</p>',
      [{ label: 'In 1 Stunde', onClick: function () { setReminder(Date.now() + 3600000); } },
       { label: 'In 3 Stunden', onClick: function () { setReminder(Date.now() + 3 * 3600000); } },
       { label: 'Morgen 9 Uhr', primary: true, onClick: function () { setReminder(tomorrow.getTime()); } },
       { label: 'Abbrechen' }]);
  }
  function threadModal(m) {
    showModal('🧵 Thread', '<p class="chat-empty">Thread wird geladen …</p>',
      [{ label: 'Schließen' },
       { label: 'Im Thread antworten', primary: true, keepOpen: true, onClick: function () {
         var input = $('chatThreadReply');
         var text = input ? input.value.trim() : '';
         if (!text || !state.current) { toast('Bitte eine Antwort eingeben.'); return; }
         var rootId = parseInt(($('chatThreadRoot') || {}).value || m.id, 10);
         apiPost('send', { conv: state.current.conv, body: text, reply_to: rootId })
           .then(function () { toast('Antwort gesendet. 🧵'); loadMessages(state.token, false); threadModal(m); })
           .catch(function (err) { toast(err.message); });
       } }]);
    apiGet('thread', { message_id: m.id }).then(function (data) {
      var root = data.root ? normMsg(data.root) : m;
      var replies = asList(data.replies).map(normMsg);
      function line(x, isRoot) {
        return '<div class="chat-thread-msg' + (isRoot ? ' root' : '') + '"><strong>' + esc(x.senderName) + '</strong> ' +
          '<small>' + esc(fmtListTime(x.createdAt)) + ' ' + esc(fmtTime(x.createdAt)) + '</small>' +
          '<div>' + (x.deleted ? '<em>Nachricht gelöscht</em>' : bodyHtml(x.body, x.bodyHtml, x.stickerOnly)) + '</div></div>';
      }
      $('chatModalBody').innerHTML =
        '<input type="hidden" id="chatThreadRoot" value="' + root.id + '">' +
        line(root, true) +
        (replies.length ? replies.map(function (x) { return line(x, false); }).join('')
          : '<p class="chat-empty">Noch keine Antworten — schreib die erste!</p>') +
        '<textarea id="chatThreadReply" rows="2" maxlength="2000" placeholder="Im Thread antworten …"></textarea>';
    }).catch(function (err) {
      $('chatModalBody').innerHTML = '<p class="chat-empty">' + esc(err.message) + '</p>';
    });
  }
  function messageResultHtml(raw) {
    var m = normMsg(raw);
    var conv = m.conv || raw.conv || '';
    return '<button type="button" class="chat-result-item" data-result-conv="' + esc(conv) +
      '" data-result-msg="' + m.id + '"><strong>' + esc(m.senderName) + '</strong>' +
      (m.convName ? ' · ' + esc(m.convName) : '') + ' · ' +
      esc(fmtListTime(m.createdAt)) + ' ' + esc(fmtTime(m.createdAt)) +
      '<small>' + esc(String(m.body || (m.image ? '📷 Bild' : '🎙️ Sprachnachricht')).slice(0, 180)) + '</small></button>';
  }
  function savedModal() {
    showModal('🔖 Gespeicherte Nachrichten', '<p class="chat-empty">Wird geladen …</p>', [{ label: 'Schließen' }]);
    apiGet('bookmarks').then(function (data) {
      var list = asList(data.results);
      $('chatModalBody').innerHTML = list.length
        ? list.map(messageResultHtml).join('')
        : '<p class="chat-empty">Noch nichts gespeichert. Tippe bei einer Nachricht auf ⋯ und wähle „Merken“.</p>';
      bindResultItems($('chatModalBody'));
    }).catch(function (err) { $('chatModalBody').innerHTML = '<p class="chat-empty">' + esc(err.message) + '</p>'; });
  }
  function bindResultItems(box) {
    if (!box) return;
    box.querySelectorAll('[data-result-conv]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        closeModal();
        openConv(btn.getAttribute('data-result-conv'), {
          highlightId: parseInt(btn.getAttribute('data-result-msg'), 10) || 0
        });
      });
    });
  }
  function scheduledModal() {
    showModal('🕐 Geplante Nachrichten', '<p class="chat-empty">Wird geladen …</p>', [{ label: 'Schließen' }]);
    apiGet('scheduled_list').then(function (data) {
      var list = asList(data.results);
      $('chatModalBody').innerHTML = list.length ? list.map(function (item) {
        return '<div class="chat-plan-item"><div><strong>' + esc(item.conv_name || '') + '</strong> · ' +
          esc(fmtListTime(item.send_at)) + ' ' + esc(fmtTime(item.send_at)) + ' Uhr<small>' +
          esc(String(item.body || '').slice(0, 160)) + '</small></div>' +
          '<button type="button" class="btn btn-small btn-ghost" data-schedule-cancel="' + item.id + '">Löschen</button></div>';
      }).join('') : '<p class="chat-empty">Keine geplanten Nachrichten. Über ⋯ oben im Chat kannst du eine planen.</p>';
      $('chatModalBody').querySelectorAll('[data-schedule-cancel]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          apiPost('schedule_cancel', { id: btn.getAttribute('data-schedule-cancel') })
            .then(function (res) { toast(res.msg || 'Gelöscht.'); scheduledModal(); })
            .catch(function (err) { toast(err.message); });
        });
      });
    }).catch(function (err) { $('chatModalBody').innerHTML = '<p class="chat-empty">' + esc(err.message) + '</p>'; });
  }
  function remindersModal() {
    showModal('⏰ Meine Erinnerungen', '<p class="chat-empty">Wird geladen …</p>', [{ label: 'Schließen' }]);
    apiGet('reminders_list').then(function (data) {
      var list = asList(data.results);
      $('chatModalBody').innerHTML = list.length ? list.map(function (item) {
        return '<div class="chat-plan-item"><button type="button" class="chat-result-item" data-result-conv="' +
          esc(item.conv) + '" data-result-msg="' + item.message_id + '"><strong>' +
          esc(fmtListTime(item.remind_at)) + ' ' + esc(fmtTime(item.remind_at)) + ' Uhr</strong> · ' +
          esc(item.conv_name || '') + '<small>' + esc(String(item.body || '').slice(0, 160)) + '</small></button>' +
          '<button type="button" class="btn btn-small btn-ghost" data-reminder-cancel="' + item.id + '">Löschen</button></div>';
      }).join('') : '<p class="chat-empty">Keine offenen Erinnerungen. Tippe bei einer Nachricht auf ⋯ und wähle „Erinnern“.</p>';
      bindResultItems($('chatModalBody'));
      $('chatModalBody').querySelectorAll('[data-reminder-cancel]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          apiPost('reminder_cancel', { id: btn.getAttribute('data-reminder-cancel') })
            .then(function (res) { toast(res.msg || 'Gelöscht.'); remindersModal(); })
            .catch(function (err) { toast(err.message); });
        });
      });
    }).catch(function (err) { $('chatModalBody').innerHTML = '<p class="chat-empty">' + esc(err.message) + '</p>'; });
  }
  function msgMenu(m) {
    var actions = [];
    actions.push({ label: '↩️ Antworten', onClick: function () { startReply(m); } });
    actions.push({ label: '🧵 Thread ansehen' + (m.threadCount ? ' (' + m.threadCount + ')' : ''), onClick: function () { threadModal(m); } });
    actions.push({ label: m.bookmarked ? '🔖 Nicht mehr merken' : '🔖 Merken', onClick: function () {
      apiPost('bookmark_toggle', { message_id: m.id })
        .then(function (data) { m.bookmarked = !!data.bookmarked; toast(data.msg || 'Gespeichert.'); renderMessages(false); })
        .catch(function (err) { toast(err.message); });
    } });
    actions.push({ label: '⏰ Erinnern …', onClick: function () { reminderModal(m); } });
    if (state.current && state.current.kind === 'room' && state.current.joined) {
      actions.push({ label: '📊 Umfrage erstellen', onClick: pollCreateModal });
    }
    actions.push({ label: '🕐 Nachricht planen', onClick: scheduleModal });
    if (canEdit(m)) actions.push({ label: '✏️ Bearbeiten', onClick: function () { editMsg(m); } });
    if (canDelete(m)) actions.push({ label: '🗑️ Löschen', onClick: function () { deleteMsg(m); } });
    else if (m.mine && state.current && state.current.kind === 'room') {
      actions.push({ label: 'ℹ️ Löschen im Raum nur durch Mod/Admin', onClick: function () {
        toast('Raum-Einträge löschen nur Moderatoren und Admins.');
      } });
    }
    if (!m.mine) actions.push({ label: '🚩 Melden', onClick: function () { reportMsg(m); } });
    if (state.current && state.current.kind === 'room' && state.current.canModerate) {
      var isPinned = state.current.pinned && state.current.pinned.id === m.id;
      actions.push({ label: isPinned ? '📌 Pin entfernen' : '📌 Anpinnen', onClick: function () {
        apiPost('pin', { message_id: m.id, pin: isPinned ? '0' : '1' })
          .then(function () { toast(isPinned ? 'Pin entfernt.' : 'Nachricht angepinnt.'); loadMessages(state.token, false); })
          .catch(function (err) { toast(err.message); });
      } });
    }
    actions.push({ label: 'Abbrechen' });
    showModal('Nachricht', '<p>' + esc(String(m.body || (m.image ? '📷 Bild' : m.voice ? '🎙️ Sprachnachricht' : '')).slice(0, 200)) + '</p>', actions);
  }
  function editMsg(m) {
    showModal('Nachricht bearbeiten',
      '<textarea id="chatEditText" rows="4" maxlength="4000">' + esc(m.body) + '</textarea>' +
      '<p class="chat-list-status" style="padding:6px 0 0">Bearbeiten geht nur innerhalb von 15 Minuten.</p>',
      [{ label: 'Abbrechen' }, { label: 'Speichern', primary: true, onClick: function () {
        var text = ($('chatEditText') || {}).value || '';
        if (!text.trim()) { toast('Der Text darf nicht leer sein.'); return; }
        apiPost('edit', { message_id: m.id, id: m.id, body: text.trim() })
          .then(function () { toast('Nachricht bearbeitet.'); loadMessages(state.token, false); })
          .catch(function (err) { toast(err.message); });
      } }]);
  }
  function deleteMsg(m) {
    showModal('Nachricht löschen?', '<p>Diese Nachricht wird für alle gelöscht. Das kann nicht rückgängig gemacht werden.</p>',
      [{ label: 'Abbrechen' }, { label: 'Löschen', primary: true, onClick: function () {
        apiPost('delete', { message_id: m.id, id: m.id })
          .then(function () { toast('Nachricht gelöscht.'); loadMessages(state.token, false); })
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
  function reportMsg(m) {
    showModal('Nachricht melden',
      '<p>Die Moderation schaut sich diese Nachricht an. Gemeldete Einträge kann der Autor nicht mehr löschen.</p>' +
      reportReasonsHtml('chatReportCategory') +
      '<textarea id="chatReportReason" rows="2" maxlength="500" placeholder="Details (optional, bei „Sonstiges“ nötig) …"></textarea>',
      [{ label: 'Abbrechen' }, { label: 'Melden', primary: true, keepOpen: true, onClick: function () {
        var reason = (($('chatReportReason') || {}).value || '').trim();
        var catEl = document.querySelector('input[name="chatReportCategory"]:checked');
        var category = catEl ? catEl.value : '';
        if (!category) { toast('Bitte einen Melde-Grund auswählen.'); return; }
        if (category === 'sonstiges' && reason.length < 5) { toast('Bitte bei „Sonstiges“ kurz beschreiben, was los ist.'); return; }
        apiPost('report', { message_id: m.id, id: m.id, reason: reason, category: category })
          .then(function () { closeModal(); toast('Danke — die Meldung ist bei der Moderation.'); })
          .catch(function (err) { toast(err.message); });
      } }]);
  }
  function startReply(m) {
    state.replyTo = m;
    els.replyName.textContent = m.senderName;
    els.replyText.textContent = String(m.body || (m.image ? '📷 Bild' : m.voice ? '🎙️ Sprachnachricht' : '')).slice(0, 140);
    els.replyBar.hidden = false;
    els.input.focus();
  }
  function clearReply() {
    state.replyTo = null;
    if (els.replyBar) els.replyBar.hidden = true;
  }
  $('chatReplyCancel').addEventListener('click', clearReply);
  els.messageList.addEventListener('click', function (ev) {
    var vote = ev.target.closest('[data-poll-vote]');
    if (vote && !vote.disabled) {
      vote.disabled = true;
      apiPost('poll_vote', { poll_id: vote.getAttribute('data-poll-vote'), option_id: vote.getAttribute('data-option') })
        .then(function (data) {
          var msgEl = vote.closest('[data-msg]');
          var msg = msgEl ? findMsg(parseInt(msgEl.getAttribute('data-msg'), 10)) : null;
          if (msg && data.poll) { msg.poll = data.poll; renderMessages(false); }
          else loadMessages(state.token, false);
        })
        .catch(function (err) { vote.disabled = false; toast(err.message); });
      return;
    }
    var unpin = ev.target.closest('[data-unpin]');
    if (unpin) { apiPost('pin', { message_id: unpin.getAttribute('data-unpin'), pin: '0' }).then(function () { loadMessages(state.token, false); }).catch(function (err) { toast(err.message); }); return; }
    var reactBtn = ev.target.closest('[data-react]');
    if (reactBtn) { doReact(parseInt(reactBtn.getAttribute('data-msg-id'), 10), reactBtn.getAttribute('data-react')); return; }
    var btn = ev.target.closest('[data-act]');
    if (!btn) return;
    var m = findMsg(parseInt(btn.getAttribute('data-msg-id'), 10));
    if (!m) return;
    var act = btn.getAttribute('data-act');
    if (act === 'reply') startReply(m);
    else if (act === 'thread') threadModal(m);
    else if (act === 'menu') msgMenu(m);
    else if (act === 'react') {
      var bar = els.messageList.querySelector('[data-react-bar="' + m.id + '"]');
      var wrap = btn.closest('.chat-msg');
      if (wrap) wrap.classList.add('actions-open');
      if (bar) bar.hidden = !bar.hidden;
    }
  });

  /* ---------- Senden ---------- */
  function clearImage() {
    state.imageFile = null;
    if (els.attachBar) els.attachBar.hidden = true;
    var input = $('chatImageInput');
    if (input) input.value = '';
  }
  $('chatImageInput').addEventListener('change', function () {
    var file = this.files && this.files[0];
    if (!file) return;
    if (file.size > 20 * 1024 * 1024) { toast('Die Datei ist zu groß (max. 20 MB).'); this.value = ''; return; }
    state.imageFile = file;
    els.attachName.textContent = file.name;
    if (file.type.indexOf('image/') === 0) { els.attachPreview.src = URL.createObjectURL(file); els.attachPreview.hidden = false; }
    else { els.attachPreview.removeAttribute('src'); els.attachPreview.hidden = true; }
    els.attachBar.hidden = false;
    els.input.focus();
  });
  $('chatAttachRemove').addEventListener('click', clearImage);
  $('chatAudioInput').addEventListener('change', function () {
    var file = this.files && this.files[0];
    this.value = '';
    if (!file) return;
    if (file.size > 20 * 1024 * 1024) { toast('Die Audiodatei ist zu groß (max. 20 MB).'); return; }
    sendVoiceFile(file);
  });
  function afterSend(data) {
    if (data && data.message) {
      var m = normMsg(data.message);
      if (m.id && !findMsg(m.id)) {
        state.messages.push(m);
        state.messages.sort(function (a, b) { return a.id - b.id; });
        renderMessages(true);
      }
    }
    loadMessages(state.token, false);
    loadBootstrap();
  }
  function sendCurrent() {
    var c = state.current;
    if (!c) return;
    if (!canWrite(c)) {
      toast(c.kind === 'room' && !c.joined ? 'Tritt zuerst dem Raum bei.' : 'Hier kannst du gerade nicht schreiben.');
      return;
    }
    var text = els.input.value.trim();
    if (!text && !state.imageFile) return;
    var fd = new FormData();
    fd.append('conv', c.conv);
    fd.append('body', text);
    if (state.replyTo) fd.append('reply_to', state.replyTo.id);
    if (state.imageFile) fd.append(state.imageFile.type.indexOf('image/') === 0 ? 'image' : 'file', state.imageFile);
    els.sendBtn.disabled = true;
    apiPost('send', fd).then(function (data) {
      els.input.value = '';
      autoGrow();
      clearReply();
      clearImage();
      afterSend(data);
    }).catch(function (err) { toast(err.message); })
      .then(function () { els.sendBtn.disabled = !canWrite(state.current); });
  }
  function sendVoiceFile(file) {
    var c = state.current;
    if (!c) { toast('Wähle zuerst einen Chat.'); return; }
    if (!canWrite(c)) { toast('Hier kannst du gerade nicht schreiben.'); return; }
    var fd = new FormData();
    fd.append('conv', c.conv);
    fd.append('body', els.input.value.trim());
    if (state.replyTo) fd.append('reply_to', state.replyTo.id);
    fd.append('voice', file, file.name || 'sprachnachricht.webm');
    toast('Sprachnachricht wird gesendet …');
    apiPost('send', fd).then(function (data) {
      els.input.value = '';
      autoGrow();
      clearReply();
      toast('Sprachnachricht gesendet. 🎙️');
      afterSend(data);
    }).catch(function (err) { toast(err.message); });
  }
  els.composer.addEventListener('submit', function (ev) {
    ev.preventDefault();
    sendCurrent();
  });
  function autoGrow() {
    els.input.style.height = 'auto';
    els.input.style.height = Math.min(els.input.scrollHeight, 140) + 'px';
  }
  var typingTimer = 0;
  els.input.addEventListener('input', function () {
    autoGrow();
    if (!state.current || !els.input.value.trim()) return;
    var now = Date.now();
    if (now - typingTimer < 2500) return;
    typingTimer = now;
    apiPost('typing', { conv: state.current.conv }).catch(function () { /* still */ });
  });
  els.input.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && !ev.shiftKey) {
      ev.preventDefault();
      sendCurrent();
    }
  });
  /* Emoji-Auswahl (v11.0.0: mit Sticker-Tab im selben Panel) */
  els.emojiPanel.innerHTML =
    '<div class="chat-emoji-tabs">' +
    '<button type="button" data-emoji-tab="emoji" class="active">😊 Emoji</button>' +
    '<button type="button" data-emoji-tab="sticker">🏆 Sticker</button></div>' +
    '<div class="chat-emoji-grid" data-emoji-pane="emoji">' + EMOJIS.map(function (e) {
      return '<button type="button" data-emoji="' + e + '" aria-label="Emoji ' + e + '">' + e + '</button>';
    }).join('') + '</div>' +
    '<div class="chat-sticker-pane" data-emoji-pane="sticker" hidden>' +
    Object.keys(STICKER_PACKS).map(function (pack) {
      return '<p class="chat-sticker-pack">' + esc(pack) + '</p><div class="chat-sticker-grid">' +
        Object.keys(STICKER_PACKS[pack] || {}).map(function (code) {
          var pair = STICKER_PACKS[pack][code];
          var emoji = Array.isArray(pair) ? pair[0] : pair;
          var label = Array.isArray(pair) ? (pair[1] || code) : code;
          return '<button type="button" data-sticker="' + esc(code) + '" title="' + esc(label) + ' (:' + esc(code) + ':)" aria-label="Sticker ' + esc(label) + '">' +
            '<span>' + emoji + '</span><small>' + esc(label) + '</small></button>';
        }).join('') + '</div>';
    }).join('') + '</div>';
  $('chatEmojiBtn').addEventListener('click', function () {
    els.emojiPanel.hidden = !els.emojiPanel.hidden;
    this.setAttribute('aria-expanded', els.emojiPanel.hidden ? 'false' : 'true');
  });
  els.emojiPanel.addEventListener('click', function (ev) {
    var tab = ev.target.closest('[data-emoji-tab]');
    if (tab) {
      var which = tab.getAttribute('data-emoji-tab');
      els.emojiPanel.querySelectorAll('[data-emoji-tab]').forEach(function (t) {
        t.classList.toggle('active', t === tab);
      });
      els.emojiPanel.querySelectorAll('[data-emoji-pane]').forEach(function (pane) {
        pane.hidden = pane.getAttribute('data-emoji-pane') !== which;
      });
      return;
    }
    var sticker = ev.target.closest('[data-sticker]');
    var b = ev.target.closest('[data-emoji]');
    var insert = sticker ? ':' + sticker.getAttribute('data-sticker') + ': ' : (b ? b.getAttribute('data-emoji') : '');
    if (!insert) return;
    var pos = els.input.selectionStart || els.input.value.length;
    els.input.value = els.input.value.slice(0, pos) + insert + els.input.value.slice(pos);
    els.input.focus();
    autoGrow();
  });
  document.addEventListener('click', function (ev) {
    if (!ev.target.closest('.chat-emoji-wrap')) els.emojiPanel.hidden = true;
    if (!ev.target.closest('.chat-menu-wrap')) els.convMenu.hidden = true;
  });


  /* ---------- GIFs (Giphy über Server-Proxy) ---------- */
  function loadGifs(q) {
    var grid = $('chatGifGrid');
    grid.innerHTML = '<p class="chat-gif-state">GIFs werden geladen …</p>';
    apiGet('gifs', q ? { q: q } : {}).then(function (data) {
      if (!data.configured) {
        grid.innerHTML = '<p class="chat-gif-state">GIFs sind noch nicht eingerichtet. Du kannst eine GIF-Datei über den Anhang 📎 hochladen.</p>';
        return;
      }
      var list = asList(data.results);
      if (!list.length) {
        grid.innerHTML = '<p class="chat-gif-state">Keine GIFs gefunden. Versuch ein anderes Wort.</p>';
        return;
      }
      grid.innerHTML = list.map(function (g) {
        return '<button type="button" class="chat-gif-item" data-gif-url="' + esc(g.url) + '" title="' + esc(g.title || 'GIF') + '">' +
          '<img src="' + esc(g.preview || g.url) + '" alt="' + esc(g.title || 'GIF') + '" loading="lazy"></button>';
      }).join('');
      grid.querySelectorAll('[data-gif-url]').forEach(function (btn) {
        btn.addEventListener('click', function () { sendGif(btn.getAttribute('data-gif-url')); });
      });
    }).catch(function (err) {
      grid.innerHTML = '<p class="chat-gif-state">' + esc(err.message || 'GIFs konnten nicht geladen werden.') + '</p>';
    });
  }
  function sendGif(url) {
    if (!state.current) { toast('Wähle zuerst einen Chat.'); return; }
    if (!canWrite(state.current)) { toast('Hier kannst du gerade nicht schreiben.'); return; }
    var fd = new FormData();
    fd.append('conv', state.current.conv);
    fd.append('gif_url', url);
    if (state.replyTo) fd.append('reply_to', state.replyTo.id);
    $('chatGifPanel').hidden = true;
    apiPost('send', fd).then(function (data) {
      clearReply();
      afterSend(data);
    }).catch(function (err) { toast(err.message); });
  }
  $('chatGifBtn').addEventListener('click', function () {
    var panel = $('chatGifPanel');
    panel.hidden = !panel.hidden;
    if (!panel.hidden) {
      $('chatGifSearch').value = '';
      loadGifs('');
      $('chatGifSearch').focus();
    }
  });
  var gifTimer = null;
  $('chatGifSearch').addEventListener('input', function () {
    clearTimeout(gifTimer);
    var q = $('chatGifSearch').value.trim();
    gifTimer = setTimeout(function () { loadGifs(q); }, 450);
  });

  /* ---------- Sprachnachricht: Tipp -> Browser fragt Mikrofon -> Aufnahme ---------- */
  var recorder = null, recChunks = [], recStream = null, recTimer = null, recSeconds = 0, recMime = '';
  function voiceFallback(reason) {
    showModal('🎤 Sprachnachricht',
      '<p>' + esc(reason) + '</p>' +
      '<p>So erlaubst du das Mikrofon: Browser-Menü (⋮) → Einstellungen → Website-Einstellungen → Mikrofon → diese Seite auf <strong>„Zulassen“</strong> stellen. Danach hier erneut versuchen.</p>' +
      '<p><button type="button" class="chat-voice-file-link" data-voice-file>Audiodatei stattdessen hochladen</button></p>',
      [{ label: 'Abbrechen' },
       { label: '🎤 Erneut versuchen', primary: true, onClick: startRecording }]);
    var link = document.querySelector('[data-voice-file]');
    if (link) link.addEventListener('click', function () { $('chatAudioInput').click(); });
  }
  $('chatMicBtn').addEventListener('click', function () {
    if (!state.current) { toast('Wähle zuerst einen Chat.'); return; }
    if (!canWrite(state.current)) { toast('Hier kannst du gerade nicht schreiben.'); return; }
    if (recorder) { finishRecording(true); return; }
    startRecording();
  });
  function startRecording() {
    if (!window.isSecureContext) {
      voiceFallback('Aufnahmen gehen nur über eine sichere Verbindung (HTTPS).');
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
      voiceFallback('Dein Browser unterstützt keine Mikrofon-Aufnahme.');
      return;
    }
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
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
        voiceFallback('Die Aufnahme konnte nicht gestartet werden.');
        return;
      }
      recorder.addEventListener('dataavailable', function (ev) {
        if (ev.data && ev.data.size) recChunks.push(ev.data);
      });
      recorder.start(250);
      recSeconds = 0;
      els.recordTime.textContent = '0:00';
      els.recordBar.hidden = false;
      recTimer = setInterval(function () {
        recSeconds++;
        els.recordTime.textContent = Math.floor(recSeconds / 60) + ':' +
          String(recSeconds % 60).padStart(2, '0');
        if (recSeconds >= 180) finishRecording(true);
      }, 1000);
    }).catch(function (err) {
      if (err && (err.name === 'NotAllowedError' || err.name === 'SecurityError')) {
        voiceFallback('Der Mikrofon-Zugriff wurde abgelehnt. Du kannst ihn in den Browser-Einstellungen für diese Seite wieder erlauben.');
      } else if (err && (err.name === 'NotFoundError' || err.name === 'OverconstrainedError')) {
        voiceFallback('Es wurde kein Mikrofon gefunden.');
      } else {
        voiceFallback('Das Mikrofon konnte nicht geöffnet werden' + (err && err.message ? ' (' + err.message + ')' : '') + '.');
      }
    });
  }
  function stopStream() {
    if (recStream) recStream.getTracks().forEach(function (t) { t.stop(); });
    recStream = null;
    if (recTimer) clearInterval(recTimer);
    recTimer = null;
    els.recordBar.hidden = true;
  }
  function finishRecording(send) {
    if (!recorder) { stopStream(); return; }
    var rec = recorder;
    recorder = null;
    rec.addEventListener('stop', function () {
      stopStream();
      if (!send) { toast('Aufnahme verworfen.'); return; }
      if (!recChunks.length) { toast('Die Aufnahme war leer.'); return; }
      var type = rec.mimeType || recMime || 'audio/webm';
      var ext = type.indexOf('mp4') !== -1 ? 'm4a' : type.indexOf('ogg') !== -1 ? 'ogg' : 'webm';
      var blob = new Blob(recChunks, { type: type });
      sendVoiceFile(new File([blob], 'sprachnachricht.' + ext, { type: type }));
    });
    try { rec.stop(); } catch (e) { stopStream(); }
  }
  $('chatRecordCancel').addEventListener('click', function () { finishRecording(false); });
  $('chatRecordSend').addEventListener('click', function () { finishRecording(true); });

  /* ---------- Chat-Optionen / Beitreten / Verlassen ---------- */
  function convAction(action, fields, doneMsg) {
    return apiPost(action, fields).then(function () {
      if (doneMsg) toast(doneMsg);
      return loadBootstrap();
    }).catch(function (err) { toast(err.message); });
  }
  function joinRoom(conv) {
    return convAction('join', { conv: conv.conv, room_id: conv.id }, 'Du bist dem Raum beigetreten. 🎉')
      .then(function () {
        var fresh = findConv(conv.conv);
        if (fresh) { state.current = fresh; renderConvHead(); }
        else { conv.joined = true; renderConvHead(); }
        loadMessages(state.token, false);
      });
  }
  $('chatJoinBtn').addEventListener('click', function () {
    if (state.current) joinRoom(state.current);
  });
  $('chatConvMenuBtn').addEventListener('click', function () {
    var c = state.current;
    if (!c) return;
    var items = [];
    if (c.kind === 'room' && c.joined) items.push(['📊 Umfrage erstellen', 'poll']);
    if (canWrite(c)) items.push(['🕐 Nachricht planen', 'schedule']);
    items.push(['🔖 Gespeicherte Nachrichten', 'saved']);
    items.push(['🕐 Geplante Nachrichten', 'scheduled']);
    items.push(['⏰ Meine Erinnerungen', 'reminders']);
    items.push(['🔕 ' + (c.muted ? 'Stummschaltung aufheben' : 'Stumm schalten'), 'mute']);
    items.push(['🗄️ ' + (c.archived ? 'Aus Archiv holen' : 'Archivieren'), 'archive']);
    if (c.kind === 'user') items.push(['🙈 Chat ausblenden', 'hide']);
    if (c.kind === 'room' && c.joined) items.push(['🚪 Raum verlassen', 'leave']);
    if (c.kind === 'room' && !c.joined) items.push(['➕ Raum beitreten', 'join']);
    els.convMenu.innerHTML = items.map(function (i) {
      return '<button type="button" role="menuitem" data-conv-act="' + i[1] + '"' +
        (i[1] === 'leave' || i[1] === 'hide' ? ' class="danger"' : '') + '>' + esc(i[0]) + '</button>';
    }).join('');
    els.convMenu.hidden = !els.convMenu.hidden;
    this.setAttribute('aria-expanded', els.convMenu.hidden ? 'false' : 'true');
  });
  els.convMenu.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-conv-act]');
    if (!b || !state.current) return;
    var c = state.current;
    var act = b.getAttribute('data-conv-act');
    els.convMenu.hidden = true;
    if (act === 'poll') pollCreateModal();
    else if (act === 'schedule') scheduleModal();
    else if (act === 'saved') savedModal();
    else if (act === 'scheduled') scheduledModal();
    else if (act === 'reminders') remindersModal();
    else if (act === 'mute') convAction('mute_pref', { conv: c.conv, muted: c.muted ? 0 : 1 }, c.muted ? 'Stummschaltung aufgehoben.' : 'Chat stumm geschaltet. 🔕');
    else if (act === 'archive') convAction('archive', { conv: c.conv, archived: c.archived ? 0 : 1 }, c.archived ? 'Aus dem Archiv geholt.' : 'Chat archiviert. 🗄️');
    else if (act === 'join') joinRoom(c);
    else if (act === 'hide') {
      showModal('Chat ausblenden?', '<p>Der Chat verschwindet aus deiner Liste. Der Verlauf bleibt erhalten und taucht bei einer neuen Nachricht wieder auf.</p>',
        [{ label: 'Abbrechen' }, { label: 'Ausblenden', primary: true, onClick: function () {
          convAction('hide', { conv: c.conv }, 'Chat ausgeblendet.').then(function () {
            state.current = null;
            els.conv.hidden = true;
            els.placeholder.hidden = false;
            closeConvMobile();
          });
        } }]);
    } else if (act === 'leave') {
      showModal('Raum verlassen?', '<p>Du verlässt „' + esc(c.title) + '“. Öffentliche Räume kannst du später wieder betreten.</p>',
        [{ label: 'Abbrechen' }, { label: 'Verlassen', primary: true, onClick: function () {
          convAction('leave', { conv: c.conv, room_id: c.id }, 'Raum verlassen.').then(function () {
            state.current = null;
            els.conv.hidden = true;
            els.placeholder.hidden = false;
            closeConvMobile();
          });
        } }]);
    }
  });
  $('chatBackBtn').addEventListener('click', closeConvMobile);

  /* ---------- Mitglieder-Panel ---------- */
  function renderMembers() {
    var q = els.memberSearch.value.trim().toLowerCase();
    var list = state.members.filter(function (m) {
      return !q || m.name.toLowerCase().indexOf(q) !== -1 || m.username.toLowerCase().indexOf(q) !== -1;
    });
    els.memberList.innerHTML = list.map(function (m) {
      var role = m.role === 'owner' ? 'Besitzer' : m.role === 'moderator' ? 'Moderator' : m.role === 'admin' ? 'Admin' : '';
      return '<li><button type="button" class="chat-member-item" data-member="' + m.id +
        '" data-name="' + esc(m.name) + '" data-avatar="' + esc(m.avatar) + '" data-username="' + esc(m.username) + '">' +
        avatarHtml(m.avatar, m.name, '', m.online) +
        '<span class="chat-member-main"><strong>' + esc(m.name) + (m.id === ME ? ' (du)' : '') + '</strong>' +
        '<span>' + esc([m.username ? '@' + m.username : '', role, m.online ? '🟢 online' : ''].filter(Boolean).join(' · ')) + '</span></span>' +
        (m.id !== ME ? '<span aria-hidden="true">✉️</span>' : '') + '</button></li>';
    }).join('') || '<li class="chat-empty">Keine Mitglieder gefunden.</li>';
  }
  function loadMembers() {
    var c = state.current;
    state.membersToken++;
    var token = state.membersToken;
    if (c && c.kind === 'room') {
      els.membersTitle.textContent = '👥 Mitglieder';
      els.membersStatus.textContent = 'Mitglieder werden geladen …';
      apiGet('members', { room: c.id }).then(function (data) {
        if (token !== state.membersToken) return;
        var list = asList(data.members || data.items);
        state.members = list.map(normMember).filter(function (m) { return m.id; });
        els.membersStatus.textContent = state.members.length + ' Mitglieder — antippen startet einen privaten Chat.';
        renderMembers();
      }).catch(function (err) {
        if (token !== state.membersToken) return;
        els.membersStatus.textContent = 'Mitglieder konnten nicht geladen werden: ' + err.message;
        state.members = state.online;
        renderMembers();
      });
    } else {
      els.membersTitle.textContent = '🟢 Gerade online';
      els.membersStatus.textContent = 'Antippen startet einen privaten Chat.';
      state.members = state.online;
      renderMembers();
    }
  }
  $('chatMembersBtn').addEventListener('click', function () {
    var open = app.classList.toggle('show-members');
    els.membersPane.hidden = !open;
    this.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) loadMembers();
  });
  $('chatMembersClose').addEventListener('click', function () {
    app.classList.remove('show-members');
    els.membersPane.hidden = true;
    $('chatMembersBtn').setAttribute('aria-expanded', 'false');
  });
  els.memberSearch.addEventListener('input', renderMembers);
  els.memberList.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-member]');
    if (!b) return;
    var id = parseInt(b.getAttribute('data-member'), 10);
    if (!id || id === ME) return;
    openConv('user:' + id, {
      title: b.getAttribute('data-name'), avatar: b.getAttribute('data-avatar'),
      username: b.getAttribute('data-username')
    });
  });

  /* ---------- Suche (Chats / Mitglieder / Texte) ---------- */
  var searchTimer = null;
  function setSearchTab(tab) {
    state.searchTab = tab;
    els.searchTabs.querySelectorAll('[data-search-tab]').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-search-tab') === tab);
    });
    runSearch();
  }
  els.searchTabs.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-search-tab]');
    if (b) setSearchTab(b.getAttribute('data-search-tab'));
  });
  els.search.addEventListener('input', function () {
    state.searchQ = els.search.value.trim();
    els.searchTabs.hidden = false; // v11.0.0: Tabs (inkl. 🔖) immer sichtbar
    clearTimeout(searchTimer);
    searchTimer = setTimeout(runSearch, 350);
  });
  $('chatNewBtn').addEventListener('click', function () {
    els.searchTabs.hidden = false;
    els.search.placeholder = 'Mitglied suchen …';
    els.search.focus();
    setSearchTab('members');
    app.classList.remove('show-conv');
  });
  function runSearch() {
    var q = state.searchQ;
    if (state.searchTab === 'chats') {
      els.convWrap.hidden = false;
      els.searchResults.hidden = true;
      renderList();
      return;
    }
    els.convWrap.hidden = true;
    els.searchResults.hidden = false;
    if (state.searchTab === 'saved') {
      els.searchResults.innerHTML = '<p class="chat-empty">Gespeicherte Nachrichten werden geladen …</p>';
      apiGet('bookmarks').then(function (data) {
        if (state.searchTab !== 'saved') return;
        var list = asList(data.results);
        els.searchResults.innerHTML = list.length
          ? '<h2 class="chat-section-title">🔖 Gespeichert</h2>' + list.map(messageResultHtml).join('')
          : '<p class="chat-empty">Noch nichts gespeichert. Tippe bei einer Nachricht auf ⋯ und wähle „Merken“.</p>';
      }).catch(function (err) { els.searchResults.innerHTML = '<p class="chat-empty">' + esc(err.message) + '</p>'; });
    } else if (state.searchTab === 'members') {
      if (!q) {
        els.searchResults.innerHTML = '<h2 class="chat-section-title">🟢 Gerade online</h2>' +
          (state.online.length ? state.online.map(memberResultHtml).join('') : '<p class="chat-empty">Gerade niemand online — tippe einen Namen ein.</p>');
        return;
      }
      els.searchResults.innerHTML = '<p class="chat-empty">Mitglieder werden gesucht …</p>';
      apiGet('search_members', { q: q }).then(function (data) {
        if (state.searchTab !== 'members' || state.searchQ !== q) return;
        var list = asList(data.members || data.results || data.items).map(normMember)
          .filter(function (m) { return m.id && m.id !== ME; });
        els.searchResults.innerHTML = list.length
          ? list.map(memberResultHtml).join('')
          : '<p class="chat-empty">Kein Mitglied gefunden.</p>';
      }).catch(function (err) { els.searchResults.innerHTML = '<p class="chat-empty">' + esc(err.message) + '</p>'; });
    } else {
      if (q.length < 2) {
        els.searchResults.innerHTML = '<p class="chat-empty">Mindestens 2 Zeichen eingeben, um Texte zu durchsuchen.</p>';
        return;
      }
      els.searchResults.innerHTML = '<p class="chat-empty">Texte werden durchsucht …</p>';
      apiGet('search_messages', { q: q }).then(function (data) {
        if (state.searchTab !== 'messages' || state.searchQ !== q) return;
        var list = asList(data.messages || data.results || data.items);
        els.searchResults.innerHTML = list.length
          ? list.map(messageResultHtml).join('')
          : '<p class="chat-empty">Nichts gefunden.</p>';
      }).catch(function (err) { els.searchResults.innerHTML = '<p class="chat-empty">' + esc(err.message) + '</p>'; });
    }
  }
  function memberResultHtml(m) {
    return '<button type="button" class="chat-item" data-member="' + m.id +
      '" data-name="' + esc(m.name) + '" data-avatar="' + esc(m.avatar) + '" data-username="' + esc(m.username) + '">' +
      avatarHtml(m.avatar, m.name, '', m.online) +
      '<span class="chat-item-main"><span class="chat-item-title">' + esc(m.name) + '</span>' +
      '<span class="chat-item-preview">' + esc((m.username ? '@' + m.username : '') + (m.online ? ' · 🟢 online' : '')) + '</span></span>' +
      '<span aria-hidden="true">✉️</span></button>';
  }
  els.searchResults.addEventListener('click', function (ev) {
    var member = ev.target.closest('[data-member]');
    if (member) {
      openConv('user:' + parseInt(member.getAttribute('data-member'), 10), {
        title: member.getAttribute('data-name'), avatar: member.getAttribute('data-avatar'),
        username: member.getAttribute('data-username')
      });
      return;
    }
    var result = ev.target.closest('[data-result-conv]');
    if (result && result.getAttribute('data-result-conv')) {
      openConv(result.getAttribute('data-result-conv'), {
        highlightId: parseInt(result.getAttribute('data-result-msg'), 10) || 0
      });
    }
  });
  /* Liste: Chat öffnen / Raum beitreten */
  document.querySelector('.chat-list-pane').addEventListener('click', function (ev) {
    var join = ev.target.closest('[data-join]');
    var item = ev.target.closest('[data-conv]');
    if (!item) return;
    var key = item.getAttribute('data-conv');
    if (join) {
      ev.preventDefault();
      var conv = findConv(key) || placeholderConv(key);
      openConv(key);
      joinRoom(conv);
      return;
    }
    openConv(key);
  });

  /* ---------- Polling + Start ---------- */
  setInterval(function () {
    if (document.hidden || !state.current) return;
    loadMessages(state.token, false);
  }, 3000);
  setInterval(function () {
    if (document.hidden) return;
    loadBootstrap();
  }, 10000);
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) return;
    loadBootstrap();
    if (state.current) loadMessages(state.token, false);
  });
  try { showRemindersDue(JSON.parse(app.getAttribute('data-reminders-due') || '[]')); } catch (e) { /* egal */ }
  loadBootstrap().then(function () {
    if (INITIAL) openConv(INITIAL);
    else if (window.innerWidth > 760 && state.convs.length) openConv(state.convs[0].conv);
  });
})();
