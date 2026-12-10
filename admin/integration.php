<?php
// v7.3 Admin: Plugin-Seite — öffnet die Admin-Seite eines AKTIVEN
// hochgeladenen Plugins (neues Format, integration.json mit admin_nav).
// Die Datei steht entweder per deploy-Mapping im Seiten-Root (z. B.
// admin/tickets.php) oder unter integrations/<id>/ (z. B. admin.php).
// Inaktive oder unbekannte Plugins öffnen nichts. Das Plugin läuft
// im Admin-Kontext (requireLogin, $pdo, admin_page_start/end stehen zur
// Verfügung). Für das alte Plugin-Format gibt es weiterhin
// admin/plugin.php?plugin=<slug>.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php'; // integrationen.php
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();

$id = normalizeIntegrationId((string) ($_GET['integration'] ?? ''));
$list = integrationList();
$entry = $id !== '' && isset($list[$id]) ? $list[$id] : null;
$rows = integrationDbRows();
$row = $id !== '' && isset($rows[$id]) ? $rows[$id] : null;

function integration_error_page(string $title, string $text): void
{
    admin_page_start($title, 'plugins', ['subtitle' => 'Plugin nicht gefunden oder deaktiviert.']);
    echo '<p class="alert alert-error">' . e($text) . '</p><p><a class="btn" href="plugins.php">← Zurück zum Plugin Manager</a></p>';
    admin_page_end();
    exit;
}

if ($entry === null || $entry['kind'] !== 'integration') {
    integration_error_page('Plugin', 'Plugin „' . $id . '" nicht gefunden.');
}
if ($entry['status'] !== 'aktiv') {
    integration_error_page('Plugin: ' . $entry['name'], 'Das Plugin „' . $entry['name'] . '" ist deaktiviert. Bitte zuerst unter System → Plugin Manager aktivieren.');
}
$meta = readIntegrationMeta($id);
$nav = [];
if ($meta !== null) {
    $nav = $meta['admin_nav'];
} elseif ($row !== null && !empty($row['admin_nav'])) {
    $nav = json_decode((string) $row['admin_nav'], true) ?: [];
}
$seite = (string) ($_GET['seite'] ?? '');
$file = null;
$label = (string) $entry['name'];
if ($nav !== []) {
    $chosen = null;
    foreach ($nav as $n) {
        if ($seite !== '' && (string) ($n['id'] ?? '') === $seite) {
            $chosen = $n;
            break;
        }
    }
    if ($chosen === null) {
        $chosen = $nav[0];
    }
    $label = (string) ($chosen['label'] ?? $label);
    $navFile = (string) ($chosen['file'] ?? '');
    $root = realpath(__DIR__ . '/..');
    $candidates = [];
    if ($root !== false) {
        $candidates[] = $root . '/' . $navFile;
    }
    $candidates[] = integrationsDir() . '/' . $id . '/' . $navFile;
    foreach ($candidates as $cand) {
        $real = realpath($cand);
        if ($real !== false && $root !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && str_ends_with($real, '.php')) {
            $file = $real;
            break;
        }
    }
} else {
    $file = realpath(integrationsDir() . '/' . $id . '/admin.php');
}
if ($file === null || !is_file($file)) {
    admin_page_start('Plugin: ' . $entry['name'], 'plugins', ['subtitle' => 'Diese Plugin hat keine Admin-Seite.']);
    echo '<p class="muted">Die Plugin „' . e($entry['name']) . '" ist aktiv, hat aber keine Admin-Seite (kein admin_nav-Eintrag und keine admin.php).</p><p><a class="btn" href="plugins.php">← Zurück zum Plugin Manager</a></p>';
    admin_page_end();
    exit;
}
// $pdo, $entry, $id und $nav stehen der Plugin zur Verfügung.
$pdo = getPDO();
$integrationMeta = $entry;
$integrationId = $id;
$integrationNav = $nav;
require $file;
