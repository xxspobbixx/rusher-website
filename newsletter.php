<?php
// Newsletter-Anmeldung: E-Mail speichern (+ optional Name), keine Double-Opt-in,
// Bestätigung auf der Seite. Abmeldung über denselben Weg ist im Admin-Panel möglich.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Newsletter';
$active = '';
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $name = trim($_POST['name'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Bitte eine gültige E-Mail-Adresse angeben.';
    } else {
        try {
            $stmt = getPDO()->prepare('INSERT INTO {newsletter_subscribers} (email, name, active) VALUES (:email, :name, 1) ON DUPLICATE KEY UPDATE name = VALUES(name), active = 1');
            $stmt->execute([':email' => $email, ':name' => $name]);
            $msg = 'Danke! Du bist jetzt für den Newsletter angemeldet.';
        } catch (Throwable $ex) {
            $error = 'Anmeldung fehlgeschlagen. Bitte später erneut versuchen.';
        }
    }
}
$count = countNewsletterSubscribers();
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Newsletter</p>
    <h1>Immer auf dem Laufenden.</h1>
    <p class="muted">Neue Artikel, Events und Projekte direkt per E-Mail — kein Spam, Abmeldung jederzeit möglich. Aktuell <?php echo $count; ?> Abonnenten.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <form method="post" action="newsletter.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <label>Name (optional)<input type="text" name="name" maxlength="100"></label>
      <label>E-Mail *<input type="email" name="email" maxlength="255" required></label>
      <button class="btn" type="submit">Anmelden</button>
    </form>
    <p class="muted small">Deine E-Mail wird nur für den Newsletter genutzt und nicht weitergegeben.</p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
