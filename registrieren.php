<?php
// Registrierung für Mitglieder (v3). Nach Erfolg automatisch eingeloggt.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/email_blocklist.php';
$pageTitle = 'Registrieren';
$pageDescription = 'Werde kostenlos Mitglied der rusher2510-Community: Gaming, Coding und Streaming mit Wall, Forum, Squads und Events.';
$active = 'members';
$errors = [];
$values = ['username' => '', 'email' => '', 'display_name' => '', 'bio' => '', 'favorite_game' => ''];
// v6.8: Empfehlungsprogramm — ?ref=benutzername (auch als Hidden-Field im Formular).
$refCode = trim((string) ($_POST['ref'] ?? $_GET['ref'] ?? ''));
$referrer = null;
if ($refCode !== '' && featureEnabled('empfehlungsprogramm')) {
    $referrer = getMemberByUsername($refCode, false);
    if ($referrer !== null && (string) ($referrer['status'] ?? '') !== 'active') {
        $referrer = null;
    }
}
if (isMemberLoggedIn()) {
    header('Location: mein-profil.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $values['username'] = trim($_POST['username'] ?? '');
    $values['email'] = trim($_POST['email'] ?? '');
    $values['display_name'] = trim($_POST['display_name'] ?? '');
    $values['bio'] = trim($_POST['bio'] ?? '');
    $values['favorite_game'] = trim($_POST['favorite_game'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $passwordRepeat = (string) ($_POST['password_repeat'] ?? '');
    // v6.4: Mathe-Captcha (serverseitig geprüft, Session-basiert).
    if (!captchaVerify((string) ($_POST['captcha_answer'] ?? ''))) {
        $errors[] = 'Die Rechenaufgabe war falsch — bitte erneut versuchen.';
    }
    if (!isValidMemberUsername($values['username'])) {
        $errors[] = 'Benutzername: 3–20 Zeichen, nur Buchstaben, Zahlen, _ und -.';
    }
    if ($values['email'] === '' || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Bitte eine gültige E-Mail-Adresse eingeben.';
    } elseif (emailIsBlocked($values['email'])) {
        // v6.3: Wegwerf-/Trash-Mail gesperrt (Sperrliste im Admin-Panel).
        // Keine Details an den Nutzer: keine Liste, keine Domain-Nennung.
        $errors[] = 'Diese E-Mail-Adresse ist nicht erlaubt, bitte benutze eine echte E-Mail-Adresse.';
    }
    // v6.4: zentrale Passwort-Regel (mind. 8 Zeichen, Buchstabe + Zahl).
    $pwErr = validatePassword($password);
    if ($pwErr !== '') {
        $errors[] = $pwErr;
    } elseif ($password !== $passwordRepeat) {
        $errors[] = 'Die Passwörter stimmen nicht überein.';
    }
    if ($values['display_name'] === '') {
        $values['display_name'] = $values['username'];
    }
    if (mb_strlen($values['display_name']) > 50) {
        $errors[] = 'Der Anzeige-Name darf höchstens 50 Zeichen lang sein.';
    }
    if (mb_strlen($values['bio']) > 500) {
        $errors[] = 'Die Bio darf höchstens 500 Zeichen lang sein.';
    }
    if (mb_strlen($values['favorite_game']) > 100) {
        $errors[] = 'Das Lieblingsspiel darf höchstens 100 Zeichen lang sein.';
    }
    // v6.3: IP-Sperre — keine Registrierung von dieser IP.
    if (ipBanCheck('registrieren')) {
        $errors[] = 'Diese IP-Adresse ist gesperrt.';
    }
    // v6.4: Flood-Schutz — max. 3 Registrierungen pro Stunde je IP.
    if (!floodAllowed('registrierung', 'ip:' . visitorIp(), 3600, 3)) {
        $errors[] = 'Zu viele Registrierungen von dieser IP-Adresse — bitte in einer Stunde erneut versuchen.';
    }
    if ($errors === []) {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {members} WHERE username = :u OR email = :e');
        $stmt->execute([':u' => $values['username'], ':e' => $values['email']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors[] = 'Benutzername oder E-Mail ist bereits vergeben.';
        } else {
            // v6.3: Neue Mitglieder bekommen die Standardgruppe (Member).
            $defaultGroup = defaultGroup();
            $stmt = $pdo->prepare('INSERT INTO {members} (username, email, password_hash, display_name, bio, favorite_game, group_id) VALUES (:u, :e, :h, :d, :b, :g, :gid)');
            $stmt->execute([
                ':u' => $values['username'],
                ':e' => $values['email'],
                ':h' => password_hash($password, PASSWORD_DEFAULT),
                ':d' => $values['display_name'],
                ':b' => $values['bio'],
                ':g' => $values['favorite_game'],
                ':gid' => (int) $defaultGroup['id'],
            ]);
            $member = getMemberByUsername($values['username']);
            if ($member !== null) {
                // v6.4: erfolgreiche Registrierung im Flood-Log vermerken.
                floodRecord('registrierung', 'ip:' . visitorIp());
                awardPoints((int) $member['id'], 'registrierung', 10, 'reg-' . (string) $member['id']);
                // v6.8: Empfehlungsprogramm — Werber bekommt +25 Punkte.
                if ($referrer !== null && (int) $referrer['id'] !== (int) $member['id'] && memberColumnExists('referred_by')) {
                    $pdo->prepare('UPDATE {members} SET referred_by = :r WHERE id = :id')->execute([':r' => (int) $referrer['id'], ':id' => (int) $member['id']]);
                    awardPoints((int) $referrer['id'], 'empfehlung', 25, 'ref-' . (string) $member['id']);
                }
                memberLogin($member);
                header('Location: mein-profil.php?welcome=1');
                exit;
            }
            $errors[] = 'Registrierung fehlgeschlagen — bitte erneut versuchen.';
        }
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mitglieder</p>
    <h1>Registrieren</h1>
    <p class="muted">Werde Mitglied der Community: Profil, Gästebuch mit deinem Namen und eigene Merkliste. Die E-Mail-Adresse ist Pflicht (Wegwerf-Adressen werden blockiert) — es wird aber <strong>keine Bestätigungs-Mail</strong> verschickt, du kannst dich direkt nach der Registrierung einloggen.</p>
    <?php foreach ($errors as $err): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endforeach; ?>
    <?php if ($referrer !== null): ?><p class="alert">Du wurdest von <strong><?php echo e((string) $referrer['display_name']); ?></strong> (@<?php echo e((string) $referrer['username']); ?>) eingeladen — <?php echo e((string) $referrer['display_name']); ?> bekommt für deine Anmeldung +25 Punkte.</p><?php endif; ?>
    <form method="post" action="registrieren.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="ref" value="<?php echo e($refCode); ?>">
      <label>Benutzername * <span class="muted small">3–20 Zeichen, nur Buchstaben, Zahlen, _ und -</span>
        <input type="text" name="username" maxlength="20" pattern="[A-Za-z0-9_-]{3,20}" value="<?php echo e($values['username']); ?>" required autocomplete="username">
      </label>
      <label>E-Mail *
        <input type="email" name="email" maxlength="255" value="<?php echo e($values['email']); ?>" required autocomplete="email">
      </label>
      <label>Anzeige-Name
        <input type="text" name="display_name" maxlength="50" value="<?php echo e($values['display_name']); ?>" placeholder="Leer = Benutzername">
      </label>
      <label>Passwort * <span class="muted small">mind. 8 Zeichen, mind. 1 Buchstabe + 1 Zahl</span>
        <input type="password" name="password" minlength="8" required autocomplete="new-password">
      </label>
      <label>Passwort wiederholen *
        <input type="password" name="password_repeat" minlength="8" required autocomplete="new-password">
      </label>
      <label>Rechenaufgabe * <span class="muted small">Spamschutz — bitte lösen: <?php echo e(captchaQuestion()); ?> = ?</span>
        <input type="text" name="captcha_answer" inputmode="numeric" autocomplete="off" required>
      </label>
      <label>Lieblingsspiel
        <input type="text" name="favorite_game" maxlength="100" value="<?php echo e($values['favorite_game']); ?>">
      </label>
      <label>Bio <span class="muted small">max. 500 Zeichen</span>
        <textarea name="bio" rows="3" maxlength="500"><?php echo e($values['bio']); ?></textarea>
      </label>
      <button class="btn" type="submit">Konto erstellen</button>
    </form>
    <p class="muted">Schon dabei? <a href="login.php">Hier einloggen →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
