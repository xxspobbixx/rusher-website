<?php
// News-Seite: eigene Beiträge aus der DB + Meldungen aus RSS-/Atom-Feeds (30-Min-Cache).
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'News';
$active = 'news';
$posts = getNewsPosts(20);
$feeds = getRssFeeds();
$feedItems = [];
$feedFailed = false;
foreach ($feeds as $feed) {
    $items = fetchFeedItems($feed, 5);
    if ($items === []) {
        $feedFailed = true;
    }
    $feedItems = array_merge($feedItems, $items);
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Stay curious</p>
    <h1>Was gibt’s Neues?</h1>
    <h2>Eigene News</h2>
    <?php if ($posts === []): ?>
      <p class="muted">Noch keine News-Beiträge vorhanden.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($posts as $n): ?>
          <li>
            <strong><?php echo e($n['title']); ?></strong>
            <span class="muted small"><?php echo e(formatDate($n['published_at'])); ?></span>
            <p><?php echo e($n['excerpt']); ?></p>
            <?php if (!empty($n['content'])): ?><p><?php echo nl2br(linkifyPlainText((string) $n['content'])); ?></p><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>News aus RSS-Feeds</h2>
    <?php if ($feeds === []): ?>
      <p class="muted">Keine RSS-Feeds eingerichtet. Im Admin-Panel unter „Feeds“ kannst du Feeds hinzufügen.</p>
    <?php elseif ($feedItems === []): ?>
      <p class="muted">Aktuell konnten keine Feed-Meldungen geladen werden. Bitte später erneut versuchen.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($feedItems as $item): ?>
          <li>
            <strong><a href="<?php echo e($item['link']); ?>" target="_blank" rel="noopener"><?php echo e($item['title']); ?></a></strong>
            <span class="muted small"><?php echo e($item['source']); ?><?php echo $item['date'] !== '' ? ' · ' . e(formatDate($item['date'])) : ''; ?></span>
            <?php if ($item['excerpt'] !== ''): ?><p><?php echo e($item['excerpt']); ?></p><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($feedFailed && $feedItems !== []): ?>
      <p class="muted small">Hinweis: Mindestens ein Feed war gerade nicht erreichbar.</p>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
