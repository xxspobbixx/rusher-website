<?php
// v6.3: Benachrichtigungen — Liste, als gelesen markieren, löschen.
// v10.3.0: Gruppiert (gleicher Typ + gleiches Ziel = eine Gruppe mit
// Zusammenfassung), Gruppe als gelesen/löschen, DE/EN.
// ?action=count gibt den Gruppen-Zähler als JSON zurück (Glocken-Polling).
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
    echo json_encode(['unread' => unreadNotificationGroupCount((int) $me['id']),
                      'unread_total' => unreadNotificationCount((int) $me['id'])]);
    exit;
}

$pageTitle = t('notif.title');
$active = 'members';
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'alle_gelesen') {
        markNotificationsRead((int) $me['id']);
        $msg = t('notif.marked_all');
    } elseif ($action === 'gelesen') {
        $pdo->prepare('UPDATE {notifications} SET is_read = 1 WHERE id = :id AND member_id = :m')
            ->execute([':id' => (int) ($_POST['id'] ?? 0), ':m' => (int) $me['id']]);
        $msg = t('notif.marked');
    } elseif ($action === 'loeschen') {
        deleteNotification((int) ($_POST['id'] ?? 0), (int) $me['id']);
        $msg = t('notif.deleted');
    } elseif ($action === 'gruppe_gelesen') {
        markNotificationGroupRead((int) $me['id'], array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))));
        $msg = t('notif.group_marked');
    } elseif ($action === 'gruppe_loeschen') {
        deleteNotificationGroup((int) $me['id'], array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))));
        $msg = t('notif.group_deleted');
    } elseif ($action === 'prefs' && function_exists('notifyTypeSet')) {
        // v7.3: Plugin Benachrichtigungs-Einstellungen — Typen ein/aus.
        foreach (notifyTypes() as $type => $label) {
            notifyTypeSet((int) $me['id'], $type, isset($_POST['typ'][$type]));
        }
        $msg = t('notif.settings_saved');
    }
}
$groups = getGroupedNotifications((int) $me['id'], 50);
$unread = unreadNotificationCount((int) $me['id']);
$unreadGroups = unreadNotificationGroupCount((int) $me['id']);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow"><?php echo e(t('notif.my_area')); ?></p>
    <h1><?php echo e(t('notif.title')); ?></h1>
    <p class="muted"><?php echo $unread; ?> <?php echo e(t('notif.unread')); ?> (<?php echo $unreadGroups; ?> <?php echo e(t('notif.title')); ?>) · <?php echo e(t('notif.intro')); ?></p>
    <?php // v7.3: Plugin Benachrichtigungs-Einstellungen — Typen ein/aus. ?>
    <?php if (isPluginActive('benachrichtigungs-einstellungen') && function_exists('notifyPrefsOf')): $prefs = notifyPrefsOf((int) $me['id']); ?>
    <details class="card">
      <summary><strong><?php echo e(t('notif.settings')); ?></strong> <span class="muted small"><?php echo e(t('notif.settings_hint')); ?></span></summary>
      <form method="post" action="notifications.php" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="prefs">
        <?php foreach (notifyTypes() as $type => $label): ?>
          <label class="check-line"><input type="checkbox" name="typ[<?php echo e($type); ?>]" value="1"<?php echo !empty($prefs[$type]) ? ' checked' : ''; ?>> <?php echo e($label); ?></label>
        <?php endforeach; ?>
        <button class="btn btn-small" type="submit"><?php echo e(t('notif.settings_save')); ?></button>
      </form>
    </details>
    <?php endif; ?>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($unread > 0): ?>
    <form method="post" action="notifications.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="alle_gelesen">
      <button class="btn btn-small" type="submit"><?php echo e(t('notif.mark_all_read')); ?></button>
    </form>
    <?php endif; ?>
    <?php if ($groups === []): ?>
      <p class="muted"><?php echo e(t('notif.none')); ?></p>
    <?php else: ?>
      <ul class="notif-page-list">
        <?php foreach ($groups as $g): ?>
        <li class="<?php echo $g['unread'] > 0 ? 'notif-unread' : ''; ?>">
          <a href="<?php echo e((string) $g['link']); ?>"><strong><?php echo e((string) $g['summary']); ?></strong></a>
          <?php if ($g['count'] > 1): ?><span class="notif-group-count"><?php echo (int) $g['count']; ?>×</span><?php endif; ?>
          <span class="muted small"><?php echo e(formatDate((string) $g['created_at'])); ?> · <?php echo e((string) $g['type']); ?><?php if ($g['unread'] > 0 && $g['count'] > 1): ?> · <?php echo (int) $g['unread']; ?> <?php echo e(t('notif.unread')); ?><?php endif; ?></span>
          <span class="notif-page-actions">
            <?php if ($g['unread'] > 0): ?>
            <form method="post" action="notifications.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="gruppe_gelesen">
              <input type="hidden" name="ids" value="<?php echo e(implode(',', $g['ids'])); ?>">
              <button class="btn btn-small btn-ghost" type="submit"><?php echo e(t('notif.mark_read')); ?></button>
            </form>
            <?php endif; ?>
            <form method="post" action="notifications.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="gruppe_loeschen">
              <input type="hidden" name="ids" value="<?php echo e(implode(',', $g['ids'])); ?>">
              <button class="btn btn-small btn-ghost" type="submit"><?php echo e(t('notif.delete')); ?></button>
            </form>
          </span>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
