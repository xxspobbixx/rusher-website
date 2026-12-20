<?php
// v7.0 Paket C: Chat-Leiste — Helfer für die feste Leiste unten auf jeder
// Seite (nur eingeloggte Mitglieder). Ungelesene Zähler, Online-Liste,
// Chat-Fenster-Daten. Die Leiste selbst wird in includes/footer.php
// gerendert, die Logik liegt in assets/js/chatbar.js (Polling alle 5 s,
// Tipp-Anzeige alle 3 s), die Daten kommen von chat-api.php.
declare(strict_types=1);

require_once __DIR__ . '/chat.php';

/** Daten für die Chat-Leiste: Zähler + neueste Chats + Online-Liste. */
function chatbarData(int $memberId): array
{
    $counts = chatUnreadCounts($memberId);
    $inbox = chatInbox($memberId);
    // Neueste 8 Chats (nicht archiviert zuerst).
    usort($inbox, static function (array $a, array $b): int {
        if ((int) $a['archived'] !== (int) $b['archived']) {
            return (int) $a['archived'] <=> (int) $b['archived'];
        }
        return strcmp((string) $b['last']['created_at'], (string) $a['last']['created_at']);
    });
    $groups = chatMyGroups($memberId);
    $online = chatOnlineMembers($memberId, 20);
    // v8.0.1: Kanäle nur bei aktiver Shoutbox — sonst gibt es nur die
    // zwei synchronen Chat-Systeme (Leiste + chat.php).
    $shoutboxOn = !function_exists('shoutboxEnabled') || shoutboxEnabled();
    $channels = [];
    foreach ($shoutboxOn ? chatChannels() : [] as $key => $label) {
        $channels[] = ['key' => $key, 'label' => $label, 'unread' => $counts['channels'][$key] ?? 0];
    }
    return [
        'unread_total' => $counts['total'],
        'unread_private' => $counts['private'],
        'unread_chats' => $counts['chats'],
        'unread_groups' => $counts['groups'],
        'unread_channels' => $counts['channels'],
        'chats' => array_slice($inbox, 0, 8),
        'groups' => $groups,
        'online' => $online,
        'channels' => $channels,
        'shoutbox_enabled' => $shoutboxOn,
    ];
}

/** HTML-escapte Vorschau einer Nachricht (max. 60 Zeichen). */
function chatbarPreview(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '📷 Bild';
    }
    return mb_strlen($text) > 60 ? mb_substr($text, 0, 57) . '…' : $text;
}
