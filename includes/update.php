<?php
// v6.6: Update-Manager — GitHub-Release-Prüfung, Backup (DB + Dateien),
// Update-Installation per Button und Wiederherstellung aus einem Backup.
// Nur PHP / PDO / ZipArchive / cURL, keine externen Libs.
// v6.7: Das Repo ist ÖFFENTLICH (xxspobbixx/rusher-website) — Prüfung
// und ZIP-Download laufen IMMER ohne GitHub-Token. Es gibt keine
// Token-Logik mehr in dieser Datei (kein Token-Feld, kein
// Authorization-Header, kein Token in den Einstellungen).
// Für lokale Tests darf die API-Basis per Konstante umgebogen werden
// (UPDATE_GITHUB_API_BASE / UPDATE_GITHUB_ALLOWED_HOSTS in config.php)
// — im Produktivbetrieb NICHT setzen.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

define('UPDATE_GITHUB_REPO', 'xxspobbixx/rusher-website');
define('UPDATE_CHECK_TTL', 3600); // 1 Stunde Cache für die Release-Prüfung
define('UPDATE_MAX_ZIP_BYTES', 50 * 1024 * 1024); // 50 MB
define('UPDATE_DOWNLOAD_TIMEOUT', 120); // Sekunden je Download-Schritt (v6.9-Fix: 30 s war auf langsamen Servern zu knapp)

/** API-Basis (Test-Override nur per Konstante in config.php). */
function updateApiBase(): string
{
    return defined('UPDATE_GITHUB_API_BASE') ? (string) UPDATE_GITHUB_API_BASE : 'https://api.github.com';
}

/** Erlaubte Download-Hosts (Test-Override nur per Konstante). */
function updateAllowedHosts(): array
{
    if (defined('UPDATE_GITHUB_ALLOWED_HOSTS') && is_array(UPDATE_GITHUB_ALLOWED_HOSTS)) {
        return array_map('strval', UPDATE_GITHUB_ALLOWED_HOSTS);
    }
    // api.github.com = Release-API + Asset-API, github.com = öffentlicher
    // Download-Link, objects.githubusercontent.com = Ziel der Weiterleitung
    // beim Asset-Download (Azure-Blob), codeload.github.com = ZIP-Archiv.
    // v6.8-BUGFIX: GitHubs browser_download_url leitet auf
    // release-assets.githubusercontent.com weiter (Release-Assets auf
    // GitHubs eigenem CDN) — ohne diesen Host brach der Update-Manager
    // in Schritt 2 (Download) ab: „Die Adresse zeigt auf einen nicht
    // erlaubten Host (release-assets.githubusercontent.com)". Der Fehler
    // war auch in v6.6/v6.7 drin; der Mock-Test zeigte nur auf
    // objects.githubusercontent.com und hat ihn deshalb nicht gefunden.
    return ['api.github.com', 'github.com', 'objects.githubusercontent.com', 'codeload.github.com', 'release-assets.githubusercontent.com'];
}

/** Wurzel der Seite (Ordner über includes/). */
function updateRootDir(): string
{
    return dirname(__DIR__);
}

function updateBackupsDir(): string
{
    return updateRootDir() . '/storage/backups';
}

function updateUpdatesDir(): string
{
    return updateRootDir() . '/storage/updates';
}

/** Backup-/Update-Ordner anlegen + .htaccess (kein Web-Zugriff). */
function updateEnsureDirs(): void
{
    foreach ([updateBackupsDir(), updateUpdatesDir()] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n");
        }
    }
}

/** 'v6.6' -> '6.6' (für version_compare). */
function updateReleaseVersion(string $tag): string
{
    return ltrim(trim($tag), 'vV');
}

/** Ist $latest neuer als $current? */
function updateVersionNewer(string $latest, string $current): bool
{
    return version_compare(updateReleaseVersion($latest), updateReleaseVersion($current), '>');
}

/**
 * Wirksam installierte Version: die KLEINERE aus config.php
 * (SITE_VERSION) und Datenbank (settings.site_version). Hintergrund
 * v10.2.1: Beim direkten Sprung v10.0.0 -> v10.2.0 wurden die Dateien
 * kopiert, die Migration lief aber nur fuer den letzten Schritt — DB
 * blieb v10.0.0, Dateien zeigten v10.2.0. Wer nur die config-Version
 * vergleicht, sieht dann kein Update mehr und die fehlenden Tabellen
 * (v10.1) bleiben fuer immer weg. Mit der kleineren Version wird das
 * Reparatur-Update angeboten und die Kette ab der DB-Version gefahren.
 */
function updateEffectiveInstalledVersion(): string
{
    $cfg = updateReleaseVersion(SITE_VERSION);
    $db = '';
    try {
        $db = updateReleaseVersion((string) setting('site_version', ''));
    } catch (Throwable) {
        $db = '';
    }
    if ($db === '' || preg_match('/^[0-9]+(\.[0-9]+)*$/', $db) !== 1) {
        return $cfg;
    }
    return version_compare($db, $cfg, '<') ? $db : $cfg;
}

/**
 * v11.0.1: Veraltete .sql-Dateien im Hauptordner entfernen.
 * Migrationen/Schema liegen eingebettet in includes/migrations_data.php;
 * beim Update kopierte Dateien loeschen die alten database.sql /
 * migrate-*.sql auf dem Server nicht von selbst. Nur diese beiden
 * Muster im Wurzelordner, nichts anderes. Rueckgabe: Anzahl.
 */
function updateRemoveObsoleteSqlFiles(): int
{
    $removed = 0;
    $root = updateRootDir();
    $candidates = array_merge(
        glob($root . '/migrate-*.sql') ?: [],
        is_file($root . '/database.sql') ? [$root . '/database.sql'] : []
    );
    foreach ($candidates as $file) {
        if (is_file($file) && @unlink($file)) {
            $removed++;
        }
    }
    return $removed;
}

/**
 * v11.0.1: Eingebettete Migrationen aus einem Paket lesen.
 * Die SQL-Texte liegen in includes/migrations_data.php (Map
 * Dateiname => SQL), nicht mehr als .sql-Dateien im Hauptordner.
 * Rueckgabe: Map Name => SQL (leer, wenn das Paket keine Registry
 * hat — dann greift der alte Datei-Fallback fuer Alt-Pakete).
 */
function updateEmbeddedSqlMap(string $packageRoot): array
{
    static $cache = [];
    $root = rtrim($packageRoot, '/');
    if (isset($cache[$root])) {
        return $cache[$root];
    }
    $map = [];
    $file = $root . '/includes/migrations_data.php';
    if (is_file($file)) {
        $data = include $file;
        if (is_array($data)) {
            foreach ($data as $name => $sql) {
                if (is_string($name) && is_string($sql) && $sql !== '') {
                    $map[$name] = $sql;
                }
            }
        }
    }
    $cache[$root] = $map;
    return $map;
}

/** Einzelne eingebettete Migration aus einem Paket (oder null). */
function updateEmbeddedMigrationSql(string $packageRoot, string $name): ?string
{
    $map = updateEmbeddedSqlMap($packageRoot);
    return $map[$name] ?? null;
}

/**
 * Migrations-KETTE von $from nach $target aus den eingebetteten
 * Migrationen (includes/migrations_data.php, v11.0.1; Alt-Pakete:
 * migrate-vA-to-vB.sql-Dateien) im Paket bauen (v10.2.1-Fix: vorher wurde nur EINE Datei gesucht —
 * migrate-v{from}-to-v{target}.sql bzw. irgendeine *-to-v{target} —,
 * beim Ueberspringen von Versionen fehlten dadurch alle Zwischen-
 * Migrationen). Gewaehlt wird je Schritt die Datei mit dem groessten
 * Fortschritt (hoechstes B <= Ziel); so entsteht z. B. fuer
 * 10.0.0 -> 10.2.1 die Kette 10.0.0->10.1.0, 10.1.0->10.2.0,
 * 10.2.0->10.2.1. Rueckgabe: Liste absoluter Pfade in Reihenfolge,
 * leer wenn keine Kette existiert (Aufrufer faellt dann auf die
 * kumulative Direkt-Migration *-to-v{target} zurueck).
 * Rueckgabe-Eintraege: ['name'=>..., 'sql'=>?string, 'path'=>?string].
 */
function updateMigrationChain(string $packageRoot, string $from, string $target): array
{
    $from = updateReleaseVersion($from);
    $target = updateReleaseVersion($target);
    if ($from === '' || version_compare($from, $target, '>=')) {
        return [];
    }
    $edges = [];
    // v11.0.1: eingebettete Migrationen zuerst …
    foreach (updateEmbeddedSqlMap($packageRoot) as $name => $sql) {
        if (preg_match('/^migrate-v([0-9]+(?:\.[0-9]+)*)-to-v([0-9]+(?:\.[0-9]+)*)\.sql$/', $name, $m) === 1
            && version_compare($m[2], $m[1], '>')
            && version_compare($m[2], $target, '<=')) {
            $edges[$m[1]][] = ['to' => $m[2], 'name' => $name, 'sql' => $sql, 'path' => null];
        }
    }
    // … Alt-Pakete mit .sql-Dateien weiter unterstuetzen.
    foreach (glob(rtrim($packageRoot, '/') . '/migrate-v*-to-v*.sql') ?: [] as $file) {
        if (preg_match('/migrate-v([0-9]+(?:\.[0-9]+)*)-to-v([0-9]+(?:\.[0-9]+)*)\.sql$/', basename($file), $m) === 1
            && version_compare($m[2], $m[1], '>')
            && version_compare($m[2], $target, '<=')
            && !isset($edges[$m[1]]) ) {
            $edges[$m[1]][] = ['to' => $m[2], 'name' => basename($file), 'sql' => null, 'path' => $file];
        }
    }
    $chain = [];
    $current = $from;
    $guard = 0;
    while (version_compare($current, $target, '<') && $guard++ < 100) {
        $options = $edges[$current] ?? [];
        if ($options === []) {
            return [];
        }
        usort($options, static fn(array $a, array $b): int => version_compare($b['to'], $a['to']));
        $next = $options[0];
        $chain[] = ['name' => $next['name'], 'sql' => $next['sql'], 'path' => $next['path']];
        $current = $next['to'];
    }
    return $current === $target ? $chain : [];
}

/**
 * Neuestes Release von der GitHub-API holen — IMMER ohne Token, weil
 * das Repo öffentlich ist (xxspobbixx/rusher-website).
 * WICHTIG: Es wird die Release-LISTE (/releases) gelesen, NICHT
 * /releases/latest — /latest liefert per GitHub-Definition KEINE
 * Pre-Releases zurück (v6.6 war ein Pre-Release und wäre über /latest
 * nie gefunden worden; v6.7 ist ein normales Release). Aus der Liste
 * wird das Release mit der höchsten Version genommen, das ein
 * rusher-website-vX.Y.zip-Asset hat.
 * Rückgabe: ['ok'=>bool, 'error'=>string, 'code'=>string, 'release'=>?array]
 * code: '' | 'kein_release' | 'netzwerk'
 * Das Release-Array enthält tag_name, name, published_at, body, html_url
 * und assets (je name + browser_download_url + url).
 */
function updateFetchLatestRelease(?string $apiUrl = null): array
{
    $url = ($apiUrl ?? updateApiBase()) . '/repos/' . UPDATE_GITHUB_REPO . '/releases?per_page=10';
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
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return ['ok' => false, 'error' => 'Netzwerkfehler beim Abruf der GitHub-API: ' . $curlError, 'code' => 'netzwerk', 'release' => null];
        }
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => 10,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return ['ok' => false, 'error' => 'Netzwerkfehler beim Abruf der GitHub-API (file_get_contents schlug fehl).', 'code' => 'netzwerk', 'release' => null];
        }
        foreach (($http_response_header ?? []) as $h) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $h, $m) === 1) {
                $httpCode = (int) $m[1];
            }
        }
    }
    if ($httpCode === 401 || $httpCode === 403) {
        // Das Repo ist öffentlich — 401/403 heißt hier fast immer:
        // GitHub-API-Rate-Limit erreicht. Kein Token nötig, einfach
        // später erneut versuchen (Cache: max. 1 Stunde).
        return ['ok' => false, 'error' => 'GitHub meldet HTTP ' . $httpCode . ' beim Abruf der Releases (meist erreichtes API-Rate-Limit). Kein Token nötig — das Repo ist öffentlich. Bitte später erneut versuchen.', 'code' => 'netzwerk', 'release' => null];
    }
    if ($httpCode === 404) {
        return ['ok' => false, 'error' => 'GitHub meldet HTTP 404: Kein Release gefunden (Repo ' . UPDATE_GITHUB_REPO . ' oder Release existiert nicht).', 'code' => 'kein_release', 'release' => null];
    }
    if ($httpCode !== 200) {
        return ['ok' => false, 'error' => 'GitHub meldet HTTP ' . $httpCode . ' beim Abruf der Releases. Bitte später erneut versuchen.', 'code' => 'netzwerk', 'release' => null];
    }
    $data = json_decode((string) $body, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Die GitHub-Antwort konnte nicht gelesen werden.', 'code' => 'netzwerk', 'release' => null];
    }
    if ($data === []) {
        return ['ok' => false, 'error' => 'GitHub meldet: Noch kein Release im Repo ' . UPDATE_GITHUB_REPO . ' vorhanden.', 'code' => 'kein_release', 'release' => null];
    }
    // Neuestes Release mit ZIP-Asset und höchster Version nehmen
    // (Pre-Releases eingeschlossen — v6.6 war ein Pre-Release,
    // v6.7 ist ein normales Release).
    $best = null;
    $first = null;
    foreach ($data as $rel) {
        if (!is_array($rel) || empty($rel['tag_name'])) {
            continue;
        }
        if ($first === null) {
            $first = $rel;
        }
        if (updateFindReleaseAsset($rel) === null) {
            continue;
        }
        if ($best === null || version_compare(updateReleaseVersion((string) $rel['tag_name']), updateReleaseVersion((string) $best['tag_name']), '>')) {
            $best = $rel;
        }
    }
    $release = $best ?? $first;
    if ($release === null) {
        return ['ok' => false, 'error' => 'Die GitHub-Antwort enthält kein lesbares Release.', 'code' => 'kein_release', 'release' => null];
    }
    return ['ok' => true, 'error' => '', 'code' => '', 'release' => $release];
}

/**
 * Update-Prüfung mit 1-Stunden-Cache (settings: update_last_check,
 * update_latest_version; volles Release-JSON in storage/updates/latest.json).
 * $force = true ignoriert den Cache. Schreibt KEIN Audit-Log bei
 * Cache-Treffern — nur bei einem echten API-Abruf.
 */
function updateCheckLatest(bool $force = false): array
{
    updateEnsureDirs();
    $lastCheck = (int) setting('update_last_check', '0');
    $cachedTag = setting('update_latest_version', '');
    $cacheFile = updateUpdatesDir() . '/latest.json';
    if (!$force && $cachedTag !== '' && $lastCheck > 0 && (time() - $lastCheck) < UPDATE_CHECK_TTL && is_file($cacheFile)) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached) && ($cached['tag_name'] ?? '') === $cachedTag) {
            return ['ok' => true, 'error' => '', 'code' => '', 'release' => $cached, 'cached' => true, 'checked_at' => $lastCheck];
        }
    }
    $result = updateFetchLatestRelease(); // v6.7: immer ohne Token (Repo öffentlich).
    if ($result['ok'] && is_array($result['release'])) {
        setSetting('update_last_check', (string) time());
        setSetting('update_latest_version', (string) $result['release']['tag_name']);
        @file_put_contents($cacheFile, json_encode($result['release'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $result['cached'] = false;
        $result['checked_at'] = time();
        auditLog('update_pruefung', 'Update-Prüfung: neueste Version ' . $result['release']['tag_name'] . ' (aktuell v' . SITE_VERSION . ').');
    } else {
        // Fehlgeschlagene Prüfung: Zeit trotzdem merken, damit das
        // Dashboard nicht bei jedem Aufruf neu anfragt.
        setSetting('update_last_check', (string) time());
        $result['cached'] = false;
        $result['checked_at'] = time();
    }
    return $result;
}

/** Nur aus dem Cache lesen (für das Dashboard — KEIN API-Aufruf). */
function updateCachedLatestNewer(): ?string
{
    $tag = setting('update_latest_version', '');
    if ($tag === '') {
        return null;
    }
    return updateVersionNewer($tag, SITE_VERSION) ? $tag : null;
}

/** Asset rusher-website-vX.Y.zip aus einem Release suchen. */
function updateFindReleaseAsset(array $release): ?array
{
    $tag = (string) ($release['tag_name'] ?? '');
    $want = 'rusher-website-' . updateReleaseVersion($tag) . '.zip';
    foreach (($release['assets'] ?? []) as $asset) {
        if (($asset['name'] ?? '') === $want) {
            return $asset;
        }
    }
    // Fallback: erstes .zip-Asset, dessen Name mit rusher-website- beginnt.
    foreach (($release['assets'] ?? []) as $asset) {
        $name = (string) ($asset['name'] ?? '');
        if (str_starts_with($name, 'rusher-website-') && str_ends_with($name, '.zip')) {
            return $asset;
        }
    }
    return null;
}

/** SQL-Dump der Datenbank erzeugen (Struktur + Daten, per PHP — kein
 * mysqldump nötig). WICHTIG: Enthält die bcrypt-Passwort-Hashes!
 * Gleiche Logik wie früher in admin/export.php — jetzt hier, damit
 * Export-Download und Update-Backup denselben Dump erzeugen. */
function updateGenerateSqlDump(PDO $pdo): string
{
    $out = '';
    $out .= '-- rusher-website v' . SITE_VERSION . " — Datenbank-Backup\n";
    $out .= '-- Erstellt: ' . date('Y-m-d H:i:s') . "\n";
    $out .= "-- ACHTUNG: Enthält die Mitglieder-Passwort-Hashes (bcrypt) — Datei sicher aufbewahren!\n\n";
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
    $tableCount = 0;
    $rowCount = 0;
    foreach ($tables as $t) {
        $table = (string) $t[0];
        $safeTable = str_replace('`', '', $table);
        $create = $pdo->query('SHOW CREATE TABLE `' . $safeTable . '`')->fetch();
        if ($create === false) {
            continue;
        }
        $createSql = (string) ($create['Create Table'] ?? '');
        $out .= '-- Tabelle: ' . $table . "\n";
        $out .= 'DROP TABLE IF EXISTS `' . $table . "`;\n";
        $out .= $createSql . ";\n\n";
        $rows = $pdo->query('SELECT * FROM `' . $safeTable . '`')->fetchAll(PDO::FETCH_NUM);
        if ($rows !== []) {
            $colNames = [];
            $stmtCols = $pdo->query('SHOW COLUMNS FROM `' . $safeTable . '`')->fetchAll();
            foreach ($stmtCols as $c) {
                $colNames[] = '`' . $c['Field'] . '`';
            }
            $colList = implode(', ', $colNames);
            foreach ($rows as $row) {
                $vals = [];
                foreach ($row as $v) {
                    $vals[] = $v === null ? 'NULL' : $pdo->quote((string) $v);
                }
                $out .= 'INSERT INTO `' . $table . '` (' . $colList . ') VALUES (' . implode(', ', $vals) . ");\n";
                $rowCount++;
            }
            $out .= "\n";
        }
        $tableCount++;
    }
    $out .= '-- Backup fertig: ' . $tableCount . ' Tabellen, ' . $rowCount . " Datensätze.\n";
    return $out;
}

/** Basisname für ein Backup, z. B. backup-v6.5-2026-12-10-003015.
 * v6.9-Fix: sekundengenau (vorher nur minutengenau) — sonst hätte ein
 * zweites Backup in derselben Minute das erste still überschrieben. */
function updateBackupBaseName(string $version): string
{
    return 'backup-v' . updateReleaseVersion($version) . '-' . date('Y-m-d-His');
}

/** Datenbank-Backup als .sql-Datei in storage/backups/ anlegen. */
function updateCreateDbBackup(PDO $pdo, ?string $baseName = null): array
{
    updateEnsureDirs();
    $base = $baseName ?? updateBackupBaseName(SITE_VERSION);
    $file = updateBackupsDir() . '/' . $base . '.sql';
    $sql = updateGenerateSqlDump($pdo);
    $written = @file_put_contents($file, $sql);
    if ($written === false) {
        return ['ok' => false, 'error' => 'Datenbank-Backup konnte nicht geschrieben werden (' . $file . '). Dateirechte von storage/backups/ prüfen.', 'file' => '', 'bytes' => 0];
    }
    return ['ok' => true, 'error' => '', 'file' => $base . '.sql', 'bytes' => (int) $written];
}

/** Datei-Backup als ZIP der gesamten Installation (ohne cache/,
 * ohne .git, ohne storage/backups/ und storage/updates/ selbst;
 * uploads/ wird MITgenommen). */
function updateCreateFileBackup(?string $baseName = null): array
{
    updateEnsureDirs();
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Die PHP-Erweiterung „zip" (ZipArchive) fehlt auf diesem Server. Bitte in der php.ini aktivieren (z. B. php-zip installieren), sonst kann kein Datei-Backup angelegt werden.', 'file' => '', 'bytes' => 0, 'files' => 0];
    }
    $base = $baseName ?? updateBackupBaseName(SITE_VERSION);
    $file = updateBackupsDir() . '/' . $base . '.zip';
    $root = updateRootDir();
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return ['ok' => false, 'error' => 'Datei-Backup konnte nicht angelegt werden (' . $file . '). Dateirechte von storage/backups/ prüfen.', 'file' => '', 'bytes' => 0, 'files' => 0];
    }
    $skipDirs = ['cache', '.git', 'storage/backups', 'storage/updates'];
    $count = 0;
    $skipped = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $item) {
        $rel = str_replace('\\', '/', substr($item->getPathname(), strlen($root) + 1));
        // storage/backups/ und storage/updates/ dürfen nicht in sich selbst landen.
        if ($rel === 'storage/backups' || str_starts_with($rel, 'storage/backups/')
            || $rel === 'storage/updates' || str_starts_with($rel, 'storage/updates/')) {
            continue;
        }
        if ($item->isDir()) {
            if (in_array($rel, $skipDirs, true)) {
                continue; // Kinder werden unten über den Pfad-Präfix übersprungen.
            }
            $zip->addEmptyDir($rel);
            continue;
        }
        // Dateien unter cache/ oder .git überspringen.
        $parts = explode('/', $rel);
        if ($parts[0] === 'cache' || $parts[0] === '.git') {
            continue;
        }
        if (!$zip->addFile($item->getPathname(), $rel)) {
            $skipped++;
            continue;
        }
        $count++;
    }
    $zip->close();
    if (!is_file($file) || filesize($file) === 0) {
        return ['ok' => false, 'error' => 'Datei-Backup ist leer oder fehlt (' . $file . ').', 'file' => '', 'bytes' => 0, 'files' => 0];
    }
    return ['ok' => true, 'error' => '', 'file' => $base . '.zip', 'bytes' => (int) filesize($file), 'files' => $count, 'skipped' => $skipped];
}

/** Beide Backups in einem Rutsch (Pflicht-Schritt vor jedem Update). */
function updateCreateFullBackup(PDO $pdo): array
{
    $base = updateBackupBaseName(SITE_VERSION);
    $db = updateCreateDbBackup($pdo, $base);
    if (!$db['ok']) {
        return ['ok' => false, 'error' => $db['error'], 'base' => $base, 'db' => $db, 'files' => ['ok' => false, 'error' => '', 'file' => '', 'bytes' => 0, 'files' => 0]];
    }
    $files = updateCreateFileBackup($base);
    if (!$files['ok']) {
        return ['ok' => false, 'error' => $files['error'], 'base' => $base, 'db' => $db, 'files' => $files];
    }
    auditLog('update_backup', 'Backup angelegt: ' . $base . '.sql (' . $db['bytes'] . ' Bytes) + ' . $base . '.zip (' . $files['bytes'] . ' Bytes, ' . $files['files'] . ' Dateien).');
    return ['ok' => true, 'error' => '', 'base' => $base, 'db' => $db, 'files' => $files];
}

/** Alle Backups in storage/backups/ auflisten (neueste zuerst). */
function updateListBackups(): array
{
    updateEnsureDirs();
    $out = [];
    foreach (glob(updateBackupsDir() . '/backup-v*.{sql,zip}', GLOB_BRACE) ?: [] as $path) {
        $out[] = [
            'file' => basename($path),
            'size' => (int) filesize($path),
            'mtime' => (int) filemtime($path),
            'kind' => str_ends_with($path, '.sql') ? 'sql' : 'zip',
        ];
    }
    usort($out, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime'] ?: strcmp($b['file'], $a['file']));
    return $out;
}

/** Ein Backup als Paar (Basisname -> ['sql'=>Datei|null, 'zip'=>Datei|null]). */
function updateBackupPair(string $base): array
{
    $sql = updateBackupsDir() . '/' . $base . '.sql';
    $zip = updateBackupsDir() . '/' . $base . '.zip';
    return [
        'sql' => is_file($sql) ? $base . '.sql' : null,
        'zip' => is_file($zip) ? $base . '.zip' : null,
    ];
}

/**
 * Release-ZIP herunterladen. $url muss auf einen Host aus der Whitelist
 * zeigen (api.github.com / github.com / objects.githubusercontent.com /
 * codeload.github.com / release-assets.githubusercontent.com — v6.8: GitHub
 * leitet browser_download_url auf release-assets weiter);
 * Weiterleitungen werden von Hand verfolgt und
 * jede Ziel-Adresse geprüft. Max. 50 MB, danach ZIP-Integrität prüfen.
 * $allowedHosts nur für lokale Tests überschreibbar.
 */
function updateDownloadOnce(string $url, string $dest, ?array $allowedHosts = null): array
{
    $hosts = $allowedHosts ?? updateAllowedHosts();
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Die PHP-Erweiterung „curl" fehlt auf diesem Server. Bitte in der php.ini aktivieren (z. B. php-curl installieren), sonst kann kein Update heruntergeladen werden.', 'bytes' => 0];
    }
    $current = $url;
    for ($hop = 0; $hop < 6; $hop++) {
        $host = strtolower((string) parse_url($current, PHP_URL_HOST));
        if ($host === '' || !in_array($host, array_map('strtolower', $hosts), true)) {
            return ['ok' => false, 'error' => 'Download abgebrochen: Die Adresse zeigt auf einen nicht erlaubten Host (' . $host . '). Erlaubt sind nur ' . implode(', ', $hosts) . '.', 'bytes' => 0];
        }
        if (strtolower((string) parse_url($current, PHP_URL_SCHEME)) !== 'https' && !str_starts_with($current, 'http://127.0.0.1') && !str_starts_with($current, 'http://localhost')) {
            return ['ok' => false, 'error' => 'Download abgebrochen: Nur HTTPS-Adressen sind erlaubt.', 'bytes' => 0];
        }
        $fp = @fopen($dest . '.part', 'wb');
        if ($fp === false) {
            return ['ok' => false, 'error' => 'Die Zieldatei für den Download konnte nicht geschrieben werden (' . $dest . '). Dateirechte von storage/updates/ prüfen.', 'bytes' => 0];
        }
        $downloaded = 0;
        // v6.7: Download IMMER ohne Token — das Repo ist öffentlich.
        $dlHeaders = [
            'Accept: application/octet-stream',
            'User-Agent: rusher2510-website/' . SITE_VERSION,
        ];
        $ch = curl_init($current);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_HTTPHEADER => $dlHeaders,
            CURLOPT_TIMEOUT => UPDATE_DOWNLOAD_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_HEADER => false,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static function ($ch2, int $dlTotal, int $dlNow) use (&$downloaded): int {
                $downloaded = $dlNow;
                return $dlNow > UPDATE_MAX_ZIP_BYTES ? 1 : 0; // 1 = Abbruch
            },
        ]);
        $ok = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        fclose($fp);
        if ($ok === false) {
            @unlink($dest . '.part');
            if ($downloaded > UPDATE_MAX_ZIP_BYTES) {
                return ['ok' => false, 'error' => 'Download abgebrochen: Die Datei ist größer als 50 MB.', 'bytes' => 0];
            }
            return ['ok' => false, 'error' => 'Download fehlgeschlagen (Netzwerkfehler). Bitte später erneut versuchen.', 'bytes' => 0, 'network_error' => true];
        }
        if ($httpCode >= 300 && $httpCode < 400 && $location !== '') {
            @unlink($dest . '.part');
            $current = $location;
            continue;
        }
        if ($httpCode === 401 || $httpCode === 403) {
            @unlink($dest . '.part');
            return ['ok' => false, 'error' => 'GitHub meldet HTTP ' . $httpCode . ' beim Download (meist erreichtes API-Rate-Limit). Kein Token nötig — das Repo ist öffentlich. Bitte später erneut versuchen.', 'bytes' => 0];
        }
        if ($httpCode === 404) {
            @unlink($dest . '.part');
            return ['ok' => false, 'error' => 'GitHub meldet HTTP 404: Das Release-Asset wurde nicht gefunden.', 'bytes' => 0];
        }
        if ($httpCode !== 200) {
            @unlink($dest . '.part');
            return ['ok' => false, 'error' => 'Download fehlgeschlagen: GitHub meldet HTTP ' . $httpCode . '.', 'bytes' => 0];
        }
        $bytes = (int) filesize($dest . '.part');
        if ($bytes === 0) {
            @unlink($dest . '.part');
            return ['ok' => false, 'error' => 'Download fehlgeschlagen: Die heruntergeladene Datei ist leer.', 'bytes' => 0];
        }
        if ($bytes > UPDATE_MAX_ZIP_BYTES) {
            @unlink($dest . '.part');
            return ['ok' => false, 'error' => 'Download abgebrochen: Die Datei ist größer als 50 MB (' . $bytes . ' Bytes).', 'bytes' => 0];
        }
        rename($dest . '.part', $dest);
        $zip = new ZipArchive();
        $zipOk = $zip->open($dest);
        if ($zipOk !== true) {
            // Achtung: close() auf einem fehlgeschlagenen open() wirft
            // in PHP 8 einen ValueError — hier bewusst KEIN close().
            // Die ungültige Datei gleich wieder löschen, damit sie nicht
            // als vermeintlich gültiges Update herumliegt.
            @unlink($dest);
            return ['ok' => false, 'error' => 'Die heruntergeladene Datei ist kein gültiges ZIP-Archiv (ZipArchive-Fehler ' . $zipOk . ').', 'bytes' => $bytes];
        }
        $zip->close();
        return ['ok' => true, 'error' => '', 'bytes' => $bytes];
    }
    return ['ok' => false, 'error' => 'Download abgebrochen: Zu viele Weiterleitungen.', 'bytes' => 0];
}

/**
 * Release-ZIP herunterladen, mit Fallback (v7.0 — aus dem v6.8-Hotfix übernommen).
 * Auf manchen Servern ist release-assets.githubusercontent.com nicht erreichbar
 * (cURL-Fehler 28, Verbindung läuft ins Leere), obwohl der Host in der
 * Whitelist steht. Dann versucht der Updater als Fallback den Quellcode-ZIP
 * über codeload.github.com (https://codeload.github.com/xxspobbixx/rusher-website/zip/refs/tags/vX.Y).
 * Nur bei Netzwerkfehlern wird der Fallback versucht, nicht bei HTTP 404/401/403
 * oder ungültigem ZIP. Die v6.9-Fixes bleiben: OPcache-Invalidierung nach
 * Schritt 4, sekundengenaue Backup-Namen, Download-Timeout 120 s.
 */
function updateDownloadAsset(string $url, string $dest, ?array $allowedHosts = null): array
{
    $first = updateDownloadOnce($url, $dest, $allowedHosts);
    if ($first['ok']) {
        return $first;
    }
    if (empty($first['network_error'])) {
        return $first;
    }
    $tag = '';
    $latest = updateCheckLatest();
    if (!empty($latest['ok']) && is_array($latest['release'] ?? null)) {
        $tag = (string) ($latest['release']['tag_name'] ?? '');
    }
    if ($tag === '') {
        $tag = setting('update_latest_version', '');
    }
    if ($tag === '') {
        return $first;
    }
    $fallback = 'https://codeload.github.com/' . UPDATE_GITHUB_REPO . '/zip/refs/tags/' . $tag;
    $second = updateDownloadOnce($fallback, $dest, $allowedHosts);
    if ($second['ok']) {
        $second['fallback'] = true;
        return $second;
    }
    return ['ok' => false, 'error' => 'Download fehlgeschlagen: ' . $first['error'] . ' Auch der Fallback über codeload.github.com ist fehlgeschlagen (' . $second['error'] . ').', 'bytes' => 0];
}
/** ZIP sicher entpacken (Pfad-Traversal-Schutz: keine ../, keine
 * absoluten Pfade, nur Dateien unterhalb des Zielordners). */
function updateExtractZip(string $zipPath, string $dest): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Die PHP-Erweiterung „zip" (ZipArchive) fehlt auf diesem Server.', 'files' => 0];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['ok' => false, 'error' => 'Das ZIP-Archiv konnte nicht geöffnet werden.', 'files' => 0];
    }
    $destReal = rtrim($dest, '/');
    if (!is_dir($destReal)) {
        @mkdir($destReal, 0755, true);
    }
    $destReal = (string) realpath($destReal);
    $count = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $name = str_replace('\\', '/', $name);
        if ($name === '' || str_starts_with($name, '/') || str_contains($name, '..')) {
            $zip->close();
            return ['ok' => false, 'error' => 'Das ZIP enthält einen unsicheren Eintrag (' . $name . ') — Entpacken abgebrochen.', 'files' => $count];
        }
        $target = $destReal . '/' . $name;
        if (str_ends_with($name, '/')) {
            @mkdir($target, 0755, true);
            continue;
        }
        $dir = dirname($target);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $data = $zip->getFromIndex($i);
        if ($data === false || @file_put_contents($target, $data) === false) {
            $zip->close();
            return ['ok' => false, 'error' => 'Entpacken fehlgeschlagen bei Datei ' . $name . '.', 'files' => $count];
        }
        $count++;
    }
    $zip->close();
    return ['ok' => true, 'error' => '', 'files' => $count];
}

/** Paket-Wurzel im entpackten Ordner finden: Entweder liegt alles direkt
 * drin, oder in einem Unterordner rusher-website-vX.Y/. */
function updatePackageRoot(string $extractDir): string
{
    $entries = array_values(array_filter(scandir($extractDir) ?: [], static fn(string $e): bool => $e !== '.' && $e !== '..'));
    if (count($entries) === 1 && is_dir($extractDir . '/' . $entries[0]) && str_starts_with($entries[0], 'rusher-website-')) {
        return $extractDir . '/' . $entries[0];
    }
    return $extractDir;
}

/** SITE_VERSION aus der config.php eines Pakets lesen. */
function updateReadPackageVersion(string $packageRoot): string
{
    $config = $packageRoot . '/includes/config.php';
    if (!is_file($config)) {
        return '';
    }
    $text = (string) file_get_contents($config);
    if (preg_match("/define\s*\(\s*'SITE_VERSION'\s*,\s*'([^']+)'\s*\)/", $text, $m) === 1) {
        return $m[1];
    }
    return '';
}

/** Verzeichnis rekursiv löschen (nur unterhalb von storage/updates/). */
function updateRemoveDir(string $dir): void
{
    $updates = realpath(updateUpdatesDir());
    $real = realpath($dir);
    if ($real === false || $updates === false || !str_starts_with($real, $updates)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($real);
}

/**
 * Dateien aus einem Paket über die Installation kopieren.
 * NICHT überschrieben werden: storage/installed.lock, storage/backups/,
 * storage/updates/, uploads/ (Nutzer-Uploads) und cache/. Mit
 * $protectConfig = true (Update-Installation) bleibt zusätzlich
 * includes/config.php unangetastet (Zugangsdaten!); bei false
 * (Wiederherstellung aus einem Backup) wird auch die config.php aus
 * dem Backup zurückgespielt. Die .htaccess aus dem Paket wird übernommen
 * (liegt im Paket-Wurzelordner).
 * Rückgabe: ['ok', 'error', 'copied', 'skipped', 'files' => [kopierte Pfade]]
 */
function updateCopyPackageFiles(string $src, string $dst, bool $protectConfig = true): array
{
    $excludeDirs = ['storage/backups', 'storage/updates', 'uploads', 'cache', '.git'];
    $excludeFiles = $protectConfig ? ['includes/config.php', 'storage/installed.lock'] : ['storage/installed.lock'];
    $copied = 0;
    $skipped = 0;
    $copiedFiles = [];
    $skippedFiles = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $item) {
        $rel = str_replace('\\', '/', substr($item->getPathname(), strlen($src) + 1));
        $first = explode('/', $rel)[0];
        if (in_array($rel, $excludeDirs, true) || str_starts_with($rel, 'storage/backups/') || str_starts_with($rel, 'storage/updates/')) {
            continue;
        }
        if ($first === 'uploads' || $first === 'cache' || $first === '.git') {
            continue;
        }
        $target = $dst . '/' . $rel;
        if ($item->isDir()) {
            if (!is_dir($target)) {
                @mkdir($target, 0755, true);
            }
            continue;
        }
        if (in_array($rel, $excludeFiles, true)) {
            continue; // Absichtlich nicht überschrieben (z. B. config.php) — kein Fehler.
        }
        $dir = dirname($target);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (@copy($item->getPathname(), $target)) {
            $copied++;
            $copiedFiles[] = $rel;
        } else {
            $skipped++;
            $skippedFiles[] = $rel;
        }
    }
    if ($skipped > 0) {
        $first = $skippedFiles[0] ?? '';
        return ['ok' => false, 'error' => $skipped . ' Datei(en) konnten nicht kopiert werden (Dateirechte prüfen)' . ($first !== '' ? ' — erste: ' . $first : '') . '.', 'copied' => $copied, 'skipped' => $skipped, 'files' => $copiedFiles];
    }
    return ['ok' => true, 'error' => '', 'copied' => $copied, 'skipped' => 0, 'files' => $copiedFiles];
}

/** Nur die Versions-Defines in includes/config.php anpassen — die
 * Zugangsdaten bleiben unangetastet. Steht die Version schon auf dem
 * Zielwert (z. B. nach einer Wiederherstellung, die config.php aus dem
 * Backup zurückgespielt hat), ist das kein Fehler. */
function updatePatchConfigVersion(string $version): array
{
    $config = updateRootDir() . '/includes/config.php';
    $text = (string) file_get_contents($config);
    if (preg_match("/define\s*\(\s*'SITE_VERSION'\s*,\s*'" . preg_quote($version, '/') . "'\s*\)/", $text) === 1
        && preg_match("/define\s*\(\s*'ASSET_VERSION'\s*,\s*'" . preg_quote($version, '/') . "'\s*\)/", $text) === 1) {
        return ['ok' => true, 'error' => ''];
    }
    $new = preg_replace("/define\s*\(\s*'SITE_VERSION'\s*,\s*'[^']*'\s*\)/", "define('SITE_VERSION', '" . $version . "')", $text, 1);
    $new = preg_replace("/define\s*\(\s*'ASSET_VERSION'\s*,\s*'[^']*'\s*\)/", "define('ASSET_VERSION', '" . $version . "')", (string) $new, 1);
    if ($new === null || $new === $text) {
        return ['ok' => false, 'error' => 'Die Versionsnummer in includes/config.php konnte nicht angepasst werden.'];
    }
    if (@file_put_contents($config, $new) === false) {
        return ['ok' => false, 'error' => 'includes/config.php konnte nicht geschrieben werden (Dateirechte prüfen).'];
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($config, true);
    }
    return ['ok' => true, 'error' => ''];
}

/** SITE_VERSION aus der LIVE-includes/config.php lesen (aus der Datei,
 * nicht aus der Konstante: Die Konstante wurde beim Request-Start mit dem
 * ALTEN Wert geladen und ändert sich durch updatePatchConfigVersion()
 * nicht — die Datei dagegen zeigt den gepatchten Wert sofort). */
function updateReadLiveConfigVersion(): string
{
    $config = updateRootDir() . '/includes/config.php';
    if (!is_file($config)) {
        return '';
    }
    $text = (string) file_get_contents($config);
    if (preg_match("/define\s*\(\s*'SITE_VERSION'\s*,\s*'([^']+)'\s*\)/", $text, $m) === 1) {
        return $m[1];
    }
    return '';
}

/**
 * v7.3.1-Fix (Versions-Lüge nach fehlgeschlagener Migration): Prüfen, ob
 * die installierte Version wirklich der Ziel-Version entspricht — in der
 * DATENBANK (settings.site_version) UND in der config.php-Datei
 * (SITE_VERSION). Beides muss stimmen; sonst ist das Update NICHT
 * erfolgreich, auch wenn die Dateien schon kopiert sind. Hintergrund:
 * Beim Live-Update v7.2 → v7.3 wurde config.php schon in Schritt 4 auf
 * v7.3 gepatcht, die Migration in Schritt 5 schlug dann aber fehl — die
 * Seite zeigte v7.3 an, obwohl die DB nie migriert wurde. Seit v7.3.1
 * wird config.php erst nach erfolgreicher Migration gepatcht (Schritt 5)
 * und Schritt 6 prüft hier nach, statt die Version stillschweigend zu
 * setzen. Rückgabe: ['ok'=>bool, 'error'=>string].
 */
function updateVerifyInstalledVersion(string $target): array
{
    $dbVersion = setting('site_version', '');
    if ($dbVersion !== $target) {
        return ['ok' => false, 'error' => 'site_version steht in der Datenbank auf v' . ($dbVersion === '' ? '(leer)' : $dbVersion) . ' statt v' . $target . ' — die Migration ist nicht (vollständig) durchgelaufen.'];
    }
    $cfgVersion = updateReadLiveConfigVersion();
    if ($cfgVersion !== $target) {
        return ['ok' => false, 'error' => 'SITE_VERSION steht in includes/config.php auf v' . ($cfgVersion === '' ? '(leer)' : $cfgVersion) . ' statt v' . $target . ' — die Version wurde nicht (vollständig) übernommen.'];
    }
    return ['ok' => true, 'error' => ''];
}

/**
 * SQL-Datei ausführen (Backup-Wiederherstellung; Migrationen
 * laufen seit v11.0.1 eingebettet ueber updateRunSqlString):
 * gleiche Statement-Trennung wie der Installer (install/lib.php),
 * CREATE DATABASE / USE werden nie ausgeführt, Präfix wird angewendet.
 * Rückgabe: ['ok'=>bool, 'error'=>string, 'executed'=>int, 'failed'=>[...]]
 */
function updateRunSqlFile(string $sqlPath, PDO $pdo): array
{
    $sql = @file_get_contents($sqlPath);
    if ($sql === false || trim($sql) === '') {
        return ['ok' => false, 'error' => 'Die SQL-Datei fehlt oder ist leer: ' . basename($sqlPath), 'executed' => 0, 'failed' => []];
    }
    return updateRunSqlString($sql, $pdo, basename($sqlPath));
}

/**
 * Eingebettete Migration ausfuehren (v11.0.1: SQL-Text aus
 * includes/migrations_data.php statt .sql-Datei). Gleiche
 * Statement-Trennung/Praefix-Logik wie updateRunSqlFile().
 */
function updateRunSqlString(string $sql, PDO $pdo, string $label = 'Migration'): array
{
    require_once __DIR__ . '/../install/lib.php';
    if (trim($sql) === '') {
        return ['ok' => false, 'error' => 'Die Migration ist leer: ' . $label, 'executed' => 0, 'failed' => []];
    }
    $prefix = defined('DB_PREFIX') ? (string) DB_PREFIX : '';
    $executed = 0;
    $failed = [];
    foreach (install_split_sql($sql) as $stmt) {
        $clean = install_clean_statement(install_apply_prefix($stmt, $prefix));
        if ($clean === '') {
            continue;
        }
        if (preg_match('/^CREATE\s+DATABASE/i', $clean) === 1 || preg_match('/^USE\s+/i', $clean) === 1) {
            continue; // Nie eine andere DB anlegen oder dorthin wechseln.
        }
        // ALTER ... ADD COLUMN/INDEX IF NOT EXISTS: MySQL 8 versteht das
        // nicht — erst prüfen, dann ggf. das IF NOT EXISTS entfernen.
        if (preg_match('/^ALTER\s+TABLE\s+`?([a-z0-9_]+)`?\s+ADD\s+(COLUMN\s+)?IF\s+NOT\s+EXISTS\s+`?([a-z0-9_]+)`?/i', $clean, $m) === 1) {
            if (install_column_exists($pdo, DB_NAME, $m[1], $m[3])) {
                continue;
            }
            $clean = (string) preg_replace('/ADD\s+(COLUMN\s+)?IF\s+NOT\s+EXISTS/i', 'ADD $1', $clean, 1);
        }
        if (preg_match('/^ALTER\s+TABLE\s+`?([a-z0-9_]+)`?\s+ADD\s+INDEX\s+IF\s+NOT\s+EXISTS\s+`?([a-z0-9_]+)`?/i', $clean, $m) === 1) {
            if (install_index_exists($pdo, DB_NAME, $m[1], $m[2])) {
                continue;
            }
            $clean = (string) preg_replace('/ADD\s+INDEX\s+IF\s+NOT\s+EXISTS/i', 'ADD INDEX', $clean, 1);
        }
        try {
            // Drain: EXECUTE/SELECT in Migrationen darf kein Resultset offen lassen (2014).
            install_exec_drain($pdo, $clean);
            $executed++;
        } catch (Throwable $ex) {
            $failed[] = ['statement' => mb_substr(trim((string) preg_replace('/\s+/', ' ', $clean)), 0, 120), 'error' => $ex->getMessage()];
        }
    }
    if ($failed !== []) {
        return ['ok' => false, 'error' => count($failed) . ' SQL-Anweisung(en) schlugen fehl — erste: ' . $failed[0]['statement'] . ' (' . $failed[0]['error'] . ')', 'executed' => $executed, 'failed' => $failed];
    }
    return ['ok' => true, 'error' => '', 'executed' => $executed, 'failed' => []];
}

/** OPcache für ersetzte PHP-Dateien invalidieren (v6.9-Fix).
 * Nach Schritt 4 (Dateien kopieren) würden sonst auf Servern mit
 * OPcache (validate_timestamps=0 oder lange revalidate_freq) die
 * Schritte 5+6 noch mit den ALTEN PHP-Dateien laufen. */
function updateInvalidateOpcache(array $files): void
{
    if (!function_exists('opcache_invalidate')) {
        return;
    }
    foreach ($files as $file) {
        $file = str_replace('\\', '/', (string) $file);
        if ($file === '' || str_starts_with($file, '/')) {
            $path = $file;
        } else {
            $path = updateRootDir() . '/' . $file;
        }
        if (str_ends_with($path, '.php') && is_file($path)) {
            @opcache_invalidate($path, true);
        }
    }
}

/** Wartungsmodus an/aus (settings) — Admins bleiben erreichbar. */
function updateSetMaintenance(bool $on): void
{
    setSetting('maintenance_mode', $on ? '1' : '0');
}

/** cache/-Ordner leeren (Dateien, nicht den Ordner selbst). */
function updateClearCache(): int
{
    $dir = updateRootDir() . '/cache';
    $removed = 0;
    foreach (glob($dir . '/*') ?: [] as $file) {
        if (is_file($file) && @unlink($file)) {
            $removed++;
        }
    }
    return $removed;
}

/** Dateien löschen, die erst durch das letzte Update neu hinzugekommen
 * sind (Liste in storage/updates/last-update-files.json), aber nicht im
 * wiederhergestellten Backup enthalten sind. Geschützte Pfade
 * (config.php, uploads/, storage/, cache/) werden nie gelöscht.
 * Gibt die Anzahl der gelöschten Dateien zurück. */
function updateRemoveFilesAddedByUpdate(string $backupZipPath): int
{
    $listFile = updateUpdatesDir() . '/last-update-files.json';
    if (!is_file($listFile)) {
        return 0;
    }
    $added = json_decode((string) file_get_contents($listFile), true);
    if (!is_array($added) || $added === []) {
        return 0;
    }
    $inBackup = [];
    $zip = new ZipArchive();
    if ($zip->open($backupZipPath) === true) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            $inBackup[rtrim($name, '/')] = true;
        }
        $zip->close();
    }
    $removed = 0;
    $root = updateRootDir();
    foreach ($added as $rel) {
        $rel = str_replace('\\', '/', (string) $rel);
        if ($rel === '' || isset($inBackup[$rel])) {
            continue;
        }
        if ($rel === 'includes/config.php' || str_starts_with($rel, 'uploads/') || str_starts_with($rel, 'storage/') || str_starts_with($rel, 'cache/')) {
            continue;
        }
        $path = $root . '/' . $rel;
        if (is_file($path) && @unlink($path)) {
            $removed++;
        }
    }
    @unlink($listFile);
    return $removed;
}

/** Größenangabe lesbar, z. B. 1,2 MB. */
function updateFormatBytes(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / 1024 / 1024, 1, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0, ',', '.') . ' KB';
    }
    return $bytes . ' B';
}
