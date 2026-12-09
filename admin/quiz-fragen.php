<?php
// Quizfrage anlegen / bearbeiten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$row = ['question' => '', 'answer_a' => '', 'answer_b' => '', 'answer_c' => '', 'answer_d' => '', 'correct' => 1, 'visible' => 1, 'sort_order' => 0];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {quiz_questions} WHERE id = :id');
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
    $correct = (int) ($_POST['correct'] ?? 1);
    if ($correct < 1 || $correct > 4) {
        $correct = 1;
    }
    $data = [
        ':question' => trim($_POST['question'] ?? ''),
        ':answer_a' => trim($_POST['answer_a'] ?? ''),
        ':answer_b' => trim($_POST['answer_b'] ?? ''),
        ':answer_c' => trim($_POST['answer_c'] ?? ''),
        ':answer_d' => trim($_POST['answer_d'] ?? ''),
        ':correct' => $correct,
        ':visible' => isset($_POST['visible']) ? 1 : 0,
        ':sort_order' => (int) ($_POST['sort_order'] ?? 0),
    ];
    if ($data[':question'] === '') {
        $msg = 'Frage ist Pflicht.';
    } elseif ($data[':answer_a'] === '' || $data[':answer_b'] === '' || $data[':answer_c'] === '' || $data[':answer_d'] === '') {
        $msg = 'Alle vier Antworten sind Pflicht.';
    } elseif ($id > 0) {
        $data[':id'] = $id;
        $pdo->prepare('UPDATE {quiz_questions} SET question=:question, answer_a=:answer_a, answer_b=:answer_b, answer_c=:answer_c, answer_d=:answer_d, correct=:correct, visible=:visible, sort_order=:sort_order WHERE id=:id')->execute($data);
        $msg = 'Quizfrage gespeichert.';
    } else {
        $pdo->prepare('INSERT INTO {quiz_questions} (question, answer_a, answer_b, answer_c, answer_d, correct, visible, sort_order) VALUES (:question, :answer_a, :answer_b, :answer_c, :answer_d, :correct, :visible, :sort_order)')->execute($data);
        $id = (int) $pdo->lastInsertId();
        $msg = 'Quizfrage angelegt.';
    }
    $row = array_merge($row, ['question' => $data[':question'], 'answer_a' => $data[':answer_a'], 'answer_b' => $data[':answer_b'], 'answer_c' => $data[':answer_c'], 'answer_d' => $data[':answer_d'], 'correct' => $data[':correct'], 'visible' => $data[':visible'], 'sort_order' => $data[':sort_order']]);
}
?>
<?php admin_page_start(($id > 0 ? 'Quizfrage bearbeiten' : 'Neue Quizfrage'), 'quiz', [
    'actions' => '<a class="btn btn-ghost" href="quiz.php">← Zurück zu Quiz</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="quiz-fragen.php<?php echo $id > 0 ? '?id=' . $id : ''; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Frage *<textarea name="question" rows="3" required><?php echo e((string) $row['question']); ?></textarea></label>
  <label>Antwort A *<input type="text" name="answer_a" required maxlength="255" value="<?php echo e((string) $row['answer_a']); ?>"></label>
  <label>Antwort B *<input type="text" name="answer_b" required maxlength="255" value="<?php echo e((string) $row['answer_b']); ?>"></label>
  <label>Antwort C *<input type="text" name="answer_c" required maxlength="255" value="<?php echo e((string) $row['answer_c']); ?>"></label>
  <label>Antwort D *<input type="text" name="answer_d" required maxlength="255" value="<?php echo e((string) $row['answer_d']); ?>"></label>
  <label>Richtige Antwort
    <select name="correct">
      <?php foreach ([1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D'] as $value => $letter): ?>
      <option value="<?php echo $value; ?>" <?php echo (int) $row['correct'] === $value ? 'selected' : ''; ?>><?php echo e($letter); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Reihenfolge<input type="number" name="sort_order" value="<?php echo (int) $row['sort_order']; ?>"></label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $row['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
  <a href="quiz.php">Zurück zur Liste</a>
</form>
</div>
<?php admin_page_end(); ?>
