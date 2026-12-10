<?php
// v5: Wall / Pinnwand — nur für eingeloggte Mitglieder (kein öffentlicher
// Schalter, Privatsphäre wie Gästebuch/Mitglieder). Kurze Beiträge (max.
// 500 Zeichen, Hashtags #... werden klickbar), optional Bild-URL (kein
// Upload), liken, reposten, löschen (eigene + Moderator/Admin), melden.
// Hashtag-Filter: wall.php?tag=..., Profil-Wall: wall.php?user=...
declare(strict_types=1);
require_once __DIR__ . '/includes/community.php';
requireMemberLogin('Bitte einloggen, um die Wall zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Wall';
$active = 'members';
$pdo = getPDO();
$msg = '';
$error = '';
$tag = trim((string) ($_GET['tag'] ?? ''));
$tag = $tag !== '' ? mb_strtolower(preg_replace('/[^A-Za-z0-9_\-äöüÄÖÜß]/u', '', $tag) ?? '', 'UTF-8') : '';
$userFilter = trim((string) ($_GET['user'] ?? ''));
$filterMember = null;
if ($userFilter !== '') {
    $filterMember = getMemberForProfile($userFilter);
    if ($filterMember === null || !canViewMemberProfile($me, $filterMember)) {
        $filterMember = null;
        $userFilter = '';
    }
}
$perPage = 15;
$page = max(1, (int) ($_GET['seite'] ?? 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'posten') {
        $content = trim((string) ($_POST['content'] ?? ''));
        $imageUrl = trim((string) ($_POST['image_url'] ?? ''));
        // v6.3: optionales Video (nur Embed-Link, kein Upload).
        $videoUrl = trim((string) ($_POST['video_url'] ?? ''));
        // v6.3: Berechtigung — Gruppe muss wall_post dürfen.
        if (!memberCan($me, 'wall_post')) {
            $error = memberCanError($me, 'wall_post');
        } elseif (!memberCan($me, 'wall_video') && $videoUrl !== '') {
            $error = memberCanError($me, 'wall_video');
        } elseif (!memberCan($me, 'links_share') && ($imageUrl !== '' || linkExtractUrls($content) !== [])) {
            $error = memberCanError($me, 'links_share');
        } elseif (ipBanCheck('posten', (int) $me['id'])) {
            // v6.3: IP-Sperre — kein Posten von dieser IP.
            $error = 'Diese IP-Adresse ist gesperrt.';
        } elseif ($content === '' && $imageUrl === '' && $videoUrl === '' && empty($_FILES['wall_image']['name'] ?? '')) {
            $error = 'Bitte einen Text eingeben (oder ein Bild/Video).';
        } elseif (mb_strlen($content) > 500) {
            $error = 'Der Beitrag darf höchstens 500 Zeichen lang sein.';
        } elseif ($imageUrl !== '' && !isValidWallImageUrl($imageUrl)) {
            $error = 'Bitte eine gültige Bild-URL angeben (http(s), .jpg/.png/.gif/.webp).';
        } elseif (!isValidWallVideoUrl($videoUrl)) {
            $error = 'Diese Video-URL wird nicht unterstützt. Erlaubt: YouTube (youtube.com / youtu.be), Twitch-Clips (clips.twitch.tv) und Vimeo (vimeo.com) — jeweils als https-Link.';
        } else {
            // v6.3: Link-Sicherheit — Text, Bild- und Video-Link prüfen.
            $linkCheck = linkCheckText($content, (int) $me['id'], 'wall');
            if (!$linkCheck['ok']) {
                $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
            } elseif ($imageUrl !== '') {
                $imgCheck = linkCheckUrl($imageUrl, (int) $me['id'], 'wall');
                if (!$imgCheck['ok']) {
                    $error = 'Dieser Link ist nicht erlaubt: ' . $imgCheck['domain'];
                }
            }
            if ($error === '' && $videoUrl !== '') {
                $vidCheck = linkCheckUrl($videoUrl, (int) $me['id'], 'wall');
                if (!$vidCheck['ok']) {
                    $error = 'Dieser Link ist nicht erlaubt: ' . $vidCheck['domain'];
                }
            }
        }
        // v6.3: Bilder-Upload (JPG/PNG/GIF/WebP, max. 2 MB).
        $imagePath = '';
        if ($error === '' && !empty($_FILES['wall_image']['name'] ?? '')) {
            $up = handleWallImageUpload($_FILES['wall_image'], (int) $me['id']);
            if (!$up['ok']) {
                $error = $up['error'];
            } else {
                $imagePath = $up['path'];
            }
        }
        if ($error === '') {
            // v6.8: Wortfilter/Auto-Mod — gesperrtes Wort = ablehnen, mit
            // Auto-Mod = automatisch ausblenden (keine Punkte dafür).
            $wfAction = wordfilterAction($content);
            if ($wfAction === 'reject') {
                $error = 'Dein Beitrag enthält ein gesperrtes Wort („' . wordfilterCheck($content) . '") — bitte anders formulieren.';
            } elseif (!floodCheck('wall', 'member:' . (int) $me['id'], 10, 1)) {
                // v6.4: Flood-Schutz — max. 1 Wall-Beitrag je 10 Sekunden.
                $error = 'Bitte warte 10 Sekunden, bevor du den nächsten Beitrag schreibst.';
            } else {
                $hidePost = $wfAction === 'hide';
                $stmt = $pdo->prepare('INSERT INTO {wall_posts} (member_id, content, image_url, video_url, image_path, status) VALUES (:m, :c, :img, :vid, :ip, :s)');
                $stmt->execute([':m' => (int) $me['id'], ':c' => $content, ':img' => $imageUrl, ':vid' => $videoUrl, ':ip' => $imagePath, ':s' => $hidePost ? 'hidden' : 'visible']);
                if ($hidePost) {
                    $msg = 'Dein Beitrag enthält ein gesperrtes Wort und wurde automatisch ausgeblendet — ein Moderator prüft ihn (Moderation).';
                } else {
                    awardPoints((int) $me['id'], 'wall', 5, 'wall-' . (string) $pdo->lastInsertId()); // v6.5: Wall-Beitrag +5 (vorher +2)
                    $msg = 'Beitrag gepostet! (+5 Punkte)';
                }
            }
        }
    } elseif ($action === 'liken') {
        $id = (int) ($_POST['id'] ?? 0);
        if (!memberCan($me, 'wall_like')) {
            $error = memberCanError($me, 'wall_like');
        } else {
            $liked = false;
            try {
                $pdo->prepare('INSERT INTO {wall_likes} (post_id, member_id) VALUES (:p, :m)')->execute([':p' => $id, ':m' => (int) $me['id']]);
                $liked = true;
            } catch (Throwable $ex) {
                // schon gelikt → Like zurücknehmen
                $pdo->prepare('DELETE FROM {wall_likes} WHERE post_id = :p AND member_id = :m')->execute([':p' => $id, ':m' => (int) $me['id']]);
            }
            if ($liked) {
                $author = $pdo->prepare('SELECT member_id FROM {wall_posts} WHERE id = :id LIMIT 1');
                $author->execute([':id' => $id]);
                $aRow = $author->fetch();
                if ($aRow !== false) {
                    // v6.5: Like erhalten +1 Punkt (Einmal-Schutz über ref_key; Like
                    // zurücknehmen = kein Abzug, erneutes Liken = keine neuen Punkte).
                    awardPoints((int) $aRow['member_id'], 'wall_like_erhalten', 1, 'walllike-' . $id . '-' . (int) $me['id']);
                    notifyMember((int) $aRow['member_id'], 'wall_like', (int) $me['id'], $id, $me['display_name'] . ' hat deinen Wall-Beitrag gelikt.', 'wall.php?id=' . $id);
                }
            }
        }
    } elseif ($action === 'reposten') {
        $id = (int) ($_POST['id'] ?? 0);
        if (!memberCan($me, 'wall_repost')) {
            $error = memberCanError($me, 'wall_repost');
        } elseif (!repostWallPost($id, (int) $me['id'])) {
            // schon gerepostet → Repost zurücknehmen
            unrepostWallPost($id, (int) $me['id']);
            $msg = 'Repost zurückgenommen.';
        } else {
            $msg = 'Repostet!';
            $author = $pdo->prepare('SELECT member_id FROM {wall_posts} WHERE id = :id LIMIT 1');
            $author->execute([':id' => $id]);
            $aRow = $author->fetch();
            if ($aRow !== false) {
                notifyMember((int) $aRow['member_id'], 'wall_repost', (int) $me['id'], $id, $me['display_name'] . ' hat deinen Wall-Beitrag gerepostet.', 'wall.php?id=' . $id);
            }
        }
    } elseif ($action === 'kommentieren') {
        $id = (int) ($_POST['id'] ?? 0);
        $text = trim((string) ($_POST['kommentar'] ?? ''));
        if (!memberCan($me, 'wall_comment')) {
            $error = memberCanError($me, 'wall_comment');
        } elseif ($text === '' || mb_strlen($text) > 500) {
            $error = 'Bitte einen Kommentar eingeben (max. 500 Zeichen).';
        } else {
            $linkCheck = linkCheckText($text, (int) $me['id'], 'wall');
            if (!$linkCheck['ok']) {
                $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
            } elseif (wordfilterCheck($text) !== '') {
                // v6.8: Wortfilter — Kommentare haben keinen Status, deshalb
                // wird ein Treffer abgelehnt (statt ausgeblendet).
                $error = 'Dein Kommentar enthält ein gesperrtes Wort („' . wordfilterCheck($text) . '") — bitte anders formulieren.';
            } else {
                $stmt = $pdo->prepare('SELECT id, member_id FROM {wall_posts} WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $id]);
                $post = $stmt->fetch();
                if ($post === false) {
                    $error = 'Beitrag nicht gefunden.';
                } elseif (!floodCheck('wall_kommentar', 'member:' . (int) $me['id'], 10, 1)) {
                    // v6.4: Flood-Schutz — max. 1 Kommentar je 10 Sekunden.
                    $error = 'Bitte warte 10 Sekunden, bevor du den nächsten Kommentar schreibst.';
                } else {
                    $pdo->prepare('INSERT INTO {wall_comments} (post_id, member_id, content) VALUES (:p, :m, :c)')
                        ->execute([':p' => $id, ':m' => (int) $me['id'], ':c' => $text]);
                    // v6.5: Kommentar +2 Punkte.
                    awardPoints((int) $me['id'], 'wall_kommentar', 2, 'wallcomment-' . (string) $pdo->lastInsertId());
                    $msg = 'Kommentar gepostet! (+2 Punkte)';
                    notifyMember((int) $post['member_id'], 'wall_comment', (int) $me['id'], $id, $me['display_name'] . ' hat deinen Wall-Beitrag kommentiert.', 'wall.php?id=' . $id);
                }
            }
        }
    } elseif ($action === 'kommentar_liken') {
        $cid = (int) ($_POST['kommentar_id'] ?? 0);
        if (!memberCan($me, 'wall_comment_like')) {
            $error = memberCanError($me, 'wall_comment_like');
        } else {
            $liked = false;
            try {
                $pdo->prepare('INSERT INTO {wall_comment_likes} (comment_id, member_id) VALUES (:c, :m)')->execute([':c' => $cid, ':m' => (int) $me['id']]);
                $liked = true;
            } catch (Throwable $ex) {
                $pdo->prepare('DELETE FROM {wall_comment_likes} WHERE comment_id = :c AND member_id = :m')->execute([':c' => $cid, ':m' => (int) $me['id']]);
            }
            if ($liked) {
                $cStmt = $pdo->prepare('SELECT c.member_id, c.post_id FROM {wall_comments} c WHERE c.id = :id LIMIT 1');
                $cStmt->execute([':id' => $cid]);
                $cRow = $cStmt->fetch();
                if ($cRow !== false) {
                    notifyMember((int) $cRow['member_id'], 'comment_like', (int) $me['id'], (int) $cRow['post_id'], $me['display_name'] . ' hat deinen Kommentar gelikt.', 'wall.php?id=' . (int) $cRow['post_id']);
                }
            }
        }
    } elseif ($action === 'kommentar_loeschen') {
        $cid = (int) ($_POST['kommentar_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM {wall_comments} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $cid]);
        $comment = $stmt->fetch();
        if ($comment !== false && canDeleteWallComment($comment, $me)) {
            $pdo->prepare('DELETE FROM {wall_comment_likes} WHERE comment_id = :id')->execute([':id' => $cid]);
            $pdo->prepare('DELETE FROM {wall_comments} WHERE id = :id')->execute([':id' => $cid]);
            $msg = 'Kommentar gelöscht.';
        }
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM {wall_posts} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $post = $stmt->fetch();
        if ($post !== false && canDeleteWallPost($post, $me)) {
            // v6.3: löscht auch Kommentare, Likes, Reposts und die Bild-Datei.
            deleteWallPostCompletely($id);
            $msg = 'Beitrag gelöscht.';
        }
    }
}

$total = countWallPosts((int) $me['id'], ['tag' => $tag, 'member_id' => $filterMember !== null ? (int) $filterMember['id'] : 0]);
$pages = max(1, (int) ceil($total / $perPage));
if ($page > $pages) {
    $page = $pages;
}
$posts = getWallPosts((int) $me['id'], [
    'tag' => $tag,
    'member_id' => $filterMember !== null ? (int) $filterMember['id'] : 0,
    'limit' => $perPage,
    'offset' => ($page - 1) * $perPage,
]);
// v6.3: Einzelansicht für Benachrichtigungs-Links (wall.php?id=...).
$singleId = (int) ($_GET['id'] ?? 0);
if ($singleId > 0) {
    $posts = array_values(array_filter($posts, static fn(array $p): bool => (int) $p['id'] === $singleId));
    if ($posts === []) {
        $stmt = $pdo->prepare('SELECT * FROM {wall_posts} WHERE id = :id AND status = \'visible\' LIMIT 1');
        $stmt->execute([':id' => $singleId]);
        $single = $stmt->fetch();
        if ($single !== false) {
            $posts = getWallPosts((int) $me['id'], ['limit' => 50]);
            $posts = array_values(array_filter($posts, static fn(array $p): bool => (int) $p['id'] === $singleId));
        }
    }
}
$base = 'wall.php?' . http_build_query(array_filter(['tag' => $tag !== '' ? $tag : null, 'user' => $userFilter !== '' ? $userFilter : null]));
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Wall</h1>
    <p class="muted">Kurze Beiträge an die Community — max. 500 Zeichen, #Hashtags werden klickbar. Nur eingeloggte Mitglieder sehen die Wall.</p>
    <?php if ($filterMember !== null): ?>
      <p class="alert">Beiträge von <strong><?php echo e($filterMember['display_name']); ?></strong> · <a href="wall.php">Alle Beiträge ansehen →</a></p>
    <?php endif; ?>
    <?php if ($tag !== ''): ?>
      <p class="alert">Hashtag <strong>#<?php echo e($tag); ?></strong> · <a href="wall.php">Alle Beiträge ansehen →</a></p>
    <?php endif; ?>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <?php if (memberCan($me, 'wall_post')): ?>
    <form method="post" action="wall.php" enctype="multipart/form-data" class="form-block wall-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="posten">
      <label>Was gibt's Neues? (max. 500 Zeichen)
        <textarea name="content" rows="3" maxlength="500" placeholder="Schreib etwas … #squad"></textarea>
      </label>
      <label>Bild hochladen (optional, JPG/PNG/GIF/WebP, max. 2 MB)
        <input type="file" name="wall_image" accept="image/jpeg,image/png,image/gif,image/webp">
      </label>
      <label>Bild-URL (optional, statt Upload)
        <input type="url" name="image_url" placeholder="https://…/bild.jpg">
      </label>
      <label>Video-Link (optional, kein Upload — nur eingebetteter Player)
        <input type="url" name="video_url" placeholder="https://www.youtube.com/watch?v=… / https://youtu.be/… / Twitch-Clip / Vimeo">
      </label>
      <p class="muted small">Erlaubt: YouTube, Twitch-Clips und Vimeo als https-Link. Das Video wird als Player im Beitrag angezeigt. Fremde URLs werden abgelehnt. Mindestens Text, Bild oder Video nötig.</p>
      <button class="btn" type="submit">Posten</button>
    </form>
    <?php else: ?>
    <p class="alert"><?php echo e(memberCanError($me, 'wall_post')); ?></p>
    <?php endif; ?>

    <?php if ($posts === []): ?>
      <p class="muted">Noch keine Beiträge<?php echo $tag !== '' ? ' mit #' . e($tag) : ''; ?> — sei der Erste!</p>
    <?php else: ?>
      <ul class="wall-list">
        <?php foreach ($posts as $p): ?>
          <li class="wall-post">
            <div class="wall-head">
              <a class="member-head" href="profil.php?user=<?php echo urlencode((string) $p['username']); ?>">
                <?php if (!empty($p['avatar_url'])): ?>
                  <img class="avatar" src="<?php echo e($p['avatar_url']); ?>" alt="Avatar von <?php echo e($p['display_name']); ?>" width="36" height="36">
                <?php else: ?>
                  <span class="avatar" aria-hidden="true"><?php echo e(memberInitials($p)); ?></span>
                <?php endif; ?>
                <span>
                  <strong><?php echo e($p['display_name']); ?></strong> <?php echo verifiedBadgeHtml($p); ?> <?php echo groupBadgeHtml($p); ?> <?php echo levelBadgeHtml((int) ($p['points'] ?? 0)); ?>
                  <span class="muted small">@<?php echo e($p['username']); ?> · <?php echo e(formatDate($p['created_at'])); ?></span>
                </span>
              </a>
              <?php if (!empty($p['repost_of'])): ?><span class="badge-repost">↻ Repost</span><?php endif; ?>
            </div>
            <?php if (!empty($p['repost_of'])): ?>
              <?php if ($p['original'] !== null): ?>
                <div class="wall-repost-box">
                  <strong><a href="profil.php?user=<?php echo urlencode((string) $p['original']['username']); ?>"><?php echo e($p['original']['display_name']); ?></a></strong> <?php echo verifiedBadgeHtml($p['original']); ?> <?php echo groupBadgeHtml($p['original']); ?> <?php echo levelBadgeHtml((int) ($p['original']['points'] ?? 0)); ?>
                  <span class="muted small"><?php echo e(formatDate($p['original']['created_at'])); ?></span>
                  <p><?php echo wallFormatContent((string) $p['original']['content']); ?></p>
                  <?php if (!empty($p['original']['image_path'])): ?><p><a class="wall-lightbox-link" href="<?php echo e($p['original']['image_path']); ?>"><img class="wall-image wall-upload-image" src="<?php echo e($p['original']['image_path']); ?>" alt="Hochgeladenes Bild" loading="lazy"></a></p><?php endif; ?>
                  <?php echo wallVideoHtml((string) ($p['original']['video_url'] ?? '')); ?>
                </div>
              <?php else: ?>
                <p class="muted small">Das Original wurde gelöscht oder ist nicht mehr sichtbar.</p>
              <?php endif; ?>
            <?php else: ?>
              <?php if (trim((string) $p['content']) !== ''): ?><p class="wall-content"><?php echo wallFormatContent((string) $p['content']); ?></p><?php endif; ?>
              <?php if (!empty($p['image_url'])): ?><p><img class="wall-image" src="<?php echo e($p['image_url']); ?>" alt="Bild zum Wall-Beitrag" loading="lazy"></p><?php endif; ?>
              <?php if (!empty($p['image_path'])): ?><p><a class="wall-lightbox-link" href="<?php echo e($p['image_path']); ?>"><img class="wall-image wall-upload-image" src="<?php echo e($p['image_path']); ?>" alt="Hochgeladenes Bild zum Wall-Beitrag" loading="lazy"></a></p><?php endif; ?>
              <?php echo wallVideoHtml((string) ($p['video_url'] ?? '')); ?>
            <?php endif; ?>
            <div class="wall-actions">
              <?php if (empty($p['repost_of'])): ?>
              <?php if (memberCan($me, 'wall_like')): ?>
              <form method="post" action="<?php echo e($base); ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="liken">
                <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                <button class="wall-btn<?php echo $p['liked_by_me'] ? ' wall-btn-active' : ''; ?>" type="submit">♥ <?php echo (int) $p['like_count']; ?> <?php echo $p['liked_by_me'] ? 'Geliked' : 'Liken'; ?></button>
              </form>
              <?php endif; ?>
              <?php if (memberCan($me, 'wall_repost')): ?>
              <form method="post" action="wall.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="reposten">
                <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                <button class="wall-btn<?php echo $p['reposted_by_me'] ? ' wall-btn-active' : ''; ?>" type="submit">↻ <?php echo (int) $p['repost_count']; ?> <?php echo $p['reposted_by_me'] ? 'Gerepostet' : 'Reposten'; ?></button>
              </form>
              <?php endif; ?>
              <?php endif; ?>
              <?php if (canDeleteWallPost($p, $me)): ?>
              <form method="post" action="wall.php" class="inline-form" data-confirm="Beitrag wirklich löschen?">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="loeschen">
                <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                <button class="link-danger" type="submit">Löschen</button>
              </form>
              <?php endif; ?>
              <a class="muted small" href="melden.php?typ=wall&amp;id=<?php echo (int) $p['id']; ?>">Melden</a>
            </div>
            <?php if (empty($p['repost_of'])): ?>
            <div class="wall-comments">
              <?php $comments = getWallComments((int) $p['id'], (int) $me['id']); ?>
              <button class="wall-btn wall-comments-toggle" type="button" data-target="comments-<?php echo (int) $p['id']; ?>" aria-expanded="<?php echo $singleId === (int) $p['id'] ? 'true' : 'false'; ?>">💬 <?php echo (int) ($p['comment_count'] ?? count($comments)); ?> <?php echo ((int) ($p['comment_count'] ?? count($comments))) === 1 ? 'Kommentar' : 'Kommentare'; ?></button>
              <div class="wall-comments-list" id="comments-<?php echo (int) $p['id']; ?>"<?php echo $singleId === (int) $p['id'] ? '' : ' hidden'; ?>>
                <?php if ($comments === []): ?>
                  <p class="muted small">Noch keine Kommentare.</p>
                <?php else: ?>
                  <ul class="comment-list">
                    <?php foreach ($comments as $c): ?>
                    <li class="comment-item">
                      <a href="profil.php?user=<?php echo urlencode((string) $c['username']); ?>"><strong><?php echo e($c['display_name']); ?></strong></a> <?php echo verifiedBadgeHtml($c); ?> <?php echo groupBadgeHtml($c); ?> <?php echo levelBadgeHtml((int) ($c['points'] ?? 0)); ?>
                      <span class="muted small"><?php echo e(formatDate($c['created_at'])); ?></span>
                      <p><?php echo wallFormatContent((string) $c['content']); ?></p>
                      <div class="comment-actions">
                        <?php if (memberCan($me, 'wall_comment_like')): ?>
                        <form method="post" action="<?php echo e($base); ?>" class="inline-form">
                          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                          <input type="hidden" name="action" value="kommentar_liken">
                          <input type="hidden" name="kommentar_id" value="<?php echo (int) $c['id']; ?>">
                          <button class="wall-btn<?php echo !empty($c['liked_by_me']) ? ' wall-btn-active' : ''; ?>" type="submit">♥ <?php echo (int) $c['like_count']; ?></button>
                        </form>
                        <?php endif; ?>
                        <?php if (canDeleteWallComment($c, $me)): ?>
                        <form method="post" action="wall.php" class="inline-form" data-confirm="Kommentar wirklich löschen?">
                          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                          <input type="hidden" name="action" value="kommentar_loeschen">
                          <input type="hidden" name="kommentar_id" value="<?php echo (int) $c['id']; ?>">
                          <button class="link-danger" type="submit">Löschen</button>
                        </form>
                        <?php endif; ?>
                      </div>
                    </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
                <?php if (memberCan($me, 'wall_comment')): ?>
                <form method="post" action="wall.php" class="form-block comment-form">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="kommentieren">
                  <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                  <label>Kommentar (max. 500 Zeichen)
                    <input type="text" name="kommentar" maxlength="500" required placeholder="Schreib einen Kommentar …">
                  </label>
                  <button class="btn btn-small" type="submit">Kommentieren</button>
                </form>
                <?php else: ?>
                <p class="muted small"><?php echo e(memberCanError($me, 'wall_comment')); ?></p>
                <?php endif; ?>
              </div>
            </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="Seiten">
          <?php if ($page > 1): ?><a class="btn btn-small btn-ghost" href="<?php echo e($base . '&seite=' . ($page - 1)); ?>">← Zurück</a><?php endif; ?>
          <span class="muted">Seite <?php echo $page; ?> von <?php echo $pages; ?> (<?php echo $total; ?> Beiträge)</span>
          <?php if ($page < $pages): ?><a class="btn btn-small btn-ghost" href="<?php echo e($base . '&seite=' . ($page + 1)); ?>">Weiter →</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
