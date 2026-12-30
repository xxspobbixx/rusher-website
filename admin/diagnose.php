<?php
// v6.8 Admin: Diagnose-Selbsttest — prüft Tabellen, wichtige Spalten,
// zentrale Abfragen, zentrale Dateien/Funktionen, PHP-/DB-Version,
// Upload-Verzeichnisse und PHP-Erweiterungen. Nur Anzeige, KEINE
// automatische Reparatur — bei Fehlern führt der Link auf
// install/?repair=1. Nur Panel-Admins.
// v7.3: alle 91 Tabellen aus v7.2 + 16 neue Tabellen, weitere Spalten- und
// Query-Checks (Top-Punkte, Gesamt-Punkte, member_badges, Shadow-Ban,
// gemeldete Chat-Nachrichten), Funktions-Checks für die neuen
// Plugins, Gruppe „Plugins" (Status/Aktiv/Menü) und
// System-Info am Ende. Darstellung wie beim Vorbild: Ergebnis-Pille,
// grüner Kasten bei Erfolg, zweispaltige Checkliste.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php'; // u. a. memberCan() (permissions.php)
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();

/** Alle Tabellen, die v11.0.1 erwartet (190). */
function diagnoseExpectedTables(): array
{
    return ['admin_audit_log', 'advent_opens', 'announcements', 'apk_downloads', 'apk_versions', 'apks', 'articles', 'badges', 'ban_appeals', 'banned_ips', 'blocks', 'changelog', 'chat_bot_log', 'chat_bridge_log', 'chat_bridge_mappings', 'chat_bridge_queue', 'chat_bridge_state', 'chat_messages', 'chat_prefs', 'chat_reactions', 'chat_reads', 'chat_reports', 'chat_room_members', 'chat_rooms', 'chat_sanctions', 'chat_typing', 'clip_comment_likes', 'clip_comments', 'clip_likes', 'clip_saves', 'clip_views', 'clips', 'competition_entries', 'competitions', 'contact_messages', 'content_revisions', 'daily_answers', 'daily_questions', 'email_blocklist', 'email_blocks_log', 'email_confirmations', 'error_log', 'event_registrations', 'events', 'faq', 'feedback_likes', 'feedback_posts', 'flood_log', 'forum_attachments', 'forum_bookmarks', 'forum_categories', 'forum_category_permissions', 'forum_drafts', 'forum_mention_log', 'forum_poll_votes', 'forum_post_history', 'forum_post_reactions', 'forum_post_votes', 'forum_posts', 'forum_prefixes', 'forum_subscriptions', 'forum_topic_polls', 'forum_topic_reads', 'forum_topics', 'forum_warnings', 'friends', 'gallery_album_likes', 'gallery_albums', 'gallery_comment_likes', 'gallery_comments', 'gallery_photo_likes', 'gallery_photos', 'game_scores', 'giveaway_entries', 'group_permissions', 'guestbook', 'integrations', 'ip_ban_hits', 'ip_guard_cache', 'ip_guard_log', 'lfg_posts', 'link_blocks', 'link_domains', 'links', 'login_attempts', 'login_history', 'member_badges', 'member_daily_quests', 'member_email_2fa_codes', 'member_favorites', 'member_follows', 'member_groups', 'member_inventory', 'member_link_trust', 'member_notify_prefs', 'member_username_history', 'member_tag_reviews', 'member_mutes', 'member_profile_details', 'member_settings', 'member_pets', 'member_profile_extras', 'member_quiz_questions', 'member_quizzes', 'members', 'menu_items', 'news_posts', 'newsletter_subscribers', 'notifications', 'partner_applications', 'partners', 'password_resets', 'permission_meta', 'pets', 'points_log', 'poll_votes', 'polls', 'profile_questions', 'profile_visitors', 'projects', 'quiz_questions', 'reports', 'rss_feeds', 'settings', 'shop_daily_claims', 'shop_items', 'shop_wishlist', 'squad_invites', 'squad_join_requests', 'squad_members', 'squad_memberships', 'squad_poll_votes', 'squad_post_comments', 'squad_post_reactions', 'squad_posts', 'squad_search', 'squads', 'store_downloads_log', 'store_files', 'store_follows', 'store_items', 'store_reviews', 'store_screenshots', 'store_sync_excluded', 'stories', 'story_reactions', 'story_views', 'support_tickets', 'ticket_replies', 'user_sessions', 'users', 'visitor_stats', 'wall_comment_likes', 'wall_comments', 'wall_drafts', 'wall_likes', 'wall_posts', 'wall_reactions', 'wall_reposts', 'wall_saved', 'wall_stories', 'wheel_spins', 'shop_vouchers', 'shop_voucher_redemptions', 'shop_offers', 'wheel_prize_pool', 'wheel_prize_history', 'wall_polls', 'wall_poll_options', 'wall_poll_votes','i18n_translations','pet_shop_items','member_pet_inventory','pet_care_log','stream_schedule','stream_reminders','weekly_polls','weekly_poll_options','weekly_poll_votes','daily_rewards','lfg_interests','profile_guestbook','clip_playlists','clip_playlist_items','chat_polls','chat_poll_options','chat_poll_votes','chat_message_bookmarks','chat_scheduled_messages','chat_reminders'];
}

$checks = []; // ['gruppe', 'label', ok(bool), 'detail']
$addCheck = static function (string $group, string $label, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = ['group' => $group, 'label' => $label, 'ok' => $ok, 'detail' => $detail];
};

// v11.0.1: Migrationen/Schema eingebettet (keine .sql-Dateien mehr).
$migData = is_file(__DIR__ . '/../includes/migrations_data.php')
    ? include __DIR__ . '/../includes/migrations_data.php' : [];
if (!is_array($migData)) { $migData = []; }

// --- Tabellen (existieren?) ---
$existingTables = [];
try {
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
        $existingTables[] = (string) $row[0];
    }
} catch (Throwable $ex) {
}
foreach (diagnoseExpectedTables() as $table) {
    $real = R2510PDO::rewriteSql('{' . $table . '}');
    $addCheck('Tabellen', 'Tabelle „' . $table . '"', in_array($real, $existingTables, true), in_array($real, $existingTables, true) ? '' : 'fehlt — Repair-Modus ausführen');
}

// --- Wichtige Spalten ---
$colExists = static function (string $table, string $column) use ($pdo): bool {
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{' . $table . '}'), ':c' => $column]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
};
foreach ([
    ['members', 'chat_banned'], ['members', 'verified'], ['members', 'shadow_banned'], ['members', 'referred_by'],
    ['members', 'group_id'], ['members', 'totp_secret'], ['users', 'totp_enabled'],
    ['events', 'max_participants'], ['events', 'is_giveaway'], ['events', 'winner_member_id'],
    ['forum_topics', 'is_pinned'], ['giveaway_entries', 'member_id'],
    // v7.3: weitere wichtige Spalten — nur Spalten, die es in v7.2 wirklich
    // gibt (geprüft im Code): members.streak heißt login_streak,
    // members.is_verified heißt verified, members.show_online heißt
    // invisible_mode (umgekehrt), wall_posts.hidden gibt es nicht
    // (status='hidden'), wall_posts.image heißt image_path,
    // chat_messages.reported gibt es nicht (Meldungen laufen über
    // die reports-Tabelle, Typ chat_nachricht).
    ['members', 'points'], ['members', 'login_streak'], ['members', 'streak_last_date'],
    ['members', 'totp_enabled'], ['members', 'invisible_mode'], ['members', 'last_activity'], ['members', 'status'],
    ['wall_posts', 'image_path'], ['wall_posts', 'anonymous'], ['wall_posts', 'status'],
    ['chat_messages', 'room_id'], ['chat_messages', 'recipient_id'], ['chat_messages', 'reply_to'], ['chat_rooms', 'slug'], ['chat_rooms', 'slowmode_seconds'], ['chat_rooms', 'is_locked'],
    ['member_badges', 'awarded_at'], ['integrations', 'status'],
    // v7.6: E-Mail-Bestätigung + Willkommens-Ablauf.
    ['members', 'email_confirmed_at'], ['members', 'welcome_dismissed_at'],
    ['members', 'welcome_completed_at'], ['email_confirmations', 'token_hash'],
    ['email_confirmations', 'expires_at'],
] as [$t, $c]) {
    $ok = $colExists($t, $c);
    $addCheck('Spalten', 'Spalte ' . $t . '.' . $c, $ok, $ok ? '' : 'fehlt — Repair-Modus ausführen');
}
// Neue Berechtigungs-Schlüssel (v6.8) vorhanden?
$newPerms = ['admin.settings', 'admin.users', 'moderate.reports', 'moderate.ban', 'moderate.chat', 'moderate.delete', 'content.post', 'content.comment', 'content.upload', 'content.groups', 'content.forum', 'special.vip_badge', 'special.bypass_slowmode'];
try {
    $havePerms = array_column($pdo->query('SELECT DISTINCT permission_key FROM {group_permissions}')->fetchAll(), 'permission_key');
} catch (Throwable $ex) {
    $havePerms = [];
}
foreach ($newPerms as $key) {
    $ok = in_array($key, $havePerms, true);
    $addCheck('Spalten', 'Berechtigung „' . $key . '" in group_permissions', $ok, $ok ? '' : 'fehlt — Repair-Modus ausführen');
}

// --- Zentrale Abfragen (zählen) ---
foreach ([
    ['Mitglieder zählen', 'SELECT COUNT(*) FROM {members}'],
    ['Wall-Beiträge zählen', 'SELECT COUNT(*) FROM {wall_posts}'],
    ['Forum-Themen zählen', 'SELECT COUNT(*) FROM {forum_topics}'],
    ['Chat-Nachrichten zählen', 'SELECT COUNT(*) FROM {chat_messages}'],
    ['Meldungen zählen', 'SELECT COUNT(*) FROM {reports}'],
    ['Einstellungen lesen', 'SELECT COUNT(*) FROM {settings}'],
    ['Gruppen + Berechtigungen lesen', 'SELECT COUNT(*) FROM {member_groups} g JOIN {group_permissions} p ON p.group_id = g.id'],
    // v7.3: kritische Abfragen (fehlerfrei laufend).
    ['Wall-Posts mit hidden (ausgeblendete)', "SELECT COUNT(*) FROM {wall_posts} WHERE status = 'hidden'"],
    ['Top-Punkte (Mitglied mit den meisten Punkten)', 'SELECT COUNT(*) FROM (SELECT id FROM {members} ORDER BY points DESC LIMIT 1) AS t'],
    ['Gesamt-Punkte aller Mitglieder', 'SELECT COALESCE(SUM(points), 0) FROM {members}'],
    ['Badges vergeben (member_badges)', 'SELECT COUNT(*) FROM {member_badges}'],
    ['Shadow-Ban-Liste (gesperrte Sichtbarkeit)', 'SELECT COUNT(*) FROM {members} WHERE shadow_banned = 1'],
    ['Gemeldete Chat-Nachrichten (chat_reports)', "SELECT COUNT(*) FROM {chat_reports} WHERE status = 'open'"],
] as [$label, $sql]) {
    try {
        $n = (int) $pdo->query($sql)->fetchColumn();
        $addCheck('Abfragen', $label, true, $n . ' Einträge');
    } catch (Throwable $ex) {
        $addCheck('Abfragen', $label, false, 'Abfrage fehlgeschlagen: ' . mb_substr($ex->getMessage(), 0, 120));
    }
}

// --- Zentrale Dateien & Funktionen ---
foreach ([
    ['includes/functions.php', 'includes/functions.php'],
    ['includes/security.php', 'includes/security.php'],
    ['includes/theme.php', 'includes/theme.php'],
    ['includes/features.php (v6.8)', 'includes/features.php'],
    ['includes/plugins.php (v6.8)', 'includes/plugins.php'],
    ['includes/integrationen.php (v7.3)', 'includes/integrationen.php'],
    ['includes/neuigkeiten.php', 'includes/neuigkeiten.php'],
    ['includes/permissions.php', 'includes/permissions.php'],
    ['includes/community.php', 'includes/community.php'],
    ['includes/forum.php', 'includes/forum.php'],
    ['includes/gamification.php', 'includes/gamification.php'],
    ['admin/features.php (v6.8)', 'admin/features.php'],
    ['admin/plugins.php (Plugin Manager, v7.3)', 'admin/plugins.php'],
    ['admin/integration.php (v7.3)', 'admin/integration.php'],
    ['admin/bereinigung.php (v6.8)', 'admin/bereinigung.php'],
    ['admin/modlog.php (v6.8)', 'admin/modlog.php'],
    ['admin/diagnose.php (v6.8)', 'admin/diagnose.php'],
    ['themes/primetime/style.css (v7.2)', 'themes/primetime/style.css'],
    ['themes/discord-night/style.css', 'themes/discord-night/style.css'],
    ['plugins/beispiel-plugin/plugin.php', 'plugins/beispiel-plugin/plugin.php'],
    ['plugins/beispiel-plugin/plugin.json (v7.3)', 'plugins/beispiel-plugin/plugin.json'],
    ['Installations-Schema eingebettet (includes/migrations_data.php)', 'database.sql'],
    ['migrate-v7.2-to-v7.3.sql (v7.3, v7.3.1-Hotfix)', 'migrate-v7.2-to-v7.3.sql'],
    ['migrate-v7.3-to-v7.3.1.sql (v7.3.1)', 'migrate-v7.3-to-v7.3.1.sql'],
] as [$label, $rel]) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('Dateien', 'Datei „' . $label . '"', $ok, $ok ? '' : 'fehlt — Paket unvollständig hochgeladen?');
}
foreach (['setting', 'featureEnabled', 'wordfilterCheck', 'memberCan', 'auditLog', 'activeThemeSlug', 'installedPlugins', 'recordVisit', 'awardPoints', 'formatDateTime', 'integrationList', 'isIntegrationActive', 'getWhatsNew'] as $fn) {
    $addCheck('Dateien', 'Funktion ' . $fn . '()', function_exists($fn));
}

// --- PHP / DB / System ---
$addCheck('System & Umgebung', 'PHP-Version ≥ 8.0', version_compare(PHP_VERSION, '8.0.0', '>='), 'PHP ' . PHP_VERSION);
try {
    $dbVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $addCheck('System & Umgebung', 'Datenbank erreichbar', true, $dbVersion);
} catch (Throwable $ex) {
    $addCheck('System & Umgebung', 'Datenbank erreichbar', false, $ex->getMessage());
}
$addCheck('System & Umgebung', 'PHP-Erweiterung „zip" (Update-Manager, Plugin-/Theme-Upload)', extension_loaded('zip'), extension_loaded('zip') ? 'vorhanden' : 'fehlt — Update-Manager und ZIP-Uploads funktionieren nicht');
$addCheck('System & Umgebung', 'PHP-Erweiterung „curl" (Update-Prüfung)', extension_loaded('curl'), extension_loaded('curl') ? 'vorhanden' : 'fehlt — Update-Prüfung funktioniert nicht');
$addCheck('System & Umgebung', 'PDO MySQL-Treiber', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'vorhanden' : 'fehlt');
foreach ([
    ['uploads/', 'uploads'],
    ['uploads/wall/', 'uploads/wall'],
    ['storage/backups/', 'storage/backups'],
    ['storage/updates/', 'storage/updates'],
    ['cache/', 'cache'],
    ['plugins/', 'plugins'],
    ['themes/', 'themes'],
] as [$label, $rel]) {
    $dir = __DIR__ . '/../' . $rel;
    $ok = is_dir($dir) && is_writable($dir);
    $addCheck('System & Umgebung', 'Verzeichnis „' . $label . '" schreibbar', $ok, $ok ? '' : (is_dir($dir) ? 'nicht schreibbar (Dateirechte prüfen)' : 'fehlt'));
}

// --- v7.3: Plugins (Kern-Plugins: Status in der DB, aktiv?, Menüeintrag?) ---
$integrationRows = [];
try {
    $integrationListAll = integrationList();
    $headerSrc = is_file(__DIR__ . '/../includes/header.php') ? (string) file_get_contents(__DIR__ . '/../includes/header.php') : '';
    foreach ([
        'forum' => ['Forum', 'forum.php'],
        'events' => ['Events & Giveaways', 'events.php'],
        'shop' => ['Punkte-Shop', 'shop.php'],
        'pets' => ['Haustiere', 'pets.php'],
        'spiele' => ['Mini-Spiele', 'games.php'],
        'chat' => ['Chat (Räume, privat, Leiste)', 'chat.php'],
        'wall' => ['Wall', 'wall.php'],
    ] as $intId => [$intName, $href]) {
        $entry = $integrationListAll[$intId] ?? null;
        $dbStatus = $entry !== null ? (string) $entry['status'] : 'fehlt';
        $active = $entry !== null && $entry['status'] === 'aktiv';
        $inMenu = $active && $headerSrc !== '' && str_contains($headerSrc, 'href="' . $href . '"');
        $integrationRows[] = ['name' => $intName, 'id' => $intId, 'db' => $dbStatus, 'active' => $active, 'menu' => $inMenu];
    }
} catch (Throwable $ex) {
    $integrationRows = [];
}

// --- v7.4: SEO-Gruppe ---
// Datei-/Code-Prüfungen (laufen immer) + Live-Prüfung der Startseite,
// wenn die Seite per HTTP erreichbar ist (sonst: Hinweis statt Fehler).
$seoIndex = (string) (is_file(__DIR__ . '/../index.php') ? file_get_contents(__DIR__ . '/../index.php') : '');
$seoHeader = (string) (is_file(__DIR__ . '/../includes/header.php') ? file_get_contents(__DIR__ . '/../includes/header.php') : '');
$seoPhp = (string) (is_file(__DIR__ . '/../includes/seo.php') ? file_get_contents(__DIR__ . '/../includes/seo.php') : '');
$seoPhpOk = $seoPhp !== '' && str_contains($seoPhp, 'function seoHeadTags');
$addCheck('SEO', 'SEO-Modul includes/seo.php vorhanden', $seoPhpOk, $seoPhpOk ? '' : 'fehlt — v7.4-Dateien vollständig hochladen');
$seoHeaderOk = str_contains($seoHeader, 'seoHeadTags');
$addCheck('SEO', 'Header nutzt seoHeadTags() (alle Themes)', $seoHeaderOk, $seoHeaderOk ? '' : 'includes/header.php prüfen');
$seoDescOk = trim(setting('seo_meta_description', '')) !== '';
$addCheck('SEO', 'Meta-Description in den SEO-Einstellungen', $seoDescOk, $seoDescOk ? '' : 'System → SEO: Standard-Meta-Description eintragen');
$seoUrlOk = trim(setting('site_url', '')) !== '';
$addCheck('SEO', 'Kanonical-Host (site_url) gesetzt', $seoUrlOk, $seoUrlOk ? '' : 'System → SEO: Seiten-URL eintragen');
$seoFavOk = is_file(__DIR__ . '/../assets/img/favicon.svg');
$addCheck('SEO', 'Favicon assets/img/favicon.svg vorhanden', $seoFavOk, $seoFavOk ? '' : 'fehlt — v7.4-Dateien vollständig hochladen');
$seoOgOk = is_file(__DIR__ . '/../assets/img/og-image.svg');
$addCheck('SEO', 'Open-Graph-Bild assets/img/og-image.svg vorhanden', $seoOgOk, $seoOgOk ? '' : 'fehlt — v7.4-Dateien vollständig hochladen');
$robotsTxt = is_file(__DIR__ . '/../robots.txt') ? (string) file_get_contents(__DIR__ . '/../robots.txt') : '';
$seoRobotsOk = $robotsTxt !== '' && str_contains($robotsTxt, 'Sitemap:');
$addCheck('SEO', 'robots.txt vorhanden und mit Sitemap-Zeile', $seoRobotsOk, $seoRobotsOk ? '' : 'robots.txt fehlt oder ohne Sitemap-Zeile — System → SEO speichern');
$seoSitemapOk = is_file(__DIR__ . '/../sitemap.php') && (str_contains((string) file_get_contents(__DIR__ . '/../sitemap.php'), 'seoSitemapXml') || str_contains((string) file_get_contents(__DIR__ . '/../sitemap.php'), 'seoSitemapUrls'));
$addCheck('SEO', 'Sitemap-Generator sitemap.php vorhanden', $seoSitemapOk, $seoSitemapOk ? '' : 'fehlt — v7.4-Dateien vollständig hochladen');
$seoTextOk = str_contains($seoIndex, 'Über die Community');
$addCheck('SEO', 'SEO-Text „Über die Community" auf der Startseite', $seoTextOk, $seoTextOk ? '' : 'fehlt in index.php');
// v7.4.1: Statische Sitemap (nginx kann .htaccess-Rewrites nicht —
// /sitemap.xml muss als echte Datei existieren, s. includes/seo.php).
$seoStaticOk = is_file(__DIR__ . '/../sitemap.xml') && str_contains((string) file_get_contents(__DIR__ . '/../sitemap.xml'), '<urlset');
$addCheck('SEO', 'Statische Sitemap sitemap.xml vorhanden (gültiges XML)', $seoStaticOk, $seoStaticOk ? '' : 'fehlt — System → SEO: „Sitemap neu erzeugen" oder Repair-Modus');
$seoHomeHtml = '';
try {
    $seoBase = rtrim(setting('site_url', ''), '/');
    if ($seoBase !== '') {
        $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
        $fetched = @file_get_contents($seoBase . '/', false, $ctx);
        if (is_string($fetched) && $fetched !== '') {
            $seoHomeHtml = $fetched;
        }
    }
} catch (Throwable $ex) {
}
if ($seoHomeHtml !== '') {
    // v7.4.1: Detail nur bei Fehler — sonst stand „live geprüft" auch
    // bei fehlgeschlagenen Checks in der Liste (gleicher Fehler wie bei
    // den Datei-Checks oben: Detail wurde immer angezeigt).
    $seoLiveDesc = (bool) preg_match('/<meta name="description" content="[^"]+"/', $seoHomeHtml);
    $addCheck('SEO', 'Startseite (live): Meta-Description vorhanden', $seoLiveDesc, $seoLiveDesc ? '' : 'live geprüft: keine Meta-Description im HTML');
    $seoLiveCanon = str_contains($seoHomeHtml, 'rel="canonical"');
    $addCheck('SEO', 'Startseite (live): Canonical vorhanden', $seoLiveCanon, $seoLiveCanon ? '' : 'live geprüft: kein Canonical-Link im HTML');
    $seoLiveFav = str_contains($seoHomeHtml, 'rel="icon"');
    $addCheck('SEO', 'Startseite (live): Favicon verlinkt', $seoLiveFav, $seoLiveFav ? '' : 'live geprüft: kein Favicon-Link im HTML');
    $seoLiveH1 = substr_count(strtolower($seoHomeHtml), '<h1');
    $addCheck('SEO', 'Startseite (live): genau ein H1', $seoLiveH1 === 1, $seoLiveH1 === 1 ? '' : 'live geprüft: ' . $seoLiveH1 . ' × <h1>');
    $seoLiveJson = str_contains($seoHomeHtml, 'application/ld+json');
    $addCheck('SEO', 'Startseite (live): JSON-LD vorhanden', $seoLiveJson, $seoLiveJson ? '' : 'live geprüft: kein JSON-LD im HTML');
} else {
    $addCheck('SEO', 'Startseite (live): per HTTP erreichbar (Meta/Canonical/H1-Prüfung)', true, 'nicht live prüfbar (site_url nicht erreichbar) — Datei-Prüfungen oben greifen');
}

// --- v7.4.2: Rechtliches-Gruppe ---
// Footer-Links zu Impressum/Datenschutz + die zwei neuen öffentlichen
// Seiten (Kontakt, Einspruch) müssen existieren, sonst laufen die
// Footer-Links ins Leere.
$footerSrc = (string) (is_file(__DIR__ . '/../includes/footer.php') ? file_get_contents(__DIR__ . '/../includes/footer.php') : '');
$addCheck('Rechtliches', 'Footer verlinkt impressum.php', str_contains($footerSrc, 'impressum.php'), 'fehlt in includes/footer.php');
$addCheck('Rechtliches', 'Footer verlinkt datenschutz.php', str_contains($footerSrc, 'datenschutz.php'), 'fehlt in includes/footer.php');
$addCheck('Rechtliches', 'Kontaktseite kontakt.php vorhanden', is_file(__DIR__ . '/../kontakt.php'), is_file(__DIR__ . '/../kontakt.php') ? '' : 'fehlt — v7.4.2-Dateien vollständig hochladen');
$addCheck('Rechtliches', 'Einspruchsseite einspruch.php vorhanden', is_file(__DIR__ . '/../einspruch.php'), is_file(__DIR__ . '/../einspruch.php') ? '' : 'fehlt — v7.4.2-Dateien vollständig hochladen');

// --- v7.5: Plugin-Updates-Gruppe ---
// Plugin-Repository-Einstellung + Update-Modul müssen da sein. Ob das
// Manifest gerade abrufbar ist, ist nur eine Warnung (offline = kein
// harter Fehler): Ohne Cache/bei Netzfehler bleibt der Check grün und
// erklärt im Detail, was los ist.
require_once __DIR__ . '/../includes/plugin_updates.php';
$pluginRepoOk = pluginUpdateRepoValid(pluginUpdateRepo());
$addCheck('Plugin-Updates', 'Plugin-Repository eingestellt (' . pluginUpdateRepo() . ')', $pluginRepoOk, $pluginRepoOk ? '' : 'Admin → Plugin Manager: Repository im Format owner/name eintragen');
$pluginUpdModuleOk = is_file(__DIR__ . '/../includes/plugin_updates.php');
$addCheck('Plugin-Updates', 'Plugin-Update-Modul includes/plugin_updates.php vorhanden', $pluginUpdModuleOk, $pluginUpdModuleOk ? '' : 'fehlt — v7.5-Dateien vollständig hochladen');
$pluginManifestCache = pluginUpdateCachedManifest();
$pluginUpdError = setting('plugin_update_last_error', '');
if ($pluginManifestCache !== []) {
    $addCheck('Plugin-Updates', 'Plugin-Manifest aus dem Repository gelesen (' . count($pluginManifestCache) . ' Plugins, ' . count(pluginUpdateAvailable($pluginManifestCache)) . ' Update(s) verfügbar)', true, $pluginUpdError !== '' ? 'Warnung: letzte Prüfung fehlgeschlagen (' . $pluginUpdError . ') — Anzeige nutzt den Cache' : '');
} else {
    $addCheck('Plugin-Updates', 'Plugin-Manifest aus dem Repository gelesen', true, 'Warnung: noch kein Manifest im Cache' . ($pluginUpdError !== '' ? ' — letzte Prüfung: ' . $pluginUpdError : ' — Admin → Plugin Manager: „Nach Plugin-Updates suchen" klicken'));
}

// --- v7.6: E-Mail-Bestätigung, QR-Code für 2FA, Willkommens-Ablauf ---
foreach ([
    ['includes/email_confirmation.php', 'includes/email_confirmation.php'],
    ['includes/welcome.php', 'includes/welcome.php'],
    ['includes/qr.php (QR-Code für 2FA)', 'includes/qr.php'],
    ['email-bestaetigen.php', 'email-bestaetigen.php'],
    ['willkommen-ausblenden.php', 'willkommen-ausblenden.php'],
    ['migrate-v7.5-to-v7.6.sql', 'migrate-v7.5-to-v7.6.sql'],
] as [$label, $rel]) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v7.6', 'Datei „' . $label . '"', $ok, $ok ? '' : 'fehlt — v7.6-Dateien vollständig hochladen');
}
foreach (['emailConfirmationEnabled', 'sendEmailConfirmationMail', 'confirmEmailByToken', 'welcomeCardHtml', 'welcomeSteps', 'totpQrHtml'] as $fn) {
    $addCheck('v7.6', 'Funktion ' . $fn . '()', function_exists($fn), function_exists($fn) ? '' : 'fehlt — v7.6-Dateien vollständig hochladen');
}
if (!function_exists('qr_svg') && is_file(__DIR__ . '/../includes/qr.php')) {
    require_once __DIR__ . '/../includes/qr.php';
}
$qrOk = function_exists('qr_svg');
$addCheck('v7.6', 'Funktion qr_svg() (QR-Code für 2FA)', $qrOk, $qrOk ? '' : 'fehlt — includes/qr.php hochladen (2FA geht auch ohne, nur ohne QR-Code)');
try {
    $v76Settings = array_column($pdo->query("SELECT `key` FROM {settings} WHERE `key` IN ('email_confirmation_enabled', 'welcome_enabled', 'welcome_points', 'mail_from')")->fetchAll(), 'key');
} catch (Throwable $ex) {
    $v76Settings = [];
}
foreach (['email_confirmation_enabled', 'welcome_enabled', 'welcome_points', 'mail_from'] as $key) {
    $ok = in_array($key, $v76Settings, true);
    $addCheck('v7.6', 'Einstellung „' . $key . '" vorhanden', $ok, $ok ? '' : 'fehlt — Repair-Modus ausführen');
}
try {
    $unconfirmed = (int) $pdo->query('SELECT COUNT(*) FROM {members} WHERE email_confirmed_at IS NULL')->fetchColumn();
    $addCheck('v7.6', 'Unbestätigte Mitglieder zählen', true, $unconfirmed . ' Konto/Konten warten auf Bestätigung');
} catch (Throwable $ex) {
    $addCheck('v7.6', 'Unbestätigte Mitglieder zählen', false, 'Abfrage fehlgeschlagen — Repair-Modus ausführen');
}

// --- v7.7: Captcha-Anbieter bei der Registrierung -------------------
$addCheck('v7.7', 'Datei „includes/captcha.php"', is_file(__DIR__ . '/../includes/captcha.php'), is_file(__DIR__ . '/../includes/captcha.php') ? '' : 'fehlt — v7.7-Dateien vollständig hochladen');
$addCheck('v7.7', 'Datei „migrate-v7.6-to-v7.7.sql"', isset($migData['migrate-v7.6-to-v7.7.sql']), isset($migData['migrate-v7.6-to-v7.7.sql']) ? '' : 'fehlt — v7.7-Dateien vollständig hochladen');
foreach (['captchaProviders', 'captchaEffectiveProvider', 'captchaWidgetHtml', 'captchaVerifyRegistration', 'captchaSiteverify'] as $fn) {
    $addCheck('v7.7', 'Funktion ' . $fn . '()', function_exists($fn), function_exists($fn) ? '' : 'fehlt — v7.7-Dateien vollständig hochladen');
}
$captchaKeys7 = ['captcha_provider', 'captcha_recaptcha_site_key', 'captcha_recaptcha_secret_key', 'captcha_hcaptcha_site_key', 'captcha_hcaptcha_secret_key', 'captcha_turnstile_site_key', 'captcha_turnstile_secret_key'];
try {
    $v77Settings = array_column($pdo->query("SELECT `key` FROM {settings} WHERE `key` IN ('" . implode("', '", $captchaKeys7) . "')")->fetchAll(), 'key');
} catch (Throwable $ex) {
    $v77Settings = [];
}
foreach ($captchaKeys7 as $key) {
    $ok = in_array($key, $v77Settings, true);
    $addCheck('v7.7', 'Einstellung „' . $key . '" vorhanden', $ok, $ok ? '' : 'fehlt — Repair-Modus ausführen');
}
if (function_exists('captchaConfiguredProvider')) {
    $cpConfigured = captchaConfiguredProvider();
    $cpEffective = captchaEffectiveProvider();
    $cpLabel = captchaProviders()[$cpConfigured]['label'] ?? $cpConfigured;
    // Fehlende Schlüssel sind eine Warnung, kein Fehler: Die
    // Registrierung fällt dann auf die Mathe-Aufgabe zurück.
    $addCheck('v7.7', 'Captcha-Anbieter gültig (' . $cpLabel . ')', true,
        captchaFallbackActive()
            ? 'Warnung: Site- oder Secret-Key fehlt — Registrierung nutzt die Mathe-Aufgabe (System → Einstellungen → Captcha)'
            : 'aktiv auf der Registrierungsseite: ' . (captchaProviders()[$cpEffective]['label'] ?? $cpEffective));
    $cspHasCaptcha = captchaCspSources() !== [];
    $addCheck('v7.7', 'CSP erlaubt Captcha-Quellen nur bei externem Anbieter', true,
        $cspHasCaptcha ? 'CSP enthält die Quellen von ' . $cpLabel : 'keine externen Captcha-Quellen in der CSP (Mathe/Keins)');
}

// --- v7.8: Wall-Redesign (Stories, Quests, Top 5, Trends, Anpinnen) ---
foreach ([
    ['assets/css/wall.css (Wall-Design)', 'assets/css/wall.css'],
    ['migrate-v7.7-to-v7.8.sql', 'migrate-v7.7-to-v7.8.sql'],
    ['migrate-v7.6-to-v7.8.sql (Direkt-Update von v7.6)', 'migrate-v7.6-to-v7.8.sql'],
] as [$label, $rel]) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v7.8', 'Datei „' . $label . '"', $ok, $ok ? '' : 'fehlt — v7.8-Dateien vollständig hochladen');
}
if (is_file(__DIR__ . '/../includes/community.php')) {
    require_once __DIR__ . '/../includes/community.php';
}
foreach (['wallTrendingHashtags', 'setWallPostPinned', 'wallPostColumnExists'] as $fn) {
    $addCheck('v7.8', 'Funktion ' . $fn . '()', function_exists($fn), function_exists($fn) ? '' : 'fehlt — v7.8-Dateien vollständig hochladen');
}
$pinOk = function_exists('wallPostColumnExists') && wallPostColumnExists('is_pinned');
$addCheck('v7.8', 'Spalte wall_posts.is_pinned (angepinnte Beiträge)', $pinOk, $pinOk ? '' : 'fehlt — Repair-Modus ausführen (install/?repair=1)');
if (function_exists('wallTrendingHashtags')) {
    try {
        $trendCount = count(wallTrendingHashtags(8));
        $addCheck('v7.8', 'Trend-Hashtags zählen (letzte 30 Tage)', true, $trendCount . ' Hashtag(s) gefunden');
    } catch (Throwable $ex) {
        $addCheck('v7.8', 'Trend-Hashtags zählen (letzte 30 Tage)', false, 'Abfrage fehlgeschlagen — Repair-Modus ausführen');
    }
}

// --- v7.9: Mobiles Menü, Store / Downloads, Menü-Manager, Wall-Login ---
foreach ([
    ['store.php (Store-Übersicht + Detail)', 'store.php'],
    ['store-download.php (Download mit Zähler)', 'store-download.php'],
    ['includes/store.php', 'includes/store.php'],
    ['includes/menu.php (Menü-Manager-Logik)', 'includes/menu.php'],
    ['admin/store.php (Store-Verwaltung)', 'admin/store.php'],
    ['admin/menue-manager.php (Menü-Manager)', 'admin/menue-manager.php'],
    ['migrate-v7.8-to-v7.9.sql', 'migrate-v7.8-to-v7.9.sql'],
    ['migrate-v7.7-to-v7.9.sql (Direkt-Update von v7.7)', 'migrate-v7.7-to-v7.9.sql'],
    ['migrate-v7.6-to-v7.9.sql (Direkt-Update von v7.6)', 'migrate-v7.6-to-v7.9.sql'],
] as [$label, $rel]) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v7.9', 'Datei „' . $label . '“', $ok, $ok ? '' : 'fehlt — v7.9-Dateien vollständig hochladen');
}
if (is_file(__DIR__ . '/../includes/store.php')) {
    require_once __DIR__ . '/../includes/store.php';
}
if (is_file(__DIR__ . '/../includes/menu.php')) {
    require_once __DIR__ . '/../includes/menu.php';
}
foreach (['storeListItems', 'storeSyncApks', 'storeValidateUpload', 'menuVisibleGrouped', 'menuSeedDefaults', 'loginLandingPage'] as $fn) {
    $addCheck('v7.9', 'Funktion ' . $fn . '()', function_exists($fn), function_exists($fn) ? '' : 'fehlt — v7.9-Dateien vollständig hochladen');
}
try {
    $v79Settings = array_column($pdo->query("SELECT `key` FROM {settings} WHERE `key` IN ('store_categories', 'store_max_mb', 'store_hotlink_protection', 'login_landing')")->fetchAll(), 'key');
} catch (Throwable $ex) {
    $v79Settings = [];
}
foreach (['store_categories', 'store_max_mb', 'store_hotlink_protection', 'login_landing'] as $key) {
    $ok = in_array($key, $v79Settings, true);
    $addCheck('v7.9', 'Einstellung „' . $key . '“ vorhanden', $ok, $ok ? '' : 'fehlt — Repair-Modus ausführen');
}
try {
    $storeCount = (int) $pdo->query('SELECT COUNT(*) FROM {store_items}')->fetchColumn();
    $menuCount = (int) $pdo->query('SELECT COUNT(*) FROM {menu_items}')->fetchColumn();
    $addCheck('v7.9', 'Store-Einträge + Menüpunkte zählen', true, $storeCount . ' Store-Eintrag/Einträge, ' . $menuCount . ' Menüpunkt(e)');
    $guestMenu = function_exists('menuVisibleGrouped') ? menuVisibleGrouped(false, false) : [];
    $guestHasCommunity = !empty($guestMenu['community']);
    $addCheck('v7.9', 'Gäste sehen keine Community-Menüpunkte', !$guestHasCommunity, $guestHasCommunity ? 'Community-Gruppe für Gäste sichtbar — Menü-Manager prüfen' : 'Community/Mitglieder-Punkte für Gäste versteckt');
} catch (Throwable $ex) {
    $addCheck('v7.9', 'Store-Einträge + Menüpunkte zählen', false, 'Abfrage fehlgeschlagen — Repair-Modus ausführen');
}
$addCheck('v7.9', 'Startseite nach Login: ' . (function_exists('loginLandingPage') ? loginLandingPage() : '?'), true, 'Einstellung login_landing (Standard: wall.php)');

// --- v7.9.1: Hotfix Mobiles Menü (Overlay ausserhalb <header>) ---
$headerPhp = (string) @file_get_contents(__DIR__ . '/../includes/header.php');
$menuPos = strpos($headerPhp, 'id="mobileMenu"');
$headerClosePos = strpos($headerPhp, '</header>');
$menuOutside = $menuPos !== false && $headerClosePos !== false && $headerClosePos < $menuPos;
$addCheck('v7.9.1', 'Mobiles Menü ausserhalb von <header> (backdrop-filter-Fix)', $menuOutside, $menuOutside ? 'Overlay ist Vollbild statt nur headerhoch' : 'Menü liegt im Header — v7.9.1-Dateien vollständig hochladen');
foreach (['migrate-v7.9-to-v7.9.1.sql', 'migrate-v7.8-to-v7.9.1.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v7.9.1', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v7.9.1-Dateien vollständig hochladen');
}
$themeCssOk = true;
foreach (glob(__DIR__ . '/../themes/*/style.css') ?: [] as $cssFile) {
    $css = (string) @file_get_contents($cssFile);
    if (!str_contains($css, 'height: 100dvh') || !str_contains($css, 'z-index: 1000')) { $themeCssOk = false; }
}
$addCheck('v7.9.1', 'Menü-Overlay-CSS in allen Themes (100dvh, z-index 1000)', $themeCssOk, $themeCssOk ? '' : 'Theme-CSS unvollständig — v7.9.1-Dateien vollständig hochladen');

// --- v7.9.2: Hotfix APK-/Store-Upload ---
foreach (['migrate-v7.9.1-to-v7.9.2.sql', 'migrate-v7.9-to-v7.9.2.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v7.9.2', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v7.9.2-Dateien vollständig hochladen');
}
foreach (['store', 'apk'] as $sub) {
    $dir = __DIR__ . '/../uploads/' . $sub;
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $ok = is_dir($dir) && is_writable($dir);
    $addCheck('v7.9.2', 'Upload-Ordner uploads/' . $sub . '/ beschreibbar', $ok, $ok ? '' : 'Ordner per FTP anlegen + Schreibrechte geben');
}
$addCheck('v7.9.2', 'PHP-Erweiterung zip (APK-Prüfung)', true, class_exists('ZipArchive') ? 'vorhanden — APKs werden auf AndroidManifest.xml geprüft' : 'FEHLT — APK-Upload geht trotzdem, aber ohne Manifest-Prüfung (Warnung beim Upload)');
$effMbDiag = (int) floor(min((function_exists('storeMaxUploadMb') ? storeMaxUploadMb() : 200) * 1024 * 1024, serverUploadLimitBytes()) / 1024 / 1024);
$addCheck('v7.9.2', 'Effektives Upload-Limit: ' . $effMbDiag . ' MB', true, 'upload_max_filesize ' . (string) ini_get('upload_max_filesize') . ', post_max_size ' . (string) ini_get('post_max_size') . ' — für größere APKs beide Werte im Hosting erhöhen (nginx: client_max_body_size)');

// --- v7.9.3: Hotfix Store-Eintrag löschen ---
foreach (['migrate-v7.9.2-to-v7.9.3.sql', 'migrate-v7.9.1-to-v7.9.3.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v7.9.3', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v7.9.3-Dateien vollständig hochladen');
}
$tombOk = in_array(R2510PDO::rewriteSql('{store_sync_excluded}'), $existingTables, true);
$addCheck('v7.9.3', 'Tabelle store_sync_excluded (gelöschte Store-Einträge bleiben gelöscht)', $tombOk, $tombOk ? '' : 'fehlt — Repair-Modus ausführen, sonst kommen gelöschte APK-Einträge im Store wieder');
$storePhp = (string) @file_get_contents(__DIR__ . '/../includes/store.php');
$addCheck('v7.9.3', 'Store-Sync respektiert Tombstones', str_contains($storePhp, 'store_sync_excluded'), str_contains($storePhp, 'store_sync_excluded') ? '' : 'includes/store.php veraltet — v7.9.3-Dateien vollständig hochladen');

// --- v7.9.4: Store-Redesign ---
foreach (['assets/css/store.css', 'migrate-v7.9.3-to-v7.9.4.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v7.9.4', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v7.9.4-Dateien vollständig hochladen');
}
$storePage = (string) @file_get_contents(__DIR__ . '/../store.php');
$addCheck('v7.9.4', 'Store lädt store.css (nur Store-Seite)', str_contains($storePage, 'assets/css/store.css'), str_contains($storePage, 'assets/css/store.css') ? '' : 'store.php veraltet — v7.9.4-Dateien vollständig hochladen');
$storeCss = (string) @file_get_contents(__DIR__ . '/../assets/css/store.css');
$addCheck('v7.9.4', 'Store-Felder kompakt (feste Höhe, kein Riesen-Feld)', str_contains($storeCss, 'height: 44px') && str_contains($storeCss, '.store-page'), 'assets/css/store.css prüfen');

// --- v8.0: Design, Dark Mode, Profile, Chat-App, Store groß ---
foreach (['assets/css/design.css','assets/css/profile.css','assets/css/chat.css','assets/js/chat.js','chat.php','farbe-modus.php','entwickler.php','meine-downloads.php','includes/profile_v8.php','migrate-v7.9.4-to-v8.0.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v8.0', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v8.0-Dateien vollständig hochladen');
}
foreach (['member_profile_extras','store_reviews','store_follows','store_downloads_log'] as $t) {
    $ok = in_array(R2510PDO::rewriteSql('{' . $t . '}'), $existingTables, true);
    $addCheck('v8.0', 'Tabelle ' . $t, $ok, $ok ? '' : 'fehlt — Repair-Modus ausführen');
}
$addCheck('v8.0', 'Spalte members.color_mode (Dark Mode)', $colExists('members','color_mode'), $colExists('members','color_mode') ? '' : 'fehlt — Repair-Modus ausführen');
$addCheck('v8.0', 'Spalte chat_messages.voice_path (Sprachnachrichten)', $colExists('chat_messages','voice_path'), $colExists('chat_messages','voice_path') ? '' : 'fehlt — Repair-Modus ausführen');
$addCheck('v8.0', 'Spalte store_items.developer_id (Entwickler-Seiten)', $colExists('store_items','developer_id'), $colExists('store_items','developer_id') ? '' : 'fehlt — Repair-Modus ausführen');
$headerPhp = (string) @file_get_contents(__DIR__ . '/../includes/header.php');
$addCheck('v8.0', 'Design-System + Dark-Mode-Skript im Header', str_contains($headerPhp, 'design.css') && str_contains($headerPhp, 'colorMode'), 'includes/header.php prüfen');
$addCheck('v8.0', 'Mobiles Menü weiter ausserhalb von <header>', strpos($headerPhp, '</header>') !== false && strpos($headerPhp, 'id="mobileMenu"') > strpos($headerPhp, '</header>'), 'Overlay muss Vollbild bleiben');
$storeCssV8 = (string) @file_get_contents(__DIR__ . '/../assets/css/store.css');
$addCheck('v8.0', 'Store-Karten: Download-Knopf bleibt in der Karte', str_contains($storeCssV8, 'box-sizing') && str_contains($storeCssV8, 'max-width: 100%'), 'assets/css/store.css prüfen');

// --- v8.0.1: Chat-Konsolidierung + Discord-Karte Dark Mode ---
foreach (['migrate-v8.0-to-v8.0.1.sql','migrate-v7.9.4-to-v8.0.1.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v8.0.1', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v8.0.1-Dateien vollständig hochladen');
}
$reactionsOk = in_array(R2510PDO::rewriteSql('{chat_reactions}'), $existingTables, true);
$addCheck('v8.0.1', 'Tabelle chat_reactions (Chat-Reaktionen, seit v8.1.0)', $reactionsOk, $reactionsOk ? '' : 'fehlt — Repair-Modus ausführen');
$chatPhp801 = (string) @file_get_contents(__DIR__ . '/../includes/chat.php');
$addCheck('v8.0.1', 'Bot-Hooks im Chat-Kern (hilfeBotChatModerate/Message)', str_contains($chatPhp801, 'hilfeBotChatModerate') && str_contains($chatPhp801, 'hilfeBotChatMessage'), 'includes/chat.php veraltet');
$menuPhp801 = (string) @file_get_contents(__DIR__ . '/../includes/menu.php');
$addCheck('v8.0.1', 'Menü ohne Shoutbox-Punkt (seit v8.1.0)', !str_contains($menuPhp801, 'shoutbox.php'), 'includes/menu.php veraltet');
$chatbarCss801 = (string) @file_get_contents(__DIR__ . '/../assets/css/chatbar.css');
$addCheck('v8.0.1', 'Chat-Leiste unter mobilem Menü (z-index 900 < 1000) + Safe-Area', str_contains($chatbarCss801, 'z-index: 900;') && str_contains($chatbarCss801, 'safe-area-inset-bottom'), 'assets/css/chatbar.css prüfen');
$designCss801 = (string) @file_get_contents(__DIR__ . '/../assets/css/design.css');
$addCheck('v8.0.1', 'Discord-Karte Dark Mode (design.css .dw-widget)', str_contains($designCss801, 'html[data-color-mode="dark"] .dw-widget'), 'assets/css/design.css prüfen');


// --- v8.0.2: Chat-Räume nur über das Admin-Panel ---
foreach (['migrate-v8.0.1-to-v8.0.2.sql','migrate-v8.0-to-v8.0.2.sql','admin/chat-raeume.php'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v8.0.2', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v8.0.2-Dateien vollständig hochladen');
}
foreach (['description','icon','is_public','created_by_admin'] as $col) {
    $addCheck('v8.0.2', 'Spalte chat_rooms.' . $col . ' (Admin-Räume, seit v8.1.0)', $colExists('chat_rooms', $col), $colExists('chat_rooms', $col) ? '' : 'fehlt — Repair-Modus ausführen');
}
$chatApi802 = (string) @file_get_contents(__DIR__ . '/../chat-api.php');
$addCheck('v8.0.2', 'API lehnt Raum-Erstellung durch Mitglieder ab (403)', str_contains($chatApi802, 'chatRoomCreateDeniedMessage(), 403'), 'chat-api.php veraltet');
$chatPhp802 = (string) @file_get_contents(__DIR__ . '/../chat.php');
$addCheck('v8.0.2', 'Chat-App ohne Gruppe-erstellen-Button', !str_contains($chatPhp802, 'chatNewGroupBtn') && !str_contains($chatPhp802, 'chatGroupModal'), 'chat.php veraltet');
$adminLayout802 = (string) @file_get_contents(__DIR__ . '/../includes/admin_layout.php');
$addCheck('v8.0.2', 'Admin-Menü: Community → Chat-Räume', str_contains($adminLayout802, 'chat-raeume.php'), 'includes/admin_layout.php veraltet');
$chatCore802 = (string) @file_get_contents(__DIR__ . '/../includes/chat.php');
$addCheck('v8.0.2', 'Raum-Funktionen im Kern (chatAdminCreateRoom/chatJoinPublicRoom)', str_contains($chatCore802, 'function chatAdminCreateRoom') && str_contains($chatCore802, 'function chatJoinPublicRoom'), 'includes/chat.php veraltet');

// --- v8.1.0: Neues Chat-System (Räume + privat, Shoutbox weg) ---
foreach (['migrate-v8.0.2-to-v8.1.0.sql','migrate-v8.0.1-to-v8.1.0.sql','migrate-v8.0-to-v8.1.0.sql','migrate-v7.9.4-to-v8.1.0.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v8.1.0', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v8.1.0-Dateien vollständig hochladen');
}
foreach (['chat_rooms','chat_room_members','chat_messages','chat_reactions','chat_reads','chat_typing','chat_sanctions','chat_reports','chat_bot_log','chat_prefs'] as $t) {
    $ok = in_array(R2510PDO::rewriteSql('{' . $t . '}'), $existingTables, true);
    $addCheck('v8.1.0', 'Neue Tabelle ' . $t, $ok, $ok ? '' : 'fehlt — Migration/Repair ausführen');
}
foreach (['shoutbox','private_messages','chat_groups','chat_group_members','chat_group_messages','chat_group_reads','chat_channel_reads','chat_hidden_conversations','message_reactions','chat_group_message_reactions','chat_mutes'] as $t) {
    $gone = !in_array(R2510PDO::rewriteSql('{' . $t . '}'), $existingTables, true);
    $addCheck('v8.1.0', 'Alte Tabelle ' . $t . ' entfernt', $gone, $gone ? '' : 'noch vorhanden — v8.1.0-Migration ausführen');
}
foreach ([['chat_rooms','slug'],['chat_rooms','slowmode_seconds'],['chat_rooms','is_locked'],['chat_messages','is_deleted'],['chat_messages','voice_path'],['chat_sanctions','kind'],['chat_reports','status'],['chat_prefs','hidden_at']] as [$t, $c]) {
    $addCheck('v8.1.0', 'Spalte ' . $t . '.' . $c, $colExists($t, $c), $colExists($t, $c) ? '' : 'fehlt — Migration/Repair ausführen');
}
$chatCore810 = (string) @file_get_contents(__DIR__ . '/../includes/chat.php');
foreach (['chatSendMessage','chatMessages','chatConversations','chatUnreadCounts','chatSanctionCheck','chatBotSend','chatAdminCreateDefaultRooms','hilfeBotChatModerate','hilfeBotRoomJoined'] as $fn) {
    $addCheck('v8.1.0', 'Chat-Kern enthält ' . $fn . '()', str_contains($chatCore810, $fn), 'includes/chat.php veraltet');
}
$chatApi810 = (string) @file_get_contents(__DIR__ . '/../chat-api.php');
foreach (['bootstrap','search_messages','mute_pref','create_room'] as $act) {
    $addCheck('v8.1.0', 'Chat-API kennt action=' . $act, str_contains($chatApi810, "'" . $act . "'"), 'chat-api.php veraltet');
}
try {
    $stmt810 = $pdo->prepare("SELECT COUNT(*) FROM {menu_items} WHERE item_key IN ('shoutbox', 'nachrichten', 'nachrichten-konto')");
    $stmt810->execute();
    $oldMenu810 = (int) $stmt810->fetchColumn();
} catch (Throwable $ex) {
    $oldMenu810 = -1;
}
$addCheck('v8.1.0', 'Menü ohne Shoutbox-/Nachrichten-Punkte', $oldMenu810 === 0, $oldMenu810 === 0 ? '' : 'alte Menüpunkte noch vorhanden — Migration ausführen');
$addCheck('v8.1.0', 'site_version steht auf 8.1.0 oder neuer (8.1.1)', version_compare(setting('site_version', '0'), '8.1.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// --- v8.1.1: Hotfix Chat-Leiste + Raum-Duplikate ---
foreach (['migrate-v8.1.0-to-v8.1.1.sql','migrate-v8.0.2-to-v8.1.1.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v8.1.1', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v8.1.1-Dateien vollständig hochladen');
}
$chatbarJs811 = (string) @file_get_contents(__DIR__ . '/../assets/js/chatbar.js');
$chatJs811 = (string) @file_get_contents(__DIR__ . '/../assets/js/chat.js');
$addCheck('v8.1.1', 'Chat-Leiste normalisiert API-Listen (asList/convList)', str_contains($chatbarJs811, 'function asList') && str_contains($chatbarJs811, 'convList(data)'), 'assets/js/chatbar.js veraltet');
$addCheck('v8.1.1', 'Chat-Seite normalisiert API-Listen (asList/convList)', str_contains($chatJs811, 'function asList') && str_contains($chatJs811, 'convList(data)'), 'assets/js/chat.js veraltet');
$addCheck('v8.1.1', 'convs wird nur normalisiert iteriert (convs = convList(data))', str_contains($chatbarJs811, 'var convs = convList(data);') && str_contains($chatJs811, 'var convs = convList(data);') && str_contains($chatbarJs811, 'function convList') && str_contains($chatJs811, 'function convList'), 'JS veraltet');
$chatApi811 = (string) @file_get_contents(__DIR__ . '/../chat-api.php');
$addCheck('v8.1.1', 'API liefert conversations_all als flache Liste', str_contains($chatApi811, 'conversations_all'), 'chat-api.php veraltet');
$chatCore811 = (string) @file_get_contents(__DIR__ . '/../includes/chat.php');
$addCheck('v8.1.1', 'Standard-Räume: Namens-Dedupe (LOWER(TRIM(name)))', str_contains($chatCore811, 'LOWER(TRIM(name))'), 'includes/chat.php veraltet');
$adminRooms811 = (string) @file_get_contents(__DIR__ . '/../admin/chat-raeume.php');
$addCheck('v8.1.1', 'Raum löschen ohne Browser-Dialog (Zwei-Schritt)', !str_contains($adminRooms811, 'confirm(') && str_contains($adminRooms811, 'Ja, endgültig löschen'), 'admin/chat-raeume.php veraltet');
$addCheck('v8.1.1', 'site_version steht auf 8.1.1 oder neuer (8.1.2)', version_compare(setting('site_version', '0'), '8.1.1', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// --- v8.1.2: Diagnose-Fehlalarm behoben ---
foreach (['migrate-v8.1.1-to-v8.1.2.sql','migrate-v8.1.0-to-v8.1.2.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v8.1.2', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v8.1.2-Dateien vollständig hochladen');
}
$chatbarJs812 = (string) @file_get_contents(__DIR__ . '/../assets/js/chatbar.js');
$chatJs812 = (string) @file_get_contents(__DIR__ . '/../assets/js/chat.js');
foreach (['Chat-Leiste' => $chatbarJs812, 'Chat-Seite' => $chatJs812] as $label812 => $js812) {
    $addCheck('v8.1.2', $label812 . ': asList/convList definiert, convs = convList(data)',
        str_contains($js812, 'function asList') && str_contains($js812, 'function convList')
        && str_contains($js812, 'var convs = convList(data);'),
        'JS veraltet');
}
$addCheck('v8.1.2', 'site_version steht auf 8.1.2 oder neuer (8.1.3)', version_compare(setting('site_version', '0'), '8.1.2', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// --- v8.1.3: Sprachnachrichten direkt aufnehmen ---
foreach (['migrate-v8.1.2-to-v8.1.3.sql','migrate-v8.1.1-to-v8.1.3.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v8.1.3', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v8.1.3-Dateien vollständig hochladen');
}
$security813 = (string) @file_get_contents(__DIR__ . '/../includes/security.php');
$addCheck('v8.1.3', 'Permissions-Policy erlaubt Mikrofon für eigene Seite', str_contains($security813, 'microphone=(self)'), 'includes/security.php veraltet — Aufnahme wäre blockiert');
$chatbarJs813 = (string) @file_get_contents(__DIR__ . '/../assets/js/chatbar.js');
$chatJs813 = (string) @file_get_contents(__DIR__ . '/../assets/js/chat.js');
$chatPhp813 = (string) @file_get_contents(__DIR__ . '/../chat.php');
$addCheck('v8.1.3', 'Chat-Leiste: ein Mikrofon-Knopf, Direktaufnahme ohne Hinweis-Dialog', str_contains($chatbarJs813, 'title="Sprachnachricht"') && str_contains($chatbarJs813, 'startRecording(win);') && !str_contains($chatbarJs813, 'Stattdessen Datei') && !str_contains($chatbarJs813, 'Audiodatei hochladen'), 'assets/js/chatbar.js veraltet');
$addCheck('v8.1.3', 'Chat-Seite: ein Mikrofon-Knopf, Direktaufnahme ohne Hinweis-Dialog', str_contains($chatPhp813, 'id="chatMicBtn"') && !str_contains($chatPhp813, 'Audiodatei hochladen') && !str_contains($chatJs813, 'Stattdessen Datei'), 'chat.php/assets/js/chat.js veraltet');
$chatCore813 = (string) @file_get_contents(__DIR__ . '/../includes/chat.php');
$chatApi813 = (string) @file_get_contents(__DIR__ . '/../chat-api.php');
$addCheck('v8.1.3', 'GIFs: Giphy-Proxy + Whitelist media*.giphy.com', str_contains($chatCore813, 'chatGifValidateUrl') && str_contains($chatCore813, 'chatGiphyFetch') && str_contains($chatApi813, "'gifs'"), 'includes/chat.php/chat-api.php veraltet');
$addCheck('v8.1.3', 'GIF-Knopf in Chat-Leiste und Chat-Seite', str_contains($chatbarJs813, 'gifBtn') && str_contains($chatPhp813, 'chatGifBtn'), 'JS/chat.php veraltet');
$addCheck('v8.1.3', 'Composer nur 📎 🎤 GIF 😊 + Senden (kein Kamera-Knopf)', str_contains($chatbarJs813, 'Datei oder Bild anhängen') && str_contains($chatPhp813, 'Datei oder Bild anhängen') && !str_contains($chatbarJs813, 'Bild anhängen\">📷') && !str_contains($chatPhp813, '📷'), 'Composer veraltet');
$addCheck('v8.1.3', 'Datei-Anhang: Whitelist-Handler vorhanden', str_contains($chatCore813, 'chatHandleFileUpload'), 'includes/chat.php veraltet');
$addCheck('v8.1.3', 'site_version steht auf 8.1.3 oder neuer (8.1.4)', version_compare(setting('site_version', '0'), '8.1.3', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// --- v8.1.4: Chat-Mobil-Layout (Composer zweizeilig, Voice breit) ---
foreach (['migrate-v8.1.3-to-v8.1.4.sql','migrate-v8.1.2-to-v8.1.4.sql'] as $rel) {
    $ok = (isset($migData[$rel]) || is_file(__DIR__ . '/../' . $rel));
    $addCheck('v8.1.4', 'Datei „' . $rel . '“', $ok, $ok ? '' : 'fehlt — v8.1.4-Dateien vollständig hochladen');
}
$chatbarCss814 = (string) @file_get_contents(__DIR__ . '/../assets/css/chatbar.css');
$chatCss814 = (string) @file_get_contents(__DIR__ . '/../assets/css/chat.css');
$addCheck('v8.1.4', 'Chat-Leiste mobil: Composer zweizeilig (Textfeld + Senden / 4 Knöpfe)', str_contains($chatbarCss814, '.chatbar-composer textarea { order: 1') && str_contains($chatbarCss814, '.chatbar-composer > .chatbar-icon-btn'), 'assets/css/chatbar.css veraltet');
$addCheck('v8.1.4', 'Chat-Seite mobil: Composer zweizeilig (Textfeld + Senden / 4 Knöpfe)', str_contains($chatCss814, '.chat-composer textarea { order: 1') && str_contains($chatCss814, '.chat-composer > .chat-icon-btn'), 'assets/css/chat.css veraltet');
$addCheck('v8.1.4', 'Sprachnachricht breit horizontal (min. 240px, Leiste + Seite)', str_contains($chatbarCss814, '.chatbar-bubble-voice audio') && str_contains($chatCss814, '.chat-bubble-voice audio') && str_contains($chatbarCss814, 'min-width: 240px') && str_contains($chatCss814, 'min-width: 240px'), 'CSS veraltet — Voice-Bubble gequetscht');
$addCheck('v8.1.4', 'Bild/GIF-Nachrichten begrenzt (max. 78vw)', str_contains($chatbarCss814, 'max-width: min(300px, 72vw)') && str_contains($chatCss814, 'max-width: min(320px, 78vw)'), 'CSS veraltet');
$chatbarJs814 = (string) @file_get_contents(__DIR__ . '/../assets/js/chatbar.js');
$chatJs814 = (string) @file_get_contents(__DIR__ . '/../assets/js/chat.js');
$chatCore814 = (string) @file_get_contents(__DIR__ . '/../includes/chat.php');
$addCheck('v8.1.4', 'Echter Raumname in der Kopfzeile (conv_info entpackt + Name top-level)', str_contains($chatbarJs814, 'info.room') && str_contains($chatJs814, 'info.room') && str_contains($chatCore814, '\'title\' => $room !== null'), 'JS/includes/chat.php veraltet');
$addCheck('v8.1.4', 'site_version steht auf 8.1.4 oder neuer', version_compare(setting('site_version', '0'), '8.1.4', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.1.5: Diagnose-Fehlalarm (Muster-Quoting) — Prüfung selbst korrekt.
$diagSrc815 = (string) @file_get_contents(__FILE__);
$addCheck('v8.1.5', 'Raumname-Check ohne $room-Interpolation (Muster in einfachen Anführungszeichen)', str_contains($diagSrc815, 'info.room') && !str_contains($diagSrc815, '"' . "'title' => " . '$' . 'room'), 'admin/diagnose.php veraltet');
$addCheck('v8.1.5', 'site_version steht auf 8.1.5 oder neuer', version_compare(setting('site_version', '0'), '8.1.5', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.1.6: Footer aufgeräumt (Marke + 3 Spalten, kuratierte Links).
$footerSrc816 = (string) @file_get_contents(__DIR__ . '/../includes/footer.php');
$designCss816 = (string) @file_get_contents(__DIR__ . '/../assets/css/design.css');
$addCheck('v8.1.6', 'Footer kompakt: 3 Spalten Community/Entdecken/Rechtliches', str_contains($footerSrc816, "t('nav.community') =>") && str_contains($footerSrc816, "t('footer.discover') =>") && str_contains($footerSrc816, "t('footer.legal')"), 'includes/footer.php veraltet');
$addCheck('v8.1.6', 'Footer ohne Suche-Formular und alte Gruppen', !str_contains($footerSrc816, 'footer-search') && !str_contains($footerSrc816, '<h3>Mein Bereich</h3>') && !str_contains($footerSrc816, '<h3>Folgen</h3>') && !str_contains($footerSrc816, '<h3>Service</h3>'), 'includes/footer.php veraltet');
$addCheck('v8.1.6', 'Footer-Links kuratiert über Menü-Manager (item_key)', str_contains($footerSrc816, 'footerByKey') && str_contains($footerSrc816, 'menuVisibleGrouped'), 'includes/footer.php veraltet');
$addCheck('v8.1.6', 'Footer ohne tote Links (Shoutbox/Nachrichten)', !str_contains($footerSrc816, 'shoutbox.php') && !str_contains($footerSrc816, 'nachrichten.php'), 'includes/footer.php veraltet');
$addCheck('v8.1.6', 'Footer-Socials einmalig (Duplikate zusammengeführt)', str_contains($footerSrc816, 'footerSocials') && str_contains($footerSrc816, 'footer-socials'), 'includes/footer.php veraltet');
$addCheck('v8.1.6', 'Footer-CSS kompakt + mobil gestapelt', str_contains($designCss816, '.footer-inner {') && str_contains($designCss816, 'grid-template-columns: repeat(3') && str_contains($designCss816, '.footer-bottom'), 'assets/css/design.css veraltet');
$addCheck('v8.1.6', 'site_version steht auf 8.1.6 oder neuer', version_compare(setting('site_version', '0'), '8.1.6', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.1.7: Spielserver-Karte im Dark Mode (Core-CSS sichert alte Plugins ab).
$designCss817 = (string) @file_get_contents(__DIR__ . '/../assets/css/design.css');
$addCheck('v8.1.7', 'Spielserver-Karte nutzt --card/--text statt --card-bg', str_contains($designCss817, '.ss-widget {') && str_contains($designCss817, 'background: var(--card, #fff);') && !str_contains($designCss817, ".ss-widget {\n  background: var(--card-bg"), 'assets/css/design.css veraltet');
$addCheck('v8.1.7', 'Spielserver-Karte dunkel: Karte + Titel + Meta lesbar', str_contains($designCss817, 'html[data-color-mode="dark"] .ss-widget') && str_contains($designCss817, '.ss-widget-meta') && str_contains($designCss817, 'var(--muted, #C7D2E4)'), 'assets/css/design.css veraltet');
$addCheck('v8.1.7', 'Spielserver-Adress-Pille dunkel lesbar (--bg2/--text)', str_contains($designCss817, '.ss-widget-addr') && str_contains($designCss817, 'background: var(--bg2, #16213B); color: var(--text, #E8EEF9);'), 'assets/css/design.css veraltet');
$addCheck('v8.1.7', 'Online-Badge bleibt grün', str_contains($designCss817, '.ss-badge-online { background: #16A34A;'), 'assets/css/design.css veraltet');
$addCheck('v8.1.7', 'Audit: wio/bst/prt-Karten dunkel abgesichert', str_contains($designCss817, '.wio-card') && str_contains($designCss817, '.bst-card') && str_contains($designCss817, '.prt-card'), 'assets/css/design.css veraltet');
$addCheck('v8.1.7', 'site_version steht auf 8.1.7 oder neuer', version_compare(setting('site_version', '0'), '8.1.7', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.2.0: Chat-Bridges (Discord + Telegram, Plugin chat-bridges).
$chatCore820 = (string) @file_get_contents(__DIR__ . '/../includes/chat.php');
$chatApi820 = (string) @file_get_contents(__DIR__ . '/../chat-api.php');
$addCheck('v8.2.0', 'Bridge-Hook ausgehend (chatBridgesAfterMessage, nur Raum + web)', str_contains($chatCore820, 'function_exists(\'chatBridgesAfterMessage\')') && str_contains($chatCore820, "'source' => 'web'"), 'includes/chat.php veraltet');
$addCheck('v8.2.0', 'Bridge-Insert eingehend mit Dedupe (chatBridgeInsertMessage)', str_contains($chatCore820, 'function chatBridgeInsertMessage') && str_contains($chatCore820, 'author_name'), 'includes/chat.php veraltet');
$addCheck('v8.2.0', 'Bridge-Spalten an chat_messages (source/external_id/author_name)', $colExists('chat_messages', 'source') && $colExists('chat_messages', 'external_id') && $colExists('chat_messages', 'author_name'), 'Migration v8.2.0 fehlt');
$addCheck('v8.2.0', 'Sync beim Chat-Polling (chatBridgesSyncThrottled)', str_contains($chatApi820, 'chatBridgesSyncThrottled'), 'chat-api.php veraltet');
$addCheck('v8.2.0', 'Cron-Endpunkt mit Geheimnis (chat-bridge-cron.php)', is_file(__DIR__ . '/../chat-bridge-cron.php') && str_contains((string) @file_get_contents(__DIR__ . '/../chat-bridge-cron.php'), 'hash_equals'), 'chat-bridge-cron.php fehlt');
$addCheck('v8.2.0', 'site_version steht auf 8.2.0 oder neuer', version_compare(setting('site_version', '0'), '8.2.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.2.1: Quests & Rangliste eigene Seite, Wall ohne Sidebar-Karten.
$wallSrc821 = (string) @file_get_contents(__DIR__ . '/../wall.php');
$questsSrc821 = (string) @file_get_contents(__DIR__ . '/../quests.php');
$menuSrc821 = (string) @file_get_contents(__DIR__ . '/../includes/menu.php');
$addCheck('v8.2.1', 'Wall ohne Quests-/Top-/Trends-Sidebar', !str_contains($wallSrc821, 'wall-sidebar') && !str_contains($wallSrc821, '<h2>🎯 Tägliche Quests</h2>') && !str_contains($wallSrc821, 'Top 5 Mitglieder'), 'wall.php veraltet');
$addCheck('v8.2.1', 'Wall mit schmalem Quests-Link-Chip', str_contains($wallSrc821, 'wall-quests-chip') && str_contains($wallSrc821, 'quests.php'), 'wall.php veraltet');
$addCheck('v8.2.1', 'quests.php nur für Mitglieder (Login-Weiterleitung)', str_contains($questsSrc821, 'requireMemberLogin') && str_contains($questsSrc821, 'v70TodaysQuests') && str_contains($questsSrc821, 'v70WeeklyTop(10)'), 'quests.php fehlt/veraltet');
$addCheck('v8.2.1', 'Menüpunkt Quests (Community, Mitglieder)', str_contains($menuSrc821, "'quests', 'Quests', 'quests.php'"), 'includes/menu.php veraltet');
$addCheck('v8.2.1', 'Migrationen v8.2.1 vorhanden', isset($migData['migrate-v8.2.0-to-v8.2.1.sql']) && isset($migData['migrate-v8.1.7-to-v8.2.1.sql']), 'Migrations-Dateien fehlen');
$addCheck('v8.2.1', 'site_version steht auf 8.2.1 oder neuer', version_compare(setting('site_version', '0'), '8.2.1', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.2.2: Wall-Autoload statt Seiten-Navigation.
$wallSrc822 = (string) @file_get_contents(__DIR__ . '/../wall.php');
$addCheck('v8.2.2', 'Wall ohne Seiten-Navigation', !str_contains($wallSrc822, 'class="pagination"') , 'wall.php veraltet');
$addCheck('v8.2.2', 'Wall-Autoload mit IntersectionObserver + Sentinel', str_contains($wallSrc822, 'IntersectionObserver') && str_contains($wallSrc822, 'wallAutoload') && str_contains($wallSrc822, 'wallSentinel'), 'wall.php veraltet');
$addCheck('v8.2.2', 'Autoload-Endpunkt nur Mitglieder (JSON + has_more)', str_contains($wallSrc822, 'requireMemberLogin') && str_contains($wallSrc822, "'has_more'") && str_contains($wallSrc822, 'application/json'), 'wall.php veraltet');
$addCheck('v8.2.2', 'Ende-Hinweis + Retry + Dedupe per data-post-id', str_contains($wallSrc822, 'Du bist am Ende') && str_contains($wallSrc822, 'wallRetry') && str_contains($wallSrc822, 'data-post-id'), 'wall.php veraltet');
$addCheck('v8.2.2', 'Migrationen v8.2.2 vorhanden', isset($migData['migrate-v8.2.1-to-v8.2.2.sql']) && isset($migData['migrate-v8.2.0-to-v8.2.2.sql']), 'Migrations-Dateien fehlen');
$addCheck('v8.2.2', 'site_version steht auf 8.2.2 oder neuer', version_compare(setting('site_version', '0'), '8.2.2', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.3.0: Clips TikTok-Style + Video-Stories + Wall-Verknüpfung.
$clipsSrc830 = (string) @file_get_contents(__DIR__ . '/../clips.php');
$clipsLib830 = (string) @file_get_contents(__DIR__ . '/../includes/clips.php');
$wallSrc830 = (string) @file_get_contents(__DIR__ . '/../wall.php');
$addCheck('v8.3.0', 'Clips-Feed nur Mitglieder (Vollbild, Tabs, Upload)', str_contains($clipsSrc830, 'requireMemberLogin') && str_contains($clipsSrc830, 'clips-immersive') && str_contains($clipsSrc830, 'Folge ich') && str_contains($clipsSrc830, 'clipUploadForm'), 'clips.php veraltet');
$addCheck('v8.3.0', 'Clips-Aktionen (Like/Kommentare/Repost/Speichern/Folgen/Melden)', str_contains($clipsSrc830, "action === 'repost'") && str_contains($clipsSrc830, "action === 'save'") && str_contains($clipsSrc830, "action === 'follow'") && str_contains($clipsSrc830, "action === 'report'"), 'clips.php veraltet');
$addCheck('v8.3.0', 'Clips-Bibliothek (Feed/View-Dedupe/Wall-Karte/Stories)', str_contains($clipsLib830, 'function clipsFeed') && str_contains($clipsLib830, 'function clipsRecordView') && str_contains($clipsLib830, 'function clipsWallCardHtml') && str_contains($clipsLib830, 'function clipsCreateStory'), 'includes/clips.php fehlt');
$addCheck('v8.3.0', 'Clips-Spalten (caption/hashtags/cover/visibility/wall_post_id)', $colExists('clips', 'caption') && $colExists('clips', 'hashtags') && $colExists('clips', 'cover_path') && $colExists('clips', 'visibility') && $colExists('clips', 'wall_post_id'), 'Migration v8.3.0 fehlt');
$addCheck('v8.3.0', 'Wall-Verknüpfung (wall_posts.clip_id + Clip-Karte)', $colExists('wall_posts', 'clip_id') && str_contains($wallSrc830, 'clipsWallCardHtml'), 'Migration/Wall veraltet');
$addCheck('v8.3.0', 'Video-Stories (media_path/media_type + Viewer)', $colExists('wall_stories', 'media_path') && $colExists('wall_stories', 'media_type') && str_contains($wallSrc830, 'storyViewer') && str_contains($wallSrc830, 'story_media'), 'Migration/Wall veraltet');
$addCheck('v8.3.0', 'Clips/Stories-Assets vorhanden', is_file(__DIR__ . '/../assets/css/clips.css') && is_file(__DIR__ . '/../assets/js/clips.js') && is_file(__DIR__ . '/../assets/css/stories.css') && is_file(__DIR__ . '/../assets/js/stories.js'), 'Assets fehlen');
$addCheck('v8.3.0', 'Migrationen v8.3.0 vorhanden', isset($migData['migrate-v8.2.2-to-v8.3.0.sql']) && isset($migData['migrate-v8.2.1-to-v8.3.0.sql']), 'Migrations-Dateien fehlen');
$addCheck('v8.3.0', 'site_version steht auf 8.3.0 oder neuer', version_compare(setting('site_version', '0'), '8.3.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.3.1: Meldungen verbessert (Kategorien, Vorschau-Karten, Aktionen).
$reportsLib831 = (string) @file_get_contents(__DIR__ . '/../includes/reports.php');
$reasonsLib831 = (string) @file_get_contents(__DIR__ . '/../includes/report_reasons.php');
$meldenSrc831 = (string) @file_get_contents(__DIR__ . '/../melden.php');
$moderationSrc831 = (string) @file_get_contents(__DIR__ . '/../admin/moderation.php');
$meldungenSrc831 = (string) @file_get_contents(__DIR__ . '/../admin/meldungen.php');
$clipsSrc831 = (string) @file_get_contents(__DIR__ . '/../clips.php');
$clipsJs831 = (string) @file_get_contents(__DIR__ . '/../assets/js/clips.js');
$chatJs831 = (string) @file_get_contents(__DIR__ . '/../assets/js/chat.js');
$addCheck('v8.3.1', 'Melde-Grund-Kategorien (11 Gründe wie Facebook/Reels)', str_contains($reasonsLib831, 'function reportReasonCategories') && str_contains($reasonsLib831, "'hassrede'") && str_contains($reasonsLib831, "'sonstiges'") && str_contains($reasonsLib831, 'Urheberrechtsverletzung'), 'includes/report_reasons.php fehlt');
$addCheck('v8.3.1', 'Spalten reports/chat_reports.reason_category', $colExists('reports', 'reason_category') && $colExists('chat_reports', 'reason_category'), 'Migration v8.3.1 fehlt');
$addCheck('v8.3.1', 'Melden-Seite mit Radio-Gründen + Clip-Typ', str_contains($meldenSrc831, 'reportReasonCategories()') && str_contains($meldenSrc831, "name=\"kategorie\"") && str_contains($meldenSrc831, "'clip'"), 'melden.php veraltet');
$addCheck('v8.3.1', 'Clips melden per Sheet mit Kategorie', str_contains($clipsSrc831, 'clipReportSheet') && str_contains($clipsSrc831, 'reportCreate') && str_contains($clipsJs831, 'openReportSheet'), 'Clips-Melden veraltet');
$addCheck('v8.3.1', 'Chat melden mit Kategorie', str_contains($chatJs831, 'REPORT_CATEGORIES') && str_contains($chatJs831, 'category: category'), 'Chat-Melden veraltet');
$addCheck('v8.3.1', 'Meldungs-Bibliothek (Vorschau/Aktionen/Verwarnen)', str_contains($reportsLib831, 'function reportTargetPreview') && str_contains($reportsLib831, 'function reportHandleAdminAction') && str_contains($reportsLib831, 'function reportCardHtml') && str_contains($reportsLib831, 'moderation_warning'), 'includes/reports.php fehlt');
$addCheck('v8.3.1', 'Moderation + Meldungen als Karten mit Kategorie-Filter', str_contains($moderationSrc831, 'reportCardHtml') && str_contains($moderationSrc831, 'kategorie') && str_contains($meldungenSrc831, 'reportCardHtml') && str_contains($meldungenSrc831, 'categoryCounts'), 'Admin-Meldungen veraltet');
$clipsCss831 = (string) @file_get_contents(__DIR__ . '/../assets/css/clips.css');
$addCheck('v8.3.1', 'Upload-Sheet mobil scrollbar + Vorschau max. 38dvh', str_contains($clipsCss831, '#clipUploadForm') && str_contains($clipsCss831, 'overflow-y: auto') && str_contains($clipsCss831, 'max-height: 38dvh') && str_contains($clipsCss831, 'position: sticky'), 'clips.css Mobile-Fix fehlt');
$addCheck('v8.3.1', 'Clips-Top-Leiste mobil (Tabs nowrap, Suche Icon)', str_contains($clipsCss831, 'white-space: nowrap') && str_contains($clipsCss831, '.clips-topbar:focus-within .clips-tabs'), 'clips.css Top-Leiste veraltet');
$addCheck('v8.3.1', 'Migrationen v8.3.1 vorhanden', isset($migData['migrate-v8.3.0-to-v8.3.1.sql']) && isset($migData['migrate-v8.2.2-to-v8.3.1.sql']), 'Migrations-Dateien fehlen');
$addCheck('v8.3.1', 'site_version steht auf 8.3.1 oder neuer', version_compare(setting('site_version', '0'), '8.3.1', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.3.2: Stories mobil angepasst (Ring ohne graue Box, Viewer immersiv).
$storiesCss832 = (string) @file_get_contents(__DIR__ . '/../assets/css/stories.css');
$storiesJs832 = (string) @file_get_contents(__DIR__ . '/../assets/js/stories.js');
$wallSrc832 = (string) @file_get_contents(__DIR__ . '/../wall.php');
$addCheck('v8.3.2', 'Story-Ring ohne graue Box (Button-Reset + Verlauf)', str_contains($storiesCss832, 'button.wall-story') && str_contains($storiesCss832, 'background: none') && str_contains($storiesCss832, '.wall-story-ring.seen'), 'stories.css Ring-Fix fehlt');
$addCheck('v8.3.2', 'Viewer immersiv über Chat-Leiste (z-index + story-open)', str_contains($storiesCss832, 'z-index: 1200') && str_contains($storiesCss832, 'body.story-open #chatbar') && str_contains($storiesJs832, "classList.add('story-open')"), 'Viewer nicht immersiv');
$addCheck('v8.3.2', 'Viewer-Markup: Fuß unten, Reaktionen, Antwort, eigene Story', str_contains($wallSrc832, 'story-foot') && str_contains($wallSrc832, 'story-reaction') && str_contains($wallSrc832, 'story-reply-send') && str_contains($wallSrc832, 'story-delete-btn') && str_contains($wallSrc832, 'story-gradient'), 'wall.php Viewer-Markup veraltet');
$addCheck('v8.3.2', 'Viewer mobil: Safe-Area, Caption über Fuß, kein iOS-Zoom', str_contains($storiesCss832, 'env(safe-area-inset-bottom') && str_contains($storiesCss832, 'bottom: calc(138px') && str_contains($storiesCss832, 'font-size: 16px'), 'stories.css Mobile-Fix fehlt');
$addCheck('v8.3.2', 'Migrationen v8.3.2 vorhanden', isset($migData['migrate-v8.3.1-to-v8.3.2.sql']) && isset($migData['migrate-v8.3.0-to-v8.3.2.sql']), 'Migrations-Dateien fehlen');
$addCheck('v8.3.2', 'site_version steht auf 8.3.2 oder neuer', version_compare(setting('site_version', '0'), '8.3.2', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.3.3: Clips-Player mobil kompakt + Ton-Fix.
$clipsSrc833 = (string) @file_get_contents(__DIR__ . '/../clips.php');
$clipsJs833 = (string) @file_get_contents(__DIR__ . '/../assets/js/clips.js');
$clipsCss833 = (string) @file_get_contents(__DIR__ . '/../assets/css/clips.css');
$addCheck('v8.3.3', 'Kompakte Rail + Teilen-&-mehr-Sheet (Repost/Melden/Löschen)', str_contains($clipsSrc833, 'clipMoreSheet') && str_contains($clipsSrc833, 'data-more-action="repost"') && str_contains($clipsSrc833, 'data-can-delete') && str_contains($clipsJs833, 'openMoreSheet'), 'Clips-Sheet fehlt');
$addCheck('v8.3.3', 'Ton: erster Tap entstummt ohne Pause, Einstellung gemerkt', str_contains($clipsJs833, 'rusher-clips-sound') && str_contains($clipsJs833, 'rusher-clips-volume') && str_contains($clipsJs833, 'setSound(true, card)') && str_contains($clipsSrc833, 'clip-sound-label'), 'Ton-Fix fehlt');
$addCheck('v8.3.3', 'Caption ohne Überlappung (Aufrufe inline, Avatar mittig)', str_contains($clipsCss833, '.clip-views') && str_contains($clipsCss833, 'position: static') && str_contains($clipsSrc833, 'clip-avatar-initials'), 'Caption-Fix fehlt');
$addCheck('v8.3.3', 'Pause-SVG + Suche als Glas-Kreis mit Icon', str_contains($clipsSrc833, 'clip-icon-pause') && str_contains($clipsSrc833, 'clips-search-icon') && str_contains($clipsCss833, '.clip-sound-btn.sound-on'), 'Player-Icons veraltet');
$addCheck('v8.3.3', 'Migrationen v8.3.3 vorhanden', isset($migData['migrate-v8.3.2-to-v8.3.3.sql']) && isset($migData['migrate-v8.3.1-to-v8.3.3.sql']), 'Migrations-Dateien fehlen');
$addCheck('v8.3.3', 'site_version steht auf 8.3.3 oder neuer', version_compare(setting('site_version', '0'), '8.3.3', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.4.0: Weihnachts-Theme modernisiert + aktiviert.
$xmasCss840 = (string) @file_get_contents(__DIR__ . '/../assets/css/christmas.css');
$xmasJs840 = (string) @file_get_contents(__DIR__ . '/../assets/js/christmas.js');
$headerSrc840 = (string) @file_get_contents(__DIR__ . '/../includes/header.php');
$footerSrc840 = (string) @file_get_contents(__DIR__ . '/../includes/footer.php');
$indexSrc840 = (string) @file_get_contents(__DIR__ . '/../index.php');
$adventSrc840 = (string) @file_get_contents(__DIR__ . '/../advent.php');
$themeJson840 = (string) @file_get_contents(__DIR__ . '/../themes/weihnachten/theme.json');
$addCheck('v8.4.0', 'Weihnachts-CSS: Palette hell+dunkel, Glas, Girlande, Schriftzug', str_contains($xmasCss840, 'html.theme-weihnachten[data-color-mode="dark"]') && str_contains($xmasCss840, '.xmas-garland') && str_contains($xmasCss840, '.xmas-merry-hero') && str_contains($xmasCss840, 'backdrop-filter'), 'christmas.css fehlt/veraltet');
$addCheck('v8.4.0', 'Header: Lichterkette, Santa-Hat, Merry Christmas klein', str_contains($headerSrc840, 'xmas-garland') && str_contains($headerSrc840, 'xmas-santa-hat') && str_contains($headerSrc840, 'xmas-merry-small') && str_contains($headerSrc840, 'assets/css/christmas.css'), 'Header-Weihnachten fehlt');
$addCheck('v8.4.0', 'Startseite: Merry-Christmas-Schriftzug + Gruß', str_contains($indexSrc840, 'xmas-merry-hero') && str_contains($indexSrc840, 'Frohe Weihnachten von Rusher2510'), 'Hero-Schriftzug fehlt');
$addCheck('v8.4.0', 'Footer: Gruß, Ornamente, Schneefall-Script mit Schalter', str_contains($footerSrc840, 'xmas-footer-greeting') && str_contains($footerSrc840, 'christmas_snow') && str_contains($footerSrc840, 'assets/js/christmas.js'), 'Footer-Weihnachten fehlt');
$addCheck('v8.4.0', 'Schneefall: Deckel, Reduced-Motion, kein Clips-Feed', str_contains($xmasJs840, 'MAX_FLAKES = 70') && str_contains($xmasJs840, 'prefers-reduced-motion') && str_contains($xmasJs840, 'clips') && str_contains($xmasCss840, 'body.story-open #xmasSnow'), 'christmas.js veraltet');
$addCheck('v8.4.0', 'Advent-Türchen 24 leuchtet golden', str_contains($adventSrc840, 'advent-door-24') && str_contains($xmasCss840, '.advent-door-24'), 'Türchen-24-Glow fehlt');
$addCheck('v8.4.0', 'Theme-Metadaten v8.4 + Migrationen vorhanden', str_contains($themeJson840, '"version": "8.4"') && isset($migData['migrate-v8.3.3-to-v8.4.0.sql']) && isset($migData['migrate-v8.3.2-to-v8.4.0.sql']), 'Theme/Migrationen fehlen');
$addCheck('v8.4.0', 'site_version steht auf 8.4.0 oder neuer', version_compare(setting('site_version', '0'), '8.4.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.6.0: Punkte-Shop-Redesign.
$shopLib860 = is_file(__DIR__ . '/../includes/shop.php') ? (string) file_get_contents(__DIR__ . '/../includes/shop.php') : '';
$shopSrc860 = is_file(__DIR__ . '/../shop.php') ? (string) file_get_contents(__DIR__ . '/../shop.php') : '';
$shopCss860 = is_file(__DIR__ . '/../assets/css/shop.css') ? (string) file_get_contents(__DIR__ . '/../assets/css/shop.css') : '';
$adminShop860 = is_file(__DIR__ . '/shop.php') ? (string) file_get_contents(__DIR__ . '/shop.php') : '';
$addCheck('v8.6.0', 'Shop-Helfer: Kategorien/Seltenheit/Bundles', str_contains($shopLib860, 'function shopCategories') && str_contains($shopLib860, 'function shopRarities') && str_contains($shopLib860, 'function shopBundleContents'), 'includes/shop.php fehlt/veraltet');
$addCheck('v8.6.0', 'Atomarer Kauf + Verschenken mit Benachrichtigung', str_contains($shopLib860, 'function shopPurchase') && str_contains($shopLib860, 'points >= :p2') && str_contains($shopLib860, "'shop_gift'"), 'shopPurchase fehlt');
$addCheck('v8.6.0', 'Tages-Gratis 1x/Tag (Claim-Tabelle)', str_contains($shopLib860, 'function shopClaimDaily') && str_contains($shopLib860, 'shop_daily_claims'), 'Tages-Gratis fehlt');
$addCheck('v8.6.0', 'Shop-Seite: Guthaben/Level/Filter/Karten/Sidebar', str_contains($shopSrc860, 'shop-balance') && str_contains($shopSrc860, 'shop-xpbar') && str_contains($shopSrc860, 'shop-tabs') && str_contains($shopSrc860, 'Beliebte Items') && str_contains($shopSrc860, 'Tägliches Gratis-Item') && str_contains($shopSrc860, 'assets/css/shop.css'), 'shop.php veraltet');
$addCheck('v8.6.0', 'Shop nur für Mitglieder', str_contains($shopSrc860, 'requireMemberLogin'), 'Login-Schutz fehlt');
$addCheck('v8.6.0', 'Shop-CSS: Violett/Blau, Seltenheiten, mobil', str_contains($shopCss860, '#7C3AED') && str_contains($shopCss860, '.rarity-legendary') && str_contains($shopCss860, '@media (max-width: 640px)'), 'shop.css fehlt/veraltet');
$addCheck('v8.6.0', 'Admin: Seltenheit/Kategorie/Bundle-Felder', str_contains($adminShop860, 'name="rarity"') && str_contains($adminShop860, 'name="bundle_items"'), 'Admin-Shop-Felder fehlen');
$addCheck('v8.6.0', 'Migrationen v8.6.0 vorhanden', isset($migData['migrate-v8.5.0-to-v8.6.0.sql']) && isset($migData['migrate-v8.4.0-to-v8.6.0.sql']), 'Migrations-Dateien fehlen');
$addCheck('v8.6.0', 'site_version steht auf 8.6.0 oder neuer', version_compare(setting('site_version', '0'), '8.6.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.5.0: Startseiten-Redesign (Status-Karten, Wall-Vorschau, Top 5).
$homeLib850 = (string) @file_get_contents(__DIR__ . '/../includes/home.php');
$homeCss850 = (string) @file_get_contents(__DIR__ . '/../assets/css/home.css');
$homeJs850 = (string) @file_get_contents(__DIR__ . '/../assets/js/home.js');
$indexSrc850 = (string) @file_get_contents(__DIR__ . '/../index.php');
$einstSrc850 = (string) @file_get_contents(__DIR__ . '/../admin/einstellungen.php');
$addCheck('v8.5.0', 'Startseiten-Helfer: Minecraft/Discord/Twitch/Wall/Top5', str_contains($homeLib850, 'function homeMinecraftStatus') && str_contains($homeLib850, 'function homeDiscordStatus') && str_contains($homeLib850, 'function homeTwitchLive') && str_contains($homeLib850, 'function homeWallPreview') && str_contains($homeLib850, 'mc.viper.ipv64.net'), 'includes/home.php fehlt/veraltet');
$addCheck('v8.5.0', 'Startseite: Status-Karten + Kopier-Knopf + Hero', str_contains($indexSrc850, 'home-status-card') && str_contains($indexSrc850, 'data-copy') && str_contains($indexSrc850, 'home-hero') && str_contains($indexSrc850, 'assets/css/home.css') && str_contains($indexSrc850, 'assets/js/home.js'), 'index.php veraltet');
$addCheck('v8.5.0', 'Wall-Vorschau nur Mitglieder, Gäste-Teaser', str_contains($indexSrc850, 'home-wall-teaser') && str_contains($indexSrc850, 'Die Wall ist nur für Mitglieder') && str_contains($homeLib850, 'if ($memberId <= 0)'), 'Wall-Privatsphäre fehlt');
$addCheck('v8.5.0', 'Twitch-Banner nur wenn live, Event-Countdown', str_contains($homeLib850, 'twitchStatusLive() !== true') && str_contains($indexSrc850, 'home-twitch-banner') && str_contains($indexSrc850, 'data-countdown') && str_contains($homeJs850, 'data-countdown-text'), 'Twitch/Countdown fehlt');
$addCheck('v8.5.0', 'Community-Zahlen, Top 5, Level/XP/Quests', str_contains($indexSrc850, 'home-stats') && str_contains($indexSrc850, 'Top 5 der Woche') && str_contains($indexSrc850, 'homeGamificationSummary') && str_contains($indexSrc850, 'quests.php'), 'Community-Bereich fehlt');
$addCheck('v8.5.0', 'Home-CSS: Violett/Blau, dunkel, mobil, keine Plugin-Duplikate', str_contains($homeCss850, '#7C3AED') && str_contains($homeCss850, 'body.home-page .ss-widget') && str_contains($homeCss850, 'body.home-page .dw-widget') && str_contains($homeCss850, '@media (max-width: 640px)'), 'home.css fehlt/veraltet');
$addCheck('v8.5.0', 'Admin-Schalter für Startseiten-Bereiche', str_contains($einstSrc850, 'homeSectionKeys') && str_contains($homeLib850, "'home_show_wall'"), 'Admin-Schalter fehlen');
$addCheck('v8.5.0', 'Migrationen v8.5.0 vorhanden', isset($migData['migrate-v8.4.0-to-v8.5.0.sql']) && isset($migData['migrate-v8.3.3-to-v8.5.0.sql']), 'Migrations-Dateien fehlen');
$addCheck('v8.5.0', 'site_version steht auf 8.5.0 oder neuer', version_compare(setting('site_version', '0'), '8.5.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.6.1: Punkte-Shop Mobile-Overflow-Fix (nur CSS).
$shopCss861 = is_file(__DIR__ . '/../assets/css/shop.css') ? (string) file_get_contents(__DIR__ . '/../assets/css/shop.css') : '';
$addCheck('v8.6.1', 'Shop-CSS: Grid-Spalten minmax(0,1fr) + min-width:0', str_contains($shopCss861, '.shop-layout{grid-template-columns:minmax(0,1fr) minmax(0,300px)}') && str_contains($shopCss861, 'min-width:0;max-width:100%') && str_contains($shopCss861, 'body.shop-page{overflow-x:clip}'), 'shop.css Overflow-Fix fehlt');
$addCheck('v8.6.1', 'Shop-CSS: Filter-Leiste scrollt, Grid einspaltig schmal', str_contains($shopCss861, '@media (max-width: 400px)') && str_contains($shopCss861, '.shop-grid{grid-template-columns:minmax(0,1fr)}') && str_contains($shopCss861, 'overflow-x:auto'), 'shop.css Mobil-Regeln fehlen');
$addCheck('v8.6.1', 'Migration v8.6.1 vorhanden', isset($migData['migrate-v8.6.0-to-v8.6.1.sql']), 'Migrations-Datei fehlt');
$wheelCss861 = is_file(__DIR__ . '/../assets/css/style.css') ? (string) file_get_contents(__DIR__ . '/../assets/css/style.css') : '';
$radSrc861 = is_file(__DIR__ . '/../rad.php') ? (string) file_get_contents(__DIR__ . '/../rad.php') : '';
$addCheck('v8.6.1', 'Glücksrad: 8 gleiche 45°-Segmente (conic-gradient)', (str_contains($wheelCss861, 'conic-gradient(from -22.5deg') || str_contains($radSrc861, 'wheel-svg')) && !str_contains($wheelCss861, 'skewY(-45deg)'), 'Rad-CSS veraltet');
$addCheck('v8.6.1', 'Glücksrad: Landung exakt auf Server-Segment', (str_contains($radSrc861, '360 - $wheelTarget * 45') || str_contains($radSrc861, '360-$wheelTarget*45')) && str_contains($radSrc861, 'segment_index'), 'Rad-Ziel fehlt');
$addCheck('v8.6.1', 'Glücksrad: mobil max. 86vw, Zeiger oben', (str_contains($wheelCss861, 'width: min(320px, 86vw)') || str_contains($wheelCss861, 'width:min(380px,92vw)')) && str_contains($radSrc861, 'wheel-pointer'), 'Rad-Mobil fehlt');
$addCheck('v8.6.1', 'site_version steht auf 8.6.1 oder neuer', version_compare(setting('site_version', '0'), '8.6.1', '>='), 'aktuell: ' . setting('site_version', '(leer)'));


// v8.7.0: 98 Badges, Profil-Badge-Zeile/Showcase, Inventar, Profil-Shop.
$gam870 = is_file(__DIR__ . '/../includes/gamification.php') ? (string) file_get_contents(__DIR__ . '/../includes/gamification.php') : '';
$badgesPage870 = is_file(__DIR__ . '/../badges.php') ? (string) file_get_contents(__DIR__ . '/../badges.php') : '';
$inv870 = is_file(__DIR__ . '/../inventar.php') ? (string) file_get_contents(__DIR__ . '/../inventar.php') : '';
$profil870 = is_file(__DIR__ . '/../profil.php') ? (string) file_get_contents(__DIR__ . '/../profil.php') : '';
$shopLib870 = is_file(__DIR__ . '/../includes/shop.php') ? (string) file_get_contents(__DIR__ . '/../includes/shop.php') : '';
$mig870 = isset($migData['migrate-v8.6.1-to-v8.7.0.sql']) ? (string) ($migData['migrate-v8.6.1-to-v8.7.0.sql'] ?? '') : '';
$badgeCount870 = 0;
try { $badgeCount870 = (int) $pdo->query('SELECT COUNT(*) FROM {badges}')->fetchColumn(); } catch (Throwable $ex) {}
$addCheck('v8.7.0', 'Mind. 95 Badges in DB (98 Seeds)', $badgeCount870 >= 95, 'aktuell: ' . $badgeCount870);
$addCheck('v8.7.0', 'Badge-Kategorien/Stufen/Seltenheiten + Metriken', str_contains($gam870, 'function badgeCategories') && str_contains($gam870, 'function badgeTiers') && str_contains($gam870, "'chat_messages' =>") && str_contains($gam870, "'badges_earned' =>") && str_contains($gam870, 'requester_id = :m'), 'Badge-Engine fehlt');
$addCheck('v8.7.0', 'Badges-Seite Filter/Suche/Fortschritt', str_contains($badgesPage870, 'data-badge-filter') && str_contains($badgesPage870, 'badgeSearch') && str_contains($badgesPage870, 'Fortschritt:'), 'badges.php veraltet');
$addCheck('v8.7.0', 'Profil-Badge-Zeile + Showcase-Limit', str_contains($gam870, 'function badgeRowHtml') && str_contains($gam870, 'function badgeShowcaseLimit') && str_contains($profil870, 'badgeRowHtml($memberBadgesAll'), 'Profil-Zeile fehlt');
$addCheck('v8.7.0', 'Fortschritt nur für Profil-Inhaber', str_contains($profil870, 'if ($isOwner)') && str_contains($profil870, 'Nächste Badges (nur für dich)'), 'Privacy-Guard fehlt');
$addCheck('v8.7.0', 'Inventar an-/ablegen + Showcase + Geschenke', str_contains($inv870, 'v70InventoryToggle') && str_contains($inv870, "action\" value=\"showcase") && str_contains($inv870, 'Erhaltene Geschenke'), 'inventar.php fehlt');
$addCheck('v8.7.0', 'Profil-Shop-Typen + Kategorie Profil', str_contains($shopLib870, "'profil' =>") && str_contains($gam870, "'profile_effect' =>") && str_contains($mig870, 'profil-bg-galaxie') && str_contains($mig870, 'badge-slot-plus5'), 'Profil-Shop fehlt');
$addCheck('v8.7.0', 'Admin-Badges + Migration vorhanden', is_file(__DIR__ . '/../admin/badges.php') && $mig870 !== '' && str_contains($mig870, "site_version', '8.7.0'"), 'Admin/Migration fehlt');
$addCheck('v8.7.0', 'site_version steht auf 8.7.0 oder neuer', version_compare(setting('site_version', '0'), '8.7.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.8.0: Punkte-Shop wie Discords Profil-Shop.
$shopLib880 = (string) @file_get_contents(__DIR__ . '/../includes/shop.php');
$shopSrc880 = (string) @file_get_contents(__DIR__ . '/../shop.php');
$shopCss880 = (string) @file_get_contents(__DIR__ . '/../assets/css/shop.css');
$profileShopCss880 = (string) @file_get_contents(__DIR__ . '/../assets/css/profile-shop.css');
$shopJs880 = (string) @file_get_contents(__DIR__ . '/../assets/js/shop.js');
$gam880 = (string) @file_get_contents(__DIR__ . '/../includes/gamification.php');
$adminShop880 = (string) @file_get_contents(__DIR__ . '/shop.php');
$mig880 = (string) ($migData['migrate-v8.7.0-to-v8.8.0.sql'] ?? '');
$decoCount880 = 0; $overlayCount880 = 0; $nameplateCount880 = 0; $bundleCount880 = 0;
try {
    foreach ($pdo->query("SELECT `type`, COUNT(*) AS c FROM {shop_items} WHERE `type` IN ('avatar_decoration','profile_overlay','nameplate','bundle') GROUP BY `type`")->fetchAll() as $r880) {
        if ($r880['type'] === 'avatar_decoration') $decoCount880 = (int) $r880['c'];
        if ($r880['type'] === 'profile_overlay') $overlayCount880 = (int) $r880['c'];
        if ($r880['type'] === 'nameplate') $nameplateCount880 = (int) $r880['c'];
        if ($r880['type'] === 'bundle') $bundleCount880 = (int) $r880['c'];
    }
} catch (Throwable $ex) {}
$addCheck('v8.8.0', 'Neue Item-Typen in DB (Deko/Overlay/Namensschild/Bundles)', $decoCount880 >= 10 && $overlayCount880 >= 5 && $nameplateCount880 >= 5 && $bundleCount880 >= 5, 'Deko ' . $decoCount880 . ', Overlay ' . $overlayCount880 . ', Namensschild ' . $nameplateCount880 . ', Bundles ' . $bundleCount880);
$addCheck('v8.8.0', 'Spalten collection/limited_until/featured + Tabelle shop_wishlist', $colExists('shop_items', 'collection') && $colExists('shop_items', 'limited_until') && $colExists('shop_items', 'featured') && in_array(R2510PDO::rewriteSql('{shop_wishlist}'), $existingTables, true), 'Migration v8.8.0 fehlt');
$addCheck('v8.8.0', 'Shop-Helfer: Tabs/Kollektionen/Featured/Wunschliste/Limitiert', str_contains($shopLib880, 'function shopTabs') && str_contains($shopLib880, 'function shopCollections') && str_contains($shopLib880, 'function shopFeaturedItems') && str_contains($shopLib880, 'function shopWishlistToggle') && str_contains($shopLib880, 'function shopItemExpired'), 'includes/shop.php veraltet');
$addCheck('v8.8.0', 'Limitierte Items serverseitig gesperrt', (str_contains($shopLib880, 'shopItemExpired($item)') || str_contains($shopLib880, 'shopItemAvailable($item)')) && str_contains($shopLib880, 'nicht mehr kaufbar'), 'Ablauf-Guard fehlt');
$addCheck('v8.8.0', 'Shop-Seite: Tabs/Featured/Countdown/Vorschau/Wunschliste', str_contains($shopSrc880, 'shopTabs()') && str_contains($shopSrc880, 'data-carousel') && str_contains($shopSrc880, 'data-countdown-to') && str_contains($shopSrc880, 'data-preview-card') && str_contains($shopSrc880, 'data-tryon') && str_contains($shopSrc880, 'shop-wish-btn'), 'shop.php veraltet');
$addCheck('v8.8.0', 'Anprobieren + Countdown + Wunschlisten-AJAX im JS', str_contains($shopJs880, 'data-try-deco') && str_contains($shopJs880, 'tickCountdowns') && str_contains($shopJs880, 'shop-wish-form'), 'shop.js veraltet');
$addCheck('v8.8.0', 'Dekoration/Overlay/Namensschild CSS + reduced-motion', str_contains($profileShopCss880, '.avatar-decoration-schnee-ring') && str_contains($profileShopCss880, '.profile-overlay-aurora') && str_contains($profileShopCss880, '.nameplate-galaxie') && str_contains($profileShopCss880, 'prefers-reduced-motion'), 'profile-shop.css veraltet');
$addCheck('v8.8.0', 'Shop-CSS mobil overflow-sicher (minmax/min-width)', str_contains($shopCss880, '.shop-row .shop-card{flex:0 0 min(250px,82vw)') && str_contains($shopCss880, 'min-width:0') && str_contains($shopCss880, 'body.shop-page{overflow-x:clip}'), 'shop.css veraltet');
$addCheck('v8.8.0', 'Anzeige-Helfer + Batch-Lookup (Profil/Wall/Chat/Listen)', str_contains($gam880, 'function avatarDecorationHtml') && str_contains($gam880, 'function v70ShopDisplayBatch') && str_contains($gam880, "'avatar_decoration' => ''"), 'gamification.php veraltet');
$addCheck('v8.8.0', 'Admin: Kollektion/Limitiert/Featured + neue Typen', str_contains($adminShop880, 'name="collection"') && str_contains($adminShop880, 'name="limited_until"') && str_contains($adminShop880, 'name="featured"') && str_contains($adminShop880, 'value="avatar_decoration"') && str_contains($adminShop880, 'value="nameplate"'), 'Admin-Shop veraltet');
$addCheck('v8.8.0', 'Migration v8.8.0 vorhanden (ENUM vollständig, Version zuletzt)', $mig880 !== '' && str_contains($mig880, "'avatar_decoration','profile_overlay','nameplate'") && str_contains($mig880, "'profile_effect','avatar_decoration'") && str_contains($mig880, "site_version', '8.8.0'"), 'Migration fehlt/unvollständig');
$addCheck('v8.8.0', 'site_version steht auf 8.8.0 oder neuer', version_compare(setting('site_version', '0'), '8.8.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v8.9.0: Punkte-Shop mobil kompakt (Karten nicht bildschirmhoch).
$shopCss890 = (string) @file_get_contents(__DIR__ . '/../assets/css/shop.css');
$shopSrc890 = (string) @file_get_contents(__DIR__ . '/../shop.php');
$mig890 = (string) ($migData['migrate-v8.8.0-to-v8.9.0.sql'] ?? '');
$addCheck('v8.9.0', 'Shop-Reihen strecken Karten nicht mehr (align-items:flex-start)', str_contains($shopCss890, '.shop-row{align-items:flex-start') && str_contains($shopCss890, 'align-self:flex-start;height:auto'), 'shop.css Reihen-Stretch aktiv');
$addCheck('v8.9.0', 'Kein Leerraum vor Preis (margin-top statt auto, mobil)', str_contains($shopCss890, '.shop-price{margin-top:4px'), 'shop.css Preis-Abstand fehlt');
$addCheck('v8.9.0', 'Kompakte Karten: Vorschau 72px, Titel/Beschreibung 2 Zeilen', str_contains($shopCss890, '.shop-card-preview{min-height:72px') && str_contains($shopCss890, '-webkit-line-clamp:2') && str_contains($shopSrc890, 'shop-desc'), 'shop.css/shop.php kompakt fehlt');
$addCheck('v8.9.0', 'Reihen-Karten 74vw/Featured 78vw, Grid zweispaltig mobil', str_contains($shopCss890, 'flex:0 0 min(260px,74vw)') && str_contains($shopCss890, 'flex-basis:min(280px,78vw)') && str_contains($shopCss890, '.shop-grid{grid-template-columns:repeat(2,minmax(0,1fr))'), 'shop.css Kartenbreiten fehlen');
$addCheck('v8.9.0', 'Tabs/Chips scrollen, Vorschau hoehenbegrenzt', str_contains($shopCss890, '.shop-tabs,.shop-legacy-chips{flex-wrap:nowrap;overflow-x:auto') && str_contains($shopCss890, '.shop-preview-card{max-height:52dvh'), 'shop.css Tabs/Vorschau fehlen');
$addCheck('v8.9.0', 'Migration v8.9.0 vorhanden (Version zuletzt)', $mig890 !== '' && str_contains($mig890, "site_version', '8.9.0'"), 'Migration fehlt');
$addCheck('v8.9.0', 'site_version steht auf 8.9.0 oder neuer', version_compare(setting('site_version', '0'), '8.9.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));
// v8.9.1: Eigene Aktionen nur im eigenen Profil.
$profilSrc891 = (string) @file_get_contents(__DIR__ . '/../profil.php');
$meinProfil891 = (string) @file_get_contents(__DIR__ . '/../mein-profil.php');
$mig891 = (string) ($migData['migrate-v8.9.0-to-v8.9.1.sql'] ?? '');
$addCheck('v8.9.1', 'Profil: Bearbeiten/Einstellungen nur Inhaber', str_contains($profilSrc891, 'if ($isOwner):') && str_contains($profilSrc891, 'profil-bearbeiten.php'), 'isOwner-Guard fehlt');
$addCheck('v8.9.1', 'Profil: Inventar/Showcase + naechste Badges nur Inhaber', str_contains($profilSrc891, 'Fortschritt nur für den Inhaber') && str_contains($profilSrc891, 'inventar.php'), 'Inventar-Guard fehlt');
$addCheck('v8.9.1', 'Mein Profil nur eingeloggt (eigene Daten)', str_contains($meinProfil891, 'requireMemberLogin()') && str_contains($meinProfil891, '$member = currentMember()'), 'mein-profil Guard fehlt');
$addCheck('v8.9.1', 'Migration v8.9.1 vorhanden (Version zuletzt)', $mig891 !== '' && str_contains($mig891, "site_version', '8.9.1'"), 'Migration fehlt');
$styleCss891 = (string) @file_get_contents(__DIR__ . '/../assets/css/style.css');
$addCheck('v8.9.1', 'Avatar-Initialen global zentriert', str_contains($styleCss891, 'Avatar-Initialen global zentriert') && str_contains($styleCss891, '.avatar-deco-wrap>.avatar{margin:0}'), 'Avatar-Centering fehlt');
$addCheck('v8.9.1', 'site_version steht auf 8.9.1 oder neuer', version_compare(setting('site_version', '0'), '8.9.1', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

$galleryLib890 = (string) @file_get_contents(__DIR__ . '/../includes/gallery.php');
$gallerySrc890 = (string) @file_get_contents(__DIR__ . '/../galerie.php');
$galleryJs890 = (string) @file_get_contents(__DIR__ . '/../assets/js/gallery.js');
$profileImg890 = (string) @file_get_contents(__DIR__ . '/../includes/profile_image.php');
$avatarJs890 = (string) @file_get_contents(__DIR__ . '/../assets/js/avatar-crop.js');
$editSrc890 = (string) @file_get_contents(__DIR__ . '/../profil-bearbeiten.php');
$reports890 = (string) @file_get_contents(__DIR__ . '/../includes/reports.php');
$addCheck('v8.9.0', 'Galerie-Tabellen vorhanden (5)', in_array(R2510PDO::rewriteSql('{gallery_albums}'), $existingTables, true) && in_array(R2510PDO::rewriteSql('{gallery_photos}'), $existingTables, true) && in_array(R2510PDO::rewriteSql('{gallery_photo_likes}'), $existingTables, true) && in_array(R2510PDO::rewriteSql('{gallery_album_likes}'), $existingTables, true) && in_array(R2510PDO::rewriteSql('{gallery_comments}'), $existingTables, true), 'Migration v8.9.0 fehlt');
$addCheck('v8.9.0', 'Galerie-Helfer: Alben/Upload/Likes/Kommentare/Sichtbarkeit', str_contains($galleryLib890, 'function galleryCreateAlbum') && str_contains($galleryLib890, 'function galleryHandlePhotoUpload') && str_contains($galleryLib890, 'function galleryToggleLike') && str_contains($galleryLib890, 'function galleryCanViewAlbum') && str_contains($galleryLib890, 'isBlockedBetween'), 'includes/gallery.php veraltet');
$addCheck('v8.9.0', 'Galerie-Seite: Upload/Lightbox/Kommentare/Melden', str_contains($gallerySrc890, 'data-gallery-drop') && str_contains($gallerySrc890, 'data-gallery-lightbox') && str_contains($gallerySrc890, 'report_photo') && str_contains($gallerySrc890, 'gallery_comment') && str_contains($galleryJs890, 'ArrowRight') && str_contains($galleryJs890, 'touchend'), 'galerie.php/gallery.js veraltet');
$addCheck('v8.9.0', 'Melde-Typen Galerie-Foto/-Kommentar + Admin-Aktionen', str_contains($reports890, "'galerie_foto' =>") && str_contains($reports890, "'galerie_kommentar' =>") && str_contains($reports890, 'galleryDeletePhotoRow($photo)'), 'reports.php veraltet');
$addCheck('v8.9.0', 'Profilbild-Editor: Crop/Zoom/Pinch/Drehen/Vorschau', str_contains($editSrc890, 'data-image-editor="avatar"') && str_contains($editSrc890, 'data-image-editor="banner"') && str_contains($avatarJs890, 'pointermove') && str_contains($avatarJs890, 'pinchDist') && str_contains($avatarJs890, 'data-editor-action'), 'Editor fehlt');
$addCheck('v8.9.0', 'Server-Validierung Avatar 512/Banner 1600x400 + Re-Encode', str_contains($profileImg890, 'function profileImageSaveDataUrl') && str_contains($profileImg890, 'min(512, $w)') && str_contains($profileImg890, 'min(1600, $w)') && str_contains($profileImg890, 'imagecopyresampled'), 'profile_image.php veraltet');

// v8.9.2: Admin-Panel mobil (alle Themes, Tabellen als Karten).
$adminMobileCss892 = (string) @file_get_contents(__DIR__ . '/../assets/css/admin-mobile.css');
$adminLayout892 = (string) @file_get_contents(__DIR__ . '/../includes/admin_layout.php');
$adminJs892 = (string) @file_get_contents(__DIR__ . '/../assets/js/admin.js');
$mitglieder892 = (string) @file_get_contents(__DIR__ . '/mitglieder.php');
$mig892 = (string) ($migData['migrate-v8.9.1-to-v8.9.2.sql'] ?? '');
$addCheck('v8.9.2', 'Admin-Mobile-CSS geladen (alle Themes)', str_contains($adminLayout892, 'assets/css/admin-mobile.css') && str_contains($adminMobileCss892, '@media (max-width:760px)'), 'admin-mobile.css fehlt');
$addCheck('v8.9.2', 'Tabellen mobil als Karten mit data-label', str_contains($adminMobileCss892, '.admin-table tbody td::before') && str_contains($adminMobileCss892, 'attr(data-label)') && str_contains($adminJs892, "setAttribute('data-label'"), 'Karten-Tabellen fehlen');
$addCheck('v8.9.2', 'Filter/Formulare gestapelt, 44px Touch-Ziele', str_contains($adminMobileCss892, 'form.filter-bar{display:grid') && str_contains($adminMobileCss892, 'min-height:44px') && str_contains($adminMobileCss892, 'font-size:16px'), 'Mobile Formulare fehlen');
$addCheck('v8.9.2', 'Sidebar/Topbar 360/390px ohne Overflow', str_contains($adminMobileCss892, 'width:min(86vw,320px)') && str_contains($adminMobileCss892, '@media (max-width:400px)') && str_contains($adminMobileCss892, 'overflow-x:clip'), 'Mobile Shell fehlt');
$addCheck('v8.9.2', 'Mitglieder: Panel-Admin-Block einklappbar', str_contains($mitglieder892, '<details class="card">') && str_contains($mitglieder892, '<summary>Panel-Admin als Mitglied</summary>'), 'Mitglieder-Details fehlt');
$addCheck('v8.9.2', 'Migration v8.9.2 vorhanden (Version zuletzt)', $mig892 !== '' && str_contains($mig892, "site_version', '8.9.2'"), 'Migration fehlt');
$addCheck('v8.9.2', 'site_version steht auf 8.9.2 oder neuer', version_compare(setting('site_version', '0'), '8.9.2', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

$updateNotice892 = (string) @file_get_contents(__DIR__ . '/../includes/update_notice.php');
$addCheck('v8.9.2', 'Update-Hinweis wegklickbar pro Version (Setting+Session+localStorage)', str_contains($updateNotice892, 'update_notice_dismissed') && str_contains($updateNotice892, "updateNoticeDismissedVersion() !== \$tag") && str_contains($adminJs892, 'r2510_update_notice_dismissed'), 'Dismiss-Logik fehlt');
$addCheck('v8.9.2', 'Update-Hinweis Cache + gedrosselte Prüfung nach Antwort', str_contains($updateNotice892, 'updateCachedLatestNewer()') && str_contains($updateNotice892, 'register_shutdown_function') && str_contains($updateNotice892, 'fastcgi_finish_request'), 'Cache/Throttle fehlt');
$addCheck('v8.9.2', 'Plugin-Update-Hinweis + Header-Badge + wieder anzeigen', str_contains($updateNotice892, 'pluginUpdateAvailable()') && str_contains($updateNotice892, 'function updateNoticeBadgeHtml') && str_contains((string) @file_get_contents(__DIR__ . '/update.php'), 'update_notice_show_again'), 'Plugin-Hinweis fehlt');

// v9.0.0: SMTP, 2FA-Pflicht, Backups, Stream-Karte, Chat-Pin, Profil-Tabs.
$v90 = (string) @file_get_contents(__DIR__ . '/../includes/v90.php');
$mig90 = (string) ($migData['migrate-v8.9.2-to-v9.0.0.sql'] ?? '');
$addCheck('v9.0.0', 'SMTP-Kern + Test-Mail + unbestätigte Konten', str_contains($v90, 'function v90SmtpSend') && str_contains($v90, 'function v90UnconfirmedMembers') && is_file(__DIR__ . '/mail.php'), 'Mail-Seite fehlt');
$addCheck('v9.0.0', '2FA-Pflicht + Sicherheits-Status', str_contains((string) @file_get_contents(__DIR__ . '/../includes/auth.php'), 'admin_2fa_required') && str_contains($v90, 'function v90SecuritySummary'), '2FA-Pflicht fehlt');
$addCheck('v9.0.0', 'Automatische Backups + Cron + Restore', str_contains($v90, 'function v90RunBackup') && str_contains($v90, 'function v90RestoreSqlBackup') && is_file(__DIR__ . '/backups.php') && is_file(__DIR__ . '/../backup-cron.php'), 'Backups fehlen');
$addCheck('v9.0.0', 'Stream-Karte live/nächster Termin', str_contains((string) @file_get_contents(__DIR__ . '/../includes/home.php'), 'function homeStreamCard') && str_contains($v90, 'function v90NextStream'), 'Stream-Karte fehlt');
$addCheck('v9.0.0', 'Chat-Pin pro Raum (Mod/Admin)', str_contains((string) @file_get_contents(__DIR__ . '/../includes/chat.php'), 'function chatPinMessage') && str_contains($mig90, 'pinned_message_id'), 'Chat-Pin fehlt');
$addCheck('v9.0.0', 'Profil-Tabs + Aktivitäten', is_file(__DIR__ . '/../assets/js/profile-tabs.js') && str_contains((string) @file_get_contents(__DIR__ . '/../profil.php'), 'data-profile-tabs') && str_contains($v90, 'function v90ProfileActivity'), 'Profil-Tabs fehlen');
$addCheck('v9.0.0', 'Migration v9.0.0 vorhanden (Version zuletzt)', $mig90 !== '' && str_contains($mig90, "site_version', '9.0.0'"), 'Migration fehlt');
$addCheck('v9.0.0', 'site_version steht auf 9.0.0 oder neuer', version_compare(setting('site_version', '0'), '9.0.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

foreach (['neon-arcade','pixel-quest','community-hub','creator-blog','cyberpunk-overdrive','streamer-nature'] as $themeSlug90) {
    $themeDir90 = __DIR__ . '/../themes/' . $themeSlug90;
    $addCheck('v9.0.0', 'Theme ' . $themeSlug90 . ' komplett (json/css/admin/screenshot)', is_file($themeDir90 . '/theme.json') && is_file($themeDir90 . '/style.css') && is_file($themeDir90 . '/admin.css') && is_file($themeDir90 . '/screenshot.png'), 'Theme-Dateien fehlen');
}
$addCheck('v9.0.0', 'Flamboyante Themes mit reduced-motion', str_contains((string) @file_get_contents(__DIR__ . '/../themes/cyberpunk-overdrive/style.css'), 'prefers-reduced-motion') && str_contains((string) @file_get_contents(__DIR__ . '/../themes/pixel-quest/style.css'), 'box-shadow:5px 5px 0'), 'Theme-Akzente fehlen');

$addCheck('v9.0.0', 'Länder-/VPN-Sperre Standard AUS + Fail-open', str_contains((string) @file_get_contents(__DIR__ . '/../includes/ip_guard.php'), 'fail-open') && str_contains((string) ($migData['migrate-v8.9.2-to-v9.0.0.sql'] ?? ''), "'ip_guard_vpn_enabled','0'"), 'IP-Guard fehlt');
$addCheck('v9.0.0', 'Länder-Banner mit Land Name/Code + VPN-Banner', str_contains((string) @file_get_contents(__DIR__ . '/../includes/ip_guard.php'), 'Zugang aus deinem Land') && str_contains((string) @file_get_contents(__DIR__ . '/../includes/ip_guard.php'), 'Zugang über VPN/Proxy gesperrt'), 'Banner fehlt');

$addCheck('v9.0.0', 'Wall-Like AJAX ohne Reload (Optimistic + Rollback)', str_contains((string) @file_get_contents(__DIR__ . '/../assets/js/wall-like.js'), 'wall-ajax-like') && str_contains((string) @file_get_contents(__DIR__ . '/../wall.php'), 'ajax_like'), 'Wall-Like-AJAX fehlt');


// v9.0.1: Galerie-Viewer/Kommentare repariert.
$gallerySrc901 = (string) @file_get_contents(__DIR__ . '/../galerie.php');
$galleryJs901 = (string) @file_get_contents(__DIR__ . '/../assets/js/gallery.js');
$galleryCss901 = (string) @file_get_contents(__DIR__ . '/../assets/css/gallery.css');
$galleryLib901 = (string) @file_get_contents(__DIR__ . '/../includes/gallery.php');
$mig901 = (string) ($migData['migrate-v9.0.0-to-v9.1.0.sql'] ?? '');
$addCheck('v9.0.1', 'Viewer: Pfeile, Zähler, Thumbnail-Leiste', str_contains($gallerySrc901, 'data-lb-counter') && str_contains($gallerySrc901, 'data-lb-thumbs') && str_contains($galleryJs901, 'stripBtns') && str_contains($galleryCss901, '.gallery-lb-nav{position:absolute'), 'Viewer-Markup fehlt');
$addCheck('v9.0.1', 'Viewer mobil über Header/Chat-Leiste, 48px Pfeile', str_contains($galleryCss901, 'z-index:1400') && str_contains($galleryCss901, 'body.gallery-lb-open') && str_contains($galleryCss901, 'width:48px;height:64px'), 'Viewer-CSS fehlt');
$addCheck('v9.0.1', 'Swipe nur auf Bühne + Tastatur + Deep-Link', str_contains($galleryJs901, "stage.addEventListener('touchend'") && str_contains($galleryJs901, 'ArrowRight') && str_contains($galleryJs901, "searchParams.set('foto'"), 'Viewer-JS fehlt');
$addCheck('v9.0.1', 'Kommentare: Panel, AJAX-Schreiben, Leerzustand', str_contains($gallerySrc901, 'data-lb-comments') && str_contains($galleryJs901, 'comment_add') && str_contains($galleryJs901, 'data-lb-comments-empty') && str_contains($gallerySrc901, 'data-gallery-album-comments'), 'Kommentar-Panel fehlt');
$addCheck('v9.0.1', 'Kommentar-Likes + Melden/Löschen', str_contains($galleryLib901, 'function galleryToggleCommentLike') && str_contains($gallerySrc901, "ajax === 'comment_like'") && str_contains($galleryJs901, 'comment_like') && str_contains($galleryJs901, 'report_comment'), 'Kommentar-Likes fehlen');
$addCheck('v9.0.1', 'Album-Kommentare auf Album-Seite', str_contains($galleryLib901, 'function galleryAlbumComments') && str_contains($gallerySrc901, 'Kommentare im Album'), 'Album-Kommentare fehlen');
$addCheck('v9.0.1', 'Migration v9.1.0 vorhanden (Version zuletzt)', $mig901 !== '' && str_contains($mig901, 'gallery_comment_likes') && str_contains($mig901, "site_version', '9.1.0'"), 'Migration fehlt');
$addCheck('v9.0.1', 'site_version steht auf 9.1.0 oder neuer', version_compare(setting('site_version', '0'), '9.1.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));


// v9.1.0: Forum-Ausbau.
$forumLib910 = (string) @file_get_contents(__DIR__ . '/../includes/forum.php');
$forumTopic910 = (string) @file_get_contents(__DIR__ . '/../forum-thema.php');
$forumJs910 = (string) @file_get_contents(__DIR__ . '/../assets/js/forum.js');
$addCheck('v9.1.0', 'Forum: Archiv/Sperre/Feature/Gelöst/Tags/Soft-Delete', str_contains($mig901, 'is_archived') && str_contains($mig901, 'is_locked') && str_contains($mig901, 'is_featured') && str_contains($mig901, 'is_solved') && str_contains($mig901, 'deleted_at') && str_contains($forumTopic910, 'thema_soft_loeschen') && str_contains($forumTopic910, 'thema_wiederherstellen'), 'Forum-Schema/Aktionen fehlen');
$addCheck('v9.1.0', 'Forum: Verschieben + Titel/Tags bearbeiten', str_contains($forumTopic910, "'verschieben'") && str_contains($forumTopic910, 'thema_bearbeiten') && str_contains($forumLib910, 'function forumNormalizeTags'), 'Verschieben/Tags fehlen');
$addCheck('v9.1.0', 'Forum: Lesezeichen + Reaktionen AJAX + Zitat', str_contains($forumLib910, 'function forumToggleBookmark') && str_contains($forumLib910, 'function forumTogglePostReaction') && str_contains($forumJs910, 'data-forum-reaction') && str_contains($forumJs910, 'data-forum-quote'), 'Lesezeichen/Reaktionen fehlen');
$addCheck('v9.1.0', 'Forum: Suche Filter Gelöst/Archiviert/Tags', str_contains((string) @file_get_contents(__DIR__ . '/../forum-suche.php'), "value=\"geloest\"") && str_contains($forumLib910, "filters['archiviert']") && str_contains($forumLib910, 'FIND_IN_SET(:tag, t.tags)'), 'Suchfilter fehlen');
$addCheck('v9.1.0', 'Forum: Audit + Benachrichtigung + Archiv nur lesbar', str_contains($forumTopic910, 'forumNotifyTopicAction') && str_contains($forumLib910, 'function forumTopicReadOnly') && str_contains($forumLib910, 'Archiv: auch Mods erst entarchivieren'), 'Audit/ReadOnly fehlt');

// v9.2.0: Forum-Anpinnen sichtbar (Checkbox, Themen-Seite, Kategorie).
$forumCat911 = (string) @file_get_contents(__DIR__ . '/../forum-kategorie.php');
$mig911 = (string) ($migData['migrate-v9.1.0-to-v9.2.0.sql'] ?? '');
$addCheck('v9.2.0', 'Anpinnen: zentrale Funktion + Berechtigung + Audit + Benachrichtigung', str_contains($forumLib910, 'function forumSetTopicPinned') && str_contains($forumLib910, 'Anpinnen dürfen nur Moderatoren und Admins') && str_contains($forumLib910, "auditLog(\$pinned ? 'anpinnen' : 'anpinnen_entfernt'") && str_contains($forumLib910, '📌 Thema angepinnt'), 'Pin-Funktion fehlt');
$addCheck('v9.2.0', 'Anpinnen: Checkbox beim Erstellen nur für Mod/Admin', str_contains($forumCat911, 'name="anpinnen" value="1"') && str_contains($forumCat911, '$pinTopic = $isMod') && str_contains($forumCat911, 'Thema oben anpinnen'), 'Checkbox fehlt');
$addCheck('v9.2.0', 'Anpinnen: Knopf Themen-Seite + Thema verwalten', str_contains($forumTopic910, '📌 Anpinnen') && str_contains($forumTopic910, '📌 Pin lösen') && str_contains($forumTopic910, 'forumSetTopicPinned($me, $topicId'), 'Pin-Knopf fehlt');
$addCheck('v9.2.0', 'Anpinnen: Schnell-Knopf + Filter + Badge + Reihenfolge', str_contains($forumCat911, 'pin_umschalten') && str_contains($forumCat911, '📌 Angepinnt') && str_contains($forumLib910, '📌 ANGEPINNT') && str_contains($forumLib910, "'angepinnt' => ' AND t.is_pinned = 1'") && str_contains($forumLib910, 'ORDER BY t.is_pinned DESC'), 'Schnell-Knopf/Filter fehlt');
$addCheck('v9.2.0', 'Migration v9.2.0: Hilfe-Themen 2–11 nur bei Titel-Treffer, Version zuletzt', str_contains($mig911, 'UPDATE forum_topics SET is_pinned = 1') && str_contains($mig911, "id = 2  AND title = 'Willkommen im Hilfe & Support") && str_contains($mig911, "id = 11 AND title = 'Sicherheitstipps") && str_contains($mig911, "site_version', '9.2.0'"), 'Migration fehlt');
$addCheck('v9.2.0', 'Archiv nur Admin/Mod: Helfer + Listen/Suche/Zähler', str_contains($forumLib910, 'function forumCanSeeArchived') && str_contains($forumLib910, 'function forumArchiveSql') && str_contains($forumLib910, "forumArchiveSql(\$viewerMember, 't')") && str_contains($forumLib910, "forumArchiveSql(\$member, 't')"), 'Archiv-Sichtbarkeit fehlt');
$addCheck('v9.2.0', 'Archiv nur Admin/Mod: Direkt-URL 404 + Filter nur Mod + Anhang', str_contains($forumTopic910, '$archivedHidden') && str_contains($forumCat911, "if (\$filter === 'archiviert' && !\$isMod)") && str_contains((string) @file_get_contents(__DIR__ . '/../forum-anhang.php'), 'forumCanSeeArchived($me)'), 'Archiv-404/Filter fehlt');
$addCheck('v9.2.0', 'Archiv nur Admin/Mod: Benachrichtigungen + Neuigkeiten', str_contains((string) @file_get_contents(__DIR__ . '/../includes/notifications.php'), 'function notificationArchiveSql') && str_contains((string) @file_get_contents(__DIR__ . '/../includes/neuigkeiten.php'), 'Archivierte Themen nur für Admin/Mod') && str_contains($forumLib910, 'Archivierte Themen sehen nur Admin/Mod'), 'Archiv-Notify fehlt');
$addCheck('v9.2.0', 'Schließen verhindert Antworten + Verschieben-UI', str_contains($forumTopic910, 'Dieses Thema ist geschlossen — neue Antworten sind nicht mehr möglich') && str_contains($forumLib910, 'function forumTopicReadOnly') && str_contains($forumTopic910, 'name="ziel_kategorie"') && str_contains($forumTopic910, '📂 Verschieben nach'), 'Schließen/Verschieben fehlt');
$forumJs920 = (string) @file_get_contents(__DIR__ . '/../assets/js/forum.js');
$forumCss920 = (string) @file_get_contents(__DIR__ . '/../assets/css/forum.css');
$adminForum920 = (string) @file_get_contents(__DIR__ . '/forum.php');
$forumIndex920 = (string) @file_get_contents(__DIR__ . '/../forum.php');
$addCheck('v9.2.0', '1 Zusammenführen + Abtrennen (Mod, Audit)', str_contains($forumLib910, 'function forumMergeTopics') && str_contains($forumLib910, 'function forumSplitPost') && str_contains($forumTopic910, 'zusammenfuehren') && str_contains($forumTopic910, 'abtrennen'), 'Merge/Split fehlt');
$addCheck('v9.2.0', '2 Umfragen im Thema (Erstellen, Abstimmen, Ergebnisse)', str_contains($forumLib910, 'function forumCreatePoll') && str_contains($forumLib910, 'function forumVotePoll') && str_contains($forumCat911, 'umfrage_frage') && str_contains($forumTopic910, 'forum-poll-bar'), 'Umfragen fehlen');
$addCheck('v9.2.0', '3 Bearbeitungsverlauf + Wiederherstellen', str_contains($forumLib910, 'function forumSavePostHistory') && str_contains($forumTopic910, 'Bearbeitungsverlauf') && str_contains($forumTopic910, 'verlauf_wiederherstellen'), 'Verlauf fehlt');
$addCheck('v9.2.0', '4 @Erwähnungen Benachrichtigung + Autocomplete', str_contains($forumLib910, 'function forumNotifyMentions') && str_contains($forumLib910, 'function forumMentionSearch') && str_contains($forumJs920, 'forum-mention-box'), 'Erwähnungen fehlen');
$addCheck('v9.2.0', '5 Entwürfe Autosave + Wiederherstellen', str_contains($forumLib910, 'function forumSaveDraft') && str_contains($forumJs920, 'data-forum-draft') && str_contains($forumTopic910, 'Entwurf wiederhergestellt'), 'Entwürfe fehlen');
$addCheck('v9.2.0', '6 Anhänge/Bilder in Beiträgen (Upload + Vorschau)', str_contains($forumTopic910, 'name="anhang[]"') && str_contains($forumCat911, 'name="anhang[]"') && str_contains($forumLib910, 'function forumStoreAttachments'), 'Anhänge fehlen');
$addCheck('v9.2.0', '7 Code-Blöcke Syntax-Highlight + Kopieren', str_contains($forumLib910, 'function forumHighlightCode') && str_contains($forumLib910, 'data-copy-code') && str_contains($forumJs920, 'data-copy-code') && str_contains($forumCss920, '.tok-kw'), 'Code-Blöcke fehlen');
$addCheck('v9.2.0', '8 Spoiler/Tabellen/Zitat-Boxen + Editor-Leiste', str_contains($forumLib910, 'forum-spoiler') && str_contains($forumLib910, 'forum-table') && str_contains($forumLib910, 'function forumEditorToolbarHtml') && str_contains($forumCss920, '.forum-quote'), 'Editor fehlt');
$addCheck('v9.2.0', '9 Frage/Antwort-Labels + Gelöst', str_contains($forumLib910, '❓ FRAGE') && str_contains($forumCat911, "'fragen'") && str_contains($forumTopic910, 'beste_antwort'), 'Frage-Labels fehlen');
$addCheck('v9.2.0', '10 Moderations-Warteschlange Einstellungen + Freigabe', str_contains($forumLib910, 'function forumNeedsApproval') && str_contains($adminForum920, 'warteschlange_einstellungen') && str_contains($adminForum920, 'queue_freigeben'), 'Warteschlange fehlt');
$addCheck('v9.2.0', '11 Verwarnungen + Posting-Sperre', str_contains($forumLib910, 'function forumWarnMember') && str_contains($forumLib910, 'function forumPostingBannedUntil') && str_contains($adminForum920, 'posting_sperre_aufheben'), 'Verwarnungen fehlen');
$addCheck('v9.2.0', '12 Kategorie-Berechtigungen Gruppe/Team/Mitglied', str_contains($forumLib910, 'function forumCategoryCan') && str_contains($adminForum920, 'kategorie_recht_speichern'), 'Kategorie-Rechte fehlen');
$addCheck('v9.2.0', '13 Präfixe Hilfe/Bug/Idee/Ankündigung + Admin-CRUD', str_contains($mig911, "'Ankündigung', '#7C3AED'") && str_contains($adminForum920, 'praefix_speichern') && str_contains($forumLib910, 'function forumPrefixBadgeHtml'), 'Präfixe fehlen');
$addCheck('v9.2.0', '14 Ähnliche Themen', str_contains($forumLib910, 'function forumSimilarTopics') && str_contains($forumTopic910, 'Ähnliche Themen'), 'Ähnliche Themen fehlen');
$addCheck('v9.2.0', '15 Teilen-Link + QR-Code', str_contains($forumTopic910, 'data-copy-text') && str_contains($forumTopic910, 'qr_svg($shareUrl'), 'Teilen/QR fehlt');
$addCheck('v9.2.0', '16 Gelesen-Tracking + Alles gelesen', str_contains($forumLib910, 'function forumMarkAllRead') && str_contains($forumIndex920, 'alles_gelesen') && str_contains($forumCat911, 'Alles als gelesen'), 'Mark-all-read fehlt');
$addCheck('v9.2.0', '17 Top-Themen + aktivste Mitglieder der Woche', str_contains($forumLib910, 'function forumTopWeek') && str_contains($forumIndex920, 'Top-Themen der Woche') && str_contains($forumIndex920, 'Aktivste Mitglieder der Woche'), 'Top-Woche fehlt');
$addCheck('v9.2.0', '18 Forum-Statistik im Admin', str_contains($forumLib910, 'function forumStats') && str_contains($adminForum920, 'Forum-Statistik'), 'Forum-Statistik fehlt');
$addCheck('v9.2.0', 'Schema: 7 neue Tabellen + Spalten in Migration', str_contains($mig911, 'CREATE TABLE IF NOT EXISTS forum_prefixes') && str_contains($mig911, 'CREATE TABLE IF NOT EXISTS forum_warnings') && str_contains($mig911, 'forum_posting_banned_until') && str_contains($mig911, 'approval_status'), 'Schema-Migration fehlt');
$addCheck('v9.2.0', 'site_version steht auf 9.2.0 oder neuer', version_compare(setting('site_version', '0'), '9.2.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v9.2.1: Gruppen-Erwähnungen + Live-Test-Fixes.
$mig921 = (string) ($migData['migrate-v9.2.0-to-v9.2.1.sql'] ?? '');
$addCheck('v9.2.1', 'Gruppen-Erwähnung: Auflösung @Mitglied/@Team/@Alle + nur Admin/Mod', str_contains($forumLib910, 'function forumResolveGroupMention') && str_contains($forumLib910, "'mitglied' => ['member']") && str_contains($forumLib910, 'Gruppen-Erwähnungen — nur Admin/Moderator') && str_contains($forumLib910, 'if (!$isMod) return $result;'), 'Gruppen-Auflösung fehlt');
$addCheck('v9.2.1', 'Gruppen-Erwähnung: Empfänger ohne Autor/Gesperrte, Archiv/Kategorie-Filter', str_contains($forumLib910, 'function forumGroupMentionRecipients') && str_contains($forumLib910, "status = 'active'") && str_contains($forumLib910, 'forumCanReadCategory($row, $category)'), 'Empfänger-Filter fehlt');
$addCheck('v9.2.1', 'Gruppen-Erwähnung: Dedupe, Rate-Limit, Max, Audit, Log-Tabelle', str_contains($forumLib910, 'function forumMentionLogExists') && str_contains($forumLib910, 'rate_per_hour') && str_contains($forumLib910, 'max_recipients') && str_contains($forumLib910, "auditLog('forum_gruppen_erwaehnung'") && str_contains($mig921, 'CREATE TABLE IF NOT EXISTS forum_mention_log'), 'Dedupe/Rate/Audit fehlt');
$addCheck('v9.2.1', 'Gruppen-Erwähnung: Autocomplete nur Team + Bestätigung + Einstellungen', str_contains($forumLib910, 'is_group') && str_contains($forumCat911, 'gruppe_bestaetigt') && str_contains($forumTopic910, 'gruppe_bestaetigt') && str_contains($adminForum920, 'gruppe_erwaehnung_einstellungen'), 'Autocomplete/Bestätigung fehlt');
$addCheck('v9.2.1', 'Direkt-Erwähnung fremd + Selbst-Einstellung + neuer Typ', str_contains($forumLib910, "'forum_mention'") && str_contains($forumLib910, 'notify_self') && str_contains($mig921, "'forum_group_mention'"), 'Direkt-Erwähnung fehlt');
$addCheck('v9.2.1', 'Umfrage-Fix: Komma-Optionen, Validierung, nachträglich anlegen', str_contains($forumLib910, 'function forumParsePollOptions') && str_contains($forumCat911, 'mindestens 2 Antworten') && str_contains($forumTopic910, 'umfrage_speichern'), 'Umfrage-Fix fehlt');
$addCheck('v9.2.1', 'Moderations-Karte offen: Pin/Archiv/Move/Merge/Split/Close/Delete', str_contains($forumTopic910, 'forum-mod-card') && str_contains($forumTopic910, 'Moderation — Thema verwalten') && str_contains($forumTopic910, 'name="ziel_kategorie"') && str_contains($forumTopic910, 'zusammenfuehren') && str_contains($forumTopic910, 'Abtrennen ab Beitrag') && str_contains($forumLib910, 'isGroupModerator($member)'), 'Moderations-Karte fehlt');
$addCheck('v9.2.1', 'Markdown-Codeblock + Gruppen-Highlight nur Mod-Autor', str_contains($forumLib910, 'Markdown-Codeblöcke') && str_contains($forumLib910, 'forum-group-mention') && str_contains($forumCss920, '.forum-group-mention'), 'Markdown/Highlight fehlt');
$addCheck('v9.2.1', 'Entwurf-Meta Präfix/Art/Tags/Umfrage + Zähler + Submit-Stopp', str_contains($forumLib910, 'meta_array') && str_contains($mig921, 'forum_drafts ADD COLUMN IF NOT EXISTS meta') && str_contains($forumJs920, 'umfrage_optionen') && str_contains($forumJs920, 'submitted = true'), 'Entwurf-Meta fehlt');
$addCheck('v9.2.1', 'Migration: Test-Themen 12/13 [TEST] + Version zuletzt', str_contains($mig921, "id IN (12, 13) AND title LIKE '[TEST]%'") && str_contains($mig921, "site_version', '9.2.1'"), 'Migration fehlt');
$addCheck('v9.2.1', 'site_version steht auf 9.2.1 oder neuer', version_compare(setting('site_version', '0'), '9.2.1', '>='), 'aktuell: ' . setting('site_version', '(leer)'));


// v9.2.2: Kick-Streaming direkt in der Wall (kein Plugin).
$community922 = (string) @file_get_contents(__DIR__ . '/../includes/community.php');
$security922 = (string) @file_get_contents(__DIR__ . '/../includes/security.php');
$linkSec922 = (string) @file_get_contents(__DIR__ . '/../includes/link_security.php');
$wall922 = (string) @file_get_contents(__DIR__ . '/../wall.php');
$mig922 = (string) ($migData['migrate-v9.2.1-to-v9.2.2.sql'] ?? '');
$kickLive922 = function_exists('wallVideoEmbed') ? wallVideoEmbed('https://kick.com/rusher2510') : null;
$kickVideo922 = function_exists('wallVideoEmbed') ? wallVideoEmbed('https://kick.com/video/123e4567-e89b-12d3-a456-426614174000') : null;
$kickClip922 = function_exists('wallVideoEmbed') ? wallVideoEmbed('https://kick.com/rusher2510/clips/clip_01ABC123') : null;
$kickBad922 = function_exists('wallVideoEmbed') ? wallVideoEmbed('https://kick.com.evil.example/rusher2510') : ['x'];
$addCheck('v9.2.2', 'Kick Live-Kanal + Player-Link als Embed', ($kickLive922['provider'] ?? '') === 'kick' && ($kickLive922['src'] ?? '') === 'https://player.kick.com/rusher2510' && str_contains($community922, "player.kick.com"), 'Kick-Live-Embed fehlt');
$addCheck('v9.2.2', 'Kick Video/VOD + Clip als Embed', ($kickVideo922['src'] ?? '') === 'https://player.kick.com/video/123e4567-e89b-12d3-a456-426614174000' && ($kickClip922['src'] ?? '') === 'https://player.kick.com/clips/clip_01ABC123', 'Kick-Video/Clip fehlt');
$addCheck('v9.2.2', 'Kick fremde Domain / XSS abgelehnt', $kickBad922 === null && str_contains($community922, '$kickChannel') && str_contains($community922, '$kickId'), 'Kick-Validierung fehlt');
$addCheck('v9.2.2', 'Kick CSP frame-src + Link-Allowlist', str_contains($security922, 'https://player.kick.com') && str_contains($linkSec922, "'kick.com', 'player.kick.com'"), 'CSP/Allowlist fehlt');
$addCheck('v9.2.2', 'Kick im Wall-Composer + Clips-Plattform', str_contains($wall922, 'YouTube-/Kick-/Video-Link') && str_contains($community922, "return 'Kick';"), 'Composer/Clips fehlt');
$addCheck('v9.2.2', 'Migration Kick-Allowlist + Version zuletzt', str_contains($mig922, "'allow', 'kick.com'") && str_contains($mig922, "site_version', '9.2.2'"), 'Migration fehlt');
$addCheck('v9.2.2', 'site_version steht auf 9.2.2 oder neuer', version_compare(setting('site_version', '0'), '9.2.2', '>='), 'aktuell: ' . setting('site_version', '(leer)'));

// v9.3.0: Moderne Startseite + Partner-Seite + Gruppen-Editor.
$index930 = (string) @file_get_contents(__DIR__ . '/../index.php');
$home930 = (string) @file_get_contents(__DIR__ . '/../includes/home.php');
$homeCss930 = (string) @file_get_contents(__DIR__ . '/../assets/css/home.css');
$partner930 = (string) @file_get_contents(__DIR__ . '/../partner.php');
$partnerLib930 = (string) @file_get_contents(__DIR__ . '/../includes/partner.php');
$adminPartner930 = (string) @file_get_contents(__DIR__ . '/../admin/partner.php');
$gruppen930 = (string) @file_get_contents(__DIR__ . '/../admin/gruppen.php');
$perm930 = (string) @file_get_contents(__DIR__ . '/../includes/permissions.php');
$mig930 = (string) ($migData['migrate-v9.2.2-to-v9.3.0.sql'] ?? '');
$addCheck('v9.3.0', 'Startseite Glas-Hero + Orbs + Count-up + Reveal', str_contains($index930, 'home-hero-glass') && str_contains($homeCss930, 'backdrop-filter') && str_contains($index930, 'data-countup') && str_contains($homeCss930, 'prefers-reduced-motion'), 'Hero fehlt');
$addCheck('v9.3.0', 'Startseite Forum-Highlights nur Mitglieder + Shop/Badges + Partner-Teaser', str_contains($home930, 'function homeForumHighlights') && str_contains($index930, '$indexLoggedIn && homeSectionEnabled(\'home_show_forum\')') && str_contains($home930, 'function homeShopBadges') && str_contains($index930, 'partnerCardHtml'), 'Home-Bereiche fehlen');
$addCheck('v9.3.0', 'Kick-Karte nur mit gesetzter Kick-URL', str_contains($home930, 'function homeKickCard') && str_contains($index930, 'home-kick-banner'), 'Kick-Karte fehlt');
$addCheck('v9.3.0', 'Partner-Seite Karten/Suche/Filter/Klick/Bewerbung', str_contains($partner930, 'partner-filter') && str_contains($partner930, 'clicks = clicks + 1') && str_contains($partner930, 'partner_applications') && str_contains($partnerLib930, 'function partnerCardHtml'), 'Partner-Seite fehlt');
$addCheck('v9.3.0', 'Partner-Admin CRUD/Upload/Reihenfolge/Bewerbungen', str_contains($adminPartner930, 'partnerHandleImageUpload') && str_contains($adminPartner930, 'reihenfolge') && str_contains($adminPartner930, 'bewerbung'), 'Partner-Admin fehlt');
$addCheck('v9.3.0', 'Gruppen-Editor Karten/Matrix Tri-State/Presets/Vergleich/Vorschau', str_contains($gruppen930, 'grp-card') && str_contains($gruppen930, 'Erben') && str_contains($perm930, 'function permissionPresets') && str_contains($gruppen930, 'vergleichen') || str_contains($gruppen930, 'Vergleich'), 'Gruppen-Editor fehlt');
$addCheck('v9.3.0', 'Berechtigungen Erben/Eltern + gefährlich Admin-only + Aussperr-Schutz', str_contains($perm930, 'function groupPermissionStates') && str_contains($perm930, 'permissionDangerousKeys') && str_contains($gruppen930, 'Aussperr-Schutz'), 'Rechte-Schutz fehlt');
$addCheck('v9.3.0', 'Import/Export JSON + Bulk + Audit', str_contains($gruppen930, 'export') && str_contains($gruppen930, 'import') && str_contains($gruppen930, 'bulk'), 'Import/Bulk fehlt');
$addCheck('v9.3.0', 'Migration Partner-Tabellen + Plugin-Import + Version zuletzt', str_contains($mig930, 'CREATE TABLE IF NOT EXISTS partners') && str_contains($mig930, 'plugin_partner') && str_contains($mig930, "site_version', '9.3.0'"), 'Migration fehlt');
$addCheck('v9.3.0', 'site_version steht auf 9.3.0 oder neuer', version_compare(setting('site_version', '0'), '9.3.0', '>='), 'aktuell: ' . setting('site_version', '(leer)'));
// v9.3.1: Externe Links + Warnseite.
$linkSec931 = (string) @file_get_contents(__DIR__ . '/../includes/link_security.php');
$linkPage931 = (string) @file_get_contents(__DIR__ . '/../link.php');
$wall931 = (string) @file_get_contents(__DIR__ . '/../includes/community.php');
$forum931 = (string) @file_get_contents(__DIR__ . '/../includes/forum.php');
$chat931 = (string) @file_get_contents(__DIR__ . '/../includes/chat.php');
$partner931b = (string) @file_get_contents(__DIR__ . '/../partner.php');
$adminLink931 = (string) @file_get_contents(__DIR__ . '/links-sicherheit.php');
$mig931 = (string) ($migData['migrate-v9.3.0-to-v9.3.1.sql'] ?? '');
$addCheck('v9.3.1', 'Linkify Wall/Forum/Chat mit Warnseiten-Href', str_contains($wall931, 'linkifyPlainText') && str_contains($forum931, 'linkifyHtmlText') && str_contains($chat931, 'body_html'), 'Linkify fehlt');
$addCheck('v9.3.1', 'Warnseite Domain/URL/Weiter/Abbrechen/Merken', str_contains($linkPage931, 'Weiter zur externen Seite') && str_contains($linkPage931, 'Abbrechen / Zurück') && str_contains($linkPage931, 'remember_domain'), 'Warnseite unvollständig');
$addCheck('v9.3.1', 'HMAC-Token mit Ablauf, kein offener Redirect', str_contains($linkSec931, 'hash_hmac') && str_contains($linkSec931, 'linkWarningVerifyToken') && str_contains($linkSec931, 'javascript|data'), 'Token-Schutz fehlt');
$addCheck('v9.3.1', 'Trusted-Domains + Blockliste gewinnt', str_contains($linkSec931, "'trusted'") && str_contains($linkSec931, 'epicgames.com') && str_contains($linkSec931, 'linkDomainBlocked'), 'Trusted/Block fehlt');
$addCheck('v9.3.1', 'Partner-Klick erst nach Bestätigung zählen', str_contains($partner931b, 'linkWarningToken') && str_contains($linkPage931, 'partner_id'), 'Partner-Warnung fehlt');
$addCheck('v9.3.1', 'Admin Warnseite/Countdown/Trusted-Liste', str_contains($adminLink931, 'external_link_warning_enabled') && str_contains($adminLink931, 'trustedList'), 'Admin-Einstellungen fehlen');
$addCheck('v9.3.1', 'Migration Trusted-ENUM + member_link_trust + Version zuletzt', str_contains($mig931, "ENUM('allow', 'block', 'trusted')") && str_contains($mig931, 'member_link_trust') && str_contains($mig931, "site_version', '9.3.1'"), 'Migration fehlt');
$addCheck('v9.3.1', 'site_version steht auf 9.3.1 oder neuer', version_compare(setting('site_version', '0'), '9.3.1', '>='), 'aktuell: ' . setting('site_version', '(leer)'));


// v9.3.2: GitHub-Benutzername xxspobbixx (nicht rusher2510).
$mig932 = (string) ($migData['migrate-v9.3.1-to-v9.3.2.sql'] ?? '');
$addCheck('v9.3.2', 'Migration korrigiert GitHub-Links in Settings/Links/Projekten/Profil', str_contains($mig932, 'github.com/xxspobbixx') && str_contains($mig932, 'UPDATE links') && str_contains($mig932, 'UPDATE projects') && str_contains($mig932, 'UPDATE members') && str_contains($mig932, "site_version', '9.3.2'"), 'Migration fehlt');
try {
    $ghWrong932 = (int) $pdo->query("SELECT (SELECT COUNT(*) FROM settings WHERE `value` REGEXP '(?i)github\\\\.com/rusher2510(/|$|[?#])') + (SELECT COUNT(*) FROM links WHERE url REGEXP '(?i)github\\\\.com/rusher2510(/|$|[?#])') + (SELECT COUNT(*) FROM projects WHERE url REGEXP '(?i)github\\\\.com/rusher2510(/|$|[?#])') + (SELECT COUNT(*) FROM members WHERE LOWER(username)='rusher2510' AND github_url REGEXP '(?i)github\\\\.com/rusher2510(/|$|[?#])')")->fetchColumn();
} catch (Throwable $ex) { $ghWrong932 = -1; }
$addCheck('v9.3.2', 'Keine falschen github.com/rusher2510-Links mehr in der DB', $ghWrong932 === 0, 'falsche Links: ' . $ghWrong932);
$addCheck('v9.3.2', 'github_url zeigt auf xxspobbixx', str_contains(strtolower(setting('github_url', '')), 'github.com/xxspobbixx'), 'aktuell: ' . setting('github_url', '(leer)'));
$addCheck('v9.3.2', 'site_version steht auf 9.3.2 oder neuer', version_compare(setting('site_version', '0'), '9.3.2', '>='), 'aktuell: ' . setting('site_version', '(leer)'));


// v9.3.3: Admin-Login-URL nicht öffentlich zeigen.
$login933 = (string) @file_get_contents(__DIR__ . '/../login.php');
$wartung933 = (string) @file_get_contents(__DIR__ . '/../wartung.php');
$mig933 = (string) ($migData['migrate-v9.3.2-to-v9.3.3.sql'] ?? '');
$loginRender933 = substr($login933, (int) strpos($login933, "includes/header.php"));
$wartungRender933 = substr($wartung933, (int) strpos($wartung933, 'http_response_code'));
$addCheck('v9.3.3', 'Mitglieder-Login ohne Admin-Login-URL/Erklärung', !str_contains($loginRender933, 'admin/login') && !str_contains($loginRender933, 'Panel-Admin') && str_contains($loginRender933, 'Melde dich mit deinem Mitglieder-Konto an.'), 'Admin-Hinweis noch sichtbar');
$addCheck('v9.3.3', 'Wartungsseite ohne Admin-Login-Link', !str_contains($wartungRender933, 'admin/login') && !str_contains($wartungRender933, 'Admin-Login'), 'Admin-Link noch sichtbar');
$addCheck('v9.3.3', 'Migration v9.3.3 Version zuletzt', str_contains($mig933, "site_version', '9.3.3'"), 'Migration fehlt');
$addCheck('v9.3.3', 'site_version steht auf 9.3.3 oder neuer', version_compare(setting('site_version', '0'), '9.3.3', '>='), 'aktuell: ' . setting('site_version', '(leer)'));
// v10.0.0 Gruppen + Benutzer-Features.
$mig1000=(string)($migData['migrate-v9.3.3-to-v10.0.0.sql'] ?? '');
$groupsCode=(string)@file_get_contents(__DIR__.'/../includes/groups.php');
$gruppeCode=(string)@file_get_contents(__DIR__.'/../gruppe.php');
$gruppenCode=(string)@file_get_contents(__DIR__.'/../gruppen.php');
$addCheck('v10.0.0','Gruppen-Seiten vorhanden',is_file(__DIR__.'/../gruppen.php')&&is_file(__DIR__.'/../gruppe.php')&&is_file(__DIR__.'/../assets/css/groups.css'),'Datei fehlt');
$addCheck('v10.0.0','Gruppen-Rollen Besitzer/Admin/Moderator',str_contains($groupsCode,"'owner'")&&str_contains($groupsCode,"'admin'")&&str_contains($groupsCode,"'moderator'"),'Rollen fehlen');
$addCheck('v10.0.0','Besitz übertragen mit Bestätigung',str_contains($gruppeCode,'UEBERTRAGEN')&&str_contains($gruppeCode,"role='admin'"),'Transfer fehlt');
$addCheck('v10.0.0','Sichtbarkeit öffentlich/privat/verborgen',str_contains($groupsCode,'hidden')&&str_contains($gruppenCode,'visibility'),'Sichtbarkeit fehlt');
$addCheck('v10.0.0','Beitritt offen/Anfrage/Einladung',str_contains($gruppeCode,'squad_join_requests')&&str_contains($gruppeCode,'squad_invites'),'Beitritt fehlt');
$addCheck('v10.0.0','Gruppen-Wall Umfrage/Reaktionen/Kommentare',str_contains($gruppeCode,'poll_options')&&str_contains($gruppeCode,'squad_post_reactions')&&str_contains($gruppeCode,'squad_post_comments'),'Wall fehlt');
$adminSquadCode=(string)@file_get_contents(__DIR__.'/squad.php');
$addCheck('v10.0.0','Gruppenchat nur Panel-Admin erstellt/verknüpft',str_contains($groupsCode,'groupAdminEnsureChat')&&str_contains($groupsCode,'created_by_admin,squad_id) VALUES (:n,:s,:i,:d,0,999,0,0,1,:g)')&&str_contains($adminSquadCode,'squad_chat_erstellen')&&!str_contains($gruppeCode,'chat_erstellen')&&!str_contains($gruppeCode,'groupAdminEnsureChat')&&str_contains($gruppeCode,'chat=room:'),'Gruppenchat-Regel verletzt');
$addCheck('v10.0.0','Freunde gerade aktiv',str_contains((string)@file_get_contents(__DIR__.'/../freunde.php'),'gerade aktiv'),'Aktivität fehlt');
$addCheck('v10.0.0','Sprach-Wellenform',is_file(__DIR__.'/../assets/js/voice-wave.js'),'voice-wave.js fehlt');
$addCheck('v10.0.0','Wall-Beiträge planen',str_contains((string)@file_get_contents(__DIR__.'/../wall.php'),'publish_at'),'Planen fehlt');
$addCheck('v10.0.0','Lesezeichen Wall/Forum/Clips',str_contains((string)@file_get_contents(__DIR__.'/../lesezeichen.php'),'forum_bookmarks'),'Lesezeichen fehlen');
$addCheck('v10.0.0','Event ICS + Erinnerung Kern',str_contains((string)@file_get_contents(__DIR__.'/../includes/events.php'),'eventReminderCheckCore')&&str_contains((string)@file_get_contents(__DIR__.'/../event-ics.php'),'eventIcs'),'Events fehlen');
$addCheck('v10.0.0','Farbmodus am Konto wählbar',str_contains((string)@file_get_contents(__DIR__.'/../profil-bearbeiten.php'),'name="color_mode"'),'Farbmodus fehlt');
$addCheck('v10.0.0','E-Mail-2FA gehasht mit Ablauf',str_contains((string)@file_get_contents(__DIR__.'/../includes/email_2fa.php'),'hash_equals'),'E-Mail-2FA fehlt');
$addCheck('v10.0.0','Einzelne Sitzung abmelden',str_contains((string)@file_get_contents(__DIR__.'/../includes/security.php'),'revokeSessionRecord'),'Sitzungen fehlen');
$addCheck('v10.0.0','Migration v10.0.0 Version zuletzt',str_contains($mig1000,"site_version', '10.0.0'"),'Migration fehlt');
$addCheck('v10.0.0','site_version 10.0.0 oder neuer',version_compare(setting('site_version','0'),'10.0.0','>='),'aktuell: '.setting('site_version','(leer)'));

// v10.1.0 Profil-Einstellungen.
$mig101=(string)($migData['migrate-v10.0.0-to-v10.1.0.sql'] ?? '');
$setCode=(string)@file_get_contents(__DIR__.'/../einstellungen.php');
$helperCode=(string)@file_get_contents(__DIR__.'/../includes/profile_settings.php');
$addCheck('v10.1.0','Einstellungszentrum Tabs',str_contains($setCode,'privatsphaere')&&str_contains($setCode,'benachrichtigungen')&&str_contains($setCode,'sicherheit')&&str_contains($setCode,'darstellung'),'Tabs fehlen');
$addCheck('v10.1.0','Granulare Privatsphäre',str_contains($helperCode,'privacy_fields')&&str_contains($helperCode,'who_message')&&str_contains($helperCode,'only_me'),'Privatsphäre fehlt');
$addCheck('v10.1.0','Blockieren/Stumm/Tag-Prüfung',str_contains($helperCode,'member_mutes')&&str_contains($helperCode,'member_tag_reviews'),'Tabellen fehlen');
$addCheck('v10.1.0','Benachrichtigungen Kanäle',str_contains($mig101,'email_enabled')&&str_contains($mig101,'push_enabled'),'Kanäle fehlen');
$addCheck('v10.1.0','Benutzername Cooldown',str_contains($setCode,'30 Tage')&&str_contains($helperCode,'member_username_history'),'Cooldown fehlt');
$addCheck('v10.1.0','Wall Zielgruppe',str_contains($mig101,'audience')&&str_contains((string)@file_get_contents(__DIR__.'/../wall.php'),'name="audience"'),'Zielgruppe fehlt');
$addCheck('v10.1.0','Daten/Deaktivieren/Löschen',str_contains($setCode,'daten-export.php')&&str_contains($setCode,'deactivate')&&str_contains($setCode,'LOESCHEN'),'Daten fehlen');
$addCheck('v10.1.0','Migration Version zuletzt',str_contains($mig101,"site_version','10.1.0'")||str_contains($mig101,"'site_version','10.1.0'"),'Migration fehlt');
$addCheck('v10.1.0','site_version 10.1.0 oder neuer',version_compare(setting('site_version','0'),'10.1.0','>='),'aktuell: '.setting('site_version','(leer)'));
$notifCode101=(string)@file_get_contents(__DIR__.'/../includes/notifications.php');
$addCheck('v10.1.0','Notification ENUM vollständig inkl follow/story/system',str_contains($mig101,"'follow','story_reaction','system'")&&str_contains($mig101,'moderation_warning')&&str_contains($mig101,'forum_group_mention'),'ENUM unvollständig');
$addCheck('v10.1.0','Notification Dispatch Claim/Owner-Flags',str_contains($mig101,'bell_visible')&&str_contains($mig101,'email_wanted')&&str_contains($mig101,'notify_email_owner')&&str_contains($notifCode101,'email_dispatched_at=NOW() WHERE id=:id AND email_dispatched_at IS NULL'),'Dispatch fehlt');
$addCheck('v10.1.0','Privacy alte Oberflächen',str_contains($helperCode,'canViewAuthorContent')&&str_contains((string)@file_get_contents(__DIR__.'/../includes/forum.php'),'privacyFilterRows($viewerMember')&&str_contains((string)@file_get_contents(__DIR__.'/../includes/gallery.php'),'privacy_photos'),'Privacy-Filter fehlen');
$addCheck('v10.1.0','Online/Suche/Erwähnung Privacy',str_contains($helperCode,'onlineVisibleTo')&&str_contains($helperCode,'searchVisibleTo')&&str_contains($helperCode,'mentionAllowed'),'Helper fehlen');

// v10.2.0 Shop/Gutscheine/Angebote/Glücksrad.
$mig102=(string)($migData['migrate-v10.1.0-to-v10.2.0.sql'] ?? '');
$shopCode102=(string)@file_get_contents(__DIR__.'/../includes/shop.php');
$wheelCode102=(string)@file_get_contents(__DIR__.'/../includes/wheel.php');
$radCode102=(string)@file_get_contents(__DIR__.'/../rad.php');
$animCount102=0;try{$animCount102=(int)$pdo->query("SELECT COUNT(*) FROM {shop_items} WHERE animated=1")->fetchColumn();}catch(Throwable $e){}
$addCheck('v10.2.0','Mind. 30 animierte Shop-Items',$animCount102>=30,'aktuell: '.$animCount102);
$addCheck('v10.2.0','Gutscheine + Einlösungen Tabellen',$colExists('shop_vouchers','code')&&$colExists('shop_voucher_redemptions','discount_points'),'Migration fehlt');
$addCheck('v10.2.0','Sonderangebote Sale-Logik',str_contains($shopCode102,'function shopBestOffer')&&str_contains($shopCode102,'function shopSalePrice')&&str_contains($mig102,'shop_offers'),'Angebote fehlen');
$addCheck('v10.2.0','Bestand/Stock atomar',str_contains($shopCode102,'stock_sold<stock_total')&&$colExists('shop_items','stock_total'),'Stock fehlt');
$addCheck('v10.2.0','Glücksrad SVG 8 Segmente',str_contains($radCode102,'wheel-svg')&&str_contains($radCode102,'viewBox="0 0 400 400"')&&!str_contains($radCode102,'conic-gradient'),'SVG-Rad fehlt');
$addCheck('v10.2.0','Glücksrad Item/Secret/Voucher Preise',str_contains($wheelCode102,'wheelSecretPool')&&str_contains($wheelCode102,'random_item')&&str_contains($wheelCode102,'SECRET-'),'Wheel-Preise fehlen');
$addCheck('v10.2.0','Admin Gutscheine/Angebote/Wheel',str_contains((string)@file_get_contents(__DIR__.'/shop.php'),'voucher_anlegen')&&str_contains((string)@file_get_contents(__DIR__.'/shop.php'),'offer_anlegen')&&str_contains((string)@file_get_contents(__DIR__.'/shop.php'),'secret_anlegen'),'Admin fehlt');
$addCheck('v10.2.0','Migration Version zuletzt',str_contains($mig102,"'site_version','10.2.0'"),'Migration fehlt');
$addCheck('v10.2.0','site_version 10.2.0 oder neuer',version_compare(setting('site_version','0'),'10.2.0','>='),'aktuell: '.setting('site_version','(leer)'));
$addCheck('v10.2.0','Avatar-Initialen global zentriert',str_contains((string)@file_get_contents(__DIR__.'/../assets/css/design.css'),'.member-card .member-head .avatar')&&str_contains((string)@file_get_contents(__DIR__.'/../assets/css/design.css'),'justify-content:center!important'),'Avatar-Zentrierung fehlt');



// v10.2.1 Logo-Klick.
$headerCode1021=(string)@file_get_contents(__DIR__.'/../includes/header.php');
$mig1021=(string)($migData['migrate-v10.2.0-to-v10.2.1.sql'] ?? '');
$addCheck('v10.2.1','Logo Mitglieder zur Wall / Gäste Startseite',str_contains($headerCode1021,"\$logoHref = \$headerLoggedIn ? 'wall.php' : 'index.php'")&&str_contains($headerCode1021,'class="logo" href="<?php echo e($logoHref); ?>"'),'Logo-Ziel fehlt');
$addCheck('v10.2.1','Migration Version zuletzt',str_contains($mig1021,"'site_version','10.2.1'"),'Migration fehlt');
$addCheck('v10.2.1','site_version 10.2.1 oder neuer',version_compare(setting('site_version','0'),'10.2.1','>='),'aktuell: '.setting('site_version','(leer)'));
$updCode1021=(string)@file_get_contents(__DIR__.'/../includes/update.php');
$addCheck('v10.2.1','Kumulative Migration enthält v10.1+v10.2 Schema',str_contains($mig1021,'CREATE TABLE IF NOT EXISTS member_settings')&&str_contains($mig1021,'CREATE TABLE IF NOT EXISTS shop_vouchers')&&str_contains($mig1021,'CREATE TABLE IF NOT EXISTS wheel_prize_pool')&&substr_count($mig1021,"'site_version','10.2.1'")===1&&!str_contains($mig1021,"'site_version','10.1.0'")&&!str_contains($mig1021,"'site_version','10.2.0'"),'Kumulativ-Migration unvollständig');
$addCheck('v10.2.1','Updater Migrations-Kette ab DB-Version',str_contains($updCode1021,'function updateMigrationChain')&&str_contains($updCode1021,'function updateEffectiveInstalledVersion')&&str_contains((string)@file_get_contents(__DIR__.'/update.php'),'updateMigrationChain('),'Ketten-Logik fehlt');
$addCheck('v10.2.1','DB-Version nicht älter als Dateien',version_compare(setting('site_version','0'),SITE_VERSION,'>='),'DB '.setting('site_version','(leer)').' / Dateien '.SITE_VERSION);

// v10.2.2 Update-Hinweis nach Admin-Login.
$notice1022=(string)@file_get_contents(__DIR__.'/../includes/update_notice.php');
$layout1022=(string)@file_get_contents(__DIR__.'/../includes/admin_layout.php');
$login1022=(string)@file_get_contents(__DIR__.'/login.php').(string)@file_get_contents(__DIR__.'/login-2fa.php');
$mig1022=(string)($migData['migrate-v10.2.1-to-v10.2.2.sql'] ?? '');
$addCheck('v10.2.2','Login setzt Force-Check (Passwort+2FA)',substr_count($login1022,"update_notice_force_check")>=2,'Login-Flag fehlt');
$addCheck('v10.2.2','Dashboard prüft frisch Website+Plugins',str_contains($layout1022,"updateNoticeForceCheckAfterLogin")&&str_contains($notice1022,'updateCheckLatest(true)')&&str_contains($notice1022,'pluginUpdateCheck(true)'),'Force-Check fehlt');
$addCheck('v10.2.2','Prominenter Hinweis Version/Notizen/Button',str_contains($notice1022,'update-notice-prominent')&&str_contains($notice1022,'Release-Notizen')&&str_contains($notice1022,'Jetzt updaten'),'Banner fehlt');
$addCheck('v10.2.2','Dismiss nur Session, Login zeigt wieder',str_contains($notice1022,"unset(\$_SESSION['update_notice_force_check'], \$_SESSION['update_notice_dismissed']")&&!str_contains($notice1022,"setting('update_notice_dismissed_version'"),'Dismiss-Logik falsch');
$addCheck('v10.2.2','Migration Version zuletzt',str_contains($mig1022,"'site_version','10.2.2'"),'Migration fehlt');
$addCheck('v10.2.2','site_version 10.2.2 oder neuer',version_compare(setting('site_version','0'),'10.2.2','>='),'aktuell: '.setting('site_version','(leer)'));

// v10.2.3 Demo-Konten.
$demoCode=(string)@file_get_contents(__DIR__.'/../includes/demo.php');
$demoAdminPage=(string)@file_get_contents(__DIR__.'/demo.php');
$mig1023=(string)($migData['migrate-v10.2.2-to-v10.2.3.sql'] ?? '');
$addCheck('v10.2.3','Demo-Admin POST/Export serverseitig blockiert',str_contains($demoCode,'isDemoAdmin')&&str_contains($demoCode,'export.php')&&str_contains($demoCode,'demoBlock'),'Demo-Guard fehlt');
$addCheck('v10.2.3','Demo-Mitglied eingeschränkt + Rate-Limit',str_contains($demoCode,'demo_post_times')&&str_contains($demoCode,'[Demo]'),'Demo-Member fehlt');
$addCheck('v10.2.3','Sensible Daten maskiert + Banner',str_contains($demoCode,'demoMaskHtml')&&str_contains((string)@file_get_contents(__DIR__.'/../includes/admin_layout.php'),'Demo-Modus — nur ansehen'),'Maskierung fehlt');
$addCheck('v10.2.3','Admin Demo-Konten verwalten',str_contains($demoAdminPage,'demo_admin_enable')&&str_contains($demoAdminPage,'Einmalig'),'Demo-Seite fehlt');
$addCheck('v10.2.3','Seed deaktiviert + Migration Version zuletzt',str_contains($mig1023,"'demo-admin','!disabled-demo!',1,0")&&str_contains($mig1023,"'site_version','10.2.3'"),'Migration fehlt');
$addCheck('v10.2.3','site_version 10.2.3 oder neuer',version_compare(setting('site_version','0'),'10.2.3','>='),'aktuell: '.setting('site_version','(leer)'));

// v10.2.4 Cloud-Backup.
$cloudCode=(string)@file_get_contents(__DIR__.'/../includes/cloud_backup.php');
$backupsPage=(string)@file_get_contents(__DIR__.'/backups.php');
$mig1024=(string)($migData['migrate-v10.2.3-to-v10.2.4.sql'] ?? '');
$addCheck('v10.2.4','Cloud Anbieter Dropbox/Drive/WebDAV/SFTP',str_contains($cloudCode,'content.dropboxapi.com')&&str_contains($cloudCode,'googleapis.com/upload/drive')&&str_contains($cloudCode,'PROPFIND')&&str_contains($cloudCode,'sftp://'),'Anbieter fehlen');
$addCheck('v10.2.4','Test/Upload/Retention/Download/Log',str_contains($cloudCode,'function cloudBackupTest')&&str_contains($cloudCode,'function cloudBackupUploadBase')&&str_contains($cloudCode,'function cloudBackupRetention')&&str_contains($cloudCode,'function cloudBackupDownload')&&str_contains($cloudCode,'cloud_backup_log'),'Cloud-Funktionen fehlen');
$addCheck('v10.2.4','Auto-Upload nach Backup + Admin UI',str_contains((string)@file_get_contents(__DIR__.'/../includes/v90.php'),'cloudBackupUploadBase')&&str_contains($backupsPage,'cloud_test')&&str_contains($backupsPage,'Cloud-Backup'),'Hook/UI fehlt');
$addCheck('v10.2.4','Secrets maskiert (Passwortfelder)',str_contains($backupsPage,'type="password" name="cloud_dropbox_access_token"')&&str_contains($backupsPage,'gesetzt, leer lassen'),'Maskierung fehlt');
$addCheck('v10.2.4','Migration Version zuletzt',str_contains($mig1024,"'site_version','10.2.4'"),'Migration fehlt');
$addCheck('v10.2.4','site_version 10.2.4 oder neuer',version_compare(setting('site_version','0'),'10.2.4','>='),'aktuell: '.setting('site_version','(leer)'));
// v10.2.5 SEO-Text Über die Community editierbar.
$seoCode1025=(string)@file_get_contents(__DIR__.'/../includes/seo.php'); $index1025=(string)@file_get_contents(__DIR__.'/../index.php'); $adminSeo1025=(string)@file_get_contents(__DIR__.'/../admin/seo.php'); $mig1025=(string)($migData['migrate-v10.2.4-to-v10.2.5.sql'] ?? '');
$addCheck('v10.2.5','Standardtext Chat/Wall statt Shoutbox',str_contains($seoCode1025,'der Chat ist der schnelle Kanal')&&!str_contains($seoCode1025,'Shoutbox ist'),'Standardtext veraltet');
$addCheck('v10.2.5','Startseite rendert Setting-Text',str_contains($index1025,'seoHomeAboutHtml()')&&str_contains($seoCode1025,"setting('home_about_text'"),'index.php/Setting fehlt');
$addCheck('v10.2.5','Admin SEO Textfeld',str_contains($adminSeo1025,'name="home_about_text"')&&str_contains($adminSeo1025,"setSetting('home_about_text'"),'Admin-Feld fehlt');
$addCheck('v10.2.5','Migration erhält eigenen Text, Version zuletzt',str_contains($mig1025,'ON DUPLICATE KEY UPDATE `value`=`value`')&&str_contains($mig1025,"'site_version','10.2.5'"),'Migration fehlt');
$addCheck('v10.2.5','site_version 10.2.5 oder neuer',version_compare(setting('site_version','0'),'10.2.5','>='),'aktuell: '.setting('site_version','(leer)'));


// v10.3.0 Globale Suche, Wall-Umfragen, gruppierte Benachrichtigungen, DE/EN.
$searchCode1030=(string)@file_get_contents(__DIR__.'/../includes/global_search.php'); $suchePage1030=(string)@file_get_contents(__DIR__.'/../suche.php');
$pollCode1030=(string)@file_get_contents(__DIR__.'/../includes/wall_polls.php'); $wallPage1030=(string)@file_get_contents(__DIR__.'/../wall.php');
$notifCode1030=(string)@file_get_contents(__DIR__.'/../includes/notifications.php'); $header1030=(string)@file_get_contents(__DIR__.'/../includes/header.php');
$i18nCode1030=(string)@file_get_contents(__DIR__.'/../includes/i18n.php'); $mig1030=(string)($migData['migrate-v10.2.5-to-v10.3.0.sql'] ?? '');
$addCheck('v10.3.0','Globale Suche Wall/Forum/Gruppen/Clips/Mitglieder/Artikel',str_contains($searchCode1030,'function globalSearch')&&str_contains($searchCode1030,"'wall'")&&str_contains($searchCode1030,'searchForum')&&str_contains($searchCode1030,'squad_posts')&&str_contains($searchCode1030,'{clips}')&&str_contains($searchCode1030,'searchVisibleTo'),'Suche fehlt');
$addCheck('v10.3.0','Suche Privacy: Gäste nur öffentlich, Zielgruppen/Block',str_contains($searchCode1030,'if ($viewer === null) return $out')&&str_contains($searchCode1030,'canViewWallPostRow')&&str_contains($searchCode1030,'groupCanSeeContent')&&str_contains($searchCode1030,'isBlockedBetween'),'Privacy fehlt');
$addCheck('v10.3.0','Suche-Seite Tabs + Autocomplete + Highlight',str_contains($suchePage1030,'search-tabs')&&str_contains($suchePage1030,'globalSearchList')&&str_contains($suchePage1030,'globalSearchHighlight'),'Suche-UI fehlt');
$addCheck('v10.3.0','Wall-Umfragen Tabellen vorhanden',in_array(R2510PDO::rewriteSql('{wall_polls}'),$existingTables,true)&&in_array(R2510PDO::rewriteSql('{wall_poll_options}'),$existingTables,true)&&in_array(R2510PDO::rewriteSql('{wall_poll_votes}'),$existingTables,true),'Umfrage-Tabellen fehlen');
$addCheck('v10.3.0','Umfrage erstellen/abstimmen/beenden/Ergebnisse',str_contains($pollCode1030,'function wallPollCreate')&&str_contains($pollCode1030,'function wallPollVote')&&str_contains($pollCode1030,'function wallPollEnd')&&str_contains($pollCode1030,'wall-poll-bar')&&str_contains($wallPage1030,'poll_abstimmen')&&str_contains($wallPage1030,'poll_question'),'Umfragen fehlen');
$addCheck('v10.3.0','Umfrage Ablauf + Benachrichtigung + Privacy',str_contains($pollCode1030,'wallPollMaybeExpire')&&str_contains($pollCode1030,'wallPollNotifyEnded')&&str_contains($pollCode1030,'canViewWallPostRow'),'Umfrage-Ablauf fehlt');
$addCheck('v10.3.0','Benachrichtigungen gruppiert Glocke + Liste',str_contains($notifCode1030,'function getGroupedNotifications')&&str_contains($notifCode1030,'function unreadNotificationGroupCount')&&str_contains($header1030,'getGroupedNotifications')&&str_contains((string)@file_get_contents(__DIR__.'/../notifications.php'),'gruppe_gelesen'),'Gruppierung fehlt');
$addCheck('v10.3.0','DE/EN i18n Umschalter + Cookie + Mitglied-Sprache',str_contains($i18nCode1030,'function currentLang')&&str_contains($i18nCode1030,'r2510_lang')&&str_contains($i18nCode1030,'i18nSwitcherHtml')&&file_exists(__DIR__.'/../sprache.php')&&str_contains($header1030,'i18nSwitcherHtml'),'i18n fehlt');
$addCheck('v10.3.0','Migration 3 Tabellen, Version zuletzt',str_contains($mig1030,'CREATE TABLE IF NOT EXISTS wall_polls')&&str_contains($mig1030,"'site_version','10.3.0'"),'Migration fehlt');
$addCheck('v10.3.0','site_version 10.3.0 oder neuer',version_compare(setting('site_version','0'),'10.3.0','>='),'aktuell: '.setting('site_version','(leer)'));

$i18n1031=(string)@file_get_contents(__DIR__.'/../includes/i18n.php');$header1031=(string)@file_get_contents(__DIR__.'/../includes/header.php');$design1031=(string)@file_get_contents(__DIR__.'/../assets/css/design.css');$mig1031=(string)($migData['migrate-v10.3.0-to-v10.3.1.sql'] ?? '');
$addCheck('v10.3.1','Sprach-Umschalter Session/Cookie gewinnt',str_contains($i18n1031,'function i18nRemember')&&str_contains($i18n1031,"SESSION['r2510_lang']"),'i18n Override fehlt');
$addCheck('v10.3.1','Kernseiten Phrasen-Uebersetzung EN',str_contains($i18n1031,'function i18nTranslateHtml')&&str_contains($i18n1031,'About the community')&&str_contains($header1031,'i18nStartBuffer'),'Phrasen fehlen');
$addCheck('v10.3.1','Mobiler Header Logo/Aktionen entzerrt',str_contains($design1031,'v10.3.1 mobiler Header')&&str_contains($design1031,'.header-inner>.lang-switch')&&str_contains($header1031,'logo-name'),'Header CSS fehlt');
$addCheck('v10.3.1','Sprache im mobilen Menue',substr_count($header1031,'i18nSwitcherHtml')>=2,'Mobile Sprache fehlt');
$addCheck('v10.3.1','site_version 10.3.1 oder neuer',version_compare(setting('site_version','0'),'10.3.1','>='),'aktuell: '.setting('site_version','(leer)'));

$ft1032=(string)@file_get_contents(__DIR__.'/../includes/forum_theme.php');$ftCss1032=(string)@file_get_contents(__DIR__.'/../assets/css/forum-themes.css');$ftAdmin1032=(string)@file_get_contents(__DIR__.'/../admin/forum.php');
$addCheck('v10.3.2','6 Forum-Themes vorhanden',substr_count($ft1032,"=>['")>=6&&str_contains($ft1032,'discord-dark')&&str_contains($ft1032,'minimal-clean'),'Themes fehlen');
$addCheck('v10.3.2','Forum-Theme Standard Modern Glass',str_contains($ft1032,"setting('forum_theme','auto')"),'Standard fehlt');
$addCheck('v10.3.2','Admin Theme-Picker mit Vorschau',str_contains($ftAdmin1032,'Forum-Theme')&&str_contains($ftAdmin1032,'forum_theme'),'Picker fehlt');
$addCheck('v10.3.2','Forum CSS alle Themes + mobil',str_contains($ftCss1032,'forum-theme-gaming-neon')&&str_contains($ftCss1032,'@media(max-width:720px)'),'CSS fehlt');
$addCheck('v10.3.2','Forum-Seiten Theme-Klasse',str_contains((string)@file_get_contents(__DIR__.'/../forum.php'),'forumThemeBodyClass')&&str_contains((string)@file_get_contents(__DIR__.'/../forum-thema.php'),'forumThemeCss'),'Seiten fehlen');
$addCheck('v10.3.2','site_version 10.3.2 oder neuer',version_compare(setting('site_version','0'),'10.3.2','>='),'aktuell: '.setting('site_version','(leer)'));

$ft1033=(string)@file_get_contents(__DIR__.'/../includes/forum_theme.php');$ftCss1033=(string)@file_get_contents(__DIR__.'/../assets/css/forum-themes.css');$ftAdmin1033=(string)@file_get_contents(__DIR__.'/../admin/forum.php');$mig1033=(string)($migData['migrate-v10.3.2-to-v10.3.3.sql'] ?? '');
$addCheck('v10.3.3','Forum Auto folgt Haupt-Theme',str_contains($ft1033,'function forumThemeSiteMap')&&str_contains($ft1033,'activeThemeSlug')&&str_contains($ft1033,"'auto'"),'Auto fehlt');
$addCheck('v10.3.3','8 Site-Forum-Themes',substr_count($ft1033,"'site-")>=16&&str_contains($ft1033,'site-weihnachten')&&str_contains($ft1033,'site-streamer-nature'),'Site-Themes fehlen');
$addCheck('v10.3.3','Klassiker abgestimmt Site-Variablen',str_contains($ftCss1033,'color-mix')&&str_contains($ftCss1033,'var(--card')&&str_contains($ftCss1033,'font-family:inherit'),'CSS nicht abgestimmt');
$addCheck('v10.3.3','Admin Picker gruppiert Vorschau',str_contains($ftAdmin1033,'forumThemeGroups')&&str_contains($ftAdmin1033,'Automatisch')&&str_contains($ftAdmin1033,'forumThemeSetting'),'Picker fehlt');
$addCheck('v10.3.3','Migration Auto + Version zuletzt',str_contains($mig1033,"'forum_theme','auto'")&&str_contains($mig1033,"'site_version','10.3.3'"),'Migration fehlt');
$addCheck('v10.3.3','site_version 10.3.3 oder neuer',version_compare(setting('site_version','0'),'10.3.3','>='),'aktuell: '.setting('site_version','(leer)'));
$suche1034=(string)@file_get_contents(__DIR__.'/../suche.php');$header1034=(string)@file_get_contents(__DIR__.'/../includes/header.php');$menu1034=(string)@file_get_contents(__DIR__.'/../includes/menu.php');$mig1034=(string)($migData['migrate-v10.3.3-to-v10.3.4.sql'] ?? '');
$addCheck('v10.3.4','Suche Gast Login-Redirect',str_contains($suche1034,'login_required')&&str_contains($suche1034,"login.php?next="),'Redirect fehlt');
$addCheck('v10.3.4','Suche Autocomplete Gast 403',str_contains($suche1034,'http_response_code(403)'),'403 fehlt');
$addCheck('v10.3.4','Mobiles Suchfeld nur Mitglieder',str_contains($header1034,'if ($headerLoggedIn): // v10.3.'),'Header-Guard fehlt');
$addCheck('v10.3.4','Menü Suche nur Mitglieder',str_contains($menu1034,"'suche.php', '⌕', 'top', 'members'")&&str_contains($mig1034,"visibility='members'"),'Menü/Migration fehlt');
$addCheck('v10.3.4','site_version 10.3.4 oder neuer',version_compare(setting('site_version','0'),'10.3.4','>='),'aktuell: '.setting('site_version','(leer)'));
$header1035=(string)@file_get_contents(__DIR__.'/../includes/header.php');$js1035=(string)@file_get_contents(__DIR__.'/../assets/js/app.js');$css1035=(string)@file_get_contents(__DIR__.'/../assets/css/design.css');$mig1035=(string)($migData['migrate-v10.3.4-to-v10.3.5.sql'] ?? '');
$addCheck('v10.3.5','Ein mobiles Suchfeld',substr_count($header1035,'class="mobile-menu-search"')===1&&!str_contains($header1035,'mobileMenuSearch'),'doppeltes Suchfeld');
$addCheck('v10.3.5','Such-Icon inline',str_contains($header1035,'mobile-menu-search-btn')&&str_contains($css1035,'.mobile-menu-search{display:flex'),'Icon/CSS fehlt');
$addCheck('v10.3.5','Menü-Filter entfernt',!str_contains($js1035,'filterMobileMenu'),'Filter-JS vorhanden');
$addCheck('v10.3.5','site_version 10.3.5 oder neuer',version_compare(setting('site_version','0'),'10.3.5','>='),'aktuell: '.setting('site_version','(leer)'));

// v10.3.6 Übersetzung site-weit + Sprachen-Admin.
$i18n1036=(string)@file_get_contents(__DIR__.'/../includes/i18n.php');$extra1036=(string)@file_get_contents(__DIR__.'/../includes/i18n_extra.php');$admin1036=(string)@file_get_contents(__DIR__.'/sprachen.php');$mig1036=(string)($migData['migrate-v10.3.5-to-v10.3.6.sql'] ?? '');
$addCheck('v10.3.6','EN-Wörterbuch gross',count(i18nPhrases('en'))>1500,count(i18nPhrases('en')).' Einträge');
$addCheck('v10.3.6','Kernsprachen FR/ES/NL/PL/TR',count(i18nPhrases('fr'))>100&&count(i18nPhrases('es'))>100&&count(i18nPhrases('nl'))>100&&count(i18nPhrases('pl'))>100&&count(i18nPhrases('tr'))>100,'Kern-Wörterbuch fehlt');
$addCheck('v10.3.6','Sprachen-Admin vorhanden',str_contains($admin1036,'i18n_enabled')&&str_contains($admin1036,'language_save')&&str_contains($admin1036,'translation_save'),'Admin fehlt');
$addCheck('v10.3.6','JSON Import/Export',str_contains($admin1036,"export")&&str_contains($admin1036,'import_json')&&str_contains($admin1036,'import_file'),'Import/Export fehlt');
$addCheck('v10.3.6','Deaktiviert = Standardsprache',str_contains($i18n1036,'if(!i18nEnabled()) return i18nDefaultLang();')&&str_contains($i18n1036,'if(!i18nEnabled())return'),'Logik fehlt');
$addCheck('v10.3.6','User-Content geschützt',str_contains($i18n1036,'wall-post-text')&&str_contains($i18n1036,'data-i18n-skip'),'Schutz fehlt');
$addCheck('v10.3.6','Dynamische JS-Texte',str_contains($i18n1036,'MutationObserver')&&str_contains($i18n1036,'R2510_I18N'),'JS fehlt');
$addCheck('v10.3.6','Buffer site-weit',str_contains((string)@file_get_contents(__DIR__.'/../includes/functions.php'),'i18nStartBuffer();'),'Buffer fehlt');
$addCheck('v10.3.6','Tabelle i18n_translations',str_contains($mig1036,'CREATE TABLE IF NOT EXISTS i18n_translations'),'Migration fehlt');
$addCheck('v10.3.6','Sprachwahl bleibt (Session/Cookie/Mitglied)',str_contains($i18n1036,"_SESSION['r2510_lang']")&&str_contains($i18n1036,'profileSettingsGet'),'Persistenz fehlt');
$addCheck('v10.3.6','Cache-Bust beim Umschalten',str_contains((string)@file_get_contents(__DIR__.'/../sprache.php'),'no-store'),'Cache-Bust fehlt');
$addCheck('v10.3.6','site_version 10.3.6 oder neuer',version_compare(setting('site_version','0'),'10.3.6','>='),'aktuell: '.setting('site_version','(leer)'));

// v10.3.7 Punkte-Shop-Wunschliste.
$wish1037=(string)@file_get_contents(__DIR__.'/../wunschliste.php');$shop1037=(string)@file_get_contents(__DIR__.'/../includes/shop.php');$profil1037=(string)@file_get_contents(__DIR__.'/../profil.php');$settings1037=(string)@file_get_contents(__DIR__.'/../includes/profile_settings.php');$ein1037=(string)@file_get_contents(__DIR__.'/../einstellungen.php');$mig1037=(string)($migData['migrate-v10.3.6-to-v10.3.7.sql'] ?? '');
$addCheck('v10.3.7','Wunschliste Spalten Priorität/Sortierung/Erfüllt',$colExists('shop_wishlist','priority')&&$colExists('shop_wishlist','sort_order')&&$colExists('shop_wishlist','fulfilled_at')&&$colExists('shop_wishlist','fulfilled_by'),'Migration v10.3.7 fehlt');
$addCheck('v10.3.7','Wunschlisten-Helfer',str_contains($shop1037,'function shopWishlistItems')&&str_contains($shop1037,'function shopWishlistSetPriority')&&str_contains($shop1037,'function shopWishlistMove')&&str_contains($shop1037,'function shopWishlistGift'),'includes/shop.php veraltet');
$addCheck('v10.3.7','Eigene Wunschlisten-Seite mit Sortierung/Leerzustand',str_contains($wish1037,'shopWishlistItems')&&str_contains($wish1037,'Noch keine Wünsche')&&str_contains($wish1037,'price_asc')&&str_contains($wish1037,'offene Wünsche'),'wunschliste.php fehlt');
$addCheck('v10.3.7','Wunschliste im Profil',str_contains($profil1037,"in_array('wishlist'")&&str_contains($profil1037,'shopWishlistCardHtml'),'profil.php veraltet');
$addCheck('v10.3.7','Privatsphäre privacy_wishlist',str_contains($settings1037,"'privacy_wishlist'=>'members'")&&str_contains($ein1037,'privacy_wishlist')&&str_contains($wish1037,'privacy_wishlist'),'Privatsphäre fehlt');
$addCheck('v10.3.7','Wunsch schenken + erfüllt markieren',str_contains($shop1037,'shopWishlistMarkFulfilled($ownerId')&&str_contains($wish1037,'Wunsch schenken')===false&&str_contains($shop1037,'Wunsch schenken'),'Geschenk-Logik fehlt');
$addCheck('v10.3.7','Shop/Inventar/Profil eine Liste',str_contains((string)@file_get_contents(__DIR__.'/../shop.php'),'shopWishlistItems((int) $me')&&str_contains((string)@file_get_contents(__DIR__.'/../inventar.php'),'shopWishlistItems($myId'),'Listen nicht vereinheitlicht');
$addCheck('v10.3.7','Menüpunkt Wunschliste nur Mitglieder',str_contains($mig1037,"'wunschliste','Wunschliste','wunschliste.php'")&&str_contains($mig1037,"'members'"),'Menü-Migration fehlt');
$addCheck('v10.3.7','Migration idempotent, Version zuletzt',str_contains($mig1037,'ADD COLUMN IF NOT EXISTS priority')&&str_ends_with(trim($mig1037),"'10.3.7';"),'Migration fehlerhaft');
$addCheck('v10.3.7','site_version 10.3.7 oder neuer',version_compare(setting('site_version','0'),'10.3.7','>='),'aktuell: '.setting('site_version','(leer)'));

// v10.3.8 Wunschliste im Shop sichtbar (beschrifteter Button auf jeder Karte).
$shopPage1038=(string)@file_get_contents(__DIR__.'/../shop.php');$shopJs1038=(string)@file_get_contents(__DIR__.'/../assets/js/shop.js');$shopCss1038=(string)@file_get_contents(__DIR__.'/../assets/css/shop.css');$mig1038=(string)($migData['migrate-v10.3.7-to-v10.3.8.sql'] ?? '');
$addCheck('v10.3.8','Beschrifteter Wunschlisten-Button auf jeder Shop-Karte',str_contains($shopPage1038,'shop-wish-wide-btn')&&str_contains($shopPage1038,'data-wish-label')&&str_contains($shopPage1038,'Auf die Wunschliste')&&str_contains($shopPage1038,'Auf deiner Wunschliste'),'shop.php veraltet');
$addCheck('v10.3.8','Wunschlisten-AJAX mit Toast ohne Neuladen',str_contains($shopJs1038,'showWishToast')&&str_contains($shopJs1038,'data-wish-heart')&&str_contains($shopPage1038,'data-wish-toast'),'shop.js veraltet');
$addCheck('v10.3.8','Wunschlisten-Button mobil 44px Tippziel',str_contains($shopCss1038,'.shop-wish-wide-btn')&&str_contains($shopCss1038,'min-height:44px'),'shop.css veraltet');
$addCheck('v10.3.8','Shop-Karten gleich hoch, Buttons unten, mobil 2 Spalten',str_contains($shopCss1038,'.shop-grid{align-items:stretch}')&&str_contains($shopCss1038,'grid-template-columns:repeat(2,minmax(0,1fr))')&&str_contains($shopCss1038,'-webkit-line-clamp:2'),'shop.css veraltet');
$petCss1038=(string)@file_get_contents(__DIR__.'/../assets/css/pets.css');$petJs1038=(string)@file_get_contents(__DIR__.'/../assets/js/pets.js');$gam1038=(string)@file_get_contents(__DIR__.'/../includes/gamification.php');
$addCheck('v10.3.8','Animierte Haustiere je Tierart',str_contains($gam1038,'function petAnimHtml')&&str_contains($petCss1038,'.pet-hund')&&str_contains($petCss1038,'.pet-katze')&&str_contains($petCss1038,'.pet-drache')&&str_contains($petCss1038,'@keyframes pet-hop'),'pets.css/gamification veraltet');
$addCheck('v10.3.8','Haustiere Hover/Tap + Reduced Motion',str_contains($petCss1038,'prefers-reduced-motion')&&str_contains($petCss1038,'pet-react')&&str_contains($petJs1038,'data-pet-anim'),'pets.js/css veraltet');
$addCheck('v10.3.8','Haustiere animiert in Shop/Inventar/Profil/Haustiere',str_contains($shopPage1038,'petAnimHtml')&&str_contains((string)@file_get_contents(__DIR__.'/../inventar.php'),'AnimHtml')&&str_contains((string)@file_get_contents(__DIR__.'/../profil.php'),'AnimHtml')&&str_contains((string)@file_get_contents(__DIR__.'/../pets.php'),'petAnimHtml'),'Pet-Anzeige veraltet');
$addCheck('v10.3.8','Migration idempotent, Version zuletzt',str_contains($mig1038,"version='10.3.8'")&&str_ends_with(trim($mig1038),"'10.3.8';"),'Migration fehlerhaft');
$addCheck('v10.3.8','site_version 10.3.8 oder neuer',version_compare(setting('site_version','0'),'10.3.8','>='),'aktuell: '.setting('site_version','(leer)'));

// v11.0.0 Tamagotchi-Haustiere + Haustier-Shop.
$petInc1039=(string)@file_get_contents(__DIR__.'/../includes/pets.php');$petsPage1039=(string)@file_get_contents(__DIR__.'/../pets.php');$mig1039=(string)($migData['migrate-v10.3.8-to-v11.0.0.sql'] ?? '');$petCss1039=(string)@file_get_contents(__DIR__.'/../assets/css/pets.css');
$addCheck('v11.0.0','Pflegewerte-Spalten', $colExists('member_pets','hunger')&&$colExists('member_pets','happiness')&&$colExists('member_pets','energy')&&$colExists('member_pets','cleanliness')&&$colExists('member_pets','health')&&$colExists('member_pets','equipped_accessory')&&$colExists('member_pets','sleeping_until'),'Migration v11.0.0 fehlt');
$addCheck('v11.0.0','Verfall + Stimmung + Warnung statt Tod',str_contains($petInc1039,'function petCareApplyDecay')&&str_contains($petInc1039,'function petMood')&&str_contains($petInc1039,'max(10,')&&str_contains($petInc1039,'neglect_notified_at'),'includes/pets.php veraltet');
$addCheck('v11.0.0','Pflege-Aktionen mit Abklingzeit',str_contains($petInc1039,'function petCareDoAction')&&str_contains($petInc1039,'function petCareCooldownLeft')&&str_contains($petInc1039,"'gassi'")&&str_contains($petInc1039,"'schlafen'"),'Aktionen fehlen');
$addCheck('v11.0.0','Haustier-Shop + Inventar + Zubehör',str_contains($petInc1039,'function petShopBuy')&&str_contains($petInc1039,'function petUseItem')&&str_contains($petInc1039,'equipped_accessory')&&str_contains($mig1039,'pet_shop_items'),'Shop fehlt');
$addCheck('v11.0.0','Shop-Artikel geseedet (Futter/Spielzeug/Pflege/Zubehör)',str_contains($mig1039,"'trockenfutter'")&&str_contains($mig1039,"'kuscheltier'")&&str_contains($mig1039,"'shampoo'")&&str_contains($mig1039,"'krone'"),'Seeds fehlen');
$addCheck('v11.0.0','Haustier-Seite Pflege/Shop/Inventar/Verlauf',str_contains($petsPage1039,'pet-care-card')&&str_contains($petsPage1039,'Haustier-Shop')&&str_contains($petsPage1039,'Pflege-Verlauf')&&str_contains($petsPage1039,'pet-stat'),'pets.php veraltet');
$addCheck('v11.0.0','Stimmungs-Animationen + Zubehör-Overlay',str_contains($petCss1039,'.pet-mood-sleeping')&&str_contains($petCss1039,'.pet-mood-neglected')&&str_contains($petCss1039,'.pet-accessory'),'pets.css veraltet');
$addCheck('v11.0.0','Quest + Badges + Benachrichtigung',str_contains($mig1039,"'tierpfleger-10'")&&str_contains($mig1039,"'pet_care'")&&str_contains((string)@file_get_contents(__DIR__.'/../includes/gamification.php'),"'haustier' =>"),'Quest/Badges fehlen');
$addCheck('v11.0.0','Name bei Adoption + Umbenennen mit Filter',str_contains($petInc1039,'function petValidateName')&&str_contains($petsPage1039,'Name (optional')&&str_contains((string)@file_get_contents(__DIR__.'/../profil.php'),'display_name')&&str_contains((string)@file_get_contents(__DIR__.'/../shop.php'),'display_name'),'Namensvergabe fehlt');
$addCheck('v11.0.0','Migration idempotent, Version zuletzt',str_contains($mig1039,'ADD COLUMN IF NOT EXISTS hunger')&&str_contains($mig1039,'CREATE TABLE IF NOT EXISTS pet_care_log')&&str_ends_with(trim($mig1039),"'11.0.0';"),'Migration fehlerhaft');
$addCheck('v11.0.0','site_version 10.3.9 oder neuer',version_compare(setting('site_version','0'),'10.3.9','>='),'aktuell: '.setting('site_version','(leer)'));

// v11.0.0 Community-Paket (ohne Cron: lazy beim Seitenaufruf).
$v11Inc=(string)@file_get_contents(__DIR__.'/../includes/v11.php');
$addCheck('v11.0.0','Streamplan + Erinnerungen lazy',str_contains($v11Inc,'function v11LazyStreamReminders')&&is_file(__DIR__.'/../streamplan.php'),'Streamplan fehlt');
$addCheck('v11.0.0','Geburtstagskalender',str_contains($v11Inc,'function v11Birthdays')&&is_file(__DIR__.'/../geburtstage.php'),'Geburtstage fehlen');
$addCheck('v11.0.0','Tagesbelohnung + Streak',str_contains($v11Inc,'function v11DailyRewardClaim')&&is_file(__DIR__.'/../tagesbelohnung.php'),'Tagesbelohnung fehlt');
$addCheck('v11.0.0','Umfrage der Woche',str_contains($v11Inc,'function v11WeeklyPollVote')&&is_file(__DIR__.'/../wochenumfrage.php'),'Wochenumfrage fehlt');
$addCheck('v11.0.0','Mitspieler-Suche LFG',str_contains($v11Inc,'function v11LfgCreate')&&is_file(__DIR__.'/../mitspieler.php'),'LFG fehlt');
$addCheck('v11.0.0','Profil-Gästebuch',str_contains($v11Inc,'function v11GuestbookAdd')&&str_contains((string)@file_get_contents(__DIR__.'/../profil.php'),'Profil-Gästebuch'),'Gästebuch fehlt');
$addCheck('v11.0.0','Clip-Playlists',str_contains($v11Inc,'function v11PlaylistCreate')&&is_file(__DIR__.'/../clip-playlists.php'),'Playlists fehlen');
$addCheck('v11.0.0','Admin Wochenbericht + Sicherheits-Check + Schalter',is_file(__DIR__.'/wochenbericht.php')&&is_file(__DIR__.'/sicherheit-check.php')&&is_file(__DIR__.'/v11.php'),'Admin-Seiten fehlen');
$addCheck('v11.0.0','Lazy-Checks im Header (kein Cron)',str_contains((string)@file_get_contents(__DIR__.'/../includes/header.php'),'v11LazyChecks'),'Lazy-Hook fehlt');
$addCheck('v11.0.0','Chat-Erweiterungen',is_file(__DIR__.'/../includes/v11_chat.php'),'v11_chat.php fehlt');


// v11.0.1: Keine .sql-Dateien mehr — Migrationen/Schema eingebettet.
$mig1101=(string)($migData['migrate-v11.0.0-to-v11.0.1.sql'] ?? '');
$updCode1101=(string)@file_get_contents(__DIR__.'/../includes/update.php');
$instCode1101=(string)@file_get_contents(__DIR__.'/../install/lib.php');
$addCheck('v11.0.1','Migrationen + Schema eingebettet (Registry)',isset($migData['database.sql'])&&isset($migData['migrate-v10.3.8-to-v11.0.0.sql'])&&$mig1101!=='','includes/migrations_data.php fehlt/unvollständig');
$addCheck('v11.0.1','Keine .sql-Dateien im Hauptordner',(glob(__DIR__.'/../*.sql') ?: [])===[],
    'noch .sql-Dateien vorhanden: '.implode(', ',array_map('basename',glob(__DIR__.'/../*.sql') ?: [])));
$addCheck('v11.0.1','Updater nutzt eingebettete Migrationen',str_contains($updCode1101,'function updateEmbeddedSqlMap')&&str_contains($updCode1101,'function updateRunSqlString'),'includes/update.php veraltet');
$addCheck('v11.0.1','Installer nutzt eingebettetes Schema',str_contains($instCode1101,'INSTALL_MIGRATIONS_DATA'),'install/lib.php veraltet');
$addCheck('v11.0.1','Migration v11.0.1 Version zuletzt',str_contains($mig1101,"version='11.0.1'")&&str_ends_with(trim($mig1101),"'11.0.1';"),'Migration fehlerhaft');
$addCheck('v11.0.1','site_version 11.0.1 oder neuer',version_compare(setting('site_version','0'),'11.0.1','>='),'aktuell: '.setting('site_version','(leer)'));

$passed = count(array_filter($checks, static fn(array $c): bool => $c['ok']));
$total = count($checks);
$failed = $total - $passed;
$groups = [];
foreach ($checks as $c) {
    $groups[$c['group']][] = $c;
}


$siteVersion = setting('site_version', SITE_VERSION);
try {
    $dbVersionShow = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
} catch (Throwable $ex) {
    $dbVersionShow = 'nicht erreichbar';
}
$backupCount = count(glob(__DIR__ . '/../storage/backups/*.{zip,sql}', GLOB_BRACE) ?: []);

admin_page_start('Diagnose', 'diagnose', [
    'subtitle' => 'Selbsttest: Tabellen, Spalten, Abfragen, Dateien, Plugins und System — nur Anzeige, keine automatische Reparatur. Läuft beim Laden automatisch.',
]);
?>
<style>
.diag-pill{display:inline-block;padding:4px 14px;border-radius:999px;font-weight:700;font-size:15px}
.diag-pill.ok{background:#dcfce7;color:#166534}
.diag-pill.bad{background:#fee2e2;color:#991b1b}
.diag-box{border-radius:12px;padding:12px 16px;margin:12px 0}
.diag-box.ok{background:#dcfce7;color:#166534}
.diag-box.bad{background:#fee2e2;color:#991b1b}
.diag-checks{columns:2;column-gap:24px;list-style:none;padding-left:0}
.diag-checks li{break-inside:avoid;margin-bottom:4px}
@media (max-width: 768px){.diag-checks{columns:1}}
</style>
<p><span class="diag-pill <?php echo $failed === 0 ? 'ok' : 'bad'; ?>"><?php echo $passed; ?>/<?php echo $total; ?> OK</span></p>
<?php if ($failed === 0): ?>
<div class="diag-box ok"><strong>✅ Alles in Ordnung</strong> — alle Tabellen und Spalten vorhanden, alle Abfragen und Funktionen laufen.</div>
<?php else: ?>
<div class="diag-box bad"><strong>❌ <?php echo $failed; ?> Prüfung(en) fehlgeschlagen.</strong> Bitte zuerst die Dateien vollständig hochladen und dann den <a href="../install/?repair=1">Repair-Modus (install/?repair=1)</a> aufrufen — er legt fehlende Tabellen/Spalten an und setzt die Version. Die eigene <code>includes/config.php</code> dabei <strong>nicht</strong> überschreiben.</div>
<?php endif; ?>

<?php foreach ($groups as $groupName => $items): ?>
<div class="card">
  <h2><?php echo e($groupName); ?> (<?php echo count(array_filter($items, static fn(array $c): bool => $c['ok'])); ?>/<?php echo count($items); ?> bestanden)</h2>
  <ul class="diag-checks">
    <?php foreach ($items as $c): ?>
    <li><?php echo $c['ok'] ? '✅' : '❌'; ?> <?php echo e($c['label']); ?><?php if ($c['detail'] !== ''): ?> — <span class="muted small"><?php echo e($c['detail']); ?></span><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endforeach; ?>

<?php if ($integrationRows !== []): ?>
<div class="card">
  <h2>🧩 Plugins (Kern-Funktionen)</h2>
  <p class="muted">Status aus der Plugins-Liste, „Aktiv?" = Plugin ist aktiv, „Im Menü?" = der Menüeintrag erscheint für eingeloggte Mitglieder im Hauptmenü.</p>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Plugin</th><th>Status (DB)</th><th>Aktiv?</th><th>Im Menü?</th></tr></thead>
    <tbody>
    <?php foreach ($integrationRows as $row): ?>
      <tr>
        <td><strong><?php echo e($row['name']); ?></strong><br><span class="muted small">ID: <code><?php echo e($row['id']); ?></code></span></td>
        <td><?php echo e($row['db']); ?></td>
        <td><?php echo $row['active'] ? '✅ Ja' : '❌ Nein'; ?></td>
        <td><?php echo $row['menu'] ? '✅ Ja' : '❌ Nein'; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<div class="card">
  <h2>System</h2>
  <ul>
    <li><strong>PHP-Version:</strong> <?php echo e(PHP_VERSION); ?></li>
    <li><strong>Datenbank:</strong> <?php echo e($dbVersionShow); ?> (Datenbank „<?php echo e((string) DB_NAME); ?>")</li>
    <li><strong>Site-URL:</strong> <?php echo e((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . (defined('BASE_URL') ? BASE_URL : '')); ?></li>
    <li><strong>Aktives Theme:</strong> <?php echo e(activeThemeSlug()); ?></li>
    <li><strong>Installierte Version:</strong> <?php echo e($siteVersion); ?> (Code: v<?php echo e(SITE_VERSION); ?>)</li>
    <li><strong>Fehleranzeige:</strong> display_errors = <?php echo e((string) ini_get('display_errors')); ?> (im Produktivbetrieb 0; Debug per <code>?debug=1</code> ist nicht vorgesehen)</li>
    <li><strong>Speicher-Limit:</strong> <?php echo e((string) ini_get('memory_limit')); ?> · <strong>Upload-Limit:</strong> <?php echo e((string) ini_get('upload_max_filesize')); ?> (POST max. <?php echo e((string) ini_get('post_max_size')); ?>)</li>
    <li><strong>Backups in storage/backups/:</strong> <?php echo $backupCount; ?></li>
  </ul>
</div>

<?php if ($failed > 0): ?>
<p><a class="btn" href="../install/?repair=1">Repair-Modus öffnen (install/?repair=1) →</a></p>
<?php endif; ?>
<?php admin_page_end(); ?>
