<?php
// v6.8: Feature-Schalter, Wortfilter/Auto-Mod, Shadow-Ban-Helfer,
// Empfehlungsprogramm, Besucher-Statistik, Wochen-Statistik,
// Online-Zähler, Countdown, Custom-CSS und Konfetti bei Levelaufstieg.
// Alles über die settings-Tabelle (feature_<key> = '1'/'0'), kein
// Framework, keine externe Lib. Wird aus includes/functions.php geladen
// (require_once am Dateiende), damit featureEnabled() überall zur
// Verfügung steht — auch in includes/security.php (rate_limit) und
// includes/announcements.php (broadcast_ticker).
declare(strict_types=1);

/**
 * Alle schaltbaren Features: key => [Label, Beschreibung, Standard ('1'/'0'),
 * Status]. Status 'vorbereitung' = nur Hinweis, kein Schalter (wird in
 * admin/features.php als „in Vorbereitung" gezeigt, nicht angeboten).
 * 'wartungsmodus' ist kein feature_*-Setting, sondern das bestehende
 * Setting maintenance_mode (Admin → Einstellungen).
 */
function featureList(): array
{
    return [
        'wartungsmodus' => ['Wartungsmodus', 'Seite für Gäste/Mitglieder sperren (Panel-Admins kommen weiter rein). Wird unter System → Einstellungen verwaltet.', '0', 'verlinkt'],
        'broadcast_ticker' => ['Ankündigungs-Leiste', 'Aktive Ankündigung als Banner oben auf jeder Seite (Admin → Ankündigungen). Aus = kein Banner, auch wenn eine Ankündigung aktiv ist.', '1', 'aktiv'],
        'countdown' => ['Countdown', 'Zählt auf der Startseite zum nächsten Event herunter (Tage / Stunden / Minuten).', '1', 'aktiv'],
        'online_zaehler' => ['Online-Zähler', 'Zeigt auf der Startseite „Jetzt online" (Mitglieder mit Aktivität in den letzten 15 Minuten).', '1', 'aktiv'],
        'wochen_statistik' => ['Wochen-Statistik', 'Zeigt auf der Startseite die Zahlen dieser Woche (neue Mitglieder, Wall-Beiträge, Gästebuch-Einträge).', '1', 'aktiv'],
        'wortfilter' => ['Wortfilter', 'Sperrt festgelegte Wörter in Wall, Forum, Shoutbox und Gästebuch. Die Wortliste steht unten auf der Features-Seite.', '0', 'aktiv'],
        'rate_limit' => ['Flood-Schutz (Rate-Limit)', 'Max. 1 Beitrag je 10 Sekunden (Wall/Shoutbox/Forum/Feedback/Gästebuch) und max. 3 Registrierungen je Stunde je IP. Aus = kein Flood-Schutz.', '1', 'aktiv'],
        'auto_mod' => ['Auto-Mod', 'Neue Wall-/Forum-Beiträge mit gesperrten Wörtern werden automatisch ausgeblendet statt abgelehnt (Moderation kann sie freigeben). Wirkt nur, wenn der Wortfilter an ist.', '0', 'aktiv'],
        'empfehlungsprogramm' => ['Empfehlungsprogramm', 'Jedes Mitglied hat einen Referral-Link (registrieren.php?ref=benutzername). Wer sich darüber anmeldet, bringt dem Werber +25 Punkte.', '1', 'aktiv'],
        'besucher_statistik' => ['Besucher-Statistik', 'Zählt Seitenaufrufe je Tag (Tabelle visitor_stats, einmal je Sitzung und Tag). Die letzten 7 Tage stehen auf der Features-Seite.', '1', 'aktiv'],
        'konfetti' => ['Konfetti bei Levelaufstieg', 'Kleiner Konfetti-Effekt (nur JS/CSS, keine Lib), wenn ein Mitglied durch Punkte ein neues Level erreicht.', '1', 'aktiv'],
        'darkmode_toggle' => ['Darkmode-Umschalter', 'Ein Umschalter für Mitglieder ist nicht vorgesehen: Das Design regelt der Theme-Manager (System → Themes, nur ein Theme aktiv).', '0', 'vorbereitung'],
        'custom_css' => ['Eigenes CSS (Custom CSS)', 'Admin kann eigenes CSS in ein Feld schreiben, das im aktiven Theme geladen wird. Nur CSS — kein JavaScript, keine <script>-Tags.', '0', 'aktiv'],
        'push' => ['Push-Benachrichtigungen', 'Echte Push-Meldungen an den Browser brauchen einen externen Dienst — noch nicht eingebaut.', '0', 'vorbereitung'],
    ];
}

/** Ist dieses Feature aktiv? 'wartungsmodus' liest maintenance_mode. */
function featureEnabled(string $key): bool
{
    $defs = featureList();
    if (!isset($defs[$key])) {
        return false;
    }
    if ($defs[$key][3] === 'vorbereitung') {
        return false;
    }
    if ($key === 'wartungsmodus') {
        return settingBool('maintenance_mode', false);
    }
    return setting('feature_' . $key, $defs[$key][2]) === '1';
}

/** Feature an/aus schalten (nur für 'aktiv'-Features; 'wartungsmodus' nicht hier). */
function featureSet(string $key, bool $on): bool
{
    $defs = featureList();
    if (!isset($defs[$key]) || $defs[$key][3] !== 'aktiv' || $key === 'wartungsmodus') {
        return false;
    }
    setSetting('feature_' . $key, $on ? '1' : '0');
    return true;
}

/* ---------- Wortfilter / Auto-Mod ---------- */

/** Gesperrte Wörter aus dem Setting 'wortfilter_woerter' (Komma-Liste, klein). */
function wordfilterWords(): array
{
    $raw = (string) setting('wortfilter_woerter', '');
    $out = [];
    foreach (explode(',', $raw) as $w) {
        $w = mb_strtolower(trim($w), 'UTF-8');
        if ($w !== '') {
            $out[] = $w;
        }
    }
    return array_values(array_unique($out));
}

/** Enthält der Text ein gesperrtes Wort? Gibt das gefundene Wort zurück (oder ''). */
function wordfilterCheck(string $text): string
{
    if (!featureEnabled('wortfilter')) {
        return '';
    }
    $words = wordfilterWords();
    if ($words === []) {
        return '';
    }
    $lower = mb_strtolower($text, 'UTF-8');
    foreach ($words as $w) {
        // Ganzes Wort (kein Teilwort): Wortgrenzen über Regex.
        if (preg_match('/(?<![A-Za-z0-9_])' . preg_quote($w, '/') . '(?![A-Za-z0-9_])/u', $lower) === 1) {
            return $w;
        }
    }
    return '';
}

/**
 * Was soll mit einem Text mit gesperrtem Wort passieren?
 * 'ok' = kein Treffer / Filter aus; 'hide' = Auto-Mod an → ausblenden;
 * 'reject' = Wortfilter an, Auto-Mod aus → ablehnen.
 */
function wordfilterAction(string $text): string
{
    if (wordfilterCheck($text) === '') {
        return 'ok';
    }
    return featureEnabled('auto_mod') ? 'hide' : 'reject';
}

/* ---------- Shadow-Ban ---------- */

/** Hat die members-Tabelle die v6.8-Spalte shadow_banned? (Cache je Request.) */
function shadowBanColumnExists(): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = false;
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{members}'), ':c' => 'shadow_banned']);
        $cache = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $cache = false;
    }
    return $cache;
}

/** Hat die members-Tabelle eine v6.8-Spalte? (chat_banned / verified / referred_by). */
function memberColumnExists(string $column): bool
{
    static $cache = [];
    if (isset($cache[$column])) {
        return $cache[$column];
    }
    $ok = false;
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{members}'), ':c' => $column]);
        $ok = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $ok = false;
    }
    $cache[$column] = $ok;
    return $ok;
}

/**
 * SQL-Bedingung für den Shadow-Ban: Beiträge eines shadow-gebannten
 * Autors sieht nur der Autor selbst. $alias = Tabellen-Alias von members
 * (Standard 'm'). Nutzt den eigenen Parameter :sb_me (Betrachter-ID —
 * PDO mit nativen Prepares verbietet denselben Named-Parameter zweimal,
 * deshalb NICHT :me wiederverwenden). Gibt '1=1' zurück, wenn die Spalte
 * (alte DB) fehlt — dann greift nichts.
 */
function shadowBanWhere(string $alias = 'm'): string
{
    if (!shadowBanColumnExists()) {
        return '1=1';
    }
    return '(' . $alias . '.shadow_banned = 0 OR ' . $alias . '.id = :sb_me)';
}

/** Ist dieses Mitglied shadow-gebannt? (Array aus einem SELECT mit der Spalte.) */
function memberIsShadowBanned(?array $member): bool
{
    return $member !== null && (int) ($member['shadow_banned'] ?? 0) === 1;
}

/** Ist dieses Mitglied für die Shoutbox gesperrt? */
function memberIsChatBanned(?array $member): bool
{
    return $member !== null && (int) ($member['chat_banned'] ?? 0) === 1;
}

/** Ist dieses Mitglied verifiziert? */
function memberIsVerified(?array $member): bool
{
    return $member !== null && (int) ($member['verified'] ?? 0) === 1;
}

/** Verifizierungs-Badge (✓) für ein Mitglied — leer, wenn nicht verifiziert. */
function verifiedBadgeHtml(?array $member): string
{
    if (!memberIsVerified($member)) {
        return '';
    }
    return '<span class="verified-badge" title="Verifiziertes Mitglied">✓</span>';
}

/* ---------- Besucher-Statistik ---------- */

/** Einen Besuch für heute zählen — einmal je Sitzung und Tag. */
function recordVisit(): void
{
    if (!featureEnabled('besucher_statistik')) {
        return;
    }
    $today = date('Y-m-d');
    if ((string) ($_SESSION['r2510_visit_day'] ?? '') === $today) {
        return;
    }
    $_SESSION['r2510_visit_day'] = $today;
    try {
        getPDO()->prepare('INSERT INTO {visitor_stats} (`date`, visits) VALUES (:d, 1) ON DUPLICATE KEY UPDATE visits = visits + 1')
            ->execute([':d' => $today]);
    } catch (Throwable $ex) {
        // Tabelle fehlt (alte DB) → Statistik darf die Seite nie brechen.
    }
}

/** Besuche der letzten $days Tage (neueste zuerst). */
function visitorStats(int $days = 7): array
{
    try {
        $stmt = getPDO()->prepare('SELECT `date`, visits FROM {visitor_stats} ORDER BY `date` DESC LIMIT :lim');
        $stmt->bindValue(':lim', max(1, $days), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/* ---------- Wochen-Statistik (Startseite) ---------- */

/** Zahlen dieser Woche: neue Mitglieder, Wall-Beiträge, Gästebuch-Einträge. */
function weeklyStats(): array
{
    $out = ['members_new' => 0, 'wall_posts' => 0, 'guestbook' => 0];
    try {
        $pdo = getPDO();
        $out['members_new'] = (int) $pdo->query('SELECT COUNT(*) FROM {members} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn();
        $out['wall_posts'] = (int) $pdo->query("SELECT COUNT(*) FROM {wall_posts} WHERE status = 'visible' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();
        $out['guestbook'] = (int) $pdo->query('SELECT COUNT(*) FROM {guestbook} WHERE approved = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn();
    } catch (Throwable $ex) {
    }
    return $out;
}

/* ---------- Custom CSS ---------- */

/** Admin-CSS aus dem Setting 'custom_css' — nur CSS, kein JS/HTML. */
function customCssHtml(): string
{
    if (!featureEnabled('custom_css')) {
        return '';
    }
    $css = trim((string) setting('custom_css', ''));
    if ($css === '') {
        return '';
    }
    // Härtung: Tags raus, gefährliche Konstrukte raus (kein JS in CSS).
    $css = strip_tags($css);
    $css = str_ireplace(['javascript:', 'expression(', 'vbscript:', '<', '>'], '', $css);
    // @import nur von der eigenen Seite (keine fremden URLs).
    $css = preg_replace('/@import[^;]+;/i', '', $css) ?? '';
    if (trim($css) === '') {
        return '';
    }
    return '<style>' . $css . '</style>';
}

/* ---------- Referral-Link ---------- */

/** Referral-Link eines Mitglieds (nur wenn das Programm an ist). */
function referralLink(array $member): string
{
    if (!featureEnabled('empfehlungsprogramm')) {
        return '';
    }
    return url('registrieren.php?ref=' . urlencode((string) $member['username']));
}
