// rusher-website v7.1 — einfacher Emoji-Picker (reines JS, keine externe Lib).
// Hängt an jedes Feld mit Klasse .emoji-input einen 😀-Button + Panel an;
// Klick fügt das Emoji an der Cursor-Position ein. Erweitert ausserdem die
// 12 Emojis der Chat-Fenster (chatbar.js) um weitere, sobald ein Fenster
// geöffnet wird (MutationObserver — chatbar.js selbst bleibt unverändert).
(function () {
  'use strict';
  var EMOJIS = ['😀', '😄', '😂', '😉', '😊', '😍', '😘', '😎', '🤔', '😅', '😢', '😡',
    '👍', '👎', '👏', '🙏', '💪', '🔥', '❤️', '💔', '💯', '🎉', '🎮', '🕹️',
    '⚽', '🏆', '🚀', '🌟', '✨', '💡', '🎵', '🎬', '📷', '😴', '🤯', '🥳',
    '😇', '🤣', '😜', '🙌', '👋', '👀', '💻', '⌨️', '🖥️', '📱', '🎧', '☕'];
  var EXTRA_WIN = ['😀', '😄', '😉', '😊', '😍', '😎', '🤔', '😅', '😢', '👏', '🙏', '💪',
    '🔥', '❤️', '💯', '🎉', '🏆', '🚀', '🌟', '✨', '🎵', '🥳', '🤣', '😜'];
  // v7.3: Emoji-Pack aus dem Punkte-Shop — 12 extra Emojis, wenn gekauft.
  var EXTRA_PACK = ['🦄', '🐉', '👑', '💎', '🌈', '🎃', '🎄', '⛄', '🔮', '⚡', '🍀', '🎲'];
  if (window.R2510_EMOJI_PACK) {
    EMOJIS = EMOJIS.concat(EXTRA_PACK);
    EXTRA_WIN = EXTRA_WIN.concat(EXTRA_PACK.slice(0, 6));
  }

  function insertAtCursor(field, text) {
    field.focus();
    var start = field.selectionStart;
    var end = field.selectionEnd;
    if (typeof start !== 'number') { field.value += text; return; }
    field.value = field.value.slice(0, start) + text + field.value.slice(end);
    var pos = start + text.length;
    field.setSelectionRange(pos, pos);
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function buildPanel(field) {
    var wrap = document.createElement('div');
    wrap.className = 'emoji-picker';
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'emoji-toggle';
    btn.setAttribute('aria-label', 'Emoji einfügen');
    btn.textContent = '😀 Emojis';
    var panel = document.createElement('div');
    panel.className = 'emoji-panel';
    panel.hidden = true;
    EMOJIS.forEach(function (e) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = e;
      b.setAttribute('aria-label', 'Emoji ' + e);
      b.addEventListener('click', function () { insertAtCursor(field, e); });
      panel.appendChild(b);
    });
    btn.addEventListener('click', function (ev) {
      ev.stopPropagation();
      panel.hidden = !panel.hidden;
    });
    document.addEventListener('click', function (ev) {
      if (!wrap.contains(ev.target)) { panel.hidden = true; }
    });
    wrap.appendChild(btn);
    wrap.appendChild(panel);
    return wrap;
  }

  function initFields(root) {
    (root || document).querySelectorAll('.emoji-input').forEach(function (field) {
      if (field.dataset.emojiReady) { return; }
      field.dataset.emojiReady = '1';
      field.insertAdjacentElement('afterend', buildPanel(field));
    });
  }

  // Chat-Fenster (chatbar.js): zusätzliche Emojis in .chatwin-emoji ergänzen.
  function extendChatWindow(win) {
    var panel = win.querySelector('.chatwin-emoji');
    var input = win.querySelector('input[type="text"]');
    if (!panel || !input || panel.dataset.emojiReady) { return; }
    panel.dataset.emojiReady = '1';
    EXTRA_WIN.forEach(function (e) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'chatwin-emoji-btn';
      b.textContent = e;
      b.addEventListener('click', function () { insertAtCursor(input, e); });
      panel.appendChild(b);
    });
  }

  // Zeichenzähler: Feld mit data-char-count="#id" aktualisiert den Zähler.
  function initCounters(root) {
    (root || document).querySelectorAll('[data-char-count]').forEach(function (field) {
      var out = document.querySelector(field.getAttribute('data-char-count'));
      if (!out || field.dataset.countReady) { return; }
      field.dataset.countReady = '1';
      var max = parseInt(field.getAttribute('maxlength') || '0', 10);
      var update = function () {
        var len = field.value.length;
        out.textContent = max > 0 ? (len + ' / ' + max + ' Zeichen') : (len + ' Zeichen');
        out.classList.toggle('char-count-full', max > 0 && len >= max);
      };
      field.addEventListener('input', update);
      update();
    });
  }

  function init(root) { initFields(root); initCounters(root); }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { init(); });
  } else {
    init();
  }
  if (window.MutationObserver) {
    var obs = new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        m.addedNodes.forEach(function (n) {
          if (n.nodeType !== 1) { return; }
          if (n.classList && n.classList.contains('chatwin')) { extendChatWindow(n); }
          if (n.querySelectorAll) {
            n.querySelectorAll('.chatwin').forEach(extendChatWindow);
            init(n);
          }
        });
      });
    });
    obs.observe(document.body, { childList: true, subtree: true });
  }
})();
