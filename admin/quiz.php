<?php
// Quizfragen verwalten (Liste + Löschen per POST + CSRF).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $stmt = $pdo->prepare('DELETE FROM {quiz_questions} WHERE id = :id');
    $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
    $msg = 'Quizfrage gelöscht.';
}
$rows = $pdo->query('SELECT * FROM {quiz_questions} ORDER BY sort_order ASC, id ASC')->fetchAll();
$letters = [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D'];
?>
<?php admin_page_start('Quizfragen', 'quiz', [
    'actions' => '<a class="btn" href="quiz-fragen.php">+ Neue Frage</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Frage</th><th>Richtige Antwort</th><th>Sichtbar</th><th>Reihenfolge</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e(mb_strlen((string) $r['question']) > 80 ? mb_substr((string) $r['question'], 0, 77) . '…' : (string) $r['question']); ?></td>
  <td><?php echo e($letters[(int) $r['correct']] ?? '–'); ?></td>
  <td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td><?php echo (int) $r['sort_order']; ?></td>
  <td>
    <a class="btn btn-small" href="quiz-fragen.php?id=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <form method="post" action="quiz.php" class="inline-form" data-confirm="Quizfrage wirklich löschen?">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button type="submit" class="btn btn-small btn-danger">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php if ($rows === []): ?><p class="muted">Noch keine Quizfragen vorhanden.</p><?php endif; ?>
<?php admin_page_end(); ?>
