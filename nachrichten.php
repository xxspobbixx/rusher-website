<?php
// v6.5: Private Nachrichten zwischen Mitgliedern — Posteingang, Unterhaltung
// je Mitglied, Nachricht schreiben (max. 2000 Zeichen, Link-Sicherheit wie
// bei der Wall), gelesen/ungelesen, eigene Nachricht löschen, Blockierte
// können keine Nachricht schicken (bestehendes blocks-System). Neue Nachricht
// erzeugt eine Benachrichtigung (Glocke). Nur eingeloggte Mitglieder mit der
// Berechtigung 'nachrichten' (Gruppen Admin/Mod/VIP/Member: ja, Gast: nein).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/community.php';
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
    $pageTitle = 'Nachrichten';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><h1>Nachrichten</h1><p class="alert alert-error">' . e(memberCanError($me, 'nachrichten')) . '</p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'senden') {
        $toName = trim((string) ($_POST['an'] ?? ''));
        $text = trim((string) ($_POST['nachricht'] ?? ''));
        $to = $toName !== '' ? getMemberByUsername($toName) : null;
        if ($to === null) {
            $error = 'Empfänger nicht gefunden.';
        } elseif (!canSendMessage((int) $me['id'], $to)) {
            $error = 'Du kannst diesem Mitglied keine Nachricht schicken (blockiert oder gesperrt).';
        } elseif ($text === '' || mb_strlen($text) > 2000) {
            $error = 'Die Nachricht darf nicht leer sein und höchstens 2000 Zeichen lang.';
        } elseif (!floodCheck('nachricht', 'member:' . (int) $me['id'], 10, 1)) {
            $error = 'Bitte warte 10 Sekunden, bevor du die nächste Nachricht schickst.';
        } else {
            $linkCheck = linkCheckText($text, (int) $me['id'], 'nachrichten');
            if (!$linkCheck['ok']) {
                $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
            } else {
                $pdo->prepare('INSERT INTO {private_messages} (sender_id, recipient_id, message) VALUES (:s, :r, :m)')
                    ->execute([':s' => (int) $me['id'], ':r' => (int) $to['id'], ':m' => $text]);
                notifyMember((int) $to['id'], 'private_message', (int) $me['id'], (int) $pdo->lastInsertId(),
                    $me['display_name'] . ' hat dir eine Nachricht geschrieben.', 'nachrichten.php?mit=' . urlencode((string) $me['username']));
                $msg = 'Nachricht an ' . $to['display_name'] . ' gesendet.';
                $partner = $to;
                $partnerName = (string) $to['username'];
            }
        }
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM {private_messages} WHERE id = :id AND sender_id = :m');
        $stmt->execute([':id' => $id, ':m' => (int) $me['id']]);
        if ($stmt->rowCount() > 0) {
            $msg = 'Eigene Nachricht gelöscht.';
        }
    }
}

// Unterhaltung laden + als gelesen markieren.
$conversation = [];
if ($partner !== null) {
    $pdo->prepare('UPDATE {private_messages} SET is_read = 1 WHERE recipient_id = :me AND sender_id = :p AND is_read = 0')
        ->execute([':me' => (int) $me['id'], ':p' => (int) $partner['id']]);
    $stmt = $pdo->prepare('SELECT pm.*, s.username AS sender_username, s.display_name AS sender_display FROM {private_messages} pm'
        . ' JOIN {members} s ON s.id = pm.sender_id'
        . ' WHERE (pm.sender_id = :me1 AND pm.recipient_id = :p1) OR (pm.sender_id = :p2 AND pm.recipient_id = :me2)'
        . ' ORDER BY pm.created_at ASC, pm.id ASC LIMIT 200');
    $stmt->execute([':me1' => (int) $me['id'], ':p1' => (int) $partner['id'], ':p2' => (int) $partner['id'], ':me2' => (int) $me['id']]);
    $conversation = $stmt->fetchAll();
}

// Posteingang: neueste Nachricht je Gesprächspartner (in PHP gruppiert).
$inbox = [];
try {
    $stmt = $pdo->prepare('SELECT pm.*, s.username AS sender_username, s.display_name AS sender_display, r.username AS recip_username, r.display_name AS recip_display FROM {private_messages} pm'
        . ' JOIN {members} s ON s.id = pm.sender_id JOIN {members} r ON r.id = pm.recipient_id'
        . ' WHERE pm.sender_id = :me OR pm.recipient_id = :me2 ORDER BY pm.created_at DESC, pm.id DESC LIMIT 200');
    $stmt->execute([':me' => (int) $me['id'], ':me2' => (int) $me['id']]);
    foreach ($stmt->fetchAll() as $row) {
        $otherId = (int) $row['sender_id'] === (int) $me['id'] ? (int) $row['recipient_id'] : (int) $row['sender_id'];
        if (!isset($inbox[$otherId])) {
            $inbox[$otherId] = [
                'username' => (int) $row['sender_id'] === (int) $me['id'] ? $row['recip_username'] : $row['sender_username'],
                'display_name' => (int) $row['sender_id'] === (int) $me['id'] ? $row['recip_display'] : $row['sender_display'],
                'last' => $row,
                'unread' => 0,
            ];
        }
        if ((int) $row['recipient_id'] === (int) $me['id'] && (int) $row['is_read'] === 0) {
            $inbox[$otherId]['unread']++;
        }
    }
} catch (Throwable $ex) {
    $inbox = [];
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Nachrichten</h1>
    <p class="muted">Private Nachrichten zwischen Mitgliedern — max. 2000 Zeichen, Links werden wie bei der Wall geprüft. Wer dich blockiert hat (oder wen du blockiert hast), kann dir keine Nachricht schicken.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <?php if ($partner !== null): ?>
      <h2>Unterhaltung mit <a href="profil.php?user=<?php echo urlencode((string) $partner['username']); ?>"><?php echo e($partner['display_name']); ?></a></h2>
      <p><a href="nachrichten.php">← Alle Unterhaltungen</a></p>
      <?php if ($conversation === []): ?>
        <p class="muted">Noch keine Nachrichten — schreib die erste!</p>
      <?php else: ?>
        <div class="msg-list">
          <?php foreach ($conversation as $m): $mine = (int) $m['sender_id'] === (int) $me['id']; ?>
            <article class="msg<?php echo $mine ? ' msg-mine' : ''; ?>">
              <p class="msg-meta"><strong><?php echo e($m['sender_display']); ?></strong> <span class="muted small"><?php echo e(formatDate((string) $m['created_at'])); ?> · <?php echo date('H:i', strtotime((string) $m['created_at'])); ?> Uhr</span><?php if ($mine): ?> <span class="muted small">· <?php echo (int) $m['is_read'] === 1 ? 'gelesen' : 'ungelesen'; ?></span><?php endif; ?></p>
              <p><?php echo nl2br(e((string) $m['message'])); ?></p>
              <?php if ($mine): ?>
                <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" class="inline-form">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="loeschen">
                  <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                  <button class="link-danger" type="submit">Löschen</button>
                </form>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if (canSendMessage((int) $me['id'], $partner)): ?>
        <form method="post" action="nachrichten.php?mit=<?php echo urlencode((string) $partner['username']); ?>" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="senden">
          <input type="hidden" name="an" value="<?php echo e($partner['username']); ?>">
          <label>Nachricht an <?php echo e($partner['display_name']); ?> (max. 2000 Zeichen)
            <textarea name="nachricht" rows="4" maxlength="2000" required placeholder="Schreib etwas …"></textarea>
          </label>
          <button class="btn" type="submit">Senden</button>
        </form>
      <?php else: ?>
        <p class="alert alert-error">Du kannst diesem Mitglied keine Nachricht schicken (blockiert oder gesperrt).</p>
      <?php endif; ?>
    <?php else: ?>
      <h2>Neue Nachricht</h2>
      <form method="post" action="nachrichten.php" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="senden">
        <label>An (Benutzername)
          <input type="text" name="an" maxlength="20" required placeholder="z. B. codekatze">
        </label>
        <label>Nachricht (max. 2000 Zeichen)
          <textarea name="nachricht" rows="4" maxlength="2000" required placeholder="Schreib etwas …"></textarea>
        </label>
        <button class="btn" type="submit">Senden</button>
      </form>
      <h2>Posteingang</h2>
      <?php if ($inbox === []): ?>
        <p class="muted">Noch keine Unterhaltungen — schreib jemandem die erste Nachricht!</p>
      <?php else: ?>
        <ul class="news-list">
          <?php foreach ($inbox as $conv): ?>
            <li>
              <strong><a href="nachrichten.php?mit=<?php echo urlencode((string) $conv['username']); ?>"><?php echo e($conv['display_name']); ?></a></strong>
              <?php if ($conv['unread'] > 0): ?><span class="badge-unread"><?php echo (int) $conv['unread']; ?> neu</span><?php endif; ?>
              <br><span class="muted small"><?php echo e(mb_strlen((string) $conv['last']['message']) > 100 ? mb_substr((string) $conv['last']['message'], 0, 97) . '…' : (string) $conv['last']['message']); ?> · <?php echo e(formatDate((string) $conv['last']['created_at'])); ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
