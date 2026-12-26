<?php
// v8.5.0: Startseiten-Redesign — Daten-Helfer für index.php.
// Prinzip: vorhandene Quellen wiederverwenden, nichts doppelt pflegen.
//  - Minecraft: Plugin „Spielserver-Status" (ssStatus()/ssConfig()), wenn
//    aktiv; sonst dessen gespeicherte Einstellungen bzw. der bekannte
//    Community-Server mc.viper.ipv64.net:25565 per Core-Abfrage
//    (Server List Ping, 1,5 s Timeout, 2 Min. Datei-Cache).
//  - Discord: Plugin „Discord-Widget" (dwWidgetData()), wenn aktiv;
//    sonst nur der Einladungs-Link aus den Einstellungen (discord_url).
//  - Twitch: Plugin „Twitch-Status" (twitchStatusLive()) — Banner nur,
//    wenn wirklich live; ohne Plugin/Zugangsdaten bleibt es versteckt.
//  - Wall/Top-5/Quests: bestehende Helfer (getWallPosts, v70WeeklyTop,
//    v70TodaysQuests, levelProgress).
// Gäste sehen nie Einrichtungs-/Fehlerhinweise: fehlt etwas, zeigen die
// Karten nur einen neutralen Offline-/Teaser-Zustand.
declare(strict_types=1);

require_once __DIR__ . '/member_auth.php';

/** Alle schaltbaren Startseiten-Bereiche (Admin → Einstellungen). */
function homeSectionKeys(): array
{
    return [
        'home_show_status'    => 'Status-Karten (Minecraft + Discord) oben',
        'home_show_hero'      => 'Hero („Hey, ich bin rusher2510.")',
        'home_show_twitch'    => 'Twitch-Live-Banner (nur wenn live)',
        'home_show_wall'      => 'Community-Wall-Vorschau (Mitglieder) / Teaser (Gäste)',
        'home_show_projects'  => 'Neueste Projekte',
        'home_show_articles'  => 'Neueste Artikel',
        'home_show_event'     => 'Nächstes Event mit Countdown',
        'home_show_community' => 'Community in Zahlen + Top 5 der Woche',
        'home_show_news'      => 'News („Was gibt’s Neues?")',
        'home_show_forum'     => 'Forum-Highlights (nur Mitglieder)',
        'home_show_shop'      => 'Punkte-Shop + Badges Teaser',
        'home_show_partners'  => 'Partner-Teaser',
        'home_show_kick'      => 'Kick-Karte (wenn Kick-URL gesetzt)',
    ];
}

/** Bereich auf der Startseite anzeigen? Standard: an ('1'). */
function homeSectionEnabled(string $key): bool
{
    return setting($key, '1') === '1';
}

/* ---------- Minecraft ---------- */

/** Host säubern (Hostname/IPv4/IPv6 ohne Schema/Pfad), '' wenn ungültig. */
function homeValidHost(string $host): string
{
    $host = trim($host);
    if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
        $host = substr($host, 1, -1);
    }
    if ($host === '' || strlen($host) > 253) {
        return '';
    }
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        return $host;
    }
    return preg_match('/^[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?)*$/', $host) === 1
        ? $host : '';
}

function homeMcVarInt(int $value): string
{
    $out = '';
    do {
        $byte = $value & 0x7F;
        $value >>= 7;
        if ($value !== 0) {
            $byte |= 0x80;
        }
        $out .= chr($byte);
    } while ($value !== 0);
    return $out;
}

/** @param resource $sock */
function homeMcReadVarInt($sock): ?int
{
    $value = 0;
    $shift = 0;
    for ($i = 0; $i < 5; $i++) {
        $byte = fread($sock, 1);
        if ($byte === false || $byte === '') {
            return null;
        }
        $b = ord($byte);
        $value |= ($b & 0x7F) << $shift;
        if (($b & 0x80) === 0) {
            return $value;
        }
        $shift += 7;
    }
    return null;
}

/** MOTD (String oder Chat-Komponente) als Klartext ohne Farb-Codes. */
function homeMcMotdText($description): string
{
    if (is_string($description)) {
        $text = $description;
    } elseif (is_array($description)) {
        $text = (string) ($description['text'] ?? '');
        foreach ((array) ($description['extra'] ?? []) as $part) {
            $text .= is_array($part) ? homeMcMotdText($part) : (string) $part;
        }
    } else {
        $text = '';
    }
    $text = (string) preg_replace('/§[0-9a-fk-or]/i', '', $text);
    return mb_substr(trim($text), 0, 160);
}

/**
 * Core-Abfrage (Server List Ping) mit Datei-Cache — nur als Fallback,
 * wenn das Spielserver-Status-Plugin nicht aktiv ist. Fehler = offline,
 * nie fatal, nie ein Hinweis für Gäste.
 */
function homeMinecraftPing(string $host, int $port): array
{
    $base = ['online' => false, 'players_online' => null, 'players_max' => null,
        'players' => [], 'version' => '', 'motd' => '', 'latency_ms' => null];
    $cacheDir = __DIR__ . '/../cache';
    $cacheFile = $cacheDir . '/home_minecraft_' . hash('sha256', $host . '|' . $port) . '.json';
    if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < 120) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            return array_merge($base, $cached);
        }
    }
    $result = $base;
    $started = microtime(true);
    try {
        $target = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            ? 'tcp://[' . $host . ']:' . $port
            : 'tcp://' . $host . ':' . $port;
        $sock = @stream_socket_client($target, $errno, $errstr, 1.5);
        if ($sock !== false) {
            stream_set_timeout($sock, 1, 500000);
            $handshake = homeMcVarInt(0) . homeMcVarInt(763)
                . homeMcVarInt(strlen($host)) . $host
                . pack('n', $port) . homeMcVarInt(1);
            fwrite($sock, homeMcVarInt(strlen($handshake)) . $handshake);
            fwrite($sock, homeMcVarInt(1) . homeMcVarInt(0));
            $length = homeMcReadVarInt($sock);
            if ($length !== null && $length > 0 && $length < 1048576) {
                $packetId = homeMcReadVarInt($sock);
                $jsonLength = homeMcReadVarInt($sock);
                if ($packetId === 0 && $jsonLength !== null && $jsonLength > 0) {
                    $json = '';
                    while (strlen($json) < $jsonLength && !feof($sock)) {
                        $chunk = fread($sock, min(8192, $jsonLength - strlen($json)));
                        if ($chunk === false || $chunk === '') {
                            break;
                        }
                        $json .= $chunk;
                    }
                    $data = json_decode($json, true);
                    if (is_array($data)) {
                        $result['online'] = true;
                        $result['players_online'] = isset($data['players']['online']) ? max(0, (int) $data['players']['online']) : null;
                        $result['players_max'] = isset($data['players']['max']) ? max(0, (int) $data['players']['max']) : null;
                        $result['version'] = mb_substr(trim((string) ($data['version']['name'] ?? '')), 0, 60);
                        $result['motd'] = homeMcMotdText($data['description'] ?? '');
                        foreach ((array) ($data['players']['sample'] ?? []) as $sample) {
                            $name = is_array($sample) ? trim((string) ($sample['name'] ?? '')) : '';
                            if ($name !== '') {
                                $result['players'][] = mb_substr($name, 0, 40);
                            }
                            if (count($result['players']) >= 12) {
                                break;
                            }
                        }
                        $result['latency_ms'] = (int) round((microtime(true) - $started) * 1000);
                    }
                }
            }
            fclose($sock);
        }
    } catch (Throwable $ex) {
        $result = $base;
    }
    if (is_dir($cacheDir) || @mkdir($cacheDir, 0755, true)) {
        @file_put_contents($cacheFile, (string) json_encode($result, JSON_UNESCAPED_UNICODE));
    }
    return $result;
}

/**
 * Minecraft-Status für die Startseiten-Karte oder null (Karte ausblenden,
 * z. B. wenn das Plugin Gäste ausgeschlossen hat).
 * Rückgabe: name, address, online, players_online/max, version,
 * latency_ms, motd, players[].
 */
function homeMinecraftStatus(bool $loggedIn): ?array
{
    try {
        // 1) Plugin aktiv: dessen Daten + Einstellungen sind die Quelle.
        if (function_exists('ssStatus') && function_exists('ssConfig') && function_exists('ssSetting')) {
            if (ssSetting('widget_on') !== '1') {
                return null; // Plugin-Widget bewusst aus → keine Karte.
            }
            if (!$loggedIn && ssSetting('guests') !== '1') {
                return null; // Gäste im Plugin ausgeschlossen.
            }
            $cfg = ssConfig();
            if (($cfg['host'] ?? '') === '' || (int) ($cfg['port'] ?? 0) <= 0) {
                // Kein Server eingetragen: neutraler Standard statt Hinweis.
                $cfg = ['name' => 'Minecraft-Server', 'host' => 'mc.viper.ipv64.net', 'port' => 25565];
                $status = homeMinecraftPing($cfg['host'], $cfg['port']);
            } else {
                $status = ssStatus();
            }
            return [
                'name' => trim((string) ($cfg['name'] ?? '')) !== '' ? (string) $cfg['name'] : 'Minecraft-Server',
                'address' => $cfg['host'] . ':' . (int) $cfg['port'],
                'online' => !empty($status['online']),
                'players_online' => $status['players_online'] ?? null,
                'players_max' => $status['players_max'] ?? null,
                'version' => (string) ($status['version'] ?? ''),
                'latency_ms' => $status['latency_ms'] ?? null,
                'motd' => (string) ($status['motd'] ?? ''),
                'players' => is_array($status['players'] ?? null) ? $status['players'] : [],
            ];
        }
        // 2) Plugin nicht aktiv: gespeicherte Plugin-Einstellungen nutzen,
        //    sonst der bekannte Community-Server.
        $host = homeValidHost(pluginSetting('spielserver-status', 'host'));
        $port = (int) pluginSetting('spielserver-status', 'port', '25565');
        $name = trim(pluginSetting('spielserver-status', 'server_name'));
        if ($host === '') {
            $host = 'mc.viper.ipv64.net';
            $port = 25565;
            $name = $name !== '' ? $name : 'Minecraft-Server';
        }
        if ($port < 1 || $port > 65535) {
            $port = 25565;
        }
        $status = homeMinecraftPing($host, $port);
        return [
            'name' => $name !== '' ? $name : 'Minecraft-Server',
            'address' => $host . ':' . $port,
            'online' => !empty($status['online']),
            'players_online' => $status['players_online'],
            'players_max' => $status['players_max'],
            'version' => (string) $status['version'],
            'latency_ms' => $status['latency_ms'],
            'motd' => (string) $status['motd'],
            'players' => $status['players'],
        ];
    } catch (Throwable $ex) {
        return ['name' => 'Minecraft-Server', 'address' => 'mc.viper.ipv64.net:25565',
            'online' => false, 'players_online' => null, 'players_max' => null,
            'version' => '', 'latency_ms' => null, 'motd' => '', 'players' => []];
    }
}

/* ---------- Discord ---------- */

/** Einladungs-Link prüfen (nur discord.gg / discord.com/invite). */
function homeValidInviteUrl(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $parts = parse_url($url);
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
        return '';
    }
    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = (string) ($parts['path'] ?? '');
    if ($host === 'discord.gg' && preg_match('#^/[A-Za-z0-9-]{2,32}$#', $path) === 1) {
        return $url;
    }
    if (($host === 'discord.com' || $host === 'discordapp.com')
        && preg_match('#^/invite/[A-Za-z0-9-]{2,32}$#', $path) === 1) {
        return $url;
    }
    return '';
}

/**
 * Discord-Status für die Startseiten-Karte oder null.
 * Rückgabe: name, online (Zahl|null), members[] (username/avatar_url),
 * invite. Ohne Plugin-Daten bleibt nur der Einladungs-Button — kein
 * Fehler-/Einrichtungstext für Gäste.
 */
function homeDiscordStatus(bool $loggedIn): ?array
{
    try {
        $invite = homeValidInviteUrl(setting('discord_url', 'https://discord.gg/fq32Umpqvn'));
        if (function_exists('dwWidgetData') && function_exists('dwSetting')) {
            if (dwSetting('widget_on') !== '1') {
                return null;
            }
            if (!$loggedIn && dwSetting('guests') !== '1') {
                return null;
            }
            $data = dwWidgetData();
            $pluginInvite = homeValidInviteUrl(dwSetting('invite_url'));
            if ($pluginInvite === '') {
                $pluginInvite = homeValidInviteUrl((string) ($data['instant_invite'] ?? ''));
            }
            if ($pluginInvite !== '') {
                $invite = $pluginInvite;
            }
            $members = [];
            if (!empty($data['ok']) && is_array($data['members'] ?? null)) {
                foreach (array_slice($data['members'], 0, 8) as $member) {
                    if (is_array($member) && trim((string) ($member['username'] ?? '')) !== '') {
                        $members[] = [
                            'username' => (string) $member['username'],
                            'avatar_url' => (string) ($member['avatar_url'] ?? ''),
                        ];
                    }
                }
            }
            return [
                'name' => trim((string) ($data['name'] ?? '')) !== '' ? (string) $data['name'] : 'Discord',
                'online' => !empty($data['ok']) && ($data['presence_count'] ?? null) !== null
                    ? (int) $data['presence_count'] : null,
                'members' => $members,
                'invite' => $invite,
            ];
        }
        return ['name' => 'Discord', 'online' => null, 'members' => [], 'invite' => $invite];
    } catch (Throwable $ex) {
        return ['name' => 'Discord', 'online' => null, 'members' => [],
            'invite' => homeValidInviteUrl(setting('discord_url', 'https://discord.gg/fq32Umpqvn'))];
    }
}

/* ---------- Twitch ---------- */

/**
 * Twitch-Live-Banner-Daten oder null (offline / nicht eingerichtet /
 * Plugin aus → Banner bleibt komplett versteckt).
 */
function homeStreamCard(): ?array
{
    // v9.0.0: Live-Karte oder nächster Termin mit Countdown.
    $live = homeTwitchLive();
    if ($live !== null) return ['live' => true, 'url' => $live['url'], 'channel' => $live['channel'], 'next' => null];
    require_once __DIR__ . '/v90.php';
    $next = v90NextStream();
    if ($next === null) return null;
    return ['live' => false, 'url' => $next['url'], 'channel' => '', 'next' => $next];
}
function homeTwitchLive(): ?array
{
    try {
        if (!function_exists('twitchStatusLive') || twitchStatusLive() !== true) {
            return null;
        }
        $channel = trim(pluginSetting('twitch-status', 'channel', 'Rusher2510_'));
        $url = $channel !== '' && preg_match('/^[A-Za-z0-9_]{2,30}$/', $channel) === 1
            ? 'https://www.twitch.tv/' . $channel
            : trim(setting('twitch_url', 'https://twitch.tv/rusher2510_'));
        if (preg_match('#^https://(www\.)?twitch\.tv/#', $url) !== 1) {
            return null;
        }
        return ['url' => $url, 'channel' => $channel];
    } catch (Throwable $ex) {
        return null;
    }
}

/* ---------- Wall-Vorschau (nur Mitglieder) ---------- */

/**
 * Neueste Wall-Beiträge für die Startseiten-Vorschau — NUR mit
 * eingeloggtem Mitglied aufrufen (Privatsphäre: Gäste bekommen einen
 * Teaser ohne Inhalte). Reichert Reaktionen + Clip-Vorschau an.
 */
function homeWallPreview(int $memberId, int $limit = 3): array
{
    if ($memberId <= 0) {
        return [];
    }
    try {
        require_once __DIR__ . '/community.php';
        $posts = getWallPosts($memberId, ['limit' => max(1, min(6, $limit))]);
        if ($posts === []) {
            return [];
        }
        $ids = implode(',', array_map(static fn(array $p): int => (int) $p['id'], $posts));
        $reactions = [];
        try {
            foreach (getPDO()->query("SELECT post_id, COUNT(*) AS c FROM {wall_reactions} WHERE post_id IN ($ids) GROUP BY post_id")->fetchAll() as $row) {
                $reactions[(int) $row['post_id']] = (int) $row['c'];
            }
        } catch (Throwable $ex) {
        }
        $clips = [];
        $clipIds = [];
        foreach ($posts as $p) {
            if (!empty($p['clip_id'])) {
                $clipIds[(int) $p['clip_id']] = true;
            }
        }
        if ($clipIds !== []) {
            try {
                $in = implode(',', array_map('intval', array_keys($clipIds)));
                foreach (getPDO()->query("SELECT id, title, cover_path, file_path FROM {clips} WHERE id IN ($in)")->fetchAll() as $row) {
                    $clips[(int) $row['id']] = $row;
                }
            } catch (Throwable $ex) {
            }
        }
        foreach ($posts as &$p) {
            $p['reaction_count'] = $reactions[(int) $p['id']] ?? 0;
            $p['hashtags'] = wallExtractTags((string) ($p['content'] ?? ''));
            $p['clip'] = !empty($p['clip_id']) ? ($clips[(int) $p['clip_id']] ?? null) : null;
        }
        unset($p);
        return $posts;
    } catch (Throwable $ex) {
        return [];
    }
}

/* ---------- Top 5 + eigene Gamification ---------- */

/** Top-Mitglieder der Woche (Punkte letzte 7 Tage) oder []. */
function homeTopWeek(int $limit = 5): array
{
    try {
        require_once __DIR__ . '/gamification.php';
        return v70WeeklyTop(max(1, min(10, $limit)));
    } catch (Throwable $ex) {
        return [];
    }
}

/**
 * Eigene Level/XP/Quest-Übersicht für das eingeloggte Mitglied.
 * Rückgabe: points, level, level_name, percent, points_to_next,
 * quests_done, quests_total.
 */
function homeGamificationSummary(array $member): array
{
    $points = (int) ($member['points'] ?? 0);
    $progress = levelProgress($points);
    $done = 0;
    $total = 0;
    try {
        require_once __DIR__ . '/gamification.php';
        $quests = v70TodaysQuests((int) $member['id']);
        $total = count($quests);
        $done = count(array_filter($quests, static fn(array $q): bool => !empty($q['done'])));
    } catch (Throwable $ex) {
    }
    return [
        'points' => $points,
        'level' => (int) $progress['level'],
        'level_name' => levelName((int) $progress['level']),
        'percent' => (int) $progress['percent'],
        'points_to_next' => (int) $progress['points_to_next'],
        'quests_done' => $done,
        'quests_total' => $total,
    ];
}


/* ---------- v9.3.0: Forum / Shop+Badges / Kick ---------- */

/** Forum-Highlights — NUR für Mitglieder aufrufen (Privatsphäre). */
function homeForumHighlights(int $limit = 4): array
{
    try {
        $stmt = getPDO()->prepare(
            'SELECT t.id, t.title, t.reply_count, t.is_pinned, t.is_featured, t.is_solved, t.last_post_at, '
            . 'c.name AS category_name, m.display_name, m.username '
            . 'FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id '
            . 'JOIN {members} m ON m.id = t.member_id '
            . "WHERE t.status <> 'hidden' AND t.is_archived = 0 AND t.deleted_at IS NULL AND c.visible = 1 "
            . 'ORDER BY t.is_featured DESC, t.is_pinned DESC, t.last_post_at DESC, t.id DESC LIMIT :lim'
        );
        $stmt->bindValue(':lim', max(1, min(8, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Shop-Highlights + Badge-Zahlen für den Startseiten-Teaser. */
function homeShopBadges(): array
{
    $out = ['items' => [], 'badges_total' => 0, 'badges' => []];
    try {
        $out['items'] = getPDO()->query(
            "SELECT name, price, rarity, icon, category FROM {shop_items} WHERE active = 1 "
            . "AND (limited_until IS NULL OR limited_until > NOW()) "
            . "ORDER BY featured DESC, FIELD(rarity,'legendary','epic','rare','common'), price DESC LIMIT 4"
        )->fetchAll();
    } catch (Throwable $ex) {
    }
    try {
        $out['badges_total'] = (int) getPDO()->query('SELECT COUNT(*) FROM {badges}')->fetchColumn();
        $out['badges'] = getPDO()->query(
            "SELECT name, icon, rarity FROM {badges} ORDER BY FIELD(rarity,'legendaer','episch','selten','gewoehnlich'), sort_order, id LIMIT 6"
        )->fetchAll();
    } catch (Throwable $ex) {
    }
    return $out;
}

/**
 * Kick-Karte: nur wenn Admin eine Kick-URL gesetzt hat (Einstellungen).
 * Kein Live-Status ohne API — ehrlich als Kanal-Karte, nie Setup-Text
 * für Gäste.
 */
function homeKickCard(): ?array
{
    $url = trim(setting('kick_url', ''));
    if ($url === '' || preg_match('#^https://(www\.)?kick\.com/([A-Za-z0-9_-]{2,50})/?$#', $url, $m) !== 1) {
        return null;
    }
    return ['url' => 'https://kick.com/' . $m[2], 'channel' => $m[2]];
}
