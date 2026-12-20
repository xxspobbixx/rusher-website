<?php
// v8.1.0: Private Nachrichten — Helfer auf dem neuen Chat-System
// (Seite: chat.php, private Chats als chat_messages mit recipient_id,
// Lesestand in chat_reads mit conv_key 'user:<sender_id>').
// Nur eingeloggte Mitglieder mit der Berechtigung 'nachrichten'.
// Wer blockiert ist (in beide Richtungen, bestehendes blocks-System),
// kann keine Nachricht schicken und bekommt auch keine.
declare(strict_types=1);

/** Anzahl ungelesener privater Chat-Nachrichten für ein Mitglied. */
function unreadMessageCount(int $memberId): int
{
    try {
        if (function_exists('chatUnreadCounts')) {
            $counts = chatUnreadCounts($memberId);
            return (int) ($counts['private'] ?? $counts['total'] ?? 0);
        }
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {chat_messages} cm'
            . ' LEFT JOIN {chat_reads} cr ON cr.member_id = :me1 AND cr.conv_key = CONCAT(\'user:\', cm.sender_id)'
            . ' WHERE cm.recipient_id = :me2 AND cm.is_deleted = 0 AND cm.id > COALESCE(cr.last_read_message_id, 0)');
        $stmt->execute([':me1' => $memberId, ':me2' => $memberId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Darf $sender an $recipient schreiben? (Block in beide Richtungen,
// Empfänger muss aktiv sein, keine Nachricht an sich selbst.) */
function canSendMessage(int $senderId, array $recipient): bool
{
    if ($senderId <= 0 || (int) $recipient['id'] === $senderId) {
        return false;
    }
    if (($recipient['status'] ?? '') !== 'active') {
        return false;
    }
    return !isBlockedBetween($senderId, (int) $recipient['id']);
}
