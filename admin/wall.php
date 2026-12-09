<?php
// v5 Admin: Wall moderieren (ausblenden / einblenden / löschen).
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
    if ($action === 'verstecken') {
        $pdo->prepare("UPDATE {wall_posts} SET status = 'hidden' WHERE id = :id")->execute([':id' => $id]);
        $msg = 'Beitrag ausgeblendet.';
    } elseif ($action === 'einblenden') {
        $pdo->prepare("UPDATE {wall_posts} SET status = 'visible' WHERE id = :id")->execute([':id' => $id]);
        $msg = 'Beitrag wieder eingeblendet.';
    } elseif ($action === 'loeschen') {
        // v6.3: löscht auch Kommentare und die hochgeladene Bild-Datei.
        deleteWallPostCompletely($id);
        $msg = 'Beitrag gelöscht.';
        // v6.4: Löschen im Audit-Log.
        auditLog('wall_beitrag_geloescht', 'Wall-Beitrag #' . $id . ' gelöscht.');
    }
}
$filter = (string) ($_GET['status'] ?? '');
if (!in_array($filter, ['visible', 'hidden'], true)) {
    $filter = '';
}
$q = trim((string) ($_GET['q'] ?? ''));
$where = ['1 = 1'];
$params = [];
if ($filter !== '') {
    $where[] = 'p.status = :st';
    $params[':st'] = $filter;
}
if ($q !== '') {
    $where[] = '(p.content LIKE :q1 OR m.display_name LIKE :q2 OR m.username LIKE :q3)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}
$stmt = $pdo->prepare('SELECT p.*, m.username, m.display_name,'
    . ' (SELECT COUNT(*) FROM {wall_likes} l WHERE l.post_id = p.id) AS like_count,'
    . ' (SELECT COUNT(*) FROM {wall_reposts} r WHERE r.post_id = p.id) AS repost_count,'
    . ' (SELECT COUNT(*) FROM {wall_comments} c WHERE c.post_id = p.id) AS comment_count'
    . ' FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id WHERE ' . implode(' AND ', $where)
    . ' ORDER BY p.created_at DESC, p.id DESC LIMIT 100');
try {
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $ex) {
    // Alte DB ohne wall_comments-Tabelle → ohne Kommentar-Zähler laden.
    $stmt = $pdo->prepare('SELECT p.*, m.username, m.display_name,'
        . ' (SELECT COUNT(*) FROM {wall_likes} l WHERE l.post_id = p.id) AS like_count,'
        . ' (SELECT COUNT(*) FROM {wall_reposts} r WHERE r.post_id = p.id) AS repost_count'
        . ' FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id WHERE ' . implode(' AND ', $where)
        . ' ORDER BY p.created_at DESC, p.id DESC LIMIT 100');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}
admin_page_start('Wall', 'wall', [
    'subtitle' => 'Wall-Beiträge moderieren: ausblenden, einblenden oder löschen. Reposts sind Beiträge mit Verweis auf das Original.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<form method="get" action="wall.php" class="filter-bar">
  <input type="search" name="q" placeholder="Text oder Autor suchen …" value="<?php echo e($q); ?>">
  <select name="status" aria-label="Nach Status filtern">
    <option value="">Alle Status</option>
    <option value="visible"<?php echo $filter === 'visible' ? ' selected' : ''; ?>>Sichtbar</option>
    <option value="hidden"<?php echo $filter === 'hidden' ? ' selected' : ''; ?>>Ausgeblendet</option>
  </select>
  <button class="btn btn-small" type="submit">Filtern</button>
  <?php if ($q !== '' || $filter !== ''): ?><a class="btn btn-small btn-ghost" href="wall.php">Zurücksetzen</a><?php endif; ?>
</form>
<div class="card">
  <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Datum</th><th>Autor</th><th>Beitrag</th><th>Bild</th><th>Video</th><th>♥ / ↻ / 💬</th><th>Status</th><th>Aktionen</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?php echo e(formatDate($r['created_at'])); ?></td>
          <td><strong><?php echo e($r['display_name']); ?></strong><br><span class="muted small">@<?php echo e($r['username']); ?></span></td>
          <td><?php echo $r['repost_of'] ? '↻ Repost von Beitrag #' . (int) $r['repost_of'] : e(mb_strlen((string) $r['content']) > 140 ? mb_substr((string) $r['content'], 0, 137) . '…' : (string) $r['content']); ?></td>
          <td><?php if (!empty($r['image_path'])): ?><a href="<?php echo e('../' . $r['image_path']); ?>" target="_blank" rel="noopener"><img src="<?php echo e('../' . $r['image_path']); ?>" alt="Wall-Bild" style="max-width:80px;max-height:60px"></a><?php elseif (!empty($r['image_url'])): ?><a class="muted small" href="<?php echo e($r['image_url']); ?>" target="_blank" rel="noopener">Bild-URL ↗</a><?php else: ?>—<?php endif; ?></td>
          <td><?php $vEmb = wallVideoEmbed((string) ($r['video_url'] ?? '')); echo $vEmb !== null ? e($vEmb['provider']) . '<br><a class="muted small" href="' . e((string) $r['video_url']) . '" target="_blank" rel="noopener">Video ↗</a>' : '—'; ?></td>
          <td>♥ <?php echo (int) $r['like_count']; ?><br>↻ <?php echo (int) $r['repost_count']; ?><br>💬 <?php echo (int) ($r['comment_count'] ?? 0); ?></td>
          <td><?php echo $r['status'] === 'visible' ? admin_badge('Sichtbar', 'ok') : admin_badge('Ausgeblendet', 'warn'); ?></td>
          <td>
            <div class="table-actions">
              <?php if ($r['status'] === 'visible'): ?>
              <form method="post" action="wall.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="verstecken"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="btn btn-small btn-secondary" type="submit">Ausblenden</button>
              </form>
              <?php else: ?>
              <form method="post" action="wall.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="einblenden"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="btn btn-small" type="submit">Einblenden</button>
              </form>
              <?php endif; ?>
              <form method="post" action="wall.php" class="inline-form" data-confirm="Wall-Beitrag wirklich löschen?">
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
    <?php if ($rows === []): ?><p class="muted">Keine Wall-Beiträge gefunden.</p><?php endif; ?>
  </div>
</div>
<?php admin_page_end(); ?>
