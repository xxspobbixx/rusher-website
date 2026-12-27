<?php
// v8.1.0: Chat-API (JSON) — EIN Endpunkt für Chat-Seite (chat.php) und
// Chat-Leiste, neues Chat-System (includes/chat.php). Nur eingeloggte
// Mitglieder, POST nur mit CSRF-Token (Feld csrf_token oder Header
// X-CSRF-Token). Fehler: {ok:false,error:'Deutsch'} + HTTP-Code.
//
// GET  action=bootstrap
//        → {me, conversations:{rooms,privates,all}, conversations_all:[…],
//           public_rooms, online,
//           badges, csrf_token}
// GET  action=messages&conv=room:ID|user:ID&after=ID&before=ID&limit=N
//        → {messages:[…], typing:[…], conv_info, has_more_before}
//        (alte conv group:ID wird als room:ID gelesen; Lesen markiert
//         NICHT automatisch — dafür POST action=read)
// GET  action=members&room=ID        → {members:[…], room}
// GET  action=search_members&q=…     → {results:[…]}
// GET  action=search_messages&q=…    → {results:[…]}
// GET  action=badges                 → {badges:{private,rooms,total,…}}
// POST action=send (multipart: conv, body, reply_to, image, voice)
// POST action=edit|delete|react|report (message_id, body/emoji/reason)
// POST action=typing|read|join|leave|mute_pref|archive|hide (conv bzw. room)
// Räume erstellen können Mitglieder NICHT (nur Admin-Panel, v8.0.2-Regel):
// action=create_room/create_group → 403.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v8.7.0: Chat-Badges bei Aktionen
require_once __DIR__ . '/includes/chat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function chatApiOut(array $out, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

function chatApiError(string $error, int $code = 400): void
{
    chatApiOut(['ok' => false, 'error' => $error], $code);
}

$me = currentMember();
if ($me === null) {
    chatApiError('Bitte einloggen.', 401);
}
$meId = (int) $me['id'];
if (function_exists('memberCan') && array_key_exists('nachrichten', permissionList()) && !memberCan($me, 'nachrichten')) {
    chatApiError(memberCanError($me, 'nachrichten'), 403);
}

$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string) ($_REQUEST['action'] ?? '');

/** conv-Parameter aus Request (conv|target|chat), normalisiert oder Fehler. */
function chatApiConv(): array
{
    $raw = (string) ($_REQUEST['conv'] ?? ($_REQUEST['target'] ?? ($_REQUEST['chat'] ?? '')));
    $parsed = chatParseConv($raw);
    if ($parsed === null) {
        chatApiError('Unbekannte Unterhaltung.', 400);
    }
    return $parsed;
}

try {
    if ($method === 'POST') {
        // CSRF als JSON-Fehler (csrf_check() würde Plain-Text ausgeben).
        if (function_exists('postBodyTooLarge') && postBodyTooLarge()) {
            chatApiError('Die hochgeladene Datei ist zu groß für den Server (post_max_size). Bitte eine kleinere Datei wählen.', 413);
        }
        $sent = (string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if ($sent === '' || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $sent)) {
            chatApiError('Ungültiges CSRF-Token — bitte die Seite neu laden.', 403);
        }
    }

    // v8.2.0: Bridges beim Polling synchronisieren (Plugin drosselt selbst,
    // max. alle 5 s, Fehler nie fatal — kein Daemon nötig).
    if (in_array($action, ['bootstrap', 'messages', 'badges'], true) && function_exists('chatBridgesSyncThrottled')) {
        try {
            chatBridgesSyncThrottled();
        } catch (Throwable $ex) {
        }
    }

    switch ($action) {
        case 'bootstrap': {
            if ($method !== 'GET') {
                chatApiError('Nur GET erlaubt.', 405);
            }
            chatApiOut([
                'ok' => true,
                'me' => [
                    'id' => $meId,
                    'username' => (string) $me['username'],
                    'display_name' => (string) $me['display_name'],
                    'avatar_url' => (string) ($me['avatar_url'] ?? ''),
                    'role' => (string) ($me['role'] ?? 'member'),
                    'is_moderator' => chatIsSiteModerator($me),
                    'chat_banned' => chatSenderIsBanned($meId),
                ],
                'conversations' => ($convAll = chatConversations($me)),
                // v8.1.1: flache Liste zusätzlich (JS normalisiert beides).
                'conversations_all' => array_values($convAll['all'] ?? []),
                'public_rooms' => array_values(chatPublicRooms($meId)),
                'online' => array_values(chatOnlineMembers($meId, 30)),
                'badges' => chatUnreadCounts($meId),
                'csrf_token' => csrf_token(),
            ]);
        }

        case 'messages': {
            if ($method !== 'GET') {
                chatApiError('Nur GET erlaubt.', 405);
            }
            $parsed = chatApiConv();
            $result = chatMessages(
                $me,
                $parsed['key'],
                max(0, (int) ($_GET['after'] ?? 0)),
                max(0, (int) ($_GET['before'] ?? 0)),
                (int) ($_GET['limit'] ?? 50)
            );
            if (!($result['ok'] ?? false)) {
                chatApiError((string) ($result['error'] ?? 'Fehler.'), (int) ($result['code'] ?? 400));
            }
            $result['badges'] = chatUnreadCounts($meId);
            chatApiOut($result);
        }

        case 'members': {
            if ($method !== 'GET') {
                chatApiError('Nur GET erlaubt.', 405);
            }
            $roomId = (int) ($_GET['room'] ?? 0);
            if ($roomId <= 0 && isset($_GET['conv'])) {
                $parsed = chatApiConv();
                $roomId = $parsed['kind'] === 'room' ? $parsed['id'] : 0;
            }
            $room = chatRoomById($roomId);
            if ($room === null) {
                chatApiError('Raum nicht gefunden.', 404);
            }
            if (!chatCanReadConv($meId, ['kind' => 'room', 'id' => $roomId, 'key' => 'room:' . $roomId])) {
                chatApiError('Dieser Raum ist privat — der Admin muss dich einladen.', 403);
            }
            $members = chatRoomMembers($roomId,$meId);
            chatApiOut([
                'ok' => true,
                'room' => chatRoomShape($room, ['member_count' => count($members), 'joined' => chatIsRoomMember($meId, $roomId), 'my_role' => chatRoomRole($meId, $roomId)]),
                'members' => $members,
            ]);
        }

        case 'search_members': {
            chatApiOut(['ok' => true, 'results' => chatSearchMembers($me, (string) ($_GET['q'] ?? ''), (int) ($_GET['limit'] ?? 20))]);
        }

        case 'search_messages': {
            chatApiOut(['ok' => true, 'results' => chatSearchMessages($me, (string) ($_GET['q'] ?? ''), (int) ($_GET['limit'] ?? 50))]);
        }

        case 'gifs': {
            if ($method !== 'GET') {
                chatApiError('Nur GET erlaubt.', 405);
            }
            // Rate-Limit: max. 30 GIF-Anfragen pro Minute und Mitglied.
            $now = time();
            $hits = array_values(array_filter((array) ($_SESSION['gif_hits'] ?? []), static fn($ts) => $ts > $now - 60));
            if (count($hits) >= 30) {
                chatApiError('Zu viele GIF-Anfragen — bitte kurz warten.', 429);
            }
            $hits[] = $now;
            $_SESSION['gif_hits'] = $hits;
            $res = chatGiphyFetch((string) ($_GET['q'] ?? ''));
            if (!($res['ok'] ?? false)) {
                chatApiError((string) ($res['error'] ?? 'GIFs konnten nicht geladen werden.'), 502);
            }
            chatApiOut(['ok' => true, 'configured' => (bool) $res['configured'], 'results' => $res['results']]);
        }

        case 'badges': {
            chatApiOut(['ok' => true, 'badges' => chatUnreadCounts($meId), 'online' => chatOnlineMembers($meId, 30)]);
        }

        case 'create_room':
        case 'create_group': {
            chatApiError(chatRoomCreateDeniedMessage(), 403);
        }

        case 'send': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $parsed = chatApiConv();
            $imagePath = '';
            $voicePath = '';
            $imageFile = $_FILES['image'] ?? ($_FILES['bild'] ?? null);
            if (is_array($imageFile)) {
                $up = chatHandleImageUpload($imageFile, $meId);
                if (!($up['ok'] ?? false)) {
                    chatApiError((string) $up['error'], 422);
                }
                $imagePath = (string) $up['path'];
            }
            $voiceFile = $_FILES['voice'] ?? ($_FILES['sprache'] ?? ($_FILES['audio'] ?? null));
            if (is_array($voiceFile)) {
                $up = chatHandleVoiceUpload($voiceFile, $meId);
                if (!($up['ok'] ?? false)) {
                    if ($imagePath !== '') {
                        @unlink(__DIR__ . '/' . $imagePath);
                    }
                    chatApiError((string) $up['error'], 422);
                }
                $voicePath = (string) $up['path'];
            }
            $filePath = '';
            $fileName = '';
            $fileSize = 0;
            $attachFile = $_FILES['file'] ?? ($_FILES['datei'] ?? null);
            if (is_array($attachFile)) {
                $up = chatHandleFileUpload($attachFile, $meId);
                if (!($up['ok'] ?? false)) {
                    chatApiError((string) $up['error'], 422);
                }
                $filePath = (string) $up['path'];
                $fileName = (string) $up['name'];
                $fileSize = (int) $up['size'];
            }
            $gifUrl = trim((string) ($_POST['gif_url'] ?? ''));
            if ($gifUrl !== '') {
                if (!chatGifValidateUrl($gifUrl)) {
                    chatApiError('Dieses GIF ist nicht erlaubt (nur Giphy-GIFs).', 422);
                }
                $imagePath = $gifUrl;
            }
            $body = (string) ($_POST['body'] ?? ($_POST['text'] ?? ($_POST['message'] ?? '')));
            $replyTo = (int) ($_POST['reply_to'] ?? 0) ?: null;
            $result = chatSendMessage($me, $parsed['key'], $body, $replyTo, $imagePath, $voicePath, $filePath, $fileName, $fileSize);
            if (!($result['ok'] ?? false)) {
                // Hochgeladene Dateien nicht verwaist liegen lassen.
                if ($imagePath !== '') {
                    @unlink(__DIR__ . '/' . $imagePath);
                }
                if ($voicePath !== '') {
                    @unlink(__DIR__ . '/' . $voicePath);
                }
                if ($filePath !== '') {
                    @unlink(__DIR__ . '/' . $filePath);
                }
                chatApiError((string) ($result['error'] ?? 'Senden fehlgeschlagen.'), 422);
            }
            $result['badges'] = chatUnreadCounts($meId);
            chatApiOut($result);
        }

        case 'edit': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $result = chatEditMessage($me, (int) ($_POST['message_id'] ?? ($_POST['id'] ?? 0)),
                (string) ($_POST['body'] ?? ($_POST['text'] ?? '')));
            if (!($result['ok'] ?? false)) {
                chatApiError((string) $result['error'], 422);
            }
            chatApiOut($result);
        }

        case 'delete': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $result = chatDeleteMessage($me, (int) ($_POST['message_id'] ?? ($_POST['id'] ?? 0)));
            if (!($result['ok'] ?? false)) {
                chatApiError((string) $result['error'], 403);
            }
            chatApiOut($result);
        }

        case 'react': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $result = chatReact($me, (int) ($_POST['message_id'] ?? ($_POST['id'] ?? 0)),
                (string) ($_POST['emoji'] ?? ($_POST['reaction'] ?? ($_POST['reaktion'] ?? ''))));
            if (!($result['ok'] ?? false)) {
                chatApiError((string) $result['error'], 422);
            }
            chatApiOut($result);
        }

        case 'pin': {
            if ($method !== 'POST') chatApiError('Nur POST erlaubt.', 405);
            $result = chatPinMessage($me, (int) ($_POST['message_id'] ?? ($_POST['id'] ?? 0)), (($_POST['pin'] ?? '1') !== '0'));
            if (!($result['ok'] ?? false)) chatApiError((string) $result['error'], 422);
            chatApiOut($result);
        }

        case 'report': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $result = chatReportMessage($me, (int) ($_POST['message_id'] ?? ($_POST['id'] ?? 0)),
                (string) ($_POST['reason'] ?? ($_POST['grund'] ?? '')),
                (string) ($_POST['category'] ?? ($_POST['kategorie'] ?? '')));
            if (!($result['ok'] ?? false)) {
                chatApiError((string) $result['error'], 422);
            }
            chatApiOut($result);
        }

        case 'typing': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $parsed = chatApiConv();
            chatTypingSet($me, $parsed['key']);
            chatApiOut(['ok' => true, 'typing' => chatTypingGet($me, $parsed['key'])]);
        }

        case 'read': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $parsed = chatApiConv();
            chatMarkRead($me, $parsed['key'], (int) ($_POST['up_to'] ?? 0) ?: null);
            chatApiOut(['ok' => true, 'badges' => chatUnreadCounts($meId)]);
        }

        case 'join': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $roomId = (int) ($_POST['room'] ?? 0);
            if ($roomId <= 0) {
                $parsed = chatApiConv();
                $roomId = $parsed['kind'] === 'room' ? $parsed['id'] : 0;
            }
            $result = chatJoinRoom($me, $roomId);
            if (!($result['ok'] ?? false)) {
                chatApiError((string) $result['error'], 403);
            }
            $result['conversations'] = chatConversations($me);
            $result['badges'] = chatUnreadCounts($meId);
            chatApiOut($result);
        }

        case 'leave': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $roomId = (int) ($_POST['room'] ?? 0);
            if ($roomId <= 0) {
                $parsed = chatApiConv();
                $roomId = $parsed['kind'] === 'room' ? $parsed['id'] : 0;
            }
            $result = chatLeaveRoom($me, $roomId);
            if (!($result['ok'] ?? false)) {
                chatApiError((string) $result['error'], 422);
            }
            $result['conversations'] = chatConversations($me);
            $result['badges'] = chatUnreadCounts($meId);
            chatApiOut($result);
        }

        case 'mute_pref':
        case 'mute':
        case 'archive': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $parsed = chatApiConv();
            $field = $action === 'archive' ? 'archived' : 'muted';
            $value = isset($_POST['value']) && $_POST['value'] !== ''
                ? filter_var($_POST['value'], FILTER_VALIDATE_BOOLEAN)
                : null;
            $result = chatPrefSet($meId, $parsed['key'], $field, $value);
            if (!($result['ok'] ?? false)) {
                chatApiError((string) $result['error'], 422);
            }
            $result['badges'] = chatUnreadCounts($meId);
            chatApiOut($result);
        }

        case 'hide': {
            if ($method !== 'POST') {
                chatApiError('Nur POST erlaubt.', 405);
            }
            $parsed = chatApiConv();
            $result = chatHideConversation($meId, $parsed['key']);
            if (!($result['ok'] ?? false)) {
                chatApiError((string) $result['error'], 422);
            }
            $result['conversations'] = chatConversations($me);
            $result['badges'] = chatUnreadCounts($meId);
            chatApiOut($result);
        }

        default: {
            chatApiError('Unbekannte Aktion.', 400);
        }
    }
} catch (Throwable $ex) {
    chatApiError('Chat-Fehler — bitte später erneut versuchen.', 500);
}
