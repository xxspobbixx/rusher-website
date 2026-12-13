<?php
// v7.6: E-Mail-Adresse bestätigen (Link aus der Bestätigungsmail) und
// Bestätigungsmail erneut senden. Öffentliche Seite (kein Login nötig —
// das Konto kann sich vor der Bestätigung ja nicht einloggen), aber
// noindex + robots-Disallow wie login.php (includes/seo.php, robots.txt).
// Der Token steht nur als SHA-256-Hash in der DB, ist 48 Stunden gültig
// und einmalig. Erneutes Senden: generische Antwort (verrät nicht, ob
// es das Konto gibt), Rate-Limit max. 3 Mails/Stunde je Konto und
// max. 10/Stunde je IP (Flood-Log wie bei der Registrierung).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$pageTitle = 'E-Mail bestätigen';
$pageDescription = 'Bestätige deine E-Mail-Adresse, um dein Mitglieder-Konto bei der rusher2510-Community zu aktivieren.';
$active = 'members';
$msg = '';
$msgKind = '';
$token = trim((string) ($_GET['token'] ?? ''));

if ($token !== '') {
    $result = confirmEmailByToken($token);
    if ($result['ok']) {
        $msg = '✅ Deine E-Mail-Adresse ist bestätigt — dein Konto ist jetzt aktiv. Du kannst dich jetzt einloggen.';
        $msgKind = 'ok';
    } else {
        $msg = $result['error'];
        $msgKind = 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string) ($_POST['email'] ?? ''));
    // Generische Antwort in jedem Fall — kein Verraten, ob ein Konto
    // mit dieser E-Mail existiert oder schon bestätigt ist.
    $msg = 'Falls ein noch unbestätigtes Konto mit dieser E-Mail-Adresse existiert und das Limit (max. 3 Bestätigungsmails pro Stunde) nicht überschritten ist, wurde eine neue Bestätigungsmail verschickt. Sie ist 48 Stunden gültig — bitte auch im Spam-Ordner nachschauen.';
    $msgKind = 'ok';
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false && emailConfirmationEnabled() && emailConfirmationColumnExists()) {
        try {
            $stmt = getPDO()->prepare("SELECT * FROM {members} WHERE email = :e AND status = 'active' LIMIT 1");
            $stmt->execute([':e' => $email]);
            $member = $stmt->fetch();
            if ($member !== false && !memberEmailConfirmed($member)) {
                $memberKey = 'member:' . (int) $member['id'];
                $ipKey = 'ip:' . visitorIp();
                if (floodAllowed('email_bestaetigung', $memberKey, 3600, 3)
                    && floodAllowed('email_bestaetigung_ip', $ipKey, 3600, 10)) {
                    floodRecord('email_bestaetigung', $memberKey);
                    floodRecord('email_bestaetigung_ip', $ipKey);
                    sendEmailConfirmationMail($member);
                }
            }
        } catch (Throwable $ex) {
            // Generische Antwort bleibt — kein Fehler-Detail nach außen.
        }
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mitglieder</p>
    <h1>E-Mail bestätigen</h1>
    <?php if ($msg !== ''): ?><p class="alert<?php echo $msgKind === 'error' ? ' alert-error' : ''; ?>"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($msgKind === 'ok' && $token !== ''): ?>
      <p><a class="btn" href="login.php">Jetzt einloggen →</a></p>
    <?php endif; ?>
    <p class="muted">Nach der Registrierung schicken wir dir eine Bestätigungsmail mit einem Link (48 Stunden gültig). Erst nach dem Klick auf den Link kannst du dich einloggen. Keine Mail bekommen? Hier kannst du sie erneut anfordern — bitte auch im Spam-Ordner nachschauen.</p>
    <form method="post" action="email-bestaetigen.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <label>E-Mail-Adresse deines Kontos
        <input type="email" name="email" maxlength="255" required autocomplete="email">
      </label>
      <button class="btn" type="submit">Bestätigungsmail erneut senden</button>
    </form>
    <p class="muted">Kommt die Mail gar nicht an, melde dich über das <a href="kontakt.php">Kontaktformular</a> beim Admin — er kann dein Konto im Panel manuell bestätigen.</p>
    <p class="muted"><a href="login.php">← Zurück zum Login</a> · Noch kein Konto? <a href="registrieren.php">Registrieren →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
