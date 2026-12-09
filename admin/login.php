<?php
// v5 Admin-Login mit Brute-Force-Bremse: nach 5 Fehlversuchen 5 Minuten Sperre.
// Neues v5-Design: gleiche dunkle Admin-Optik wie das Panel (Sidebar/Topbar
// entfallen hier bewusst — Login ist eine eigene, zentrierte Seite).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

$error = '';
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}
$attempts = (int) ($_SESSION['login_attempts'] ?? 0);
$lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (time() < $lockedUntil) {
        $error = 'Zu viele Fehlversuche. Bitte in ' . max(1, (int) ceil(($lockedUntil - time()) / 60)) . ' Minute(n) erneut versuchen.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $stmt = getPDO()->prepare('SELECT id, username, password_hash FROM {users} WHERE username = :u LIMIT 1');
        $stmt->execute([':u' => $username]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            loginUser((int) $user['id'], (string) $user['username']);
            header('Location: index.php');
            exit;
        }
        $attempts++;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= 5) {
            $_SESSION['login_locked_until'] = time() + 300;
            $_SESSION['login_attempts'] = 0;
            $error = 'Zu viele Fehlversuche. Login für 5 Minuten gesperrt.';
        } else {
            $error = 'Benutzername oder Passwort falsch. Versuch ' . $attempts . ' von 5.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin-Login | rusher2510</title>
<link rel="stylesheet" href="<?php echo e(asset('assets/css/admin.css')); ?>">
</head>
<body class="admin-login">
<main class="login-box">
  <div class="login-brand">
    <span class="brand-mark">R</span>
    <div>
      <h1>Admin-Login</h1>
      <p class="muted small" style="margin:0">rusher2510 · Admin-Panel v<?php echo e(SITE_VERSION); ?></p>
    </div>
  </div>
  <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
  <?php if ($lockedUntil > time()): ?><p class="alert alert-warn">Login vorübergehend gesperrt — bitte warten.</p><?php endif; ?>
  <form method="post" action="login.php">
    <label>Benutzername
      <input type="text" name="username" required autocomplete="username" autofocus>
    </label>
    <label>Passwort
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <button class="btn btn-block" type="submit">Einloggen</button>
  </form>
  <p class="login-foot"><a href="../index.php">← Zur Website</a></p>
</main>
</body>
</html>
