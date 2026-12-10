<?php
// v6.8 Admin: Plugin-Seite — bindet die Admin-Seite eines AKTIVEN Plugins
// ein (admin/plugin.php?plugin=<slug>). Liegt im Plugin-Ordner eine
// admin.php, wird diese geöffnet, sonst die plugin.php (altes Verhalten).
// Inaktive oder unbekannte Plugins öffnen nichts. Das Plugin läuft im
// Admin-Kontext (requireLogin, $pdo, admin_page_start/end stehen zur
// Verfügung).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/plugins.php';
require_once __DIR__ . '/../includes/member_auth.php'; // v7.3-Fix: Plugin-Adminseiten brauchen Member-Helfer (getMemberByUsername u. a.).
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();

$slug = normalizePluginSlug((string) ($_GET['plugin'] ?? ''));
$meta = $slug !== '' ? readPluginMeta($slug) : null;
if ($meta === null) {
    admin_page_start('Plugin', 'plugins', ['subtitle' => 'Unbekanntes Plugin.']);
    echo '<p class="alert alert-error">Plugin „' . e($slug) . '\" nicht gefunden.</p><p><a class="btn" href="plugins.php">← Zurück zum Plugin Manager</a></p>';
    admin_page_end();
    exit;
}
if (!isPluginActive($slug)) {
    admin_page_start('Plugin: ' . $meta['name'], 'plugins', ['subtitle' => 'Dieses Plugin ist deaktiviert.']);
    echo '<p class="alert alert-error">Das Plugin „' . e((string) $meta['name']) . '\" ist deaktiviert. Bitte zuerst unter <a href="plugins.php">System → Plugin Manager</a> aktivieren.</p>';
    admin_page_end();
    exit;
}
$file = pluginsDir() . '/' . $slug . '/admin.php';
if (!is_file($file)) {
    $file = pluginsDir() . '/' . $slug . '/plugin.php';
}
if (!is_file($file)) {
    admin_page_start('Plugin: ' . $meta['name'], 'plugins', ['subtitle' => 'Dieses Plugin hat keine Admin-Seite.']);
    echo '<p class="alert alert-error">Die Datei admin.php (oder plugin.php) fehlt im Plugin „' . e($slug) . '\".</p><p><a class="btn" href="plugins.php">← Zurück zum Plugin Manager</a></p>';
    admin_page_end();
    exit;
}
// $pdo, $meta und $slug stehen dem Plugin zur Verfügung.
$pdo = getPDO();
$pluginMeta = $meta;
$pluginSlug = $slug;
require $file;
