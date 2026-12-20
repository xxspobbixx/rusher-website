<?php
// v7.3: APK hochladen — nur für Mitglieder mit Berechtigung apk_upload.
// Landet NICHT sofort live, sondern in der Moderations-Queue (Typ apk).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/apk.php';
require_once __DIR__ . '/includes/link_security.php';
requireMemberLogin();
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
if (!memberCan($me, 'apk_upload')) {
    header('Location: store.php?kat=' . urlencode('Apps (APK)'));
    exit;
}
$pageTitle = 'APK hochladen';
$active = 'community';
$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim((string) ($_POST['name'] ?? ''));
    $version = trim((string) ($_POST['version'] ?? ''));
    $desc = trim((string) ($_POST['description'] ?? ''));
    if ($name === '' || mb_strlen($name) > 100) {
        $err = 'Bitte einen Namen (max. 100 Zeichen) angeben.';
    } elseif (!preg_match('/^[0-9]+(\.[0-9]+){0,3}$/', $version)) {
        $err = 'Version bitte im Format 1.2.0 angeben.';
    } elseif ($desc === '' || mb_strlen($desc) > 2000) {
        $err = 'Bitte eine Beschreibung (max. 2000 Zeichen) angeben.';
    } elseif (!isset($_FILES['apk_datei'])) {
        $err = 'Bitte eine .apk-Datei auswählen.';
    } else {
        $linkCheck = linkCheckText($desc, (int) $me['id'], 'wall');
        if (!$linkCheck['ok']) {
            $err = 'Die Beschreibung enthält einen nicht erlaubten Link: ' . ($linkCheck['error'] ?? 'Link gesperrt.');
        } else {
            $stored = apkStoreUpload($_FILES['apk_datei'], (int) $me['id']);
            if (!$stored['ok']) {
                $err = (string) ($stored['error'] ?? 'Upload fehlgeschlagen.');
            } else {
                $iconPath = '';
                if (isset($_FILES['icon']) && (int) ($_FILES['icon']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $icon = apkStoreIcon($_FILES['icon'], (int) $me['id']);
                    if (!$icon['ok']) {
                        $err = (string) ($icon['error'] ?? 'Bild-Upload fehlgeschlagen.');
                    } else {
                        $iconPath = (string) ($icon['path'] ?? '');
                    }
                }
                if ($err === '') {
                    $newId = apkCreate((int) $me['id'], $name, $version, $desc, (string) $stored['path'], (int) $stored['size'], $iconPath);
                    $msg = 'APK hochgeladen — sie wartet jetzt auf die Freigabe durch die Moderation. Du siehst sie im Store, sobald sie freigegeben wurde.'
                        . (!empty($stored['warning']) ? ' ' . (string) $stored['warning'] : '');
                    auditLog('apk_hochgeladen', 'APK „' . $name . '" v' . $version . ' hochgeladen (ID ' . $newId . ', wartet auf Freigabe).');
                }
            }
        }
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow"><a href="store.php">← Store / Downloads</a></p>
    <h1>APK hochladen</h1>
    <p class="muted">Teile deine App mit der Community. <strong>Bitte lade nur eigene APKs hoch oder APKs, für die du ein Vertriebsrecht hast.</strong> Deine APK wird erst nach der Freigabe durch die Moderation sichtbar.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
    <div class="card">
      <form method="post" action="apk-hochladen.php" enctype="multipart/form-data" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <label>Name
          <input type="text" name="name" required maxlength="100" placeholder="z. B. Rusher Companion">
        </label>
        <label>Version
          <input type="text" name="version" required maxlength="30" placeholder="z. B. 1.2.0" pattern="[0-9]+(\.[0-9]+){0,3}">
        </label>
        <label>Beschreibung (max. 2000 Zeichen)
          <textarea name="description" required maxlength="2000" rows="5" placeholder="Was kann die App? Was ist neu in dieser Version?"></textarea>
        </label>
        <label>APK-Datei (nur .apk, max. <?php echo (int) floor(min(100 * 1024 * 1024, serverUploadLimitBytes()) / 1024 / 1024); ?> MB auf diesem Server)
          <input type="file" name="apk_datei" accept=".apk,application/vnd.android.package-archive" required>
        </label>
        <label>Bild/Icon (optional, JPG/PNG/WebP, max. 2 MB)
          <input type="file" name="icon" accept="image/jpeg,image/png,image/webp">
        </label>
        <button class="btn" type="submit">Hochladen &amp; zur Freigabe einreichen</button>
      </form>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
