<?php
// v6.7: Forum-Suche — nur für eingeloggte Mitglieder (Forum ist ein
// Mitglieder-Bereich; öffentliche Kategorien sind für Gäste über die
// normale Suche nicht durchsuchbar, damit keine Mitglieder-Inhalte
// nach außen dringen).
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
require_once __DIR__ . '/includes/forum_theme.php'; $bodyClass=forumThemeBodyClass();
requireMemberLogin('Bitte einloggen, um das Forum zu durchsuchen.');
$me = currentMember();
$pageCss = forumThemeCss();
$pageTitle = 'Forum durchsuchen';
$active = 'forum';
$q = is_string($_GET['q'] ?? '') ? trim((string) ($_GET['q'] ?? '')) : '';
$filter = in_array(($_GET['filter'] ?? ''), ['offen', 'geloest', 'archiviert'], true) ? (string) $_GET['filter'] : '';
$tag = forumNormalizeTags((string) ($_GET['tag'] ?? ''));
$catFilter = (int) ($_GET['kategorie'] ?? 0);
// v9.2.0: Archiv-Suche nur für Admin/Mod.
if ($filter === 'archiviert' && !forumCanSeeArchived($me)) $filter = '';
$results = ($q !== '' || $filter !== '' || $tag !== '' || $catFilter > 0)
    ? searchForum($q, $me, ['offen' => $filter === 'offen', 'geloest' => $filter === 'geloest',
        'archiviert' => $filter === 'archiviert', 'tag' => $tag, 'kategorie' => $catFilter])
    : [];
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow"><a href="forum.php">Forum</a> · Suche</p>
    <h1>Forum durchsuchen</h1>
    <form class="form-block" action="forum-suche.php" method="get" role="search">
      <label>Suchbegriff
        <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Titel oder Beitrag …">
      </label>
      <label>Filter
        <select name="filter">
          <option value=""<?php echo $filter === '' ? ' selected' : ''; ?>>Alle</option>
          <option value="offen"<?php echo $filter === 'offen' ? ' selected' : ''; ?>>Offen</option>
          <option value="geloest"<?php echo $filter === 'geloest' ? ' selected' : ''; ?>>✓ Gelöst</option>
          <?php if (forumCanSeeArchived($me)): ?><option value="archiviert"<?php echo $filter === 'archiviert' ? ' selected' : ''; ?>>🗄️ Archiviert (nur Admin/Mod)</option><?php endif; ?>
        </select>
      </label>
      <label>Tag <input type="text" name="tag" value="<?php echo e($tag); ?>" placeholder="z. B. gaming"></label>
      <label>Kategorie
        <select name="kategorie">
          <option value="0">Alle Kategorien</option>
          <?php foreach (getForumCategories($me) as $fc): if (!forumCanReadCategory($me, $fc)) continue; ?>
          <option value="<?php echo (int) $fc['id']; ?>"<?php echo $catFilter === (int) $fc['id'] ? ' selected' : ''; ?>><?php echo e((string) $fc['name']); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="btn" type="submit">Suchen</button>
    </form>
    <?php if ($q === '' && $filter === '' && $tag === '' && $catFilter === 0): ?>
      <p class="muted">Durchsucht werden Titel, Beiträge und Tags aller Kategorien, die du lesen darfst. Filter gehen auch ohne Suchbegriff.</p>
    <?php elseif ($results === []): ?>
      <p class="muted">Keine Treffer im Forum gefunden.</p>
    <?php else: ?>
      <p class="muted"><?php echo count($results); ?> Treffer:</p>
      <ul class="news-list">
        <?php foreach ($results as $r): ?>
          <li>
            <span class="eyebrow"><?php echo e($r['type']); ?></span><br>
            <strong><a href="<?php echo e($r['url']); ?>"><?php echo e($r['title']); ?></a></strong>
            <?php echo forumTopicBadgesHtml(['is_featured' => !empty($r['featured']), 'is_solved' => !empty($r['solved']), 'is_archived' => !empty($r['archived']), 'tags' => (string) ($r['tags'] ?? '')]); ?>
            <span class="muted small"><?php echo e((string) ($r['category_name'] ?? '')); ?></span>
            <p><?php echo e(mb_strlen((string) $r['text']) > 180 ? mb_substr((string) $r['text'], 0, 177) . '…' : (string) $r['text']); ?></p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p><a href="forum.php">← Zum Forum</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
