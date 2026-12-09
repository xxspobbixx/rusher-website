<?php
// v4 Admin: Shoutbox moderieren (Einträge löschen).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ((string) ($_POST['action'] ?? '') === 'loeschen') {
        $pdo->prepare('DELETE FROM {shoutbox} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Eintrag gelöscht.';
    }
}
$rows = $pdo->query("SELECT s.*, m.username, m.display_name FROM {shoutbox} s JOIN {members} m ON m.id = s.member_id ORDER BY s.created_at DESC, s.id DESC LIMIT 100")->fetchAll();
?>
<?php admin_page_start('Shoutbox', 'shoutbox', [
    'subtitle' => 'Kurze Mitglieder-Nachrichten (max. 200 Zeichen). Löschen nur hier oder als Moderator direkt in der Shoutbox.',
]); ?>
<p class="muted">Kurze Mitglieder-Nachrichten (max. 200 Zeichen). Löschen nur hier oder als Moderator direkt in der Shoutbox.</p>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($rows === []): ?><p class="muted">Keine Einträge.</p>
<?php else: ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Datum</th><th>Mitglied</th><th>Nachricht</th><th>Aktion</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e(formatDate($r['created_at'])); ?></td>
  <td><?php echo e($r['display_name']); ?> <span class="muted small">@<?php echo e($r['username']); ?></span></td>
  <td><?php echo e($r['message']); ?></td>
  <td>
    <form method="post" action="shoutbox.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
