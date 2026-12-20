<?php
// v7.9: Store / Downloads — eigene Download-Seite wie ein App-Store:
// APKs, ZIP-Archive und andere Dateien teilen (Name, Kategorie, Icon,
// Screenshots, Beschreibung, Versionen mit Changelog, Download-Zähler,
// SHA-256). Verwaltung im Admin (admin/store.php), Anzeige öffentlich
// (store.php) — je Eintrag einstellbar: öffentlich / nur Mitglieder /
// versteckt. Die bisherigen APK-Downloads (apks-Tabelle, Mitglieder-
// Upload mit Freigabe) werden automatisch als Store-Einträge übernommen
// (Sichtbarkeit „nur Mitglieder“ wie bisher — nichts wird nachträglich
// öffentlich). Downloads zählen nur einen Zähler, es wird KEINE
// IP-Adresse gespeichert.
declare(strict_types=1);

/** Erlaubte Datei-Endungen im Store (Whitelist). Scripts (php/html/js…)
 *  sind bewusst NICHT dabei — ausführbare Programme (exe/apk) sind nur
 *  als Download erlaubt und werden nie auf dem Server ausgeführt. */
function storeAllowedExtensions(): array
{
    return ['apk', 'zip', 'rar', '7z', 'tar', 'gz', 'pdf', 'exe', 'msi', 'dmg', 'jar', 'txt', 'md', 'png', 'jpg', 'jpeg'];
}

/** Endungen, bei denen die Detailseite eine Installations-Warnung zeigt. */
function storeWarningExtensions(): array
{
    return ['apk', 'exe', 'msi', 'dmg', 'jar'];
}

/** Store-Tabellen vorhanden? (Vor der Migration: false statt Fehler.) */
function storeTablesExist(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{store_items}')]);
        $exists = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $exists = false;
    }
    return $exists;
}

/** Kategorien (Admin-editierbar, Einstellung store_categories, komma-getrennt). */
function storeCategories(): array
{
    $raw = setting('store_categories', 'Apps (APK), ZIP / Archive, Tools, Sonstiges');
    $cats = array_values(array_filter(array_map('trim', explode(',', $raw))));
    return $cats !== [] ? $cats : ['Sonstiges'];
}

/** Maximale Upload-Größe in MB (Einstellung, Standard 200). */
function storeMaxUploadMb(): int
{
    $mb = (int) setting('store_max_mb', '200');
    return $mb >= 1 && $mb <= 2048 ? $mb : 200;
}

/** Dateigröße lesbar (wie apkFormatSize, plus GB). */
function storeFormatSize(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    if ($bytes < 1024 * 1024 * 1024) {
        return number_format($bytes / 1024 / 1024, 1, ',', '.') . ' MB';
    }
    return number_format($bytes / 1024 / 1024 / 1024, 2, ',', '.') . ' GB';
}

/** Sichtbarkeits-Label. */
function storeVisibilityLabel(string $visibility): string
{
    return match ($visibility) {
        'public' => 'Öffentlich',
        'members' => 'Nur Mitglieder',
        default => 'Versteckt',
    };
}

/** Darf der Besucher (Gast/Mitglied) diesen Eintrag sehen? */
function storeItemVisible(array $item, bool $loggedIn): bool
{
    return match ((string) ($item['visibility'] ?? 'hidden')) {
        'public' => true,
        'members' => $loggedIn,
        default => false,
    };
}

/**
 * Datei-Upload prüfen: Whitelist-Endung, Größe, keine Doppel-Endungen
 * wie „datei.php.zip“ mit Script innen? Entscheidend ist die letzte
 * Endung + dass nie ausgeführt wird; eine getarnte Script-Datei mit
 * .php-Endung scheitert an der Whitelist. APKs zusätzlich wie bisher
 * (ZIP mit AndroidManifest.xml), Bilder per getimagesize.
 */
function storeValidateUpload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'error' => 'Die Datei ist größer als das Upload-Limit des Servers (upload_max_filesize: '
                . (string) ini_get('upload_max_filesize') . ', post_max_size: ' . (string) ini_get('post_max_size')
                . '). Kleinere Datei wählen oder beide Werte im Hosting erhöhen (nginx: auch client_max_body_size).'];
        }
        if ($code === UPLOAD_ERR_PARTIAL) {
            return ['ok' => false, 'error' => 'Der Upload wurde abgebrochen (Verbindung unterbrochen?) — bitte erneut versuchen.'];
        }
        if ($code === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'Bitte eine Datei auswählen.'];
        }
        return ['ok' => false, 'error' => 'Upload-Fehler (Code ' . $code . ') — Server-Temp-Ordner/Schreibrechte prüfen.'];
    }
    $name = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, storeAllowedExtensions(), true)) {
        return ['ok' => false, 'error' => 'Dateityp „.' . $ext . '“ ist nicht erlaubt. Erlaubt: ' . implode(', ', array_map(static fn(string $e): string => '.' . $e, storeAllowedExtensions())) . '.'];
    }
    // Keine Script-Endung irgendwo im Namen (z. B. „evil.php.zip“ bleibt
    // zwar ein Archiv, „evil.zip.php“ scheitert schon oben — hier wird
    // zusätzlich „evil.php.apk“ & Co. abgelehnt).
    $parts = explode('.', strtolower($name));
    array_pop($parts);
    foreach ($parts as $part) {
        if (in_array($part, ['php', 'phtml', 'phar', 'html', 'htm', 'js', 'cgi', 'pl', 'py', 'rb', 'sh', 'shtml'], true)) {
            return ['ok' => false, 'error' => 'Der Dateiname enthält eine nicht erlaubte Endung („.' . $part . '“). Bitte Datei umbenennen.'];
        }
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        return ['ok' => false, 'error' => 'Die Datei ist leer.'];
    }
    if ($size > storeMaxUploadMb() * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Die Datei darf höchstens ' . storeMaxUploadMb() . ' MB groß sein (einstellbar in Admin → Community → Store).'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    $warning = '';
    if ($ext === 'apk') {
        if (!class_exists('ZipArchive')) {
            // v7.9.2: Ohne zip-Erweiterung nicht hart ablehnen — Datei
            // wird nach Endung/Größe angenommen, aber mit Warnung.
            $warning = 'Hinweis: Die PHP-Erweiterung „zip“ fehlt, die APK konnte nicht auf AndroidManifest.xml geprüft werden.';
        } elseif (!apkZipHasManifest($tmp)) {
            return ['ok' => false, 'error' => 'Die Datei ist keine gültige APK (keine AndroidManifest.xml gefunden).'];
        }
    }
    if (in_array($ext, ['png', 'jpg', 'jpeg'], true) && @getimagesize($tmp) === false) {
        return ['ok' => false, 'error' => 'Die Bilddatei konnte nicht gelesen werden.'];
    }
    return ['ok' => true, 'ext' => $ext, 'warning' => $warning];
}

/** uploads/store/ anlegen (falls Update-Paket den leeren Ordner nicht
 *  mitgebracht hat) + Schutzdateien. Gibt Pfad oder '' bei Fehler. */
function storeEnsureUploadDir(): string
{
    $dir = __DIR__ . '/../uploads/store';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return '';
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Options -ExecCGI -Indexes\n<FilesMatch \"\\.(php[0-9]*|phtml|phar|cgi|pl|py|rb|sh|html?|js|shtml|exe|com|bat|htaccess)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

/** APK = ZIP mit AndroidManifest.xml im Wurzelverzeichnis? */
function apkZipHasManifest(string $tmp): bool
{
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) {
        return false;
    }
    $found = false;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = ltrim(str_replace('\\', '/', (string) $zip->getNameIndex($i)), './');
        if ($entry === 'AndroidManifest.xml') {
            $found = true;
            break;
        }
    }
    $zip->close();
    return $found;
}

/** Upload speichern: uploads/store/ mit Zufallsname, Originalname bleibt
 *  für den Download erhalten. SHA-256 wird gleich mitberechnet. */
function storeStoreUpload(array $file): array
{
    $check = storeValidateUpload($file);
    if (!$check['ok']) {
        return $check;
    }
    $dir = storeEnsureUploadDir();
    if ($dir === '') {
        return ['ok' => false, 'error' => 'Der Ordner uploads/store/ fehlt oder ist nicht beschreibbar — bitte per FTP anlegen und Schreibrechte geben.'];
    }
    $ext = (string) $check['ext'];
    $name = 'store_' . bin2hex(random_bytes(10)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Die Datei konnte nicht gespeichert werden (uploads/store/ beschreibbar?).'];
    }
    return [
        'ok' => true,
        'warning' => (string) ($check['warning'] ?? ''),
        'path' => 'uploads/store/' . $name,
        'original_name' => basename((string) ($file['name'] ?? $name)),
        'ext' => $ext,
        'size' => (int) filesize($dest),
        'sha256' => (string) hash_file('sha256', $dest),
    ];
}

/** Icon/Screenshot prüfen + speichern (JPG/PNG/WebP, max. 4 MB). */
function storeStoreImage(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Bild-Upload fehlgeschlagen.'];
    }
    if ((int) ($file['size'] ?? 0) > 4 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Das Bild darf höchstens 4 MB groß sein.'];
    }
    $info = @getimagesize((string) $file['tmp_name']);
    if ($info === false) {
        return ['ok' => false, 'error' => 'Das Bild konnte nicht gelesen werden.'];
    }
    $ext = match ((int) $info[2]) {
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        default => '',
    };
    if ($ext === '') {
        return ['ok' => false, 'error' => 'Nur JPG, PNG oder WebP als Bild erlaubt.'];
    }
    $dir = storeEnsureUploadDir();
    if ($dir === '') {
        return ['ok' => false, 'error' => 'Der Ordner uploads/store/ fehlt oder ist nicht beschreibbar.'];
    }
    $name = 'store_img_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Das Bild konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/store/' . $name];
}

/** Eindeutigen Slug erzeugen (optional eigene ID ausnehmen). */
function storeUniqueSlug(string $name, int $exceptId = 0): string
{
    $base = slugify($name);
    $slug = $base;
    $i = 2;
    $pdo = getPDO();
    while (true) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {store_items} WHERE slug = :s AND id <> :id');
        $stmt->execute([':s' => $slug, ':id' => $exceptId]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $slug;
        }
        $slug = $base . '-' . $i;
        $i++;
    }
}

/** Eintrag anlegen, gibt ID zurück. */
function storeCreateItem(array $data): int
{
    $pdo = getPDO();
    $pdo->prepare('INSERT INTO {store_items} (slug, name, category, short_description, description, icon_path, visibility, featured, apk_id) VALUES (:slug, :name, :cat, :short, :desc, :icon, :vis, :feat, :apk)')
        ->execute([
            ':slug' => storeUniqueSlug((string) $data['name']),
            ':name' => (string) $data['name'],
            ':cat' => (string) $data['category'],
            ':short' => (string) ($data['short_description'] ?? ''),
            ':desc' => (string) ($data['description'] ?? ''),
            ':icon' => (string) ($data['icon_path'] ?? ''),
            ':vis' => in_array($data['visibility'] ?? '', ['public', 'members', 'hidden'], true) ? $data['visibility'] : 'hidden',
            ':feat' => !empty($data['featured']) ? 1 : 0,
            ':apk' => !empty($data['apk_id']) ? (int) $data['apk_id'] : null,
        ]);
    return (int) $pdo->lastInsertId();
}

/** Eintrag aktualisieren. */
function storeUpdateItem(int $id, array $data): void
{
    getPDO()->prepare('UPDATE {store_items} SET name = :name, category = :cat, short_description = :short, description = :desc, icon_path = :icon, visibility = :vis, featured = :feat WHERE id = :id')
        ->execute([
            ':name' => (string) $data['name'],
            ':cat' => (string) $data['category'],
            ':short' => (string) ($data['short_description'] ?? ''),
            ':desc' => (string) ($data['description'] ?? ''),
            ':icon' => (string) ($data['icon_path'] ?? ''),
            ':vis' => in_array($data['visibility'] ?? '', ['public', 'members', 'hidden'], true) ? $data['visibility'] : 'hidden',
            ':feat' => !empty($data['featured']) ? 1 : 0,
            ':id' => $id,
        ]);
}

/** Datei-Version zu einem Eintrag hinzufügen, gibt ID zurück. */
function storeAddFile(int $itemId, string $version, string $changelog, array $stored): int
{
    $pdo = getPDO();
    $pdo->prepare('INSERT INTO {store_files} (item_id, version, changelog, file_path, original_name, file_ext, file_size, sha256) VALUES (:item, :v, :log, :path, :orig, :ext, :size, :sha)')
        ->execute([
            ':item' => $itemId,
            ':v' => $version !== '' ? $version : '1.0.0',
            ':log' => $changelog,
            ':path' => (string) $stored['path'],
            ':orig' => (string) $stored['original_name'],
            ':ext' => (string) $stored['ext'],
            ':size' => (int) $stored['size'],
            ':sha' => (string) $stored['sha256'],
        ]);
    $pdo->prepare('UPDATE {store_items} SET updated_at = NOW() WHERE id = :id')->execute([':id' => $itemId]);
    return (int) $pdo->lastInsertId();
}

/** Einen Eintrag laden (per ID oder Slug) oder null. */
function storeGetItem(int|string $idOrSlug): ?array
{
    if (!storeTablesExist()) {
        return null;
    }
    $pdo = getPDO();
    if (is_int($idOrSlug) || ctype_digit((string) $idOrSlug)) {
        $stmt = $pdo->prepare('SELECT * FROM {store_items} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $idOrSlug]);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM {store_items} WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => (string) $idOrSlug]);
    }
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Store-Eintrag zu einer alten APK-ID (für Redirects) oder null. */
function storeItemByApkId(int $apkId): ?array
{
    if (!storeTablesExist()) {
        return null;
    }
    $stmt = getPDO()->prepare('SELECT * FROM {store_items} WHERE apk_id = :a LIMIT 1');
    $stmt->execute([':a' => $apkId]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Alle Versionen eines Eintrags (neueste zuerst). */
function storeItemFiles(int $itemId): array
{
    if (!storeTablesExist()) {
        return [];
    }
    $stmt = getPDO()->prepare('SELECT * FROM {store_files} WHERE item_id = :item ORDER BY created_at DESC, id DESC');
    $stmt->execute([':item' => $itemId]);
    return $stmt->fetchAll();
}

/** Neueste Datei-Version eines Eintrags oder null. */
function storeLatestFile(int $itemId): ?array
{
    $files = storeItemFiles($itemId);
    return $files[0] ?? null;
}

/** Screenshots eines Eintrags. */
function storeItemScreenshots(int $itemId): array
{
    if (!storeTablesExist()) {
        return [];
    }
    $stmt = getPDO()->prepare('SELECT * FROM {store_screenshots} WHERE item_id = :item ORDER BY sort_order, id');
    $stmt->execute([':item' => $itemId]);
    return $stmt->fetchAll();
}

/**
 * Einträge für die Store-Übersicht: Sichtbarkeit nach Login-Status,
 * Suche (Name/Beschreibung), Kategorie-Filter, Sortierung
 * (neueste / meistgeladen / Name). Angepinnte (featured) stehen bei
 * „neueste“ und „meistgeladen“ oben. Jede Zeile enthält die neueste
 * Datei-Version (latest_*).
 */
function storeListItems(bool $loggedIn, string $search = '', string $category = '', string $sort = 'neueste'): array
{
    if (!storeTablesExist()) {
        return [];
    }
    $vis = $loggedIn ? ['public', 'members'] : ['public'];
    $sql = 'SELECT i.*, f.version AS latest_version, f.file_size AS latest_size, f.file_ext AS latest_ext, f.id AS latest_file_id, f.created_at AS latest_at
            FROM {store_items} i
            LEFT JOIN {store_files} f ON f.id = (SELECT id FROM {store_files} WHERE item_id = i.id ORDER BY created_at DESC, id DESC LIMIT 1)
            WHERE i.visibility IN (' . implode(',', array_map(static fn(string $v): string => "'" . $v . "'", $vis)) . ')';
    $params = [];
    if ($category !== '') {
        $sql .= ' AND i.category = :cat';
        $params[':cat'] = $category;
    }
    if ($search !== '') {
        // PDO ohne emulierte Prepares: jeder Platzhalter nur einmal.
        $sql .= ' AND (i.name LIKE :q1 OR i.short_description LIKE :q2 OR i.description LIKE :q3)';
        $params[':q1'] = $params[':q2'] = $params[':q3'] = '%' . $search . '%';
    }
    $sql .= match ($sort) {
        'downloads' => ' ORDER BY i.featured DESC, i.downloads DESC, i.updated_at DESC',
        'name' => ' ORDER BY i.name ASC',
        default => ' ORDER BY i.featured DESC, i.updated_at DESC, i.id DESC',
    };
    $stmt = getPDO()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Alle Einträge (Admin, inkl. versteckte). */
function storeListAll(): array
{
    if (!storeTablesExist()) {
        return [];
    }
    return getPDO()->query('SELECT i.*, (SELECT COUNT(*) FROM {store_files} WHERE item_id = i.id) AS file_count FROM {store_items} i ORDER BY i.updated_at DESC, i.id DESC')->fetchAll();
}

/** Download zählen (nur Zähler — keine IP, kein Mitglied gespeichert). */
function storeRecordDownload(int $fileId, int $itemId): void
{
    $pdo = getPDO();
    $pdo->prepare('UPDATE {store_files} SET downloads = downloads + 1 WHERE id = :id')->execute([':id' => $fileId]);
    $pdo->prepare('UPDATE {store_items} SET downloads = downloads + 1 WHERE id = :id')->execute([':id' => $itemId]);
}

/** Download-Zähler eines Eintrags zurücksetzen. */
function storeResetDownloads(int $itemId): void
{
    $pdo = getPDO();
    $pdo->prepare('UPDATE {store_items} SET downloads = 0 WHERE id = :id')->execute([':id' => $itemId]);
    $pdo->prepare('UPDATE {store_files} SET downloads = 0 WHERE item_id = :id')->execute([':id' => $itemId]);
}

/** Datei aus uploads/store/ oder uploads/apk/ sicher löschen. */
function storeDeleteFileFromDisk(string $rel): void
{
    if ($rel === '') {
        return;
    }
    $root = realpath(__DIR__ . '/..');
    if ($root === false) {
        return;
    }
    $real = realpath($root . '/' . $rel);
    if ($real === false) {
        return;
    }
    foreach (['store', 'apk'] as $sub) {
        if (str_starts_with($real, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $sub . DIRECTORY_SEPARATOR)) {
            @unlink($real);
            return;
        }
    }
}

/** Tombstone-Tabelle vorhanden? (Vor v7.9.3-Migration: false.) */
function storeSyncExcludedExists(): bool
{
    static $exists = null;
    if ($exists !== null) {
        return $exists;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{store_sync_excluded}')]);
        $exists = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $exists = false;
    }
    return $exists;
}

/**
 * Eintrag inkl. Versionen, Screenshots und Dateien löschen.
 * v7.9.3: Kam der Eintrag aus den APK-Downloads (apk_id gesetzt),
 * wird ein Tombstone in store_sync_excluded hinterlegt — sonst legt
 * storeSyncApks() ihn beim nächsten Seitenaufruf sofort wieder an
 * („gelöscht, kommt immer wieder“). Die APK selbst bleibt unter
 * Community → APK-Downloads bestehen, ihre Dateien in uploads/apk/
 * werden deshalb NICHT gelöscht (nur Store-Dateien in uploads/store/).
 */
function storeDeleteItem(int $id): bool
{
    $item = storeGetItem($id);
    if ($item === null) {
        return false;
    }
    $apkId = isset($item['apk_id']) && $item['apk_id'] !== null ? (int) $item['apk_id'] : 0;
    $pdo = getPDO();
    if ($apkId > 0 && storeSyncExcludedExists()) {
        $pdo->prepare('INSERT IGNORE INTO {store_sync_excluded} (apk_id) VALUES (:a)')->execute([':a' => $apkId]);
    }
    foreach (storeItemFiles($id) as $f) {
        if ($apkId > 0 && str_starts_with((string) $f['file_path'], 'uploads/apk/')) {
            continue; // Datei gehört zur APK, nicht zum Store-Eintrag.
        }
        storeDeleteFileFromDisk((string) $f['file_path']);
    }
    foreach (storeItemScreenshots($id) as $s) {
        storeDeleteFileFromDisk((string) $s['path']);
    }
    if (!($apkId > 0 && str_starts_with((string) ($item['icon_path'] ?? ''), 'uploads/apk/'))) {
        storeDeleteFileFromDisk((string) ($item['icon_path'] ?? ''));
    }
    $pdo->prepare('DELETE FROM {store_screenshots} WHERE item_id = :id')->execute([':id' => $id]);
    $pdo->prepare('DELETE FROM {store_files} WHERE item_id = :id')->execute([':id' => $id]);
    $stmt = $pdo->prepare('DELETE FROM {store_items} WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return $stmt->rowCount() > 0;
}

/**
 * Bestehende APK-Downloads in den Store übernehmen (idempotent, läuft
 * bei jedem Store-/Admin-Aufruf und legt nur Fehlendes an — so landen
 * auch später freigegebene Mitglieder-APKs automatisch im Store).
 * Freigegebene APKs → „nur Mitglieder“ (wie bisher, nichts wird
 * öffentlich), wartende/abgelehnte → versteckt. Dateien bleiben an
 * ihrem Ort (uploads/apk/), es geht nichts verloren.
 */
function storeSyncApks(): int
{
    if (!storeTablesExist()) {
        return 0;
    }
    try {
        $pdo = getPDO();
        // v7.9.3: Gelöschte Store-Einträge (Tombstone) nicht wieder anlegen.
        $sql = storeSyncExcludedExists()
            ? 'SELECT a.* FROM {apks} a LEFT JOIN {store_items} i ON i.apk_id = a.id LEFT JOIN {store_sync_excluded} x ON x.apk_id = a.id WHERE i.id IS NULL AND x.apk_id IS NULL'
            : 'SELECT a.* FROM {apks} a LEFT JOIN {store_items} i ON i.apk_id = a.id WHERE i.id IS NULL';
        $apks = $pdo->query($sql)->fetchAll();
    } catch (Throwable $ex) {
        return 0; // apks-Tabelle fehlt (halb aktualisiert) — kein Fehler.
    }
    $created = 0;
    foreach ($apks as $apk) {
        $itemId = storeCreateItem([
            'name' => (string) $apk['name'],
            'category' => 'Apps (APK)',
            'short_description' => mb_substr(trim((string) $apk['description']), 0, 200),
            'description' => (string) $apk['description'],
            'icon_path' => (string) ($apk['icon_path'] ?? ''),
            'visibility' => (string) $apk['status'] === 'approved' ? 'members' : 'hidden',
            'featured' => 0,
            'apk_id' => (int) $apk['id'],
        ]);
        // Aktuelle Version + Versionsverlauf als Store-Dateien.
        $root = realpath(__DIR__ . '/..');
        $addFile = static function (string $version, string $path, int $size) use ($itemId, $apk, $root): void {
            if ($path === '') {
                return;
            }
            $sha = '';
            $real = $root !== false ? realpath($root . '/' . $path) : false;
            if ($real !== false && is_file($real)) {
                $sha = (string) hash_file('sha256', $real);
                if ($size <= 0) {
                    $size = (int) filesize($real);
                }
            }
            getPDO()->prepare('INSERT INTO {store_files} (item_id, version, changelog, file_path, original_name, file_ext, file_size, sha256, downloads) VALUES (:item, :v, :log, :path, :orig, :ext, :size, :sha, :dl)')
                ->execute([
                    ':item' => $itemId,
                    ':v' => $version !== '' ? $version : '1.0.0',
                    ':log' => 'Aus den bisherigen APK-Downloads übernommen.',
                    ':path' => $path,
                    ':orig' => preg_replace('/[^A-Za-z0-9._\-]/', '_', (string) $apk['name'] . '-v' . $version . '.apk'),
                    ':ext' => 'apk',
                    ':size' => $size,
                    ':sha' => $sha,
                    ':dl' => 0,
                ]);
        };
        $addFile((string) $apk['version'], (string) $apk['file_path'], (int) $apk['file_size']);
        try {
            $stmt = $pdo->prepare('SELECT * FROM {apk_versions} WHERE apk_id = :a ORDER BY created_at ASC, id ASC');
            $stmt->execute([':a' => (int) $apk['id']]);
            foreach ($stmt->fetchAll() as $v) {
                $addFile((string) $v['version'], (string) $v['file_path'], (int) $v['file_size']);
            }
        } catch (Throwable $ex) {
        }
        // Download-Zähler der APK übernehmen.
        $pdo->prepare('UPDATE {store_items} SET downloads = :dl WHERE id = :id')
            ->execute([':dl' => (int) $apk['downloads'], ':id' => $itemId]);
        $created++;
    }
    return $created;
}
