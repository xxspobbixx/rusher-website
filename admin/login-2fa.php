<?php
// v6.4 Admin-Login, 2. Schritt: 2FA-Code (TOTP, 6-stellig) oder Backup-Code.
// Erreichbar nur nach erfolgreichem Passwort in admin/login.php
// (Session: admin_2fa_pending). Falsche Codes zählen als Fehlversuche
// und lösen dieselbe 15-Minuten-Sperre aus wie falsche Passwörter.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

$error = '';
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}
$pending = $_SESSION['admin_2fa_pending'] ?? null;
if (!is_array($pending) || empty($pending['id']) || empty($pending['username'])) {
    header('Location: login.php');
    exit;
}
$username = (string) $pending['username'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim((string) ($_POST['code'] ?? ''));
    $lock = loginLockStatus($username);
    if ($lock['locked']) {
        $error = 'Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.';
    } else {
        $stmt = getPDO()->prepare('SELECT id, username, totp_secret, totp_enabled, totp_backup_codes FROM {users} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $pending['id']]);
        $user = $stmt->fetch();
        $ok = false;
        $viaBackup = false;
        if ($user && (int) ($user['totp_enabled'] ?? 0) === 1 && !empty($user['totp_secret'])) {
            if (totpVerify((string) $user['totp_secret'], $code)) {
                $ok = true;
            } elseif (backupCodeUse('users', (int) $user['id'], $code)) {
                $ok = true;
                $viaBackup = true;
            }
        }
        if ($ok) {
            unset($_SESSION['admin_2fa_pending']);
            clearLoginAttempts($username);
            recordLoginAttempt($username, true, 'admin', (int) $user['id']);
            loginUser((int) $user['id'], (string) $user['username']);
            $_SESSION['update_notice_force_check'] = true; // v10.2.2
            $_SESSION['demo_admin'] = (($user['username'] ?? '') === 'demo-admin');
            auditLog('admin_login', 'Admin-Login mit 2FA' . ($viaBackup ? ' (Backup-Code, jetzt verbraucht)' : '') . '.');
            header('Location: index.php');
            exit;
        }
        recordLoginAttempt($username, false, 'admin', (int) $pending['id']);
        $lock = loginLockStatus($username);
        $error = $lock['locked']
            ? 'Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.'
            : 'Code falsch — bitte erneut versuchen (TOTP aus der Authenticator-App oder ein Backup-Code).';
    }
}
?>
<!DOCTYPE html>
<html lang="de" class="<?php echo e(themeClass()); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>2FA-Code | Admin-Login</title>
<link rel="stylesheet" href="<?php echo e(themeCssUrl('admin')); ?>">
</head>
<body class="admin-login <?php echo e(themeClass()); ?>">
<main class="login-box">
  <div class="login-brand">
    <span class="brand-mark">R</span>
    <div>
      <h1>Zwei-Faktor-Code</h1>
      <p class="muted small" style="margin:0">Angemeldet als <?php echo e($username); ?> · 2. Schritt</p>
    </div>
  </div>
  <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
  <p class="muted">Bitte den 6-stelligen Code aus deiner Authenticator-App eingeben. Alternativ funktioniert ein Backup-Code (Format XXXX-XXXX).</p>
  <form method="post" action="login-2fa.php">
    <label>Code
      <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" autofocus maxlength="9" placeholder="123456 oder XXXX-XXXX">
    </label>
    <button class="btn btn-block" type="submit">Bestätigen &amp; einloggen</button>
  </form>
  <p class="login-foot"><a href="login.php">← Zurück zum Passwort-Login</a></p>
</main>
</body>
</html>
