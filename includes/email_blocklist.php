<?php
// v6.3: E-Mail-Sperrliste — Wegwerf-/Trash-Mail-Domains blockieren.
// Verwaltung im Admin-Panel (admin/email-sperrliste.php), Prüfung
// serverseitig bei Registrierung und E-Mail-Änderung im Profil.
// Tabelle `email_blocklist` (type domain/address, value); abgelehnte
// Versuche landen in `email_blocks_log` — nur Domain + SHA-256-Hash der
// E-Mail (NICHT die volle E-Mail im Klartext), keine Passwörter.
// Es wird KEINE Bestätigungs-Mail verschickt (kein Mail-Versand, kein
// Token) — die E-Mail ist nur Pflicht und wird gegen die Sperrliste geprüft.
declare(strict_types=1);

require_once __DIR__ . '/link_security.php'; // linkNormalizeDomain / linkIsValidDomain / linkDomainMatches

/** Standard-Sperrliste bekannter Wegwerf-Domains (gilt, wenn Tabelle leer/fehlt). */
function emailDefaultBlocklist(): array
{
    return [
        'tempmail.com', 'temp-mail.org', 'guerrillamail.com', 'guerrillamail.net',
        '10minutemail.com', '10minutemail.net', 'mailinator.com', 'mailinator.net',
        'trashmail.com', 'trash-mail.com', 'yopmail.com', 'yopmail.net',
        'dispostable.com', 'getnada.com', 'sharklasers.com', 'throwawaymail.com',
        'maildrop.cc', 'tempail.com', 'tempmailo.com', 'emailondeck.com',
        'mohmal.com', 'fakeinbox.com', 'spamgourmet.com', 'mintemail.com',
    ];
}

/** Domain aus einer E-Mail holen (nach @, klein, getrimmt). */
function emailDomainOf(string $email): string
{
    $email = trim(mb_strtolower($email, 'UTF-8'));
    $at = strrpos($email, '@');
    if ($at === false) {
        return '';
    }
    return linkNormalizeDomain(substr($email, $at + 1));
}

/** Ist eine Sperrlisten-Eingabe gültig? Domain oder volle E-Mail-Adresse. */
function emailBlockIsValid(string $type, string $value): bool
{
    $value = trim(mb_strtolower($value, 'UTF-8'));
    if ($type === 'address') {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }
    return linkIsValidDomain($value);
}

/** Alle Sperrlisten-Einträge aus der DB (leer/fehlend → Standards als domain). */
function emailGetBlocklist(): array
{
    try {
        $rows = getPDO()->query('SELECT type, value FROM {email_blocklist} ORDER BY type ASC, value ASC')->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $type = (string) $row['type'] === 'address' ? 'address' : 'domain';
            $value = trim(mb_strtolower((string) $row['value'], 'UTF-8'));
            if ($value !== '') {
                $out[] = ['type' => $type, 'value' => $value];
            }
        }
        if ($out !== []) {
            return $out;
        }
    } catch (Throwable $ex) {
        // Tabelle fehlt (alte DB vor der Migration) → Standards.
    }
    $out = [];
    foreach (emailDefaultBlocklist() as $d) {
        $out[] = ['type' => 'domain', 'value' => $d];
    }
    return $out;
}

/**
 * E-Mail gegen die Sperrliste prüfen. Rückgabe true = gesperrt.
 * Domain-Sperre deckt Subdomains mit ab (sub.tempmail.com = tempmail.com);
 * Adress-Sperre trifft nur die exakte Adresse. Abgelehnte E-Mails werden
 * geloggt (nur Domain + SHA-256-Hash, kein Klartext).
 */
function emailIsBlocked(string $email): bool
{
    $email = trim(mb_strtolower($email, 'UTF-8'));
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return false; // Format-Fehler meldet die Registrierung separat.
    }
    $domain = emailDomainOf($email);
    foreach (emailGetBlocklist() as $entry) {
        if ($entry['type'] === 'address') {
            if ($email === $entry['value']) {
                emailLogBlock($email);
                return true;
            }
        } elseif (linkDomainMatches($domain, $entry['value'])) {
            emailLogBlock($email);
            return true;
        }
    }
    return false;
}

/** Abgelehnten Versuch loggen (Domain + SHA-256-Hash, kein Klartext). */
function emailLogBlock(string $email): void
{
    try {
        getPDO()->prepare('INSERT INTO {email_blocks_log} (email_domain, email_hash) VALUES (:d, :h)')
            ->execute([':d' => emailDomainOf($email), ':h' => hash('sha256', trim(mb_strtolower($email, 'UTF-8')))]);
    } catch (Throwable $ex) {
        // Log darf eine Registrierung nie brechen (z. B. Tabelle fehlt).
    }
}

/** Letzte abgelehnte E-Mail-Versuche für die Admin-Seite (nur Domain/Hash). */
function emailGetRecentBlocks(int $limit = 50): array
{
    $limit = max(1, min(100, $limit));
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {email_blocks_log} ORDER BY created_at DESC, id DESC LIMIT :lim');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}
