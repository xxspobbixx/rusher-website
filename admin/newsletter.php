<?php
// Newsletter-Abonnenten verwalten (Aktivieren / Deaktivieren / Löschen per POST + CSRF).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'activate') {
        $stmt = $pdo->prepare('UPDATE {newsletter_subscribers} SET active = 1 WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $msg = 'Abonnent aktiviert.';
    } elseif ($action === 'deactivate') {
        $stmt = $pdo->prepare('UPDATE {newsletter_subscribers} SET active = 0 WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $msg = 'Abonnent deaktiviert.';
    } elseif ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM {newsletter_subscribers} WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $msg = 'Abonnent gelöscht.';
    }
}
$rows = $pdo->query('SELECT * FROM {newsletter_subscribers} ORDER BY subscribed_at DESC, id DESC')->fetchAll();
?>
<?php admin_page_start('Newsletter-Abonnenten', 'newsletter', [
    'actions' => '<a class="btn" href="newsletter-export.php">CSV-Export (aktive Abonnenten)</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<p><a class="btn" href="newsletter-export.php">CSV-Export (aktive Abonnenten)</a></p>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>E-Mail</th><th>Name</th><th>Datum</th><th>Aktiv</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e($r['email']); ?></td>
  <td><?php echo e($r['name']); ?></td>
  <td><?php echo e(formatDate($r['subscribed_at'])); ?></td>
  <td><?php echo $r['active'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td>
    <?php if ($r['active']): ?>
    <form method="post" action="newsletter.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="deactivate">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Deaktivieren</button>
    </form>
    <?php else: ?>
    <form method="post" action="newsletter.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="activate">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small" type="submit">Aktivieren</button>
    </form>
    <?php endif; ?>
    <form method="post" action="newsletter.php" class="inline-form" data-confirm="Abonnent wirklich löschen?">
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
<?php if ($rows === []): ?><p class="muted">Noch keine Abonnenten vorhanden.</p><?php endif; ?>
<?php admin_page_end(); ?>
