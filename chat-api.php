<?php
// v7.0 Paket C: Chat-API (JSON) für die Chat-Leiste + Nachrichten-Seite.
// Polling alle 5 s (neue Nachrichten, ungelesene Zähler, Online-Liste),
// Tipp-Anzeige alle 3 s, Senden, Reagieren, Bearbeiten, Melden,
// Chat-Tab löschen, Stumm/Archiv, Gruppen-Nachrichten, Kanäle.
// Nur eingeloggte Mitglieder (serverseitig). POST braucht CSRF.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/chat.php';
header('Content-Type: application/json; charset=utf-8');
$me = currentMember();
if ($me === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Bitte einloggen.']);
    exit;
}
$meId = (int) $me['id'];
if (!memberCan($me, 'nachrichten')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => memberCanError($me, 'nachrichten')]);
    exit;
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_REQUEST['action'] ?? '');
$out = ['ok' => true];

try {
    if ($method === 'POST') {
        csrf_check();
    }
    switch ($action) {
        case 'poll':
            // ?chats=u:12,g:3 (offene Fenster) + ?last_id=123 (letzte gesehene ID je Chat)
            $openChats = [];
            foreach (explode(',', (string) ($_GET['chats'] ?? '')) as $c) {
                $c = trim($c);
                if (preg_match('/^([ug]):(\d+)$/', $c, $m)) {
                    $openChats[] = [$m[1], (int) $m[2]];
                }
            }
            $lastIds = [];
            foreach (explode(',', (string) ($_GET['last_ids'] ?? '')) as $pair) {
                if (preg_match('/^([ug]):(\d+):(\d+)$/', trim($pair), $m)) {
                    $lastIds[$m[1] . ':' . $m[2]] = (int) $m[3];
                }
            }
            $out['counts'] = chatUnreadCounts($meId);
            $out['online'] = array_map(static fn(array $m): array => ['id' => (int) $m['id'], 'username' => $m['username'], 'display_name' => $m['display_name'], 'avatar' => (string) ($m['avatar_url'] ?? '')], chatOnlineMembers($meId, 20));
            $out['messages'] = [];
            $out['typing'] = [];
            foreach ($openChats as [$kind, $id]) {
                $key = $kind . ':' . $id;
                $after = $lastIds[$key] ?? 0;
                if ($kind === 'u') {
                    $partner = getMemberByUsername((string) ($_GET['u_' . $id] ?? ''));
                    if ($id > 0) {
                        $msgs = chatConversation($meId, $id, 50, $after);
                        $out['messages'][$key] = chatApiFormatMessages($msgs, $meId, 'private');
                        $typing = chatTypingUsers($meId, 'user', $id);
                        if ($typing !== []) {
                            $out['typing'][$key] = $typing[0]['display_name'] . ' schreibt…';
                        }
                        if ($msgs !== []) {
                            chatMarkRead($meId, $id);
                        }
                    }
                } else {
                    if (chatIsGroupMember($meId, $id)) {
                        $msgs = chatGroupMessages($id, 50, $after);
                        $out['messages'][$key] = chatApiFormatMessages($msgs, $meId, 'group');
                        $typing = chatTypingUsers($meId, 'group', $id);
                        if ($typing !== []) {
                            $out['typing'][$key] = implode(', ', array_column($typing, 'display_name')) . ' schreibt…';
                        }
                        if ($msgs !== []) {
                            chatMarkGroupRead($meId, $id);
                        }
                    }
                }
            }
            $channel = (string) ($_GET['channel'] ?? '');
            if ($channel !== '' && isset(chatChannels()[$channel])) {
                $out['channel_messages'] = array_map(static function (array $r): array {
                    return ['id' => (int) $r['id'], 'user' => $r['display_name'], 'username' => $r['username'], 'text' => $r['message'], 'at' => date('d.m.Y, H:i', strtotime((string) $r['created_at']))];
                }, chatChannelMessages($channel, 30));
                chatMarkChannelRead($meId, $channel);
            }
            break;

        case 'typing':
            $target = (string) ($_POST['target'] ?? '');
            if (preg_match('/^([ug]):(\d+)$/', $target, $m)) {
                if ($m[1] === 'u') {
                    chatSetTyping($meId, 'user', (int) $m[2]);
                } else {
                    chatSetTyping($meId, 'group', (int) $m[2]);
                }
            }
            break;

        case 'send':
            $target = (string) ($_POST['target'] ?? '');
            $text = trim((string) ($_POST['text'] ?? ''));
            $replyTo = (int) ($_POST['reply_to'] ?? 0) ?: null;
            $imagePath = '';
            if (!empty($_FILES['bild']['name'] ?? '')) {
                $up = chatHandleImageUpload($_FILES['bild'], $meId);
                if (!$up['ok']) {
                    throw new RuntimeException($up['error']);
                }
                $imagePath = $up['path'];
            }
            if (!preg_match('/^([ug]):(\d+)$/', $target, $m)) {
                throw new RuntimeException('Unbekanntes Chat-Ziel.');
            }
            if ($m[1] === 'u') {
                $to = getMemberById((int) $m[2]);
                if ($to === null) {
                    throw new RuntimeException('Mitglied nicht gefunden.');
                }
                $res = chatSendPrivate($meId, $to, $text, $replyTo, $imagePath);
            } else {
                $res = chatSendGroupMessage($meId, (int) $m[2], $text, $replyTo, $imagePath);
            }
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['id'] = $res['id'];
            $out['msg'] = 'Gesendet.';
            break;

        case 'channel_send':
            $channel = (string) ($_POST['channel'] ?? 'allgemein');
            $res = chatPostChannelMessage($me, $channel, (string) ($_POST['text'] ?? ''));
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['msg'] = $res['msg'];
            break;

        case 'react':
            $kind = (string) ($_POST['kind'] ?? 'private');
            $messageId = (int) ($_POST['id'] ?? 0);
            if ($kind === 'group') {
                throw new RuntimeException('Reaktionen gibt es nur in privaten Chats.');
            }
            $res = chatReactToMessage($meId, $messageId, (string) ($_POST['reaktion'] ?? ''));
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['msg'] = $res['msg'];
            $out['reactions'] = chatMessageReactions($messageId);
            break;

        case 'edit':
            $kind = (string) ($_POST['kind'] ?? 'private');
            $messageId = (int) ($_POST['id'] ?? 0);
            $text = (string) ($_POST['text'] ?? '');
            $res = $kind === 'group'
                ? chatEditGroupMessage($me, $messageId, $text)
                : chatEditPrivateMessage($meId, $messageId, $text);
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['msg'] = $res['msg'];
            break;

        case 'report':
            $kind = (string) ($_POST['kind'] ?? 'private');
            $res = chatReportMessage($meId, $kind, (int) ($_POST['id'] ?? 0), (string) ($_POST['grund'] ?? ''));
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['msg'] = $res['msg'];
            break;

        case 'delete_tab':
            // Nur private Chats: ganzen Chat-Tab für mich schließen.
            $partnerId = (int) ($_POST['partner_id'] ?? 0);
            $res = chatDeleteChatTab($meId, $partnerId);
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['msg'] = $res['msg'];
            break;

        case 'delete_group_message':
            $res = chatDeleteGroupMessage($me, (int) ($_POST['id'] ?? 0));
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['msg'] = $res['msg'];
            break;

        case 'mute':
        case 'archive':
            $field = $action === 'mute' ? 'muted' : 'archived';
            $partnerId = (int) ($_POST['partner_id'] ?? 0) ?: null;
            $groupId = (int) ($_POST['group_id'] ?? 0) ?: null;
            $res = chatToggleMuteArchive($meId, $partnerId, $groupId, $field);
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['on'] = $res['on'];
            $out['msg'] = $res['msg'];
            break;

        case 'mark_all_read':
            try {
                getPDO()->prepare('UPDATE {private_messages} SET is_read = 1 WHERE recipient_id = :m AND is_read = 0')->execute([':m' => $meId]);
                foreach (chatMyGroups($meId) as $g) {
                    chatMarkGroupRead($meId, (int) $g['id']);
                }
                foreach (chatChannels() as $key => $label) {
                    chatMarkChannelRead($meId, $key);
                }
            } catch (Throwable $ex) {
            }
            $out['msg'] = 'Alles als gelesen markiert.';
            break;

        case 'mark_read':
            $target = (string) ($_POST['target'] ?? '');
            if (preg_match('/^([ug]):(\d+)$/', $target, $m)) {
                if ($m[1] === 'u') {
                    chatMarkRead($meId, (int) $m[2]);
                } else {
                    chatMarkGroupRead($meId, (int) $m[2]);
                }
            }
            break;

        case 'mark_unread':
            $ok = chatMarkUnread($meId, (int) ($_POST['id'] ?? 0));
            if (!$ok) {
                throw new RuntimeException('Nachricht nicht gefunden.');
            }
            $out['msg'] = 'Als ungelesen markiert.';
            break;

        case 'search':
            $q = (string) ($_GET['q'] ?? '');
            $rows = chatSearchMessages($meId, $q);
            $out['results'] = array_map(static function (array $r) use ($meId): array {
                $otherId = (int) $r['sender_id'] === $meId ? (int) $r['recipient_id'] : (int) $r['sender_id'];
                return ['id' => (int) $r['id'], 'other_id' => $otherId, 'other' => (int) $r['sender_id'] === $meId ? $r['recip_display'] : $r['sender_display'], 'text' => $r['message'], 'at' => $r['created_at']];
            }, array_slice($rows, 0, 20));
            break;

        default:
            throw new RuntimeException('Unbekannte Aktion.');
    }
} catch (Throwable $ex) {
    http_response_code(400);
    $out = ['ok' => false, 'error' => $ex->getMessage()];
}
echo json_encode($out);

/** Nachrichten für die Chat-Fenster formatieren (JSON). */
function chatApiFormatMessages(array $msgs, int $meId, string $kind): array
{
    $out = [];
    // v7.3: Chat-Farben aus dem Shop für alle Absender.
    $chatColors = [];
    if (function_exists('v70ChatColors')) {
        $ids = [];
        foreach ($msgs as $cm) {
            $ids[] = (int) ($cm['sender_id'] ?? 0);
        }
        try {
            $chatColors = v70ChatColors($ids);
        } catch (Throwable $ex) {
        }
    }
    foreach ($msgs as $m) {
        $item = [
            'id' => (int) $m['id'],
            'mine' => (int) $m['sender_id'] === $meId,
            'sender' => $m['sender_display'],
            'chat_color' => $chatColors[(int) $m['sender_id']] ?? '',
            'avatar' => (string) ($m['sender_avatar'] ?? ''),
            'text' => $m['message'],
            // v7.1: deutsches Datum + Uhrzeit ("10.12.2026, 03:06"), kein ISO.
            'at' => date('d.m.Y, H:i', strtotime((string) $m['created_at'])),
            'edited' => !empty($m['edited_at']),
            'image' => $m['image_path'] ?? '',
            'reply_to' => (int) ($m['reply_to'] ?? 0),
        ];
        if ($kind === 'private') {
            $item['read'] = (int) ($m['is_read'] ?? 0) === 1;
            $item['read_at'] = !empty($m['read_at']) ? date('H:i', strtotime((string) $m['read_at'])) : null;
            $item['reactions'] = chatMessageReactions((int) $m['id']);
        }
        $out[] = $item;
    }
    return $out;
}

/** Mitglied per ID laden (für API-Ziele). */
function getMemberById(int $id): ?array
{
    $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}
