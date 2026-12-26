<?php
// v6.3: Link-Sicherheit — welche Links Mitglieder teilen dürfen.
// Verwaltung im Admin-Panel (admin/links-sicherheit.php), Prüfung
// serverseitig in PHP bei Wall, Clips, Feedback und Gästebuch.
// Modus in settings (`link_mode`): 'block' (Standard — alles erlaubt
// außer Blockliste) oder 'allow' (nur Allowliste erlaubt).
// Listen in der Tabelle `link_domains` (type allow/block, domain).
// Abgelehnte Versuche landen in `link_blocks` (nur Domain/URL, Quelle,
// Mitglied — keine Passwörter, keine Inhalte). Kein Upload, keine Libs.
declare(strict_types=1);

/** Standard-Listen (gelten, solange die Tabelle leer ist / fehlt). */
function linkDefaultDomains(string $type): array
{
    if ($type === 'allow') {
        return ['youtube.com', 'youtu.be', 'youtube-nocookie.com', 'twitch.tv', 'clips.twitch.tv', 'player.twitch.tv', 'vimeo.com', 'player.vimeo.com', 'kick.com', 'player.kick.com', 'discord.com', 'discord.gg', 'github.com', 'rusher2510.de'];
    }
    // Blockliste: URL-Kürzer + typische Spam-/Phishing-Ziele (Beispiele —
    // der Admin kann sie in admin/links-sicherheit.php ändern/löschen).
    return ['bit.ly', 'tinyurl.com', 't.co', 'goo.gl', 'is.gd', 'shorturl.at', 'rb.gy', 'cutt.ly', 'ow.ly', 'shorte.st', 'adf.ly'];
}

/** Modus aus den Einstellungen: 'block' oder 'allow'. */
function linkGetMode(): string
{
    $mode = setting('link_mode', 'block');
    return $mode === 'allow' ? 'allow' : 'block';
}

/** Domain normalisieren: klein, ohne www., ohne Punkt am Ende. */
function linkNormalizeDomain(string $domain): string
{
    $domain = mb_strtolower(trim($domain), 'UTF-8');
    $domain = rtrim($domain, '.');
    if (str_starts_with($domain, 'www.')) {
        $domain = substr($domain, 4);
    }
    return $domain;
}

/** Ist eine Domain-Eingabe gültig? (keine URLs, keine Pfade, kein @). */
function linkIsValidDomain(string $domain): bool
{
    $domain = linkNormalizeDomain($domain);
    return (bool) preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domain) && mb_strlen($domain) <= 253;
}

/** Passt ein Host zu einem Listeneintrag? Subdomains sind mit abgedeckt. */
function linkDomainMatches(string $host, string $entry): bool
{
    $host = linkNormalizeDomain($host);
    $entry = linkNormalizeDomain($entry);
    return $host !== '' && $entry !== '' && ($host === $entry || str_ends_with($host, '.' . $entry));
}

/** Liste aus der DB lesen; leer/fehlend → Standardwerte (s. o.). */
function linkGetDomains(string $type): array
{
    $type = $type === 'allow' ? 'allow' : 'block';
    try {
        $rows = getPDO()->prepare('SELECT domain FROM {link_domains} WHERE type = :t ORDER BY domain ASC');
        $rows->execute([':t' => $type]);
        $out = [];
        foreach ($rows->fetchAll() as $row) {
            $d = linkNormalizeDomain((string) $row['domain']);
            if (linkIsValidDomain($d)) {
                $out[] = $d;
            }
        }
        if ($out !== []) {
            return $out;
        }
    } catch (Throwable $ex) {
        // Tabelle fehlt (alte DB vor der Migration) → Standards.
    }
    return linkDefaultDomains($type);
}

/** Host aus einer URL holen — parse_url parst auch @-Tricks richtig:
 *  https://erlaubt.de@verboten.de → Host ist verboten.de, nicht erlaubt.de. */
function linkHostFromUrl(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
        $url = 'https://' . $url;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        return '';
    }
    return linkNormalizeDomain((string) $parts['host']);
}

/**
 * Eine einzelne URL prüfen. Rückgabe ['ok' => bool, 'domain' => string].
 * Blockiert wird: IP als Host, Domain auf der Blockliste, im Allowlisten-
 * Modus jede Domain, die nicht auf der Allowliste steht. Die Blockliste
 * gewinnt immer (auch im Allowlisten-Modus). Abgelehnte URLs werden
 * geloggt (link_blocks), erlaubte nicht.
 */
function linkCheckUrl(string $url, ?int $memberId, string $source): array
{
    $url = trim($url);
    if ($url === '') {
        return ['ok' => true, 'domain' => ''];
    }
    $host = linkHostFromUrl($url);
    if ($host === '') {
        // Keine externe Domain (z. B. relativer Link) — nicht blockiert.
        return ['ok' => true, 'domain' => ''];
    }
    $blocked = false;
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        $blocked = true; // IP-Links sind nie erlaubt.
    } else {
        foreach (linkGetDomains('block') as $entry) {
            if (linkDomainMatches($host, $entry)) {
                $blocked = true;
                break;
            }
        }
        if (!$blocked && linkGetMode() === 'allow') {
            $allowed = false;
            foreach (linkGetDomains('allow') as $entry) {
                if (linkDomainMatches($host, $entry)) {
                    $allowed = true;
                    break;
                }
            }
            $blocked = !$allowed;
        }
    }
    if ($blocked) {
        linkLogBlock($memberId, $host, $url, $source);
        return ['ok' => false, 'domain' => $host];
    }
    return ['ok' => true, 'domain' => $host];
}

/** Alle URLs aus einem Text ziehen (https://, www., auch ohne Protokoll). */
function linkExtractUrls(string $text): array
{
    $found = [];
    // Mit Protokoll oder www. — alles bis zum nächsten Leerzeichen/Tag.
    preg_match_all('#(?:https?://|www\.)[^\s<>"\'\)\]]+#i', $text, $m1);
    foreach ($m1[0] ?? [] as $u) {
        $found[] = $u;
    }
    // Ohne Protokoll: domain.tld[/pfad] — nur bekannte TLDs, damit kein
    // normaler Text (z. B. "wall.php" oder "z. B.") als Link gilt.
    preg_match_all('#\b(?:[a-z0-9-]+\.)+(?:com|de|net|org|io|gg|tv|me|co|ly|to|cc|info|biz|app|dev|xyz|online|site|link|click|top|fun|live|stream|at|ch|eu|uk|us)\b(?:/[^\s<>"\'\)\]]*)?#i', $text, $m2);
    foreach ($m2[0] ?? [] as $u) {
        $found[] = $u;
    }
    $out = [];
    foreach ($found as $u) {
        // Satzzeichen am Ende gehören nicht zur URL.
        $u = rtrim($u, '.,;:!?');
        $u = rtrim($u, ')');
        if ($u !== '' && !in_array($u, $out, true)) {
            $out[] = $u;
        }
    }
    return $out;
}

/** Einen ganzen Text prüfen: erste verbotene URL entscheidet. */
function linkCheckText(string $text, ?int $memberId, string $source): array
{
    foreach (linkExtractUrls($text) as $url) {
        $check = linkCheckUrl($url, $memberId, $source);
        if (!$check['ok']) {
            return $check;
        }
    }
    return ['ok' => true, 'domain' => ''];
}

/** Abgelehnten Versuch loggen (nur Domain/URL/Quelle/Mitglied). */
function linkLogBlock(?int $memberId, string $domain, string $url, string $source): void
{
    $source = in_array($source, ['wall', 'clips', 'feedback', 'gaestebuch', 'nachrichten'], true) ? $source : 'wall';
    try {
        getPDO()->prepare('INSERT INTO {link_blocks} (member_id, domain, url, source) VALUES (:m, :d, :u, :s)')
            ->execute([':m' => $memberId, ':d' => mb_substr($domain, 0, 255), ':u' => mb_substr($url, 0, 500), ':s' => $source]);
    } catch (Throwable $ex) {
        // Log darf einen Beitrag nie brechen (z. B. Tabelle fehlt).
    }
}

/** Letzte abgelehnte Links für die Admin-Seite (mit Mitglied, falls da). */
function linkGetRecentBlocks(int $limit = 50): array
{
    $limit = max(1, min(100, $limit));
    try {
        $stmt = getPDO()->prepare('SELECT b.*, m.username, m.display_name FROM {link_blocks} b LEFT JOIN {members} m ON m.id = b.member_id ORDER BY b.created_at DESC, b.id DESC LIMIT :lim');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}
