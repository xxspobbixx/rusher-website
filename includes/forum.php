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
    $stmt = getPDO()->query('SELECT c.*, (SELECT COUNT(*) FROM {forum_topics} t WHERE t.category_id = c.id AND t.status <> \'hidden\') AS topics, (SELECT COUNT(*) FROM {forum_posts} p JOIN {forum_topics} t ON t.id = p.topic_id WHERE t.category_id = c.id AND p.status = \'visible\') AS posts FROM {forum_categories} c WHERE c.visible = 1 ORDER BY c.sort_order ASC, c.id ASC');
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
function getForumTopics(int $categoryId, int $limit = 30, int $offset = 0, int $viewerId = 0): array
{
    // v6.8: Shadow-Ban — Themen shadow-gebannter Autoren sieht nur der Autor.
    $stmt = getPDO()->prepare('SELECT t.*, m.username, m.display_name, m.group_id, m.role, m.verified, lm.display_name AS last_display_name FROM {forum_topics} t JOIN {members} m ON m.id = t.member_id LEFT JOIN {members} lm ON lm.id = t.last_post_member_id WHERE t.category_id = :c AND t.status <> \'hidden\' AND ' . shadowBanWhere('m') . ' ORDER BY t.is_pinned DESC, COALESCE(t.last_post_at, t.created_at) DESC, t.id DESC LIMIT :lim OFFSET :off');
    $stmt->bindValue(':c', $categoryId, PDO::PARAM_INT);
    $stmt->bindValue(':sb_me', $viewerId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/** Anzahl sichtbarer Themen in einer Kategorie. */
function countForumTopics(int $categoryId): int
{
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {forum_topics} WHERE category_id = :c AND status <> \'hidden\'');
    $stmt->execute([':c' => $categoryId]);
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
        $stmt = $pdo->prepare('SELECT p.*, m.username, m.display_name, m.group_id, m.role, m.verified FROM {forum_posts} p JOIN {members} m ON m.id = p.member_id WHERE p.topic_id = :t ORDER BY p.created_at ASC, p.id ASC');
        $stmt->execute([':t' => $topicId]);
    } else {
        // v6.8: Shadow-Ban — Antworten shadow-gebannter Autoren sieht nur der Autor.
        $stmt = $pdo->prepare('SELECT p.*, m.username, m.display_name, m.group_id, m.role, m.verified FROM {forum_posts} p JOIN {members} m ON m.id = p.member_id WHERE p.topic_id = :t AND p.status = \'visible\' AND ' . shadowBanWhere('m') . ' ORDER BY p.created_at ASC, p.id ASC');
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
function searchForum(string $q, ?array $member): array
{
    $q = trim($q);
    if ($q === '') {
        return [];
    }
    $like = '%' . $q . '%';
    $pdo = getPDO();
    $results = [];
    // v6.8: Shadow-Ban auch in der Forum-Suche (Autor sieht eigene Themen).
    $shadow = shadowBanColumnExists() ? ' AND (m.shadow_banned = 0 OR m.id = :sb_me)' : '';
    $stmt = $pdo->prepare('SELECT t.id, t.title, t.category_id, c.name AS category_name, c.public_read, p.content AS text FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id JOIN {forum_posts} p ON p.topic_id = t.id JOIN {members} m ON m.id = t.member_id WHERE t.status <> \'hidden\' AND p.status = \'visible\'' . $shadow . ' AND (t.title LIKE :q1 OR p.content LIKE :q2) GROUP BY t.id ORDER BY t.last_post_at DESC, t.id DESC LIMIT 20');
    $stmt->execute([':q1' => $like, ':q2' => $like, ':sb_me' => (int) ($member['id'] ?? 0)]);
    foreach ($stmt->fetchAll() as $r) {
        if (!forumCanReadCategory($member, $r)) {
            continue;
        }
        $results[] = ['type' => 'Forum', 'title' => (string) $r['title'], 'text' => (string) $r['text'], 'url' => 'forum-thema.php?id=' . (int) $r['id']];
    }
    return $results;
}

/** Thema komplett löschen (Beiträge + Gelesen-Markierungen + Meldungen). */
function deleteForumTopicCompletely(int $topicId): void
{
    $pdo = getPDO();
    $pdo->prepare('DELETE FROM {forum_posts} WHERE topic_id = :t')->execute([':t' => $topicId]);
    $pdo->prepare('DELETE FROM {forum_topic_reads} WHERE topic_id = :t')->execute([':t' => $topicId]);
    $pdo->prepare("DELETE FROM {reports} WHERE target_type = 'forum_thema' AND target_id = :t")->execute([':t' => $topicId]);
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
    $pdo->prepare('DELETE FROM {forum_posts} WHERE id = :id')->execute([':id' => $postId]);
    $pdo->prepare("DELETE FROM {reports} WHERE target_type = 'forum_antwort' AND target_id = :id")->execute([':id' => $postId]);
    refreshForumTopicStats((int) $post['topic_id']);
}
