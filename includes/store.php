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
// v8.0: Bewertungen/Rezensionen (store_reviews), Folgen
// (store_follows) mit Update-Benachrichtigungen, Entwickler-Seiten
// (store_items.developer_id bzw. APK-Besitzer) und Download-Verlauf
// für Mitglieder (store_downloads_log — nur eingeloggte Mitglieder,
// Gäste werden weiterhin nicht gespeichert, keine IP). Alle neuen
// Tabellen/Spalten sind per Guard optional: vor der v8-Migration
// läuft der Store wie bisher weiter.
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

/** Eintrag anlegen, gibt ID zurück. v8.0: developer_id optional
 *  (nur wenn die Spalte schon migriert ist). */
function storeCreateItem(array $data): int
{
    $pdo = getPDO();
    $params = [
        ':slug' => storeUniqueSlug((string) $data['name']),
        ':name' => (string) $data['name'],
        ':cat' => (string) $data['category'],
        ':short' => (string) ($data['short_description'] ?? ''),
        ':desc' => (string) ($data['description'] ?? ''),
        ':icon' => (string) ($data['icon_path'] ?? ''),
        ':vis' => in_array($data['visibility'] ?? '', ['public', 'members', 'hidden'], true) ? $data['visibility'] : 'hidden',
        ':feat' => !empty($data['featured']) ? 1 : 0,
        ':apk' => !empty($data['apk_id']) ? (int) $data['apk_id'] : null,
    ];
    if (storeDeveloperColumnExists()) {
        $params[':dev'] = !empty($data['developer_id']) ? (int) $data['developer_id'] : null;
        $pdo->prepare('INSERT INTO {store_items} (slug, name, category, short_description, description, icon_path, visibility, featured, apk_id, developer_id) VALUES (:slug, :name, :cat, :short, :desc, :icon, :vis, :feat, :apk, :dev)')
            ->execute($params);
    } else {
        $pdo->prepare('INSERT INTO {store_items} (slug, name, category, short_description, description, icon_path, visibility, featured, apk_id) VALUES (:slug, :name, :cat, :short, :desc, :icon, :vis, :feat, :apk)')
            ->execute($params);
    }
    return (int) $pdo->lastInsertId();
}

/** Eintrag aktualisieren. v8.0: developer_id wird nur angefasst,
 *  wenn der Schlüssel in $data gesetzt ist (Admin-Formular) und die
 *  Spalte existiert — andere Aufrufer überschreiben ihn nicht. */
function storeUpdateItem(int $id, array $data): void
{
    $params = [
        ':name' => (string) $data['name'],
        ':cat' => (string) $data['category'],
        ':short' => (string) ($data['short_description'] ?? ''),
        ':desc' => (string) ($data['description'] ?? ''),
        ':icon' => (string) ($data['icon_path'] ?? ''),
        ':vis' => in_array($data['visibility'] ?? '', ['public', 'members', 'hidden'], true) ? $data['visibility'] : 'hidden',
        ':feat' => !empty($data['featured']) ? 1 : 0,
        ':id' => $id,
    ];
    $devSql = '';
    if (array_key_exists('developer_id', $data) && storeDeveloperColumnExists()) {
        $devSql = ', developer_id = :dev';
        $params[':dev'] = !empty($data['developer_id']) ? (int) $data['developer_id'] : null;
    }
    getPDO()->prepare('UPDATE {store_items} SET name = :name, category = :cat, short_description = :short, description = :desc, icon_path = :icon, visibility = :vis, featured = :feat' . $devSql . ' WHERE id = :id')
        ->execute($params);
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
    // ID vor dem UPDATE sichern (lastInsertId wäre danach 0).
    $fileId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE {store_items} SET updated_at = NOW() WHERE id = :id')->execute([':id' => $itemId]);
    return $fileId;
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
    // v8.0: Entwickler (developer_id, sonst APK-Besitzer) für die
    // „von …“-Zeile auf den Karten — nur mit vorhandenen Tabellen/
    // Spalten, sonst NULL-Spalten (Karten zeigen dann nichts).
    [$devCols, $devJoin] = storeDeveloperJoinSql();
    $sql = 'SELECT i.*, f.version AS latest_version, f.file_size AS latest_size, f.file_ext AS latest_ext, f.id AS latest_file_id, f.created_at AS latest_at' . $devCols . '
            FROM {store_items} i
            LEFT JOIN {store_files} f ON f.id = (SELECT id FROM {store_files} WHERE item_id = i.id ORDER BY created_at DESC, id DESC LIMIT 1)' . $devJoin . '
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
    // v8.0: Sortierung „bewertung“ (beste Bewertung zuerst) — über die
    // gecachten Spalten rating_avg/rating_count, vor deren Migration
    // per Subquery aus store_reviews, sonst wie „downloads“.
    $ratingOrder = ' ORDER BY i.featured DESC, i.downloads DESC, i.updated_at DESC';
    if (storeRatingColumnsExist()) {
        $ratingOrder = ' ORDER BY i.rating_avg DESC, i.rating_count DESC, i.downloads DESC, i.updated_at DESC';
    } elseif (storeReviewsExist()) {
        $ratingOrder = ' ORDER BY (SELECT COALESCE(AVG(r.rating), 0) FROM {store_reviews} r WHERE r.item_id = i.id) DESC,'
            . ' (SELECT COUNT(*) FROM {store_reviews} r2 WHERE r2.item_id = i.id) DESC, i.downloads DESC';
    }
    $sql .= match ($sort) {
        'downloads' => ' ORDER BY i.featured DESC, i.downloads DESC, i.updated_at DESC',
        'name' => ' ORDER BY i.name ASC',
        'bewertung' => $ratingOrder,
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

/** Download zählen (nur Zähler, keine IP). v8.0: Zusätzlich trägt
 *  store-download.php eingeloggte Mitglieder in store_downloads_log
 *  ein (eigener Verlauf + Update-Hinweise) — Gäste nie. */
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
    // v8.0: Bewertungen/Folgen/Download-Verlauf des Eintrags mit
    // löschen (falls die Tabellen schon migriert sind).
    foreach (['store_reviews', 'store_follows', 'store_downloads_log'] as $v8Table) {
        if (storeTableExists($v8Table)) {
            try {
                $pdo->prepare('DELETE FROM {' . $v8Table . '} WHERE item_id = :id')->execute([':id' => $id]);
            } catch (Throwable $ex) {
            }
        }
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
            // v8.0: APK-Besitzer wird Entwickler des Store-Eintrags
            // (nur gespeichert, wenn die Spalte schon existiert).
            'developer_id' => (int) ($apk['member_id'] ?? 0),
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

// =====================================================================
// v8.0: Bewertungen, Folgen, Entwickler-Seiten, Download-Verlauf
// ---------------------------------------------------------------------
// Schema (Migration des Parents, hier nur genutzt + per Guard
// optional — fehlt eine Tabelle/Spalte, entfällt das Feature still
// statt Fehler):
//   store_reviews(id, item_id, member_id, rating 1–5, title, body,
//                 created_at, updated_at, UNIQUE(item_id, member_id))
//   store_follows(item_id, member_id, created_at, PK(item_id, member_id))
//   store_downloads_log(id, item_id, file_id, member_id NULL, created_at)
//   store_items.developer_id INT UNSIGNED NULL,
//   store_items.rating_avg DECIMAL(3,2) DEFAULT 0,
//   store_items.rating_count INT DEFAULT 0
// =====================================================================

/** Beliebige Store-Tabelle vorhanden? (Ergebnis wird gecacht.) */
function storeTableExists(string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{' . $table . '}')]);
        $cache[$table] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $cache[$table] = false;
    }
    return $cache[$table];
}

/** Spalte in einer Tabelle vorhanden? (Ergebnis wird gecacht.) */
function storeColumnExists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{' . $table . '}'), ':c' => $column]);
        $cache[$key] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

function storeReviewsExist(): bool
{
    return storeTableExists('store_reviews');
}

function storeFollowsExist(): bool
{
    return storeTableExists('store_follows');
}

function storeDownloadsLogExists(): bool
{
    return storeTableExists('store_downloads_log');
}

function storeDeveloperColumnExists(): bool
{
    return storeColumnExists('store_items', 'developer_id');
}

function storeRatingColumnsExist(): bool
{
    return storeColumnExists('store_items', 'rating_avg') && storeColumnExists('store_items', 'rating_count');
}

/**
 * SQL-Bausteine für den Entwickler eines Eintrags (Alias i =
 * store_items): developer_id hat Vorrang, sonst der APK-Besitzer
 * (apks.member_id). Liefert [Select-Spalten, Join] mit den Aliasen
 * developer_member_id / developer_name / developer_username —
 * ohne Spalte und ohne apks-Tabelle als NULL-Spalten.
 */
function storeDeveloperJoinSql(): array
{
    $cols = ', dm.id AS developer_member_id, dm.display_name AS developer_name, dm.username AS developer_username';
    $hasDev = storeDeveloperColumnExists();
    $hasApks = storeTableExists('apks');
    if ($hasDev && $hasApks) {
        return [$cols, ' LEFT JOIN {apks} a ON a.id = i.apk_id LEFT JOIN {members} dm ON dm.id = COALESCE(NULLIF(i.developer_id, 0), a.member_id)'];
    }
    if ($hasDev) {
        return [$cols, ' LEFT JOIN {members} dm ON dm.id = i.developer_id'];
    }
    if ($hasApks) {
        return [$cols, ' LEFT JOIN {apks} a ON a.id = i.apk_id LEFT JOIN {members} dm ON dm.id = a.member_id'];
    }
    return [', NULL AS developer_member_id, NULL AS developer_name, NULL AS developer_username', ''];
}

/** Entwickler-Mitglied eines Eintrags oder null (developer_id,
 *  sonst APK-Besitzer). Nur aktive Mitglieder. */
function storeDeveloperForItem(array $item): ?array
{
    $memberId = 0;
    if (!empty($item['developer_id'])) {
        $memberId = (int) $item['developer_id'];
    } elseif (!empty($item['developer_member_id'])) {
        $memberId = (int) $item['developer_member_id'];
    } elseif (!empty($item['apk_id']) && storeTableExists('apks')) {
        try {
            $stmt = getPDO()->prepare('SELECT member_id FROM {apks} WHERE id = :a LIMIT 1');
            $stmt->execute([':a' => (int) $item['apk_id']]);
            $memberId = (int) ($stmt->fetchColumn() ?: 0);
        } catch (Throwable $ex) {
            $memberId = 0;
        }
    }
    if ($memberId <= 0) {
        return null;
    }
    try {
        $stmt = getPDO()->prepare("SELECT id, username, display_name, avatar_url, bio FROM {members} WHERE id = :id AND status = 'active' LIMIT 1");
        $stmt->execute([':id' => $memberId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/**
 * Sichtbare Store-Einträge eines Entwicklers (developer_id = Mitglied
 * ODER eigene APKs), inkl. neuester Datei + Entwickler-Spalten —
 * gleiche Zeilenform wie storeListItems(), damit die Karten gleich
 * aussehen. Versteckte Einträge erscheinen nie, „nur Mitglieder“
 * nur für Eingeloggte.
 */
function storeDeveloperItems(int $memberId, bool $loggedIn): array
{
    if (!storeTablesExist() || $memberId <= 0) {
        return [];
    }
    $hasDev = storeDeveloperColumnExists();
    $hasApks = storeTableExists('apks');
    if (!$hasDev && !$hasApks) {
        return [];
    }
    $vis = $loggedIn ? ['public', 'members'] : ['public'];
    [$devCols, $devJoin] = storeDeveloperJoinSql();
    $conds = [];
    $params = [];
    if ($hasDev) {
        $conds[] = 'i.developer_id = :dev1';
        $params[':dev1'] = $memberId;
    }
    if ($hasApks) {
        $conds[] = 'i.apk_id IN (SELECT id FROM {apks} WHERE member_id = :dev2)';
        $params[':dev2'] = $memberId;
    }
    $sql = 'SELECT i.*, f.version AS latest_version, f.file_size AS latest_size, f.file_ext AS latest_ext, f.id AS latest_file_id, f.created_at AS latest_at' . $devCols . '
            FROM {store_items} i
            LEFT JOIN {store_files} f ON f.id = (SELECT id FROM {store_files} WHERE item_id = i.id ORDER BY created_at DESC, id DESC LIMIT 1)' . $devJoin . '
            WHERE i.visibility IN (' . implode(',', array_map(static fn(string $v): string => "'" . $v . "'", $vis)) . ')
              AND (' . implode(' OR ', $conds) . ')
            ORDER BY i.featured DESC, i.downloads DESC, i.updated_at DESC';
    try {
        $stmt = getPDO()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Bewertungs-Zusammenfassung aus einer Eintrags-Zeile (gecachte
 *  Spalten). Ohne Spalten: 0/0 — für die Detailseite gibt es
 *  storeRatingSummaryForItem() mit Live-Berechnung. */
function storeRatingSummary(array $item): array
{
    return [
        'avg' => isset($item['rating_avg']) ? (float) $item['rating_avg'] : 0.0,
        'count' => isset($item['rating_count']) ? (int) $item['rating_count'] : 0,
    ];
}

/** Bewertungs-Zusammenfassung eines Eintrags: gecachte Spalten,
 *  sonst (vor deren Migration) live aus store_reviews berechnet. */
function storeRatingSummaryForItem(int $itemId, ?array $item = null): array
{
    if ($item !== null && isset($item['rating_count'])) {
        return storeRatingSummary($item);
    }
    if (!storeReviewsExist()) {
        return ['avg' => 0.0, 'count' => 0];
    }
    try {
        $stmt = getPDO()->prepare('SELECT COALESCE(AVG(rating), 0) AS avg_rating, COUNT(*) AS cnt FROM {store_reviews} WHERE item_id = :item');
        $stmt->execute([':item' => $itemId]);
        $row = $stmt->fetch();
        return ['avg' => round((float) ($row['avg_rating'] ?? 0), 2), 'count' => (int) ($row['cnt'] ?? 0)];
    } catch (Throwable $ex) {
        return ['avg' => 0.0, 'count' => 0];
    }
}

/** Gecachte rating_avg/rating_count eines Eintrags neu berechnen
 *  (nach Anlegen/Ändern/Löschen einer Bewertung). Ohne Spalten: no-op. */
function storeRefreshRating(int $itemId): void
{
    if (!storeRatingColumnsExist() || !storeReviewsExist()) {
        return;
    }
    try {
        getPDO()->prepare('UPDATE {store_items} SET rating_avg = (SELECT COALESCE(AVG(rating), 0) FROM {store_reviews} WHERE item_id = :i1), rating_count = (SELECT COUNT(*) FROM {store_reviews} WHERE item_id = :i2) WHERE id = :id')
            ->execute([':i1' => $itemId, ':i2' => $itemId, ':id' => $itemId]);
    } catch (Throwable $ex) {
    }
}

/** Sterne als HTML (★★★★☆) + optional „4,5 (12)“. */
function storeStarsHtml(float $avg, int $count, bool $showCount = true): string
{
    if ($count <= 0) {
        return '';
    }
    $filled = max(0, min(5, (int) round($avg)));
    $stars = str_repeat('★', $filled) . str_repeat('☆', 5 - $filled);
    $label = number_format($avg, 1, ',', '.') . ' von 5 Sternen (' . $count . ' ' . ($count === 1 ? 'Bewertung' : 'Bewertungen') . ')';
    $html = '<span class="store-stars" role="img" aria-label="' . e($label) . '" title="' . e($label) . '">' . $stars . '</span>';
    if ($showCount) {
        $html .= ' <span class="store-rating-text">' . e(number_format($avg, 1, ',', '.')) . ' (' . $count . ')</span>';
    }
    return $html;
}

/** Bewertungen eines Eintrags (neueste zuerst, mit Autor-Daten). */
function storeReviewsForItem(int $itemId, int $limit = 50): array
{
    if (!storeReviewsExist()) {
        return [];
    }
    $limit = max(1, min(200, $limit));
    try {
        $stmt = getPDO()->prepare('SELECT r.*, m.username, m.display_name, m.avatar_url FROM {store_reviews} r JOIN {members} m ON m.id = r.member_id WHERE r.item_id = :item ORDER BY r.created_at DESC, r.id DESC LIMIT :lim');
        $stmt->bindValue(':item', $itemId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Eigene Bewertung eines Mitglieds zu einem Eintrag oder null. */
function storeReviewByMember(int $itemId, int $memberId): ?array
{
    if (!storeReviewsExist()) {
        return null;
    }
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {store_reviews} WHERE item_id = :item AND member_id = :m LIMIT 1');
        $stmt->execute([':item' => $itemId, ':m' => $memberId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/** Bewertung anlegen oder eigene ändern (eine pro Mitglied/Eintrag). */
function storeSaveReview(int $itemId, int $memberId, int $rating, string $title, string $body): bool
{
    if (!storeReviewsExist() || $rating < 1 || $rating > 5) {
        return false;
    }
    try {
        getPDO()->prepare('INSERT INTO {store_reviews} (item_id, member_id, rating, title, body) VALUES (:item, :m, :r, :t, :b)
                           ON DUPLICATE KEY UPDATE rating = VALUES(rating), title = VALUES(title), body = VALUES(body), updated_at = NOW()')
            ->execute([
                ':item' => $itemId,
                ':m' => $memberId,
                ':r' => $rating,
                ':t' => mb_substr($title, 0, 120),
                ':b' => mb_substr($body, 0, 2000),
            ]);
        storeRefreshRating($itemId);
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Eine Bewertung laden (für Berechtigungs-Check) oder null. */
function storeGetReview(int $reviewId): ?array
{
    if (!storeReviewsExist()) {
        return null;
    }
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {store_reviews} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $reviewId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $ex) {
        return null;
    }
}

/** Bewertung löschen (Autor oder Moderation — Check macht der Aufrufer). */
function storeDeleteReview(int $reviewId): bool
{
    $review = storeGetReview($reviewId);
    if ($review === null) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('DELETE FROM {store_reviews} WHERE id = :id');
        $stmt->execute([':id' => $reviewId]);
        storeRefreshRating((int) $review['item_id']);
        return $stmt->rowCount() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/**
 * Bewertung melden → Tabelle reports (wie melden.php, landet in
 * Admin → Meldungen). Bevorzugt target_type 'store_review'; kennt
 * das ENUM den Wert noch nicht, Fallback 'profil' +
 * target_kind 'store_review', damit die Meldung nicht verloren geht.
 */
function storeReportReview(int $reviewId, int $reporterId, string $reason): bool
{
    $reason = mb_substr(trim($reason), 0, 500);
    if ($reviewId <= 0 || $reporterId <= 0 || mb_strlen($reason) < 5) {
        return false;
    }
    try {
        getPDO()->prepare("INSERT INTO {reports} (reporter_id, target_type, target_kind, target_id, reason, status) VALUES (:r, 'store_review', '', :id, :reason, 'open')")
            ->execute([':r' => $reporterId, ':id' => $reviewId, ':reason' => $reason]);
        return true;
    } catch (Throwable $ex) {
        try {
            getPDO()->prepare("INSERT INTO {reports} (reporter_id, target_type, target_kind, target_id, reason, status) VALUES (:r, 'profil', 'store_review', :id, :reason, 'open')")
                ->execute([':r' => $reporterId, ':id' => $reviewId, ':reason' => '[Store-Bewertung #' . $reviewId . '] ' . mb_substr($reason, 0, 460)]);
            return true;
        } catch (Throwable $ex2) {
            return false;
        }
    }
}

/** Folgt das Mitglied diesem Eintrag? */
function storeIsFollowing(int $itemId, int $memberId): bool
{
    if (!storeFollowsExist() || $memberId <= 0) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {store_follows} WHERE item_id = :item AND member_id = :m');
        $stmt->execute([':item' => $itemId, ':m' => $memberId]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Folgen umschalten. Rückgabe: true = folgt jetzt, false = folgt
 *  nicht mehr, null = Tabelle fehlt/Fehler. */
function storeToggleFollow(int $itemId, int $memberId): ?bool
{
    if (!storeFollowsExist() || $memberId <= 0) {
        return null;
    }
    try {
        if (storeIsFollowing($itemId, $memberId)) {
            getPDO()->prepare('DELETE FROM {store_follows} WHERE item_id = :item AND member_id = :m')
                ->execute([':item' => $itemId, ':m' => $memberId]);
            return false;
        }
        getPDO()->prepare('INSERT IGNORE INTO {store_follows} (item_id, member_id) VALUES (:item, :m)')
            ->execute([':item' => $itemId, ':m' => $memberId]);
        return true;
    } catch (Throwable $ex) {
        return null;
    }
}

/** Anzahl Follower eines Eintrags. */
function storeFollowerCount(int $itemId): int
{
    if (!storeFollowsExist()) {
        return 0;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {store_follows} WHERE item_id = :item');
        $stmt->execute([':item' => $itemId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

/**
 * Download eines eingeloggten Mitglieds protokollieren (eigener
 * Verlauf in meine-downloads.php + Update-Hinweise). Gäste werden
 * NIE eingetragen, keine IP. Ohne Tabelle: stiller No-op.
 */
function storeLogDownload(int $itemId, int $fileId, int $memberId): void
{
    if ($memberId <= 0 || !storeDownloadsLogExists()) {
        return;
    }
    try {
        getPDO()->prepare('INSERT INTO {store_downloads_log} (item_id, file_id, member_id) VALUES (:item, :file, :m)')
            ->execute([':item' => $itemId, ':file' => $fileId, ':m' => $memberId]);
    } catch (Throwable $ex) {
    }
}

/**
 * Download-Verlauf eines Mitglieds, je Eintrag eine Zeile (letzter
 * Download): heruntergeladene Version, Anzahl, Datum, neueste
 * Version + update_available, wenn es eine neuere Datei gibt als
 * die zuletzt heruntergeladene. Inzwischen versteckte Einträge
 * erscheinen nicht mehr.
 */
function storeMyDownloads(int $memberId): array
{
    if ($memberId <= 0 || !storeDownloadsLogExists() || !storeTablesExist()) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare(
            'SELECT l.item_id, l.file_id AS downloaded_file_id, l.created_at AS downloaded_at,
                    i.slug, i.name, i.category, i.icon_path, i.visibility, i.downloads AS item_downloads,
                    df.version AS downloaded_version,
                    lf.id AS latest_file_id, lf.version AS latest_version, lf.created_at AS latest_at,
                    (SELECT COUNT(*) FROM {store_downloads_log} l2 WHERE l2.member_id = :m2 AND l2.item_id = l.item_id) AS download_count
             FROM {store_downloads_log} l
             JOIN {store_items} i ON i.id = l.item_id
             LEFT JOIN {store_files} df ON df.id = l.file_id
             LEFT JOIN {store_files} lf ON lf.id = (SELECT id FROM {store_files} WHERE item_id = i.id ORDER BY created_at DESC, id DESC LIMIT 1)
             WHERE l.member_id = :m AND i.visibility IN (\'public\', \'members\')
             ORDER BY l.created_at DESC, l.id DESC'
        );
        $stmt->execute([':m' => $memberId, ':m2' => $memberId]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $itemId = (int) $row['item_id'];
            if (isset($rows[$itemId])) {
                continue; // nur der letzte Download je Eintrag
            }
            $row['update_available'] = !empty($row['latest_file_id'])
                && (int) $row['latest_file_id'] > (int) $row['downloaded_file_id'];
            $rows[$itemId] = $row;
        }
        return array_values($rows);
    } catch (Throwable $ex) {
        return [];
    }
}

/** Eigenen Download-Verlauf komplett löschen. */
function storeClearMyDownloads(int $memberId): bool
{
    if ($memberId <= 0 || !storeDownloadsLogExists()) {
        return false;
    }
    try {
        getPDO()->prepare('DELETE FROM {store_downloads_log} WHERE member_id = :m')->execute([':m' => $memberId]);
        return true;
    } catch (Throwable $ex) {
        return false;
    }
}

/**
 * Benachrichtigungs-Typ für Store-Updates: 'store_update', sobald
 * das notifications.type-ENUM den Wert kennt — sonst Fallback
 * 'apk_approved', damit der Hinweis nicht still verloren geht.
 */
function storeNotifyType(): string
{
    static $type = null;
    if ($type !== null) {
        return $type;
    }
    $type = 'apk_approved';
    try {
        $stmt = getPDO()->prepare('SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{notifications}'), ':c' => 'type']);
        if (str_contains((string) $stmt->fetchColumn(), "'store_update'")) {
            $type = 'store_update';
        }
    } catch (Throwable $ex) {
    }
    return $type;
}

/**
 * Update-Hinweis an Follower + frühere Downloader eines Eintrags
 * (neue Version hochgeladen, z. B. im Admin). Der Entwickler selbst
 * wird ausgelassen, versteckte Einträge benachrichtigen niemanden.
 * Gibt die Anzahl benachrichtigter Mitglieder zurück.
 */
function storeNotifyItemUpdate(int $itemId, string $version): int
{
    $item = storeGetItem($itemId);
    if ($item === null || (string) $item['visibility'] === 'hidden' || !function_exists('notifyMember')) {
        return 0;
    }
    $recipients = [];
    try {
        if (storeFollowsExist()) {
            $stmt = getPDO()->prepare('SELECT member_id FROM {store_follows} WHERE item_id = :item');
            $stmt->execute([':item' => $itemId]);
            foreach ($stmt->fetchAll() as $row) {
                $recipients[(int) $row['member_id']] = true;
            }
        }
        if (storeDownloadsLogExists()) {
            $stmt = getPDO()->prepare('SELECT DISTINCT member_id FROM {store_downloads_log} WHERE item_id = :item AND member_id IS NOT NULL');
            $stmt->execute([':item' => $itemId]);
            foreach ($stmt->fetchAll() as $row) {
                $recipients[(int) $row['member_id']] = true;
            }
        }
    } catch (Throwable $ex) {
        return 0;
    }
    $developer = storeDeveloperForItem($item);
    if ($developer !== null) {
        unset($recipients[(int) $developer['id']]);
    }
    $message = 'Neue Version v' . $version . ' von „' . (string) $item['name'] . '“ ist im Store verfügbar.';
    $link = 'store.php?eintrag=' . urlencode((string) $item['slug']);
    $sent = 0;
    foreach (array_keys($recipients) as $memberId) {
        if ($memberId <= 0 || $sent >= 500) {
            continue;
        }
        notifyMember($memberId, storeNotifyType(), null, $itemId, $message, $link);
        $sent++;
    }
    return $sent;
}
