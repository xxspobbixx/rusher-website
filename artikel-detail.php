<?php
// Artikel-Detailseite per Slug.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/link_security.php'; // v7.4: Article-JSON-LD + Description aus Inhalt.
$slug = is_string($_GET['slug'] ?? '') ? (string) $_GET['slug'] : '';
$article = $slug !== '' ? getArticleBySlug($slug) : null;
if ($article === null) {
    http_response_code(404);
    $pageTitle = 'Artikel nicht gefunden';
    $active = 'articles';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><h1>Artikel nicht gefunden.</h1><p class="muted">Dieser Artikel existiert nicht oder ist nicht sichtbar.</p><p><a href="artikel.php">← Alle Artikel</a></p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$pageTitle = $article['title'];
$pageDescription = $article['excerpt'] !== '' ? $article['excerpt'] : seoCleanText((string) $article['content']);
$seoOgType = 'article';
$seoJsonLd = seoArticleJsonLd($article);
$active = 'articles';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow"><?php echo e($article['category']); ?> · <?php echo e(formatDate($article['published_at'])); ?></p>
    <h1><?php echo e($article['title']); ?></h1>
    <?php if ($article['excerpt'] !== ''): ?><p class="lead muted"><?php echo e($article['excerpt']); ?></p><?php endif; ?>
    <div class="article-body"><?php echo nl2br(linkifyPlainText((string) $article['content'])); ?></div>
    <?php $favMember = currentMember(); ?>
    <?php if ($favMember !== null): ?>
      <form method="post" action="favoriten-toggle.php" class="inline-form">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="item_type" value="artikel">
        <input type="hidden" name="item_id" value="<?php echo (int) $article['id']; ?>">
        <input type="hidden" name="return" value="artikel-detail.php?slug=<?php echo e($article['slug']); ?>">
        <button type="submit" class="fav-btn<?php echo isFavorite((int) $favMember['id'], 'artikel', (int) $article['id']) ? ' fav-active' : ''; ?>">♥ <?php echo isFavorite((int) $favMember['id'], 'artikel', (int) $article['id']) ? 'Gemerkt' : 'Merken'; ?></button>
      </form>
    <?php endif; ?>
    <p><a href="artikel.php">← Alle Artikel</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
