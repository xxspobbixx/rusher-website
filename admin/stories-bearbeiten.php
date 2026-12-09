<?php
// Story anlegen / bearbeiten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$row = ['title' => '', 'text' => '', 'link' => '', 'visible' => 1, 'sort_order' => 0];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {stories} WHERE id = :id');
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
        ':text' => trim($_POST['text'] ?? ''),
        ':link' => trim($_POST['link'] ?? ''),
        ':visible' => isset($_POST['visible']) ? 1 : 0,
        ':sort_order' => (int) ($_POST['sort_order'] ?? 0),
    ];
    if ($data[':title'] === '') {
        $msg = 'Titel ist Pflicht.';
    } elseif ($data[':text'] === '') {
        $msg = 'Text ist Pflicht.';
    } elseif (mb_strlen($data[':text']) > 500) {
        $msg = 'Text darf höchstens 500 Zeichen lang sein.';
    } elseif ($id > 0) {
        $data[':id'] = $id;
        $pdo->prepare('UPDATE {stories} SET title=:title, text=:text, link=:link, visible=:visible, sort_order=:sort_order WHERE id=:id')->execute($data);
        $msg = 'Story gespeichert.';
    } else {
        $pdo->prepare('INSERT INTO {stories} (title, text, link, visible, sort_order) VALUES (:title, :text, :link, :visible, :sort_order)')->execute($data);
        $id = (int) $pdo->lastInsertId();
        $msg = 'Story angelegt.';
    }
    $row = array_merge($row, ['title' => $data[':title'], 'text' => $data[':text'], 'link' => $data[':link'], 'visible' => $data[':visible'], 'sort_order' => $data[':sort_order']]);
}
?>
<?php admin_page_start(($id > 0 ? 'Story bearbeiten' : 'Neue Story'), 'stories', [
    'actions' => '<a class="btn btn-ghost" href="stories.php">← Zurück zu Stories</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="stories-bearbeiten.php<?php echo $id > 0 ? '?id=' . $id : ''; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Titel *<input type="text" name="title" required maxlength="100" value="<?php echo e((string) $row['title']); ?>"></label>
  <label>Text * (max. 500 Zeichen)<textarea name="text" rows="4" required maxlength="500"><?php echo e((string) $row['text']); ?></textarea></label>
  <label>Link<input type="url" name="link" maxlength="500" value="<?php echo e((string) $row['link']); ?>"></label>
  <label>Reihenfolge<input type="number" name="sort_order" value="<?php echo (int) $row['sort_order']; ?>"></label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $row['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
  <a href="stories.php">Zurück zur Liste</a>
</form>
</div>
<?php admin_page_end(); ?>
