<?php
// v7.4.2: Einspruch gegen eine Sperre — öffentliche Seite, für Gäste UND
// Mitglieder (gesperrte Mitglieder sind ausgeloggt und brauchen den Zugang
// ohne Login). Der Einspruch landet in der Tabelle ban_appeals und wird im
// Admin-Panel (admin/einsprueche.php) bearbeitet. Es gibt KEIN automatisches
// Entsperren — der Admin entscheidet. Mathe-Captcha + Flood-Schutz.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$pageTitle = 'Einspruch gegen Sperre';
$pageDescription = 'Gegen eine Sperre auf rusher2510 Einspruch einlegen: Benutzername, E-Mail und Begründung angeben — der Admin prüft den Fall.';
$active = '';
$pdo = getPDO();
$msg = '';
$error = '';
$values = ['username' => '', 'email' => '', 'grund' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $values['username'] = trim((string) ($_POST['username'] ?? ''));
    $values['email'] = trim((string) ($_POST['email'] ?? ''));
    $values['grund'] = trim((string) ($_POST['grund'] ?? ''));
    $captcha = (string) ($_POST['captcha_answer'] ?? '');
    if ($values['username'] === '' || $values['email'] === '' || $values['grund'] === '') {
        $error = 'Bitte Benutzername, E-Mail-Adresse und Begründung angeben.';
    } elseif (mb_strlen($values['username']) > 50) {
        $error = 'Der Benutzername darf höchstens 50 Zeichen lang sein.';
    } elseif (filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
        $error = 'Bitte eine gültige E-Mail-Adresse eingeben.';
    } elseif (mb_strlen($values['grund']) > 2000) {
        $error = 'Die Begründung darf höchstens 2000 Zeichen lang sein.';
    } elseif (!captchaVerify($captcha)) {
        $error = 'Die Rechenaufgabe war falsch — bitte erneut versuchen.';
    } elseif (!floodCheck('einspruch', 'ip:' . visitorIp(), 10, 1)) {
        $error = 'Bitte warte 10 Sekunden, bevor du den nächsten Einspruch schickst.';
    } else {
        try {
            $stmt = $pdo->prepare('INSERT INTO {ban_appeals} (username, email, reason) VALUES (:u, :e, :r)');
            $stmt->execute([':u' => $values['username'], ':e' => $values['email'], ':r' => $values['grund']]);
            $msg = 'Danke — dein Einspruch ist eingegangen und wird geprüft. Du bekommst eine Antwort per E-Mail.';
            $values = ['username' => '', 'email' => '', 'grund' => ''];
        } catch (Throwable $ex) {
            $error = 'Der Einspruch konnte nicht gespeichert werden. Bitte später erneut versuchen.';
        }
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Service · Einspruch</p>
    <h1>Einspruch gegen Sperre.</h1>
    <p class="muted">Du wurdest gesperrt und hältst das für einen Fehler? Lege hier Einspruch ein — der Admin prüft deinen Fall und antwortet per E-Mail. Ein Einspruch hebt die Sperre nicht automatisch auf.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <form method="post" action="einspruch.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <label>Benutzername * (max. 50 Zeichen)
        <input type="text" name="username" maxlength="50" required value="<?php echo e($values['username']); ?>" placeholder="Dein Benutzername auf der Seite">
      </label>
      <label>E-Mail * (für die Antwort)
        <input type="email" name="email" maxlength="255" required value="<?php echo e($values['email']); ?>" placeholder="name@beispiel.de">
      </label>
      <label>Begründung * (max. 2000 Zeichen)
        <textarea name="grund" rows="6" maxlength="2000" required placeholder="Warum sollte die Sperre aufgehoben werden? Was ist passiert?"><?php echo e($values['grund']); ?></textarea>
      </label>
      <label>Rechenaufgabe * <span class="muted small">Spamschutz — bitte lösen: <?php echo e(captchaQuestion()); ?> = ?</span>
        <input type="text" name="captcha_answer" inputmode="numeric" autocomplete="off" required placeholder="Ergebnis">
      </label>
      <button class="btn" type="submit">Einspruch senden</button>
    </form>
    <p class="muted small">Allgemeine Fragen (keine Sperre) bitte über das <a href="kontakt.php">Kontaktformular</a>. Deine Daten werden nur zur Bearbeitung deines Einspruchs verwendet (s. <a href="datenschutz.php">Datenschutz</a>).</p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
