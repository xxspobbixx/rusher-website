<?php
// Squad / Team-Seite.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$squadLoggedIn = isMemberLoggedIn();
if (!$squadLoggedIn && !isAreaPublic('squad_public')) {
    requireMemberLogin('Bitte einloggen, um den Squad zu sehen.');
}
$pageTitle = 'Squad';
$active = 'squad';
$members = getSquadMembers();
// v6.5: Community-Squads (eigene Squads der Mitglieder, Detailseiten).
$communitySquads = [];
try {
    $communitySquads = getPDO()->query('SELECT s.*, m.username AS leader_username, m.display_name AS leader_display,'
        . ' (SELECT COUNT(*) FROM {squad_memberships} sm WHERE sm.squad_id = s.id) AS member_count'
        . ' FROM {squads} s JOIN {members} m ON m.id = s.created_by ORDER BY s.created_at DESC, s.id DESC LIMIT 12')->fetchAll();
} catch (Throwable $ex) {
    $communitySquads = [];
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Squad · Team</p>
    <h1>Mit wem ich zocke und baue.</h1>
    <p class="muted">Die Leute aus meiner Community und meinem Team.</p>
    <?php if ($squadLoggedIn): ?>
      <h2>Community-Squads</h2>
      <?php if ($communitySquads === []): ?>
        <p class="muted">Noch keine Community-Squads — <a href="squads.php">leg den ersten an!</a></p>
      <?php else: ?>
        <div class="cards">
          <?php foreach ($communitySquads as $sq): ?>
            <article class="card">
              <p class="eyebrow"><?php echo $sq['game'] !== '' ? e($sq['game']) : 'Community-Squad'; ?> · <?php echo (int) $sq['member_count']; ?> Mitglieder</p>
              <h3><a href="squad-detail.php?id=<?php echo (int) $sq['id']; ?>"><?php echo e($sq['name']); ?></a></h3>
              <p class="muted small">Geleitet von <?php echo e($sq['leader_display']); ?></p>
              <a href="squad-detail.php?id=<?php echo (int) $sq['id']; ?>">Squad ansehen →</a>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <p><a class="btn" href="squads.php">Alle Squads ansehen →</a></p>
    <?php endif; ?>
    <h2>Team</h2>
    <?php if ($members === []): ?>
      <p class="muted">Noch keine Squad-Mitglieder eingetragen.</p>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($members as $m): ?>
          <article class="card">
            <div class="card-icon">♥</div>
            <h3><?php echo e($m['name']); ?></h3>
            <p class="eyebrow"><?php echo e($m['role']); ?><?php echo $m['game'] !== '' ? ' · ' . e($m['game']) : ''; ?></p>
            <p><?php echo e($m['description']); ?></p>
            <?php if ($squadLoggedIn && !empty($m['url'])): ?><a href="<?php echo e($m['url']); ?>" target="_blank" rel="noopener">Profil ↗</a><?php elseif (!$squadLoggedIn): ?><span class="muted small">Links nur für Mitglieder — <a href="login.php">einloggen</a>.</span><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
