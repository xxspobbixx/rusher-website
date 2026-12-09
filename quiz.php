<?php
// Quiz: Fragen aus der DB, eine pro Seite (Schritt per GET), Auswertung am Ende per POST.
// Kein JavaScript nötig für den Ablauf; JS zeigt nur den Fortschritt an.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$pageTitle = 'Quiz';
$active = 'quiz';
$questions = getQuizQuestions(10);
$total = count($questions);
$step = (int) ($_GET['step'] ?? 0);
$answers = [];
if (isset($_SESSION['quiz_answers']) && is_array($_SESSION['quiz_answers'])) {
    $answers = $_SESSION['quiz_answers'];
}
$result = null;
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'answer') {
    csrf_check();
    $qIndex = (int) ($_POST['q'] ?? 0);
    $choice = (int) ($_POST['choice'] ?? 0);
    if ($qIndex >= 0 && $qIndex < $total && $choice >= 1 && $choice <= 4) {
        $answers[$qIndex] = $choice;
        $_SESSION['quiz_answers'] = $answers;
        $step = $qIndex + 1;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'restart') {
    csrf_check();
    $answers = [];
    $_SESSION['quiz_answers'] = [];
    unset($_SESSION['quiz_points_awarded']);
    $step = 0;
}
if ($step >= $total && $total > 0) {
    $score = 0;
    foreach ($questions as $i => $q) {
        if (($answers[$i] ?? 0) === (int) $q['correct']) {
            $score++;
        }
    }
    $result = ['score' => $score, 'total' => $total];
    // v4: +2 Punkte je richtiger Antwort — nur für eingeloggte Mitglieder,
    // einmal pro Quiz-Runde (Session-Flag, damit Reload nicht doppelt zählt).
    $quizMember = currentMember();
    if ($quizMember !== null && $score > 0 && empty($_SESSION['quiz_points_awarded'])) {
        $_SESSION['quiz_points_awarded'] = $score;
        awardPoints((int) $quizMember['id'], 'quiz', $score * 2); // Einmal-Schutz: Session-Flag oben
        $result['points'] = $score * 2;
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Quiz · Teste dich</p>
    <h1>Gaming- &amp; Coding-Quiz</h1>
    <p class="muted"><?php echo $total; ?> Fragen rund um Gaming, PHP und Streaming. Eine Frage nach der anderen — am Ende gibt es dein Ergebnis.</p>

    <?php if ($total === 0): ?>
      <p class="muted">Noch keine Quizfragen angelegt.</p>
    <?php elseif ($result !== null): ?>
      <div class="card quiz-result">
        <p class="eyebrow">Dein Ergebnis</p>
        <h2><?php echo $result['score']; ?> von <?php echo $result['total']; ?> richtig</h2>
        <?php if (!empty($result['points'])): ?><p class="alert">+<?php echo (int) $result['points']; ?> Punkte für dein Konto!</p><?php endif; ?>
        <p>
          <?php if ($result['score'] === $result['total']): ?>Perfekt — GG! Du bist ein echter Profi.
          <?php elseif ($result['score'] >= (int) ceil($result['total'] / 2)): ?>Stark! Nur ein paar Fragen haben gefehlt.
          <?php else: ?>Guter Versuch — beim nächsten Mal klappt es besser.<?php endif; ?>
        </p>
        <ol>
          <?php foreach ($questions as $i => $q): ?>
            <li>
              <?php echo e($q['question']); ?><br>
              <span class="<?php echo ($answers[$i] ?? 0) === (int) $q['correct'] ? 'accent' : 'muted'; ?>">
                Deine Antwort: <?php echo e(['', $q['answer_a'], $q['answer_b'], $q['answer_c'], $q['answer_d']][$answers[$i] ?? 0] ?? '—'); ?>
                <?php echo ($answers[$i] ?? 0) === (int) $q['correct'] ? '✓ richtig' : '✗ falsch — richtig wäre: ' . e(['', $q['answer_a'], $q['answer_b'], $q['answer_c'], $q['answer_d']][(int) $q['correct']]); ?>
              </span>
            </li>
          <?php endforeach; ?>
        </ol>
        <form method="post" action="quiz.php">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="restart">
          <button class="btn" type="submit">Nochmal spielen</button>
        </form>
      </div>
    <?php else: ?>
      <?php $q = $questions[$step]; $letters = ['', 'A', 'B', 'C', 'D']; ?>
      <p class="muted small">Frage <?php echo $step + 1; ?> von <?php echo $total; ?></p>
      <div class="quiz-progress"><div class="quiz-progress-bar" style="width: <?php echo (int) round(($step / $total) * 100); ?>%"></div></div>
      <div class="card">
        <h2><?php echo e($q['question']); ?></h2>
        <form method="post" action="quiz.php?step=<?php echo $step; ?>" class="quiz-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="answer">
          <input type="hidden" name="q" value="<?php echo $step; ?>">
          <?php for ($c = 1; $c <= 4; $c++): ?>
            <label class="quiz-option">
              <input type="radio" name="choice" value="<?php echo $c; ?>" required>
              <strong><?php echo $letters[$c]; ?>.</strong> <?php echo e($q['answer_' . chr(96 + $c)]); ?>
            </label>
          <?php endfor; ?>
          <button class="btn" type="submit"><?php echo $step + 1 === $total ? 'Auswerten' : 'Weiter →'; ?></button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
