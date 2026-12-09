<?php
// RSS-/Atom-Feeds verwalten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM {rss_feeds} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Feed gelöscht.';
    } elseif ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $data = [
            ':title' => trim($_POST['title'] ?? ''),
            ':url' => trim($_POST['url'] ?? ''),
            ':active' => isset($_POST['active']) ? 1 : 0,
            ':sort_order' => (int) ($_POST['sort_order'] ?? 0),
        ];
        if ($data[':title'] !== '' && filter_var($data[':url'], FILTER_VALIDATE_URL)) {
            if ($id > 0) {
                $data[':id'] = $id;
                $pdo->prepare('UPDATE {rss_feeds} SET title=:title, url=:url, active=:active, sort_order=:sort_order WHERE id=:id')->execute($data);
            } else {
                $pdo->prepare('INSERT INTO {rss_feeds} (title, url, active, sort_order) VALUES (:title, :url, :active, :sort_order)')->execute($data);
            }
            $msg = 'Feed gespeichert.';
        } else {
            $msg = 'Bitte Titel und eine gültige Feed-URL angeben.';
        }
    }
}
$editId = (int) ($_GET['edit'] ?? 0);
$edit = ['id' => 0, 'title' => '', 'url' => '', 'active' => 1, 'sort_order' => 0];
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {rss_feeds} WHERE id = :id');
    $stmt->execute([':id' => $editId]);
    $found = $stmt->fetch();
    if ($found) {
        $edit = $found;
    }
}
$rows = $pdo->query('SELECT * FROM {rss_feeds} ORDER BY sort_order ASC, id ASC')->fetchAll();
?>
<?php admin_page_start('RSS-Feeds', 'feeds', [
    'subtitle' => 'Feeds werden auf der News-Seite geladen (30-Minuten-Cache). Nur Titel, Auszug und Link werden angezeigt.',
]); ?>
<p class="muted">Feeds werden auf der News-Seite geladen (30-Minuten-Cache). Nur Titel, Auszug und Link werden angezeigt.</p>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="feeds.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
  <label>Titel *<input type="text" name="title" required value="<?php echo e((string) $edit['title']); ?>"></label>
  <label>Feed-URL *<input type="url" name="url" required placeholder="https://example.com/feed.xml" value="<?php echo e((string) $edit['url']); ?>"></label>
  <label>Reihenfolge<input type="number" name="sort_order" value="<?php echo (int) $edit['sort_order']; ?>"></label>
  <label class="check"><input type="checkbox" name="active" value="1" <?php echo $edit['active'] ? 'checked' : ''; ?>> Aktiv</label>
  <button class="btn" type="submit">Speichern</button>
</form>
</div>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Titel</th><th>URL</th><th>Aktiv</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?php echo e($r['title']); ?></td><td><?php echo e($r['url']); ?></td><td><?php echo $r['active'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
<td><a class="btn btn-small" href="feeds.php?edit=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
<form method="post" action="feeds.php" class="inline-form" data-confirm="Feed wirklich löschen?">
<input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
<button type="submit" class="btn btn-small btn-danger">Löschen</button></form></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php admin_page_end(); ?>
