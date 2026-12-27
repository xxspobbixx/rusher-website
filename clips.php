<?php
// v8.3.0: Clips — TikTok-Style Vollbild-Feed (besser als das Modell):
// Autoplay stumm, Tap Pause/Ton, Doppel-Tap Like, Fortschrittsbalken,
// unscharfer Hintergrund statt schwarzer Balken, Aktionen rechts
// (Folgen/Like/Kommentare/Repost auf Wall/Teilen/Speichern/Melden),
// Tabs Für dich/Folge ich/Neu, Suche + Hashtags, Upload mit Vorschau
// und Cover, Kommentare als Bottom-Sheet. Nur Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/clips.php';
require_once __DIR__ . '/includes/reports.php'; // v8.3.1: Melde-Grund-Kategorien
requireMemberLogin('Bitte einloggen, um den Clips-Feed zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Clips';
$active = 'members';
$pdo = getPDO();
$isMod = isCommunityModerator();
$tab = (string) ($_GET['tab'] ?? 'fuer-dich');
if (!in_array($tab, ['fuer-dich', 'folge', 'neu', 'meine', 'gespeichert', 'featured'], true)) {
    $tab = 'fuer-dich';
}
$query = trim((string) ($_GET['q'] ?? ''));
$tag = clipsNormalizeTags((string) ($_GET['tag'] ?? ''));
$tag = $tag !== '' ? explode(',', $tag)[0] : '';
$singleId = max(0, (int) ($_GET['clip'] ?? 0));
$perPage = 5;

$jsonOut = static function (array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};

$renderClip = static function (array $c) use ($me, $isMod): string {
    $file = trim((string) ($c['file_path'] ?? ''));
    $cover = trim((string) ($c['cover_path'] ?? ''));
    $url = trim((string) ($c['url'] ?? ''));
    $tags = array_filter(explode(',', (string) ($c['hashtags'] ?? '')));
    $isOwn = (int) $c['member_id'] === (int) $me['id'];
    ob_start();
    ?>
    <article class="clip-card" data-clip-id="<?php echo (int) $c['id']; ?>" data-author-id="<?php echo (int) $c['member_id']; ?>" data-can-delete="<?php echo ($isOwn || $isMod) ? '1' : '0'; ?>" data-external="<?php echo $file === '' ? '1' : '0'; ?>">
      <?php if ($cover !== ''): ?><div class="clip-bg" style="background-image:url('<?php echo e($cover); ?>')" aria-hidden="true"></div><?php endif; ?>
      <div class="clip-media">
        <?php if ($file !== ''): ?>
          <video class="clip-video" src="<?php echo e($file); ?>"<?php echo $cover !== '' ? ' poster="' . e($cover) . '"' : ''; ?> loop muted playsinline preload="metadata"></video>
        <?php else: ?>
          <a class="clip-external" href="<?php echo e($url); ?>" target="_blank" rel="noopener">
            <span class="clip-external-icon" aria-hidden="true">▶</span>
            <span>Externer Clip · <?php echo e((string) ($c['platform'] ?: 'Link')); ?><br><small>Tippen zum Öffnen ↗</small></span>
          </a>
        <?php endif; ?>
        <span class="clip-play-indicator" aria-hidden="true"><svg class="clip-icon-play" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.14v13.72c0 .8.87 1.3 1.56.88l10.5-6.86a1.04 1.04 0 0 0 0-1.76L9.56 4.26A1.04 1.04 0 0 0 8 5.14z"/></svg><svg class="clip-icon-pause" viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="4" width="4" height="16" rx="1.2"/><rect x="14" y="4" width="4" height="16" rx="1.2"/></svg></span>
        <span class="clip-heart-pop" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg></span>
        <?php if ($file !== ''): ?><button class="clip-sound-btn" type="button" data-action="sound" aria-label="Ton einschalten" aria-pressed="false"><svg class="clip-icon-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H3v6h3l5 4z" fill="currentColor" stroke="none"/><line x1="16" y1="9" x2="22" y2="15"/><line x1="22" y1="9" x2="16" y2="15"/></svg><svg class="clip-icon-sound" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H3v6h3l5 4z" fill="currentColor" stroke="none"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.4 5.6a9 9 0 0 1 0 12.8"/></svg><span class="clip-sound-label">Ton an</span></button><?php endif; ?>
        <?php if ($file !== ''): ?><input class="clip-progress" type="range" min="0" max="1000" value="0" aria-label="Fortschritt"><?php endif; ?>
      </div>
      <div class="clip-gradient" aria-hidden="true"></div>
      <div class="clip-caption">
        <a class="clip-author" href="profil.php?user=<?php echo urlencode((string) $c['username']); ?>">@<?php echo e((string) $c['username']); ?></a>
        <p class="clip-title"><?php echo e((string) $c['title']); ?></p>
        <?php if (trim((string) ($c['caption'] ?? '')) !== ''): ?><p class="clip-desc"><?php echo e((string) $c['caption']); ?></p><?php endif; ?>
        <?php if ($tags !== []): ?><p class="clip-tags"><?php foreach ($tags as $t): ?><a href="clips.php?tag=<?php echo urlencode($t); ?>">#<?php echo e($t); ?></a> <?php endforeach; ?></p><?php endif; ?>
        <p class="clip-meta">
          <?php if (!empty($c['game'])): ?><span class="clip-game-pill">🎮 <?php echo e((string) $c['game']); ?></span><?php endif; ?>
          <span class="clip-sound-line">🎵 <?php echo $file !== '' ? 'Original-Sound · ' . e((string) $c['display_name']) : 'Externer Clip — Ton läuft auf ' . e((string) ($c['platform'] ?: 'der Zielseite')); ?></span>
          <span class="clip-views" title="Aufrufe">👁 <span data-count="views"><?php echo (int) ($c['views'] ?? 0); ?></span></span>
        </p>
      </div>
      <div class="clip-rail">
        <span class="clip-avatar-wrap">
          <a class="clip-avatar" href="profil.php?user=<?php echo urlencode((string) $c['username']); ?>" aria-label="Profil von <?php echo e((string) $c['display_name']); ?>">
            <?php if (!empty($c['avatar_url'])): ?><img src="<?php echo e((string) $c['avatar_url']); ?>" alt=""><?php else: ?><span class="clip-avatar-initials"><?php echo e(memberInitials($c)); ?></span><?php endif; ?>
          </a>
          <?php if (!$isOwn): ?><button class="clip-follow-btn<?php echo !empty($c['following_author']) ? ' active' : ''; ?>" type="button" data-action="follow" aria-label="Folgen"><?php echo !empty($c['following_author']) ? '✓' : '+'; ?></button><?php endif; ?>
        </span>
        <button class="clip-action<?php echo !empty($c['liked_by_me']) ? ' active' : ''; ?>" type="button" data-action="like" aria-label="Liken"><span class="clip-action-icon">❤️</span><span class="clip-count" data-count="likes"><?php echo (int) ($c['like_count'] ?? 0); ?></span></button>
        <button class="clip-action" type="button" data-action="comments" aria-label="Kommentare"><span class="clip-action-icon">💬</span><span class="clip-count" data-count="comments"><?php echo (int) ($c['comment_count'] ?? 0); ?></span></button>
        <button class="clip-action" type="button" data-action="share" aria-label="Teilen und mehr"><span class="clip-action-icon"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M13 5.5V3l8 7-8 7v-2.5c-4.5 0-7.5 1.6-10 5 1-6 4-10.5 10-11z" transform="scale(-1 1) translate(-24 0)"/></svg></span></button>
        <button class="clip-action<?php echo !empty($c['saved_by_me']) ? ' active' : ''; ?>" type="button" data-action="save" aria-label="Speichern"><span class="clip-action-icon">🔖</span></button>
      </div>
    </article>
    <?php
    return (string) ob_get_clean();
};

$feedPage = static function (int $page) use ($me, $tab, $query, $tag, $singleId, $perPage, $renderClip): array {
    $html = '';
    if ($singleId > 0 && $page === 1) {
        $rows = clipsFeed((int) $me['id'], $tab, '', '', 1, 0, $singleId);
        $more = clipsFeed((int) $me['id'], $tab, $query, $tag, $perPage, 0);
        foreach ($more as $r) {
            if ((int) $r['id'] !== $singleId && count($rows) < $perPage) {
                $rows[] = $r;
            }
        }
        $hasMore = count($more) >= $perPage;
    } else {
        $offset = ($page - 1) * $perPage - ($singleId > 0 ? 1 : 0);
        $rows = clipsFeed((int) $me['id'], $tab, $query, $tag, $perPage + 1, max(0, $offset));
        $hasMore = count($rows) > $perPage;
        $rows = array_slice($rows, 0, $perPage);
        if ($singleId > 0) {
            $rows = array_values(array_filter($rows, static fn(array $r): bool => (int) $r['id'] !== $singleId));
        }
    }
    foreach ($rows as $r) {
        $html .= $renderClip($r);
    }
    return ['html' => $html, 'has_more' => $hasMore, 'page' => $page, 'count' => count($rows)];
};

if ((string) ($_GET['ajax'] ?? '') === 'feed') {
    $jsonOut($feedPage(max(1, (int) ($_GET['seite'] ?? 1))));
}
if ((string) ($_GET['ajax'] ?? '') === 'comments') {
    $clipId = (int) ($_GET['id'] ?? 0);
    $cq=$pdo->prepare('SELECT member_id,visible FROM {clips} WHERE id=:id LIMIT 1');$cq->execute([':id'=>$clipId]);$crow=$cq->fetch();if($crow===false||(empty($crow['visible'])&&(int)$crow['member_id']!==(int)$me['id']&&!$isMod)||!canViewAuthorContent($me,(int)$crow['member_id']))$jsonOut(['ok'=>false,'error'=>'Clip nicht gefunden.'],404);
    $stmt = $pdo->prepare(
        'SELECT cc.*, m.username, m.display_name, m.avatar_url,'
        . (clipsTableExists('clip_comment_likes')
            ? ' (SELECT COUNT(*) FROM {clip_comment_likes} cl WHERE cl.comment_id = cc.id) AS like_count,'
              . ' EXISTS (SELECT 1 FROM {clip_comment_likes} cl2 WHERE cl2.comment_id = cc.id AND cl2.member_id = :me) AS liked_by_me'
            : ' 0 AS like_count, 0 AS liked_by_me')
        . ' FROM {clip_comments} cc JOIN {members} m ON m.id = cc.member_id'
        . ' WHERE cc.clip_id = :id AND m.status = \'active\' ORDER BY cc.created_at ASC, cc.id ASC LIMIT 200'
    );
    $stmt->bindValue(':id', $clipId, PDO::PARAM_INT);
    if (clipsTableExists('clip_comment_likes')) {
        $stmt->bindValue(':me', (int) $me['id'], PDO::PARAM_INT);
    }
    $stmt->execute();
    $comments = [];
    $commentRows=privacyFilterRows($me,$stmt->fetchAll());
    foreach ($commentRows as $c) {
        $comments[] = [
            'id' => (int) $c['id'], 'username' => (string) $c['username'],
            'display_name' => (string) $c['display_name'], 'avatar_url' => (string) ($c['avatar_url'] ?? ''),
            'content' => (string) $c['content'], 'created_at' => formatDateTime($c['created_at']),
            'like_count' => (int) $c['like_count'], 'liked_by_me' => !empty($c['liked_by_me']),
            'can_delete' => (int) $c['member_id'] === (int) $me['id'] || $isMod,
        ];
    }
    $jsonOut(['ok' => true, 'comments' => $comments]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $clipId = (int) ($_POST['id'] ?? 0);
    if ($action === 'like') {
        $res = v70ToggleClipLike((int) $me['id'], $clipId);
        $stats = v70ClipStats($clipId);
        $jsonOut(['ok' => $res['ok'], 'liked' => $res['liked'] ?? false, 'likes' => $stats['likes'], 'error' => $res['error'] ?? '']);
    }
    if ($action === 'save') {
        $jsonOut(clipsToggleSave((int) $me['id'], $clipId));
    }
    if ($action === 'follow') {
        $jsonOut(clipsToggleFollow((int) $me['id'], (int) ($_POST['author_id'] ?? 0)));
    }
    if ($action === 'repost') {
        $jsonOut(clipsRepostToWall((int) $me['id'], $clipId));
    }
    if ($action === 'view') {
        $jsonOut(clipsRecordView((int) $me['id'], $clipId));
    }
    if ($action === 'report') {
        // v8.3.1: Standardisierte Melde-Gründe (Kategorie + optionale Details).
        $category = (string) ($_POST['category'] ?? $_POST['kategorie'] ?? '');
        $details = trim((string) ($_POST['reason'] ?? ''));
        if (!reportReasonCategoryValid($category)) {
            $jsonOut(['ok' => false, 'error' => 'Bitte einen Melde-Grund auswählen.'], 422);
        }
        if (mb_strlen($details) > 500) {
            $jsonOut(['ok' => false, 'error' => 'Die Details dürfen höchstens 500 Zeichen lang sein.'], 422);
        }
        if ($category === 'sonstiges' && mb_strlen($details) < 5) {
            $jsonOut(['ok' => false, 'error' => 'Bitte bei „Sonstiges“ kurz beschreiben, was los ist.'], 422);
        }
        if (reportCreate((int) $me['id'], 'clip', '', $clipId, $category, $details)) {
            $jsonOut(['ok' => true, 'msg' => 'Danke, der Clip wurde gemeldet.']);
        }
        $jsonOut(['ok' => false, 'error' => 'Melden ist gerade nicht möglich.'], 500);
    }
    if ($action === 'delete') {
        $stmt = $pdo->prepare('SELECT member_id, file_path, cover_path FROM {clips} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $clipId]);
        $row = $stmt->fetch();
        if ($row === false || ((int) $row['member_id'] !== (int) $me['id'] && !$isMod)) {
            $jsonOut(['ok' => false, 'error' => 'Clip nicht gefunden oder keine Berechtigung.'], 403);
        }
        foreach (['file_path', 'cover_path'] as $col) {
            if (!empty($row[$col]) && is_file(__DIR__ . '/' . (string) $row[$col])) {
                @unlink(__DIR__ . '/' . (string) $row[$col]);
            }
        }
        foreach (['clip_likes', 'clip_comments', 'clip_saves', 'clip_views'] as $t) {
            if (clipsTableExists($t)) {
                try {
                    $pdo->prepare('DELETE FROM {' . $t . '} WHERE clip_id = :id')->execute([':id' => $clipId]);
                } catch (Throwable $ex) {
                }
            }
        }
        if (clipsColumnExists('wall_posts', 'clip_id')) {
            $pdo->prepare('UPDATE {wall_posts} SET clip_id = NULL WHERE clip_id = :id')->execute([':id' => $clipId]);
        }
        $pdo->prepare('DELETE FROM {clips} WHERE id = :id')->execute([':id' => $clipId]);
        $jsonOut(['ok' => true, 'msg' => 'Clip gelöscht.']);
    }
    if ($action === 'featured' && $isMod) {
        $pdo->prepare('UPDATE {clips} SET featured = 1 - featured WHERE id = :id')->execute([':id' => $clipId]);
        $jsonOut(['ok' => true]);
    }
    if ($action === 'comment') {
        $cq=$pdo->prepare('SELECT member_id,visible FROM {clips} WHERE id=:id LIMIT 1');$cq->execute([':id'=>$clipId]);$crow=$cq->fetch();if($crow===false||(empty($crow['visible'])&&(int)$crow['member_id']!==(int)$me['id']&&!$isMod)||!canViewAuthorContent($me,(int)$crow['member_id']))$jsonOut(['ok'=>false,'error'=>'Clip nicht gefunden.'],404);$co=getMemberById((int)$crow['member_id']);if($co&&!interactionAllows($me,$co,'who_comment'))$jsonOut(['ok'=>false,'error'=>'Diese Person erlaubt keine Kommentare von dir.'],403);
        $text = trim((string) ($_POST['kommentar'] ?? ''));
        if ($text === '' || mb_strlen($text) > 500) {
            $jsonOut(['ok' => false, 'error' => 'Bitte einen Kommentar eingeben (max. 500 Zeichen).'], 422);
        }
        if (!floodCheck('clip_comment', 'member:' . (int) $me['id'], 5, 1)) {
            $jsonOut(['ok' => false, 'error' => 'Bitte kurz warten, bevor du wieder kommentierst.'], 429);
        }
        $pdo->prepare('INSERT INTO {clip_comments} (clip_id, member_id, content) VALUES (:c, :m, :t)')
            ->execute([':c' => $clipId, ':m' => (int) $me['id'], ':t' => $text]);
        if (function_exists('v70CheckBadges')) { v70CheckBadges((int) $me['id']); } // v8.7.0
        $jsonOut(['ok' => true, 'comments' => v70ClipStats($clipId)['comments']]);
    }
    if ($action === 'comment_like') {
        $commentId = (int) ($_POST['comment_id'] ?? 0);
        $cq=$pdo->prepare('SELECT c.member_id AS clip_member,c.visible FROM {clip_comments} cc JOIN {clips} c ON c.id=cc.clip_id WHERE cc.id=:id LIMIT 1');$cq->execute([':id'=>$commentId]);$crow=$cq->fetch();if($crow===false||(empty($crow['visible'])&&(int)$crow['clip_member']!==(int)$me['id']&&!$isMod)||!canViewAuthorContent($me,(int)$crow['clip_member']))$jsonOut(['ok'=>false,'error'=>'Kommentar nicht gefunden.'],404);
        if (!clipsTableExists('clip_comment_likes')) {
            $jsonOut(['ok' => false, 'error' => 'Kommentar-Likes sind noch nicht eingerichtet.'], 500);
        }
        $stmt = $pdo->prepare('SELECT id FROM {clip_comment_likes} WHERE comment_id = :c AND member_id = :m LIMIT 1');
        $stmt->execute([':c' => $commentId, ':m' => (int) $me['id']]);
        if ($stmt->fetch() !== false) {
            $pdo->prepare('DELETE FROM {clip_comment_likes} WHERE comment_id = :c AND member_id = :m')->execute([':c' => $commentId, ':m' => (int) $me['id']]);
            $liked = false;
        } else {
            $pdo->prepare('INSERT IGNORE INTO {clip_comment_likes} (comment_id, member_id) VALUES (:c, :m)')->execute([':c' => $commentId, ':m' => (int) $me['id']]);
            $liked = true;
        }
        $count = (int) $pdo->query('SELECT COUNT(*) FROM {clip_comment_likes} WHERE comment_id = ' . $commentId)->fetchColumn();
        $jsonOut(['ok' => true, 'liked' => $liked, 'likes' => $count]);
    }
    if ($action === 'comment_delete') {
        $commentId = (int) ($_POST['comment_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT member_id FROM {clip_comments} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $commentId]);
        $row = $stmt->fetch();
        if ($row === false || ((int) $row['member_id'] !== (int) $me['id'] && !$isMod)) {
            $jsonOut(['ok' => false, 'error' => 'Kommentar nicht gefunden oder keine Berechtigung.'], 403);
        }
        if (clipsTableExists('clip_comment_likes')) {
            $pdo->prepare('DELETE FROM {clip_comment_likes} WHERE comment_id = :id')->execute([':id' => $commentId]);
        }
        $pdo->prepare('DELETE FROM {clip_comments} WHERE id = :id')->execute([':id' => $commentId]);
        $jsonOut(['ok' => true]);
    }
    if ($action === 'upload' || $action === 'posten') {
        if (!memberCan($me, 'clips_share')) {
            $jsonOut(['ok' => false, 'error' => memberCanError($me, 'clips_share')], 403);
        }
        $title = trim((string) ($_POST['titel'] ?? ''));
        $caption = trim((string) ($_POST['beschreibung'] ?? ''));
        $tags = clipsNormalizeTags((string) ($_POST['hashtags'] ?? '') . ' ' . $caption);
        $game = trim((string) ($_POST['spiel'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        $visibility = (string) ($_POST['visibility'] ?? 'members');
        if (!in_array($visibility, ['members', 'public'], true)) {
            $visibility = 'members';
        }
        $duration = max(0, min(3600, (int) ($_POST['dauer'] ?? 0)));
        if ($title === '' || mb_strlen($title) > 150) {
            $jsonOut(['ok' => false, 'error' => 'Bitte einen Titel angeben (max. 150 Zeichen).'], 422);
        }
        if (mb_strlen($caption) > 500 || mb_strlen($game) > 80) {
            $jsonOut(['ok' => false, 'error' => 'Beschreibung oder Spielname ist zu lang.'], 422);
        }
        $filePath = '';
        $coverPath = '';
        if (!empty($_FILES['video']['name'] ?? '')) {
            if (!memberCan($me, 'clips_upload')) {
                $jsonOut(['ok' => false, 'error' => memberCanError($me, 'clips_upload')], 403);
            }
            $up = clipsHandleVideoUpload($_FILES['video'], (int) $me['id'], 'clips', 100);
            if (!$up['ok']) {
                $jsonOut(['ok' => false, 'error' => $up['error']], 422);
            }
            $filePath = $up['path'];
            if (!empty($_FILES['cover']['name'] ?? '')) {
                $coverPath = clipsHandleCoverUpload($_FILES['cover'], (int) $me['id'])['path'];
            }
        }
        if ($filePath === '' && $url === '') {
            $jsonOut(['ok' => false, 'error' => 'Bitte ein Video hochladen oder einen Link angeben.'], 422);
        }
        if ($url !== '' && !isValidProfileUrl($url)) {
            $jsonOut(['ok' => false, 'error' => 'Bitte eine gültige http(s)-URL angeben.'], 422);
        }
        if ($url !== '' && ($lc = linkCheckUrl($url, (int) $me['id'], 'clips')) && !$lc['ok']) {
            $jsonOut(['ok' => false, 'error' => 'Dieser Link ist nicht erlaubt: ' . $lc['domain']], 422);
        }
        $type = $filePath !== '' ? 'upload' : 'link';
        $platform = $url !== '' ? clipPlatformFromUrl($url) : 'Upload';
        if (clipsColumnExists('clips', 'caption')) {
            $pdo->prepare('INSERT INTO {clips} (member_id, title, caption, hashtags, game, url, platform, file_path, cover_path, duration, visibility, `type`) VALUES (:m, :t, :cap, :tags, :g, :u, :p, :f, :cov, :d, :v, :ty)')
                ->execute([':m' => (int) $me['id'], ':t' => $title, ':cap' => $caption, ':tags' => $tags, ':g' => $game, ':u' => $url, ':p' => $platform, ':f' => $filePath, ':cov' => $coverPath, ':d' => $duration, ':v' => $visibility, ':ty' => $type]);
        } elseif (clipsColumnExists('clips', 'file_path')) {
            $pdo->prepare("INSERT INTO {clips} (member_id, title, url, platform, file_path, `type`) VALUES (:m, :t, :u, :p, :f, :ty)")
                ->execute([':m' => (int) $me['id'], ':t' => $title, ':u' => $url, ':p' => $platform, ':f' => $filePath, ':ty' => $type]);
        } else {
            $pdo->prepare('INSERT INTO {clips} (member_id, title, url, platform) VALUES (:m, :t, :u, :p)')
                ->execute([':m' => (int) $me['id'], ':t' => $title, ':u' => $url, ':p' => $platform]);
        }
        $newId = (int) $pdo->lastInsertId();
        if (function_exists('v70CheckBadges')) { v70CheckBadges((int) $me['id']); } // v8.7.0 Clip-Badges
        $wallPostId = 0;
        if ((string) ($_POST['wall_post'] ?? '1') === '1') {
            $wallPostId = clipsCreateWallPost((int) $me['id'], $newId, $title, $tags);
        }
        $jsonOut(['ok' => true, 'id' => $newId, 'wall_post_id' => $wallPostId, 'msg' => 'Clip veröffentlicht!' . ($wallPostId > 0 ? ' Er steht auch auf der Wall.' : '')]);
    }
    $jsonOut(['ok' => false, 'error' => 'Unbekannte Aktion.'], 400);
}

$first = $feedPage(1);
$bodyClass = 'clips-immersive';
$pageCss = ['assets/css/clips.css'];
include __DIR__ . '/includes/header.php';
?>
<main class="clips-app" id="clipsApp"
      data-csrf="<?php echo e(csrf_token()); ?>"
      data-tab="<?php echo e($tab); ?>"
      data-q="<?php echo e($query); ?>"
      data-tag="<?php echo e($tag); ?>"
      data-clip="<?php echo $singleId; ?>"
      data-page="1"
      data-has-more="<?php echo $first['has_more'] ? '1' : '0'; ?>">
  <div class="clips-topbar">
    <a class="clips-back" href="wall.php" aria-label="Zur Wall">‹</a>
    <nav class="clips-tabs" aria-label="Clips-Feed">
      <a class="clips-tab<?php echo $tab === 'folge' ? ' active' : ''; ?>" href="clips.php?tab=folge">Folge ich</a>
      <a class="clips-tab<?php echo $tab === 'fuer-dich' ? ' active' : ''; ?>" href="clips.php?tab=fuer-dich">Für dich</a>
      <a class="clips-tab<?php echo $tab === 'neu' ? ' active' : ''; ?>" href="clips.php?tab=neu">Neu</a>
    </nav>
    <form class="clips-search" method="get" action="clips.php" role="search">
      <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
      <svg class="clips-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="16.5" y1="16.5" x2="21" y2="21"/></svg>
      <input type="search" name="q" value="<?php echo e($query); ?>" placeholder="Suchen" aria-label="Clips suchen">
    </form>
    <button class="clips-upload-btn" type="button" id="clipUploadOpen" aria-label="Clip hochladen">＋</button>
  </div>
  <?php if ($tag !== '' || $query !== ''): ?>
    <p class="clips-filter-note"><?php echo $tag !== '' ? 'Hashtag <strong>#' . e($tag) . '</strong>' : 'Suche: <strong>' . e($query) . '</strong>'; ?> · <a href="clips.php">Filter entfernen</a></p>
  <?php endif; ?>
  <div class="clips-feed" id="clipsFeed">
    <?php echo $first['html']; ?>
    <?php if ($first['count'] === 0): ?>
      <section class="clip-card clips-empty">
        <div>
          <p class="clips-empty-icon" aria-hidden="true">🎬</p>
          <h1>Noch keine Clips<?php echo $tab === 'folge' ? ' von Leuten, denen du folgst' : ''; ?></h1>
          <p>Lade den ersten Clip hoch und teile ihn mit der Community — er erscheint auch auf der Wall.</p>
          <button class="btn" type="button" data-open-upload>＋ Clip hochladen</button>
          <?php if ($tab === 'folge'): ?><p><a href="clips.php?tab=fuer-dich">Stattdessen „Für dich“ ansehen →</a></p><?php endif; ?>
        </div>
      </section>
    <?php endif; ?>
    <div class="clips-sentinel" id="clipsSentinel" aria-hidden="true"></div>
  </div>
  <div class="clip-sheet-backdrop" id="clipSheetBackdrop" hidden></div>
  <section class="clip-sheet" id="clipCommentsSheet" hidden aria-label="Kommentare">
    <header class="clip-sheet-head">
      <strong>Kommentare <span id="clipCommentsCount"></span></strong>
      <button type="button" class="clip-sheet-close" data-close-sheet aria-label="Schließen">✕</button>
    </header>
    <div class="clip-comments-list" id="clipCommentsList"></div>
    <p class="clip-emoji-row" aria-label="Schnell-Emoji">
      <?php foreach (['❤️', '🔥', '😂', '😮', '👏', '🎮'] as $em): ?><button type="button" data-emoji="<?php echo $em; ?>"><?php echo $em; ?></button><?php endforeach; ?>
    </p>
    <form class="clip-comment-form" id="clipCommentForm">
      <input type="text" id="clipCommentInput" maxlength="500" placeholder="Kommentar schreiben …" aria-label="Kommentar schreiben" required>
      <button type="submit">Posten</button>
    </form>
  </section>
  <section class="clip-sheet clip-more-sheet" id="clipMoreSheet" hidden aria-label="Teilen und mehr">
    <header class="clip-sheet-head">
      <strong>Teilen &amp; mehr</strong>
      <button type="button" class="clip-sheet-close" data-close-sheet aria-label="Schließen">✕</button>
    </header>
    <div class="clip-more-list">
      <button type="button" data-more-action="repost"><span aria-hidden="true">↻</span> Auf die Wall reposten</button>
      <button type="button" data-more-action="share-native"><span aria-hidden="true">↗</span> Teilen …</button>
      <button type="button" data-more-action="copy"><span aria-hidden="true">🔗</span> Link kopieren</button>
      <button type="button" data-more-action="sound"><span aria-hidden="true">🔊</span> <span data-more-sound-label>Ton einschalten</span></button>
      <button type="button" data-more-action="report"><span aria-hidden="true">⚑</span> Clip melden</button>
      <button type="button" class="danger" data-more-action="delete" id="clipMoreDelete" hidden><span aria-hidden="true">🗑</span> Clip löschen</button>
    </div>
  </section>
  <section class="clip-sheet" id="clipReportSheet" hidden aria-label="Clip melden">
    <header class="clip-sheet-head">
      <strong>⚑ Clip melden</strong>
      <button type="button" class="clip-sheet-close" data-close-sheet aria-label="Schließen">✕</button>
    </header>
    <form id="clipReportForm">
      <p class="clip-report-intro">Warum meldest du diesen Clip? Die Moderation prüft deine Meldung — der Autor erfährt nicht, wer gemeldet hat.</p>
      <div class="clip-report-reasons">
        <?php foreach (reportReasonCategories() as $catKey => $catLabel): ?>
        <label class="clip-report-option">
          <input type="radio" name="category" value="<?php echo e($catKey); ?>" required>
          <span><?php echo e($catLabel); ?></span>
        </label>
        <?php endforeach; ?>
      </div>
      <label>Details (optional, bei „Sonstiges“ nötig)
        <textarea id="clipReportDetails" rows="2" maxlength="500" placeholder="Beschreibe kurz, was los ist …"></textarea>
      </label>
      <p class="clip-upload-error" id="clipReportError" hidden></p>
      <button class="btn clip-upload-submit" type="submit">Meldung senden</button>
    </form>
  </section>
  <section class="clip-sheet clip-upload-sheet" id="clipUploadSheet" hidden aria-label="Clip hochladen">
    <header class="clip-sheet-head">
      <strong>🎬 Clip hochladen</strong>
      <button type="button" class="clip-sheet-close" data-close-sheet aria-label="Schließen">✕</button>
    </header>
    <form id="clipUploadForm" class="clip-upload-form">
      <div class="clip-upload-preview-wrap" id="clipUploadPreviewWrap" hidden>
        <video id="clipUploadPreview" muted playsinline controls></video>
        <button class="btn btn-ghost clip-upload-change" type="button" id="clipUploadChange">🔄 Anderes Video wählen</button>
      </div>
      <label class="clip-upload-drop" id="clipUploadDrop">
        <input type="file" id="clipVideoInput" name="video" accept="video/mp4,video/webm,video/quicktime,.mov" hidden>
        <span id="clipUploadDropText"><span class="clip-upload-pick">📹 Video auswählen</span><br><small>oder hierher ziehen · MP4, WebM oder MOV · max. 100 MB · Hochformat wirkt am besten</small></span>
      </label>
      <label>Titel *
        <input type="text" name="titel" maxlength="150" required placeholder="z. B. Bester Clutch der Woche 🔥">
      </label>
      <label>Beschreibung
        <textarea name="beschreibung" rows="2" maxlength="500" placeholder="Worum geht's? #hashtags gehen auch hier"></textarea>
      </label>
      <label>Hashtags
        <input type="text" name="hashtags" placeholder="#gaming #clutch">
      </label>
      <label>Spiel
        <input type="text" name="spiel" maxlength="80" placeholder="z. B. Minecraft, Valorant …">
      </label>
      <label>… oder externer Link (Twitch/YouTube/Kick, statt Upload)
        <input type="url" name="url" placeholder="https://www.twitch.tv/…/clip/… oder https://kick.com/kanal/clips/…">
      </label>
      <label class="clip-check"><input type="checkbox" name="wall_post" value="1" checked> Auch auf der Wall posten</label>
      <label>Sichtbarkeit
        <select name="visibility">
          <option value="members" selected>Nur Mitglieder</option>
          <option value="public">Öffentlich (Feed bleibt Mitgliederbereich)</option>
        </select>
      </label>
      <div class="clip-upload-progress" id="clipUploadProgress" hidden><i></i><span>0 %</span></div>
      <p class="clip-upload-error" id="clipUploadError" hidden></p>
      <button class="btn clip-upload-submit" type="submit">Clip veröffentlichen</button>
    </form>
  </section>
  <div class="clips-toast" id="clipsToast" hidden role="status"></div>
</main>
<script src="<?php echo e(asset('assets/js/clips.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
