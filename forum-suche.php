<?php
// v6.7: Forum-Suche — nur für eingeloggte Mitglieder (Forum ist ein
// Mitglieder-Bereich; öffentliche Kategorien sind für Gäste über die
// normale Suche nicht durchsuchbar, damit keine Mitglieder-Inhalte
// nach außen dringen).
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
requireMemberLogin('Bitte einloggen, um das Forum zu durchsuchen.');
$me = currentMember();
$pageTitle = 'Forum durchsuchen';
$active = 'forum';
$q = is_string($_GET['q'] ?? '') ? trim((string) ($_GET['q'] ?? '')) : '';
$results = $q !== '' ? searchForum($q, $me) : [];
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow"><a href="forum.php">Forum</a> · Suche</p>
    <h1>Forum durchsuchen</h1>
    <form class="form-block" action="forum-suche.php" method="get" role="search">
      <label>Suchbegriff
        <input type="search" name="q" value="<?php echo e($q); ?>" required>
      </label>
      <button class="btn" type="submit">Suchen</button>
    </form>
    <?php if ($q === ''): ?>
      <p class="muted">Durchsucht werden Titel und Beiträge aller Kategorien, die du lesen darfst.</p>
    <?php elseif ($results === []): ?>
      <p class="muted">Keine Treffer für „<?php echo e($q); ?>" im Forum gefunden.</p>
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
    <p><a href="forum.php">← Zum Forum</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
