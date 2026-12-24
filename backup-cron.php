<?php
// v9.0.0: Cron-Endpunkt für automatische Backups (GET, Schlüssel nötig).
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/v90.php';
header('Content-Type: application/json; charset=utf-8');
$key = (string) ($_GET['key'] ?? '');
$expected = setting('backup_cron_key', '');
if ($expected === '' || !hash_equals($expected, $key)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Ungültiger Schlüssel.']);
    exit;
}
if (!v90BackupDue()) {
    echo json_encode(['ok' => true, 'ran' => false, 'msg' => 'Kein Backup fällig.']);
    exit;
}
$res = v90RunBackup('cron');
echo json_encode(['ok' => (bool) $res['ok'], 'ran' => true, 'base' => $res['base'] ?? '', 'error' => $res['error'] ?? '']);
