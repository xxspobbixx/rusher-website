<?php
// v7.6: Willkommens-Ablauf für neue Mitglieder (Checkliste).
//
// Ersetzt die alte v7.0-Onboarding-Liste auf der Wall (6 Schritte,
// „3 Tage ausblenden“, Freund-Schritt wegen falscher Spaltennamen nie
// als erledigt erkannt) durch einen Ablauf mit Belohnung:
//   1. Profil ausfüllen (Avatar UND Bio)
//   2. Ersten Wall-Beitrag schreiben
//   3. Freund hinzufügen (gesendete ODER angenommene Anfrage zählt —
//      niemand muss auf die Annahme warten; eine nur erhaltene, noch
//      offene Anfrage zählt erst nach dem Annehmen)
//   4. Gruppe beitreten oder erstellen
//   5. Im Forum vorstellen (erstes Thema oder erste Antwort)
// Die Schritte werden bei jedem Laden frisch aus der DB erkannt.
// Sind alle erledigt, gibt es einmalig Punkte (Einstellung
// welcome_points, Standard +50, einmalig über ref_key + Zeitstempel
// welcome_completed_at) und eine Benachrichtigung (bestehender Typ
// 'badge' — kein neues ENUM nötig). „Ausblenden“ beendet den Ablauf
// dauerhaft ohne Belohnung (welcome_dismissed_at). Sichtbar nur für
// Konten, die jünger als 30 Tage sind, und nur wenn der Schalter
// welcome_enabled (Admin → System → Einstellungen, Standard AN) an ist.
// Gäste sehen die Karte nie (Aufruf nur mit eingeloggtem Mitglied).
declare(strict_types=1);

/** Ist der Willkommens-Ablauf eingeschaltet? (Standard: AN.) */
function welcomeEnabled(): bool
{
    return settingBool('welcome_enabled', true);
}

/** Punkte-Belohnung für den Abschluss (Standard +50, 0–10000). */
function welcomePoints(): int
{
    return max(0, min(10000, (int) setting('welcome_points', '50')));
}

/** Gibt es die v7.6-Spalten schon? (Alte DB: Karte bleibt aus.) */
function welcomeColumnsExist(): bool
{
    static $exists = null;
    if ($exists === null) {
        $exists = function_exists('securityColumnExists')
            && securityColumnExists('members', 'welcome_dismissed_at')
            && securityColumnExists('members', 'welcome_completed_at');
    }
    return $exists;
}

/**
 * Schritte mit Erledigt-Status, frisch aus der DB.
 * Rückgabe: Liste aus ['key', 'label', 'link', 'done'].
 */
function welcomeSteps(array $member): array
{
    $id = (int) ($member['id'] ?? 0);
    $hasWall = $hasFriend = $hasGruppe = $hasForum = false;
    if ($id > 0) {
        $pdo = getPDO();
        $count = static function (string $sql, array $params) use ($pdo): bool {
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                return (int) $stmt->fetchColumn() > 0;
            } catch (Throwable $ex) {
                return false;
            }
        };
        $hasWall = $count('SELECT COUNT(*) FROM {wall_posts} WHERE member_id = :m AND repost_of IS NULL', [':m' => $id]);
        // Gesendete Anfrage (egal ob offen/angenommen) ODER angenommene
        // Freundschaft in beide Richtungen.
        $hasFriend = $count(
            "SELECT COUNT(*) FROM {friends} WHERE requester_id = :m1 OR (addressee_id = :m2 AND status = 'accepted')",
            [':m1' => $id, ':m2' => $id]
        );
        $hasGruppe = $count('SELECT COUNT(*) FROM {squad_memberships} WHERE member_id = :m', [':m' => $id])
            || $count('SELECT COUNT(*) FROM {squads} WHERE created_by = :m', [':m' => $id]);
        $hasForum = $count('SELECT COUNT(*) FROM {forum_posts} WHERE member_id = :m', [':m' => $id])
            || $count('SELECT COUNT(*) FROM {forum_topics} WHERE member_id = :m', [':m' => $id]);
    }
    $profileDone = trim((string) ($member['avatar_url'] ?? '')) !== ''
        && trim((string) ($member['bio'] ?? '')) !== '';
    return [
        ['key' => 'profil', 'label' => 'Profil ausfüllen (Avatar und Bio)', 'link' => 'profil-bearbeiten.php', 'done' => $profileDone],
        ['key' => 'wall', 'label' => 'Ersten Wall-Beitrag schreiben', 'link' => 'wall.php', 'done' => $hasWall],
        ['key' => 'freund', 'label' => 'Freund hinzufügen (Anfrage senden reicht)', 'link' => 'mitglieder.php', 'done' => $hasFriend],
        ['key' => 'squad', 'label' => 'Gruppe beitreten oder erstellen', 'link' => 'gruppen.php', 'done' => $hasGruppe],
        ['key' => 'forum', 'label' => 'Im Forum vorstellen (erstes Thema oder erste Antwort)', 'link' => 'forum.php', 'done' => $hasForum],
    ];
}

/**
 * Soll die Karte für dieses Mitglied gezeigt werden?
 * Nur: Schalter an, Spalten da, Konto jünger als 30 Tage, nicht
 * ausgeblendet, nicht abgeschlossen.
 */
function welcomeShouldShow(array $member): bool
{
    if (!welcomeEnabled() || !welcomeColumnsExist()) {
        return false;
    }
    if (!empty($member['welcome_dismissed_at']) || !empty($member['welcome_completed_at'])) {
        return false;
    }
    $created = strtotime((string) ($member['created_at'] ?? ''));
    if ($created === false || $created < time() - 30 * 86400) {
        return false;
    }
    return true;
}

/**
 * Abschluss prüfen und ggf. einmalig belohnen. Rückgabe: true, wenn
 * der Ablauf gerade jetzt abgeschlossen wurde (Belohnung vergeben).
 * Der Zeitstempel wird atomar gesetzt (nur wenn noch leer und nicht
 * ausgeblendet) — Reloads vergeben nie doppelt.
 */
function welcomeMaybeComplete(array $member, array $steps): bool
{
    foreach ($steps as $step) {
        if (empty($step['done'])) {
            return false;
        }
    }
    $id = (int) ($member['id'] ?? 0);
    if ($id <= 0) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('UPDATE {members} SET welcome_completed_at = NOW() WHERE id = :id AND welcome_completed_at IS NULL AND welcome_dismissed_at IS NULL');
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() !== 1) {
            return false; // War schon abgeschlossen/ausgeblendet.
        }
    } catch (Throwable $ex) {
        return false;
    }
    $points = welcomePoints();
    if ($points > 0 && function_exists('awardPoints')) {
        awardPoints($id, 'willkommen', $points, 'willkommen-' . $id);
    }
    if (function_exists('notifyMember')) {
        $text = $points > 0
            ? 'Willkommens-Ablauf abgeschlossen! +' . $points . ' Punkte — schön, dass du dabei bist. 🎉'
            : 'Willkommens-Ablauf abgeschlossen — schön, dass du dabei bist! 🎉';
        notifyMember($id, 'badge', null, 0, $text, 'mein-profil.php');
    }
    return true;
}

/** Ablauf dauerhaft ausblenden (ohne Belohnung). */
function welcomeDismiss(int $memberId): void
{
    if ($memberId <= 0 || !welcomeColumnsExist()) {
        return;
    }
    try {
        getPDO()->prepare('UPDATE {members} SET welcome_dismissed_at = NOW() WHERE id = :id AND welcome_dismissed_at IS NULL AND welcome_completed_at IS NULL')
            ->execute([':id' => $memberId]);
    } catch (Throwable $ex) {
    }
}

/**
 * Checklisten-Karte als HTML ('' wenn nicht zu zeigen). $returnTo ist
 * die Seite, auf die „Ausblenden“ zurückführt (Whitelist im Endpoint).
 * Beim Abschluss wird die Erfolgs-Karte genau einmal gezeigt, danach
 * nie wieder.
 */
function welcomeCardHtml(array $member, string $returnTo = 'index.php'): string
{
    if (!welcomeShouldShow($member)) {
        return '';
    }
    $steps = welcomeSteps($member);
    $done = count(array_filter($steps, static fn(array $s): bool => $s['done']));
    $total = count($steps);
    $points = welcomePoints();
    if ($done === $total) {
        if (!welcomeMaybeComplete($member, $steps)) {
            return '';
        }
        $reward = $points > 0 ? ' Du hast <strong>+' . $points . ' Punkte</strong> bekommen.' : '';
        return '<div class="card welcome-card"><h2>🎉 Willkommens-Ablauf abgeschlossen!</h2>'
            . '<p>Alle ' . $total . ' Schritte erledigt — Profil, Wall, Freund, Gruppe und Forum sitzen.' . $reward
            . ' Schön, dass du dabei bist!</p></div>';
    }
    $percent = (int) round($done / max(1, $total) * 100);
    $html = '<div class="card welcome-card"><h2>👋 Willkommen! Dein Start: ' . $done . ' von ' . $total . ' erledigt</h2>';
    $html .= '<div class="progress" role="progressbar" aria-valuenow="' . $percent . '" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:' . $percent . '%"></div></div>';
    $html .= '<ul class="news-list">';
    foreach ($steps as $step) {
        $html .= '<li>' . ($step['done'] ? '✅' : '⬜') . ' ' . e($step['label']);
        if (!$step['done']) {
            $html .= ' · <a href="' . e($step['link']) . '">Weiter →</a>';
        }
        $html .= '</li>';
    }
    $html .= '</ul>';
    if ($points > 0) {
        $html .= '<p class="muted small">Schließe alle Schritte ab und erhalte einmalig <strong>+' . $points . ' Punkte</strong>. Die Liste zeigt sich nur in deinen ersten 30 Tagen.</p>';
    } else {
        $html .= '<p class="muted small">Die Liste zeigt sich nur in deinen ersten 30 Tagen.</p>';
    }
    $html .= '<form method="post" action="willkommen-ausblenden.php" class="inline-form">'
        . '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
        . '<input type="hidden" name="return" value="' . e($returnTo) . '">'
        . '<button class="btn btn-small btn-ghost" type="submit">Ausblenden</button></form>';
    $html .= '</div>';
    return $html;
}
