<?php
// v6.7: Forum-Kategorie — Themenliste (angeheftet zuerst) + neues Thema.
// Lesen: Gäste nur bei public_read, sonst Login. Schreiben: nur
// Mitglieder mit forum_post (Flood-Schutz 1/10 s, Link-Sicherheit).
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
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
    requireMemberLogin('Bitte einloggen, um diese Forum-Kategorie zu sehen.');
}
$pageCss = ['assets/css/forum.css'];
$pageTitle = (string) $category['name'] . ' · Forum';
$active = 'forum';
$msg = '';
$error = '';
$canPost = forumCanPost($me);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'neues_thema') {
    csrf_check();
    if ($me === null) {
        $error = 'Bitte einloggen, um ein Thema zu erstellen.';
    } elseif (!$canPost) {
        $error = memberCanError($me, 'forum_post');
    } else {
        $title = trim($_POST['titel'] ?? '');
        $text = trim($_POST['text'] ?? '');
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $error = 'Der Titel braucht 3–150 Zeichen.';
        } elseif (mb_strlen($text) < 3 || mb_strlen($text) > 5000) {
            $error = 'Der Text braucht 3–5000 Zeichen.';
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
                    $pdo = getPDO();
                    $pdo->prepare('INSERT INTO {forum_topics} (category_id, member_id, title, tags, status, last_post_at, last_post_member_id) VALUES (:c, :m, :t, :tags, :s, NOW(), :lm)')->execute([
                        ':c' => $catId, ':m' => (int) $me['id'], ':t' => $title, ':tags' => forumNormalizeTags((string) ($_POST['tags'] ?? '')), ':s' => $hideTopic ? 'hidden' : 'open', ':lm' => (int) $me['id'],
                    ]);
                    $topicId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO {forum_posts} (topic_id, member_id, content, status) VALUES (:t, :m, :c, :s)')->execute([
                        ':t' => $topicId, ':m' => (int) $me['id'], ':c' => $text, ':s' => $hideTopic ? 'hidden' : 'visible',
                    ]);
                    $startPostId = (int) $pdo->lastInsertId();
                    // v7.3: Datei-Anhänge am Startbeitrag (max. 3, je 10 MB).
                    $attachErrors = [];
                    if (isset($_FILES['anhang'])) {
                        $attachErrors = forumStoreAttachments($_FILES['anhang'], $startPostId, $topicId, (int) $me['id']);
                    }
                    markForumTopicRead((int) $me['id'], $topicId);
                    // v7.3: Plugins — neues Forum-Thema an Discord/Telegram melden.
                    pluginNotifyNewContent('forum', $title, url('forum-thema.php?id=' . $topicId));
                    // v7.4.1: Badge-Prüfung direkt nach dem neuen Thema
                    // (s. forum-thema.php — „Diskutant" +25 wurde vorher erst
                    // beim nächsten badges.php-Besuch vergeben).
                    if (!$hideTopic && function_exists('v70CheckBadges')) {
                        v70CheckBadges((int) $me['id']);
                    }
                    if ($hideTopic) {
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
$filter = in_array(($_GET['filter'] ?? ''), ['alle', 'offen', 'geloest', 'archiviert', 'geschlossen', 'hervorgehoben', 'lesezeichen'], true) ? (string) $_GET['filter'] : 'alle';
$tagFilter = forumNormalizeTags((string) ($_GET['tag'] ?? ''));
$total = countForumTopics($catId, $filter, $tagFilter, $me !== null ? (int) $me['id'] : 0);
$topics = getForumTopics($catId, $perPage, ($page - 1) * $perPage, $me !== null ? (int) $me['id'] : 0, $filter, $tagFilter);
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
      <?php foreach (['alle' => 'Alle', 'offen' => 'Offen', 'geloest' => '✓ Gelöst', 'archiviert' => '🗄️ Archiviert', 'geschlossen' => 'Geschlossen', 'hervorgehoben' => '⭐ Hervorgehoben', 'lesezeichen' => '🔖 Meine Lesezeichen'] as $fk => $fl): ?>
      <a class="btn btn-small<?php echo $filter === $fk ? '' : ' btn-ghost'; ?>" href="forum-kategorie.php?id=<?php echo $catId; ?>&amp;filter=<?php echo $fk; ?>"><?php echo $fl; ?></a>
      <?php endforeach; ?>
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
          <article class="card forum-topic-row">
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
        <form method="post" action="forum-kategorie.php?id=<?php echo $catId; ?>" enctype="multipart/form-data" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="neues_thema">
          <label>Titel *
            <input type="text" name="titel" required minlength="3" maxlength="150" placeholder="Worum geht es?">
          </label>
          <label>Tags (optional, Komma-getrennt, max. 5)
            <input type="text" name="tags" maxlength="255" placeholder="z. B. gaming, hilfe">
          </label>
          <label>Text * (max. 5000 Zeichen)
            <textarea name="text" rows="6" required minlength="3" maxlength="5000" placeholder="Schreibe hier deinen Beitrag …" oninput="document.getElementById('themaCounter').textContent = this.value.length + ' / 5000 Zeichen';"></textarea>
          </label>
          <p class="muted small" id="themaCounter">0 / 5000 Zeichen</p>
          <label>Datei-Anhänge (optional, max. 3 Dateien, je max. 10 MB — Bilder, PDF, ZIP, TXT, APK)
            <input type="file" name="anhang[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.zip,.txt,.apk">
          </label>
          <button class="btn" type="submit">Thema erstellen</button>
        </form>
      </div>
    <?php elseif ($me === null): ?>
      <p class="muted"><a href="login.php">Einloggen</a>, um ein Thema zu erstellen.</p>
    <?php else: ?>
      <p class="muted"><?php echo e(memberCanError($me, 'forum_post')); ?></p>
    <?php endif; ?>
    <p><a href="forum.php">← Zum Forum</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
