<?php
// Links verwalten (Titel, URL, Gruppe, sichtbar, Reihenfolge).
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
        $pdo->prepare('DELETE FROM {links} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Link gelöscht.';
    } elseif ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $data = [
            ':title' => trim($_POST['title'] ?? ''),
            ':url' => trim($_POST['url'] ?? ''),
            ':group' => trim($_POST['group'] ?? 'social'),
            ':visible' => isset($_POST['visible']) ? 1 : 0,
            ':sort_order' => (int) ($_POST['sort_order'] ?? 0),
        ];
        if ($data[':title'] !== '' && filter_var($data[':url'], FILTER_VALIDATE_URL)) {
            if ($id > 0) {
                $data[':id'] = $id;
                $pdo->prepare('UPDATE {links} SET title=:title, url=:url, `group`=:group, visible=:visible, sort_order=:sort_order WHERE id=:id')->execute($data);
            } else {
                $pdo->prepare('INSERT INTO {links} (title, url, `group`, visible, sort_order) VALUES (:title, :url, :group, :visible, :sort_order)')->execute($data);
            }
            $msg = 'Link gespeichert.';
        } else {
            $msg = 'Bitte Titel und eine gültige URL angeben.';
        }
    }
}
$editId = (int) ($_GET['edit'] ?? 0);
$edit = ['id' => 0, 'title' => '', 'url' => '', 'group' => 'social', 'visible' => 1, 'sort_order' => 0];
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {links} WHERE id = :id');
    $stmt->execute([':id' => $editId]);
    $found = $stmt->fetch();
    if ($found) {
        $edit = $found;
    }
}
$rows = $pdo->query('SELECT * FROM {links} ORDER BY `group` ASC, sort_order ASC, id ASC')->fetchAll();
?>
<?php admin_page_start('Links', 'links', [
    'subtitle' => 'Gruppen: <code>stream</code> (Twitch/YouTube), <code>social</code> (Discord/GitHub u. a.), <code>skill</code> (Schwerpunkte auf „Über mich“).',
]); ?>
<p class="muted">Gruppen: <code>stream</code> (Twitch/YouTube), <code>social</code> (Discord/GitHub u. a.), <code>skill</code> (Schwerpunkte auf „Über mich“).</p>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="links.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>">
  <label>Titel *<input type="text" name="title" required value="<?php echo e((string) $edit['title']); ?>"></label>
  <label>URL *<input type="url" name="url" required value="<?php echo e((string) $edit['url']); ?>"></label>
  <label>Gruppe
    <select name="group">
      <?php foreach (['stream', 'social', 'skill'] as $g): ?>
        <option value="<?php echo $g; ?>" <?php echo $edit['group'] === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Reihenfolge<input type="number" name="sort_order" value="<?php echo (int) $edit['sort_order']; ?>"></label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $edit['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
</form>
</div>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Titel</th><th>Gruppe</th><th>URL</th><th>Sichtbar</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?php echo e($r['title']); ?></td><td><?php echo e($r['group']); ?></td><td><?php echo e($r['url']); ?></td><td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
<td><a class="btn btn-small" href="links.php?edit=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
<form method="post" action="links.php" class="inline-form" data-confirm="Link wirklich löschen?">
<input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
<button type="submit" class="btn btn-small btn-danger">Löschen</button></form></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php admin_page_end(); ?>
