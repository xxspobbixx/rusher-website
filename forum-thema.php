<?php
// v9.1.0: Forum-Thema — Startbeitrag + Antworten, Antwort-Formular,
// eigene Antwort bearbeiten/löschen, Mod: anpinnen/schließen,
// Antworten ausblenden/löschen, Thema löschen. Antwort auf ein eigenes
// Thema meldet sich beim Autor (Benachrichtigung forum_reply).
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
require_once __DIR__ . '/includes/forum_theme.php'; $bodyClass=forumThemeBodyClass();
require_once __DIR__ . '/includes/apk.php'; // v7.3: apkFormatSize() für Anhänge
require_once __DIR__ . '/includes/gamification.php'; // v7.0: Voting/Beste Antwort/Abos
$me = currentMember();
$topicId = (int) ($_GET['id'] ?? 0);
$topic = $topicId > 0 ? getForumTopic($topicId) : null;
$topicDeleted = $topic !== null && !empty($topic['deleted_at']);
$canSeeDeleted = $topic !== null && $me !== null && (forumIsModerator($me) || (int) $topic['member_id'] === (int) $me['id']);
// v9.2.0: Archivierte Themen sehen nur Admins/Moderatoren — für alle
// anderen (auch Autor und Gäste) ist die Direkt-URL ein 404.
$archivedHidden = $topic !== null && !empty($topic['is_archived']) && !forumCanSeeArchived($me);
// v9.2.0: Warteschlange — ausstehende Themen nur Autor + Mod (404 sonst).
$pendingHidden = $topic !== null && ($topic['approval_status'] ?? 'approved') !== 'approved'
    && !forumCanSeeArchived($me) && !($me !== null && (int) $topic['member_id'] === (int) $me['id']);
if ($topic === null || (string) $topic['status'] === 'hidden' || ($topicDeleted && !$canSeeDeleted) || $archivedHidden || $pendingHidden) {
    http_response_code(404);
    $pageTitle = 'Thema nicht gefunden';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container"><h1>Thema nicht gefunden.</h1><p><a href="forum.php">← Zum Forum</a></p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$category = getForumCategory((int) $topic['category_id']) ?? ['id' => (int) $topic['category_id'], 'public_read' => $topic['public_read']];
if (!forumCanReadCategory($me, $category)) {
    if ($me === null) {
        requireMemberLogin('Bitte einloggen, um diese Forum-Thema zu sehen.');
    }
    http_response_code(403);
    $pageTitle = 'Kein Zugriff';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container"><h1>🔐 Kein Zugriff auf diese Kategorie.</h1><p class="muted">Diese Kategorie ist nur für bestimmte Gruppen/Teams/Mitglieder freigegeben.</p><p><a href="forum.php">← Zum Forum</a></p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$isMod = forumIsModerator($me);
$postingBannedUntil = forumPostingBannedUntil($me);
$canPost = forumCanPost($me) && forumCategoryCan($me, $category, 'post') && $postingBannedUntil === null;
// v9.2.0 AJAX: @Erwähnungen + Antwort-Entwurf.
if (($_GET['ajax'] ?? '') === 'mitglieder' && $me !== null) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'members' => forumMentionSearch((string) ($_GET['q'] ?? ''), 8, $me)], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax'] ?? '') === 'entwurf' && $me !== null) {
    csrf_check();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => forumSaveDraft((int) $me['id'], (string) ($_POST['key'] ?? ''), '', (string) ($_POST['text'] ?? '')), 'saved_at' => date('H:i:s')]);
    exit;
}
$isClosed = (string) $topic['status'] === 'closed';
$isAuthor = $me !== null && (int) $topic['member_id'] === (int) $me['id'];
$readOnly = forumTopicReadOnly($topic, $isMod);
$pageCss = forumThemeCss();
$pageTitle = (string) $topic['title'] . ' · Forum';
$active = 'forum';
$msg = '';
$error = '';
$groupConfirm = null; // v9.2.1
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
        } elseif ($postingBannedUntil !== null) {
            $error = 'Du hast eine Posting-Sperre bis ' . formatDate($postingBannedUntil) . '.';
        } elseif (!$canPost) {
            $error = 'Du darfst in dieser Kategorie nicht antworten.';
        } elseif ($readOnly) {
            $error = !empty($topic['is_archived']) ? 'Dieses Thema ist archiviert und nur lesbar.' : (!empty($topic['is_locked']) ? 'Dieses Thema ist gesperrt.' : 'Dieses Thema ist geschlossen.');
        } else {
            $text = trim($_POST['text'] ?? '');
            if (mb_strlen($text) < 1 || mb_strlen($text) > 5000) {
                $error = 'Die Antwort braucht 1–5000 Zeichen.';
            } elseif (($groupConfirm = forumGroupMentionPreview($text, $me, $topicId))['needs_confirm'] && ($_POST['gruppe_bestaetigt'] ?? '') !== '1') {
                $error = '👥 Gruppen-Erwähnung: Das benachrichtigt ' . (int) $groupConfirm['total'] . ' Mitglieder. Bitte unten bestätigen und erneut absenden.';
                forumSaveDraft((int) $me['id'], 'antwort:' . $topicId, '', $text);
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
                        $pendingReply = !$hideReply && forumNeedsApproval($me, 'posts');
                        $apprCol = forumColumnExists('forum_posts', 'approval_status') ? ', approval_status' : '';
                        $replyParams = [':t' => $topicId, ':m' => (int) $me['id'], ':c' => $text, ':s' => $hideReply ? 'hidden' : 'visible'];
                        if ($apprCol !== '') $replyParams[':appr'] = $pendingReply ? 'pending' : 'approved';
                        $pdo->prepare('INSERT INTO {forum_posts} (topic_id, member_id, content, status' . $apprCol . ') VALUES (:t, :m, :c, :s' . ($apprCol !== '' ? ', :appr' : '') . ')')->execute($replyParams);
                        $replyPostId = (int) $pdo->lastInsertId();
                        forumDeleteDraft((int) $me['id'], 'antwort:' . $topicId);
                        // v7.3: Datei-Anhänge an der Antwort (max. 3, je 10 MB).
                        $replyAttachErrors = [];
                        if (isset($_FILES['anhang'])) {
                            $replyAttachErrors = forumStoreAttachments($_FILES['anhang'], $replyPostId, $topicId, (int) $me['id']);
                        }
                        refreshForumTopicStats($topicId);
                        markForumTopicRead((int) $me['id'], $topicId);
                        if (!$hideReply && !$pendingReply) {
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
                        if ($pendingReply) {
                            $msg = '⏳ Deine Antwort wartet auf Freigabe durch einen Moderator.';
                        } elseif ($hideReply) {
                            $msg = 'Deine Antwort enthält ein gesperrtes Wort und wurde automatisch ausgeblendet — ein Moderator prüft sie (Moderation).';
                        } elseif ($replyAttachErrors !== []) {
                            $error = 'Antwort gespeichert, aber Anhänge fehlerhaft: ' . implode(' ', $replyAttachErrors);
                        } else {
                            // Autor des Themas benachrichtigen (nicht sich selbst).
                            if ((int) $topic['member_id'] !== (int) $me['id']) {
                                notifyMember((int) $topic['member_id'], 'forum_reply', (int) $me['id'], $topicId, (string) $me['display_name'] . ' hat auf dein Thema „' . (string) $topic['title'] . '" geantwortet.', 'forum-thema.php?id=' . $topicId);
                            }
                            // v7.0: Abonnenten benachrichtigen.
                            v70NotifyForumSubscribers($topicId, (int) $me['id'], $replyPostId, (string) $topic['title']);
                            forumNotifyMentions($text, (int) $me['id'], $topicId, (string) $topic['title'], $replyPostId); // v7.3-Fix: Antwort-ID aus \$replyPostId (lastInsertId() wäre hier die letzte Anhang-ID bzw. 0).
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
                    forumSavePostHistory($post, (int) $me['id']);
                    $pdo->prepare('UPDATE {forum_posts} SET content = :c, edited_at = NOW() WHERE id = :id')->execute([':c' => $text, ':id' => $postId]);
                    forumNotifyMentions($text, (int) $me['id'], $topicId, (string) $topic['title'], $postId);
                    $msg = 'Antwort bearbeitet (Verlauf gespeichert).';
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
                $newPrefix = (int) ($_POST['praefix'] ?? 0);
                if ($newPrefix > 0 && forumPrefixById($newPrefix) === null) $newPrefix = 0;
                $newType = in_array(($_POST['typ'] ?? ''), ['diskussion', 'frage', 'ankündigung'], true) ? (string) $_POST['typ'] : 'diskussion';
                if ($newType === 'ankündigung' && !$isMod) $newType = (string) ($topic['topic_type'] ?? 'diskussion');
                if (forumColumnExists('forum_topics', 'prefix_id')) {
                    $pdo->prepare('UPDATE {forum_topics} SET title = :t, tags = :tags, prefix_id = :p, topic_type = :tt WHERE id = :id')
                        ->execute([':t' => $newTitle, ':tags' => $newTags, ':p' => $newPrefix > 0 ? $newPrefix : null, ':tt' => $newType, ':id' => $topicId]);
                } else {
                    $pdo->prepare('UPDATE {forum_topics} SET title = :t, tags = :tags WHERE id = :id')
                        ->execute([':t' => $newTitle, ':tags' => $newTags, ':id' => $topicId]);
                }
                auditLog('forum_thema_bearbeitet', 'Forum-Thema #' . $topicId . ' Titel/Tags bearbeitet.');
                $msg = 'Titel und Tags gespeichert.';
                $topic = getForumTopic($topicId) ?? $topic;
                $pageCss = forumThemeCss();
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
    } elseif ($action === 'umfrage_abstimmen' && $me !== null) {
        $res = forumVotePoll($me, $topicId, (array) ($_POST['option'] ?? []));
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
    } elseif ($action === 'umfrage_speichern' && $me !== null && ($isAuthor || $isMod)) {
        // v9.2.1: Umfrage auch nachträglich anlegen/ändern.
        $pollQ = trim((string) ($_POST['umfrage_frage'] ?? ''));
        $pollOpts = forumParsePollOptions((string) ($_POST['umfrage_optionen'] ?? ''));
        if ($pollQ === '' || count($pollOpts) < 2) {
            $error = 'Die Umfrage braucht eine Frage und mindestens 2 Antworten — eine pro Zeile oder mit Komma getrennt (z. B. Ja, Nein).';
        } elseif (forumCreatePoll($topicId, (int) $me['id'], $pollQ, $pollOpts, ($_POST['umfrage_mehrfach'] ?? '') === '1', max(0, (int) ($_POST['umfrage_tage'] ?? 0)))) {
            $msg = '📊 Umfrage gespeichert.';
            auditLog('forum_umfrage', 'Umfrage in Thema #' . $topicId . ' gespeichert: ' . mb_substr($pollQ, 0, 80));
        } else {
            $error = 'Umfrage konnte nicht gespeichert werden.';
        }
    } elseif ($action === 'umfrage_schliessen' && $me !== null && ($isAuthor || $isMod)) {
        if (forumTableExists('forum_topic_polls')) {
            $pdo->prepare('UPDATE {forum_topic_polls} SET closed = 1 WHERE topic_id = :t')->execute([':t' => $topicId]);
        }
        $msg = 'Umfrage beendet.';
    } elseif ($action === 'verlauf_wiederherstellen' && $me !== null) {
        $histId = (int) ($_POST['history_id'] ?? 0);
        $postId = (int) ($_POST['post_id'] ?? 0);
        $post = getForumPost($postId);
        $hist = null;
        foreach (forumPostHistory($postId) as $hRow) if ((int) $hRow['id'] === $histId) $hist = $hRow;
        if ($post === null || (int) $post['topic_id'] !== $topicId || $hist === null
            || ((int) $post['member_id'] !== (int) $me['id'] && !$isMod)) {
            $error = 'Verlauf nicht gefunden oder keine Berechtigung.';
        } else {
            forumSavePostHistory($post, (int) $me['id']);
            $pdo->prepare('UPDATE {forum_posts} SET content = :c, edited_at = NOW() WHERE id = :id')
                ->execute([':c' => (string) $hist['old_content'], ':id' => $postId]);
            $msg = 'Alte Version wiederhergestellt.';
        }
    } elseif ($action === 'zusammenfuehren' && $isMod) {
        $res = forumMergeTopics($me, $topicId, (int) ($_POST['ziel_thema'] ?? 0));
        if ($res['ok']) { header('Location: forum-thema.php?id=' . (int) $res['target_id']); exit; }
        $error = (string) $res['error'];
    } elseif ($action === 'abtrennen' && $isMod) {
        $res = forumSplitPost($me, $topicId, (int) ($_POST['post_id'] ?? 0), (string) ($_POST['neuer_titel'] ?? ''));
        if ($res['ok']) { header('Location: forum-thema.php?id=' . (int) $res['new_id']); exit; }
        $error = (string) $res['error'];
    } elseif ($action === 'verwarnen' && $isMod) {
        $res = forumWarnMember($me, (int) ($_POST['mitglied_id'] ?? 0), (string) ($_POST['grund'] ?? ''),
            (int) ($_POST['punkte'] ?? 1), (int) ($_POST['sperre_tage'] ?? 0));
        if ($res['ok']) { $msg = (string) $res['msg']; } else { $error = (string) $res['error']; }
    } elseif ($isMod && in_array($action, ['freigeben', 'ablehnen'], true)) {
        $newStatus = $action === 'freigeben' ? 'approved' : 'rejected';
        if (($_POST['ziel'] ?? '') === 'beitrag') {
            $postId = (int) ($_POST['post_id'] ?? 0);
            $pdo->prepare('UPDATE {forum_posts} SET approval_status = :s WHERE id = :id AND topic_id = :t')
                ->execute([':s' => $newStatus, ':id' => $postId, ':t' => $topicId]);
            refreshForumTopicStats($topicId);
            $msg = $action === 'freigeben' ? 'Beitrag freigegeben.' : 'Beitrag abgelehnt.';
        } else {
            $pdo->prepare('UPDATE {forum_topics} SET approval_status = :s WHERE id = :id')->execute([':s' => $newStatus, ':id' => $topicId]);
            $pdo->prepare('UPDATE {forum_posts} SET approval_status = :s WHERE topic_id = :id AND approval_status = \'pending\'')->execute([':s' => $newStatus, ':id' => $topicId]);
            $msg = $action === 'freigeben' ? 'Thema freigegeben.' : 'Thema abgelehnt.';
            if ($action === 'freigeben') {
                forumNotifyTopicAction($topic, (int) $me['id'], '✅ Thema freigegeben');
            }
        }
        auditLog('forum_' . $action, 'Forum-Thema #' . $topicId . ' ' . $msg);
        $topic = getForumTopic($topicId) ?? $topic;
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
                'archivieren' => ['is_archived = 1', 'Thema archiviert — nur noch für Admins/Moderatoren sichtbar.', '🗄️ Thema archiviert'],
                'entarchivieren' => ['is_archived = 0', 'Thema aus dem Archiv geholt — wieder für alle sichtbar.', 'Thema aus dem Archiv geholt'],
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
        if ($action === 'anpinnen' || $action === 'losloesen') {
            // v9.2.0: zentrale Pin-Funktion (Berechtigung, Audit-Log,
            // Benachrichtigung an Autor + Beobachter).
            $pinRes = forumSetTopicPinned($me, $topicId, $action === 'anpinnen');
            if ($pinRes['ok']) { $msg = (string) $pinRes['msg']; } else { $error = (string) $pinRes['error']; }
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
    <?php if (!empty($topic['is_archived'])): ?><p class="alert">🗄️ Dieses Thema ist archiviert und nur für Admins/Moderatoren sichtbar.</p><?php endif; ?>
    <?php if (($topic['approval_status'] ?? 'approved') === 'pending'): ?>
      <p class="alert">⏳ Dieses Thema wartet auf Freigabe und ist nur für Autor und Moderatoren sichtbar.
      <?php if ($isMod): ?>
        <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="freigeben"><button class="btn btn-small" type="submit">✅ Freigeben</button></form>
        <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="ablehnen"><button class="btn btn-small btn-danger" type="submit">Ablehnen</button></form>
      <?php endif; ?></p>
    <?php endif; ?>
    <?php $poll = forumTopicPoll($topicId, $me !== null ? (int) $me['id'] : 0); if ($poll !== null): ?>
      <div class="card forum-poll">
        <h2>📊 <?php echo e((string) $poll['question']); ?></h2>
        <p class="muted small"><?php echo (int) $poll['total_voters']; ?> Stimme(n)<?php echo !empty($poll['multiple_choice']) ? ' · Mehrfachauswahl' : ''; ?><?php echo $poll['is_closed'] ? ' · beendet' : (!empty($poll['ends_at']) ? ' · bis ' . e(formatDate((string) $poll['ends_at'])) : ''); ?></p>
        <?php if ($me !== null && !$poll['is_closed']): ?>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="umfrage_abstimmen">
          <?php foreach ($poll['options_list'] as $oi => $opt): $cnt = (int) ($poll['counts'][$oi] ?? 0); $pct = $poll['total_voters'] > 0 ? (int) round($cnt * 100 / max(1, array_sum($poll['counts']))) : 0; ?>
          <label class="forum-poll-option">
            <input type="<?php echo !empty($poll['multiple_choice']) ? 'checkbox' : 'radio'; ?>" name="option[]" value="<?php echo $oi; ?>"<?php echo in_array($oi, $poll['my_votes'], true) ? ' checked' : ''; ?>>
            <span class="forum-poll-label"><?php echo e((string) $opt); ?></span>
            <span class="forum-poll-bar"><span style="width:<?php echo $pct; ?>%"></span></span>
            <span class="muted small"><?php echo $cnt; ?> · <?php echo $pct; ?>%</span>
          </label>
          <?php endforeach; ?>
          <button class="btn btn-small" type="submit">Abstimmen</button>
          <?php if ($isAuthor || $isMod): ?><button class="btn btn-small btn-ghost" type="submit" name="action" value="umfrage_schliessen" formnovalidate>Umfrage beenden</button><?php endif; ?>
        </form>
        <?php else: ?>
          <?php foreach ($poll['options_list'] as $oi => $opt): $cnt = (int) ($poll['counts'][$oi] ?? 0); $pct = $poll['total_voters'] > 0 ? (int) round($cnt * 100 / max(1, array_sum($poll['counts']))) : 0; ?>
          <div class="forum-poll-option"><span class="forum-poll-label"><?php echo e((string) $opt); ?></span><span class="forum-poll-bar"><span style="width:<?php echo $pct; ?>%"></span></span><span class="muted small"><?php echo $cnt; ?> · <?php echo $pct; ?>%</span></div>
          <?php endforeach; ?>
          <?php if ($me === null): ?><p class="muted small"><a href="login.php">Einloggen</a>, um abzustimmen.</p><?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php $shareUrl = rtrim(setting('site_url', 'https://forum.rusher2510.de'), '/') . '/forum-thema.php?id=' . $topicId; ?>
    <details class="forum-share">
      <summary>🔗 Teilen / QR-Code</summary>
      <div class="forum-share-box">
        <input type="text" readonly value="<?php echo e($shareUrl); ?>" id="forumShareUrl" aria-label="Link zum Thema">
        <button type="button" class="btn btn-small" data-copy-text="<?php echo e($shareUrl); ?>">Link kopieren</button>
        <a class="btn btn-small btn-ghost" target="_blank" rel="noopener" href="https://wa.me/?text=<?php echo urlencode((string) $topic['title'] . ' ' . $shareUrl); ?>">WhatsApp</a>
        <a class="btn btn-small btn-ghost" target="_blank" rel="noopener" href="https://t.me/share/url?url=<?php echo urlencode($shareUrl); ?>&amp;text=<?php echo urlencode((string) $topic['title']); ?>">Telegram</a>
        <?php if (!function_exists('qr_svg') && is_file(__DIR__ . '/includes/qr.php')) require_once __DIR__ . '/includes/qr.php'; ?>
        <?php if (function_exists('qr_svg')): ?><div class="forum-qr"><?php echo qr_svg($shareUrl, 180); ?><p class="muted small">QR-Code zum Thema</p></div><?php endif; ?>
      </div>
    </details>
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
          <button class="btn btn-small" type="submit"><?php echo !empty($topic['is_pinned']) ? '📌 Pin lösen' : '📌 Anpinnen'; ?></button>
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
      <details class="forum-manage forum-mod-card"<?php echo $isMod ? ' open' : ''; ?>>
        <summary>🛠️ <?php echo $isMod ? 'Moderation — Thema verwalten (Anpinnen, Archivieren, Verschieben, Zusammenführen, Abtrennen, Schließen, Löschen)' : 'Thema verwalten'; ?></summary>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="thema_bearbeiten">
          <label>Titel <input type="text" name="titel" maxlength="150" value="<?php echo e((string) $topic['title']); ?>" required></label>
          <label>Tags (Komma-getrennt, max. 5) <input type="text" name="tags" maxlength="255" value="<?php echo e((string) ($topic['tags'] ?? '')); ?>" placeholder="z. B. gaming, hilfe"></label>
          <div class="forum-form-row">
            <label>Präfix
              <select name="praefix"><option value="0">— kein Präfix —</option>
              <?php foreach (forumPrefixes() as $pfx): ?><option value="<?php echo (int) $pfx['id']; ?>"<?php echo (int) ($topic['prefix_id'] ?? 0) === (int) $pfx['id'] ? ' selected' : ''; ?>><?php echo e((string) $pfx['name']); ?></option><?php endforeach; ?>
              </select>
            </label>
            <label>Art
              <select name="typ">
                <?php foreach (forumTopicTypes() as $tk => $tl): if ($tk === 'ankündigung' && !$isMod) continue; ?><option value="<?php echo e($tk); ?>"<?php echo (string) ($topic['topic_type'] ?? 'diskussion') === $tk ? ' selected' : ''; ?>><?php echo e($tl); ?></option><?php endforeach; ?>
              </select>
            </label>
          </div>
          <button class="btn btn-small" type="submit">Titel, Tags, Präfix &amp; Art speichern</button>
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
              $manageBtn(!empty($topic['is_pinned']) ? 'losloesen' : 'anpinnen', !empty($topic['is_pinned']) ? '📌 Pin lösen' : '📌 Anpinnen');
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
              <?php foreach (getForumCategories($me) as $fc): ?>
              <option value="<?php echo (int) $fc['id']; ?>"<?php echo (int) $fc['id'] === (int) $topic['category_id'] ? ' selected' : ''; ?>><?php echo e((string) $fc['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-small" type="submit">Verschieben</button>
        </form>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="forum-manage-grid" data-confirm="Dieses Thema wirklich in das Ziel-Thema zusammenführen?">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="zusammenfuehren">
          <label>🔀 Zusammenführen in Thema-ID <input type="number" name="ziel_thema" min="1" required placeholder="z. B. 42"></label>
          <button class="btn btn-small" type="submit">Zusammenführen</button>
        </form>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="forum-manage-grid" data-confirm="Beiträge ab dem gewählten Beitrag in ein neues Thema abtrennen?">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="abtrennen">
          <label>✂️ Abtrennen ab Beitrag
            <select name="post_id" required>
              <?php foreach ($posts as $sp): if ((int) $sp['id'] === $firstPostId) continue; ?>
              <option value="<?php echo (int) $sp['id']; ?>">#<?php echo (int) $sp['id']; ?> von <?php echo e((string) ($sp['display_name'] ?? $sp['username'])); ?>: <?php echo e(mb_substr((string) $sp['content'], 0, 40)); ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Neuer Titel <input type="text" name="neuer_titel" maxlength="150" required placeholder="Titel des neuen Themas"></label>
          <button class="btn btn-small" type="submit">Abtrennen</button>
        </form>
        <?php endif; ?>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="umfrage_speichern">
          <strong>📊 Umfrage anlegen / ändern</strong>
          <label>Umfrage-Frage <input type="text" name="umfrage_frage" maxlength="200" placeholder="z. B. Spielen wir Freitag?" value="<?php echo e((string) ($poll['question'] ?? '')); ?>"></label>
          <label>Antworten (eine pro Zeile oder mit Komma getrennt)
            <textarea name="umfrage_optionen" rows="3" placeholder="Ja&#10;Nein"><?php echo e(implode("\n", $poll['options_list'] ?? [])); ?></textarea>
          </label>
          <div class="forum-form-row">
            <label>Laufzeit Tage (0 = endlos) <input type="number" name="umfrage_tage" min="0" max="365" value="7"></label>
            <label class="forum-pin-check"><input type="checkbox" name="umfrage_mehrfach" value="1"<?php echo !empty($poll['multiple_choice']) ? ' checked' : ''; ?>> Mehrfachauswahl</label>
          </div>
          <button class="btn btn-small" type="submit">Umfrage speichern</button>
        </form>
        <?php if ($isMod): ?>
        <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="verwarnen">
          <input type="hidden" name="mitglied_id" value="<?php echo (int) $topic['member_id']; ?>">
          <strong>⚠️ Autor verwarnen</strong> <span class="muted small">(aktive Verwarn-Punkte: <?php echo forumWarningPoints((int) $topic['member_id']); ?>)</span>
          <label>Grund <input type="text" name="grund" maxlength="500" placeholder="Grund der Verwarnung"></label>
          <div class="forum-form-row">
            <label>Punkte <input type="number" name="punkte" min="1" max="10" value="1"></label>
            <label>Posting-Sperre Tage (0 = keine) <input type="number" name="sperre_tage" min="0" max="365" value="0"></label>
          </div>
          <button class="btn btn-small btn-danger" type="submit">Verwarnen</button>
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
          <?php if (($p['approval_status'] ?? 'approved') === 'pending'): ?><br><span class="forum-badge forum-badge-pending">⏳ WARTET AUF FREIGABE</span><?php endif; ?>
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
          <div class="forum-post-content"><?php echo forumRenderContent((string) $p['content'], $p); ?></div>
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
          <?php if ($isMod && ($p['approval_status'] ?? 'approved') === 'pending'): ?>
            <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="freigeben"><input type="hidden" name="ziel" value="beitrag">
              <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
              <button class="btn btn-small" type="submit">✅ Beitrag freigeben</button>
            </form>
            <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="ablehnen"><input type="hidden" name="ziel" value="beitrag">
              <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
              <button class="btn btn-small btn-danger" type="submit">Ablehnen</button>
            </form>
          <?php endif; ?>
          <?php $history = forumPostHistory((int) $p['id']); if ($history !== []): ?>
          <details class="forum-history">
            <summary>🕘 Bearbeitungsverlauf (<?php echo count($history); ?>)</summary>
            <?php foreach ($history as $hRow): ?>
            <div class="forum-history-item">
              <p class="muted small"><?php echo e(formatDate((string) $hRow['created_at'])); ?> · bearbeitet von <?php echo e((string) ($hRow['display_name'] ?? $hRow['username'] ?? 'Unbekannt')); ?></p>
              <div class="forum-post-content"><?php echo forumRenderContent((string) $hRow['old_content']); ?></div>
              <?php if ($isOwn || $isMod): ?>
              <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="verlauf_wiederherstellen">
                <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
                <input type="hidden" name="history_id" value="<?php echo (int) $hRow['id']; ?>">
                <button class="btn btn-small btn-ghost" type="submit">Diese Version wiederherstellen</button>
              </form>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </details>
          <?php endif; ?>
          <?php if ($isMod && !$isFirst): ?>
          <details class="forum-split">
            <summary>✂️ Ab hier in neues Thema abtrennen</summary>
            <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" class="form-block">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="abtrennen">
              <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
              <label>Neuer Titel <input type="text" name="neuer_titel" maxlength="150" required placeholder="Titel des neuen Themas"></label>
              <button class="btn btn-small" type="submit">Abtrennen</button>
            </form>
          </details>
          <?php endif; ?>
        </div>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if ($posts === []): ?><p class="muted">Keine Beiträge vorhanden.</p><?php endif; ?>
    <?php if ($canPost && !$readOnly): ?>
      <div class="card">
      <h2>Antworten</h2>
      <?php $replyDraft = forumGetDraft((int) $me['id'], 'antwort:' . $topicId); ?>
      <form method="post" action="forum-thema.php?id=<?php echo $topicId; ?>" enctype="multipart/form-data" class="form-block" data-forum-draft="antwort:<?php echo $topicId; ?>" data-draft-url="forum-thema.php?id=<?php echo $topicId; ?>&amp;ajax=entwurf" data-mention-url="forum-thema.php?id=<?php echo $topicId; ?>&amp;ajax=mitglieder">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="antworten">
        <?php echo forumEditorToolbarHtml('forumReplyText'); ?>
        <label>Deine Antwort (max. 5000 Zeichen)
          <textarea name="text" id="forumReplyText" rows="5" required maxlength="5000" placeholder="Schreibe hier deine Antwort … @Name erwähnt Mitglieder" oninput="document.getElementById('antwortCounter').textContent = this.value.length + ' / 5000 Zeichen';"><?php echo e((string) ($replyDraft['content'] ?? '')); ?></textarea>
        </label>
        <p class="muted small"><span id="antwortCounter"><?php echo mb_strlen((string) ($replyDraft['content'] ?? '')); ?> / 5000 Zeichen</span> · <span data-draft-status><?php echo $replyDraft !== null ? 'Entwurf wiederhergestellt (Autosave an)' : 'Entwurf wird automatisch gespeichert'; ?></span></p>
        <label>Datei-Anhänge (optional, max. 3 Dateien, je max. 10 MB — Bilder, PDF, ZIP, TXT, APK)
          <input type="file" name="anhang[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.zip,.txt,.apk">
        </label>
        <?php if ($isMod): ?><p class="muted small">👥 Gruppen erwähnen (nur Admin/Mod): @Mitglied, @Team, @Admin, @Moderator, @VIP, @Alle.</p><?php endif; ?>
        <?php if ($groupConfirm !== null && !empty($groupConfirm['needs_confirm'])): ?>
        <label class="forum-pin-check forum-group-confirm"><input type="checkbox" name="gruppe_bestaetigt" value="1" required> 👥 Ja, <?php echo (int) $groupConfirm['total']; ?> Mitglieder per Gruppen-Erwähnung benachrichtigen</label>
        <?php endif; ?>
        <button class="btn" type="submit">Antworten</button>
      </form>
      </div>
    <?php elseif ($readOnly): ?>
      <p class="muted"><?php echo !empty($topic['is_archived']) ? '🗄️ Dieses Thema ist archiviert und nur lesbar.' : (!empty($topic['is_locked']) ? '🔒 Dieses Thema ist gesperrt.' : 'Dieses Thema ist geschlossen — neue Antworten sind nicht mehr möglich.'); ?></p>
    <?php elseif ($me === null): ?>
      <p class="muted"><a href="login.php">Einloggen</a>, um zu antworten.</p>
    <?php else: ?>
      <p class="muted"><?php echo $postingBannedUntil !== null ? '⚠️ Posting-Sperre bis ' . e(formatDate($postingBannedUntil)) . '.' : 'Du darfst in dieser Kategorie nicht antworten.'; ?></p>
    <?php endif; ?>
    <?php $similar = forumSimilarTopics($topic, $me); if ($similar !== []): ?>
      <div class="card forum-similar">
        <h2>🔎 Ähnliche Themen</h2>
        <ul class="news-list">
          <?php foreach ($similar as $sim): ?>
          <li><a href="forum-thema.php?id=<?php echo (int) $sim['id']; ?>"><?php echo e((string) $sim['title']); ?></a><?php echo forumTopicBadgesHtml($sim); ?> <span class="muted small">von <?php echo e((string) ($sim['display_name'] ?? $sim['username'])); ?> · <?php echo (int) $sim['reply_count']; ?> Antworten</span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
    <p><a href="forum-kategorie.php?id=<?php echo (int) $topic['category_id']; ?>">← Zurück zu <?php echo e((string) $topic['category_name']); ?></a> · <a href="melden.php?typ=forum_thema&amp;id=<?php echo $topicId; ?>">Thema melden</a></p>
  </div>
</section>
<input type="hidden" id="forumCsrf" value="<?php echo e(csrf_token()); ?>">
<script src="<?php echo e(asset('assets/js/forum.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
