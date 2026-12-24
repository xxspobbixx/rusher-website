<?php
// v9.1.0: Forum-Thema — Startbeitrag + Antworten, Antwort-Formular,
// eigene Antwort bearbeiten/löschen, Mod: anpinnen/schließen,
// Antworten ausblenden/löschen, Thema löschen. Antwort auf ein eigenes
// Thema meldet sich beim Autor (Benachrichtigung forum_reply).
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
require_once __DIR__ . '/includes/apk.php'; // v7.3: apkFormatSize() für Anhänge
require_once __DIR__ . '/includes/gamification.php'; // v7.0: Voting/Beste Antwort/Abos
$me = currentMember();
$topicId = (int) ($_GET['id'] ?? 0);
$topic = $topicId > 0 ? getForumTopic($topicId) : null;
$topicDeleted = $topic !== null && !empty($topic['deleted_at']);
$canSeeDeleted = $topic !== null && $me !== null && (forumIsModerator($me) || (int) $topic['member_id'] === (int) $me['id']);
if ($topic === null || (string) $topic['status'] === 'hidden' || ($topicDeleted && !$canSeeDeleted)) {
    http_response_code(404);
    $pageTitle = 'Thema nicht gefunden';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container"><h1>Thema nicht gefunden.</h1><p><a href="forum.php">← Zum Forum</a></p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$category = ['public_read' => $topic['public_read']];
if (!forumCanReadCategory($me, $category)) {
    requireMemberLogin('Bitte einloggen, um dieses Forum-Thema zu sehen.');
}
$isMod = forumIsModerator($me);
$canPost = forumCanPost($me);
$isClosed = (string) $topic['status'] === 'closed';
$isAuthor = $me !== null && (int) $topic['member_id'] === (int) $me['id'];
$readOnly = forumTopicReadOnly($topic, $isMod);
$pageCss = ['assets/css/forum.css'];
$pageTitle = (string) $topic['title'] . ' · Forum';
$active = 'forum';
$msg = '';
$error = '';
$editPostId = (int) ($_GET['bearbeiten'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'reaktion') {
        header('Content-Type: application/json; charset=utf-8');
        if ($me === null) { echo json_encode(['ok' => false, 'error' => 'Bitte einloggen.']); exit; }
        $rPost = getForumPost((int) ($_POST['post_id'] ?? 0));
        if ($rPost === null || (int) $rPost['topic_id'] !== $topicId || !empty($rPost['deleted_at'])) {
            echo json_encode(['ok' => false, 'error' => 'Beitrag nicht gefunden.']); exit;
        }
        echo json_encode(forumTogglePostReaction((int) $me['id'], (int) $rPost['id'], (string) ($_POST['emoji'] ?? '')), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $pdo = getPDO();
    if ($action === 'antworten') {
        if ($me === null) {
            $error = 'Bitte einloggen, um zu antworten.';
        } elseif (!$canPost) {
            $error = memberCanError($me, 'forum_post');
        } elseif ($readOnly) {
            $error = !empty($topic['is_archived']) ? 'Dieses Thema ist archiviert und nur lesbar.' : (!empty($topic['is_locked']) ? 'Dieses Thema ist gesperrt.' : 'Dieses Thema ist geschlossen.');
        } else {
            $text = trim($_POST['text'] ?? '');
            if (mb_strlen($text) < 1 || mb_strlen($text) > 5000) {
                $error = 'Die Antwort braucht 1–5000 Zeichen.';
            } elseif (!floodCheck('forum_antwort', 'member:' . (int) $me['id'], 10, 1)) {
                $error = 'Bitte kurz warten — nur eine Antwort alle 10 Sekunden.';
            } else {
                $linkCheck = linkCheckText($text, (int) $me['id'], 'forum');
                if (!$linkCheck['ok']) {
                    $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
                } else {
                    // v6.8: Wortfilter/Auto-Mod — Treffer = ablehnen bzw.
                    // automatisch ausblenden (keine Benachrichtigung dann).
                    $wfAction = wordfilterAction($text);
                    if ($wfAction === 'reject') {
                        $error = 'Deine Antwort enthält ein gesperrtes Wort („' . wordfilterCheck($text) . '") — bitte anders formulieren.';
                    } else {
                        $hideReply = $wfAction === 'hide';
                        $pdo->prepare('INSERT INTO {forum_posts} (topic_id, member_id, content, status) VALUES (:t, :m, :c, :s)')->execute([
                            ':t' => $topicId, ':m' => (int) $me['id'], ':c' => $text, ':s' => $hideReply ? 'hidden' : 'visible',
                        ]);
                        $replyPostId = (int) $pdo->lastInsertId();
                        // v7.3: Datei-Anhänge an der Antwort (max. 3, je 10 MB).
                        $replyAttachErrors = [];
                        if (isset($_FILES['anhang'])) {
                            $replyAttachErrors = forumStoreAttachments($_FILES['anhang'], $replyPostId, $topicId, (int) $me['id']);
                        }
                        refreshForumTopicStats($topicId);
                        markForumTopicRead((int) $me['id'], $topicId);
                        if (!$hideReply) {
                            // v7.3: Erste Forum-Antwort überhaupt — +10 Punkte, einmalig
                            // je Mitglied (Einmal-Schutz über ref_key).
                            v70Award((int) $me['id'], 'forum_antwort_erste', 10, 'forum-erste-antwort-' . (int) $me['id']);
                            // v7.4.1: Badge-Prüfung direkt nach dem Forum-Beitrag.
                            // Vorher lief sie nur bei Login / badges.php / Wall /
                            // Glücksrad / Spiel — ein neues Forum-Thema bzw. eine
                            // Antwort hat das Badge „Diskutant" (+25) erst beim
                            // nächsten Besuch von badges.php ausgelöst, sodass die
                            // Punkteanzeige vorher 31 und danach 56 zeigte
                            // (Live-Audit 2026-12-10). Alle Anzeigen lesen frisch
                            // aus der DB; der Sprung war ein legitimer, aber
                            // verspäteter Badge-Award — kein doppelter Award
                            // (ref_key + INSERT IGNORE schützen).
                            if (function_exists('v70CheckBadges')) {
                                v70CheckBadges((int) $me['id']);
                            }
                        }
                        if ($hideReply) {
                            $msg = 'Deine Antwort enthält ein gesperrtes Wort und wurde automatisch ausgeblendet — ein Moderator prüft sie (Moderation).';
                        } elseif ($replyAttachErrors !== []) {
                            $error = 'Antwort gespeichert, aber Anhänge fehlerhaft: ' . implode(' ', $replyAttachErrors);
                        } else {
                            // Autor des Themas benachrichtigen (nicht sich selbst).
                            if ((int) $topic['member_id'] !== (int) $me['id']) {
                                notifyMember((int) $topic['member_id'], 'forum_reply', (int) $me['id'], $topicId, (string) $me['display_name'] . ' hat auf dein Thema „' . (string) $topic['title'] . '" geantwortet.', 'forum-thema.php?id=' . $topicId);
                            }
                            // v7.0: Abonnenten benachrichtigen.
                            v70NotifyForumSubscribers($topicId, (int) $me['id'], $replyPostId, (string) $topic['title']); // v7.3-Fix: Antwort-ID aus \$replyPostId (lastInsertId() wäre hier die letzte Anhang-ID bzw. 0).
                            header('Location: forum-thema.php?id=' . $topicId);
                            exit;
                        }
                    }
                }
            }
        }
    } elseif ($action === 'beitrag_bearbeiten' && $me !== null) {
        $postId = (int) ($_POST['post_id'] ?? 0);
        $post = $postId > 0 ? getForumPost($postId) : null;
        if ($post === null || (int) $post['topic_id'] !== $topicId) {
            $error = 'Beitrag nicht gefunden.';
        } elseif ((int) $post['member_id'] !== (int) $me['id'] && !$isMod) {
            $error = 'Du kannst nur eigene Antworten bearbeiten.';
        } else {
            $text = trim($_POST['text'] ?? '');
            if (mb_strlen($text) < 1 || mb_strlen($text) > 5000) {
                $error = 'Die Antwort braucht 1–5000 Zeichen.';
            } else {
                $linkCheck = linkCheckText($text, (int) $me['id'], 'forum');
                if (!$linkCheck['ok']) {
                    $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
                } else {
                    $pdo->prepare('UPDATE {forum_posts} SET content = :c, edited_at = NOW() WHERE id = :id')->execute([':c' => $text, ':id' => $postId]);
                    $msg = 'Antwort bearbeitet.';
                }
            }
        }
    } elseif ($action === 'beitrag_loeschen' && $me !== null) {
        $postId = (int) ($_POST['post_id'] ?? 0);
        $post = $postId > 0 ? getForumPost($postId) : null;
        if ($post === null || (int) $post['topic_id'] !== $topicId) {
            $error = 'Beitrag nicht gefunden.';
        } else {
            $posts = getForumPosts($topicId, true);
            $isFirst = !empty($posts) && (int) $posts[0]['id'] === $postId;
            if ($isFirst && !$isMod) {
                $error = 'Der Startbeitrag kann nicht einzeln gelöscht werden.';
            } elseif ((int) $post['member_id'] !== (int) $me['id'] && !$isMod) {
                $error = 'Du kannst nur eigene Antworten löschen.';
            } else {
                $pdo->prepare('UPDATE {forum_posts} SET deleted_at = NOW(), deleted_by = :by WHERE id = :id')
                    ->execute([':by' => (int) $me['id'], ':id' => $postId]);
                refreshForumTopicStats($topicId);
                auditLog('forum_beitrag_soft_delete', 'Forum-Beitrag #' . $postId . ' in Thema #' . $topicId . ' gelöscht (wiederherstellbar).');
                $msg = 'Antwort gelöscht (wiederherstellbar).';
            }
        }
    } elseif ($action === 'anhang_loeschen' && $me !== null) {
        // v7.3: Eigene Anhänge löschen (Mod/Admin auch fremde).
        $attId = (int) ($_POST['anhang_id'] ?? 0);
        if (forumAttachmentDelete($attId, $me, $isMod)) {
            $msg = 'Anhang gelöscht.';
        } else {
            $error = 'Anhang nicht gefunden oder keine Berechtigung.';
        }
    } elseif ($action === 'voten' && $me !== null) { // v7.0: Up-/Down-Voting
        $res = v70VoteForumPost((int) $me['id'], (int) ($_POST['post_id'] ?? 0), (int) ($_POST['stimme'] ?? 0));
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
    } elseif ($action === 'beste_antwort' && $me !== null) { // v7.0: Beste Antwort
        $isCreator = (int) $topic['member_id'] === (int) $me['id'];
        $res = v70SetBestAnswer((int) $me['id'], $topicId, (int) ($_POST['post_id'] ?? 0), $isCreator, $isMod);
        if ($res['ok']) { $msg = $res['msg']; $topic = getForumTopic($topicId) ?? $topic; } else { $error = $res['error']; }
    } elseif ($action === 'abo' && $me !== null) { // v7.0: Thema abonnieren
        $res = v70ToggleForumSubscription((int) $me['id'], $topicId);
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
    } elseif ($action === 'lesezeichen' && $me !== null) {
        $res = forumToggleBookmark((int) $me['id'], $topicId);
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
    } elseif ($action === 'geloest' && $me !== null && ($isAuthor || $isMod)) {
        $newSolved = empty($topic['is_solved']) ? 1 : 0;
        $pdo->prepare('UPDATE {forum_topics} SET is_solved = :v WHERE id = :id')->execute([':v' => $newSolved, ':id' => $topicId]);
        auditLog('forum_geloest', 'Forum-Thema #' . $topicId . ($newSolved ? ' als gelöst markiert.' : ' Gelöst-Markierung entfernt.'));
        forumNotifyTopicAction($topic, (int) $me['id'], $newSolved ? '✅ Thema als gelöst markiert' : 'Gelöst-Markierung entfernt');
        $msg = $newSolved ? 'Thema als gelöst markiert.' : 'Gelöst-Markierung entfernt.';
        $topic = getForumTopic($topicId) ?? $topic;
    } elseif ($action === 'thema_bearbeiten' && $me !== null && ($isAuthor || $isMod)) {
        if (!empty($topic['is_archived']) && !$isMod) {
            $error = 'Archivierte Themen sind nur lesbar.';
        } else {
            $newTitle = trim((string) ($_POST['titel'] ?? ''));
            if (mb_strlen($newTitle) < 3 || mb_strlen($newTitle) > 150) {
                $error = 'Der Titel braucht 3–150 Zeichen.';
            } else {
                $newTags = forumNormalizeTags((string) ($_POST['tags'] ?? ''));
                $pdo->prepare('UPDATE {forum_topics} SET title = :t, tags = :tags WHERE id = :id')
                    ->execute([':t' => $newTitle, ':tags' => $newTags, ':id' => $topicId]);
                auditLog('forum_thema_bearbeitet', 'Forum-Thema #' . $topicId . ' Titel/Tags bearbeitet.');
                $msg = 'Titel und Tags gespeichert.';
                $topic = getForumTopic($topicId) ?? $topic;
                $pageCss = ['assets/css/forum.css'];
$pageTitle = (string) $topic['title'] . ' · Forum';
            }
        }
    } elseif (in_array($action, ['schliessen', 'oeffnen'], true) && $me !== null && $isAuthor && !$isMod) {
        // Autor darf eigenes Thema schließen/wieder öffnen (nicht archiviert).
        if (!empty($topic['is_archived'])) {
            $error = 'Archivierte Themen sind nur lesbar.';
        } else {
            $pdo->prepare('UPDATE {forum_topics} SET status = :s WHERE id = :id')
                ->execute([':s' => $action === 'schliessen' ? 'closed' : 'open', ':id' => $topicId]);
            auditLog('forum_' . $action, 'Forum-Thema #' . $topicId . ' vom Autor ' . ($action === 'schliessen' ? 'geschlossen.' : 'wieder geöffnet.'));
            $msg = $action === 'schliessen' ? 'Thema geschlossen.' : 'Thema wieder geöffnet.';
            $topic = getForumTopic($topicId) ?? $topic;
            $isClosed = (string) $topic['status'] === 'closed';
            $readOnly = forumTopicReadOnly($topic, $isMod);
        }
    } elseif ($action === 'thema_soft_loeschen' && $me !== null && ($isAuthor || $isMod)) {
        $pdo->prepare('UPDATE {forum_topics} SET deleted_at = NOW(), deleted_by = :by WHERE id = :id')
            ->execute([':by' => (int) $me['id'], ':id' => $topicId]);
        auditLog('forum_thema_soft_delete', 'Forum-Thema #' . $topicId . ' („' . (string) $topic['title'] . '") gelöscht (wiederherstellbar).');
        forumNotifyTopicAction($topic, (int) $me['id'], '🗑️ Thema wurde gelöscht');
        header('Location: forum-kategorie.php?id=' . (int) $topic['category_id']);
        exit;
    } elseif ($action === 'thema_wiederherstellen' && $me !== null && ($isAuthor || $isMod)) {
        $pdo->prepare('UPDATE {forum_topics} SET deleted_at = NULL, deleted_by = NULL WHERE id = :id')->execute([':id' => $topicId]);
        auditLog('forum_thema_restore', 'Forum-Thema #' . $topicId . ' wiederhergestellt.');
        $msg = 'Thema wiederhergestellt.';
        $topic = getForumTopic($topicId) ?? $topic;
        $topicDeleted = false;
        $readOnly = forumTopicReadOnly($topic, $isMod);
    } elseif ($action === 'beitrag_wiederherstellen' && $me !== null) {
        $postId = (int) ($_POST['post_id'] ?? 0);
        $post = $postId > 0 ? getForumPost($postId) : null;
        if ($post === null || (int) $post['topic_id'] !== $topicId || ((int) $post['member_id'] !== (int) $me['id'] && !$isMod)) {
            $error = 'Beitrag nicht gefunden oder keine Berechtigung.';
        } else {
            $pdo->prepare('UPDATE {forum_posts} SET deleted_at = NULL, deleted_by = NULL WHERE id = :id')->execute([':id' => $postId]);
            refreshForumTopicStats($topicId);
            auditLog('forum_beitrag_restore', 'Forum-Beitrag #' . $postId . ' wiederhergestellt.');
            $msg = 'Antwort wiederhergestellt.';
        }
    } elseif ($isMod && in_array($action, ['archivieren', 'entarchivieren', 'sperren', 'entsperren', 'hervorheben', 'hervorheben_aus', 'verschieben'], true)) {
        if ($action === 'verschieben') {
            $target = getForumCategory((int) ($_POST['ziel_kategorie'] ?? 0));
            if ($target === null || (int) ($target['visible'] ?? 0) !== 1) {
                $error = 'Ziel-Kategorie nicht gefunden.';
            } else {
                $pdo->prepare('UPDATE {forum_topics} SET category_id = :c WHERE id = :id')
                    ->execute([':c' => (int) $target['id'], ':id' => $topicId]);
                auditLog('forum_verschoben', 'Forum-Thema #' . $topicId . ' nach „' . (string) $target['name'] . '" verschoben.');
                forumNotifyTopicAction($topic, (int) $me['id'], '📂 Thema nach „' . (string) $target['name'] . '" verschoben');
                $msg = 'Thema nach „' . (string) $target['name'] . '" verschoben.';
            }
        } else {
            $map = [
                'archivieren' => ['is_archived = 1', 'Thema archiviert (nur lesbar).', '🗄️ Thema archiviert'],
                'entarchivieren' => ['is_archived = 0', 'Thema aus dem Archiv geholt.', 'Thema aus dem Archiv geholt'],
                'sperren' => ['is_locked = 1', 'Thema gesperrt.', '🔒 Thema gesperrt'],
                'entsperren' => ['is_locked = 0', 'Sperre aufgehoben.', 'Sperre aufgehoben'],
                'hervorheben' => ['is_featured = 1', 'Thema hervorgehoben.', '⭐ Thema hervorgehoben'],
                'hervorheben_aus' => ['is_featured = 0', 'Hervorhebung entfernt.', 'Hervorhebung entfernt'],
            ];
            [$setSql, $msg, $notifyText] = $map[$action];
            $pdo->prepare('UPDATE {forum_topics} SET ' . $setSql . ' WHERE id = :id')->execute([':id' => $topicId]);
            auditLog('forum_' . $action, 'Forum-Thema #' . $topicId . ' („' . (string) $topic['title'] . '"): ' . $msg);
            forumNotifyTopicAction($topic, (int) $me['id'], $notifyText);
        }
        $topic = getForumTopic($topicId) ?? $topic;
        $readOnly = forumTopicReadOnly($topic, $isMod);
    } elseif ($isMod && in_array($action, ['anpinnen', 'losloesen', 'schliessen', 'oeffnen', 'thema_loeschen', 'beitrag_verstecken', 'beitrag_einblenden'], true)) {
        if ($action === 'anpinnen') {
            $pdo->prepare('UPDATE {forum_topics} SET is_pinned = 1 WHERE id = :id')->execute([':id' => $topicId]);
            $msg = 'Thema angeheftet.';
            auditLog('anpinnen', 'Forum-Thema #' . $topicId . ' („' . (string) $topic['title'] . '") angeheftet.');
        } elseif ($action === 'losloesen') {
            $pdo->prepare('UPDATE {forum_topics} SET is_pinned = 0 WHERE id = :id')->execute([':id' => $topicId]);
            $msg = 'Anheftung entfernt.';
            auditLog('anpinnen_entfernt', 'Anheftung von Forum-Thema #' . $topicId . ' („' . (string) $topic['title'] . '") entfernt.');
        } elseif ($action === 'schliessen') {
            $pdo->prepare("UPDATE {forum_topics} SET status = 'closed' WHERE id = :id")->execute([':id' => $topicId]);
            $msg = 'Thema geschlossen.';
            $isClosed = true;
            auditLog('forum_schliessen', 'Forum-Thema #' . $topicId . ' geschlossen.');
            forumNotifyTopicAction($topic, (int) $me['id'], '🔒 Thema geschlossen');
        } elseif ($action === 'oeffnen') {
            $pdo->prepare("UPDATE {forum_topics} SET status = 'open' WHERE id = :id")->execute([':id' => $topicId]);
            $msg = 'Thema wieder geöffnet.';
            $isClosed = false;
            auditLog('forum_oeffnen', 'Forum-Thema #' . $topicId . ' wieder geöffnet.');
            forumNotifyTopicAction($topic, (int) $me['id'], 'Thema wieder geöffnet');
        } elseif ($action === 'thema_loeschen') {
            deleteForumTopicCompletely($topicId);
            auditLog('forum_thema_geloescht', 'Forum-Thema #' . $topicId . ' („' . (string) $topic['title'] . '") gelöscht.');
            header('Location: forum-kategorie.php?id=' . (int) $topic['category_id']);
            exit;
        } elseif ($action === 'beitrag_verstecken' || $action === 'beitrag_einblenden') {
            $postId = (int) ($_POST['post_id'] ?? 0);
            $post = $postId > 0 ? getForumPost($postId) : null;
            if ($post !== null && (int) $post['topic_id'] === $topicId) {
                $pdo->prepare('UPDATE {forum_posts} SET status = :s WHERE id = :id')->execute([':s' => $action === 'beitrag_verstecken' ? 'hidden' : 'visible', ':id' => $postId]);
                refreshForumTopicStats($topicId);
                $msg = $action === 'beitrag_verstecken' ? 'Antwort ausgeblendet.' : 'Antwort wieder eingeblendet.';
            }
        }
        $topic = getForumTopic($topicId) ?? $topic;
    }
}

if ($me !== null) {
    markForumTopicRead((int) $me['id'], $topicId);
}
$posts = getForumPosts($topicId, $isMod, $me !== null ? (int) $me['id'] : 0);
// v7.3: Aufrufe zählen (einmal je Sitzung und Thema).
forumCountView($topicId);
// v7.0: Signaturen der Autoren (max. 200 Zeichen, aus members.signature).
$signatures = [];
if ($posts !== []) {
    try {
        $sigIds = array_values(array_unique(array_map(static fn(array $p): int => (int) $p['member_id'], $posts)));
        $in = implode(',', array_fill(0, count($sigIds), '?'));
        $sigStmt = getPDO()->prepare('SELECT id, signature FROM {members} WHERE id IN (' . $in . ')');
        $sigStmt->execute($sigIds);
        foreach ($sigStmt->fetchAll() as $sigRow) {
            $signatures[(int) $sigRow['id']] = (string) ($sigRow['signature'] ?? '');
        }
    } catch (Throwable $ex) {
    }
}
$firstPostId = !empty($posts) ? (int) $posts[0]['id'] : 0;
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="forum-crumbs"><a href="forum.php">Forum</a> / <a href="forum-kategorie.php?id=<?php echo (int) $topic['category_id']; ?>"><?php echo e((string) $topic['category_name']); ?></a> / <?php echo e((string) $topic['title']); ?></p>
    <h1><?php echo e((string) $topic['title']); ?></h1>
    <p class="muted small">
      <?php echo forumTopicBadgesHtml($topic); ?>
      <?php echo (int) $topic['reply_count']; ?> <?php echo (int) $topic['reply_count'] === 1 ? 'Antwort' : 'Antworten'; ?> · 👁️ <?php echo (int) ($topic['views'] ?? 0); ?> Aufrufe · erstellt <?php echo e(formatDate((string) $topic['created_at'])); ?>
    </p>
    <form method="get" action="forum-suche.php" class="filter-bar">
      <label>Forum durchsuchen
        <input type="search" name="q" maxlength="100" placeholder="Thema oder Beitrag suchen …">
      </label>
      <button class="btn btn-small" type="submit">Suchen</button>
    </form>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($topicDeleted): ?><p class="alert alert-error">🗑️ Dieses Thema ist gelöscht und nur für dich/Moderatoren sichtbar.
      <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="thema_wiederherstellen"><button class="btn btn-small" type="submit">Wiederherstellen</button></form></p><?php endif; ?>
    <?php if (!empty($topic['is_archived'])): ?><p class="alert">🗄️ Dieses Thema ist archiviert und nur lesbar.</p><?php endif; ?>
    <?php if ($me !== null): ?>
      <div class="filter-bar">
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="abo">
          <button class="btn btn-small<?php echo v70IsForumSubscribed((int) $me['id'], $topicId) ? '' : ' btn-ghost'; ?>" type="submit"><?php echo v70IsForumSubscribed((int) $me['id'], $topicId) ? '🔔 Abo aktiv (klicken zum Beenden)' : '🔔 Thema beobachten'; ?></button>
        </form>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="lesezeichen">
          <button class="btn btn-small<?php echo forumIsBookmarked((int) $me['id'], $topicId) ? '' : ' btn-ghost'; ?>" type="submit"><?php echo forumIsBookmarked((int) $me['id'], $topicId) ? '🔖 Lesezeichen gesetzt' : '🔖 Lesezeichen'; ?></button>
        </form>
        <?php if ($isAuthor || $isMod): ?>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="geloest">
          <button class="btn btn-small<?php echo !empty($topic['is_solved']) ? '' : ' btn-ghost'; ?>" type="submit"><?php echo !empty($topic['is_solved']) ? '✓ Gelöst (klicken zum Aufheben)' : '✓ Als gelöst markieren'; ?></button>
        </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($isMod): ?>
      <div class="filter-bar">
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="<?php echo !empty($topic['is_pinned']) ? 'losloesen' : 'anpinnen'; ?>">
          <button class="btn btn-small" type="submit"><?php echo !empty($topic['is_pinned']) ? 'Anheftung entfernen' : 'Anheften'; ?></button>
        </form>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="<?php echo $isClosed ? 'oeffnen' : 'schliessen'; ?>">
          <button class="btn btn-small" type="submit"><?php echo $isClosed ? 'Wieder öffnen' : 'Schließen'; ?></button>
        </form>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form" data-confirm="Thema mit allen Antworten wirklich löschen?">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="thema_loeschen">
          <button class="btn btn-small btn-danger" type="submit">Thema löschen</button>
        </form>
      </div>
    <?php endif; ?>
    <?php if ($me !== null && ($isAuthor || $isMod)): ?>
      <details class="forum-manage">
        <summary>🛠️ Thema verwalten<?php echo $isMod ? ' (Moderation)' : ''; ?></summary>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="thema_bearbeiten">
          <label>Titel <input type="text" name="titel" maxlength="150" value="<?php echo e((string) $topic['title']); ?>" required></label>
          <label>Tags (Komma-getrennt, max. 5) <input type="text" name="tags" maxlength="255" value="<?php echo e((string) ($topic['tags'] ?? '')); ?>" placeholder="z. B. gaming, hilfe"></label>
          <button class="btn btn-small" type="submit">Titel &amp; Tags speichern</button>
        </form>
        <div class="forum-manage-grid">
          <?php
          $manageBtn = static function (string $action, string $label, string $confirm = '') use ($topicId): void {
              echo '<form method="post" action="forum-thema.php?id=' . $topicId . '" class="inline-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
                  . '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
                  . '<input type="hidden" name="action" value="' . e($action) . '">'
                  . '<button class="btn btn-small btn-ghost" type="submit">' . e($label) . '</button></form>';
          };
          if ($isAuthor && !$isMod) {
              $manageBtn($isClosed ? 'oeffnen' : 'schliessen', $isClosed ? '🔓 Wieder öffnen' : '🔒 Schließen');
          }
          if ($isMod) {
              $manageBtn(!empty($topic['is_archived']) ? 'entarchivieren' : 'archivieren', !empty($topic['is_archived']) ? '🗄️ Entarchivieren' : '🗄️ Archivieren');
              $manageBtn(!empty($topic['is_locked']) ? 'entsperren' : 'sperren', !empty($topic['is_locked']) ? '🔓 Entsperren' : '🔒 Sperren');
              $manageBtn(!empty($topic['is_featured']) ? 'hervorheben_aus' : 'hervorheben', !empty($topic['is_featured']) ? '⭐ Hervorhebung aus' : '⭐ Hervorheben');
          }
          if (!$topicDeleted) {
              $manageBtn('thema_soft_loeschen', '🗑️ Thema löschen', 'Thema wirklich löschen? Es kann wiederhergestellt werden.');
          }
          ?>
        </div>
        <?php if ($isMod): ?>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="forum-manage-grid">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="verschieben">
          <label>📂 Verschieben nach
            <select name="ziel_kategorie">
              <?php foreach (getForumCategories() as $fc): ?>
              <option value="<?php echo (int) $fc['id']; ?>"<?php echo (int) $fc['id'] === (int) $topic['category_id'] ? ' selected' : ''; ?>><?php echo e((string) $fc['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-small" type="submit">Verschieben</button>
        </form>
        <?php endif; ?>
      </details>
    <?php endif; ?>
    <?php foreach ($posts as $p): ?>
      <?php $isFirst = (int) $p['id'] === $firstPostId; $isOwn = $me !== null && (int) $p['member_id'] === (int) $me['id']; ?>
      <article class="card forum-post-card forum-post<?php echo (string) $p['status'] === 'hidden' ? ' forum-post-hidden' : ''; ?>" id="post-<?php echo (int) $p['id']; ?>">
        <div class="forum-post-side">
          <?php if (!empty($p['avatar_url'])): ?><img class="avatar" src="<?php echo e((string) $p['avatar_url']); ?>" alt="Avatar von <?php echo e((string) ($p['display_name'] ?? '')); ?>"><?php else: ?><span class="avatar" aria-hidden="true"><?php echo e(memberInitials(['display_name' => (string) ($p['display_name'] ?? $p['username'])])); ?></span><?php endif; ?>
          <a href="profil.php?user=<?php echo e(urlencode((string) $p['username'])); ?>"><strong><?php echo e((string) ($p['display_name'] ?? $p['username'])); ?></strong></a><br>
          <?php echo verifiedBadgeHtml($p); ?> <?php echo groupBadgeHtml($p); ?><br>
          <span class="forum-meta">⭐ <?php echo (int) ($p['points'] ?? 0); ?> Punkte</span><br>
          <span class="forum-meta"><?php echo e(formatDate((string) $p['created_at'])); ?><?php echo !empty($p['edited_at']) ? ' · bearbeitet' : ''; ?><?php echo $isFirst ? ' · Startbeitrag' : ''; ?></span>
          <?php if ((string) $p['status'] === 'hidden'): ?><br><span class="forum-badge forum-badge-hidden">AUSGEBLENDET</span><?php endif; ?>
          <?php if (!empty($topic['best_post_id']) && (int) $topic['best_post_id'] === (int) $p['id']): ?><br><span class="forum-badge forum-badge-pinned">✓ BESTE ANTWORT</span><?php endif; ?>
        </div>
        <div class="forum-post-body">
        <?php if (!empty($p['deleted_at'])): ?>
          <p class="muted">🗑️ Dieser Beitrag wurde gelöscht.
          <?php if ($isOwn || $isMod): ?>
            <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="beitrag_wiederherstellen">
              <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
              <button class="btn btn-small" type="submit">Wiederherstellen</button>
            </form>
          <?php endif; ?></p>
        <?php elseif ($editPostId === (int) $p['id'] && ($isOwn || $isMod)): ?>
          <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="form-block">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="beitrag_bearbeiten">
            <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
            <label>Antwort bearbeiten (max. 5000 Zeichen)
              <textarea name="text" rows="5" required maxlength="5000"><?php echo e((string) $p['content']); ?></textarea>
            </label>
            <div><button class="btn btn-small" type="submit">Speichern</button> <a class="btn btn-small btn-ghost" href="forum-thema.php?id=<?php echo $topicId; ?>">Abbrechen</a></div>
          </form>
        <?php else: ?>
          <div class="forum-post-content"><?php echo nl2br(e((string) $p['content'])); ?></div>
          <?php $postAttachments = forumAttachments((int) $p['id']); ?>
          <?php if ($postAttachments !== []): ?>
            <ul class="forum-attach-list">
              <?php foreach ($postAttachments as $att): ?>
                <li>
                  <?php if (forumAttachmentIsImage($att)): ?><a href="<?php echo e((string) $att['filename']); ?>" target="_blank" rel="noopener"><img class="forum-thumb" src="<?php echo e((string) $att['filename']); ?>" alt="<?php echo e((string) $att['original_name']); ?>"></a><br><?php endif; ?>
                  📎 <a href="forum-anhang.php?id=<?php echo (int) $att['id']; ?>"><?php echo e((string) $att['original_name']); ?></a> · <?php echo apkFormatSize((int) $att['file_size']); ?>
                  <?php if ($me !== null && ((int) $att['member_id'] === (int) $me['id'] || $isMod)): ?>
                    <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form" data-confirm="Anhang wirklich löschen?">
                      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="action" value="anhang_loeschen">
                      <input type="hidden" name="anhang_id" value="<?php echo (int) $att['id']; ?>">
                      <button class="link-danger" type="submit">Löschen</button>
                    </form>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if (!empty($signatures[(int) $p['member_id']] ?? '')): ?><p class="forum-signature">— <?php echo e((string) $signatures[(int) $p['member_id']]); ?></p><?php endif; ?>
        <?php endif; ?>
        <?php if ($me !== null && empty($p['deleted_at'])): $reactions = forumPostReactions((int) $p['id'], (int) $me['id']); ?>
        <div class="forum-reactions" data-forum-reactions>
          <?php foreach ($reactions as $emoji => $info): ?>
          <button type="button" class="wall-btn<?php echo $info['mine'] ? ' wall-btn-active' : ''; ?>" data-forum-reaction="<?php echo e($emoji); ?>" data-post-id="<?php echo (int) $p['id']; ?>" aria-label="Reaktion <?php echo e($emoji); ?>"><?php echo e($emoji); ?><?php echo $info['count'] ? ' ' . (int) $info['count'] : ''; ?></button>
          <?php endforeach; ?>
          <?php if (!$readOnly): ?>
          <button type="button" class="btn btn-small btn-ghost" data-forum-quote="<?php echo e((string) ($p['display_name'] ?? $p['username'])); ?>" data-quote-text="<?php echo e(mb_substr((string) $p['content'], 0, 500)); ?>">💬 Zitieren</button>
          <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="forum-post-actions">
          <?php if ($me !== null && !$isFirst): $myVote = v70MyForumVote((int) $me['id'], (int) $p['id']); $voteScore = v70ForumVoteScore((int) $p['id']); ?>
            <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="voten">
              <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
              <input type="hidden" name="stimme" value="1">
              <button class="wall-btn<?php echo $myVote === 1 ? ' wall-btn-active' : ''; ?>" type="submit" title="Hochvoten">▲</button>
            </form>
            <span class="muted small"><strong><?php echo $voteScore; ?></strong></span>
            <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="voten">
              <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
              <input type="hidden" name="stimme" value="-1">
              <button class="wall-btn<?php echo $myVote === -1 ? ' wall-btn-active' : ''; ?>" type="submit" title="Runtervoten">▼</button>
            </form>
            <?php if (((int) $topic['member_id'] === (int) $me['id'] || $isMod) && (empty($topic['best_post_id']) || (int) $topic['best_post_id'] !== (int) $p['id'])): ?>
              <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="beste_antwort">
                <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
                <button class="btn btn-small btn-ghost" type="submit">✓ Als beste Antwort markieren</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($isOwn || $isMod): ?>
            <?php if (!$isFirst || $isMod): ?>
              <a href="forum-thema.php?id=<?php echo $topicId; ?>&amp;bearbeiten=<?php echo (int) $p['id']; ?>#post-<?php echo (int) $p['id']; ?>">Bearbeiten</a>
            <?php endif; ?>
            <?php if (!$isFirst): ?>
              <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form" data-confirm="Antwort wirklich löschen?">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="beitrag_loeschen">
                <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
                <button class="link-danger" type="submit">Löschen</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($isMod && !$isFirst): ?>
            <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="<?php echo (string) $p['status'] === 'hidden' ? 'beitrag_einblenden' : 'beitrag_verstecken'; ?>">
              <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
              <button class="link-danger" type="submit"><?php echo (string) $p['status'] === 'hidden' ? 'Einblenden' : 'Ausblenden'; ?></button>
            </form>
          <?php endif; ?>
          <?php if ($me !== null && !$isOwn): ?>
            <a href="melden.php?typ=forum_antwort&amp;id=<?php echo (int) $p['id']; ?>">Melden</a>
          <?php endif; ?>
        </div>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if ($posts === []): ?><p class="muted">Keine Beiträge vorhanden.</p><?php endif; ?>
    <?php if ($canPost && !$readOnly): ?>
      <div class="card">
      <h2>Antworten</h2>
      <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" enctype="multipart/form-data" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="antworten">
        <label>Deine Antwort (max. 5000 Zeichen)
          <textarea name="text" id="forumReplyText" rows="5" required maxlength="5000" placeholder="Schreibe hier deine Antwort …" oninput="document.getElementById('antwortCounter').textContent = this.value.length + ' / 5000 Zeichen';"></textarea>
        </label>
        <p class="muted small" id="antwortCounter">0 / 5000 Zeichen</p>
        <label>Datei-Anhänge (optional, max. 3 Dateien, je max. 10 MB — Bilder, PDF, ZIP, TXT, APK)
          <input type="file" name="anhang[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.zip,.txt,.apk">
        </label>
        <button class="btn" type="submit">Antworten</button>
      </form>
      </div>
    <?php elseif ($readOnly): ?>
      <p class="muted"><?php echo !empty($topic['is_archived']) ? '🗄️ Dieses Thema ist archiviert und nur lesbar.' : (!empty($topic['is_locked']) ? '🔒 Dieses Thema ist gesperrt.' : 'Dieses Thema ist geschlossen — neue Antworten sind nicht mehr möglich.'); ?></p>
    <?php elseif ($me === null): ?>
      <p class="muted"><a href="login.php">Einloggen</a>, um zu antworten.</p>
    <?php else: ?>
      <p class="muted"><?php echo e(memberCanError($me, 'forum_post')); ?></p>
    <?php endif; ?>
    <p><a href="forum-kategorie.php?id=<?php echo (int) $topic['category_id']; ?>">← Zurück zu <?php echo e((string) $topic['category_name']); ?></a> · <a href="melden.php?typ=forum_thema&amp;id=<?php echo $topicId; ?>">Thema melden</a></p>
  </div>
</section>
<input type="hidden" id="forumCsrf" value="<?php echo e(csrf_token()); ?>">
<script src="<?php echo e(asset('assets/js/forum.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
