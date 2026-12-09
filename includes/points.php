<?php
// v6.5: Punkte-Level — aus den Gesamtpunkten eines Mitglieds.
// Schwellen in settings (level_threshold_2..5, Standard 100/250/500/1000),
// änderbar im Admin-Panel unter Community → Punkte & Level (admin/punkte.php).
// Level 1 ab 0 Punkten, Level 2 ab 100, Level 3 ab 250, Level 4 ab 500,
// Level 5 ab 1000. Punktevergabe (seit v6.5): Wall-Beitrag +5, Kommentar +2,
// Like erhalten +1, Gästebuch +5, Feedback +2, Quiz +2 je richtiger Antwort,
// Shoutbox +1, Registrierung +10. Keine Negativpunkte. Ein Like wieder zu
// entfernen zieht keine Punkte ab — und ein erneutes Liken nach dem
// Zurücknehmen vergibt auch keine neuen Punkte (Einmal-Schutz über den
// ref_key in points_log, s. awardPoints() in includes/functions.php).
declare(strict_types=1);

/** Level-Schwellen aus den Einstellungen (aufsteigend, mind. 1 Punkt Abstand). */
function levelThresholds(): array
{
    $t2 = max(1, (int) setting('level_threshold_2', '100'));
    $t3 = max($t2 + 1, (int) setting('level_threshold_3', '250'));
    $t4 = max($t3 + 1, (int) setting('level_threshold_4', '500'));
    $t5 = max($t4 + 1, (int) setting('level_threshold_5', '1000'));
    return [1 => 0, 2 => $t2, 3 => $t3, 4 => $t4, 5 => $t5];
}

/** Level (1..5) aus den Gesamtpunkten. */
function memberLevel(int $points): int
{
    $points = max(0, $points);
    $level = 1;
    foreach (levelThresholds() as $lvl => $min) {
        if ($points >= $min) {
            $level = $lvl;
        }
    }
    return $level;
}

/** Level-Name: 1 Neuling, 2 Stammgast, 3 Profi, 4 Veteran, 5 Legende. */
function levelName(int $level): string
{
    return match ($level) {
        2 => 'Stammgast',
        3 => 'Profi',
        4 => 'Veteran',
        5 => 'Legende',
        default => 'Neuling',
    };
}

/** Level-Badge-HTML für ein Mitglied (Punktezahl → Level). */
function levelBadgeHtml(int $points): string
{
    $level = memberLevel($points);
    return '<span class="level-badge" title="' . (int) $points . ' Punkte — Level ' . $level . ' (' . e(levelName($level)) . ')">Level ' . $level . ' · ' . e(levelName($level)) . '</span>';
}

/** Fortschritt zum nächsten Level: level, punkte bis dahin, Prozent. */
function levelProgress(int $points): array
{
    $points = max(0, $points);
    $thresholds = levelThresholds();
    $level = memberLevel($points);
    if ($level >= 5) {
        return ['level' => 5, 'next_at' => null, 'points_to_next' => 0, 'percent' => 100];
    }
    $current = $thresholds[$level];
    $next = $thresholds[$level + 1];
    $span = max(1, $next - $current);
    $percent = (int) floor(($points - $current) / $span * 100);
    return ['level' => $level, 'next_at' => $next, 'points_to_next' => $next - $points, 'percent' => max(0, min(100, $percent))];
}
