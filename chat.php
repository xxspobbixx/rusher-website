<?php
// v8.0 Punkt 5: Chat-App im WhatsApp-Stil (chat.php) — zwei Bereiche
// (Chat-Liste links, Unterhaltung rechts), auf dem Handy ein Bereich
// mit Zurück-Knopf. Öffnen per chat.php?chat=user:ID bzw. group:ID.
// Daten/Aktionen laufen über chat-api.php (list/messages/send/typing/
// react/report/delete/create_group/search_members), Regeln und Tabellen
// wie bisher (includes/chat.php): privat nur Chat ausblenden, Gruppen-
// Nachrichten löschen nur Mod/Admin, gemeldete Nachrichten gesperrt,
// Gruppen ohne Mitglieder-Limit. Nur für eingeloggte Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/chat.php';
requireMemberLogin('Bitte einloggen, um den Chat zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Chat';
$pageDescription = 'Private Chats und Gruppen-Chats mit Bildern, Sprachnachrichten, Reaktionen und Lesebestätigung — nur für Mitglieder.';
$active = 'members';
$pageCss = ['assets/css/chat.css'];
if (!memberCan($me, 'nachrichten')) {
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><h1>Chat</h1><p class="alert alert-error">' . e(memberCanError($me, 'nachrichten')) . '</p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
// Start-Chat aus der URL: ?chat=user:ID|group:ID (alt: ?mit=name, ?gruppe=ID).
$initialChat = '';
$chatParam = trim((string) ($_GET['chat'] ?? ''));
if (preg_match('/^(user|group):(\d+)$/', $chatParam, $m) && (int) $m[2] > 0) {
    $initialChat = $m[1] . ':' . (int) $m[2];
} elseif (preg_match('/^([ug])-(\d+)$/', $chatParam, $m) && (int) $m[2] > 0) {
    // v8.0.1: Deep-Link aus der Chat-Leiste (chat.php?chat=u-ID / g-ID).
    $initialChat = ($m[1] === 'u' ? 'user' : 'group') . ':' . (int) $m[2];
} elseif (trim((string) ($_GET['mit'] ?? '')) !== '') {
    $partner = getMemberByUsername(trim((string) $_GET['mit']));
    if ($partner !== null && (int) $partner['id'] !== (int) $me['id']) {
        $initialChat = 'user:' . (int) $partner['id'];
    }
} elseif ((int) ($_GET['gruppe'] ?? 0) > 0) {
    $initialChat = 'group:' . (int) $_GET['gruppe'];
}
$canCreateGroup = memberCan($me, 'chat_gruppen');
include __DIR__ . '/includes/header.php';
?>
<section class="section chat-section">
  <div class="container chat-container">
    <?php if ((string) ($_GET['hinweis'] ?? '') === 'shoutbox-aus'): ?>
    <p class="alert">Die Shoutbox ist deaktiviert — hier im Chat (und in der Chat-Leiste unten, synchron) geht es weiter. 💬</p>
    <?php endif; ?>
    <div class="chat-app" id="chatApp"
         data-csrf="<?php echo e(csrf_token()); ?>"
         data-me="<?php echo (int) $me['id']; ?>"
         data-initial="<?php echo e($initialChat); ?>"
         data-can-group="<?php echo $canCreateGroup ? '1' : '0'; ?>">

      <aside class="chat-list-pane" aria-label="Chat-Liste">
        <div class="chat-list-head">
          <h1>💬 Chats</h1>
          <div class="chat-list-actions">
            <button type="button" class="chat-icon-btn" id="chatNewBtn" title="Neuer privater Chat" aria-label="Neuer privater Chat">✉️</button>
            <?php if ($canCreateGroup): ?>
            <button type="button" class="chat-icon-btn" id="chatNewGroupBtn" title="Neue Gruppe erstellen" aria-label="Neue Gruppe erstellen">👥</button>
            <?php endif; ?>
          </div>
        </div>
        <label class="chat-search">
          <span aria-hidden="true">🔎</span>
          <input type="search" id="chatSearch" placeholder="Chats suchen …" maxlength="60" autocomplete="off">
        </label>
        <p class="chat-list-status" id="chatListStatus">Chats werden geladen …</p>
        <ul class="chat-list" id="chatList"></ul>
        <p class="chat-list-foot"><a href="nachrichten.php">Klassische Nachrichten-Ansicht →</a></p>
      </aside>

      <main class="chat-conv-pane" aria-label="Unterhaltung">
        <div class="chat-placeholder" id="chatPlaceholder">
          <div class="chat-placeholder-icon" aria-hidden="true">💬</div>
          <h2>Wähle einen Chat</h2>
          <p>Private Chats und Gruppen links auswählen — oder oben rechts einen neuen Chat bzw. eine Gruppe starten. Mit Bildern, Sprachnachrichten, Reaktionen und Lesebestätigung. 👋</p>
        </div>

        <div class="chat-conv" id="chatConv" hidden>
          <div class="chat-conv-head">
            <button type="button" class="chat-icon-btn chat-back-btn" id="chatBackBtn" aria-label="Zurück zur Chat-Liste">←</button>
            <span class="chat-avatar" id="chatConvAvatar" aria-hidden="true">?</span>
            <div class="chat-conv-title">
              <strong id="chatConvTitle">Chat</strong>
              <span id="chatConvSubtitle"></span>
            </div>
            <button type="button" class="chat-icon-btn" id="chatMembersBtn" title="Gruppen-Mitglieder" aria-label="Gruppen-Mitglieder anzeigen" hidden>👥</button>
            <button type="button" class="chat-icon-btn" id="chatMuteBtn" title="Stummschalten" aria-label="Chat stummschalten">🔕</button>
            <button type="button" class="chat-icon-btn" id="chatHideBtn" title="Chat für mich ausblenden" aria-label="Chat für mich ausblenden" hidden>🗑️</button>
          </div>

          <div class="chat-members-panel" id="chatMembersPanel" hidden>
            <h3>Mitglieder</h3>
            <ul id="chatMembersList"></ul>
          </div>

          <p class="chat-error" id="chatError" role="alert" hidden></p>
          <div class="chat-messages" id="chatMessages" aria-live="polite"></div>
          <p class="chat-typing" id="chatTyping" hidden></p>

          <div class="chat-reply-bar" id="chatReplyBar" hidden>
            <div><strong id="chatReplyTitle">Antwort</strong><span id="chatReplyText"></span></div>
            <button type="button" class="chat-icon-btn" id="chatReplyCancel" aria-label="Antwort abbrechen">✕</button>
          </div>
          <div class="chat-attach-bar" id="chatAttachBar" hidden>
            <span id="chatAttachName"></span>
            <button type="button" class="chat-icon-btn" id="chatAttachCancel" aria-label="Anhang entfernen">✕</button>
          </div>
          <div class="chat-record-bar" id="chatRecordBar" hidden>
            <span class="chat-record-dot" id="chatRecordDot" aria-hidden="true"></span>
            <span id="chatRecordLabel">Aufnahme läuft … 0:00</span>
            <audio id="chatRecordPreview" controls preload="metadata" hidden></audio>
            <button type="button" class="btn btn-small" id="chatRecordSend" hidden>Senden</button>
            <button type="button" class="btn btn-small btn-ghost" id="chatRecordDiscard">Verwerfen</button>
          </div>
          <div class="chat-emoji-picker" id="chatEmojiPicker" hidden aria-label="Emoji auswählen"></div>

          <form class="chat-composer" id="chatComposer">
            <button type="button" class="chat-icon-btn" id="chatEmojiBtn" title="Emoji einfügen" aria-label="Emoji einfügen">😊</button>
            <button type="button" class="chat-icon-btn" id="chatImageBtn" title="Bild anhängen (max. 8 MB)" aria-label="Bild anhängen">📷</button>
            <input type="file" id="chatImageInput" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
            <textarea id="chatInput" rows="1" maxlength="2000" placeholder="Nachricht schreiben …" aria-label="Nachricht schreiben"></textarea>
            <button type="button" class="chat-icon-btn" id="chatMicBtn" title="Sprachnachricht aufnehmen (max. 2 Minuten)" aria-label="Sprachnachricht aufnehmen">🎤</button>
            <input type="file" id="chatAudioInput" accept="audio/*,.webm,.ogg,.mp3,.m4a,.mp4" hidden>
            <button type="submit" class="chat-send-btn" id="chatSendBtn" title="Senden" aria-label="Nachricht senden">➤</button>
          </form>
          <p class="chat-composer-hint">Enter = senden · Shift+Enter = neue Zeile · Bild max. 8 MB · Sprache max. 10 MB / ca. 2 Minuten</p>
        </div>
      </main>

      <div class="chat-modal" id="chatNewModal" hidden role="dialog" aria-modal="true" aria-label="Neuer privater Chat">
        <div class="chat-modal-card">
          <div class="chat-modal-head"><h2>Neuer Chat</h2><button type="button" class="chat-icon-btn" data-close-modal aria-label="Schließen">✕</button></div>
          <label>Mitglied suchen
            <input type="search" id="chatNewSearch" placeholder="Name oder Benutzername (mind. 2 Zeichen) …" maxlength="60" autocomplete="off">
          </label>
          <ul class="chat-member-results" id="chatNewResults"></ul>
        </div>
      </div>

      <div class="chat-modal" id="chatGroupModal" hidden role="dialog" aria-modal="true" aria-label="Neue Gruppe erstellen">
        <div class="chat-modal-card">
          <div class="chat-modal-head"><h2>Neue Gruppe</h2><button type="button" class="chat-icon-btn" data-close-modal aria-label="Schließen">✕</button></div>
          <label>Gruppenname
            <input type="text" id="chatGroupName" placeholder="z. B. Zocker-Runde" maxlength="100" autocomplete="off">
          </label>
          <label>Mitglieder hinzufügen (kein Limit)
            <input type="search" id="chatGroupSearch" placeholder="Name oder Benutzername (mind. 2 Zeichen) …" maxlength="60" autocomplete="off">
          </label>
          <div class="chat-selected" id="chatGroupSelected"></div>
          <ul class="chat-member-results" id="chatGroupResults"></ul>
          <button type="button" class="btn" id="chatGroupCreate">Gruppe erstellen</button>
        </div>
      </div>

      <div class="chat-modal" id="chatReportModal" hidden role="dialog" aria-modal="true" aria-label="Nachricht melden">
        <div class="chat-modal-card">
          <div class="chat-modal-head"><h2>Nachricht melden</h2><button type="button" class="chat-icon-btn" data-close-modal aria-label="Schließen">✕</button></div>
          <p class="muted small">Die Meldung geht an die Moderation. Die Nachricht kann danach nicht gelöscht oder bearbeitet werden, bis sie geprüft wurde.</p>
          <label>Grund (5–500 Zeichen)
            <textarea id="chatReportReason" rows="3" maxlength="500" placeholder="Warum meldest du diese Nachricht?"></textarea>
          </label>
          <button type="button" class="btn" id="chatReportSend">Meldung senden</button>
        </div>
      </div>

    </div>
    <noscript><p class="alert">Die Chat-App braucht JavaScript — die <a href="nachrichten.php">klassische Nachrichten-Ansicht</a> geht auch ohne.</p></noscript>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/chat.js')); ?>"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
