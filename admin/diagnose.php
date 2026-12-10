<?php
// v6.8 Admin: Diagnose-Selbsttest — prüft Tabellen, wichtige Spalten,
// zentrale Abfragen, zentrale Dateien/Funktionen, PHP-/DB-Version,
// Upload-Verzeichnisse und PHP-Erweiterungen. Nur Anzeige, KEINE
// automatische Reparatur — bei Fehlern führt der Link auf
// install/?repair=1. Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php'; // u. a. memberCan() (permissions.php)
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();

/** Alle Tabellen, die v6.8 erwartet (aus database.sql). */
function diagnoseExpectedTables(): array
{
    return ['admin_audit_log', 'announcements', 'articles', 'banned_ips', 'blocks', 'clips', 'email_blocklist', 'email_blocks_log', 'event_registrations', 'events', 'faq', 'feedback_likes', 'feedback_posts', 'flood_log', 'forum_categories', 'forum_posts', 'forum_topic_reads', 'forum_topics', 'friends', 'giveaway_entries', 'group_permissions', 'guestbook', 'ip_ban_hits', 'link_blocks', 'link_domains', 'links', 'login_attempts', 'login_history', 'member_favorites', 'member_groups', 'members', 'news_posts', 'newsletter_subscribers', 'notifications', 'password_resets', 'points_log', 'private_messages', 'profile_questions', 'profile_visitors', 'projects', 'quiz_questions', 'reports', 'rss_feeds', 'settings', 'shoutbox', 'squad_members', 'squad_memberships', 'squad_posts', 'squad_search', 'squads', 'stories', 'user_sessions', 'users', 'visitor_stats', 'wall_comment_likes', 'wall_comments', 'wall_likes', 'wall_posts', 'wall_reposts'];
}

$checks = []; // ['gruppe', 'label', ok(bool), 'detail']
$addCheck = static function (string $group, string $label, bool $ok, string $detail = '') use (&$checks): void {
    $checks[] = ['group' => $group, 'label' => $label, 'ok' => $ok, 'detail' => $detail];
};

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
    ['Shoutbox zählen', 'SELECT COUNT(*) FROM {shoutbox}'],
    ['Meldungen zählen', 'SELECT COUNT(*) FROM {reports}'],
    ['Einstellungen lesen', 'SELECT COUNT(*) FROM {settings}'],
    ['Gruppen + Berechtigungen lesen', 'SELECT COUNT(*) FROM {member_groups} g JOIN {group_permissions} p ON p.group_id = g.id'],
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
    ['includes/permissions.php', 'includes/permissions.php'],
    ['includes/community.php', 'includes/community.php'],
    ['includes/forum.php', 'includes/forum.php'],
    ['admin/features.php (v6.8)', 'admin/features.php'],
    ['admin/plugins.php (v6.8)', 'admin/plugins.php'],
    ['admin/bereinigung.php (v6.8)', 'admin/bereinigung.php'],
    ['admin/modlog.php (v6.8)', 'admin/modlog.php'],
    ['admin/diagnose.php (v6.8)', 'admin/diagnose.php'],
    ['themes/discord-night/style.css', 'themes/discord-night/style.css'],
    ['plugins/beispiel-plugin/plugin.php', 'plugins/beispiel-plugin/plugin.php'],
    ['database.sql', 'database.sql'],
    ['migrate-v6.7-to-v6.8.sql (v6.8)', 'migrate-v6.7-to-v6.8.sql'],
] as [$label, $rel]) {
    $ok = is_file(__DIR__ . '/../' . $rel);
    $addCheck('Dateien', 'Datei „' . $label . '"', $ok, $ok ? '' : 'fehlt — Paket unvollständig hochgeladen?');
}
foreach (['setting', 'featureEnabled', 'wordfilterCheck', 'memberCan', 'auditLog', 'activeThemeSlug', 'installedPlugins', 'recordVisit'] as $fn) {
    $addCheck('Dateien', 'Funktion ' . $fn . '()', function_exists($fn));
}

// --- PHP / DB / System ---
$addCheck('System', 'PHP-Version ≥ 8.0', version_compare(PHP_VERSION, '8.0.0', '>='), 'PHP ' . PHP_VERSION);
try {
    $dbVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $addCheck('System', 'Datenbank erreichbar', true, $dbVersion);
} catch (Throwable $ex) {
    $addCheck('System', 'Datenbank erreichbar', false, $ex->getMessage());
}
$addCheck('System', 'PHP-Erweiterung „zip" (Update-Manager, Plugin-/Theme-Upload)', extension_loaded('zip'), extension_loaded('zip') ? 'vorhanden' : 'fehlt — Update-Manager und ZIP-Uploads funktionieren nicht');
$addCheck('System', 'PHP-Erweiterung „curl" (Update-Prüfung)', extension_loaded('curl'), extension_loaded('curl') ? 'vorhanden' : 'fehlt — Update-Prüfung funktioniert nicht');
$addCheck('System', 'PDO MySQL-Treiber', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'vorhanden' : 'fehlt');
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
    $addCheck('System', 'Verzeichnis „' . $label . '" schreibbar', $ok, $ok ? '' : (is_dir($dir) ? 'nicht schreibbar (Dateirechte prüfen)' : 'fehlt'));
}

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
    'subtitle' => 'Selbsttest: Tabellen, Spalten, Abfragen, Dateien und System — nur Anzeige, keine automatische Reparatur.',
]);
?>
<p class="alert<?php echo $failed === 0 ? '' : ' alert-error'; ?>"><strong><?php echo $passed; ?>/<?php echo $total; ?> Prüfungen bestanden.</strong>
<?php if ($failed === 0): ?> Alles in Ordnung — die Seite ist vollständig eingerichtet.
<?php else: ?> <?php echo $failed; ?> Prüfung(en) fehlgeschlagen. Bitte zuerst die Dateien vollständig hochladen und dann den <a href="../install/?repair=1">Repair-Modus (install/?repair=1)</a> aufrufen — er legt fehlende Tabellen/Spalten an und setzt die Version. Die eigene <code>includes/config.php</code> dabei <strong>nicht</strong> überschreiben.<?php endif; ?></p>

<div class="card">
  <h2>Systemdaten</h2>
  <ul>
    <li><strong>Version:</strong> <?php echo e($siteVersion); ?> (Code: v<?php echo e(SITE_VERSION); ?>)</li>
    <li><strong>PHP:</strong> <?php echo e(PHP_VERSION); ?></li>
    <li><strong>Datenbank:</strong> <?php echo e($dbVersionShow); ?> (Datenbank „<?php echo e((string) DB_NAME); ?>")</li>
    <li><strong>Speicher-Limit:</strong> <?php echo e((string) ini_get('memory_limit')); ?> · <strong>Upload-Limit:</strong> <?php echo e((string) ini_get('upload_max_filesize')); ?> (POST max. <?php echo e((string) ini_get('post_max_size')); ?>)</li>
    <li><strong>Aktives Theme:</strong> <?php echo e(activeThemeSlug()); ?> · <strong>Backups in storage/backups/:</strong> <?php echo $backupCount; ?></li>
  </ul>
</div>

<?php foreach ($groups as $groupName => $items): ?>
<div class="card">
  <h2><?php echo e($groupName); ?> (<?php echo count(array_filter($items, static fn(array $c): bool => $c['ok'])); ?>/<?php echo count($items); ?> bestanden)</h2>
  <ul>
    <?php foreach ($items as $c): ?>
    <li><?php echo $c['ok'] ? '✅' : '❌'; ?> <?php echo e($c['label']); ?><?php if ($c['detail'] !== ''): ?> — <span class="muted small"><?php echo e($c['detail']); ?></span><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endforeach; ?>

<?php if ($failed > 0): ?>
<p><a class="btn" href="../install/?repair=1">Repair-Modus öffnen (install/?repair=1) →</a></p>
<?php endif; ?>
<?php admin_page_end(); ?>
