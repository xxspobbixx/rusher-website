<?php
// v7.0 Paket C: Private Chats & Gruppen-Chats — ausgebaut (v6.5-Basis bleibt).
// Private 1-zu-1-Chats: Verlauf, Lesebestätigung (gelesen/Uhrzeit),
// Tipp-Anzeige, Online-Status, Reaktionen (6 Emojis), Antworten/Zitieren,
// Bearbeiten eigener Nachrichten (max. 5 Min, „bearbeitet"), Bild-Anhang,
// Suche, als ungelesen markieren, Chat archivieren/stummschalten.
// WICHTIG (Florian-Korrektur): Einzelne eigene Nachrichten können in
// privaten Chats NICHT gelöscht werden — nur der ganze Chat-Tab (die
// Unterhaltung für sich schließen; Partner sieht sie weiterhin).
// Gruppen-Chats (OHNE Mitglieder-Limit): Name + Bild, hinzufügen/
// entfernen (Ersteller/Admin), verlassen. Eigene Nachrichten dürfen
// Nutzer in Gruppen NICHT löschen/bearbeiten — nur Mod/Admin
// (moderate.delete). Melden: Jede Nachricht (privat + Gruppe) kann
// gemeldet werden → Moderations-Queue (Typ chat_nachricht). Gemeldete
// Nachrichten sind für Löschen/Bearbeiten gesperrt; ein Chat-Tab mit
// offener Meldung kann erst nach der Moderation gelöscht werden.
// Max. 2000 Zeichen, Link-Sicherheit + Flood 1/10s wie bisher.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/chat.php';
require_once __DIR__ . '/includes/chatbar.php';
requireMemberLogin('Bitte einloggen, um Nachrichten zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Nachrichten';
$active = 'members';
$pdo = getPDO();
$msg = '';
$error = '';
if (!memberCan($me, 'nachrichten')) {
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><h1>Nachrichten</h1><p class="alert alert-error">' . e(memberCanError($me, 'nachrichten')) . '</p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$isMod = memberCan($me, 'moderate.delete');
$tab = (string) ($_GET['tab'] ?? 'chats');
if (!in_array($tab, ['chats', 'gruppen', 'archiv'], true)) {
    $tab = 'chats';
}
$partnerName = trim((string) ($_GET['mit'] ?? ''));
$partner = null;
if ($partnerName !== '') {
    $partner = getMemberByUsername($partnerName);
    if ($partner === null || (int) $partner['id'] === (int) $me['id']) {
        $partner = null;
        $partnerName = '';
    }
}
$groupId = (int) ($_GET['gruppe'] ?? 0);
$group = null;
$groupMembers = [];
if ($groupId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {chat_groups} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $groupId]);
    $group = $stmt->fetch();
    if ($group === false || !chatIsGroupMember((int) $me['id'], $groupId)) {
        $group = null;
        $groupId = 0;
    } else {
        $groupMembers = chatGroupMembers($groupId);
    }
}
$searchQ = trim((string) ($_GET['suche'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'senden') {
        $to = getMemberByUsername(trim((string) ($_POST['an'] ?? '')));
        $imagePath = '';
        if (!empty($_FILES['bild']['name'] ?? '')) {
            $up = chatHandleImageUpload($_FILES['bild'], (int) $me['id']);
            if (!$up['ok']) {
                $error = $up['error'];
            } else {
                $imagePath = $up['path'];
            }
        }
        if ($error === '') {
            if ($to === null) {
                $error = 'Empfänger nicht gefunden.';
            } else {
                $res = chatSendPrivate((int) $me['id'], $to, (string) ($_POST['nachricht'] ?? ''), (int) ($_POST['antwort_auf'] ?? 0) ?: null, $imagePath);
                if ($res['ok']) {
                    $msg = 'Nachricht gesendet.';
                    $partner = $to;
                    $partnerName = (string) $to['username'];
                } else {
                    $error = $res['error'];
                }
            }
        }
    } elseif ($action === 'senden_gruppe' && $group !== null) {
        $imagePath = '';
        if (!empty($_FILES['bild']['name'] ?? '')) {
            $up = chatHandleImageUpload($_FILES['bild'], (int) $me['id']);
            if (!$up['ok']) {
                $error = $up['error'];
            } else {
                $imagePath = $up['path'];
            }
        }
        if ($error === '') {
            $res = chatSendGroupMessage((int) $me['id'], $groupId, (string) ($_POST['nachricht'] ?? ''), (int) ($_POST['antwort_auf'] ?? 0) ?: null, $imagePath);
            if ($res['ok']) {
                $msg = 'Nachricht gesendet.';
            } else {
                $error = $res['error'];
            }
        }
    } elseif ($action === 'reagieren') {
        $res = chatReactToMessage((int) $me['id'], (int) ($_POST['id'] ?? 0), (string) ($_POST['reaktion'] ?? ''));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'bearbeiten') {
        $res = chatEditPrivateMessage((int) $me['id'], (int) ($_POST['id'] ?? 0), (string) ($_POST['nachricht'] ?? ''));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'bearbeiten_gruppe') {
        $res = chatEditGroupMessage($me, (int) ($_POST['id'] ?? 0), (string) ($_POST['nachricht'] ?? ''));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'melden') {
        $res = chatReportMessage((int) $me['id'], (string) ($_POST['art'] ?? 'private'), (int) ($_POST['id'] ?? 0), (string) ($_POST['grund'] ?? ''));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'tab_loeschen') {
        // v7.0 (Florian-Korrektur): Nur den Chat-Tab für mich schließen.
        $res = chatDeleteChatTab((int) $me['id'], (int) ($_POST['partner_id'] ?? 0));
        if ($res['ok']) {
            $msg = $res['msg'];
            $partner = null;
            $partnerName = '';
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'gruppe_nachricht_loeschen') {
        $res = chatDeleteGroupMessage($me, (int) ($_POST['id'] ?? 0));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'stumm' || $action === 'archiv') {
        $field = $action === 'stumm' ? 'muted' : 'archived';
        $res = chatToggleMuteArchive((int) $me['id'], (int) ($_POST['partner_id'] ?? 0) ?: null, (int) ($_POST['gruppe_id'] ?? 0) ?: null, $field);
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'ungelesen') {
        if (chatMarkUnread((int) $me['id'], (int) ($_POST['id'] ?? 0))) {
            $msg = 'Als ungelesen markiert.';
        }
    } elseif ($action === 'gruppe_erstellen') {
        if (!memberCan($me, 'chat_gruppen')) {
            $error = memberCanError($me, 'chat_gruppen');
        } else {
            $names = array_filter(array_map('trim', explode(',', (string) ($_POST['mitglieder'] ?? ''))));
            $ids = [];
            foreach ($names as $n) {
                $m = getMemberByUsername($n);
                if ($m !== null) {
                    $ids[] = (int) $m['id'];
                }
            }
            $imagePath = '';
            if (!empty($_FILES['gruppenbild']['name'] ?? '')) {
                $up = chatHandleImageUpload($_FILES['gruppenbild'], (int) $me['id']);
                if (!$up['ok']) {
                    $error = $up['error'];
                } else {
                    $imagePath = $up['path'];
                }
            }
            if ($error === '') {
                $res = chatCreateGroup((int) $me['id'], (string) ($_POST['gruppenname'] ?? ''), $ids, $imagePath);
                if ($res['ok']) {
                    $msg = $res['msg'];
                    header('Location: nachrichten.php?gruppe=' . (int) $res['id']);
                    exit;
                }
                $error = $res['error'];
            }
        }
    } elseif ($action === 'gruppe_hinzufuegen' && $group !== null) {
        $m = getMemberByUsername(trim((string) ($_POST['mitglied'] ?? '')));
        if ($m === null) {
            $error = 'Mitglied nicht gefunden.';
        } else {
            $res = chatGroupAddMember((int) $me['id'], $groupId, (int) $m['id']);
            if ($res['ok']) {
                $msg = $res['msg'];
                $groupMembers = chatGroupMembers($groupId);
            } else {
                $error = $res['error'];
            }
        }
    } elseif ($action === 'gruppe_entfernen' && $group !== null) {
        $res = chatGroupRemoveMember((int) $me['id'], $groupId, (int) ($_POST['mitglied_id'] ?? 0));
        if ($res['ok']) {
            $msg = $res['msg'];
            if ((int) ($_POST['mitglied_id'] ?? 0) === (int) $me['id']) {
                header('Location: nachrichten.php?tab=gruppen');
                exit;
            }
            $groupMembers = chatGroupMembers($groupId);
        } else {
            $error = $res['error'];
        }
    }
}

// Unterhaltung laden + als gelesen markieren.
$conversation = [];
$groupMessages = [];
if ($partner !== null) {
    chatMarkRead((int) $me['id'], (int) $partner['id']);
    $conversation = chatConversation((int) $me['id'], (int) $partner['id']);
}
if ($group !== null) {
    chatMarkGroupRead((int) $me['id'], $groupId);
    $groupMessages = chatGroupMessages($groupId);
}
$inbox = chatInbox((int) $me['id']);
$groups = chatMyGroups((int) $me['id']);
$searchResults = $searchQ !== '' ? chatSearchMessages((int) $me['id'], $searchQ) : [];
$online = chatOnlineMembers((int) $me['id'], 10);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Nachrichten</h1>
    <p class="muted">Private Chats und Gruppen — schreib jemandem direkt oder starte unten eine Gruppe. 👋</p>
    <p class="alert">💬 Neu: die <a href="chat.php"><strong>Chat-App</strong></a> im WhatsApp-Stil — mit Chat-Liste, Sprachnachrichten, Bildern, Reaktionen und Lesebestätigung. Diese klassische Ansicht bleibt weiter nutzbar.</p>
    <details class="hint-details"><summary>ℹ️ Wie funktionieren die Chats?</summary><p>Private Chats mit Verlauf, Lesebestätigung, Tipp-Anzeige, Reaktionen, Antworten, Bearbeiten (5 Min) und Bild-Anhang. Einzelne Nachrichten können in privaten Chats <strong>nicht</strong> gelöscht werden — nur der ganze Chat-Tab für dich. In Gruppen-Chats löschen/bearbeiten nur Mods/Admins.</p></details>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <form method="get" action="nachrichten.php" class="form-block">
      <label>Suche in Unterhaltungen
        <input type="search" name="suche" maxlength="100" value="<?php echo e($searchQ); ?>" placeholder="Text suchen …">
      </label>
      <button class="btn btn-small" type="submit">Suchen</button>
    </form>
    <?php if ($searchQ !== ''): ?>
      <h2>Suchergebnisse für „<?php echo e($searchQ); ?>“ (<?php echo count($searchResults); ?>)</h2>
      <?php if ($searchResults === []): ?><p class="muted">Nichts gefunden.</p>
      <?php else: ?><ul class="news-list"><?php foreach ($searchResults as $r): ?>
        <li><strong><?php echo e((string) $r['sender_display']); ?></strong> → <?php echo e((string) $r['recip_display']); ?><br><?php echo e(mb_strlen((string) $r['message']) > 150 ? mb_substr((string) $r['message'], 0, 147) . '…' : (string) $r['message']); ?> <span class="muted small"><?php echo e(formatDate((string) $r['created_at'])); ?> · <a href="nachrichten.php?mit=<?php echo urlencode((string) ((int) $r['sender_id'] === (int) $me['id'] ? $r['recip_username'] : $r['sender_username'])); ?>">Zum Chat →</a></span></li>
      <?php endforeach; ?></ul><?php endif; ?>
    <?php endif; ?>

    <p>
      <a class="btn btn-small<?php echo $tab === 'chats' ? '' : ' btn-ghost'; ?>" href="nachrichten.php?tab=chats">Chats</a>
      <a class="btn btn-small<?php echo $tab === 'gruppen' ? '' : ' btn-ghost'; ?>" href="nachrichten.php?tab=gruppen">Gruppen-Chats</a>
      <a class="btn btn-small<?php echo $tab === 'archiv' ? '' : ' btn-ghost'; ?>" href="nachrichten.php?tab=archiv">Archiviert</a>
    </p>

    <?php if ($partner !== null): ?>
      <?php $pStatus = chatMemberOnlineStatus($partner); ?>
      <?php
      // v7.3: Chat-Farben aus dem Shop (farbige Chat-Nachricht) für die
      // beiden Gesprächspartner.
      $chatColors = [];
      try {
          $ids = [(int) $me['id'], (int) $partner['id']];
          foreach ($conversation as $cm) {
              $ids[] = (int) $cm['sender_id'];
          }
          $chatColors = v70ChatColors($ids);
      } catch (Throwable $ex) {
      }
      ?>
      <h2>Unterhaltung mit <a href="profil.php?user=<?php echo urlencode((string) $partner['username']); ?>"><?php echo e($partner['display_name']); ?></a>
        <?php if ($pStatus['online']): ?><span class="online-dot" title="Online"></span><span class="muted small">online</span><?php else: ?><span class="muted small">zuletzt online: <?php echo e(formatDate((string) $pStatus['last_activity'])); ?></span><?php endif; ?>
      </h2>
      <p><a href="nachrichten.php">← Alle Unterhaltungen</a></p>
      <div class="filter-bar">
        <form method="post" action="nachrichten.php" class="inline-form" data-confirm="Chat-Tab wirklich für dich löschen? Die Nachrichten bleiben für dein Gegenüber sichtbar.">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="tab_loeschen">
          <input type="hidden" name="partner_id" value="<?php echo (int) $partner['id']; ?>">
          <button class="link-danger" type="submit">Chat-Tab löschen (nur für mich)</button>
        </form>
        <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="stumm">
          <input type="hidden" name="partner_id" value="<?php echo (int) $partner['id']; ?>">
          <button class="btn btn-small btn-ghost" type="submit"><?php echo chatIsMuted((int) $me['id'], (int) $partner['id'], null) ? '🔔 Stumm aufheben' : '🔕 Stummschalten (keine Glocke)'; ?></button>
        </form>
        <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="archiv">
          <input type="hidden" name="partner_id" value="<?php echo (int) $partner['id']; ?>">
          <button class="btn btn-small btn-ghost" type="submit"><?php echo chatIsArchived((int) $me['id'], (int) $partner['id'], null) ? 'Aus Archiv holen' : 'Archivieren'; ?></button>
        </form>
      </div>
      <p id="typingIndicator" class="muted small" hidden></p>
      <?php if ($conversation === []): ?>
        <p class="muted">Noch keine Nachrichten — schreib die erste!</p>
      <?php else: ?>
        <div class="msg-list" id="conversationList" data-chat="u:<?php echo (int) $partner['id']; ?>" data-last-id="<?php echo (int) end($conversation)['id']; ?>">
          <?php foreach ($conversation as $m): $mine = (int) $m['sender_id'] === (int) $me['id']; $reactions = chatMessageReactions((int) $m['id']); $reported = chatHasOpenReport('private', (int) $m['id']); $editable = $mine && !$reported && (time() - strtotime((string) $m['created_at']) <= 5 * 60); ?>
            <article class="msg<?php echo $mine ? ' msg-mine' : ''; ?>" id="msg-<?php echo (int) $m['id']; ?>">
              <?php if (!empty($m['sender_avatar'])): ?><img class="msg-avatar" src="<?php echo e((string) $m['sender_avatar']); ?>" alt="Avatar von <?php echo e($m['sender_display']); ?>"><?php else: ?><span class="msg-avatar" aria-hidden="true"><?php echo e(memberInitials(['display_name' => $m['sender_display']])); ?></span><?php endif; ?>
              <div class="msg-bubble">
              <p class="msg-meta"><strong<?php echo !empty($chatColors[(int) $m['sender_id']]) ? ' style="color:' . e($chatColors[(int) $m['sender_id']]) . '"' : ''; ?>><?php echo e($m['sender_display']); ?></strong> <span><?php echo e(formatDateTime((string) $m['created_at'])); ?></span><?php if ($mine): ?> <span class="msg-read">· <?php echo (int) $m['is_read'] === 1 ? '✓✓ gelesen' . (!empty($m['read_at']) ? ' ' . date('H:i', strtotime((string) $m['read_at'])) : '') : '✓ gesendet'; ?></span><?php endif; ?><?php if (!empty($m['edited_at'])): ?> <span>· bearbeitet</span><?php endif; ?><?php if ($reported): ?> <span class="badge-repost">GEMELDET — GESPERRT</span><?php endif; ?></p>
              <?php if (!empty($m['reply_to'])): ?><p class="muted small">↩ Antwort auf Nachricht #<?php echo (int) $m['reply_to']; ?></p><?php endif; ?>
              <p><?php echo nl2br(e((string) $m['message'])); ?></p>
              <?php if (!empty($m['image_path'])): ?><p><a href="<?php echo e((string) $m['image_path']); ?>" target="_blank" rel="noopener"><img src="<?php echo e((string) $m['image_path']); ?>" alt="Bild-Anhang" class="chatmsg-img"></a></p><?php endif; ?>
              <?php if ($reactions !== []): ?><p><?php foreach ($reactions as $rKey => $rCount): ?><?php echo chatReactionEmoji($rKey); ?> <?php echo (int) $rCount; ?> <?php endforeach; ?></p><?php endif; ?>
              <div class="comment-actions">
                <?php foreach (['like' => '👍', 'liebe' => '❤️', 'haha' => '😂', 'wow' => '😮', 'traurig' => '😢', 'wuetend' => '😡'] as $rKey => $rEmoji): ?>
                  <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="reagieren">
                    <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                    <input type="hidden" name="reaktion" value="<?php echo $rKey; ?>">
                    <button class="wall-btn" type="submit" title="<?php echo $rKey; ?>"><?php echo $rEmoji; ?></button>
                  </form>
                <?php endforeach; ?>
                <button class="wall-btn" type="button" onclick="document.getElementById('replyBox').style.display='block';document.querySelector('input[name=antwort_auf]').value='<?php echo (int) $m['id']; ?>';document.getElementById('replyHint').textContent='Antwort auf Nachricht #<?php echo (int) $m['id']; ?> von <?php echo e($m['sender_display']); ?>';">↩ Antworten</button>
                <?php if ($editable): ?>
                  <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="bearbeiten">
                    <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                    <input type="text" name="nachricht" maxlength="2000" value="<?php echo e((string) $m['message']); ?>" required>
                    <button class="btn btn-small" type="submit">Speichern</button>
                  </form>
                <?php endif; ?>
                <?php if (!$mine): ?>
                  <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="melden">
                    <input type="hidden" name="art" value="private">
                    <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                    <select name="grund" required>
                      <option value="">Melden: Grund wählen …</option>
                      <option>Beleidigung</option>
                      <option>Spam</option>
                      <option>Belästigung</option>
                      <option>Unerlaubter Inhalt</option>
                      <option>Sonstiges</option>
                    </select>
                    <button class="link-danger" type="submit">Melden</button>
                  </form>
                <?php endif; ?>
                <?php if ($mine): ?>
                  <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="ungelesen">
                    <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                    <button class="wall-btn" type="submit">Als ungelesen markieren</button>
                  </form>
                <?php endif; ?>
              </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if (canSendMessage((int) $me['id'], $partner)): ?>
        <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" enctype="multipart/form-data" class="form-block chat-composer">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="senden">
          <input type="hidden" name="an" value="<?php echo e($partner['username']); ?>">
          <input type="hidden" name="antwort_auf" value="0">
          <p id="replyBox" style="display:none"><span id="replyHint"></span> <button type="button" onclick="document.getElementById('replyBox').style.display='none';document.querySelector('input[name=antwort_auf]').value='0';">✕</button></p>
          <label>Nachricht an <?php echo e($partner['display_name']); ?> (max. 2000 Zeichen)
            <textarea name="nachricht" rows="3" maxlength="2000" required placeholder="Schreib etwas …" class="emoji-input"></textarea>
          </label>
          <label>Bild anhängen (optional, JPG/PNG/GIF/WebP, max. 2 MB)
            <input type="file" name="bild" accept="image/jpeg,image/png,image/gif,image/webp">
          </label>
          <button class="btn" type="submit">Senden</button>
        </form>
        <script>
        // Tipp-Anzeige (Polling alle 3 s) + neue Nachrichten alle 5 s.
        (function () {
          var ind = document.getElementById('typingIndicator');
          var list = document.getElementById('conversationList');
          if (!list) { return; }
          var chat = list.getAttribute('data-chat');
          var lastId = parseInt(list.getAttribute('data-last-id') || '0', 10);
          var csrf = '<?php echo e(csrf_token()); ?>';
          var ta = document.querySelector('textarea[name="nachricht"]');
          var typingTimer = null;
          if (ta) {
            ta.addEventListener('input', function () {
              if (typingTimer) { return; }
              var fd = new FormData();
              fd.append('csrf_token', csrf); fd.append('action', 'typing'); fd.append('target', chat);
              fetch('chat-api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
              typingTimer = setTimeout(function () { typingTimer = null; }, 3000);
            });
          }
          setInterval(function () {
            fetch('chat-api.php?action=poll&chats=' + encodeURIComponent(chat) + '&last_ids=' + encodeURIComponent(chat + ':' + lastId), { credentials: 'same-origin' })
              .then(function (r) { return r.json(); })
              .then(function (d) {
                if (!d || !d.ok) { return; }
                if (d.typing && d.typing[chat]) { ind.hidden = false; ind.textContent = d.typing[chat]; }
                else { ind.hidden = true; }
                var msgs = (d.messages && d.messages[chat]) || [];
                msgs.forEach(function (m) {
                  var art = document.createElement('article');
                  art.className = 'msg' + (m.mine ? ' msg-mine' : '');
                  var ini = (m.sender || '?').trim().split(/[\s\-_]+/).map(function (w) { return w.charAt(0); }).join('').slice(0, 2).toUpperCase() || '?';
                  var av;
                  if (m.avatar) {
                    av = document.createElement('img');
                    av.className = 'msg-avatar';
                    av.src = m.avatar;
                    av.alt = '';
                  } else {
                    av = document.createElement('span');
                    av.className = 'msg-avatar';
                    av.setAttribute('aria-hidden', 'true');
                    av.textContent = ini;
                  }
                  art.appendChild(av);
                  var bub = document.createElement('div');
                  bub.className = 'msg-bubble';
                  var meta = document.createElement('p');
                  meta.className = 'msg-meta';
                  var strong = document.createElement('strong');
                  strong.textContent = m.sender;
                  meta.appendChild(strong);
                  meta.appendChild(document.createTextNode(' ' + m.at));
                  if (m.mine) {
                    var read = document.createElement('span');
                    read.className = 'msg-read';
                    read.textContent = ' · ' + (m.read ? '✓✓ gelesen' + (m.read_at ? ' ' + m.read_at : '') : '✓ gesendet');
                    meta.appendChild(read);
                  }
                  var txt = document.createElement('p');
                  txt.textContent = m.text;
                  bub.appendChild(meta);
                  bub.appendChild(txt);
                  art.appendChild(bub);
                  list.appendChild(art);
                  if (m.id > lastId) { lastId = m.id; }
                });
                if (msgs.length) { window.scrollTo(0, document.body.scrollHeight); }
              }).catch(function () {});
          }, 5000);
        })();
        </script>
      <?php else: ?>
        <p class="alert alert-error">Du kannst diesem Mitglied keine Nachricht schicken (blockiert oder gesperrt).</p>
      <?php endif; ?>

    <?php elseif ($group !== null): ?>
      <h2>Gruppen-Chat: <?php echo e((string) $group['name']); ?></h2>
      <p><a href="nachrichten.php?tab=gruppen">← Alle Gruppen</a> · <?php echo count($groupMembers); ?> Mitglieder (kein Limit)</p>
      <div class="filter-bar">
        <form method="post" action="nachrichten.php?gruppe=<?php echo $groupId; ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="stumm">
          <input type="hidden" name="gruppe_id" value="<?php echo $groupId; ?>">
          <button class="btn btn-small btn-ghost" type="submit"><?php echo chatIsMuted((int) $me['id'], null, $groupId) ? '🔔 Stumm aufheben' : '🔕 Stummschalten'; ?></button>
        </form>
        <form method="post" action="nachrichten.php?gruppe=<?php echo $groupId; ?>" class="inline-form" data-confirm="Gruppe wirklich verlassen?">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="gruppe_entfernen">
          <input type="hidden" name="mitglied_id" value="<?php echo (int) $me['id']; ?>">
          <button class="link-danger" type="submit">Gruppe verlassen</button>
        </form>
      </div>
      <h3>Mitglieder</h3>
      <ul class="news-list">
        <?php foreach ($groupMembers as $gm): $gmStatus = chatMemberOnlineStatus($gm); ?>
          <li><a href="profil.php?user=<?php echo urlencode((string) $gm['username']); ?>"><?php echo e($gm['display_name']); ?></a><?php echo (string) $gm['role'] === 'admin' ? ' (Admin)' : ''; ?><?php echo $gmStatus['online'] ? ' <span class="online-dot" title="Online"></span>' : ''; ?>
            <?php if (chatIsGroupAdmin((int) $me['id'], $groupId) && (int) $gm['id'] !== (int) $me['id']): ?>
              <form method="post" action="nachrichten.php?gruppe=<?php echo $groupId; ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="gruppe_entfernen">
                <input type="hidden" name="mitglied_id" value="<?php echo (int) $gm['id']; ?>">
                <button class="link-danger" type="submit">Entfernen</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if (chatIsGroupAdmin((int) $me['id'], $groupId)): ?>
        <form method="post" action="nachrichten.php?gruppe=<?php echo $groupId; ?>" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="gruppe_hinzufuegen">
          <label>Mitglied hinzufügen (Benutzername)
            <input type="text" name="mitglied" maxlength="20" required placeholder="Benutzername">
          </label>
          <button class="btn btn-small" type="submit">Hinzufügen</button>
        </form>
      <?php endif; ?>
      <?php
      // v7.3: Chat-Farben aus dem Shop für alle Absender der Gruppe.
      $chatColors = [];
      try {
          $gids = [];
          foreach ($groupMessages as $gm) { $gids[] = (int) $gm['sender_id']; }
          $chatColors = v70ChatColors($gids);
      } catch (Throwable $ex) {
      }
      ?>
      <?php if ($groupMessages === []): ?>
        <p class="muted">Noch keine Nachrichten in dieser Gruppe — schreib die erste!</p>
      <?php else: ?>
        <div class="msg-list">
          <?php foreach ($groupMessages as $m): $mine = (int) $m['sender_id'] === (int) $me['id']; $reported = chatHasOpenReport('group', (int) $m['id']); ?>
            <article class="msg<?php echo $mine ? ' msg-mine' : ''; ?>">
              <?php if (!empty($m['sender_avatar'])): ?><img class="msg-avatar" src="<?php echo e((string) $m['sender_avatar']); ?>" alt="Avatar von <?php echo e($m['sender_display']); ?>"><?php else: ?><span class="msg-avatar" aria-hidden="true"><?php echo e(memberInitials(['display_name' => $m['sender_display']])); ?></span><?php endif; ?>
              <div class="msg-bubble">
              <p class="msg-meta"><strong<?php echo !empty($chatColors[(int) $m['sender_id']]) ? ' style="color:' . e($chatColors[(int) $m['sender_id']]) . '"' : ''; ?>><?php echo e($m['sender_display']); ?></strong> <span><?php echo e(formatDateTime((string) $m['created_at'])); ?></span><?php if (!empty($m['edited_at'])): ?> <span>· bearbeitet</span><?php endif; ?><?php if ($reported): ?> <span class="badge-repost">GEMELDET — GESPERRT</span><?php endif; ?></p>
              <?php if (!empty($m['reply_to'])): ?><p class="muted small">↩ Antwort auf Nachricht #<?php echo (int) $m['reply_to']; ?></p><?php endif; ?>
              <p><?php echo nl2br(e((string) $m['message'])); ?></p>
              <?php if (!empty($m['image_path'])): ?><p><a href="<?php echo e((string) $m['image_path']); ?>" target="_blank" rel="noopener"><img src="<?php echo e((string) $m['image_path']); ?>" alt="Bild-Anhang" class="chatmsg-img"></a></p><?php endif; ?>
              <div class="comment-actions">
                <button class="wall-btn" type="button" onclick="document.querySelector('input[name=antwort_auf]').value='<?php echo (int) $m['id']; ?>';document.querySelector('textarea[name=nachricht]').focus();">↩ Antworten</button>
                <?php if ($isMod): ?>
                  <form method="post" action="nachrichten.php?gruppe=<?php echo $groupId; ?>" class="inline-form" data-confirm="Gruppen-Nachricht wirklich löschen? (Nur Mod/Admin)">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="gruppe_nachricht_loeschen">
                    <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                    <button class="link-danger" type="submit">Löschen (Mod)</button>
                  </form>
                  <form method="post" action="nachrichten.php?gruppe=<?php echo $groupId; ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="bearbeiten_gruppe">
                    <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                    <input type="text" name="nachricht" maxlength="2000" value="<?php echo e((string) $m['message']); ?>" required>
                    <button class="btn btn-small" type="submit">Bearbeiten (Mod)</button>
                  </form>
                <?php endif; ?>
                <?php if (!$mine): ?>
                  <form method="post" action="nachrichten.php?gruppe=<?php echo $groupId; ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="melden">
                    <input type="hidden" name="art" value="group">
                    <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                    <select name="grund" required>
                      <option value="">Melden: Grund wählen …</option>
                      <option>Beleidigung</option>
                      <option>Spam</option>
                      <option>Belästigung</option>
                      <option>Unerlaubter Inhalt</option>
                      <option>Sonstiges</option>
                    </select>
                    <button class="link-danger" type="submit">Melden</button>
                  </form>
                <?php endif; ?>
              </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <form method="post" action="nachrichten.php?gruppe=<?php echo $groupId; ?>" enctype="multipart/form-data" class="form-block chat-composer">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="senden_gruppe">
        <input type="hidden" name="antwort_auf" value="0">
        <label>Nachricht an die Gruppe (max. 2000 Zeichen)
          <textarea name="nachricht" rows="3" maxlength="2000" required placeholder="Schreib etwas …" class="emoji-input"></textarea>
        </label>
        <label>Bild anhängen (optional, JPG/PNG/GIF/WebP, max. 2 MB)
          <input type="file" name="bild" accept="image/jpeg,image/png,image/gif,image/webp">
        </label>
        <button class="btn" type="submit">Senden</button>
      </form>

    <?php elseif ($tab === 'gruppen'): ?>
      <h2>Gruppen-Chats</h2>
      <?php if ($groups === []): ?>
        <p class="muted">Noch keine Gruppen — erstelle unten die erste (ohne Mitglieder-Limit).</p>
      <?php else: ?>
        <ul class="news-list">
          <?php foreach ($groups as $g): ?>
            <li><strong><a href="nachrichten.php?gruppe=<?php echo (int) $g['id']; ?>"><?php echo e((string) $g['name']); ?></a></strong> · <?php echo (int) $g['member_count']; ?> Mitglieder<?php if (chatIsMuted((int) $me['id'], null, (int) $g['id'])): ?> · 🔕 stumm<?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <h3>Gruppe erstellen</h3>
      <form method="post" action="nachrichten.php?tab=gruppen" enctype="multipart/form-data" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="gruppe_erstellen">
        <label>Gruppenname (max. 100 Zeichen)
          <input type="text" name="gruppenname" maxlength="100" required placeholder="z. B. Squad-Abend">
        </label>
        <label>Mitglieder (Benutzernamen, mit Komma getrennt — so viele du willst)
          <input type="text" name="mitglieder" required placeholder="z. B. anna, ben, clara">
        </label>
        <label>Gruppenbild (optional, JPG/PNG/GIF/WebP, max. 2 MB)
          <input type="file" name="gruppenbild" accept="image/jpeg,image/png,image/gif,image/webp">
        </label>
        <button class="btn" type="submit">Gruppe erstellen</button>
      </form>

    <?php elseif ($tab === 'archiv'): ?>
      <h2>Archivierte Chats</h2>
      <?php $archived = array_values(array_filter($inbox, static fn(array $c): bool => (bool) $c['archived'])); ?>
      <?php if ($archived === []): ?>
        <p class="muted">Keine archivierten Chats.</p>
      <?php else: ?>
        <ul class="chat-list">
          <?php foreach ($archived as $conv): ?>
            <li>
              <?php if (!empty($conv['avatar_url'])): ?><img class="msg-avatar" src="<?php echo e((string) $conv['avatar_url']); ?>" alt="Avatar von <?php echo e($conv['display_name']); ?>"><?php else: ?><span class="msg-avatar" aria-hidden="true"><?php echo e(memberInitials($conv)); ?></span><?php endif; ?>
              <div class="chat-list-main"><strong><a href="nachrichten.php?mit=<?php echo urlencode((string) $conv['username']); ?>"><?php echo e($conv['display_name']); ?></a></strong>
              <span class="chat-list-preview"><?php echo e(chatbarPreview((string) $conv['last']['message'])); ?> · <?php echo e(formatDateTime((string) $conv['last']['created_at'])); ?></span></div></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

    <?php else: ?>
      <h2>Neue Nachricht</h2>
      <form method="post" action="nachrichten.php" enctype="multipart/form-data" class="form-block chat-composer">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="senden">
        <label>An (Benutzername)
          <input type="text" name="an" maxlength="20" required placeholder="z. B. codekatze">
        </label>
        <label>Nachricht (max. 2000 Zeichen)
          <textarea name="nachricht" rows="3" maxlength="2000" required placeholder="Schreib etwas …" class="emoji-input"></textarea>
        </label>
        <label>Bild anhängen (optional, JPG/PNG/GIF/WebP, max. 2 MB)
          <input type="file" name="bild" accept="image/jpeg,image/png,image/gif,image/webp">
        </label>
        <button class="btn" type="submit">Senden</button>
      </form>
      <h2>Posteingang</h2>
      <?php $visible = array_values(array_filter($inbox, static fn(array $c): bool => !(bool) $c['archived'])); ?>
      <?php if ($visible === []): ?>
        <p class="muted">Noch keine Unterhaltungen — schreib jemandem die erste Nachricht!</p>
      <?php else: ?>
        <ul class="chat-list">
          <?php foreach ($visible as $conv): ?>
            <li>
              <?php if (!empty($conv['avatar_url'])): ?><img class="msg-avatar" src="<?php echo e((string) $conv['avatar_url']); ?>" alt="Avatar von <?php echo e($conv['display_name']); ?>"><?php else: ?><span class="msg-avatar" aria-hidden="true"><?php echo e(memberInitials($conv)); ?></span><?php endif; ?>
              <div class="chat-list-main">
              <strong><a href="nachrichten.php?mit=<?php echo urlencode((string) $conv['username']); ?>"><?php echo e($conv['display_name']); ?></a></strong>
              <?php if ((int) $conv['unread'] > 0): ?><span class="badge-unread"><?php echo (int) $conv['unread']; ?> neu</span><?php endif; ?>
              <?php if ((bool) $conv['muted']): ?><span class="muted small">🔕 stumm</span><?php endif; ?>
              <span class="chat-list-preview"><?php echo e(chatbarPreview((string) $conv['last']['message'])); ?> · <?php echo e(formatDateTime((string) $conv['last']['created_at'])); ?></span>
              </div>
              <form method="post" action="nachrichten.php" class="inline-form" data-confirm="Chat-Tab wirklich für dich löschen? Die Nachrichten bleiben für dein Gegenüber sichtbar.">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="tab_loeschen">
                <input type="hidden" name="partner_id" value="<?php echo (int) $conv['partner_id']; ?>">
                <button class="link-danger" type="submit">Chat-Tab löschen</button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <h2>Gerade online</h2>
      <?php if ($online === []): ?>
        <p class="muted">Gerade niemand außer dir online.</p>
      <?php else: ?>
        <ul class="chat-list">
          <?php foreach ($online as $o): ?>
            <li>
              <?php if (!empty($o['avatar_url'])): ?><img class="msg-avatar" src="<?php echo e((string) $o['avatar_url']); ?>" alt="Avatar von <?php echo e($o['display_name']); ?>"><?php else: ?><span class="msg-avatar" aria-hidden="true"><?php echo e(memberInitials($o)); ?></span><?php endif; ?>
              <div class="chat-list-main"><span class="online-dot"></span> <a href="nachrichten.php?mit=<?php echo urlencode((string) $o['username']); ?>"><?php echo e($o['display_name']); ?></a> <span class="muted small">· Chat starten →</span></div></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/emoji-picker.js')); ?>"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
