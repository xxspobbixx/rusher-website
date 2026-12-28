<?php
// v6.4 Admin-Login: Passwort + (falls aktiviert) 2FA-Zwischenschritt.
// Brute-Force-Schutz über die DB (login_attempts): nach 5 Fehlversuchen
// in 15 Minuten (Benutzername ODER IP) 15 Minuten Sperre — gilt für
// Admin- UND Mitglieder-Login (includes/security.php). Die alte
// Session-Zählung aus v5 ist ersetzt. 2FA ist für Panel-Admins Pflicht
// (einrichten unter System → Sicherheit); wer sie noch nicht eingerichtet
// hat, kommt vorerst noch mit Passwort rein und sieht im Dashboard eine
// deutliche Warnung — eine harte Sperre ohne eingerichtete 2FA würde den
// Admin sonst nach dem Update aussperren (siehe README).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

$error = '';
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $lock = loginLockStatus($username);
    if ($lock['locked']) {
        $error = 'Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.';
    } elseif ($username === '' || $password === '') {
        $error = 'Bitte Benutzername und Passwort eingeben.';
    } else {
        $stmt = getPDO()->prepare('SELECT id, username, password_hash, totp_secret, totp_enabled, is_demo, demo_enabled FROM {users} WHERE username = :u LIMIT 1');
        $stmt->execute([':u' => $username]);
        $user = $stmt->fetch();
        if ($user && !empty($user['is_demo']) && empty($user['demo_enabled'])) { $error='Demo-Admin ist deaktiviert.'; } elseif ($user && password_verify($password, $user['password_hash'])) {
            if ((int) ($user['totp_enabled'] ?? 0) === 1 && !empty($user['totp_secret'])) {
                // Zweiter Schritt: 2FA-Code (admin/login-2fa.php).
                $_SESSION['admin_2fa_pending'] = [
                    'id' => (int) $user['id'],
                    'username' => (string) $user['username'],
                ];
                header('Location: login-2fa.php');
                exit;
            }
            // Kein 2FA eingerichtet: Login mit Passwort (Dashboard warnt).
            clearLoginAttempts($username);
            recordLoginAttempt($username, true, 'admin', (int) $user['id']);
            loginUser((int) $user['id'], (string) $user['username']);
            $_SESSION['update_notice_force_check'] = true; // v10.2.2
            $_SESSION['demo_admin'] = !empty($user['is_demo']);
            auditLog('admin_login', 'Admin-Login (ohne 2FA — bitte einrichten).');
            header('Location: index.php');
            exit;
        }
        recordLoginAttempt($username, false, 'admin', $user ? (int) $user['id'] : null);
        $lock = loginLockStatus($username);
        $error = $lock['locked']
            ? 'Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.'
            : 'Benutzername oder Passwort falsch.';
    }
}
?>
<!DOCTYPE html>
<html lang="de" class="<?php echo e(themeClass()); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin-Login | rusher2510</title>
<link rel="stylesheet" href="<?php echo e(themeCssUrl('admin')); ?>">
</head>
<body class="admin-login <?php echo e(themeClass()); ?>">
<main class="login-box">
  <div class="login-brand">
    <span class="brand-mark">R</span>
    <div>
      <h1>Admin-Login</h1>
      <p class="muted small" style="margin:0">rusher2510 · Admin-Panel v<?php echo e(SITE_VERSION); ?></p>
    </div>
  </div>
  <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
  <form method="post" action="login.php">
    <label>Benutzername
      <input type="text" name="username" required autocomplete="username" autofocus>
    </label>
    <label>Passwort
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <button class="btn btn-block" type="submit">Einloggen</button>
  </form>
  <p class="muted small">Nach dem Passwort folgt — falls eingerichtet — der 2FA-Code aus der Authenticator-App (oder ein Backup-Code).</p>
  <p class="login-foot"><a href="../index.php">← Zur Website</a></p>
</main>
</body>
</html>
