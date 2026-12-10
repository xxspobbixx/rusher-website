<?php
// v6.3: Benachrichtigungen — nur intern auf der Seite, KEINE E-Mails,
// kein Echtzeit-Push (Zähler per JS-Polling alle 60 s, notifications.php).
// Erzeugt bei: Freundschaftsanfrage/-annahme, Wall-Like/-Repost/-Kommentar,
// Kommentar-Like, AMA-Antwort, Feedback-Statusänderung.
// Typen: friend_request, friend_accepted, wall_like, wall_repost,
// wall_comment, comment_like, profile_answer, feedback_status,
// private_message, forum_reply, giveaway_win.
declare(strict_types=1);

/** Benachrichtigung anlegen (nicht an sich selbst, nicht an Gesperrte). */
function notifyMember(int $recipientId, string $type, ?int $actorId, ?int $relatedId, string $message, string $link): void
{
    if ($recipientId <= 0 || $actorId === $recipientId) {
        return;
    }
    if (mb_strlen($message) > 255) {
        $message = mb_substr($message, 0, 255);
    }
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare("SELECT status FROM {members} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $recipientId]);
        $row = $stmt->fetch();
        if ($row === false || ($row['status'] ?? '') !== 'active') {
            return;
        }
        // v7.3: Plugin Benachrichtigungs-Einstellungen — Typ stummgeschaltet?
        if (function_exists('notifyTypeEnabled') && !notifyTypeEnabled($recipientId, $type)) {
            return;
        }
        $pdo->prepare('INSERT INTO {notifications} (member_id, type, actor_member_id, related_id, message, link) VALUES (:m, :t, :a, :r, :msg, :l)')
            ->execute([':m' => $recipientId, ':t' => $type, ':a' => $actorId, ':r' => $relatedId, ':msg' => $message, ':l' => $link]);
    } catch (Throwable $ex) {
        // Tabelle fehlt (alte DB) → Benachrichtigung entfällt, Seite läuft weiter.
    }
}

/** Anzahl ungelesener Benachrichtigungen. */
function unreadNotificationCount(int $memberId): int
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {notifications} WHERE member_id = :m AND is_read = 0');
        $stmt->execute([':m' => $memberId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Neueste Benachrichtigungen (mit Akteur-Name, falls vorhanden). */
function getNotifications(int $memberId, int $limit = 20, int $offset = 0): array
{
    $limit = max(1, min(50, $limit));
    $offset = max(0, $offset);
    try {
        $stmt = getPDO()->prepare('SELECT n.*, a.username AS actor_username, a.display_name AS actor_display_name FROM {notifications} n LEFT JOIN {members} a ON a.id = n.actor_member_id WHERE n.member_id = :m ORDER BY n.created_at DESC, n.id DESC LIMIT :lim OFFSET :off');
        $stmt->bindValue(':m', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Alle Benachrichtigungen eines Mitglieds als gelesen markieren. */
function markNotificationsRead(int $memberId): void
{
    try {
        getPDO()->prepare('UPDATE {notifications} SET is_read = 1 WHERE member_id = :m AND is_read = 0')->execute([':m' => $memberId]);
    } catch (Throwable $ex) {
    }
}

/** Eine Benachrichtigung löschen (nur eigene). */
function deleteNotification(int $id, int $memberId): void
{
    try {
        getPDO()->prepare('DELETE FROM {notifications} WHERE id = :id AND member_id = :m')->execute([':id' => $id, ':m' => $memberId]);
    } catch (Throwable $ex) {
    }
}
