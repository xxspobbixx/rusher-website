<?php
// v8.1: Chat-Leiste — Helfer für die feste Leiste unten auf jeder
// Seite (nur eingeloggte Mitglieder, gerendert in includes/footer.php,
// Logik in assets/js/chatbar.js, Daten von chat-api.php — dieselbe API
// wie die Chat-Seite, also immer synchron). Hier kommen nur die
// Startwerte fürs erste Rendern (Badge-Zähler + Online-Anzahl);
// alles Weitere lädt die Leiste per bootstrap-Aktion nach.
declare(strict_types=1);

require_once __DIR__ . '/chat.php';

/**
 * Startdaten für die Chat-Leiste: ungelesene Zähler + Online-Anzahl.
 * Fehler (z. B. halb aktualisierte DB) dürfen keine Seite brechen —
 * dann startet die Leiste mit 0 und holt die echten Werte per API.
 *
 * @return array{unread_total:int, unread_private:int, unread_rooms:int,
 *               unread_mentions:int, online_count:int}
 */
function chatbarData(int $memberId): array
{
    $data = [
        'unread_total' => 0,
        'unread_private' => 0,
        'unread_rooms' => 0,
        'unread_mentions' => 0,
        'online_count' => 0,
    ];
    try {
        if (function_exists('chatUnreadCounts')) {
            $counts = chatUnreadCounts($memberId);
            if (is_array($counts)) {
                $data['unread_private'] = (int) ($counts['private'] ?? 0);
                $data['unread_rooms'] = (int) ($counts['rooms'] ?? $counts['groups'] ?? 0);
                $data['unread_mentions'] = (int) ($counts['mentions'] ?? $counts['mention'] ?? 0);
                $data['unread_total'] = (int) ($counts['total']
                    ?? ($data['unread_private'] + $data['unread_rooms']));
            }
        }
    } catch (Throwable $ex) {
        // Zähler bleiben 0 — die API liefert sie gleich nach.
    }
    try {
        if (function_exists('chatOnlineMembers')) {
            $online = chatOnlineMembers($memberId);
            if (is_array($online)) {
                // Entweder eine Liste oder ['members' => [...], …].
                $list = $online['members'] ?? $online['online'] ?? $online;
                $data['online_count'] = is_array($list) ? count($list) : 0;
            }
        }
    } catch (Throwable $ex) {
        $data['online_count'] = 0;
    }
    return $data;
}
