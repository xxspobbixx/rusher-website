<?php
// v8.3.0: Clips (TikTok-Style) + Video-Stories + Wall-Verknüpfung.
// Frisch gebaut; test.srv-src.de war nur Design-Vorbild.
declare(strict_types=1);

function clipsTableExists(string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{' . $table . '}')]);
        $cache[$table] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $cache[$table] = false;
    }
    return $cache[$table];
}

function clipsColumnExists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{' . $table . '}'), ':c' => $column]);
        $cache[$key] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

/** Hashtags aus Text normalisieren: "#Gaming #clutch" -> "gaming,clutch" */
function clipsNormalizeTags(string $raw): string
{
    $tags = [];
    foreach (preg_split('/[\s,]+/u', $raw) ?: [] as $part) {
        $tag = mb_strtolower(ltrim(trim($part), '#'), 'UTF-8');
        $tag = preg_replace('/[^a-z0-9_\-äöüß]/u', '', $tag) ?? '';
        if ($tag !== '' && mb_strlen($tag) <= 40) {
            $tags[$tag] = true;
        }
        if (count($tags) >= 8) {
            break;
        }
    }
    return implode(',', array_keys($tags));
}

/** Video-Upload (MP4/WebM/MOV) mit Größenlimit, gehärtet per MIME-Check. */
function clipsHandleVideoUpload(array $file, int $memberId, string $subdir, int $maxMb): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $code = (int) ($file['error'] ?? 0);
        return ['ok' => false, 'error' => in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'Das Video ist zu groß für den Server (Upload-Limit).'
            : 'Der Video-Upload ist fehlgeschlagen.'];
    }
    if ((int) ($file['size'] ?? 0) > $maxMb * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Das Video darf höchstens ' . $maxMb . ' MB groß sein.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Der Video-Upload ist fehlgeschlagen.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) ($finfo->file($tmp) ?: '');
    $allowed = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'video/x-m4v' => 'mp4'];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Nur MP4-, WebM- oder MOV-Videos sind erlaubt.'];
    }
    $dir = __DIR__ . '/../uploads/' . $subdir;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'error' => 'Der Upload-Ordner konnte nicht angelegt werden.'];
    }
    $name = $subdir . '_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Das Video konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/' . $subdir . '/' . $name];
}

/** Cover-Bild (clientseitig aus dem Video gegriffen), JPG/PNG/WebP, max. 3 MB. */
function clipsHandleCoverUpload(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['ok' => true, 'path' => '']; // Cover ist optional — nie den Clip blockieren.
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => true, 'path' => ''];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) ($finfo->file($tmp) ?: '');
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        return ['ok' => true, 'path' => ''];
    }
    $dir = __DIR__ . '/../uploads/clips';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => true, 'path' => ''];
    }
    $name = 'cover_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => true, 'path' => ''];
    }
    return ['ok' => true, 'path' => 'uploads/clips/' . $name];
}

/**
 * Feed-Abfrage. $tab: fuer-dich|folge|neu|meine|gespeichert|featured
 * Sortierung Für dich: Featured + Engagement (Likes/Kommentare/Views) + Frische.
 */
function clipsFeed(int $viewerId, string $tab, string $query, string $tag, int $limit, int $offset, int $singleId = 0): array
{
    $pdo = getPDO();
    $limit = max(1, min(20, $limit));
    $offset = max(0, $offset);
    $where = ["c.visible = 1", "m.status = 'active'"];
    $params = [':me' => $viewerId];
    if (clipsColumnExists('clips', 'visibility')) {
        $where[] = "(c.visibility = 'members' OR c.visibility = 'public' OR c.member_id = :mev)";
        $params[':mev'] = $viewerId;
    }
    // Blockierungen beidseitig respektieren.
    $where[] = 'NOT EXISTS (SELECT 1 FROM {blocks} b WHERE (b.blocker_id = :meb AND b.blocked_id = c.member_id) OR (b.blocker_id = c.member_id AND b.blocked_id = :meb2))';
    $params[':meb'] = $viewerId;
    $params[':meb2'] = $viewerId;
    if ($singleId > 0) {
        $where[] = 'c.id = :single';
        $params[':single'] = $singleId;
    }
    if ($tab === 'folge' && clipsTableExists('member_follows')) {
        $where[] = 'EXISTS (SELECT 1 FROM {member_follows} f WHERE f.follower_id = :mef AND f.followed_id = c.member_id)';
        $params[':mef'] = $viewerId;
    } elseif ($tab === 'meine') {
        $where[] = 'c.member_id = :mem';
        $params[':mem'] = $viewerId;
    } elseif ($tab === 'gespeichert' && clipsTableExists('clip_saves')) {
        $where[] = 'EXISTS (SELECT 1 FROM {clip_saves} s WHERE s.member_id = :mes AND s.clip_id = c.id)';
        $params[':mes'] = $viewerId;
    } elseif ($tab === 'featured') {
        $where[] = 'c.featured = 1';
    }
    if ($tag !== '' && clipsColumnExists('clips', 'hashtags')) {
        $where[] = 'FIND_IN_SET(:tag, c.hashtags) > 0';
        $params[':tag'] = $tag;
    }
    if ($query !== '') {
        $where[] = '(c.title LIKE :q OR m.username LIKE :q2 OR m.display_name LIKE :q3)';
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';
        $params[':q'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }
    $order = match ($tab) {
        'neu', 'meine', 'gespeichert' => 'c.created_at DESC, c.id DESC',
        default => 'c.featured DESC, ((SELECT COUNT(*) FROM {clip_likes} l WHERE l.clip_id = c.id) * 3'
            . ' + (SELECT COUNT(*) FROM {clip_comments} cc WHERE cc.clip_id = c.id) * 2'
            . ' + c.views / 10) DESC, c.created_at DESC, c.id DESC',
    };
    if ($singleId > 0) {
        $order = 'c.id DESC';
    }
    $sql = 'SELECT c.*, m.username, m.display_name, m.avatar_url, m.points, m.verified,'
        . ' (SELECT COUNT(*) FROM {clip_likes} l WHERE l.clip_id = c.id) AS like_count,'
        . ' (SELECT COUNT(*) FROM {clip_comments} cc WHERE cc.clip_id = c.id) AS comment_count,'
        . ' EXISTS (SELECT 1 FROM {clip_likes} l2 WHERE l2.clip_id = c.id AND l2.member_id = :me) AS liked_by_me'
        . (clipsTableExists('clip_saves') ? ', EXISTS (SELECT 1 FROM {clip_saves} s2 WHERE s2.clip_id = c.id AND s2.member_id = :mes2) AS saved_by_me' : ', 0 AS saved_by_me')
        . (clipsTableExists('member_follows') ? ', EXISTS (SELECT 1 FROM {member_follows} f2 WHERE f2.follower_id = :mef2 AND f2.followed_id = c.member_id) AS following_author' : ', 0 AS following_author')
        . ' FROM {clips} c JOIN {members} m ON m.id = c.member_id'
        . ' WHERE ' . implode(' AND ', $where)
        . ' ORDER BY ' . $order . ' LIMIT :lim OFFSET :off';
    if (clipsTableExists('clip_saves')) {
        $params[':mes2'] = $viewerId;
    }
    if (clipsTableExists('member_follows')) {
        $params[':mef2'] = $viewerId;
    }
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return privacyFilterRows(['id'=>$viewerId,'status'=>'active'],$stmt->fetchAll(),'member_id','privacy_posts');
}

function clipsCount(int $viewerId, string $tab, string $query, string $tag): int
{
    // Für has_more reicht limit+1 in der Seite; hier nur grobe Gesamtzahl für UI.
    try {
        return count(clipsFeed($viewerId, $tab, $query, $tag, 20, 0));
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Aufruf zählen — ein View je Mitglied und Clip (Dedupe), eigene Clips zählen nicht. */
function clipsRecordView(int $viewerId, int $clipId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT member_id, views FROM {clips} WHERE id = :id AND visible = 1 LIMIT 1');
    $stmt->execute([':id' => $clipId]);
    $clip = $stmt->fetch();
    if ($clip === false || !canViewAuthorContent(['id'=>$viewerId,'status'=>'active'],(int)$clip['member_id'],'privacy_posts')) {
        return ['ok' => false, 'error' => 'Clip nicht gefunden.'];
    }
    $views = (int) $clip['views'];
    if ((int) $clip['member_id'] !== $viewerId && clipsTableExists('clip_views')) {
        $ins = $pdo->prepare('INSERT IGNORE INTO {clip_views} (clip_id, member_id) VALUES (:c, :m)');
        $ins->execute([':c' => $clipId, ':m' => $viewerId]);
        if ($ins->rowCount() > 0) {
            $pdo->prepare('UPDATE {clips} SET views = views + 1 WHERE id = :id')->execute([':id' => $clipId]);
            $views++;
        }
    }
    return ['ok' => true, 'views' => $views];
}

function clipsToggleSave(int $memberId, int $clipId): array
{
    if (!clipsTableExists('clip_saves')) {
        return ['ok' => false, 'error' => 'Speichern ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id FROM {clip_saves} WHERE clip_id = :c AND member_id = :m LIMIT 1');
    $stmt->execute([':c' => $clipId, ':m' => $memberId]);
    if ($stmt->fetch() !== false) {
        $pdo->prepare('DELETE FROM {clip_saves} WHERE clip_id = :c AND member_id = :m')->execute([':c' => $clipId, ':m' => $memberId]);
        return ['ok' => true, 'saved' => false];
    }
    $cs=$pdo->prepare('SELECT member_id FROM {clips} WHERE id=:c AND visible=1 LIMIT 1');$cs->execute([':c'=>$clipId]);$clip=$cs->fetch();if(!$clip||!canViewAuthorContent(['id'=>$memberId,'status'=>'active'],(int)$clip['member_id'],'privacy_posts'))return ['ok'=>false,'error'=>'Clip nicht sichtbar.'];
    $pdo->prepare('INSERT IGNORE INTO {clip_saves} (clip_id, member_id) VALUES (:c, :m)')->execute([':c' => $clipId, ':m' => $memberId]);
    return ['ok' => true, 'saved' => true];
}

function clipsToggleFollow(int $followerId, int $followedId): array
{
    if ($followerId === $followedId) {
        return ['ok' => false, 'error' => 'Du kannst dir nicht selbst folgen.'];
    }
    if (!clipsTableExists('member_follows')) {
        return ['ok' => false, 'error' => 'Folgen ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    if(!canViewAuthorContent(['id'=>$followerId,'status'=>'active'],$followedId,'privacy_search'))return ['ok'=>false,'error'=>'Profil nicht sichtbar.'];
    $stmt = $pdo->prepare('SELECT id FROM {member_follows} WHERE follower_id = :a AND followed_id = :b LIMIT 1');
    $stmt->execute([':a' => $followerId, ':b' => $followedId]);
    if ($stmt->fetch() !== false) {
        $pdo->prepare('DELETE FROM {member_follows} WHERE follower_id = :a AND followed_id = :b')->execute([':a' => $followerId, ':b' => $followedId]);
        return ['ok' => true, 'following' => false];
    }
    $pdo->prepare('INSERT IGNORE INTO {member_follows} (follower_id, followed_id) VALUES (:a, :b)')->execute([':a' => $followerId, ':b' => $followedId]);
    if (function_exists('notifyMember')) {
        try {
            notifyMember($followedId, 'follow', $followerId, null, 'folgt dir jetzt und sieht deine Clips im „Folge ich“-Feed.', 'clips.php');
        } catch (Throwable $ex) {
        }
    }
    if (function_exists('v70CheckBadges')) { try { v70CheckBadges($followerId); v70CheckBadges($followedId); } catch (Throwable $ex) {} } // v8.7.0 Folge-Badges
    return ['ok' => true, 'following' => true];
}

/**
 * Clip auf die Wall reposten (schöne Vorschau-Karte über wall_posts.clip_id).
 * Ein Repost je Mitglied und Clip; eigener Auto-Post zählt nicht als Repost.
 */
function clipsRepostToWall(int $memberId, int $clipId): array
{
    $pdo = getPDO();
    if (!clipsColumnExists('wall_posts', 'clip_id')) {
        return ['ok' => false, 'error' => 'Wall-Verknüpfung ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $stmt = $pdo->prepare('SELECT c.*, m.username FROM {clips} c JOIN {members} m ON m.id = c.member_id WHERE c.id = :id AND c.visible = 1 LIMIT 1');
    $stmt->execute([':id' => $clipId]);
    $clip = $stmt->fetch();
    if ($clip === false || !canViewAuthorContent(['id'=>$memberId,'status'=>'active'],(int)$clip['member_id'],'privacy_posts')) {
        return ['ok' => false, 'error' => 'Clip nicht gefunden.'];
    }
    $dup = $pdo->prepare('SELECT id FROM {wall_posts} WHERE member_id = :m AND clip_id = :c AND status = \'visible\' LIMIT 1');
    $dup->execute([':m' => $memberId, ':c' => $clipId]);
    if ($dup->fetch() !== false) {
        return ['ok' => true, 'already' => true, 'msg' => 'Dieser Clip ist schon auf deiner Wall.'];
    }
    $content = '🎬 Clip von @' . (string) $clip['username'] . ': ' . (string) $clip['title'];
    $pdo->prepare('INSERT INTO {wall_posts} (member_id, content, clip_id, status) VALUES (:m, :c, :clip, \'visible\')')
        ->execute([':m' => $memberId, ':c' => mb_substr($content, 0, 500), ':clip' => $clipId]);
    return ['ok' => true, 'already' => false, 'post_id' => (int) $pdo->lastInsertId(), 'msg' => 'Clip auf die Wall repostet!'];
}

/** Auto-Wall-Post beim Clip-Upload (Toggle, Standard an). */
function clipsCreateWallPost(int $memberId, int $clipId, string $title, string $tags): int
{
    if (!clipsColumnExists('wall_posts', 'clip_id')) {
        return 0;
    }
    $content = '🎬 Neuer Clip: ' . $title;
    if ($tags !== '') {
        $content .= ' #' . str_replace(',', ' #', $tags);
    }
    $pdo = getPDO();
    $pdo->prepare('INSERT INTO {wall_posts} (member_id, content, clip_id, status) VALUES (:m, :c, :clip, \'visible\')')
        ->execute([':m' => $memberId, ':c' => mb_substr($content, 0, 500), ':clip' => $clipId]);
    $postId = (int) $pdo->lastInsertId();
    if (clipsColumnExists('clips', 'wall_post_id')) {
        $pdo->prepare('UPDATE {clips} SET wall_post_id = :p WHERE id = :id')->execute([':p' => $postId, ':id' => $clipId]);
    }
    return $postId;
}

/** Clip-Daten für eine Wall-Karte laden (oder null). */
function clipsForWallPost(int $clipId,int $viewerId=0): ?array
{
    if ($clipId <= 0) {
        return null;
    }
    try {
        $stmt = getPDO()->prepare(
            'SELECT c.*, m.username, m.display_name, m.avatar_url,'
            . ' (SELECT COUNT(*) FROM {clip_likes} l WHERE l.clip_id = c.id) AS like_count,'
            . ' (SELECT COUNT(*) FROM {clip_comments} cc WHERE cc.clip_id = c.id) AS comment_count'
            . ' FROM {clips} c JOIN {members} m ON m.id = c.member_id WHERE c.id = :id AND c.visible = 1 LIMIT 1'
        );
        $stmt->execute([':id' => $clipId]);
        $row = $stmt->fetch();
        return ($row === false || $viewerId<=0 || !canViewAuthorContent(['id'=>$viewerId,'status'=>'active'],(int)$row['member_id'],'privacy_posts')) ? null : $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/** Schöne Clip-Vorschau-Karte für die Wall. */
function clipsWallCardHtml(array $clip): string
{
    $cover = trim((string) ($clip['cover_path'] ?? ''));
    $file = trim((string) ($clip['file_path'] ?? ''));
    $tags = array_filter(explode(',', (string) ($clip['hashtags'] ?? '')));
    ob_start();
    ?>
    <a class="wall-clip-card" href="clips.php?clip=<?php echo (int) $clip['id']; ?>" aria-label="Clip ansehen: <?php echo e((string) $clip['title']); ?>">
      <span class="wall-clip-media">
        <?php if ($cover !== ''): ?>
          <img src="<?php echo e($cover); ?>" alt="" loading="lazy">
        <?php elseif ($file !== ''): ?>
          <video src="<?php echo e($file); ?>#t=0.1" preload="metadata" muted playsinline></video>
        <?php else: ?>
          <span class="wall-clip-placeholder" aria-hidden="true">🎬</span>
        <?php endif; ?>
        <span class="wall-clip-play" aria-hidden="true">▶</span>
        <span class="wall-clip-badge">CLIP</span>
      </span>
      <span class="wall-clip-meta">
        <strong><?php echo e((string) $clip['title']); ?></strong>
        <span class="muted small">@<?php echo e((string) $clip['username']); ?><?php if (!empty($clip['game'])): ?> · 🎮 <?php echo e((string) $clip['game']); ?><?php endif; ?></span>
        <?php if ($tags !== []): ?><span class="wall-clip-tags"><?php foreach ($tags as $t): ?>#<?php echo e($t); ?> <?php endforeach; ?></span><?php endif; ?>
        <span class="wall-clip-stats">♥ <?php echo (int) ($clip['like_count'] ?? 0); ?> · 💬 <?php echo (int) ($clip['comment_count'] ?? 0); ?> · 👁 <?php echo (int) ($clip['views'] ?? 0); ?> · <span class="wall-clip-cta">Im Clips-Feed ansehen →</span></span>
      </span>
    </a>
    <?php
    return (string) ob_get_clean();
}

/* ================= Stories mit Video ================= */

/** Story erstellen (Bild oder Video). $mediaPath leer = Text-Story. */
function clipsCreateStory(int $memberId, string $text, string $mediaPath, string $mediaType, int $duration = 0): array
{
    if (trim($text) === '' && $mediaPath === '') {
        return ['ok' => false, 'error' => 'Bitte einen Text eingeben oder ein Bild/Video hochladen.'];
    }
    if (mb_strlen($text) > 200) {
        return ['ok' => false, 'error' => 'Eine Story darf höchstens 200 Zeichen haben.'];
    }
    if (function_exists('v70PruneExpiredStories')) {
        v70PruneExpiredStories();
    }
    $pdo = getPDO();
    if (clipsColumnExists('wall_stories', 'media_path')) {
        $pdo->prepare('INSERT INTO {wall_stories} (member_id, `text`, image_path, media_path, media_type, duration, expires_at) VALUES (:m, :t, :i, :mp, :mt, :d, DATE_ADD(NOW(), INTERVAL 24 HOUR))')
            ->execute([
                ':m' => $memberId, ':t' => $text,
                ':i' => $mediaType === 'image' ? $mediaPath : '',
                ':mp' => $mediaPath, ':mt' => $mediaType, ':d' => max(0, min(600, $duration)),
            ]);
    } else {
        $pdo->prepare('INSERT INTO {wall_stories} (member_id, `text`, image_path, expires_at) VALUES (:m, :t, :i, DATE_ADD(NOW(), INTERVAL 24 HOUR))')
            ->execute([':m' => $memberId, ':t' => $text, ':i' => $mediaType === 'image' ? $mediaPath : '']);
    }
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'msg' => 'Story erstellt — sie ist 24 Stunden sichtbar.'];
}

/** Aktive Stories gruppiert je Mitglied, inkl. Gesehen-Status für den Betrachter. */
function clipsActiveStoriesGrouped(int $viewerId): array
{
    if (function_exists('v70PruneExpiredStories')) {
        v70PruneExpiredStories();
    }
    try {
        $stmt = getPDO()->prepare(
            'SELECT ws.*, m.username, m.display_name, m.avatar_url'
            . (clipsTableExists('story_views') ? ', EXISTS (SELECT 1 FROM {story_views} sv WHERE sv.story_id = ws.id AND sv.member_id = :me) AS seen_by_me' : ', 0 AS seen_by_me')
            . ' FROM {wall_stories} ws JOIN {members} m ON m.id = ws.member_id'
            . ' WHERE ws.expires_at > NOW() AND m.status = \'active\' ORDER BY ws.created_at ASC, ws.id ASC LIMIT 200'
        );
        if (clipsTableExists('story_views')) {
            $stmt->bindValue(':me', $viewerId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $groups = [];
        foreach (privacyFilterRows(['id'=>$viewerId,'status'=>'active'],$stmt->fetchAll(),'member_id','privacy_posts') as $row) {
            $mid = (int) $row['member_id'];
            if (!isset($groups[$mid])) {
                $groups[$mid] = [
                    'member_id' => $mid,
                    'username' => (string) $row['username'],
                    'display_name' => (string) $row['display_name'],
                    'avatar_url' => (string) ($row['avatar_url'] ?? ''),
                    'stories' => [],
                    'all_seen' => true,
                ];
            }
            $mediaPath = trim((string) ($row['media_path'] ?? '')) !== '' ? (string) $row['media_path'] : (string) ($row['image_path'] ?? '');
            $mediaType = trim((string) ($row['media_type'] ?? '')) !== '' ? (string) $row['media_type'] : ($mediaPath !== '' ? 'image' : 'text');
            $groups[$mid]['stories'][] = [
                'id' => (int) $row['id'],
                'text' => (string) $row['text'],
                'media_path' => $mediaPath,
                'media_type' => $mediaType,
                'duration' => (int) ($row['duration'] ?? 0),
                'views' => (int) $row['views'],
                'seen' => !empty($row['seen_by_me']),
                'created_at' => (string) $row['created_at'],
            ];
            if (empty($row['seen_by_me']) && $mid !== $viewerId) {
                $groups[$mid]['all_seen'] = false;
            }
        }
        // Eigene Stories zuerst, dann ungesehene, dann gesehene.
        $list = array_values($groups);
        usort($list, static function (array $a, array $b) use ($viewerId): int {
            $rank = static fn(array $g): int => $g['member_id'] === $viewerId ? 0 : ($g['all_seen'] ? 2 : 1);
            return $rank($a) <=> $rank($b);
        });
        return $list;
    } catch (Throwable $ex) {
        return [];
    }
}

function clipsRecordStoryView(int $viewerId, int $storyId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT member_id, views FROM {wall_stories} WHERE id = :id AND expires_at > NOW() LIMIT 1');
    $stmt->execute([':id' => $storyId]);
    $story = $stmt->fetch();
    if ($story === false || !canViewAuthorContent(['id'=>$viewerId,'status'=>'active'],(int)$story['member_id'],'privacy_posts')) {
        return ['ok' => false, 'error' => 'Story nicht gefunden oder abgelaufen.'];
    }
    $views = (int) $story['views'];
    if ((int) $story['member_id'] !== $viewerId && clipsTableExists('story_views')) {
        $ins = $pdo->prepare('INSERT IGNORE INTO {story_views} (story_id, member_id) VALUES (:s, :m)');
        $ins->execute([':s' => $storyId, ':m' => $viewerId]);
        if ($ins->rowCount() > 0) {
            $pdo->prepare('UPDATE {wall_stories} SET views = views + 1 WHERE id = :id')->execute([':id' => $storyId]);
            $views++;
        }
    }
    return ['ok' => true, 'views' => $views];
}

function clipsReactToStory(int $memberId, int $storyId, string $emoji): array
{
    $allowed = ['❤️', '🔥', '😂', '😮', '👏', '🎮'];
    if (!in_array($emoji, $allowed, true)) {
        return ['ok' => false, 'error' => 'Ungültige Reaktion.'];
    }
    if (!clipsTableExists('story_reactions')) {
        return ['ok' => false, 'error' => 'Reaktionen sind noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT member_id FROM {wall_stories} WHERE id = :id AND expires_at > NOW() LIMIT 1');
    $stmt->execute([':id' => $storyId]);
    $story = $stmt->fetch();
    if ($story === false || !canViewAuthorContent(['id'=>$memberId,'status'=>'active'],(int)$story['member_id'],'privacy_posts')) {
        return ['ok' => false, 'error' => 'Story nicht gefunden oder abgelaufen.'];
    }
    $pdo->prepare('INSERT INTO {story_reactions} (story_id, member_id, emoji) VALUES (:s, :m, :e) ON DUPLICATE KEY UPDATE emoji = VALUES(emoji)')
        ->execute([':s' => $storyId, ':m' => $memberId, ':e' => $emoji]);
    if ((int) $story['member_id'] !== $memberId && function_exists('notifyMember')) {
        try {
            notifyMember((int) $story['member_id'], 'story_reaction', $memberId, $storyId, 'hat mit ' . $emoji . ' auf deine Story reagiert.', 'wall.php');
        } catch (Throwable $ex) {
        }
    }
    return ['ok' => true, 'emoji' => $emoji];
}
