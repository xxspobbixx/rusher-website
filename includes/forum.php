<?php
// v6.7: Forum — Helfer für Kategorien, Themen, Antworten, ungelesene
// Themen (je Mitglied) und Moderation. Das Forum ergänzt die Wall
// (die bleibt wie sie ist). Lesen: Mitglieder immer, Gäste nur in
// Kategorien mit public_read = 1. Schreiben: nur Mitglieder mit
// forum_post. Moderation (anpinnen/schließen/ausblenden/löschen):
// nur forum_moderate (Admin/Mod).
declare(strict_types=1);

require_once __DIR__ . '/member_auth.php'; // lädt functions.php + currentMember()
require_once __DIR__ . '/link_security.php'; // linkCheckText() für Forum-Beiträge

/** Darf dieses Mitglied (null = Gast) diese Kategorie lesen? */
function forumCanReadCategory(?array $member, array $category): bool
{
    // v9.2.0: Kategorie-Berechtigungen (Gruppe/Team/Mitglied) haben
    // Vorrang; ohne Regeln gilt public_read / forum_read wie bisher.
    return forumCategoryCan($member, $category, 'read');
}

/** Darf dieses Mitglied im Forum schreiben? */
function forumCanPost(?array $member): bool
{
    return memberCan($member, 'forum_post');
}

/** Ist das Mitglied Forum-Moderator (Admin/Mod-Gruppe)? */
function forumIsModerator(?array $member): bool
{
    if ($member === null || ($member['status'] ?? 'active') === 'banned') {
        return false;
    }
    if (memberCan($member, 'forum_moderate')) {
        return true;
    }
    // v9.2.1: Verknüpfter Panel-Admin (role=admin/moderator), dessen
    // group_id noch auf Member steht, ist trotzdem Moderator — sonst
    // fehlen ihm Anpinnen/Archivieren/Verschieben in der Oberfläche.
    return function_exists('isGroupModerator') && isGroupModerator($member);
}

/**
 * v9.2.0: Archivierte Themen sehen NUR Admins/Moderatoren — auch der
 * Autor nicht. Panel-Admin-Session zählt ebenfalls als Admin.
 */
function forumCanSeeArchived(?array $member): bool
{
    if (forumIsModerator($member)) {
        return true;
    }
    return function_exists('isPanelAdmin') && isPanelAdmin();
}

/** Darf dieser Betrachter das Thema sehen? (Archiv = nur Admin/Mod.) */
function forumCanSeeTopic(?array $member, array $topic): bool
{
    if (!empty($topic['is_archived'])) {
        return forumCanSeeArchived($member);
    }
    return true;
}

/**
 * SQL-Zusatz, der archivierte Themen für Nicht-Mods ausblendet.
 * $alias = Tabellen-Alias von forum_topics ('' = ohne Alias).
 */
function forumArchiveSql(?array $member, string $alias = 't'): string
{
    if (forumCanSeeArchived($member)) {
        return '';
    }
    return ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'is_archived = 0';
}

/** Mitglied per ID laden (für Sichtbarkeits-Prüfung nur mit Viewer-ID). */
function forumMemberById(int $memberId): ?array
{
    if ($memberId <= 0) {
        return null;
    }
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $memberId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/**
 * Alle sichtbaren Kategorien (mit Themen-/Beitrags-Zähler).
 * v9.2.0: Archivierte Themen zählen für Nicht-Mods nicht mit und
 * erscheinen auch nicht als „Letzter Beitrag".
 */
function getForumCategories(?array $member = null): array
{
    $archT = forumArchiveSql($member, 't') . forumApprovalSql($member, 't');
    $archT2 = forumArchiveSql($member, 't2') . forumApprovalSql($member, 't2');
    $stmt = getPDO()->query('SELECT c.*, (SELECT COUNT(*) FROM {forum_topics} t WHERE t.category_id = c.id AND t.status <> \'hidden\' AND t.deleted_at IS NULL' . $archT . ') AS topics, (SELECT COUNT(*) FROM {forum_posts} p JOIN {forum_topics} t ON t.id = p.topic_id WHERE t.category_id = c.id AND p.status = \'visible\' AND t.deleted_at IS NULL' . $archT . ') AS posts, (SELECT t2.title FROM {forum_topics} t2 WHERE t2.category_id = c.id AND t2.status <> \'hidden\' AND t2.deleted_at IS NULL' . $archT2 . ' ORDER BY COALESCE(t2.last_post_at, t2.created_at) DESC, t2.id DESC LIMIT 1) AS last_title, (SELECT t2.id FROM {forum_topics} t2 WHERE t2.category_id = c.id AND t2.status <> \'hidden\' AND t2.deleted_at IS NULL' . $archT2 . ' ORDER BY COALESCE(t2.last_post_at, t2.created_at) DESC, t2.id DESC LIMIT 1) AS last_topic_id, (SELECT lm.display_name FROM {forum_topics} t2 LEFT JOIN {members} lm ON lm.id = t2.last_post_member_id WHERE t2.category_id = c.id AND t2.status <> \'hidden\' AND t2.deleted_at IS NULL' . $archT2 . ' ORDER BY COALESCE(t2.last_post_at, t2.created_at) DESC, t2.id DESC LIMIT 1) AS last_author, (SELECT t2.last_post_at FROM {forum_topics} t2 WHERE t2.category_id = c.id AND t2.status <> \'hidden\' AND t2.deleted_at IS NULL' . $archT2 . ' ORDER BY COALESCE(t2.last_post_at, t2.created_at) DESC, t2.id DESC LIMIT 1) AS last_at FROM {forum_categories} c WHERE c.visible = 1 ORDER BY c.sort_order ASC, c.id ASC');
    return $stmt->fetchAll();
}

/** Eine Kategorie per ID (auch unsichtbare, für Admin/Mod). */
function getForumCategory(int $id): ?array
{
    $stmt = getPDO()->prepare('SELECT * FROM {forum_categories} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Themen einer Kategorie: angepinnt zuerst, dann letzter Beitrag. */
function getForumTopics(int $categoryId, int $limit = 30, int $offset = 0, int $viewerId = 0, string $filter = 'alle', string $tag = '', ?array $viewerMember = null, int $prefixId = 0): array
{
    // v9.2.0: Archiv nur für Admin/Mod — ohne Member-Array per ID prüfen.
    $viewerMember ??= forumMemberById($viewerId);
    $filterSql = match ($filter) {
        'angepinnt' => ' AND t.is_pinned = 1',
        'fragen' => " AND t.topic_type = 'frage'",
        'offen' => " AND t.status = 'open' AND t.is_archived = 0 AND t.is_locked = 0",
        'geloest' => ' AND (t.is_solved = 1 OR t.best_post_id IS NOT NULL)',
        'archiviert' => ' AND t.is_archived = 1',
        'geschlossen' => " AND t.status = 'closed'",
        'hervorgehoben' => ' AND t.is_featured = 1',
        // Eigener Parameter :sb_bm — :sb_me gehört shadowBanWhere()
        // (native Prepares verbieten denselben Named-Parameter zweimal).
        'lesezeichen' => ' AND EXISTS(SELECT 1 FROM {forum_bookmarks} b WHERE b.topic_id = t.id AND b.member_id = :sb_bm)',
        default => '',
    };
    $tagSql = $tag !== '' ? " AND FIND_IN_SET(:tag, t.tags)" : '';
    // v6.8: Shadow-Ban — Themen shadow-gebannter Autoren sieht nur der Autor.
    // v9.2.0: Filter/Tag werden jetzt auch wirklich angehängt (fehlten in
    // der Abfrage) und angepinnte Themen stehen immer oben.
    $stmt = getPDO()->prepare('SELECT t.*, m.username, m.display_name, m.group_id, m.role, m.verified, m.avatar_url, lm.display_name AS last_display_name, lm.username AS last_username, lm.avatar_url AS last_avatar FROM {forum_topics} t JOIN {members} m ON m.id = t.member_id LEFT JOIN {members} lm ON lm.id = t.last_post_member_id WHERE t.category_id = :c AND t.status <> \'hidden\' AND ' . shadowBanWhere('m') . forumArchiveSql($viewerMember, 't') . forumApprovalSql($viewerMember, 't') . $filterSql . ($prefixId > 0 ? ' AND t.prefix_id = ' . $prefixId : '') . $tagSql . ' ORDER BY t.is_pinned DESC, COALESCE(t.last_post_at, t.created_at) DESC, t.id DESC LIMIT :lim OFFSET :off');
    $stmt->bindValue(':c', $categoryId, PDO::PARAM_INT);
    if (shadowBanColumnExists()) {
        $stmt->bindValue(':sb_me', $viewerId, PDO::PARAM_INT);
    }
    if ($filter === 'lesezeichen') {
        $stmt->bindValue(':sb_bm', $viewerId, PDO::PARAM_INT);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    if ($tag !== '') $stmt->bindValue(':tag', $tag);
    $stmt->execute();
    $rows=$stmt->fetchAll();
    return $viewerMember!==null&&!forumIsModerator($viewerMember)?privacyFilterRows($viewerMember,$rows,'member_id','privacy_posts'):$rows;
}

/** Anzahl sichtbarer Themen in einer Kategorie. */
function countForumTopics(int $categoryId, string $filter = 'alle', string $tag = '', int $viewerId = 0, ?array $viewerMember = null, int $prefixId = 0): int
{
    $viewerMember ??= forumMemberById($viewerId);
    $filterSql = match ($filter) {
        'angepinnt' => ' AND is_pinned = 1',
        'fragen' => " AND topic_type = 'frage'",
        'offen' => " AND status = 'open' AND is_archived = 0 AND is_locked = 0",
        'geloest' => ' AND (is_solved = 1 OR best_post_id IS NOT NULL)',
        'archiviert' => ' AND is_archived = 1',
        'geschlossen' => " AND status = 'closed'",
        'hervorgehoben' => ' AND is_featured = 1',
        'lesezeichen' => ' AND EXISTS(SELECT 1 FROM {forum_bookmarks} b WHERE b.topic_id = forum_topics.id AND b.member_id = :v)',
        default => '',
    };
    $tagSql = $tag !== '' ? ' AND FIND_IN_SET(:tag, tags)' : '';
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {forum_topics} WHERE category_id = :c AND status <> \'hidden\' AND deleted_at IS NULL' . forumArchiveSql($viewerMember, '') . forumApprovalSql($viewerMember, '') . $filterSql . ($prefixId > 0 ? ' AND prefix_id = ' . $prefixId : '') . $tagSql);
    $params = [':c' => $categoryId];
    if ($tag !== '') $params[':tag'] = $tag;
    if ($filter === 'lesezeichen') $params[':v'] = $viewerId;
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/** Ein Thema per ID (mit Kategorie-Name + public_read). */
function getForumTopic(int $id): ?array
{
    $stmt = getPDO()->prepare('SELECT t.*, c.name AS category_name, c.public_read FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id WHERE t.id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Antworten eines Themas (älteste zuerst; ausgeblendete nur für Mods). */
function getForumPosts(int $topicId, bool $includeHidden = false, int $viewerId = 0): array
{
    $pdo = getPDO();
    if ($includeHidden) {
        // Moderations-Ansicht (Admin/Mod): alles sehen, auch Shadow-Ban.
        $stmt = $pdo->prepare('SELECT p.*, m.username, m.display_name, m.group_id, m.role, m.verified, m.avatar_url, m.points FROM {forum_posts} p JOIN {members} m ON m.id = p.member_id WHERE p.topic_id = :t ORDER BY p.created_at ASC, p.id ASC');
        $stmt->execute([':t' => $topicId]);
    } else {
        // v6.8: Shadow-Ban — Antworten shadow-gebannter Autoren sieht nur der Autor.
        $stmt = $pdo->prepare('SELECT p.*, m.username, m.display_name, m.group_id, m.role, m.verified, m.avatar_url, m.points FROM {forum_posts} p JOIN {members} m ON m.id = p.member_id WHERE p.topic_id = :t AND p.status = \'visible\' AND ' . shadowBanWhere('m') . ' ORDER BY p.created_at ASC, p.id ASC');
        $stmt->execute([':t' => $topicId, ':sb_me' => $viewerId]);
    }
    $posts = $stmt->fetchAll();
    if(!$includeHidden&&$viewerId>0){$viewer0=forumMemberById($viewerId);if($viewer0!==null&&!forumIsModerator($viewer0))$posts=privacyFilterRows($viewer0,$posts,'member_id','privacy_posts');}
    // v9.2.0: Warteschlange — ausstehende Beiträge nur Autor + Mod.
    if (!$includeHidden && forumColumnExists('forum_posts', 'approval_status')) {
        $viewer = forumMemberById($viewerId);
        if (!forumCanSeeArchived($viewer)) {
            $posts = array_values(array_filter($posts, static fn(array $p): bool =>
                ($p['approval_status'] ?? 'approved') === 'approved' || (int) $p['member_id'] === $viewerId));
        }
    }
    return $posts;
}

/** Ein Forum-Beitrag per ID (mit Thema + Kategorie). */
function getForumPost(int $id): ?array
{
    $stmt = getPDO()->prepare('SELECT p.*, t.category_id, t.title AS topic_title, t.member_id AS topic_member_id FROM {forum_posts} p JOIN {forum_topics} t ON t.id = p.topic_id WHERE p.id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Letzte Beitrags-Zeit + Antworten-Zähler eines Themas neu berechnen. */
function refreshForumTopicStats(int $topicId): void
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT COUNT(*) AS c, MAX(created_at) AS last_at FROM {forum_posts} WHERE topic_id = :t AND status = \'visible\'');
    $stmt->execute([':t' => $topicId]);
    $row = $stmt->fetch();
    $count = max(0, (int) ($row['c'] ?? 0) - 1); // Antworten = Beiträge minus Startbeitrag
    $lastAt = $row['last_at'] ?? null;
    $lastMember = null;
    if ($lastAt !== null) {
        $s2 = $pdo->prepare('SELECT member_id FROM {forum_posts} WHERE topic_id = :t AND status = \'visible\' ORDER BY created_at DESC, id DESC LIMIT 1');
        $s2->execute([':t' => $topicId]);
        $lastMember = $s2->fetchColumn();
    }
    $pdo->prepare('UPDATE {forum_topics} SET reply_count = :c, last_post_at = :last, last_post_member_id = :lm WHERE id = :t')
        ->execute([':c' => $count, ':last' => $lastAt, ':lm' => $lastMember === false ? null : (int) $lastMember, ':t' => $topicId]);
}

/** Thema als gelesen markieren (je Mitglied). */
function markForumTopicRead(int $memberId, int $topicId): void
{
    try {
        getPDO()->prepare('INSERT INTO {forum_topic_reads} (member_id, topic_id, last_read_at) VALUES (:m, :t, NOW()) ON DUPLICATE KEY UPDATE last_read_at = NOW()')
            ->execute([':m' => $memberId, ':t' => $topicId]);
    } catch (Throwable $ex) {
        // Gelesen-Markierung darf nie eine Seite brechen.
    }
}

/** Ist ein Thema für dieses Mitglied ungelesen? */
function forumTopicIsUnread(?array $member, array $topic): bool
{
    if ($member === null) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('SELECT last_read_at FROM {forum_topic_reads} WHERE member_id = :m AND topic_id = :t LIMIT 1');
        $stmt->execute([':m' => (int) $member['id'], ':t' => (int) $topic['id']]);
        $read = $stmt->fetchColumn();
        $lastPost = (string) ($topic['last_post_at'] ?? $topic['created_at'] ?? '');
        if ($read === false) {
            // Nie geöffnet: ungelesen, wenn es nach der Registrierung
            // Aktivität gab (sonst wären alle alten Themen „neu").
            return $lastPost !== '' && strtotime($lastPost) > strtotime((string) $member['created_at']);
        }
        return $lastPost !== '' && strtotime($lastPost) > strtotime((string) $read);
    } catch (Throwable $ex) {
        return false;
    }
}

/** Anzahl ungelesener Themen für ein Mitglied (nur lesbare Kategorien). */
function countForumUnread(int $memberId): int
{
    try {
        $member = null;
        $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $memberId]);
        $member = $stmt->fetch();
        if ($member === false) {
            return 0;
        }
        $topics = getPDO()->query('SELECT t.* FROM {forum_topics} t WHERE t.status <> \'hidden\' AND t.deleted_at IS NULL' . forumArchiveSql($member, 't') . forumApprovalSql($member, 't'))->fetchAll();
        $n = 0;
        foreach ($topics as $t) {
            if (forumTopicIsUnread($member, $t)) {
                $n++;
            }
        }
        return $n;
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Forum-Suche (nur lesbare Kategorien, Titel + Beiträge, max. 20). */
function searchForum(string $q, ?array $member, array $filters = []): array
{
    $q = trim($q);
    $like = '%' . $q . '%';
    $filterSql = '';
    $params = [':q1' => $like, ':q2' => $like, ':q3' => $like, ':sb_me' => (int) ($member['id'] ?? 0)];
    if (!empty($filters['geloest'])) $filterSql .= ' AND (t.is_solved = 1 OR t.best_post_id IS NOT NULL)';
    if (!empty($filters['archiviert'])) $filterSql .= ' AND t.is_archived = 1';
    if (!empty($filters['offen'])) $filterSql .= " AND t.status = 'open' AND t.is_archived = 0";
    if (!empty($filters['tag'])) { $filterSql .= ' AND FIND_IN_SET(:tag, t.tags)'; $params[':tag'] = forumNormalizeTags((string) $filters['tag']); }
    if (!empty($filters['kategorie'])) { $filterSql .= ' AND t.category_id = :cat'; $params[':cat'] = (int) $filters['kategorie']; }
    if ($q === '' && $filterSql === '') return [];
    $pdo = getPDO();
    $results = [];
    // v6.8: Shadow-Ban auch in der Forum-Suche (Autor sieht eigene Themen).
    $shadow = shadowBanColumnExists() ? ' AND (m.shadow_banned = 0 OR m.id = :sb_me)' : '';
    $stmt = $pdo->prepare('SELECT t.id, t.member_id, p.member_id AS post_member_id, t.title, t.tags, t.prefix_id, t.topic_type, t.is_solved, t.is_archived, t.is_featured, t.best_post_id, t.category_id, c.name AS category_name, c.public_read, p.content AS text FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id JOIN {forum_posts} p ON p.topic_id = t.id JOIN {members} m ON m.id = t.member_id WHERE t.status <> \'hidden\' AND t.deleted_at IS NULL AND p.status = \'visible\' AND p.deleted_at IS NULL' . forumArchiveSql($member, 't') . forumApprovalSql($member, 't') . $shadow . $filterSql . ' AND (:q3 = \'%%\' OR t.title LIKE :q1 OR p.content LIKE :q2) GROUP BY t.id ORDER BY t.is_featured DESC, t.last_post_at DESC, t.id DESC LIMIT 30');
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $r) {
        if (!forumCanReadCategory($member, $r)) continue;
        if($member!==null&&!forumIsModerator($member)&&(!canViewAuthorContent($member,(int)$r['member_id'])||!canViewAuthorContent($member,(int)$r['post_member_id'])))continue;
        $results[] = ['type' => 'Forum', 'title' => (string) $r['title'], 'text' => (string) $r['text'], 'url' => 'forum-thema.php?id=' . (int) $r['id'], 'tags' => (string) ($r['tags'] ?? ''), 'category_name' => (string) $r['category_name'], 'solved' => !empty($r['is_solved']) || !empty($r['best_post_id']), 'archived' => !empty($r['is_archived']), 'featured' => !empty($r['is_featured'])];
    }
    return $results;
}

/** Thema komplett löschen (Beiträge + Gelesen-Markierungen + Meldungen). */
function deleteForumTopicCompletely(int $topicId): void
{
    $pdo = getPDO();
    // v7.3: Anhänge aller Beiträge des Themas löschen (Dateien + Zeilen).
    $stmt = $pdo->prepare('SELECT id FROM {forum_posts} WHERE topic_id = :t');
    $stmt->execute([':t' => $topicId]);
    foreach ($stmt->fetchAll() as $r) {
        forumDeletePostAttachments((int) $r['id']);
    }
    $pdo->prepare('DELETE FROM {forum_posts} WHERE topic_id = :t')->execute([':t' => $topicId]);
    $pdo->prepare('DELETE FROM {forum_topic_reads} WHERE topic_id = :t')->execute([':t' => $topicId]);
    // v8.3.1: Meldungen zum Thema als geprüft schließen (Verlauf bleibt).
    $pdo->prepare("UPDATE {reports} SET status = 'reviewed' WHERE target_type = 'forum_thema' AND target_id = :t AND status = 'open'")->execute([':t' => $topicId]);
    $pdo->prepare('DELETE FROM {forum_topics} WHERE id = :t')->execute([':t' => $topicId]);
}

/** Forum-Antwort löschen (Startbeitrag nicht einzeln löschbar). */
function deleteForumPostCompletely(int $postId): void
{
    $pdo = getPDO();
    $post = getForumPost($postId);
    if ($post === null) {
        return;
    }
    forumDeletePostAttachments($postId);
    $pdo->prepare('DELETE FROM {forum_posts} WHERE id = :id')->execute([':id' => $postId]);
    // v8.3.1: Meldungen zur Antwort als geprüft schließen (Verlauf bleibt).
    $pdo->prepare("UPDATE {reports} SET status = 'reviewed' WHERE target_type = 'forum_antwort' AND target_id = :id AND status = 'open'")->execute([':id' => $postId]);
    refreshForumTopicStats((int) $post['topic_id']);
}

// ---------------------------------------------------------------------------
// v7.3: Datei-Anhänge im Forum (max. 10 MB je Datei, max. 3 je Beitrag).
// Erlaubt: Bilder (JPG, PNG, GIF, WebP), PDF, ZIP, TXT, APK. Verboten:
// PHP/HTML/JS/SVG/Scripts. Prüfung wie bei Wall-Bildern (getimagesize
// für Bilder, MIME-Check, zufälliger Dateiname, uploads/forum/).
// ---------------------------------------------------------------------------

/** Tabelle forum_attachments vorhanden? */
function forumAttachmentsTableExists(): bool
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => 'forum_attachments']);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Eine einzelne Upload-Datei als Forum-Anhang prüfen. */
function forumAttachmentValidate(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload-Fehler bei „' . (string) ($file['name'] ?? 'Datei') . '".'];
    }
    $name = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'zip', 'txt', 'apk'];
    if (!in_array($ext, $allowed, true)) {
        return ['ok' => false, 'error' => '„' . $name . '": Dateityp .' . $ext . ' ist nicht erlaubt (erlaubt: JPG, PNG, GIF, WebP, PDF, ZIP, TXT, APK).'];
    }
    if ((int) ($file['size'] ?? 0) > 10 * 1024 * 1024) {
        return ['ok' => false, 'error' => '„' . $name . '": höchstens 10 MB pro Datei.'];
    }
    if ((int) ($file['size'] ?? 0) <= 0) {
        return ['ok' => false, 'error' => '„' . $name . '": Die Datei ist leer.'];
    }
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        $info = @getimagesize((string) $file['tmp_name']);
        if ($info === false) {
            return ['ok' => false, 'error' => '„' . $name . '": Kein gültiges Bild.'];
        }
    }
    if ($ext === 'apk') {
        if (!function_exists('apkValidateApk')) {
            require_once __DIR__ . '/apk.php';
        }
        $check = apkValidateApk($file);
        if (!$check['ok']) {
            return ['ok' => false, 'error' => '„' . $name . '": ' . (string) ($check['error'] ?? 'Keine gültige APK.')];
        }
    }
    return ['ok' => true, 'ext' => $ext];
}

/** Dateinamen aus $_FILES['anhang'] (mehrfach) normalisieren. */
function forumNormalizeFiles(array $files): array
{
    $out = [];
    if (!isset($files['name']) || !is_array($files['name'])) {
        return $out;
    }
    foreach ($files['name'] as $i => $name) {
        if ($name === '' || (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = [
            'name' => (string) $name,
            'type' => (string) ($files['type'][$i] ?? ''),
            'tmp_name' => (string) ($files['tmp_name'][$i] ?? ''),
            'error' => (int) ($files['error'][$i] ?? UPLOAD_ERR_OK),
            'size' => (int) ($files['size'][$i] ?? 0),
        ];
    }
    return $out;
}

/** Anhänge speichern (max. 3 je Beitrag). Gibt Fehlerliste zurück (leer = ok). */
function forumStoreAttachments(array $files, int $postId, int $topicId, int $memberId): array
{
    $errors = [];
    if (!forumAttachmentsTableExists()) {
        return ['Die Anhang-Tabelle fehlt (Migration v7.3 noch nicht ausgeführt).'];
    }
    $list = forumNormalizeFiles($files);
    if (count($list) > 3) {
        return ['Höchstens 3 Dateien pro Beitrag.'];
    }
    $dir = __DIR__ . '/../uploads/forum';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $pdo = getPDO();
    foreach ($list as $file) {
        $check = forumAttachmentValidate($file);
        if (!$check['ok']) {
            $errors[] = (string) ($check['error'] ?? 'Ungültige Datei.');
            continue;
        }
        $ext = (string) ($check['ext'] ?? strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)));
        $stored = 'forum_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $stored)) {
            $errors[] = '„' . (string) $file['name'] . '": Konnte nicht gespeichert werden.';
            continue;
        }
        $mime = '';
        if (function_exists('finfo_open')) {
            $f = finfo_open(FILEINFO_MIME_TYPE);
            if ($f !== false) {
                $mime = (string) finfo_file($f, $dir . '/' . $stored);
                finfo_close($f);
            }
        }
        $pdo->prepare('INSERT INTO {forum_attachments} (topic_id, post_id, member_id, filename, original_name, file_size, mime) VALUES (:t, :p, :m, :f, :o, :s, :mi)')
            ->execute([
                ':t' => $topicId, ':p' => $postId, ':m' => $memberId,
                ':f' => 'uploads/forum/' . $stored, ':o' => (string) $file['name'],
                ':s' => (int) ($file['size'] ?? 0), ':mi' => $mime,
            ]);
    }
    return $errors;
}

/** Anhänge eines Beitrags. */
function forumAttachments(int $postId): array
{
    if (!forumAttachmentsTableExists()) {
        return [];
    }
    $stmt = getPDO()->prepare('SELECT * FROM {forum_attachments} WHERE post_id = :p ORDER BY created_at ASC, id ASC');
    $stmt->execute([':p' => $postId]);
    return $stmt->fetchAll();
}

/** Ist ein Anhang ein Bild (Vorschau möglich)? */
function forumAttachmentIsImage(array $a): bool
{
    $ext = strtolower(pathinfo((string) $a['original_name'], PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
}

/** Einen Anhang löschen (Datei + Zeile). Nur Eigentümer oder Mod/Admin. */
function forumAttachmentDelete(int $attachmentId, array $me, bool $isMod): bool
{
    if (!forumAttachmentsTableExists()) {
        return false;
    }
    $stmt = getPDO()->prepare('SELECT * FROM {forum_attachments} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $attachmentId]);
    $a = $stmt->fetch();
    if ($a === false) {
        return false;
    }
    if ((int) $a['member_id'] !== (int) $me['id'] && !$isMod) {
        return false;
    }
    $root = realpath(__DIR__ . '/..');
    $real = $root !== false ? realpath($root . '/' . (string) $a['filename']) : false;
    if ($real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'forum' . DIRECTORY_SEPARATOR)) {
        @unlink($real);
    }
    getPDO()->prepare('DELETE FROM {forum_attachments} WHERE id = :id')->execute([':id' => $attachmentId]);
    return true;
}

/** Alle Anhänge eines Beitrags löschen (Dateien + Zeilen). */
function forumDeletePostAttachments(int $postId): void
{
    if (!forumAttachmentsTableExists()) {
        return;
    }
    $root = realpath(__DIR__ . '/..');
    $stmt = getPDO()->prepare('SELECT filename FROM {forum_attachments} WHERE post_id = :p');
    $stmt->execute([':p' => $postId]);
    foreach ($stmt->fetchAll() as $r) {
        $real = $root !== false ? realpath($root . '/' . (string) $r['filename']) : false;
        if ($real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'forum' . DIRECTORY_SEPARATOR)) {
            @unlink($real);
        }
    }
    getPDO()->prepare('DELETE FROM {forum_attachments} WHERE post_id = :p')->execute([':p' => $postId]);
}

/** Aufrufe eines Themas zählen (einmal je Sitzung und Thema). */
function forumCountView(int $topicId): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    if (!isset($_SESSION['forum_viewed'])) {
        $_SESSION['forum_viewed'] = [];
    }
    if (!empty($_SESSION['forum_viewed'][$topicId])) {
        return;
    }
    try {
        getPDO()->prepare('UPDATE {forum_topics} SET views = views + 1 WHERE id = :t')->execute([':t' => $topicId]);
        $_SESSION['forum_viewed'][$topicId] = 1;
    } catch (Throwable $ex) {
    }
}

/* ================= v9.1.0: Forum-Ausbau ================= */

/** Tags normalisieren: "Gaming, Hilfe , gaming" -> "gaming,hilfe" (max. 5). */
function forumNormalizeTags(string $raw): string
{
    $tags = [];
    foreach (preg_split('/[,;]+/', $raw) ?: [] as $t) {
        $t = mb_strtolower(trim($t));
        $t = preg_replace('/[^\p{L}\p{N}\- ]/u', '', $t) ?? '';
        $t = trim(preg_replace('/\s+/', '-', $t) ?? '');
        if ($t !== '' && mb_strlen($t) <= 30 && !in_array($t, $tags, true)) {
            $tags[] = $t;
        }
        if (count($tags) >= 5) break;
    }
    return implode(',', $tags);
}

/** Status-Badges eines Themas als HTML. */
function forumTopicBadgesHtml(array $t): string
{
    $out = '';
    $out .= forumPrefixBadgeHtml($t);
    $out .= forumTopicTypeBadgeHtml($t);
    if (($t['approval_status'] ?? 'approved') === 'pending') $out .= ' <span class="forum-badge forum-badge-pending">⏳ WARTET AUF FREIGABE</span>';
    if (!empty($t['is_featured'])) $out .= ' <span class="forum-badge forum-badge-featured">⭐ HERVORGEHOBEN</span>';
    if (!empty($t['is_pinned'])) $out .= ' <span class="forum-badge forum-badge-pinned">📌 ANGEPINNT</span>';
    if (!empty($t['is_solved']) || !empty($t['best_post_id'])) $out .= ' <span class="forum-badge forum-badge-solved">✓ GELÖST</span>';
    if (!empty($t['is_archived'])) $out .= ' <span class="forum-badge forum-badge-archived">🗄️ ARCHIVIERT</span>';
    if (!empty($t['is_locked'])) $out .= ' <span class="forum-badge forum-badge-closed">🔒 GESPERRT</span>';
    if ((string) ($t['status'] ?? '') === 'closed') $out .= ' <span class="forum-badge forum-badge-closed">GESCHLOSSEN</span>';
    if (!empty($t['deleted_at'])) $out .= ' <span class="forum-badge forum-badge-hidden">🗑️ GELÖSCHT</span>';
    foreach (array_filter(explode(',', (string) ($t['tags'] ?? ''))) as $tag) {
        $out .= ' <a class="forum-badge forum-badge-tag" href="forum-suche.php?tag=' . urlencode($tag) . '">#' . e($tag) . '</a>';
    }
    return $out;
}

/** Darf Mitglied Thema moderieren (Mod) bzw. als Autor verwalten? */
function forumCanManageTopic(?array $member, array $topic): bool
{
    if ($member === null) return false;
    return forumIsModerator($member) || (int) $topic['member_id'] === (int) $member['id'];
}

/**
 * v9.2.0: Thema anpinnen/lösen — eine Stelle für alle Wege (Checkbox
 * beim Erstellen läuft über den INSERT, Themen-Seite und Schnell-Knopf
 * in der Kategorie über diese Funktion). Nur Moderatoren/Admins
 * (forum_moderate), ohne Limit je Kategorie. Audit-Log +
 * Benachrichtigung an Autor und Beobachter wie bei den anderen
 * Moderations-Aktionen. Rückgabe ['ok'=>bool,'msg'|'error'=>string].
 */
function forumSetTopicPinned(?array $member, int $topicId, bool $pinned): array
{
    if ($member === null || !forumIsModerator($member)) {
        return ['ok' => false, 'error' => 'Anpinnen dürfen nur Moderatoren und Admins.'];
    }
    $topic = getForumTopic($topicId);
    if ($topic === null || (string) $topic['status'] === 'hidden' || !empty($topic['deleted_at'])) {
        return ['ok' => false, 'error' => 'Thema nicht gefunden.'];
    }
    if (!empty($topic['is_pinned']) === $pinned) {
        return ['ok' => true, 'pinned' => $pinned,
            'msg' => $pinned ? 'Thema ist bereits angepinnt.' : 'Thema ist nicht angepinnt.'];
    }
    getPDO()->prepare('UPDATE {forum_topics} SET is_pinned = :p WHERE id = :id')
        ->execute([':p' => $pinned ? 1 : 0, ':id' => $topicId]);
    auditLog($pinned ? 'anpinnen' : 'anpinnen_entfernt',
        'Forum-Thema #' . $topicId . ' („' . (string) $topic['title'] . '") '
        . ($pinned ? 'angepinnt.' : 'Pin entfernt.'));
    forumNotifyTopicAction($topic, (int) $member['id'],
        $pinned ? '📌 Thema angepinnt' : '📌 Pin entfernt');
    return ['ok' => true, 'pinned' => $pinned,
        'msg' => $pinned ? 'Thema angepinnt — es steht jetzt oben in der Kategorie.' : 'Pin entfernt.'];
}

/** Thema schreibgeschützt? (archiviert/gesperrt/geschlossen/gelöscht) */
function forumTopicReadOnly(array $topic, bool $isMod): bool
{
    if (!empty($topic['deleted_at'])) return true;
    if (!empty($topic['is_archived'])) return true; // Archiv: auch Mods erst entarchivieren
    if ($isMod) return false;
    return !empty($topic['is_locked']) || (string) ($topic['status'] ?? '') === 'closed';
}

function forumToggleBookmark(int $memberId, int $topicId): array
{
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {forum_bookmarks} WHERE member_id = :m AND topic_id = :t');
        $stmt->execute([':m' => $memberId, ':t' => $topicId]);
        $has = (int) $stmt->fetchColumn() > 0;
        if ($has) {
            $pdo->prepare('DELETE FROM {forum_bookmarks} WHERE member_id = :m AND topic_id = :t')->execute([':m' => $memberId, ':t' => $topicId]);
        } else {
            $pdo->prepare('INSERT IGNORE INTO {forum_bookmarks} (member_id, topic_id) VALUES (:m,:t)')->execute([':m' => $memberId, ':t' => $topicId]);
        }
        return ['ok' => true, 'bookmarked' => !$has, 'msg' => !$has ? 'Lesezeichen gesetzt.' : 'Lesezeichen entfernt.'];
    } catch (Throwable $ex) { return ['ok' => false, 'error' => 'Lesezeichen fehlgeschlagen.']; }
}

function forumIsBookmarked(int $memberId, int $topicId): bool
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {forum_bookmarks} WHERE member_id = :m AND topic_id = :t');
        $stmt->execute([':m' => $memberId, ':t' => $topicId]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) { return false; }
}

/** Erlaubte Beitrags-Reaktionen. */
function forumReactionEmojis(): array
{
    return ['👍', '❤️', '😂', '🎮', '🔥', '👏'];
}

function forumTogglePostReaction(int $memberId, int $postId, string $emoji): array
{
    if (!in_array($emoji, forumReactionEmojis(), true)) {
        return ['ok' => false, 'error' => 'Reaktion nicht erlaubt.'];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {forum_post_reactions} WHERE post_id = :p AND member_id = :m AND emoji = :e');
        $stmt->execute([':p' => $postId, ':m' => $memberId, ':e' => $emoji]);
        $has = (int) $stmt->fetchColumn() > 0;
        if ($has) {
            $pdo->prepare('DELETE FROM {forum_post_reactions} WHERE post_id = :p AND member_id = :m AND emoji = :e')->execute([':p' => $postId, ':m' => $memberId, ':e' => $emoji]);
        } else {
            $pdo->prepare('INSERT IGNORE INTO {forum_post_reactions} (post_id, member_id, emoji) VALUES (:p,:m,:e)')->execute([':p' => $postId, ':m' => $memberId, ':e' => $emoji]);
        }
        return ['ok' => true, 'reactions' => forumPostReactions($postId, $memberId)];
    } catch (Throwable $ex) { return ['ok' => false, 'error' => 'Reaktion fehlgeschlagen.']; }
}

/** Reaktionen eines Beitrags: [emoji => ['count'=>n,'mine'=>bool]] */
function forumPostReactions(int $postId, int $viewerId = 0): array
{
    $out = [];
    foreach (forumReactionEmojis() as $e) $out[$e] = ['count' => 0, 'mine' => false];
    try {
        $stmt = getPDO()->prepare('SELECT emoji, COUNT(*) AS c, MAX(member_id = :v) AS mine FROM {forum_post_reactions} WHERE post_id = :p GROUP BY emoji');
        $stmt->execute([':p' => $postId, ':v' => $viewerId]);
        foreach ($stmt->fetchAll() ?: [] as $r) {
            if (isset($out[(string) $r['emoji']])) {
                $out[(string) $r['emoji']] = ['count' => (int) $r['c'], 'mine' => !empty($r['mine'])];
            }
        }
    } catch (Throwable $ex) {}
    return $out;
}

/** Autor + Beobachter (Abo) über Moderations-Aktion informieren. */
function forumNotifyTopicAction(array $topic, int $actorId, string $text): void
{
    if (!function_exists('notifyMember')) return;
    $ids = [(int) $topic['member_id']];
    try {
        $stmt = getPDO()->prepare('SELECT member_id FROM {forum_subscriptions} WHERE topic_id = :t');
        $stmt->execute([':t' => (int) $topic['id']]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $mid) $ids[] = (int) $mid;
    } catch (Throwable $ex) {}
    // v9.2.0: Archivierte Themen sehen nur Admin/Mod — Autor und
    // Beobachter bekommen dann keine Benachrichtigung (Titel wäre
    // sonst sichtbar). Beim Entarchivieren ist is_archived in der DB
    // schon 0, die Meldung geht wieder normal raus.
    $archivedNow = !empty($topic['is_archived']);
    try {
        $chk = getPDO()->prepare('SELECT is_archived FROM {forum_topics} WHERE id = :t LIMIT 1');
        $chk->execute([':t' => (int) $topic['id']]);
        $archivedNow = (int) $chk->fetchColumn() === 1;
    } catch (Throwable $ex) {}
    foreach (array_unique($ids) as $mid) {
        if ($archivedNow && !forumIsModerator(forumMemberById($mid))) {
            continue;
        }
        if ($mid !== $actorId) {
            notifyMember($mid, 'forum_reply', $actorId, (int) $topic['id'],
                $text . ' („' . mb_substr((string) $topic['title'], 0, 70) . '“)', 'forum-thema.php?id=' . (int) $topic['id']);
        }
    }
}

/** Ungelesene Themen in einer Kategorie (für Karten-Badge). */
function forumCategoryUnread(array $member, int $categoryId): int
{
    try {
        $stmt = getPDO()->prepare('SELECT t.* FROM {forum_topics} t WHERE t.category_id = :c AND t.status <> \'hidden\' AND t.deleted_at IS NULL' . forumArchiveSql($member, 't') . forumApprovalSql($member, 't'));
        $stmt->execute([':c' => $categoryId]);
        $n = 0;
        foreach ($stmt->fetchAll() ?: [] as $t) {
            if (forumTopicIsUnread($member, $t)) $n++;
        }
        return $n;
    } catch (Throwable $ex) { return 0; }
}

/** Hervorgehobene Themen für die Forum-Startseite. */
function forumFeaturedTopics(?array $member, int $limit = 5): array
{
    try {
        $stmt = getPDO()->prepare('SELECT t.*, c.name AS category_name, c.public_read, m.display_name, m.username FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id JOIN {members} m ON m.id = t.member_id WHERE t.is_featured = 1 AND t.status <> \'hidden\' AND t.deleted_at IS NULL' . forumArchiveSql($member, 't') . forumApprovalSql($member, 't') . ' ORDER BY COALESCE(t.last_post_at, t.created_at) DESC LIMIT :lim');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $r) {
            if (forumCanReadCategory($member, $r)&&($member===null||forumIsModerator($member)||canViewAuthorContent($member,(int)$r['member_id']))) $out[] = $r;
        }
        return $out;
    } catch (Throwable $ex) { return []; }
}

/* ================= v9.2.0: Forum-Ausbau (18 Funktionen) ================= */

/** Tabelle vorhanden? (alte DB vor Migration darf nie brechen) */
function forumTableExists(string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => $table]);
        return $cache[$table] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) { return $cache[$table] = false; }
}

/** Spalte vorhanden? */
function forumColumnExists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (isset($cache[$key])) return $cache[$key];
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $stmt->execute([':t' => $table, ':c' => $column]);
        return $cache[$key] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) { return $cache[$key] = false; }
}

/* ---------- 10: Moderations-Warteschlange ---------- */

/** Muss neuer Inhalt in die Warteschlange? ($kind topics|posts) */
function forumNeedsApproval(?array $member, string $kind): bool
{
    if ($member === null || forumIsModerator($member)) return false;
    if (!forumColumnExists('forum_topics', 'approval_status')) return false;
    $on = setting('forum_mod_queue_' . $kind, '0') === '1';
    if (!$on) return false;
    $days = (int) setting('forum_mod_queue_new_members_days', '0');
    if ($days > 0 && !empty($member['created_at'])) {
        return strtotime((string) $member['created_at']) > time() - $days * 86400;
    }
    return true;
}

/** SQL: ausstehende/abgelehnte Themen nur Autor + Mod. */
function forumApprovalSql(?array $member, string $alias = 't'): string
{
    if (forumCanSeeArchived($member) || !forumColumnExists('forum_topics', 'approval_status')) return '';
    $meId = (int) ($member['id'] ?? 0);
    $a = $alias !== '' ? $alias . '.' : '';
    return ' AND (' . $a . "approval_status = 'approved' OR " . $a . 'member_id = ' . $meId . ')';
}

/* ---------- 12: Kategorie-Berechtigungen Gruppe/Team/Mitglied ---------- */

/** Passende Berechtigungs-Zeilen für Betrachter in Kategorie. */
function forumCategoryPermRows(?array $member, int $categoryId): array
{
    if (!forumTableExists('forum_category_permissions')) return [];
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {forum_category_permissions} WHERE category_id = :c');
        $stmt->execute([':c' => $categoryId]);
        $rows = $stmt->fetchAll() ?: [];
    } catch (Throwable $ex) { return []; }
    if ($rows === []) return [];
    $groupId = 5; // Gast-Gruppe
    $memberId = 0; $squadIds = [];
    if ($member !== null) {
        $memberId = (int) $member['id'];
        $groupId = (int) (memberGroup($member)['id'] ?? 4);
        try {
            $st = getPDO()->prepare('SELECT squad_id FROM {squad_memberships} WHERE member_id = :m');
            $st->execute([':m' => $memberId]);
            $squadIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
        } catch (Throwable $ex) {}
    }
    $mine = [];
    foreach ($rows as $r) {
        $hit = ($r['subject_type'] === 'group' && (int) $r['subject_id'] === $groupId)
            || ($r['subject_type'] === 'member' && $memberId > 0 && (int) $r['subject_id'] === $memberId)
            || ($r['subject_type'] === 'squad' && in_array((int) $r['subject_id'], $squadIds, true));
        if ($hit) $mine[] = $r;
    }
    // Rückgabe: [alle Zeilen vorhanden?, passende Zeilen]
    return ['has_rules' => true, 'mine' => $mine];
}

/** Kategorie-Recht prüfen: read|post|create. Ohne Regeln = bisheriges Verhalten. */
function forumCategoryCan(?array $member, array $category, string $right): bool
{
    if (forumCanSeeArchived($member)) return true; // Admin/Mod darf alles
    $perm = forumCategoryPermRows($member, (int) $category['id']);
    if ($perm === []) {
        return match ($right) {
            'read' => !empty($category['public_read']) || memberCan($member, 'forum_read'),
            default => forumCanPost($member),
        };
    }
    foreach ($perm['mine'] as $r) {
        if (!empty($r['can_' . $right])) return true;
    }
    return false;
}

/* ---------- 11: Verwarnungen + Posting-Sperre ---------- */

function forumPostingBannedUntil(?array $member): ?string
{
    if ($member === null || !forumColumnExists('members', 'forum_posting_banned_until')) return null;
    $until = (string) ($member['forum_posting_banned_until'] ?? '');
    return $until !== '' && strtotime($until) > time() ? $until : null;
}

function forumWarnMember(?array $actor, int $memberId, string $reason, int $points = 1, int $banDays = 0): array
{
    if ($actor === null || !forumIsModerator($actor)) return ['ok' => false, 'error' => 'Nur Moderatoren/Admins.'];
    $target = forumMemberById($memberId);
    if ($target === null) return ['ok' => false, 'error' => 'Mitglied nicht gefunden.'];
    if (forumIsModerator($target)) return ['ok' => false, 'error' => 'Moderatoren/Admins können nicht verwarnt werden.'];
    $reason = mb_substr(trim($reason), 0, 500);
    if (forumTableExists('forum_warnings')) {
        getPDO()->prepare('INSERT INTO {forum_warnings} (member_id, issued_by, reason, points, expires_at) VALUES (:m,:by,:r,:p,:e)')
            ->execute([':m' => $memberId, ':by' => (int) $actor['id'], ':r' => $reason, ':p' => max(1, min(10, $points)),
                ':e' => $banDays > 0 ? date('Y-m-d H:i:s', time() + $banDays * 86400) : null]);
    }
    if ($banDays > 0 && forumColumnExists('members', 'forum_posting_banned_until')) {
        getPDO()->prepare('UPDATE {members} SET forum_posting_banned_until = :u WHERE id = :id')
            ->execute([':u' => date('Y-m-d H:i:s', time() + $banDays * 86400), ':id' => $memberId]);
    }
    auditLog('forum_verwarnung', 'Mitglied #' . $memberId . ' verwarnt (' . $points . ' Punkt(e)' . ($banDays > 0 ? ', Posting-Sperre ' . $banDays . ' Tag(e)' : '') . '): ' . $reason);
    if (function_exists('notifyMember')) {
        notifyMember($memberId, 'moderation_warning', (int) $actor['id'], null,
            '⚠️ Verwarnung im Forum' . ($reason !== '' ? ': ' . mb_substr($reason, 0, 120) : '')
            . ($banDays > 0 ? ' — Posting-Sperre für ' . $banDays . ' Tag(e).' : ''), 'forum.php');
    }
    return ['ok' => true, 'msg' => 'Verwarnung gespeichert' . ($banDays > 0 ? ' + Posting-Sperre ' . $banDays . ' Tag(e).' : '.')];
}

function forumWarningPoints(int $memberId): int
{
    if (!forumTableExists('forum_warnings')) return 0;
    try {
        $stmt = getPDO()->prepare('SELECT COALESCE(SUM(points),0) FROM {forum_warnings} WHERE member_id = :m AND (expires_at IS NULL OR expires_at > NOW())');
        $stmt->execute([':m' => $memberId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $ex) { return 0; }
}

/* ---------- 13: Präfixe ---------- */

function forumPrefixes(bool $onlyActive = true): array
{
    if (!forumTableExists('forum_prefixes')) return [];
    try {
        return getPDO()->query('SELECT * FROM {forum_prefixes}' . ($onlyActive ? ' WHERE active = 1' : '') . ' ORDER BY sort_order ASC, id ASC')->fetchAll() ?: [];
    } catch (Throwable $ex) { return []; }
}

function forumPrefixById(int $id): ?array
{
    foreach (forumPrefixes(false) as $p) if ((int) $p['id'] === $id) return $p;
    return null;
}

function forumPrefixBadgeHtml(array $topic): string
{
    $pid = (int) ($topic['prefix_id'] ?? 0);
    if ($pid <= 0) return '';
    $p = forumPrefixById($pid);
    if ($p === null) return '';
    $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $p['color']) ? (string) $p['color'] : '#7C3AED';
    return ' <span class="forum-badge forum-badge-prefix" style="border-color:' . e($color) . ';color:' . e($color) . ';background:' . e($color) . '22">' . e((string) $p['name']) . '</span>';
}

/* ---------- 9: Frage/Antwort-Labels ---------- */

function forumTopicTypes(): array
{
    return ['diskussion' => '💬 Diskussion', 'frage' => '❓ Frage', 'ankündigung' => '📣 Ankündigung'];
}

function forumTopicTypeBadgeHtml(array $topic): string
{
    $type = (string) ($topic['topic_type'] ?? 'diskussion');
    if ($type === 'frage') return ' <span class="forum-badge forum-badge-question">❓ FRAGE</span>';
    if ($type === 'ankündigung') return ' <span class="forum-badge forum-badge-announce">📣 ANKÜNDIGUNG</span>';
    return '';
}

/* ---------- 2: Umfragen ---------- */

function forumTopicPoll(int $topicId, int $viewerId = 0): ?array
{
    if (!forumTableExists('forum_topic_polls')) return null;
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {forum_topic_polls} WHERE topic_id = :t LIMIT 1');
        $stmt->execute([':t' => $topicId]);
        $poll = $stmt->fetch();
        if ($poll === false) return null;
        $options = json_decode((string) $poll['options'], true);
        $poll['options_list'] = is_array($options) ? array_values($options) : [];
        $poll['counts'] = array_fill(0, count($poll['options_list']), 0);
        $poll['my_votes'] = [];
        $poll['total_voters'] = 0;
        $vs = getPDO()->prepare('SELECT option_index, member_id FROM {forum_poll_votes} WHERE poll_id = :p');
        $vs->execute([':p' => (int) $poll['id']]);
        $voters = [];
        foreach ($vs->fetchAll() ?: [] as $v) {
            $i = (int) $v['option_index'];
            if (isset($poll['counts'][$i])) $poll['counts'][$i]++;
            $voters[(int) $v['member_id']] = true;
            if ((int) $v['member_id'] === $viewerId) $poll['my_votes'][] = $i;
        }
        $poll['total_voters'] = count($voters);
        $poll['is_closed'] = !empty($poll['closed']) || (!empty($poll['ends_at']) && strtotime((string) $poll['ends_at']) < time());
        return $poll;
    } catch (Throwable $ex) { return null; }
}

/** v9.2.1: Umfrage-Antworten robust trennen (Zeile, Komma, Semikolon, " / "). */
function forumParsePollOptions($raw): array
{
    $parts = is_array($raw) ? $raw : [$raw];
    $out = [];
    foreach ($parts as $part) {
        foreach (preg_split('/[\r\n,;]+|\s+\/\s+/u', (string) $part) ?: [] as $piece) {
            $piece = mb_substr(trim($piece), 0, 100);
            if ($piece !== '' && !in_array($piece, $out, true)) $out[] = $piece;
        }
    }
    return array_slice($out, 0, 10);
}

function forumCreatePoll(int $topicId, int $memberId, string $question, array $options, bool $multiple, int $days): bool
{
    $options = forumParsePollOptions($options);
    if (!forumTableExists('forum_topic_polls') || trim($question) === '' || count($options) < 2) return false;
    $options = array_slice($options, 0, 10);
    getPDO()->prepare('INSERT INTO {forum_topic_polls} (topic_id, question, options, multiple_choice, ends_at, created_by) VALUES (:t,:q,:o,:m,:e,:by) ON DUPLICATE KEY UPDATE question=VALUES(question), options=VALUES(options), multiple_choice=VALUES(multiple_choice), ends_at=VALUES(ends_at), closed=0')
        ->execute([':t' => $topicId, ':q' => mb_substr(trim($question), 0, 200), ':o' => json_encode($options, JSON_UNESCAPED_UNICODE),
            ':m' => $multiple ? 1 : 0, ':e' => $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : null, ':by' => $memberId]);
    return true;
}

function forumVotePoll(?array $member, int $topicId, array $optionIndexes): array
{
    if ($member === null) return ['ok' => false, 'error' => 'Bitte einloggen.'];
    $poll = forumTopicPoll($topicId, (int) $member['id']);
    if ($poll === null) return ['ok' => false, 'error' => 'Keine Umfrage.'];
    if ($poll['is_closed']) return ['ok' => false, 'error' => 'Diese Umfrage ist beendet.'];
    $idx = array_values(array_unique(array_filter(array_map('intval', $optionIndexes),
        static fn($i) => $i >= 0 && $i < count($poll['options_list']))));
    if ($idx === []) return ['ok' => false, 'error' => 'Bitte eine Antwort wählen.'];
    if (empty($poll['multiple_choice'])) $idx = [reset($idx)];
    $pdo = getPDO();
    $pdo->prepare('DELETE FROM {forum_poll_votes} WHERE poll_id = :p AND member_id = :m')
        ->execute([':p' => (int) $poll['id'], ':m' => (int) $member['id']]);
    foreach ($idx as $i) {
        $pdo->prepare('INSERT IGNORE INTO {forum_poll_votes} (poll_id, member_id, option_index) VALUES (:p,:m,:i)')
            ->execute([':p' => (int) $poll['id'], ':m' => (int) $member['id'], ':i' => $i]);
    }
    return ['ok' => true, 'msg' => 'Stimme gezählt.'];
}

/* ---------- 5: Entwürfe ---------- */

function forumSaveDraft(int $memberId, string $key, string $title, string $content, array $meta = []): bool
{
    if (!forumTableExists('forum_drafts') || $memberId <= 0) return false;
    $key = mb_substr(preg_replace('/[^a-z0-9:_-]/i', '', $key) ?? '', 0, 100);
    if ($key === '') return false;
    if (trim($title) === '' && trim($content) === '') {
        getPDO()->prepare('DELETE FROM {forum_drafts} WHERE member_id = :m AND draft_key = :k')
            ->execute([':m' => $memberId, ':k' => $key]);
        return true;
    }
    // v9.2.1: Meta (Präfix/Art/Tags/Umfrage) mit speichern, falls Spalte da.
    $metaJson = $meta !== [] ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null;
    if (forumColumnExists('forum_drafts', 'meta')) {
        getPDO()->prepare('INSERT INTO {forum_drafts} (member_id, draft_key, title, content, meta) VALUES (:m,:k,:t,:c,:meta) ON DUPLICATE KEY UPDATE title=VALUES(title), content=VALUES(content), meta=VALUES(meta)')
            ->execute([':m' => $memberId, ':k' => $key, ':t' => mb_substr($title, 0, 150), ':c' => mb_substr($content, 0, 5000), ':meta' => $metaJson]);
    } else {
        getPDO()->prepare('INSERT INTO {forum_drafts} (member_id, draft_key, title, content) VALUES (:m,:k,:t,:c) ON DUPLICATE KEY UPDATE title=VALUES(title), content=VALUES(content)')
            ->execute([':m' => $memberId, ':k' => $key, ':t' => mb_substr($title, 0, 150), ':c' => mb_substr($content, 0, 5000)]);
    }
    return true;
}

function forumGetDraft(int $memberId, string $key): ?array
{
    if (!forumTableExists('forum_drafts') || $memberId <= 0) return null;
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {forum_drafts} WHERE member_id = :m AND draft_key = :k LIMIT 1');
        $stmt->execute([':m' => $memberId, ':k' => $key]);
        $row = $stmt->fetch();
        if ($row === false) return null;
        $meta = isset($row['meta']) && is_string($row['meta']) ? json_decode($row['meta'], true) : null;
        $row['meta_array'] = is_array($meta) ? $meta : [];
        return $row;
    } catch (Throwable $ex) { return null; }
}

function forumDeleteDraft(int $memberId, string $key): void
{
    if (!forumTableExists('forum_drafts')) return;
    try {
        getPDO()->prepare('DELETE FROM {forum_drafts} WHERE member_id = :m AND draft_key = :k')
            ->execute([':m' => $memberId, ':k' => $key]);
    } catch (Throwable $ex) {}
}

/* ---------- 4: @Erwähnungen + @Gruppen-Erwähnungen (v9.2.1) ---------- */

/** Einstellungen Gruppen-Erwähnung (Admin → Forum). */
function forumMentionSettings(): array
{
    return [
        'max_recipients' => max(1, min(1000, (int) setting('forum_group_mention_max', '200'))),
        'confirm_threshold' => max(0, min(1000, (int) setting('forum_group_mention_confirm_ab', '25'))),
        'rate_per_hour' => max(0, min(100, (int) setting('forum_group_mention_rate_per_hour', '5'))),
        'notify_self' => setting('forum_mention_notify_self', '0') === '1',
    ];
}

/**
 * Gruppen-Token auflösen: @Mitglied/@Mitglieder, @Admin(s),
 * @Moderator(en)/@Mod(s), @VIP(s), @Team (Admin+Mod), @Alle sowie
 * eigene Gruppen per Slug/Name. Systemgruppen (Gast/Gesperrt) nie.
 * Rückgabe: ['key','label','slugs'] oder null.
 */
function forumResolveGroupMention(string $token): ?array
{
    $t = mb_strtolower(trim($token));
    $aliases = [
        'mitglied' => ['member'], 'mitglieder' => ['member'],
        'member' => ['member'], 'members' => ['member'],
        'admin' => ['admin'], 'admins' => ['admin'],
        'moderator' => ['moderator'], 'moderatoren' => ['moderator'],
        'mod' => ['moderator'], 'mods' => ['moderator'],
        'vip' => ['vip'], 'vips' => ['vip'],
        'team' => ['admin', 'moderator'],
    ];
    if ($t === 'alle' || $t === 'everyone') {
        $slugs = [];
        foreach (allGroups() as $g) {
            if ((int) ($g['is_system'] ?? 0) === 1) continue;
            $slugs[] = (string) $g['slug'];
        }
        return ['key' => 'alle', 'label' => 'Alle', 'slugs' => $slugs];
    }
    if (isset($aliases[$t])) {
        $slugs = $aliases[$t];
        $label = $t === 'team' ? 'Team' : (string) ((groupBySlug($slugs[0])['name'] ?? ucfirst($slugs[0])));
        if ($slugs === ['member']) $label = 'Mitglied';
        return ['key' => implode('+', $slugs), 'label' => $label, 'slugs' => $slugs];
    }
    foreach (allGroups() as $g) {
        if ((int) ($g['is_system'] ?? 0) === 1) continue;
        $slug = (string) $g['slug'];
        $nameNorm = preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $g['name'])) ?? '';
        if ($t === $slug || $t === str_replace('-', '', $slug) || ($nameNorm !== '' && $t === $nameNorm)) {
            return ['key' => $slug, 'label' => (string) $g['name'], 'slugs' => [$slug]];
        }
    }
    return null;
}

/**
 * Empfänger einer Gruppen-Erwähnung: aktive Mitglieder der Gruppe(n),
 * ohne Autor und ohne Gesperrte. Archivierte Themen: nur Admin/Mod.
 * Kategorie-Rechte werden je Empfänger geprüft.
 */
function forumGroupMentionRecipients(array $group, int $actorId, ?array $topic = null, ?array $category = null): array
{
    $out = [];
    try {
        $rows = getPDO()->query("SELECT * FROM {members} WHERE status = 'active' ORDER BY id ASC")->fetchAll() ?: [];
    } catch (Throwable $ex) { return []; }
    foreach ($rows as $row) {
        if ((int) $row['id'] === $actorId) continue;
        $slug = (string) (memberGroup($row)['slug'] ?? '');
        if (!in_array($slug, $group['slugs'], true)) continue;
        if ($topic !== null && !empty($topic['is_archived']) && !forumIsModerator($row)) continue;
        if ($category !== null && !forumCanReadCategory($row, $category)) continue;
        $actorRow=forumMemberById($actorId); if($actorRow!==null&&!mentionAllowed($actorRow,$row))continue;
        $out[] = $row;
    }
    return $out;
}

/** Vorschau für Bestätigung bei vielen Empfängern (nur Admin/Mod). */
function forumGroupMentionPreview(string $text, ?array $actor, int $topicId = 0, int $categoryId = 0): array
{
    $res = ['groups' => [], 'total' => 0, 'threshold' => forumMentionSettings()['confirm_threshold'], 'needs_confirm' => false];
    if ($actor === null || !forumIsModerator($actor)) return $res;
    if (!preg_match_all('/@([A-Za-z0-9_.-]{2,30})/u', $text, $m)) return $res;
    $topic = $topicId > 0 ? getForumTopic($topicId) : null;
    $category = null;
    if ($topic !== null) $category = getForumCategory((int) $topic['category_id']);
    elseif ($categoryId > 0) $category = getForumCategory($categoryId);
    $union = [];
    $seenKeys = [];
    foreach (array_unique($m[1]) as $token) {
        $group = forumResolveGroupMention((string) $token);
        if ($group === null || isset($seenKeys[$group['key']])) continue;
        $seenKeys[$group['key']] = true;
        $recipients = forumGroupMentionRecipients($group, (int) $actor['id'], $topic, $category);
        foreach ($recipients as $r) $union[(int) $r['id']] = true;
        $res['groups'][] = ['token' => (string) $token, 'label' => $group['label'], 'count' => count($recipients)];
    }
    $res['total'] = count($union);
    $res['needs_confirm'] = $res['groups'] !== [] && $res['threshold'] > 0 && $res['total'] > $res['threshold'];
    return $res;
}

function forumMentionLogExists(int $postId, string $targetType, string $targetKey): bool
{
    if ($postId <= 0 || !forumTableExists('forum_mention_log')) return false;
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {forum_mention_log} WHERE post_id = :p AND target_type = :t AND target_key = :k');
        $stmt->execute([':p' => $postId, ':t' => $targetType, ':k' => $targetKey]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) { return false; }
}

function forumMentionLogAdd(int $postId, int $topicId, int $actorId, string $targetType, string $targetKey, int $recipientCount): void
{
    if (!forumTableExists('forum_mention_log')) return;
    try {
        getPDO()->prepare('INSERT IGNORE INTO {forum_mention_log} (post_id, topic_id, actor_id, target_type, target_key, recipient_count) VALUES (:p,:t,:a,:tt,:k,:c)')
            ->execute([':p' => $postId, ':t' => $topicId, ':a' => $actorId, ':tt' => $targetType, ':k' => mb_substr($targetKey, 0, 100), ':c' => $recipientCount]);
    } catch (Throwable $ex) {}
}

/**
 * @Benutzername + @Gruppe im Text benachrichtigen (Glocke; PWA-Push
 * hängt an der notifications-Tabelle).
 * - Direkt: max. 10, Fremd-Erwähnung immer, Selbst nur mit Einstellung.
 * - Gruppe: NUR Admin/Moderator löst aus. Normale Mitglieder, die
 *   @Mitglied tippen, lösen nichts aus (kein Highlight, keine Glocke).
 * - Dedupe direkt+Gruppe und bei Bearbeitung (Log je Beitrag).
 * - Rate-Limit + Max-Empfänger aus den Einstellungen, Audit-Log.
 */
function forumNotifyMentions(string $text, int $actorId, int $topicId, string $topicTitle, int $postId = 0): array
{
    $result = ['users' => [], 'groups' => [], 'recipients' => 0, 'rate_limited' => false, 'skipped_groups' => []];
    if (!preg_match_all('/@([A-Za-z0-9_.-]{2,30})/u', $text, $m)) return $result;
    $actor = forumMemberById($actorId);
    $isMod = $actor !== null && forumIsModerator($actor);
    $settings = forumMentionSettings();
    $topic = $topicId > 0 ? getForumTopic($topicId) : null;
    $category = $topic !== null ? getForumCategory((int) $topic['category_id']) : null;
    $actorName = (string) ($actor['display_name'] ?? $actor['username'] ?? 'Jemand');
    $notifiedIds = [];

    // Direkt-Erwähnungen
    foreach (array_unique($m[1]) as $username) {
        if (count($result['users']) >= 10) break;
        if (forumResolveGroupMention((string) $username) !== null) continue; // Gruppen-Token, kein User
        try {
            $stmt = getPDO()->prepare("SELECT * FROM {members} WHERE username = :u AND status = 'active' LIMIT 1");
            $stmt->execute([':u' => $username]);
            $row = $stmt->fetch();
        } catch (Throwable $ex) { $row = false; }
        if ($row === false) continue;
        $rid = (int) $row['id'];
        if ($rid === $actorId && !$settings['notify_self']) continue;
        if ($topic !== null && !empty($topic['is_archived']) && !forumIsModerator($row)) continue;
        if ($category !== null && !forumCanReadCategory($row, $category)) continue;
        if ($actor !== null && $rid !== $actorId && !mentionAllowed($actor,$row)) continue;
        if (forumMentionLogExists($postId, 'user', (string) $rid)) { $notifiedIds[$rid] = true; continue; }
        if (function_exists('notifyMember')) {
            notifyMember($rid, 'forum_mention', $actorId, $topicId,
                '@' . $actorName . ' hat dich im Thema „' . mb_substr($topicTitle, 0, 60) . '" erwähnt.',
                'forum-thema.php?id=' . $topicId, $settings['notify_self']);
        }
        forumMentionLogAdd($postId, $topicId, $actorId, 'user', (string) $rid, 1);
        $notifiedIds[$rid] = true;
        $result['users'][] = (string) $row['username'];
    }

    // Gruppen-Erwähnungen — nur Admin/Moderator
    if (!$isMod) return $result;
    $seenKeys = [];
    foreach (array_unique($m[1]) as $token) {
        $group = forumResolveGroupMention((string) $token);
        if ($group === null || isset($seenKeys[$group['key']])) continue;
        $seenKeys[$group['key']] = true;
        if (forumMentionLogExists($postId, 'group', $group['key'])) continue;
        // Rate-Limit je Akteur/Stunde
        if ($settings['rate_per_hour'] > 0 && forumTableExists('forum_mention_log')) {
            try {
                $stmt = getPDO()->prepare("SELECT COUNT(*) FROM {forum_mention_log} WHERE actor_id = :a AND target_type = 'group' AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
                $stmt->execute([':a' => $actorId]);
                if ((int) $stmt->fetchColumn() >= $settings['rate_per_hour']) {
                    $result['rate_limited'] = true;
                    $result['skipped_groups'][] = $group['label'];
                    continue;
                }
            } catch (Throwable $ex) {}
        }
        $recipients = forumGroupMentionRecipients($group, $actorId, $topic, $category);
        $sent = 0;
        foreach ($recipients as $row) {
            $rid = (int) $row['id'];
            if (isset($notifiedIds[$rid])) continue; // Dedupe direkt + Gruppe
            if ($result['recipients'] + $sent >= $settings['max_recipients']) break;
            if (function_exists('notifyMember')) {
                notifyMember($rid, 'forum_group_mention', $actorId, $topicId,
                    '@' . $actorName . ' hat die Gruppe @' . $group['label'] . ' im Thema „' . mb_substr($topicTitle, 0, 60) . '" erwähnt.',
                    'forum-thema.php?id=' . $topicId);
            }
            $notifiedIds[$rid] = true;
            $sent++;
        }
        forumMentionLogAdd($postId, $topicId, $actorId, 'group', $group['key'], $sent);
        $result['groups'][] = ['label' => $group['label'], 'count' => $sent];
        $result['recipients'] += $sent;
        auditLog('forum_gruppen_erwaehnung', '@' . $group['label'] . ' in Thema #' . $topicId . ' („' . mb_substr($topicTitle, 0, 80) . '") erwähnt — ' . $sent . ' Mitglied(er) benachrichtigt.');
    }
    return $result;
}

/**
 * Autocomplete: Mitglieder nach Präfix; Gruppen nur für Admin/Mod
 * (mit Empfängerzahl), normale Mitglieder sehen keine Gruppen.
 */
function forumMentionSearch(string $q, int $limit = 8, ?array $actor = null): array
{
    $q = preg_replace('/[^A-Za-z0-9_.-]/', '', $q) ?? '';
    if (mb_strlen($q) < 1) return [];
    $out = [];
    if ($actor !== null && forumIsModerator($actor)) {
        $tokens = ['Mitglied', 'Mitglieder', 'Admin', 'Moderator', 'VIP', 'Team', 'Alle'];
        foreach (allGroups() as $g) {
            if ((int) ($g['is_system'] ?? 0) === 1) continue;
            $tokens[] = (string) $g['slug'];
        }
        foreach (array_unique($tokens) as $token) {
            if (stripos($token, $q) !== 0) continue;
            $group = forumResolveGroupMention($token);
            if ($group === null) continue;
            $count = count(forumGroupMentionRecipients($group, (int) $actor['id']));
            $out[] = ['username' => $token, 'display_name' => '👥 Gruppe ' . $group['label'] . ' · ' . $count . ' Mitglied(er) benachrichtigen', 'avatar_url' => '', 'is_group' => 1];
            if (count($out) >= 4) break;
        }
    }
    try {
        $stmt = getPDO()->prepare("SELECT id, username, display_name, avatar_url, status FROM {members} WHERE status = 'active' AND (username LIKE :q OR display_name LIKE :q2) ORDER BY username ASC LIMIT :lim");
        $stmt->bindValue(':q', $q . '%');
        $stmt->bindValue(':q2', $q . '%');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        foreach ($stmt->fetchAll() ?: [] as $row) {
            if (forumResolveGroupMention((string) $row['username']) !== null && $actor !== null && forumIsModerator($actor)) continue;
            if ($actor !== null && ((int)$row['id']!==(int)$actor['id']) && (!searchVisibleTo($actor,$row)||!mentionAllowed($actor,$row))) continue;
            unset($row['id'],$row['status']);
            $row['is_group'] = 0;
            $out[] = $row;
        }
    } catch (Throwable $ex) {}
    return array_slice($out, 0, $limit + 4);
}

/* ---------- 3: Bearbeitungsverlauf ---------- */

function forumSavePostHistory(array $post, int $editorId): void
{
    if (!forumTableExists('forum_post_history')) return;
    try {
        getPDO()->prepare('INSERT INTO {forum_post_history} (post_id, topic_id, editor_id, old_content) VALUES (:p,:t,:e,:c)')
            ->execute([':p' => (int) $post['id'], ':t' => (int) $post['topic_id'], ':e' => $editorId, ':c' => (string) $post['content']]);
    } catch (Throwable $ex) {}
}

function forumPostHistory(int $postId): array
{
    if (!forumTableExists('forum_post_history')) return [];
    try {
        $stmt = getPDO()->prepare('SELECT h.*, m.display_name, m.username FROM {forum_post_history} h LEFT JOIN {members} m ON m.id = h.editor_id WHERE h.post_id = :p ORDER BY h.created_at DESC, h.id DESC LIMIT 20');
        $stmt->execute([':p' => $postId]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $ex) { return []; }
}

/* ---------- 1: Zusammenführen / Abtrennen ---------- */

function forumMergeTopics(?array $actor, int $sourceId, int $targetId): array
{
    if ($actor === null || !forumIsModerator($actor)) return ['ok' => false, 'error' => 'Nur Moderatoren/Admins.'];
    if ($sourceId === $targetId) return ['ok' => false, 'error' => 'Quelle und Ziel sind gleich.'];
    $source = getForumTopic($sourceId); $target = getForumTopic($targetId);
    if ($source === null || $target === null) return ['ok' => false, 'error' => 'Thema nicht gefunden.'];
    $pdo = getPDO();
    $pdo->prepare('UPDATE {forum_posts} SET topic_id = :t WHERE topic_id = :s')->execute([':t' => $targetId, ':s' => $sourceId]);
    try { $pdo->prepare('UPDATE {forum_attachments} SET topic_id = :t WHERE topic_id = :s')->execute([':t' => $targetId, ':s' => $sourceId]); } catch (Throwable $ex) {}
    try { $pdo->prepare('UPDATE IGNORE {forum_subscriptions} SET topic_id = :t WHERE topic_id = :s')->execute([':t' => $targetId, ':s' => $sourceId]); } catch (Throwable $ex) {}
    try { $pdo->prepare('UPDATE IGNORE {forum_bookmarks} SET topic_id = :t WHERE topic_id = :s')->execute([':t' => $targetId, ':s' => $sourceId]); } catch (Throwable $ex) {}
    $mergedCol = forumColumnExists('forum_topics', 'merged_into_id') ? ', merged_into_id = :t' : '';
    $stmt = $pdo->prepare('UPDATE {forum_topics} SET deleted_at = NOW(), deleted_by = :by' . $mergedCol . ' WHERE id = :s');
    $params = [':by' => (int) $actor['id'], ':s' => $sourceId];
    if ($mergedCol !== '') $params[':t'] = $targetId;
    $stmt->execute($params);
    refreshForumTopicStats($targetId);
    auditLog('forum_zusammengefuehrt', 'Forum-Thema #' . $sourceId . ' („' . (string) $source['title'] . '") in #' . $targetId . ' („' . (string) $target['title'] . '") zusammengeführt.');
    forumNotifyTopicAction($target, (int) $actor['id'], '🔀 Themen zusammengeführt');
    return ['ok' => true, 'msg' => 'Themen zusammengeführt — alle Beiträge stehen jetzt in „' . (string) $target['title'] . '".', 'target_id' => $targetId];
}

function forumSplitPost(?array $actor, int $topicId, int $fromPostId, string $newTitle): array
{
    if ($actor === null || !forumIsModerator($actor)) return ['ok' => false, 'error' => 'Nur Moderatoren/Admins.'];
    $topic = getForumTopic($topicId);
    $post = getForumPost($fromPostId);
    if ($topic === null || $post === null || (int) $post['topic_id'] !== $topicId) return ['ok' => false, 'error' => 'Beitrag nicht gefunden.'];
    $posts = getForumPosts($topicId, true);
    if (!empty($posts) && (int) $posts[0]['id'] === $fromPostId) return ['ok' => false, 'error' => 'Der Startbeitrag kann nicht abgetrennt werden.'];
    $newTitle = trim($newTitle);
    if (mb_strlen($newTitle) < 3 || mb_strlen($newTitle) > 150) return ['ok' => false, 'error' => 'Neuer Titel braucht 3–150 Zeichen.'];
    $pdo = getPDO();
    $pdo->prepare('INSERT INTO {forum_topics} (category_id, member_id, title, tags, status, last_post_at, last_post_member_id) VALUES (:c,:m,:t,:tags,\'open\',NOW(),:lm)')
        ->execute([':c' => (int) $topic['category_id'], ':m' => (int) $post['member_id'], ':t' => $newTitle,
            ':tags' => (string) ($topic['tags'] ?? ''), ':lm' => (int) $post['member_id']]);
    $newId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE {forum_posts} SET topic_id = :new WHERE topic_id = :old AND id >= :from')
        ->execute([':new' => $newId, ':old' => $topicId, ':from' => $fromPostId]);
    try { $pdo->prepare('UPDATE {forum_attachments} SET topic_id = :new WHERE topic_id = :old AND post_id >= :from')
        ->execute([':new' => $newId, ':old' => $topicId, ':from' => $fromPostId]); } catch (Throwable $ex) {}
    refreshForumTopicStats($topicId);
    refreshForumTopicStats($newId);
    auditLog('forum_abgetrennt', 'Beiträge ab #' . $fromPostId . ' aus Thema #' . $topicId . ' in neues Thema #' . $newId . ' („' . $newTitle . '") abgetrennt.');
    return ['ok' => true, 'msg' => 'Beiträge in neues Thema „' . $newTitle . '" abgetrennt.', 'new_id' => $newId];
}

/* ---------- 14: Ähnliche Themen ---------- */

function forumSimilarTopics(array $topic, ?array $member, int $limit = 5): array
{
    try {
        $tags = array_filter(explode(',', (string) ($topic['tags'] ?? '')));
        $words = array_filter(preg_split('/\s+/', mb_strtolower((string) $topic['title'])) ?: [],
            static fn($w) => mb_strlen($w) >= 4);
        $conds = []; $params = [':id' => (int) $topic['id'], ':cat' => (int) $topic['category_id']];
        foreach (array_slice($tags, 0, 3) as $i => $tag) { $conds[] = 'FIND_IN_SET(:tag' . $i . ', t.tags)'; $params[':tag' . $i] = $tag; }
        foreach (array_slice(array_values($words), 0, 3) as $i => $w) { $conds[] = 't.title LIKE :w' . $i; $params[':w' . $i] = '%' . $w . '%'; }
        $match = $conds !== [] ? '(' . implode(' OR ', $conds) . ')' : '1=1';
        $stmt = getPDO()->prepare('SELECT t.*, c.name AS category_name, c.public_read, m.display_name, m.username FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id JOIN {members} m ON m.id = t.member_id WHERE t.id <> :id AND t.category_id = :cat AND t.status <> \'hidden\' AND t.deleted_at IS NULL'
            . forumArchiveSql($member, 't') . forumApprovalSql($member, 't')
            . ' AND ' . $match . ' ORDER BY t.is_pinned DESC, COALESCE(t.last_post_at, t.created_at) DESC LIMIT ' . (int) $limit);
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $r) {
            if (forumCanReadCategory($member, $r)&&($member===null||forumIsModerator($member)||canViewAuthorContent($member,(int)$r['member_id']))) $out[] = $r;
        }
        return $out;
    } catch (Throwable $ex) { return []; }
}

/* ---------- 16: Alles als gelesen ---------- */

function forumMarkAllRead(int $memberId, int $categoryId = 0): int
{
    try {
        $sql = 'INSERT INTO {forum_topic_reads} (member_id, topic_id, last_read_at) SELECT :m, id, NOW() FROM {forum_topics} WHERE status <> \'hidden\' AND deleted_at IS NULL'
            . ($categoryId > 0 ? ' AND category_id = :c' : '')
            . ' ON DUPLICATE KEY UPDATE last_read_at = NOW()';
        $stmt = getPDO()->prepare($sql);
        $params = [':m' => $memberId];
        if ($categoryId > 0) $params[':c'] = $categoryId;
        $stmt->execute($params);
        return $stmt->rowCount();
    } catch (Throwable $ex) { return 0; }
}

/* ---------- 17: Top-Themen + aktivste Mitglieder der Woche ---------- */

function forumTopWeek(?array $member): array
{
    $out = ['topics' => [], 'members' => []];
    try {
        $stmt = getPDO()->prepare('SELECT t.id, t.member_id, p.member_id AS post_member_id, t.title, t.reply_count, t.views, COUNT(p.id) AS week_posts FROM {forum_topics} t LEFT JOIN {forum_posts} p ON p.topic_id = t.id AND p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND p.status = \'visible\' WHERE t.status <> \'hidden\' AND t.deleted_at IS NULL'
            . forumArchiveSql($member, 't') . forumApprovalSql($member, 't')
            . ' GROUP BY t.id ORDER BY week_posts DESC, t.views DESC LIMIT 5');
        $stmt->execute();
        $out['topics'] = $stmt->fetchAll() ?: [];
        $stmt = getPDO()->prepare('SELECT m.id, m.username, m.display_name, m.avatar_url, COUNT(p.id) AS week_posts FROM {forum_posts} p JOIN {members} m ON m.id = p.member_id JOIN {forum_topics} t ON t.id = p.topic_id WHERE p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND p.status = \'visible\' AND t.deleted_at IS NULL'
            . forumArchiveSql($member, 't') . ' GROUP BY m.id ORDER BY week_posts DESC LIMIT 5');
        $stmt->execute();
        $out['members'] = $stmt->fetchAll() ?: [];
    } catch (Throwable $ex) {}
    return $out;
}

/* ---------- 18: Forum-Statistik (Admin) ---------- */

function forumStats(): array
{
    $one = static function (string $sql): int {
        try { return (int) getPDO()->query($sql)->fetchColumn(); } catch (Throwable $ex) { return 0; }
    };
    return [
        'categories' => $one('SELECT COUNT(*) FROM {forum_categories}'),
        'topics' => $one('SELECT COUNT(*) FROM {forum_topics} WHERE deleted_at IS NULL'),
        'posts' => $one('SELECT COUNT(*) FROM {forum_posts} WHERE deleted_at IS NULL'),
        'pinned' => $one('SELECT COUNT(*) FROM {forum_topics} WHERE is_pinned = 1 AND deleted_at IS NULL'),
        'archived' => $one('SELECT COUNT(*) FROM {forum_topics} WHERE is_archived = 1 AND deleted_at IS NULL'),
        'pending_topics' => $one("SELECT COUNT(*) FROM {forum_topics} WHERE approval_status = 'pending'"),
        'pending_posts' => $one("SELECT COUNT(*) FROM {forum_posts} WHERE approval_status = 'pending'"),
        'polls' => $one('SELECT COUNT(*) FROM {forum_topic_polls}'),
        'poll_votes' => $one('SELECT COUNT(*) FROM {forum_poll_votes}'),
        'warnings' => $one('SELECT COUNT(*) FROM {forum_warnings}'),
        'posting_banned' => $one('SELECT COUNT(*) FROM {members} WHERE forum_posting_banned_until > NOW()'),
        'topics_week' => $one('SELECT COUNT(*) FROM {forum_topics} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)'),
        'posts_week' => $one('SELECT COUNT(*) FROM {forum_posts} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)'),
        'views' => $one('SELECT COALESCE(SUM(views),0) FROM {forum_topics}'),
        'group_mentions' => $one("SELECT COUNT(*) FROM {forum_mention_log} WHERE target_type = 'group'"),
    ];
}

/* ---------- 7+8: Editor-Renderer (Code, Spoiler, Tabellen, Zitate) ---------- */

/** Einfaches Syntax-Highlighting für Code-Blöcke (PHP/JS/CSS/HTML). */
function forumHighlightCode(string $code, string $lang = ''): string
{
    $html = e($code);
    $kw = 'function|return|if|else|elseif|foreach|for|while|class|public|private|protected|static|new|echo|var|let|const|await|async|try|catch|throw|switch|case|break|continue|true|false|null|undefined|SELECT|FROM|WHERE|INSERT|UPDATE|DELETE|JOIN|ORDER|GROUP|LIMIT';
    $pattern = '/(\/\/[^\n]*|#[^\n]*|\/\*.*?\*\/)'
        . '|(&quot;[^&]*?&quot;|\'[^\'\n]*\')'
        . '|(\$[A-Za-z_][A-Za-z0-9_]*)'
        . '|\b(' . $kw . ')\b'
        . '|\b(\d+(?:\.\d+)?)\b/s';
    return preg_replace_callback($pattern, static function (array $m): string {
        if (($m[1] ?? '') !== '') return '<span class="tok-com">' . $m[1] . '</span>';
        if (($m[2] ?? '') !== '') return '<span class="tok-str">' . $m[2] . '</span>';
        if (($m[3] ?? '') !== '') return '<span class="tok-var">' . $m[3] . '</span>';
        if (($m[4] ?? '') !== '') return '<span class="tok-kw">' . $m[4] . '</span>';
        return '<span class="tok-num">' . ($m[5] ?? $m[0]) . '</span>';
    }, $html) ?? $html;
}

/**
 * Beitrags-Text sicher rendern: [code=php], [spoiler], [quote],
 * Markdown-Tabellen (| a | b |), **fett**, *kursiv*, `code`,
 * @Erwähnungen als Profil-Link, Zeilenumbrüche.
 */
function forumRenderContent(string $text, ?array $author = null): string
{
    $blocks = [];
    // v9.2.1: Markdown-Codeblöcke ```php … ``` wie [code=php].
    $text = preg_replace_callback('/```([a-z0-9+#-]*)\n(.*?)```/is',
        static function (array $m) use (&$blocks): string {
            $lang = strtolower((string) ($m[1] ?? ''));
            $raw = trim((string) $m[2], "\n");
            $key = "%%FORUMCODE" . count($blocks) . "%%";
            $blocks[$key] = '<div class="forum-code"><div class="forum-code-head"><span>'
                . e($lang !== '' ? strtoupper($lang) : 'CODE') . '</span>'
                . '<button type="button" class="btn btn-small btn-ghost" data-copy-code>Kopieren</button></div>'
                . '<pre><code>' . forumHighlightCode($raw, $lang) . '</code></pre></div>';
            return $key;
        }, $text) ?? $text;
    $text = preg_replace_callback('/\[code(?:=([a-z0-9+#-]+))?\](.*?)\[\/code\]/is',
        static function (array $m) use (&$blocks): string {
            $lang = strtolower((string) ($m[1] ?? ''));
            $raw = trim((string) $m[2], "\n");
            $key = "%%FORUMCODE" . count($blocks) . "%%";
            $blocks[$key] = '<div class="forum-code"><div class="forum-code-head"><span>'
                . e($lang !== '' ? strtoupper($lang) : 'CODE') . '</span>'
                . '<button type="button" class="btn btn-small btn-ghost" data-copy-code>Kopieren</button></div>'
                . '<pre><code>' . forumHighlightCode($raw, $lang) . '</code></pre></div>';
            return $key;
        }, $text) ?? $text;
    $html = e($text);
    $html = preg_replace_callback('/\[spoiler(?:=([^\]]{1,60}))?\](.*?)\[\/spoiler\]/is',
        static fn(array $m): string => '<details class="forum-spoiler"><summary>👁️ ' . e(trim((string) ($m[1] ?? '')) !== '' ? trim((string) $m[1]) : 'Spoiler anzeigen') . '</summary><div>' . nl2br(trim((string) $m[2])) . '</div></details>', $html) ?? $html;
    $html = preg_replace_callback('/\[quote(?:=([^\]]{1,60}))?\](.*?)\[\/quote\]/is',
        static fn(array $m): string => '<blockquote class="forum-quote">' . (trim((string) ($m[1] ?? '')) !== '' ? '<cite>' . e(trim((string) $m[1])) . ' schrieb:</cite>' : '') . nl2br(trim((string) $m[2])) . '</blockquote>', $html) ?? $html;
    // Markdown-Tabellen: aufeinanderfolgende |-Zeilen.
    $lines = explode("\n", $html);
    $out = []; $table = [];
    $flush = static function () use (&$table, &$out): void {
        if (count($table) >= 2) {
            $rows = [];
            foreach ($table as $i => $row) {
                if (preg_match('/^[\|\s:\-]+$/', $row)) continue;
                $cells = array_map('trim', explode('|', trim($row, '|')));
                $tag = $i === 0 ? 'th' : 'td';
                $rows[] = '<tr>' . implode('', array_map(static fn($c) => '<' . $tag . '>' . $c . '</' . $tag . '>', $cells)) . '</tr>';
            }
            $out[] = '<div class="forum-table-wrap"><table class="forum-table">' . implode('', $rows) . '</table></div>';
        } else {
            foreach ($table as $row) $out[] = $row;
        }
        $table = [];
    };
    foreach ($lines as $line) {
        if (preg_match('/^\s*\|.+\|\s*$/', $line)) { $table[] = trim($line); continue; }
        if ($table !== []) $flush();
        $out[] = $line;
    }
    if ($table !== []) $flush();
    $html = implode("\n", $out);
    $html = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $html) ?? $html;
    $html = preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/', '<em>$1</em>', $html) ?? $html;
    $html = preg_replace('/`([^`\n]+)`/', '<code class="forum-inline-code">$1</code>', $html) ?? $html;
    // v9.3.1: URLs klickbar (externe über Warnseite), Platzhalter gegen Mentions.
    [$html, $extLinkMap] = linkifyHtmlText($html);
    // v9.2.1: @Gruppe nur hervorheben, wenn der Autor Admin/Mod ist
    // (nur dann wurde auch benachrichtigt); sonst plain text.
    $authorIsMod = $author !== null && forumIsModerator($author + ['status' => $author['status'] ?? 'active']);
    $html = preg_replace_callback('/@([A-Za-z0-9_.-]{2,30})/u', static function (array $m) use ($authorIsMod): string {
        $group = forumResolveGroupMention((string) $m[1]);
        if ($group !== null) {
            return $authorIsMod
                ? '<span class="forum-group-mention" title="Gruppen-Erwähnung">👥 @' . e((string) $m[1]) . '</span>'
                : '@' . e((string) $m[1]);
        }
        return '<a class="forum-mention" href="profil.php?user=' . e((string) $m[1]) . '">@' . e((string) $m[1]) . '</a>';
    }, $html) ?? $html;
    $html = nl2br($html);
    foreach ($blocks as $key => $blockHtml) {
        $html = str_replace($key, $blockHtml, $html);
        $html = str_replace(e($key), $blockHtml, $html);
    }
    foreach ($extLinkMap as $key => $anchor) $html = str_replace($key, $anchor, $html);
    return $html;
}

/** Editor-Leiste über Textarea (Code/Spoiler/Zitat/Tabelle/Fett). */
function forumEditorToolbarHtml(string $textareaId): string
{
    $btn = static fn(string $label, string $insert, string $title): string =>
        '<button type="button" class="btn btn-small btn-ghost" data-editor-insert="' . e($insert) . '" data-editor-target="' . e($textareaId) . '" title="' . e($title) . '">' . e($label) . '</button>';
    return '<div class="forum-editor-bar" role="toolbar" aria-label="Formatierung">'
        . $btn('B', '**Text**', 'Fett')
        . $btn('I', '*Text*', 'Kursiv')
        . $btn('</> Code', "[code=php]\n// Code hier\n[/code]", 'Code-Block mit Highlighting')
        . $btn('👁️ Spoiler', '[spoiler]Versteckter Text[/spoiler]', 'Spoiler')
        . $btn('💬 Zitat', '[quote]Zitat[/quote]', 'Zitat-Box')
        . $btn('▦ Tabelle', "| Spalte 1 | Spalte 2 |\n|---|---|\n| Wert | Wert |", 'Tabelle')
        . $btn('@ Erwähnen', '@', 'Mitglied erwähnen; Admin/Mod auch @Mitglied, @Team, @Alle')
        . '</div>';
}
