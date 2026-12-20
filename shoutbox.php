<?php
// v8.1: Diese Ansicht ist entfernt — alte Links landen im neuen Chat.
// ?chat=… wird auf das neue Format abgebildet (group:ID / g-ID ->
// room:ID, user:ID / u-ID bleibt user:ID), ?mit=name und ?gruppe=ID
// werden uebernommen.
declare(strict_types=1);

$target = 'chat.php';
$chat = trim((string) ($_GET['chat'] ?? ''));
if (preg_match('/^(?:group|room):(\d+)$/', $chat, $m) && (int) $m[1] > 0) {
    $target .= '?chat=room:' . (int) $m[1];
} elseif (preg_match('/^user:(\d+)$/', $chat, $m) && (int) $m[1] > 0) {
    $target .= '?chat=user:' . (int) $m[1];
} elseif (preg_match('/^g-(\d+)$/', $chat, $m) && (int) $m[1] > 0) {
    $target .= '?chat=room:' . (int) $m[1];
} elseif (preg_match('/^u-(\d+)$/', $chat, $m) && (int) $m[1] > 0) {
    $target .= '?chat=user:' . (int) $m[1];
} elseif (trim((string) ($_GET['mit'] ?? '')) !== '') {
    $target .= '?mit=' . urlencode(trim((string) $_GET['mit']));
} elseif ((int) ($_GET['gruppe'] ?? 0) > 0) {
    $target .= '?chat=room:' . (int) $_GET['gruppe'];
}
header('Location: ' . $target, true, 302);
exit;
