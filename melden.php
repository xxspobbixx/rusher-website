<?php
// v5: Inhalt melden — Gästebuch-Eintrag, Profil, Wall-Beitrag, Feedback oder
// AMA-Frage. Nur eingeloggte Mitglieder.
// Meldung landet in der Tabelle `reports` und im Admin-Panel (admin/meldungen.php).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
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
if (!in_array($type, ['profil', 'gaestebuch', 'wall', 'feedback', 'frage', 'forum_thema', 'forum_antwort', 'gruppe', 'nachricht', 'chat_nachricht', 'apk'], true)) {
    $type = 'profil';
}
// v6.8: Meldungen auch für Gruppen/Squads und Private Nachrichten.
$typeLabels = ['profil' => 'Profil', 'gaestebuch' => 'Gästebuch-Eintrag', 'wall' => 'Wall-Beitrag', 'feedback' => 'Feedback', 'frage' => 'AMA-Frage', 'forum_thema' => 'Forum-Thema', 'forum_antwort' => 'Forum-Antwort', 'gruppe' => 'Gruppe/Squad', 'nachricht' => 'Private Nachricht', 'chat_nachricht' => 'Chat-Nachricht', 'apk' => 'APK'];
// v7.0: Bei Chat-Nachrichten: 'art' = private (1-zu-1) oder group (Gruppen-Chat).
$chatKind = in_array((string) ($_GET['art'] ?? $_POST['art'] ?? ''), ['private', 'group'], true) ? (string) ($_GET['art'] ?? $_POST['art'] ?? '') : 'private';
$targetId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $reason = trim($_POST['grund'] ?? '');
    if ($targetId <= 0) {
        $error = 'Kein Ziel angegeben.';
    } elseif (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
        $error = 'Bitte einen Grund angeben (5–500 Zeichen).';
    } else {
        // v7.0: Chat-Meldungen speichern die Art (private/group) in target_kind.
        try {
            getPDO()->prepare('INSERT INTO {reports} (reporter_id, target_type, target_kind, target_id, reason, status) VALUES (:r, :t, :k, :id, :reason, \'open\')')->execute([
                ':r' => (int) $me['id'], ':t' => $type, ':k' => $type === 'chat_nachricht' ? $chatKind : '', ':id' => $targetId, ':reason' => $reason,
            ]);
        } catch (Throwable $ex) {
            getPDO()->prepare('INSERT INTO {reports} (reporter_id, target_type, target_id, reason, status) VALUES (:r, :t, :id, :reason, \'open\')')->execute([
                ':r' => (int) $me['id'], ':t' => $type, ':id' => $targetId, ':reason' => $reason,
            ]);
        }
        $msg = 'Danke! Deine Meldung wurde an den Admin geschickt und wird geprüft.';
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
      <label>Grund *
        <textarea name="grund" rows="4" maxlength="500" required placeholder="z. B. Beleidigung, Spam, falscher Inhalt …"></textarea>
      </label>
      <button class="btn" type="submit">Meldung senden</button>
    </form>
    <?php endif; ?>
    <p><a href="mitglieder.php">← Zur Mitgliederliste</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
