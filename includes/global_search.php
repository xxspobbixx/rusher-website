<?php
declare(strict_types=1);
// v10.3.0: Globale Suche über Wall, Forum, Gruppen, Clips, Mitglieder,
// Artikel, Projekte und FAQ — mit denselben Privacy-Regeln wie die
// jeweiligen Seiten. Gäste sehen nur öffentliche Inhalte (Artikel,
// Projekte, FAQ); Mitglieder-Inhalte bleiben hinter dem Login.

function globalSearchLike(string $q): string
{
    return '%' . addcslashes($q, '\\%_') . '%';
}

function globalSearchTypes(): array
{
    return ['wall', 'forum', 'gruppe', 'clip', 'mitglied', 'artikel', 'projekt', 'faq'];
}

/**
 * @return array<string, array<int, array{type:string,title:string,text:string,url:string,meta:string,date:string}>>
 *         gruppiert nach Typ, nur nicht-leere Gruppen (bzw. gefilterter Typ).
 */
function globalSearch(string $q, ?array $viewer, string $onlyType = '', int $perType = 10): array
{
    $q = mb_substr(trim($q), 0, 80);
    if (mb_strlen($q) < 2) return [];
    $perType = max(1, min(25, $perType));
    $like = globalSearchLike($q);
    $pdo = getPDO();
    $out = [];
    $want = static fn(string $type): bool => $onlyType === '' || $onlyType === $type;
    $fetch = $perType * 3; // Puffer für Privacy-Filter

    // ---- Öffentlich: Artikel, Projekte, FAQ ----
    if ($want('artikel')) {
        try {
            $st = $pdo->prepare("SELECT slug, title, excerpt AS text, published_at FROM {articles} WHERE visible = 1 AND (title LIKE :q1 ESCAPE '\\\\' OR excerpt LIKE :q2 ESCAPE '\\\\' OR content LIKE :q3 ESCAPE '\\\\') ORDER BY published_at DESC LIMIT :lim");
            $st->bindValue(':q1', $like); $st->bindValue(':q2', $like); $st->bindValue(':q3', $like);
            $st->bindValue(':lim', $perType, PDO::PARAM_INT); $st->execute();
            foreach ($st->fetchAll() as $r) {
                $out['artikel'][] = ['type' => 'artikel', 'title' => (string) $r['title'], 'text' => (string) $r['text'],
                    'url' => 'artikel-detail.php?slug=' . urlencode((string) $r['slug']), 'meta' => t('search.type.artikel'), 'date' => (string) ($r['published_at'] ?? '')];
            }
        } catch (Throwable $ex) {}
    }
    if ($want('projekt')) {
        try {
            $st = $pdo->prepare("SELECT id, title, description AS text, created_at FROM {projects} WHERE visible = 1 AND (title LIKE :q1 ESCAPE '\\\\' OR description LIKE :q2 ESCAPE '\\\\' OR tags LIKE :q3 ESCAPE '\\\\') ORDER BY id DESC LIMIT :lim");
            $st->bindValue(':q1', $like); $st->bindValue(':q2', $like); $st->bindValue(':q3', $like);
            $st->bindValue(':lim', $perType, PDO::PARAM_INT); $st->execute();
            foreach ($st->fetchAll() as $r) {
                $out['projekt'][] = ['type' => 'projekt', 'title' => (string) $r['title'], 'text' => (string) $r['text'],
                    'url' => 'projekte.php', 'meta' => t('search.type.projekt'), 'date' => (string) ($r['created_at'] ?? '')];
            }
        } catch (Throwable $ex) {}
    }
    if ($want('faq')) {
        try {
            $st = $pdo->prepare("SELECT id, question AS title, answer AS text FROM {faq} WHERE visible = 1 AND (question LIKE :q1 ESCAPE '\\\\' OR answer LIKE :q2 ESCAPE '\\\\') ORDER BY sort_order ASC LIMIT :lim");
            $st->bindValue(':q1', $like); $st->bindValue(':q2', $like);
            $st->bindValue(':lim', $perType, PDO::PARAM_INT); $st->execute();
            foreach ($st->fetchAll() as $r) {
                $out['faq'][] = ['type' => 'faq', 'title' => (string) $r['title'], 'text' => (string) $r['text'],
                    'url' => 'faq.php', 'meta' => t('search.type.faq'), 'date' => ''];
            }
        } catch (Throwable $ex) {}
    }

    if ($viewer === null) return $out; // Mitglieder-Inhalte nur eingeloggt

    // ---- Wall (inkl. Umfrage-Fragen/-Antworten) ----
    if ($want('wall')) {
        try {
            $pollJoin = function_exists('wallPollTablesExist') && wallPollTablesExist();
            $sql = "SELECT p.*, m.username, m.display_name" . ($pollJoin ? ", wp.question AS poll_question" : ", '' AS poll_question")
                . " FROM {wall_posts} p JOIN {members} m ON m.id = p.member_id"
                . ($pollJoin ? " LEFT JOIN {wall_polls} wp ON wp.post_id = p.id LEFT JOIN {wall_poll_options} wpo ON wpo.poll_id = wp.id" : '')
                . " WHERE p.status = 'visible' AND (p.content LIKE :q1 ESCAPE '\\\\'"
                . ($pollJoin ? " OR wp.question LIKE :q2 ESCAPE '\\\\' OR wpo.label LIKE :q3 ESCAPE '\\\\'" : '')
                . ") GROUP BY p.id ORDER BY p.created_at DESC, p.id DESC LIMIT :lim";
            $st = $pdo->prepare($sql);
            $st->bindValue(':q1', $like);
            if ($pollJoin) { $st->bindValue(':q2', $like); $st->bindValue(':q3', $like); }
            $st->bindValue(':lim', $fetch, PDO::PARAM_INT); $st->execute();
            foreach ($st->fetchAll() as $r) {
                if (!canViewWallPostRow($viewer, $r)) continue;
                $isAnon = !empty($r['anonymous']) && (int) $r['member_id'] !== (int) $viewer['id']
                    && !(function_exists('isCommunityModerator') && isCommunityModerator());
                $title = $isAnon ? t('search.anonymous_post') : t('search.wall_by', ['name' => (string) $r['display_name']]);
                $text = trim((string) $r['content']);
                if (!empty($r['poll_question'])) {
                    $text = trim(t('search.poll') . ': ' . (string) $r['poll_question'] . ($text !== '' ? ' — ' . $text : ''));
                }
                $out['wall'][] = ['type' => 'wall', 'title' => $title, 'text' => $text,
                    'url' => 'wall.php?id=' . (int) $r['id'], 'meta' => t('search.type.wall'), 'date' => (string) $r['created_at']];
                if (count($out['wall']) >= $perType) break;
            }
        } catch (Throwable $ex) {}
    }

    // ---- Forum (bestehende Suche mit Kategorie-/Archiv-/Privacy-Regeln) ----
    if ($want('forum') && function_exists('searchForum')) {
        try {
            foreach (array_slice(searchForum($q, $viewer), 0, $perType) as $r) {
                $out['forum'][] = ['type' => 'forum', 'title' => (string) $r['title'], 'text' => (string) $r['text'],
                    'url' => (string) $r['url'], 'meta' => t('search.type.forum') . (!empty($r['category_name']) ? ' · ' . (string) $r['category_name'] : ''), 'date' => ''];
            }
        } catch (Throwable $ex) {}
    }

    // ---- Gruppen + Gruppenbeiträge ----
    if ($want('gruppe')) {
        try {
            $st = $pdo->prepare("SELECT s.*, (SELECT COUNT(*) FROM {squad_memberships} sm WHERE sm.squad_id = s.id AND sm.status = 'active') AS member_count,
                (SELECT sm2.role FROM {squad_memberships} sm2 WHERE sm2.squad_id = s.id AND sm2.member_id = :me AND sm2.status = 'active' LIMIT 1) AS my_role
                FROM {squads} s WHERE s.name LIKE :q1 ESCAPE '\\\\' OR s.description LIKE :q2 ESCAPE '\\\\' OR s.tags LIKE :q3 ESCAPE '\\\\' OR s.category LIKE :q4 ESCAPE '\\\\' OR s.game LIKE :q5 ESCAPE '\\\\'
                ORDER BY member_count DESC, s.id DESC LIMIT :lim");
            $st->bindValue(':me', (int) $viewer['id'], PDO::PARAM_INT);
            foreach ([':q1', ':q2', ':q3', ':q4', ':q5'] as $k) $st->bindValue($k, $like);
            $st->bindValue(':lim', $fetch, PDO::PARAM_INT); $st->execute();
            foreach ($st->fetchAll() as $r) {
                $membership = !empty($r['my_role']) ? ['role' => $r['my_role'], 'status' => 'active'] : null;
                if (function_exists('groupCanView') && !groupCanView($r, $membership, $viewer)) continue;
                $out['gruppe'][] = ['type' => 'gruppe', 'title' => (string) $r['name'],
                    'text' => trim((string) $r['description']),
                    'url' => 'gruppe.php?id=' . (int) $r['id'],
                    'meta' => t('search.type.gruppe') . ' · ' . t('search.members_count', ['n' => (int) $r['member_count']]),
                    'date' => (string) ($r['created_at'] ?? '')];
                if (count($out['gruppe']) >= $perType) break;
            }
            // Gruppenbeiträge nur, wenn Inhalte sichtbar sind (öffentlich oder Mitglied).
            if (count($out['gruppe'] ?? []) < $perType) {
                $st = $pdo->prepare("SELECT sp.*, s.name AS group_name, s.visibility, m.display_name,
                    (SELECT sm2.role FROM {squad_memberships} sm2 WHERE sm2.squad_id = s.id AND sm2.member_id = :me AND sm2.status = 'active' LIMIT 1) AS my_role
                    FROM {squad_posts} sp JOIN {squads} s ON s.id = sp.squad_id JOIN {members} m ON m.id = sp.member_id
                    WHERE sp.status = 'visible' AND (sp.content LIKE :q1 ESCAPE '\\\\' OR sp.poll_question LIKE :q2 ESCAPE '\\\\')
                    ORDER BY sp.created_at DESC LIMIT :lim");
                $st->bindValue(':me', (int) $viewer['id'], PDO::PARAM_INT);
                $st->bindValue(':q1', $like); $st->bindValue(':q2', $like);
                $st->bindValue(':lim', $fetch, PDO::PARAM_INT); $st->execute();
                foreach ($st->fetchAll() as $r) {
                    $membership = !empty($r['my_role']) ? ['role' => $r['my_role'], 'status' => 'active'] : null;
                    $group = ['visibility' => (string) $r['visibility']];
                    if (function_exists('groupCanSeeContent') && !groupCanSeeContent($group, $membership, $viewer)) continue;
                    if (!canViewAuthorContent($viewer, (int) $r['member_id'])) continue;
                    $text = trim((string) $r['content']);
                    if (!empty($r['poll_question'])) $text = trim(t('search.poll') . ': ' . (string) $r['poll_question'] . ($text !== '' ? ' — ' . $text : ''));
                    $out['gruppe'][] = ['type' => 'gruppe',
                        'title' => t('search.group_post', ['group' => (string) $r['group_name']]),
                        'text' => $text, 'url' => 'gruppe.php?id=' . (int) $r['squad_id'],
                        'meta' => t('search.type.gruppe'), 'date' => (string) $r['created_at']];
                    if (count($out['gruppe']) >= $perType) break;
                }
            }
        } catch (Throwable $ex) {}
    }

    // ---- Clips ----
    if ($want('clip')) {
        try {
            $st = $pdo->prepare("SELECT c.*, m.username, m.display_name FROM {clips} c JOIN {members} m ON m.id = c.member_id
                WHERE c.visible = 1 AND (c.title LIKE :q1 ESCAPE '\\\\' OR c.caption LIKE :q2 ESCAPE '\\\\' OR c.hashtags LIKE :q3 ESCAPE '\\\\' OR c.game LIKE :q4 ESCAPE '\\\\')
                ORDER BY c.created_at DESC, c.id DESC LIMIT :lim");
            foreach ([':q1', ':q2', ':q3', ':q4'] as $k) $st->bindValue($k, $like);
            $st->bindValue(':lim', $fetch, PDO::PARAM_INT); $st->execute();
            foreach ($st->fetchAll() as $r) {
                if (!canViewAuthorContent($viewer, (int) $r['member_id'])) continue;
                $out['clip'][] = ['type' => 'clip', 'title' => (string) $r['title'],
                    'text' => trim((string) ($r['caption'] ?? '') . ' ' . (string) ($r['hashtags'] ?? '')),
                    'url' => 'clips.php?clip=' . (int) $r['id'],
                    'meta' => t('search.type.clip') . ' · ' . (string) $r['display_name'],
                    'date' => (string) $r['created_at']];
                if (count($out['clip']) >= $perType) break;
            }
        } catch (Throwable $ex) {}
    }

    // ---- Mitglieder (nie E-Mail; Privacy-Suche + Block/Stumm) ----
    if ($want('mitglied')) {
        try {
            $st = $pdo->prepare("SELECT id, username, display_name, bio, favorite_game, status, created_at FROM {members}
                WHERE status = 'active' AND (username LIKE :q1 ESCAPE '\\\\' OR display_name LIKE :q2 ESCAPE '\\\\' OR bio LIKE :q3 ESCAPE '\\\\' OR favorite_game LIKE :q4 ESCAPE '\\\\')
                ORDER BY (username LIKE :exact ESCAPE '\\\\') DESC, display_name ASC LIMIT :lim");
            foreach ([':q1', ':q2', ':q3', ':q4'] as $k) $st->bindValue($k, $like);
            $st->bindValue(':exact', addcslashes($q, '\\%_') . '%');
            $st->bindValue(':lim', $fetch, PDO::PARAM_INT); $st->execute();
            foreach ($st->fetchAll() as $r) {
                if (!searchVisibleTo($viewer, $r)) continue;
                if ((int) $r['id'] !== (int) $viewer['id']
                    && (isBlockedBetween((int) $viewer['id'], (int) $r['id']) || isMutedBy((int) $viewer['id'], (int) $r['id']))) continue;
                $text = trim((string) $r['bio']);
                if (!empty($r['favorite_game'])) $text = trim($text . ($text !== '' ? ' · ' : '') . '🎮 ' . (string) $r['favorite_game']);
                $out['mitglied'][] = ['type' => 'mitglied',
                    'title' => (string) $r['display_name'] . ' (@' . (string) $r['username'] . ')',
                    'text' => $text, 'url' => 'profil.php?user=' . urlencode((string) $r['username']),
                    'meta' => t('search.type.mitglied'), 'date' => (string) $r['created_at']];
                if (count($out['mitglied']) >= $perType) break;
            }
        } catch (Throwable $ex) {}
    }

    // Reihenfolge wie in den Tabs.
    $ordered = [];
    foreach (globalSearchTypes() as $type) {
        if (!empty($out[$type])) $ordered[$type] = $out[$type];
    }
    return $ordered;
}

function globalSearchCount(array $grouped): int
{
    $n = 0;
    foreach ($grouped as $items) $n += count($items);
    return $n;
}

/** Suchbegriff im Text hervorheben (erst escapen, dann <mark>). */
function globalSearchHighlight(string $text, string $q): string
{
    $escaped = e($text);
    $q = trim($q);
    if ($q === '') return $escaped;
    $pattern = '/' . preg_quote(e($q), '/') . '/iu';
    return (string) preg_replace($pattern, '<mark>$0</mark>', $escaped);
}
