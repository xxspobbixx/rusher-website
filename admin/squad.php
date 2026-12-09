<?php
// Squad verwalten (Liste + Löschen per POST + CSRF).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $stmt = $pdo->prepare('DELETE FROM {squad_members} WHERE id = :id');
    $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
    $msg = 'Squad-Mitglied gelöscht.';
}
$rows = $pdo->query('SELECT * FROM {squad_members} ORDER BY sort_order ASC, id ASC')->fetchAll();
?>
<?php admin_page_start('Squad', 'squad', [
    'actions' => '<a class="btn" href="squad-bearbeiten.php">+ Neues Squad-Mitglied</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Name</th><th>Rolle</th><th>Spiel</th><th>Sichtbar</th><th>Reihenfolge</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e($r['name']); ?></td>
  <td><?php echo e($r['role']); ?></td>
  <td><?php echo e($r['game']); ?></td>
  <td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td><?php echo (int) $r['sort_order']; ?></td>
  <td>
    <a class="btn btn-small" href="squad-bearbeiten.php?id=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <form method="post" action="squad.php" class="inline-form" data-confirm="Squad-Mitglied wirklich löschen?">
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
<?php if ($rows === []): ?><p class="muted">Noch keine Squad-Mitglieder vorhanden.</p><?php endif; ?>
<?php admin_page_end(); ?>
