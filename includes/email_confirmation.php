<?php
// v7.6: E-Mail-Bestätigung bei der Registrierung.
//
// Ablauf: Registrierung legt das Konto mit email_confirmed_at = NULL an
// und verschickt eine Mail mit einem einmaligen Link
// (email-bestaetigen.php?token=…). In der DB steht nur der SHA-256-Hash
// des Tokens (Tabelle email_confirmations, wie password_resets), der
// Link ist 48 Stunden gültig und wird beim Bestätigen gelöscht
// (Wiederverwendung schlägt fehl). Unbestätigte Mitglieder können sich
// nicht einloggen (login.php), solange der Schalter
// email_confirmation_enabled (Admin → System → Einstellungen, Standard
// AN) eingeschaltet ist. Ist der Schalter AUS, registrieren sich neue
// Mitglieder wie bisher sofort mit Login — und auch schon angelegte,
// noch unbestätigte Konten kommen dann rein (Notausgang, falls der
// Mailversand auf dem Server nicht funktioniert).
//
// Bestandsschutz: Die Spalte email_confirmed_at hat den Standard
// CURRENT_TIMESTAMP. Dadurch bekommen beim Anlegen der Spalte (Migration
// v7.5 → v7.6 / Repair) alle vorhandenen Mitglieder automatisch einen
// Zeitstempel = bestätigt, niemand wird ausgesperrt. Nur die
// Registrierung schreibt ausdrücklich NULL, solange die Bestätigung
// aussteht. Admins (Tabelle users) sind nicht betroffen.
//
// Mailversand: Der Kern hatte bisher keinen Mailversand
// (passwort-vergessen.php zeigt den Link als Demo-Hinweis). Versendet
// wird deshalb: 1. über das Plugin „E-Mail-Benachrichtigungen“, falls es
// aktiv UND dort SMTP (oder PHP-mail()-Fallback) samt Absender
// eingerichtet ist — dann gelten dessen SMTP-Einstellungen aus dem
// Plugin Manager; 2. sonst per PHP mail() mit Absender aus der
// Einstellung mail_from (Admin → System → Einstellungen), ersatzweise
// noreply@<Host aus site_url>. Schlägt der Versand fehl, bleibt das
// Konto angelegt; der Nutzer bekommt einen Hinweis auf „erneut senden“
// bzw. den Admin (der im Panel manuell bestätigen kann).
declare(strict_types=1);

/** Ist die E-Mail-Bestätigung eingeschaltet? (Standard: AN.) */
function emailConfirmationEnabled(): bool
{
    return settingBool('email_confirmation_enabled', true);
}

/** Gibt es die v7.6-Spalte schon? (Alte DB ohne Migration: dann gilt
 *  jedes Konto als bestätigt, damit ein Datei-Update ohne Migration
 *  niemanden aussperrt.) Ergebnis wird je Request zwischengespeichert. */
function emailConfirmationColumnExists(): bool
{
    static $exists = null;
    if ($exists === null) {
        $exists = function_exists('securityColumnExists')
            ? securityColumnExists('members', 'email_confirmed_at')
            : false;
    }
    return $exists;
}

/** Ist die E-Mail dieses Mitglieds bestätigt? Fehlt die Spalte in der
 *  Zeile (alte DB), gilt das Konto als bestätigt (Bestandsschutz). */
function memberEmailConfirmed(array $member): bool
{
    if (!array_key_exists('email_confirmed_at', $member)) {
        return true;
    }
    return !empty($member['email_confirmed_at']);
}

/** Darf sich dieses Mitglied einloggen (E-Mail-Seite)? Blockiert wird
 *  nur, wenn die Bestätigung eingeschaltet UND die Spalte da ist UND
 *  noch kein Zeitstempel gesetzt ist. */
function memberLoginBlockedByEmail(array $member): bool
{
    return emailConfirmationEnabled()
        && emailConfirmationColumnExists()
        && !memberEmailConfirmed($member);
}

/** Absolute Basis-URL der Seite (ohne Schrägstrich am Ende). Vorrang:
 *  site_url (Admin → SEO), sonst aktueller Request-Host + BASE_URL. */
function emailConfirmationBaseUrl(): string
{
    if (!function_exists('seoSiteUrl') && is_file(__DIR__ . '/seo.php')) {
        require_once __DIR__ . '/seo.php';
    }
    if (function_exists('seoSiteUrl')) {
        $url = trim(seoSiteUrl());
        if ($url !== '') {
            return rtrim($url, '/');
        }
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '';
    if ($host === '') {
        return '';
    }
    $base = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
    return $scheme . '://' . $host . $base;
}

/** Absender-Adresse für System-Mails: Einstellung mail_from, sonst
 *  Absender des E-Mail-Plugins, sonst noreply@<Host aus site_url>. */
function systemMailFrom(): string
{
    $from = trim(setting('mail_from', ''));
    if ($from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL) !== false) {
        return $from;
    }
    if (function_exists('emnSetting')) {
        $pluginFrom = trim((string) emnSetting('sender_email'));
        if ($pluginFrom !== '' && filter_var($pluginFrom, FILTER_VALIDATE_EMAIL) !== false) {
            return $pluginFrom;
        }
    }
    $host = (string) parse_url(emailConfirmationBaseUrl(), PHP_URL_HOST);
    $host = preg_replace('/[^A-Za-z0-9.\-]/', '', $host) ?? '';
    return 'noreply@' . ($host !== '' ? $host : 'localhost');
}

/** System-Mail versenden (nur Text, deutsch). true = angenommen.
 *  Nutzt die SMTP-Einstellungen des E-Mail-Plugins, wenn das Plugin
 *  aktiv und dort ein Versandweg eingerichtet ist; sonst PHP mail(). */
function sendSystemMail(string $to, string $subject, string $body): bool
{
    $to = trim($to);
    if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }
    $siteTitle = trim(setting('site_title', 'rusher2510')) ?: 'rusher2510';
    // v9.0.0: Kern-SMTP (Admin → E-Mail & SMTP) hat Vorrang.
    if (!function_exists('v90SmtpReady') && is_file(__DIR__ . '/v90.php')) require_once __DIR__ . '/v90.php';
    if (function_exists('v90SmtpReady') && v90SmtpReady()) {
        [$smtpOk] = v90SmtpSend($to, $subject, $body);
        if ($smtpOk) return true;
    }
    // 1. Plugin „E-Mail-Benachrichtigungen“ mit eingerichtetem Versand.
    if (function_exists('emnSendMail') && function_exists('emnSetting')) {
        try {
            $smtpReady = trim((string) emnSetting('smtp_host')) !== '';
            $mailFallback = trim((string) emnSetting('mail_fallback')) === '1';
            $senderReady = filter_var(trim((string) emnSetting('sender_email')), FILTER_VALIDATE_EMAIL) !== false;
            if ($senderReady && ($smtpReady || $mailFallback)) {
                $html = '<p>' . nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
                $res = emnSendMail($to, $subject, $body, $html);
                if (is_array($res) && !empty($res[0])) {
                    return true;
                }
                // Plugin-Versand fehlgeschlagen: unten mit mail() weiter
                // versuchen, statt die Bestätigung ganz scheitern zu lassen.
            }
        } catch (Throwable $ex) {
            // Weiter mit PHP mail().
        }
    }
    // 2. PHP mail() — Header ohne Zeilenumbrüche (Header-Injection).
    $from = systemMailFrom();
    $fromName = str_replace(["\r", "\n"], '', $siteTitle);
    $headers = [
        'From: ' . $fromName . ' <' . $from . '>',
        'Reply-To: ' . $from,
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: rusher-website',
    ];
    $encodedSubject = function_exists('mb_encode_mimeheader')
        ? mb_encode_mimeheader(str_replace(["\r", "\n"], '', $subject), 'UTF-8')
        : str_replace(["\r", "\n"], '', $subject);
    return @mail($to, $encodedSubject, $body, implode("\r\n", $headers));
}

/**
 * Neuen Bestätigungs-Token erzeugen (alte Tokens des Mitglieds werden
 * gelöscht — nur der neueste Link gilt) und die Mail verschicken.
 * Rückgabe: true, wenn die Mail angenommen wurde.
 */
function sendEmailConfirmationMail(array $member): bool
{
    $memberId = (int) ($member['id'] ?? 0);
    $email = trim((string) ($member['email'] ?? ''));
    if ($memberId <= 0 || $email === '' || !emailConfirmationColumnExists()) {
        return false;
    }
    $token = bin2hex(random_bytes(32));
    try {
        $pdo = getPDO();
        $pdo->prepare('DELETE FROM {email_confirmations} WHERE member_id = :id')
            ->execute([':id' => $memberId]);
        $pdo->prepare('INSERT INTO {email_confirmations} (member_id, token_hash, expires_at) VALUES (:id, :h, DATE_ADD(NOW(), INTERVAL 48 HOUR))')
            ->execute([':id' => $memberId, ':h' => hash('sha256', $token)]);
    } catch (Throwable $ex) {
        error_log('E-Mail-Bestätigung: Token konnte nicht gespeichert werden (Mitglied ' . $memberId . '): ' . $ex->getMessage());
        return false;
    }
    $siteTitle = trim(setting('site_title', 'rusher2510')) ?: 'rusher2510';
    $link = emailConfirmationBaseUrl() . '/email-bestaetigen.php?token=' . urlencode($token);
    $username = (string) ($member['username'] ?? '');
    $subject = 'Bitte bestätige deine E-Mail-Adresse bei ' . $siteTitle;
    $body = "Hallo " . $username . ",\n\n"
        . "willkommen bei " . $siteTitle . "! Bitte bestätige deine E-Mail-Adresse, damit du dich einloggen kannst. Klicke dafür auf diesen Link:\n\n"
        . $link . "\n\n"
        . "Der Link ist 48 Stunden gültig und kann nur einmal verwendet werden. Danach kannst du dich mit deinem Benutzernamen und deinem Passwort einloggen.\n\n"
        . "Hast du dich nicht bei " . $siteTitle . " registriert, kannst du diese E-Mail einfach ignorieren — ohne Bestätigung wird das Konto nicht aktiviert.\n\n"
        . "Viele Grüße\nDein " . $siteTitle . "-Team";
    $ok = sendSystemMail($email, $subject, $body);
    if (!$ok) {
        error_log('E-Mail-Bestätigung: Mail an Mitglied ' . $memberId . ' konnte nicht versendet werden (mail()/SMTP prüfen, Absender-Einstellung mail_from).');
    }
    return $ok;
}

/**
 * Registrierungs-Punkte vergeben (einmalig über ref_key): +10 für das
 * neue Mitglied und +25 für den Werber (Empfehlungsprogramm). Läuft
 * bei eingeschalteter Bestätigung erst NACH dem Bestätigen (oder der
 * manuellen Bestätigung durch den Admin), sonst direkt bei der
 * Registrierung — so bringen unbestätigte Spam-Konten keine Punkte.
 */
function awardRegistrationPoints(array $member): void
{
    $memberId = (int) ($member['id'] ?? 0);
    if ($memberId <= 0 || !function_exists('awardPoints')) {
        return;
    }
    awardPoints($memberId, 'registrierung', 10, 'reg-' . $memberId);
    $referrerId = (int) ($member['referred_by'] ?? 0);
    if ($referrerId > 0 && $referrerId !== $memberId) {
        awardPoints($referrerId, 'empfehlung', 25, 'ref-' . $memberId);
    }
}

/**
 * Konto per Token bestätigen. Rückgabe: ['ok' => bool, 'member' => ?array,
 * 'error' => string]. Token wird in jedem Fall gelöscht, wenn er
 * gefunden wurde (einmalig; auch abgelaufene Links sind danach weg).
 */
function confirmEmailByToken(string $token): array
{
    $fail = ['ok' => false, 'member' => null, 'error' => 'Dieser Bestätigungs-Link ist ungültig oder abgelaufen. Bitte fordere unten eine neue Bestätigungsmail an.'];
    $token = trim($token);
    if (!preg_match('/^[a-f0-9]{64}$/', $token) || !emailConfirmationColumnExists()) {
        return $fail;
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT id, member_id, expires_at FROM {email_confirmations} WHERE token_hash = :h LIMIT 1');
        $stmt->execute([':h' => hash('sha256', $token)]);
        $row = $stmt->fetch();
        if ($row === false) {
            return $fail;
        }
        // Einmalig: Token sofort löschen, egal wie es weitergeht.
        $pdo->prepare('DELETE FROM {email_confirmations} WHERE id = :id')->execute([':id' => (int) $row['id']]);
        if (strtotime((string) $row['expires_at']) < time()) {
            return $fail;
        }
        $mStmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
        $mStmt->execute([':id' => (int) $row['member_id']]);
        $member = $mStmt->fetch();
        if ($member === false || ($member['status'] ?? '') !== 'active') {
            return $fail;
        }
        if (memberEmailConfirmed($member)) {
            return ['ok' => true, 'member' => $member, 'error' => ''];
        }
        $pdo->prepare('UPDATE {members} SET email_confirmed_at = NOW() WHERE id = :id AND email_confirmed_at IS NULL')
            ->execute([':id' => (int) $member['id']]);
        $member['email_confirmed_at'] = date('Y-m-d H:i:s');
        awardRegistrationPoints($member);
        return ['ok' => true, 'member' => $member, 'error' => ''];
    } catch (Throwable $ex) {
        error_log('E-Mail-Bestätigung: Bestätigen fehlgeschlagen: ' . $ex->getMessage());
        return $fail;
    }
}

/** Manuelle Bestätigung durch den Admin (Admin → Mitglieder). */
function adminConfirmMemberEmail(int $memberId): bool
{
    if ($memberId <= 0 || !emailConfirmationColumnExists()) {
        return false;
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $memberId]);
        $member = $stmt->fetch();
        if ($member === false) {
            return false;
        }
        $pdo->prepare('UPDATE {members} SET email_confirmed_at = NOW() WHERE id = :id AND email_confirmed_at IS NULL')
            ->execute([':id' => $memberId]);
        try {
            $pdo->prepare('DELETE FROM {email_confirmations} WHERE member_id = :id')->execute([':id' => $memberId]);
        } catch (Throwable $ex) {
        }
        awardRegistrationPoints($member);
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}
