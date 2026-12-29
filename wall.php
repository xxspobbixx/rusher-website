<?php
// v7.8: Wall-Redesign (Layout wie Modell) — v5: Wall / Pinnwand — nur für eingeloggte Mitglieder (kein öffentlicher
// Schalter, Privatsphäre wie Gästebuch/Mitglieder). Kurze Beiträge (max.
// 500 Zeichen, Hashtags #... werden klickbar), optional Bild-URL (kein
// Upload), liken, reposten, löschen (eigene + Moderator/Admin), melden.
// Hashtag-Filter: wall.php?tag=..., Profil-Wall: wall.php?user=...
declare(strict_types=1);
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.0
require_once __DIR__ . '/includes/clips.php'; // v8.3.0: Clips + Video-Stories
require_once __DIR__ . '/includes/wall_polls.php'; // v10.3.0: Wall-Umfragen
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
// v10.0.0: Faellige geplante Beitraege veroeffentlichen (kein Cron noetig).
try {
  $due=$pdo->query("SELECT id,member_id FROM {wall_posts} WHERE status='scheduled' AND publish_at IS NOT NULL AND publish_at<=NOW() ORDER BY publish_at LIMIT 50")->fetchAll();
  foreach($due as $d){$pdo->prepare("UPDATE {wall_posts} SET status='visible',created_at=publish_at WHERE id=:id AND status='scheduled'")->execute([':id'=>(int)$d['id']]);
    if(function_exists('v70Award'))v70Award((int)$d['member_id'],'wall',5,'wall-'.(int)$d['id']);elseif(function_exists('awardPoints'))awardPoints((int)$d['member_id'],'wall',5,'wall-'.(int)$d['id']);
    notifyMember((int)$d['member_id'],'wall_like',(int)$d['member_id'],(int)$d['id'],'Dein geplanter Wall-Beitrag wurde veröffentlicht.','wall.php?id='.(int)$d['id'],true);}
} catch(Throwable $ex) {}
// v8.2.2: Autoload statt Seiten-Navigation — normale Ansicht startet immer
// bei den neuesten Beiträgen, weitere lädt der Sentinel per Ajax nach.
$isAjax = (string) ($_GET['ajax'] ?? '') === '1';
$page = $isAjax ? max(1, (int) ($_GET['seite'] ?? 1)) : 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    // v8.3.0: Story-Ajax (Ansehen/Reaktion/Antwort/Löschen) als JSON.
    if (in_array($action, ['story_view', 'story_reaction', 'story_reply', 'story_delete'], true)) {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        if ($action === 'story_view') {
            echo json_encode(clipsRecordStoryView((int) $me['id'], (int) ($_POST['id'] ?? 0)), JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'story_reaction') {
            echo json_encode(clipsReactToStory((int) $me['id'], (int) ($_POST['id'] ?? 0), (string) ($_POST['emoji'] ?? '')), JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'story_delete') {
            $sid = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT member_id, image_path, media_path FROM {wall_stories} WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $sid]);
            $row = $stmt->fetch();
            if ($row === false || ((int) $row['member_id'] !== (int) $me['id'] && !isCommunityModerator())) {
                echo json_encode(['ok' => false, 'error' => 'Story nicht gefunden.'], JSON_UNESCAPED_UNICODE);
            } else {
                foreach (['image_path', 'media_path'] as $col) {
                    if (!empty($row[$col]) && is_file(__DIR__ . '/' . (string) $row[$col])) { @unlink(__DIR__ . '/' . (string) $row[$col]); }
                }
                $pdo->prepare('DELETE FROM {wall_stories} WHERE id = :id')->execute([':id' => $sid]);
                echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
            }
        } else { // story_reply: private Chat-Nachricht an den Story-Autor
            $targetId = (int) ($_POST['member_id'] ?? 0);
            $text = trim((string) ($_POST['text'] ?? ''));
            if ($text === '' || mb_strlen($text) > 500 || $targetId <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Bitte eine Antwort eingeben (max. 500 Zeichen).'], JSON_UNESCAPED_UNICODE);
            } else {
                require_once __DIR__ . '/includes/chat.php';
                $res = chatSendMessage($me, 'user:' . $targetId, '↩️ Antwort auf deine Story: ' . $text);
                echo json_encode(['ok' => !empty($res['ok']), 'error' => (string) ($res['error'] ?? '')], JSON_UNESCAPED_UNICODE);
            }
        }
        exit;
    }
    // v9.0.0: Like/Reaktion/Kommentar-Like per AJAX (kein Reload).
    if ((string) ($_POST['ajax_like'] ?? '') === '1' && in_array($action, ['reaktion', 'liken', 'kommentar_liken'], true)) {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        if ($action === 'kommentar_liken') {
            if (!memberCan($me, 'wall_comment_like')) { echo json_encode(['ok'=>false,'error'=>memberCanError($me,'wall_comment_like')]); exit; }
            $cid = (int) ($_POST['kommentar_id'] ?? 0); $liked = false;
            try { $pdo->prepare('INSERT INTO {wall_comment_likes} (comment_id, member_id) VALUES (:c,:m)')->execute([':c'=>$cid,':m'=>(int)$me['id']]); $liked = true; }
            catch (Throwable $ex) { $pdo->prepare('DELETE FROM {wall_comment_likes} WHERE comment_id=:c AND member_id=:m')->execute([':c'=>$cid,':m'=>(int)$me['id']]); }
            if ($liked) { $st=$pdo->prepare('SELECT c.member_id,c.post_id FROM {wall_comments} c WHERE c.id=:id LIMIT 1'); $st->execute([':id'=>$cid]); $r=$st->fetch(); if ($r) notifyMember((int)$r['member_id'],'comment_like',(int)$me['id'],(int)$r['post_id'],$me['display_name'].' hat deinen Kommentar gelikt.','wall.php?id='.(int)$r['post_id']); }
            $st=$pdo->prepare('SELECT COUNT(*) FROM {wall_comment_likes} WHERE comment_id=:c'); $st->execute([':c'=>$cid]);
            echo json_encode(['ok'=>true,'liked'=>$liked,'count'=>(int)$st->fetchColumn()]); exit;
        }
        $postId = (int) ($_POST['id'] ?? 0);
        $reaction = $action === 'liken' ? 'like' : (string) ($_POST['reaktion'] ?? '');
        $res = v70SetWallReaction((int) $me['id'], $postId, $reaction);
        echo json_encode(['ok'=>!empty($res['ok']),'error'=>(string)($res['error'] ?? ''),'counts'=>v70WallReactionCounts($postId),'my_reaction'=>v70MyWallReaction((int)$me['id'],$postId)], JSON_UNESCAPED_UNICODE); exit;
    }
    if ($action === 'posten') {
        $content = trim((string) ($_POST['content'] ?? ''));
        $imageUrl = trim((string) ($_POST['image_url'] ?? ''));
        // v6.3: optionales Video (nur Embed-Link, kein Upload).
        $videoUrl = trim((string) ($_POST['video_url'] ?? ''));
        $publishRaw=trim((string)($_POST['publish_at']??''));$publishAt=null;$publishTs=$publishRaw!==''?strtotime($publishRaw):false;if($publishRaw!==''&&$publishTs!==false&&$publishTs>time()+60)$publishAt=date('Y-m-d H:i:s',$publishTs);
        $pollInput = wallPollValidateInput($_POST, $publishAt); // v10.3.0
        // v6.3: Berechtigung — Gruppe muss wall_post dürfen.
        if (empty($pollInput['ok'])) {
            $error = (string) ($pollInput['error'] ?? t('poll.error_options'));
        } elseif (!memberCan($me, 'wall_post')) {
            $error = memberCanError($me, 'wall_post');
        } elseif (!memberCan($me, 'wall_video') && $videoUrl !== '') {
            $error = memberCanError($me, 'wall_video');
        } elseif (!memberCan($me, 'links_share') && ($imageUrl !== '' || linkExtractUrls($content) !== [])) {
            $error = memberCanError($me, 'links_share');
        } elseif (ipBanCheck('posten', (int) $me['id'])) {
            // v6.3: IP-Sperre — kein Posten von dieser IP.
            $error = 'Diese IP-Adresse ist gesperrt.';
        } elseif ($content === '' && $imageUrl === '' && $videoUrl === '' && empty($_FILES['wall_image']['name'] ?? '') && !empty($pollInput['none'])) {
            $error = 'Bitte einen Text eingeben (oder ein Bild/Video).';
        } elseif ($publishRaw!==''&&$publishAt===null) { $error='Geplante Zeit muss in der Zukunft liegen.'; } elseif (mb_strlen($content) > 500) {
            $error = 'Der Beitrag darf höchstens 500 Zeichen lang sein.';
        } elseif ($imageUrl !== '' && !isValidWallImageUrl($imageUrl)) {
            $error = 'Bitte eine gültige Bild-URL angeben (http(s), .jpg/.png/.gif/.webp).';
        } elseif (!isValidWallVideoUrl($videoUrl)) {
            $error = 'Diese Video-URL wird nicht unterstützt. Erlaubt: YouTube (youtube.com / youtu.be), Twitch-Clips (clips.twitch.tv), Vimeo (vimeo.com) und Kick (kick.com / player.kick.com) — jeweils als https-Link.';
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
                // v7.0: anonymes Posten (Autor nur für Admins/Mods sichtbar).
                $anonymous = isset($_POST['anonym']) && $_POST['anonym'] === '1' ? 1 : 0; $audience=in_array($_POST['audience']??'', ['members','friends','only_me'],true)?$_POST['audience']:(profileSettingsGet((int)$me['id'])['wall_default_audience']??'members');
                if ($anonymous === 1 && v70ColumnExists('wall_posts', 'anonymous')) {
                    $stmt = $pdo->prepare('INSERT INTO {wall_posts} (member_id, content, image_url, video_url, image_path, anonymous, status, publish_at, audience) VALUES (:m, :c, :img, :vid, :ip, :a, :s, :pub, :aud)');
                    $stmt->execute([':m' => (int) $me['id'], ':c' => $content, ':img' => $imageUrl, ':vid' => $videoUrl, ':ip' => $imagePath, ':a' => $anonymous, ':s' => $hidePost ? 'hidden' : ($publishAt?'scheduled':'visible'), ':pub'=>$publishAt,':aud'=>$audience]);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO {wall_posts} (member_id, content, image_url, video_url, image_path, status, publish_at, audience) VALUES (:m, :c, :img, :vid, :ip, :s, :pub, :aud)');
                    $stmt->execute([':m' => (int) $me['id'], ':c' => $content, ':img' => $imageUrl, ':vid' => $videoUrl, ':ip' => $imagePath, ':s' => $hidePost ? 'hidden' : ($publishAt?'scheduled':'visible'), ':pub'=>$publishAt,':aud'=>$audience]);
                }
                // v7.3-Fix: Post-ID SOFORT nach dem INSERT sichern — die
                // Quest-/Badge-Aufrufe unten führen eigene INSERTs aus, danach
                // liefert lastInsertId() 0 bzw. eine fremde ID (ref_key 'wall-0'
                // hat alle weiteren Wall-Awards per Dedup blockiert).
                $newPostId = (int) $pdo->lastInsertId(); recordMentionReviews($content,$me,'wall',$newPostId);
                if (empty($pollInput['none'])) wallPollCreate($newPostId, $pollInput); // v10.3.0
                // v7.0: Tagesaufgabe „Wall-Beitrag" + Entwurf löschen + Badges.
                if(!$publishAt)v70MarkQuestDone((int) $me['id'], 'wall');
                try { $pdo->prepare('DELETE FROM {wall_drafts} WHERE member_id = :m')->execute([':m' => (int) $me['id']]); } catch (Throwable $ex) {}
                if(!$publishAt)v70CheckBadges((int) $me['id']);
                if ($publishAt && !$hidePost) { $msg='Beitrag geplant für '.date('d.m.Y H:i',$publishTs).' Uhr.'; } elseif ($hidePost) {
                    $msg = 'Dein Beitrag enthält ein gesperrtes Wort und wurde automatisch ausgeblendet — ein Moderator prüft ihn (Moderation).';
                } else {
                    // v7.3-Fix: v70Award statt awardPoints — so greifen
                    // Punkte-Booster (x2) und Haustier-Bonus; ref_key nutzt die
                    // direkt nach dem INSERT gesicherte Post-ID.
                    if (function_exists('v70Award')) {
                        v70Award((int) $me['id'], 'wall', 5, 'wall-' . $newPostId);
                    } else {
                        awardPoints((int) $me['id'], 'wall', 5, 'wall-' . $newPostId); // v6.5: Wall-Beitrag +5 (vorher +2)
                    }
                    // v7.3: Plugins — neue Inhalte an Discord/Telegram melden.
                    pluginNotifyNewContent('wall', mb_substr($content, 0, 100), url('wall.php'));
                    if (function_exists('welcomeCheckComplete')) {
                        welcomeCheckComplete($me);
                    }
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
            $ps=$pdo->prepare('SELECT * FROM {wall_posts} WHERE id=:id LIMIT 1');$ps->execute([':id'=>$id]);$prow=$ps->fetch();
            if($prow===false||!canViewWallPostRow($me,$prow)){$error='Beitrag nicht gefunden.';}else try {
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
                $stmt = $pdo->prepare('SELECT * FROM {wall_posts} WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $id]);
                $post = $stmt->fetch();
                if ($post === false || !canViewWallPostRow($me,$post)) {
                    $error = 'Beitrag nicht gefunden.';
                } elseif (($postOwner=getMemberById((int)$post['member_id'])) && !interactionAllows($me,$postOwner,'who_comment')) { $error='Diese Person erlaubt keine Kommentare von dir.';
                } elseif (!floodCheck('wall_kommentar', 'member:' . (int) $me['id'], 10, 1)) {
                    // v6.4: Flood-Schutz — max. 1 Kommentar je 10 Sekunden.
                    $error = 'Bitte warte 10 Sekunden, bevor du den nächsten Kommentar schreibst.';
                } else {
                    $pdo->prepare('INSERT INTO {wall_comments} (post_id, member_id, content) VALUES (:p, :m, :c)')
                        ->execute([':p' => $id, ':m' => (int) $me['id'], ':c' => $text]);
                    // v6.5: Kommentar +2 Punkte.
                    awardPoints((int) $me['id'], 'wall_kommentar', 2, 'wallcomment-' . (string) $pdo->lastInsertId());
                    v70MarkQuestDone((int) $me['id'], 'kommentar'); // v7.0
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
            $cs=$pdo->prepare('SELECT p.* FROM {wall_comments} c JOIN {wall_posts} p ON p.id=c.post_id WHERE c.id=:id LIMIT 1');$cs->execute([':id'=>$cid]);$crow=$cs->fetch();
            if($crow===false||!canViewWallPostRow($me,$crow)){$error='Kommentar nicht gefunden.';}else try {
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
    } elseif ($action === 'reaktion') { // v7.0: 6 Reaktionen
        $res = v70SetWallReaction((int) $me['id'], (int) ($_POST['id'] ?? 0), (string) ($_POST['reaktion'] ?? ''));
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
    } elseif ($action === 'merken') { // v7.0: Beitrag merken
        $res = v70ToggleWallSaved((int) $me['id'], (int) ($_POST['id'] ?? 0));
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
    } elseif ($action === 'entwurf') { // v7.0: Entwurf speichern
        v70SaveWallDraft((int) $me['id'], trim((string) ($_POST['content'] ?? '')), trim((string) ($_POST['image_url'] ?? '')), trim((string) ($_POST['video_url'] ?? '')));
        $msg = 'Entwurf gespeichert — er liegt beim nächsten Besuch wieder im Composer.';
    } elseif ($action === 'story') { // v8.3.0: Story mit Bild oder Video (24h)
        $storyText = trim((string) ($_POST['story_text'] ?? ''));
        $storyMedia = '';
        $storyType = 'text';
        $storyDuration = max(0, min(600, (int) ($_POST['story_dauer'] ?? 0)));
        if (!empty($_FILES['story_media']['name'] ?? '')) {
            $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) ($_FILES['story_media']['tmp_name'] ?? ''));
            if (str_starts_with($mime, 'video/')) {
                $up = clipsHandleVideoUpload($_FILES['story_media'], (int) $me['id'], 'stories', 50);
                if (!$up['ok']) { $error = $up['error']; } else { $storyMedia = $up['path']; $storyType = 'video'; }
            } else {
                $up = handleWallImageUpload($_FILES['story_media'], (int) $me['id']);
                if (!$up['ok']) { $error = $up['error']; } else { $storyMedia = $up['path']; $storyType = 'image'; }
            }
        } elseif (!empty($_FILES['story_image']['name'] ?? '')) {
            $up = handleWallImageUpload($_FILES['story_image'], (int) $me['id']);
            if (!$up['ok']) { $error = $up['error']; } else { $storyMedia = $up['path']; $storyType = 'image'; }
        }
        if ($error === '') {
            $res = clipsCreateStory((int) $me['id'], $storyText, $storyMedia, $storyType, $storyDuration);
            if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
        }
    } elseif ($action === 'onboarding_ausblenden') { // v7.0: Onboarding 3 Tage ausblenden
        try { $pdo->prepare('UPDATE {members} SET onboarding_hidden_until = DATE_ADD(CURDATE(), INTERVAL 3 DAY) WHERE id = :m')->execute([':m' => (int) $me['id']]); } catch (Throwable $ex) {}
        $msg = 'Onboarding-Checkliste für 3 Tage ausgeblendet.';
    } elseif ($action === 'anpinnen' || $action === 'losloesen') { // v7.8: Beitrag anpinnen (nur Mods/Admins)
        if (!isCommunityModerator()) {
            $error = 'Nur Moderatoren und Admins können Beiträge anpinnen.';
        } elseif (setWallPostPinned((int) ($_POST['id'] ?? 0), $action === 'anpinnen')) {
            $msg = $action === 'anpinnen' ? 'Beitrag angepinnt — er steht jetzt oben auf der Wall.' : 'Anpinnung entfernt.';
        } else {
            $error = 'Anpinnen nicht möglich — bitte zuerst das Update ausführen (install/?repair=1).';
        }
    } elseif ($action === 'geplant_loeschen' || $action === 'geplant_jetzt') {
        $id=(int)($_POST['id']??0);
        if($action==='geplant_loeschen'){$pdo->prepare("DELETE FROM {wall_posts} WHERE id=:id AND member_id=:m AND status='scheduled'")->execute([':id'=>$id,':m'=>(int)$me['id']]);$msg='Geplanter Beitrag gelöscht.';}
        else{$pdo->prepare("UPDATE {wall_posts} SET status='visible',created_at=NOW(),publish_at=NULL WHERE id=:id AND member_id=:m AND status='scheduled'")->execute([':id'=>$id,':m'=>(int)$me['id']]);if(function_exists('v70Award'))v70Award((int)$me['id'],'wall',5,'wall-'.$id);elseif(function_exists('awardPoints'))awardPoints((int)$me['id'],'wall',5,'wall-'.$id);$msg='Beitrag jetzt veröffentlicht.';}
    } elseif ($action === 'poll_abstimmen') { // v10.3.0
        $res = wallPollVote($me, (int) ($_POST['id'] ?? 0), (array) ($_POST['poll_choice'] ?? []));
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
    } elseif ($action === 'poll_beenden') { // v10.3.0
        $res = wallPollEnd($me, (int) ($_POST['id'] ?? 0));
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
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

// v7.0: Gemerkte Beiträge (eigene Seite über ?gemerkt=1).
$showSaved = (string) ($_GET['gemerkt'] ?? '') === '1';
$savedPosts = $showSaved ? v70MySavedPosts((int) $me['id']) : [];
$storyGroups = clipsActiveStoriesGrouped((int) $me['id']); // v8.3.0: Stories gruppiert + Gesehen-Status
// v7.6: Willkommens-Ablauf ersetzt die alte v7.0-Onboarding-Liste.
$draft = v70LoadWallDraft((int) $me['id']); // v7.0: Entwurf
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
if ($showSaved) {
    // Gemerkte Beiträge haben kein like_count/repost_count aus getWallPosts —
    // für die Anzeige reichen die Felder aus v70MySavedPosts (mit Defaults).
    $posts = array_map(static function (array $sp): array {
        $sp['liked_by_me'] = false;
        $sp['reposted_by_me'] = false;
        $sp['like_count'] = 0;
        $sp['repost_count'] = 0;
        $sp['comment_count'] = 0;
        $sp['original'] = null;
        return $sp;
    }, $savedPosts);
}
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
// v7.8: Wall-Redesign nach dem Modell (test.srv-src.de, nur Design-Vorbild,
// Code frisch): Stories-Reihe, zweifarbiger Titel, Composer-Karte,
// Beitrags-Karten mit Online-Punkt, Angepinnt-Badge, Level-Pille,
// Hashtag-Chips und runden Reaktions-Buttons. Alle bisherigen Funktionen
// bleiben: Posten, Reaktionen, Repost, Merken, Teilen, Kommentare,
// Löschen, Melden, Stories, Hashtag-/Profil-Filter, gemerkte Beiträge,
// Paginierung, Anpinnen für Mods/Admins.
// v8.2.1: Tägliche Quests, Top-Mitglieder und Trends sind von der Wall
// auf die eigene Seite quests.php umgezogen (Wall war zu voll) — hier
// bleibt nur ein schmaler Link-Chip dorthin.
$pageCss = ['assets/css/wall.css', 'assets/css/stories.css', 'assets/css/profile-shop.css']; // v8.7.0 Namens-/Wall-Effekte
// Avatar-HTML (Bild oder Initialen) mit optionalem Online-Punkt.
$wallAvatar = static function (array $m, string $cls = '', bool $online = false): string {
    $inner = !empty($m['avatar_url'])
        ? '<img class="wall-avatar-img" src="' . e((string) $m['avatar_url']) . '" alt="" loading="lazy">'
        : '<span class="wall-avatar-initials" aria-hidden="true">' . e(memberInitials($m)) . '</span>';
    $dot = $online ? '<span class="wall-online-dot" title="Jetzt online" aria-label="Jetzt online"></span>' : '';
    // v8.8.0: Avatar-Dekoration des Autors (gecachter Lookup).
    $authorId = (int) ($m['member_id'] ?? $m['id'] ?? 0);
    $deco = $authorId > 0 && function_exists('avatarDecorationHtml') ? avatarDecorationHtml($authorId) : '';
    return '<span class="wall-avatar avatar-deco-wrap ' . e($cls) . '">' . $inner . $deco . $dot . '</span>';
};
// v8.2.2: Beitrags-Rendering als Closure, damit Erstansicht und
// Autoload-Fragmente (Ajax) exakt dasselbe HTML nutzen.
$renderWallPost = static function (array $p) use ($me, $base, $singleId, $wallAvatar): string {
    ob_start();
?>
            <?php
            $isAnon = !empty($p['anonymous']) && (int) $p['member_id'] !== (int) $me['id'] && !isCommunityModerator();
            $authorOnline = !$isAnon && memberIsOnline($p['last_activity'] ?? null, !empty($p['invisible_mode'])) && privacyAllows($me,['id'=>(int)$p['member_id'],'status'=>'active'],'privacy_online');
            $isPinned = !empty($p['is_pinned']);
            $wallFrame870 = (!$isAnon && function_exists('v70ShopDisplay')) ? (string) (v70ShopDisplay((int) $p['member_id'])['wall_frame'] ?? '') : '';
            ?>
            <li class="wall-card wall-post<?php echo $isPinned ? ' wall-post-pinned' : ''; ?><?php echo $wallFrame870 !== '' ? ' wall-frame-' . e($wallFrame870) : ''; ?>" data-post-id="<?php echo (int) $p['id']; ?>">
              <div class="wall-head">
                <?php if ($isAnon): ?>
                  <span class="wall-author">
                    <span class="wall-avatar wall-avatar-md"><span class="wall-avatar-initials" aria-hidden="true">?</span></span>
                    <span class="wall-author-meta">
                      <strong>Anonym</strong><?php if ($isPinned): ?> <span class="wall-badge-pinned">📌 Angepinnt</span><?php endif; ?>
                      <span class="muted small"><?php echo e(formatDateTime($p['created_at'])); ?></span>
                    </span>
                  </span>
                <?php else: ?>
                <a class="wall-author" href="profil.php?user=<?php echo urlencode((string) $p['username']); ?>">
                  <?php echo $wallAvatar($p, 'wall-avatar-md', $authorOnline); ?>
                  <span class="wall-author-meta">
                    <span class="wall-author-name"><strong><?php echo v70StyledName(['id' => (int) $p['member_id'], 'display_name' => (string) $p['display_name']]); ?></strong> <?php echo verifiedBadgeHtml($p); ?> <?php echo groupBadgeHtml($p); ?><?php if ($isPinned): ?> <span class="wall-badge-pinned">📌 Angepinnt</span><?php endif; ?><?php if (!empty($p['repost_of'])): ?> <span class="badge-repost">↻ Repost</span><?php endif; ?></span>
                    <span class="muted small">@<?php echo e($p['username']); ?> · <?php echo e(formatDateTime($p['created_at'])); ?></span>
                  </span>
                </a>
                <?php if (!empty($p['anonymous'])): ?><span class="badge-repost">ANONYM (nur Mods sehen den Autor)</span><?php endif; ?>
                <?php endif; ?>
                <details class="wall-menu">
                  <summary aria-label="Beitrag-Optionen">⋯</summary>
                  <div class="wall-menu-box">
                    <a href="wall.php?id=<?php echo (int) $p['id']; ?>">Beitrag öffnen</a>
                    <a href="melden.php?typ=wall&amp;id=<?php echo (int) $p['id']; ?>">Melden</a>
                    <?php if (isCommunityModerator() && wallPostColumnExists('is_pinned')): ?>
                    <form method="post" action="<?php echo e($base); ?>">
                      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="action" value="<?php echo $isPinned ? 'losloesen' : 'anpinnen'; ?>">
                      <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                      <button type="submit"><?php echo $isPinned ? '📌 Loslösen' : '📌 Anpinnen'; ?></button>
                    </form>
                    <?php endif; ?>
                    <?php if (canDeleteWallPost($p, $me)): ?>
                    <form method="post" action="wall.php" data-confirm="Beitrag wirklich löschen?">
                      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="action" value="loeschen">
                      <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                      <button class="link-danger" type="submit">Löschen</button>
                    </form>
                    <?php endif; ?>
                  </div>
                </details>
              </div>
              <?php if (!$isAnon): ?>
              <p class="wall-level-row"><span class="wall-level-pill">⭐ Lvl <?php echo memberLevel((int) ($p['points'] ?? 0)); ?> · <?php echo (int) ($p['points'] ?? 0); ?> XP</span></p>
              <?php endif; ?>
              <?php if (!empty($p['repost_of'])): ?>
                <?php if ($p['original'] !== null): ?>
                  <div class="wall-repost-box">
                    <strong><a href="profil.php?user=<?php echo urlencode((string) $p['original']['username']); ?>"><?php echo e($p['original']['display_name']); ?></a></strong> <?php echo verifiedBadgeHtml($p['original']); ?> <?php echo groupBadgeHtml($p['original']); ?> <?php echo levelBadgeHtml((int) ($p['original']['points'] ?? 0)); ?>
                    <span class="muted small"><?php echo e(formatDateTime($p['original']['created_at'])); ?></span>
                    <p><?php echo wallFormatContent((string) $p['original']['content']); ?></p>
                    <?php if (!empty($p['original']['image_path'])): ?><p><a class="wall-lightbox-link" href="<?php echo e($p['original']['image_path']); ?>"><img class="wall-image wall-upload-image" src="<?php echo e($p['original']['image_path']); ?>" alt="Hochgeladenes Bild" loading="lazy"></a></p><?php endif; ?>
                    <?php echo wallVideoHtml((string) ($p['original']['video_url'] ?? '')); ?>
                  </div>
                <?php else: ?>
                  <p class="muted small">Das Original wurde gelöscht oder ist nicht mehr sichtbar.</p>
                <?php endif; ?>
              <?php else: ?>
                <?php if (trim((string) $p['content']) !== ''): ?><p class="wall-content"><?php echo wallFormatContent((string) $p['content']); ?></p><?php endif; ?>
                <?php $postTags = wallExtractTags((string) $p['content']); ?>
                <?php if ($postTags !== []): ?>
                <p class="wall-tags"><?php foreach ($postTags as $pt): ?><a class="wall-tag-chip" href="wall.php?tag=<?php echo urlencode($pt); ?>">#<?php echo e($pt); ?></a><?php endforeach; ?></p>
                <?php endif; ?>
                <?php if (!empty($p['image_url'])): ?><p><img class="wall-image" src="<?php echo e($p['image_url']); ?>" alt="Bild zum Wall-Beitrag" loading="lazy"></p><?php endif; ?>
                <?php if (!empty($p['image_path'])): ?><p><a class="wall-lightbox-link" href="<?php echo e($p['image_path']); ?>"><img class="wall-image wall-upload-image" src="<?php echo e($p['image_path']); ?>" alt="Hochgeladenes Bild zum Wall-Beitrag" loading="lazy"></a></p><?php endif; ?>
                <?php echo wallVideoHtml((string) ($p['video_url'] ?? '')); ?>
                <?php if (!empty($p['clip_id'])): $clipCard = clipsForWallPost((int) $p['clip_id'],(int)$me['id']); if ($clipCard !== null) { echo clipsWallCardHtml($clipCard); } endif; ?>
                <?php // v7.3: Plugin Link-Vorschau — Vorschaukarte für den ersten externen Link. ?>
                <?php if (function_exists('linkPreviewHtml')): echo linkPreviewHtml((string) $p['content']); endif; ?>
                <?php echo wallPollHtml($p, $me); // v10.3.0 ?>
              <?php endif; ?>
              <div class="wall-actions">
                <?php if (empty($p['repost_of'])): ?>
                <?php $rCounts = v70WallReactionCounts((int) $p['id']); $myReaction = v70MyWallReaction((int) $me['id'], (int) $p['id']); ?>
                <span class="wall-reactions">
                  <?php foreach (['liebe', 'haha', 'wow', 'traurig', 'wuetend', 'like'] as $rKey): $rLabel = v70Reactions()[$rKey]; ?>
                    <form method="post" action="wall.php" class="inline-form wall-ajax-like">
                      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="action" value="reaktion">
                      <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                      <input type="hidden" name="reaktion" value="<?php echo $rKey; ?>">
                      <button class="wall-reaction<?php echo $myReaction === $rKey ? ' wall-reaction-active' : ''; ?>" type="submit" title="<?php echo e($rLabel); ?>" aria-label="<?php echo e($rLabel); ?>"><?php echo e(explode(' ', $rLabel)[0]); ?><?php if ((int) $rCounts[$rKey] > 0): ?><span class="wall-reaction-count"><?php echo (int) $rCounts[$rKey]; ?></span><?php endif; ?></button>
                    </form>
                  <?php endforeach; ?>
                </span>
                <span class="wall-actions-right">
                  <?php if (memberCan($me, 'wall_repost')): ?>
                  <form method="post" action="wall.php" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="reposten">
                    <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                    <button class="wall-btn<?php echo $p['reposted_by_me'] ? ' wall-btn-active' : ''; ?>" type="submit" title="Reposten">↻ Repost<?php if ((int) $p['repost_count'] > 0): ?> <?php echo (int) $p['repost_count']; ?><?php endif; ?></button>
                  </form>
                  <?php endif; ?>
                  <button class="wall-btn" type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(window.location.origin + window.location.pathname + '?id=<?php echo (int) $p['id']; ?>'); this.textContent='Link kopiert ✓';">Teilen</button>
                  <form method="post" action="<?php echo e($base); ?>" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="merken">
                    <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                    <button class="wall-btn<?php echo v70IsWallSaved((int) $me['id'], (int) $p['id']) ? ' wall-btn-active' : ''; ?>" type="submit" title="Beitrag merken"><?php echo v70IsWallSaved((int) $me['id'], (int) $p['id']) ? '🔖 Gemerkt' : '🔖'; ?></button>
                  </form>
                </span>
                <?php endif; ?>
              </div>
              <?php if (empty($p['repost_of'])): ?>
              <div class="wall-comments">
                <?php $comments = getWallComments((int) $p['id'], (int) $me['id']); $commentTotal = (int) ($p['comment_count'] ?? count($comments)); ?>
                <button class="wall-btn wall-comments-toggle" type="button" data-target="comments-<?php echo (int) $p['id']; ?>" aria-expanded="<?php echo $singleId === (int) $p['id'] ? 'true' : 'false'; ?>">💬 <?php echo $commentTotal; ?> <?php echo $commentTotal === 1 ? 'Kommentar' : 'Kommentare'; ?></button>
                <div class="wall-comments-list" id="comments-<?php echo (int) $p['id']; ?>"<?php echo $singleId === (int) $p['id'] ? '' : ' hidden'; ?>>
                  <?php if ($comments === []): ?>
                    <p class="muted small">Noch keine Kommentare.</p>
                  <?php else: ?>
                    <ul class="comment-list">
                      <?php foreach ($comments as $c): ?>
                      <li class="comment-item">
                        <a href="profil.php?user=<?php echo urlencode((string) $c['username']); ?>"><strong><?php echo e($c['display_name']); ?></strong></a> <?php echo verifiedBadgeHtml($c); ?> <?php echo groupBadgeHtml($c); ?> <?php echo levelBadgeHtml((int) ($c['points'] ?? 0)); ?>
                        <span class="muted small"><?php echo e(formatDateTime($c['created_at'])); ?></span>
                        <p><?php echo wallFormatContent((string) $c['content']); ?></p>
                        <div class="comment-actions">
                          <?php if (memberCan($me, 'wall_comment_like')): ?>
                          <form method="post" action="wall.php" class="inline-form wall-ajax-like">
                            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                            <input type="hidden" name="action" value="kommentar_liken">
                            <input type="hidden" name="kommentar_id" value="<?php echo (int) $c['id']; ?>">
                            <button class="wall-btn<?php echo !empty($c['liked_by_me']) ? ' wall-btn-active' : ''; ?>" type="submit">♥<?php if ((int) $c['like_count'] > 0): ?> <span class="wall-like-count"><?php echo (int) $c['like_count']; ?></span><?php endif; ?></button>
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
                </div>
                <?php if (memberCan($me, 'wall_comment')): ?>
                <form method="post" action="wall.php" class="wall-comment-form">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="kommentieren">
                  <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                  <?php echo $wallAvatar($me, 'wall-avatar-sm'); ?>
                  <input type="text" name="kommentar" maxlength="500" required placeholder="Kommentar schreiben …" aria-label="Kommentar schreiben (max. 500 Zeichen)">
                  <button class="wall-btn-post wall-btn-comment" type="submit">Kommentar</button>
                </form>
                <?php else: ?>
                <p class="muted small"><?php echo e(memberCanError($me, 'wall_comment')); ?></p>
                <?php endif; ?>
              </div>
              <?php endif; ?>
            </li>
<?php
    return (string) ob_get_clean();
};
// v8.2.2: Autoload-Endpunkt — nur Mitglieder (requireMemberLogin oben),
// liefert die nächste Seite als HTML-Fragment + has_more als JSON.
if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    if ($showSaved || $singleId > 0) {
        echo json_encode(['html' => '', 'has_more' => false, 'page' => $page, 'total' => $total], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $html = '';
    foreach ($posts as $p) {
        $html .= $renderWallPost($p);
    }
    echo json_encode([
        'html' => $html,
        'has_more' => $page < $pages && count($posts) === $perPage,
        'page' => $page,
        'total' => $total,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
include __DIR__ . '/includes/header.php';
?>
<section class="section wall-section">
  <div class="container wall-container">

    <!-- v8.3.2: Stories-Reihe mit Video, Viewer, Reaktionen (24h) -->
    <div class="wall-stories" aria-label="Stories">
      <div class="wall-story wall-story-mine">
        <button class="wall-story-add" type="button" id="storyAddToggle" aria-expanded="false" aria-controls="storyForm" title="Eigene Story posten">+</button>
        <span class="wall-story-name"><?php echo e(t('wall.your_story')); ?></span>
      </div>
      <?php foreach ($storyGroups as $group): $firstStory = $group['stories'][0]; $hasVideo = false; foreach ($group['stories'] as $gs) { if ($gs['media_type'] === 'video') { $hasVideo = true; break; } } ?>
        <button class="wall-story" type="button" data-story-group="<?php echo (int) $group['member_id']; ?>" title="Story von <?php echo e($group['display_name']); ?> ansehen">
          <span class="wall-story-ring<?php echo $group['all_seen'] ? ' seen' : ''; ?>">
            <?php if ($group['avatar_url'] !== ''): ?>
              <img class="wall-story-img" src="<?php echo e($group['avatar_url']); ?>" alt="" loading="lazy">
            <?php else: ?>
              <span class="wall-story-img wall-story-initials" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($group['display_name'], 0, 1, 'UTF-8'), 'UTF-8')); ?></span>
            <?php endif; ?>
            <?php if ($hasVideo): ?><span class="wall-story-video-badge" aria-hidden="true">▶</span><?php endif; ?>
            <?php if (count($group['stories']) > 1): ?><span class="wall-story-count-badge"><?php echo count($group['stories']); ?></span><?php endif; ?>
          </span>
          <span class="wall-story-name"><?php echo e($group['display_name']); ?></span>
        </button>
      <?php endforeach; ?>
      <a class="wall-story wall-story-clips" href="clips.php" title="Zum Clips-Feed">
        <span class="wall-story-ring wall-story-ring-clips"><span class="wall-story-img wall-story-initials" aria-hidden="true">🎬</span></span>
        <span class="wall-story-name">Clips</span>
      </a>
    </div>
    <form method="post" action="wall.php" enctype="multipart/form-data" class="wall-card wall-story-form" id="storyForm" hidden>
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="story">
      <input type="hidden" name="story_dauer" id="storyDauer" value="0">
      <label>Deine Story (max. 200 Zeichen, 24 Stunden sichtbar)
        <input type="text" id="storyText" name="story_text" maxlength="200" placeholder="Was gibt's Neues?">
      </label>
      <label>Bild oder Video zur Story (Video MP4/WebM/MOV, max. 50 MB)
        <input type="file" id="storyMedia" name="story_media" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime,.mov">
      </label>
      <video id="storyPreview" class="wall-story-preview" muted playsinline controls hidden></video>
      <button class="wall-btn-post" type="submit">Story posten</button>
    </form>
    <script>
    (function () {
      var btn = document.getElementById('storyAddToggle');
      var form = document.getElementById('storyForm');
      if (btn && form) {
        btn.addEventListener('click', function () {
          var open = form.hidden;
          form.hidden = !open;
          btn.setAttribute('aria-expanded', open ? 'true' : 'false');
          if (open) { var t = document.getElementById('storyText'); if (t) { t.focus(); } }
        });
      }
      var input = document.getElementById('storyMedia');
      var preview = document.getElementById('storyPreview');
      var dauer = document.getElementById('storyDauer');
      if (input && preview) {
        input.addEventListener('change', function () {
          var file = input.files && input.files[0];
          if (!file || file.type.indexOf('video/') !== 0) { preview.hidden = true; return; }
          preview.src = URL.createObjectURL(file);
          preview.hidden = false;
          preview.onloadedmetadata = function () { if (dauer) dauer.value = String(Math.round(preview.duration || 0)); };
        });
      }
    })();
    </script>
    <script type="application/json" id="storyData"><?php echo json_encode($storyGroups, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
    <div class="story-viewer" id="storyViewer" hidden data-csrf="<?php echo e(csrf_token()); ?>" data-me="<?php echo (int) $me['id']; ?>" role="dialog" aria-label="Story ansehen">
      <div class="story-stage">
        <img class="story-bg" alt="" aria-hidden="true" hidden>
        <div class="story-media"></div>
        <div class="story-gradient" aria-hidden="true"></div>
        <div class="story-progress"></div>
        <div class="story-head">
          <span class="story-head-avatar"></span>
          <span class="story-head-meta-wrap"><strong class="story-head-name"></strong><span class="story-head-meta"></span></span>
          <button type="button" class="story-mute story-mute-btn" aria-label="Ton an/aus">🔇</button>
          <button type="button" class="story-close" aria-label="Schließen">✕</button>
        </div>
        <button type="button" class="story-nav story-nav-prev" aria-label="Vorherige Story"><span class="story-nav-chevron" aria-hidden="true">‹</span></button>
        <button type="button" class="story-nav story-nav-next" aria-label="Nächste Story"><span class="story-nav-chevron" aria-hidden="true">›</span></button>
        <span class="story-paused-badge" aria-hidden="true">⏸</span>
        <p class="story-caption" hidden></p>
        <div class="story-foot">
          <div class="story-reactions">
            <?php foreach (['❤️', '🔥', '😂', '😮', '👏', '🎮'] as $em): ?><button type="button" class="story-reaction" data-story-emoji="<?php echo $em; ?>" aria-label="Reaktion <?php echo $em; ?>"><?php echo $em; ?></button><?php endforeach; ?>
          </div>
          <form class="story-reply">
            <input type="text" maxlength="500" placeholder="Auf Story antworten …" aria-label="Auf Story antworten">
            <button type="submit" class="story-reply-send" aria-label="Antwort senden">➤</button>
          </form>
          <div class="story-own-bar" hidden>
            <span class="story-own-views story-viewers"></span>
            <button type="button" class="story-delete story-delete-btn">🗑 Story löschen</button>
          </div>
        </div>
        <p class="story-toast" hidden role="status"></p>
      </div>
    </div>
    <script src="<?php echo e(asset('assets/js/stories.js')); ?>" defer></script>
    <script src="<?php echo e(asset('assets/js/wall-like.js')); ?>" defer></script>

    <header class="wall-header">
      <h1 class="wall-title">Community <span class="wall-title-gradient">Wall</span></h1>
      <p class="wall-subtitle"><?php echo e(t('wall.subtitle')); ?></p>
      <p class="wall-header-links muted small">
        <?php echo e(t('common.welcome_back', ['name' => (string) $me['display_name']])); ?> · <?php echo e(t('common.members_only')); ?> ·
        <?php if ($showSaved): ?><a href="wall.php">Alle Beiträge</a><?php else: ?><a href="wall.php?gemerkt=1">🔖 Gemerkte Beiträge</a><?php endif; ?>
        · <a class="wall-quests-chip" href="quests.php">🎯 Tägliche Quests &amp; Rangliste</a> · <a class="wall-quests-chip" href="clips.php">🎬 Clips-Feed</a>
      </p>
      <?php if ($filterMember !== null): ?>
        <p class="alert">Beiträge von <strong><?php echo e($filterMember['display_name']); ?></strong> · <a href="wall.php">Alle Beiträge ansehen →</a></p>
      <?php endif; ?>
      <?php if ($tag !== ''): ?>
        <p class="alert">Hashtag <strong>#<?php echo e($tag); ?></strong> · <a href="wall.php">Alle Beiträge ansehen →</a></p>
      <?php endif; ?>
      <?php if ($showSaved): ?><p class="alert">Gemerkte Beiträge · <a href="wall.php">Alle Beiträge ansehen →</a></p><?php endif; ?>
      <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
      <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    </header>

    <div class="wall-layout">
      <div class="wall-main wall-col-composer">
        <?php // v7.3: Plugin Willkommens-Paket — Fortschritt für neue Mitglieder. ?>
        <?php if (function_exists('welcomeProgressHtml')): echo welcomeProgressHtml($me); endif; ?>
        <?php echo welcomeCardHtml($me, 'wall.php'); ?>

        <?php if (memberCan($me, 'wall_post')): ?>
        <form method="post" action="wall.php" enctype="multipart/form-data" class="wall-card wall-composer">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="posten">
          <div class="wall-composer-head">
            <?php echo $wallAvatar($me, 'wall-avatar-md'); ?>
            <span class="wall-composer-who">
              <strong><?php echo e($me['display_name']); ?></strong>
              <span class="muted small">@<?php echo e($me['username']); ?> · Level <?php echo memberLevel((int) ($me['points'] ?? 0)); ?></span>
            </span>
          </div>
          <div class="wall-toolbar" role="toolbar" aria-label="Formatierung">
            <button class="wall-tool" type="button" title="Fett" onclick="wrapComposer('**','**')"><strong>B</strong></button>
            <button class="wall-tool" type="button" title="Kursiv" onclick="wrapComposer('*','*')"><em>I</em></button>
            <button class="wall-tool" type="button" title="Link einfügen" onclick="insertComposer('https://')">🔗</button>
            <button class="wall-tool" type="button" title="Spoiler" onclick="wrapComposer('||','||')">👁</button>
            <?php foreach (['😀','😂','🔥','❤️','🎮','👍'] as $em): ?><button class="wall-tool" type="button" title="Emoji einfügen" onclick="insertComposer('<?php echo $em; ?>')"><?php echo $em; ?></button><?php endforeach; ?>
          </div>
          <label class="wall-composer-label">Was gibt's Neues? (max. 500 Zeichen)
            <textarea name="content" id="wallComposer" rows="3" maxlength="500" placeholder="Was gibt's Neues, <?php echo e($me['display_name']); ?>? Nutze @mentions und #hashtags …"><?php echo e((string) ($draft['content'] ?? '')); ?></textarea>
          </label>
          <p class="muted small composer-hint">Format: **fett**, *kursiv*, ||Spoiler||, Link einfach einfügen. Mindestens Text, Bild oder Video nötig.</p>
          <script>
          function wrapComposer(a, b) {
            var t = document.getElementById('wallComposer');
            var s = t.selectionStart, e = t.selectionEnd;
            t.value = t.value.slice(0, s) + a + t.value.slice(s, e) + b + t.value.slice(e);
            t.focus();
          }
          function insertComposer(txt) {
            var t = document.getElementById('wallComposer');
            var s = t.selectionStart;
            t.value = t.value.slice(0, s) + txt + t.value.slice(s);
            t.focus();
          }
          </script>
          <label class="wall-field">YouTube-/Kick-/Video-Link (optional, nur eingebetteter Player)
            <input type="url" name="video_url" placeholder="https://www.youtube.com/watch?v=… / kick.com/kanal / Twitch-Clip / Vimeo">
          </label>
          <p class="muted small">Erlaubt: YouTube, Kick (Live-Kanal, Video, Clip), Twitch-Clips und Vimeo als https-Link. Fremde URLs werden abgelehnt.</p>
          <label class="wall-field">Bild hochladen (optional, JPG/PNG/GIF/WebP, max. 2 MB)
            <input type="file" name="wall_image" accept="image/jpeg,image/png,image/gif,image/webp">
          </label>
          <label class="wall-field">Bild-URL (optional, statt Upload)
            <input type="url" name="image_url" placeholder="https://…/bild.jpg">
          </label>
          <details class="wall-poll-create">
            <summary><?php echo e(t('poll.create')); ?></summary>
            <label class="wall-field"><?php echo e(t('poll.question')); ?>
              <input type="text" name="poll_question" maxlength="255" placeholder="<?php echo e(t('poll.question_placeholder')); ?>">
            </label>
            <?php for ($pollOpt = 1; $pollOpt <= 6; $pollOpt++): ?>
            <label class="wall-field"><?php echo e(t('poll.option', ['n' => $pollOpt])); ?>
              <input type="text" name="poll_options[]" maxlength="80">
            </label>
            <?php endfor; ?>
            <p class="muted small"><?php echo e(t('poll.options_hint')); ?></p>
            <label class="wall-field"><?php echo e(t('poll.duration')); ?>
              <select name="poll_duration">
                <option value="1h"><?php echo e(t('poll.duration_1h')); ?></option>
                <option value="1d" selected><?php echo e(t('poll.duration_1d')); ?></option>
                <option value="3d"><?php echo e(t('poll.duration_3d')); ?></option>
                <option value="7d"><?php echo e(t('poll.duration_7d')); ?></option>
                <option value="never"><?php echo e(t('poll.duration_never')); ?></option>
              </select>
            </label>
            <label class="wall-field"><?php echo e(t('poll.show_results')); ?>
              <select name="poll_show_results">
                <option value="always" selected><?php echo e(t('poll.results_always')); ?></option>
                <option value="after_vote"><?php echo e(t('poll.results_after_vote')); ?></option>
                <option value="after_end"><?php echo e(t('poll.results_after_end')); ?></option>
              </select>
            </label>
            <label class="check"><input type="checkbox" name="poll_multiple" value="1"> <?php echo e(t('poll.allow_multiple')); ?></label>
          </details>
          <div class="wall-composer-foot">
            <label class="wall-field"><?php echo e(t('wall.audience')); ?><select name="audience"><?php $defAud=profileSettingsGet((int)$me['id'])['wall_default_audience'];foreach(['members'=>t('wall.audience_members'),'friends'=>t('wall.audience_friends'),'only_me'=>t('wall.audience_only_me')] as $ak=>$al):?><option value="<?=$ak?>" <?=$defAud===$ak?'selected':''?>><?=e($al)?></option><?php endforeach;?></select></label><label class="wall-field">Später veröffentlichen (optional)<input type="datetime-local" name="publish_at"></label>
            <label class="check"><input type="checkbox" name="anonym" value="1"> Anonym posten <span class="muted small">(Autor nur für Admins/Mods sichtbar)</span></label>
            <span class="wall-composer-actions">
              <button class="wall-btn-ghost" type="submit" onclick="this.form.querySelector('input[name=action]').value='entwurf';">Entwurf</button>
              <button class="wall-btn-post" type="submit"><?php echo e(t('wall.post')); ?></button>
            </span>
          </div>
          <?php if (trim((string) ($draft['content'] ?? '')) !== ''): ?><p class="muted small">Entwurf vom letzten Besuch geladen.</p><?php endif; ?>
        </form>
        <?php try{$scheduled=$pdo->prepare("SELECT * FROM {wall_posts} WHERE member_id=:m AND status='scheduled' ORDER BY publish_at");$scheduled->execute([':m'=>(int)$me['id']]);foreach($scheduled->fetchAll() as $sp):?><div class="wall-card"><strong>⏰ Geplant: <?=e(date('d.m.Y H:i',strtotime((string)$sp['publish_at'])))?> Uhr</strong><p><?=e($sp['content'])?></p><form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=(int)$sp['id']?>"><button class="btn btn-small" name="action" value="geplant_jetzt">Jetzt veröffentlichen</button><button class="btn btn-small btn-ghost" name="action" value="geplant_loeschen">Löschen</button></form></div><?php endforeach;}catch(Throwable $ex){}?>
        <?php else: ?>
        <p class="alert"><?php echo e(memberCanError($me, 'wall_post')); ?></p>
        <?php endif; ?>

      </div>

      <div class="wall-main wall-col-posts">
        <?php if ($posts === []): ?>
          <div class="wall-card"><p class="muted">Noch keine Beiträge<?php echo $tag !== '' ? ' mit #' . e($tag) : ''; ?> — sei der Erste!</p></div>
        <?php else: ?>
          <ul class="wall-list" id="wallList">
            <?php foreach ($posts as $p): echo $renderWallPost($p); endforeach; ?>

          </ul>
          <?php if (!$showSaved && $singleId === 0): ?>
          <div class="wall-autoload" id="wallAutoload" data-next-page="2" data-has-more="<?php echo $pages > 1 ? '1' : '0'; ?>">
            <div class="wall-autoload-sentinel" id="wallSentinel" aria-hidden="true"></div>
            <p class="wall-autoload-loading" id="wallLoading" hidden><span class="wall-spinner" aria-hidden="true"></span> Weitere Beiträge werden geladen …</p>
            <p class="wall-autoload-end muted" id="wallEnd"<?php echo $pages > 1 ? ' hidden' : ''; ?>>Du bist am Ende — alle <?php echo $total; ?> Beiträge gesehen. 🎉</p>
            <p class="wall-autoload-error" id="wallLoadError" hidden>Beiträge konnten nicht geladen werden. <button class="wall-btn" type="button" id="wallRetry">Erneut versuchen</button></p>
          </div>
          <button class="wall-backtop" type="button" id="wallBackTop" hidden aria-label="Nach oben">↑</button>
          <script>
          (function () {
            var box = document.getElementById('wallAutoload');
            var list = document.getElementById('wallList');
            if (!box || !list) { return; }
            var sentinel = document.getElementById('wallSentinel');
            var loadingEl = document.getElementById('wallLoading');
            var endEl = document.getElementById('wallEnd');
            var errorEl = document.getElementById('wallLoadError');
            var retryBtn = document.getElementById('wallRetry');
            var backTop = document.getElementById('wallBackTop');
            var nextPage = parseInt(box.getAttribute('data-next-page') || '2', 10);
            var hasMore = box.getAttribute('data-has-more') === '1';
            var loading = false;
            var seen = {};
            list.querySelectorAll('[data-post-id]').forEach(function (el) { seen[el.getAttribute('data-post-id')] = true; });
            function finish() {
              hasMore = false;
              loadingEl.hidden = true;
              endEl.hidden = false;
              if (observer) { observer.disconnect(); }
            }
            function loadMore() {
              if (loading || !hasMore) { return; }
              loading = true;
              errorEl.hidden = true;
              loadingEl.hidden = false;
              var params = new URLSearchParams(window.location.search);
              var keep = new URLSearchParams();
              ['tag', 'user'].forEach(function (k) { if (params.get(k)) { keep.set(k, params.get(k)); } });
              keep.set('ajax', '1');
              keep.set('seite', String(nextPage));
              fetch('wall.php?' + keep.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
                .then(function (data) {
                  var tpl = document.createElement('template');
                  tpl.innerHTML = data.html || '';
                  var added = 0;
                  Array.prototype.slice.call(tpl.content.children).forEach(function (node) {
                    var id = node.getAttribute && node.getAttribute('data-post-id');
                    if (id && seen[id]) { return; }
                    if (id) { seen[id] = true; }
                    node.setAttribute('data-autoloaded', '1');
                    list.appendChild(node);
                    added++;
                  });
                  nextPage++;
                  loading = false;
                  loadingEl.hidden = true;
                  if (!data.has_more || added === 0) { finish(); }
                })
                .catch(function () {
                  loading = false;
                  loadingEl.hidden = true;
                  errorEl.hidden = false;
                });
            }
            var observer = null;
            if ('IntersectionObserver' in window && hasMore) {
              observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) { if (en.isIntersecting) { loadMore(); } });
              }, { rootMargin: '600px 0px' });
              observer.observe(sentinel);
            } else if (hasMore) {
              // Fallback ohne IntersectionObserver: Scroll-Nähe zum Ende.
              window.addEventListener('scroll', function () {
                if (window.innerHeight + window.scrollY >= document.body.scrollHeight - 600) { loadMore(); }
              }, { passive: true });
            }
            if (retryBtn) { retryBtn.addEventListener('click', loadMore); }
            // Event-Delegation für nachgeladene Beiträge (Kommentar-Toggle + Löschen-Bestätigung).
            document.addEventListener('click', function (ev) {
              var btn = ev.target.closest ? ev.target.closest('.wall-comments-toggle') : null;
              if (!btn || !btn.closest('[data-autoloaded]')) { return; }
              var target = document.getElementById(btn.getAttribute('data-target') || '');
              if (!target) { return; }
              var open = target.hidden;
              target.hidden = !open;
              btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            document.addEventListener('submit', function (ev) {
              var form = ev.target;
              if (!form.matches || !form.matches('form[data-confirm]') || !form.closest('[data-autoloaded]')) { return; }
              if (!window.confirm(form.getAttribute('data-confirm') || 'Wirklich ausführen?')) { ev.preventDefault(); }
            });
            if (backTop) {
              window.addEventListener('scroll', function () {
                backTop.hidden = window.scrollY < 1200;
              }, { passive: true });
              backTop.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
            }
          })();
          </script>
          <?php endif; ?>
        <?php endif; ?>
      </div>

    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
