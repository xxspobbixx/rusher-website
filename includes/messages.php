<?php
// v6.5: Private Nachrichten — Helfer (Seite: nachrichten.php).
// Tabelle `private_messages`: sender_id, recipient_id, message (max. 2000
// Zeichen), is_read, created_at. Nur eingeloggte Mitglieder mit der
// Berechtigung 'nachrichten' (Gruppen Admin/Mod/VIP/Member: ja, Gast: nein).
// Wer blockiert ist (in beide Richtungen, bestehendes blocks-System),
// kann keine Nachricht schicken und bekommt auch keine.
declare(strict_types=1);

/** Anzahl ungelesener Nachrichten für ein Mitglied. */
function unreadMessageCount(int $memberId): int
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {private_messages} WHERE recipient_id = :m AND is_read = 0');
        $stmt->execute([':m' => $memberId]);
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
