<?php
// Artikel-Liste mit Kategorie-Filter.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Artikel';
$active = 'articles';
$selected = is_string($_GET['cat'] ?? '') ? (string) ($_GET['cat'] ?? '') : '';
$articles = getArticles(20, $selected !== '' ? $selected : null);
$categories = getArticleCategories();
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Artikel · Blog</p>
    <h1>Gedanken, Tutorials und Updates.</h1>
    <p class="muted">Artikel aus meiner Entwickler- und Gaming-Ecke — alle aus der Datenbank.</p>
    <div class="filter-bar" id="filterBar">
      <a class="filter-btn<?php echo $selected === '' ? ' active' : ''; ?>" href="artikel.php">Alle</a>
      <?php foreach ($categories as $cat): ?>
        <a class="filter-btn<?php echo $selected === $cat ? ' active' : ''; ?>" href="artikel.php?cat=<?php echo urlencode($cat); ?>"><?php echo e($cat); ?></a>
      <?php endforeach; ?>
    </div>
    <?php if ($articles === []): ?>
      <p class="muted">Noch keine Artikel in dieser Kategorie.</p>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($articles as $a): ?>
          <article class="card">
            <p class="eyebrow"><?php echo e($a['category']); ?> · <?php echo e(formatDate($a['published_at'])); ?></p>
            <h3><?php echo e($a['title']); ?></h3>
            <p><?php echo e($a['excerpt']); ?></p>
            <a href="artikel-detail.php?slug=<?php echo e($a['slug']); ?>">Lesen ↗</a>
            <?php $favMember = currentMember(); ?>
            <?php if ($favMember !== null): ?>
              <form method="post" action="favoriten-toggle.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="item_type" value="artikel">
                <input type="hidden" name="item_id" value="<?php echo (int) $a['id']; ?>">
                <input type="hidden" name="return" value="artikel.php">
                <button type="submit" class="fav-btn<?php echo isFavorite((int) $favMember['id'], 'artikel', (int) $a['id']) ? ' fav-active' : ''; ?>" title="Merken / Entmerken" aria-label="Artikel merken">♥ <?php echo isFavorite((int) $favMember['id'], 'artikel', (int) $a['id']) ? 'Gemerkt' : 'Merken'; ?></button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
