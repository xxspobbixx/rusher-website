<?php
// Projekt anlegen / bearbeiten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$row = ['title' => '', 'category' => '', 'description' => '', 'tags' => '', 'url' => '', 'visible' => 1, 'sort_order' => 0];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {projects} WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $found = $stmt->fetch();
    if ($found) {
        $row = $found;
    } else {
        $id = 0;
    }
}
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $data = [
        ':title' => trim($_POST['title'] ?? ''),
        ':category' => trim($_POST['category'] ?? ''),
        ':description' => trim($_POST['description'] ?? ''),
        ':tags' => trim($_POST['tags'] ?? ''),
        ':url' => trim($_POST['url'] ?? ''),
        ':visible' => isset($_POST['visible']) ? 1 : 0,
        ':sort_order' => (int) ($_POST['sort_order'] ?? 0),
    ];
    if ($data[':title'] === '') {
        $msg = 'Titel ist Pflicht.';
    } elseif ($id > 0) {
        $data[':id'] = $id;
        $pdo->prepare('UPDATE {projects} SET title=:title, category=:category, description=:description, tags=:tags, url=:url, visible=:visible, sort_order=:sort_order WHERE id=:id')->execute($data);
        $msg = 'Projekt gespeichert.';
    } else {
        $pdo->prepare('INSERT INTO {projects} (title, category, description, tags, url, visible, sort_order) VALUES (:title, :category, :description, :tags, :url, :visible, :sort_order)')->execute($data);
        $id = (int) $pdo->lastInsertId();
        $msg = 'Projekt angelegt.';
    }
    $row = array_merge($row, ['title' => $data[':title'], 'category' => $data[':category'], 'description' => $data[':description'], 'tags' => $data[':tags'], 'url' => $data[':url'], 'visible' => $data[':visible'], 'sort_order' => $data[':sort_order']]);
}
?>
<?php admin_page_start(($id > 0 ? 'Projekt bearbeiten' : 'Neues Projekt'), 'projekte', [
    'actions' => '<a class="btn btn-ghost" href="projekte.php">← Zurück zu Projekte</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="projekt-bearbeiten.php<?php echo $id > 0 ? '?id=' . $id : ''; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Titel *<input type="text" name="title" required value="<?php echo e((string) $row['title']); ?>"></label>
  <label>Kategorie<input type="text" name="category" placeholder="z. B. Webprojekte" value="<?php echo e((string) $row['category']); ?>"></label>
  <label>Beschreibung<textarea name="description" rows="4"><?php echo e((string) $row['description']); ?></textarea></label>
  <label>Tags (kommagetrennt)<input type="text" name="tags" value="<?php echo e((string) $row['tags']); ?>"></label>
  <label>URL<input type="url" name="url" value="<?php echo e((string) $row['url']); ?>"></label>
  <label>Reihenfolge<input type="number" name="sort_order" value="<?php echo (int) $row['sort_order']; ?>"></label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $row['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
  <a href="projekte.php">Zurück zur Liste</a>
</form>
</div>
<?php admin_page_end(); ?>
