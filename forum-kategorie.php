<?php
// v6.7: Forum-Kategorie — Themenliste (angeheftet zuerst) + neues Thema.
// Lesen: Gäste nur bei public_read, sonst Login. Schreiben: nur
// Mitglieder mit forum_post (Flood-Schutz 1/10 s, Link-Sicherheit).
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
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
                    $pdo->prepare('INSERT INTO {forum_topics} (category_id, member_id, title, status, last_post_at, last_post_member_id) VALUES (:c, :m, :t, :s, NOW(), :lm)')->execute([
                        ':c' => $catId, ':m' => (int) $me['id'], ':t' => $title, ':s' => $hideTopic ? 'hidden' : 'open', ':lm' => (int) $me['id'],
                    ]);
                    $topicId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO {forum_posts} (topic_id, member_id, content, status) VALUES (:t, :m, :c, :s)')->execute([
                        ':t' => $topicId, ':m' => (int) $me['id'], ':c' => $text, ':s' => $hideTopic ? 'hidden' : 'visible',
                    ]);
                    markForumTopicRead((int) $me['id'], $topicId);
                    if ($hideTopic) {
                        $msg = 'Dein Thema enthält ein gesperrtes Wort und wurde automatisch ausgeblendet — ein Moderator prüft es (Moderation).';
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
$total = countForumTopics($catId);
$topics = getForumTopics($catId, $perPage, ($page - 1) * $perPage, $me !== null ? (int) $me['id'] : 0);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow"><a href="forum.php">Forum</a> · Kategorie</p>
    <h1><?php echo e((string) $category['name']); ?></h1>
    <?php if (trim((string) $category['description']) !== ''): ?><p class="muted"><?php echo e((string) $category['description']); ?></p><?php endif; ?>
    <p class="muted small"><?php echo $total; ?> <?php echo $total === 1 ? 'Thema' : 'Themen'; ?> · <?php echo !empty($category['public_read']) ? 'Öffentlich lesbar' : 'Nur für Mitglieder'; ?></p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($topics === []): ?>
      <p class="muted">Noch keine Themen in dieser Kategorie.</p>
    <?php else: ?>
      <div class="table-scroll"><table class="forum-table">
        <thead><tr><th>Thema</th><th>Antworten</th><th>Letzter Beitrag</th><th>Erstellt von</th></tr></thead>
        <tbody>
        <?php foreach ($topics as $t): ?>
          <?php $unread = forumTopicIsUnread($me, $t); ?>
          <tr>
            <td>
              <?php if ($unread): ?><span class="forum-unread-dot" title="Ungelesen"></span><?php endif; ?>
              <a class="forum-topic-title<?php echo $unread ? ' forum-unread' : ''; ?>" href="forum-thema.php?id=<?php echo (int) $t['id']; ?>"><?php echo e((string) $t['title']); ?></a>
              <?php if (!empty($t['is_pinned'])): ?><span class="forum-badge forum-badge-pinned">ANGEHEFTET</span><?php endif; ?>
              <?php if ((string) $t['status'] === 'closed'): ?><span class="forum-badge forum-badge-closed">GESCHLOSSEN</span><?php endif; ?>
              <br><span class="forum-meta"><?php echo e(formatDate((string) $t['created_at'])); ?></span>
            </td>
            <td><?php echo (int) $t['reply_count']; ?></td>
            <td class="forum-meta"><?php echo !empty($t['last_post_at']) ? e(formatDate((string) $t['last_post_at'])) : '—'; ?><?php if (!empty($t['last_display_name'])): ?><br>von <?php echo e((string) $t['last_display_name']); ?><?php endif; ?></td>
            <td><?php echo e((string) ($t['display_name'] ?? $t['username'])); ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if ($total > $perPage): ?>
        <div class="pagination">
          <?php if ($page > 1): ?><a class="btn btn-small btn-ghost" href="forum-kategorie.php?id=<?php echo $catId; ?>&amp;seite=<?php echo $page - 1; ?>">← Zurück</a><?php endif; ?>
          <span>Seite <?php echo $page; ?> von <?php echo (int) ceil($total / $perPage); ?></span>
          <?php if ($page * $perPage < $total): ?><a class="btn btn-small btn-ghost" href="forum-kategorie.php?id=<?php echo $catId; ?>&amp;seite=<?php echo $page + 1; ?>">Weiter →</a><?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($canPost): ?>
      <h2>Neues Thema</h2>
      <form method="post" action="forum-kategorie.php?id=<?php echo $catId; ?>" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="neues_thema">
        <label>Titel *
          <input type="text" name="titel" required minlength="3" maxlength="150" placeholder="Worum geht es?">
        </label>
        <label>Text * (max. 5000 Zeichen)
          <textarea name="text" rows="6" required minlength="3" maxlength="5000" placeholder="Schreibe hier deinen Beitrag …"></textarea>
        </label>
        <button class="btn" type="submit">Thema erstellen</button>
      </form>
    <?php elseif ($me === null): ?>
      <p class="muted"><a href="login.php">Einloggen</a>, um ein Thema zu erstellen.</p>
    <?php else: ?>
      <p class="muted"><?php echo e(memberCanError($me, 'forum_post')); ?></p>
    <?php endif; ?>
    <p><a href="forum.php">← Zum Forum</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
