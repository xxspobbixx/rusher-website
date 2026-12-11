<?php
// v7.5: Plugin-Updates über das offizielle Plugin-Repository auf GitHub
// (Standard: xxspobbixx/rusher-website-plugins, ÖFFENTLICH — Prüfung und
// Download laufen IMMER ohne GitHub-Token, wie beim Update-Manager der
// Seite in includes/update.php). Jedes Plugin wird EINZELN aktualisiert,
// mit denselben sichtbaren Schritten wie beim Seiten-Update:
//   1 Backup des aktuellen Plugin-Ordners (storage/backups/)
//   2 Repo-ZIP herunterladen (codeload.github.com)
//   3 ZIP entpacken (nur der eine Plugin-Ordner)
//   4 plugin.json prüfen (Slug + Version müssen stimmen)
//   5 Dateien ersetzen (atomar: erst daneben legen, dann tauschen)
//   6 Fertig — installierte Version verifizieren, aufräumen
// Schlägt ein Schritt fehl, bleibt die alte Plugin-Version unverändert
// (bzw. wird aus dem Backup wiederhergestellt) — nie ein halb
// aktualisiertes Plugin. Einstellungen (plugin_<slug>_*) und der
// Aktiv-Status stehen in der Datenbank und bleiben erhalten.
//
// Host-Strategie (wichtig, Live-Erfahrung v6.7/v6.8): Florians Server
// erreicht release-assets.githubusercontent.com NICHT (Timeout), aber
// api.github.com und codeload.github.com funktionieren. Deshalb:
//   - Manifest plugins.json über die GitHub-API:
//     GET https://api.github.com/repos/<repo>/contents/plugins.json
//     (Antwort enthält die Datei base64-kodiert)
//   - Download als Repo-ZIP über codeload.github.com:
//     https://codeload.github.com/<repo>/zip/refs/heads/main
//     Daraus wird nur plugins/<slug>/ entnommen.
// raw.githubusercontent.com wird bewusst NICHT genutzt (nicht auf der
// Allowlist, auf dem Live-Server nie getestet). Die Allowlist ist
// dieselbe wie beim Seiten-Update (updateAllowedHosts()).
//
// Für lokale Tests darf die Basis per Konstante in config.php umgebogen
// werden (PLUGIN_UPDATE_API_BASE / PLUGIN_UPDATE_CODELOAD_BASE /
// PLUGIN_UPDATE_ALLOWED_HOSTS) — im Produktivbetrieb NICHT setzen.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/plugins.php';

define('PLUGIN_UPDATE_DEFAULT_REPO', 'xxspobbixx/rusher-website-plugins');
define('PLUGIN_UPDATE_CHECK_TTL', 3600); // 1 Stunde Cache für die Prüfung
define('PLUGIN_UPDATE_MAX_ZIP_BYTES', 50 * 1024 * 1024); // 50 MB Repo-ZIP
define('PLUGIN_UPDATE_DOWNLOAD_TIMEOUT', 120);

/** Schritte des Plugin-Updates (wie die 6 Schritte beim Seiten-Update). */
function pluginUpdateSteps(): array
{
    return [
        1 => 'Backup des aktuellen Plugin-Ordners anlegen',
        2 => 'Plugin-Repository von GitHub herunterladen',
        3 => 'ZIP entpacken (nur dieses Plugin)',
        4 => 'plugin.json prüfen (Slug + Version)',
        5 => 'Dateien ersetzen',
        6 => 'Prüfen und aufräumen',
    ];
}

/** Eingestelltes Plugin-Repository (owner/name), Standard aus der Konstante. */
function pluginUpdateRepo(): string
{
    $repo = trim(setting('plugin_update_repo', PLUGIN_UPDATE_DEFAULT_REPO));
    return pluginUpdateRepoValid($repo) ? $repo : PLUGIN_UPDATE_DEFAULT_REPO;
}

/** Repo-Format prüfen: genau "owner/name", nur GitHub-übliche Zeichen. */
function pluginUpdateRepoValid(string $repo): bool
{
    return preg_match('#^[A-Za-z0-9][A-Za-z0-9_.-]*/[A-Za-z0-9][A-Za-z0-9_.-]*$#', $repo) === 1;
}

/** API-Basis (Test-Override nur per Konstante in config.php). */
function pluginUpdateApiBase(): string
{
    if (defined('PLUGIN_UPDATE_API_BASE')) {
        return rtrim((string) PLUGIN_UPDATE_API_BASE, '/');
    }
    if (function_exists('updateApiBase')) {
        return updateApiBase();
    }
    return 'https://api.github.com';
}

/** codeload-Basis (Test-Override nur per Konstante in config.php). */
function pluginUpdateCodeloadBase(): string
{
    return defined('PLUGIN_UPDATE_CODELOAD_BASE')
        ? rtrim((string) PLUGIN_UPDATE_CODELOAD_BASE, '/')
        : 'https://codeload.github.com';
}

/**
 * Erlaubte Download-Hosts — dieselbe Allowlist wie beim Seiten-Update
 * (api.github.com + codeload.github.com sind die beiden Hosts, die der
 * Live-Server nachweislich erreicht; release-assets.* wird hier gar
 * nicht erst benutzt).
 */
function pluginUpdateAllowedHosts(): array
{
    if (defined('PLUGIN_UPDATE_ALLOWED_HOSTS') && is_array(PLUGIN_UPDATE_ALLOWED_HOSTS)) {
        return array_map('strval', PLUGIN_UPDATE_ALLOWED_HOSTS);
    }
    if (function_exists('updateAllowedHosts')) {
        return updateAllowedHosts();
    }
    return ['api.github.com', 'github.com', 'objects.githubusercontent.com', 'codeload.github.com', 'release-assets.githubusercontent.com'];
}

function pluginUpdateRootDir(): string
{
    return dirname(__DIR__);
}

function pluginUpdateBackupsDir(): string
{
    return pluginUpdateRootDir() . '/storage/backups';
}

function pluginUpdateUpdatesDir(): string
{
    return pluginUpdateRootDir() . '/storage/updates';
}

/** Backup-/Update-Ordner anlegen + .htaccess (kein Web-Zugriff). */
function pluginUpdateEnsureDirs(): void
{
    foreach ([pluginUpdateBackupsDir(), pluginUpdateUpdatesDir()] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n");
        }
    }
}

/** Ist $latest neuer als $current? (Versionsvergleich wie beim Seiten-Update.) */
function pluginUpdateVersionNewer(string $latest, string $current): bool
{
    return version_compare(ltrim(trim($latest), 'vV'), ltrim(trim($current), 'vV'), '>');
}

/**
 * Manifest plugins.json aus dem Plugin-Repository holen (GitHub-API,
 * ohne Token). Rückgabe: ['ok'=>bool, 'error'=>string,
 * 'plugins'=>[slug=>['slug','name','version','description','path']]]
 */
function pluginUpdateFetchManifest(): array
{
    $repo = pluginUpdateRepo();
    $url = pluginUpdateApiBase() . '/repos/' . $repo . '/contents/plugins.json';
    $headers = [
        'Accept: application/vnd.github+json',
        'User-Agent: rusher2510-website/' . SITE_VERSION,
        'X-GitHub-Api-Version: 2022-11-28',
    ];
    $body = null;
    $httpCode = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return ['ok' => false, 'error' => 'Netzwerkfehler beim Abruf des Plugin-Repositorys (' . $repo . '): ' . $curlError, 'plugins' => []];
        }
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => 15,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return ['ok' => false, 'error' => 'Netzwerkfehler beim Abruf des Plugin-Repositorys (' . $repo . ').', 'plugins' => []];
        }
        foreach (($http_response_header ?? []) as $h) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $h, $m) === 1) {
                $httpCode = (int) $m[1];
            }
        }
    }
    if ($httpCode === 404) {
        return ['ok' => false, 'error' => 'GitHub meldet HTTP 404: Das Plugin-Repository ' . $repo . ' oder die Datei plugins.json wurde nicht gefunden. Ist das Repository schon angelegt und öffentlich?', 'plugins' => []];
    }
    if ($httpCode === 401 || $httpCode === 403) {
        return ['ok' => false, 'error' => 'GitHub meldet HTTP ' . $httpCode . ' beim Abruf des Plugin-Repositorys (meist erreichtes API-Rate-Limit). Kein Token nötig — das Repository ist öffentlich. Bitte später erneut versuchen.', 'plugins' => []];
    }
    if ($httpCode !== 200) {
        return ['ok' => false, 'error' => 'GitHub meldet HTTP ' . $httpCode . ' beim Abruf des Plugin-Repositorys. Bitte später erneut versuchen.', 'plugins' => []];
    }
    $data = json_decode((string) $body, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Die GitHub-Antwort konnte nicht gelesen werden.', 'plugins' => []];
    }
    // Contents-API: Datei liegt base64-kodiert in 'content'.
    // (Falls die Antwort direkt das Manifest ist, wird es auch gelesen.)
    $manifest = null;
    if (isset($data['content']) && is_string($data['content'])) {
        $decoded = base64_decode(str_replace(["\n", "\r"], '', $data['content']), true);
        if (is_string($decoded)) {
            $manifest = json_decode($decoded, true);
        }
    } elseif (isset($data['plugins'])) {
        $manifest = $data;
    }
    if (!is_array($manifest) || !isset($manifest['plugins']) || !is_array($manifest['plugins'])) {
        return ['ok' => false, 'error' => 'Die Datei plugins.json im Plugin-Repository ist ungültig (kein "plugins"-Array).', 'plugins' => []];
    }
    $plugins = [];
    foreach ($manifest['plugins'] as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $slug = normalizePluginSlug((string) ($entry['slug'] ?? ''));
        if ($slug === '' || trim((string) ($entry['version'] ?? '')) === '') {
            continue;
        }
        $plugins[$slug] = [
            'slug' => $slug,
            'name' => (string) ($entry['name'] ?? $slug),
            'version' => (string) $entry['version'],
            'description' => (string) ($entry['description'] ?? ''),
            'path' => (string) ($entry['path'] ?? ('plugins/' . $slug)),
        ];
    }
    if ($plugins === []) {
        return ['ok' => false, 'error' => 'Die Datei plugins.json im Plugin-Repository enthält keine gültigen Plugins.', 'plugins' => []];
    }
    return ['ok' => true, 'error' => '', 'plugins' => $plugins];
}

/**
 * Plugin-Update-Prüfung mit 1-Stunden-Cache (settings:
 * plugin_update_last_check, plugin_update_manifest,
 * plugin_update_last_error). $force = true ignoriert den Cache
 * (Button „Nach Plugin-Updates suchen"). Audit-Log nur bei echtem
 * API-Abruf, nicht bei Cache-Treffern.
 */
function pluginUpdateCheck(bool $force = false): array
{
    $lastCheck = (int) setting('plugin_update_last_check', '0');
    $cachedRaw = setting('plugin_update_manifest', '');
    if (!$force && $cachedRaw !== '' && $lastCheck > 0 && (time() - $lastCheck) < PLUGIN_UPDATE_CHECK_TTL) {
        $cached = json_decode($cachedRaw, true);
        if (is_array($cached)) {
            return ['ok' => true, 'error' => '', 'plugins' => $cached, 'cached' => true, 'checked_at' => $lastCheck];
        }
    }
    $result = pluginUpdateFetchManifest();
    setSetting('plugin_update_last_check', (string) time());
    if ($result['ok']) {
        setSetting('plugin_update_manifest', json_encode($result['plugins'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        setSetting('plugin_update_last_error', '');
        $updates = pluginUpdateAvailable($result['plugins']);
        auditLog('plugin_update_pruefung', 'Plugin-Update-Prüfung: ' . count($result['plugins']) . ' Plugins im Repository ' . pluginUpdateRepo() . ', ' . count($updates) . ' Update(s) verfügbar.');
    } else {
        // Fehlgeschlagene Prüfung: Zeit + Fehler merken, damit die Seite
        // nicht bei jedem Aufruf neu anfragt. Altes Manifest bleibt.
        setSetting('plugin_update_last_error', $result['error']);
    }
    $result['cached'] = false;
    $result['checked_at'] = time();
    return $result;
}

/** Manifest nur aus dem Cache lesen (KEIN API-Aufruf). slug => Eintrag. */
function pluginUpdateCachedManifest(): array
{
    $raw = setting('plugin_update_manifest', '');
    if ($raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Verfügbare Updates: installierte Plugins, deren Version im Manifest
 * höher ist. Rückgabe: slug => ['installed'=>..., 'available'=>...,
 * 'name'=>...]
 */
function pluginUpdateAvailable(?array $manifest = null): array
{
    $manifest = $manifest ?? pluginUpdateCachedManifest();
    $out = [];
    foreach (installedPlugins() as $slug => $meta) {
        if (!isset($manifest[$slug])) {
            continue;
        }
        $available = (string) $manifest[$slug]['version'];
        if (pluginUpdateVersionNewer($available, (string) $meta['version'])) {
            $out[$slug] = [
                'name' => (string) $meta['name'],
                'installed' => (string) $meta['version'],
                'available' => $available,
            ];
        }
    }
    return $out;
}

/** Plugins aus dem Repository, die noch NICHT installiert sind. slug => Eintrag. */
function pluginUpdateNotInstalled(?array $manifest = null): array
{
    $manifest = $manifest ?? pluginUpdateCachedManifest();
    $installed = installedPlugins();
    $out = [];
    foreach ($manifest as $slug => $entry) {
        if (!isset($installed[$slug])) {
            $out[$slug] = $entry;
        }
    }
    return $out;
}

/** Verzeichnis rekursiv kopieren. */
function pluginUpdateCopyDir(string $src, string $dest): bool
{
    if (!is_dir($src)) {
        return false;
    }
    if (!is_dir($dest) && !@mkdir($dest, 0755, true)) {
        return false;
    }
    foreach (scandir($src) as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $from = $src . '/' . $entry;
        $to = $dest . '/' . $entry;
        if (is_dir($from)) {
            if (!pluginUpdateCopyDir($from, $to)) {
                return false;
            }
        } elseif (!@copy($from, $to)) {
            return false;
        }
    }
    return true;
}

/** Verzeichnis rekursiv löschen (nur unterhalb von $base). */
function pluginUpdateDeleteDir(string $dir, string $base): bool
{
    $realDir = realpath($dir);
    $realBase = realpath($base);
    if ($realDir === false || $realBase === false || $realDir === $realBase
        || !str_starts_with($realDir, $realBase . DIRECTORY_SEPARATOR)) {
        return false;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($realDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        if ($file->isDir()) {
            @rmdir($file->getPathname());
        } else {
            @unlink($file->getPathname());
        }
    }
    return @rmdir($realDir);
}

/**
 * Schritt 1: Backup des aktuellen Plugin-Ordners nach
 * storage/backups/plugin-<slug>-v<alt>-<Zeitstempel>/.
 * Bei Neuinstallation gibt es nichts zu sichern.
 */
function pluginUpdateStepBackup(array &$run): array
{
    pluginUpdateEnsureDirs();
    $slug = (string) $run['slug'];
    $src = pluginsDir() . '/' . $slug;
    if (!is_dir($src)) {
        $run['backup'] = '';
        return ['ok' => true, 'detail' => 'Neuinstallation — kein Backup nötig.'];
    }
    $oldVersion = (string) ($run['from_version'] ?? '0');
    $name = 'plugin-' . $slug . '-v' . $oldVersion . '-' . date('Y-m-d-His');
    $dest = pluginUpdateBackupsDir() . '/' . $name;
    if (!pluginUpdateCopyDir($src, $dest)) {
        return ['ok' => false, 'error' => 'Backup des Plugin-Ordners fehlgeschlagen (storage/backups/ beschreibbar?). Das Plugin wurde nicht verändert.'];
    }
    $run['backup'] = $name;
    return ['ok' => true, 'detail' => 'Backup ' . $name . ' angelegt (storage/backups/).'];
}

/**
 * Schritt 2: Repo-ZIP über codeload.github.com herunterladen
 * (Host-Allowlist wie beim Seiten-Update).
 */
function pluginUpdateStepDownload(array &$run): array
{
    pluginUpdateEnsureDirs();
    $repo = pluginUpdateRepo();
    $url = pluginUpdateCodeloadBase() . '/' . $repo . '/zip/refs/heads/main';
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (!in_array($host, pluginUpdateAllowedHosts(), true)) {
        return ['ok' => false, 'error' => 'Die Download-Adresse zeigt auf einen nicht erlaubten Host (' . $host . ').'];
    }
    $dest = pluginUpdateUpdatesDir() . '/plugin-repo-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
    $bytes = 0;
    if (function_exists('curl_init')) {
        $fp = @fopen($dest, 'wb');
        if ($fp === false) {
            return ['ok' => false, 'error' => 'Die Download-Datei konnte nicht angelegt werden (storage/updates/ beschreibbar?).'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => PLUGIN_UPDATE_DOWNLOAD_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['User-Agent: rusher2510-website/' . SITE_VERSION],
        ]);
        $ok = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        $effectiveHost = strtolower((string) parse_url((string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST));
        curl_close($ch);
        fclose($fp);
        if ($ok === false) {
            @unlink($dest);
            return ['ok' => false, 'error' => 'Download von codeload.github.com fehlgeschlagen: ' . $curlError];
        }
        if (!in_array($effectiveHost, pluginUpdateAllowedHosts(), true)) {
            @unlink($dest);
            return ['ok' => false, 'error' => 'Der Download wurde auf einen nicht erlaubten Host weitergeleitet (' . $effectiveHost . ').'];
        }
        if ($httpCode !== 200) {
            @unlink($dest);
            return ['ok' => false, 'error' => 'GitHub meldet HTTP ' . $httpCode . ' beim Download des Plugin-Repositorys (' . $repo . '). Ist das Repository angelegt, öffentlich und hat einen main-Branch?'];
        }
        $bytes = (int) filesize($dest);
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => 'User-Agent: rusher2510-website/' . SITE_VERSION,
            'timeout' => PLUGIN_UPDATE_DOWNLOAD_TIMEOUT,
            'ignore_errors' => true,
        ]]);
        $data = @file_get_contents($url, false, $ctx);
        if ($data === false) {
            return ['ok' => false, 'error' => 'Download von codeload.github.com fehlgeschlagen.'];
        }
        if (@file_put_contents($dest, $data) === false) {
            return ['ok' => false, 'error' => 'Die Download-Datei konnte nicht gespeichert werden (storage/updates/ beschreibbar?).'];
        }
        $bytes = strlen($data);
    }
    if ($bytes <= 0 || $bytes > PLUGIN_UPDATE_MAX_ZIP_BYTES) {
        @unlink($dest);
        return ['ok' => false, 'error' => 'Die heruntergeladene ZIP-Datei ist leer oder zu groß (' . $bytes . ' Bytes).'];
    }
    $run['zip'] = $dest;
    return ['ok' => true, 'detail' => 'Plugin-Repository heruntergeladen (' . number_format($bytes / 1024, 0, ',', '.') . ' KB).'];
}

/**
 * Schritt 3: Nur den Ordner plugins/<slug>/ aus dem Repo-ZIP in ein
 * Temp-Verzeichnis entpacken. Dateiregeln wie beim Plugin-Upload,
 * plus admin.php + README.md (die mitgelieferten Plugins haben eine
 * eigene Admin-Seite). Kein Pfad-Traversal, keine versteckten Dateien.
 */
function pluginUpdateStepExtract(array &$run): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Die PHP-Erweiterung „zip" fehlt auf dem Server — Plugin-Update ist nicht möglich.'];
    }
    $slug = (string) $run['slug'];
    $zipPath = (string) ($run['zip'] ?? '');
    $zip = new ZipArchive();
    if ($zipPath === '' || $zip->open($zipPath) !== true) {
        return ['ok' => false, 'error' => 'Die heruntergeladene ZIP-Datei ist kaputt oder kein ZIP-Archiv.'];
    }
    // codeload-ZIP: alles liegt unter einem Wurzelordner
    // (<repo>-main/plugins/<slug>/...). Den Plugin-Ordner darin finden.
    $prefix = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if (preg_match('#^[^/]+/plugins/' . preg_quote($slug, '#') . '/plugin\.json$#', $name) === 1) {
            $prefix = substr($name, 0, -strlen('plugin.json'));
            break;
        }
        if ($name === 'plugins/' . $slug . '/plugin.json') {
            $prefix = 'plugins/' . $slug . '/';
            break;
        }
    }
    if ($prefix === null) {
        $zip->close();
        return ['ok' => false, 'error' => 'Das Plugin „' . $slug . '" wurde im Plugin-Repository nicht gefunden (plugins/' . $slug . '/plugin.json fehlt).'];
    }
    $tmpDir = pluginUpdateUpdatesDir() . '/plugin-tmp-' . $slug . '-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(3));
    if (!@mkdir($tmpDir, 0755, true)) {
        $zip->close();
        return ['ok' => false, 'error' => 'Temp-Verzeichnis konnte nicht angelegt werden (storage/updates/ beschreibbar?).'];
    }
    $allowedExt = ['css', 'js', 'png', 'jpg', 'jpeg', 'webp', 'svg'];
    $files = 0;
    $totalSize = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if ($stat === false) {
            continue;
        }
        $name = (string) $stat['name'];
        if (!str_starts_with($name, $prefix) || str_ends_with($name, '/')) {
            continue;
        }
        $rel = substr($name, strlen($prefix));
        if ($rel === '' || str_contains($rel, '..') || str_starts_with($rel, '/')
            || str_starts_with(basename($rel), '.')) {
            $zip->close();
            pluginUpdateDeleteDir($tmpDir, pluginUpdateUpdatesDir());
            return ['ok' => false, 'error' => 'Ungültiger Dateipfad im Plugin-Paket: ' . $rel];
        }
        $parts = explode('/', $rel);
        if (count($parts) > 2 || (count($parts) === 2 && $parts[0] !== 'assets')) {
            $zip->close();
            pluginUpdateDeleteDir($tmpDir, pluginUpdateUpdatesDir());
            return ['ok' => false, 'error' => 'Nur Dateien im Stammverzeichnis und im Ordner „assets/" erlaubt: ' . $rel];
        }
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        $allowed = in_array($rel, ['plugin.php', 'admin.php', 'plugin.json', 'README.md'], true)
            || in_array($ext, $allowedExt, true);
        if (!$allowed) {
            $zip->close();
            pluginUpdateDeleteDir($tmpDir, pluginUpdateUpdatesDir());
            return ['ok' => false, 'error' => 'Dateityp nicht erlaubt: ' . $rel . ' (erlaubt: plugin.php, admin.php, plugin.json, README.md, .css, .js, .png, .jpg, .webp, .svg).'];
        }
        $totalSize += (int) $stat['size'];
        if ($totalSize > 10 * 1024 * 1024) {
            $zip->close();
            pluginUpdateDeleteDir($tmpDir, pluginUpdateUpdatesDir());
            return ['ok' => false, 'error' => 'Das Plugin-Paket ist zu groß (entpackt über 10 MB).'];
        }
        $content = $zip->getFromIndex($i);
        if (!is_string($content)) {
            $zip->close();
            pluginUpdateDeleteDir($tmpDir, pluginUpdateUpdatesDir());
            return ['ok' => false, 'error' => 'Datei konnte nicht entpackt werden: ' . $rel];
        }
        $target = $tmpDir . '/' . $rel;
        $targetDir = dirname($target);
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
            $zip->close();
            pluginUpdateDeleteDir($tmpDir, pluginUpdateUpdatesDir());
            return ['ok' => false, 'error' => 'Ordner konnte nicht angelegt werden: ' . $rel];
        }
        if (@file_put_contents($target, $content) === false) {
            $zip->close();
            pluginUpdateDeleteDir($tmpDir, pluginUpdateUpdatesDir());
            return ['ok' => false, 'error' => 'Datei konnte nicht geschrieben werden: ' . $rel];
        }
        $files++;
    }
    $zip->close();
    if ($files === 0) {
        pluginUpdateDeleteDir($tmpDir, pluginUpdateUpdatesDir());
        return ['ok' => false, 'error' => 'Das Plugin-Paket ist leer.'];
    }
    $run['tmp'] = $tmpDir;
    return ['ok' => true, 'detail' => 'Plugin entpackt (' . $files . ' Dateien).'];
}

/**
 * Schritt 4: plugin.json des Pakets prüfen — Slug muss stimmen,
 * Version muss die Zielversion aus dem Manifest sein und (beim
 * Update) neuer als die installierte.
 */
function pluginUpdateStepVerify(array &$run): array
{
    $slug = (string) $run['slug'];
    $tmpDir = (string) ($run['tmp'] ?? '');
    $jsonFile = $tmpDir . '/plugin.json';
    if (!is_file($jsonFile) || !is_file($tmpDir . '/plugin.php')) {
        return ['ok' => false, 'error' => 'Im Plugin-Paket fehlen plugin.json oder plugin.php.'];
    }
    $meta = json_decode((string) file_get_contents($jsonFile), true);
    if (!is_array($meta) || trim((string) ($meta['name'] ?? '')) === '') {
        return ['ok' => false, 'error' => 'Die plugin.json im Paket ist ungültig.'];
    }
    if (normalizePluginSlug((string) ($meta['slug'] ?? '')) !== $slug) {
        return ['ok' => false, 'error' => 'Slug stimmt nicht: Paket enthält „' . (string) ($meta['slug'] ?? '') . '", erwartet „' . $slug . '". Update abgebrochen, Plugin unverändert.'];
    }
    $version = (string) ($meta['version'] ?? '');
    if ($version === '') {
        return ['ok' => false, 'error' => 'Die plugin.json im Paket hat keine Version.'];
    }
    $target = (string) ($run['to_version'] ?? '');
    if ($target !== '' && version_compare(ltrim($version, 'vV'), ltrim($target, 'vV'), '!=')) {
        return ['ok' => false, 'error' => 'Version stimmt nicht: Paket ist v' . $version . ', im Manifest steht v' . $target . '. Update abgebrochen, Plugin unverändert.'];
    }
    $from = (string) ($run['from_version'] ?? '');
    if ($from !== '' && !pluginUpdateVersionNewer($version, $from)) {
        return ['ok' => false, 'error' => 'Die Paket-Version v' . $version . ' ist nicht neuer als die installierte v' . $from . '.'];
    }
    $run['to_version'] = $version;
    $run['name'] = (string) $meta['name'];
    return ['ok' => true, 'detail' => 'Paket geprüft: ' . $meta['name'] . ' v' . $version . ' (Slug stimmt).'];
}

/**
 * Schritt 5: Dateien atomar ersetzen — alten Ordner zur Seite
 * schieben, neuen an seine Stelle, bei Fehler zurückschieben.
 * Einstellungen + Aktiv-Status (Datenbank) bleiben unberührt.
 */
function pluginUpdateStepReplace(array &$run): array
{
    $slug = (string) $run['slug'];
    $tmpDir = (string) ($run['tmp'] ?? '');
    $dest = pluginsDir() . '/' . $slug;
    $oldDir = pluginsDir() . '/.' . $slug . '.old-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
    $hadOld = is_dir($dest);
    if ($hadOld && !@rename($dest, $oldDir)) {
        return ['ok' => false, 'error' => 'Der alte Plugin-Ordner konnte nicht zur Seite geschoben werden (Schreibrechte in plugins/?). Plugin unverändert.'];
    }
    if (!@rename($tmpDir, $dest)) {
        // Zurückrollen: alten Ordner wieder an seinen Platz.
        if ($hadOld) {
            @rename($oldDir, $dest);
        }
        return ['ok' => false, 'error' => 'Der neue Plugin-Ordner konnte nicht eingesetzt werden. Die alte Version wurde wiederhergestellt.'];
    }
    $run['tmp'] = '';
    if ($hadOld) {
        pluginUpdateDeleteDir($oldDir, pluginsDir());
    }
    return ['ok' => true, 'detail' => 'Dateien ersetzt (Einstellungen und Aktiv-Status bleiben erhalten).'];
}

/**
 * Schritt 6: Installierte Version verifizieren, Temp-ZIP löschen,
 * Audit-Log schreiben.
 */
function pluginUpdateStepFinish(array &$run): array
{
    $slug = (string) $run['slug'];
    $meta = readPluginMeta($slug);
    if ($meta === null) {
        return ['ok' => false, 'error' => 'Das Plugin konnte nach dem Ersetzen nicht gelesen werden. Das Backup liegt in storage/backups/' . (string) ($run['backup'] ?? '') . '.'];
    }
    if (version_compare(ltrim((string) $meta['version'], 'vV'), ltrim((string) $run['to_version'], 'vV'), '!=')) {
        return ['ok' => false, 'error' => 'Versionsprüfung fehlgeschlagen: installiert ist v' . $meta['version'] . ', erwartet v' . $run['to_version'] . '. Das Backup liegt in storage/backups/' . (string) ($run['backup'] ?? '') . '.'];
    }
    if (!empty($run['zip']) && is_file((string) $run['zip'])) {
        @unlink((string) $run['zip']);
    }
    $from = (string) ($run['from_version'] ?? '');
    if ($from !== '') {
        auditLog('plugin_aktualisiert', 'Plugin „' . $meta['name'] . '" (' . $slug . ') von v' . $from . ' auf v' . $meta['version'] . ' aktualisiert (Plugin-Repository ' . pluginUpdateRepo() . ', Backup ' . (string) ($run['backup'] ?? '-') . ').');
        return ['ok' => true, 'detail' => 'Plugin „' . $meta['name'] . '" ist jetzt auf v' . $meta['version'] . ' (vorher v' . $from . ').'];
    }
    auditLog('plugin_installiert', 'Plugin „' . $meta['name'] . '" (' . $slug . ') v' . $meta['version'] . ' aus dem Plugin-Repository ' . pluginUpdateRepo() . ' installiert.');
    return ['ok' => true, 'detail' => 'Plugin „' . $meta['name'] . '" v' . $meta['version'] . ' installiert — bitte unten aktivieren, wenn es laufen soll.'];
}

/** Einen Schritt ausführen (1–6). */
function pluginUpdateRunStep(array &$run, int $step): array
{
    return match ($step) {
        1 => pluginUpdateStepBackup($run),
        2 => pluginUpdateStepDownload($run),
        3 => pluginUpdateStepExtract($run),
        4 => pluginUpdateStepVerify($run),
        5 => pluginUpdateStepReplace($run),
        6 => pluginUpdateStepFinish($run),
        default => ['ok' => false, 'error' => 'Ungültiger Schritt.'],
    };
}

/** Lauf aufräumen (Temp-Ordner + ZIP löschen), Plugin bleibt wie es ist. */
function pluginUpdateCleanupRun(array $run): void
{
    if (!empty($run['tmp']) && is_dir((string) $run['tmp'])) {
        pluginUpdateDeleteDir((string) $run['tmp'], pluginUpdateUpdatesDir());
    }
    if (!empty($run['zip']) && is_file((string) $run['zip'])) {
        @unlink((string) $run['zip']);
    }
}

/**
 * Komplettes Plugin-Update / Neuinstallation in einem Durchlauf
 * (Fallback ohne JavaScript + „Alle Plugins aktualisieren").
 * Rückgabe: ['ok'=>bool, 'error'=>string, 'steps'=>[nr=>detail]]
 */
function pluginUpdateInstall(string $slug): array
{
    $slug = normalizePluginSlug($slug);
    if ($slug === '') {
        return ['ok' => false, 'error' => 'Ungültiges Plugin.', 'steps' => []];
    }
    $manifest = pluginUpdateCachedManifest();
    $installed = readPluginMeta($slug);
    $run = [
        'slug' => $slug,
        'name' => (string) ($manifest[$slug]['name'] ?? $installed['name'] ?? $slug),
        'from_version' => $installed !== null ? (string) $installed['version'] : '',
        'to_version' => (string) ($manifest[$slug]['version'] ?? ''),
        'backup' => '',
        'zip' => '',
        'tmp' => '',
    ];
    $done = [];
    foreach (array_keys(pluginUpdateSteps()) as $step) {
        $result = pluginUpdateRunStep($run, (int) $step);
        if (!$result['ok']) {
            pluginUpdateCleanupRun($run);
            auditLog('plugin_update_fehlgeschlagen', 'Plugin-Update „' . $slug . '" fehlgeschlagen in Schritt ' . $step . ': ' . $result['error']);
            return ['ok' => false, 'error' => $result['error'], 'steps' => $done, 'failed_step' => (int) $step];
        }
        $done[(int) $step] = (string) $result['detail'];
    }
    return ['ok' => true, 'error' => '', 'steps' => $done];
}
