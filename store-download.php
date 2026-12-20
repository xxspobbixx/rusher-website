<?php
// v7.9: Store-Download — liefert die Datei aus (Zähler +1, Original-
// Dateiname), prüft vorher die Sichtbarkeit des Eintrags (öffentlich /
// nur Mitglieder / versteckt). Die Dateien selbst liegen mit
// Zufallsnamen in uploads/store/ bzw. uploads/apk/ und sind nicht
// direkt verlinkt. Es wird nur ein Zähler erhöht — keine IP-Adresse.
// v8.0: Eingeloggte Mitglieder bekommen zusätzlich einen Eintrag in
// store_downloads_log (eigener Verlauf „Meine Downloads“ + Update-
// Hinweise bei neuen Versionen). Gäste werden nie gespeichert.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/store.php';
storeSyncApks();

$fileId = (int) ($_GET['datei'] ?? 0);
if ($fileId <= 0 || !storeTablesExist()) {
    header('Location: store.php');
    exit;
}
$stmt = getPDO()->prepare('SELECT f.*, i.visibility, i.slug FROM {store_files} f JOIN {store_items} i ON i.id = f.item_id WHERE f.id = :id LIMIT 1');
$stmt->execute([':id' => $fileId]);
$file = $stmt->fetch();
if ($file === false) {
    header('Location: store.php');
    exit;
}
$loggedIn = isMemberLoggedIn();
if (!storeItemVisible(['visibility' => (string) $file['visibility']], $loggedIn)) {
    if ((string) $file['visibility'] === 'members' && !$loggedIn) {
        requireMemberLogin('Bitte einloggen, um diese Datei herunterzuladen.');
    }
    header('Location: store.php');
    exit;
}
// Optionaler Hotlink-Schutz (Einstellung store_hotlink_protection,
// Standard an): Downloads nur von der eigenen Seite aus verlinkt —
// ein fremder Referer wird auf die Detailseite geschickt. Kein
// Referer (Direktaufruf, manche Browser/Apps) bleibt erlaubt.
if (settingBool('store_hotlink_protection', true)) {
    $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($referer !== '' && $host !== '') {
        $refHost = (string) parse_url($referer, PHP_URL_HOST);
        $refPort = parse_url($referer, PHP_URL_PORT);
        $refAuthority = $refHost . ($refPort ? ':' . $refPort : '');
        if ($refAuthority !== $host) {
            header('Location: store.php?eintrag=' . urlencode((string) $file['slug']));
            exit;
        }
    }
}
$root = realpath(__DIR__);
$real = $root !== false ? realpath($root . '/' . (string) $file['file_path']) : false;
$allowed = false;
if ($real !== false && $root !== false) {
    foreach (['store', 'apk'] as $sub) {
        if (str_starts_with($real, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $sub . DIRECTORY_SEPARATOR)) {
            $allowed = true;
            break;
        }
    }
}
if (!$allowed || !is_file($real)) {
    header('Location: store.php?eintrag=' . urlencode((string) $file['slug']));
    exit;
}
storeRecordDownload($fileId, (int) $file['item_id']);
// v8.0: Nur Mitglieder protokollieren (Verlauf/Update-Hinweise),
// Gäste bleiben anonym. Guard in storeLogDownload (Tabelle optional).
if ($loggedIn) {
    $downloader = currentMember();
    if ($downloader !== null) {
        storeLogDownload((int) $file['item_id'], $fileId, (int) $downloader['id']);
    }
}
$mime = match ((string) $file['file_ext']) {
    'apk' => 'application/vnd.android.package-archive',
    'zip', 'jar' => 'application/zip',
    'rar' => 'application/vnd.rar',
    '7z' => 'application/x-7z-compressed',
    'tar' => 'application/x-tar',
    'gz' => 'application/gzip',
    'pdf' => 'application/pdf',
    'exe', 'msi' => 'application/octet-stream',
    'dmg' => 'application/x-apple-diskimage',
    'txt', 'md' => 'text/plain; charset=utf-8',
    'png' => 'image/png',
    'jpg', 'jpeg' => 'image/jpeg',
    default => 'application/octet-stream',
};
$downloadName = preg_replace('/[^A-Za-z0-9._\-]/', '_', basename((string) $file['original_name']));
if ($downloadName === '' || $downloadName === '.' || $downloadName === '..') {
    $downloadName = 'download.' . (string) $file['file_ext'];
}
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($real));
header('Cache-Control: private, max-age=0, must-revalidate');
header('X-Content-Type-Options: nosniff');
readfile($real);
exit;
