<?php
// Passwort zurücksetzen (v3): passwort-zuruecksetzen.php?token=...
// Token wird per SHA-256-Hash in der DB verglichen, läuft nach 1 Stunde ab
// und wird nach erfolgreichem Zurücksetzen gelöscht (verbraucht).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$pageTitle = 'Passwort zurücksetzen';
$active = 'members';
$token = trim((string) ($_GET['token'] ?? ''));
$error = '';
$msg = '';
$valid = false;
$memberId = 0;
if ($token !== '') {
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT pr.member_id, m.username FROM {password_resets} pr JOIN {members} m ON m.id = pr.member_id WHERE pr.token_hash = :h AND pr.expires_at > NOW() AND m.status = \'active\' LIMIT 1');
    $stmt->execute([':h' => hash('sha256', $token)]);
    $row = $stmt->fetch();
    if ($row !== false) {
        $valid = true;
        $memberId = (int) $row['member_id'];
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $token = trim((string) ($_POST['token'] ?? ''));
    $new = (string) ($_POST['new_password'] ?? '');
    $repeat = (string) ($_POST['new_password_repeat'] ?? '');
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT pr.member_id FROM {password_resets} pr JOIN {members} m ON m.id = pr.member_id WHERE pr.token_hash = :h AND pr.expires_at > NOW() AND m.status = \'active\' LIMIT 1');
    $stmt->execute([':h' => hash('sha256', $token)]);
    $row = $stmt->fetch();
    if ($row === false) {
        $error = 'Der Link ist ungültig oder abgelaufen. Bitte fordere einen neuen an.';
    if (($pwErr = validatePassword($new)) !== '') {
            // v6.4: zentrale Passwort-Regel (mind. 8 Zeichen, Buchstabe + Zahl).
            $error = $pwErr;
        }
        $valid = true;
    } elseif ($new !== $repeat) {
        $error = 'Die neuen Passwörter stimmen nicht überein.';
        $valid = true;
    } else {
        $pdo->prepare('UPDATE {members} SET password_hash = :h WHERE id = :id')->execute([
            ':h' => password_hash($new, PASSWORD_DEFAULT), ':id' => (int) $row['member_id'],
        ]);
        if(function_exists('revokeAllSessions'))revokeAllSessions('member',(int)$row['member_id']);
        $pdo->prepare('DELETE FROM {password_resets} WHERE member_id = :id')->execute([':id' => (int) $row['member_id']]);
        $msg = 'Passwort geändert! Du kannst dich jetzt mit dem neuen Passwort einloggen.';
        $valid = false;
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mitglieder</p>
    <h1>Passwort zurücksetzen</h1>
    <?php if ($msg !== ''): ?>
      <p class="alert"><?php echo e($msg); ?></p>
      <p><a class="btn" href="login.php">Zum Login →</a></p>
    <?php elseif (!$valid): ?>
      <p class="alert alert-error">Der Link ist ungültig oder abgelaufen (gültig: 1 Stunde, einmal verwendbar).</p>
      <p><a href="passwort-vergessen.php">Neuen Reset-Link anfordern →</a></p>
    <?php else: ?>
      <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
      <p class="muted">Wähle ein neues Passwort (mind. 8 Zeichen, mind. 1 Buchstabe + 1 Zahl).</p>
      <form method="post" action="passwort-zuruecksetzen.php?token=<?php echo e($token); ?>" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="token" value="<?php echo e($token); ?>">
        <label>Neues Passwort
          <input type="password" name="new_password" minlength="8" required autocomplete="new-password" autofocus>
        </label>
        <label>Neues Passwort wiederholen
          <input type="password" name="new_password_repeat" minlength="8" required autocomplete="new-password">
        </label>
        <button class="btn" type="submit">Passwort speichern</button>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
