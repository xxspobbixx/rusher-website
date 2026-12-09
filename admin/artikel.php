<?php
// Artikel verwalten (Liste + Löschen per POST + CSRF).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $stmt = $pdo->prepare('DELETE FROM {articles} WHERE id = :id');
    $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
    $msg = 'Artikel gelöscht.';
}
$rows = $pdo->query('SELECT * FROM {articles} ORDER BY published_at DESC, id DESC')->fetchAll();
?>
<?php admin_page_start('Artikel', 'artikel', [
    'actions' => '<a class="btn" href="artikel-bearbeiten.php">+ Neuer Artikel</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Titel</th><th>Kategorie</th><th>Sichtbar</th><th>Datum</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e($r['title']); ?></td>
  <td><?php echo e($r['category']); ?></td>
  <td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td><?php echo e(formatDate($r['published_at'])); ?></td>
  <td>
    <a class="btn btn-small" href="artikel-bearbeiten.php?id=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <form method="post" action="artikel.php" class="inline-form" data-confirm="Artikel wirklich löschen?">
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
<?php if ($rows === []): ?><p class="muted">Noch keine Artikel vorhanden.</p><?php endif; ?>
<?php admin_page_end(); ?>
