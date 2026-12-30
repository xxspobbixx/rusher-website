<?php
// v8.1: Neuer Chat (chat.php) — Räume + private Chats links,
// Unterhaltung in der Mitte, Mitglieder rechts (Handy: umschaltbar).
// Daten/Aktionen laufen über chat-api.php (bootstrap/messages/send/
// edit/delete/react/typing/read/join/leave/report/mute_pref/archive/
// hide/search_members/search_messages/members/badges), Regeln in
// includes/chat.php. Nur für eingeloggte Mitglieder.
// Öffnen per chat.php?chat=room:ID bzw. user:ID; alte Links
// (?chat=group:ID / g-ID / u-ID, ?mit=name, ?gruppe=ID) werden auf
// das neue Format abgebildet.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/v11_chat.php'; // v11.0.0: Umfragen, Bookmarks, Threads, Planen, Erinnern, Sticker
requireMemberLogin('Bitte einloggen, um den Chat zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
// v11.0.0: Lazy-Tick ohne Cron — fällige geplante Nachrichten senden,
// fällige Erinnerungen zustellen (Toast über data-reminders-due).
$v11Tick = v11ChatLazyTick($me);
$pageTitle = 'Chat';
$pageDescription = 'Räume und private Chats mit Bildern, Sprachaufnahmen, Reaktionen und Lesebestätigung — nur für Mitglieder.';
$active = 'community';
$pageCss = ['assets/css/chat.css', 'assets/css/profile-shop.css']; // v8.8.0 Dekoration/Namensschild

$initialChat = '';
$chatParam = trim((string) ($_GET['chat'] ?? ''));
if (preg_match('/^(room|user):(\d+)$/', $chatParam, $m) && (int) $m[2] > 0) {
    $initialChat = $m[1] . ':' . (int) $m[2];
} elseif (preg_match('/^group:(\d+)$/', $chatParam, $m) && (int) $m[1] > 0) {
    $initialChat = 'room:' . (int) $m[1];
} elseif (preg_match('/^([ug])-(\d+)$/', $chatParam, $m) && (int) $m[2] > 0) {
    $initialChat = ($m[1] === 'u' ? 'user' : 'room') . ':' . (int) $m[2];
} elseif (trim((string) ($_GET['mit'] ?? '')) !== '') {
    $partner = getMemberByUsername(trim((string) $_GET['mit']));
    if ($partner !== null && (int) $partner['id'] !== (int) $me['id']) {
        $initialChat = 'user:' . (int) $partner['id'];
    }
} elseif ((int) ($_GET['gruppe'] ?? 0) > 0) {
    $initialChat = 'room:' . (int) $_GET['gruppe'];
}
include __DIR__ . '/includes/header.php';
?>
<section class="section chat-section">
  <div class="container chat-container">
    <div class="chat-app" id="chatApp"
         data-csrf="<?php echo e(csrf_token()); ?>"
         data-me="<?php echo (int) $me['id']; ?>"
         data-me-name="<?php echo e((string) ($me['username'] ?? '')); ?>"
         data-initial="<?php echo e($initialChat); ?>"
         data-stickers="<?php echo e(json_encode(v11ChatStickerPacks(), JSON_UNESCAPED_UNICODE)); ?>"
         data-reminders-due="<?php echo e(json_encode($v11Tick['reminders_due'], JSON_UNESCAPED_UNICODE)); ?>">

      <aside class="chat-list-pane" aria-label="Chat-Liste">
        <div class="chat-list-head">
          <h1>💬 Chats</h1>
          <span class="chat-total-badge" id="chatTotalBadge" hidden></span>
          <button type="button" class="chat-icon-btn" id="chatNewBtn" title="Neuer privater Chat" aria-label="Neuer privater Chat">✉️</button>
        </div>
        <div class="chat-search-row">
          <label class="chat-search">
            <span aria-hidden="true">🔎</span>
            <input type="search" id="chatSearch" placeholder="Chats, Mitglieder, Texte suchen …" maxlength="80" autocomplete="off" aria-label="Suchen">
          </label>
        </div>
        <div class="chat-search-tabs" id="chatSearchTabs">
          <button type="button" data-search-tab="chats" class="active">Chats</button>
          <button type="button" data-search-tab="members">Mitglieder</button>
          <button type="button" data-search-tab="messages">Texte</button>
          <button type="button" data-search-tab="saved" title="Gespeicherte Nachrichten">🔖</button>
        </div>
        <p class="chat-list-status" id="chatListStatus" role="status">Chats werden geladen …</p>
        <div class="chat-list-scroll" id="chatListScroll">
          <div id="chatConvWrap">
            <h2 class="chat-section-title" id="chatRoomsTitle" hidden>🚪 Räume</h2>
            <ul class="chat-list" id="chatRoomList"></ul>
            <h2 class="chat-section-title" id="chatPrivateTitle" hidden>✉️ Privat</h2>
            <ul class="chat-list" id="chatPrivateList"></ul>
            <h2 class="chat-section-title" id="chatPublicTitle" hidden>🌐 Öffentliche Räume</h2>
            <ul class="chat-list" id="chatPublicList"></ul>
            <h2 class="chat-section-title" id="chatArchivedTitle" hidden>🗄️ Archiviert</h2>
            <ul class="chat-list" id="chatArchivedList"></ul>
          </div>
          <div id="chatSearchResults" hidden></div>
        </div>
        <p class="chat-list-foot">Neue Räume erstellt der Admin im Panel.</p>
      </aside>

      <main class="chat-conv-pane" aria-label="Unterhaltung">
        <div class="chat-placeholder" id="chatPlaceholder">
          <p class="chat-placeholder-icon" aria-hidden="true">💬</p>
          <p><strong>Wähle links einen Raum oder Chat</strong><br>
          oder starte über ✉️ einen neuen privaten Chat.</p>
        </div>

        <div class="chat-conv" id="chatConv" hidden>
          <div class="chat-conv-head">
            <button type="button" class="chat-icon-btn chat-back" id="chatBackBtn" aria-label="Zurück zur Chat-Liste">←</button>
            <span class="chat-conv-avatar" id="chatConvAvatar" aria-hidden="true">💬</span>
            <div class="chat-conv-titles">
              <strong id="chatConvTitle">Chat</strong>
              <span class="chat-conv-sub" id="chatConvSub"></span>
            </div>
            <button type="button" class="chat-icon-btn" id="chatMembersBtn" title="Mitglieder anzeigen" aria-label="Mitglieder anzeigen" aria-expanded="false">👥</button>
            <div class="chat-menu-wrap">
              <button type="button" class="chat-icon-btn" id="chatConvMenuBtn" title="Chat-Optionen" aria-label="Chat-Optionen" aria-haspopup="true" aria-expanded="false">⋯</button>
              <div class="chat-menu" id="chatConvMenu" hidden role="menu"></div>
            </div>
          </div>

          <div class="chat-join-banner" id="chatJoinBanner" hidden>
            <p>Du bist noch nicht in diesem Raum. Tritt bei, um mitzuschreiben.</p>
            <button type="button" class="btn btn-small" id="chatJoinBtn">Raum beitreten</button>
          </div>
          <p class="chat-locked-banner" id="chatLockedBanner" hidden>🔒 Dieser Raum ist gesperrt — nur Moderatoren und Admins können schreiben.</p>

          <div class="chat-messages" id="chatMessages" aria-live="polite">
            <button type="button" class="chat-older" id="chatOlderBtn" hidden>Ältere Einträge laden</button>
            <div class="chat-loading" id="chatLoading" hidden><span class="chat-spinner" aria-hidden="true"></span> Verlauf wird geladen …</div>
            <div id="chatMessageList"></div>
          </div>
          <button type="button" class="chat-unread-jump" id="chatUnreadJump" hidden>↓ Neue Nachrichten</button>
          <p class="chat-typing" id="chatTyping" aria-live="polite"></p>

          <div class="chat-reply-bar" id="chatReplyBar" hidden>
            <div><strong>Antwort an <span id="chatReplyName"></span></strong><br><span id="chatReplyText"></span></div>
            <button type="button" class="chat-icon-btn" id="chatReplyCancel" aria-label="Antwort abbrechen">✕</button>
          </div>
          <div class="chat-attach-bar" id="chatAttachBar" hidden>
            <img id="chatAttachPreview" alt="Bildvorschau">
            <span id="chatAttachName"></span>
            <button type="button" class="chat-icon-btn" id="chatAttachRemove" aria-label="Bild entfernen">✕</button>
          </div>
          <div class="chat-record-bar" id="chatRecordBar" hidden>
            <span class="chat-record-dot" aria-hidden="true"></span>
            <span>Aufnahme läuft … <strong id="chatRecordTime">0:00</strong></span>
            <button type="button" class="btn btn-small btn-ghost" id="chatRecordCancel">Abbrechen</button>
            <button type="button" class="btn btn-small" id="chatRecordSend">Senden</button>
          </div>

          <div class="chat-gif-panel" id="chatGifPanel" hidden>
            <input type="search" id="chatGifSearch" placeholder="GIFs suchen …" aria-label="GIFs suchen">
            <div class="chat-gif-grid" id="chatGifGrid"></div>
            <p class="chat-gif-credit">Powered by GIPHY</p>
          </div>
          <form class="chat-composer" id="chatComposer">
            <label class="chat-icon-btn" title="Datei oder Bild anhängen" aria-label="Datei oder Bild anhängen">📎
              <input type="file" id="chatImageInput" accept="image/*,.pdf,.zip,.txt,.md,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.mp3" hidden>
            </label>
            <button type="button" class="chat-icon-btn" id="chatMicBtn" title="Sprachnachricht" aria-label="Sprachnachricht">🎤</button>
            <button type="button" class="chat-icon-btn chat-gif-btn" id="chatGifBtn" title="GIF senden" aria-label="GIF senden">GIF</button>
            <div class="chat-emoji-wrap">
              <button type="button" class="chat-icon-btn" id="chatEmojiBtn" title="Emoji einfügen" aria-label="Emoji einfügen" aria-expanded="false">😊</button>
              <div class="chat-emoji-panel" id="chatEmojiPanel" hidden></div>
            </div>
            <input type="file" id="chatAudioInput" accept="audio/*" hidden>
            <textarea id="chatInput" rows="1" maxlength="4000" placeholder="Nachricht schreiben … (@Name erwähnt ein Mitglied)" aria-label="Nachricht schreiben"></textarea>
            <button type="submit" class="btn btn-small chat-send" id="chatSendBtn">Senden</button>
          </form>
          <p class="chat-composer-hint">Enter sendet · Shift+Enter = neue Zeile</p>
        </div>
      </main>

      <aside class="chat-members-pane" id="chatMembersPane" aria-label="Mitglieder" hidden>
        <div class="chat-members-head">
          <h2 id="chatMembersTitle">👥 Mitglieder</h2>
          <button type="button" class="chat-icon-btn chat-members-close" id="chatMembersClose" aria-label="Mitglieder schließen">✕</button>
        </div>
        <label class="chat-search">
          <span aria-hidden="true">🔎</span>
          <input type="search" id="chatMemberSearch" placeholder="Mitglied suchen …" maxlength="60" autocomplete="off" aria-label="Mitglied suchen">
        </label>
        <p class="chat-list-status" id="chatMembersStatus"></p>
        <ul class="chat-member-list" id="chatMemberList"></ul>
      </aside>
    </div>
  </div>
</section>

<div class="chat-modal-backdrop" id="chatModalBackdrop" hidden>
  <div class="chat-modal" role="dialog" aria-modal="true" aria-labelledby="chatModalTitle">
    <h2 id="chatModalTitle">Hinweis</h2>
    <div id="chatModalBody"></div>
    <div class="chat-modal-actions" id="chatModalActions"></div>
  </div>
</div>
<script src="<?php echo e(asset('assets/js/voice-wave.js')); ?>"></script>
<script src="<?php echo e(asset('assets/js/chat.js')); ?>"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
