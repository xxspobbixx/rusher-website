<?php
// v9.0.0: SMTP-Kern, Backups, Stream-Termin, Sicherheits-Status, Profil-Aktivitäten.
declare(strict_types=1);

function v90SmtpConfig(): array {
    return [
        'host' => trim(setting('smtp_host', '')),
        'port' => max(1, min(65535, (int) setting('smtp_port', '587'))),
        'encryption' => in_array(setting('smtp_encryption', 'tls'), ['tls', 'ssl', 'none'], true) ? setting('smtp_encryption', 'tls') : 'tls',
        'username' => trim(setting('smtp_username', '')),
        'password_set' => setting('smtp_password', '') !== '',
        'from' => trim(setting('mail_from', '')),
    ];
}
function v90SmtpReady(): bool {
    $c = v90SmtpConfig();
    return $c['host'] !== '' && filter_var($c['from'], FILTER_VALIDATE_EMAIL) !== false;
}
/** SMTP-Versand per Socket (AUTH LOGIN, STARTTLS/SSL). Rückgabe [ok, fehler]. */
function v90SmtpSend(string $to, string $subject, string $body): array {
    $c = v90SmtpConfig();
    if (!v90SmtpReady() || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        return [false, 'SMTP oder Empfänger nicht eingerichtet.'];
    }
    $remote = ($c['encryption'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'];
    $fp = @stream_socket_client($remote, $errno, $errstr, 10);
    if ($fp === false) return [false, 'Verbindung fehlgeschlagen: ' . $errstr];
    stream_set_timeout($fp, 10);
    $read = static function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 512)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $out;
    };
    $cmd = static function (string $line, array $expect) use ($fp, $read): ?string {
        fwrite($fp, $line . "\r\n");
        $resp = $read();
        return in_array((int) substr($resp, 0, 3), $expect, true) ? null : trim($resp);
    };
    $fail = static function (string $e) use ($fp): array { @fwrite($fp, "QUIT\r\n"); fclose($fp); return [false, $e]; };
    if ((int) substr($read(), 0, 3) !== 220) return $fail('SMTP-Server meldet sich nicht.');
    $host = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) parse_url(setting('site_url', 'https://forum.rusher2510.de'), PHP_URL_HOST)) ?: 'localhost';
    if ($e = $cmd('EHLO ' . $host, [250])) return $fail('EHLO abgelehnt: ' . $e);
    if ($c['encryption'] === 'tls') {
        if ($e = $cmd('STARTTLS', [220])) return $fail('STARTTLS abgelehnt: ' . $e);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return $fail('TLS-Handshake fehlgeschlagen.');
        if ($e = $cmd('EHLO ' . $host, [250])) return $fail('EHLO nach TLS abgelehnt: ' . $e);
    }
    if ($c['username'] !== '') {
        if ($e = $cmd('AUTH LOGIN', [334])) return $fail('AUTH abgelehnt: ' . $e);
        if ($e = $cmd(base64_encode($c['username']), [334])) return $fail('SMTP-Benutzer abgelehnt: ' . $e);
        if ($e = $cmd(base64_encode(setting('smtp_password', '')), [235])) return $fail('SMTP-Passwort abgelehnt: ' . $e);
    }
    if ($e = $cmd('MAIL FROM:<' . $c['from'] . '>', [250])) return $fail('Absender abgelehnt: ' . $e);
    if ($e = $cmd('RCPT TO:<' . $to . '>', [250, 251])) return $fail('Empfänger abgelehnt: ' . $e);
    if ($e = $cmd('DATA', [354])) return $fail('DATA abgelehnt: ' . $e);
    $title = str_replace(["\r", "\n"], '', setting('site_title', 'rusher2510'));
    $subj = function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader(str_replace(["\r", "\n"], '', $subject), 'UTF-8') : $subject;
    $data = 'From: ' . $title . ' <' . $c['from'] . ">\r\nTo: <$to>\r\nSubject: $subj\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n\r\n"
        . str_replace("\n.", "\n..", str_replace("\r\n", "\n", $body)) . "\r\n.";
    if ($e = $cmd($data, [250])) return $fail('Mail abgelehnt: ' . $e);
    fwrite($fp, "QUIT\r\n"); fclose($fp);
    return [true, ''];
}
function v90MailStatus(): array {
    $unconfirmed = 0;
    try {
        if (emailConfirmationColumnExists()) {
            $unconfirmed = (int) getPDO()->query('SELECT COUNT(*) FROM {members} WHERE email_confirmed_at IS NULL')->fetchColumn();
        }
    } catch (Throwable $ex) {}
    return [
        'smtp_ready' => v90SmtpReady(), 'config' => v90SmtpConfig(),
        'confirmation_on' => emailConfirmationEnabled(), 'unconfirmed' => $unconfirmed,
        'last_test' => setting('smtp_last_test', ''), 'last_test_ok' => setting('smtp_last_test_ok', ''),
        'warning' => emailConfirmationEnabled() && !v90SmtpReady()
            ? 'E-Mail-Bestätigung ist AN, aber kein Kern-SMTP eingerichtet — Registrierungen können hängen bleiben (Plugin-SMTP oder PHP mail() als Fallback).' : '',
    ];
}
function v90UnconfirmedMembers(int $limit = 50): array {
    try {
        $stmt = getPDO()->prepare('SELECT id, username, display_name, email, created_at FROM {members} WHERE email_confirmed_at IS NULL ORDER BY created_at DESC LIMIT :l');
        $stmt->bindValue(':l', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) { return []; }
}

/* ---------- Backups ---------- */
function v90BackupSettings(): array {
    return [
        'enabled' => settingBool('backup_schedule_enabled', false),
        'interval' => setting('backup_interval', 'daily') === 'weekly' ? 'weekly' : 'daily',
        'retention' => max(1, min(60, (int) setting('backup_retention', '7'))),
        'last_run' => setting('backup_last_run', ''), 'last_status' => setting('backup_last_status', ''),
        'cron_key_set' => setting('backup_cron_key', '') !== '',
    ];
}
function v90BackupDue(): bool {
    $s = v90BackupSettings();
    if (!$s['enabled']) return false;
    $last = strtotime($s['last_run']);
    if ($last === false) return true;
    return time() - $last >= ($s['interval'] === 'weekly' ? 7 * 86400 : 86400);
}
function v90BackupCleanup(int $retention): int {
    require_once __DIR__ . '/update.php';
    $pairs = [];
    foreach (updateListBackups() as $b) {
        $base = preg_replace('/\.(sql|zip)$/', '', $b['file']);
        $pairs[$base] = max($pairs[$base] ?? 0, $b['mtime']);
    }
    arsort($pairs);
    $deleted = 0;
    foreach (array_slice(array_keys($pairs), $retention) as $base) {
        foreach (['sql', 'zip'] as $ext) {
            $f = updateBackupsDir() . '/' . $base . '.' . $ext;
            if (is_file($f) && @unlink($f)) $deleted++;
        }
    }
    return $deleted;
}
function v90RunBackup(string $trigger = 'manuell'): array {
    require_once __DIR__ . '/update.php';
    $res = updateCreateFullBackup(getPDO());
    setSetting('backup_last_run', date('Y-m-d H:i:s'));
    setSetting('backup_last_status', $res['ok'] ? 'OK (' . $trigger . '): ' . $res['base'] : 'Fehler (' . $trigger . '): ' . $res['error']);
    if ($res['ok']) {
        $res['cleaned'] = v90BackupCleanup(v90BackupSettings()['retention']);
        try { require_once __DIR__.'/cloud_backup.php'; if (cloudBackupSettings()['enabled']) { $cr=cloudBackupUploadBase((string)$res['base'],$trigger); $res['cloud']=$cr; } } catch(Throwable $ex) { cloudBackupLog('❌ Cloud-Upload: '.$ex->getMessage()); }
        auditLog('backup_erstellt', 'Backup ' . $res['base'] . ' (' . $trigger . '), ' . $res['cleaned'] . ' alte Datei(en) entfernt.');
    }
    return $res;
}
/** SQL-Backup wiederherstellen (nur Dateien aus storage/backups). */
function v90RestoreSqlBackup(string $file): array {
    require_once __DIR__ . '/update.php';
    if (!preg_match('/^backup-[A-Za-z0-9.\-]+\.sql$/', $file)) return ['ok' => false, 'error' => 'Ungültiger Dateiname.'];
    $path = updateBackupsDir() . '/' . $file;
    if (!is_file($path)) return ['ok' => false, 'error' => 'Backup nicht gefunden.'];
    $safety = v90RunBackup('vor Wiederherstellung');
    if (!$safety['ok']) return ['ok' => false, 'error' => 'Sicherheits-Backup fehlgeschlagen: ' . $safety['error']];
    $sql = (string) file_get_contents($path);
    if (trim($sql) === '') return ['ok' => false, 'error' => 'Backup ist leer.'];
    try {
        $pdo = getPDO();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $sqlClean = preg_replace('/^--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*\n/', $sqlClean) ?: [] as $stmt) {
            $stmt = trim($stmt);
            if ($stmt !== '') $pdo->exec($stmt);
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    } catch (Throwable $ex) {
        try { getPDO()->exec('SET FOREIGN_KEY_CHECKS=1'); } catch (Throwable $e2) {}
        return ['ok' => false, 'error' => 'Wiederherstellung fehlgeschlagen: ' . $ex->getMessage() . ' (Sicherheits-Backup: ' . $safety['base'] . ')'];
    }
    auditLog('backup_wiederhergestellt', $file . ' wiederhergestellt, Sicherheits-Backup ' . $safety['base'] . '.');
    return ['ok' => true, 'error' => '', 'safety' => $safety['base']];
}

/* ---------- Stream-Termin ---------- */
function v90NextStream(): ?array {
    $title = trim(setting('stream_next_title', ''));
    $at = trim(setting('stream_next_at', ''));
    $ts = $at !== '' ? strtotime($at) : false;
    if ($ts === false || $ts < time() - 3600) return null;
    $url = trim(setting('twitch_url', 'https://twitch.tv/rusher2510_'));
    if (preg_match('#^https://(www\.)?twitch\.tv/#', $url) !== 1) $url = 'https://twitch.tv/rusher2510_';
    return ['title' => $title !== '' ? $title : 'Nächster Stream', 'at' => date('Y-m-d H:i:s', $ts), 'ts' => $ts, 'url' => $url];
}

/* ---------- Sicherheit ---------- */
function v90SecuritySummary(): array {
    $admins = [];
    $failed24 = 0;
    try {
        $admins = getPDO()->query('SELECT id, username, totp_enabled FROM {users} ORDER BY id')->fetchAll();
        $failed24 = (int) getPDO()->query("SELECT COUNT(*) FROM {login_history} WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
    } catch (Throwable $ex) {}
    foreach ($admins as &$a) $a['backup_codes'] = backupCodesRemaining('users', (int) $a['id']);
    unset($a);
    return ['admins' => $admins, 'failed_24h' => $failed24,
        'enforce_2fa' => settingBool('admin_2fa_required', false),
        'locks' => function_exists('getLoginLocks') ? getLoginLocks() : []];
}

/* ---------- Profil-Aktivitäten ---------- */
function v90ProfileActivity(int $memberId, int $limit = 20): array {
    $out = [];
    $queries = [
        ['Wall-Beitrag', 'SELECT created_at, LEFT(content,120) AS t FROM {wall_posts} WHERE member_id = :m ORDER BY created_at DESC LIMIT 10'],
        ['Badge verdient', 'SELECT mb.awarded_at AS created_at, b.name AS t FROM {member_badges} mb JOIN {badges} b ON b.id = mb.badge_id WHERE mb.member_id = :m ORDER BY mb.awarded_at DESC LIMIT 10'],
        ['Foto hochgeladen', 'SELECT created_at, COALESCE(NULLIF(caption,\'\'),\'Foto\') AS t FROM {gallery_photos} WHERE member_id = :m ORDER BY created_at DESC LIMIT 10'],
        ['Clip veröffentlicht', 'SELECT created_at, title AS t FROM {clips} WHERE member_id = :m ORDER BY created_at DESC LIMIT 10'],
    ];
    foreach ($queries as [$kind, $sql]) {
        try {
            $stmt = getPDO()->prepare($sql);
            $stmt->execute([':m' => $memberId]);
            foreach ($stmt->fetchAll() as $r) $out[] = ['kind' => $kind, 'text' => (string) $r['t'], 'at' => (string) $r['created_at']];
        } catch (Throwable $ex) {}
    }
    usort($out, static fn($a, $b) => strcmp($b['at'], $a['at']));
    return array_slice($out, 0, $limit);
}
