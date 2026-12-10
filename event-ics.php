<?php
// Kalender-Export (Plugin Events-Plus, v7.3) — .ics-Download für ein Event.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/plugins/events-plus/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
requireMemberLogin('Bitte einloggen, um den Kalender-Export zu nutzen.');
$id = (int) ($_GET['id'] ?? 0);
$event = isPluginActive('events-plus') ? eventsPlusGet($id) : null;
if ($event === null) {
    http_response_code(404);
    echo 'Event nicht gefunden oder Events-Plus deaktiviert.';
    exit;
}
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="event-' . $id . '.ics"');
echo eventsPlusIcs($event);
