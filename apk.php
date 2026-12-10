<?php
// v7.3: APK-Downloads — nur für Mitglieder (Gäste sehen nichts).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/apk.php';
requireMemberLogin();
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'APK-Downloads';
$active = 'community';
$apks = apkListApproved();
$own = apkListOwn((int) $me['id']);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>APK-Downloads</h1>
    <p class="muted">Apps und APK-Dateien aus der Community — mit Beschreibung, Version und Download-Zähler. Jede APK wird vor der Freigabe von der Moderation geprüft.</p>
    <p><a class="btn" href="apk-hochladen.php">⬆️ Eigene APK hochladen</a></p>
    <?php if ($apks === []): ?>
      <div class="empty-state"><p>Noch keine APKs freigegeben — lade die erste hoch!</p></div>
    <?php else: ?>
      <div class="apk-grid">
        <?php foreach ($apks as $a): ?>
          <article class="card apk-card">
            <?php if (!empty($a['icon_path'])): ?><img class="apk-icon" src="<?php echo e((string) $a['icon_path']); ?>" alt="Icon von <?php echo e((string) $a['name']); ?>"><?php endif; ?>
            <h3><?php echo e((string) $a['name']); ?> <span class="muted small">v<?php echo e((string) $a['version']); ?></span></h3>
            <p class="muted small"><?php echo e(mb_strlen((string) $a['description']) > 120 ? mb_substr((string) $a['description'], 0, 117) . '…' : (string) $a['description']); ?></p>
            <p class="apk-meta"><?php echo apkFormatSize((int) $a['file_size']); ?> · ⬇️ <?php echo (int) $a['downloads']; ?> Downloads · von <a href="profil.php?user=<?php echo urlencode((string) $a['username']); ?>"><?php echo e((string) $a['display_name']); ?></a> · <?php echo e(formatDate((string) $a['created_at'])); ?></p>
            <p><a class="btn btn-small" href="apk-download.php?id=<?php echo (int) $a['id']; ?>">⬇️ Herunterladen</a> <a class="btn btn-small btn-ghost" href="apk-detail.php?id=<?php echo (int) $a['id']; ?>">Details →</a></p>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php $ownWaiting = array_values(array_filter($own, static fn(array $a): bool => (string) $a['status'] !== 'approved')); ?>
    <?php if ($ownWaiting !== []): ?>
      <h2>Deine noch nicht freigegebenen APKs</h2>
      <ul class="news-list">
        <?php foreach ($ownWaiting as $a): ?>
          <li><strong><?php echo e((string) $a['name']); ?></strong> v<?php echo e((string) $a['version']); ?> — <?php echo (string) $a['status'] === 'waiting' ? '⏳ wartet auf Freigabe' : '❌ abgelehnt'; ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
