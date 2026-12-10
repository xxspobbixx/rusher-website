<?php
// Frage des Tages (Plugin, v7.3) — nur Mitglieder. Antworten anderer erst
// nach der eigenen Antwort sichtbar, +5 Punkte (1x/Tag).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.3-Fix: v70Award() für Punkte-Awards (sonst still übersprungen).
require_once __DIR__ . '/plugins/frage-des-tages/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
require_once __DIR__ . '/includes/theme.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
$pdo = getPDO();
$msg = '';
$error = '';
$q = isPluginActive('frage-des-tages') ? dailyQuestionToday() : null;
if ($q === null && isPluginActive('frage-des-tages')) {
    $error = 'Heute gibt es keine Frage (noch keine Fragen angelegt).';
}
$answered = $q !== null && $me !== null ? dailyQuestionAnswered((int) $me['id'], (int) $q['id']) : false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'antworten' && $q !== null && $me !== null) {
    csrf_check();
    $res = dailyQuestionAnswer((int) $me['id'], (int) $q['id'], (string) ($_POST['antwort'] ?? ''));
    if ($res['ok']) {
        $msg = (string) $res['msg'];
        $answered = true;
    } else {
        $error = (string) $res['error'];
    }
}
$answers = ($answered && $q !== null) ? dailyQuestionAnswers((int) $q['id']) : [];
?>
<?php $pageTitle = 'Frage des Tages';
$active = 'members';
$pdo = getPDO();
include __DIR__ . '/includes/header.php'; ?>
<div class="page-head">
  <p class="kicker">❓ TÄGLICH · MITGLIEDER</p>
  <h1>Frage des Tages</h1>
  <p class="lead">Eine Frage, jeden Tag — antworte und sieh danach, was die anderen gesagt haben. +5 Punkte pro Antwort (1×/Tag).</p>
</div>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<?php if (!isPluginActive('frage-des-tages')): ?>
  <div class="card"><p>Die Frage des Tages ist deaktiviert.</p></div>
<?php elseif ($q !== null): ?>
  <div class="card">
    <h2><?php echo e((string) $q['question']); ?></h2>
    <?php if (!$answered): ?>
      <form method="post" action="frage.php" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="antworten">
        <label>Deine Antwort (max. 500 Zeichen)
          <textarea name="antwort" required maxlength="500" rows="3"></textarea>
        </label>
        <button class="btn" type="submit">Antworten (+5 Punkte)</button>
      </form>
    <?php else: ?>
      <p><strong>Du hast heute schon geantwortet. ✅</strong></p>
      <?php if ($answers === []): ?><p class="muted">Noch keine Antworten heute.</p>
      <?php else: ?>
      <ul class="news-list">
        <?php foreach ($answers as $a): ?>
          <li><strong><?php echo e((string) $a['display_name']); ?>:</strong> <?php echo e((string) $a['answer']); ?></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
