<?php
// v7.4.2: Kontaktformular — öffentliche Seite, für Gäste UND Mitglieder.
// Kein Mail-Versand: Die Anfrage landet in der Tabelle contact_messages
// und wird im Admin-Panel (admin/kontakt.php) bearbeitet. Mathe-Captcha
// + Flood-Schutz (1 je 10 s je IP) + Link-Sicherheit gegen Spam-Links.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/link_security.php';
$pageTitle = 'Kontakt';
$pageDescription = 'Kontakt zur rusher2510-Community: Schreib uns über das Kontaktformular — wir melden uns so schnell wie möglich.';
$active = '';
$pdo = getPDO();
$msg = '';
$error = '';
$values = ['name' => '', 'email' => '', 'betreff' => '', 'nachricht' => ''];
// Eingeloggte Mitglieder: Name + E-Mail vorbefüllen (kann geändert werden).
if (isMemberLoggedIn()) {
    $me = currentMember();
    if ($me !== null) {
        $values['name'] = (string) ($me['display_name'] ?? '');
        $values['email'] = (string) ($me['email'] ?? '');
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $values['name'] = trim((string) ($_POST['name'] ?? ''));
    $values['email'] = trim((string) ($_POST['email'] ?? ''));
    $values['betreff'] = trim((string) ($_POST['betreff'] ?? ''));
    $values['nachricht'] = trim((string) ($_POST['nachricht'] ?? ''));
    $captcha = (string) ($_POST['captcha_answer'] ?? '');
    if ($values['name'] === '' || $values['email'] === '' || $values['nachricht'] === '') {
        $error = 'Bitte Name, E-Mail-Adresse und Nachricht angeben.';
    } elseif (mb_strlen($values['name']) > 100) {
        $error = 'Der Name darf höchstens 100 Zeichen lang sein.';
    } elseif (filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
        $error = 'Bitte eine gültige E-Mail-Adresse eingeben.';
    } elseif (mb_strlen($values['betreff']) > 150) {
        $error = 'Der Betreff darf höchstens 150 Zeichen lang sein.';
    } elseif (mb_strlen($values['nachricht']) > 2000) {
        $error = 'Die Nachricht darf höchstens 2000 Zeichen lang sein.';
    } elseif (!captchaVerify($captcha)) {
        $error = 'Die Rechenaufgabe war falsch — bitte erneut versuchen.';
    } elseif (($linkCheck = linkCheckText($values['nachricht'], null, 'kontakt')) && !$linkCheck['ok']) {
        $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
    } elseif (!floodCheck('kontakt', 'ip:' . visitorIp(), 10, 1)) {
        $error = 'Bitte warte 10 Sekunden, bevor du die nächste Nachricht schickst.';
    } else {
        try {
            $stmt = $pdo->prepare('INSERT INTO {contact_messages} (name, email, subject, message, ip) VALUES (:n, :e, :s, :m, :ip)');
            $stmt->execute([
                ':n' => $values['name'], ':e' => $values['email'],
                ':s' => $values['betreff'], ':m' => $values['nachricht'],
                ':ip' => visitorIp(),
            ]);
            $msg = 'Danke für deine Nachricht! Wir melden uns so schnell wie möglich bei dir.';
            $values = ['name' => '', 'email' => '', 'betreff' => '', 'nachricht' => ''];
        } catch (Throwable $ex) {
            $error = 'Die Nachricht konnte nicht gespeichert werden. Bitte später erneut versuchen.';
        }
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Service · Kontakt</p>
    <h1>Kontakt.</h1>
    <p class="muted">Fragen zur Seite, zur Community oder ein Anliegen an den Admin? Schreib uns — wir antworten per E-Mail. Deine Daten werden nur zur Bearbeitung deiner Anfrage verwendet (s. <a href="datenschutz.php">Datenschutz</a>).</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <form method="post" action="kontakt.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <label>Name * (max. 100 Zeichen)
        <input type="text" name="name" maxlength="100" required value="<?php echo e($values['name']); ?>" placeholder="Dein Name">
      </label>
      <label>E-Mail * (für die Antwort)
        <input type="email" name="email" maxlength="255" required value="<?php echo e($values['email']); ?>" placeholder="name@beispiel.de">
      </label>
      <label>Betreff (optional, max. 150 Zeichen)
        <input type="text" name="betreff" maxlength="150" value="<?php echo e($values['betreff']); ?>" placeholder="Worum geht es?">
      </label>
      <label>Nachricht * (max. 2000 Zeichen)
        <textarea name="nachricht" rows="6" maxlength="2000" required placeholder="Deine Nachricht an uns …"><?php echo e($values['nachricht']); ?></textarea>
      </label>
      <label>Rechenaufgabe * <span class="muted small">Spamschutz — bitte lösen: <?php echo e(captchaQuestion()); ?> = ?</span>
        <input type="text" name="captcha_answer" inputmode="numeric" autocomplete="off" required placeholder="Ergebnis">
      </label>
      <button class="btn" type="submit">Nachricht senden</button>
    </form>
    <p class="muted small">Alternativ per E-Mail an die Adresse aus dem <a href="impressum.php">Impressum</a>. Bei einer Sperre bitte nicht das Kontaktformular nutzen, sondern den <a href="einspruch.php">Einspruch gegen Sperre</a>.</p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
