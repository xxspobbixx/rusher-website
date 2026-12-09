<?php
// Passwort vergessen (v3) — Token-Version, KEIN echter Mailversand.
// Nach der Anfrage wird der Reset-Link hier auf der Seite angezeigt
// (Demo-Hinweis). Im Produktivbetrieb muss der Link per E-Mail versendet
// werden — siehe README. Der Token läuft nach 1 Stunde ab.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$pageTitle = 'Passwort vergessen';
$active = 'members';
$msg = '';
$resetLink = '';
if (isMemberLoggedIn()) {
    header('Location: mein-profil.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $msg = 'Bitte eine gültige E-Mail-Adresse eingeben.';
    } else {
        $pdo = getPDO();
        $stmt = $pdo->prepare("SELECT id FROM {members} WHERE email = :e AND status = 'active' LIMIT 1");
        $stmt->execute([':e' => $email]);
        $member = $stmt->fetch();
        if ($member !== false) {
            $token = bin2hex(random_bytes(32));
            $pdo->prepare('DELETE FROM {password_resets} WHERE member_id = :id')->execute([':id' => (int) $member['id']]);
            $pdo->prepare('INSERT INTO {password_resets} (member_id, token_hash, expires_at) VALUES (:id, :h, DATE_ADD(NOW(), INTERVAL 1 HOUR))')->execute([
                ':id' => (int) $member['id'],
                ':h' => hash('sha256', $token),
            ]);
            $resetLink = 'passwort-zuruecksetzen.php?token=' . urlencode($token);
        }
        // Gleiche Meldung, ob das Konto existiert oder nicht (kein Enumerieren).
        $msg = 'Falls ein aktives Konto mit dieser E-Mail existiert, wurde ein Reset-Link erstellt. Er ist 1 Stunde gültig.';
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mitglieder</p>
    <h1>Passwort vergessen?</h1>
    <p class="muted">Gib die E-Mail-Adresse deines Mitglieder-Kontos ein. Wir erstellen einen einmaligen Reset-Link.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($resetLink !== ''): ?>
      <p class="alert"><strong>Demo-Hinweis:</strong> Diese Seite versendet keine E-Mails. Im Produktivbetrieb wird dieser Link per E-Mail verschickt (siehe README). Dein Reset-Link:<br>
      <a href="<?php echo e($resetLink); ?>"><?php echo e($resetLink); ?></a></p>
    <?php endif; ?>
    <form method="post" action="passwort-vergessen.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <label>E-Mail-Adresse
        <input type="email" name="email" maxlength="255" required autocomplete="email" autofocus>
      </label>
      <button class="btn" type="submit">Reset-Link erstellen</button>
    </form>
    <p class="muted"><a href="login.php">← Zurück zum Login</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
