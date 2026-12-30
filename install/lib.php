<?php
// Installer-Hilfsfunktionen (v6) — bewusst OHNE includes/config.php:
// Der Installer läuft, bevor es eine fertige Konfiguration gibt, und
// darf die normale Seite (mit ihrer Installations-Weiterleitung) nicht
// laden. Passwörter stehen hier nur in der Session und werden nach der
// Installation gelöscht; nichts wird geloggt.
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// mbstring-Polyfill (wie in includes/functions.php): Auf Minimal-Systemen
// fehlt mbstring; der Installer darf daran nicht sterben.
if (!function_exists('mb_strlen')) {
    function mb_strlen(?string $string, ?string $encoding = null): int
    {
        return strlen((string) $string);
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(?string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        return $length === null ? substr((string) $string, $start) : substr((string) $string, $start, $length);
    }
}

define('INSTALL_ROOT', dirname(__DIR__));
define('INSTALL_LOCK', INSTALL_ROOT . '/storage/installed.lock');
define('INSTALL_CONFIG', INSTALL_ROOT . '/includes/config.php');
// v11.0.1: Schema/Migrationen eingebettet in includes/migrations_data.php
// (keine .sql-Dateien mehr im Paket). INSTALL_SQL nur noch Alt-Fallback.
define('INSTALL_SQL', INSTALL_ROOT . '/database.sql');
define('INSTALL_MIGRATIONS_DATA', INSTALL_ROOT . '/includes/migrations_data.php');

/** Basis-URL der Seite (ohne /install), z. B. "" oder "/rusher-website". */
function install_base_url(): string
{
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/install/index.php');
    $dir = str_replace('\\', '/', dirname($script));
    if (basename($dir) === 'install') {
        $dir = dirname($dir);
    }
    $dir = rtrim($dir, '/');
    return $dir === '/' || $dir === '.' ? '' : $dir;
}

/** HTML-Escaping. */
function install_e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** CSRF-Token (eigener Session-Schlüssel, getrennt von der Seite). */
function install_csrf_token(): string
{
    if (empty($_SESSION['install_csrf'])) {
        $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['install_csrf'];
}

function install_csrf_check(): void
{
    $sent = (string) ($_POST['csrf_token'] ?? '');
    if ($sent === '' || !hash_equals((string) ($_SESSION['install_csrf'] ?? ''), $sent)) {
        http_response_code(403);
        exit('Ungültiges CSRF-Token. Bitte die Installation neu starten.');
    }
}

/** Ist die Seite bereits installiert? Sperrdatei ODER INSTALLED-Flag. */
function install_is_installed(): bool
{
    if (is_file(INSTALL_LOCK)) {
        return true;
    }
    if (is_file(INSTALL_CONFIG)) {
        $text = (string) file_get_contents(INSTALL_CONFIG);
        if (preg_match("/define\s*\(\s*'INSTALLED'\s*,\s*true\s*\)/", $text) === 1) {
            return true;
        }
    }
    return false;
}

/** DB-Werte aus einer vorhandenen config.php lesen (zum Vorbefüllen). */
function install_config_values(): array
{
    $out = ['host' => 'localhost', 'name' => 'rusher_website', 'user' => 'root', 'pass' => '', 'prefix' => ''];
    if (!is_file(INSTALL_CONFIG)) {
        return $out;
    }
    $text = (string) file_get_contents(INSTALL_CONFIG);
    foreach (['host' => 'DB_HOST', 'name' => 'DB_NAME', 'user' => 'DB_USER', 'pass' => 'DB_PASS', 'prefix' => 'DB_PREFIX'] as $key => $const) {
        if (preg_match("/define\s*\(\s*'" . $const . "'\s*,\s*'((?:[^'\\\\]|\\\\.)*)'\s*\)/", $text, $m) === 1) {
            $out[$key] = stripcslashes($m[1]);
        }
    }
    return $out;
}

/** System-Check. 'mandatory' = false heißt: Warnung, Weiter ist erlaubt. */
function install_checks(): array
{
    $checks = [];
    $checks[] = [
        'label' => 'PHP-Version 8.0 oder neuer',
        'mandatory' => true,
        'ok' => version_compare(PHP_VERSION, '8.0.0', '>='),
        'detail' => 'Gefunden: PHP ' . PHP_VERSION,
    ];
    foreach (['PDO' => 'pdo', 'PDO MySQL (pdo_mysql)' => 'pdo_mysql', 'JSON' => 'json', 'Sessions' => 'session'] as $label => $ext) {
        $checks[] = [
            'label' => 'PHP-Erweiterung: ' . $label,
            'mandatory' => true,
            'ok' => extension_loaded($ext),
            'detail' => extension_loaded($ext) ? 'Vorhanden' : 'Fehlt — bitte in der php.ini aktivieren',
        ];
    }
    $checks[] = [
        'label' => 'PHP-Erweiterung: SimpleXML (RSS-News)',
        'mandatory' => false,
        'ok' => extension_loaded('simplexml'),
        'detail' => extension_loaded('simplexml') ? 'Vorhanden' : 'Fehlt — die News-Seite zeigt dann nur eigene Beiträge, keine RSS-Feeds',
    ];
    $checks[] = [
        'label' => 'PHP-Erweiterung: mbstring',
        'mandatory' => false,
        'ok' => extension_loaded('mbstring'),
        'detail' => extension_loaded('mbstring') ? 'Vorhanden' : 'Fehlt — kein Problem: includes/functions.php enthält ein Polyfill',
    ];
    $writable = [
        'includes/config.php (wird vom Installer geschrieben)' => INSTALL_CONFIG,
        'includes/ (Ordner, falls config.php noch nicht existiert)' => INSTALL_ROOT . '/includes',
        'storage/ (Sperrdatei installed.lock)' => INSTALL_ROOT . '/storage',
        'cache/ (RSS-Cache)' => INSTALL_ROOT . '/cache',
        'uploads/wall/ (Bilder-Upload in der Wall)' => INSTALL_ROOT . '/uploads/wall',
    ];
    foreach ($writable as $label => $path) {
        $ok = is_writable($path) || (is_dir($path) && is_writable($path));
        // config.php existiert als Platzhalter — prüfbar; fehlt sie, muss includes/ schreibbar sein.
        if ($path === INSTALL_CONFIG && !file_exists($path)) {
            $ok = is_writable(INSTALL_ROOT . '/includes');
        }
        $checks[] = [
            'label' => 'Schreibrechte: ' . $label,
            'mandatory' => true,
            'ok' => $ok,
            'detail' => $ok ? 'Schreibbar' : 'Nicht schreibbar — bitte Dateirechte anpassen (z. B. chmod 775 / Besitzer www-data)',
        ];
    }
    return $checks;
}

function install_checks_mandatory_ok(array $checks): bool
{
    foreach ($checks as $c) {
        if ($c['mandatory'] && !$c['ok']) {
            return false;
        }
    }
    return true;
}

/** SQL-Datei in einzelne Statements splitten (Anführungszeichen-sicher). */
function install_split_sql(string $sql): array
{
    $statements = [];
    $current = '';
    $len = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';
        if ($inLineComment) {
            $current .= $ch;
            if ($ch === "\n") {
                $inLineComment = false;
            }
            continue;
        }
        if ($inBlockComment) {
            $current .= $ch;
            if ($ch === '*' && $next === '/') {
                $current .= $next;
                $i++;
                $inBlockComment = false;
            }
            continue;
        }
        if (!$inSingle && !$inDouble && !$inBacktick && $ch === '-' && $next === '-') {
            $inLineComment = true;
            $current .= $ch;
            continue;
        }
        if (!$inSingle && !$inDouble && !$inBacktick && $ch === '/' && $next === '*') {
            $inBlockComment = true;
            $current .= $ch;
            continue;
        }
        if ($ch === "'" && !$inDouble && !$inBacktick) {
            $escaped = $i > 0 && $sql[$i - 1] === '\\' && !($i > 1 && $sql[$i - 2] === '\\');
            if (!$escaped) {
                $inSingle = !$inSingle;
            }
            $current .= $ch;
            continue;
        }
        if ($ch === '"' && !$inSingle && !$inBacktick) {
            if (!($inDouble && $i > 0 && $sql[$i - 1] === '\\')) {
                $inDouble = !$inDouble;
            }
            $current .= $ch;
            continue;
        }
        if ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
            $current .= $ch;
            continue;
        }
        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $statements[] = $current;
            $current = '';
            continue;
        }
        $current .= $ch;
    }
    if (trim($current) !== '') {
        $statements[] = $current;
    }
    return $statements;
}

/** SQL-Kommentare entfernen (anführungszeichen-sicher).
 * v6.2: Der Import führt Statements jetzt NUR in dieser bereinigten
 * Form aus. In v6.1 ging jedes Statement mit seinem führenden
 * "-- Kommentar" an PDO::exec() — das funktioniert auf MariaDB, ist
 * aber unnötig fragil, und die Klassifizierung musste die Kommentare
 * jedes Mal neu entfernen. Eine Funktion für beides. */
function install_strip_sql_comments(string $sql): string
{
    $out = '';
    $len = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';
        if (!$inSingle && !$inDouble && !$inBacktick && $ch === '-' && $next === '-') {
            // Zeilenkommentar bis zum Zeilenende überspringen.
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            if ($i < $len) {
                $out .= "\n";
            }
            continue;
        }
        if (!$inSingle && !$inDouble && !$inBacktick && $ch === '/' && $next === '*') {
            $end = strpos($sql, '*/', $i + 2);
            $i = $end === false ? $len - 1 : $end + 1;
            $out .= ' ';
            continue;
        }
        if ($ch === "'" && !$inDouble && !$inBacktick) {
            $escaped = $i > 0 && $sql[$i - 1] === '\\' && !($i > 1 && $sql[$i - 2] === '\\');
            if (!$escaped) {
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
            if (!($inDouble && $i > 0 && $sql[$i - 1] === '\\')) {
                $inDouble = !$inDouble;
            }
        } elseif ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
        }
        $out .= $ch;
    }
    return $out;
}

/** Ein Statement für die Ausführung bereinigen: Kommentare raus,
 * trimmen. Liefert '' für reine Kommentar-/Leer-Statements. */
function install_clean_statement(string $stmt): string
{
    return trim(install_strip_sql_comments($stmt));
}

/** Eingebettetes Installations-Schema einlesen und prüfen (v11.0.1).
 * v6.2: Das ist der eigentliche 0/32-Fix. In v6.1 gab es hier KEINE
 * Prüfung: Wenn database.sql auf dem Server fehlte, leer oder nicht
 * lesbar war (z. B. unvollständig hochgeladen), lieferte
 * file_get_contents() false/'' — der Import-Loop lief über 0
 * Statements, $failed blieb leer, und erst die Tabellen-Prüfung
 * meldete "0/32 angelegt" ohne jede Ursache. Reproduziert (lokal,
 * MariaDB 10.11, PHP 8.3): fehlende/leere database.sql = exakt
 * 0/32, failed = 0, keine Statement-Fehlermeldung. Mit intakter
 * Datei und CREATE TABLE-Recht: 32/32. Ohne CREATE TABLE-Recht:
 * 58 fehlgeschlagene Statements, erster Fehler "1142 CREATE command
 * denied" — das ist ein ANDERER Fehler als der gemeldete, also lag
 * beim Nutzer kein Rechte-Fehler im Import vor, sondern der Import
 * lief gar nicht (Datei fehlt/leer) oder wurde komplett übersprungen.
 * Rückgabe: ['ok'=>bool, 'sql'=>string, 'bytes'=>int,
 * 'statements'=>int, 'creates'=>int, 'error'=>string] */
function install_read_sql_file(): array
{
    // v11.0.1: Installations-Schema eingebettet in
    // includes/migrations_data.php (Schluessel 'database.sql' nur noch
    // als Kennung). Alt-Pakete mit echter database.sql als Fallback.
    $sql = null;
    if (is_file(INSTALL_MIGRATIONS_DATA)) {
        $map = include INSTALL_MIGRATIONS_DATA;
        if (is_array($map) && isset($map['database.sql']) && is_string($map['database.sql'])) {
            $sql = $map['database.sql'];
        }
    }
    if ($sql === null && is_file(INSTALL_SQL)) {
        $fromFile = @file_get_contents(INSTALL_SQL);
        $sql = $fromFile === false ? null : $fromFile;
    }
    if ($sql === null) {
        return ['ok' => false, 'sql' => '', 'bytes' => 0, 'statements' => 0, 'creates' => 0,
            'error' => 'Das eingebettete Installations-Schema fehlt (includes/migrations_data.php). Bitte das Paket VOLLSTÄNDIG hochladen. Es muss nichts von Hand importiert werden: Der Installer erledigt den Import selbst.'];
    }
    $bytes = strlen($sql);
    $statements = install_split_sql($sql);
    $creates = 0;
    foreach ($statements as $stmt) {
        if (install_classify($stmt) === 'schema' && stripos(install_clean_statement($stmt), 'CREATE TABLE') === 0) {
            $creates++;
        }
    }
    if ($bytes === 0 || count($statements) === 0 || $creates === 0) {
        return ['ok' => false, 'sql' => '', 'bytes' => $bytes, 'statements' => count($statements), 'creates' => $creates,
            'error' => 'Das eingebettete Installations-Schema ist leer oder enthält keine Tabellen-Definitionen (gelesen: ' . $bytes . ' Bytes, ' . count($statements) . ' Anweisungen, ' . $creates . ' CREATE TABLE). Bitte das Paket erneut VOLLSTÄNDIG hochladen — der Installer importiert dann selbst, ein manueller Import ist nicht nötig.'];
    }
    return ['ok' => true, 'sql' => $sql, 'bytes' => $bytes, 'statements' => count($statements), 'creates' => $creates, 'error' => ''];
}

/** Alle Struktur-Anweisungen (CREATE TABLE / ALTER TABLE / UPDATE)
 * aus dem eingebetteten Schema, bereinigt und mit Präfix — für den
 * Sicherheitsnetz-Durchlauf nach dem Import (idempotent dank
 * IF NOT EXISTS). Die Definitionen kommen aus dem Schema selbst,
 * es gibt keine zweite, abweichende Kopie in PHP. */
function install_schema_statements(string $sql, string $prefix): array
{
    $out = [];
    foreach (install_split_sql($sql) as $stmt) {
        if (install_classify($stmt) !== 'schema') {
            continue;
        }
        $clean = install_clean_statement(install_apply_prefix($stmt, $prefix));
        if ($clean !== '') {
            $out[] = $clean;
        }
    }
    return $out;
}

/** Ein Statement einordnen: schema / core / demo / admin / ignore.
 * v6.1-Fix: $code wird jetzt getrimmt, BEVOR die ^-Regexe greifen.
 * Vorher blieb nach dem Entfernen der --Kommentare ein führendes "\n"
 * stehen, sodass /^CREATE\s+DATABASE/" und "/^USE\s+/" nie griffen:
 * "CREATE DATABASE rusher_website" und "USE rusher_website" aus
 * Schema-Statements wurden als schema ausgeführt statt ignoriert — der
 * Installer legte Tabellen in rusher_website statt in der gewählten
 * DB (z. B. muse) an, und der Admin-INSERT in muse.users schlug mit
 * SQLSTATE[42S02] fehl. */
function install_classify(string $stmt): string
{
    $code = install_clean_statement($stmt);
    if ($code === '') {
        return 'ignore';
    }
    if (preg_match('/^CREATE\s+DATABASE/i', $code) === 1 || preg_match('/^USE\s+/i', $code) === 1) {
        return 'ignore'; // Datenbank legt der Installer selbst an / wählt sie aus.
    }
    if (preg_match('/^CREATE\s+TABLE/i', $code) === 1
        || preg_match('/^ALTER\s+TABLE/i', $code) === 1
        || preg_match('/^UPDATE\s+[a-z_]/i', $code) === 1) {
        return 'schema';
    }
    if (preg_match('/^INSERT\s+(IGNORE\s+)?INTO\s+`?users`?\b/i', $code) === 1) {
        return 'admin'; // Admin legt der Installer aus dem Formular an.
    }
    if (preg_match('/^INSERT\s+(IGNORE\s+)?INTO\s+`?settings`?\b/i', $code) === 1) {
        return 'core'; // Grundeinstellungen (Seitentitel usw.) — immer nötig.
    }
    if (preg_match('/^INSERT\s+(IGNORE\s+)?INTO\s+`?group_permissions`?\b/i', $code) === 1) {
        // v6.5: Berechtigungs-Matrix — immer nötig, auch ohne Demo.
        // Sonst fehlt nach einem Update (Repair ohne Demo) eine neue
        // Berechtigung wie 'nachrichten' in der DB, und die Gruppe hat
        // zwar Zeilen, aber keinen Eintrag dafür = verweigert (der
        // Fallback greift nur, wenn die Gruppe gar keine Zeilen hat).
        return 'core';
    }
    if (preg_match('/^INSERT\s+(IGNORE\s+)?INTO\s+`?(shop_items|badges|permission_meta|daily_questions)`?\b/i', $code) === 1) {
        // v7.3: Shop-Sortiment, exklusive Badges, Berechtigungs-Meta und
        // Fragen-Seeds — immer nötig, auch ohne Demo (sonst fehlen nach
        // einem Repair ohne Demo die neuen Shop-Artikel/Badges).
        return 'core';
    }
    if (preg_match('/^INSERT\s+(IGNORE\s+)?INTO\s+`?chat_rooms`?\b/i', $code) === 1) {
        // v8.1.0: Standard-Chat-Räume — immer nötig, auch ohne Demo.
        return 'core';
    }
    if (preg_match('/^INSERT\s+(IGNORE\s+)?INTO\s+`?integrations`?\b/i', $code) === 1) {
        // v7.3: Integrations-Seeds (Kern-Integrationen) — immer nötig,
        // auch ohne Demo, sonst fehlt die Tabelle/die Liste nach einem
        // Repair ohne Demo.
        return 'core';
    }
    if (preg_match('/^INSERT\s+(IGNORE\s+)?INTO\b/i', $code) === 1) {
        return 'demo'; // Projekte, Artikel, Mitglieder, Wall usw.
    }
    return 'schema';
}

// v8.1.0: alle 118 Tabellen der Neuinstallation (eingebettetes Schema).
$INSTALL_TABLES = ['users', 'settings', 'projects', 'news_posts', 'rss_feeds', 'links', 'articles', 'quiz_questions', 'squad_members', 'guestbook', 'faq', 'events', 'giveaway_entries', 'stories', 'newsletter_subscribers', 'members', 'member_favorites', 'password_resets', 'friends', 'blocks', 'reports', 'points_log', 'squad_search', 'wall_posts', 'wall_likes', 'wall_reposts', 'feedback_posts', 'contact_messages', 'ban_appeals', 'feedback_likes', 'profile_questions', 'profile_visitors', 'clips', 'link_domains', 'link_blocks', 'email_blocklist', 'email_blocks_log', 'banned_ips', 'ip_ban_hits', 'wall_comments', 'wall_comment_likes', 'notifications', 'member_groups', 'group_permissions', 'login_attempts', 'login_history', 'user_sessions', 'admin_audit_log', 'flood_log', 'squads', 'squad_memberships', 'squad_posts', 'announcements', 'forum_categories', 'forum_topics', 'forum_posts', 'forum_topic_reads', 'event_registrations', 'visitor_stats', 'shop_items', 'member_inventory', 'pets', 'member_pets', 'wheel_spins', 'game_scores', 'badges', 'member_badges', 'member_daily_quests', 'wall_stories', 'wall_reactions', 'wall_drafts', 'wall_saved', 'forum_post_votes', 'forum_subscriptions', 'lfg_posts', 'clip_likes', 'clip_comments', 'polls', 'poll_votes', 'competitions', 'competition_entries', 'changelog', 'integrations', 'apks', 'apk_versions', 'apk_downloads', 'forum_attachments', 'permission_meta', 'advent_opens', 'daily_questions', 'daily_answers', 'support_tickets', 'ticket_replies', 'member_quizzes', 'member_quiz_questions', 'member_notify_prefs', 'content_revisions', 'error_log', 'email_confirmations', 'store_items', 'store_files', 'store_screenshots', 'store_sync_excluded', 'menu_items', 'member_profile_extras', 'store_reviews', 'store_follows', 'store_downloads_log', 'chat_rooms', 'chat_room_members', 'chat_messages', 'chat_bridge_mappings', 'chat_bridge_state', 'chat_bridge_queue', 'chat_bridge_log', 'chat_reactions', 'chat_reads', 'chat_typing', 'chat_sanctions', 'chat_reports', 'chat_bot_log', 'chat_prefs', 'member_follows', 'clip_saves', 'clip_views', 'clip_comment_likes', 'story_views', 'story_reactions', 'shop_daily_claims', 'shop_wishlist', 'gallery_albums', 'gallery_photos', 'gallery_photo_likes', 'gallery_album_likes', 'gallery_comments', 'ip_guard_cache', 'ip_guard_log', 'gallery_comment_likes', 'forum_bookmarks', 'forum_post_reactions', 'forum_prefixes', 'forum_topic_polls', 'forum_poll_votes', 'forum_post_history', 'forum_drafts', 'forum_warnings', 'forum_category_permissions', 'forum_mention_log', 'partners', 'partner_applications', 'member_link_trust', 'squad_join_requests', 'squad_invites', 'squad_post_comments', 'squad_post_reactions', 'squad_poll_votes', 'member_email_2fa_codes', 'member_settings','member_profile_details','member_mutes','member_tag_reviews','member_username_history','shop_vouchers','shop_voucher_redemptions','shop_offers','wheel_prize_pool','wheel_prize_history','wall_polls','wall_poll_options','wall_poll_votes','i18n_translations','pet_shop_items','member_pet_inventory','pet_care_log','stream_schedule','stream_reminders','weekly_polls','weekly_poll_options','weekly_poll_votes','daily_rewards','lfg_interests','profile_guestbook','clip_playlists','clip_playlist_items','chat_polls','chat_poll_options','chat_poll_votes','chat_message_bookmarks','chat_scheduled_messages','chat_reminders']; // v11.0.0: alle 190 Tabellen

// v8.1.0: entfernte Alt-Tabellen — NICHT in der Neuinstallation,
// aber die Migration (eingebettet, migrate-*-to-v8.1.0) kopiert/droppt sie,
// darum müssen sie beim Tabellen-Präfix mit umgeschrieben werden.
$INSTALL_LEGACY_TABLES = ['shoutbox', 'private_messages', 'chat_groups', 'chat_group_members', 'chat_group_messages', 'chat_group_reads', 'chat_channel_reads', 'chat_hidden_conversations', 'message_reactions', 'chat_group_message_reactions', 'chat_mutes'];

/** Tabellen-Präfix in einem SQL-Statement anwenden. */
function install_apply_prefix(string $sql, string $prefix): string
{
    global $INSTALL_TABLES, $INSTALL_LEGACY_TABLES;
    if ($prefix === '') {
        return $sql;
    }
    // v8.1.0: auch Legacy-Tabellen (Migration kopiert/droppt sie) und
    // DROP TABLE / DELETE FROM / REPLACE INTO präfixen — sonst liefe die
    // Chat-Migration auf Präfix-Installationen gegen unpräfixierte Namen.
    $allTables = array_merge($INSTALL_TABLES, $INSTALL_LEGACY_TABLES ?? []);
    $pattern = '/\b(CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS|CREATE\s+TABLE|DROP\s+TABLE\s+IF\s+EXISTS|DROP\s+TABLE|INSERT\s+IGNORE\s+INTO|INSERT\s+INTO|REPLACE\s+INTO|DELETE\s+FROM|ALTER\s+TABLE|UPDATE)\s+`?(' . implode('|', $allTables) . ')`?\b/i';
    $out = (string) preg_replace_callback(
        $pattern,
        static fn(array $m): string => $m[1] . ' `' . $prefix . $m[2] . '`',
        $sql
    );
    // v7.6: Auch Tabellennamen in Unterabfragen (FROM/JOIN) präfixen —
    // z. B. das Grandfather-UPDATE der v7.6-Migration
    // (UPDATE members ... NOT EXISTS (SELECT 1 FROM settings ...))
    // und die Changelog-Seeds (FROM DUAL WHERE NOT EXISTS
    // (SELECT 1 FROM changelog ...)). Ohne das schlüge die Migration
    // auf Präfix-Installationen fehl.
    $pattern2 = '/\b(FROM|JOIN)\s+`?(' . implode('|', $allTables) . ')`?\b/i';
    return (string) preg_replace_callback(
        $pattern2,
        static fn(array $m): string => $m[1] . ' `' . $prefix . $m[2] . '`',
        $out
    );
}

/** Installations-Status: 'not_installed' | 'installed' | 'aborted'.
 * 'aborted' = config.php wurde schon geschrieben (INSTALLED=true), aber
 * es gibt keine Sperrdatei — die Installation ist mitten in Schritt 5
 * abgebrochen (z. B. der v6-Fehler: Admin-INSERT schlug fehl, weil die
 * Tabellen in der falschen DB landeten). Dann bietet der Installer
 * einen Reparatur-Modus an, statt nur "Bereits installiert" zu zeigen. */
function install_state(): string
{
    if (is_file(INSTALL_LOCK)) {
        return 'installed';
    }
    if (is_file(INSTALL_CONFIG)) {
        $text = (string) file_get_contents(INSTALL_CONFIG);
        if (preg_match("/define\s*\(\s*'INSTALLED'\s*,\s*true\s*\)/", $text) === 1) {
            return 'aborted';
        }
    }
    return 'not_installed';
}

/** CREATE DATABASE für die gewählte DB versuchen — Fehler dabei sind
 * KEIN Abbruchgrund: Auf Shared-Hosting existiert die DB meist schon
 * (vom Hoster angelegt, z. B. "muse") und der DB-User hat kein
 * CREATE DATABASE-Recht. Entscheidend ist nur, ob die Verbindung zur
 * gewählten DB danach klappt (das prüft Schritt 5 separat). */
function install_try_create_database(PDO $pdoNoDb, string $dbName): array
{
    try {
        $pdoNoDb->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $dbName) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        return ['created' => true, 'warning' => ''];
    } catch (Throwable $ex) {
        return ['created' => false, 'warning' => $ex->getMessage()];
    }
}

/** Prüfen, ob eine Spalte / ein Index schon existiert (für ALTER ...
 * ADD COLUMN/INDEX IF NOT EXISTS — MySQL 8 kennt IF NOT EXISTS bei
 * ADD COLUMN/ADD INDEX nicht und würde sonst mit Syntaxfehler
 * abbrechen; MariaDB kennt es. Vorprüfung macht den Import auf
 * beiden Servern robust und idempotent). */
function install_column_exists(PDO $pdo, string $dbName, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :t AND COLUMN_NAME = :c');
    $stmt->execute([':db' => $dbName, ':t' => $table, ':c' => $column]);
    $found = (int) $stmt->fetchColumn() > 0;
    $stmt->closeCursor();
    return $found;
}

function install_index_exists(PDO $pdo, string $dbName, string $table, string $index): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :t AND INDEX_NAME = :i');
    $stmt->execute([':db' => $dbName, ':t' => $table, ':i' => $index]);
    $found = (int) $stmt->fetchColumn() > 0;
    $stmt->closeCursor();
    return $found;
}

/** Statement ausfuehren und ein moegliches Resultset schliessen.
 * Noetig fuer EXECUTE/SELECT im Schema (z. B. PREPARE/EXECUTE
 * import_stmt mit 'SELECT 1'): PDO::exec() laesst das Resultset
 * offen, die naechste Query stirbt dann mit SQLSTATE 2014
 * ("unbuffered queries are active") mitten im Import. */
function install_exec_drain(PDO $pdo, string $sql): void
{
    $stmt = $pdo->query($sql);
    if ($stmt instanceof PDOStatement) {
        $stmt->closeCursor();
    }
}

/** Eingebettetes Schema importieren — mit Präfix, Demo-Schalter und Fehler-
 * protokoll pro Statement. CREATE DATABASE / USE werden hier NIE
 * ausgeführt (install_classify() sortiert sie als 'ignore' aus, und
 * zusätzlich wird jedes solche Statement hier noch einmal übersprungen):
 * Der Installer darf niemals eine andere DB als die gewählte anlegen
 * oder per USE dorthin wechseln — das war der v6-Fehler.
 * Rückgabe: ['counts' => [...], 'failed' => [['statement' => Kurztext, 'error' => MySQL-Fehler], ...]] */
function install_import_sql(PDO $pdo, string $dbName, string $sql, string $prefix, bool $demo): array
{
    $counts = ['schema' => 0, 'core' => 0, 'demo' => 0, 'skipped' => 0];
    $failed = [];
    $statements = install_split_sql($sql);
    foreach ($statements as $stmt) {
        $kind = install_classify($stmt);
        if ($kind === 'ignore' || $kind === 'admin') {
            $counts['skipped']++;
            continue;
        }
        if ($kind === 'demo' && !$demo) {
            $counts['skipped']++;
            continue;
        }
        // v6.2: Nur den bereinigten SQL-Teil ausführen (ohne führende
        // -- Kommentare), nie das rohe Statement mit Kommentar-Header.
        $prefixed = install_clean_statement(install_apply_prefix($stmt, $prefix));
        if ($prefixed === '') {
            $counts['skipped']++;
            continue;
        }
        // ALTER ... ADD COLUMN/INDEX IF NOT EXISTS: auf MySQL 8 erst
        // prüfen, ob Spalte/Index schon da ist, sonst "IF NOT EXISTS"
        // entfernen (MariaDB versteht es, MySQL 8 nicht). $prefixed ist
        // bereits kommentar-frei (v6.2), die Regexe greifen direkt.
        if (preg_match('/^ALTER\s+TABLE\s+`?([a-z0-9_]+)`?\s+ADD\s+(COLUMN\s+)?IF\s+NOT\s+EXISTS\s+`?([a-z0-9_]+)`?/i', $prefixed, $m) === 1) {
            if (install_column_exists($pdo, $dbName, $m[1], $m[3])) {
                $counts['skipped']++;
                continue;
            }
            $prefixed = (string) preg_replace('/ADD\s+(COLUMN\s+)?IF\s+NOT\s+EXISTS/i', 'ADD $1', $prefixed, 1);
        }
        if (preg_match('/^ALTER\s+TABLE\s+`?([a-z0-9_]+)`?\s+ADD\s+INDEX\s+IF\s+NOT\s+EXISTS\s+`?([a-z0-9_]+)`?/i', $prefixed, $m) === 1) {
            if (install_index_exists($pdo, $dbName, $m[1], $m[2])) {
                $counts['skipped']++;
                continue;
            }
            $prefixed = (string) preg_replace('/ADD\s+INDEX\s+IF\s+NOT\s+EXISTS/i', 'ADD INDEX', $prefixed, 1);
        }
        try {
            install_exec_drain($pdo, $prefixed);
            $counts[$kind]++;
        } catch (Throwable $ex) {
            $short = trim((string) preg_replace('/\s+/', ' ', $prefixed));
            $failed[] = ['statement' => mb_substr($short, 0, 120), 'error' => $ex->getMessage()];
        }
    }
    return ['counts' => $counts, 'failed' => $failed, 'statements' => count($statements)];
}

/** Sicherheitsnetz nach dem Import: Alle Struktur-Anweisungen aus
 * Schema noch einmal ausführen (CREATE TABLE IF NOT EXISTS =
 * idempotent). Falls der Import eine Tabelle übersprungen hat, wird
 * sie hier angelegt — ohne dass der Nutzer etwas von Hand importieren
 * muss. Rückgabe: ['created'=>int, 'failed'=>[...]] */
function install_ensure_all_tables(PDO $pdo, string $sql, string $prefix): array
{
    $created = 0;
    $failed = [];
    foreach (install_schema_statements($sql, $prefix) as $stmt) {
        // v11.0.1: Nur CREATE TABLE + ADD COLUMN/INDEX als Sicherheitsnetz.
        // ALTER ... MODIFY (alte, engere ENUMs aus der Schema-Historie)
        // und UPDATEs NICHT erneut fahren: Der Import hat sie schon in
        // Reihenfolge ausgefuehrt; ein zweiter Lauf wuerde neuere
        // ENUM-Werte truncaten (1265) bzw. Daten zuruecksetzen.
        if (preg_match('/^CREATE\s+TABLE/i', $stmt) !== 1
            && preg_match('/^ALTER\s+TABLE\s+`?[a-z0-9_]+`?\s+ADD\s+(COLUMN\s+|INDEX\s+)?(IF\s+NOT\s+EXISTS\s+)?`?[a-z0-9_]+`?/i', $stmt) !== 1) {
            continue;
        }
        // ALTER ... ADD COLUMN/INDEX IF NOT EXISTS auf MySQL 8: das
        // "IF NOT EXISTS" entfernen, sonst Syntaxfehler (die Tabelle
        // existiert hier schon, Spalte/Index ggf. auch — dann wirft
        // MySQL einen Duplicate-Fehler, der hier ignoriert wird, weil
        // die Struktur bereits stimmt).
        $run = (string) preg_replace('/ADD\s+(COLUMN\s+)?IF\s+NOT\s+EXISTS/i', 'ADD $1', $stmt, 1);
        $run = (string) preg_replace('/ADD\s+INDEX\s+IF\s+NOT\s+EXISTS/i', 'ADD INDEX', $run, 1);
        try {
            install_exec_drain($pdo, $run);
            $created++;
        } catch (Throwable $ex) {
            $msg = $ex->getMessage();
            if (stripos($msg, 'Duplicate column') !== false || stripos($msg, 'Duplicate key name') !== false) {
                $created++; // Spalte/Index war schon da — Ziel erreicht.
                continue;
            }
            $failed[] = ['statement' => mb_substr(trim((string) preg_replace('/\s+/', ' ', $run)), 0, 120), 'error' => $msg];
        }
    }
    return ['created' => $created, 'failed' => $failed];
}

/** Prüfen, ob alle Tabellen (mit Präfix) in der gewählten DB existieren.
 * v6.2: über INFORMATION_SCHEMA.TABLES mit TABLE_SCHEMA = gewählte
 * DB statt SHOW TABLES — SHOW TABLES hängt von der Default-DB der
 * Verbindung ab und hätte bei einer vertauschten Verbindung falsche
 * Ergebnisse geliefert. Rückgabe: Liste der fehlenden Tabellennamen
 * (leer = alles da). */
function install_verify_tables(PDO $pdo, string $dbName, string $prefix = ''): array
{
    global $INSTALL_TABLES;
    $stmt = $pdo->prepare('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = :db');
    $stmt->execute([':db' => $dbName]);
    $have = [];
    foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
        $have[] = (string) $row[0];
    }
    $missing = [];
    foreach ($INSTALL_TABLES as $table) {
        if (!in_array($prefix . $table, $have, true)) {
            $missing[] = $prefix . $table;
        }
    }
    return $missing;
}

/** Rechte-Test für Schritt 3: Legt in der GEWÄHLTEN DB eine
 * temporäre Test-Tabelle an, schreibt/liest einen Wert und löscht
 * sie wieder. So merkt der Nutzer SCHON in Schritt 3, ob sein
 * DB-Benutzer in dieser DB Tabellen anlegen darf — statt erst in
 * Schritt 5 mit 0/32 Tabellen dazustehen. Die Test-Tabelle wird
 * immer wieder gelöscht (auch bei Fehlern). Kein manueller Import
 * nötig: Fehlt das Recht, muss es nur im Hoster-Panel für den
 * Benutzer gesetzt werden.
 * Rückgabe: ['ok'=>bool, 'error'=>string] */
function install_test_db_rights(PDO $pdo, string $dbName): array
{
    $table = 'r2510_install_test_' . bin2hex(random_bytes(4));
    try {
        $pdo->exec('CREATE TABLE `' . $table . '` (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, probe VARCHAR(20) NOT NULL) ENGINE=InnoDB');
        $pdo->exec("INSERT INTO `" . $table . "` (probe) VALUES ('ok')");
        $val = (string) $pdo->query('SELECT probe FROM `' . $table . '` LIMIT 1')->fetchColumn();
        if ($val !== 'ok') {
            throw new RuntimeException('Test-Tabelle angelegt, aber der gelesene Wert stimmt nicht.');
        }
        return ['ok' => true, 'error' => ''];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => $ex->getMessage()];
    } finally {
        try {
            $pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        } catch (Throwable $ignored) {
            // Test-Tabelle konnte nicht gelöscht werden — kein Abbruch.
        }
    }
}

/** DB-Zugang + Rechte in einem Rutsch prüfen (Schritt 3 + AJAX).
 * Rückgabe: ['connect'=>bool, 'version'=>string, 'db_exists'=>bool,
 * 'rights'=> 'ok'|'denied'|'not_tested', 'error'=>string] */
function install_test_db_access(string $host, string $user, string $pass, string $dbName): array
{
    $conn = install_test_connection($host, $user, $pass);
    if (!$conn['ok']) {
        return ['connect' => false, 'version' => '', 'db_exists' => false, 'rights' => 'not_tested', 'error' => $conn['error']];
    }
    try {
        $pdo = new PDO('mysql:host=' . $host . ';dbname=' . $dbName . ';charset=utf8mb4', $user, $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
        $pdo->query('SELECT 1');
    } catch (Throwable $ex) {
        return ['connect' => true, 'version' => $conn['version'], 'db_exists' => false, 'rights' => 'not_tested',
            'error' => 'Datenbank "' . $dbName . '" ist (noch) nicht erreichbar (' . $ex->getMessage() . ') — der Installer versucht sie anzulegen; lege sie sonst im Hoster-Panel an.'];
    }
    $rights = install_test_db_rights($pdo, $dbName);
    if (!$rights['ok']) {
        return ['connect' => true, 'version' => $conn['version'], 'db_exists' => true, 'rights' => 'denied',
            'error' => 'Der DB-Benutzer "' . $user . '" darf in der Datenbank "' . $dbName . '" keine Tabellen anlegen (' . $rights['error'] . '). Bitte im Hoster-Panel dem Benutzer das CREATE TABLE-Recht auf "' . $dbName . '" geben (oder einen Benutzer mit diesem Recht eintragen). Es muss nichts von Hand importiert werden — sobald das Recht da ist, legt der Installer alle Tabellen selbst an.'];
    }
    return ['connect' => true, 'version' => $conn['version'], 'db_exists' => true, 'rights' => 'ok', 'error' => ''];
}

/** Sicherheitsnetz vor dem Admin-INSERT: users-Tabelle anlegen, falls
 * der Import sie aus irgendeinem Grund übersprungen hat (gleiche
 * Definition wie im eingebetteten Schema). */
function install_ensure_users_table(PDO $pdo, string $prefix): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $prefix . 'users` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  totp_secret VARCHAR(64) NULL DEFAULT NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  totp_backup_codes TEXT NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** Verbindung ohne Datenbank testen (für Schritt 3 + AJAX-Test). */
function install_test_connection(string $host, string $user, string $pass): array
{
    try {
        $pdo = new PDO('mysql:host=' . $host . ';charset=utf8mb4', $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        return ['ok' => true, 'error' => '', 'version' => $version];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Verbindung fehlgeschlagen: ' . $ex->getMessage(), 'version' => ''];
    }
}

/** config.php aus der Vorlage schreiben (nur vom Installer aufgerufen). */
function install_write_config(array $db): bool
{
    $template = (string) file_get_contents(INSTALL_ROOT . '/includes/config.example.php');
    $replace = [
        "define('DB_HOST', 'localhost');" => 'define(\'DB_HOST\', ' . var_export($db['host'], true) . ');',
        "define('DB_NAME', 'rusher_website');" => 'define(\'DB_NAME\', ' . var_export($db['name'], true) . ');',
        "define('DB_USER', 'root');" => 'define(\'DB_USER\', ' . var_export($db['user'], true) . ');',
        "define('DB_PASS', '');" => 'define(\'DB_PASS\', ' . var_export($db['pass'], true) . ');',
        "define('DB_PREFIX', '');" => 'define(\'DB_PREFIX\', ' . var_export($db['prefix'], true) . ');',
        "define('INSTALLED', false);" => 'define(\'INSTALLED\', true);',
    ];
    $out = str_replace(array_keys($replace), array_values($replace), $template);
    // Kopf der Vorlage durch einen Installer-Hinweis ersetzen.
    $out = (string) preg_replace(
        '/\/\/ VORLAGE für die manuelle Installation.*?\n(?=declare)/s',
        "// Diese Datei hat der Installer (install/) geschrieben.\n// Zugangsdaten hier nur bei Bedarf von Hand ändern; nach einem\n// Update diese Datei NICHT überschreiben.\n",
        $out
    );
    // Falls die Vorlage einmal anders aussieht: INSTALLED per Regex erzwingen.
    $out = (string) preg_replace("/define\s*\(\s*'INSTALLED'\s*,\s*false\s*\)/", "define('INSTALLED', true)", $out);
    $written = file_put_contents(INSTALL_CONFIG, $out) !== false;
    if ($written && function_exists('opcache_invalidate')) {
        // Sonst liefert OPcache bis zu revalidate_freq (Standard 2 s) noch
        // die alte Platzhalter-config.php aus (falsche DB / kein Präfix),
        // obwohl die Sperrdatei schon existiert — die Seite würde dann
        // kurz mit den alten Einstellungen laden.
        opcache_invalidate(INSTALL_CONFIG, true);
    }
    return $written;
}

/** Tabellen-Präfix prüfen: nur Buchstaben, Zahlen und Unterstrich. */
function install_valid_prefix(string $prefix): bool
{
    return $prefix === '' || preg_match('/^[a-zA-Z0-9_]+$/', $prefix) === 1;
}
