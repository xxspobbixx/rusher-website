<?php
// Hilfsfunktionen: Escaping, CSRF, Slug, Datum, Einstellungen, Datenabfragen.
declare(strict_types=1);

require_once __DIR__ . '/db.php';

// Polyfill, falls die PHP-Erweiterung mbstring fehlt (XAMPP hat sie
// normalerweise; auf Minimal-Installationen fehlt sie). Verhindert
// Fatals bei mb_strlen()/mb_substr() in UTF-8-Texten.
if (!function_exists('mb_strlen')) {
    function mb_strlen(?string $string, ?string $encoding = null): int
    {
        return strlen((string) $string);
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(?string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        return $length === null ? substr((string) $string, $start) : substr((string) $string, $start, $length);
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(?string $string, ?string $encoding = null): string
    {
        return strtolower((string) $string);
    }
}
if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(?string $string, ?string $encoding = null): string
    {
        return strtoupper((string) $string);
    }
}

/** HTML-Escaping für alle Ausgaben. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** v4: URL zu einer statischen Datei, mit BASE_URL/ASSET_URL + ?v=6 (Cache-Busting). */
function asset(string $path): string
{
    $base = defined('ASSET_URL') ? (string) ASSET_URL : '';
    return rtrim($base, '/') . '/' . ltrim($path, '/') . '?v=' . ASSET_VERSION;
}

/** v4: interne Seiten-URL ab der Seiten-Wurzel (z. B. url('login.php')). */
function url(string $path): string
{
    $base = defined('BASE_URL') ? (string) BASE_URL : '';
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

/** v4: Einstellung als bool (Settings-Tabelle, '1' = an). */
function settingBool(string $key, bool $default = false): bool
{
    return setting($key, $default ? '1' : '0') === '1';
}

/**
 * v8.0.1: Shoutbox aktiv? Standard AUS — es gibt nur noch zwei Chat-
 * Systeme (Chat-Leiste + Chat-Seite chat.php, synchron über dieselbe
 * API/Tabellen). Die Shoutbox (Seite + Kanäle in der Leiste + Menüpunkt)
 * lässt sich unter Admin → System → Einstellungen wieder einschalten;
 * ihre Daten bleiben in jedem Fall erhalten.
 */
function shoutboxEnabled(): bool
{
    return setting('shoutbox_enabled', '0') === '1';
}

/** Einstellung aus der DB lesen, mit Fallback.
 * v6.6: Der Cache liegt in $GLOBALS (statt static), damit setSetting()
 * ihn nach einem Schreibzugriff sofort aktualisieren kann — sonst würde
 * z. B. der Wartungsmodus erst nach dem nächsten Seitenaufruf greifen. */
function setting(string $key, string $default = ''): string
{
    if (!isset($GLOBALS['__r2510_settings_cache']) || !is_array($GLOBALS['__r2510_settings_cache'])) {
        $GLOBALS['__r2510_settings_cache'] = [];
        try {
            $stmt = getPDO()->query('SELECT `key`, `value` FROM {settings}');
            foreach ($stmt->fetchAll() as $row) {
                $GLOBALS['__r2510_settings_cache'][$row['key']] = (string) $row['value'];
            }
        } catch (Throwable $ex) {
            $GLOBALS['__r2510_settings_cache'] = [];
        }
    }
    return $GLOBALS['__r2510_settings_cache'][$key] ?? $default;
}

/** v6.6: Einstellung in der DB speichern UND den setting()-Cache sofort
 * aktualisieren, damit der neue Wert im selben Request gilt. */
function setSetting(string $key, string $value): void
{
    getPDO()->prepare('INSERT INTO {settings} (`key`, `value`) VALUES (:k, :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
        ->execute([':k' => $key, ':v' => $value]);
    if (isset($GLOBALS['__r2510_settings_cache']) && is_array($GLOBALS['__r2510_settings_cache'])) {
        $GLOBALS['__r2510_settings_cache'][$key] = $value;
    }
}

/** CSRF-Token erzeugen / lesen. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** PHP-Byte-Limit lesbar (z. B. "64M" -> Bytes; 0/-1 = unbegrenzt). */
function phpIniBytes(string $key): int
{
    $v = trim((string) ini_get($key));
    if ($v === '' || $v === '-1' || $v === '0') {
        return PHP_INT_MAX;
    }
    $num = (float) $v;
    return (int) match (strtoupper(substr($v, -1))) {
        'G' => $num * 1024 * 1024 * 1024,
        'M' => $num * 1024 * 1024,
        'K' => $num * 1024,
        default => $num,
    };
}

/** Effektives Upload-Limit des Servers in Bytes (kleinstes von
 *  upload_max_filesize und post_max_size). */
function serverUploadLimitBytes(): int
{
    return min(phpIniBytes('upload_max_filesize'), phpIniBytes('post_max_size'));
}

/** v7.9.2: War der POST-Body größer als post_max_size? Dann verwirft
 *  PHP $_POST und $_FILES komplett — früher sah das aus wie ein
 *  CSRF-Fehler („Ungültiges CSRF-Token.“) bzw. stilles Neuladen. */
function postBodyTooLarge(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && $_POST === [] && $_FILES === []
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

/** CSRF-Token prüfen. Bricht bei Fehler mit 403 ab. */
function csrf_check(): void
{
    if (postBodyTooLarge()) {
        http_response_code(413);
        exit('Die hochgeladene Datei ist zu groß für den Server. Das PHP-Limit post_max_size steht aktuell auf '
            . (string) ini_get('post_max_size') . ' (upload_max_filesize: ' . (string) ini_get('upload_max_filesize') . '). '
            . 'Bitte eine kleinere Datei wählen oder im Hosting post_max_size und upload_max_filesize erhöhen '
            . '(bei nginx zusätzlich client_max_body_size). Danach die Seite neu laden und erneut versuchen.');
    }
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $sent)) {
        http_response_code(403);
        exit('Ungültiges CSRF-Token.');
    }
}

/** URL-freundlichen Slug erzeugen. */
function slugify(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'eintrag';
}

/** Datum deutsch formatieren, z. B. 09.12.2026. */
function formatDate(?string $date): string
{
    if (!$date) {
        return '';
    }
    $ts = strtotime($date);
    return $ts === false ? '' : date('d.m.Y', $ts);
}

/** v7.1: Deutsches Datum + Uhrzeit, z. B. "10.12.2026, 03:06"
    (ohne Sekunden, kein ISO-Format) — für Chat, Shoutbox, Benachrichtigungen. */
function formatDateTime(?string $date): string
{
    if (!$date) {
        return '';
    }
    $ts = strtotime($date);
    return $ts === false ? '' : date('d.m.Y, H:i', $ts);
}

/** Sichtbare Projekte aus der DB, optional nach Kategorie gefiltert. */
function getProjects(?string $category = null): array
{
    $pdo = getPDO();
    if ($category !== null && $category !== '') {
        $stmt = $pdo->prepare('SELECT * FROM {projects} WHERE visible = 1 AND category = :cat ORDER BY sort_order ASC, id DESC');
        $stmt->execute([':cat' => $category]);
    } else {
        $stmt = $pdo->query('SELECT * FROM {projects} WHERE visible = 1 ORDER BY sort_order ASC, id DESC');
    }
    return $stmt->fetchAll();
}

/** Alle Projekt-Kategorien (für Filter). */
function getProjectCategories(): array
{
    $stmt = getPDO()->query("SELECT DISTINCT category FROM {projects} WHERE visible = 1 AND category <> '' ORDER BY category ASC");
    return array_column($stmt->fetchAll(), 'category');
}

/** Sichtbare News-Beiträge aus der DB. */
function getNewsPosts(int $limit = 20): array
{
    $stmt = getPDO()->prepare('SELECT * FROM {news_posts} WHERE visible = 1 ORDER BY published_at DESC, id DESC LIMIT :lim');
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Sichtbare Links aus der DB, optional nach Gruppe (z. B. social, stream). */
function getLinks(?string $group = null): array
{
    $pdo = getPDO();
    if ($group !== null && $group !== '') {
        $stmt = $pdo->prepare('SELECT * FROM {links} WHERE visible = 1 AND `group` = :grp ORDER BY sort_order ASC, id ASC');
        $stmt->execute([':grp' => $group]);
    } else {
        $stmt = $pdo->query('SELECT * FROM {links} WHERE visible = 1 ORDER BY sort_order ASC, id ASC');
    }
    return $stmt->fetchAll();
}

/** Aktive RSS-Feeds aus der DB. */
function getRssFeeds(): array
{
    $stmt = getPDO()->query('SELECT * FROM {rss_feeds} WHERE active = 1 ORDER BY sort_order ASC, id ASC');
    return $stmt->fetchAll();
}

/**
 * RSS-/Atom-Feed laden (SimpleXML), mit 30-Minuten-Datei-Cache.
 * Gibt ein Array mit ['title','link','date','excerpt','source'] zurück,
 * oder [] wenn der Feed nicht erreichbar / leer ist.
 */
function fetchFeedItems(array $feed, int $maxItems = 5): array
{
    $cacheDir = __DIR__ . '/../cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/feed_' . (int) $feed['id'] . '.json';
    if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < 1800) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $items = [];
    try {
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'user_agent' => 'rusher2510-website/1.0']]);
        $raw = @file_get_contents($feed['url'], false, $ctx);
        if ($raw === false || $raw === '') {
            return [];
        }
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NOCDATA);
        if ($xml === false) {
            return [];
        }
        $entries = [];
        if (isset($xml->channel->item)) {
            $entries = $xml->channel->item; // RSS
        } elseif (isset($xml->entry)) {
            $entries = $xml->entry; // Atom
        }
        $count = 0;
        foreach ($entries as $entry) {
            if ($count >= $maxItems) {
                break;
            }
            $title = (string) ($entry->title ?? '');
            $link = '';
            if (isset($entry->link)) {
                $link = (string) ($entry->link['href'] ?? $entry->link);
            }
            $date = (string) ($entry->pubDate ?? $entry->updated ?? $entry->published ?? '');
            $desc = (string) ($entry->description ?? $entry->summary ?? '');
            $desc = trim(strip_tags($desc));
            if (mb_strlen($desc) > 180) {
                $desc = mb_substr($desc, 0, 177) . '…';
            }
            if ($title === '' || $link === '') {
                continue;
            }
            $items[] = [
                'title'   => $title,
                'link'    => $link,
                'date'    => $date,
                'excerpt' => $desc,
                'source'  => (string) $feed['title'],
            ];
            $count++;
        }
    } catch (Throwable $ex) {
        return [];
    }

    if ($items !== []) {
        @file_put_contents($cacheFile, json_encode($items, JSON_UNESCAPED_UNICODE));
    }
    return $items;
}

/** Sichtbare Artikel, optional nach Kategorie, neueste zuerst. */
function getArticles(int $limit = 20, ?string $category = null): array
{
    $pdo = getPDO();
    if ($category !== null && $category !== '') {
        $stmt = $pdo->prepare('SELECT * FROM {articles} WHERE visible = 1 AND category = :cat ORDER BY published_at DESC, id DESC LIMIT :lim');
        $stmt->bindValue(':cat', $category);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM {articles} WHERE visible = 1 ORDER BY published_at DESC, id DESC LIMIT :lim');
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Ein sichtbarer Artikel per Slug. */
function getArticleBySlug(string $slug): ?array
{
    $stmt = getPDO()->prepare('SELECT * FROM {articles} WHERE visible = 1 AND slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Alle Artikel-Kategorien. */
function getArticleCategories(): array
{
    $stmt = getPDO()->query("SELECT DISTINCT category FROM {articles} WHERE visible = 1 AND category <> '' ORDER BY category ASC");
    return array_column($stmt->fetchAll(), 'category');
}

/** Sichtbare Quizfragen in Reihenfolge (für ein Spiel: max. $limit). */
function getQuizQuestions(int $limit = 10): array
{
    $stmt = getPDO()->prepare('SELECT * FROM {quiz_questions} WHERE visible = 1 ORDER BY sort_order ASC, id ASC LIMIT :lim');
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Sichtbare Squad-Mitglieder in Reihenfolge. */
function getSquadMembers(): array
{
    $stmt = getPDO()->query('SELECT * FROM {squad_members} WHERE visible = 1 ORDER BY sort_order ASC, id ASC');
    return $stmt->fetchAll();
}

/** Freigegebene Gästebuch-Einträge, neueste zuerst. */
function getApprovedGuestbook(int $limit = 50, int $viewerId = 0): array
{
    // v6.8: Shadow-Ban — Einträge shadow-gebannter Autoren sieht nur der
    // Autor selbst (Gäste-Einträge, m.id NULL, bleiben sichtbar).
    $stmt = getPDO()->prepare('SELECT g.*, m.username, m.group_id, m.role, m.status, m.verified FROM {guestbook} g LEFT JOIN {members} m ON m.id = g.member_id WHERE g.approved = 1 AND (m.id IS NULL OR ' . shadowBanWhere('m') . ') ORDER BY g.created_at DESC, g.id DESC LIMIT :lim');
    $stmt->bindValue(':sb_me', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Sichtbare FAQ-Einträge in Reihenfolge. */
function getFaq(): array
{
    $stmt = getPDO()->query('SELECT * FROM {faq} WHERE visible = 1 ORDER BY sort_order ASC, id ASC');
    return $stmt->fetchAll();
}

/** Sichtbare Events ab heute, nach Datum. */
function getEvents(bool $upcomingOnly = true): array
{
    $pdo = getPDO();
    if ($upcomingOnly) {
        $stmt = $pdo->prepare("SELECT * FROM {events} WHERE visible = 1 AND event_date >= CURDATE() ORDER BY event_date ASC, id ASC");
        $stmt->execute();
    } else {
        $stmt = $pdo->query('SELECT * FROM {events} WHERE visible = 1 ORDER BY event_date ASC, id ASC');
    }
    return $stmt->fetchAll();
}

/** Nächstes anstehendes Event (oder null). */
function getNextEvent(): ?array
{
    $events = getEvents(true);
    return $events[0] ?? null;
}

/** Ein sichtbares Event per ID. */
function getEventById(int $id): ?array
{
    $stmt = getPDO()->prepare('SELECT * FROM {events} WHERE visible = 1 AND id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Sichtbare Stories für die Startseiten-Leiste. */
function getStories(int $limit = 8): array
{
    $stmt = getPDO()->prepare('SELECT * FROM {stories} WHERE visible = 1 ORDER BY sort_order ASC, id DESC LIMIT :lim');
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Einfache Volltextsuche über Projekte, Artikel und FAQ (LIKE, je max. 10 Treffer). */
function searchAll(string $q): array
{
    $q = trim($q);
    if ($q === '') {
        return [];
    }
    $like = '%' . $q . '%';
    $pdo = getPDO();
    $results = [];
    $stmt = $pdo->prepare('SELECT id, title, description AS text FROM {projects} WHERE visible = 1 AND (title LIKE :q1 OR description LIKE :q2 OR tags LIKE :q3) ORDER BY id DESC LIMIT 10');
    $stmt->execute([':q1' => $like, ':q2' => $like, ':q3' => $like]);
    foreach ($stmt->fetchAll() as $r) {
        $results[] = ['type' => 'Projekt', 'title' => $r['title'], 'text' => $r['text'], 'url' => 'projekte.php'];
    }
    $stmt = $pdo->prepare('SELECT slug, title, excerpt AS text FROM {articles} WHERE visible = 1 AND (title LIKE :q1 OR excerpt LIKE :q2 OR content LIKE :q3) ORDER BY published_at DESC LIMIT 10');
    $stmt->execute([':q1' => $like, ':q2' => $like, ':q3' => $like]);
    foreach ($stmt->fetchAll() as $r) {
        $results[] = ['type' => 'Artikel', 'title' => $r['title'], 'text' => $r['text'], 'url' => 'artikel-detail.php?slug=' . urlencode((string) $r['slug'])];
    }
    $stmt = $pdo->prepare('SELECT id, question AS title, answer AS text FROM {faq} WHERE visible = 1 AND (question LIKE :q1 OR answer LIKE :q2) ORDER BY sort_order ASC LIMIT 10');
    $stmt->execute([':q1' => $like, ':q2' => $like]);
    foreach ($stmt->fetchAll() as $r) {
        $results[] = ['type' => 'FAQ', 'title' => $r['title'], 'text' => $r['text'], 'url' => 'faq.php'];
    }
    return $results;
}

/** Anzahl aktiver Newsletter-Abonnenten. */
function countNewsletterSubscribers(): int
{
    return (int) getPDO()->query('SELECT COUNT(*) FROM {newsletter_subscribers} WHERE active = 1')->fetchColumn();
}

/* ---- v3: Mitglieder ---- */

/** Neueste öffentliche, aktive Mitglieder (Startseiten-Widget). */
function getNewestMembers(int $limit = 4): array
{
    // v4: nur Mitglieder, die für eingeloggte Mitglieder sichtbar sind
    // (profile_visibility = 'members', is_public = 1). Aufruf nur nach Login.
    $stmt = getPDO()->prepare("SELECT * FROM {members} WHERE status = 'active' AND is_public = 1 AND (profile_visibility IS NULL OR profile_visibility = 'members') ORDER BY created_at DESC, id DESC LIMIT :lim");
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Mitglieder-Statistiken für Dashboard / Startseite. */
function getMemberStats(): array
{
    $pdo = getPDO();
    return [
        'total'   => (int) $pdo->query("SELECT COUNT(*) FROM {members}")->fetchColumn(),
        'active'  => (int) $pdo->query("SELECT COUNT(*) FROM {members} WHERE status = 'active'")->fetchColumn(),
        'banned'  => (int) $pdo->query("SELECT COUNT(*) FROM {members} WHERE status = 'banned'")->fetchColumn(),
        'new_week' => (int) $pdo->query('SELECT COUNT(*) FROM {members} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn(),
        'online'  => (int) $pdo->query("SELECT COUNT(*) FROM {members} WHERE status = 'active' AND (invisible_mode IS NULL OR invisible_mode = 0) AND last_activity >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)")->fetchColumn(),
    ];
}

/** Anzahl Gästebuch-Einträge eines Mitglieds (über member_id). */
function countGuestbookByMember(int $memberId): int
{
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {guestbook} WHERE member_id = :id');
    $stmt->execute([':id' => $memberId]);
    return (int) $stmt->fetchColumn();
}

/** Hat ein Mitglied einen Artikel / ein Projekt gemerkt? */
function isFavorite(int $memberId, string $type, int $itemId): bool
{
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {member_favorites} WHERE member_id = :m AND item_type = :t AND item_id = :i');
    $stmt->execute([':m' => $memberId, ':t' => $type, ':i' => $itemId]);
    return (int) $stmt->fetchColumn() > 0;
}

/** Gemerkte Artikel/Projekte eines Mitglieds mit Titel + Link. */
function getMemberFavorites(int $memberId): array
{
    $pdo = getPDO();
    $out = [];
    $stmt = $pdo->prepare("SELECT f.item_id, f.created_at, a.title, a.slug FROM {member_favorites} f JOIN {articles} a ON a.id = f.item_id WHERE f.member_id = :m AND f.item_type = 'artikel' ORDER BY f.created_at DESC");
    $stmt->execute([':m' => $memberId]);
    foreach ($stmt->fetchAll() as $r) {
        $out[] = ['type' => 'Artikel', 'title' => $r['title'], 'url' => 'artikel-detail.php?slug=' . urlencode((string) $r['slug']), 'since' => $r['created_at'], 'item_type' => 'artikel', 'item_id' => (int) $r['item_id']];
    }
    $stmt = $pdo->prepare("SELECT f.item_id, f.created_at, p.title FROM {member_favorites} f JOIN {projects} p ON p.id = f.item_id WHERE f.member_id = :m AND f.item_type = 'projekt' ORDER BY f.created_at DESC");
    $stmt->execute([':m' => $memberId]);
    foreach ($stmt->fetchAll() as $r) {
        $out[] = ['type' => 'Projekt', 'title' => $r['title'], 'url' => 'projekte.php', 'since' => $r['created_at'], 'item_type' => 'projekt', 'item_id' => (int) $r['item_id']];
    }
    return $out;
}

/* ---- v4: Community-Statistiken (nur Zahlen, keine Namen für Gäste) ---- */

/** Beiträge heute: freigegebene Gästebuch-Einträge von heute. */
function countPostsToday(): int
{
    try {
        return (int) getPDO()->query('SELECT COUNT(*) FROM {guestbook} WHERE approved = 1 AND DATE(created_at) = CURDATE()')->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Zahlen für die Startseite: Mitglieder gesamt, Beiträge heute, jetzt online, Top-Punkte (Zahl). */
function getCommunityStats(): array
{
    $stats = getMemberStats();
    $top = 0;
    try {
        $top = (int) getPDO()->query('SELECT COALESCE(MAX(points), 0) FROM {members} WHERE status = \'active\'')->fetchColumn();
    } catch (Throwable $ex) {
        $top = 0;
    }
    return [
        'members_total' => $stats['total'],
        'members_active' => $stats['active'],
        'online' => $stats['online'],
        'posts_today' => countPostsToday(),
        'top_points' => $top,
    ];
}

/** Top-Punkte-Liste — nur für eingeloggte Mitglieder aufrufbar. */
function getTopMembers(int $limit = 10): array
{
    $stmt = getPDO()->prepare("SELECT id, username, display_name, profile_title, points, role, profile_visibility, is_public FROM {members} WHERE status = 'active' AND is_public = 1 AND (profile_visibility IS NULL OR profile_visibility <> 'private') ORDER BY points DESC, created_at ASC LIMIT :lim");
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Punkte vergeben + Log (Aktion nur einmalig je Schlüssel, z. B. Quiz-Runde). */
function awardPoints(int $memberId, string $action, int $points, string $refKey = ''): bool
{
    if ($memberId <= 0 || $points === 0) {
        return false;
    }
    $pdo = getPDO();
    // v6.8: Konfetti bei Levelaufstieg — Level vorher merken, nachher
    // vergleichen (nur wenn das Feature an ist).
    $levelBefore = 0;
    try {
        $cur = $pdo->prepare('SELECT points FROM {members} WHERE id = :m LIMIT 1');
        $cur->execute([':m' => $memberId]);
        $levelBefore = function_exists('memberLevel') ? memberLevel((int) ($cur->fetchColumn() ?: 0)) : 0;
    } catch (Throwable $ex) {
    }
    try {
        if ($refKey !== '') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM {points_log} WHERE member_id = :m AND ref_key = :r');
            $stmt->execute([':m' => $memberId, ':r' => $refKey]);
            if ((int) $stmt->fetchColumn() > 0) {
                return false; // schon vergeben
            }
        }
        $pdo->prepare('UPDATE {members} SET points = points + :p WHERE id = :m')->execute([':p' => $points, ':m' => $memberId]);
        $pdo->prepare('INSERT INTO {points_log} (member_id, action, points, ref_key) VALUES (:m, :a, :p, :r)')->execute([
            ':m' => $memberId, ':a' => $action, ':p' => $points, ':r' => $refKey,
        ]);
        // v6.8: Levelaufstieg? Dann Konfetti-Flag für den nächsten Seitenaufruf.
        if ($levelBefore > 0 && function_exists('memberLevel') && function_exists('featureEnabled') && featureEnabled('konfetti')) {
            $newPoints = (int) $pdo->query('SELECT points FROM {members} WHERE id = ' . (int) $memberId)->fetchColumn();
            if (memberLevel($newPoints) > $levelBefore) {
                $_SESSION['r2510_level_up'] = memberLevel($newPoints);
            }
        }
        return true;
    } catch (Throwable $ex) {
        return false; // Punkte dürfen nie eine Seite brechen (Tabelle fehlt o. ä.)
    }
}

/** Aktive Squad-Suche-Einträge (nicht abgelaufen), neueste zuerst. */
function getSquadSearchEntries(): array
{
    $stmt = getPDO()->query("SELECT s.*, m.username, m.display_name, m.profile_title FROM {squad_search} s JOIN {members} m ON m.id = s.member_id WHERE s.expires_at > NOW() AND m.status = 'active' ORDER BY s.created_at DESC");
    return $stmt->fetchAll();
}

// v6.5: Punkte-Level, Ankündigungen, private Nachrichten, „Was ist neu".
// (Am Ende, damit setting()/getPDO() schon definiert sind.)
require_once __DIR__ . '/points.php';
require_once __DIR__ . '/announcements.php';
require_once __DIR__ . '/messages.php';
require_once __DIR__ . '/neuigkeiten.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/features.php';
require_once __DIR__ . '/plugins.php';
require_once __DIR__ . '/integrationen.php';
// v7.3: Autoload-Dateien aktiver hochgeladener Integrationen laden
// (nur PHP, nur innerhalb des Seiten-Roots — Fehler dort brechen nichts).
loadActiveIntegrationAutoloads();
// v7.3: plugin.php aktiver Plugins laden (nur Funktions-Definitionen).
loadActivePlugins();
