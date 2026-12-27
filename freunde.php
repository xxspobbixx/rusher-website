<?php
// v4: Freunde — Anfrage senden / annehmen / ablehnen / entfernen, Blockieren.
// Nur für eingeloggte Mitglieder. Blockierte Mitglieder sehen sich
// gegenseitig nicht mehr (Profile, Freundesliste).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/profile_settings.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.4.1: v70CheckBadges() nach Freundschafts-Annahme
requireMemberLogin('Bitte einloggen, um Freunde zu verwalten.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$myId = (int) $me['id'];
$pageTitle = 'Freunde';
$active = 'members';
$msg = '';
$error = '';
$pdo = getPDO();

function friendTarget(PDO $pdo, string $username): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM {members} WHERE username = :u AND status = 'active' LIMIT 1");
    $stmt->execute([':u' => $username]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

// Alle Aktionen nur per POST + CSRF (keine GET-Links, die etwas ändern).
$action = (string) ($_POST['aktion'] ?? '');
$targetUser = trim((string) ($_POST['username'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['annehmen', 'ablehnen', 'entfernen', 'entblocken', 'anfrage-post', 'blockieren-post', 'stumm-post', 'entstumm-post'], true)) {
    csrf_check();
    $target = friendTarget($pdo, $targetUser);
    if ($target === null || (int) $target['id'] === $myId) {
        $error = 'Dieses Mitglied gibt es nicht.';
    } else {
        $tid = (int) $target['id'];
        if ($action === 'blockieren-post') {
            $pdo->prepare('INSERT IGNORE INTO {blocks} (blocker_id, blocked_id) VALUES (:a, :b)')->execute([':a' => $myId, ':b' => $tid]);
            $pdo->prepare("DELETE FROM {friends} WHERE (requester_id = :a1 AND addressee_id = :b1) OR (requester_id = :a2 AND addressee_id = :b2)")->execute([':a1' => $myId, ':b1' => $tid, ':a2' => $tid, ':b2' => $myId]);
            $msg = $target['display_name'] . ' wurde blockiert. Ihr seht euch gegenseitig nicht mehr.';
        }
        if ($action === 'stumm-post') { profileSettingsEnsureTables(); $pdo->prepare('INSERT IGNORE INTO {member_mutes}(muter_id,muted_id) VALUES(:a,:b)')->execute([':a'=>$myId,':b'=>$tid]); $msg='Mitglied stummgeschaltet.'; }
        elseif ($action === 'entstumm-post') { profileSettingsEnsureTables(); $pdo->prepare('DELETE FROM {member_mutes} WHERE muter_id=:a AND muted_id=:b')->execute([':a'=>$myId,':b'=>$tid]); $msg='Stummschaltung aufgehoben.'; }
        elseif ($action === 'annehmen') {
            if (!memberCan($me, 'friends_accept')) {
                $error = memberCanError($me, 'friends_accept');
            } else {
            $pdo->prepare("UPDATE {friends} SET status = 'accepted' WHERE requester_id = :t AND addressee_id = :me AND status = 'pending'")->execute([':t' => $tid, ':me' => $myId]);
            $msg = 'Freundschaft mit ' . $target['display_name'] . ' angenommen.';
            // v6.3: Benachrichtigung an den Anfragenden.
            notifyMember($tid, 'friend_accepted', $myId, null, $me['display_name'] . ' hat deine Freundschaftsanfrage angenommen.', 'freunde.php');
            // v7.4.1: Badge-Prüfung für beide (Badge „Freundschaftsanfang" +25).
            if (function_exists('v70CheckBadges')) {
                v70CheckBadges($myId);
                v70CheckBadges($tid);
            }
            }
        } elseif ($action === 'ablehnen') {
            $pdo->prepare("DELETE FROM {friends} WHERE requester_id = :t AND addressee_id = :me AND status = 'pending'")->execute([':t' => $tid, ':me' => $myId]);
            $msg = 'Anfrage abgelehnt.';
        } elseif ($action === 'entfernen') {
            $pdo->prepare("DELETE FROM {friends} WHERE (requester_id = :a1 AND addressee_id = :b1) OR (requester_id = :a2 AND addressee_id = :b2)")->execute([':a1' => $myId, ':b1' => $tid, ':a2' => $tid, ':b2' => $myId]);
            $msg = 'Freundschaft entfernt.';
        } elseif ($action === 'entblocken') {
            $pdo->prepare('DELETE FROM {blocks} WHERE blocker_id = :a AND blocked_id = :b')->execute([':a' => $myId, ':b' => $tid]);
            $msg = 'Blockierung aufgehoben.';
        } elseif ($action === 'anfrage-post') {
            if (!memberCan($me, 'friends_request')) {
                $error = memberCanError($me, 'friends_request');
            } elseif (!interactionAllows($me,$target,'who_friend')) { $error='Diese Person nimmt keine Freundschaftsanfragen von dir an.'; } elseif (isBlockedBetween($myId, $tid)) {
                $error = 'Diese Person ist blockiert.';
            } elseif (getFriendStatus($myId, $tid) !== 'none') {
                $error = 'Es gibt bereits eine Anfrage oder ihr seid schon befreundet.';
            } else {
                $pdo->prepare('INSERT INTO {friends} (requester_id, addressee_id, status) VALUES (:a, :b, \'pending\')')->execute([':a' => $myId, ':b' => $tid]);
                $msg = 'Freundschaftsanfrage gesendet.';
                // v6.3: Benachrichtigung an den Empfänger.
                notifyMember($tid, 'friend_request', $myId, null, $me['display_name'] . ' hat dir eine Freundschaftsanfrage geschickt.', 'freunde.php');
            }
        }
    }
}

// Listen: Freunde, eingehende + ausgehende Anfragen, Blockierte.
$friends = $pdo->prepare("SELECT m.* FROM {friends} f JOIN {members} m ON m.id = CASE WHEN f.requester_id = :me THEN f.addressee_id ELSE f.requester_id END WHERE f.status = 'accepted' AND (f.requester_id = :me2 OR f.addressee_id = :me3) AND m.status = 'active' ORDER BY m.display_name ASC");
$friends->execute([':me' => $myId, ':me2' => $myId, ':me3' => $myId]);
$friends = $friends->fetchAll();
$incoming = $pdo->prepare("SELECT m.* FROM {friends} f JOIN {members} m ON m.id = f.requester_id WHERE f.status = 'pending' AND f.addressee_id = :me ORDER BY f.created_at DESC");
$incoming->execute([':me' => $myId]);
$incoming = $incoming->fetchAll();
$outgoing = $pdo->prepare("SELECT m.* FROM {friends} f JOIN {members} m ON m.id = f.addressee_id WHERE f.status = 'pending' AND f.requester_id = :me ORDER BY f.created_at DESC");
$outgoing->execute([':me' => $myId]);
$outgoing = $outgoing->fetchAll();
$blocked = $pdo->prepare("SELECT m.* FROM {blocks} b JOIN {members} m ON m.id = b.blocked_id WHERE b.blocker_id = :me ORDER BY b.created_at DESC");
$blocked->execute([':me' => $myId]);
$blocked = $blocked->fetchAll();
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Freunde</h1>
    <p class="muted">Freundschaftsanfragen, Freundesliste und Blockierungen. Nur Freunde sehen Profil-Details, die du auf „Nur für Freunde" gestellt hast.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <?php // v7.3: Plugin Freunde-Vorschläge — „Kennst du …?" (max. 5). ?>
    <?php if (function_exists('friendSuggestions')): $sugg = friendSuggestions((int) $me['id']); ?>
      <?php if ($sugg !== []): ?>
      <div class="card">
        <h2>Kennst du …?</h2>
        <p class="muted small">Mitglieder mit gemeinsamen Freunden oder aus deine Gruppen.</p>
        <ul class="news-list">
          <?php foreach ($sugg as $sg): ?>
            <li>
              <?php if (!empty($sg['avatar_url'])): ?><img class="avatar" src="<?php echo e((string) $sg['avatar_url']); ?>" alt="" width="28" height="28"><?php endif; ?>
              <a href="profil.php?user=<?php echo urlencode((string) $sg['username']); ?>"><?php echo e((string) $sg['display_name']); ?></a>
              <form method="post" action="freunde.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="aktion" value="anfrage-post">
                <input type="hidden" name="username" value="<?php echo e((string) $sg['username']); ?>">
                <button class="btn btn-small" type="submit">Anfrage senden</button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>
    <?php endif; ?>

    <h2>Anfrage senden</h2>
    <form method="post" action="freunde.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="aktion" value="anfrage-post">
      <label>Benutzername
        <input type="text" name="username" maxlength="20" required placeholder="z. B. pixelpal">
      </label>
      <button class="btn" type="submit">Anfrage senden</button>
    </form>

    <h2>Eingehende Anfragen (<?php echo count($incoming); ?>)</h2>
    <?php if ($incoming === []): ?><p class="muted">Keine offenen Anfragen.</p>
    <?php else: ?><ul class="news-list">
      <?php foreach ($incoming as $m): ?><li>
        <strong><a href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>"><?php echo e($m['display_name']); ?></a></strong>
        <span class="muted small">@<?php echo e($m['username']); ?></span>
        <form method="post" action="freunde.php" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="aktion" value="annehmen">
          <input type="hidden" name="username" value="<?php echo e($m['username']); ?>">
          <button class="btn btn-small" type="submit">Annehmen</button>
        </form>
        <form method="post" action="freunde.php" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="aktion" value="ablehnen">
          <input type="hidden" name="username" value="<?php echo e($m['username']); ?>">
          <button class="btn btn-small btn-ghost" type="submit">Ablehnen</button>
        </form>
      </li><?php endforeach; ?>
    </ul><?php endif; ?>

    <?php if ($outgoing !== []): ?>
    <h2>Ausgehende Anfragen</h2>
    <ul class="news-list"><?php foreach ($outgoing as $m): ?><li><strong><?php echo e($m['display_name']); ?></strong> <span class="muted small">@<?php echo e($m['username']); ?> · wartet auf Antwort</span></li><?php endforeach; ?></ul>
    <?php endif; ?>

    <h2>Meine Freunde (<?php echo count($friends); ?>)</h2>
    <?php if ($friends === []): ?><p class="muted">Noch keine Freunde — schick eine Anfrage oder schau in der <a href="mitglieder.php">Mitgliederliste</a>.</p>
    <?php else: ?><ul class="news-list">
      <?php foreach ($friends as $m): ?><li>
        <strong><a href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>"><?php echo e($m['display_name']); ?></a></strong>
        <span class="muted small">@<?php echo e($m['username']); ?></span>
        <?php if (memberIsOnline($m['last_activity'], (bool) ($m['invisible_mode'] ?? 0)) && privacyAllows($me,$m,'privacy_online')): ?><span class="online-dot" aria-hidden="true"></span> <span class="online-text">online<?php if(!empty($m['current_activity'])):?> · gerade aktiv <?=e($m['current_activity'])?><?php endif;?></span><?php elseif(empty($m['invisible_mode']) && !empty($m['last_activity']) && privacyAllows($me,$m,'privacy_online')):?><span class="muted small">zuletzt aktiv <?=e(formatDate($m['last_activity']))?></span><?php endif;?> <a class="btn btn-small btn-ghost" href="chat.php?chat=user:<?=(int)$m['id']?>">Chat</a>
        <form method="post" action="freunde.php" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="aktion" value="entfernen">
          <input type="hidden" name="username" value="<?php echo e($m['username']); ?>">
          <button class="link-danger" type="submit">Entfernen</button>
        </form>
      </li><?php endforeach; ?>
    </ul><?php endif; ?>

    <?php if ($blocked !== []): ?>
    <h2>Blockiert (<?php echo count($blocked); ?>)</h2>
    <ul class="news-list"><?php foreach ($blocked as $m): ?><li>
      <strong><?php echo e($m['display_name']); ?></strong> <span class="muted small">@<?php echo e($m['username']); ?></span>
      <form method="post" action="freunde.php" class="inline-form">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="aktion" value="entblocken">
        <input type="hidden" name="username" value="<?php echo e($m['username']); ?>">
        <button class="btn btn-small btn-ghost" type="submit">Entblocken</button>
      </form>
    </li><?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
