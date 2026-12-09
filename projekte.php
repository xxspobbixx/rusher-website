<?php
// Projekte-Seite mit Kategorie-Filter (JS).
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Projekte & Code';
$active = 'projects';
$selected = $_GET['cat'] ?? '';
$selected = is_string($selected) ? $selected : '';
$projects = getProjects($selected !== '' ? $selected : null);
$categories = getProjectCategories();
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Projekte &amp; Code</p>
    <h1>Webseiten, Tools und Experimente.</h1>
    <p class="muted">Alles aus meiner Entwickler-Ecke — filterbar nach Kategorie.</p>
    <div class="filter-bar" id="filterBar">
      <button class="filter-btn<?php echo $selected === '' ? ' active' : ''; ?>" data-cat="">Alle</button>
      <?php foreach ($categories as $cat): ?>
        <button class="filter-btn<?php echo $selected === $cat ? ' active' : ''; ?>" data-cat="<?php echo e($cat); ?>"><?php echo e($cat); ?></button>
      <?php endforeach; ?>
    </div>
    <?php if ($projects === []): ?>
      <p class="muted">Keine Projekte in dieser Kategorie gefunden.</p>
    <?php else: ?>
      <div class="cards" id="projectGrid">
        <?php foreach ($projects as $p): ?>
          <article class="card project-card" data-category="<?php echo e($p['category']); ?>">
            <p class="eyebrow"><?php echo e($p['category']); ?></p>
            <h3><?php echo e($p['title']); ?></h3>
            <p><?php echo e($p['description']); ?></p>
            <?php if (!empty($p['tags'])): ?><p class="tags"><?php echo e($p['tags']); ?></p><?php endif; ?>
            <?php if (!empty($p['url'])): ?><a href="<?php echo e($p['url']); ?>" target="_blank" rel="noopener">Ansehen ↗</a><?php endif; ?>
            <?php $favMember = currentMember(); ?>
            <?php if ($favMember !== null): ?>
              <form method="post" action="favoriten-toggle.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="item_type" value="projekt">
                <input type="hidden" name="item_id" value="<?php echo (int) $p['id']; ?>">
                <input type="hidden" name="return" value="projekte.php">
                <button type="submit" class="fav-btn<?php echo isFavorite((int) $favMember['id'], 'projekt', (int) $p['id']) ? ' fav-active' : ''; ?>" title="Merken / Entmerken" aria-label="Projekt merken">♥ <?php echo isFavorite((int) $favMember['id'], 'projekt', (int) $p['id']) ? 'Gemerkt' : 'Merken'; ?></button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
