<?php
// v7.9: APK-Detail ist jetzt die Store-Detailseite — alte Links mit
// ?id=<apk-id> leiten auf den passenden Store-Eintrag um.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/store.php';
storeSyncApks();
$id = (int) ($_GET['id'] ?? 0);
$item = $id > 0 ? storeItemByApkId($id) : null;
if ($item !== null) {
    header('Location: store.php?eintrag=' . urlencode((string) $item['slug']), true, 302);
} else {
    header('Location: store.php?kat=' . urlencode('Apps (APK)'), true, 302);
}
exit;
