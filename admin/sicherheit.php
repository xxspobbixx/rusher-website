<?php
// v6.4 Admin: Sicherheit — 2FA (TOTP) für den Panel-Admin einrichten,
// Login-Sperren einsehen/aufheben, Login-Verlauf und eigene Sitzungen.
// 2FA ist für Panel-Admins Pflicht: Wer sie noch nicht eingerichtet hat,
// sieht im Dashboard eine Warnung. Einrichten: Secret erzeugen, in der
// Authenticator-App eintragen, Code bestätigen — erst dann aktiv.
// Deaktivieren nur mit Passwort + Code. Backup-Codes: 10 Einmal-Codes,
// nur als Hash in der DB, werden einmalig angezeigt.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/v90.php'; // v9.0.0
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';
$showBackupCodes = null;

$stmt = $pdo->prepare('SELECT id, username, totp_secret, totp_enabled FROM {users} WHERE id = :id LIMIT 1');
$stmt->execute([':id' => (int) $_SESSION['admin_id']]);
$admin = $stmt->fetch();
$enabled = $admin !== false && (int) ($admin['totp_enabled'] ?? 0) === 1 && !empty($admin['totp_secret']);
$remaining = $admin !== false ? backupCodesRemaining('users', (int) $admin['id']) : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'setup_start') {
        $_SESSION['admin_2fa_setup_secret'] = totpGenerateSecret();
        unset($_SESSION['admin_2fa_backup_plain']);
    } elseif ($action === 'setup_confirm') {
        $secret = (string) ($_SESSION['admin_2fa_setup_secret'] ?? '');
        $code = trim((string) ($_POST['code'] ?? ''));
        if ($secret === '') {
            $err = 'Bitte zuerst auf „Einrichten“ klicken, um ein Secret zu erzeugen.';
        } elseif (!totpVerify($secret, $code)) {
            $err = 'Der Code stimmt nicht — bitte den aktuellen Code aus der Authenticator-App eingeben.';
        } else {
            $codes = backupCodesGenerate(10);
            $pdo->prepare('UPDATE {users} SET totp_secret = :s, totp_enabled = 1, totp_backup_codes = :b WHERE id = :id')
                ->execute([':s' => $secret, ':b' => json_encode($codes['hashes']), ':id' => (int) $_SESSION['admin_id']]);
            $_SESSION['admin_2fa_backup_plain'] = $codes['plain'];
            unset($_SESSION['admin_2fa_setup_secret']);
            $showBackupCodes = $codes['plain'];
            $enabled = true;
            $remaining = 10;
            $msg = 'Zwei-Faktor-Authentifizierung ist jetzt für deinen Admin-Account aktiviert! Bitte die Backup-Codes unten sicher aufbewahren — sie werden nur jetzt einmal angezeigt.';
            auditLog('2fa_aktiviert', '2FA für Admin-Account aktiviert.');
        }
    } elseif ($action === 'disable') {
        $password = (string) ($_POST['password'] ?? '');
        $code = trim((string) ($_POST['code'] ?? ''));
        $row = $pdo->prepare('SELECT password_hash, totp_secret FROM {users} WHERE id = :id LIMIT 1');
        $row->execute([':id' => (int) $_SESSION['admin_id']]);
        $me = $row->fetch();
        if ($me === false || !password_verify($password, (string) $me['password_hash'])) {
            $err = 'Das Passwort ist falsch.';
        } elseif (!totpVerify((string) ($me['totp_secret'] ?? ''), $code) && !backupCodeUse('users', (int) $_SESSION['admin_id'], $code)) {
            $err = 'Der Code ist falsch.';
        } else {
            $pdo->prepare('UPDATE {users} SET totp_secret = NULL, totp_enabled = 0, totp_backup_codes = NULL WHERE id = :id')
                ->execute([':id' => (int) $_SESSION['admin_id']]);
            unset($_SESSION['admin_2fa_setup_secret'], $_SESSION['admin_2fa_backup_plain']);
            $enabled = false;
            $remaining = 0;
            $msg = 'Zwei-Faktor-Authentifizierung ist jetzt deaktiviert. Hinweis: 2FA ist für Panel-Admins Pflicht — bitte wieder einrichten.';
            auditLog('2fa_deaktiviert', '2FA für Admin-Account deaktiviert.');
        }
    } elseif ($action === 'backup_neu') {
        $code = trim((string) ($_POST['code'] ?? ''));
        if (!$enabled || !totpVerify((string) ($admin['totp_secret'] ?? ''), $code)) {
            $err = 'Der Code ist falsch — neue Backup-Codes wurden nicht erzeugt.';
        } else {
            $codes = backupCodesGenerate(10);
            $pdo->prepare('UPDATE {users} SET totp_backup_codes = :b WHERE id = :id')
                ->execute([':b' => json_encode($codes['hashes']), ':id' => (int) $_SESSION['admin_id']]);
            $_SESSION['admin_2fa_backup_plain'] = $codes['plain'];
            $showBackupCodes = $codes['plain'];
            $remaining = 10;
            $msg = 'Neue Backup-Codes erzeugt — die alten sind jetzt ungültig.';
            auditLog('2fa_backup_neu', 'Neue Backup-Codes für Admin-Account erzeugt.');
        }
    } elseif ($action === 'enforce_2fa') {
        setSetting('admin_2fa_required', !empty($_POST['admin_2fa_required']) ? '1' : '0');
        unset($GLOBALS['__r2510_settings_cache']);
        $msg = settingBool('admin_2fa_required', false)
            ? '2FA-Pflicht ist AN: Admins ohne eingerichtete 2FA landen ab jetzt auf dieser Seite, bis sie sie einrichten.'
            : '2FA-Pflicht ist AUS (2FA bleibt empfohlen).';
        auditLog('2fa_pflicht', $msg);
    } elseif ($action === 'unlock_user') {
        $u = trim((string) ($_POST['username'] ?? ''));
        if ($u !== '') {
            clearLoginAttempts($u);
            $msg = 'Login-Sperre für Benutzer „' . $u . '“ aufgehoben.';
            auditLog('login_sperre_aufgehoben', 'Login-Sperre für Benutzer „' . $u . '“ aufgehoben.');
        }
    } elseif ($action === 'unlock_ip') {
        $ip = trim((string) ($_POST['ip'] ?? ''));
        if ($ip !== '') {
            clearLoginAttempts('', $ip);
            $msg = 'Login-Sperre für IP ' . $ip . ' aufgehoben.';
            auditLog('login_sperre_aufgehoben', 'Login-Sperre für IP ' . $ip . ' aufgehoben.');
        }
    } elseif ($action === 'sitzung_abmelden') {
        $ok=revokeSessionRecord('admin',(int)$_SESSION['admin_id'],(int)($_POST['session_id']??0));$msg=$ok?'Gerät abgemeldet.':'Diese Sitzung kann hier nicht abgemeldet werden.';if($ok)auditLog('sitzungen_abgemeldet','Einzelne Admin-Sitzung abgemeldet.');
    } elseif ($action === 'sitzungen_abmelden') {
        $revoked = revokeOtherSessions('admin', (int) $_SESSION['admin_id']);
        $msg = $revoked . ' andere Admin-Sitzung(en) abgemeldet.';
        auditLog('sitzungen_abgemeldet', $revoked . ' andere Admin-Sitzung(en) abgemeldet.');
    }
}
if ($showBackupCodes === null && !empty($_SESSION['admin_2fa_backup_plain'])) {
    $showBackupCodes = $_SESSION['admin_2fa_backup_plain'];
    unset($_SESSION['admin_2fa_backup_plain']);
}
$setupSecret = (string) ($_SESSION['admin_2fa_setup_secret'] ?? '');
$locks = getLoginLocks();

// Login-Verlauf (Filter: Typ / Erfolg).
$filterType = (string) ($_GET['typ'] ?? '');
$filterOk = (string) ($_GET['erfolg'] ?? '');
if (!in_array($filterType, ['admin', 'member'], true)) { $filterType = ''; }
if (!in_array($filterOk, ['1', '0'], true)) { $filterOk = ''; }
$history = [];
try {
    $where = ['1 = 1'];
    $params = [];
    if ($filterType !== '') { $where[] = 'user_type = :t'; $params[':t'] = $filterType; }
    if ($filterOk !== '') { $where[] = 'success = :s'; $params[':s'] = (int) $filterOk; }
    $stmt = $pdo->prepare('SELECT * FROM {login_history} WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC, id DESC LIMIT 50');
    $stmt->execute($params);
    $history = $stmt->fetchAll();
} catch (Throwable $ex) {
    $history = [];
}
$mySessions = getUserSessions('admin', (int) $_SESSION['admin_id']);

// v6.8: Sicherheits-Checkliste — je Punkt Status ok / Warnung / nicht prüfbar
// plus Empfehlung. Kein Punkt repariert hier etwas automatisch.
$secChecks = [];
$isHttps = (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
$secChecks[] = ['label' => 'HTTPS aktiv', 'state' => $isHttps ? 'ok' : 'warn', 'text' => $isHttps ? 'Die Seite läuft über HTTPS.' : 'Die Seite läuft über HTTP — bitte HTTPS einrichten (die .htaccess leitet HTTP → HTTPS weiter, außer auf localhost).'];
$httpOnly = (string) ini_get('session.cookie_httponly') === '1';
$secChecks[] = ['label' => 'Session-Cookies HttpOnly', 'state' => $httpOnly ? 'ok' : 'warn', 'text' => $httpOnly ? 'Session-Cookies sind HttpOnly (kein Zugriff per JavaScript).' : 'Session-Cookies sind NICHT HttpOnly — in includes/config.php steht session.cookie_httponly = 1.'];
$debugOff = in_array(strtolower((string) ini_get('display_errors')), ['0', '', 'off'], true);
$secChecks[] = ['label' => 'DEBUG aus (display_errors)', 'state' => $debugOff ? 'ok' : 'warn', 'text' => $debugOff ? 'Fehlermeldungen werden Besuchern nicht angezeigt.' : 'display_errors ist AN — im Produktivbetrieb bitte auf 0 setzen (includes/config.php), sonst sehen Besucher PHP-Fehler.'];
// config.php-Schutz: per Web abrufen — PHP-Dateien werden ausgeführt, der
// Quelltext darf dabei nicht sichtbar werden.
$configState = 'unknown';
$configText = 'Nicht prüfbar (kein Abruf möglich — Hinweis: PHP-Dateien werden vom Server ausgeführt, der Quelltext ist im Browser nicht sichtbar).';
if (!empty($_SERVER['HTTP_HOST'])) {
    $cfgScheme = $isHttps ? 'https' : 'http';
    $cfgUrl = $cfgScheme . '://' . $_SERVER['HTTP_HOST'] . (defined('BASE_URL') ? (string) BASE_URL : '') . '/includes/config.php';
    $cfgBody = @file_get_contents($cfgUrl, false, stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]));
    if ($cfgBody !== false) {
        if (str_contains($cfgBody, 'DB_PASS') || str_contains($cfgBody, 'define(')) {
            $configState = 'warn';
            $configText = 'WARNUNG: includes/config.php liefert Quelltext per Web aus! Bitte sofort prüfen (PHP-Ausführung / .htaccess).';
        } else {
            $configState = 'ok';
            $configText = 'config.php liefert per Web keinen Quelltext (wird als PHP ausgeführt).';
        }
    }
}
$secChecks[] = ['label' => 'config.php geschützt (nicht per Web lesbar)', 'state' => $configState, 'text' => $configText];
$headersSent = headers_list();
$hasCsp = false;
foreach ($headersSent as $h) {
    if (stripos($h, 'X-Content-Type-Options:') === 0) { $hasCsp = true; }
}
$secChecks[] = ['label' => 'Security-Header aktiv', 'state' => $hasCsp ? 'ok' : 'warn', 'text' => $hasCsp ? 'Security-Header (X-Content-Type-Options u. a.) werden gesendet.' : 'Keine Security-Header in der Antwort gefunden — sie werden in includes/config.php → includes/security.php gesetzt.'];
$secChecks[] = ['label' => '2FA für Admin aktiv', 'state' => $enabled ? 'ok' : 'warn', 'text' => $enabled ? 'Zwei-Faktor-Authentifizierung ist für deinen Admin-Account aktiviert.' : '2FA ist NICHT aktiviert — bitte oben auf dieser Seite einrichten (für Panel-Admins Pflicht).'];
$latestKnown = setting('update_latest_version', '');
if ($latestKnown === '' || $latestKnown === '0') {
    $secChecks[] = ['label' => 'Updates aktuell', 'state' => 'unknown', 'text' => 'Noch nie geprüft — bitte unter System → Update die Prüfung ausführen.'];
} elseif (version_compare($latestKnown, SITE_VERSION, '>')) {
    $secChecks[] = ['label' => 'Updates aktuell', 'state' => 'warn', 'text' => 'Update verfügbar: v' . $latestKnown . ' (installiert: v' . SITE_VERSION . ') — bitte unter System → Update installieren.'];
} else {
    $secChecks[] = ['label' => 'Updates aktuell', 'state' => 'ok', 'text' => 'Auf dem neuesten Stand (v' . SITE_VERSION . ', letzte Prüfung: ' . date('d.m.Y H:i', (int) setting('update_last_check', '0')) . ').'];
}
$backupFiles = glob(__DIR__ . '/../storage/backups/*.{zip,sql}', GLOB_BRACE) ?: [];
$secChecks[] = ['label' => 'Backups vorhanden', 'state' => $backupFiles !== [] ? 'ok' : 'warn', 'text' => $backupFiles !== [] ? count($backupFiles) . ' Backup(s) in storage/backups/ vorhanden.' : 'Kein Backup in storage/backups/ vorhanden — bitte unter System → Export & Backup oder vor einem Update anlegen.'];

admin_page_start('Sicherheit', 'sicherheit', [
    'subtitle' => '2FA, Login-Sperren, Login-Verlauf und Sitzungen.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<?php $v90sec = v90SecuritySummary(); ?>
<?php if (isset($_GET['2fa-pflicht'])): ?><p class="alert alert-error">🔐 2FA ist Pflicht: Bitte richte unten die Zwei-Faktor-Authentifizierung ein, danach ist das Admin-Panel wieder frei.</p><?php endif; ?>
<div class="card">
  <h2>🛡️ Sicherheits-Status (v9.0.0)</h2>
  <p>Fehlgeschlagene Logins (24 Std.): <strong><?php echo (int) $v90sec['failed_24h']; ?></strong><?php echo $v90sec['failed_24h'] >= 10 ? ' ⚠️ Auffällig viele — Login-Verlauf unten prüfen!' : ''; ?><br>
  Aktive Login-Sperren: <?php echo count($v90sec['locks']); ?></p>
  <table class="admin-table"><thead><tr><th>Admin</th><th>2FA</th><th>Backup-Codes übrig</th></tr></thead><tbody>
  <?php foreach ($v90sec['admins'] as $a): ?>
    <tr><td><?php echo e($a['username']); ?></td>
    <td><?php echo (int) $a['totp_enabled'] === 1 ? '✅ aktiv' : '⚠️ nicht eingerichtet'; ?></td>
    <td><?php echo (int) $a['backup_codes']; ?><?php echo (int) $a['totp_enabled'] === 1 && (int) $a['backup_codes'] <= 2 ? ' ⚠️ bald neue erzeugen' : ''; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="enforce_2fa">
    <label class="check"><input type="checkbox" name="admin_2fa_required" value="1"<?php echo $v90sec['enforce_2fa'] ? ' checked' : ''; ?>> 2FA-Pflicht für alle Panel-Admins (ohne 2FA nur diese Seite)</label>
    <button class="btn" type="submit">Speichern</button>
  </form>
  <p class="muted">Einrichten geht unten auf dieser Seite: Authenticator-App (z. B. Google/Microsoft Authenticator, Aegis) installieren, „Einrichten“ klicken, QR-Code scannen, Code bestätigen, Backup-Codes sicher aufbewahren.</p>
</div>

<?php if ($showBackupCodes !== null): ?>
<div class="card">
  <h2>Deine Backup-Codes — nur jetzt sichtbar!</h2>
  <p><strong>Bitte sofort sicher aufbewahren</strong> (z. B. Passwort-Manager oder ausgedruckt). Jeder Code funktioniert nur einmal — falls du dein Handy verlierst, kommst du mit einem Backup-Code wieder rein. Sie werden danach nirgends mehr angezeigt.</p>
  <ul>
    <?php foreach ($showBackupCodes as $c): ?><li><code><?php echo e($c); ?></code></li><?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="card">
  <h2>Zwei-Faktor-Authentifizierung (2FA) — für Panel-Admins Pflicht</h2>
  <?php if (!$enabled): ?>
    <p><strong>Status: NICHT aktiviert.</strong> Bitte jetzt einrichten — das Dashboard warnt, solange 2FA aus ist.</p>
    <?php if ($setupSecret === ''): ?>
    <form method="post" action="sicherheit.php">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="setup_start">
      <button class="btn" type="submit">2FA einrichten</button>
    </form>
    <?php else: ?>
    <?php echo totpQrHtml(totpAuthUrl($setupSecret, (string) ($_SESSION['admin_user'] ?? 'admin'))); ?>
    <p><strong>Secret (manuell in der Authenticator-App eintragen):</strong> <code><?php echo e($setupSecret); ?></code></p>
    <p><strong>otpauth-URL (zum Kopieren):</strong><br><code style="word-break:break-all"><?php echo e(totpAuthUrl($setupSecret, (string) ($_SESSION['admin_user'] ?? 'admin'))); ?></code></p>
    <p class="muted small">Der QR-Code wird auf dieser Seite erzeugt (kein externer Dienst) — Secret/URL bleiben als Fallback.</p>
    <form method="post" action="sicherheit.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="setup_confirm">
      <label>6-stelliger Code aus der App
        <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456">
      </label>
      <button class="btn" type="submit">2FA aktivieren</button>
    </form>
    <?php endif; ?>
  <?php else: ?>
    <p><strong>Status: aktiviert.</strong> Noch <strong><?php echo $remaining; ?> von 10 Backup-Codes</strong> übrig.</p>
    <h3>Neue Backup-Codes erzeugen</h3>
    <form method="post" action="sicherheit.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="backup_neu">
      <label>6-stelliger Code aus der App
        <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="6">
      </label>
      <button class="btn" type="submit">Neue Backup-Codes erzeugen</button>
    </form>
    <h3>2FA deaktivieren</h3>
    <form method="post" action="sicherheit.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="disable">
      <label>Aktuelles Passwort
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <label>6-stelliger Code (oder ein Backup-Code)
        <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="9">
      </label>
      <button class="btn btn-ghost" type="submit">2FA deaktivieren</button>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Sicherheits-Checkliste</h2>
  <p class="muted">Jeder Punkt einzeln geprüft — nur Anzeige, hier wird nichts automatisch repariert.</p>
  <ul>
    <?php foreach ($secChecks as $sc): ?>
    <li><?php echo $sc['state'] === 'ok' ? '✅' : ($sc['state'] === 'warn' ? '⚠️' : '❓'); ?> <strong><?php echo e($sc['label']); ?></strong> — <?php echo $sc['state'] === 'ok' ? admin_badge('OK', 'ok') : ($sc['state'] === 'warn' ? admin_badge('Warnung', 'warn') : admin_badge('Nicht prüfbar', 'muted')); ?><br><span class="muted small"><?php echo e($sc['text']); ?></span></li>
    <?php endforeach; ?>
  </ul>
  <p><a class="btn btn-small" href="update.php">Update prüfen →</a> <a class="btn btn-small btn-ghost" href="export.php">Export &amp; Backup →</a> <a class="btn btn-small btn-ghost" href="diagnose.php">Zur Diagnose →</a></p>
</div>

<div class="card">
  <h2>Login-Sperren (Brute-Force-Schutz)</h2>
  <p class="muted">Nach 5 Fehlversuchen in 15 Minuten (Benutzername oder IP) wird der Login für 15 Minuten gesperrt. Hier kannst du Sperren vorzeitig aufheben.</p>
  <?php if ($locks['usernames'] === [] && $locks['ips'] === []): ?>
    <p class="muted">Aktuell keine Sperren aktiv.</p>
  <?php else: ?>
    <?php foreach ($locks['usernames'] as $l): ?>
    <p>Benutzer <strong><?php echo e($l['username']); ?></strong> — <?php echo (int) $l['failed']; ?> Fehlversuche, letzter: <?php echo e($l['last_try']); ?>
      <form method="post" action="sicherheit.php" class="inline-form">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="unlock_user">
        <input type="hidden" name="username" value="<?php echo e($l['username']); ?>">
        <button class="btn btn-small" type="submit">Sperre aufheben</button>
      </form>
    </p>
    <?php endforeach; ?>
    <?php foreach ($locks['ips'] as $l): ?>
    <p>IP <strong><?php echo e($l['ip']); ?></strong> — <?php echo (int) $l['failed']; ?> Fehlversuche, letzter: <?php echo e($l['last_try']); ?>
      <form method="post" action="sicherheit.php" class="inline-form">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="unlock_ip">
        <input type="hidden" name="ip" value="<?php echo e($l['ip']); ?>">
        <button class="btn btn-small" type="submit">Sperre aufheben</button>
      </form>
    </p>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Letzte Logins (50 neueste)</h2>
  <form method="get" action="sicherheit.php" class="filter-bar">
    <select name="typ" aria-label="Nach Typ filtern">
      <option value="">Alle (Admin + Mitglied)</option>
      <option value="admin"<?php echo $filterType === 'admin' ? ' selected' : ''; ?>>Nur Admin</option>
      <option value="member"<?php echo $filterType === 'member' ? ' selected' : ''; ?>>Nur Mitglied</option>
    </select>
    <select name="erfolg" aria-label="Nach Erfolg filtern">
      <option value="">Erfolgreich + fehlgeschlagen</option>
      <option value="1"<?php echo $filterOk === '1' ? ' selected' : ''; ?>>Nur erfolgreich</option>
      <option value="0"<?php echo $filterOk === '0' ? ' selected' : ''; ?>>Nur fehlgeschlagen</option>
    </select>
    <button class="btn btn-small" type="submit">Filtern</button>
  </form>
  <?php if ($history === []): ?>
    <p class="muted">Keine Einträge (Tabelle fehlt auf alten DBs — bitte das Update ausführen).</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Zeit</th><th>Typ</th><th>Benutzer</th><th>IP</th><th>Browser (User-Agent)</th><th>Ergebnis</th></tr></thead>
    <tbody>
    <?php foreach ($history as $h): ?>
      <tr>
        <td><?php echo e((string) $h['created_at']); ?></td>
        <td><?php echo e((string) $h['user_type']); ?></td>
        <td><?php echo e((string) $h['username']); ?></td>
        <td><?php echo e((string) $h['ip']); ?></td>
        <td class="muted small"><?php echo e(mb_substr((string) ($h['user_agent'] ?? ''), 0, 60)); ?></td>
        <td><?php echo (int) $h['success'] === 1 ? admin_badge('Erfolg', 'ok') : admin_badge('Fehlgeschlagen', 'danger'); ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Meine Admin-Sitzungen</h2>
  <?php if ($mySessions === []): ?>
    <p class="muted">Keine Sitzungen gefunden.</p>
  <?php else: ?>
  <ul>
    <?php foreach ($mySessions as $s): ?>
    <li><strong><?=e(sessionDeviceLabel((string)($s['user_agent']??'')))?></strong> · IP <?=e((string)($s['ip']??''))?><br>
    <span class="muted small">Angemeldet: <?php echo e((string) ($s['created_at'] ?? '')); ?> · Zuletzt aktiv: <?php echo e((string) ($s['last_activity'] ?? '')); ?></span>
    <?php if ((int) $s['id'] === (int) ($_SESSION['session_record_admin'] ?? 0)): ?> <span class="role-badge">Diese Sitzung</span><?php else:?><form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="sitzung_abmelden"><input type="hidden" name="session_id" value="<?=(int)$s['id']?>"><button class="btn btn-small btn-ghost">Dieses Gerät abmelden</button></form><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
  <form method="post" action="sicherheit.php">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="sitzungen_abmelden">
    <button class="btn btn-ghost" type="submit">Alle anderen Sitzungen abmelden</button>
  </form>
  <?php endif; ?>
  <p class="muted small">Sitzungen älter als 30 Tage ohne Aktivität werden automatisch bereinigt.</p>
</div>
<?php admin_page_end(); ?>
