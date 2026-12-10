<?php
// Impressum (v7.4.2) — öffentliche Seite, für Gäste sichtbar.
// Inhalt: System → Einstellungen (Name, Adresse, E-Mail, freier Text).
// Platzhalter („[Name hier eintragen]" usw.) müssen vom Seitenbetreiber
// ausgefüllt werden — solange sie stehen, zeigt das Admin-Dashboard
// einen Hinweis. Keine persönlichen Daten erfunden. Seit v7.4.2 enthält
// der freie Text standardmäßig die Rechtstexte aus dem Impressum von
// test.srv-src.de (Haftungsausschluss, Links, Urheberrechte,
// Rechtsverstöße + Generator-Hinweis), angepasst auf rusher2510.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Impressum';
$active = '';
$impName = setting('impressum_name', '[Name hier eintragen]');
$impAdresse = setting('impressum_adresse', '[Straße und Hausnummer, PLZ Ort]');
$impEmail = setting('impressum_email', '[E-Mail-Adresse]');
$impText = setting('impressum_text', 'Angaben gemäß § 5 TMG.');
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Service · Rechtliches</p>
    <h1>Impressum.</h1>
    <div class="card">
      <h2>Angaben gemäß § 5 TMG</h2>
      <p><?php echo nl2br(e($impName)); ?><br><?php echo nl2br(e($impAdresse)); ?></p>
      <p>E-Mail: <?php echo e($impEmail); ?></p>
      <?php if (trim($impText) !== ''): ?>
      <p><?php echo nl2br(e($impText)); ?></p>
      <?php endif; ?>
    </div>
    <p class="muted">Verantwortlich für den Inhalt nach § 55 Abs. 2 RStV: <?php echo e($impName); ?>, <?php echo e($impAdresse); ?></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
