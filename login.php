<?php
// Mitglieder-Login (v3) — getrennt vom Admin-Login unter admin/login.php.
// v6.3: Panel-Admins können sich hier zusätzlich mit ihren Admin-Zugangsdaten
// anmelden, SOFERN im Admin-Panel (Mitglieder → „Panel-Admin als Mitglied“)
// ein verknüpftes Mitgliedskonto für sie angelegt wurde. Dabei wird kein
// zweites Passwort gespeichert: Das Mitgliedskonto trägt denselben
// Passwort-Hash wie der Panel-Admin (siehe admin/mitglieder.php und
// admin/benutzer.php, wo der Hash bei einer Passwortänderung mitläuft).
// Ohne verknüpftes Mitgliedskonto gilt weiterhin: Admin-Zugang nur im Panel.
// v6.4: Brute-Force-Schutz über die DB (login_attempts): nach 5
// Fehlversuchen in 15 Minuten (Benutzername ODER IP) 15 Minuten Sperre.
// Mitglieder mit aktivierter 2FA bekommen nach dem Passwort den
// 2FA-Zwischenschritt (login-2fa.php). Die Fehlermeldung verrät nicht,
// ob Name oder Passwort falsch war.
// v7.6: Unbestätigte E-Mail (email_confirmed_at leer + Schalter an)
// blockiert den Login — aber erst NACH richtiger Passwortprüfung, mit
// klarer Meldung + Link zum erneuten Senden der Bestätigungsmail.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$pageTitle = 'Anmelden';
$pageDescription = 'Melde dich bei der rusher2510-Community an: Wall, Forum, Squads, Shoutbox und Events warten auf dich.';
$active = 'members';
$error = '';
$showResendLink = false;
$notice = (string) ($_SESSION['login_notice'] ?? '');
unset($_SESSION['login_notice']);
$next = (string) ($_GET['next'] ?? '');
if (!preg_match('/^[a-z0-9\-]+\.php(\?[a-zA-Z0-9\-_=&%+.\/]*)?$/', $next)) {
    $next = '';
}
if (isMemberLoggedIn()) {
    header('Location: ' . ($next !== '' ? $next : loginLandingPage()));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $lock = loginLockStatus($username);
    if ($lock['locked']) {
        $error = 'Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.';
    } elseif (ipBanCheck('login')) {
        // v6.3: IP-Sperre — kein Login von dieser IP (Admin-Panel bleibt erreichbar).
        $error = 'Diese IP-Adresse ist gesperrt.';
    } else {
        // v6.3: Gesperrtes Mitglied bekommt die Sperr-Meldung (mit Grund,
        // falls hinterlegt) statt der generischen Meldung.
        $bannedMember = getMemberByUsername($username, false);
        if ($bannedMember !== null && $bannedMember['status'] === 'banned') {
            $error = 'Dein Konto wurde gesperrt.'
                . (trim((string) ($bannedMember['banned_reason'] ?? '')) !== '' ? ' Grund: ' . trim((string) $bannedMember['banned_reason']) : '');
            recordLoginAttempt($username, false, 'member', (int) $bannedMember['id']);
        } else {
            $member = getMemberByUsername($username);
            $loggedInMember = null;
            if ($member !== null && password_verify($password, $member['password_hash'])) {
                $loggedInMember = $member;
            } else {
                // v6.3: Panel-Admin-Fallback — nur wenn die Admin-Zugangsdaten stimmen
                // UND ein aktives Mitgliedskonto mit demselben Benutzernamen existiert
                // (verknüpft über admin/mitglieder.php). Kein automatisches Anlegen
                // hier: members.email ist Pflicht und steht in users nicht drin.
                $stmt = getPDO()->prepare('SELECT id, username, password_hash FROM {users} WHERE username = :u LIMIT 1');
                $stmt->execute([':u' => $username]);
                $adminRow = $stmt->fetch();
                if ($adminRow !== false && password_verify($password, (string) $adminRow['password_hash'])) {
                    $linked = getMemberByUsername($username, false);
                    if ($linked !== null && $linked['status'] === 'active') {
                        $loggedInMember = $linked;
                    }
                }
            }
            if ($loggedInMember !== null && memberLoginBlockedByEmail($loggedInMember)) {
                // v7.6: Passwort stimmt, aber E-Mail noch nicht bestätigt.
                // Kein Fehlversuch im Brute-Force-Zähler (Passwort war
                // richtig) — sonst wäre man nach dem Bestätigen evtl.
                // erst mal 15 Minuten gesperrt.
                $error = 'Deine E-Mail-Adresse ist noch nicht bestätigt. Bitte klicke auf den Link in der Bestätigungsmail (48 Stunden gültig) — danach kannst du dich einloggen.';
                $showResendLink = true;
            } elseif ($loggedInMember !== null) {
                // v6.4: 2FA-Zwischenschritt, falls das Mitglied 2FA aktiviert hat.
                if ((int) ($loggedInMember['totp_enabled'] ?? 0) === 1 && !empty($loggedInMember['totp_secret'])) {
                    $_SESSION['member_2fa_pending'] = [
                        'id' => (int) $loggedInMember['id'],
                        'username' => (string) $loggedInMember['username'],
                        'next' => $next,
                    ];
                    header('Location: login-2fa.php');
                    exit;
                }
                clearLoginAttempts($username);
                recordLoginAttempt($username, true, 'member', (int) $loggedInMember['id']);
                memberLogin($loggedInMember);
                header('Location: ' . ($next !== '' ? $next : loginLandingPage()));
                exit;
            }
            if (!$showResendLink) {
                recordLoginAttempt($username, false, 'member', $member ? (int) $member['id'] : null);
                $lock = loginLockStatus($username);
                $error = $lock['locked']
                    ? 'Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.'
                    : 'Benutzername oder Passwort falsch.';
            }
        }
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mitglieder</p>
    <h1>Login</h1>
    <p class="muted">Melde dich mit deinem Mitglieder-Konto an. Der Admin-Login ist separat unter <a href="admin/login.php">admin/login.php</a>. Panel-Admins können sich hier mit ihren Admin-Zugangsdaten anmelden, sobald im Admin-Panel (Mitglieder → „Panel-Admin als Mitglied“) ein verknüpftes Mitgliedskonto für sie angelegt wurde.</p>
    <?php if ($notice !== ''): ?><p class="alert"><?php echo e($notice); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?><?php if ($showResendLink): ?><br><a href="email-bestaetigen.php">Bestätigungsmail erneut senden →</a><?php endif; ?></p><?php endif; ?>
    <form method="post" action="login.php<?php echo $next !== '' ? '?next=' . urlencode($next) : ''; ?>" class="form-block">
      <label>Benutzername
        <input type="text" name="username" required autocomplete="username" autofocus>
      </label>
      <label>Passwort
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <button class="btn" type="submit">Einloggen</button>
    </form>
    <p class="muted">Mit aktivierter 2FA folgt nach dem Passwort noch der 6-stellige Code aus deiner Authenticator-App.</p>
    <p class="muted"><a href="passwort-vergessen.php">Passwort vergessen?</a> · <a href="email-bestaetigen.php">Bestätigungsmail erneut senden</a> · Noch kein Konto? <a href="registrieren.php">Registrieren →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
