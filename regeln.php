<?php
// v7.0: Regel-Bestätigung — Wenn der Admin die Regeln aktualisiert
// (rules_version + rules_text in admin/einstellungen.php), müssen
// Mitglieder beim nächsten Login die Regeln erneut bestätigen, sonst
// kein Zugang zur Community (Weiterleitung aus includes/header.php).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um die Regeln zu bestätigen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Regeln bestätigen';
$active = 'members';
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (isset($_POST['regeln_gelesen']) && $_POST['regeln_gelesen'] === '1') {
        v70AcceptRules((int) $me['id']);
        header('Location: mein-profil.php');
        exit;
    }
    $msg = 'Bitte bestätige, dass du die Regeln gelesen hast.';
}
$version = v70RulesVersion();
$text = v70RulesText();
$needs = v70MemberNeedsRules($me);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Regeln (Version <?php echo $version; ?>)</p>
    <h1>Community-Regeln</h1>
    <?php if ($msg !== ''): ?><p class="alert alert-error"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($needs): ?>
      <p class="alert">Die Regeln wurden aktualisiert — bitte lies sie und bestätige sie, um die Community weiter zu nutzen.</p>
    <?php else: ?>
      <p class="muted">Du hast die aktuellen Regeln (Version <?php echo $version; ?>) bereits bestätigt.</p>
    <?php endif; ?>
    <div class="card">
      <p><?php echo nl2br(e($text !== '' ? $text : 'Sei respektvoll zu anderen Mitgliedern. Kein Spam, keine Beleidigungen, keine unerlaubten Inhalte.')); ?></p>
    </div>
    <?php if ($needs): ?>
      <form method="post" action="regeln.php" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <label class="check"><input type="checkbox" name="regeln_gelesen" value="1" required> Ich habe die Regeln gelesen und akzeptiere sie.</label>
        <button class="btn" type="submit">Regeln bestätigen</button>
      </form>
    <?php endif; ?>
    <p><a href="mein-profil.php">Zum Profil →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
