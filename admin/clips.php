<?php
// v8.3.0 Admin: Clips moderieren (ein-/ausblenden, Featured, löschen inkl. Dateien).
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
    } elseif ($action === 'featured') {
        $pdo->prepare('UPDATE {clips} SET featured = 1 - featured WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Featured-Status umgeschaltet.';
    } elseif ($action === 'loeschen') {
        $stmt = $pdo->prepare('SELECT file_path, cover_path FROM {clips} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if ($row !== false) {
            foreach (['file_path', 'cover_path'] as $col) {
                if (!empty($row[$col]) && is_file(__DIR__ . '/../' . (string) $row[$col])) { @unlink(__DIR__ . '/../' . (string) $row[$col]); }
            }
        }
        foreach (['clip_likes', 'clip_comments', 'clip_saves', 'clip_views'] as $t) {
            try { $pdo->prepare('DELETE FROM {' . $t . '} WHERE clip_id = :id')->execute([':id' => $id]); } catch (Throwable $ex) {}
        }
        try { $pdo->prepare('UPDATE {wall_posts} SET clip_id = NULL WHERE clip_id = :id')->execute([':id' => $id]); } catch (Throwable $ex) {}
        $pdo->prepare('DELETE FROM {clips} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Clip gelöscht.';
    }
}
$rows = $pdo->query('SELECT c.*, m.username, m.display_name, (SELECT COUNT(*) FROM {clip_likes} l WHERE l.clip_id = c.id) AS like_count, (SELECT COUNT(*) FROM {clip_comments} cc WHERE cc.clip_id = c.id) AS comment_count, (SELECT COUNT(*) FROM {reports} r WHERE r.target_type = \'clip\' AND r.target_id = c.id AND r.status = \'open\') AS report_count FROM {clips} c JOIN {members} m ON m.id = c.member_id ORDER BY report_count DESC, c.created_at DESC, c.id DESC')->fetchAll();
admin_page_start('Clips', 'clips', [
    'subtitle' => 'Clips-Feed (TikTok-Style, Uploads + Links) — ein-/ausblenden, Featured setzen oder löschen. Offene Meldungen stehen oben.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Datum</th><th>Titel</th><th>Plattform</th><th>Autor</th><th>Statistik</th><th>Sichtbar</th><th>Aktionen</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?php echo e(formatDate($r['created_at'])); ?></td>
          <td><strong><?php echo e($r['title']); ?></strong><br><a class="muted small" href="<?php echo e($r['url']); ?>" target="_blank" rel="noopener"><?php echo e(mb_strlen((string) $r['url']) > 60 ? mb_substr((string) $r['url'], 0, 57) . '…' : (string) $r['url']); ?> ↗</a></td>
          <td><?php echo e($r['platform']); ?></td>
          <td><?php echo e($r['display_name']); ?><br><span class="muted small">@<?php echo e($r['username']); ?></span></td>
          <td>♥ <?php echo (int) $r['like_count']; ?> · 💬 <?php echo (int) $r['comment_count']; ?> · 👁 <?php echo (int) ($r['views'] ?? 0); ?><?php if ((int) $r['report_count'] > 0): ?><br><?php echo admin_badge('⚑ ' . (int) $r['report_count'] . ' Meldung(en)', 'warn'); ?><?php endif; ?><?php if (!empty($r['featured'])): ?><br><?php echo admin_badge('⭐ Featured', 'ok'); ?><?php endif; ?></td>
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
              <form method="post" action="clips.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="featured"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="btn btn-small btn-secondary" type="submit"><?php echo !empty($r['featured']) ? 'Featured aus' : '⭐ Featured'; ?></button>
              </form>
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
