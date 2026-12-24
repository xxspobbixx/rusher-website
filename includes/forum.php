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
    if (!empty($category['public_read'])) {
        return true;
    }
    return memberCan($member, 'forum_read');
}

/** Darf dieses Mitglied im Forum schreiben? */
function forumCanPost(?array $member): bool
{
    return memberCan($member, 'forum_post');
}

/** Ist das Mitglied Forum-Moderator (Admin/Mod-Gruppe)? */
function forumIsModerator(?array $member): bool
{
    return memberCan($member, 'forum_moderate');
}

/** Alle sichtbaren Kategorien (mit Themen-/Beitrags-Zähler). */
function getForumCategories(): array
{
    $stmt = getPDO()->query('SELECT c.*, (SELECT COUNT(*) FROM {forum_topics} t WHERE t.category_id = c.id AND t.status <> \'hidden\') AS topics, (SELECT COUNT(*) FROM {forum_posts} p JOIN {forum_topics} t ON t.id = p.topic_id WHERE t.category_id = c.id AND p.status = \'visible\') AS posts, (SELECT t2.title FROM {forum_topics} t2 WHERE t2.category_id = c.id AND t2.status <> \'hidden\' ORDER BY COALESCE(t2.last_post_at, t2.created_at) DESC, t2.id DESC LIMIT 1) AS last_title, (SELECT t2.id FROM {forum_topics} t2 WHERE t2.category_id = c.id AND t2.status <> \'hidden\' ORDER BY COALESCE(t2.last_post_at, t2.created_at) DESC, t2.id DESC LIMIT 1) AS last_topic_id, (SELECT lm.display_name FROM {forum_topics} t2 LEFT JOIN {members} lm ON lm.id = t2.last_post_member_id WHERE t2.category_id = c.id AND t2.status <> \'hidden\' ORDER BY COALESCE(t2.last_post_at, t2.created_at) DESC, t2.id DESC LIMIT 1) AS last_author, (SELECT t2.last_post_at FROM {forum_topics} t2 WHERE t2.category_id = c.id AND t2.status <> \'hidden\' ORDER BY COALESCE(t2.last_post_at, t2.created_at) DESC, t2.id DESC LIMIT 1) AS last_at FROM {forum_categories} c WHERE c.visible = 1 ORDER BY c.sort_order ASC, c.id ASC');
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
function getForumTopics(int $categoryId, int $limit = 30, int $offset = 0, int $viewerId = 0, string $filter = 'alle', string $tag = ''): array
{
    $filterSql = match ($filter) {
        'offen' => " AND t.status = 'open' AND t.is_archived = 0 AND t.is_locked = 0",
        'geloest' => ' AND (t.is_solved = 1 OR t.best_post_id IS NOT NULL)',
        'archiviert' => ' AND t.is_archived = 1',
        'geschlossen' => " AND t.status = 'closed'",
        'hervorgehoben' => ' AND t.is_featured = 1',
        'lesezeichen' => ' AND EXISTS(SELECT 1 FROM {forum_bookmarks} b WHERE b.topic_id = t.id AND b.member_id = :sb_me)',
        default => '',
    };
    $tagSql = $tag !== '' ? " AND FIND_IN_SET(:tag, t.tags)" : '';
    // v6.8: Shadow-Ban — Themen shadow-gebannter Autoren sieht nur der Autor.
    $stmt = getPDO()->prepare('SELECT t.*, m.username, m.display_name, m.group_id, m.role, m.verified, m.avatar_url, lm.display_name AS last_display_name, lm.username AS last_username, lm.avatar_url AS last_avatar FROM {forum_topics} t JOIN {members} m ON m.id = t.member_id LEFT JOIN {members} lm ON lm.id = t.last_post_member_id WHERE t.category_id = :c AND t.status <> \'hidden\' AND ' . shadowBanWhere('m') . ' ORDER BY t.is_pinned DESC, COALESCE(t.last_post_at, t.created_at) DESC, t.id DESC LIMIT :lim OFFSET :off');
    $stmt->bindValue(':c', $categoryId, PDO::PARAM_INT);
    $stmt->bindValue(':sb_me', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    if ($tag !== '') $stmt->bindValue(':tag', $tag);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Anzahl sichtbarer Themen in einer Kategorie. */
function countForumTopics(int $categoryId, string $filter = 'alle', string $tag = '', int $viewerId = 0): int
{
    $filterSql = match ($filter) {
        'offen' => " AND status = 'open' AND is_archived = 0 AND is_locked = 0",
        'geloest' => ' AND (is_solved = 1 OR best_post_id IS NOT NULL)',
        'archiviert' => ' AND is_archived = 1',
        'geschlossen' => " AND status = 'closed'",
        'hervorgehoben' => ' AND is_featured = 1',
        'lesezeichen' => ' AND EXISTS(SELECT 1 FROM {forum_bookmarks} b WHERE b.topic_id = forum_topics.id AND b.member_id = :v)',
        default => '',
    };
    $tagSql = $tag !== '' ? ' AND FIND_IN_SET(:tag, tags)' : '';
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {forum_topics} WHERE category_id = :c AND status <> \'hidden\' AND deleted_at IS NULL' . $filterSql . $tagSql);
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
    return $stmt->fetchAll();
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
        $topics = getPDO()->query('SELECT t.* FROM {forum_topics} t WHERE t.status <> \'hidden\'')->fetchAll();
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
    $stmt = $pdo->prepare('SELECT t.id, t.title, t.tags, t.is_solved, t.is_archived, t.is_featured, t.best_post_id, t.category_id, c.name AS category_name, c.public_read, p.content AS text FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id JOIN {forum_posts} p ON p.topic_id = t.id JOIN {members} m ON m.id = t.member_id WHERE t.status <> \'hidden\' AND t.deleted_at IS NULL AND p.status = \'visible\' AND p.deleted_at IS NULL' . $shadow . $filterSql . ' AND (:q3 = \'%%\' OR t.title LIKE :q1 OR p.content LIKE :q2) GROUP BY t.id ORDER BY t.is_featured DESC, t.last_post_at DESC, t.id DESC LIMIT 30');
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $r) {
        if (!forumCanReadCategory($member, $r)) {
            continue;
        }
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
    if (!empty($t['is_featured'])) $out .= ' <span class="forum-badge forum-badge-featured">⭐ HERVORGEHOBEN</span>';
    if (!empty($t['is_pinned'])) $out .= ' <span class="forum-badge forum-badge-pinned">📌 ANGEHEFTET</span>';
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
    foreach (array_unique($ids) as $mid) {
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
        $stmt = getPDO()->prepare('SELECT t.* FROM {forum_topics} t WHERE t.category_id = :c AND t.status <> \'hidden\' AND t.deleted_at IS NULL');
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
        $stmt = getPDO()->prepare('SELECT t.*, c.name AS category_name, c.public_read, m.display_name, m.username FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id JOIN {members} m ON m.id = t.member_id WHERE t.is_featured = 1 AND t.status <> \'hidden\' AND t.deleted_at IS NULL ORDER BY COALESCE(t.last_post_at, t.created_at) DESC LIMIT :lim');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $r) {
            if (forumCanReadCategory($member, $r)) $out[] = $r;
        }
        return $out;
    } catch (Throwable $ex) { return []; }
}
