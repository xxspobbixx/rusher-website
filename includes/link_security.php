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
    if ($type === 'trusted') {
        return ['rusher2510.de', 'youtube.com', 'youtu.be', 'youtube-nocookie.com', 'twitch.tv', 'clips.twitch.tv', 'player.twitch.tv', 'kick.com', 'player.kick.com', 'discord.com', 'discord.gg', 'github.com', 'epicgames.com', 'store.epicgames.com'];
    }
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
    $type = in_array($type, ['allow', 'block', 'trusted'], true) ? $type : 'block';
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

/** Domain blockiert? IP, Blockliste, Allowlisten-Modus (ohne Log). */
function linkDomainBlocked(string $host): bool
{
    $host = linkNormalizeDomain($host);
    if ($host === '') return false;
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) return true;
    foreach (linkGetDomains('block') as $entry) {
        if (linkDomainMatches($host, $entry)) return true;
    }
    if (linkGetMode() === 'allow') {
        foreach (linkGetDomains('allow') as $entry) {
            if (linkDomainMatches($host, $entry)) return false;
        }
        return true;
    }
    return false;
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
    $blocked = linkDomainBlocked($host);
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


/* ---------- v9.3.1: Externe Links + Warnseite (link.php) ---------- */

/** Warnseite aktiv? (Admin → Link-Sicherheit, Standard AN). */
function linkWarningEnabled(): bool { return settingBool('external_link_warning_enabled', true); }
/** Countdown-Sekunden auf der Warnseite (0 = aus, Standard). */
function linkWarningCountdown(): int { return max(0, min(30, (int) setting('external_link_warning_countdown', '0'))); }
/** Admin-vertrauenswürdige Domains ohne Warnung öffnen? (Standard AUS,
 *  damit Florian seine Bestätigung immer sieht; Admin kann es anstellen.) */
function linkTrustedSkipEnabled(): bool { return settingBool('external_link_trusted_skip', false); }

/** URL streng validieren + normalisieren; '' = ungültig.
 *  Nur http/https, gültige Domain, keine Zugangsdaten in der URL,
 *  keine Steuerzeichen/Leerzeichen, max. 2048 Zeichen. www./bare
 *  Domains bekommen https:// vorangestellt. */
function linkNormalizeExternalUrl(string $url): string
{
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url)) return '';
    if (preg_match('#^(javascript|data|vbscript|file|blob):#i', $url)) return '';
    if (!preg_match('#^https?://#i', $url)) {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) return '';
        $url = 'https://' . $url;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) return '';
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) return '';
    if (isset($parts['user']) || isset($parts['pass'])) return '';
    $host = linkNormalizeDomain((string) $parts['host']);
    if (!linkIsValidDomain($host) && filter_var($host, FILTER_VALIDATE_IP) === false) return '';
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
    $path = (string) ($parts['path'] ?? '');
    $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
    $frag = isset($parts['fragment']) && $parts['fragment'] !== '' ? '#' . $parts['fragment'] : '';
    return $scheme . '://' . $host . $port . $path . $query . $frag;
}

/** Eigene Domain? (aktuelle Host-Domain + rusher2510.de + Subdomains) */
function linkIsOwnDomain(string $host): bool
{
    $host = linkNormalizeDomain($host);
    if ($host === '') return true;
    if (linkDomainMatches($host, 'rusher2510.de')) return true;
    $current = linkNormalizeDomain((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $current = preg_replace('/:\d+$/', '', $current) ?? $current;
    return $current !== '' && linkDomainMatches($host, $current);
}

/** Admin-vertrauenswürdige Domain? (Liste type=trusted, Blockliste gewinnt) */
function linkIsTrustedDomain(string $host): bool
{
    if (linkDomainBlocked($host)) return false;
    foreach (linkGetDomains('trusted') as $entry) {
        if (linkDomainMatches($host, $entry)) return true;
    }
    return false;
}

/** Persönlich gemerkte Domains (Session; Mitglied entscheidet selbst). */
function linkSessionTrustedDomains(): array
{
    $list = $_SESSION['trusted_link_domains'] ?? [];
    return is_array($list) ? array_values(array_filter(array_map('strval', $list))) : [];
}
function linkRememberTrustedDomain(string $host): void
{
    $host = linkNormalizeDomain($host);
    if (!linkIsValidDomain($host) || linkDomainBlocked($host)) return;
    $list = linkSessionTrustedDomains();
    if (!in_array($host, $list, true)) $list[] = $host;
    $_SESSION['trusted_link_domains'] = array_slice($list, -50);
    // Eingeloggt zusätzlich dauerhaft pro Mitglied speichern (falls Tabelle da).
    try {
        if (function_exists('currentMember')) {
            $me = currentMember();
            if ($me !== null) {
                getPDO()->prepare('INSERT IGNORE INTO {member_link_trust} (member_id, domain) VALUES (:m, :d)')
                    ->execute([':m' => (int) $me['id'], ':d' => $host]);
            }
        }
    } catch (Throwable $ex) { /* Session reicht als Fallback */ }
}
function linkIsPersonallyTrusted(string $host): bool
{
    foreach (linkSessionTrustedDomains() as $entry) {
        if (linkDomainMatches($host, $entry)) return true;
    }
    try {
        if (function_exists('currentMember')) {
            $me = currentMember();
            if ($me !== null) {
                $stmt = getPDO()->prepare('SELECT domain FROM {member_link_trust} WHERE member_id = :m');
                $stmt->execute([':m' => (int) $me['id']]);
                foreach ($stmt->fetchAll() as $row) {
                    if (linkDomainMatches($host, (string) $row['domain'])) return true;
                }
            }
        }
    } catch (Throwable $ex) { /* Tabelle fehlt noch */ }
    return false;
}

/** Braucht diese URL die Warnseite? */
function linkNeedsWarning(string $url): bool
{
    $norm = linkNormalizeExternalUrl($url);
    if ($norm === '' || !linkWarningEnabled()) return false;
    $host = linkHostFromUrl($norm);
    if (linkIsOwnDomain($host) || linkDomainBlocked($host)) return false;
    if (linkIsPersonallyTrusted($host)) return false;
    if (linkTrustedSkipEnabled() && linkIsTrustedDomain($host)) return false;
    return true;
}

function linkWarningSecret(): string
{
    $secret = setting('external_link_warning_secret', '');
    if (strlen($secret) < 32) {
        $secret = bin2hex(random_bytes(32));
        try { setSetting('external_link_warning_secret', $secret); } catch (Throwable $ex) {}
    }
    return $secret;
}
function linkBase64UrlEncode(string $data): string { return rtrim(strtr(base64_encode($data), '+/', '-_'), '='); }
function linkBase64UrlDecode(string $data): string
{
    $pad = strlen($data) % 4;
    if ($pad) $data .= str_repeat('=', 4 - $pad);
    $out = base64_decode(strtr($data, '-_', '+/'), true);
    return $out === false ? '' : $out;
}

/** Signiertes Token für link.php (HMAC, Ablauf 2 Std.). $meta z. B.
 *  Partner-Klick: ['partner_id'=>…, 'partner_field'=>…]. */
function linkWarningToken(string $url, array $meta = []): string
{
    $norm = linkNormalizeExternalUrl($url);
    if ($norm === '') return '';
    $payload = linkBase64UrlEncode((string) json_encode(['u' => $norm, 'exp' => time() + 7200, 'm' => $meta]));
    return $payload . '.' . hash_hmac('sha256', $payload, linkWarningSecret());
}

/** Token prüfen → ['url'=>…, 'meta'=>…] oder null (falsch/abgelaufen/blockiert). */
function linkWarningVerifyToken(string $token): ?array
{
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) return null;
    [$payload, $sig] = $parts;
    if (!hash_equals(hash_hmac('sha256', $payload, linkWarningSecret()), $sig)) return null;
    $data = json_decode(linkBase64UrlDecode($payload), true);
    if (!is_array($data) || (int) ($data['exp'] ?? 0) < time()) return null;
    $url = linkNormalizeExternalUrl((string) ($data['u'] ?? ''));
    if ($url === '' || linkDomainBlocked(linkHostFromUrl($url))) return null;
    return ['url' => $url, 'meta' => is_array($data['m'] ?? null) ? $data['m'] : []];
}

/** href für einen externen Link: Warnseite oder direkt; '' = blockiert/ungültig. */
function linkExternalHref(string $url, array $meta = []): string
{
    $norm = linkNormalizeExternalUrl($url);
    if ($norm === '' || linkDomainBlocked(linkHostFromUrl($norm))) return '';
    if (linkNeedsWarning($norm)) {
        $token = linkWarningToken($norm, $meta);
        return $token !== '' ? 'link.php?t=' . rawurlencode($token) : $norm;
    }
    return $norm;
}

/** Ein URL-Treffer → Anchor-HTML (oder blockierter Span). $display = Rohtext. */
function linkAnchorHtml(string $display): string
{
    $norm = linkNormalizeExternalUrl($display);
    if ($norm === '') return e($display);
    $host = linkHostFromUrl($norm);
    if (linkDomainBlocked($host)) {
        return '<span class="blocked-link" title="Dieser Link ist aus Sicherheitsgründen blockiert">' . e($display) . '</span>';
    }
    $href = linkExternalHref($norm);
    $own = linkIsOwnDomain($host);
    return '<a class="external-link" href="' . e($href) . '"'
        . ($own ? '' : ' target="_blank" rel="noopener noreferrer"')
        . ' title="' . e($own ? $norm : 'Externer Link: ' . $host) . '">' . e($display) . '</a>';
}

/** URL-Muster für Linkify (http/https, www., bare Domain mit bekannter TLD). */
function linkUrlPattern(): string
{
    return '#(?<![\w@])(?:https?://[^\s<>"\']+|www\.[^\s<>"\']+|(?:[a-z0-9-]+\.)+(?:com|de|net|org|io|gg|tv|me|co|info|app|dev|xyz|online|site|live|stream|at|ch|eu|uk|us)(?:/[^\s<>"\']*)?)#i';
}

/** Treffer von Satzzeichen am Ende befreien → [url, rest]. */
function linkTrimUrlTail(string $url): array
{
    $rest = '';
    while ($url !== '' && preg_match('/[.,;:!?]$/', $url)) { $rest = substr($url, -1) . $rest; $url = substr($url, 0, -1); }
    while (str_ends_with($url, ')') && substr_count($url, '(') < substr_count($url, ')')) { $rest = ')' . $rest; $url = substr($url, 0, -1); }
    while (str_ends_with($url, ']') && substr_count($url, '[') < substr_count($url, ']')) { $rest = ']' . $rest; $url = substr($url, 0, -1); }
    return [$url, $rest];
}

/**
 * Rohtext sicher linkifizieren: URLs klickbar (externe über Warnseite),
 * Rest escaped. Optional Platzhalter-Modus für Wall/Forum:
 * Rückgabe dann [htmlMitPlatzhaltern, map] — Aufrufer ersetzt am Ende,
 * damit Hashtag-/Mention-Regex nie in Anchors hineingreift.
 */
function linkifyPlainText(string $text, bool $placeholders = false): string|array
{
    $map = [];
    $html = preg_replace_callback(linkUrlPattern(), static function (array $m) use (&$map, $placeholders): string {
        [$url, $rest] = linkTrimUrlTail((string) $m[0]);
        if ($url === '' || linkNormalizeExternalUrl($url) === '') return e((string) $m[0]);
        $anchor = linkAnchorHtml($url);
        if ($placeholders) {
            $key = '%%EXTLINK' . count($map) . '%%';
            $map[$key] = $anchor;
            return $key . e($rest);
        }
        return $anchor . e($rest);
    }, $text) ?? e($text);
    // Nicht-URL-Teile escapen: Callback hat nur URLs ersetzt; Rest ist roh.
    // Deshalb segmentweise: Platzhalter/Anchors schützen, Rest escapen.
    if ($placeholders) {
        $parts = preg_split('/(%%EXTLINK\d+%%)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $html = implode('', array_map(static fn(string $part): string => isset($map[$part]) ? $part : e($part), $parts));
        return [$html, $map];
    }
    // Ohne Platzhalter: erneut mit Schutz der erzeugten Anchors escapen.
    $anchors = [];
    $protected = preg_replace_callback('/<a class="external-link".*?<\/a>|<span class="blocked-link".*?<\/span>/s',
        static function (array $m) use (&$anchors): string {
            $key = "\x00LINK" . count($anchors) . "\x00";
            $anchors[$key] = $m[0];
            return $key;
        }, $html) ?? $html;
    $html = e($protected);
    foreach ($anchors as $key => $anchor) $html = str_replace(e($key), $anchor, $html);
    return $html;
}

/** Fertiges HTML linkifizieren (Forum): Textknoten außerhalb von
 *  a/code/pre; Platzhalter-Rückgabe wie linkifyPlainText. */
function linkifyHtmlText(string $html): array
{
    $map = [];
    $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $skip = 0;
    foreach ($parts as $i => $part) {
        if (str_starts_with($part, '<')) {
            if (preg_match('#^<(a|code|pre)[\s>]#i', $part)) $skip++;
            if (preg_match('#^</(a|code|pre)>#i', $part)) $skip = max(0, $skip - 1);
            continue;
        }
        if ($skip > 0 || trim($part) === '') continue;
        $raw = html_entity_decode($part, ENT_QUOTES, 'UTF-8');
        [$linked, $subMap] = linkifyPlainText($raw, true);
        foreach ($subMap as $key => $anchor) {
            $newKey = '%%EXTLINK' . count($map) . '%%';
            $linked = str_replace($key, $newKey, $linked);
            $map[$newKey] = $anchor;
        }
        $parts[$i] = $linked;
    }
    return [implode('', $parts), $map];
}
