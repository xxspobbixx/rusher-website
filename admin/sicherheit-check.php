<?php
// v11.0.0 Admin: Sicherheits-Check — Übersichtsdashboard mit Status
// je Punkt (OK / Warnung / Gefahr / Nicht prüfbar) plus Empfehlungen
// mit Links zur passenden Admin-Seite. Nur Anzeige, hier wird nichts
// automatisch geändert. Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/v90.php'; // SMTP-Status (v90SmtpReady/v90SmtpConfig)
require_once __DIR__ . '/../includes/captcha.php'; // Captcha-Anbieter
requireLogin();
$pdo = getPDO();

// Jeder Check: [Beschriftung, Status ok|warn|danger|unknown, Text, Link|null, Link-Text]
$checks = [];

// --- Admin-2FA (alle Panel-Admins, Demo-Admin ausgenommen) ---
try {
    try {
        $admins = $pdo->query('SELECT username, totp_enabled, totp_secret FROM {users} WHERE is_demo = 0 ORDER BY id')->fetchAll();
    } catch (Throwable $ex) {
        // Alte DB ohne is_demo-Spalte: alle Benutzer zählen.
        $admins = $pdo->query('SELECT username, totp_enabled, totp_secret FROM {users} ORDER BY id')->fetchAll();
    }
    $ohne2fa = [];
    foreach ($admins as $a) {
        if ((int) ($a['totp_enabled'] ?? 0) !== 1 || empty($a['totp_secret'])) {
            $ohne2fa[] = (string) $a['username'];
        }
    }
    $pflicht = settingBool('admin_2fa_required', false);
    if ($admins === []) {
        $checks[] = ['Admin-2FA', 'unknown', 'Keine Panel-Admins in der Datenbank gefunden.', 'sicherheit.php', 'Sicherheit'];
    } elseif ($ohne2fa === []) {
        $checks[] = ['Admin-2FA', 'ok',
            'Alle ' . count($admins) . ' Panel-Admin(s) haben 2FA aktiviert.'
            . ($pflicht ? ' Die 2FA-Pflicht ist AN.' : ' Die 2FA-Pflicht ist AUS (empfohlen: einschalten).'),
            'sicherheit.php', 'Sicherheit'];
    } else {
        $checks[] = ['Admin-2FA', 'danger',
            'Ohne 2FA: ' . implode(', ', $ohne2fa) . '. Bitte einrichten'
            . ($pflicht ? ' (2FA-Pflicht ist AN).' : ' und die 2FA-Pflicht einschalten.'),
            'sicherheit.php', '2FA einrichten'];
    }
} catch (Throwable $ex) {
    $checks[] = ['Admin-2FA', 'unknown', 'Nicht prüfbar: ' . $ex->getMessage(), 'sicherheit.php', 'Sicherheit'];
}

// --- SMTP ---
$smtp = v90SmtpConfig();
$smtpReady = v90SmtpReady();
$letzterTest = setting('smtp_last_test', '');
$letzterTestOk = setting('smtp_last_test_ok', '');
if ($smtpReady) {
    $text = 'Eingerichtet (' . $smtp['host'] . ':' . $smtp['port'] . ', ' . strtoupper($smtp['encryption'])
        . ', Absender ' . $smtp['from'] . ').';
    if ($letzterTest !== '') {
        $text .= ' Letzte Test-Mail: ' . formatDateTime($letzterTest) . ' — ' . ($letzterTestOk === '1' ? 'OK.' : 'FEHLER!');
    } else {
        $text .= ' Noch keine Test-Mail gesendet — bitte einmal testen.';
    }
    $checks[] = ['SMTP (E-Mail-Versand)', ($letzterTest !== '' && $letzterTestOk !== '1') ? 'warn' : 'ok', $text, 'mail.php', 'E-Mail & SMTP'];
} else {
    $fehlt = [];
    if ($smtp['host'] === '') {
        $fehlt[] = 'SMTP-Host';
    }
    if (filter_var($smtp['from'], FILTER_VALIDATE_EMAIL) === false) {
        $fehlt[] = 'gültige Absender-Adresse';
    }
    $checks[] = ['SMTP (E-Mail-Versand)', 'warn',
        'Nicht vollständig eingerichtet (fehlt: ' . implode(', ', $fehlt) . '). '
        . 'Ohne SMTP kommen E-Mail-Bestätigungen und Passwort-Reset-Mails evtl. nicht an.',
        'mail.php', 'SMTP einrichten'];
}

// --- Captcha ---
$captchaGewaehlt = captchaConfiguredProvider();
$captchaEffektiv = captchaEffectiveProvider();
$captchaLabel = (string) (captchaProviders()[$captchaEffektiv]['label'] ?? $captchaEffektiv);
if ($captchaEffektiv === 'none') {
    $checks[] = ['Captcha (Registrierung)', 'danger',
        'Kein Captcha aktiv — Bots können sich ungehindert registrieren. Bitte mindestens die Mathe-Aufgabe einschalten.',
        'einstellungen.php', 'Einstellungen'];
} elseif (captchaFallbackActive()) {
    $checks[] = ['Captcha (Registrierung)', 'warn',
        'Gewählt ist „' . $captchaGewaehlt . '", aber Site-/Secret-Key fehlt — es läuft der Mathe-Fallback. '
        . 'Bitte Schlüssel eintragen oder bewusst auf Mathe stellen.',
        'einstellungen.php', 'Einstellungen'];
} else {
    $checks[] = ['Captcha (Registrierung)', 'ok',
        'Aktiv: ' . $captchaLabel . ' (Modus: ' . $captchaEffektiv . ').',
        'einstellungen.php', 'Einstellungen'];
}

// --- Backup-Aktualität (storage/backups) ---
$backupDir = __DIR__ . '/../storage/backups';
$backupFiles = is_dir($backupDir) ? (glob($backupDir . '/*.{zip,sql}', GLOB_BRACE) ?: []) : [];
$neuestesBackup = 0;
foreach ($backupFiles as $f) {
    $neuestesBackup = max($neuestesBackup, (int) filemtime($f));
}
$autoBackup = settingBool('backup_schedule_enabled', false);
if ($backupFiles === []) {
    $checks[] = ['Backups', 'danger',
        'Kein Backup in storage/backups/ vorhanden. Bitte sofort ein Backup erstellen'
        . ($autoBackup ? '.' : ' und die automatischen Backups einschalten.'),
        'backups.php', 'Backups'];
} else {
    $alterTage = (time() - $neuestesBackup) / 86400;
    $text = count($backupFiles) . ' Backup-Datei(en), neuestes vom ' . date('d.m.Y, H:i', $neuestesBackup)
        . ' (' . ($alterTage < 1 ? 'heute' : 'vor ' . (int) floor($alterTage) . ' Tag(en)') . '). '
        . 'Automatische Backups: ' . ($autoBackup ? 'AN' : 'AUS') . '.';
    $state = $alterTage > 14 ? 'danger' : (($alterTage > 7 || !$autoBackup) ? 'warn' : 'ok');
    if ($alterTage > 7) {
        $text .= ' Das neueste Backup ist über eine Woche alt — bitte neues Backup erstellen.';
    }
    if (!$autoBackup) {
        $text .= ' Empfehlung: automatische Backups einschalten.';
    }
    $checks[] = ['Backups', $state, $text, 'backups.php', 'Backups'];
}

// --- Fehlgeschlagene Logins (24 Std.) ---
$failed24 = null;
try {
    $failed24 = (int) $pdo->query(
        'SELECT COUNT(*) FROM {login_history} WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    )->fetchColumn();
} catch (Throwable $ex) {
    try {
        $failed24 = (int) $pdo->query(
            'SELECT COUNT(*) FROM {login_attempts} WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
        )->fetchColumn();
    } catch (Throwable $ex2) {
        $failed24 = null;
    }
}
if ($failed24 === null) {
    $checks[] = ['Fehlgeschlagene Logins (24 Std.)', 'unknown', 'Nicht prüfbar (Tabelle fehlt — bitte das Update ausführen).', 'sicherheit.php', 'Login-Verlauf'];
} elseif ($failed24 >= 50) {
    $checks[] = ['Fehlgeschlagene Logins (24 Std.)', 'danger',
        $failed24 . ' Fehlversuche in 24 Stunden — das sieht nach einem Angriff aus. Login-Verlauf prüfen, auffällige IPs sperren.',
        'sicherheit.php', 'Login-Verlauf'];
} elseif ($failed24 >= 10) {
    $checks[] = ['Fehlgeschlagene Logins (24 Std.)', 'warn',
        $failed24 . ' Fehlversuche in 24 Stunden — auffällig viele, bitte den Login-Verlauf prüfen.',
        'sicherheit.php', 'Login-Verlauf'];
} else {
    $checks[] = ['Fehlgeschlagene Logins (24 Std.)', 'ok',
        $failed24 . ' Fehlversuch(e) in 24 Stunden — unauffällig.',
        'sicherheit.php', 'Login-Verlauf'];
}

// --- Gesperrte IPs ---
try {
    $bannedCount = (int) $pdo->query('SELECT COUNT(*) FROM {banned_ips}')->fetchColumn();
    $checks[] = ['Gesperrte IPs', 'ok',
        $bannedCount === 0 ? 'Aktuell keine IP gesperrt.' : $bannedCount . ' IP(s) gesperrt.',
        'ip-sperren.php', 'IP-Sperren'];
} catch (Throwable $ex) {
    $checks[] = ['Gesperrte IPs', 'unknown', 'Nicht prüfbar (Tabelle banned_ips fehlt — bitte das Update ausführen).', 'ip-sperren.php', 'IP-Sperren'];
}

// --- Demo-Konten ---
try {
    $demoAdmin = $pdo->query("SELECT demo_enabled FROM {users} WHERE username = 'demo-admin'")->fetch();
    $demoMember = $pdo->query("SELECT status FROM {members} WHERE username = 'demo'")->fetch();
    $demoAdminAn = $demoAdmin !== false && !empty($demoAdmin['demo_enabled']);
    $demoMemberAn = $demoMember !== false && (string) $demoMember['status'] === 'active';
    if (!$demoAdminAn && !$demoMemberAn) {
        $checks[] = ['Demo-Konten', 'ok', 'Demo-Admin und Demo-Mitglied sind deaktiviert.', 'demo.php', 'Demo-Konten'];
    } else {
        $aktiv = [];
        if ($demoAdminAn) {
            $aktiv[] = 'Demo-Admin';
        }
        if ($demoMemberAn) {
            $aktiv[] = 'Demo-Mitglied';
        }
        $checks[] = ['Demo-Konten', 'warn',
            'Aktiv: ' . implode(' und ', $aktiv) . '. Wenn die Demo nicht gebraucht wird, bitte deaktivieren.',
            'demo.php', 'Demo-Konten'];
    }
} catch (Throwable $ex) {
    $checks[] = ['Demo-Konten', 'unknown', 'Nicht prüfbar: ' . $ex->getMessage(), 'demo.php', 'Demo-Konten'];
}

// --- Site-Version ---
$codeVersion = defined('SITE_VERSION') ? (string) SITE_VERSION : '';
$dbVersion = setting('site_version', '');
$neuesteVersion = setting('update_latest_version', '');
if ($codeVersion === '') {
    $checks[] = ['Site-Version', 'unknown', 'SITE_VERSION ist nicht definiert.', 'update.php', 'Update'];
} elseif ($dbVersion !== '' && $dbVersion !== $codeVersion) {
    $checks[] = ['Site-Version', 'warn',
        'Code v' . $codeVersion . ', Datenbank v' . $dbVersion . ' — die Migration ist evtl. nicht vollständig durchgelaufen.',
        'update.php', 'Update'];
} elseif ($neuesteVersion !== '' && $neuesteVersion !== '0' && version_compare($neuesteVersion, $codeVersion, '>')) {
    $checks[] = ['Site-Version', 'warn',
        'Installiert v' . $codeVersion . ', verfügbar ist v' . $neuesteVersion . ' — bitte Update installieren.',
        'update.php', 'Update'];
} else {
    $checks[] = ['Site-Version', 'ok',
        'v' . $codeVersion . ($dbVersion !== '' ? ' (Code und Datenbank stimmen überein)' : '')
        . ($neuesteVersion === '' || $neuesteVersion === '0' ? ' — Update-Prüfung wurde noch nie ausgeführt.' : ', kein neueres Update bekannt.'),
        'update.php', 'Update'];
}

// --- Schreibbare Verzeichnisse ---
$dirs = [
    ['uploads/', 'uploads'],
    ['uploads/wall/', 'uploads/wall'],
    ['storage/backups/', 'storage/backups'],
    ['storage/updates/', 'storage/updates'],
    ['cache/', 'cache'],
    ['plugins/', 'plugins'],
    ['themes/', 'themes'],
];
$dirProbleme = [];
foreach ($dirs as [$label, $rel]) {
    $dir = __DIR__ . '/../' . $rel;
    if (!is_dir($dir)) {
        $dirProbleme[] = $label . ' (fehlt)';
    } elseif (!is_writable($dir)) {
        $dirProbleme[] = $label . ' (nicht schreibbar)';
    }
}
if ($dirProbleme === []) {
    $checks[] = ['Schreibbare Verzeichnisse', 'ok',
        'Alle ' . count($dirs) . ' geprüften Verzeichnisse sind vorhanden und schreibbar.', 'diagnose.php', 'Diagnose'];
} else {
    $checks[] = ['Schreibbare Verzeichnisse', 'warn',
        'Probleme: ' . implode(', ', $dirProbleme) . '. Bitte per FTP anlegen bzw. Schreibrechte geben.',
        'diagnose.php', 'Diagnose'];
}

// --- Rechte der config.php ---
$configPath = __DIR__ . '/../includes/config.php';
$perms = @fileperms($configPath);
if ($perms === false) {
    $checks[] = ['includes/config.php (Dateirechte)', 'unknown',
        'Dateirechte nicht lesbar (Datei fehlt oder Server gibt sie nicht heraus).', 'diagnose.php', 'Diagnose'];
} else {
    $oktal = substr(sprintf('%o', $perms), -3);
    $weltSchreibbar = ($perms & 0x0002) !== 0;
    $weltLesbar = ($perms & 0x0004) !== 0;
    $gruppeSchreibbar = ($perms & 0x0010) !== 0;
    if ($weltSchreibbar) {
        $checks[] = ['includes/config.php (Dateirechte)', 'danger',
            'Rechte ' . $oktal . ' — die Datei ist für ALLE schreibbar! Bitte sofort auf 640 oder 600 setzen (sie enthält das Datenbank-Passwort).',
            'diagnose.php', 'Diagnose'];
    } elseif ($weltLesbar || $gruppeSchreibbar) {
        $checks[] = ['includes/config.php (Dateirechte)', 'warn',
            'Rechte ' . $oktal . ' — ' . ($weltLesbar ? 'für alle lesbar' : 'für die Gruppe schreibbar')
            . '. Empfehlung: 640 oder 600, weil die Datei das Datenbank-Passwort enthält.',
            'diagnose.php', 'Diagnose'];
    } else {
        $checks[] = ['includes/config.php (Dateirechte)', 'ok',
            'Rechte ' . $oktal . ' — nicht für alle les-/schreibbar.', 'diagnose.php', 'Diagnose'];
    }
}

// --- Zusammenfassung + Empfehlungen ---
$zaehler = ['ok' => 0, 'warn' => 0, 'danger' => 0, 'unknown' => 0];
foreach ($checks as $c) {
    $zaehler[$c[1]]++;
}
$empfehlungen = array_values(array_filter($checks, static fn(array $c): bool => $c[1] !== 'ok'));
$badgeFuer = ['ok' => ['OK', 'ok'], 'warn' => ['Warnung', 'warn'], 'danger' => ['Gefahr', 'danger'], 'unknown' => ['Nicht prüfbar', 'muted']];
$iconFuer = ['ok' => '✅', 'warn' => '⚠️', 'danger' => '⛔', 'unknown' => '❓'];

admin_page_start('Sicherheits-Check', 'sicherheit-check', [
    'subtitle' => 'Alle wichtigen Sicherheits-Punkte auf einen Blick. Nur Anzeige — geändert wird hier nichts.',
]);
?>
<div class="card">
  <h2>🛡️ Ergebnis</h2>
  <p>
    <?php echo admin_badge($zaehler['ok'] . ' OK', 'ok'); ?>
    <?php echo admin_badge($zaehler['warn'] . ' Warnung(en)', 'warn'); ?>
    <?php echo admin_badge($zaehler['danger'] . ' Gefahr', 'danger'); ?>
    <?php echo admin_badge($zaehler['unknown'] . ' nicht prüfbar', 'muted'); ?>
  </p>
  <?php if ($empfehlungen === []): ?>
    <p>🎉 Alles in Ordnung — keine Empfehlungen offen.</p>
  <?php else: ?>
    <h3>Empfehlungen</h3>
    <ul>
    <?php foreach ($empfehlungen as [$label, $state, $text, $link, $linkText]): ?>
      <li><?php echo $iconFuer[$state]; ?> <strong><?php echo e($label); ?>:</strong> <?php echo e($text); ?>
        <?php if ($link !== null): ?><a href="<?php echo e($link); ?>"><?php echo e($linkText); ?> →</a><?php endif; ?></li>
    <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Alle Prüfungen im Detail</h2>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Prüfung</th><th>Status</th><th>Details</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($checks as [$label, $state, $text, $link, $linkText]): ?>
      <tr>
        <td><strong><?php echo e($label); ?></strong></td>
        <td><?php echo $iconFuer[$state]; ?> <?php echo admin_badge($badgeFuer[$state][0], $badgeFuer[$state][1]); ?></td>
        <td><?php echo e($text); ?></td>
        <td><?php if ($link !== null): ?><a class="btn btn-small btn-ghost" href="<?php echo e($link); ?>"><?php echo e($linkText); ?> →</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted small">Geprüft am <?php echo e(date('d.m.Y, H:i')); ?> Uhr beim Aufruf dieser Seite. Vertiefend: <a href="sicherheit.php">Sicherheit (2FA, Login-Verlauf)</a> · <a href="diagnose.php">Diagnose</a>.</p>
</div>
<?php admin_page_end(); ?>
