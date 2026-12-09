<?php
// Einstellungen bearbeiten (Tabelle settings).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
// v4: Privatsphäre-Schalter (Standard 0 = nur eingeloggt). Werden als
// Checkboxen gespeichert (angekreuzt = öffentlich für Gäste).
$privacyKeys = [
    'members_public'       => 'Mitgliederliste &amp; Profile für Gäste öffentlich (Standard: AUS — nur eingeloggt)',
    'guestbook_public'     => 'Gästebuch für Gäste öffentlich (Standard: AUS — nur eingeloggt)',
    'squad_public'         => 'Squad für Gäste öffentlich (Standard: AUS — nur eingeloggt, Links nie für Gäste)',
    'show_new_members_home' => 'Neueste Mitglieder auf der Startseite auch für Gäste zeigen (Standard: AUS — Gäste sehen nur einen Teaser mit der Zahl)',
];
$keys = [
    'site_title'  => 'Seitentitel',
    'site_description' => 'SEO-Beschreibung (Meta-Description)',
    'hero_title'  => 'Hero-Titel',
    'hero_text'   => 'Hero-Text',
    'about_text'  => 'Über-mich-Text',
    'github_url'  => 'GitHub-URL',
    'twitch_url'  => 'Twitch-URL',
    'youtube_url' => 'YouTube-URL',
    'discord_url' => 'Discord-URL',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $stmt = $pdo->prepare('INSERT INTO {settings} (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    foreach ($keys as $k => $label) {
        $stmt->execute([':k' => $k, ':v' => trim($_POST[$k] ?? '')]);
    }
    foreach ($privacyKeys as $k => $label) {
        $stmt->execute([':k' => $k, ':v' => isset($_POST[$k]) && $_POST[$k] === '1' ? '1' : '0']);
    }
    // v6.5: Wartungsmodus (Schalter + Nachricht).
    $stmt->execute([':k' => 'maintenance_mode', ':v' => isset($_POST['maintenance_mode']) && $_POST['maintenance_mode'] === '1' ? '1' : '0']);
    $stmt->execute([':k' => 'maintenance_message', ':v' => trim((string) ($_POST['maintenance_message'] ?? ''))]);
    // v6.6: GitHub-Token für den Update-Manager (optional — nur bei
    // privatem Repo nötig; bei öffentlichem Repo leer lassen). Leer =
    // bisherigen Token behalten; Haken = löschen.
    $githubToken = trim((string) ($_POST['github_token'] ?? ''));
    if (!empty($_POST['delete_github_token'])) {
        $stmt->execute([':k' => 'github_token', ':v' => '']);
        auditLog('github_token_geloescht', 'GitHub-Token für den Update-Manager gelöscht.');
    } elseif ($githubToken !== '') {
        $stmt->execute([':k' => 'github_token', ':v' => $githubToken]);
        setSetting('update_last_check', '0'); // nächste Prüfung mit neuem Token
        auditLog('github_token_gespeichert', 'GitHub-Token für den Update-Manager gespeichert (endet auf …' . substr($githubToken, -4) . ').');
    }
    $msg = 'Einstellungen gespeichert. Die Privatsphäre-Schalter greifen sofort.';
    // v6.4: Einstellungen-Änderung im Audit-Log.
    auditLog('einstellungen_geaendert', 'Seiten- und Privatsphäre-Einstellungen gespeichert.');
}
$values = [];
foreach ($pdo->query('SELECT `key`, `value` FROM {settings}')->fetchAll() as $row) {
    $values[$row['key']] = $row['value'];
}
?>
<?php admin_page_start('Einstellungen', 'einstellungen'); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="einstellungen.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <?php foreach ($keys as $k => $label): ?>
    <label><?php echo e($label); ?>
      <?php if ($k === 'hero_text' || $k === 'about_text' || $k === 'site_description'): ?>
        <textarea name="<?php echo e($k); ?>" rows="4"><?php echo e((string) ($values[$k] ?? '')); ?></textarea>
      <?php else: ?>
        <input type="text" name="<?php echo e($k); ?>" value="<?php echo e((string) ($values[$k] ?? '')); ?>">
      <?php endif; ?>
    </label>
  <?php endforeach; ?>
  <h2>Privatsphäre — was Gäste sehen dürfen</h2>
  <p class="muted">Standard ist überall AUS: Gäste sehen keine Mitglieder, Profile, Gästebuch oder Squad-Details und werden auf die Login-Seite geschickt. E-Mail-Adressen sind nie öffentlich — das lässt sich hier nicht einschalten.</p>
  <?php foreach ($privacyKeys as $k => $label): ?>
    <label class="check"><input type="checkbox" name="<?php echo e($k); ?>" value="1"<?php echo ((string) ($values[$k] ?? '0')) === '1' ? ' checked' : ''; ?>> <?php echo $label; ?></label>
  <?php endforeach; ?>
  <h2>Wartungsmodus</h2>
  <p class="muted">Wenn der Wartungsmodus an ist, sehen Mitglieder und Gäste nur die Wartungsseite (wartung.php). Panel-Admins kommen trotzdem rein, und der Admin-Login bleibt erreichbar.</p>
  <label class="check"><input type="checkbox" name="maintenance_mode" value="1"<?php echo ((string) ($values['maintenance_mode'] ?? '0')) === '1' ? ' checked' : ''; ?>> Wartungsmodus einschalten</label>
  <label>Wartungs-Nachricht
    <textarea name="maintenance_message" rows="3"><?php echo e((string) ($values['maintenance_message'] ?? 'Wir arbeiten gerade an der Seite — bitte in Kürze wieder vorbeischauen.')); ?></textarea>
  </label>
  <h2>Update-Manager — GitHub-Token (optional)</h2>
  <p class="muted"><strong>Nur nötig, wenn das GitHub-Repo privat ist — bei öffentlichem Repo leer lassen.</strong> Die Update-Prüfung (System → Update) versucht es zuerst ohne Token. Der Token braucht nur Lese-Zugriff (<em>classic</em> Personal Access Token mit <code>repo</code> oder <em>fine-grained</em> mit <code>Contents: Read</code>). Anlegen: GitHub → Settings → Developer settings → Personal access tokens. Der Token wird in der Datenbank gespeichert und hier nie im Klartext angezeigt<?php echo ((string) ($values['github_token'] ?? '')) !== '' ? ' (hinterlegt, endet auf ' . e(substr((string) $values['github_token'], -4)) . ')' : ' (keiner hinterlegt)'; ?>. Leer lassen heißt: bisherigen Token behalten.</p>
  <label>GitHub-Token (optional — nur bei privatem Repo)
    <input type="password" name="github_token" value="" placeholder="ghp_… (leer lassen bei öffentlichem Repo)" autocomplete="off">
  </label>
  <?php if (((string) ($values['github_token'] ?? '')) !== ''): ?>
    <label class="check"><input type="checkbox" name="delete_github_token" value="1"> Token löschen</label>
  <?php endif; ?>
  <button class="btn" type="submit">Speichern</button>
</form>
</div>
<?php admin_page_end(); ?>
