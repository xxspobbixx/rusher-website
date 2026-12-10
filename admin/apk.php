<?php
// v7.3 Admin: APK-Downloads verwalten — freigeben/ablehnen/löschen,
// Statistiken (Downloads gesamt). Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/apk.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $apk = apkGet($id);
    if ($apk === null) {
        $err = 'APK nicht gefunden.';
    } elseif ($action === 'freigeben') {
        apkSetStatus($id, 'approved');
        $msg = 'APK „' . (string) $apk['name'] . '" freigegeben — sie ist jetzt für alle Mitglieder sichtbar.';
        auditLog('apk_freigegeben', 'APK „' . (string) $apk['name'] . '" v' . (string) $apk['version'] . ' (ID ' . $id . ') freigegeben.');
    } elseif ($action === 'ablehnen') {
        apkSetStatus($id, 'rejected');
        $msg = 'APK „' . (string) $apk['name'] . '" abgelehnt.';
        auditLog('apk_abgelehnt', 'APK „' . (string) $apk['name'] . '" v' . (string) $apk['version'] . ' (ID ' . $id . ') abgelehnt.');
    } elseif ($action === 'loeschen') {
        apkDelete($id);
        $msg = 'APK „' . (string) $apk['name'] . '" gelöscht (inkl. Datei).';
        auditLog('apk_geloescht', 'APK „' . (string) $apk['name'] . '" (ID ' . $id . ') gelöscht.');
    }
}

$apks = apkListAll();
$waiting = array_values(array_filter($apks, static fn(array $a): bool => (string) $a['status'] === 'waiting'));
admin_page_start('APK-Downloads', 'apk', [
    'title' => 'APK-Downloads',
    'desc' => 'Hochgeladene APKs freigeben, ablehnen oder löschen. Neue Uploads landen zuerst in der Moderations-Queue.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<div class="card">
  <h2>Statistik</h2>
  <p><?php echo count($apks); ?> APKs gesamt · <?php echo count($waiting); ?> warten auf Freigabe · <?php echo apkTotalDownloads(); ?> Downloads gesamt.</p>
  <p><a class="btn btn-small" href="moderation.php?typ=apk">Zur Moderations-Queue (APKs) →</a></p>
</div>
<div class="card">
  <h2>Alle APKs (<?php echo count($apks); ?>)</h2>
  <?php if ($apks === []): ?><p class="muted">Noch keine APKs hochgeladen.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>APK</th><th>Version</th><th>Hochlader</th><th>Größe</th><th>Downloads</th><th>Status</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($apks as $a): ?>
      <tr>
        <td><strong><?php echo e((string) $a['name']); ?></strong><br><span class="muted small"><?php echo e(mb_strlen((string) $a['description']) > 80 ? mb_substr((string) $a['description'], 0, 77) . '…' : (string) $a['description']); ?></span></td>
        <td>v<?php echo e((string) $a['version']); ?></td>
        <td><a href="../profil.php?user=<?php echo urlencode((string) $a['username']); ?>"><?php echo e((string) $a['display_name']); ?></a></td>
        <td><?php echo apkFormatSize((int) $a['file_size']); ?></td>
        <td><?php echo (int) $a['downloads']; ?></td>
        <td><?php echo (string) $a['status'] === 'approved' ? admin_badge('Freigegeben', 'ok') : ((string) $a['status'] === 'waiting' ? admin_badge('Wartet', 'warn') : admin_badge('Abgelehnt', 'muted')); ?></td>
        <td>
          <?php if ((string) $a['status'] !== 'approved'): ?>
          <form method="post" action="apk.php" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="freigeben"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
            <button class="btn btn-small" type="submit">Freigeben</button>
          </form>
          <?php endif; ?>
          <?php if ((string) $a['status'] === 'waiting'): ?>
          <form method="post" action="apk.php" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="ablehnen"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
            <button class="btn btn-small btn-ghost" type="submit">Ablehnen</button>
          </form>
          <?php endif; ?>
          <form method="post" action="apk.php" class="inline-form" onsubmit="return confirm('APK „<?php echo e(addslashes((string) $a['name'])); ?>“ wirklich löschen? Die Datei wird ebenfalls gelöscht.');">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
            <button class="btn btn-small btn-danger" type="submit">Löschen</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
