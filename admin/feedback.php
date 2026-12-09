<?php
// v5 Admin: Feedback-Board — Status setzen (offen / in Arbeit / umgesetzt /
// abgelehnt) und löschen.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/community.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if (in_array($action, ['open', 'in_progress', 'done', 'declined'], true)) {
        $row = $pdo->prepare('SELECT member_id, title FROM {feedback_posts} WHERE id = :id LIMIT 1');
        $row->execute([':id' => $id]);
        $fb = $row->fetch();
        $pdo->prepare('UPDATE {feedback_posts} SET status = :st WHERE id = :id')->execute([':st' => $action, ':id' => $id]);
        $msg = 'Status gesetzt: ' . feedbackStatusLabel($action) . '.';
        auditLog('feedback_status', 'Feedback #' . $id . ' Status → ' . feedbackStatusLabel($action) . '.');
        // v6.3: Benachrichtigung an den Ersteller (nur bei Statuswechsel).
        if ($fb !== false) {
            require_once __DIR__ . '/../includes/notifications.php';
            notifyMember((int) $fb['member_id'], 'feedback_status', null, $id, 'Dein Feedback „' . mb_substr((string) $fb['title'], 0, 80) . '" hat jetzt den Status: ' . feedbackStatusLabel($action) . '.', 'feedback.php');
        }
    } elseif ($action === 'loeschen') {
        $pdo->prepare('DELETE FROM {feedback_likes} WHERE feedback_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM {feedback_posts} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Feedback gelöscht.';
        // v6.4: Löschen im Audit-Log.
        auditLog('feedback_geloescht', 'Feedback #' . $id . ' gelöscht.');
    }
}
$filter = (string) ($_GET['status'] ?? '');
if (!in_array($filter, ['open', 'in_progress', 'done', 'declined'], true)) {
    $filter = '';
}
$params = [];
$where = '1 = 1';
if ($filter !== '') {
    $where = 'f.status = :st';
    $params[':st'] = $filter;
}
$stmt = $pdo->prepare('SELECT f.*, m.username, m.display_name,'
    . ' (SELECT COUNT(*) FROM {feedback_likes} l WHERE l.feedback_id = f.id) AS like_count'
    . ' FROM {feedback_posts} f JOIN {members} m ON m.id = f.member_id WHERE ' . $where
    . ' ORDER BY f.created_at DESC, f.id DESC');
$stmt->execute($params);
$rows = $stmt->fetchAll();
admin_page_start('Feedback', 'feedback', [
    'subtitle' => 'Ideen und Feedback der Mitglieder — Status setzen oder löschen.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<form method="get" action="feedback.php" class="filter-bar">
  <select name="status" aria-label="Nach Status filtern">
    <option value="">Alle Status</option>
    <?php foreach (['open' => 'Offen', 'in_progress' => 'In Arbeit', 'done' => 'Umgesetzt', 'declined' => 'Abgelehnt'] as $s => $label): ?>
      <option value="<?php echo $s; ?>"<?php echo $filter === $s ? ' selected' : ''; ?>><?php echo $label; ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-small" type="submit">Filtern</button>
</form>
<div class="card">
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Datum</th><th>Titel</th><th>Autor</th><th>♥</th><th>Status</th><th>Aktionen</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?php echo e(formatDate($r['created_at'])); ?></td>
          <td><strong><?php echo e($r['title']); ?></strong><br><span class="muted small"><?php echo e(mb_strlen((string) $r['content']) > 100 ? mb_substr((string) $r['content'], 0, 97) . '…' : (string) $r['content']); ?></span></td>
          <td><?php echo e($r['display_name']); ?><br><span class="muted small">@<?php echo e($r['username']); ?></span></td>
          <td>♥ <?php echo (int) $r['like_count']; ?></td>
          <td><?php echo $r['status'] === 'open' ? admin_badge('Offen', 'warn') : ($r['status'] === 'in_progress' ? admin_badge('In Arbeit', 'info') : ($r['status'] === 'done' ? admin_badge('Umgesetzt', 'ok') : admin_badge('Abgelehnt', 'muted'))); ?></td>
          <td>
            <div class="table-actions">
              <form method="post" action="feedback.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <select name="action" aria-label="Status wählen" onchange="this.form.submit()">
                  <option value="">Status …</option>
                  <option value="open">Offen</option>
                  <option value="in_progress">In Arbeit</option>
                  <option value="done">Umgesetzt</option>
                  <option value="declined">Abgelehnt</option>
                </select>
                <button class="btn btn-small btn-secondary" type="submit">Setzen</button>
              </form>
              <form method="post" action="feedback.php" class="inline-form" data-confirm="Feedback wirklich löschen?">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="btn btn-small btn-danger" type="submit">Löschen</button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ($rows === []): ?><p class="muted">Kein Feedback gefunden.</p><?php endif; ?>
  </div>
</div>
<?php admin_page_end(); ?>
