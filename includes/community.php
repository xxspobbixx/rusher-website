<?php
// v5: Community-Helfer — Wall, Feedback-Board, Profil-AMA, Profilbesucher,
// Clips-Feed. Alles nur für eingeloggte Mitglieder (Privatsphäre wie v4:
// Gäste sehen weder Namen noch Inhalte — die Seiten selbst verlangen Login).
declare(strict_types=1);

require_once __DIR__ . '/member_auth.php';
require_once __DIR__ . '/profile_settings.php';
require_once __DIR__ . '/link_security.php';

/* ---------- Hashtags ---------- */

/** #Tags aus einem Text ziehen (Kleinbuchstaben, ohne #). */
function wallExtractTags(string $text): array
{
    preg_match_all('/#([\p{L}\p{N}_-]{2,50})/u', $text, $m);
    $tags = [];
    foreach ($m[1] ?? [] as $t) {
        $tags[mb_strtolower($t, 'UTF-8')] = true;
    }
    return array_keys($tags);
}

/** Text escapen + #Tags als Links auf wall.php?tag=… (und Zeilenumbrüche). */
function wallFormatContent(string $text): string
{
    // v9.3.1: URLs klickbar, externe über Warnseite (Platzhalter, damit
    // Hashtag-/Spoiler-Regex nie in Anchors greift).
    [$linked, $linkMap] = linkifyPlainText($text, true);
    $html = nl2br($linked);
    // v7.0: Spoiler-Syntax ||text|| — Text erst nach Klick sichtbar.
    $html = preg_replace_callback(
        '/\|\|(.+?)\|\|/s',
        static fn(array $m): string => '<span class="spoiler" onclick="this.classList.toggle(&quot;spoiler-open&quot;)" title="Spoiler — klicken zum Anzeigen">' . $m[1] . '</span>',
        $html
    ) ?? $html;
    $html = preg_replace_callback(
        '/#([\p{L}\p{N}_-]{2,50})/u',
        static fn(array $m): string => '<a class="hashtag" href="wall.php?tag=' . urlencode(mb_strtolower($m[1], 'UTF-8')) . '">#' . e($m[1]) . '</a>',
        $html
    ) ?? $html;
    foreach ($linkMap as $key => $anchor) $html = str_replace($key, $anchor, $html);
    return $html;
}

/* ---------- v7.8: Wall-Redesign (Trends, Anpinnen, Online-Punkt) ---------- */

/** Existiert eine Spalte in wall_posts? (halb aktualisierte DBs ohne
 *  Migration dürfen nicht mit SQL-Fehler abbrechen — wie v70ColumnExists,
 *  aber ohne gamification.php-Abhängigkeit.) */
function wallPostColumnExists(string $column): bool
{
    static $cache = [];
    if (array_key_exists($column, $cache)) {
        return $cache[$column];
    }
    try {
        $realTable = (defined('DB_PREFIX') ? (string) DB_PREFIX : '') . 'wall_posts';
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
        $stmt->execute([':t' => $realTable, ':c' => $column]);
        $cache[$column] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $cache[$column] = false;
    }
    return $cache[$column];
}

/** v7.8: Beitrag anpinnen/loslösen (nur Moderator/Admin — Prüfung macht
 *  die aufrufende Seite). Gibt false zurück, wenn die Spalte noch fehlt
 *  (Migration v7.8 nicht gelaufen) oder der Beitrag nicht existiert. */
function setWallPostPinned(int $postId, bool $pinned): bool
{
    if (!wallPostColumnExists('is_pinned')) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('UPDATE {wall_posts} SET is_pinned = :pin WHERE id = :id');
        $stmt->execute([':pin' => $pinned ? 1 : 0, ':id' => $postId]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** v7.8: Trend-Hashtags der Wall — echte Zählung aus sichtbaren Beiträgen
 *  der letzten 30 Tage (jeder Beitrag zählt je Hashtag einmal), keine
 *  erfundenen Werte. Rückgabe: Liste ['tag' => …, 'count' => …],
 *  absteigend nach Anzahl. Nur für die Mitglieder-Wall gedacht. */
function wallTrendingHashtags(int $limit = 8): array
{
    $limit = max(1, min(20, $limit));
    $counts = [];
    try {
        $rows = getPDO()->query(
            "SELECT p.content FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id"
            . " WHERE p.status = 'visible' AND m.status = 'active'"
            . " AND p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
            . " AND p.content LIKE '%#%' ORDER BY p.created_at DESC LIMIT 500"
        )->fetchAll();
        foreach ($rows as $row) {
            foreach (wallExtractTags((string) $row['content']) as $tag) {
                $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            }
        }
    } catch (Throwable $ex) {
        return [];
    }
    arsort($counts);
    $out = [];
    foreach (array_slice($counts, 0, $limit, true) as $tag => $count) {
        $out[] = ['tag' => $tag, 'count' => $count];
    }
    return $out;
}

/** Bild-URL für die Wall prüfen: leer oder http(s) + Bild-Endung (kein Upload). */
function isValidWallImageUrl(string $url): bool
{
    return isValidAvatarUrl($url);
}

/* ---------- v6.3: Wall-Videos (nur Embeds, kein Upload) ---------- */

/**
 * Video-URL in einen sicheren Embed umwandeln — oder null, wenn die URL
 * nicht von einer erlaubten Domain kommt. Es wird NIE Nutzer-HTML oder
 * eine beliebige iframe-URL übernommen: Erlaubt sind nur YouTube
 * (youtube.com, youtu.be, youtube-nocookie.com), Twitch-Clips/Videos
 * (clips.twitch.tv, twitch.tv), Vimeo (vimeo.com) und Kick
 * (kick.com, player.kick.com; Live-Kanal, Video/VOD und Clip). Kanal
 * und ID werden streng geprüft ([A-Za-z0-9_-], Kick-Clip ggf. clip_…).
 * Rückgabe: ['src', 'title', 'provider'] oder null.
 */
function wallVideoEmbed(string $url): ?array
{
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
        return null;
    }
    $host = mb_strtolower((string) ($parts['host'] ?? ''), 'UTF-8');
    $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    $path = trim((string) ($parts['path'] ?? ''), '/');
    $segments = $path === '' ? [] : explode('/', $path);

    // YouTube: watch?v=, shorts/, live/, embed/, youtu.be/<id>
    if (in_array($host, ['youtube.com', 'youtu.be', 'youtube-nocookie.com'], true)) {
        $id = '';
        if ($host === 'youtu.be') {
            $id = (string) ($segments[0] ?? '');
        } elseif (($segments[0] ?? '') === 'watch') {
            parse_str((string) ($parts['query'] ?? ''), $q);
            $id = (string) ($q['v'] ?? '');
        } elseif (in_array($segments[0] ?? '', ['shorts', 'live', 'embed'], true)) {
            $id = (string) ($segments[1] ?? '');
        }
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $id) !== 1) {
            return null;
        }
        return ['src' => 'https://www.youtube-nocookie.com/embed/' . $id, 'title' => 'YouTube-Video', 'provider' => 'youtube'];
    }

    // Twitch-Clip: clips.twitch.tv/<slug> oder twitch.tv/<kanal>/clip/<slug>;
    // Twitch-Video: twitch.tv/videos/<id> (braucht parent = eigene Domain).
    $parent = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $parent = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $parent) ?? '';
    if ($host === 'clips.twitch.tv') {
        $slug = (string) ($segments[0] ?? '');
        if (preg_match('/^[A-Za-z0-9_-]+$/', $slug) !== 1) {
            return null;
        }
        $src = 'https://clips.twitch.tv/embed?clip=' . rawurlencode($slug) . '&autoplay=false';
        if ($parent !== '') {
            $src .= '&parent=' . rawurlencode($parent);
        }
        return ['src' => $src, 'title' => 'Twitch-Clip', 'provider' => 'twitch'];
    }
    if ($host === 'twitch.tv') {
        if (($segments[1] ?? '') === 'clip' && preg_match('/^[A-Za-z0-9_-]+$/', (string) ($segments[2] ?? '')) === 1) {
            $src = 'https://clips.twitch.tv/embed?clip=' . rawurlencode((string) $segments[2]) . '&autoplay=false';
            if ($parent !== '') {
                $src .= '&parent=' . rawurlencode($parent);
            }
            return ['src' => $src, 'title' => 'Twitch-Clip', 'provider' => 'twitch'];
        }
        if (($segments[0] ?? '') === 'videos' && preg_match('/^[0-9]+$/', (string) ($segments[1] ?? '')) === 1) {
            $src = 'https://player.twitch.tv/?video=' . (string) $segments[1] . '&autoplay=false';
            if ($parent !== '') {
                $src .= '&parent=' . rawurlencode($parent);
            }
            return ['src' => $src, 'title' => 'Twitch-Video', 'provider' => 'twitch'];
        }
        return null;
    }

    // Kick (v9.2.2, direkt im Kern): Live-Kanal kick.com/<kanal> bzw.
    // player.kick.com/<kanal>, Video kick.com/video/<id> bzw.
    // kick.com/<kanal>/videos/<id> bzw. player.kick.com/video/<id>,
    // Clip kick.com/<kanal>/clips/<id> bzw. kick.com/clips/<id> bzw.
    // kick.com/<kanal>?clip=<id>. Player immer player.kick.com, nie
    // Nutzer-HTML. Hinweis: Kick dokumentiert offiziell den Live-Player;
    // Video-/Clip-Pfade werden auf denselben Player-Host abgebildet.
    if (in_array($host, ['kick.com', 'player.kick.com'], true)) {
        $kickChannel = static fn(string $v): bool => preg_match('/^[A-Za-z0-9_-]{2,50}$/', $v) === 1
            && !in_array(mb_strtolower($v, 'UTF-8'), ['video', 'videos', 'clips', 'clip', 'categories', 'category', 'browse', 'search', 'login', 'signup', 'register', 'settings', 'dashboard', 'popout', 'api', 'terms', 'privacy', 'about', 'help', 'support', 'following', 'subscriptions', 'wallet', 'affiliate', 'partner', 'stream', 'live'], true);
        $kickId = static fn(string $v): bool => preg_match('/^(?:clip_)?[A-Za-z0-9_-]{4,100}$/', $v) === 1;
        parse_str((string) ($parts['query'] ?? ''), $kickQuery);
        $clipQuery = (string) ($kickQuery['clip'] ?? '');

        if ($host === 'kick.com' && $clipQuery !== '' && $kickChannel((string) ($segments[0] ?? '')) && $kickId($clipQuery) && count($segments) === 1) {
            return ['src' => 'https://player.kick.com/clips/' . rawurlencode($clipQuery), 'title' => 'Kick-Clip', 'provider' => 'kick'];
        }
        if (($segments[0] ?? '') === 'video' && count($segments) === 2 && $kickId((string) $segments[1])) {
            return ['src' => 'https://player.kick.com/video/' . rawurlencode((string) $segments[1]), 'title' => 'Kick-Video', 'provider' => 'kick'];
        }
        if ($host === 'kick.com' && count($segments) === 3 && $kickChannel((string) $segments[0])
            && in_array($segments[1], ['videos', 'video'], true) && $kickId((string) $segments[2])) {
            return ['src' => 'https://player.kick.com/video/' . rawurlencode((string) $segments[2]), 'title' => 'Kick-Video', 'provider' => 'kick'];
        }
        if (count($segments) === 2 && ($segments[0] ?? '') === 'clips' && $kickId((string) $segments[1])) {
            return ['src' => 'https://player.kick.com/clips/' . rawurlencode((string) $segments[1]), 'title' => 'Kick-Clip', 'provider' => 'kick'];
        }
        if ($host === 'kick.com' && count($segments) === 3 && $kickChannel((string) $segments[0])
            && in_array($segments[1], ['clips', 'clip'], true) && $kickId((string) $segments[2])) {
            return ['src' => 'https://player.kick.com/clips/' . rawurlencode((string) $segments[2]), 'title' => 'Kick-Clip', 'provider' => 'kick'];
        }
        if (count($segments) === 1 && $kickChannel((string) $segments[0])) {
            return ['src' => 'https://player.kick.com/' . rawurlencode((string) $segments[0]), 'title' => 'Kick-Livestream', 'provider' => 'kick'];
        }
        return null;
    }

    // Vimeo: vimeo.com/<id> oder player.vimeo.com/video/<id>
    if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true)) {
        $id = $host === 'player.vimeo.com' ? (string) ($segments[1] ?? '') : (string) end($segments);
        if ($id === '' || preg_match('/^[0-9]+$/', $id) !== 1) {
            return null;
        }
        return ['src' => 'https://player.vimeo.com/video/' . $id, 'title' => 'Vimeo-Video', 'provider' => 'vimeo'];
    }

    return null;
}

/** Ist die Video-URL erlaubt (leer = kein Video, auch ok)? */
function isValidWallVideoUrl(string $url): bool
{
    return $url === '' || wallVideoEmbed($url) !== null;
}

/** Sicheres Embed-HTML für eine Wall-Video-URL ('' wenn keine/ungültig). */
function wallVideoHtml(string $url): string
{
    $embed = wallVideoEmbed($url);
    if ($embed === null) {
        return '';
    }
    return '<div class="wall-video"><iframe src="' . e($embed['src']) . '" title="' . e($embed['title']) . '" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
}

/** Darf $viewer Wall/Feedback/Clips moderieren? (Mitglieder-Rolle moderator/admin oder Panel-Admin.) */
function isCommunityModerator(): bool
{
    return isMemberModerator() || isPanelAdmin();
}

/** Darf $viewer diesen Wall-Beitrag löschen? (eigener Beitrag oder Moderator/Admin.) */
function canDeleteWallPost(array $post, ?array $viewer): bool
{
    if ($viewer === null) {
        return false;
    }
    // v6.3: Berechtigungssystem — eigene Beiträge: wall_delete_own,
    // fremde: wall_delete_other (Mod/Admin). Panel-Admin darf immer.
    if ((int) $post['member_id'] === (int) $viewer['id']) {
        return memberCan($viewer, 'wall_delete_own');
    }
    return memberCan($viewer, 'wall_delete_other') || isPanelAdmin();
}

/* ---------- Wall ---------- */

/**
 * Wall-Beiträge laden (sichtbar + Autor aktiv), mit Like-/Repost-Zählern
 * und ob $viewerId gelikt/gerepostet hat. $opts: 'tag', 'member_id',
 * 'limit', 'offset', 'include_hidden' (Admin-Moderation).
 * Privatsphäre: Beiträge von Mitgliedern, deren Profil der Betrachter
 * nicht sehen darf (privat / nur Freunde / blockiert), werden ausgeblendet.
 */
function getWallPosts(int $viewerId, array $opts = []): array
{
    $pdo = getPDO();
    $limit = max(1, min(50, (int) ($opts['limit'] ?? 15)));
    $offset = max(0, (int) ($opts['offset'] ?? 0));
    $tag = trim((string) ($opts['tag'] ?? ''));
    $memberId = (int) ($opts['member_id'] ?? 0);
    $includeHidden = (bool) ($opts['include_hidden'] ?? false);

    $where = ["m.status = 'active'"];
    $params = [':me' => $viewerId];
    if (!$includeHidden) {
        $where[] = "p.status = 'visible'";
    }
    // Sichtbarkeit des Autors für den Betrachter (wie Profil-Sichtbarkeit).
    $where[] = "(m.id = :me OR (m.is_public = 1 AND (m.profile_visibility IS NULL OR m.profile_visibility = 'members'))"
        . " OR (m.profile_visibility = 'friends' AND EXISTS (SELECT 1 FROM {friends} f WHERE f.status = 'accepted' AND ((f.requester_id = :me2 AND f.addressee_id = m.id) OR (f.requester_id = m.id AND f.addressee_id = :me3)))))";
    $where[] = "NOT EXISTS (SELECT 1 FROM {blocks} b WHERE (b.blocker_id = :me4 AND b.blocked_id = m.id) OR (b.blocker_id = m.id AND b.blocked_id = :me5))";
    if ($tag !== '') {
        // Tag nur als ganzes Wort: #tag gefolgt von Nicht-Tag-Zeichen oder Ende.
        $where[] = 'p.content REGEXP :tagre';
        $params[':tagre'] = '#' . preg_quote($tag, '/') . '([^A-Za-z0-9_-]|$)';
    }
    if ($memberId > 0) {
        $where[] = 'p.member_id = :mid';
        $params[':mid'] = $memberId;
    }
    // v6.8: Shadow-Ban — Beiträge shadow-gebannter Autoren sieht nur der Autor.
    $where[] = shadowBanWhere('m');
    // v7.8: Angepinnte Beiträge zuerst (nur wenn die Spalte schon da ist —
    // halb aktualisierte DB ohne Migration sortiert wie bisher).
    $pinOrder = wallPostColumnExists('is_pinned') ? 'p.is_pinned DESC, ' : '';
    $sql = 'SELECT p.*, m.username, m.display_name, m.avatar_url, m.role, m.group_id, m.is_public, m.profile_visibility, m.points, m.verified, m.last_activity, m.invisible_mode,'
        . ' (SELECT COUNT(*) FROM {wall_likes} l WHERE l.post_id = p.id) AS like_count,'
        . ' (SELECT COUNT(*) FROM {wall_reposts} r WHERE r.post_id = p.id) AS repost_count,'
        . ' EXISTS (SELECT 1 FROM {wall_likes} l2 WHERE l2.post_id = p.id AND l2.member_id = :me6) AS liked_by_me,'
        . ' EXISTS (SELECT 1 FROM {wall_reposts} r2 WHERE r2.post_id = p.id AND r2.member_id = :me7) AS reposted_by_me'
        . ' FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id'
        . ' WHERE ' . implode(' AND ', $where)
        . ' ORDER BY ' . $pinOrder . 'p.created_at DESC, p.id DESC LIMIT :lim OFFSET :off';
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':sb_me', $viewerId, PDO::PARAM_INT);
    foreach ([':me2', ':me3', ':me4', ':me5', ':me6', ':me7'] as $alias) {
        $stmt->bindValue($alias, $viewerId, PDO::PARAM_INT);
    }
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $posts = $stmt->fetchAll();
    $viewerRow=['id'=>$viewerId,'status'=>'active'];
    $posts=array_values(array_filter($posts,function($p)use($viewerId,$viewerRow){$author=['id'=>(int)$p['member_id'],'status'=>'active'];return !isMutedBy($viewerId,(int)$p['member_id']) && audienceAllows($viewerRow,$author,(string)($p['audience']??'members')) && privacyAllows($viewerRow,$author,'privacy_posts');}));
    // Original-Beitrag für Reposts nachladen (Inhalt + Autor).
    $origIds = [];
    foreach ($posts as $p) {
        if (!empty($p['repost_of'])) {
            $origIds[(int) $p['repost_of']] = true;
        }
    }
    $originals = [];
    if ($origIds !== []) {
        $in = implode(',', array_map('intval', array_keys($origIds)));
        foreach ($pdo->query("SELECT p.*, m.username, m.display_name, m.points, m.verified FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id WHERE p.id IN ($in) AND p.status='visible' AND m.status='active'")->fetchAll() as $o) {
            if (canViewWallPostRow($viewerRow,$o)) $originals[(int) $o['id']] = $o;
        }
    }
    foreach ($posts as &$p) {
        $p['original'] = !empty($p['repost_of']) ? ($originals[(int) $p['repost_of']] ?? null) : null;
        $p['comment_count'] = 0;
    }
    unset($p);
    // v6.3: Kommentar-Zähler (eigene Abfrage, damit die Wall auch auf einer
    // alten DB ohne wall_comments-Tabelle läuft).
    if ($posts !== []) {
        try {
            $ids = implode(',', array_map(static fn(array $p): int => (int) $p['id'], $posts));
            foreach ($pdo->query("SELECT post_id, COUNT(*) AS c FROM {wall_comments} WHERE post_id IN ($ids) GROUP BY post_id")->fetchAll() as $row) {
                foreach ($posts as &$p) {
                    if ((int) $p['id'] === (int) $row['post_id']) {
                        $p['comment_count'] = (int) $row['c'];
                    }
                }
            }
            unset($p);
        } catch (Throwable $ex) {
            // Tabelle fehlt → Zähler bleiben 0.
        }
    }
    return $posts;
}

/** Anzahl Wall-Beiträge für die gleiche Filterung wie getWallPosts(). */
function countWallPosts(int $viewerId, array $opts = []): int
{
    $pdo = getPDO();
    $tag = trim((string) ($opts['tag'] ?? ''));
    $memberId = (int) ($opts['member_id'] ?? 0);
    $where = ["m.status = 'active'", "p.status = 'visible'", shadowBanWhere('m')];
    $params = [':me' => $viewerId];
    $where[] = "(m.id = :me OR (m.is_public = 1 AND (m.profile_visibility IS NULL OR m.profile_visibility = 'members'))"
        . " OR (m.profile_visibility = 'friends' AND EXISTS (SELECT 1 FROM {friends} f WHERE f.status = 'accepted' AND ((f.requester_id = :me2 AND f.addressee_id = m.id) OR (f.requester_id = m.id AND f.addressee_id = :me3)))))";
    $where[] = "NOT EXISTS (SELECT 1 FROM {blocks} b WHERE (b.blocker_id = :me4 AND b.blocked_id = m.id) OR (b.blocker_id = m.id AND b.blocked_id = :me5))";
    if ($tag !== '') {
        $where[] = 'p.content REGEXP :tagre';
        $params[':tagre'] = '#' . preg_quote($tag, '/') . '([^A-Za-z0-9_-]|$)';
    }
    if ($memberId > 0) {
        $where[] = 'p.member_id = :mid';
        $params[':mid'] = $memberId;
    }
    $params[':me2'] = $viewerId;
    $params[':me3'] = $viewerId;
    $params[':me4'] = $viewerId;
    $params[':me5'] = $viewerId;
    $params[':sb_me'] = $viewerId;
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id WHERE ' . implode(' AND ', $where));
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/** Einen Wall-Beitrag reposten (einmal je Mitglied). Legt wall_reposts-Eintrag
 *  + eigenen Feed-Eintrag (repost_of) an. Gibt false zurück, wenn schon gerepostet. */
function repostWallPost(int $postId, int $memberId): bool
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM {wall_posts} WHERE id = :id AND status = \'visible\' LIMIT 1');
    $stmt->execute([':id' => $postId]);
    $orig=$stmt->fetch(); if ($orig === false || !canViewWallPostRow(['id'=>$memberId,'status'=>'active'],$orig)) {
        return false;
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO {wall_reposts} (post_id, member_id) VALUES (:p, :m)')->execute([':p' => $postId, ':m' => $memberId]);
        $pdo->prepare('INSERT INTO {wall_posts} (member_id, content, repost_of) VALUES (:m, \'\', :p)')->execute([':m' => $memberId, ':p' => $postId]);
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return false; // schon gerepostet (UNIQUE) oder anderer Fehler
    }
}

/** Eigenen Repost zurücknehmen: wall_reposts-Eintrag + Feed-Eintrag löschen. */
function unrepostWallPost(int $postId, int $memberId): void
{
    $pdo = getPDO();
    $pdo->prepare('DELETE FROM {wall_reposts} WHERE post_id = :p AND member_id = :m')->execute([':p' => $postId, ':m' => $memberId]);
    $pdo->prepare('DELETE FROM {wall_posts} WHERE repost_of = :p AND member_id = :m')->execute([':p' => $postId, ':m' => $memberId]);
}

/* ---------- v6.3: Wall-Kommentare ---------- */
// Reihenfolge: älteste zuerst (Gesprächsverlauf von oben nach unten).

/** Kommentare eines Wall-Beitrags laden (Autor aktiv, mit Like-Zähler). */
function getWallComments(int $postId, int $viewerId): array
{
    try {
        // v6.8: Shadow-Ban auch bei Kommentaren (Autor sieht eigene weiterhin).
        $stmt = getPDO()->prepare('SELECT c.*, m.username, m.display_name, m.avatar_url, m.role, m.group_id, m.points, m.verified,'
            . ' (SELECT COUNT(*) FROM {wall_comment_likes} cl WHERE cl.comment_id = c.id) AS like_count,'
            . ' EXISTS (SELECT 1 FROM {wall_comment_likes} cl2 WHERE cl2.comment_id = c.id AND cl2.member_id = :me) AS liked_by_me'
            . ' FROM {wall_comments} c JOIN {members} m ON m.id = c.member_id'
            . " WHERE c.post_id = :p AND m.status = 'active' AND " . shadowBanWhere('m') . ' ORDER BY c.created_at ASC, c.id ASC');
        $ps=getPDO()->prepare('SELECT * FROM {wall_posts} WHERE id=:p LIMIT 1');$ps->execute([':p'=>$postId]);$post=$ps->fetch();if(!$post||!canViewWallPostRow(['id'=>$viewerId,'status'=>'active'],$post))return [];
        $stmt->execute([':p' => $postId, ':me' => $viewerId, ':sb_me' => $viewerId]);
        return privacyFilterRows(['id'=>$viewerId,'status'=>'active'],$stmt->fetchAll(),'member_id','privacy_posts');
    } catch (Throwable $ex) {
        return [];
    }
}

/** Darf $viewer diesen Kommentar löschen (eigener / fremder)? */
function canDeleteWallComment(array $comment, ?array $viewer): bool
{
    if ($viewer === null) {
        return false;
    }
    if ((int) $comment['member_id'] === (int) $viewer['id']) {
        return true;
    }
    return memberCan($viewer, 'wall_comment_delete') || isPanelAdmin();
}

/** Hochgeladenes Wall-Bild löschen (Datei + DB-Eintrag bleibt der Beitrag). */
function deleteWallImageFile(string $path): void
{
    if ($path === '' || str_contains($path, '..')) {
        return;
    }
    $full = __DIR__ . '/../' . ltrim($path, '/');
    if (is_file($full) && str_starts_with(realpath($full) ?: '', realpath(__DIR__ . '/../uploads/wall') ?: '')) {
        @unlink($full);
    }
}

/** Einen Wall-Beitrag komplett löschen (inkl. Likes, Reposts, Kommentare, Bild-Datei). */
function deleteWallPostCompletely(int $postId): void
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT image_path FROM {wall_posts} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $postId]);
    $row = $stmt->fetch();
    if ($row !== false && !empty($row['image_path'])) {
        deleteWallImageFile((string) $row['image_path']);
    }
    $pdo->prepare('DELETE FROM {wall_comment_likes} WHERE comment_id IN (SELECT id FROM {wall_comments} WHERE post_id = :id)')->execute([':id' => $postId]);
    $pdo->prepare('DELETE FROM {wall_comments} WHERE post_id = :id')->execute([':id' => $postId]);
    $pdo->prepare('DELETE FROM {wall_likes} WHERE post_id = :id')->execute([':id' => $postId]);
    // v7.0: Reaktionen + gemerkte Beiträge zum Beitrag mitlöschen.
    try {
        $pdo->prepare('DELETE FROM {wall_reactions} WHERE post_id = :id')->execute([':id' => $postId]);
        $pdo->prepare('DELETE FROM {wall_saved} WHERE post_id = :id')->execute([':id' => $postId]);
    } catch (Throwable $ex) {
    }
    $pdo->prepare('DELETE FROM {wall_reposts} WHERE post_id = :id')->execute([':id' => $postId]);
    // v10.3.0: Wall-Umfrage zum Beitrag mitlöschen.
    try {
        $pdo->prepare('DELETE FROM {wall_poll_votes} WHERE poll_id IN (SELECT id FROM {wall_polls} WHERE post_id = :id)')->execute([':id' => $postId]);
        $pdo->prepare('DELETE FROM {wall_poll_options} WHERE poll_id IN (SELECT id FROM {wall_polls} WHERE post_id = :id)')->execute([':id' => $postId]);
        $pdo->prepare('DELETE FROM {wall_polls} WHERE post_id = :id')->execute([':id' => $postId]);
    } catch (Throwable $ex) {}
    $pdo->prepare('DELETE FROM {wall_posts} WHERE id = :id')->execute([':id' => $postId]);
}

/* ---------- v6.3: Profil-Galerie (live aus Wall-Beiträgen abgeleitet) ---------- */
// Keine eigene Tabelle, kein eigener Upload: Alle Wall-Beiträge des Mitglieds
// mit hochgeladenem Bild (image_path) oder Bild-URL (image_url). Gelöschte
// oder ausgeblendete Beiträge verschwinden automatisch aus der Galerie.
// Bild-URLs werden nur gezeigt, wenn sie nach der aktuellen Link-Sicherheit
// erlaubt sind (Blockliste/Allowliste, ohne Log-Eintrag beim Anzeigen).
// Reihenfolge: neueste zuerst.

/** Ist eine Bild-URL nach der Link-Sicherheit anzeigbar (ohne zu loggen)? */
function galleryImageUrlAllowed(string $url): bool
{
    if (!isValidWallImageUrl($url)) {
        return false;
    }
    $host = linkHostFromUrl($url);
    if ($host === '') {
        return false;
    }
    if (linkGetMode() === 'allow') {
        foreach (linkGetDomains('allow') as $d) {
            if (linkDomainMatches($host, $d)) {
                return true;
            }
        }
        return false;
    }
    foreach (linkGetDomains('block') as $d) {
        if (linkDomainMatches($host, $d)) {
            return false;
        }
    }
    return true;
}

/** Galerie-Bilder eines Mitglieds (sichtbare Beiträge, neueste zuerst). */
function getProfileGallery(int $memberId, int $limit = 30, int $viewerId = 0): array
{
    // v6.8: Shadow-Ban — die Galerie eines shadow-gebannten Mitglieds sieht
    // nur das Mitglied selbst (andere sehen keine Galerie).
    if ($viewerId !== $memberId && shadowBanColumnExists()) {
        try {
            $sb = getPDO()->prepare('SELECT shadow_banned FROM {members} WHERE id = :m LIMIT 1');
            $sb->execute([':m' => $memberId]);
            if ((int) ($sb->fetchColumn() ?: 0) === 1) {
                return [];
            }
        } catch (Throwable $ex) {
        }
    }
    $limit = max(1, min(100, $limit));
    try {
        $stmt = getPDO()->prepare("SELECT p.id, p.content, p.image_url, p.image_path, p.video_url, p.created_at FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id WHERE p.member_id = :m AND p.status = 'visible' AND m.status = 'active' AND (p.image_path <> '' OR p.image_url <> '') ORDER BY p.created_at DESC, p.id DESC LIMIT :lim");
        $stmt->bindValue(':m', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
    $out = [];
    foreach ($rows as $r) {
        $src = '';
        if (!empty($r['image_path'])) {
            $src = (string) $r['image_path'];
        } elseif (!empty($r['image_url']) && galleryImageUrlAllowed((string) $r['image_url'])) {
            $src = (string) $r['image_url'];
        }
        if ($src === '') {
            continue;
        }
        $r['gallery_src'] = $src;
        $out[] = $r;
    }
    return $out;
}
// Nur JPG/PNG/GIF/WebP, max. 2 MB, zufälliger Dateiname, Ordner uploads/wall/.
// Sicherheit: MIME per getimagesize (nicht nur Endung), keine SVG/HTML/PHP,
// .htaccess im Ordner schaltet PHP ab und sperrt Skript-Endungen.

/**
 * Hochgeladenes Bild prüfen + speichern. Rückgabe: ['ok' => true, 'path' => 'uploads/wall/...']
 * oder ['ok' => false, 'error' => '...']. $file = $_FILES['wall_image'].
 */
function handleWallImageUpload(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Der Bild-Upload ist fehlgeschlagen.'];
    }
    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Das Bild darf höchstens 2 MB groß sein.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Der Bild-Upload ist fehlgeschlagen.'];
    }
    $info = @getimagesize($tmp);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if ($info === false || !isset($allowed[$info['mime']])) {
        return ['ok' => false, 'error' => 'Nur Bilder als JPG, PNG, GIF oder WebP sind erlaubt.'];
    }
    $dir = __DIR__ . '/../uploads/wall';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'error' => 'Der Upload-Ordner konnte nicht angelegt werden.'];
    }
    $name = 'wall_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$info['mime']];
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Das Bild konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/wall/' . $name];
}

/* ---------- Feedback-Board ---------- */

function feedbackStatusLabel(string $status): string
{
    return match ($status) {
        'in_progress' => 'In Arbeit',
        'done' => 'Umgesetzt',
        'declined' => 'Abgelehnt',
        default => 'Offen',
    };
}

function feedbackStatusClass(string $status): string
{
    return match ($status) {
        'in_progress' => 'status-progress',
        'done' => 'status-done',
        'declined' => 'status-declined',
        default => 'status-open',
    };
}

function getFeedbackPosts(int $viewerId, string $statusFilter = '', int $limit = 30): array
{
    $pdo = getPDO();
    $where = ["m.status = 'active'"];
    $params = [':me' => $viewerId];
    if (in_array($statusFilter, ['open', 'in_progress', 'done', 'declined'], true)) {
        $where[] = 'f.status = :st';
        $params[':st'] = $statusFilter;
    }
    // v7.4.1-Bugfix (Live-Audit 2026-12-10): SELECT f.* lieferte f.status,
    // danach überschrieb m.status ('active') denselben Array-Schlüssel —
    // jede Karte zeigte deshalb „Offen", obwohl der Zähler in feedback.php
    // (eigene Abfrage mit f.status) korrekt „In Arbeit: 1" zählte.
    // Darum: f.status als feedback_status aliasen, m.status als
    // member_status — feedback.php nutzt jetzt $r['feedback_status'].
    $stmt = $pdo->prepare('SELECT f.*, f.status AS feedback_status, m.username, m.display_name, m.group_id, m.role, m.status AS member_status,'
        . ' (SELECT COUNT(*) FROM {feedback_likes} l WHERE l.feedback_id = f.id) AS like_count,'
        . ' EXISTS (SELECT 1 FROM {feedback_likes} l2 WHERE l2.feedback_id = f.id AND l2.member_id = :me) AS liked_by_me'
        . ' FROM {feedback_posts} f JOIN {members} m ON m.id = f.member_id'
        . ' WHERE ' . implode(' AND ', $where)
        . ' ORDER BY f.created_at DESC, f.id DESC LIMIT :lim');
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/* ---------- Profil-AMA ---------- */

/** Fragen eines Profils laden (versteckte nur für den Inhaber/Moderator). */
function getProfileQuestions(int $profileId, bool $includeHidden = false): array
{
    $pdo = getPDO();
    $where = 'profile_member_id = :pid';
    $params = [':pid' => $profileId];
    if (!$includeHidden) {
        $where .= " AND status <> 'hidden'";
    }
    $stmt = $pdo->prepare('SELECT q.*, m.username AS asker_username, m.display_name AS asker_name'
        . ' FROM {profile_questions} q JOIN {members} m ON m.id = q.asker_member_id'
        . " WHERE $where ORDER BY q.created_at DESC, q.id DESC");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/* ---------- Profilbesucher ---------- */

/** Besuch erfassen (nicht für den eigenen Besuch, nicht für unsichtbare Besucher). */
function recordProfileVisit(int $profileId, ?array $visitor): void
{
    if ($visitor === null || (int) $visitor['id'] === $profileId) {
        return;
    }
    if ((bool) ($visitor['invisible_mode'] ?? false)) {
        return; // unsichtbare Mitglieder hinterlassen keine Spur
    }
    try {
        getPDO()->prepare('INSERT INTO {profile_visitors} (profile_member_id, visitor_member_id, visited_at) VALUES (:p, :v, NOW()) ON DUPLICATE KEY UPDATE visited_at = NOW()')
            ->execute([':p' => $profileId, ':v' => (int) $visitor['id']]);
    } catch (Throwable $ex) {
        // Besucher-Erfassung darf die Seite nie brechen.
    }
}

/** Letzte Besucher eines Profils (nur der Inhaber sieht die Liste). */
function getProfileVisitors(int $profileId, int $limit = 10): array
{
    $stmt = getPDO()->prepare('SELECT v.visited_at, m.username, m.display_name, m.avatar_url FROM {profile_visitors} v JOIN {members} m ON m.id = v.visitor_member_id WHERE v.profile_member_id = :p AND m.status = \'active\' ORDER BY v.visited_at DESC, v.id DESC LIMIT :lim');
    $stmt->bindValue(':p', $profileId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/* ---------- Clips-Feed ---------- */

/** Plattform aus einer Clip-URL raten (Twitch / YouTube / Kick / sonstige). */
function clipPlatformFromUrl(string $url): string
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (str_contains($host, 'twitch.tv')) {
        return 'Twitch';
    }
    if (str_contains($host, 'youtube.com') || str_contains($host, 'youtu.be')) {
        return 'YouTube';
    }
    if ($host === 'kick.com' || str_ends_with($host, '.kick.com')) {
        return 'Kick';
    }
    if (str_contains($host, 'tiktok.com')) {
        return 'TikTok';
    }
    return 'Clip';
}

function getClips(int $limit = 30): array
{
    $stmt = getPDO()->prepare('SELECT c.*, m.username, m.display_name FROM {clips} c JOIN {members} m ON m.id = c.member_id WHERE c.visible = 1 AND m.status = \'active\' ORDER BY c.created_at DESC, c.id DESC LIMIT :lim');
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/* ---------- v5: Wall-/Feedback-Zahlen fürs Admin-Dashboard ---------- */

function getWallStats(): array
{
    $pdo = getPDO();
    $out = ['posts_total' => 0, 'posts_today' => 0, 'feedback_open' => 0, 'questions_open' => 0, 'clips_total' => 0];
    try {
        $out['posts_total'] = (int) $pdo->query('SELECT COUNT(*) FROM {wall_posts} WHERE repost_of IS NULL')->fetchColumn();
        $out['posts_today'] = (int) $pdo->query('SELECT COUNT(*) FROM {wall_posts} WHERE DATE(created_at) = CURDATE()')->fetchColumn();
        $out['feedback_open'] = (int) $pdo->query("SELECT COUNT(*) FROM {feedback_posts} WHERE status = 'open'")->fetchColumn();
        $out['questions_open'] = (int) $pdo->query("SELECT COUNT(*) FROM {profile_questions} WHERE status = 'open'")->fetchColumn();
        $out['clips_total'] = (int) $pdo->query('SELECT COUNT(*) FROM {clips} WHERE visible = 1')->fetchColumn();
    } catch (Throwable $ex) {
        // Tabellen fehlen (Migration noch nicht gelaufen) → 0.
    }
    return $out;
}
