<?php
// v8.2.0: Optionaler Cron-Endpunkt für die Chat-Bridges (Discord/Telegram).
// Aufruf z. B. jede Minute per Server-Cron:
//   curl -s "https://forum.rusher2510.de/chat-bridge-cron.php?key=GEHEIMNIS"
// Das Geheimnis steht auf der Plugin-Seite (Plugin Manager → Chat-Bridges)
// und wird dort automatisch erzeugt. Ohne Plugin/Geheimnis: 404 als JSON.
// Die normale Synchronisierung läuft auch ohne Cron gedrosselt beim
// Chat-Polling (chat-api.php) — Cron macht sie nur schneller/unabhängig.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$secret = function_exists('pluginSetting') ? pluginSetting('chat-bridges', 'cron_secret') : '';
$key = (string) ($_GET['key'] ?? '');
if ($secret === '' || $key === '' || !hash_equals($secret, $key)
    || !function_exists('isPluginActive') || !isPluginActive('chat-bridges')
    || !function_exists('chatBridgesSyncAll')) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Nicht gefunden.']);
    exit;
}
try {
    $result = chatBridgesSyncAll(true);
    echo json_encode(['ok' => true, 'result' => $result], JSON_UNESCAPED_UNICODE);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Bridge-Sync fehlgeschlagen.']);
}
