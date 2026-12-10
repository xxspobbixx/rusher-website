<?php
// v7.3: APK-Detail — nur für Mitglieder. Freigegebene APKs für alle,
// eigene (auch wartende/abgelehnte) für den Hochlader.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/apk.php';
requireMemberLogin();
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$id = (int) ($_GET['id'] ?? 0);
$apk = apkGet($id);
if ($apk === null || ((string) $apk['status'] !== 'approved' && (int) $apk['member_id'] !== (int) $me['id'])) {
    header('Location: apk.php');
    exit;
}
$pageTitle = (string) $apk['name'];
$active = 'community';
$versions = apkVersions($id);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow"><a href="apk.php">← APK-Downloads</a></p>
    <h1><?php echo e((string) $apk['name']); ?> <span class="muted small">v<?php echo e((string) $apk['version']); ?></span></h1>
    <?php if (!empty($apk['icon_path'])): ?><p><img class="apk-icon" src="<?php echo e((string) $apk['icon_path']); ?>" alt="Icon von <?php echo e((string) $apk['name']); ?>"></p><?php endif; ?>
    <p class="apk-meta">Status: <?php echo (string) $apk['status'] === 'approved' ? '✅ freigegeben' : ((string) $apk['status'] === 'waiting' ? '⏳ wartet auf Freigabe' : '❌ abgelehnt'); ?> · <?php echo apkFormatSize((int) $apk['file_size']); ?> · ⬇️ <?php echo (int) $apk['downloads']; ?> Downloads · von <a href="profil.php?user=<?php echo urlencode((string) $apk['username']); ?>"><?php echo e((string) $apk['display_name']); ?></a> · <?php echo e(formatDate((string) $apk['created_at'])); ?></p>
    <div class="card"><p><?php echo nl2br(e((string) $apk['description'])); ?></p></div>
    <p><a class="btn" href="apk-download.php?id=<?php echo (int) $apk['id']; ?>">⬇️ APK herunterladen (v<?php echo e((string) $apk['version']); ?>)</a> <a class="btn btn-ghost" href="melden.php?typ=apk&amp;id=<?php echo (int) $apk['id']; ?>">Melden</a></p>
    <?php if ($versions !== []): ?>
      <h2>Versionsverlauf</h2>
      <ul class="news-list">
        <?php foreach ($versions as $v): ?>
          <li>v<?php echo e((string) $v['version']); ?> · <?php echo apkFormatSize((int) $v['file_size']); ?> · <?php echo e(formatDate((string) $v['created_at'])); ?> — <a href="apk-download.php?id=<?php echo (int) $apk['id']; ?>&amp;version=<?php echo (int) $v['id']; ?>">Herunterladen</a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
