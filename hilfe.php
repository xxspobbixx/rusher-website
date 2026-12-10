<?php
// Gäste-Hilfe (Plugin, v7.3) — kleiner Hilfe-Chat NUR für Gäste
// (nicht eingeloggt): FAQ-Stichwortsuche + konfigurierbare Begrüßung.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/plugins/gaeste-hilfe/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
require_once __DIR__ . '/includes/theme.php';
$me = currentMember();
if ($me !== null) {
    header('Location: ' . url('forum.php'));
    exit;
}
$question = trim((string) ($_GET['q'] ?? ''));
$answer = null;
if ($question !== '' && isPluginActive('gaeste-hilfe')) {
    $answer = guestHelpFind($question);
}
$greeting = pluginSetting('gaeste-hilfe', 'begruessung', 'Hallo! Ich bin die Hilfe der Rusher-Website. Frag mich einfach — ich suche die passende Antwort aus den FAQ.');
?>
<?php $pageTitle = 'Hilfe';
$active = 'community';
$pdo = getPDO();
include __DIR__ . '/includes/header.php'; ?>
<div class="page-head">
  <p class="kicker">💬 HILFE · FÜR GÄSTE</p>
  <h1>Hilfe</h1>
  <p class="lead"><?php echo e($greeting); ?></p>
</div>
<?php if (!isPluginActive('gaeste-hilfe')): ?>
  <div class="card"><p>Die Gäste-Hilfe ist deaktiviert. Bitte schau in den <a href="faq.php">FAQ</a> oder <a href="registrieren.php">registriere dich</a> — als Mitglied hilft dir die Community weiter.</p></div>
<?php else: ?>
  <div class="card">
    <form method="get" action="hilfe.php" class="form-block">
      <label>Deine Frage
        <input type="text" name="q" required maxlength="200" value="<?php echo e($question); ?>" placeholder="z. B. Wie registriere ich mich?">
      </label>
      <button class="btn" type="submit">Fragen</button>
    </form>
  </div>
  <?php if ($question !== ''): ?>
    <div class="card">
      <?php if ($answer !== null): ?>
        <h2><?php echo e((string) $answer['question']); ?></h2>
        <p><?php echo nl2br(e((string) $answer['answer'])); ?></p>
      <?php else: ?>
        <p><?php echo e(guestHelpDefaultAnswer()); ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <div class="card">
    <p class="muted">Noch mehr: <a href="faq.php">FAQ ansehen →</a> · <a href="registrieren.php">Kostenlos registrieren →</a></p>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
