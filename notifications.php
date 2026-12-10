<?php
// v6.3: Benachrichtigungen — Liste aller Benachrichtigungen, als gelesen
// markieren, löschen. Nur für eingeloggte Mitglieder (keine E-Mails).
// ?action=count gibt den Zähler als JSON zurück (JS-Polling der Glocke).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
requireMemberLogin('Bitte einloggen, um Benachrichtigungen zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pdo = getPDO();

if ((string) ($_GET['action'] ?? '') === 'count') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['unread' => unreadNotificationCount((int) $me['id'])]);
    exit;
}

$pageTitle = 'Benachrichtigungen';
$active = 'members';
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'alle_gelesen') {
        markNotificationsRead((int) $me['id']);
        $msg = 'Alle Benachrichtigungen als gelesen markiert.';
    } elseif ($action === 'gelesen') {
        $pdo->prepare('UPDATE {notifications} SET is_read = 1 WHERE id = :id AND member_id = :m')
            ->execute([':id' => (int) ($_POST['id'] ?? 0), ':m' => (int) $me['id']]);
        $msg = 'Als gelesen markiert.';
    } elseif ($action === 'loeschen') {
        deleteNotification((int) ($_POST['id'] ?? 0), (int) $me['id']);
        $msg = 'Benachrichtigung gelöscht.';
    } elseif ($action === 'prefs' && function_exists('notifyTypeSet')) {
        // v7.3: Plugin Benachrichtigungs-Einstellungen — Typen ein/aus.
        foreach (notifyTypes() as $type => $label) {
            notifyTypeSet((int) $me['id'], $type, isset($_POST['typ'][$type]));
        }
        $msg = 'Benachrichtigungs-Einstellungen gespeichert.';
    }
}
$notes = getNotifications((int) $me['id'], 50);
$unread = unreadNotificationCount((int) $me['id']);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mein Bereich · Nur für Mitglieder</p>
    <h1>Benachrichtigungen</h1>
    <p class="muted"><?php echo $unread; ?> ungelesen · Benachrichtigungen gibt es bei Freundschaftsanfragen, Likes, Reposts, Kommentaren, AMA-Antworten und Feedback-Statusänderungen. Keine E-Mails — nur hier auf der Seite.</p>
    <?php // v7.3: Plugin Benachrichtigungs-Einstellungen — Typen ein/aus. ?>
    <?php if (isPluginActive('benachrichtigungs-einstellungen') && function_exists('notifyPrefsOf')): $prefs = notifyPrefsOf((int) $me['id']); ?>
    <details class="card">
      <summary><strong>🔔 Benachrichtigungs-Einstellungen</strong> <span class="muted small">(pro Typ ein/aus)</span></summary>
      <form method="post" action="notifications.php" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="prefs">
        <?php foreach (notifyTypes() as $type => $label): ?>
          <label class="check-line"><input type="checkbox" name="typ[<?php echo e($type); ?>]" value="1"<?php echo !empty($prefs[$type]) ? ' checked' : ''; ?>> <?php echo e($label); ?></label>
        <?php endforeach; ?>
        <button class="btn btn-small" type="submit">Einstellungen speichern</button>
      </form>
    </details>
    <?php endif; ?>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($unread > 0): ?>
    <form method="post" action="notifications.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="alle_gelesen">
      <button class="btn btn-small" type="submit">Alle als gelesen markieren</button>
    </form>
    <?php endif; ?>
    <?php if ($notes === []): ?>
      <p class="muted">Keine Benachrichtigungen.</p>
    <?php else: ?>
      <ul class="notif-page-list">
        <?php foreach ($notes as $n): ?>
        <li class="<?php echo (int) $n['is_read'] === 0 ? 'notif-unread' : ''; ?>">
          <a href="<?php echo e((string) $n['link']); ?>"><strong><?php echo e((string) $n['message']); ?></strong></a>
          <span class="muted small"><?php echo e(formatDate((string) $n['created_at'])); ?> · <?php echo e((string) $n['type']); ?></span>
          <span class="notif-page-actions">
            <?php if ((int) $n['is_read'] === 0): ?>
            <form method="post" action="notifications.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="gelesen">
              <input type="hidden" name="id" value="<?php echo (int) $n['id']; ?>">
              <button class="btn btn-small btn-ghost" type="submit">Als gelesen</button>
            </form>
            <?php endif; ?>
            <form method="post" action="notifications.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="loeschen">
              <input type="hidden" name="id" value="<?php echo (int) $n['id']; ?>">
              <button class="btn btn-small btn-ghost" type="submit">Löschen</button>
            </form>
          </span>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
