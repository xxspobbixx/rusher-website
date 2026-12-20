<?php
// v8.0: Chat-App (chat.php) — list/messages/send (Text/Bild/Sprache),
// create_group, search_members, group_members, delete (Regeln s. unten).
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
                        $out['messages'][$key] = chatApiFormatMessages($msgs, $meId, 'group', $id);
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
            // v8.0.1: Kanal-Polling nur bei aktiver Shoutbox.
            if ($channel !== '' && (!function_exists('shoutboxEnabled') || shoutboxEnabled()) && isset(chatChannels()[$channel])) {
                $out['channel_messages'] = array_map(static function (array $r): array {
                    return ['id' => (int) $r['id'], 'user' => $r['display_name'], 'username' => $r['username'], 'text' => $r['message'], 'at' => date('d.m.Y, H:i', strtotime((string) $r['created_at']))];
                }, chatChannelMessages($channel, 30));
                chatMarkChannelRead($meId, $channel);
            }
            break;

        case 'typing':
            $parsed = chatApiParseTarget((string) ($_POST['target'] ?? ''));
            if ($parsed !== null) {
                [$tKind, $tId] = $parsed;
                if ($tKind === 'group' && !chatIsGroupMember($meId, $tId)) {
                    break;
                }
                chatSetTyping($meId, $tKind, $tId);
            }
            break;

        case 'send':
            // v8.0: target = user:ID | group:ID (alt: u:ID | g:ID),
            // Dateien: bild/image (max. 8 MB), voice/sprache (max. 10 MB).
            // Benachrichtigung macht der bestehende Sendepfad
            // (chatSendPrivate/chatSendGroupMessage → notifyMember,
            // Stumm wird dort beachtet) — hier KEINE zweite Glocke.
            $parsed = chatApiParseTarget((string) ($_POST['target'] ?? ''));
            if ($parsed === null) {
                throw new RuntimeException('Unbekanntes Chat-Ziel.');
            }
            [$tKind, $tId] = $parsed;
            $text = trim((string) ($_POST['text'] ?? ''));
            $replyTo = (int) ($_POST['reply_to'] ?? 0) ?: null;
            $to = null;
            if ($tKind === 'user') {
                $to = getMemberById($tId);
                if ($to === null || $tId === $meId) {
                    throw new RuntimeException('Mitglied nicht gefunden.');
                }
            } elseif (!chatIsGroupMember($meId, $tId)) {
                throw new RuntimeException('Du bist kein Mitglied dieser Gruppe.');
            }
            $imageFile = $_FILES['bild'] ?? ($_FILES['image'] ?? null);
            $voiceFile = $_FILES['voice'] ?? ($_FILES['sprache'] ?? null);
            $hasVoice = is_array($voiceFile) && !empty($voiceFile['name'] ?? '');
            if ($hasVoice && !chatHasVoiceColumn($tKind === 'user' ? 'private_messages' : 'chat_group_messages')) {
                throw new RuntimeException('Sprachnachrichten sind noch nicht eingerichtet (Migration fehlt).');
            }
            $imagePath = '';
            $voicePath = '';
            try {
                if (is_array($imageFile) && !empty($imageFile['name'] ?? '')) {
                    $up = chatHandleImageUpload($imageFile, $meId);
                    if (!$up['ok']) {
                        throw new RuntimeException($up['error']);
                    }
                    $imagePath = $up['path'];
                }
                if ($hasVoice) {
                    $up = chatHandleVoiceUpload($voiceFile, $meId);
                    if (!$up['ok']) {
                        throw new RuntimeException($up['error']);
                    }
                    $voicePath = $up['path'];
                }
                $res = $tKind === 'user'
                    ? chatSendPrivate($meId, $to, $text, $replyTo, $imagePath, $voicePath)
                    : chatSendGroupMessage($meId, $tId, $text, $replyTo, $imagePath, $voicePath);
                if (!$res['ok']) {
                    throw new RuntimeException($res['error']);
                }
            } catch (Throwable $sendEx) {
                // Fehlgeschlagen (z. B. Flood/Link): Uploads nicht liegen lassen.
                foreach ([$imagePath, $voicePath] as $orphan) {
                    if ($orphan !== '' && str_starts_with($orphan, 'uploads/chat/')) {
                        @unlink(__DIR__ . '/' . $orphan);
                    }
                }
                throw $sendEx;
            }
            $out['id'] = $res['id'];
            $out['msg'] = 'Gesendet.';
            $fresh = $tKind === 'user'
                ? chatConversation($meId, $tId, 1, (int) $res['id'] - 1)
                : chatGroupMessages($tId, 1, (int) $res['id'] - 1);
            $formatted = chatApiFormatMessages($fresh, $meId, $tKind === 'user' ? 'private' : 'group', $tKind === 'group' ? $tId : 0);
            $out['message'] = $formatted[0] ?? null;
            break;

        case 'channel_send':
            // v8.0.1: Shoutbox aus = Kanal-Senden blockiert (Leiste+Seite
            // nutzen nur noch private/Gruppen-Chats).
            if (function_exists('shoutboxEnabled') && !shoutboxEnabled()) {
                throw new RuntimeException('Die Shoutbox ist deaktiviert — nutze den Chat (chat.php).');
            }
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
            // v8.0.1: Reaktionen privat UND in Gruppen (Leiste + Seite).
            $reaction = (string) ($_POST['reaktion'] ?? ($_POST['reaction'] ?? ''));
            $res = $kind === 'group'
                ? chatReactToGroupMessage($meId, $messageId, $reaction)
                : chatReactToMessage($meId, $messageId, $reaction);
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['msg'] = $res['msg'];
            $out['reactions'] = $kind === 'group' ? chatGroupMessageReactions($messageId) : chatMessageReactions($messageId);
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
            $res = chatReportMessage($meId, $kind, (int) ($_POST['id'] ?? 0), (string) ($_POST['grund'] ?? ($_POST['reason'] ?? '')));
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
                if (!function_exists('shoutboxEnabled') || shoutboxEnabled()) {
                    foreach (chatChannels() as $key => $label) {
                        chatMarkChannelRead($meId, $key);
                    }
                }
            } catch (Throwable $ex) {
            }
            $out['msg'] = 'Alles als gelesen markiert.';
            break;

        case 'mark_read':
            $parsed = chatApiParseTarget((string) ($_POST['target'] ?? ''));
            if ($parsed !== null) {
                if ($parsed[0] === 'user') {
                    chatMarkRead($meId, $parsed[1]);
                } else {
                    chatMarkGroupRead($meId, $parsed[1]);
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

        case 'list':
            // v8.0 Chat-App: private Chats + Gruppen gemischt, neueste zuerst.
            $out['chats'] = chatApiChatList($meId);
            $out['counts'] = chatUnreadCounts($meId);
            // v8.0.2: beitretbare öffentliche Räume (Admin-Räume).
            $out['rooms'] = array_map(static fn(array $r): array => [
                'id' => (int) $r['id'], 'name' => (string) $r['name'],
                'description' => (string) ($r['description'] ?? ''),
                'icon' => (string) ($r['icon'] ?? '💬'),
                'member_count' => (int) $r['member_count'],
            ], chatPublicRooms($meId));
            break;

        case 'messages':
            // v8.0: Verlauf (after_id = nur neue) + Tipp-Status + Meta.
            // Markiert die Unterhaltung als gelesen (Lesebestätigung).
            $parsed = chatApiParseTarget((string) ($_GET['target'] ?? ''));
            if ($parsed === null) {
                throw new RuntimeException('Unbekanntes Chat-Ziel.');
            }
            [$tKind, $tId] = $parsed;
            $afterId = max(0, (int) ($_GET['after_id'] ?? 0));
            if ($tKind === 'user') {
                $partner = getMemberById($tId);
                if ($partner === null || $tId === $meId) {
                    throw new RuntimeException('Mitglied nicht gefunden.');
                }
                $msgs = chatConversation($meId, $tId, $afterId > 0 ? 100 : 200, $afterId);
                chatMarkRead($meId, $tId);
                $out['messages'] = chatApiFormatMessages($msgs, $meId, 'private');
                $typing = chatTypingUsers($meId, 'user', $tId);
                $out['typing'] = $typing !== [] ? $typing[0]['display_name'] . ' schreibt…' : '';
                $status = chatMemberOnlineStatus($partner);
                $out['meta'] = [
                    'kind' => 'user', 'id' => $tId,
                    'title' => (string) $partner['display_name'],
                    'username' => (string) $partner['username'],
                    'avatar' => (string) ($partner['avatar_url'] ?? ''),
                    'online' => $status['online'],
                    'subtitle' => $status['online'] ? 'online' : 'zuletzt online: ' . formatDate((string) $status['last_activity']),
                    'muted' => chatIsMuted($meId, $tId, null),
                    'can_delete_messages' => false, // privat: nur Chat ausblenden
                ];
                // Lesebestätigung für eigene Nachrichten (✓✓ bis zu dieser ID).
                try {
                    $rStmt = getPDO()->prepare('SELECT COALESCE(MAX(id), 0) FROM {private_messages} WHERE sender_id = :me AND recipient_id = :p AND is_read = 1');
                    $rStmt->execute([':me' => $meId, ':p' => $tId]);
                    $out['read_up_to'] = (int) $rStmt->fetchColumn();
                } catch (Throwable $ex) {
                    $out['read_up_to'] = 0;
                }
            } else {
                if (!chatIsGroupMember($meId, $tId)) {
                    throw new RuntimeException('Du bist kein Mitglied dieser Gruppe.');
                }
                $gStmt = getPDO()->prepare('SELECT * FROM {chat_groups} WHERE id = :id LIMIT 1');
                $gStmt->execute([':id' => $tId]);
                $group = $gStmt->fetch();
                if ($group === false) {
                    throw new RuntimeException('Gruppe nicht gefunden.');
                }
                $msgs = chatGroupMessages($tId, $afterId > 0 ? 100 : 200, $afterId);
                chatMarkGroupRead($meId, $tId);
                $out['messages'] = chatApiFormatMessages($msgs, $meId, 'group', $tId);
                $typing = chatTypingUsers($meId, 'group', $tId);
                $out['typing'] = $typing !== [] ? implode(', ', array_column($typing, 'display_name')) . ' schreibt…' : '';
                $members = chatGroupMembers($tId);
                $out['meta'] = [
                    'kind' => 'group', 'id' => $tId,
                    'title' => (string) $group['name'],
            'icon' => (string) ($group['icon'] ?? '👥'),
                    'avatar' => (string) ($group['image_path'] ?? ''),
                    'subtitle' => count($members) . ' Mitglieder' . (!empty($group['description']) ? ' · ' . (string) $group['description'] : ''),
                    'icon' => (string) ($group['icon'] ?? '💬'),
                    'muted' => chatIsMuted($meId, null, $tId),
                    // Eigene Gruppen-Nachrichten löschen: nur Mod/Admin.
                    'can_delete_messages' => memberCan($me, 'moderate.delete'),
                    'members' => array_map(static fn(array $m): array => [
                        'id' => (int) $m['id'], 'username' => (string) $m['username'],
                        'display_name' => (string) $m['display_name'],
                        'avatar' => (string) ($m['avatar_url'] ?? ''),
                        'role' => (string) ($m['role'] ?? 'member'),
                        'online' => chatMemberOnlineStatus($m)['online'],
                    ], $members),
                ];
                $out['read_up_to'] = 0;
            }
            break;

        case 'search_members':
            // v8.0: Mitgliedersuche für neuen Chat / Gruppe (nur aktive,
            // ohne mich, ohne Blockierte).
            $q = trim((string) ($_GET['q'] ?? ''));
            $out['members'] = [];
            if (mb_strlen($q) >= 2) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $stmt = getPDO()->prepare("SELECT id, username, display_name, avatar_url, last_activity FROM {members} WHERE status = 'active' AND id != :me AND (username LIKE :q OR display_name LIKE :q2) ORDER BY display_name ASC LIMIT 20");
                $stmt->execute([':me' => $meId, ':q' => $like, ':q2' => $like]);
                foreach ($stmt->fetchAll() as $row) {
                    if (isBlockedBetween($meId, (int) $row['id'])) {
                        continue;
                    }
                    $out['members'][] = [
                        'id' => (int) $row['id'], 'username' => (string) $row['username'],
                        'display_name' => (string) $row['display_name'],
                        'avatar' => (string) ($row['avatar_url'] ?? ''),
                        'online' => chatMemberOnlineStatus($row)['online'],
                    ];
                }
            }
            break;

        case 'create_group':
            // v8.0.2: Räume legt nur der Panel-Admin an (Admin →
            // Community → Chat-Räume). Mitglieder und Moderatoren
            // können über die API keine Räume erstellen — 403.
            throw new RuntimeException(chatRoomCreateDeniedMessage(), 403);

        case 'join_room':
            // v8.0.2: Öffentlichem Admin-Raum beitreten.
            $res = chatJoinPublicRoom($meId, (int) ($_POST['group_id'] ?? 0));
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['id'] = $res['id'];
            $out['msg'] = $res['msg'];
            $out['target'] = 'group:' . (int) $res['id'];
            break;

        case 'group_members':
            $groupId = (int) ($_GET['group_id'] ?? 0);
            if (!chatIsGroupMember($meId, $groupId)) {
                throw new RuntimeException('Du bist kein Mitglied dieser Gruppe.');
            }
            $out['members'] = array_map(static fn(array $m): array => [
                'id' => (int) $m['id'], 'username' => (string) $m['username'],
                'display_name' => (string) $m['display_name'],
                'avatar' => (string) ($m['avatar_url'] ?? ''),
                'role' => (string) ($m['role'] ?? 'member'),
                'online' => chatMemberOnlineStatus($m)['online'],
            ], chatGroupMembers($groupId));
            break;

        case 'delete':
        case 'delete_message':
            // v8.0 Lösch-Regeln (serverseitig erzwungen):
            // - privat: einzelne Nachrichten NIE löschen, nur die ganze
            //   Unterhaltung für mich ausblenden (target=user:ID).
            // - Gruppe: eigene Nachrichten dürfen Nutzer NICHT löschen,
            //   nur Mod/Admin (moderate.delete); gemeldete Nachrichten
            //   sind bis zur Moderation gesperrt (chatDeleteGroupMessage).
            $parsed = chatApiParseTarget((string) ($_POST['target'] ?? ''));
            $kind = (string) ($_POST['kind'] ?? '');
            if ($parsed !== null && $parsed[0] === 'user') {
                $res = chatDeleteChatTab($meId, $parsed[1]);
            } elseif ($kind === 'group' || ($parsed !== null && $parsed[0] === 'group')) {
                $res = chatDeleteGroupMessage($me, (int) ($_POST['id'] ?? 0));
            } elseif ($kind === 'private') {
                throw new RuntimeException('Einzelne Nachrichten können in privaten Chats nicht gelöscht werden — du kannst nur den ganzen Chat für dich ausblenden.');
            } else {
                throw new RuntimeException('Unbekanntes Lösch-Ziel.');
            }
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $out['msg'] = $res['msg'];
            break;

        default:
            throw new RuntimeException('Unbekannte Aktion.');
    }
} catch (Throwable $ex) {
    http_response_code($ex->getCode() === 403 ? 403 : 400);
    $out = ['ok' => false, 'error' => $ex->getMessage()];
}
echo json_encode($out);

/** Nachrichten für die Chat-Fenster formatieren (JSON). */
function chatApiFormatMessages(array $msgs, int $meId, string $kind, int $groupId = 0): array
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
    // v8.0: Antwort-Zitate auflösen (nur innerhalb derselben Unterhaltung).
    $quotes = [];
    $replyIds = [];
    foreach ($msgs as $m) {
        if (!empty($m['reply_to'])) {
            $replyIds[] = (int) $m['reply_to'];
        }
    }
    if ($replyIds !== []) {
        try {
            $placeholders = implode(',', array_fill(0, count($replyIds), '?'));
            if ($kind === 'private') {
                $stmt = getPDO()->prepare('SELECT pm.id, pm.message, pm.image_path, '
                    . (chatHasVoiceColumn('private_messages') ? 'pm.voice_path, ' : "'' AS voice_path, ")
                    . 's.display_name AS sender_display FROM {private_messages} pm JOIN {members} s ON s.id = pm.sender_id '
                    . 'WHERE pm.id IN (' . $placeholders . ') AND (pm.sender_id = ? OR pm.recipient_id = ?)');
                $stmt->execute([...$replyIds, $meId, $meId]);
            } elseif ($groupId > 0) {
                $stmt = getPDO()->prepare('SELECT gm.id, gm.message, gm.image_path, '
                    . (chatHasVoiceColumn('chat_group_messages') ? 'gm.voice_path, ' : "'' AS voice_path, ")
                    . 's.display_name AS sender_display FROM {chat_group_messages} gm JOIN {members} s ON s.id = gm.sender_id '
                    . 'WHERE gm.id IN (' . $placeholders . ') AND gm.group_id = ?');
                $stmt->execute([...$replyIds, $groupId]);
            } else {
                $stmt = null;
            }
            if ($stmt !== null) {
                foreach ($stmt->fetchAll() as $q) {
                    $qText = trim((string) $q['message']);
                    if ($qText === '' && !empty($q['voice_path'])) {
                        $qText = '🎤 Sprachnachricht';
                    } elseif ($qText === '' && !empty($q['image_path'])) {
                        $qText = '📷 Bild';
                    }
                    $quotes[(int) $q['id']] = [
                        'sender' => (string) $q['sender_display'],
                        'text' => mb_strlen($qText) > 120 ? mb_substr($qText, 0, 117) . '…' : $qText,
                    ];
                }
            }
        } catch (Throwable $ex) {
        }
    }
    // v8.0/v8.0.1: Reaktionen gesammelt laden (privat + Gruppe,
    // 6 Emojis) + meine eigene — Leiste und Chat-Seite zeigen dieselben.
    $reactionsByMsg = [];
    $myReactionByMsg = [];
    if (($kind === 'private' || $kind === 'group') && $msgs !== []) {
        try {
            $msgIds = array_map(static fn(array $m): int => (int) $m['id'], $msgs);
            $placeholders = implode(',', array_fill(0, count($msgIds), '?'));
            $reactionTable = $kind === 'group' ? '{chat_group_message_reactions}' : '{message_reactions}';
            $stmt = getPDO()->prepare('SELECT message_id, member_id, reaction FROM ' . $reactionTable . ' WHERE message_id IN (' . $placeholders . ')');
            $stmt->execute($msgIds);
            foreach ($stmt->fetchAll() as $r) {
                $mid = (int) $r['message_id'];
                $reactionsByMsg[$mid][(string) $r['reaction']] = ($reactionsByMsg[$mid][(string) $r['reaction']] ?? 0) + 1;
                if ((int) $r['member_id'] === $meId) {
                    $myReactionByMsg[$mid] = (string) $r['reaction'];
                }
            }
        } catch (Throwable $ex) {
        }
    }
    foreach ($msgs as $m) {
        $item = [
            'id' => (int) $m['id'],
            'mine' => (int) $m['sender_id'] === $meId,
            'sender_id' => (int) $m['sender_id'],
            'sender' => $m['sender_display'],
            'chat_color' => $chatColors[(int) $m['sender_id']] ?? '',
            'avatar' => (string) ($m['sender_avatar'] ?? ''),
            'text' => $m['message'],
            // v7.1: deutsches Datum + Uhrzeit ("10.12.2026, 03:06"), kein ISO.
            'at' => date('d.m.Y, H:i', strtotime((string) $m['created_at'])),
            'time' => date('H:i', strtotime((string) $m['created_at'])),
            'ts' => strtotime((string) $m['created_at']),
            'edited' => !empty($m['edited_at']),
            'image' => $m['image_path'] ?? '',
            // v8.0: Sprachnachricht (Spalte kann vor der Migration fehlen).
            'voice' => (string) ($m['voice_path'] ?? ''),
            'reply_to' => (int) ($m['reply_to'] ?? 0),
            'quote' => $quotes[(int) ($m['reply_to'] ?? 0)] ?? null,
        ];
        if ($kind === 'private') {
            $item['read'] = (int) ($m['is_read'] ?? 0) === 1;
            $item['read_at'] = !empty($m['read_at']) ? date('H:i', strtotime((string) $m['read_at'])) : null;
        }
        $item['reactions'] = $reactionsByMsg[(int) $m['id']] ?? [];
        $item['my_reaction'] = $myReactionByMsg[(int) $m['id']] ?? '';
        $out[] = $item;
    }
    return $out;
}

/** v8.0: Ziel parsen — user:ID | group:ID (alt u:ID | g:ID). */
function chatApiParseTarget(string $target): ?array
{
    if (preg_match('/^(user|group|u|g):(\d+)$/', trim($target), $m)) {
        return [($m[1] === 'user' || $m[1] === 'u') ? 'user' : 'group', (int) $m[2]];
    }
    return null;
}

/** v8.0: Vorschau-Text einer Nachricht (Bild/Sprache statt leerem Text). */
function chatApiPreview(array $row): string
{
    $text = trim((string) ($row['message'] ?? ''));
    if ($text !== '') {
        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77) . '…' : $text;
    }
    if (!empty($row['voice_path'])) {
        return '🎤 Sprachnachricht';
    }
    if (!empty($row['image_path'])) {
        return '📷 Bild';
    }
    return '';
}

/** v8.0: Listen-Zeit — heute Uhrzeit, gestern „Gestern“, sonst Datum. */
function chatApiListTime(string $createdAt): string
{
    $ts = strtotime($createdAt);
    if ($ts === false) {
        return '';
    }
    if (date('Y-m-d', $ts) === date('Y-m-d')) {
        return date('H:i', $ts);
    }
    if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day'))) {
        return 'Gestern';
    }
    return date('d.m.Y', $ts);
}

/** v8.0: Chat-Liste der Chat-App (privat + Gruppen gemischt). */
function chatApiChatList(int $meId): array
{
    $list = [];
    foreach (chatInbox($meId) as $conv) {
        $last = $conv['last'];
        $preview = chatApiPreview($last);
        if ((int) $last['sender_id'] === $meId && $preview !== '') {
            $preview = 'Du: ' . $preview;
        }
        $list[] = [
            'kind' => 'user',
            'id' => (int) $conv['partner_id'],
            'target' => 'user:' . (int) $conv['partner_id'],
            'title' => (string) $conv['display_name'],
            'username' => (string) $conv['username'],
            'avatar' => (string) ($conv['avatar_url'] ?? ''),
            'preview' => $preview,
            'time' => chatApiListTime((string) $last['created_at']),
            'ts' => strtotime((string) $last['created_at']),
            'unread' => (int) $conv['unread'],
            'muted' => (bool) $conv['muted'],
            'archived' => (bool) $conv['archived'],
        ];
    }
    foreach (chatMyGroups($meId) as $group) {
        $groupId = (int) $group['id'];
        $preview = (int) $group['member_count'] . ' Mitglieder';
        $ts = strtotime((string) $group['created_at']);
        $unread = 0;
        try {
            $stmt = getPDO()->prepare('SELECT gm.*, s.display_name AS sender_display FROM {chat_group_messages} gm JOIN {members} s ON s.id = gm.sender_id WHERE gm.group_id = :g ORDER BY gm.created_at DESC, gm.id DESC LIMIT 1');
            $stmt->execute([':g' => $groupId]);
            $last = $stmt->fetch();
            if ($last !== false) {
                $preview = ((int) $last['sender_id'] === $meId ? 'Du' : (string) $last['sender_display']) . ': ' . chatApiPreview($last);
                $ts = strtotime((string) $last['created_at']);
            }
            $uStmt = getPDO()->prepare('SELECT COUNT(*) FROM {chat_group_messages} WHERE group_id = :g AND sender_id != :m AND id > (SELECT COALESCE(MAX(last_read_message_id), 0) FROM {chat_group_reads} WHERE member_id = :m2 AND group_id = :g2)');
            $uStmt->execute([':g' => $groupId, ':m' => $meId, ':m2' => $meId, ':g2' => $groupId]);
            $unread = (int) $uStmt->fetchColumn();
        } catch (Throwable $ex) {
        }
        $list[] = [
            'kind' => 'group',
            'id' => $groupId,
            'target' => 'group:' . $groupId,
            'title' => (string) $group['name'],
            'username' => '',
            'avatar' => (string) ($group['image_path'] ?? ''),
            'preview' => $preview,
            'time' => $ts !== false ? chatApiListTime(date('Y-m-d H:i:s', $ts)) : '',
            'ts' => $ts,
            'unread' => $unread,
            'muted' => chatIsMuted($meId, null, $groupId),
            'archived' => chatIsArchived($meId, null, $groupId),
            'member_count' => (int) $group['member_count'],
        ];
    }
    usort($list, static fn(array $a, array $b): int => ((int) $b['ts']) <=> ((int) $a['ts']));
    return $list;
}

/** Mitglied per ID laden (für API-Ziele). */
function getMemberById(int $id): ?array
{
    $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}
