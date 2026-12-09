<?php
// Events / Gewinnspiele verwalten (Liste + Löschen per POST + CSRF).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $stmt = $pdo->prepare('DELETE FROM {events} WHERE id = :id');
    $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
    $msg = 'Event gelöscht.';
}
$rows = $pdo->query('SELECT e.*, (SELECT COUNT(*) FROM {giveaway_entries} g WHERE g.event_id = e.id) AS entries FROM {events} e ORDER BY e.event_date DESC, e.id DESC')->fetchAll();
?>
<?php admin_page_start('Events & Gewinnspiele', 'events', [
    'actions' => '<a class="btn" href="events-bearbeiten.php">+ Neues Event</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Titel</th><th>Typ</th><th>Datum</th><th>Ort</th><th>Sichtbar</th><th>Teilnahmen</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e($r['title']); ?></td>
  <td><?php echo e($r['type'] === 'gewinnspiel' ? 'Gewinnspiel' : 'Event'); ?></td>
  <td><?php echo e(formatDate($r['event_date'])); ?></td>
  <td><?php echo e($r['location']); ?></td>
  <td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td><?php echo (int) $r['entries']; ?></td>
  <td>
    <a class="btn btn-small" href="events-bearbeiten.php?id=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <form method="post" action="events.php" class="inline-form" data-confirm="Event wirklich löschen?">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button type="submit" class="btn btn-small btn-danger">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php if ($rows === []): ?><p class="muted">Noch keine Events vorhanden.</p><?php endif; ?>
<?php admin_page_end(); ?>
