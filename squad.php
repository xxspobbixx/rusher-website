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
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Squad · Team</p>
    <h1>Mit wem ich zocke und baue.</h1>
    <p class="muted">Die Leute aus meiner Community und meinem Team.</p>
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
