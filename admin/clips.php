<?php
// v5 Admin: Clips-Feed moderieren (ein-/ausblenden, löschen).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'verstecken') {
        $pdo->prepare('UPDATE {clips} SET visible = 0 WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Clip ausgeblendet.';
    } elseif ($action === 'einblenden') {
        $pdo->prepare('UPDATE {clips} SET visible = 1 WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Clip wieder eingeblendet.';
    } elseif ($action === 'loeschen') {
        $pdo->prepare('DELETE FROM {clips} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Clip gelöscht.';
    }
}
$rows = $pdo->query('SELECT c.*, m.username, m.display_name FROM {clips} c JOIN {members} m ON m.id = c.member_id ORDER BY c.created_at DESC, c.id DESC')->fetchAll();
admin_page_start('Clips', 'clips', [
    'subtitle' => 'Clips-Feed (nur Link-Liste, kein Upload) — Einträge ein-/ausblenden oder löschen.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Datum</th><th>Titel</th><th>Plattform</th><th>Autor</th><th>Sichtbar</th><th>Aktionen</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?php echo e(formatDate($r['created_at'])); ?></td>
          <td><strong><?php echo e($r['title']); ?></strong><br><a class="muted small" href="<?php echo e($r['url']); ?>" target="_blank" rel="noopener"><?php echo e(mb_strlen((string) $r['url']) > 60 ? mb_substr((string) $r['url'], 0, 57) . '…' : (string) $r['url']); ?> ↗</a></td>
          <td><?php echo e($r['platform']); ?></td>
          <td><?php echo e($r['display_name']); ?><br><span class="muted small">@<?php echo e($r['username']); ?></span></td>
          <td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'warn'); ?></td>
          <td>
            <div class="table-actions">
              <?php if ($r['visible']): ?>
              <form method="post" action="clips.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="verstecken"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="btn btn-small btn-secondary" type="submit">Ausblenden</button>
              </form>
              <?php else: ?>
              <form method="post" action="clips.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="einblenden"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="btn btn-small" type="submit">Einblenden</button>
              </form>
              <?php endif; ?>
              <form method="post" action="clips.php" class="inline-form" data-confirm="Clip wirklich löschen?">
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
    <?php if ($rows === []): ?><p class="muted">Noch keine Clips vorhanden.</p><?php endif; ?>
  </div>
</div>
<?php admin_page_end(); ?>
