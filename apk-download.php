<?php
// v7.3: APK-Download — nur für Mitglieder, nur freigegebene APKs (oder
// eigene). Zählt den Download (eigene Downloads des Hochladers nicht).
// Die Datei selbst ist per .htaccess nicht direkt abrufbar.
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
$versionId = (int) ($_GET['version'] ?? 0);
$apk = apkGet($id);
if ($apk === null || ((string) $apk['status'] !== 'approved' && (int) $apk['member_id'] !== (int) $me['id'])) {
    header('Location: store.php');
    exit;
}
$filePath = (string) $apk['file_path'];
$fileName = (string) $apk['name'] . '-v' . (string) $apk['version'] . '.apk';
if ($versionId > 0) {
    foreach (apkVersions($id) as $v) {
        if ((int) $v['id'] === $versionId) {
            $filePath = (string) $v['file_path'];
            $fileName = (string) $apk['name'] . '-v' . (string) $v['version'] . '.apk';
            break;
        }
    }
}
$root = realpath(__DIR__);
$real = realpath($root . '/' . $filePath);
if ($real === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR) || !is_file($real)) {
    header('Location: apk-detail.php?id=' . $id);
    exit;
}
apkRecordDownload($id, (int) $me['id']);
header('Content-Type: application/vnd.android.package-archive');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._\-]/', '_', $fileName) . '"');
header('Content-Length: ' . filesize($real));
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($real);
exit;
