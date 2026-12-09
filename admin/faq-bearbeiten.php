<?php
// FAQ-Eintrag anlegen / bearbeiten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$row = ['question' => '', 'answer' => '', 'visible' => 1, 'sort_order' => 0];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {faq} WHERE id = :id');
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
        ':question' => trim($_POST['question'] ?? ''),
        ':answer' => trim($_POST['answer'] ?? ''),
        ':visible' => isset($_POST['visible']) ? 1 : 0,
        ':sort_order' => (int) ($_POST['sort_order'] ?? 0),
    ];
    if ($data[':question'] === '') {
        $msg = 'Frage ist Pflicht.';
    } elseif ($data[':answer'] === '') {
        $msg = 'Antwort ist Pflicht.';
    } elseif ($id > 0) {
        $data[':id'] = $id;
        $pdo->prepare('UPDATE {faq} SET question=:question, answer=:answer, visible=:visible, sort_order=:sort_order WHERE id=:id')->execute($data);
        $msg = 'FAQ-Eintrag gespeichert.';
    } else {
        $pdo->prepare('INSERT INTO {faq} (question, answer, visible, sort_order) VALUES (:question, :answer, :visible, :sort_order)')->execute($data);
        $id = (int) $pdo->lastInsertId();
        $msg = 'FAQ-Eintrag angelegt.';
    }
    $row = array_merge($row, ['question' => $data[':question'], 'answer' => $data[':answer'], 'visible' => $data[':visible'], 'sort_order' => $data[':sort_order']]);
}
?>
<?php admin_page_start(($id > 0 ? 'FAQ-Eintrag bearbeiten' : 'Neue FAQ-Frage'), 'faq', [
    'actions' => '<a class="btn btn-ghost" href="faq.php">← Zurück zu FAQ</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="faq-bearbeiten.php<?php echo $id > 0 ? '?id=' . $id : ''; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Frage *<input type="text" name="question" required maxlength="255" value="<?php echo e((string) $row['question']); ?>"></label>
  <label>Antwort *<textarea name="answer" rows="6" required><?php echo e((string) $row['answer']); ?></textarea></label>
  <label>Reihenfolge<input type="number" name="sort_order" value="<?php echo (int) $row['sort_order']; ?>"></label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $row['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
  <a href="faq.php">Zurück zur Liste</a>
</form>
</div>
<?php admin_page_end(); ?>
