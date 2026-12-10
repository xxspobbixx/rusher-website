<?php
// Quiz-Editor (Plugin, v7.3) — Mitglieder erstellen eigene Quizze (3–10
// Fragen, je 4 Antworten, 1 richtige) und spielen freigegebene Quizze.
// Neue Quizze erst nach Freigabe durch Mod/Admin sichtbar.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.3-Fix: v70Award() für Punkte-Awards (sonst still übersprungen).
require_once __DIR__ . '/plugins/quiz-editor/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
require_once __DIR__ . '/includes/theme.php';
requireMemberLogin('Bitte einloggen, um Quizze zu erstellen oder zu spielen.');
$me = currentMember();
$pdo = getPDO();
$msg = '';
$error = '';
$quizId = (int) ($_GET['quiz'] ?? 0);
$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'erstellen' && $me !== null) {
    csrf_check();
    $title = (string) ($_POST['titel'] ?? '');
    $questions = [];
    for ($i = 0; $i < 10; $i++) {
        $f = trim((string) ($_POST['frage'][$i] ?? ''));
        if ($f === '') {
            continue;
        }
        $answers = [
            trim((string) ($_POST['a1'][$i] ?? '')),
            trim((string) ($_POST['a2'][$i] ?? '')),
            trim((string) ($_POST['a3'][$i] ?? '')),
            trim((string) ($_POST['a4'][$i] ?? '')),
        ];
        $questions[] = ['frage' => $f, 'antworten' => $answers, 'richtig' => (int) ($_POST['richtig'][$i] ?? 0)];
    }
    $res = memberQuizCreate((int) $me['id'], $title, $questions);
    if ($res['ok']) {
        $msg = 'Quiz erstellt und zur Freigabe eingereicht — nach der Freigabe durch Mod/Admin ist es für alle spielbar.';
    } else {
        $error = (string) $res['error'];
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'spielen' && $me !== null && $quizId > 0) {
    csrf_check();
    $answers = [];
    foreach ((array) ($_POST['antwort'] ?? []) as $qid => $val) {
        $answers[(int) $qid] = (int) $val;
    }
    $res = memberQuizPlay((int) $me['id'], $quizId, $answers);
    if ($res['ok']) {
        $result = $res;
        $msg = 'Ergebnis: ' . (int) $res['correct'] . ' von ' . (int) $res['total'] . ' richtig — +' . (int) $res['points'] . ' Punkte!';
    } else {
        $error = (string) $res['error'];
    }
}
$approved = isPluginActive('quiz-editor') ? memberQuizListApproved() : [];
$mine = [];
if ($me !== null && memberQuizTableExists()) {
    $stmt = $pdo->prepare('SELECT * FROM {member_quizzes} WHERE member_id = :m ORDER BY created_at DESC');
    $stmt->execute([':m' => (int) $me['id']]);
    $mine = $stmt->fetchAll();
}
$playQuiz = null;
$playQuestions = [];
if ($quizId > 0 && isPluginActive('quiz-editor')) {
    $stmt = $pdo->prepare("SELECT * FROM {member_quizzes} WHERE id = :q AND status = 'freigegeben'");
    $stmt->execute([':q' => $quizId]);
    $playQuiz = $stmt->fetch();
    if ($playQuiz !== false) {
        $playQuestions = memberQuizQuestions($quizId, false);
    }
}
$pageTitle = 'Mitglieder-Quizze';
$active = 'members';
$pdo = getPDO();
include __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <p class="kicker">🧠 QUIZ · MITGLIEDER</p>
  <h1>Mitglieder-Quizze</h1>
  <p class="lead">Erstelle dein eigenes Quiz (3–10 Fragen, je 4 Antworten) — nach der Freigabe durch Mod/Admin können es alle spielen. +2 Punkte pro richtige Antwort.</p>
</div>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<?php if (!isPluginActive('quiz-editor')): ?>
  <div class="card"><p>Der Quiz-Editor ist deaktiviert.</p></div>
<?php elseif ($playQuiz !== false && $playQuiz !== null): ?>
  <div class="card">
    <h2><?php echo e((string) $playQuiz['title']); ?></h2>
    <form method="post" action="quiz-erstellen.php?quiz=<?php echo $quizId; ?>" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="spielen">
      <?php foreach ($playQuestions as $idx => $q): ?>
        <fieldset class="card">
          <legend><strong>Frage <?php echo $idx + 1; ?>:</strong> <?php echo e((string) $q['question']); ?></legend>
          <?php for ($a = 1; $a <= 4; $a++): ?>
            <label class="radio-line"><input type="radio" name="antwort[<?php echo (int) $q['id']; ?>]" value="<?php echo $a; ?>" required> <?php echo e((string) $q['answer' . $a]); ?></label>
          <?php endfor; ?>
        </fieldset>
      <?php endforeach; ?>
      <button class="btn" type="submit">Quiz abgeben</button>
    </form>
    <p><a class="btn btn-ghost" href="quiz-erstellen.php">← Alle Quizze</a></p>
  </div>
<?php else: ?>
  <div class="card">
    <h2>Neues Quiz erstellen</h2>
    <form method="post" action="quiz-erstellen.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="erstellen">
      <label>Titel
        <input type="text" name="titel" required maxlength="150">
      </label>
      <p class="muted small">Mindestens 3 Fragen ausfüllen (max. 10). Jede Frage braucht 4 Antworten und eine richtige.</p>
      <?php for ($i = 0; $i < 10; $i++): ?>
        <fieldset class="card">
          <legend>Frage <?php echo $i + 1; ?><?php echo $i < 3 ? ' (Pflicht)' : ' (optional)'; ?></legend>
          <label>Frage
            <input type="text" name="frage[<?php echo $i; ?>]" maxlength="300"<?php echo $i < 3 ? ' required' : ''; ?>>
          </label>
          <?php for ($a = 1; $a <= 4; $a++): ?>
            <label>Antwort <?php echo $a; ?>
              <input type="text" name="a<?php echo $a; ?>[<?php echo $i; ?>]" maxlength="200"<?php echo $i < 3 ? ' required' : ''; ?>>
            </label>
          <?php endfor; ?>
          <label>Richtige Antwort
            <select name="richtig[<?php echo $i; ?>]">
              <?php for ($a = 1; $a <= 4; $a++): ?><option value="<?php echo $a; ?>">Antwort <?php echo $a; ?></option><?php endfor; ?>
            </select>
          </label>
        </fieldset>
      <?php endfor; ?>
      <button class="btn" type="submit">Quiz einreichen (Freigabe)</button>
    </form>
  </div>
  <div class="card">
    <h2>Spielbare Quizze (<?php echo count($approved); ?>)</h2>
    <?php if ($approved === []): ?><p class="muted">Noch keine freigegebenen Quizze.</p>
    <?php else: ?>
    <ul class="news-list">
      <?php foreach ($approved as $q): ?>
        <li><a href="quiz-erstellen.php?quiz=<?php echo (int) $q['id']; ?>"><?php echo e((string) $q['title']); ?></a> — von <?php echo e((string) $q['display_name']); ?></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2>Meine Quizze (<?php echo count($mine); ?>)</h2>
    <?php if ($mine === []): ?><p class="muted">Du hast noch keine Quizze erstellt.</p>
    <?php else: ?>
    <ul class="news-list">
      <?php foreach ($mine as $q): ?>
        <li><?php echo e((string) $q['title']); ?> — Status: <?php echo e((string) $q['status']); ?></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
