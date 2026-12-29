<?php
// v9.2.0: Forum-Kategorie — Themenliste (angepinnt zuerst) + neues Thema,
// Anpinnen-Checkbox für Mods/Admins + Schnell-Knopf je Thema.
// Lesen: Gäste nur bei public_read, sonst Login. Schreiben: nur
// Mitglieder mit forum_post (Flood-Schutz 1/10 s, Link-Sicherheit).
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
require_once __DIR__ . '/includes/forum_theme.php'; $bodyClass=forumThemeBodyClass();
require_once __DIR__ . '/includes/gamification.php'; // v7.4.1: v70CheckBadges() nach neuem Thema (header.php lädt Gamification erst nach dem POST-Handling)
$me = currentMember();
$catId = (int) ($_GET['id'] ?? 0);
$category = $catId > 0 ? getForumCategory($catId) : null;
if ($category === null || (int) ($category['visible'] ?? 0) !== 1) {
    http_response_code(404);
    $pageTitle = 'Kategorie nicht gefunden';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container"><h1>Kategorie nicht gefunden.</h1><p><a href="forum.php">← Zum Forum</a></p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
if (!forumCanReadCategory($me, $category)) {
    if ($me === null) {
        requireMemberLogin('Bitte einloggen, um diese Forum-Kategorie zu sehen.');
    }
    http_response_code(403);
    $pageTitle = 'Kein Zugriff';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container"><h1>🔐 Kein Zugriff auf diese Kategorie.</h1><p class="muted">Diese Kategorie ist nur für bestimmte Gruppen/Teams/Mitglieder freigegeben.</p><p><a href="forum.php">← Zum Forum</a></p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$pageCss = forumThemeCss();
$pageTitle = (string) $category['name'] . ' · Forum';
$active = 'forum';
$msg = '';
$error = '';
$groupConfirm = null; // v9.2.1 Gruppen-Erwähnung Bestätigung
$isMod = forumIsModerator($me);
$postingBannedUntil = forumPostingBannedUntil($me);
$canPost = forumCanPost($me) && forumCategoryCan($me, $category, 'create') && $postingBannedUntil === null;
// v9.2.0 AJAX: @Erwähnungen-Autocomplete + Entwurf-Autosave.
if (($_GET['ajax'] ?? '') === 'mitglieder' && $me !== null) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'members' => forumMentionSearch((string) ($_GET['q'] ?? ''), 8, $me)], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax'] ?? '') === 'entwurf' && $me !== null) {
    csrf_check();
    header('Content-Type: application/json; charset=utf-8');
    $draftMeta = ['praefix' => (int) ($_POST['praefix'] ?? 0), 'typ' => (string) ($_POST['typ'] ?? 'diskussion'), 'tags' => (string) ($_POST['tags'] ?? ''), 'umfrage_frage' => (string) ($_POST['umfrage_frage'] ?? ''), 'umfrage_optionen' => (string) ($_POST['umfrage_optionen'] ?? ''), 'umfrage_tage' => (int) ($_POST['umfrage_tage'] ?? 7), 'umfrage_mehrfach' => (string) ($_POST['umfrage_mehrfach'] ?? '')];
    $ok = forumSaveDraft((int) $me['id'], (string) ($_POST['key'] ?? ''), (string) ($_POST['titel'] ?? ''), (string) ($_POST['text'] ?? ''), $draftMeta);
    echo json_encode(['ok' => $ok, 'saved_at' => date('H:i:s')]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'alles_gelesen' && $me !== null) {
    csrf_check();
    forumMarkAllRead((int) $me['id'], $catId);
    $msg = 'Alle Themen in dieser Kategorie als gelesen markiert.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'pin_umschalten') {
    // v9.2.0: Schnell-Knopf in der Themenliste (nur Mod/Admin, Prüfung
    // in forumSetTopicPinned). Zielwert kommt explizit mit — ein
    // erneutes Absenden (Reload) dreht den Pin nicht wieder um.
    csrf_check();
    $pinTopicId = (int) ($_POST['thema_id'] ?? 0);
    $pinTarget = getForumTopic($pinTopicId);
    if ($pinTarget === null || (int) $pinTarget['category_id'] !== $catId) {
        $error = 'Thema nicht gefunden.';
    } else {
        $pinRes = forumSetTopicPinned($me, $pinTopicId, ($_POST['anpinnen'] ?? '') === '1');
        if ($pinRes['ok']) { $msg = (string) $pinRes['msg']; } else { $error = (string) $pinRes['error']; }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'neues_thema') {
    csrf_check();
    if ($me === null) {
        $error = 'Bitte einloggen, um ein Thema zu erstellen.';
    } elseif ($postingBannedUntil !== null) {
        $error = 'Du hast eine Posting-Sperre bis ' . formatDate($postingBannedUntil) . ' und kannst nichts schreiben.';
    } elseif (!$canPost) {
        $error = 'Du darfst in dieser Kategorie keine Themen erstellen.';
    } else {
        $title = trim($_POST['titel'] ?? '');
        $text = trim($_POST['text'] ?? '');
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $error = 'Der Titel braucht 3–150 Zeichen.';
        } elseif (mb_strlen($text) < 3 || mb_strlen($text) > 5000) {
            $error = 'Der Text braucht 3–5000 Zeichen.';
        } elseif (trim((string) ($_POST['umfrage_frage'] ?? '')) !== '' && count(forumParsePollOptions((string) ($_POST['umfrage_optionen'] ?? ''))) < 2) {
            // v9.2.1: Umfrage nicht mehr still verwerfen (Ja/Nein-Bug).
            $error = 'Die Umfrage braucht mindestens 2 Antworten — eine pro Zeile oder mit Komma getrennt (z. B. Ja, Nein).';
            forumSaveDraft((int) $me['id'], 'neu:' . $catId, $title, $text, ['praefix' => (int) ($_POST['praefix'] ?? 0), 'typ' => (string) ($_POST['typ'] ?? 'diskussion'), 'tags' => (string) ($_POST['tags'] ?? ''), 'umfrage_frage' => (string) ($_POST['umfrage_frage'] ?? ''), 'umfrage_optionen' => (string) ($_POST['umfrage_optionen'] ?? ''), 'umfrage_tage' => (int) ($_POST['umfrage_tage'] ?? 7), 'umfrage_mehrfach' => (string) ($_POST['umfrage_mehrfach'] ?? '')]);
        } elseif (($groupConfirm = forumGroupMentionPreview($text, $me, 0, $catId))['needs_confirm'] && ($_POST['gruppe_bestaetigt'] ?? '') !== '1') {
            $error = '👥 Gruppen-Erwähnung: Das benachrichtigt ' . (int) $groupConfirm['total'] . ' Mitglieder. Bitte unten bestätigen und erneut absenden.';
            forumSaveDraft((int) $me['id'], 'neu:' . $catId, $title, $text, ['praefix' => (int) ($_POST['praefix'] ?? 0), 'typ' => (string) ($_POST['typ'] ?? 'diskussion'), 'tags' => (string) ($_POST['tags'] ?? ''), 'umfrage_frage' => (string) ($_POST['umfrage_frage'] ?? ''), 'umfrage_optionen' => (string) ($_POST['umfrage_optionen'] ?? ''), 'umfrage_tage' => (int) ($_POST['umfrage_tage'] ?? 7), 'umfrage_mehrfach' => (string) ($_POST['umfrage_mehrfach'] ?? '')]);
        } elseif (!floodCheck('forum_thema', 'member:' . (int) $me['id'], 10, 1)) {
            $error = 'Bitte kurz warten — nur ein Thema alle 10 Sekunden.';
        } else {
            $linkCheck = linkCheckText($text, (int) $me['id'], 'forum');
            if (!$linkCheck['ok']) {
                $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
            } else {
                // v6.8: Wortfilter/Auto-Mod — Treffer im Titel oder Text.
                $wfAction = wordfilterAction($title . ' ' . $text);
                if ($wfAction === 'reject') {
                    $error = 'Dein Thema enthält ein gesperrtes Wort („' . wordfilterCheck($title . ' ' . $text) . '") — bitte anders formulieren.';
                } else {
                    $hideTopic = $wfAction === 'hide';
                    // v9.2.0: Anpinnen-Checkbox — serverseitig nur für
                    // Moderatoren/Admins, normale Mitglieder können den
                    // Wert nicht erzwingen. Ausgeblendete Themen nie pinnen.
                    $pinTopic = $isMod && !$hideTopic && ($_POST['anpinnen'] ?? '') === '1';
                    // v9.2.0: Präfix, Typ (Ankündigung nur Mod), Warteschlange.
                    $prefixId = (int) ($_POST['praefix'] ?? 0);
                    if ($prefixId > 0 && forumPrefixById($prefixId) === null) $prefixId = 0;
                    $topicType = in_array(($_POST['typ'] ?? ''), ['diskussion', 'frage', 'ankündigung'], true) ? (string) $_POST['typ'] : 'diskussion';
                    if ($topicType === 'ankündigung' && !$isMod) $topicType = 'diskussion';
                    $pendingTopic = !$hideTopic && forumNeedsApproval($me, 'topics');
                    $pdo = getPDO();
                    $extraCols = forumColumnExists('forum_topics', 'prefix_id')
                        ? ', prefix_id, topic_type, approval_status' : '';
                    $extraVals = $extraCols !== '' ? ', :prefix, :ttype, :appr' : '';
                    $insertParams = [
                        ':c' => $catId, ':m' => (int) $me['id'], ':t' => $title, ':tags' => forumNormalizeTags((string) ($_POST['tags'] ?? '')), ':s' => $hideTopic ? 'hidden' : 'open', ':pin' => $pinTopic ? 1 : 0, ':lm' => (int) $me['id'],
                    ];
                    if ($extraCols !== '') {
                        $insertParams += [':prefix' => $prefixId > 0 ? $prefixId : null, ':ttype' => $topicType, ':appr' => $pendingTopic ? 'pending' : 'approved'];
                    }
                    $pdo->prepare('INSERT INTO {forum_topics} (category_id, member_id, title, tags, status, is_pinned' . $extraCols . ', last_post_at, last_post_member_id) VALUES (:c, :m, :t, :tags, :s, :pin' . $extraVals . ', NOW(), :lm)')->execute($insertParams);
                    $topicId = (int) $pdo->lastInsertId();
                    if ($pinTopic) {
                        auditLog('anpinnen', 'Forum-Thema #' . $topicId . ' („' . $title . '") beim Erstellen angepinnt.');
                    }
                    $postApprCol = forumColumnExists('forum_posts', 'approval_status') ? ', approval_status' : '';
                    $postParams = [':t' => $topicId, ':m' => (int) $me['id'], ':c' => $text, ':s' => $hideTopic ? 'hidden' : 'visible'];
                    if ($postApprCol !== '') $postParams[':appr'] = $pendingTopic ? 'pending' : 'approved';
                    $pdo->prepare('INSERT INTO {forum_posts} (topic_id, member_id, content, status' . $postApprCol . ') VALUES (:t, :m, :c, :s' . ($postApprCol !== '' ? ', :appr' : '') . ')')->execute($postParams);
                    $startPostId = (int) $pdo->lastInsertId();
                    // v9.2.0: Optionale Umfrage im Thema.
                    if (trim((string) ($_POST['umfrage_frage'] ?? '')) !== '') {
                        forumCreatePoll($topicId, (int) $me['id'], (string) $_POST['umfrage_frage'],
                            preg_split('/\r?\n/', (string) ($_POST['umfrage_optionen'] ?? '')) ?: [],
                            ($_POST['umfrage_mehrfach'] ?? '') === '1', max(0, (int) ($_POST['umfrage_tage'] ?? 0)));
                    }
                    forumDeleteDraft((int) $me['id'], 'neu:' . $catId);
                    if (!$hideTopic && !$pendingTopic) {
                        forumNotifyMentions($text, (int) $me['id'], $topicId, $title, $startPostId);
                    }
                    // v7.3: Datei-Anhänge am Startbeitrag (max. 3, je 10 MB).
                    $attachErrors = [];
                    if (isset($_FILES['anhang'])) {
                        $attachErrors = forumStoreAttachments($_FILES['anhang'], $startPostId, $topicId, (int) $me['id']);
                    }
                    markForumTopicRead((int) $me['id'], $topicId);
                    // v7.3: Plugins — neues Forum-Thema an Discord/Telegram melden.
                    if (!$pendingTopic) pluginNotifyNewContent('forum', $title, url('forum-thema.php?id=' . $topicId));
                    // v7.4.1: Badge-Prüfung direkt nach dem neuen Thema
                    // (s. forum-thema.php — „Diskutant" +25 wurde vorher erst
                    // beim nächsten badges.php-Besuch vergeben).
                    if (!$hideTopic && !$pendingTopic && function_exists('v70CheckBadges')) {
                        v70CheckBadges((int) $me['id']);
                    }
                    if ($pendingTopic) {
                        // Autor darf sein wartendes Thema sehen (Banner erklärt Freigabe).
                        header('Location: forum-thema.php?id=' . $topicId);
                        exit;
                    } elseif ($hideTopic) {
                        $msg = 'Dein Thema enthält ein gesperrtes Wort und wurde automatisch ausgeblendet — ein Moderator prüft es (Moderation).';
                    } elseif ($attachErrors !== []) {
                        $error = 'Thema erstellt, aber Anhänge fehlerhaft: ' . implode(' ', $attachErrors);
                    } else {
                        header('Location: forum-thema.php?id=' . $topicId);
                        exit;
                    }
                }
            }
        }
    }
}
$page = max(1, (int) ($_GET['seite'] ?? 1));
$perPage = 20;
$filter = in_array(($_GET['filter'] ?? ''), ['alle', 'angepinnt', 'offen', 'geloest', 'archiviert', 'geschlossen', 'hervorgehoben', 'lesezeichen', 'fragen'], true) ? (string) $_GET['filter'] : 'alle';
$tagFilter = forumNormalizeTags((string) ($_GET['tag'] ?? ''));
// v9.2.0: Archiv-Filter nur für Admin/Mod (Archiv ist sonst unsichtbar).
if ($filter === 'archiviert' && !$isMod) $filter = 'alle';
$prefixFilter = (int) ($_GET['praefix'] ?? 0);
$total = countForumTopics($catId, $filter, $tagFilter, $me !== null ? (int) $me['id'] : 0, $me, $prefixFilter);
$topics = getForumTopics($catId, $perPage, ($page - 1) * $perPage, $me !== null ? (int) $me['id'] : 0, $filter, $tagFilter, $me, $prefixFilter);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="forum-crumbs"><a href="forum.php">Forum</a> / <?php echo e((string) $category['name']); ?></p>
    <h1><?php echo e((string) $category['name']); ?></h1>
    <?php if (trim((string) $category['description']) !== ''): ?><p class="muted"><?php echo e((string) $category['description']); ?></p><?php endif; ?>
    <p class="muted small"><?php echo $total; ?> <?php echo $total === 1 ? 'Thema' : 'Themen'; ?> · <?php echo !empty($category['public_read']) ? 'Öffentlich lesbar' : 'Nur für Mitglieder'; ?></p>
    <form method="get" action="forum-suche.php" class="filter-bar">
      <label>Forum durchsuchen
        <input type="search" name="q" maxlength="100" placeholder="Thema oder Beitrag suchen …">
      </label>
      <button class="btn btn-small" type="submit">Suchen</button>
    </form>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($canPost): ?><p><a class="btn" href="#neues-thema">＋ Neues Thema</a></p><?php endif; ?>
    <nav class="forum-filter-chips" aria-label="Themen filtern">
      <?php $filterChips = ['alle' => 'Alle', 'angepinnt' => '📌 Angepinnt', 'fragen' => '❓ Fragen', 'offen' => 'Offen', 'geloest' => '✓ Gelöst'] + ($isMod ? ['archiviert' => '🗄️ Archiviert'] : []) + ['geschlossen' => 'Geschlossen', 'hervorgehoben' => '⭐ Hervorgehoben', 'lesezeichen' => '🔖 Meine Lesezeichen']; ?>
      <?php foreach ($filterChips as $fk => $fl): ?>
      <a class="btn btn-small<?php echo $filter === $fk ? '' : ' btn-ghost'; ?>" href="forum-kategorie.php?id=<?php echo $catId; ?>&amp;filter=<?php echo $fk; ?>"><?php echo $fl; ?></a>
      <?php endforeach; ?>
      <?php foreach (forumPrefixes() as $pfx): ?>
      <a class="btn btn-small<?php echo $prefixFilter === (int) $pfx['id'] ? '' : ' btn-ghost'; ?>" href="forum-kategorie.php?id=<?php echo $catId; ?>&amp;praefix=<?php echo (int) $pfx['id']; ?>"><?php echo e((string) $pfx['name']); ?></a>
      <?php endforeach; ?>
      <?php if ($me !== null): ?>
      <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="alles_gelesen"><button class="btn btn-small btn-ghost" type="submit">✓ Alles als gelesen markieren</button></form>
      <?php endif; ?>
      <?php if ($tagFilter !== ''): ?><span class="forum-badge forum-badge-tag">#<?php echo e($tagFilter); ?></span> <a href="forum-kategorie.php?id=<?php echo $catId; ?>">Tag-Filter entfernen</a><?php endif; ?>
    </nav>
    <?php if ($topics === []): ?>
      <div class="empty-state">
        <h3>Noch keine Themen in dieser Kategorie.</h3>
        <p>Starte die erste Diskussion — klicke oben auf „Neues Thema".</p>
      </div>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($topics as $t): ?>
          <?php $unread = forumTopicIsUnread($me, $t); ?>
          <article class="card forum-topic-row<?php echo !empty($t['is_pinned']) ? ' forum-topic-pinned' : ''; ?>">
            <?php if (!empty($t['avatar_url'])): ?><img class="avatar" src="<?php echo e((string) $t['avatar_url']); ?>" alt="Avatar von <?php echo e((string) ($t['display_name'] ?? '')); ?>"><?php else: ?><span class="avatar" aria-hidden="true"><?php echo e(memberInitials(['display_name' => (string) ($t['display_name'] ?? $t['username'])])); ?></span><?php endif; ?>
            <div class="forum-topic-main">
              <h3>
                <?php if ($unread): ?><span class="forum-unread-dot" title="Ungelesen"></span><?php endif; ?>
                <a class="forum-topic-title<?php echo $unread ? ' forum-unread' : ''; ?>" href="forum-thema.php?id=<?php echo (int) $t['id']; ?>"><?php echo e((string) $t['title']); ?></a>
                <?php echo forumTopicBadgesHtml($t); ?>
              </h3>
              <p class="forum-topic-meta">von <?php echo e((string) ($t['display_name'] ?? $t['username'])); ?> · <?php echo e(formatDate((string) $t['created_at'])); ?></p>
            </div>
            <div class="forum-topic-counts">
              <strong><?php echo (int) $t['reply_count']; ?></strong> Antworten<br>
              👁️ <?php echo (int) ($t['views'] ?? 0); ?> Aufrufe<br>
              <?php if (!empty($t['last_display_name'])): ?>
                <?php if (!empty($t['last_avatar'])): ?><img class="avatar avatar-sm" src="<?php echo e((string) $t['last_avatar']); ?>" alt=""><?php endif; ?>
                <?php echo e((string) $t['last_display_name']); ?> · <?php echo !empty($t['last_post_at']) ? e(formatDate((string) $t['last_post_at'])) : ''; ?>
              <?php endif; ?>
              <?php if ($isMod): ?>
              <form method="post" action="forum-kategorie.php?id=<?php echo $catId; ?><?php echo $filter !== 'alle' ? '&amp;filter=' . e($filter) : ''; ?>" class="inline-form forum-pin-quick">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="pin_umschalten">
                <input type="hidden" name="thema_id" value="<?php echo (int) $t['id']; ?>">
                <input type="hidden" name="anpinnen" value="<?php echo !empty($t['is_pinned']) ? '0' : '1'; ?>">
                <button class="btn btn-small<?php echo !empty($t['is_pinned']) ? '' : ' btn-ghost'; ?>" type="submit" title="<?php echo !empty($t['is_pinned']) ? 'Pin entfernen' : 'Thema oben anpinnen'; ?>"><?php echo !empty($t['is_pinned']) ? '📌 Pin lösen' : '📌 Anpinnen'; ?></button>
              </form>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <?php if ($total > $perPage): ?>
        <div class="pagination">
          <?php if ($page > 1): ?><a class="btn btn-small btn-ghost" href="forum-kategorie.php?id=<?php echo $catId; ?>&amp;filter=<?php echo e($filter); ?>&amp;seite=<?php echo $page - 1; ?>">← Zurück</a><?php endif; ?>
          <span>Seite <?php echo $page; ?> von <?php echo (int) ceil($total / $perPage); ?></span>
          <?php if ($page * $perPage < $total): ?><a class="btn btn-small btn-ghost" href="forum-kategorie.php?id=<?php echo $catId; ?>&amp;filter=<?php echo e($filter); ?>&amp;seite=<?php echo $page + 1; ?>">Weiter →</a><?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($canPost): ?>
      <div class="card" id="neues-thema">
        <h2>Neues Thema</h2>
        <?php $draft = forumGetDraft((int) $me['id'], 'neu:' . $catId); $draftMeta = $draft['meta_array'] ?? []; ?>
        <form method="post" action="forum-kategorie.php?id=<?php echo $catId; ?>" enctype="multipart/form-data" class="form-block" data-forum-draft="neu:<?php echo $catId; ?>" data-draft-url="forum-kategorie.php?id=<?php echo $catId; ?>&amp;ajax=entwurf" data-mention-url="forum-kategorie.php?id=<?php echo $catId; ?>&amp;ajax=mitglieder">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="neues_thema">
          <label>Titel *
            <input type="text" name="titel" id="themaTitel" required minlength="3" maxlength="150" placeholder="Worum geht es?" value="<?php echo e((string) ($draft['title'] ?? '')); ?>">
          </label>
          <div class="forum-form-row">
            <label>Präfix
              <select name="praefix">
                <option value="0">— kein Präfix —</option>
                <?php foreach (forumPrefixes() as $pfx): ?><option value="<?php echo (int) $pfx['id']; ?>"<?php echo (int) ($draftMeta['praefix'] ?? 0) === (int) $pfx['id'] ? ' selected' : ''; ?>><?php echo e((string) $pfx['name']); ?></option><?php endforeach; ?>
              </select>
            </label>
            <label>Art
              <select name="typ">
                <option value="diskussion"<?php echo ($draftMeta['typ'] ?? '') === 'diskussion' ? ' selected' : ''; ?>>💬 Diskussion</option>
                <option value="frage"<?php echo ($draftMeta['typ'] ?? '') === 'frage' ? ' selected' : ''; ?>>❓ Frage (mit Gelöst-Markierung)</option>
                <?php if ($isMod): ?><option value="ankündigung"<?php echo ($draftMeta['typ'] ?? '') === 'ankündigung' ? ' selected' : ''; ?>>📣 Ankündigung (nur Mod/Admin)</option><?php endif; ?>
              </select>
            </label>
          </div>
          <label>Tags (optional, Komma-getrennt, max. 5)
            <input type="text" name="tags" maxlength="255" placeholder="z. B. gaming, hilfe" value="<?php echo e((string) ($draftMeta['tags'] ?? '')); ?>">
          </label>
          <?php echo forumEditorToolbarHtml('themaText'); ?>
          <label>Text * (max. 5000 Zeichen)
            <textarea name="text" id="themaText" rows="6" required minlength="3" maxlength="5000" placeholder="Schreibe hier deinen Beitrag … @Name erwähnt Mitglieder" oninput="document.getElementById('themaCounter').textContent = this.value.length + ' / 5000 Zeichen';"><?php echo e((string) ($draft['content'] ?? '')); ?></textarea>
          </label>
          <p class="muted small"><span id="themaCounter"><?php echo mb_strlen((string) ($draft['content'] ?? '')); ?> / 5000 Zeichen</span> · <span data-draft-status><?php echo $draft !== null ? 'Entwurf wiederhergestellt (Autosave an)' : 'Entwurf wird automatisch gespeichert'; ?></span></p>
          <details class="forum-poll-create">
            <summary>📊 Umfrage hinzufügen (optional)</summary>
            <label>Umfrage-Frage <input type="text" name="umfrage_frage" maxlength="200" placeholder="z. B. Welches Spiel spielen wir Freitag?" value="<?php echo e((string) ($draftMeta['umfrage_frage'] ?? '')); ?>"></label>
            <label>Antworten (eine pro Zeile, 2–10)
              <textarea name="umfrage_optionen" rows="4" placeholder="Ja&#10;Nein — oder: Ja, Nein"><?php echo e((string) ($draftMeta['umfrage_optionen'] ?? '')); ?></textarea>
            </label>
            <div class="forum-form-row">
              <label>Laufzeit Tage (0 = endlos) <input type="number" name="umfrage_tage" min="0" max="365" value="<?php echo (int) ($draftMeta['umfrage_tage'] ?? 7); ?>"></label>
              <label class="forum-pin-check"><input type="checkbox" name="umfrage_mehrfach" value="1"<?php echo ($draftMeta['umfrage_mehrfach'] ?? '') === '1' ? ' checked' : ''; ?>> Mehrfachauswahl erlauben</label>
            </div>
          </details>
          <label>Datei-Anhänge (optional, max. 3 Dateien, je max. 10 MB — Bilder, PDF, ZIP, TXT, APK)
            <input type="file" name="anhang[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.zip,.txt,.apk">
          </label>
          <?php if ($isMod): ?>
          <label class="forum-pin-check">
            <input type="checkbox" name="anpinnen" value="1">
            📌 Thema oben anpinnen <span class="muted small">(nur Moderatoren/Admins — angepinnte Themen stehen immer oben in der Kategorie)</span>
          </label>
          <?php endif; ?>
          <?php if ($isMod): ?><p class="muted small">👥 Gruppen erwähnen (nur Admin/Mod): @Mitglied, @Team, @Admin, @Moderator, @VIP, @Alle — alle Mitglieder der Gruppe bekommen eine Benachrichtigung.</p><?php endif; ?>
          <?php if ($groupConfirm !== null && !empty($groupConfirm['needs_confirm'])): ?>
          <label class="forum-pin-check forum-group-confirm"><input type="checkbox" name="gruppe_bestaetigt" value="1" required> 👥 Ja, <?php echo (int) $groupConfirm['total']; ?> Mitglieder per Gruppen-Erwähnung benachrichtigen</label>
          <?php endif; ?>
          <button class="btn" type="submit">Thema erstellen</button>
        </form>
      </div>
    <?php elseif ($me === null): ?>
      <p class="muted"><a href="login.php">Einloggen</a>, um ein Thema zu erstellen.</p>
    <?php else: ?>
      <p class="muted"><?php echo $postingBannedUntil !== null ? '⚠️ Posting-Sperre bis ' . e(formatDate($postingBannedUntil)) . '.' : 'Du darfst in dieser Kategorie keine Themen erstellen.'; ?></p>
    <?php endif; ?>
    <p><a href="forum.php">← Zum Forum</a></p>
  </div>
</section>
<input type="hidden" id="forumCsrf" value="<?php echo e(csrf_token()); ?>">
<script src="<?php echo e(asset('assets/js/forum.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
