<?php
// v6.7: Forum-Übersicht — Kategorien mit Themen-/Beitrags-Zähler und
// ungelesenen Themen (je Mitglied). Gäste sehen nur Kategorien, die der
// Admin als öffentlich lesbar markiert hat; alle anderen Kategorien
// brauchen einen Login. Die Wall bleibt daneben wie sie ist.
declare(strict_types=1);
require_once __DIR__ . '/includes/forum.php';
$me = currentMember();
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
    <p class="eyebrow">Community · Forum</p>
    <h1>Forum</h1>
    <p class="muted">Diskussionen abseits der Wall — Themen, Fragen und Austausch. <?php if ($me !== null && $unreadTotal > 0): ?>Du hast <strong><?php echo $unreadTotal; ?> ungelesene <?php echo $unreadTotal === 1 ? 'Thema' : 'Themen'; ?></strong> (● markiert).<?php endif; ?></p>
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
      <div class="table-scroll"><table class="forum-table">
        <thead><tr><th>Kategorie</th><th>Themen</th><th>Beiträge</th><th>Lesbar für</th></tr></thead>
        <tbody>
        <?php foreach ($visible as $c): ?>
          <tr>
            <td>
              <a class="forum-topic-title" href="forum-kategorie.php?id=<?php echo (int) $c['id']; ?>"><?php echo e($c['name']); ?></a>
              <?php if (trim((string) $c['description']) !== ''): ?><br><span class="forum-meta"><?php echo e((string) $c['description']); ?></span><?php endif; ?>
            </td>
            <td><?php echo (int) $c['topics']; ?></td>
            <td><?php echo (int) $c['posts']; ?></td>
            <td class="forum-meta"><?php echo !empty($c['public_read']) ? 'Alle (öffentlich)' : 'Nur Mitglieder'; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="muted small" style="margin-top:12px"><a href="forum-suche.php">Forum durchsuchen →</a></p>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
