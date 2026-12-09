<?php
// v6.5: „Was ist neu" — Übersicht nach dem Login (Seite: neuigkeiten.php,
// Block auf der Startseite). Vergleicht mit dem letzten Login des Mitglieds:
// `member_prev_login` wird beim Login in der Session gespeichert (s.
// memberLogin() in includes/member_auth.php), bevor last_login auf JETZT
// gesetzt wird — sonst wäre „seit letztem Login" immer leer.
// Zeigt: neue Wall-Beiträge von Freunden, neue Squad-Beiträge (Squads, in
// denen man Mitglied ist), neue/unlesene Nachrichten und neue
// Feedback-Antworten (AMA-Antworten auf eigene Fragen + Statusänderungen
// eigener Feedback-Einträge). Keine E-Mails.
declare(strict_types=1);

/** Zeitpunkt „seit letztem Login" für ein Mitglied (Session, sonst last_login). */
function whatsNewSince(?array $member): string
{
    $since = (string) ($_SESSION['member_prev_login'] ?? '');
    if ($since !== '') {
        return $since;
    }
    if ($member !== null && !empty($member['last_login'])) {
        return (string) $member['last_login'];
    }
    return date('Y-m-d H:i:s', time() - 7 * 86400);
}

/**
 * Neue Inhalte seit $since für $memberId:
 * ['wall_friends' => [...], 'squad_posts' => [...], 'messages' => [...],
 *  'feedback_answers' => [...], 'total' => int].
 * Tabellen fehlen (alte DB) → leere Listen, Seite läuft weiter.
 */
function getWhatsNew(int $memberId, string $since): array
{
    $out = ['wall_friends' => [], 'squad_posts' => [], 'messages' => [], 'feedback_answers' => [], 'total' => 0];
    if ($memberId <= 0) {
        return $out;
    }
    try {
        $pdo = getPDO();
        // Wall-Beiträge von Freunden (nur sichtbare Beiträge).
        $stmt = $pdo->prepare("SELECT w.id, w.content, w.created_at, m.username, m.display_name FROM {wall_posts} w"
            . " JOIN {members} m ON m.id = w.member_id"
            . " JOIN {friends} f ON ((f.requester_id = :me1 AND f.addressee_id = w.member_id) OR (f.addressee_id = :me2 AND f.requester_id = w.member_id))"
            . " WHERE f.status = 'accepted' AND w.status = 'visible' AND w.created_at > :since"
            . ' ORDER BY w.created_at DESC, w.id DESC LIMIT 10');
        $stmt->execute([':me1' => $memberId, ':me2' => $memberId, ':since' => $since]);
        $out['wall_friends'] = $stmt->fetchAll();
    } catch (Throwable $ex) {
    }
    try {
        $pdo = getPDO();
        // Squad-Beiträge aus Squads, in denen man Mitglied ist.
        $stmt = $pdo->prepare('SELECT sp.id, sp.content, sp.created_at, s.name AS squad_name, s.id AS squad_id, m.username, m.display_name FROM {squad_posts} sp'
            . ' JOIN {squads} s ON s.id = sp.squad_id'
            . ' JOIN {members} m ON m.id = sp.member_id'
            . ' JOIN {squad_memberships} sm ON sm.squad_id = sp.squad_id AND sm.member_id = :me'
            . ' WHERE sp.created_at > :since ORDER BY sp.created_at DESC, sp.id DESC LIMIT 10');
        $stmt->execute([':me' => $memberId, ':since' => $since]);
        $out['squad_posts'] = $stmt->fetchAll();
    } catch (Throwable $ex) {
    }
    try {
        $pdo = getPDO();
        // Neue Nachrichten (ungelesen, neueste zuerst).
        $stmt = $pdo->prepare('SELECT pm.id, pm.message, pm.created_at, pm.is_read, m.username, m.display_name FROM {private_messages} pm'
            . ' JOIN {members} m ON m.id = pm.sender_id'
            . ' WHERE pm.recipient_id = :me AND pm.is_read = 0 ORDER BY pm.created_at DESC, pm.id DESC LIMIT 10');
        $stmt->execute([':me' => $memberId]);
        $out['messages'] = $stmt->fetchAll();
    } catch (Throwable $ex) {
    }
    try {
        $pdo = getPDO();
        // AMA-Antworten auf eigene Fragen (beantwortet seit letztem Login).
        $stmt = $pdo->prepare("SELECT q.id, q.question, q.answer, q.answered_at, m.username, m.display_name FROM {profile_questions} q"
            . ' JOIN {members} m ON m.id = q.profile_member_id'
            . " WHERE q.asker_member_id = :me AND q.status = 'answered' AND q.answered_at IS NOT NULL AND q.answered_at > :since"
            . ' ORDER BY q.answered_at DESC LIMIT 10');
        $stmt->execute([':me' => $memberId, ':since' => $since]);
        $answers = $stmt->fetchAll();
        // Statusänderungen eigener Feedback-Einträge (nicht mehr 'open').
        $stmt = $pdo->prepare("SELECT id, title, status, updated_at FROM {feedback_posts} WHERE member_id = :me AND status <> 'open' AND updated_at > :since ORDER BY updated_at DESC LIMIT 10");
        $stmt->execute([':me' => $memberId, ':since' => $since]);
        foreach ($stmt->fetchAll() as $fb) {
            $fbLabel = match ((string) $fb['status']) { 'in_progress' => 'In Arbeit', 'done' => 'Umgesetzt', 'declined' => 'Abgelehnt', default => (string) $fb['status'] };
            $answers[] = ['id' => (int) $fb['id'], 'question' => 'Feedback: ' . $fb['title'], 'answer' => 'Neuer Status: ' . $fbLabel, 'answered_at' => $fb['updated_at'], 'username' => '', 'display_name' => '', 'is_feedback' => 1];
        }
        $out['feedback_answers'] = $answers;
    } catch (Throwable $ex) {
    }
    $out['total'] = count($out['wall_friends']) + count($out['squad_posts']) + count($out['messages']) + count($out['feedback_answers']);
    return $out;
}
