<?php
// v7.3: APK-Downloads — Hochladen (.apk, max. 100 MB), Freigabe durch
// Mod/Admin (Moderations-Queue, Typ apk), Download-Zähler (ohne eigene
// Downloads des Hochladers), Versionsverlauf. Nur für Mitglieder.
declare(strict_types=1);

/** Tabellen der APK-Funktion vorhanden? */
function apkTablesExist(): bool
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => 'apks']);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Dateigröße lesbar (z. B. "12,4 MB"). */
function apkFormatSize(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    return number_format($bytes / 1024 / 1024, 1, ',', '.') . ' MB';
}

/**
 * APK-Datei prüfen: nur .apk, max. 100 MB, MIME
 * application/vnd.android.package-archive oder application/zip, und die
 * ZIP-Struktur muss eine AndroidManifest.xml enthalten (echte APKs sind
 * ZIPs — ein striktes MIME-Check würde echte APKs ablehnen; eine als
 * .apk getarnte .php-Datei scheitert am ZIP-Check).
 */
function apkValidateApk(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'error' => 'Die APK ist größer als das Upload-Limit des Servers (upload_max_filesize: '
                . (string) ini_get('upload_max_filesize') . ', post_max_size: ' . (string) ini_get('post_max_size')
                . '). Kleinere Datei wählen oder beide Werte im Hosting erhöhen (nginx: auch client_max_body_size).'];
        }
        if ($code === UPLOAD_ERR_PARTIAL) {
            return ['ok' => false, 'error' => 'Der Upload wurde abgebrochen (Verbindung unterbrochen?) — bitte erneut versuchen.'];
        }
        if ($code === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'Bitte eine .apk-Datei auswählen.'];
        }
        return ['ok' => false, 'error' => 'Upload-Fehler (Code ' . $code . ') — Server-Temp-Ordner/Schreibrechte prüfen.'];
    }
    $name = (string) ($file['name'] ?? '');
    if (!str_ends_with(strtolower($name), '.apk')) {
        return ['ok' => false, 'error' => 'Nur .apk-Dateien sind erlaubt.'];
    }
    if ((int) ($file['size'] ?? 0) > 100 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Die APK darf höchstens 100 MB groß sein.'];
    }
    if ((int) ($file['size'] ?? 0) <= 0) {
        return ['ok' => false, 'error' => 'Die Datei ist leer.'];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $f = finfo_open(FILEINFO_MIME_TYPE);
        if ($f !== false) {
            $mime = (string) finfo_file($f, (string) $file['tmp_name']);
            finfo_close($f);
        }
    }
    if ($mime !== '' && !in_array($mime, ['application/vnd.android.package-archive', 'application/zip', 'application/octet-stream'], true)) {
        return ['ok' => false, 'error' => 'Ungültiger Dateityp (' . $mime . ') — nur echte APK-Dateien.'];
    }
    if (!class_exists('ZipArchive')) {
        // v7.9.2: Ohne zip-Erweiterung annehmen + Warnung (Moderation
        // prüft vor Freigabe), statt Upload komplett zu blockieren.
        return ['ok' => true, 'warning' => 'Hinweis: Die PHP-Erweiterung „zip“ fehlt, die APK konnte nicht auf AndroidManifest.xml geprüft werden.'];
    }
    $zip = new ZipArchive();
    if ($zip->open((string) $file['tmp_name']) !== true) {
        return ['ok' => false, 'error' => 'Die Datei ist keine gültige APK (kein lesbares ZIP-Archiv).'];
    }
    $found = false;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        if (ltrim(str_replace('\\', '/', (string) $zip->getNameIndex($i)), './') === 'AndroidManifest.xml') {
            $found = true;
            break;
        }
    }
    $zip->close();
    if (!$found) {
        return ['ok' => false, 'error' => 'Die Datei ist keine gültige APK (keine AndroidManifest.xml gefunden).'];
    }
    return ['ok' => true, 'warning' => ''];
}

/** uploads/apk/ anlegen + Schutzdateien. Pfad oder '' bei Fehler. */
function apkEnsureUploadDir(): string
{
    $dir = __DIR__ . '/../uploads/apk';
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

/** APK-Datei speichern (zufälliger Dateiname, uploads/apk/). */
function apkStoreUpload(array $file, int $memberId): array
{
    $check = apkValidateApk($file);
    if (!$check['ok']) {
        return $check;
    }
    $dir = apkEnsureUploadDir();
    if ($dir === '') {
        return ['ok' => false, 'error' => 'Der Ordner uploads/apk/ fehlt oder ist nicht beschreibbar — bitte per FTP anlegen und Schreibrechte geben.'];
    }
    $name = 'apk_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.apk';
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Die Datei konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/apk/' . $name, 'size' => (int) ($file['size'] ?? filesize($dest)), 'warning' => (string) ($check['warning'] ?? '')];
}

/** Icon/Bild für eine APK prüfen + speichern (wie Wall-Bilder). */
function apkStoreIcon(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Bild-Upload fehlgeschlagen.'];
    }
    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Das Bild darf höchstens 2 MB groß sein.'];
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
    $dir = apkEnsureUploadDir();
    if ($dir === '') {
        return ['ok' => false, 'error' => 'Der Ordner uploads/apk/ fehlt oder ist nicht beschreibbar.'];
    }
    $name = 'apk_icon_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Das Bild konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/apk/' . $name];
}

/** Neue APK anlegen (Status wartet auf Freigabe). Gibt die ID zurück. */
function apkCreate(int $memberId, string $name, string $version, string $description, string $filePath, int $fileSize, string $iconPath): int
{
    $pdo = getPDO();
    $pdo->prepare('INSERT INTO {apks} (member_id, name, version, description, file_path, file_size, icon_path, status) VALUES (:m, :n, :v, :d, :f, :s, :i, \'waiting\')')
        ->execute([':m' => $memberId, ':n' => $name, ':v' => $version, ':d' => $description, ':f' => $filePath, ':s' => $fileSize, ':i' => $iconPath]);
    return (int) $pdo->lastInsertId();
}

/** Freigegebene APKs (neueste zuerst). */
function apkListApproved(): array
{
    if (!apkTablesExist()) {
        return [];
    }
    $stmt = getPDO()->query("SELECT a.*, m.username, m.display_name FROM {apks} a JOIN {members} m ON m.id = a.member_id WHERE a.status = 'approved' ORDER BY a.created_at DESC, a.id DESC");
    return $stmt->fetchAll();
}

/** Eigene APKs eines Mitglieds (alle Status). */
function apkListOwn(int $memberId): array
{
    if (!apkTablesExist()) {
        return [];
    }
    $stmt = getPDO()->prepare('SELECT a.*, m.username, m.display_name FROM {apks} a JOIN {members} m ON m.id = a.member_id WHERE a.member_id = :m ORDER BY a.created_at DESC, a.id DESC');
    $stmt->execute([':m' => $memberId]);
    return $stmt->fetchAll();
}

/** Wartende APKs (Moderation). */
function apkListWaiting(): array
{
    if (!apkTablesExist()) {
        return [];
    }
    $stmt = getPDO()->query("SELECT a.*, m.username, m.display_name FROM {apks} a JOIN {members} m ON m.id = a.member_id WHERE a.status = 'waiting' ORDER BY a.created_at ASC, a.id ASC");
    return $stmt->fetchAll();
}

/** Alle APKs (Admin). */
function apkListAll(): array
{
    if (!apkTablesExist()) {
        return [];
    }
    $stmt = getPDO()->query('SELECT a.*, m.username, m.display_name FROM {apks} a JOIN {members} m ON m.id = a.member_id ORDER BY a.created_at DESC, a.id DESC');
    return $stmt->fetchAll();
}

/** Eine APK (oder null). */
function apkGet(int $id): ?array
{
    if (!apkTablesExist()) {
        return null;
    }
    $stmt = getPDO()->prepare('SELECT a.*, m.username, m.display_name FROM {apks} a JOIN {members} m ON m.id = a.member_id WHERE a.id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Ältere Versionen einer APK (neueste zuerst). */
function apkVersions(int $apkId): array
{
    if (!apkTablesExist()) {
        return [];
    }
    $stmt = getPDO()->prepare('SELECT * FROM {apk_versions} WHERE apk_id = :a ORDER BY created_at DESC, id DESC');
    $stmt->execute([':a' => $apkId]);
    return $stmt->fetchAll();
}

/** Status setzen (approved/rejected/waiting). */
function apkSetStatus(int $id, string $status): bool
{
    if (!in_array($status, ['approved', 'rejected', 'waiting'], true)) {
        return false;
    }
    $stmt = getPDO()->prepare('UPDATE {apks} SET status = :s WHERE id = :id');
    $stmt->execute([':s' => $status, ':id' => $id]);
    return $stmt->rowCount() > 0;
}

/** APK + alle Versionen + Dateien löschen. */
function apkDelete(int $id): bool
{
    $apk = apkGet($id);
    if ($apk === null) {
        return false;
    }
    $root = realpath(__DIR__ . '/..');
    $paths = [(string) $apk['file_path'], (string) ($apk['icon_path'] ?? '')];
    foreach (apkVersions($id) as $v) {
        $paths[] = (string) $v['file_path'];
    }
    foreach ($paths as $rel) {
        if ($rel === '' || $root === false) {
            continue;
        }
        $real = realpath($root . '/' . $rel);
        if ($real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR)) {
            @unlink($real);
        }
    }
    $pdo = getPDO();
    // v7.9.3: Verknüpften Store-Eintrag mit löschen (sonst bleibt er
    // als Karteileiche im Store) und Tombstone entfernen.
    try {
        $stmt = $pdo->prepare('SELECT id FROM {store_items} WHERE apk_id = :a');
        $stmt->execute([':a' => $id]);
        $storeItemId = (int) $stmt->fetchColumn();
        if ($storeItemId > 0) {
            $stmt = $pdo->prepare('SELECT file_path FROM {store_files} WHERE item_id = :i');
            $stmt->execute([':i' => $storeItemId]);
            foreach ($stmt->fetchAll() as $f) {
                $rel = (string) $f['file_path'];
                if ($rel !== '' && $root !== false && str_starts_with($rel, 'uploads/store/')) {
                    $real = realpath($root . '/' . $rel);
                    if ($real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'store' . DIRECTORY_SEPARATOR)) {
                        @unlink($real);
                    }
                }
            }
            $pdo->prepare('DELETE FROM {store_screenshots} WHERE item_id = :i')->execute([':i' => $storeItemId]);
            $pdo->prepare('DELETE FROM {store_files} WHERE item_id = :i')->execute([':i' => $storeItemId]);
            $pdo->prepare('DELETE FROM {store_items} WHERE id = :i')->execute([':i' => $storeItemId]);
        }
        $pdo->prepare('DELETE FROM {store_sync_excluded} WHERE apk_id = :a')->execute([':a' => $id]);
    } catch (Throwable $ex) {
        // Store-Tabellen fehlen (halb aktualisiert) — APK-Löschung läuft weiter.
    }
    $pdo->prepare('DELETE FROM {apk_downloads} WHERE apk_id = :a')->execute([':a' => $id]);
    $pdo->prepare('DELETE FROM {apk_versions} WHERE apk_id = :a')->execute([':a' => $id]);
    $pdo->prepare('DELETE FROM {apks} WHERE id = :a')->execute([':a' => $id]);
    return true;
}

/** Download zählen (eigene Downloads des Hochladers zählen nicht). */
function apkRecordDownload(int $apkId, int $memberId): void
{
    $apk = apkGet($apkId);
    if ($apk === null || (int) $apk['member_id'] === $memberId) {
        return;
    }
    $pdo = getPDO();
    $pdo->prepare('UPDATE {apks} SET downloads = downloads + 1 WHERE id = :a')->execute([':a' => $apkId]);
    try {
        $pdo->prepare('INSERT INTO {apk_downloads} (apk_id, member_id) VALUES (:a, :m)')->execute([':a' => $apkId, ':m' => $memberId]);
    } catch (Throwable $ex) {
    }
}

/** Downloads gesamt (alle APKs). */
function apkTotalDownloads(): int
{
    if (!apkTablesExist()) {
        return 0;
    }
    try {
        return (int) getPDO()->query('SELECT COALESCE(SUM(downloads), 0) FROM {apks}')->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}
