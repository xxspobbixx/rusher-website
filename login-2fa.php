<?php
// v6.4 Mitglieder-Login, 2. Schritt: 2FA-Code (TOTP, 6-stellig) oder Backup-Code.
// Erreichbar nur nach erfolgreichem Passwort in login.php
// (Session: member_2fa_pending).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$pageTitle = 'Zwei-Faktor-Code';
$active = 'members';
$error = '';
if (isMemberLoggedIn()) {
    header('Location: ' . loginLandingPage());
    exit;
}
$pending = $_SESSION['member_2fa_pending'] ?? null;
if (!is_array($pending) || empty($pending['id']) || empty($pending['username'])) {
    header('Location: login.php');
    exit;
}
$username = (string) $pending['username'];
$next = (string) ($pending['next'] ?? '');
if (!preg_match('/^[a-z0-9\-]+\.php(\?[a-zA-Z0-9\-_=&%+.\/]*)?$/', $next)) {
    $next = '';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim((string) ($_POST['code'] ?? ''));
    $lock = loginLockStatus($username);
    if ($lock['locked']) {
        $error = 'Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.';
    } else {
        $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id AND status = \'active\' LIMIT 1');
        $stmt->execute([':id' => (int) $pending['id']]);
        $member = $stmt->fetch();
        $ok = false;
        if ($member !== false && (int) ($member['totp_enabled'] ?? 0) === 1 && !empty($member['totp_secret'])) {
            if (totpVerify((string) $member['totp_secret'], $code)) {
                $ok = true;
            } elseif (backupCodeUse('members', (int) $member['id'], $code)) {
                $ok = true;
            }
        }
        if ($ok) {
            unset($_SESSION['member_2fa_pending']);
            clearLoginAttempts($username);
            recordLoginAttempt($username, true, 'member', (int) $member['id']);
            memberLogin($member);
            header('Location: ' . ($next !== '' ? $next : loginLandingPage()));
            exit;
        }
        recordLoginAttempt($username, false, 'member', (int) $pending['id']);
        $lock = loginLockStatus($username);
        $error = $lock['locked']
            ? 'Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.'
            : 'Code falsch — bitte erneut versuchen (TOTP aus der Authenticator-App oder ein Backup-Code).';
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mitglieder · 2. Schritt</p>
    <h1>Zwei-Faktor-Code</h1>
    <p class="muted">Angemeldet als <strong><?php echo e($username); ?></strong> — bitte den 6-stelligen Code aus deiner Authenticator-App eingeben. Alternativ funktioniert ein Backup-Code (Format XXXX-XXXX).</p>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <form method="post" action="login-2fa.php" class="form-block">
      <label>Code
        <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" autofocus maxlength="9" placeholder="123456 oder XXXX-XXXX">
      </label>
      <button class="btn" type="submit">Bestätigen &amp; einloggen</button>
    </form>
    <p class="muted"><a href="login.php">← Zurück zum Passwort-Login</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
