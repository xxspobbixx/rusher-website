<?php
// v5: Inhalt melden — Gästebuch-Eintrag, Profil, Wall-Beitrag, Feedback oder
// AMA-Frage. Nur eingeloggte Mitglieder.
// v8.3.1: Standardisierte Melde-Gründe (Radio-Liste wie Facebook/Reels)
// + optionale Details, auch für Clips.
// Meldung landet in der Tabelle `reports` und im Admin-Panel (admin/meldungen.php).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/reports.php'; // v8.3.1: Melde-Grund-Kategorien
requireMemberLogin('Bitte einloggen, um etwas zu melden.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Melden';
$active = 'members';
$msg = '';
$error = '';
$type = (string) ($_GET['typ'] ?? $_POST['typ'] ?? 'profil');
if (!in_array($type, ['profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht', 'apk', 'clip'], true)) {
    $type = 'profil';
}
// v6.8: Meldungen auch für Gruppen/Gruppen und Private Nachrichten.
$typeLabels = ['profil' => 'Profil', 'gaestebuch' => 'Gästebuch-Eintrag', 'wall' => 'Wall-Beitrag', 'feedback' => 'Feedback', 'frage' => 'AMA-Frage', 'forum_thema' => 'Forum-Thema', 'forum_antwort' => 'Forum-Antwort', 'gruppe' => 'Gruppe/Gruppe', 'nachricht' => 'Private Nachricht', 'chat_nachricht' => 'Chat-Nachricht', 'apk' => 'APK', 'clip' => 'Clip'];
// v7.0: Bei Chat-Nachrichten: 'art' = private (1-zu-1) oder group (Gruppen-Chat).
$chatKind = in_array((string) ($_GET['art'] ?? $_POST['art'] ?? ''), ['private', 'group'], true) ? (string) ($_GET['art'] ?? $_POST['art'] ?? '') : 'private';
$targetId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$category = (string) ($_POST['kategorie'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $details = trim((string) ($_POST['grund'] ?? ''));
    if ($targetId <= 0) {
        $error = 'Kein Ziel angegeben.';
    } elseif (!reportReasonCategoryValid($category)) {
        $error = 'Bitte einen Melde-Grund auswählen.';
    } elseif (mb_strlen($details) > 500) {
        $error = 'Die Details dürfen höchstens 500 Zeichen lang sein.';
    } elseif ($category === 'sonstiges' && mb_strlen($details) < 5) {
        $error = 'Bitte bei „Sonstiges“ kurz beschreiben, was los ist (mindestens 5 Zeichen).';
    } elseif (reportCreate((int) $me['id'], $type, $type === 'chat_nachricht' ? $chatKind : '', $targetId, $category, $details)) {
        $msg = 'Danke! Deine Meldung wurde an den Admin geschickt und wird geprüft.';
    } else {
        $error = 'Melden ist gerade nicht möglich. Bitte später erneut versuchen.';
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Melden</p>
    <h1>Inhalt melden</h1>
    <p class="muted">Du meldest ein <?php echo e($typeLabels[$type] ?? 'Profil'); ?> (ID <?php echo $targetId; ?>). Der Admin prüft die Meldung — der Gemeldete erfährt nicht, wer gemeldet hat.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($msg === ''): ?>
    <form method="post" action="melden.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="typ" value="<?php echo e($type); ?>">
      <?php if ($type === 'chat_nachricht'): ?><input type="hidden" name="art" value="<?php echo e($chatKind); ?>"><?php endif; ?>
      <input type="hidden" name="id" value="<?php echo $targetId; ?>">
      <fieldset class="report-reasons">
        <legend>Warum meldest du das? *</legend>
        <?php foreach (reportReasonCategories() as $catKey => $catLabel): ?>
        <label class="report-reason-option">
          <input type="radio" name="kategorie" value="<?php echo e($catKey); ?>" required<?php echo $category === $catKey ? ' checked' : ''; ?>>
          <span><?php echo e($catLabel); ?></span>
        </label>
        <?php endforeach; ?>
      </fieldset>
      <label>Details (optional, bei „Sonstiges“ nötig)
        <textarea name="grund" rows="3" maxlength="500" placeholder="Beschreibe kurz, was los ist …"></textarea>
      </label>
      <style>
      .report-reasons{border:1px solid rgba(127,127,127,.35);border-radius:12px;padding:10px 14px;margin:0 0 14px}
      .report-reasons legend{font-weight:700;padding:0 6px}
      .report-reason-option{display:flex;align-items:center;gap:10px;padding:10px 8px;border-radius:8px;cursor:pointer;min-height:44px}
      .report-reason-option:hover{background:rgba(127,127,127,.1)}
      .report-reason-option input{width:20px;height:20px;flex:0 0 auto}
      </style>
      <button class="btn" type="submit">Meldung senden</button>
    </form>
    <?php endif; ?>
    <p><a href="mitglieder.php">← Zur Mitgliederliste</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
