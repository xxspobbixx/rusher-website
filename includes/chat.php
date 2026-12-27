<?php
// v8.1.0: Neues Chat-System — EIN System für Chat-Seite (chat.php) und
// Chat-Leiste, gleiche API (chat-api.php), gleiche Tabellen:
//   chat_rooms / chat_room_members   Räume (nur Admin legt an, öffentliche
//                                    Räume kann jedes Mitglied betreten)
//   chat_messages                    Raum- ODER Privat-Nachricht (genau
//                                    eines von room_id/recipient_id gesetzt)
//   chat_reactions / chat_reads / chat_typing / chat_prefs
//   chat_sanctions (Mute/Ban) / chat_reports / chat_bot_log
// Shoutbox + alte private_messages/chat_groups-Tabellen sind weg
// (Migration v8.1.0 übernimmt Gruppen- + Privat-Verlauf, Shoutbox nicht).
//
// Regeln:
// - Raum-Nachricht nur als Raum-Mitglied (erst beitreten, kein Auto-Join).
// - Gesperrter Raum (is_locked): nur Raum-Mod/Owner, Site-Mod/Admin, Bot.
// - Slowmode je Raum (Sekunden), Bypass für Mod/Admin/Owner/Bot.
// - Sanktionen (chat_sanctions mute/ban, global oder je Raum) und
//   members.chat_banned blockieren das Senden; Ban blockiert auch Beitritt.
// - Privat: Blockliste (blocks, beide Richtungen) sperrt den Versand.
// - Bearbeiten: nur eigene Nachricht, innerhalb von 15 Minuten.
// - Löschen: privat nur eigene; im Raum nur Mod/Admin (Florian-Regel:
//   eigene Raum-Nachrichten löschen Mitglieder NICHT). Gemeldete
//   Nachrichten kann der Autor weder löschen noch bearbeiten.
// - Erwähnungen (@username) im Raum benachrichtigen nur Raum-Mitglieder,
//   private Nachrichten benachrichtigen den Empfänger (außer stumm).
//   Raum-Nachrichten ohne Erwähnung erzeugen KEINE Glocke (kein Spam).
// - Bot-Hooks (Plugin Hilfe-Chatbot): hilfeBotChatModerate($ctx) VOR dem
//   Speichern (Rückgabe string|['ok'=>false,'error'=>…] = blockiert),
//   hilfeBotChatMessage($ctx) DANACH (mit message_id), dazu
//   hilfeBotRoomJoined($roomId, $memberId) beim Beitritt. $ctx:
//   kind 'room'|'private', room_id, recipient_id, sender_id,
//   message_id (nur post), text, image_path, voice_path, reply_to.
//   Fehler im Plugin brechen das Senden nie ab; Bot-eigene Nachrichten
//   lösen keine Hooks aus (keine Schleifen).
// - Bridges (Plugin chat-bridges, v8.2.0): chatBridgesAfterMessage(ctx)
//   nach dem Speichern (nur Raum, nur source 'web', nie Bot/Bridge —
//   keine Schleifen), chatBridgeInsertMessage() für eingehende
//   Discord-/Telegram-Nachrichten (source/external_id/author_name,
//   Dedupe über Unique-Index), chatBridgesSyncThrottled() wird von
//   chat-api.php beim Polling aufgerufen.
// - Ungelesen exakt über chat_reads (last_read_message_id je conv_key
//   'room:ID'|'user:ID'); stummgeschaltete Unterhaltungen zählen nicht
//   in die Badges (chatUnreadCounts), bleiben aber in der Liste sichtbar.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/security.php';       // floodCheck()
require_once __DIR__ . '/link_security.php';  // linkCheckText()
require_once __DIR__ . '/notifications.php';  // notifyMember()
require_once __DIR__ . '/permissions.php';    // memberCan()
require_once __DIR__ . '/report_reasons.php'; // v8.3.1: Melde-Grund-Kategorien

/* ================= Grundhelfer ================= */

/** conv_key bauen: 'room:ID' oder 'user:ID'. */
function chatConvKey(string $kind, int $id): string
{
    return ($kind === 'room' ? 'room:' : 'user:') . $id;
}

/**
 * conv_key parsen. Akzeptiert neu 'room:ID'/'user:ID' und alt
 * 'group:ID'/'u:ID'/'g:ID' (alte Links chat.php?chat=group:ID).
 * Rückgabe ['kind'=>'room'|'private','id'=>int,'key'=>'room:ID'] oder null.
 */
function chatParseConv(string $conv): ?array
{
    $conv = trim($conv);
    if (preg_match('/^(room|group|g):(\d+)$/', $conv, $m) === 1 && (int) $m[2] > 0) {
        return ['kind' => 'room', 'id' => (int) $m[2], 'key' => 'room:' . (int) $m[2]];
    }
    if (preg_match('/^(user|u):(\d+)$/', $conv, $m) === 1 && (int) $m[2] > 0) {
        return ['kind' => 'private', 'id' => (int) $m[2], 'key' => 'user:' . (int) $m[2]];
    }
    return null;
}

/** Mitglied-Zeile laden (oder null). */
function chatMemberRow(int $memberId): ?array
{
    if ($memberId <= 0) {
        return null;
    }
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $memberId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/** $me kann Mitglied-Array oder ID sein → ID. */
function chatMeId(array|int $me): int
{
    return is_array($me) ? (int) ($me['id'] ?? 0) : $me;
}

/** Raum-Zeile laden (oder null). */
function chatRoomById(int $roomId): ?array
{
    if ($roomId <= 0) {
        return null;
    }
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {chat_rooms} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $roomId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/** Rolle im Raum ('member'|'moderator'|'owner') oder null = kein Mitglied. */
function chatRoomRole(int $memberId, int $roomId): ?string
{
    try {
        $stmt = getPDO()->prepare('SELECT role FROM {chat_room_members} WHERE room_id = :r AND member_id = :m LIMIT 1');
        $stmt->execute([':r' => $roomId, ':m' => $memberId]);
        $role = $stmt->fetchColumn();
        return $role === false ? null : (string) $role;
    } catch (Throwable $ex) {
        return null;
    }
}

function chatIsRoomMember(int $memberId, int $roomId): bool
{
    return chatRoomRole($memberId, $roomId) !== null;
}

/** Site-Mod/Admin? (members.role oder Berechtigung moderate.delete/.chat) */
function chatIsSiteModerator(array|int $me): bool
{
    $row = is_array($me) ? $me : chatMemberRow($me);
    if ($row === null) {
        return false;
    }
    if (in_array((string) ($row['role'] ?? 'member'), ['moderator', 'admin'], true)) {
        return true;
    }
    return function_exists('memberCan')
        && (memberCan($row, 'moderate.delete') || memberCan($row, 'moderate.chat'));
}

/** Darf $me im Raum moderieren (Raum-Mod/Owner oder Site-Mod/Admin)? */
function chatCanModerateRoom(array|int $me, int $roomId): bool
{
    $role = chatRoomRole(chatMeId($me), $roomId);
    if ($role === 'moderator' || $role === 'owner') {
        return true;
    }
    return chatIsSiteModerator($me);
}

/** Blockiert (blocks, beide Richtungen)? */
function chatIsBlockedBetween(int $a, int $b): bool
{
    if ($a <= 0 || $b <= 0 || $a === $b) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {blocks} WHERE (blocker_id = :a1 AND blocked_id = :b1) OR (blocker_id = :a2 AND blocked_id = :b2)');
        $stmt->execute([':a1' => $a, ':b1' => $b, ':a2' => $b, ':b2' => $a]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Hilfe-Chatbot-Mitglied finden (Bio-Marker des Plugins), 0 = keins. */
function chatBotMemberId(): int
{
    try {
        $stmt = getPDO()->prepare("SELECT id FROM {members} WHERE bio LIKE 'Hilfe-Chatbot%' ORDER BY id ASC LIMIT 1");
        $stmt->execute();
        return (int) ($stmt->fetchColumn() ?: 0);
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Chat-Sperre (members.chat_banned) — gilt für Räume und privat. */
function chatSenderIsBanned(int $senderId): bool
{
    try {
        $stmt = getPDO()->prepare('SELECT chat_banned FROM {members} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $senderId]);
        return (int) ($stmt->fetchColumn() ?: 0) === 1;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Einheitliche Ablehnung für Mitglieder-Raum-Erstellung (v8.0.2-Regel). */
function chatRoomCreateDeniedMessage(): string
{
    return 'Chat-Räume kann nur der Admin anlegen.';
}

/* ================= Sanktionen (Mute/Ban) ================= */

/**
 * Aktive Sanktion prüfen. Rückgabe: deutsche Fehlermeldung oder null.
 * $roomId null = nur globale Sanktionen (+ members.chat_banned).
 */
function chatSanctionCheck(int $memberId, ?int $roomId = null): ?string
{
    if ($memberId > 0 && $memberId === chatBotMemberId()) {
        return null; // Bot wird nie sanktioniert.
    }
    if (chatSenderIsBanned($memberId)) {
        return 'Du bist für den Chat gesperrt. Wende dich bei Fragen an die Moderation.';
    }
    try {
        $sql = 'SELECT kind, reason, expires_at FROM {chat_sanctions}'
            . ' WHERE member_id = :m AND (expires_at IS NULL OR expires_at > NOW())'
            . ' AND (room_id IS NULL' . ($roomId !== null ? ' OR room_id = :r' : '') . ')'
            . " ORDER BY (kind = 'ban') DESC, created_at DESC LIMIT 1";
        $stmt = getPDO()->prepare($sql);
        $params = [':m' => $memberId];
        if ($roomId !== null) {
            $params[':r'] = $roomId;
        }
        $stmt->execute($params);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $until = !empty($row['expires_at'])
            ? ' bis ' . date('d.m.Y, H:i', strtotime((string) $row['expires_at'])) . ' Uhr'
            : '';
        $reason = trim((string) ($row['reason'] ?? '')) !== '' ? ' Grund: ' . trim((string) $row['reason']) : '';
        return $row['kind'] === 'ban'
            ? 'Du bist für diesen Chat gesperrt' . $until . '.' . $reason
            : 'Du bist stummgeschaltet' . $until . ' und kannst gerade nicht schreiben.' . $reason;
    } catch (Throwable $ex) {
        return null; // Tabelle fehlt (Migration offen) → nicht blockieren.
    }
}

/** Nur Ban (kein Mute)? Für Beitritt öffentlicher Räume. */
function chatHasActiveBan(int $memberId, ?int $roomId = null): bool
{
    if (chatSenderIsBanned($memberId)) {
        return true;
    }
    try {
        $sql = "SELECT COUNT(*) FROM {chat_sanctions} WHERE member_id = :m AND kind = 'ban'"
            . ' AND (expires_at IS NULL OR expires_at > NOW())'
            . ' AND (room_id IS NULL' . ($roomId !== null ? ' OR room_id = :r' : '') . ')';
        $stmt = getPDO()->prepare($sql);
        $params = [':m' => $memberId];
        if ($roomId !== null) {
            $params[':r'] = $roomId;
        }
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/**
 * Sanktion verhängen (Admin/Bot). $roomId null = global.
 * Raum-Ban entfernt zusätzlich die Raum-Mitgliedschaft.
 */
function chatAddSanction(int $memberId, ?int $roomId, string $kind, string $reason = '', ?string $expiresAt = null, int $createdBy = 0): array
{
    if (!in_array($kind, ['mute', 'ban'], true) || $memberId <= 0) {
        return ['ok' => false, 'error' => 'Unbekannte Sanktion.'];
    }
    if ($memberId === chatBotMemberId()) {
        return ['ok' => false, 'error' => 'Der Bot kann nicht sanktioniert werden.'];
    }
    try {
        $pdo = getPDO();
        $pdo->prepare('INSERT INTO {chat_sanctions} (member_id, room_id, kind, reason, expires_at, created_by) VALUES (:m, :r, :k, :reason, :exp, :by)')
            ->execute([':m' => $memberId, ':r' => $roomId, ':k' => $kind, ':reason' => mb_substr(trim($reason), 0, 255), ':exp' => $expiresAt, ':by' => $createdBy]);
        $id = (int) $pdo->lastInsertId();
        if ($kind === 'ban' && $roomId !== null) {
            $pdo->prepare('DELETE FROM {chat_room_members} WHERE room_id = :r AND member_id = :m')
                ->execute([':r' => $roomId, ':m' => $memberId]);
        }
        return ['ok' => true, 'id' => $id, 'msg' => $kind === 'ban' ? 'Mitglied gesperrt.' : 'Mitglied stummgeschaltet.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Sanktionen sind noch nicht eingerichtet (Migration fehlt).'];
    }
}

/** Sanktion aufheben (löschen). */
function chatLiftSanction(int $sanctionId): array
{
    try {
        $stmt = getPDO()->prepare('DELETE FROM {chat_sanctions} WHERE id = :id');
        $stmt->execute([':id' => $sanctionId]);
        return $stmt->rowCount() > 0
            ? ['ok' => true, 'msg' => 'Sanktion aufgehoben.']
            : ['ok' => false, 'error' => 'Sanktion nicht gefunden.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Sanktionen sind noch nicht eingerichtet (Migration fehlt).'];
    }
}

/** Aktive Sanktionen (Admin-Liste), optional je Mitglied. */
function chatActiveSanctions(?int $memberId = null, int $limit = 100): array
{
    try {
        $sql = 'SELECT s.*, m.username, m.display_name, r.name AS room_name, cb.display_name AS created_by_name'
            . ' FROM {chat_sanctions} s JOIN {members} m ON m.id = s.member_id'
            . ' LEFT JOIN {chat_rooms} r ON r.id = s.room_id'
            . ' LEFT JOIN {members} cb ON cb.id = s.created_by'
            . ' WHERE (s.expires_at IS NULL OR s.expires_at > NOW())'
            . ($memberId !== null ? ' AND s.member_id = :m' : '')
            . ' ORDER BY s.created_at DESC LIMIT :lim';
        $stmt = getPDO()->prepare($sql);
        if ($memberId !== null) {
            $stmt->bindValue(':m', $memberId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Bot-Log schreiben (chat_bot_log, Fehler nie fatal). */
function chatBotLog(string $action, ?int $memberId = null, ?int $roomId = null, string $detail = ''): void
{
    try {
        getPDO()->prepare('INSERT INTO {chat_bot_log} (action, member_id, room_id, detail) VALUES (:a, :m, :r, :d)')
            ->execute([':a' => mb_substr($action, 0, 50), ':m' => $memberId, ':r' => $roomId, ':d' => mb_substr($detail, 0, 500)]);
    } catch (Throwable $ex) {
    }
}

/* ================= Uploads (v8.0-Validierung übernommen) ================= */

/** Upload-Ordner uploads/chat/ anlegen + Skript-/Listing-Schutz. */
function chatEnsureUploadDir(): ?string
{
    $dir = __DIR__ . '/../uploads/chat';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return null;
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "# Chat-Uploads (Bilder + Sprachnachrichten) — keine Skripte ausführen.\n"
            . "php_flag engine off\nOptions -ExecCGI -Indexes\n"
            . "<FilesMatch \"\\.(php[0-9]*|phtml|phar|cgi|pl|py|rb|sh|html?|js|shtml|exe|com|bat|htaccess)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

/** Bild-Anhang (JPG/PNG/GIF/WebP, max. 8 MB). Rückgabe ok/path|error. */
function chatHandleImageUpload(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Der Bild-Upload ist fehlgeschlagen (Datei evtl. zu groß).'];
    }
    if ((int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Das Bild darf höchstens 8 MB groß sein.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Der Bild-Upload ist fehlgeschlagen.'];
    }
    $info = @getimagesize($tmp);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if ($info === false || !isset($allowed[$info['mime']])) {
        return ['ok' => false, 'error' => 'Nur Bilder als JPG, PNG, GIF oder WebP sind erlaubt.'];
    }
    $dir = chatEnsureUploadDir();
    if ($dir === null) {
        return ['ok' => false, 'error' => 'Der Upload-Ordner konnte nicht angelegt werden.'];
    }
    $name = 'chat_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$info['mime']];
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Das Bild konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/chat/' . $name];
}


/** Datei-Anhang über die Klammer 📎 (PDF/ZIP/TXT/Dokumente, max. 20 MB).
 *  Keine Skripte/ausführbaren Dateien; Zufallsname auf dem Server. */
function chatHandleFileUpload(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => '', 'name' => '', 'size' => 0];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Der Datei-Upload ist fehlgeschlagen (Datei evtl. zu groß).'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size > 20 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Die Datei darf höchstens 20 MB groß sein.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Der Datei-Upload ist fehlgeschlagen.'];
    }
    $orig = basename((string) ($file['name'] ?? 'datei'));
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    $allowed = [
        'pdf' => ['application/pdf'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        'txt' => ['text/plain'],
        'md' => ['text/plain', 'text/markdown'],
        'csv' => ['text/csv', 'text/plain'],
        'doc' => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls' => ['application/vnd.ms-excel'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'ppt' => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'mp3' => ['audio/mpeg'],
    ];
    if (!isset($allowed[$ext])) {
        return ['ok' => false, 'error' => 'Dieser Dateityp ist im Chat nicht erlaubt. Erlaubt: Bilder, GIF, PDF, ZIP, TXT, MD, CSV und Office-Dokumente.'];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string) finfo_file($finfo, $tmp);
        }
    }
    if ($mime !== '' && !in_array($mime, $allowed[$ext], true) && $mime !== 'application/octet-stream') {
        return ['ok' => false, 'error' => 'Diese Datei ist keine gültige ' . strtoupper($ext) . '-Datei.'];
    }
    $dir = chatEnsureUploadDir();
    if ($dir === null) {
        return ['ok' => false, 'error' => 'Der Upload-Ordner konnte nicht angelegt werden.'];
    }
    $name = 'file_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Die Datei konnte nicht gespeichert werden.'];
    }
    $safeOrig = mb_substr(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', $orig) ?: 'datei.' . $ext, 0, 120);
    return ['ok' => true, 'path' => 'uploads/chat/' . $name, 'name' => $safeOrig, 'size' => $size];
}

/** Sprachnachricht (WebM/Ogg/MP3/M4A/MP4, max. 10 MB, Endung + MIME). */
function chatHandleVoiceUpload(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Der Sprach-Upload ist fehlgeschlagen (Datei evtl. zu groß).'];
    }
    if ((int) ($file['size'] ?? 0) > 10 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Die Sprachnachricht darf höchstens 10 MB groß sein (max. ca. 2 Minuten).'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Der Sprach-Upload ist fehlgeschlagen.'];
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = [
        'webm' => ['audio/webm', 'video/webm'],
        'ogg' => ['audio/ogg', 'application/ogg'],
        'mp3' => ['audio/mpeg'],
        'm4a' => ['audio/x-m4a', 'audio/mp4'],
        'mp4' => ['audio/mp4', 'video/mp4'],
    ];
    if (!isset($allowed[$ext])) {
        return ['ok' => false, 'error' => 'Nur Sprachnachrichten als WebM, Ogg, MP3, M4A oder MP4 sind erlaubt.'];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string) finfo_file($finfo, $tmp);
        }
    }
    if ($mime !== '' && !in_array($mime, $allowed[$ext], true)) {
        return ['ok' => false, 'error' => 'Diese Datei ist keine gültige Sprachnachricht (' . $ext . ').'];
    }
    $dir = chatEnsureUploadDir();
    if ($dir === null) {
        return ['ok' => false, 'error' => 'Der Upload-Ordner konnte nicht angelegt werden.'];
    }
    $name = 'voice_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Die Sprachnachricht konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/chat/' . $name];
}

/* ================= Prefs / Reads / Typing ================= */

/** Alle Prefs eines Mitglieds: conv_key => [muted, archived, hidden_at]. */
function chatPrefsMap(int $memberId): array
{
    $out = [];
    try {
        $stmt = getPDO()->prepare('SELECT conv_key, muted, archived, hidden_at FROM {chat_prefs} WHERE member_id = :m');
        $stmt->execute([':m' => $memberId]);
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['conv_key']] = [
                'muted' => (int) $row['muted'] === 1,
                'archived' => (int) $row['archived'] === 1,
                'hidden_at' => $row['hidden_at'] !== null ? (string) $row['hidden_at'] : null,
            ];
        }
    } catch (Throwable $ex) {
    }
    return $out;
}

function chatPref(int $memberId, string $convKey): array
{
    $map = chatPrefsMap($memberId);
    return $map[$convKey] ?? ['muted' => false, 'archived' => false, 'hidden_at' => null];
}

/**
 * Pref setzen/umschalten: $field muted|archived, $value null = umschalten.
 * Rückgabe ['ok','on','msg'].
 */
function chatPrefSet(int $memberId, string $convKey, string $field, ?bool $value = null): array
{
    if (!in_array($field, ['muted', 'archived'], true) || chatParseConv($convKey) === null) {
        return ['ok' => false, 'error' => 'Unbekannte Einstellung.'];
    }
    try {
        $pdo = getPDO();
        if ($value === null) {
            $pdo->prepare('INSERT INTO {chat_prefs} (member_id, conv_key, ' . $field . ') VALUES (:m, :c, 1) ON DUPLICATE KEY UPDATE ' . $field . ' = 1 - ' . $field)
                ->execute([':m' => $memberId, ':c' => $convKey]);
        } else {
            $pdo->prepare('INSERT INTO {chat_prefs} (member_id, conv_key, ' . $field . ') VALUES (:m, :c, :v) ON DUPLICATE KEY UPDATE ' . $field . ' = :v2')
                ->execute([':m' => $memberId, ':c' => $convKey, ':v' => $value ? 1 : 0, ':v2' => $value ? 1 : 0]);
        }
        $on = chatPref($memberId, $convKey)[$field];
        return ['ok' => true, 'on' => $on, 'msg' => ($field === 'muted' ? 'Stummschalten ' : 'Archivieren ') . ($on ? 'eingeschaltet.' : 'ausgeschaltet.')];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Diese Einstellung ist noch nicht eingerichtet (Migration fehlt).'];
    }
}

/** Unterhaltung für mich ausblenden (Chat-Tab löschen, Verlauf bleibt). */
function chatHideConversation(int $memberId, string $convKey): array
{
    $parsed = chatParseConv($convKey);
    if ($parsed === null) {
        return ['ok' => false, 'error' => 'Unbekannte Unterhaltung.'];
    }
    // Offene Meldung in dieser Unterhaltung → Ausblenden gesperrt.
    try {
        if ($parsed['kind'] === 'private') {
            $stmt = getPDO()->prepare("SELECT COUNT(*) FROM {chat_reports} r JOIN {chat_messages} m ON m.id = r.message_id WHERE r.status = 'open' AND m.room_id IS NULL AND ((m.sender_id = :me AND m.recipient_id = :p) OR (m.sender_id = :p2 AND m.recipient_id = :me2))");
            $stmt->execute([':me' => $memberId, ':p' => $parsed['id'], ':p2' => $parsed['id'], ':me2' => $memberId]);
        } else {
            $stmt = getPDO()->prepare("SELECT COUNT(*) FROM {chat_reports} r JOIN {chat_messages} m ON m.id = r.message_id WHERE r.status = 'open' AND m.room_id = :r");
            $stmt->execute([':r' => $parsed['id']]);
        }
        if ((int) $stmt->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Diese Unterhaltung enthält eine gemeldete Nachricht und kann erst nach der Moderation ausgeblendet werden.'];
        }
        getPDO()->prepare('INSERT INTO {chat_prefs} (member_id, conv_key, hidden_at) VALUES (:m, :c, NOW()) ON DUPLICATE KEY UPDATE hidden_at = NOW()')
            ->execute([':m' => $memberId, ':c' => $parsed['key']]);
        return ['ok' => true, 'msg' => 'Chat ausgeblendet — eine neue Nachricht zeigt ihn wieder an.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Ausblenden ist noch nicht eingerichtet (Migration fehlt).'];
    }
}

/** Lesezeiger setzen (bis $upToId oder bis zur neuesten Nachricht). */
function chatMarkRead(array|int $me, string $convKey, ?int $upToId = null): bool
{
    $memberId = chatMeId($me);
    $parsed = chatParseConv($convKey);
    if ($memberId <= 0 || $parsed === null) {
        return false;
    }
    try {
        $pdo = getPDO();
        if ($upToId === null || $upToId <= 0) {
            if ($parsed['kind'] === 'room') {
                $stmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM {chat_messages} WHERE room_id = :r');
                $stmt->execute([':r' => $parsed['id']]);
            } else {
                $stmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM {chat_messages} WHERE room_id IS NULL AND ((sender_id = :me AND recipient_id = :p) OR (sender_id = :p2 AND recipient_id = :me2))');
                $stmt->execute([':me' => $memberId, ':p' => $parsed['id'], ':p2' => $parsed['id'], ':me2' => $memberId]);
            }
            $upToId = (int) $stmt->fetchColumn();
        }
        // Zeiger nie zurückdrehen.
        $pdo->prepare('INSERT INTO {chat_reads} (member_id, conv_key, last_read_message_id) VALUES (:m, :c, :id) ON DUPLICATE KEY UPDATE last_read_message_id = GREATEST(last_read_message_id, VALUES(last_read_message_id)), updated_at = NOW()')
            ->execute([':m' => $memberId, ':c' => $parsed['key'], ':id' => $upToId]);
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}

/** „Ich schreibe gerade“ melden (conv aus Sicht des Schreibenden). */
function chatTypingSet(array|int $me, string $convKey): void
{
    $memberId = chatMeId($me);
    $parsed = chatParseConv($convKey);
    if ($memberId <= 0 || $parsed === null) {
        return;
    }
    if ($parsed['kind'] === 'room' && !chatIsRoomMember($memberId, $parsed['id'])) {
        return;
    }
    try {
        getPDO()->prepare('INSERT INTO {chat_typing} (member_id, conv_key) VALUES (:m, :c) ON DUPLICATE KEY UPDATE updated_at = NOW()')
            ->execute([':m' => $memberId, ':c' => $parsed['key']]);
        // Alte Einträge gelegentlich aufräumen.
        if (random_int(1, 20) === 1) {
            getPDO()->exec('DELETE FROM {chat_typing} WHERE updated_at < DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
        }
    } catch (Throwable $ex) {
    }
}

/** Wer schreibt gerade in dieser Unterhaltung (letzte 5 s, ohne mich)? */
function chatTypingGet(array|int $me, string $convKey): array
{
    $memberId = chatMeId($me);
    $parsed = chatParseConv($convKey);
    if ($memberId <= 0 || $parsed === null) {
        return [];
    }
    try {
        if ($parsed['kind'] === 'room') {
            $stmt = getPDO()->prepare("SELECT m.id, m.username, m.display_name FROM {chat_typing} t JOIN {members} m ON m.id = t.member_id WHERE t.conv_key = :c AND t.member_id != :me AND t.updated_at >= DATE_SUB(NOW(), INTERVAL 5 SECOND) ORDER BY t.updated_at DESC");
            $stmt->execute([':c' => $parsed['key'], ':me' => $memberId]);
        } else {
            // Partner tippt an mich: sein conv_key ist 'user:MEINE-ID'.
            $stmt = getPDO()->prepare("SELECT m.id, m.username, m.display_name FROM {chat_typing} t JOIN {members} m ON m.id = t.member_id WHERE t.conv_key = :c AND t.member_id = :p AND t.updated_at >= DATE_SUB(NOW(), INTERVAL 5 SECOND)");
            $stmt->execute([':c' => 'user:' . $memberId, ':p' => $parsed['id']]);
        }
        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'username' => (string) $r['username'], 'display_name' => (string) $r['display_name'],
        ], $stmt->fetchAll());
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= Nachrichten-Format (JSON-Form) ================= */

/** Öffentliche URL zu einem gespeicherten Upload-Pfad. */
function chatFileUrl(string $path): string
{
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }
    return function_exists('url') ? url($path) : '/' . ltrim($path, '/');
}

/** @username-Erwähnungen aus Text ziehen (klein, ohne Duplikate). */
function chatExtractMentions(string $text): array
{
    if (preg_match_all('/(?<![A-Za-z0-9_@])@([A-Za-z0-9_.\-]{2,20})/', $text, $m) === false) {
        return [];
    }
    $out = [];
    foreach ($m[1] as $name) {
        $out[strtolower(rtrim($name, '.'))] = true;
    }
    return array_keys($out);
}

function chatMentionsUser(string $text, string $username): bool
{
    return $username !== '' && in_array(strtolower($username), chatExtractMentions($text), true);
}

/**
 * DB-Zeilen → JSON-Form (Contract):
 * {id, conv, sender:{id,username,display_name,avatar_url,role}, body,
 *  image_url, voice_url, reply_to:{id,sender_name,body}|null,
 *  reactions:[{emoji,count,mine}], edited, deleted, mine, created_at,
 *  mentions_me}
 * Gelöschte Nachrichten: body/Bild/Sprache leer, deleted=true.
 */
function chatFormatMessages(array $rows, int $meId, string $myUsername = ''): array
{
    if ($rows === []) {
        return [];
    }
    if ($myUsername === '' && $meId > 0) {
        $me = chatMemberRow($meId);
        $myUsername = (string) ($me['username'] ?? '');
    }
    $ids = array_map(static fn(array $r): int => (int) $r['id'], $rows);
    $reactions = [];
    $replies = [];
    try {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = getPDO()->prepare('SELECT message_id, member_id, reaction FROM {chat_reactions} WHERE message_id IN (' . $ph . ') ORDER BY reaction ASC');
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $r) {
            $mid = (int) $r['message_id'];
            $emoji = (string) $r['reaction'];
            $reactions[$mid][$emoji] ??= ['emoji' => $emoji, 'count' => 0, 'mine' => false];
            $reactions[$mid][$emoji]['count']++;
            if ((int) $r['member_id'] === $meId) {
                $reactions[$mid][$emoji]['mine'] = true;
            }
        }
        $replyIds = [];
        foreach ($rows as $r) {
            if (!empty($r['reply_to'])) {
                $replyIds[(int) $r['reply_to']] = true;
            }
        }
        if ($replyIds !== []) {
            $rids = array_keys($replyIds);
            $ph2 = implode(',', array_fill(0, count($rids), '?'));
            $stmt = getPDO()->prepare('SELECT m.id, m.body, m.is_deleted, m.author_name, s.display_name AS sender_display FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id WHERE m.id IN (' . $ph2 . ')');
            $stmt->execute($rids);
            foreach ($stmt->fetchAll() as $r) {
                $replies[(int) $r['id']] = [
                    'id' => (int) $r['id'],
                    'sender_name' => (string) (($r['author_name'] ?? '') !== '' ? $r['author_name'] : ($r['sender_display'] ?? '')),
                    'body' => (int) $r['is_deleted'] === 1 ? 'Nachricht gelöscht' : mb_substr((string) $r['body'], 0, 200),
                ];
            }
        }
    } catch (Throwable $ex) {
    }
    // v8.8.0: Avatar-Dekoration + Namensschild der Absender (eine Abfrage).
    $shopDeco880 = [];
    try {
        $senderIds880 = array_values(array_unique(array_filter(array_map(static fn(array $r): int => (int) ($r['sender_id'] ?? 0), $rows), static fn(int $i): bool => $i > 0)));
        if ($senderIds880 !== [] && function_exists('v70ShopDisplayBatch')) {
            v70ShopDisplayBatch($senderIds880);
            foreach ($senderIds880 as $sid880) {
                $d880 = v70ShopDisplay($sid880);
                $shopDeco880[$sid880] = ['avatar_decoration' => (string) ($d880['avatar_decoration'] ?? ''), 'nameplate' => (string) ($d880['nameplate'] ?? '')];
            }
        }
    } catch (Throwable $ex) {
    }
    $out = [];
    foreach ($rows as $r) {
        $deleted = (int) ($r['is_deleted'] ?? 0) === 1;
        $conv = !empty($r['room_id'])
            ? 'room:' . (int) $r['room_id']
            : 'user:' . ((int) $r['sender_id'] === $meId ? (int) ($r['recipient_id'] ?? 0) : (int) $r['sender_id']);
        $out[] = [
            'id' => (int) $r['id'],
            'conv' => $conv,
            'sender' => [
                'id' => (int) $r['sender_id'],
                'username' => (string) ($r['sender_username'] ?? ''),
                // v8.2.0 Bridge: externer Autor (z. B. [Discord] Name) gewinnt.
                'display_name' => (string) (($r['author_name'] ?? '') !== '' ? $r['author_name'] : ($r['sender_display'] ?? '')),
                'avatar_url' => (string) (($r['author_avatar'] ?? '') !== '' ? $r['author_avatar'] : ($r['sender_avatar'] ?? '')),
                'role' => (string) ($r['sender_role'] ?? 'member'),
                'avatar_decoration' => (string) ($shopDeco880[(int) $r['sender_id']]['avatar_decoration'] ?? ''),
                'nameplate' => (string) ($shopDeco880[(int) $r['sender_id']]['nameplate'] ?? ''),
            ],
            'source' => (string) ($r['source'] ?? 'web'),
            'external_id' => (string) ($r['external_id'] ?? ''),
            'body' => $deleted ? '' : (string) $r['body'],
            'body_html' => $deleted ? '' : nl2br(linkifyPlainText((string) $r['body'])),
            'image_url' => $deleted ? '' : chatFileUrl((string) ($r['image_path'] ?? '')),
            'voice_url' => $deleted ? '' : chatFileUrl((string) ($r['voice_path'] ?? '')),
            'file_url' => $deleted ? '' : chatFileUrl((string) ($r['file_path'] ?? '')),
            'file_name' => $deleted ? '' : (string) ($r['file_name'] ?? ''),
            'file_size' => $deleted ? 0 : (int) ($r['file_size'] ?? 0),
            'reply_to' => !empty($r['reply_to']) ? ($replies[(int) $r['reply_to']] ?? null) : null,
            'reactions' => array_values($reactions[(int) $r['id']] ?? []),
            'edited' => (int) ($r['is_edited'] ?? 0) === 1,
            'deleted' => $deleted,
            'mine' => (int) $r['sender_id'] === $meId && (string) ($r['source'] ?? 'web') === 'web',
            'created_at' => (string) $r['created_at'],
            'mentions_me' => !$deleted && (int) $r['sender_id'] !== $meId && chatMentionsUser((string) $r['body'], $myUsername),
        ];
    }
    return $out;
}

/** Eine Nachricht als DB-Zeile (mit Sender-Join) oder null. */
function chatMessageRow(int $messageId): ?array
{
    try {
        $stmt = getPDO()->prepare('SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id WHERE m.id = :id LIMIT 1');
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/** Vorschau-Text einer formatierten Nachricht (Listen). */
function chatPreviewText(array $formatted): string
{
    if (!empty($formatted['deleted'])) {
        return 'Nachricht gelöscht';
    }
    $body = trim((string) ($formatted['body'] ?? ''));
    if ($body !== '') {
        return mb_substr($body, 0, 120);
    }
    if (!empty($formatted['image_url'])) {
        return '📷 Bild';
    }
    if (!empty($formatted['voice_url'])) {
        return '🎤 Sprachnachricht';
    }
    return '';
}

/* ================= Räume: Liste / Beitreten / Verlassen ================= */

/** Raum-Zeile → Listen-Form. */
function chatRoomShape(array $r, array $extra = []): array
{
    return array_merge([
        'id' => (int) $r['id'],
        'conv' => 'room:' . (int) $r['id'],
        'type' => 'room',
        'name' => (string) $r['name'],
        'slug' => (string) ($r['slug'] ?? ''),
        'icon' => (string) ($r['icon'] ?? '💬'),
        'description' => (string) ($r['description'] ?? ''),
        'is_public' => (int) ($r['is_public'] ?? 0) === 1,
        'sort_order' => (int) ($r['sort_order'] ?? 0),
        'slowmode_seconds' => (int) ($r['slowmode_seconds'] ?? 0),
        'is_locked' => (int) ($r['is_locked'] ?? 0) === 1,
        'member_count' => (int) ($r['member_count'] ?? 0),
        'created_at' => (string) ($r['created_at'] ?? ''),
    ], $extra);
}

/** Räume, in denen ich Mitglied bin (mit Ungelesen/Erwähnungen/letzter Nachricht). */
function chatRoomsForMember(int $memberId): array
{
    try {
        $stmt = getPDO()->prepare(
            'SELECT r.*, rm.role AS my_role,'
            . ' (SELECT COUNT(*) FROM {chat_room_members} WHERE room_id = r.id) AS member_count'
            . ' FROM {chat_rooms} r JOIN {chat_room_members} rm ON rm.room_id = r.id AND rm.member_id = :m'
            . ' ORDER BY r.sort_order ASC, r.name ASC'
        );
        $stmt->execute([':m' => $memberId]);
        $rooms = $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
    if ($rooms === []) {
        return [];
    }
    $prefs = chatPrefsMap($memberId);
    $unread = chatUnreadByConv($memberId);
    $mentions = chatMentionCounts($memberId);
    $last = chatLastMessagesForRooms(array_map(static fn(array $r): int => (int) $r['id'], $rooms), $memberId);
    $out = [];
    foreach ($rooms as $r) {
        $conv = 'room:' . (int) $r['id'];
        $pref = $prefs[$conv] ?? ['muted' => false, 'archived' => false, 'hidden_at' => null];
        $lastMsg = $last[(int) $r['id']] ?? null;
        if ($pref['hidden_at'] !== null && ($lastMsg === null || strtotime((string) $lastMsg['created_at']) <= strtotime($pref['hidden_at']))) {
            continue;
        }
        $out[] = chatRoomShape($r, [
            'joined' => true,
            'my_role' => (string) $r['my_role'],
            'unread' => (int) ($unread[$conv] ?? 0),
            'mentions' => (int) ($mentions[$conv] ?? 0),
            'muted' => $pref['muted'],
            'archived' => $pref['archived'],
            'last_message' => $lastMsg,
            'last_at' => $lastMsg !== null ? (string) $lastMsg['created_at'] : (string) $r['created_at'],
        ]);
    }
    usort($out, static fn(array $a, array $b): int => [$b['last_at'], $a['sort_order']] <=> [$a['last_at'], $b['sort_order']]);
    return $out;
}

/** Alle öffentlichen Räume (mit joined-Flag, zum Entdecken/Beitreten). */
function chatPublicRooms(int $memberId): array
{
    try {
        $stmt = getPDO()->prepare(
            'SELECT r.*, (SELECT COUNT(*) FROM {chat_room_members} WHERE room_id = r.id) AS member_count,'
            . ' EXISTS(SELECT 1 FROM {chat_room_members} WHERE room_id = r.id AND member_id = :m) AS joined'
            . ' FROM {chat_rooms} r WHERE r.is_public = 1 ORDER BY r.sort_order ASC, r.name ASC'
        );
        $stmt->execute([':m' => $memberId]);
        return array_map(static fn(array $r): array => chatRoomShape($r, [
            'joined' => (int) $r['joined'] === 1,
            'unread' => 0, 'mentions' => 0, 'muted' => false, 'archived' => false,
            'last_message' => null, 'last_at' => (string) $r['created_at'],
        ]), $stmt->fetchAll());
    } catch (Throwable $ex) {
        return [];
    }
}

/** Öffentlichem Raum beitreten (private nur per Admin-Einladung). */
function chatJoinRoom(array|int $me, int $roomId): array
{
    $memberId = chatMeId($me);
    $room = chatRoomById($roomId);
    if ($room === null) {
        return ['ok' => false, 'error' => 'Raum nicht gefunden.'];
    }
    if (chatIsRoomMember($memberId, $roomId)) {
        return ['ok' => true, 'id' => $roomId, 'conv' => 'room:' . $roomId, 'msg' => 'Du bist schon Mitglied in „' . (string) $room['name'] . '“.'];
    }
    if ((int) $room['is_public'] !== 1) {
        return ['ok' => false, 'error' => 'Dieser Raum ist privat — der Admin muss dich einladen.'];
    }
    if (chatHasActiveBan($memberId, $roomId)) {
        return ['ok' => false, 'error' => chatSanctionCheck($memberId, $roomId) ?? 'Du bist für diesen Raum gesperrt.'];
    }
    try {
        getPDO()->prepare("INSERT IGNORE INTO {chat_room_members} (room_id, member_id, role) VALUES (:r, :m, 'member')")
            ->execute([':r' => $roomId, ':m' => $memberId]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Räume sind noch nicht eingerichtet (Migration fehlt).'];
    }
    // Verlauf vor dem Beitritt zählt nicht als ungelesen.
    chatMarkRead($memberId, 'room:' . $roomId);
    if (function_exists('hilfeBotRoomJoined')) {
        try {
            hilfeBotRoomJoined($roomId, $memberId);
        } catch (Throwable $ex) {
        }
    }
    return ['ok' => true, 'id' => $roomId, 'conv' => 'room:' . $roomId, 'msg' => 'Du bist dem Raum „' . (string) $room['name'] . '“ beigetreten.'];
}

/** Alias (alter Name aus v8.0.2). */
function chatJoinPublicRoom(int $memberId, int $roomId): array
{
    return chatJoinRoom($memberId, $roomId);
}

/** Raum verlassen (Owner kann nicht verlassen — erst Owner übertragen). */
function chatLeaveRoom(array|int $me, int $roomId): array
{
    $memberId = chatMeId($me);
    $role = chatRoomRole($memberId, $roomId);
    if ($role === null) {
        return ['ok' => false, 'error' => 'Du bist kein Mitglied dieses Raums.'];
    }
    if ($role === 'owner') {
        return ['ok' => false, 'error' => 'Als Raum-Owner kannst du den Raum nicht verlassen. Bitte den Admin, den Owner zu ändern oder den Raum zu löschen.'];
    }
    try {
        getPDO()->prepare('DELETE FROM {chat_room_members} WHERE room_id = :r AND member_id = :m')
            ->execute([':r' => $roomId, ':m' => $memberId]);
        return ['ok' => true, 'msg' => 'Du hast den Raum verlassen.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Raum konnte nicht verlassen werden.'];
    }
}

/** Mitglieder eines Raums (mit Rolle + Online-Flag). Aufrufer prüft Zugang. */
function chatRoomMembers(int $roomId, int $viewerId = 0): array
{
    try {
        $stmt = getPDO()->prepare(
            'SELECT m.id, m.username, m.display_name, m.avatar_url, m.role AS site_role, m.last_activity, m.invisible_mode, rm.role, rm.joined_at'
            . ' FROM {chat_room_members} rm JOIN {members} m ON m.id = rm.member_id WHERE rm.room_id = :r'
            . " ORDER BY FIELD(rm.role, 'owner', 'moderator', 'member'), m.display_name ASC"
        );
        $stmt->execute([':r' => $roomId]);
        return array_map(static function(array $r) use ($viewerId): array { return [
            'id' => (int) $r['id'],
            'username' => (string) $r['username'],
            'display_name' => (string) $r['display_name'],
            'avatar_url' => (string) $r['avatar_url'],
            'role' => (string) $r['site_role'],
            'room_role' => (string) $r['role'],
            'joined_at' => (string) $r['joined_at'],
            'online' => (int) $r['invisible_mode'] !== 1 && !empty($r['last_activity'])
                && (time() - strtotime((string) $r['last_activity']) < 5 * 60)
                && ($viewerId===(int)$r['id'] || privacyAllows(['id'=>$viewerId,'status'=>'active'],['id'=>(int)$r['id'],'status'=>'active','invisible_mode'=>$r['invisible_mode']],'privacy_online')),
        ]; }, $stmt->fetchAll());
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= Unterhaltungen / Ungelesen (exakt) ================= */

/** Ungelesen je conv_key (ohne Stumm-Filter; Badges filtern selbst). */
function chatUnreadByConv(int $memberId): array
{
    $out = [];
    try {
        $pdo = getPDO();
        // Räume: Nachrichten anderer nach meinem Lesezeiger.
        $stmt = $pdo->prepare(
            'SELECT m.room_id, COUNT(*) AS c FROM {chat_messages} m'
            . ' JOIN {chat_room_members} rm ON rm.room_id = m.room_id AND rm.member_id = :m'
            . ' WHERE m.is_deleted = 0 AND m.sender_id != :m2'
            . " AND m.id > COALESCE((SELECT last_read_message_id FROM {chat_reads} WHERE member_id = :m3 AND conv_key = CONCAT('room:', m.room_id)), 0)"
            . ' GROUP BY m.room_id'
        );
        $stmt->execute([':m' => $memberId, ':m2' => $memberId, ':m3' => $memberId]);
        foreach ($stmt->fetchAll() as $r) {
            $out['room:' . (int) $r['room_id']] = (int) $r['c'];
        }
        // Privat: an mich, nach meinem Zeiger je Partner.
        $stmt = $pdo->prepare(
            'SELECT m.sender_id, COUNT(*) AS c FROM {chat_messages} m'
            . ' WHERE m.room_id IS NULL AND m.recipient_id = :m AND m.is_deleted = 0'
            . " AND m.id > COALESCE((SELECT last_read_message_id FROM {chat_reads} WHERE member_id = :m2 AND conv_key = CONCAT('user:', m.sender_id)), 0)"
            . ' GROUP BY m.sender_id'
        );
        $stmt->execute([':m' => $memberId, ':m2' => $memberId]);
        foreach ($stmt->fetchAll() as $r) {
            $out['user:' . (int) $r['sender_id']] = (int) $r['c'];
        }
    } catch (Throwable $ex) {
    }
    return $out;
}

/** Ungelesene Erwähnungen je Raum-conv (exakt per Regex, nicht LIKE). */
function chatMentionCounts(int $memberId): array
{
    $me = chatMemberRow($memberId);
    $username = (string) ($me['username'] ?? '');
    if ($username === '') {
        return [];
    }
    $out = [];
    try {
        $stmt = getPDO()->prepare(
            'SELECT m.room_id, m.body FROM {chat_messages} m'
            . ' JOIN {chat_room_members} rm ON rm.room_id = m.room_id AND rm.member_id = :m'
            . ' WHERE m.is_deleted = 0 AND m.sender_id != :m2 AND m.body LIKE :like'
            . " AND m.id > COALESCE((SELECT last_read_message_id FROM {chat_reads} WHERE member_id = :m3 AND conv_key = CONCAT('room:', m.room_id)), 0)"
            . ' LIMIT 2000'
        );
        $stmt->execute([':m' => $memberId, ':m2' => $memberId, ':m3' => $memberId, ':like' => '%@' . $username . '%']);
        foreach ($stmt->fetchAll() as $r) {
            if (chatMentionsUser((string) $r['body'], $username)) {
                $key = 'room:' . (int) $r['room_id'];
                $out[$key] = ($out[$key] ?? 0) + 1;
            }
        }
    } catch (Throwable $ex) {
    }
    return $out;
}

/**
 * Badge-Zähler: ['private'=>int,'rooms'=>int,'total'=>int] plus
 * 'chats'/'room_counts' je ID (Alt-Kompatibilität für Chat-Leiste).
 * Stummgeschaltete Unterhaltungen zählen nicht mit.
 */
function chatUnreadCounts(int $memberId): array
{
    $out = ['private' => 0, 'rooms' => 0, 'total' => 0, 'chats' => [], 'room_counts' => [], 'groups' => [], 'channels' => []];
    if ($memberId <= 0) {
        return $out;
    }
    $prefs = chatPrefsMap($memberId);
    foreach (chatUnreadByConv($memberId) as $conv => $count) {
        if (!empty($prefs[$conv]['muted'])) {
            continue;
        }
        $parsed = chatParseConv($conv);
        if ($parsed === null) {
            continue;
        }
        if ($parsed['kind'] === 'room') {
            $out['rooms'] += $count;
            $out['room_counts'][$parsed['id']] = $count;
            $out['groups'][$parsed['id']] = $count;
        } else {
            $out['private'] += $count;
            $out['chats'][$parsed['id']] = $count;
        }
    }
    $out['total'] = $out['private'] + $out['rooms'];
    return $out;
}

/** Letzte Nachricht je Raum (formatiert), room_id => Nachricht|null. */
function chatLastMessagesForRooms(array $roomIds, int $meId): array
{
    if ($roomIds === []) {
        return [];
    }
    try {
        $ph = implode(',', array_fill(0, count($roomIds), '?'));
        $stmt = getPDO()->prepare(
            'SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role'
            . ' FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id'
            . ' WHERE m.id IN (SELECT MAX(id) FROM {chat_messages} WHERE room_id IN (' . $ph . ') GROUP BY room_id)'
        );
        $stmt->execute(array_values($roomIds));
        $out = [];
        foreach (chatFormatMessages($stmt->fetchAll(), $meId) as $msg) {
            $out[(int) substr($msg['conv'], 5)] = $msg;
        }
        return $out;
    } catch (Throwable $ex) {
        return [];
    }
}

/** Private Unterhaltungen (Partner + letzte Nachricht + Ungelesen). */
function chatPrivateConversations(int $memberId): array
{
    try {
        $stmt = getPDO()->prepare(
            'SELECT CASE WHEN sender_id = :m1 THEN recipient_id ELSE sender_id END AS partner_id, MAX(id) AS last_id'
            . ' FROM {chat_messages} WHERE room_id IS NULL AND (sender_id = :m2 OR recipient_id = :m3)'
            . ' GROUP BY partner_id ORDER BY last_id DESC LIMIT 200'
        );
        $stmt->execute([':m1' => $memberId, ':m2' => $memberId, ':m3' => $memberId]);
        $pairs = $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
    if ($pairs === []) {
        return [];
    }
    $prefs = chatPrefsMap($memberId);
    $unread = chatUnreadByConv($memberId);
    $lastIds = array_map(static fn(array $r): int => (int) $r['last_id'], $pairs);
    $lastById = [];
    try {
        $ph = implode(',', array_fill(0, count($lastIds), '?'));
        $stmt = getPDO()->prepare('SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id WHERE m.id IN (' . $ph . ')');
        $stmt->execute($lastIds);
        foreach (chatFormatMessages($stmt->fetchAll(), $memberId) as $msg) {
            $lastById[$msg['id']] = $msg;
        }
    } catch (Throwable $ex) {
    }
    $out = [];
    foreach ($pairs as $pair) {
        $partnerId = (int) $pair['partner_id'];
        $partner = chatMemberRow($partnerId);
        if ($partner === null) {
            continue;
        }
        $conv = 'user:' . $partnerId;
        $pref = $prefs[$conv] ?? ['muted' => false, 'archived' => false, 'hidden_at' => null];
        $lastMsg = $lastById[(int) $pair['last_id']] ?? null;
        if ($pref['hidden_at'] !== null && ($lastMsg === null || strtotime((string) $lastMsg['created_at']) <= strtotime($pref['hidden_at']))) {
            continue;
        }
        $out[] = [
            'conv' => $conv,
            'type' => 'private',
            'partner' => [
                'id' => $partnerId,
                'username' => (string) $partner['username'],
                'display_name' => (string) $partner['display_name'],
                'avatar_url' => (string) ($partner['avatar_url'] ?? ''),
                'role' => (string) ($partner['role'] ?? 'member'),
                'online' => (int) ($partner['invisible_mode'] ?? 0) !== 1 && !empty($partner['last_activity'])
                    && (time() - strtotime((string) $partner['last_activity']) < 5 * 60)
                    && privacyAllows(['id'=>$memberId,'status'=>'active'],['id'=>$partnerId,'status'=>'active'],'privacy_online'),
            ],
            'name' => (string) $partner['display_name'],
            'unread' => (int) ($unread[$conv] ?? 0),
            'mentions' => 0,
            'muted' => $pref['muted'],
            'archived' => $pref['archived'],
            'last_message' => $lastMsg,
            'last_at' => $lastMsg !== null ? (string) $lastMsg['created_at'] : '',
        ];
    }
    return $out;
}

/**
 * Alle Unterhaltungen: ['rooms'=>[…], 'privates'=>[…], 'all'=>[…]]
 * (all = Räume + private, neueste zuerst).
 */
function chatConversations(array|int $me): array
{
    $memberId = chatMeId($me);
    // v8.1.1: immer echte Listen (array_values) — JSON-Objekte mit
    // Lücken-Keys brachen .forEach in Chat-Leiste/Chat-Seite.
    $rooms = array_values(chatRoomsForMember($memberId));
    $privates = array_values(chatPrivateConversations($memberId));
    $all = array_values(array_merge($rooms, $privates));
    usort($all, static fn(array $a, array $b): int => strcmp((string) $b['last_at'], (string) $a['last_at']));
    return ['rooms' => $rooms, 'privates' => $privates, 'all' => array_values($all)];
}

/** Online-Mitglieder (Aktivität < 5 Min, unsichtbare ausgenommen). */
function chatOnlineMembers(int $memberId, int $limit = 20): array
{
    try {
        $stmt = getPDO()->prepare("SELECT m.id, m.username, m.display_name, m.avatar_url, m.role, m.last_activity FROM {members} m WHERE m.status = 'active' AND m.invisible_mode = 0 AND m.id != :me AND m.last_activity >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) ORDER BY m.last_activity DESC LIMIT :lim");
        $stmt->bindValue(':me', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', 100, PDO::PARAM_INT);
        $stmt->execute();
        $rows=privacyFilterRows(['id'=>$memberId,'status'=>'active'],$stmt->fetchAll(),'id','privacy_online');
        $rows=privacyFilterRows(['id'=>$memberId,'status'=>'active'],$rows,'id','privacy_search');
        return array_slice(array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'username' => (string) $r['username'],
            'display_name' => (string) $r['display_name'], 'avatar_url' => (string) $r['avatar_url'],
            'role' => (string) $r['role'], 'online' => true,
        ], $rows),0,max(1,min(100,$limit)));
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= Senden ================= */

/** Bot-Hook vor dem Speichern; Rückgabe Fehlermeldung oder null. */
function chatBotModerate(array $ctx): ?string
{
    if (!function_exists('hilfeBotChatModerate')) {
        return null;
    }
    try {
        $res = hilfeBotChatModerate($ctx);
    } catch (Throwable $ex) {
        return null;
    }
    if (is_string($res) && trim($res) !== '') {
        return $res;
    }
    if (is_array($res) && ($res['ok'] ?? true) === false) {
        return (string) ($res['error'] ?? 'Diese Nachricht wurde von der Moderation blockiert.');
    }
    return null;
}

/** Bot-Hook nach dem Speichern (Befehle/FAQ), Fehler nie fatal. */
function chatBotAfterMessage(array $ctx): void
{
    if (!function_exists('hilfeBotChatMessage')) {
        return;
    }
    try {
        hilfeBotChatMessage($ctx);
    } catch (Throwable $ex) {
    }
}

/**
 * Erwähnungen benachrichtigen (nur Raum: erwähnte Raum-Mitglieder,
 * außer Sender + stummgeschaltete). $ctx wie Bot-Hooks + message_id.
 */
function chatMentionNotify(array $ctx): void
{
    $text = (string) ($ctx['text'] ?? '');
    $names = chatExtractMentions($text);
    if ($names === [] || ($ctx['kind'] ?? '') !== 'room' || !function_exists('notifyMember')) {
        return;
    }
    $roomId = (int) ($ctx['room_id'] ?? 0);
    $senderId = (int) ($ctx['sender_id'] ?? 0);
    $sender = chatMemberRow($senderId);
    $senderName = (string) ($sender['display_name'] ?? 'Ein Mitglied');
    $room = chatRoomById($roomId);
    $roomName = (string) ($room['name'] ?? 'Chat');
    try {
        $ph = implode(',', array_fill(0, count($names), '?'));
        $stmt = getPDO()->prepare(
            'SELECT m.id FROM {members} m JOIN {chat_room_members} rm ON rm.member_id = m.id AND rm.room_id = ?'
            . " WHERE m.status = 'active' AND LOWER(m.username) IN (" . $ph . ')'
        );
        $stmt->execute(array_merge([$roomId], $names));
        foreach ($stmt->fetchAll() as $row) {
            $targetId = (int) $row['id'];
            if ($targetId === $senderId || chatPref($targetId, 'room:' . $roomId)['muted'] || ($sender!==null&&!mentionAllowed($sender,['id'=>$targetId,'status'=>'active']))) {
                continue;
            }
            notifyMember($targetId, 'chat_mention', $senderId, (int) ($ctx['message_id'] ?? 0) ?: null,
                $senderName . ' hat dich im Raum „' . $roomName . '“ erwähnt.',
                'chat.php?chat=room:' . $roomId);
        }
    } catch (Throwable $ex) {
    }
}

/**
 * Nachricht senden (Raum oder privat).
 * Rückgabe ['ok'=>true,'message'=>formatierte Nachricht,'id'=>int]
 * oder ['ok'=>false,'error'=>'Deutsch'].
 * $imagePath/$voicePath = bereits validierte Upload-Pfade (chatHandle*Upload).
 */
function chatSendMessage(array|int $me, string $convKey, string $text, ?int $replyTo = null, string $imagePath = '', string $voicePath = '', string $filePath = '', string $fileName = '', int $fileSize = 0): array
{
    $senderId = chatMeId($me);
    $parsed = chatParseConv($convKey);
    if ($senderId <= 0 || $parsed === null) {
        return ['ok' => false, 'error' => 'Unbekannte Unterhaltung.'];
    }
    $sender = is_array($me) ? $me : chatMemberRow($senderId);
    if ($sender === null || ($sender['status'] ?? 'active') !== 'active') {
        return ['ok' => false, 'error' => 'Bitte einloggen.'];
    }
    $text = trim($text);
    if ($text === '' && $imagePath === '' && $voicePath === '' && $filePath === '') {
        return ['ok' => false, 'error' => 'Bitte einen Text eingeben, ein Bild anhängen oder eine Sprachnachricht aufnehmen.'];
    }
    if (mb_strlen($text) > 2000) {
        return ['ok' => false, 'error' => 'Die Nachricht darf höchstens 2000 Zeichen lang sein.'];
    }
    $isBot = $senderId === chatBotMemberId() && $senderId > 0;
    $room = null;
    $recipient = null;
    if ($parsed['kind'] === 'room') {
        $room = chatRoomById($parsed['id']);
        if ($room === null) {
            return ['ok' => false, 'error' => 'Raum nicht gefunden.'];
        }
        if (!chatIsRoomMember($senderId, $parsed['id'])) {
            return ['ok' => false, 'error' => (int) $room['is_public'] === 1
                ? 'Bitte tritt dem Raum erst bei, dann kannst du schreiben.'
                : 'Du bist kein Mitglied dieses Raums.'];
        }
    } else {
        if ($parsed['id'] === $senderId) {
            return ['ok' => false, 'error' => 'Du kannst dir selbst keine Nachricht schicken.'];
        }
        $recipient = chatMemberRow($parsed['id']);
        if ($recipient === null || ($recipient['status'] ?? '') !== 'active') {
            return ['ok' => false, 'error' => 'Dieses Mitglied ist nicht aktiv.'];
        }
        if (!$isBot && !interactionAllows($sender,$recipient,'who_message')) { return ['ok'=>false,'error'=>'Diese Person nimmt keine Nachrichten von dir an.']; }
        if (!$isBot && chatIsBlockedBetween($senderId, $parsed['id'])) {
            return ['ok' => false, 'error' => 'Du kannst diesem Mitglied keine Nachricht schicken (blockiert oder gesperrt).'];
        }
    }
    if (!$isBot) {
        $sanction = chatSanctionCheck($senderId, $parsed['kind'] === 'room' ? $parsed['id'] : null);
        if ($sanction !== null) {
            return ['ok' => false, 'error' => $sanction];
        }
        if ($room !== null && (int) $room['is_locked'] === 1 && !chatCanModerateRoom($sender, $parsed['id'])) {
            return ['ok' => false, 'error' => 'Dieser Raum ist gerade gesperrt — nur Moderatoren können schreiben.'];
        }
        // Slowmode (Bypass: Raum-Mod/Owner + Site-Mod/Admin).
        if ($room !== null && (int) $room['slowmode_seconds'] > 0 && !chatCanModerateRoom($sender, $parsed['id'])) {
            try {
                $stmt = getPDO()->prepare('SELECT created_at FROM {chat_messages} WHERE room_id = :r AND sender_id = :m ORDER BY id DESC LIMIT 1');
                $stmt->execute([':r' => $parsed['id'], ':m' => $senderId]);
                $lastAt = $stmt->fetchColumn();
                if ($lastAt !== false) {
                    $wait = (int) $room['slowmode_seconds'] - (time() - strtotime((string) $lastAt));
                    if ($wait > 0) {
                        return ['ok' => false, 'error' => 'Slowmode: Bitte warte noch ' . $wait . ' Sekunde' . ($wait === 1 ? '' : 'n') . ', bevor du wieder schreibst.'];
                    }
                }
            } catch (Throwable $ex) {
            }
        }
    }
    // Antwort-Ziel muss zur selben Unterhaltung gehören.
    if ($replyTo !== null && $replyTo > 0) {
        $target = chatMessageRow($replyTo);
        $sameConv = $target !== null && ($parsed['kind'] === 'room'
            ? (int) ($target['room_id'] ?? 0) === $parsed['id']
            : empty($target['room_id'])
                && ((int) $target['sender_id'] === $senderId && (int) $target['recipient_id'] === $parsed['id']
                    || (int) $target['sender_id'] === $parsed['id'] && (int) $target['recipient_id'] === $senderId));
        if (!$sameConv) {
            return ['ok' => false, 'error' => 'Die Nachricht, auf die du antwortest, wurde nicht gefunden.'];
        }
    } else {
        $replyTo = null;
    }
    $ctx = [
        'kind' => $parsed['kind'],
        'room_id' => $parsed['kind'] === 'room' ? $parsed['id'] : null,
        'group_id' => $parsed['kind'] === 'room' ? $parsed['id'] : 0, // Alt-Kompatibilität
        'recipient_id' => $parsed['kind'] === 'private' ? $parsed['id'] : null,
        'sender_id' => $senderId,
        'text' => $text,
        'image_path' => $imagePath,
        'voice_path' => $voicePath,
        'file_path' => $filePath,
        'file_name' => $fileName,
        'file_size' => $fileSize,
        'reply_to' => $replyTo,
        'source' => 'web',
        'sender_name' => (string) ($sender['display_name'] ?? ''),
        'sender_username' => (string) ($sender['username'] ?? ''),
        'sender_avatar' => (string) ($sender['avatar_url'] ?? ''),
        'room_name' => $room !== null ? (string) $room['name'] : '',
    ];
    if (!$isBot) {
        $botBlock = chatBotModerate($ctx);
        if ($botBlock !== null) {
            return ['ok' => false, 'error' => $botBlock];
        }
        // Flood: max. 5 Nachrichten je 10 Sekunden (v8.0-Muster, chat-tauglich).
        if (function_exists('floodCheck') && !floodCheck('chat', 'member:' . $senderId, 10, 5)) {
            return ['ok' => false, 'error' => 'Bitte langsamer — du schickst zu viele Nachrichten auf einmal.'];
        }
        if (function_exists('linkCheckText')) {
            $linkCheck = linkCheckText($text, $senderId, 'nachrichten');
            if (!($linkCheck['ok'] ?? true)) {
                return ['ok' => false, 'error' => 'Dieser Link ist nicht erlaubt: ' . (string) ($linkCheck['domain'] ?? '')];
            }
        }
    }
    try {
        $pdo = getPDO();
        $pdo->prepare('INSERT INTO {chat_messages} (room_id, recipient_id, sender_id, body, image_path, voice_path, file_path, file_name, file_size, reply_to) VALUES (:room, :recip, :sender, :body, :img, :voice, :file, :fname, :fsize, :reply)')
            ->execute([
                ':room' => $parsed['kind'] === 'room' ? $parsed['id'] : null,
                ':recip' => $parsed['kind'] === 'private' ? $parsed['id'] : null,
                ':sender' => $senderId, ':body' => $text,
                ':img' => $imagePath, ':voice' => $voicePath, ':file' => $filePath, ':fname' => $fileName, ':fsize' => $fileSize, ':reply' => $replyTo,
            ]);
        $id = (int) $pdo->lastInsertId();
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Der Chat ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $ctx['message_id'] = $id;
    // Ausgeblendet/archiviert: neue Nachricht zeigt die Unterhaltung wieder.
    try {
        if ($parsed['kind'] === 'private') {
            getPDO()->prepare("UPDATE {chat_prefs} SET hidden_at = NULL, archived = CASE WHEN member_id = :recip THEN 0 ELSE archived END WHERE (member_id = :recip2 AND conv_key = :c1) OR (member_id = :sender AND conv_key = :c2)")
                ->execute([':recip' => $parsed['id'], ':recip2' => $parsed['id'], ':c1' => 'user:' . $senderId, ':sender' => $senderId, ':c2' => $parsed['key']]);
        } else {
            getPDO()->prepare('UPDATE {chat_prefs} SET hidden_at = NULL WHERE conv_key = :c AND hidden_at IS NOT NULL')
                ->execute([':c' => $parsed['key']]);
        }
    } catch (Throwable $ex) {
    }
    chatMarkRead($senderId, $parsed['key'], $id);
    if (!$isBot && function_exists('v70CheckBadges')) { try { v70CheckBadges($senderId); } catch (Throwable $ex) {} } // v8.7.0 Chat-Badges
    // Benachrichtigungen: privat an Empfänger, im Raum nur Erwähnungen.
    if ($parsed['kind'] === 'private' && function_exists('notifyMember')
        && !chatPref($parsed['id'], 'user:' . $senderId)['muted'] && !isMutedBy($parsed['id'],$senderId)) {
        notifyMember($parsed['id'], 'private_message', $senderId, $id,
            (string) ($sender['display_name'] ?? 'Ein Mitglied') . ' hat dir eine Nachricht geschrieben.',
            'chat.php?chat=user:' . $senderId);
    }
    chatMentionNotify($ctx);
    if (!$isBot) {
        chatBotAfterMessage($ctx);
        // v8.2.0: Bridges (Discord/Telegram) — nur Raum-Nachrichten von
        // der Website, Fehler im Plugin brechen das Senden nie ab.
        if ($parsed['kind'] === 'room' && function_exists('chatBridgesAfterMessage')) {
            try {
                chatBridgesAfterMessage($ctx);
            } catch (Throwable $ex) {
            }
        }
    }
    $row = chatMessageRow($id);
    $formatted = $row !== null ? chatFormatMessages([$row], $senderId, (string) ($sender['username'] ?? ''))[0] : null;
    return ['ok' => true, 'id' => $id, 'message' => $formatted, 'msg' => 'Nachricht gesendet.'];
}

/**
 * v8.2.0: Eingehende Bridge-Nachricht (Discord/Telegram) in einen Raum
 * einfügen. Sender ist das Bot-Mitglied, der echte Autor steht in
 * author_name/author_avatar, source/external_id verhindern Dubletten
 * und Schleifen (ausgehende Bridge-Hooks laufen nur für source 'web').
 * Rückgabe ['ok'=>true,'id'=>int,'duplicate'=>bool] oder Fehler.
 */
function chatBridgeInsertMessage(int $roomId, string $source, string $externalId, string $authorName, string $authorAvatar, string $text, string $imageUrl = '', string $voiceUrl = '', string $fileUrl = '', string $fileName = ''): array
{
    if (!in_array($source, ['discord', 'telegram'], true) || $roomId <= 0 || chatRoomById($roomId) === null) {
        return ['ok' => false, 'error' => 'Unbekannter Raum oder unbekannte Bridge.'];
    }
    $text = trim(mb_substr($text, 0, 2000));
    if ($text === '' && $imageUrl === '' && $voiceUrl === '' && $fileUrl === '') {
        return ['ok' => false, 'error' => 'Leere Bridge-Nachricht.'];
    }
    $botId = chatBotMemberId();
    if ($botId <= 0) {
        return ['ok' => false, 'error' => 'Bot-Mitglied nicht gefunden (Hilfe-Chatbot einmal aktivieren).'];
    }
    try {
        $pdo = getPDO();
        if ($externalId !== '') {
            $stmt = $pdo->prepare('SELECT id FROM {chat_messages} WHERE source = :s AND external_id = :e LIMIT 1');
            $stmt->execute([':s' => $source, ':e' => $externalId]);
            $existing = $stmt->fetchColumn();
            if ($existing !== false) {
                return ['ok' => true, 'id' => (int) $existing, 'duplicate' => true];
            }
        }
        if (!chatIsRoomMember($botId, $roomId)) {
            $pdo->prepare("INSERT IGNORE INTO {chat_room_members} (room_id, member_id, role) VALUES (:r, :m, 'member')")
                ->execute([':r' => $roomId, ':m' => $botId]);
        }
        $pdo->prepare('INSERT INTO {chat_messages} (room_id, recipient_id, sender_id, body, image_path, voice_path, file_path, file_name, source, external_id, author_name, author_avatar) VALUES (:room, NULL, :sender, :body, :img, :voice, :file, :fname, :source, :ext, :aname, :aavatar)')
            ->execute([
                ':room' => $roomId, ':sender' => $botId, ':body' => $text,
                ':img' => $imageUrl, ':voice' => $voiceUrl, ':file' => $fileUrl, ':fname' => $fileName,
                ':source' => $source, ':ext' => $externalId !== '' ? $externalId : null,
                ':aname' => mb_substr($authorName, 0, 120), ':aavatar' => mb_substr($authorAvatar, 0, 500),
            ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE {chat_prefs} SET hidden_at = NULL WHERE conv_key = :c AND hidden_at IS NOT NULL')
            ->execute([':c' => 'room:' . $roomId]);
        return ['ok' => true, 'id' => $id, 'duplicate' => false];
    } catch (Throwable $ex) {
        // Unique-Index (source, external_id) = Dubletten-Schutz im Rennen.
        if ($externalId !== '' && str_contains($ex->getMessage(), 'Duplicate')) {
            return ['ok' => true, 'id' => 0, 'duplicate' => true];
        }
        return ['ok' => false, 'error' => 'Bridge-Nachricht konnte nicht gespeichert werden (Migration v8.2.0 fehlt?).'];
    }
}

/**
 * Bot-Nachricht senden (Plugin-Hilfe). Ziel-Formen:
 * chatBotSend('room:ID'|'user:ID', $text) oder chatBotSend($roomId, $text)
 * oder chatBotSend($roomId, $text, $recipientId) für privat.
 * Bot wird Raum-Mitglied, falls nötig; keine Hooks/Flood/Slowmode.
 */
function chatBotSend(int|string $target, string $text, ?int $recipientId = null): array
{
    $botId = chatBotMemberId();
    if ($botId <= 0) {
        return ['ok' => false, 'error' => 'Bot-Mitglied nicht gefunden.'];
    }
    if (is_string($target)) {
        $parsed = chatParseConv($target);
        if ($parsed === null) {
            return ['ok' => false, 'error' => 'Unbekanntes Chat-Ziel.'];
        }
        $conv = $parsed['key'];
    } elseif ($recipientId !== null && $recipientId > 0) {
        $conv = 'user:' . $recipientId;
    } else {
        $conv = 'room:' . $target;
    }
    $parsed = chatParseConv($conv);
    if ($parsed !== null && $parsed['kind'] === 'room' && !chatIsRoomMember($botId, $parsed['id'])) {
        try {
            getPDO()->prepare("INSERT IGNORE INTO {chat_room_members} (room_id, member_id, role) VALUES (:r, :m, 'member')")
                ->execute([':r' => $parsed['id'], ':m' => $botId]);
        } catch (Throwable $ex) {
        }
    }
    return chatSendMessage($botId, $conv, $text);
}

function chatBotSendToRoom(int $roomId, string $text): array
{
    return chatBotSend('room:' . $roomId, $text);
}

function chatBotSendToUser(int $recipientId, string $text): array
{
    return chatBotSend('user:' . $recipientId, $text);
}

/* ================= Nachrichten lesen ================= */

/** Darf ich diese Unterhaltung lesen? (Raum: Mitglied oder öffentlich) */
function chatCanReadConv(int $memberId, array $parsed): bool
{
    if ($parsed['kind'] === 'private') {
        return $parsed['id'] !== $memberId && chatMemberRow($parsed['id']) !== null;
    }
    if (chatIsRoomMember($memberId, $parsed['id'])) {
        return true;
    }
    $room = chatRoomById($parsed['id']);
    return $room !== null && (int) $room['is_public'] === 1 && !chatHasActiveBan($memberId, $parsed['id']);
}

/**
 * Nachrichten einer Unterhaltung (formatiert, älteste zuerst).
 * $afterId > 0: nur neuere (Polling). $beforeId > 0: ältere Seite.
 * Sonst die neuesten $limit. Rückgabe ['ok','messages','typing','conv_info']
 * oder ['ok'=>false,'error','code'=>HTTP].
 */
function chatMessages(array|int $me, string $convKey, int $afterId = 0, int $beforeId = 0, int $limit = 50): array
{
    $memberId = chatMeId($me);
    $parsed = chatParseConv($convKey);
    if ($memberId <= 0 || $parsed === null) {
        return ['ok' => false, 'error' => 'Unbekannte Unterhaltung.', 'code' => 400];
    }
    if (!chatCanReadConv($memberId, $parsed)) {
        return ['ok' => false, 'error' => $parsed['kind'] === 'room'
            ? 'Dieser Raum ist privat — der Admin muss dich einladen.'
            : 'Unterhaltung nicht gefunden.', 'code' => 403];
    }
    $limit = max(1, min(100, $limit));
    $where = '';
    $params = [];
    if ($parsed['kind'] === 'room') {
        $where = 'm.room_id = :r';
        $params[':r'] = $parsed['id'];
    } else {
        $where = 'm.room_id IS NULL AND ((m.sender_id = :me AND m.recipient_id = :p) OR (m.sender_id = :p2 AND m.recipient_id = :me2))';
        $params = [':me' => $memberId, ':p' => $parsed['id'], ':p2' => $parsed['id'], ':me2' => $memberId];
    }
    $order = 'ASC';
    if ($afterId > 0) {
        $where .= ' AND m.id > :after';
        $params[':after'] = $afterId;
    } elseif ($beforeId > 0) {
        $where .= ' AND m.id < :before';
        $params[':before'] = $beforeId;
        $order = 'DESC';
    } else {
        $order = 'DESC';
    }
    try {
        $stmt = getPDO()->prepare(
            'SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role'
            . ' FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id WHERE ' . $where
            . ' ORDER BY m.id ' . $order . ' LIMIT :lim'
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Der Chat ist noch nicht eingerichtet (Migration fehlt).', 'code' => 500];
    }
    if ($order === 'DESC') {
        $rows = array_reverse($rows);
    }
    $meRow = is_array($me) ? $me : chatMemberRow($memberId);
    $messages = chatFormatMessages($rows, $memberId, (string) ($meRow['username'] ?? ''));
    // Conv-Info für Kopfzeile/Composer.
    $info = ['conv' => $parsed['key'], 'type' => $parsed['kind']];
    if ($parsed['kind'] === 'room') {
        $room = chatRoomById($parsed['id']);
        $role = chatRoomRole($memberId, $parsed['id']);
        $info += [
            // v8.1.4: Name auch auf oberster Ebene (Kopfzeile der Chat-Leiste).
            'name' => $room !== null ? (string) $room['name'] : 'Raum',
            'title' => $room !== null ? (string) $room['name'] : 'Raum',
            'icon' => $room !== null ? (string) ($room['icon'] ?? '💬') : '💬',
            'member_count' => count(chatRoomMembers($parsed['id'])),
            'room' => $room !== null ? chatRoomShape($room, [
                'member_count' => count(chatRoomMembers($parsed['id'])),
            ]) : null,
            'joined' => $role !== null,
            'my_role' => $role,
            'can_write' => $role !== null
                && !((int) ($room['is_locked'] ?? 0) === 1 && !chatCanModerateRoom($memberId, $parsed['id']))
                && chatSanctionCheck($memberId, $parsed['id']) === null,
            'can_moderate' => chatCanModerateRoom($memberId, $parsed['id']),
            'pinned' => chatPinnedMessage($parsed['id'], $memberId),
        ];
    } else {
        $partner = chatMemberRow($parsed['id']);
        $info += [
            'partner' => $partner === null ? null : [
                'id' => (int) $partner['id'], 'username' => (string) $partner['username'],
                'display_name' => (string) $partner['display_name'],
                'avatar_url' => (string) ($partner['avatar_url'] ?? ''),
                'role' => (string) ($partner['role'] ?? 'member'),
                'online' => (int) ($partner['invisible_mode'] ?? 0) !== 1 && !empty($partner['last_activity'])
                    && (time() - strtotime((string) $partner['last_activity']) < 5 * 60)
                    && privacyAllows(['id'=>$memberId,'status'=>'active'],['id'=>$partnerId,'status'=>'active'],'privacy_online'),
            ],
            'can_write' => !chatIsBlockedBetween($memberId, $parsed['id'])
                && chatSanctionCheck($memberId) === null,
            'can_moderate' => chatIsSiteModerator($memberId),
        ];
    }
    $pref = chatPref($memberId, $parsed['key']);
    $info['muted'] = $pref['muted'];
    $info['archived'] = $pref['archived'];
    return [
        'ok' => true,
        'messages' => $messages,
        'typing' => chatTypingGet($memberId, $parsed['key']),
        'conv_info' => $info,
        'has_more_before' => $afterId === 0 && count($messages) === $limit,
    ];
}

/* ================= v9.0.0: Angepinnte Nachricht pro Raum ================= */
function chatPinnedMessage(int $roomId, int $meId): ?array
{
    try {
        $stmt = getPDO()->prepare('SELECT pinned_message_id FROM {chat_rooms} WHERE id = :r LIMIT 1');
        $stmt->execute([':r' => $roomId]);
        $pid = (int) $stmt->fetchColumn();
        if ($pid <= 0) return null;
        $row = chatMessageRow($pid);
        if ($row === null || (int) $row['is_deleted'] === 1 || (int) ($row['room_id'] ?? 0) !== $roomId) return null;
        return chatFormatMessages([$row], $meId)[0] ?? null;
    } catch (Throwable $ex) { return null; }
}
function chatPinMessage(array|int $me, int $messageId, bool $pin = true): array
{
    $memberId = chatMeId($me);
    $message = chatMessageRow($messageId);
    if ($message === null || empty($message['room_id']) || (int) $message['is_deleted'] === 1) {
        return ['ok' => false, 'error' => 'Nur Raumnachrichten können angepinnt werden.'];
    }
    $roomId = (int) $message['room_id'];
    if (!chatCanModerateRoom($memberId, $roomId)) {
        return ['ok' => false, 'error' => 'Anpinnen dürfen nur Moderatoren und Admins.'];
    }
    try {
        getPDO()->prepare('UPDATE {chat_rooms} SET pinned_message_id = :p WHERE id = :r')
            ->execute([':p' => $pin ? $messageId : null, ':r' => $roomId]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Anpinnen ist noch nicht eingerichtet (Migration fehlt).'];
    }
    return ['ok' => true, 'pinned' => $pin ? chatPinnedMessage($roomId, $memberId) : null,
        'msg' => $pin ? 'Nachricht angepinnt.' : 'Pin entfernt.'];
}

/* ================= Reaktionen / Bearbeiten / Löschen / Melden ================= */

/** Zugang zu einer Nachricht? (Raum-Mitglied/öffentlich oder privat beteiligt) */
function chatCanAccessMessage(int $memberId, array $message): bool
{
    if (!empty($message['room_id'])) {
        return chatCanReadConv($memberId, ['kind' => 'room', 'id' => (int) $message['room_id'], 'key' => 'room:' . (int) $message['room_id']]);
    }
    return (int) $message['sender_id'] === $memberId || (int) ($message['recipient_id'] ?? 0) === $memberId;
}

/** Offene Meldung zu dieser Nachricht? */
function chatHasOpenReport(int $messageId): bool
{
    try {
        $stmt = getPDO()->prepare("SELECT COUNT(*) FROM {chat_reports} WHERE message_id = :id AND status = 'open'");
        $stmt->execute([':id' => $messageId]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/**
 * Reaktion umschalten (Emoji, mehrere je Mitglied möglich wie Discord).
 * Erneut tippen nimmt sie zurück.
 */
function chatReact(array|int $me, int $messageId, string $emoji): array
{
    $memberId = chatMeId($me);
    $emoji = trim($emoji);
    if ($emoji === '' || mb_strlen($emoji) > 16 || preg_match('/[\s<>&"\'A-Za-z0-9]/u', $emoji) === 1) {
        return ['ok' => false, 'error' => 'Unbekannte Reaktion.'];
    }
    $message = chatMessageRow($messageId);
    if ($message === null || (int) $message['is_deleted'] === 1 || !chatCanAccessMessage($memberId, $message)) {
        return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
    }
    if (chatHasActiveBan($memberId, !empty($message['room_id']) ? (int) $message['room_id'] : null)) {
        return ['ok' => false, 'error' => 'Du bist für diesen Chat gesperrt.'];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {chat_reactions} WHERE message_id = :m AND member_id = :u AND reaction = :r');
        $stmt->execute([':m' => $messageId, ':u' => $memberId, ':r' => $emoji]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->prepare('DELETE FROM {chat_reactions} WHERE message_id = :m AND member_id = :u AND reaction = :r')
                ->execute([':m' => $messageId, ':u' => $memberId, ':r' => $emoji]);
            $active = false;
        } else {
            $pdo->prepare('INSERT IGNORE INTO {chat_reactions} (message_id, member_id, reaction) VALUES (:m, :u, :r)')
                ->execute([':m' => $messageId, ':u' => $memberId, ':r' => $emoji]);
            $active = true;
        }
        $row = chatMessageRow($messageId);
        $formatted = $row !== null ? chatFormatMessages([$row], $memberId)[0] : null;
        return ['ok' => true, 'active' => $active, 'reactions' => $formatted['reactions'] ?? [], 'msg' => $active ? 'Reaktion gesetzt.' : 'Reaktion entfernt.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Reaktionen sind noch nicht eingerichtet (Migration fehlt).'];
    }
}

/** Eigene Nachricht bearbeiten (15 Minuten, nicht wenn gemeldet). */
function chatEditMessage(array|int $me, int $messageId, string $text): array
{
    $memberId = chatMeId($me);
    $text = trim($text);
    if ($text === '' || mb_strlen($text) > 2000) {
        return ['ok' => false, 'error' => 'Die Nachricht darf nicht leer sein und höchstens 2000 Zeichen lang.'];
    }
    $message = chatMessageRow($messageId);
    if ($message === null || (int) $message['sender_id'] !== $memberId || (int) $message['is_deleted'] === 1) {
        return ['ok' => false, 'error' => 'Du kannst nur eigene Nachrichten bearbeiten.'];
    }
    if (chatHasOpenReport($messageId)) {
        return ['ok' => false, 'error' => 'Diese Nachricht wurde gemeldet und kann nicht bearbeitet werden, bis die Moderation sie geprüft hat.'];
    }
    if (time() - strtotime((string) $message['created_at']) > 15 * 60) {
        return ['ok' => false, 'error' => 'Bearbeiten geht nur innerhalb von 15 Minuten nach dem Senden.'];
    }
    $sanction = chatSanctionCheck($memberId, !empty($message['room_id']) ? (int) $message['room_id'] : null);
    if ($sanction !== null) {
        return ['ok' => false, 'error' => $sanction];
    }
    $ctx = [
        'kind' => !empty($message['room_id']) ? 'room' : 'private',
        'room_id' => !empty($message['room_id']) ? (int) $message['room_id'] : null,
        'group_id' => !empty($message['room_id']) ? (int) $message['room_id'] : 0,
        'recipient_id' => !empty($message['recipient_id']) ? (int) $message['recipient_id'] : null,
        'sender_id' => $memberId, 'message_id' => $messageId,
        'text' => $text, 'image_path' => (string) $message['image_path'],
        'voice_path' => (string) $message['voice_path'],
        'reply_to' => !empty($message['reply_to']) ? (int) $message['reply_to'] : null,
        'action' => 'edit',
    ];
    $botBlock = chatBotModerate($ctx);
    if ($botBlock !== null) {
        return ['ok' => false, 'error' => $botBlock];
    }
    if (function_exists('linkCheckText')) {
        $linkCheck = linkCheckText($text, $memberId, 'nachrichten');
        if (!($linkCheck['ok'] ?? true)) {
            return ['ok' => false, 'error' => 'Dieser Link ist nicht erlaubt: ' . (string) ($linkCheck['domain'] ?? '')];
        }
    }
    try {
        getPDO()->prepare('UPDATE {chat_messages} SET body = :b, is_edited = 1, edited_at = NOW() WHERE id = :id')
            ->execute([':b' => $text, ':id' => $messageId]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Bearbeiten ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $row = chatMessageRow($messageId);
    return ['ok' => true, 'message' => $row !== null ? chatFormatMessages([$row], $memberId)[0] : null, 'msg' => 'Nachricht bearbeitet.'];
}

/**
 * Nachricht löschen (soft, is_deleted). Regeln: privat nur eigene,
 * Raum nur Mod/Admin (auch nicht eigene), Autor nie bei offener Meldung.
 * $isPanelAdmin = Panel-Admin (users-Session) darf immer löschen.
 */
function chatDeleteMessage(array|int $me, int $messageId, bool $isPanelAdmin = false): array
{
    $memberId = chatMeId($me);
    $message = chatMessageRow($messageId);
    if ($message === null || (int) $message['is_deleted'] === 1) {
        return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
    }
    $isAuthor = (int) $message['sender_id'] === $memberId;
    if (!$isPanelAdmin) {
        if (!empty($message['room_id'])) {
            if (!chatCanModerateRoom($me, (int) $message['room_id'])) {
                return ['ok' => false, 'error' => 'Im Raum dürfen nur Moderatoren/Admins Nachrichten löschen.'];
            }
        } elseif (!$isAuthor) {
            return ['ok' => false, 'error' => 'Du kannst nur eigene Nachrichten löschen.'];
        }
        if ($isAuthor && chatHasOpenReport($messageId)) {
            return ['ok' => false, 'error' => 'Diese Nachricht wurde gemeldet und kann erst nach der Moderation gelöscht werden.'];
        }
    }
    try {
        getPDO()->prepare('UPDATE {chat_messages} SET is_deleted = 1, deleted_by = :by WHERE id = :id')
            ->execute([':by' => $memberId > 0 ? $memberId : null, ':id' => $messageId]);
        getPDO()->prepare('DELETE FROM {chat_reactions} WHERE message_id = :id')->execute([':id' => $messageId]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Löschen ist noch nicht eingerichtet (Migration fehlt).'];
    }
    return ['ok' => true, 'id' => $messageId, 'msg' => 'Nachricht gelöscht.'];
}

/** Nachricht melden (chat_reports, Moderation prüft im Admin-Panel). */
function chatReportMessage(array|int $me, int $messageId, string $reason, string $category = ''): array
{
    $memberId = chatMeId($me);
    $reason = trim($reason);
    // v8.3.1: Standardisierte Melde-Gründe (Kategorie + optionale Details).
    if ($category !== '' && !reportReasonCategoryValid($category)) {
        return ['ok' => false, 'error' => 'Bitte einen Melde-Grund auswählen.'];
    }
    if (mb_strlen($reason) > 500) {
        return ['ok' => false, 'error' => 'Die Details dürfen höchstens 500 Zeichen lang sein.'];
    }
    if ($category === 'sonstiges' && mb_strlen($reason) < 5) {
        return ['ok' => false, 'error' => 'Bitte bei „Sonstiges“ kurz beschreiben, was los ist.'];
    }
    if ($category === '' && mb_strlen($reason) < 5) {
        return ['ok' => false, 'error' => 'Bitte einen Melde-Grund auswählen.'];
    }
    if ($reason === '') {
        $reason = reportReasonCategoryLabel($category);
    }
    $message = chatMessageRow($messageId);
    if ($message === null || !chatCanAccessMessage($memberId, $message)) {
        return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
    }
    if ((int) $message['sender_id'] === $memberId) {
        return ['ok' => false, 'error' => 'Du kannst deine eigene Nachricht nicht melden.'];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM {chat_reports} WHERE message_id = :m AND reporter_id = :r AND status = 'open'");
        $stmt->execute([':m' => $messageId, ':r' => $memberId]);
        if ((int) $stmt->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Du hast diese Nachricht schon gemeldet — die Moderation prüft sie.'];
        }
        try {
            $pdo->prepare("INSERT INTO {chat_reports} (message_id, reporter_id, reason_category, reason, status) VALUES (:m, :r, :cat, :reason, 'open')")
                ->execute([':m' => $messageId, ':r' => $memberId, ':cat' => $category, ':reason' => $reason]);
        } catch (Throwable $ex) {
            $pdo->prepare("INSERT INTO {chat_reports} (message_id, reporter_id, reason, status) VALUES (:m, :r, :reason, 'open')")
                ->execute([':m' => $messageId, ':r' => $memberId, ':reason' => $reason]);
        }
        return ['ok' => true, 'msg' => 'Danke! Deine Meldung wurde an die Moderation geschickt.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Melden ist noch nicht eingerichtet (Migration fehlt).'];
    }
}

/* ================= Suche ================= */

/** Mitglieder suchen (für neuen privaten Chat; Blockierte ausgenommen). */
function chatSearchMembers(array|int $me, string $query, int $limit = 20): array
{
    $memberId = chatMeId($me);
    $query = trim($query);
    if (mb_strlen($query) < 2) {
        return [];
    }
    try {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $stmt = getPDO()->prepare(
            "SELECT m.id, m.username, m.display_name, m.avatar_url, m.role, m.last_activity, m.invisible_mode FROM {members} m"
            . " WHERE m.status = 'active' AND m.id != :me AND (m.username LIKE :q OR m.display_name LIKE :q2)"
            . ' AND NOT EXISTS (SELECT 1 FROM {blocks} b WHERE (b.blocker_id = :me2 AND b.blocked_id = m.id) OR (b.blocker_id = m.id AND b.blocked_id = :me3))'
            . ' ORDER BY m.display_name ASC LIMIT :lim'
        );
        $stmt->bindValue(':me', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':me2', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':me3', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':q', $like);
        $stmt->bindValue(':q2', $like);
        $stmt->bindValue(':lim', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $viewer=['id'=>$memberId,'status'=>'active'];
        $rows=array_values(array_filter($stmt->fetchAll(),fn($r)=>searchVisibleTo($viewer,['id'=>(int)$r['id'],'status'=>'active'])&&interactionAllows($viewer,['id'=>(int)$r['id'],'status'=>'active'],'who_message')));
        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'username' => (string) $r['username'],
            'display_name' => (string) $r['display_name'], 'avatar_url' => (string) $r['avatar_url'],
            'role' => (string) $r['role'], 'conv' => 'user:' . (int) $r['id'],
            'online' => (int) $r['invisible_mode'] !== 1 && !empty($r['last_activity'])
                && (time() - strtotime((string) $r['last_activity']) < 5 * 60)
                && privacyAllows(['id'=>$memberId,'status'=>'active'],['id'=>(int)$r['id'],'status'=>'active'],'privacy_online'),
        ], $rows);
    } catch (Throwable $ex) {
        return [];
    }
}

/**
 * Nachrichten suchen — nur in meinen Unterhaltungen (beigetretene Räume
 * + meine privaten Chats), nicht gelöschte, neueste zuerst.
 */
function chatSearchMessages(array|int $me, string $query, int $limit = 50): array
{
    $memberId = chatMeId($me);
    $query = trim($query);
    if (mb_strlen($query) < 2 || $memberId <= 0) {
        return [];
    }
    try {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $stmt = getPDO()->prepare(
            'SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role,'
            . ' r.name AS room_name, r.icon AS room_icon, p.display_name AS partner_display'
            . ' FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id'
            . ' LEFT JOIN {chat_rooms} r ON r.id = m.room_id'
            . ' LEFT JOIN {members} p ON p.id = CASE WHEN m.sender_id = :me0 THEN m.recipient_id ELSE m.sender_id END'
            . ' WHERE m.is_deleted = 0 AND m.body LIKE :q AND ('
            . '   (m.room_id IS NOT NULL AND EXISTS (SELECT 1 FROM {chat_room_members} rm WHERE rm.room_id = m.room_id AND rm.member_id = :me))'
            . '   OR (m.room_id IS NULL AND (m.sender_id = :me2 OR m.recipient_id = :me3))'
            . ' ) ORDER BY m.id DESC LIMIT :lim'
        );
        $stmt->bindValue(':me0', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':me', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':me2', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':me3', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':q', $like);
        $stmt->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        $formatted = chatFormatMessages($rows, $memberId);
        foreach ($formatted as $i => $msg) {
            $formatted[$i]['conv_name'] = !empty($rows[$i]['room_id'])
                ? (string) ($rows[$i]['room_icon'] ?? '💬') . ' ' . (string) ($rows[$i]['room_name'] ?? 'Raum')
                : (string) ($rows[$i]['partner_display'] ?? 'Privat');
        }
        return $formatted;
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= Admin: Räume CRUD ================= */

/** Eindeutigen Raum-Slug erzeugen (aus Name oder Wunsch-Slug). */
function chatRoomSlug(string $name, string $wanted = '', int $excludeRoomId = 0): string
{
    $base = function_exists('slugify') ? slugify($wanted !== '' ? $wanted : $name) : 'raum';
    $base = mb_substr($base, 0, 100);
    $slug = $base;
    $suffix = 2;
    try {
        while (true) {
            $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {chat_rooms} WHERE slug = :s AND id != :id');
            $stmt->execute([':s' => $slug, ':id' => $excludeRoomId]);
            if ((int) $stmt->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $base . '-' . $suffix++;
        }
    } catch (Throwable $ex) {
        return $slug . '-' . random_int(100, 999);
    }
}

/** Gültige aktive Mitglied-IDs filtern. */
function chatValidMemberIds(array $memberIds): array
{
    $memberIds = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn(int $id): bool => $id > 0)));
    if ($memberIds === []) {
        return [];
    }
    try {
        $ph = implode(',', array_fill(0, count($memberIds), '?'));
        $stmt = getPDO()->prepare("SELECT id FROM {members} WHERE id IN ($ph) AND status = 'active'");
        $stmt->execute($memberIds);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $ex) {
        return [];
    }
}

/**
 * Raum aus dem Admin-Panel anlegen (Aufrufer prüft Panel-Admin).
 * $opts: slowmode_seconds, is_locked, sort_order, slug.
 * Bot wird automatisch Mitglied. Owner: $ownerId oder erstes Mitglied/Bot.
 */
function chatAdminCreateRoom(string $name, string $description, string $icon, bool $isPublic, array $memberIds, int $ownerId = 0, array $opts = []): array
{
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 100) {
        return ['ok' => false, 'error' => 'Bitte einen Raum-Namen angeben (max. 100 Zeichen).'];
    }
    $valid = chatValidMemberIds($memberIds);
    $botId = chatBotMemberId();
    if ($ownerId <= 0 || !in_array($ownerId, $valid, true)) {
        $ownerId = $valid[0] ?? $botId;
    }
    try {
        $pdo = getPDO();
        $pdo->prepare('INSERT INTO {chat_rooms} (name, slug, icon, description, is_public, sort_order, slowmode_seconds, is_locked, created_by_admin) VALUES (:n, :slug, :i, :d, :p, :sort, :slow, :locked, 1)')
            ->execute([
                ':n' => $name,
                ':slug' => chatRoomSlug($name, (string) ($opts['slug'] ?? '')),
                ':i' => mb_substr(trim($icon) !== '' ? trim($icon) : '💬', 0, 16),
                ':d' => mb_substr(trim($description), 0, 255),
                ':p' => $isPublic ? 1 : 0,
                ':sort' => (int) ($opts['sort_order'] ?? 0),
                ':slow' => max(0, min(3600, (int) ($opts['slowmode_seconds'] ?? 0))),
                ':locked' => !empty($opts['is_locked']) ? 1 : 0,
            ]);
        $roomId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT IGNORE INTO {chat_room_members} (room_id, member_id, role) VALUES (:r, :m, :role)');
        foreach ($valid as $mid) {
            $ins->execute([':r' => $roomId, ':m' => $mid, ':role' => $mid === $ownerId ? 'owner' : 'member']);
        }
        if ($botId > 0 && !in_array($botId, $valid, true)) {
            $ins->execute([':r' => $roomId, ':m' => $botId, ':role' => $botId === $ownerId ? 'owner' : 'member']);
        }
        return ['ok' => true, 'id' => $roomId, 'msg' => 'Chat-Raum „' . $name . '“ angelegt' . ($botId > 0 ? ' (Bot ist Mitglied)' : '') . '.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Raum konnte nicht angelegt werden (Migration fehlt?).'];
    }
}

/**
 * Raum bearbeiten. $opts: slowmode_seconds, is_locked, sort_order, slug,
 * owner_id (neuer Owner, muss Mitglied sein), moderator_ids (Array).
 * Mitglieder werden abgeglichen; Bot bleibt immer Mitglied.
 */
function chatAdminUpdateRoom(int $roomId, string $name, string $description, string $icon, bool $isPublic, array $memberIds, array $opts = []): array
{
    $name = trim($name);
    if ($roomId <= 0 || $name === '' || mb_strlen($name) > 100) {
        return ['ok' => false, 'error' => 'Bitte einen Raum-Namen angeben (max. 100 Zeichen).'];
    }
    $room = chatRoomById($roomId);
    if ($room === null) {
        return ['ok' => false, 'error' => 'Raum nicht gefunden.'];
    }
    try {
        $pdo = getPDO();
        $pdo->prepare('UPDATE {chat_rooms} SET name = :n, slug = :slug, icon = :i, description = :d, is_public = :p, sort_order = :sort, slowmode_seconds = :slow, is_locked = :locked WHERE id = :id')
            ->execute([
                ':n' => $name,
                ':slug' => isset($opts['slug']) && trim((string) $opts['slug']) !== ''
                    ? chatRoomSlug($name, (string) $opts['slug'], $roomId)
                    : (string) $room['slug'],
                ':i' => mb_substr(trim($icon) !== '' ? trim($icon) : '💬', 0, 16),
                ':d' => mb_substr(trim($description), 0, 255),
                ':p' => $isPublic ? 1 : 0,
                ':sort' => isset($opts['sort_order']) ? (int) $opts['sort_order'] : (int) $room['sort_order'],
                ':slow' => isset($opts['slowmode_seconds']) ? max(0, min(3600, (int) $opts['slowmode_seconds'])) : (int) $room['slowmode_seconds'],
                ':locked' => isset($opts['is_locked']) ? (!empty($opts['is_locked']) ? 1 : 0) : (int) $room['is_locked'],
                ':id' => $roomId,
            ]);
        $valid = chatValidMemberIds($memberIds);
        $botId = chatBotMemberId();
        if ($botId > 0 && !in_array($botId, $valid, true)) {
            $valid[] = $botId;
        }
        $current = array_map(static fn(array $m): int => (int) $m['id'], chatRoomMembers($roomId));
        $ins = $pdo->prepare("INSERT IGNORE INTO {chat_room_members} (room_id, member_id, role) VALUES (:r, :m, 'member')");
        foreach ($valid as $mid) {
            if (!in_array($mid, $current, true)) {
                $ins->execute([':r' => $roomId, ':m' => $mid]);
            }
        }
        $del = $pdo->prepare('DELETE FROM {chat_room_members} WHERE room_id = :r AND member_id = :m');
        foreach ($current as $mid) {
            if (!in_array($mid, $valid, true)) {
                $del->execute([':r' => $roomId, ':m' => $mid]);
            }
        }
        // Rollen: Moderatoren + Owner setzen (Owner nur ein Mitglied).
        if (isset($opts['moderator_ids']) && is_array($opts['moderator_ids'])) {
            $modIds = chatValidMemberIds($opts['moderator_ids']);
            $pdo->prepare("UPDATE {chat_room_members} SET role = 'member' WHERE room_id = :r AND role = 'moderator'")
                ->execute([':r' => $roomId]);
            $upd = $pdo->prepare("UPDATE {chat_room_members} SET role = 'moderator' WHERE room_id = :r AND member_id = :m AND role != 'owner'");
            foreach ($modIds as $mid) {
                if (in_array($mid, $valid, true)) {
                    $upd->execute([':r' => $roomId, ':m' => $mid]);
                }
            }
        }
        $newOwner = (int) ($opts['owner_id'] ?? 0);
        if ($newOwner > 0 && in_array($newOwner, $valid, true)) {
            $pdo->prepare("UPDATE {chat_room_members} SET role = 'moderator' WHERE room_id = :r AND role = 'owner' AND member_id != :m")
                ->execute([':r' => $roomId, ':m' => $newOwner]);
            $pdo->prepare("UPDATE {chat_room_members} SET role = 'owner' WHERE room_id = :r AND member_id = :m")
                ->execute([':r' => $roomId, ':m' => $newOwner]);
        }
        return ['ok' => true, 'id' => $roomId, 'msg' => 'Chat-Raum „' . $name . '“ gespeichert.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Raum konnte nicht gespeichert werden (Migration fehlt?).'];
    }
}

/** Raum löschen (inkl. Nachrichten, Reaktionen, Reads, Prefs, Meldungen). */
function chatAdminDeleteRoom(int $roomId): array
{
    $room = chatRoomById($roomId);
    if ($room === null) {
        return ['ok' => false, 'error' => 'Raum nicht gefunden.'];
    }
    try {
        $pdo = getPDO();
        $pdo->prepare('DELETE rp FROM {chat_reports} rp JOIN {chat_messages} m ON m.id = rp.message_id WHERE m.room_id = :r')->execute([':r' => $roomId]);
        $pdo->prepare('DELETE rx FROM {chat_reactions} rx JOIN {chat_messages} m ON m.id = rx.message_id WHERE m.room_id = :r')->execute([':r' => $roomId]);
        $pdo->prepare('DELETE FROM {chat_messages} WHERE room_id = :r')->execute([':r' => $roomId]);
        $pdo->prepare('DELETE FROM {chat_room_members} WHERE room_id = :r')->execute([':r' => $roomId]);
        $pdo->prepare('DELETE FROM {chat_reads} WHERE conv_key = :c')->execute([':c' => 'room:' . $roomId]);
        $pdo->prepare('DELETE FROM {chat_prefs} WHERE conv_key = :c')->execute([':c' => 'room:' . $roomId]);
        $pdo->prepare('DELETE FROM {chat_typing} WHERE conv_key = :c')->execute([':c' => 'room:' . $roomId]);
        $pdo->prepare('UPDATE {chat_sanctions} SET room_id = NULL WHERE room_id = :r')->execute([':r' => $roomId]);
        $pdo->prepare('DELETE FROM {chat_rooms} WHERE id = :id')->execute([':id' => $roomId]);
        return ['ok' => true, 'msg' => 'Chat-Raum „' . (string) $room['name'] . '“ gelöscht.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Raum konnte nicht gelöscht werden.'];
    }
}

/** Alle Räume fürs Admin-Panel (Zähler + Owner). */
function chatAdminRooms(): array
{
    try {
        $rows = getPDO()->query(
            'SELECT r.*, (SELECT COUNT(*) FROM {chat_room_members} WHERE room_id = r.id) AS member_count,'
            . ' (SELECT COUNT(*) FROM {chat_messages} WHERE room_id = r.id) AS message_count,'
            . " (SELECT m.display_name FROM {chat_room_members} rm JOIN {members} m ON m.id = rm.member_id WHERE rm.room_id = r.id AND rm.role = 'owner' ORDER BY rm.joined_at ASC LIMIT 1) AS owner_name,"
            . " (SELECT rm.member_id FROM {chat_room_members} rm WHERE rm.room_id = r.id AND rm.role = 'owner' ORDER BY rm.joined_at ASC LIMIT 1) AS owner_id"
            . ' FROM {chat_rooms} r ORDER BY r.sort_order ASC, r.name ASC'
        )->fetchAll();
        return array_map(static fn(array $r): array => chatRoomShape($r, [
            'message_count' => (int) $r['message_count'],
            'owner_name' => (string) ($r['owner_name'] ?? ''),
            'owner_id' => (int) ($r['owner_id'] ?? 0),
            'created_by_admin' => (int) ($r['created_by_admin'] ?? 0) === 1,
        ]), $rows);
    } catch (Throwable $ex) {
        return [];
    }
}

/** Standard-Räume (Fresh-Seed + Admin-Ein-Klick, gleiche Slugs). */
function chatDefaultRooms(): array
{
    return [
        ['name' => 'Allgemein', 'slug' => 'allgemein', 'icon' => '💬', 'description' => 'Alles rund um die Community — einfach losplaudern.', 'sort_order' => 10],
        ['name' => 'Gaming-Talk', 'slug' => 'gaming-talk', 'icon' => '🎮', 'description' => 'Games, Clips, LFG und alles zum Zocken.', 'sort_order' => 20],
        ['name' => 'Stream-Chat', 'slug' => 'stream-chat', 'icon' => '📺', 'description' => 'Zum Stream: Fragen, Feedback und Hype.', 'sort_order' => 30],
        ['name' => 'Memes & Clips', 'slug' => 'memes-clips', 'icon' => '😂', 'description' => 'Memes, lustige Clips und Bilder.', 'sort_order' => 40],
        ['name' => 'Hilfe & Support', 'slug' => 'hilfe-support', 'icon' => '🆘', 'description' => 'Fragen zur Seite oder Technik? Hier hilft die Community.', 'sort_order' => 50],
    ];
}

/** Standard-Räume anlegen (vorhandene Namen/Slugs überspringen, Bot rein). */
function chatAdminCreateDefaultRooms(): array
{
    $created = 0;
    $skipped = 0;
    foreach (chatDefaultRooms() as $room) {
        try {
            // v8.1.1: Duplikat-Schutz über den NAMEN (case-insensitiv),
            // nicht nur Slug — vorhandene Räume wie „Allgemein“ mit
            // Slug /allgemein-1 wurden sonst doppelt angelegt.
            $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {chat_rooms} WHERE slug = :s OR LOWER(TRIM(name)) = LOWER(TRIM(:n))');
            $stmt->execute([':s' => $room['slug'], ':n' => $room['name']]);
            if ((int) $stmt->fetchColumn() > 0) {
                $skipped++;
                continue;
            }
        } catch (Throwable $ex) {
            return ['ok' => false, 'error' => 'Räume sind noch nicht eingerichtet (Migration fehlt).'];
        }
        $res = chatAdminCreateRoom($room['name'], $room['description'], $room['icon'], true, [], 0, [
            'slug' => $room['slug'], 'sort_order' => $room['sort_order'],
        ]);
        if ($res['ok']) {
            $created++;
        } else {
            $skipped++;
        }
    }
    return ['ok' => true, 'created' => $created, 'skipped' => $skipped,
        'msg' => $created . ' Standard-Raum/Räume angelegt, ' . $skipped . ' übersprungen (schon vorhanden).'];
}

/* ================= Admin: Meldungen / Suche / Statistik ================= */

/** Meldungen fürs Admin-Panel (mit Nachricht + Melder + Raum). */
function chatAdminReports(string $status = 'open', int $limit = 100): array
{
    if (!in_array($status, ['open', 'reviewed', 'dismissed', 'all'], true)) {
        $status = 'open';
    }
    try {
        $sql = 'SELECT rp.*, m.body, m.room_id, m.recipient_id, m.sender_id, m.is_deleted, m.created_at AS message_at,'
            . ' s.display_name AS sender_display, s.username AS sender_username,'
            . ' rep.display_name AS reporter_display, rep.username AS reporter_username,'
            . ' r.name AS room_name'
            . ' FROM {chat_reports} rp JOIN {chat_messages} m ON m.id = rp.message_id'
            . ' LEFT JOIN {members} s ON s.id = m.sender_id'
            . ' LEFT JOIN {members} rep ON rep.id = rp.reporter_id'
            . ' LEFT JOIN {chat_rooms} r ON r.id = m.room_id'
            . ($status !== 'all' ? ' WHERE rp.status = :status' : '')
            . ' ORDER BY rp.created_at DESC LIMIT :lim';
        $stmt = getPDO()->prepare($sql);
        if ($status !== 'all') {
            $stmt->bindValue(':status', $status);
        }
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Meldung abschließen (reviewed|dismissed), optional Nachricht löschen. */
function chatAdminResolveReport(int $reportId, string $status, bool $deleteMessage = false): array
{
    if (!in_array($status, ['reviewed', 'dismissed'], true)) {
        return ['ok' => false, 'error' => 'Unbekannter Status.'];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT message_id FROM {chat_reports} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $reportId]);
        $messageId = (int) ($stmt->fetchColumn() ?: 0);
        if ($messageId <= 0) {
            return ['ok' => false, 'error' => 'Meldung nicht gefunden.'];
        }
        $pdo->prepare('UPDATE {chat_reports} SET status = :s WHERE id = :id')
            ->execute([':s' => $status, ':id' => $reportId]);
        if ($deleteMessage) {
            chatDeleteMessage(0, $messageId, true);
        }
        return ['ok' => true, 'msg' => 'Meldung ' . ($status === 'reviewed' ? 'als geprüft markiert' : 'verworfen') . ($deleteMessage ? ', Nachricht gelöscht' : '') . '.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Meldungen sind noch nicht eingerichtet (Migration fehlt).'];
    }
}

/** Admin-Nachrichtensuche (alle Räume + privat, nur Panel-Admin). */
function chatAdminSearchMessages(string $query, int $limit = 50): array
{
    $query = trim($query);
    if (mb_strlen($query) < 2) {
        return [];
    }
    try {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $stmt = getPDO()->prepare(
            'SELECT m.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, s.role AS sender_role,'
            . ' r.name AS room_name FROM {chat_messages} m LEFT JOIN {members} s ON s.id = m.sender_id'
            . ' LEFT JOIN {chat_rooms} r ON r.id = m.room_id WHERE m.body LIKE :q ORDER BY m.id DESC LIMIT :lim'
        );
        $stmt->bindValue(':q', $like);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        $formatted = chatFormatMessages($rows, 0);
        foreach ($formatted as $i => $msg) {
            $formatted[$i]['conv_name'] = !empty($rows[$i]['room_id'])
                ? (string) ($rows[$i]['room_name'] ?? 'Raum') : 'Privat';
            $formatted[$i]['room_id'] = !empty($rows[$i]['room_id']) ? (int) $rows[$i]['room_id'] : null;
            $formatted[$i]['recipient_id'] = !empty($rows[$i]['recipient_id']) ? (int) $rows[$i]['recipient_id'] : null;
        }
        return $formatted;
    } catch (Throwable $ex) {
        return [];
    }
}

/** Chat-Statistik fürs Admin-Panel. */
function chatAdminStats(): array
{
    $stats = ['rooms' => 0, 'public_rooms' => 0, 'messages' => 0, 'room_messages' => 0,
        'private_messages' => 0, 'messages_today' => 0, 'open_reports' => 0, 'active_sanctions' => 0];
    try {
        $pdo = getPDO();
        $stats['rooms'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_rooms}')->fetchColumn();
        $stats['public_rooms'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_rooms} WHERE is_public = 1')->fetchColumn();
        $stats['messages'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_messages} WHERE is_deleted = 0')->fetchColumn();
        $stats['room_messages'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_messages} WHERE room_id IS NOT NULL AND is_deleted = 0')->fetchColumn();
        $stats['private_messages'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_messages} WHERE room_id IS NULL AND is_deleted = 0')->fetchColumn();
        $stats['messages_today'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_messages} WHERE DATE(created_at) = CURDATE()')->fetchColumn();
        $stats['open_reports'] = (int) $pdo->query("SELECT COUNT(*) FROM {chat_reports} WHERE status = 'open'")->fetchColumn();
        $stats['active_sanctions'] = (int) $pdo->query('SELECT COUNT(*) FROM {chat_sanctions} WHERE expires_at IS NULL OR expires_at > NOW()')->fetchColumn();
    } catch (Throwable $ex) {
    }
    return $stats;
}

/** v8.1.0: Text einer gemeldeten Chat-Nachricht für Admin → Moderation. */
function chatReportedMessageText(string $kind, int $messageId): array
{
    try {
        $stmt = getPDO()->prepare('SELECT cm.body AS message, cm.body, cm.room_id, m.display_name AS sender_display, m.username AS sender_username FROM {chat_messages} cm JOIN {members} m ON m.id = cm.sender_id WHERE cm.id = :id LIMIT 1');
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : [];
    } catch (Throwable $ex) {
        return [];
    }
}

/* ---------- v8.1.3: GIFs über Giphy (Proxy, Key bleibt serverseitig) ---------- */
function chatGifConfigured(): bool
{
    return trim(setting('giphy_api_key', '')) !== '';
}

/** Nur echte Giphy-Media-URLs als GIF-Nachricht zulassen. */
function chatGifValidateUrl(string $url): bool
{
    $url = trim($url);
    if (strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $parts = parse_url($url);
    if (($parts['scheme'] ?? '') !== 'https') {
        return false;
    }
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (preg_match('/^media\d*\.giphy\.com$/', $host) !== 1) {
        return false;
    }
    return preg_match('/\.gif$/i', (string) ($parts['path'] ?? '')) === 1;
}

/** Giphy-Antwort in schlanke Liste wandeln (testbar ohne Netz). */
function chatGiphyParse(string $json): array
{
    $data = json_decode($json, true);
    $out = [];
    foreach ((array) ($data['data'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $images = (array) ($item['images'] ?? []);
        $full = (array) ($images['downsized_medium'] ?? ($images['original'] ?? []));
        $prev = (array) ($images['fixed_width_small'] ?? ($images['preview_gif'] ?? $full));
        $url = (string) ($full['url'] ?? '');
        if (!chatGifValidateUrl($url)) {
            continue;
        }
        $out[] = [
            'id' => (string) ($item['id'] ?? ''),
            'title' => (string) ($item['title'] ?? 'GIF'),
            'url' => $url,
            'preview' => chatGifValidateUrl((string) ($prev['url'] ?? '')) ? (string) $prev['url'] : $url,
            'width' => (int) ($full['width'] ?? 0),
            'height' => (int) ($full['height'] ?? 0),
        ];
    }
    return $out;
}

/** Trending (Cache 10 Min.) oder Suche über die Giphy-API, Rating fest pg. */
function chatGiphyFetch(string $query): array
{
    $key = trim(setting('giphy_api_key', ''));
    if ($key === '') {
        return ['ok' => true, 'configured' => false, 'results' => []];
    }
    $query = trim(mb_substr($query, 0, 80));
    $cacheFile = __DIR__ . '/../cache/giphy-trending.json';
    if ($query === '' && is_file($cacheFile) && filemtime($cacheFile) > time() - 600) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            return ['ok' => true, 'configured' => true, 'results' => $cached, 'cached' => true];
        }
    }
    $base = getenv('GIPHY_API_BASE') ?: 'https://api.giphy.com/v1/gifs';
    $endpoint = $query === '' ? '/trending' : '/search';
    $params = ['api_key' => $key, 'limit' => 24, 'rating' => 'pg', 'lang' => 'de'];
    if ($query !== '') {
        $params['q'] = $query;
    }
    $url = rtrim($base, '/') . $endpoint . '?' . http_build_query($params);
    $json = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4]);
        $json = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($json === false || $code !== 200) {
            return ['ok' => false, 'configured' => true, 'error' => 'GIFs konnten gerade nicht geladen werden. Bitte später erneut versuchen.'];
        }
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
        $json = @file_get_contents($url, false, $ctx);
        if ($json === false) {
            return ['ok' => false, 'configured' => true, 'error' => 'GIFs konnten gerade nicht geladen werden. Bitte später erneut versuchen.'];
        }
    }
    $results = chatGiphyParse((string) $json);
    if ($query === '') {
        @file_put_contents($cacheFile, json_encode($results));
    }
    return ['ok' => true, 'configured' => true, 'results' => $results];
}
