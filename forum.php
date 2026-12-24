<?php
// v6.7: Forum-Übersicht — Kategorien mit Themen-/Beitrags-Zähler und
// ungelesenen Themen (je Mitglied). Gäste sehen nur Kategorien, die der
// Admin als öffentlich lesbar markiert hat; alle anderen Kategorien
// brauchen einen Login. Die Wall bleibt daneben wie sie ist.
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
$me = currentMember();
$pageCss = ['assets/css/forum.css'];
$pageTitle = 'Forum';
$active = 'forum';
$categories = getForumCategories();
$visible = [];
foreach ($categories as $c) {
    if (forumCanReadCategory($me, $c)) {
        $visible[] = $c;
    }
}
$unreadTotal = $me !== null ? countForumUnread((int) $me['id']) : 0;
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="forum-crumbs">Forum</p>
    <h1>Forum</h1>
    <p class="muted">Diskussionen abseits der Wall — Themen, Fragen und Austausch. <?php if ($me !== null && $unreadTotal > 0): ?>Du hast <span style="font-weight:700"><?php echo $unreadTotal; ?> ungelesene <?php echo $unreadTotal === 1 ? 'Thema' : 'Themen'; ?></span> (● markiert).<?php endif; ?></p>
    <form method="get" action="forum-suche.php" class="filter-bar">
      <label>Forum durchsuchen
        <input type="search" name="q" maxlength="100" placeholder="Thema, Beitrag oder Tag suchen …">
      </label>
      <label>Filter
        <select name="filter">
          <option value="">Alle</option><option value="offen">Offen</option>
          <option value="geloest">Gelöst</option><option value="archiviert">Archiviert</option>
        </select>
      </label>
      <button class="btn btn-small" type="submit">Suchen</button>
    </form>
    <?php $featuredTopics = forumFeaturedTopics($me); if ($featuredTopics !== []): ?>
      <h2>⭐ Hervorgehobene Themen</h2>
      <div class="cards">
      <?php foreach ($featuredTopics as $ft): ?>
        <article class="card forum-topic-row">
          <div class="forum-topic-main">
            <h3><a href="forum-thema.php?id=<?php echo (int) $ft['id']; ?>"><?php echo e((string) $ft['title']); ?></a><?php echo forumTopicBadgesHtml($ft); ?></h3>
            <p class="forum-topic-meta"><?php echo e((string) $ft['category_name']); ?> · von <?php echo e((string) $ft['display_name']); ?> · <?php echo (int) $ft['reply_count']; ?> Antworten</p>
          </div>
        </article>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($me === null): ?>
      <p class="alert">Einige Kategorien sind nur für Mitglieder sichtbar — <a href="login.php">einloggen</a> oder <a href="registrieren.php">registrieren</a>, um das ganze Forum zu sehen.</p>
    <?php endif; ?>
    <?php if ($visible === []): ?>
      <div class="empty-state">
        <h3>Noch keine Kategorien vorhanden.</h3>
        <p>Das Forum ist noch leer — hier entstehen bald die ersten Diskussionen.</p>
        <?php if (isPanelAdmin()): ?><p><a class="btn" href="admin/forum.php">Erste Kategorie erstellen →</a></p>
        <?php elseif ($me === null): ?><p><a class="btn" href="login.php">Einloggen</a></p>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($visible as $c): ?>
          <article class="card forum-cat-card">
            <span class="forum-cat-icon" aria-hidden="true"><?php echo e((string) ($c['icon'] ?? '💬') !== '' ? (string) ($c['icon'] ?? '💬') : '💬'); ?></span>
            <div class="forum-cat-main">
              <h2><a href="forum-kategorie.php?id=<?php echo (int) $c['id']; ?>"><?php echo e((string) $c['name']); ?></a></h2>
              <?php if (trim((string) $c['description']) !== ''): ?><p class="muted"><?php echo e((string) $c['description']); ?></p><?php endif; ?>
              <?php if ($me !== null): $catUnread = forumCategoryUnread($me, (int) $c['id']); if ($catUnread > 0): ?><p><span class="forum-cat-unread"><?php echo $catUnread; ?> ungelesen</span></p><?php endif; endif; ?>
              <p class="forum-cat-meta"><?php echo (int) $c['topics']; ?> <?php echo (int) $c['topics'] === 1 ? 'Thema' : 'Themen'; ?> · <?php echo (int) $c['posts']; ?> Beiträge · <?php echo !empty($c['public_read']) ? 'Öffentlich lesbar' : 'Nur für Mitglieder'; ?></p>
            </div>
            <div class="forum-cat-last">
              <?php if (!empty($c['last_title'])): ?>
                <strong>Letzter Beitrag</strong><br>
                <a href="forum-thema.php?id=<?php echo (int) ($c['last_topic_id'] ?? 0); ?>"><?php echo e((string) $c['last_title']); ?></a><br>
                <?php echo e((string) ($c['last_author'] ?? '')); ?> · <?php echo !empty($c['last_at']) ? e(formatDate((string) $c['last_at'])) : ''; ?>
              <?php else: ?>
                <span class="muted">Noch keine Beiträge.</span>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="muted small" style="margin-top:12px"><a href="forum-suche.php">Forum durchsuchen →</a></p>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
