<?php
// v7.0 Paket C: Private Chats & Chat-Leiste — zentrale Helfer.
// Private 1-zu-1-Chats (aus v6.5 ausgebaut) + Gruppen-Chats OHNE
// Mitglieder-Limit + Shoutbox-Kanäle + Online-Status + Tipp-Anzeige.
// Regeln (Florian-Korrektur): Eigene Nachrichten in GRUPPEN-Chats dürfen
// Nutzer NICHT löschen — nur Mod/Admin mit Berechtigung moderate.delete.
// In privaten 1-zu-1-Chats bleibt Löschen eigener Nachrichten erlaubt.
// Alle Funktionen sind defensiv: Fehlt eine v7.0-Tabelle (alte DB ohne
// Migration), liefern sie leere Werte bzw. false zurück.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
// v7.1-BUGFIX (Live-Befund: Shoutbox-Kanal-Tabs zeigten in jedem Kanal
// dieselbe Nachricht): v70ColumnExists()/v70TableExists() liegen in
// gamification.php, die auf Seiten wie shoutbox.php/nachrichten.php NICHT
// geladen war, bevor chat.php seine Queries baute. Dann griff überall der
// Fallback ohne Kanal-Filter (bzw. Reply/Bild/Lesebestätigung wurde still
// übersprungen). chat.php lädt gamification.php jetzt selbst — kein Zyklus
// (gamification.php braucht nur functions.php + points.php).
require_once __DIR__ . '/gamification.php';
// v8.0-BUGFIX: linkCheckText() liegt in link_security.php — chat-api.php
// lädt community.php nicht, Senden brach dort mit Fatal ab.
require_once __DIR__ . '/link_security.php';

/**
 * v8.0.1: Bot-Hooks (Plugin Hilfe-Chatbot v1.2.0). Der Kern läuft auch
 * ohne Plugin: Die Hooks greifen nur, wenn das Plugin die Funktionen
 * bereitstellt, und Fehler im Plugin brechen das Senden nie ab.
 * - hilfeBotChatModerate($ctx): VOR dem Speichern (AutoMod/Mute/Ban/
 *   Lock). Rückgabe: Fehlermeldung (string) bzw. ['ok'=>false,
 *   'error'=>…] = blockiert, sonst null/['ok'=>true] = erlaubt.
 * - hilfeBotChatMessage($ctx): NACH dem Speichern (Befehle/FAQ), mit
 *   message_id. Bot-Antworten schreibt das Plugin direkt in dieselbe
 *   Unterhaltung/Gruppe — sichtbar in Leiste UND Chat-Seite.
 * $ctx: kind (private|group), sender_id, recipient_id (privat),
 * group_id (Gruppe), text, image_path, voice_path, reply_to.
 */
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

function chatBotAfterMessage(array $ctx): void
{
    if (!function_exists('hilfeBotChatMessage')) {
        return;
    }
    try {
        hilfeBotChatMessage($ctx);
    } catch (Throwable $ex) {
        // Bot-Fehler darf das Senden nie brechen.
    }
}

/** v8.0.1: Chat-Sperre (members.chat_banned) gilt für BEIDE Chat-
 *  Systeme (Leiste + Seite, gleiche API) — auch ohne Bot-Plugin. */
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

/** Shoutbox-Kanäle der Chat-Leiste (nur bei aktiver Shoutbox, v8.0.1). */
function chatChannels(): array
{
    // v7.1: + Hilfe + Suche Spieler (Kanäle der Live-Seite).
    return [
        'allgemein' => 'Allgemein',
        'gaming' => 'Gaming',
        'offtopic' => 'Off-Topic',
        'technik' => 'Technik',
        'hilfe' => 'Hilfe',
        'suche-spieler' => 'Suche Spieler',
    ];
}

function chatChannelLabel(string $channel): string
{
    return chatChannels()[$channel] ?? 'Allgemein';
}

/** Upload-Ordner uploads/chat/ anlegen + Skript-/Listing-Schutz (v8.0). */
function chatEnsureUploadDir(): ?string
{
    $dir = __DIR__ . '/../uploads/chat';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return null;
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "# v8.0: Chat-Uploads (Bilder + Sprachnachrichten) — keine Skripte ausführen.\n"
            . "php_flag engine off\nOptions -ExecCGI -Indexes\n"
            . "<FilesMatch \"\\.(php[0-9]*|phtml|phar|cgi|pl|py|rb|sh|html?|js|shtml|exe|com|bat|htaccess)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

/** Bild-Anhang für Chats (JPG/PNG/GIF/WebP, max. 8 MB — v8.0). */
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

/**
 * Sprachnachricht-Upload (v8.0): WebM/Ogg/MP3/M4A/MP4 (MediaRecorder
 * liefert je nach Browser webm/ogg/mp4), max. 10 MB. Endung UND
 * MIME-Typ (finfo) werden geprüft, Dateiname ist zufällig.
 */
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

/** Hat die Tabelle die v8.0-Spalte voice_path? (Migration evtl. noch offen.) */
function chatHasVoiceColumn(string $table): bool
{
    return function_exists('v70ColumnExists') && v70ColumnExists($table, 'voice_path');
}

/* ================= Private 1-zu-1-Chats ================= */

/** Private Nachricht senden (max. 2000 Zeichen, optional Antwort + Bild). */
function chatSendPrivate(int $senderId, array $recipient, string $text, ?int $replyTo = null, string $imagePath = '', string $voicePath = ''): array
{
    if (!canSendMessage($senderId, $recipient)) {
        return ['ok' => false, 'error' => 'Du kannst diesem Mitglied keine Nachricht schicken (blockiert oder gesperrt).'];
    }
    $text = trim($text);
    if ($text === '' && $imagePath === '' && $voicePath === '') {
        return ['ok' => false, 'error' => 'Bitte einen Text eingeben, ein Bild anhängen oder eine Sprachnachricht aufnehmen.'];
    }
    if ($voicePath !== '' && !chatHasVoiceColumn('private_messages')) {
        return ['ok' => false, 'error' => 'Sprachnachrichten sind noch nicht eingerichtet (Migration fehlt).'];
    }
    if (mb_strlen($text) > 2000) {
        return ['ok' => false, 'error' => 'Die Nachricht darf höchstens 2000 Zeichen lang sein.'];
    }
    if (chatSenderIsBanned($senderId)) {
        return ['ok' => false, 'error' => 'Du bist für den Chat gesperrt (Mute/Chat-Sperre). Wende dich bei Fragen an die Moderation.'];
    }
    $botBlock = chatBotModerate(['kind' => 'private', 'sender_id' => $senderId, 'recipient_id' => (int) $recipient['id'], 'group_id' => 0, 'text' => $text, 'image_path' => $imagePath, 'voice_path' => $voicePath, 'reply_to' => $replyTo]);
    if ($botBlock !== null) {
        return ['ok' => false, 'error' => $botBlock];
    }
    if (!floodCheck('nachricht', 'member:' . $senderId, 10, 1)) {
        return ['ok' => false, 'error' => 'Bitte warte 10 Sekunden, bevor du die nächste Nachricht schickst.'];
    }
    $linkCheck = linkCheckText($text, $senderId, 'nachrichten');
    if (!$linkCheck['ok']) {
        return ['ok' => false, 'error' => 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain']];
    }
    $pdo = getPDO();
    $cols = 'sender_id, recipient_id, message';
    $vals = ':s, :r, :m';
    $params = [':s' => $senderId, ':r' => (int) $recipient['id'], ':m' => $text];
    if (function_exists('v70ColumnExists') && v70ColumnExists('private_messages', 'reply_to') && $replyTo !== null && $replyTo > 0) {
        $cols .= ', reply_to';
        $vals .= ', :rp';
        $params[':rp'] = $replyTo;
    }
    if (function_exists('v70ColumnExists') && v70ColumnExists('private_messages', 'image_path') && $imagePath !== '') {
        $cols .= ', image_path';
        $vals .= ', :img';
        $params[':img'] = $imagePath;
    }
    if ($voicePath !== '') {
        $cols .= ', voice_path';
        $vals .= ', :voice';
        $params[':voice'] = $voicePath;
    }
    $pdo->prepare('INSERT INTO {private_messages} (' . $cols . ') VALUES (' . $vals . ')')->execute($params);
    $id = (int) $pdo->lastInsertId();
    // v7.0: War der Chat-Tab beim Empfänger (oder Sender) gelöscht, zeigt
    // eine neue Nachricht die Unterhaltung wieder an.
    try {
        $pdo->prepare('DELETE FROM {chat_hidden_conversations} WHERE (member_id = :r AND partner_id = :s) OR (member_id = :s2 AND partner_id = :r2)')->execute([':r' => (int) $recipient['id'], ':s' => $senderId, ':s2' => $senderId, ':r2' => (int) $recipient['id']]);
    } catch (Throwable $ex) {
    }
    // Keine Glocke, wenn der Empfänger diesen Chat stummgeschaltet hat.
    if (!chatIsMuted((int) $recipient['id'], $senderId, null) && function_exists('notifyMember')) {
        $senderName = 'Ein Mitglied';
        $senderUsername = '';
        try {
            $sStmt = getPDO()->prepare('SELECT username, display_name FROM {members} WHERE id = :id LIMIT 1');
            $sStmt->execute([':id' => $senderId]);
            $sRow = $sStmt->fetch();
            if ($sRow !== false) {
                $senderName = (string) $sRow['display_name'];
                $senderUsername = (string) $sRow['username'];
            }
        } catch (Throwable $ex) {
        }
        notifyMember((int) $recipient['id'], 'private_message', $senderId, $id,
            $senderName . ' hat dir eine Nachricht geschrieben.',
            'chat.php?chat=user:' . $senderId);
    }
    // v8.0.1: Bot-Befehle im privaten Chat (Antwort in derselben 1:1).
    chatBotAfterMessage(['kind' => 'private', 'message_id' => $id, 'sender_id' => $senderId, 'recipient_id' => (int) $recipient['id'], 'group_id' => 0, 'text' => $text, 'image_path' => $imagePath, 'voice_path' => $voicePath, 'reply_to' => $replyTo]);
    return ['ok' => true, 'id' => $id, 'msg' => 'Nachricht gesendet.'];
}

/** Unterhaltung mit einem Partner (Verlauf, neueste zuerst umkehrbar). */
function chatConversation(int $memberId, int $partnerId, int $limit = 200, int $afterId = 0): array
{
    try {
        $sql = 'SELECT pm.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar FROM {private_messages} pm'
            . ' JOIN {members} s ON s.id = pm.sender_id'
            . ' WHERE ((pm.sender_id = :me1 AND pm.recipient_id = :p1) OR (pm.sender_id = :p2 AND pm.recipient_id = :me2))';
        $params = [':me1' => $memberId, ':p1' => $partnerId, ':p2' => $partnerId, ':me2' => $memberId];
        if ($afterId > 0) {
            $sql .= ' AND pm.id > :after';
            $params[':after'] = $afterId;
        }
        $sql .= ' ORDER BY pm.created_at ASC, pm.id ASC LIMIT :lim';
        $stmt = getPDO()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Als gelesen markieren + Lesebestätigung (read_at) für eigene Nachrichten. */
function chatMarkRead(int $memberId, int $partnerId): void
{
    try {
        $pdo = getPDO();
        if (function_exists('v70ColumnExists') && v70ColumnExists('private_messages', 'read_at')) {
            $pdo->prepare('UPDATE {private_messages} SET is_read = 1, read_at = NOW() WHERE recipient_id = :me AND sender_id = :p AND is_read = 0')->execute([':me' => $memberId, ':p' => $partnerId]);
            // Eigene gesendete Nachrichten: Partner hat sie gelesen.
            $pdo->prepare('UPDATE {private_messages} SET read_at = NOW() WHERE sender_id = :me AND recipient_id = :p AND is_read = 1 AND read_at IS NULL')->execute([':me' => $memberId, ':p' => $partnerId]);
        } else {
            $pdo->prepare('UPDATE {private_messages} SET is_read = 1 WHERE recipient_id = :me AND sender_id = :p AND is_read = 0')->execute([':me' => $memberId, ':p' => $partnerId]);
        }
    } catch (Throwable $ex) {
    }
}

/** Eigene Nachricht als ungelesen markieren (für den Empfänger sichtbar). */
function chatMarkUnread(int $memberId, int $messageId): bool
{
    try {
        $stmt = getPDO()->prepare('UPDATE {private_messages} SET is_read = 0 WHERE id = :id AND recipient_id = :m');
        $stmt->execute([':id' => $messageId, ':m' => $memberId]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Eigene private Nachricht bearbeiten — max. 5 Minuten, „bearbeitet“-Markierung. */
function chatEditPrivateMessage(int $memberId, int $messageId, string $text): array
{
    $text = trim($text);
    if ($text === '' || mb_strlen($text) > 2000) {
        return ['ok' => false, 'error' => 'Die Nachricht darf nicht leer sein und höchstens 2000 Zeichen lang.'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT sender_id, created_at FROM {private_messages} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $messageId]);
    $row = $stmt->fetch();
    if ($row === false || (int) $row['sender_id'] !== $memberId) {
        return ['ok' => false, 'error' => 'Du kannst nur eigene Nachrichten bearbeiten.'];
    }
    if (chatHasOpenReport('private', $messageId)) {
        return ['ok' => false, 'error' => 'Diese Nachricht wurde gemeldet und kann nicht bearbeitet werden, bis die Moderation sie geprüft hat.'];
    }
    if (time() - strtotime((string) $row['created_at']) > 5 * 60) {
        return ['ok' => false, 'error' => 'Bearbeiten geht nur innerhalb von 5 Minuten nach dem Senden.'];
    }
    $linkCheck = linkCheckText($text, $memberId, 'nachrichten');
    if (!$linkCheck['ok']) {
        return ['ok' => false, 'error' => 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain']];
    }
    if (function_exists('v70ColumnExists') && v70ColumnExists('private_messages', 'edited_at')) {
        $pdo->prepare('UPDATE {private_messages} SET message = :m, edited_at = NOW() WHERE id = :id')->execute([':m' => $text, ':id' => $messageId]);
    } else {
        $pdo->prepare('UPDATE {private_messages} SET message = :m WHERE id = :id')->execute([':m' => $text, ':id' => $messageId]);
    }
    return ['ok' => true, 'msg' => 'Nachricht bearbeitet.'];
}

/* ================= Melden + Sperre gemeldeter Nachrichten ================= */

/** Hat eine Nachricht eine offene Meldung (Typ 'chat_nachricht')? */
function chatHasOpenReport(string $kind, int $messageId): bool
{
    try {
        $stmt = getPDO()->prepare("SELECT COUNT(*) FROM {reports} WHERE target_type = 'chat_nachricht' AND target_kind = :k AND target_id = :id AND status = 'open'");
        $stmt->execute([':k' => $kind, ':id' => $messageId]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Nachricht melden (privat oder Gruppe) — landet in der Moderations-Queue. */
function chatReportMessage(int $reporterId, string $kind, int $messageId, string $reason): array
{
    if (!in_array($kind, ['private', 'group'], true)) {
        return ['ok' => false, 'error' => 'Unbekannte Nachrichten-Art.'];
    }
    $reason = trim($reason);
    if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
        return ['ok' => false, 'error' => 'Bitte einen Grund angeben (5–500 Zeichen).'];
    }
    $pdo = getPDO();
    if ($kind === 'private') {
        $stmt = $pdo->prepare('SELECT sender_id, recipient_id FROM {private_messages} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch();
        if ($row === false || ((int) $row['sender_id'] !== $reporterId && (int) $row['recipient_id'] !== $reporterId)) {
            return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
        }
    } else {
        $stmt = $pdo->prepare('SELECT sender_id, group_id FROM {chat_group_messages} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch();
        if ($row === false || !chatIsGroupMember($reporterId, (int) $row['group_id'])) {
            return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
        }
    }
    $dup = $pdo->prepare("SELECT COUNT(*) FROM {reports} WHERE target_type = 'chat_nachricht' AND target_kind = :k AND target_id = :id AND reporter_id = :r AND status = 'open'");
    $dup->execute([':k' => $kind, ':id' => $messageId, ':r' => $reporterId]);
    if ((int) $dup->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Du hast diese Nachricht schon gemeldet — die Moderation prüft sie.'];
    }
    try {
        $pdo->prepare("INSERT INTO {reports} (reporter_id, target_type, target_kind, target_id, reason, status) VALUES (:r, 'chat_nachricht', :k, :id, :reason, 'open')")->execute([':r' => $reporterId, ':k' => $kind, ':id' => $messageId, ':reason' => $reason]);
    } catch (Throwable $ex) {
        // Alte DB ohne target_kind-Spalte: ohne Art melden.
        $pdo->prepare("INSERT INTO {reports} (reporter_id, target_type, target_id, reason, status) VALUES (:r, 'chat_nachricht', :id, :reason, 'open')")->execute([':r' => $reporterId, ':id' => $messageId, ':reason' => $reason]);
    }
    return ['ok' => true, 'msg' => 'Danke! Deine Meldung wurde an die Moderation geschickt. Die Nachricht ist jetzt für Löschung/Bearbeitung gesperrt, bis sie geprüft wurde.'];
}

/** Liegt in einer privaten Unterhaltung eine offene Meldung? */
function chatOpenReportInConversation(int $memberId, int $partnerId): bool
{
    try {
        $stmt = getPDO()->prepare("SELECT COUNT(*) FROM {reports} r JOIN {private_messages} pm ON pm.id = r.target_id WHERE r.target_type = 'chat_nachricht' AND r.target_kind = 'private' AND r.status = 'open' AND ((pm.sender_id = :me AND pm.recipient_id = :p) OR (pm.sender_id = :p2 AND pm.recipient_id = :me2))");
        $stmt->execute([':me' => $memberId, ':p' => $partnerId, ':p2' => $partnerId, ':me2' => $memberId]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/**
 * Chat-Tab löschen (nur private 1-zu-1-Chats): Die ganze Unterhaltung wird
 * FÜR MICH aus der Chat-Liste entfernt/geschlossen — die Nachrichten
 * bleiben für den anderen Partner sichtbar. Einzelne eigene Nachrichten
 * können in privaten Chats NICHT gelöscht werden (Florian-Korrektur).
 * Liegt eine offene Meldung in der Unterhaltung, ist das Löschen
 * gesperrt, bis die Moderation sie geprüft hat.
 */
function chatDeleteChatTab(int $memberId, int $partnerId): array
{
    if (chatOpenReportInConversation($memberId, $partnerId)) {
        return ['ok' => false, 'error' => 'Diese Unterhaltung enthält eine gemeldete Nachricht und kann erst nach der Moderation gelöscht werden.'];
    }
    try {
        getPDO()->prepare('INSERT INTO {chat_hidden_conversations} (member_id, partner_id) VALUES (:m, :p) ON DUPLICATE KEY UPDATE hidden_at = NOW()')->execute([':m' => $memberId, ':p' => $partnerId]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Chat-Tab löschen ist noch nicht eingerichtet (Migration fehlt).'];
    }
    return ['ok' => true, 'msg' => 'Chat-Tab gelöscht — die Unterhaltung ist aus deiner Liste entfernt. Dein Partner sieht die Nachrichten weiterhin.'];
}

/** Text einer gemeldeten Chat-Nachricht (für die Moderations-Queue). */
function chatReportedMessageText(string $kind, int $messageId): array
{
    try {
        $pdo = getPDO();
        if ($kind === 'group') {
            $stmt = $pdo->prepare('SELECT gm.message, gm.created_at, m.display_name AS sender_display FROM {chat_group_messages} gm JOIN {members} m ON m.id = gm.sender_id WHERE gm.id = :id LIMIT 1');
        } else {
            $stmt = $pdo->prepare('SELECT pm.message, pm.created_at, m.display_name AS sender_display FROM {private_messages} pm JOIN {members} m ON m.id = pm.sender_id WHERE pm.id = :id LIMIT 1');
        }
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch();
        return $row === false ? [] : $row;
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= Nachrichten-Reaktionen (6 Emojis, wie Wall) ================= */

function chatReactToMessage(int $memberId, int $messageId, string $reaction): array
{
    $reactions = ['like', 'liebe', 'haha', 'wow', 'traurig', 'wuetend'];
    if (!in_array($reaction, $reactions, true)) {
        return ['ok' => false, 'error' => 'Unbekannte Reaktion.'];
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT sender_id, recipient_id FROM {private_messages} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $messageId]);
        $row = $stmt->fetch();
        if ($row === false || ((int) $row['sender_id'] !== $memberId && (int) $row['recipient_id'] !== $memberId)) {
            return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
        }
        $old = $pdo->prepare('SELECT reaction FROM {message_reactions} WHERE message_id = :m AND member_id = :u LIMIT 1');
        $old->execute([':m' => $messageId, ':u' => $memberId]);
        $oldReaction = $old->fetchColumn();
        if ($oldReaction === $reaction) {
            $pdo->prepare('DELETE FROM {message_reactions} WHERE message_id = :m AND member_id = :u')->execute([':m' => $messageId, ':u' => $memberId]);
            return ['ok' => true, 'msg' => 'Reaktion zurückgenommen.'];
        }
        $pdo->prepare('INSERT INTO {message_reactions} (message_id, member_id, reaction) VALUES (:m, :u, :r) ON DUPLICATE KEY UPDATE reaction = VALUES(reaction)')->execute([':m' => $messageId, ':u' => $memberId, ':r' => $reaction]);
        return ['ok' => true, 'msg' => 'Reaktion gespeichert.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Reaktionen sind noch nicht eingerichtet (Migration fehlt).'];
    }
}

function chatMessageReactions(int $messageId): array
{
    try {
        $stmt = getPDO()->prepare('SELECT reaction, COUNT(*) AS c FROM {message_reactions} WHERE message_id = :m GROUP BY reaction');
        $stmt->execute([':m' => $messageId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['reaction']] = (int) $row['c'];
        }
        return $out;
    } catch (Throwable $ex) {
        return [];
    }
}

function chatReactionEmoji(string $reaction): string
{
    return ['like' => '👍', 'liebe' => '❤️', 'haha' => '😂', 'wow' => '😮', 'traurig' => '😢', 'wuetend' => '😡'][$reaction] ?? '👍';
}

/**
 * v8.0.1: Reaktionen auch in Gruppen-Chats (eigene Tabelle
 * chat_group_message_reactions, gleiche 6 Emojis wie privat). Nur
 * Gruppen-Mitglieder; erneut tippen nimmt die Reaktion zurück.
 * Defensiv: Fehlt die Tabelle (Migration offen), ehrlicher Fehler.
 */
function chatReactToGroupMessage(int $memberId, int $messageId, string $reaction): array
{
    $allowed = ['like', 'liebe', 'haha', 'wow', 'traurig', 'wuetend'];
    if (!in_array($reaction, $allowed, true)) {
        return ['ok' => false, 'error' => 'Unbekannte Reaktion.'];
    }
    try {
        $stmt = getPDO()->prepare('SELECT group_id FROM {chat_group_messages} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $messageId]);
        $groupId = (int) ($stmt->fetchColumn() ?: 0);
        if ($groupId <= 0) {
            return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
        }
        if (!chatIsGroupMember($memberId, $groupId)) {
            return ['ok' => false, 'error' => 'Du bist kein Mitglied dieser Gruppe.'];
        }
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT reaction FROM {chat_group_message_reactions} WHERE message_id = :m AND member_id = :me LIMIT 1');
        $stmt->execute([':m' => $messageId, ':me' => $memberId]);
        $existing = $stmt->fetchColumn();
        if ($existing === $reaction) {
            $pdo->prepare('DELETE FROM {chat_group_message_reactions} WHERE message_id = :m AND member_id = :me')
                ->execute([':m' => $messageId, ':me' => $memberId]);
            return ['ok' => true, 'msg' => 'Reaktion entfernt.'];
        }
        $pdo->prepare('INSERT INTO {chat_group_message_reactions} (message_id, member_id, reaction) VALUES (:m, :me, :r) ON DUPLICATE KEY UPDATE reaction = VALUES(reaction)')
            ->execute([':m' => $messageId, ':me' => $memberId, ':r' => $reaction]);
        return ['ok' => true, 'msg' => 'Reaktion gesetzt.'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Gruppen-Reaktionen sind noch nicht eingerichtet (Migration fehlt — install/?repair=1).'];
    }
}

/** Reaktionen einer Gruppen-Nachricht: [reaktion => Anzahl]. */
function chatGroupMessageReactions(int $messageId): array
{
    $out = [];
    try {
        $stmt = getPDO()->prepare('SELECT reaction, COUNT(*) AS c FROM {chat_group_message_reactions} WHERE message_id = :m GROUP BY reaction');
        $stmt->execute([':m' => $messageId]);
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['reaction']] = (int) $row['c'];
        }
    } catch (Throwable $ex) {
    }
    return $out;
}

/* ================= Suche, Stumm, Archiv ================= */

/** In eigenen Unterhaltungen suchen (Text, max. 200 Treffer). */
function chatSearchMessages(int $memberId, string $query): array
{
    $query = trim($query);
    if (mb_strlen($query) < 2) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT pm.*, s.username AS sender_username, s.display_name AS sender_display, r.username AS recip_username, r.display_name AS recip_display FROM {private_messages} pm JOIN {members} s ON s.id = pm.sender_id JOIN {members} r ON r.id = pm.recipient_id WHERE (pm.sender_id = :me OR pm.recipient_id = :me2) AND pm.message LIKE :q ORDER BY pm.created_at DESC, pm.id DESC LIMIT 200');
        $stmt->execute([':me' => $memberId, ':me2' => $memberId, ':q' => '%' . $query . '%']);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function chatIsMuted(int $memberId, ?int $partnerId, ?int $groupId): bool
{
    try {
        if ($partnerId !== null) {
            $stmt = getPDO()->prepare('SELECT muted FROM {chat_mutes} WHERE member_id = :m AND partner_id = :p LIMIT 1');
            $stmt->execute([':m' => $memberId, ':p' => $partnerId]);
            return (int) ($stmt->fetchColumn() ?: 0) === 1;
        }
        if ($groupId !== null) {
            $stmt = getPDO()->prepare('SELECT muted FROM {chat_mutes} WHERE member_id = :m AND group_id = :g LIMIT 1');
            $stmt->execute([':m' => $memberId, ':g' => $groupId]);
            return (int) ($stmt->fetchColumn() ?: 0) === 1;
        }
    } catch (Throwable $ex) {
    }
    return false;
}

function chatIsArchived(int $memberId, ?int $partnerId, ?int $groupId): bool
{
    try {
        if ($partnerId !== null) {
            $stmt = getPDO()->prepare('SELECT archived FROM {chat_mutes} WHERE member_id = :m AND partner_id = :p LIMIT 1');
            $stmt->execute([':m' => $memberId, ':p' => $partnerId]);
            return (int) ($stmt->fetchColumn() ?: 0) === 1;
        }
        if ($groupId !== null) {
            $stmt = getPDO()->prepare('SELECT archived FROM {chat_mutes} WHERE member_id = :m AND group_id = :g LIMIT 1');
            $stmt->execute([':m' => $memberId, ':g' => $groupId]);
            return (int) ($stmt->fetchColumn() ?: 0) === 1;
        }
    } catch (Throwable $ex) {
    }
    return false;
}

/** Stummschalten / Archivieren umschalten (pro Chat oder Gruppe). */
function chatToggleMuteArchive(int $memberId, ?int $partnerId, ?int $groupId, string $field): array
{
    if (!in_array($field, ['muted', 'archived'], true)) {
        return ['ok' => false, 'error' => 'Unbekannte Einstellung.'];
    }
    try {
        $pdo = getPDO();
        if ($partnerId !== null) {
            $pdo->prepare('INSERT INTO {chat_mutes} (member_id, partner_id, ' . $field . ') VALUES (:m, :p, 1) ON DUPLICATE KEY UPDATE ' . $field . ' = 1 - ' . $field)->execute([':m' => $memberId, ':p' => $partnerId]);
        } else {
            $pdo->prepare('INSERT INTO {chat_mutes} (member_id, group_id, ' . $field . ') VALUES (:m, :g, 1) ON DUPLICATE KEY UPDATE ' . $field . ' = 1 - ' . $field)->execute([':m' => $memberId, ':g' => $groupId]);
        }
        $on = $field === 'muted' ? chatIsMuted($memberId, $partnerId, $groupId) : chatIsArchived($memberId, $partnerId, $groupId);
        return ['ok' => true, 'on' => $on, 'msg' => ($field === 'muted' ? 'Stummschalten ' : 'Archivieren ') . ($on ? 'eingeschaltet.' : 'ausgeschaltet.')];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Diese Einstellung ist noch nicht eingerichtet (Migration fehlt).'];
    }
}

/* ================= Tipp-Anzeige + Online-Status ================= */

/** „Ich schreibe gerade“ melden (Ziel: Nutzer oder Gruppe). */
function chatSetTyping(int $userId, string $targetType, int $targetId): void
{
    if (!in_array($targetType, ['user', 'group'], true)) {
        return;
    }
    try {
        getPDO()->prepare('INSERT INTO {chat_typing} (user_id, target_type, target_id) VALUES (:u, :t, :id) ON DUPLICATE KEY UPDATE updated_at = NOW()')->execute([':u' => $userId, ':t' => $targetType, ':id' => $targetId]);
    } catch (Throwable $ex) {
    }
}

/** Wer schreibt gerade an $viewer (letzte 5 Sekunden, ohne mich selbst)? */
function chatTypingUsers(int $viewerId, string $targetType, int $targetId): array
{
    try {
        if ($targetType === 'user') {
            // 1-zu-1: Der Partner tippt an mich — target_id ist meine ID.
            $stmt = getPDO()->prepare("SELECT m.username, m.display_name FROM {chat_typing} t JOIN {members} m ON m.id = t.user_id WHERE t.target_type = 'user' AND t.target_id = :me AND t.user_id = :partner AND t.updated_at >= DATE_SUB(NOW(), INTERVAL 5 SECOND)");
            $stmt->execute([':me' => $viewerId, ':partner' => $targetId]);
        } else {
            $stmt = getPDO()->prepare("SELECT m.username, m.display_name FROM {chat_typing} t JOIN {members} m ON m.id = t.user_id WHERE t.target_type = 'group' AND t.target_id = :g AND t.user_id != :me AND t.updated_at >= DATE_SUB(NOW(), INTERVAL 5 SECOND)");
            $stmt->execute([':g' => $targetId, ':me' => $viewerId]);
        }
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Online-Liste: aktive Mitglieder mit Aktivität < 5 Minuten. */
function chatOnlineMembers(int $memberId, int $limit = 20): array
{
    try {
        $stmt = getPDO()->prepare("SELECT m.id, m.username, m.display_name, m.avatar_url, m.last_activity FROM {members} m WHERE m.status = 'active' AND m.id != :me AND m.last_activity >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) ORDER BY m.last_activity DESC LIMIT :lim");
        $stmt->bindValue(':me', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Ist ein Mitglied gerade online (Aktivität < 5 Min)? + letzte Aktivität. */
function chatMemberOnlineStatus(array $member): array
{
    $last = (string) ($member['last_activity'] ?? '');
    $online = $last !== '' && (time() - strtotime($last) < 5 * 60);
    return ['online' => $online, 'last_activity' => $last];
}

/* ================= Gruppen-Chats / Räume (OHNE Mitglieder-Limit) ================= */

/**
 * @deprecated v8.0.2: Räume legt nur der Panel-Admin an
 * (chatAdminCreateRoom über Admin → Community → Chat-Räume).
 * Diese alte Mitglieder-Funktion ist gesperrt, damit kein Weg
 * (UI, API, Plugin) Räume für Mitglieder erstellen kann.
 */
function chatCreateGroup(int $creatorId, string $name, array $memberIds, string $imagePath = ''): array
{
    return ['ok' => false, 'error' => chatRoomCreateDeniedMessage()];
    // Alter Code darunter bleibt als Referenz, wird nie erreicht.
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 100) {
        return ['ok' => false, 'error' => 'Bitte einen Gruppennamen angeben (max. 100 Zeichen).'];
    }
    $memberIds = array_values(array_unique(array_map('intval', $memberIds)));
    $memberIds = array_values(array_filter($memberIds, static fn(int $id): bool => $id > 0 && $id !== $creatorId)); // array_values: array_filter lässt sonst Lücken in den Keys und execute() mit ?-Platzhaltern wirft HY093.
    if ($memberIds === []) {
        return ['ok' => false, 'error' => 'Bitte mindestens ein weiteres Mitglied wählen.'];
    }
    $pdo = getPDO();
    // Nur aktive, nicht blockierte Mitglieder aufnehmen.
    $placeholders = implode(',', array_fill(0, count($memberIds), '?'));
    $stmt = $pdo->prepare('SELECT id, status FROM {members} WHERE id IN (' . $placeholders . ')');
    $stmt->execute($memberIds);
    $valid = [];
    foreach ($stmt->fetchAll() as $row) {
        if (($row['status'] ?? '') === 'active' && !isBlockedBetween($creatorId, (int) $row['id'])) {
            $valid[] = (int) $row['id'];
        }
    }
    if ($valid === []) {
        return ['ok' => false, 'error' => 'Keines der gewählten Mitglieder kann in die Gruppe (blockiert oder gesperrt).'];
    }
    $pdo->prepare('INSERT INTO {chat_groups} (name, image_path, created_by) VALUES (:n, :i, :c)')->execute([':n' => $name, ':i' => $imagePath, ':c' => $creatorId]);
    $groupId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO {chat_group_members} (group_id, member_id, role) VALUES (:g, :m, \'admin\')')->execute([':g' => $groupId, ':m' => $creatorId]);
    $ins = $pdo->prepare('INSERT IGNORE INTO {chat_group_members} (group_id, member_id) VALUES (:g, :m)');
    foreach ($valid as $mid) {
        $ins->execute([':g' => $groupId, ':m' => $mid]);
    }
    return ['ok' => true, 'id' => $groupId, 'msg' => 'Gruppen-Chat „' . $name . '“ erstellt mit ' . (count($valid) + 1) . ' Mitgliedern.'];
}


/* ===== v8.0.2: Chat-Räume nur über das Admin-Panel =====
 * Florian-Regel: Nur der Panel-Admin legt Räume (Gruppen-Chats) an,
 * über Admin → Community → Chat-Räume. Mitglieder und Moderatoren
 * können nirgends Räume erstellen (chat.php, Chat-Leiste,
 * nachrichten.php und chat-api.php lehnen serverseitig ab). Private
 * 1:1-Chats sind keine Räume und bleiben unverändert. Bestehende
 * Räume bleiben bestehen; öffentliche Räume (is_public) kann jedes
 * Mitglied betreten, private nur per Einladung durch den Admin. */

/** Einheitliche Ablehnung für Mitglieder-Raum-Erstellung. */
function chatRoomCreateDeniedMessage(): string
{
    return 'Chat-Räume kann nur der Admin im Admin-Panel anlegen.';
}

/** Hat chat_groups schon die v8.0.2-Spalten (Migration gelaufen)? */
function chatRoomColumnsExist(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            $cols = getPDO()->query('SHOW COLUMNS FROM {chat_groups}')->fetchAll(PDO::FETCH_COLUMN);
            $ok = in_array('is_public', $cols, true) && in_array('created_by_admin', $cols, true);
        } catch (Throwable $ex) {
            $ok = false;
        }
    }
    return $ok;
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

/**
 * Raum aus dem Admin-Panel anlegen (nur Panel-Admin, Aufrufer prüft
 * requireLogin). $memberIds = eingeladene Mitglieder, $ownerId =
 * Raum-Admin (0 = erstes Mitglied bzw. Bot). Bot wird automatisch
 * Mitglied, wenn vorhanden (Moderation im Raum).
 */
function chatAdminCreateRoom(string $name, string $description, string $icon, bool $isPublic, array $memberIds, int $ownerId = 0): array
{
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 100) {
        return ['ok' => false, 'error' => 'Bitte einen Raum-Namen angeben (max. 100 Zeichen).'];
    }
    $description = mb_substr(trim($description), 0, 255);
    $icon = mb_substr(trim($icon) !== '' ? trim($icon) : '💬', 0, 16);
    $pdo = getPDO();
    $memberIds = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn(int $id): bool => $id > 0)));
    $valid = [];
    if ($memberIds !== []) {
        $placeholders = implode(',', array_fill(0, count($memberIds), '?'));
        $stmt = $pdo->prepare("SELECT id FROM {members} WHERE id IN ($placeholders) AND status = 'active'");
        $stmt->execute($memberIds);
        $valid = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    $botId = chatBotMemberId();
    if ($ownerId <= 0 || !in_array($ownerId, $valid, true)) {
        $ownerId = $valid[0] ?? $botId;
    }
    if (chatRoomColumnsExist()) {
        $pdo->prepare('INSERT INTO {chat_groups} (name, description, icon, is_public, created_by_admin, created_by) VALUES (:n, :d, :i, :p, 1, :c)')
            ->execute([':n' => $name, ':d' => $description, ':i' => $icon, ':p' => $isPublic ? 1 : 0, ':c' => $ownerId]);
    } else {
        $pdo->prepare('INSERT INTO {chat_groups} (name, created_by) VALUES (:n, :c)')->execute([':n' => $name, ':c' => $ownerId]);
    }
    $groupId = (int) $pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT IGNORE INTO {chat_group_members} (group_id, member_id, role) VALUES (:g, :m, :r)');
    foreach ($valid as $mid) {
        $ins->execute([':g' => $groupId, ':m' => $mid, ':r' => $mid === $ownerId ? 'admin' : 'member']);
    }
    if ($botId > 0 && !in_array($botId, $valid, true)) {
        $ins->execute([':g' => $groupId, ':m' => $botId, ':r' => 'member']);
    }
    return ['ok' => true, 'id' => $groupId, 'msg' => 'Chat-Raum „' . $name . '“ angelegt (' . (count($valid) + ($botId > 0 && !in_array($botId, $valid, true) ? 1 : 0)) . ' Mitglieder' . ($botId > 0 ? ', Bot dabei' : '') . ').'];
}

/** Raum aus dem Admin-Panel bearbeiten (Name/Beschreibung/Icon/öffentlich/Mitglieder). */
function chatAdminUpdateRoom(int $groupId, string $name, string $description, string $icon, bool $isPublic, array $memberIds): array
{
    $name = trim($name);
    if ($groupId <= 0 || $name === '' || mb_strlen($name) > 100) {
        return ['ok' => false, 'error' => 'Bitte einen Raum-Namen angeben (max. 100 Zeichen).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id, created_by FROM {chat_groups} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $groupId]);
    $room = $stmt->fetch();
    if ($room === false) {
        return ['ok' => false, 'error' => 'Raum nicht gefunden.'];
    }
    if (chatRoomColumnsExist()) {
        $pdo->prepare('UPDATE {chat_groups} SET name = :n, description = :d, icon = :i, is_public = :p WHERE id = :id')
            ->execute([':n' => $name, ':d' => mb_substr(trim($description), 0, 255), ':i' => mb_substr(trim($icon) !== '' ? trim($icon) : '💬', 0, 16), ':p' => $isPublic ? 1 : 0, ':id' => $groupId]);
    } else {
        $pdo->prepare('UPDATE {chat_groups} SET name = :n WHERE id = :id')->execute([':n' => $name, ':id' => $groupId]);
    }
    // Mitglieder abgleichen: neue rein, entfernte raus. Bot bleibt immer.
    $memberIds = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn(int $id): bool => $id > 0)));
    $botId = chatBotMemberId();
    if ($botId > 0 && !in_array($botId, $memberIds, true)) {
        $memberIds[] = $botId;
    }
    $current = array_map('intval', array_column(chatGroupMembers($groupId), 'id'));
    $ins = $pdo->prepare('INSERT IGNORE INTO {chat_group_members} (group_id, member_id) VALUES (:g, :m)');
    foreach ($memberIds as $mid) {
        if (!in_array($mid, $current, true)) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM {members} WHERE id = :id AND status = 'active'");
            $chk->execute([':id' => $mid]);
            if ((int) $chk->fetchColumn() > 0) {
                $ins->execute([':g' => $groupId, ':m' => $mid]);
            }
        }
    }
    $del = $pdo->prepare('DELETE FROM {chat_group_members} WHERE group_id = :g AND member_id = :m');
    foreach ($current as $mid) {
        if (!in_array($mid, $memberIds, true)) {
            $del->execute([':g' => $groupId, ':m' => $mid]);
        }
    }
    return ['ok' => true, 'msg' => 'Chat-Raum „' . $name . '“ gespeichert.'];
}

/** Raum aus dem Admin-Panel löschen (inkl. Nachrichten/Reaktionen/Reads). */
function chatAdminDeleteRoom(int $groupId): array
{
    if ($groupId <= 0) {
        return ['ok' => false, 'error' => 'Raum nicht gefunden.'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT name FROM {chat_groups} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $groupId]);
    $name = $stmt->fetchColumn();
    if ($name === false) {
        return ['ok' => false, 'error' => 'Raum nicht gefunden.'];
    }
    try {
        $pdo->prepare('DELETE r FROM {chat_group_message_reactions} r JOIN {chat_group_messages} m ON m.id = r.message_id WHERE m.group_id = :g')->execute([':g' => $groupId]);
    } catch (Throwable $ex) {
    }
    foreach (['chat_group_messages', 'chat_group_members', 'chat_group_reads'] as $table) {
        try {
            $pdo->prepare('DELETE FROM {' . $table . '} WHERE group_id = :g')->execute([':g' => $groupId]);
        } catch (Throwable $ex) {
        }
    }
    $pdo->prepare('DELETE FROM {chat_groups} WHERE id = :id')->execute([':id' => $groupId]);
    return ['ok' => true, 'msg' => 'Chat-Raum „' . (string) $name . '“ gelöscht.'];
}

/** Alle Räume für die Admin-Liste (mit Zählern + Ersteller-Name). */
function chatAdminRooms(): array
{
    try {
        $extra = chatRoomColumnsExist() ? 'g.description, g.icon, g.is_public, g.created_by_admin,' : "'' AS description, '💬' AS icon, 0 AS is_public, 0 AS created_by_admin,";
        return getPDO()->query(
            "SELECT g.id, g.name, $extra g.created_by, g.created_at, "
            . "COALESCE(m.display_name, '') AS owner_name, COALESCE(m.username, '') AS owner_username, "
            . "(SELECT COUNT(*) FROM {chat_group_members} WHERE group_id = g.id) AS member_count, "
            . "(SELECT COUNT(*) FROM {chat_group_messages} WHERE group_id = g.id) AS message_count "
            . "FROM {chat_groups} g LEFT JOIN {members} m ON m.id = g.created_by ORDER BY g.created_at DESC, g.id DESC"
        )->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Öffentliche Räume, in denen das Mitglied noch nicht ist (beitretbar). */
function chatPublicRooms(int $memberId): array
{
    if (!chatRoomColumnsExist()) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare(
            "SELECT g.id, g.name, g.description, g.icon, g.created_at, "
            . "(SELECT COUNT(*) FROM {chat_group_members} WHERE group_id = g.id) AS member_count "
            . "FROM {chat_groups} g WHERE g.is_public = 1 "
            . "AND NOT EXISTS (SELECT 1 FROM {chat_group_members} WHERE group_id = g.id AND member_id = :m) "
            . "ORDER BY g.name ASC"
        );
        $stmt->execute([':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Öffentlichem Raum beitreten (private Räume nur per Admin-Einladung). */
function chatJoinPublicRoom(int $memberId, int $groupId): array
{
    if (!chatRoomColumnsExist()) {
        return ['ok' => false, 'error' => 'Räume sind noch nicht eingerichtet (Migration fehlt).'];
    }
    $stmt = getPDO()->prepare('SELECT name, is_public FROM {chat_groups} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $groupId]);
    $room = $stmt->fetch();
    if ($room === false) {
        return ['ok' => false, 'error' => 'Raum nicht gefunden.'];
    }
    if ((int) $room['is_public'] !== 1) {
        return ['ok' => false, 'error' => 'Dieser Raum ist privat — der Admin muss dich einladen.'];
    }
    getPDO()->prepare('INSERT IGNORE INTO {chat_group_members} (group_id, member_id) VALUES (:g, :m)')->execute([':g' => $groupId, ':m' => $memberId]);
    return ['ok' => true, 'id' => $groupId, 'msg' => 'Du bist dem Raum „' . (string) $room['name'] . '“ beigetreten.'];
}

function chatMyGroups(int $memberId): array
{
    try {
        $stmt = getPDO()->prepare('SELECT g.*, gm.role, (SELECT COUNT(*) FROM {chat_group_members} WHERE group_id = g.id) AS member_count, (SELECT MAX(created_at) FROM {chat_group_messages} WHERE group_id = g.id) AS last_msg_at FROM {chat_groups} g JOIN {chat_group_members} gm ON gm.group_id = g.id AND gm.member_id = :m ORDER BY last_msg_at DESC, g.created_at DESC');
        $stmt->execute([':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function chatGroupMembers(int $groupId): array
{
    try {
        $stmt = getPDO()->prepare('SELECT m.id, m.username, m.display_name, m.avatar_url, m.last_activity, gm.role FROM {chat_group_members} gm JOIN {members} m ON m.id = gm.member_id WHERE gm.group_id = :g ORDER BY gm.role DESC, m.display_name ASC');
        $stmt->execute([':g' => $groupId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function chatIsGroupMember(int $memberId, int $groupId): bool
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {chat_group_members} WHERE group_id = :g AND member_id = :m');
        $stmt->execute([':g' => $groupId, ':m' => $memberId]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

function chatIsGroupAdmin(int $memberId, int $groupId): bool
{
    try {
        $stmt = getPDO()->prepare("SELECT role FROM {chat_group_members} WHERE group_id = :g AND member_id = :m LIMIT 1");
        $stmt->execute([':g' => $groupId, ':m' => $memberId]);
        return $stmt->fetchColumn() === 'admin';
    } catch (Throwable $ex) {
        return false;
    }
}

/** Mitglied zur Gruppe hinzufügen (Ersteller/Admin der Gruppe). */
function chatGroupAddMember(int $actorId, int $groupId, int $newMemberId): array
{
    if (!chatIsGroupAdmin($actorId, $groupId)) {
        return ['ok' => false, 'error' => 'Nur der Ersteller oder ein Gruppen-Admin kann Mitglieder hinzufügen.'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT status FROM {members} WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $newMemberId]);
    if (($stmt->fetchColumn() ?: '') !== 'active') {
        return ['ok' => false, 'error' => 'Dieses Mitglied ist nicht aktiv.'];
    }
    $pdo->prepare('INSERT IGNORE INTO {chat_group_members} (group_id, member_id) VALUES (:g, :m)')->execute([':g' => $groupId, ':m' => $newMemberId]);
    return ['ok' => true, 'msg' => 'Mitglied zur Gruppe hinzugefügt.'];
}

/** Mitglied aus der Gruppe entfernen (Ersteller/Admin) oder selbst verlassen. */
function chatGroupRemoveMember(int $actorId, int $groupId, int $removeId): array
{
    $self = $actorId === $removeId;
    if (!$self && !chatIsGroupAdmin($actorId, $groupId)) {
        return ['ok' => false, 'error' => 'Nur der Ersteller oder ein Gruppen-Admin kann Mitglieder entfernen.'];
    }
    getPDO()->prepare('DELETE FROM {chat_group_members} WHERE group_id = :g AND member_id = :m')->execute([':g' => $groupId, ':m' => $removeId]);
    return ['ok' => true, 'msg' => $self ? 'Du hast die Gruppe verlassen.' : 'Mitglied aus der Gruppe entfernt.'];
}

/** Gruppen-Nachricht senden. */
function chatSendGroupMessage(int $senderId, int $groupId, string $text, ?int $replyTo = null, string $imagePath = '', string $voicePath = ''): array
{
    if (!chatIsGroupMember($senderId, $groupId)) {
        return ['ok' => false, 'error' => 'Du bist kein Mitglied dieser Gruppe.'];
    }
    $text = trim($text);
    if ($text === '' && $imagePath === '' && $voicePath === '') {
        return ['ok' => false, 'error' => 'Bitte einen Text eingeben, ein Bild anhängen oder eine Sprachnachricht aufnehmen.'];
    }
    if ($voicePath !== '' && !chatHasVoiceColumn('chat_group_messages')) {
        return ['ok' => false, 'error' => 'Sprachnachrichten sind noch nicht eingerichtet (Migration fehlt).'];
    }
    if (mb_strlen($text) > 2000) {
        return ['ok' => false, 'error' => 'Die Nachricht darf höchstens 2000 Zeichen lang sein.'];
    }
    if (chatSenderIsBanned($senderId)) {
        return ['ok' => false, 'error' => 'Du bist für den Chat gesperrt (Mute/Chat-Sperre). Wende dich bei Fragen an die Moderation.'];
    }
    $botBlock = chatBotModerate(['kind' => 'group', 'sender_id' => $senderId, 'recipient_id' => 0, 'group_id' => $groupId, 'text' => $text, 'image_path' => $imagePath, 'voice_path' => $voicePath, 'reply_to' => $replyTo]);
    if ($botBlock !== null) {
        return ['ok' => false, 'error' => $botBlock];
    }
    if (!floodCheck('gruppennachricht', 'member:' . $senderId, 10, 1)) {
        return ['ok' => false, 'error' => 'Bitte warte 10 Sekunden, bevor du die nächste Nachricht schickst.'];
    }
    $linkCheck = linkCheckText($text, $senderId, 'nachrichten');
    if (!$linkCheck['ok']) {
        return ['ok' => false, 'error' => 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain']];
    }
    $pdo = getPDO();
    if ($voicePath !== '') {
        $pdo->prepare('INSERT INTO {chat_group_messages} (group_id, sender_id, message, image_path, reply_to, voice_path) VALUES (:g, :s, :m, :i, :r, :v)')->execute([
            ':g' => $groupId, ':s' => $senderId, ':m' => $text, ':i' => $imagePath, ':r' => $replyTo, ':v' => $voicePath,
        ]);
    } else {
        $pdo->prepare('INSERT INTO {chat_group_messages} (group_id, sender_id, message, image_path, reply_to) VALUES (:g, :s, :m, :i, :r)')->execute([
            ':g' => $groupId, ':s' => $senderId, ':m' => $text, ':i' => $imagePath, ':r' => $replyTo,
        ]);
    }
    $id = (int) $pdo->lastInsertId();
    // Benachrichtigung an alle anderen Mitglieder (außer Stummgeschaltete).
    if (function_exists('notifyMember')) {
        foreach (chatGroupMembers($groupId) as $member) {
            $mid = (int) $member['id'];
            if ($mid !== $senderId && !chatIsMuted($mid, null, $groupId)) {
                notifyMember($mid, 'group_message', $senderId, $id, 'Neue Nachricht im Gruppen-Chat.', 'chat.php?chat=group:' . $groupId);
            }
        }
    }
    // v8.0.1: Bot-Befehle in der Gruppe (Antwort in derselben Gruppe).
    chatBotAfterMessage(['kind' => 'group', 'message_id' => $id, 'sender_id' => $senderId, 'recipient_id' => 0, 'group_id' => $groupId, 'text' => $text, 'image_path' => $imagePath, 'voice_path' => $voicePath, 'reply_to' => $replyTo]);
    return ['ok' => true, 'id' => $id, 'msg' => 'Nachricht gesendet.'];
}

function chatGroupMessages(int $groupId, int $limit = 200, int $afterId = 0): array
{
    try {
        $sql = 'SELECT gm.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar FROM {chat_group_messages} gm JOIN {members} s ON s.id = gm.sender_id WHERE gm.group_id = :g';
        $params = [':g' => $groupId];
        if ($afterId > 0) {
            $sql .= ' AND gm.id > :after';
            $params[':after'] = $afterId;
        }
        $sql .= ' ORDER BY gm.created_at ASC, gm.id ASC LIMIT :lim';
        $stmt = getPDO()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/**
 * Gruppen-Nachricht löschen — NUR Mod/Admin mit Berechtigung moderate.delete.
 * Eigene Nachrichten in Gruppen-Chats dürfen Nutzer NICHT löschen
 * (Florian-Korrektur). In privaten 1-zu-1-Chats gibt es gar kein
 * Löschen einzelner Nachrichten — dort kann man nur den ganzen Chat-Tab
 * für sich schließen (chatDeleteChatTab). Gemeldete Nachrichten löscht
 * der Mod über die Moderations-Queue (admin/moderation.php).
 */
function chatDeleteGroupMessage(?array $member, int $messageId): array
{
    if ($member === null || !memberCan($member, 'moderate.delete')) {
        return ['ok' => false, 'error' => 'Nur Moderatoren/Admins dürfen Nachrichten in Gruppen-Chats löschen.'];
    }
    if (chatHasOpenReport('group', $messageId)) {
        return ['ok' => false, 'error' => 'Diese Nachricht wurde gemeldet und kann erst nach der Moderation gelöscht werden.'];
    }
    $stmt = getPDO()->prepare('DELETE FROM {chat_group_messages} WHERE id = :id');
    $stmt->execute([':id' => $messageId]);
    return $stmt->rowCount() > 0
        ? ['ok' => true, 'msg' => 'Gruppen-Nachricht gelöscht (Moderation).']
        : ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
}

/**
 * Gruppen-Nachricht bearbeiten — NUR Mod/Admin (moderate.delete).
 * Normale Nutzer dürfen in Gruppen-Chats NICHT bearbeiten
 * (Florian-Korrektur). Gemeldete Nachrichten sind für alle gesperrt.
 */
function chatEditGroupMessage(?array $member, int $messageId, string $text): array
{
    if ($member === null || !memberCan($member, 'moderate.delete')) {
        return ['ok' => false, 'error' => 'In Gruppen-Chats dürfen nur Moderatoren/Admins Nachrichten bearbeiten.'];
    }
    $text = trim($text);
    if ($text === '' || mb_strlen($text) > 2000) {
        return ['ok' => false, 'error' => 'Die Nachricht darf nicht leer sein und höchstens 2000 Zeichen lang.'];
    }
    if (chatHasOpenReport('group', $messageId)) {
        return ['ok' => false, 'error' => 'Diese Nachricht wurde gemeldet und kann nicht bearbeitet werden, bis die Moderation sie geprüft hat.'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id FROM {chat_group_messages} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $messageId]);
    if ($stmt->fetch() === false) {
        return ['ok' => false, 'error' => 'Nachricht nicht gefunden.'];
    }
    $pdo->prepare('UPDATE {chat_group_messages} SET message = :m, edited_at = NOW() WHERE id = :id')->execute([':m' => $text, ':id' => $messageId]);
    return ['ok' => true, 'msg' => 'Gruppen-Nachricht bearbeitet (Moderation).'];
}


/** Gruppe als gelesen markieren (bis zur neuesten Nachricht). */
function chatMarkGroupRead(int $memberId, int $groupId): void
{
    try {
        getPDO()->prepare('INSERT INTO {chat_group_reads} (member_id, group_id, last_read_message_id) SELECT :m, :g, COALESCE(MAX(id), 0) FROM {chat_group_messages} WHERE group_id = :g2 ON DUPLICATE KEY UPDATE last_read_message_id = (SELECT COALESCE(MAX(id), 0) FROM {chat_group_messages} WHERE group_id = :g3)')->execute([':m' => $memberId, ':g' => $groupId, ':g2' => $groupId, ':g3' => $groupId]);
    } catch (Throwable $ex) {
    }
}

/* ================= Shoutbox-Kanäle ================= */

/** Shoutbox-Nachricht in einem Kanal posten (Flood 1/10s, Wortfilter). */
function chatPostChannelMessage(array $member, string $channel, string $text): array
{
    // v8.0.1: Shoutbox aus = keine Kanal-Nachrichten (Daten bleiben).
    if (function_exists('shoutboxEnabled') && !shoutboxEnabled()) {
        return ['ok' => false, 'error' => 'Die Shoutbox ist deaktiviert — nutze den Chat (chat.php).'];
    }
    $channel = chatChannels()[$channel] ?? null ? $channel : 'allgemein';
    $text = trim($text);
    if (!memberCan($member, 'shoutbox_post')) {
        return ['ok' => false, 'error' => memberCanError($member, 'shoutbox_post')];
    }
    if (memberIsChatBanned($member)) {
        return ['ok' => false, 'error' => 'Du bist für die Shoutbox gesperrt (Chat-Sperre).'];
    }
    if (function_exists('ipBanCheck') && ipBanCheck('posten', (int) $member['id'])) {
        return ['ok' => false, 'error' => 'Diese IP-Adresse ist gesperrt.'];
    }
    if ($text === '' || mb_strlen($text) > 200) {
        return ['ok' => false, 'error' => 'Die Nachricht braucht 1–200 Zeichen.'];
    }
    if (wordfilterCheck($text) !== '') {
        return ['ok' => false, 'error' => 'Deine Nachricht enthält ein gesperrtes Wort.'];
    }
    if (!floodCheck('shoutbox', 'member:' . (int) $member['id'], 10, 1)) {
        return ['ok' => false, 'error' => 'Bitte warte 10 Sekunden, bevor du die nächste Nachricht schreibst.'];
    }
    $pdo = getPDO();
    if (function_exists('v70ColumnExists') && v70ColumnExists('shoutbox', 'channel')) {
        $pdo->prepare('INSERT INTO {shoutbox} (member_id, message, channel) VALUES (:m, :msg, :c)')->execute([':m' => (int) $member['id'], ':msg' => $text, ':c' => $channel]);
    } else {
        // v7.1: Spalte fehlt (Migration nicht gelaufen) — NICHT still ohne
        // Kanal speichern: Die Nachricht wäre danach in keinem Kanal sichtbar
        // bzw. würde im alten Fallback in allen Kanälen auftauchen. Stattdessen
        // ehrlicher Fehler mit Reparatur-Hinweis.
        return ['ok' => false, 'error' => 'Shoutbox-Kanal-Spalte fehlt in der Datenbank — bitte einmal install/?repair=1 aufrufen (legt die Spalte an, ohne Daten zu löschen).'];
    }
    awardPoints((int) $member['id'], 'shoutbox', 1, 'shout-' . (string) $pdo->lastInsertId());
    return ['ok' => true, 'msg' => 'Geschrieben! (+1 Punkt)'];
}

/** Neueste Nachrichten eines Kanals (max. $limit, ab $offset — v7.1: Verlauf
    mit "Mehr laden"). Liefert älteste zuerst (chronologisch lesbar). */
function chatChannelMessages(string $channel, int $limit = 30, int $offset = 0): array
{
    $channel = chatChannels()[$channel] ?? null ? $channel : 'allgemein';
    try {
        $pdo = getPDO();
        if (function_exists('v70ColumnExists') && v70ColumnExists('shoutbox', 'channel')) {
            $stmt = $pdo->prepare("SELECT s.*, m.username, m.display_name, m.avatar_url, m.group_id, m.role, m.status, m.shadow_banned FROM {shoutbox} s JOIN {members} m ON m.id = s.member_id WHERE m.status = 'active' AND s.channel = :c ORDER BY s.created_at DESC, s.id DESC LIMIT :lim OFFSET :off");
            $stmt->bindValue(':c', $channel);
        } else {
            // v7.1: Spalte fehlt (Migration nicht gelaufen) — NICHT ungefiltert
            // zurückgeben: Früher standen dann in jedem Kanal dieselben
            // Nachrichten (Live-Bug v7.0). Lieber leer + Diagnose, bis die
            // Migration (install/?repair=1) die Spalte anlegt.
            return [];
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();
        return array_reverse($stmt->fetchAll());
    } catch (Throwable $ex) {
        return [];
    }
}

/** v7.1: Anzahl sichtbarer Nachrichten eines Kanals (für "X von Y"). */
function chatChannelCount(string $channel): int
{
    $channel = chatChannels()[$channel] ?? null ? $channel : 'allgemein';
    try {
        $pdo = getPDO();
        if (!function_exists('v70ColumnExists') || !v70ColumnExists('shoutbox', 'channel')) {
            return 0;
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM {shoutbox} s JOIN {members} m ON m.id = s.member_id WHERE m.status = 'active' AND s.channel = :c");
        $stmt->execute([':c' => $channel]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Ungelesene Kanal-Nachrichten seit dem letzten Lesen des Kanals. */
function chatChannelUnreadCount(int $memberId, string $channel): int
{
    try {
        $pdo = getPDO();
        if (!v70TableExists('chat_channel_reads') || !v70ColumnExists('shoutbox', 'channel')) {
            return 0;
        }
        $stmt = $pdo->prepare('SELECT last_read_at FROM {chat_channel_reads} WHERE member_id = :m AND channel = :c LIMIT 1');
        $stmt->execute([':m' => $memberId, ':c' => $channel]);
        $last = $stmt->fetchColumn();
        if ($last === false) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM {shoutbox} WHERE channel = :c AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)');
            $stmt->execute([':c' => $channel]);
            return (int) $stmt->fetchColumn();
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {shoutbox} WHERE channel = :c AND created_at > :last');
        $stmt->execute([':c' => $channel, ':last' => $last]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

function chatMarkChannelRead(int $memberId, string $channel): void
{
    try {
        getPDO()->prepare('INSERT INTO {chat_channel_reads} (member_id, channel) VALUES (:m, :c) ON DUPLICATE KEY UPDATE last_read_at = NOW()')->execute([':m' => $memberId, ':c' => $channel]);
    } catch (Throwable $ex) {
    }
}

/* ================= Ungelesene Zähler (Chat-Leiste) ================= */

/** Posteingang: neueste Nachricht je Partner + ungelesen + archiviert. */
function chatInbox(int $memberId): array
{
    $inbox = [];
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT pm.*, s.username AS sender_username, s.display_name AS sender_display, s.avatar_url AS sender_avatar, r.username AS recip_username, r.display_name AS recip_display, r.avatar_url AS recip_avatar FROM {private_messages} pm JOIN {members} s ON s.id = pm.sender_id JOIN {members} r ON r.id = pm.recipient_id WHERE pm.sender_id = :me OR pm.recipient_id = :me2 ORDER BY pm.created_at DESC, pm.id DESC LIMIT 300');
        $stmt->execute([':me' => $memberId, ':me2' => $memberId]);
        foreach ($stmt->fetchAll() as $row) {
            $otherId = (int) $row['sender_id'] === $memberId ? (int) $row['recipient_id'] : (int) $row['sender_id'];
            if (!isset($inbox[$otherId])) {
                $inbox[$otherId] = [
                    'partner_id' => $otherId,
                    'username' => (int) $row['sender_id'] === $memberId ? $row['recip_username'] : $row['sender_username'],
                    'display_name' => (int) $row['sender_id'] === $memberId ? $row['recip_display'] : $row['sender_display'],
                    'avatar_url' => (int) $row['sender_id'] === $memberId ? $row['recip_avatar'] : $row['sender_avatar'],
                    'last' => $row,
                    'unread' => 0,
                    'archived' => chatIsArchived($memberId, $otherId, null),
                    'muted' => chatIsMuted($memberId, $otherId, null),
                ];
            }
            if ((int) $row['recipient_id'] === $memberId && (int) $row['is_read'] === 0) {
                $inbox[$otherId]['unread']++;
            }
        }
    } catch (Throwable $ex) {
    }
    // v7.0 (Florian-Korrektur): Chat-Tab gelöscht = Unterhaltung für mich
    // ausgeblendet — außer es kam danach eine neue Nachricht an.
    try {
        $hiddenStmt = $pdo->prepare('SELECT partner_id, hidden_at FROM {chat_hidden_conversations} WHERE member_id = :m');
        $hiddenStmt->execute([':m' => $memberId]);
        $hidden = [];
        foreach ($hiddenStmt->fetchAll() as $hRow) {
            $hidden[(int) $hRow['partner_id']] = (string) $hRow['hidden_at'];
        }
        foreach ($inbox as $otherId => $conv) {
            if (isset($hidden[$otherId]) && strtotime((string) $conv['last']['created_at']) <= strtotime($hidden[$otherId])) {
                unset($inbox[$otherId]);
            }
        }
    } catch (Throwable $ex) {
    }
    return array_values($inbox);
}

/** Alle ungelesenen Zähler für die Chat-Leiste. */
function chatUnreadCounts(int $memberId): array
{
    $out = ['total' => 0, 'private' => 0, 'chats' => [], 'groups' => [], 'channels' => []];
    foreach (chatInbox($memberId) as $conv) {
        if ((int) $conv['unread'] > 0) {
            $out['chats'][(int) $conv['partner_id']] = (int) $conv['unread'];
            $out['private'] += (int) $conv['unread'];
        }
    }
    // Gruppen: ungelesen = Nachrichten nach der zuletzt gelesenen
    // Gruppen-Nachricht (chat_group_reads), außer stummgeschaltete Gruppen.
    try {
        foreach (chatMyGroups($memberId) as $group) {
            if (chatIsMuted($memberId, null, (int) $group['id'])) {
                continue;
            }
            $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {chat_group_messages} WHERE group_id = :g AND sender_id != :m AND id > (SELECT COALESCE(MAX(last_read_message_id), 0) FROM {chat_group_reads} WHERE member_id = :m2 AND group_id = :g2)');
            $stmt->execute([':g' => (int) $group['id'], ':m' => $memberId, ':m2' => $memberId, ':g2' => (int) $group['id']]);
            $c = (int) $stmt->fetchColumn();
            if ($c > 0) {
                $out['groups'][(int) $group['id']] = $c;
            }
        }
    } catch (Throwable $ex) {
    }
    // v8.0.1: Kanal-Zähler nur bei aktiver Shoutbox (sonst verfälschen
    // alte Shoutbox-Nachrichten die Badges von Leiste + Chat-Seite).
    foreach ((function_exists('shoutboxEnabled') && !shoutboxEnabled()) ? [] : chatChannels() as $key => $label) {
        $c = chatChannelUnreadCount($memberId, $key);
        if ($c > 0) {
            $out['channels'][$key] = $c;
        }
    }
    $out['total'] = $out['private'] + array_sum($out['groups']) + array_sum($out['channels']);
    return $out;
}
