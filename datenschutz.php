<?php
// Datenschutzerklärung (v7.4.1) — öffentliche Seite, für Gäste sichtbar.
// Inhalt: System → Einstellungen (freier Text). Platzhalter müssen vom
// Seitenbetreiber ausgefüllt werden — solange sie stehen, zeigt das
// Admin-Dashboard einen Hinweis.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Datenschutz';
$active = '';
$dsText = setting('datenschutz_text', '[Bitte hier die Datenschutzerklärung eintragen: Wer speichert welche Daten, wozu, wie lange — z. B. Mitgliederdaten, Logins, Cookies.]');
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Service · Rechtliches</p>
    <h1>Datenschutz.</h1>
    <div class="card">
      <h2>Datenschutzerklärung</h2>
      <p><?php echo nl2br(e($dsText)); ?></p>
    </div>
    <div class="card">
      <h2>Kurz gesagt</h2>
      <p>Diese Seite speichert nur Daten, die für den Betrieb nötig sind: Mitgliederdaten (Benutzername, E-Mail, Profil), Logins und Sitzungen, Inhalte, die Mitglieder selbst posten (Wall, Forum, Gästebuch), sowie technische Logs (z. B. fehlgeschlagene Logins zum Schutz vor Angriffen). Es gibt keine Weitergabe an Dritte zu Werbezwecken und keine Tracking-Cookies. Mitglieder können ihre Daten als JSON exportieren (Profil → Daten exportieren) und die Löschung ihres Kontos beim Admin anfragen.</p>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
