<?php
// Gästebuch verwalten (Freigeben / Sperren / Löschen per POST + CSRF).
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
    if ($action === 'approve') {
        $stmt = $pdo->prepare('UPDATE {guestbook} SET approved = 1 WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $msg = 'Eintrag freigegeben.';
    } elseif ($action === 'unapprove') {
        $stmt = $pdo->prepare('UPDATE {guestbook} SET approved = 0 WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $msg = 'Eintrag gesperrt.';
    } elseif ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM {guestbook} WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $msg = 'Eintrag gelöscht.';
        // v6.4: Löschen im Audit-Log.
        auditLog('gaestebuch_geloescht', 'Gästebuch-Eintrag #' . $id . ' gelöscht.');
    }
}
$gbFilter = (string) ($_GET['status'] ?? '');
if (!in_array($gbFilter, ['offen', 'frei'], true)) { $gbFilter = ''; }
$gbWhere = $gbFilter === 'offen' ? 'WHERE approved = 0' : ($gbFilter === 'frei' ? 'WHERE approved = 1' : '');
$rows = $pdo->query('SELECT * FROM {guestbook} ' . $gbWhere . ' ORDER BY created_at DESC, id DESC')->fetchAll();
?>
<?php admin_page_start('Gästebuch', 'gaestebuch'); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<form method="get" action="gaestebuch.php" class="filter-bar">
  <select name="status" aria-label="Nach Status filtern">
    <option value="">Alle Einträge</option>
    <option value="offen"<?php echo $gbFilter === 'offen' ? ' selected' : ''; ?>>Nur offene (wartet auf Freigabe)</option>
    <option value="frei"<?php echo $gbFilter === 'frei' ? ' selected' : ''; ?>>Nur freigegebene</option>
  </select>
  <button class="btn btn-small" type="submit">Filtern</button>
</form>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Name</th><th>Nachricht</th><th>Datum</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e($r['name']); ?></td>
  <td><?php echo e(mb_strlen((string) $r['message']) > 120 ? mb_substr((string) $r['message'], 0, 117) . '…' : (string) $r['message']); ?></td>
  <td><?php echo e(formatDate($r['created_at'])); ?></td>
  <td><?php echo $r['approved'] ? admin_badge('Freigegeben', 'ok') : admin_badge('Ausstehend', 'warn'); ?></td>
  <td>
    <?php if ($r['approved']): ?>
    <form method="post" action="gaestebuch.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="unapprove">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button type="submit" class="btn btn-small btn-danger">Sperren</button>
    </form>
    <?php else: ?>
    <form method="post" action="gaestebuch.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="approve">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small" type="submit">Freigeben</button>
    </form>
    <?php endif; ?>
    <form method="post" action="gaestebuch.php" class="inline-form" data-confirm="Eintrag wirklich löschen?">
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
<?php if ($rows === []): ?><p class="muted">Noch keine Gästebuch-Einträge vorhanden.</p><?php endif; ?>
<?php admin_page_end(); ?>
