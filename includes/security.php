<?php
// v6.4 — Zentrale Sicherheits-Funktionen: TOTP-2FA (RFC 6238, nur PHP,
// kein externer Dienst, keine externe Lib), Login-Sperre (Brute-Force),
// Login-Verlauf, Sitzungen, Audit-Log, Passwort-Regeln, Flood-Schutz,
// Mathe-Captcha und Security-Header.
// Wird aus includes/config.php (Header) sowie aus includes/auth.php /
// includes/member_auth.php (Login, Sitzungen) geladen.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/ip_bans.php';
require_once __DIR__ . '/captcha.php'; // v7.7: Captcha-Anbieter (CSP-Quellen)

// ---------------------------------------------------------------------------
// Security-Header
// ---------------------------------------------------------------------------
/** CSP-Basis (v6.4): eigene CSS/JS/Bilder, YouTube/Twitch/Vimeo/Kick-Embeds und
 *  https-Bilder bleiben erlaubt. 'unsafe-inline' ist bewusst drin, weil
 *  die Templates Inline-Styles und onsubmit-Bestätigungen nutzen — ohne
 *  wäre die Seite kaputt (siehe README, Abschnitt „Security-Header“). */
function securityCsp(): string
{
    $directives = [
        'default-src' => ["'self'"],
        'script-src' => ["'self'", "'unsafe-inline'"],
        'style-src' => ["'self'", "'unsafe-inline'"],
        'img-src' => ["'self'", 'data:', 'https:'],
        'media-src' => ["'self'", 'https:', 'blob:'],
        'frame-src' => ['https://www.youtube.com', 'https://www.youtube-nocookie.com', 'https://player.twitch.tv', 'https://player.vimeo.com', 'https://player.kick.com'],
        'connect-src' => ["'self'"],
        'font-src' => ["'self'"],
        'object-src' => ["'none'"],
        'base-uri' => ["'self'"],
        'form-action' => ["'self'"],
    ];
    // v7.7: Nur wenn ein externer Captcha-Anbieter (reCAPTCHA/hCaptcha/
    // Turnstile) für die Registrierung aktiv ist, kommen dessen
    // Skript-/Frame-/Connect-Quellen dazu — sonst bleibt die CSP exakt
    // wie bisher. Fehler (z. B. DB noch alt) dürfen nie die Header
    // brechen.
    try {
        foreach (captchaCspSources() as $directive => $sources) {
            foreach ($sources as $source) {
                if (isset($directives[$directive]) && !in_array($source, $directives[$directive], true)) {
                    $directives[$directive][] = $source;
                }
            }
        }
    } catch (Throwable $ex) {
        // CSP-Basis ohne Captcha-Quellen ausliefern.
    }
    $parts = [];
    foreach ($directives as $directive => $sources) {
        $parts[] = $directive . ' ' . implode(' ', $sources);
    }
    return implode('; ', $parts);
}

function sendSecurityHeaders(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(self), geolocation=()');
    header('Content-Security-Policy: ' . securityCsp());
}

// ---------------------------------------------------------------------------
// Helfer
// ---------------------------------------------------------------------------
/** Gibt es diese Tabelle? (false auf alten DBs vor der Migration —
// Funktionen dürfen dann nie mit einem Fatal abstürzen.) */
function securityTableExists(string $table): bool
{
    try {
        getPDO()->query('SELECT 1 FROM {' . $table . '} LIMIT 1');
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Hat diese Tabelle diese Spalte? (v6.4-Spalten auf alten DBs.) */
function securityColumnExists(string $table, string $column): bool
{
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c");
        // Präfix beachten: {tabelle} wird von R2510PDO umgeschrieben, aber
        // information_schema braucht den echten Namen.
        $real = R2510PDO::rewriteSql('{' . $table . '}');
        $stmt->execute([':t' => $real, ':c' => $column]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

// ---------------------------------------------------------------------------
// Passwort-Regeln (zentral, v6.4)
// ---------------------------------------------------------------------------
/** Regel: mind. 8 Zeichen, mind. 1 Buchstabe + 1 Zahl. Gibt '' zurück,
// wenn das Passwort ok ist, sonst die Fehlermeldung (deutsch). */
function validatePassword(string $password): string
{
    if (mb_strlen($password) < 8) {
        return 'Das Passwort muss mindestens 8 Zeichen lang sein.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Das Passwort muss mindestens 1 Buchstaben und 1 Zahl enthalten.';
    }
    return '';
}

/** Stärke 0..4 für die JS-Anzeige (Länge, Buchstabe, Zahl, Sonderzeichen). */
function passwordStrengthScore(string $password): int
{
    $score = 0;
    if (mb_strlen($password) >= 8) {
        $score++;
    }
    if (mb_strlen($password) >= 12) {
        $score++;
    }
    if (preg_match('/[A-Za-z]/', $password) && preg_match('/[0-9]/', $password)) {
        $score++;
    }
    if (preg_match('/[^A-Za-z0-9]/', $password)) {
        $score++;
    }
    return $score;
}

// ---------------------------------------------------------------------------
// TOTP / 2FA (RFC 6238, HMAC-SHA1, 30-Sekunden-Fenster, +/-1 Schritt)
// ---------------------------------------------------------------------------
function totpBase32Encode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($data) as $ch) {
        $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    for ($i = 0; $i < strlen($bits); $i += 5) {
        $chunk = substr($bits, $i, 5);
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    while (strlen($out) % 8 !== 0) {
        $out .= '=';
    }
    return $out;
}

function totpBase32Decode(string $secret): string|false
{
    $secret = strtoupper(str_replace([' ', '-', '='], '', $secret));
    if ($secret === '' || preg_match('/[^A-Z2-7]/', $secret) === 1) {
        return false;
    }
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($secret) as $ch) {
        $pos = strpos($alphabet, $ch);
        if ($pos === false) {
            return false;
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
        $out .= chr(bindec(substr($bits, $i, 8)));
    }
    return $out;
}

/** Neues Secret (20 Bytes Zufall = 32 Base32-Zeichen, wie üblich). */
function totpGenerateSecret(): string
{
    return rtrim(totpBase32Encode(random_bytes(20)), '=');
}

/** 6-stelliger Code für einen Zeitschritt (Standard: aktueller Schritt). */
function totpCode(string $secret, ?int $timeStep = null): string|false
{
    $key = totpBase32Decode($secret);
    if ($key === false) {
        return false;
    }
    $step = $timeStep ?? (int) floor(time() / 30);
    // 8-Byte-Big-Endian-Zähler (pack 'N2' mit High=0 für 32-Bit-Schritte).
    $counter = pack('N2', 0, $step);
    $hash = hash_hmac('sha1', $counter, $key, true);
    $offset = ord($hash[19]) & 0x0f;
    $code = ((ord($hash[$offset]) & 0x7f) << 24)
        | ((ord($hash[$offset + 1]) & 0xff) << 16)
        | ((ord($hash[$offset + 2]) & 0xff) << 8)
        | (ord($hash[$offset + 3]) & 0xff);
    return str_pad((string) ($code % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Code prüfen, mit +/-1 Schritt Toleranz (Uhr-Abweichung). */
function totpVerify(string $secret, string $code, int $window = 1): bool
{
    $code = trim($code);
    if (!preg_match('/^[0-9]{6}$/', $code)) {
        return false;
    }
    $step = (int) floor(time() / 30);
    for ($i = -$window; $i <= $window; $i++) {
        $expected = totpCode($secret, $step + $i);
        if ($expected !== false && hash_equals($expected, $code)) {
            return true;
        }
    }
    return false;
}

/** otpauth://-URL für die Authenticator-App (QR-Code + Kopieren /
 *  manuelle Eingabe des Secrets als Fallback). */
function totpAuthUrl(string $secret, string $account, string $issuer = 'rusher2510'): string
{
    return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
        . '?secret=' . rawurlencode($secret)
        . '&issuer=' . rawurlencode($issuer)
        . '&algorithm=SHA1&digits=6&period=30';
}

/** v7.6: QR-Code (Inline-SVG) zur otpauth-URL für die 2FA-Einrichtung.
 *  Erzeugt von includes/qr.php (qr_svg(), eigene Implementierung, keine
 *  externe Lib). Fehlt die Datei/Funktion, kommt '' zurück und die
 *  Seiten zeigen wie bisher Secret + otpauth-URL als Fallback. */
function totpQrHtml(string $otpauthUrl): string
{
    if (!function_exists('qr_svg') && is_file(__DIR__ . '/qr.php')) {
        require_once __DIR__ . '/qr.php';
    }
    if (!function_exists('qr_svg')) {
        return '';
    }
    try {
        $svg = qr_svg($otpauthUrl, 220);
    } catch (Throwable $ex) {
        return '';
    }
    if (!is_string($svg) || !str_contains($svg, '<svg')) {
        return '';
    }
    return '<div class="totp-qr" style="background:#fff;display:inline-block;padding:12px;border-radius:12px;line-height:0">'
        . $svg . '</div>'
        . '<p class="muted small">QR-Code mit der Authenticator-App scannen — oder Secret/URL unten manuell eintragen.</p>';
}

// ---------------------------------------------------------------------------
// Backup-Codes (10 Einmal-Codes, nur als Hash in der DB)
// ---------------------------------------------------------------------------
/** 10 Codes im Format XXXX-XXXX. Rückgabe: ['plain' => [...], 'hashes' => [...]].
 *  Nur die Hashes (password_hash) gehören in die DB — die Klartexte werden
 *  einmalig beim Einrichten angezeigt und danach nirgends gespeichert. */
function backupCodesGenerate(int $count = 10): array
{
    $plain = [];
    $hashes = [];
    for ($i = 0; $i < $count; $i++) {
        $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT)
            . '-' . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $plain[] = $code;
        $hashes[] = password_hash(str_replace('-', '', $code), PASSWORD_DEFAULT);
    }
    return ['plain' => $plain, 'hashes' => $hashes];
}

/** Einen Backup-Code prüfen und — bei Erfolg — als verbraucht löschen.
 *  $table: 'users' oder 'members'. Gibt true nur einmal pro Code zurück. */
function backupCodeUse(string $table, int $id, string $code): bool
{
    if (!in_array($table, ['users', 'members'], true)) {
        return false;
    }
    $code = str_replace([' ', '-'], '', trim($code));
    if (!preg_match('/^[0-9]{8}$/', $code)) {
        return false;
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT totp_backup_codes FROM {' . $table . '} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return false;
        }
        $hashes = json_decode((string) ($row['totp_backup_codes'] ?? ''), true);
        if (!is_array($hashes) || $hashes === []) {
            return false;
        }
        foreach ($hashes as $i => $hash) {
            if (is_string($hash) && password_verify($code, $hash)) {
                unset($hashes[$i]);
                $pdo->prepare('UPDATE {' . $table . '} SET totp_backup_codes = :b WHERE id = :id')
                    ->execute([':b' => json_encode(array_values($hashes)), ':id' => $id]);
                return true;
            }
        }
    } catch (Throwable $ex) {
        return false;
    }
    return false;
}

/** Übrige Backup-Codes zählen (für die Anzeige „noch X übrig“). */
function backupCodesRemaining(string $table, int $id): int
{
    try {
        $stmt = getPDO()->prepare('SELECT totp_backup_codes FROM {' . $table . '} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return 0;
        }
        $hashes = json_decode((string) ($row['totp_backup_codes'] ?? ''), true);
        return is_array($hashes) ? count($hashes) : 0;
    } catch (Throwable $ex) {
        return 0;
    }
}

// ---------------------------------------------------------------------------
// Login-Versuche / Sperre (Brute-Force-Schutz, v6.4)
// ---------------------------------------------------------------------------
define('LOGIN_MAX_FAILED', 5);      // Fehlversuche …
define('LOGIN_LOCK_MINUTES', 15);   // … in 15 Minuten => 15 Minuten Sperre.

/** Einen Login-Versuch protokollieren (login_attempts + login_history).
 *  $userType: 'admin' | 'member'. */
function recordLoginAttempt(string $username, bool $success, string $userType = 'member', ?int $userId = null): void
{
    $ip = visitorIp();
    try {
        $pdo = getPDO();
        if (securityTableExists('login_attempts')) {
            $pdo->prepare('INSERT INTO {login_attempts} (username, ip, success) VALUES (:u, :ip, :s)')
                ->execute([':u' => $username, ':ip' => $ip, ':s' => $success ? 1 : 0]);
        }
        if (securityTableExists('login_history')) {
            $pdo->prepare('INSERT INTO {login_history} (user_type, user_id, username, ip, user_agent, success) VALUES (:t, :uid, :u, :ip, :ua, :s)')
                ->execute([
                    ':t' => $userType, ':uid' => $userId, ':u' => $username, ':ip' => $ip,
                    ':ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    ':s' => $success ? 1 : 0,
                ]);
        }
    } catch (Throwable $ex) {
        // Logging darf den Login nie brechen.
    }
}

/** Ist dieser Benutzername ODER diese IP gerade gesperrt?
 *  Rückgabe: ['locked' => bool, 'minutes' => int (Restminuten)]. */
function loginLockStatus(string $username, ?string $ip = null): array
{
    $ip = $ip ?? visitorIp();
    if (!securityTableExists('login_attempts')) {
        return ['locked' => false, 'minutes' => 0];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM {login_attempts} WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL :mins MINUTE) AND (username = :u OR ip = :ip)");
        $stmt->execute([':mins' => LOGIN_LOCK_MINUTES, ':u' => $username, ':ip' => $ip]);
        $failed = (int) $stmt->fetchColumn();
        if ($failed < LOGIN_MAX_FAILED) {
            return ['locked' => false, 'minutes' => 0];
        }
        // Restzeit: ältester der zählenden Fehlversuche + 15 Min.
        $stmt = $pdo->prepare("SELECT MIN(created_at) FROM {login_attempts} WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL :mins MINUTE) AND (username = :u OR ip = :ip)");
        $stmt->execute([':mins' => LOGIN_LOCK_MINUTES, ':u' => $username, ':ip' => $ip]);
        $oldest = (string) $stmt->fetchColumn();
        $until = strtotime($oldest) + LOGIN_LOCK_MINUTES * 60;
        return ['locked' => true, 'minutes' => max(1, (int) ceil(($until - time()) / 60))];
    } catch (Throwable $ex) {
        return ['locked' => false, 'minutes' => 0];
    }
}

/** Zähler zurücksetzen (bei erfolgreichem Login, bzw. manuell durch Admin). */
function clearLoginAttempts(string $username, ?string $ip = null): void
{
    try {
        $pdo = getPDO();
        if ($ip !== null && $ip !== '') {
            $pdo->prepare('DELETE FROM {login_attempts} WHERE username = :u OR ip = :ip')
                ->execute([':u' => $username, ':ip' => $ip]);
        } else {
            $pdo->prepare('DELETE FROM {login_attempts} WHERE username = :u')
                ->execute([':u' => $username]);
        }
    } catch (Throwable $ex) {
        // still weiter
    }
}

/** Aktuell gesperrte Benutzernamen + IPs (für admin/sicherheit.php). */
function getLoginLocks(): array
{
    $out = ['usernames' => [], 'ips' => []];
    if (!securityTableExists('login_attempts')) {
        return $out;
    }
    try {
        $pdo = getPDO();
        $rows = $pdo->query("SELECT username, COUNT(*) AS c, MAX(created_at) AS last_try FROM {login_attempts} WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL " . LOGIN_LOCK_MINUTES . " MINUTE) GROUP BY username HAVING c >= " . LOGIN_MAX_FAILED . " ORDER BY last_try DESC")->fetchAll();
        foreach ($rows as $r) {
            $out['usernames'][] = ['username' => (string) $r['username'], 'failed' => (int) $r['c'], 'last_try' => (string) $r['last_try']];
        }
        $rows = $pdo->query("SELECT ip, COUNT(*) AS c, MAX(created_at) AS last_try FROM {login_attempts} WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL " . LOGIN_LOCK_MINUTES . " MINUTE) AND ip <> '' GROUP BY ip HAVING c >= " . LOGIN_MAX_FAILED . " ORDER BY last_try DESC")->fetchAll();
        foreach ($rows as $r) {
            $out['ips'][] = ['ip' => (string) $r['ip'], 'failed' => (int) $r['c'], 'last_try' => (string) $r['last_try']];
        }
    } catch (Throwable $ex) {
        // leer lassen
    }
    return $out;
}

// ---------------------------------------------------------------------------
// Sitzungen (user_sessions, v6.4)
// ---------------------------------------------------------------------------
/** Sitzung bei Login anlegen. Muss NACH session_regenerate_id() laufen.
 *  Gibt die Datensatz-ID zurück (0 bei Fehler) und merkt sie in der Session. */
function createSessionRecord(string $userType, int $userId): int
{
    if (!securityTableExists('user_sessions')) {
        return 0;
    }
    try {
        $pdo = getPDO();
        // Abgelaufene Sitzungen (> 30 Tage ohne Aktivität) bereinigen.
        $pdo->exec('DELETE FROM {user_sessions} WHERE last_activity < DATE_SUB(NOW(), INTERVAL 30 DAY)');
        $pdo->prepare('INSERT INTO {user_sessions} (user_type, user_id, session_token, ip, user_agent) VALUES (:t, :uid, :tok, :ip, :ua)')
            ->execute([
                ':t' => $userType, ':uid' => $userId,
                ':tok' => hash('sha256', (string) session_id()),
                ':ip' => visitorIp(),
                ':ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]);
        $id = (int) $pdo->lastInsertId();
        // Eigener Schlüssel je Login-Typ — Admin und Mitglied können in
        // derselben Browser-Session parallel eingeloggt sein.
        $_SESSION['session_record_' . $userType] = $id;
        $_SESSION['session_record_id'] = $id;
        $_SESSION['session_record_type'] = $userType;
        return $id;
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Sitzungs-Datensatz löschen (bei Logout). */
function deleteSessionRecord(?string $userType = null, ?int $recordId = null): void
{
    if ($recordId === null) {
        $recordId = $userType !== null
            ? (int) ($_SESSION['session_record_' . $userType] ?? 0)
            : (int) ($_SESSION['session_record_id'] ?? 0);
    }
    if ($recordId <= 0) {
        return;
    }
    try {
        getPDO()->prepare('DELETE FROM {user_sessions} WHERE id = :id')->execute([':id' => $recordId]);
    } catch (Throwable $ex) {
        // still weiter
    }
}

/** Ist der Sitzungs-Datensatz dieser Session noch gültig?
 *  false = Datensatz wurde gelöscht (z. B. „Alle anderen abmelden“ auf
 *  einem anderen Gerät) => Session gilt als ausgeloggt. Sitzungen ohne
 *  Datensatz (vor v6.4 angelegt) bleiben gültig — sie laufen über den
 *  normalen PHP-Session-Ablauf aus. */
function sessionRecordStillValid(string $userType): bool
{
    $recordId = (int) ($_SESSION['session_record_' . $userType] ?? 0);
    if ($recordId <= 0) {
        return true; // Legacy-Session ohne Datensatz.
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {user_sessions} WHERE id = :id AND user_type = :t');
        $stmt->execute([':id' => $recordId, ':t' => $userType]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return true; // Tabelle fehlt (alte DB) => nicht blockieren.
    }
}

/** Alle Sitzungen eines Nutzers (für „Meine Sitzungen“ / Admin-Sicherheit). */
function getUserSessions(string $userType, int $userId, int $limit = 20): array
{
    if (!securityTableExists('user_sessions')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {user_sessions} WHERE user_type = :t AND user_id = :uid ORDER BY last_activity DESC, id DESC LIMIT :lim');
        $stmt->bindValue(':t', $userType);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Alle anderen Sitzungen abmelden (alle außer der aktuellen). */
function revokeOtherSessions(string $userType, int $userId): int
{
    $current = (int) ($_SESSION['session_record_' . $userType] ?? 0);
    try {
        $stmt = getPDO()->prepare('DELETE FROM {user_sessions} WHERE user_type = :t AND user_id = :uid AND id <> :cur');
        $stmt->execute([':t' => $userType, ':uid' => $userId, ':cur' => $current]);
        return $stmt->rowCount();
    } catch (Throwable $ex) {
        return 0;
    }
}

/** last_activity der aktuellen Sitzung aktualisieren (gedrosselt). */
function touchSessionRecord(string $userType): void
{
    $recordId = (int) ($_SESSION['session_record_' . $userType] ?? 0);
    if ($recordId <= 0) {
        return;
    }
    $key = 'session_touch_' . $userType;
    $last = (int) ($_SESSION[$key] ?? 0);
    if (time() - $last < 300) {
        return;
    }
    $_SESSION[$key] = time();
    try {
        getPDO()->prepare('UPDATE {user_sessions} SET last_activity = NOW() WHERE id = :id')->execute([':id' => $recordId]);
    } catch (Throwable $ex) {
        // still weiter
    }
}

// ---------------------------------------------------------------------------
// Audit-Log (admin_audit_log, v6.4)
// ---------------------------------------------------------------------------
function auditLog(string $action, string $details = ''): void
{
    if (!securityTableExists('admin_audit_log')) {
        return;
    }
    try {
        getPDO()->prepare('INSERT INTO {admin_audit_log} (admin_id, admin_username, action, details, ip) VALUES (:aid, :auser, :act, :det, :ip)')
            ->execute([
                ':aid' => (int) ($_SESSION['admin_id'] ?? 0),
                ':auser' => (string) ($_SESSION['admin_user'] ?? ''),
                ':act' => mb_substr($action, 0, 100),
                ':det' => mb_substr($details, 0, 500),
                ':ip' => visitorIp(),
            ]);
    } catch (Throwable $ex) {
        // Audit darf eine Aktion nie brechen.
    }
}

// ---------------------------------------------------------------------------
// Flood-Schutz (v6.4)
// ---------------------------------------------------------------------------
/** Darf $key in diesem Fenster noch posten? (max. $max Einträge je Fenster.) */
function floodAllowed(string $scope, string $key, int $windowSeconds, int $maxCount): bool
{
    if (!securityTableExists('flood_log')) {
        return true;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {flood_log} WHERE scope = :s AND actor_key = :k AND created_at >= DATE_SUB(NOW(), INTERVAL :w SECOND)');
        $stmt->execute([':s' => $scope, ':k' => $key, ':w' => $windowSeconds]);
        return (int) $stmt->fetchColumn() < $maxCount;
    } catch (Throwable $ex) {
        return true;
    }
}

/** Einen (erlaubten) Vorgang im Flood-Log vermerken. */
function floodRecord(string $scope, string $key): void
{
    if (!securityTableExists('flood_log')) {
        return;
    }
    try {
        $pdo = getPDO();
        $pdo->prepare('INSERT INTO {flood_log} (scope, actor_key) VALUES (:s, :k)')->execute([':s' => $scope, ':k' => $key]);
        // Alte Einträge (> 1 Tag) ab und zu aufräumen.
        if (random_int(1, 20) === 1) {
            $pdo->exec('DELETE FROM {flood_log} WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        }
    } catch (Throwable $ex) {
        // still weiter
    }
}

/** Kombiniert: prüfen + bei Erfolg vermerken. false = zu schnell. */
function floodCheck(string $scope, string $key, int $windowSeconds, int $maxCount): bool
{
    // v6.8: Feature-Schalter 'rate_limit' — aus = kein Flood-Schutz.
    if (function_exists('featureEnabled') && !featureEnabled('rate_limit')) {
        return true;
    }
    if (!floodAllowed($scope, $key, $windowSeconds, $maxCount)) {
        return false;
    }
    floodRecord($scope, $key);
    return true;
}

// ---------------------------------------------------------------------------
// Mathe-Captcha (Registrierung, v6.4 — kein externer Dienst)
// ---------------------------------------------------------------------------
function captchaGenerate(): string
{
    $a = random_int(2, 9);
    $b = random_int(2, 9);
    if (random_int(0, 1) === 1) {
        $_SESSION['reg_captcha_answer'] = $a + $b;
        $_SESSION['reg_captcha_question'] = $a . ' + ' . $b;
    } else {
        if ($b > $a) {
            [$a, $b] = [$b, $a];
        }
        $_SESSION['reg_captcha_answer'] = $a - $b;
        $_SESSION['reg_captcha_question'] = $a . ' - ' . $b;
    }
    return (string) $_SESSION['reg_captcha_question'];
}

function captchaQuestion(): string
{
    if (empty($_SESSION['reg_captcha_question']) || !isset($_SESSION['reg_captcha_answer'])) {
        return captchaGenerate();
    }
    return (string) $_SESSION['reg_captcha_question'];
}

/** Antwort prüfen (einmalig: danach wird eine neue Aufgabe erzeugt). */
function captchaVerify(string $input): bool
{
    $expected = $_SESSION['reg_captcha_answer'] ?? null;
    captchaGenerate(); // neue Aufgabe, egal ob richtig oder falsch.
    if ($expected === null || trim($input) === '' || !is_numeric(trim($input))) {
        return false;
    }
    return (int) trim($input) === (int) $expected;
}

// ---------------------------------------------------------------------------
// Dashboard-Warnungen (v6.4)
// ---------------------------------------------------------------------------
/** Hash der Demo-Mitglieder aus dem Installations-Schema (Seed). Der Installer legt
 *  NIEMALS einen Admin mit diesem Hash an — der Vergleich erkennt nur,
 *  falls jemand den Demo-Hash von Hand auf einen Admin kopiert hat.
 *  Es steht hier KEIN Klartext-Passwort (nur der bcrypt-Hash, der ohnehin
 *  im ausgelieferten Schema steht). */
define('R2510_DEMO_SEED_HASH', '$2y$10$dCIvA1tcMOmRsqe.7f2DPOJuLWNP8hGbnRvPlVv92hauOhFQlsAQ.');

/** Sicherheits-Warnungen für das Admin-Dashboard. */
function adminSecurityWarnings(): array
{
    $warnings = [];
    try {
        $stmt = getPDO()->prepare('SELECT totp_enabled, password_hash FROM {users} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) ($_SESSION['admin_id'] ?? 0)]);
        $row = $stmt->fetch();
        if ($row !== false) {
            if ((int) ($row['totp_enabled'] ?? 0) !== 1) {
                $warnings[] = 'Zwei-Faktor-Authentifizierung (2FA) ist für deinen Admin-Account noch NICHT aktiviert. 2FA ist für Panel-Admins Pflicht — bitte jetzt unter System → Sicherheit einrichten.';
            }
            if (hash_equals((string) R2510_DEMO_SEED_HASH, (string) ($row['password_hash'] ?? ''))) {
                $warnings[] = 'Dein Admin-Passwort entspricht noch dem Demo-Passwort-Hash aus dem Installations-Seed. Bitte sofort unter System → Benutzer ein neues, eigenes Passwort setzen.';
            }
        }
    } catch (Throwable $ex) {
        // Keine Warnung, wenn die Tabelle/Spalten fehlen (alte DB).
    }
    return $warnings;
}

/** v10.0.0: einzelne eigene Sitzung/Gerät abmelden (Ownership-Check). */
function revokeSessionRecord(string $userType,int $userId,int $recordId): bool {
    if($recordId<=0||$recordId===(int)($_SESSION['session_record_'.$userType]??0))return false;
    try{$st=getPDO()->prepare('DELETE FROM {user_sessions} WHERE id=:id AND user_type=:t AND user_id=:uid');$st->execute([':id'=>$recordId,':t'=>$userType,':uid'=>$userId]);return $st->rowCount()>0;}catch(Throwable $ex){return false;}
}
function revokeAllSessions(string $userType,int $userId): int {
    try{$st=getPDO()->prepare('DELETE FROM {user_sessions} WHERE user_type=:t AND user_id=:uid');$st->execute([':t'=>$userType,':uid'=>$userId]);return $st->rowCount();}catch(Throwable $ex){return 0;}
}
function sessionDeviceLabel(string $ua): string {
    $os=str_contains($ua,'Android')?'Android':(str_contains($ua,'iPhone')||str_contains($ua,'iPad')?'iOS':(str_contains($ua,'Windows')?'Windows':(str_contains($ua,'Macintosh')?'macOS':(str_contains($ua,'Linux')?'Linux':'Gerät'))));
    $br=str_contains($ua,'Edg/')?'Edge':(str_contains($ua,'Firefox')?'Firefox':(str_contains($ua,'Chrome')?'Chrome':(str_contains($ua,'Safari')?'Safari':'Browser')));
    return $br.' · '.$os;
}
