<?php
// v4: Suche über Projekte, Artikel und FAQ — NUR öffentliche Inhalte.
// Mitglieder werden für Gäste (und überhaupt) NICHT durchsucht (Privatsphäre).
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/forum.php';
$pageTitle = 'Suche';
$active = '';
$q = is_string($_GET['q'] ?? '') ? trim((string) ($_GET['q'] ?? '')) : '';
$searchMember = currentMember();
$results = $q !== '' ? searchAll($q) : [];
if ($q !== '' && $searchMember !== null) {
    // v6.7: Forum-Ergebnisse nur für Mitglieder (Forum ist ein Mitglieder-Bereich).
    $results = array_merge($results, searchForum($q, $searchMember));
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Suche</p>
    <h1>Suchergebnisse</h1>
    <form class="form-block" action="suche.php" method="get" role="search">
      <label>Suchbegriff
        <input type="search" name="q" value="<?php echo e($q); ?>" required>
      </label>
      <button class="btn" type="submit">Suchen</button>
    </form>
    <?php if ($q === ''): ?>
      <p class="muted">Gib oben einen Suchbegriff ein — durchsucht werden Projekte, Artikel und FAQ<?php echo isMemberLoggedIn() ? ' sowie das Forum' : ''; ?>. Mitglieder sind nicht Teil der Suche.</p>
    <?php elseif ($results === []): ?>
      <p class="muted">Keine Treffer für „<?php echo e($q); ?>“ gefunden.</p>
    <?php else: ?>
      <p class="muted"><?php echo count($results); ?> Treffer für „<?php echo e($q); ?>“:</p>
      <ul class="news-list">
        <?php foreach ($results as $r): ?>
          <li>
            <span class="eyebrow"><?php echo e($r['type']); ?></span><br>
            <strong><a href="<?php echo e($r['url']); ?>"><?php echo e($r['title']); ?></a></strong>
            <p><?php echo e(mb_strlen((string) $r['text']) > 180 ? mb_substr((string) $r['text'], 0, 177) . '…' : (string) $r['text']); ?></p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
