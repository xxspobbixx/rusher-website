<?php
// Squad-Mitglied anlegen / bearbeiten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$row = ['name' => '', 'role' => '', 'game' => '', 'description' => '', 'url' => '', 'visible' => 1, 'sort_order' => 0];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {squad_members} WHERE id = :id');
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
        ':name' => trim($_POST['name'] ?? ''),
        ':role' => trim($_POST['role'] ?? ''),
        ':game' => trim($_POST['game'] ?? ''),
        ':description' => trim($_POST['description'] ?? ''),
        ':url' => trim($_POST['url'] ?? ''),
        ':visible' => isset($_POST['visible']) ? 1 : 0,
        ':sort_order' => (int) ($_POST['sort_order'] ?? 0),
    ];
    if ($data[':name'] === '') {
        $msg = 'Name ist Pflicht.';
    } elseif ($id > 0) {
        $data[':id'] = $id;
        $pdo->prepare('UPDATE {squad_members} SET name=:name, role=:role, game=:game, description=:description, url=:url, visible=:visible, sort_order=:sort_order WHERE id=:id')->execute($data);
        $msg = 'Squad-Mitglied gespeichert.';
    } else {
        $pdo->prepare('INSERT INTO {squad_members} (name, role, game, description, url, visible, sort_order) VALUES (:name, :role, :game, :description, :url, :visible, :sort_order)')->execute($data);
        $id = (int) $pdo->lastInsertId();
        $msg = 'Squad-Mitglied angelegt.';
    }
    $row = array_merge($row, ['name' => $data[':name'], 'role' => $data[':role'], 'game' => $data[':game'], 'description' => $data[':description'], 'url' => $data[':url'], 'visible' => $data[':visible'], 'sort_order' => $data[':sort_order']]);
}
?>
<?php admin_page_start(($id > 0 ? 'Squad-Mitglied bearbeiten' : 'Neues Squad-Mitglied'), 'squad', [
    'actions' => '<a class="btn btn-ghost" href="squad.php">← Zurück zu Squad</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="squad-bearbeiten.php<?php echo $id > 0 ? '?id=' . $id : ''; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Name *<input type="text" name="name" required maxlength="100" value="<?php echo e((string) $row['name']); ?>"></label>
  <label>Rolle<input type="text" name="role" maxlength="100" value="<?php echo e((string) $row['role']); ?>"></label>
  <label>Spiel<input type="text" name="game" maxlength="100" value="<?php echo e((string) $row['game']); ?>"></label>
  <label>Beschreibung<textarea name="description" rows="4"><?php echo e((string) $row['description']); ?></textarea></label>
  <label>URL<input type="url" name="url" maxlength="500" value="<?php echo e((string) $row['url']); ?>"></label>
  <label>Reihenfolge<input type="number" name="sort_order" value="<?php echo (int) $row['sort_order']; ?>"></label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $row['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
  <a href="squad.php">Zurück zur Liste</a>
</form>
</div>
<?php admin_page_end(); ?>
