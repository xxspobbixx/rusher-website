<?php
// v6.5: „Was ist neu" — Übersicht nach dem Login (Seite: neuigkeiten.php,
// Block auf der Startseite). Vergleicht mit dem letzten Login des Mitglieds:
// `member_prev_login` wird beim Login in der Session gespeichert (s.
// memberLogin() in includes/member_auth.php), bevor last_login auf JETZT
// gesetzt wird — sonst wäre „seit letztem Login" immer leer.
// Zeigt: neue Wall-Beiträge von Freunden, neue Gruppenbeiträge (Gruppen, in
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
    // v7.3: Erster Login — last_login ist noch leer (wird erst beim Login
    // gesetzt). Dann gilt die Registrierung als „seit": Sonst sähe ein
    // neues Mitglied nur Inhalte, die nach seinem Login entstanden sind,
    // also gar nichts.
    if ($member !== null && !empty($member['created_at'])) {
        return (string) $member['created_at'];
    }
    return date('Y-m-d H:i:s', time() - 7 * 86400);
}

/**
 * Neue Inhalte seit $since für $memberId:
 * ['wall_friends' => [...], 'squad_posts' => [...], 'messages' => [...],
 *  'feedback_answers' => [...],
 *  // v7.3: zusätzlich seitenweite Neuigkeiten (Bugfix Live-Audit
 *  // 2026-12-10: vorher zeigte die Seite 0, obwohl es neue Artikel,
 *  // Mitglieder, Events, Changelog-Einträge und Forum-Themen gab —
 *  // getWhatsNew() zählte nur persönliche Inhalte (eigene Nachrichten,
 *  // Wall-Beiträge von Freunden, eigene Gruppen, eigenes Feedback);
 *  // ein Mitglied ohne Freunde/Gruppen sah immer 0):
 *  'articles' => [...], 'members' => [...], 'events' => [...],
 *  'changelog' => [...], 'forum_topics' => [...], 'total' => int].
 * Tabellen fehlen (alte DB) → leere Listen, Seite läuft weiter.
 */
function getWhatsNew(int $memberId, string $since): array
{
    $out = ['wall_friends' => [], 'squad_posts' => [], 'messages' => [], 'feedback_answers' => [], 'articles' => [], 'members' => [], 'events' => [], 'changelog' => [], 'forum_topics' => [], 'total' => 0];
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
        // Gruppenbeiträge aus Gruppen, in denen man Mitglied ist.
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
        // Neue private Chat-Nachrichten (ungelesen laut chat_reads,
        // neueste zuerst). message/is_read als Alias für die Anzeige.
        $stmt = $pdo->prepare('SELECT cm.id, cm.body AS message, cm.created_at, 0 AS is_read, m.username, m.display_name FROM {chat_messages} cm'
            . ' JOIN {members} m ON m.id = cm.sender_id'
            . ' LEFT JOIN {chat_reads} cr ON cr.member_id = :me1 AND cr.conv_key = CONCAT(\'user:\', cm.sender_id)'
            . ' WHERE cm.recipient_id = :me2 AND cm.is_deleted = 0 AND cm.id > COALESCE(cr.last_read_message_id, 0)'
            . ' ORDER BY cm.created_at DESC, cm.id DESC LIMIT 10');
        $stmt->execute([':me1' => $memberId, ':me2' => $memberId]);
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
    // v7.3: Seitenweite Neuigkeiten seit $since (nicht nur persönliche).
    try {
        $pdo = getPDO();
        // Neue sichtbare Artikel.
        $stmt = $pdo->prepare('SELECT id, title, slug, category, published_at FROM {articles} WHERE visible = 1 AND published_at > :since ORDER BY published_at DESC, id DESC LIMIT 10');
        $stmt->execute([':since' => $since]);
        $out['articles'] = $stmt->fetchAll();
        // Neue Mitglieder (ohne mich selbst).
        $stmt = $pdo->prepare("SELECT id, username, display_name, created_at FROM {members} WHERE status = 'active' AND created_at > :since AND id <> :me ORDER BY created_at DESC, id DESC LIMIT 10");
        $stmt->execute([':since' => $since, ':me' => $memberId]);
        $out['members'] = $stmt->fetchAll();
        // Neue Events (erstellt seit $since, Termin noch nicht vorbei).
        $stmt = $pdo->prepare('SELECT id, title, event_date, created_at FROM {events} WHERE visible = 1 AND created_at > :since AND event_date >= CURDATE() ORDER BY event_date ASC, id ASC LIMIT 10');
        $stmt->execute([':since' => $since]);
        $out['events'] = $stmt->fetchAll();
        // Neue Changelog-Einträge (Mitglieder sehen alle, auch nicht-öffentliche).
        $stmt = $pdo->prepare('SELECT id, title, version, created_at FROM {changelog} WHERE created_at > :since ORDER BY created_at DESC, id DESC LIMIT 10');
        $stmt->execute([':since' => $since]);
        $out['changelog'] = $stmt->fetchAll();
        // Neue Forum-Themen (sichtbare Kategorien, nicht ausgeblendet).
        // v9.2.0: Archivierte Themen nur für Admin/Mod.
        $archSql = ' AND t.is_archived = 0';
        try {
            if (function_exists('memberCan')) {
                $mStmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
                $mStmt->execute([':id' => $memberId]);
                $mRow = $mStmt->fetch();
                if ($mRow !== false && memberCan($mRow, 'forum_moderate')) $archSql = '';
            }
        } catch (Throwable $ex) {}
        $stmt = $pdo->prepare("SELECT t.id, t.title, t.created_at, c.name AS category_name FROM {forum_topics} t JOIN {forum_categories} c ON c.id = t.category_id WHERE t.status <> 'hidden' AND t.deleted_at IS NULL" . $archSql . " AND c.visible = 1 AND t.created_at > :since ORDER BY t.created_at DESC, t.id DESC LIMIT 10");
        $stmt->execute([':since' => $since]);
        $out['forum_topics'] = $stmt->fetchAll();
    } catch (Throwable $ex) {
    }
    $out['total'] = count($out['wall_friends']) + count($out['squad_posts']) + count($out['messages']) + count($out['feedback_answers'])
        + count($out['articles']) + count($out['members']) + count($out['events']) + count($out['changelog']) + count($out['forum_topics']);
    return $out;
}
