<?php
// v9.0.0 Admin: SMTP-Einrichtung, Test-Mail, unbestätigte Konten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/email_confirmation.php';
require_once __DIR__ . '/../includes/v90.php';
requireLogin();
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save') {
        setSetting('smtp_host', trim((string) ($_POST['smtp_host'] ?? '')));
        setSetting('smtp_port', (string) max(1, min(65535, (int) ($_POST['smtp_port'] ?? 587))));
        $enc = (string) ($_POST['smtp_encryption'] ?? 'tls');
        setSetting('smtp_encryption', in_array($enc, ['tls', 'ssl', 'none'], true) ? $enc : 'tls');
        setSetting('smtp_username', trim((string) ($_POST['smtp_username'] ?? '')));
        if (!empty($_POST['smtp_password_clear'])) setSetting('smtp_password', '');
        elseif (trim((string) ($_POST['smtp_password'] ?? '')) !== '') setSetting('smtp_password', trim((string) $_POST['smtp_password']));
        $from = trim((string) ($_POST['mail_from'] ?? ''));
        setSetting('mail_from', filter_var($from, FILTER_VALIDATE_EMAIL) !== false ? $from : '');
        unset($GLOBALS['__r2510_settings_cache']);
        $msg = 'SMTP-Einstellungen gespeichert.';
        auditLog('smtp_einstellungen', 'SMTP-Einstellungen gespeichert (Host: ' . setting('smtp_host', '(leer)') . ').');
    } elseif ($action === 'test') {
        $to = trim((string) ($_POST['test_to'] ?? ''));
        [$ok, $error] = v90SmtpReady()
            ? v90SmtpSend($to, 'Test-Mail von ' . setting('site_title', 'rusher2510'), "Hallo!\n\nDiese Test-Mail bestätigt: Der SMTP-Versand funktioniert.\n\nViele Grüße\nDein " . setting('site_title', 'rusher2510') . '-Team')
            : [sendSystemMail($to, 'Test-Mail von ' . setting('site_title', 'rusher2510'), 'Test-Mail: Versand über Plugin-SMTP oder PHP mail().'), 'Kein Kern-SMTP eingerichtet, Fallback genutzt.'];
        setSetting('smtp_last_test', date('Y-m-d H:i:s'));
        setSetting('smtp_last_test_ok', $ok ? '1' : '0');
        if ($ok) $msg = 'Test-Mail an ' . $to . ' gesendet — bitte Postfach und Spam-Ordner prüfen.';
        else $err = 'Test-Mail fehlgeschlagen: ' . $error;
        auditLog('smtp_test', 'Test-Mail an ' . $to . ': ' . ($ok ? 'OK' : 'Fehler: ' . $error));
    } elseif ($action === 'resend' || $action === 'confirm') {
        $id = (int) ($_POST['member_id'] ?? 0);
        $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $member = $stmt->fetch();
        if ($member === false) $err = 'Mitglied nicht gefunden.';
        elseif ($action === 'confirm') {
            $msg = adminConfirmMemberEmail($id) ? 'Konto von ' . $member['username'] . ' manuell bestätigt.' : 'Bestätigung fehlgeschlagen.';
            auditLog('email_manuell_bestaetigt', 'Konto ' . $member['username'] . ' manuell bestätigt.');
        } else {
            $msg = sendEmailConfirmationMail($member) ? 'Bestätigungsmail erneut an ' . $member['username'] . ' gesendet.' : 'Versand fehlgeschlagen — SMTP prüfen.';
            auditLog('email_bestaetigung_erneut', 'Bestätigungsmail an ' . $member['username'] . ' erneut gesendet.');
        }
    }
}
$status = v90MailStatus();
$c = $status['config'];
admin_page_start('E-Mail & SMTP', 'mail', ['subtitle' => 'Versand einrichten, testen und unbestätigte Konten verwalten.']);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<?php if ($status['warning'] !== ''): ?><p class="alert alert-error">⚠️ <?php echo e($status['warning']); ?></p><?php endif; ?>
<div class="card">
  <h2>Status</h2>
  <p>SMTP: <?php echo $status['smtp_ready'] ? '✅ eingerichtet (' . e($c['host']) . ':' . (int) $c['port'] . ', ' . e(strtoupper($c['encryption'])) . ')' : '⚠️ nicht eingerichtet'; ?><br>
  E-Mail-Bestätigung: <?php echo $status['confirmation_on'] ? 'AN' : 'AUS'; ?> · Unbestätigte Konten: <?php echo (int) $status['unconfirmed']; ?><br>
  Letzter Test: <?php echo $status['last_test'] !== '' ? e($status['last_test']) . ' — ' . ($status['last_test_ok'] === '1' ? '✅ OK' : '❌ Fehler') : 'noch keiner'; ?></p>
  <p class="muted">Anleitung: Beim Mail-Anbieter SMTP-Host, Port (587 = STARTTLS, 465 = SSL), Benutzername und Passwort (oft ein App-Passwort) holen und unten eintragen. Absender muss zum Anbieter passen. Danach Test-Mail senden und eine Test-Registrierung machen.</p>
</div>
<div class="card">
  <h2>SMTP-Einstellungen</h2>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="save">
    <label>SMTP-Host <input type="text" name="smtp_host" value="<?php echo e($c['host']); ?>" placeholder="smtp.beispiel.de"></label>
    <label>Port <input type="number" name="smtp_port" value="<?php echo (int) $c['port']; ?>" min="1" max="65535"></label>
    <label>Verschlüsselung
      <select name="smtp_encryption">
        <option value="tls"<?php echo $c['encryption'] === 'tls' ? ' selected' : ''; ?>>STARTTLS (Port 587)</option>
        <option value="ssl"<?php echo $c['encryption'] === 'ssl' ? ' selected' : ''; ?>>SSL (Port 465)</option>
        <option value="none"<?php echo $c['encryption'] === 'none' ? ' selected' : ''; ?>>Keine (nicht empfohlen)</option>
      </select></label>
    <label>Benutzername <input type="text" name="smtp_username" value="<?php echo e($c['username']); ?>" autocomplete="off"></label>
    <label>Passwort <?php echo $c['password_set'] ? '<span class="muted small">(gespeichert — leer = unverändert)</span>' : ''; ?>
      <input type="password" name="smtp_password" value="" autocomplete="new-password" placeholder="<?php echo $c['password_set'] ? '••••••••' : 'SMTP-Passwort / App-Passwort'; ?>"></label>
    <label class="check"><input type="checkbox" name="smtp_password_clear" value="1"> Gespeichertes Passwort löschen</label>
    <label>Absender-E-Mail <input type="email" name="mail_from" value="<?php echo e($c['from']); ?>" placeholder="noreply@beispiel.de"></label>
    <button class="btn" type="submit">Speichern</button>
  </form>
</div>
<div class="card">
  <h2>Test-Mail</h2>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="test">
    <label>Empfänger <input type="email" name="test_to" required placeholder="deine@mail.de"></label>
    <button class="btn" type="submit">Test-Mail senden</button>
  </form>
</div>
<div class="card">
  <h2>Unbestätigte Konten (<?php echo (int) $status['unconfirmed']; ?>)</h2>
  <?php $pending = v90UnconfirmedMembers(); ?>
  <?php if ($pending === []): ?><p class="muted">Keine unbestätigten Konten. 🎉</p><?php else: ?>
  <table class="admin-table"><thead><tr><th>Mitglied</th><th>E-Mail</th><th>Registriert</th><th>Aktionen</th></tr></thead><tbody>
  <?php foreach ($pending as $m): ?>
    <tr><td><?php echo e($m['display_name']); ?> (@<?php echo e($m['username']); ?>)</td>
    <td><?php echo e($m['email']); ?></td><td><?php echo e((string) $m['created_at']); ?></td>
    <td>
      <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="resend"><input type="hidden" name="member_id" value="<?php echo (int) $m['id']; ?>"><button class="btn btn-small" type="submit">Mail erneut senden</button></form>
      <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="confirm"><input type="hidden" name="member_id" value="<?php echo (int) $m['id']; ?>"><button class="btn btn-small btn-ghost" type="submit">Manuell bestätigen</button></form>
    </td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
