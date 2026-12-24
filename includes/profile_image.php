<?php
// v8.9.0: Profilbild-/Banner-Upload mit Crop (Canvas) + Server-Validierung.
// Avatar max. 512x512, Banner max. 1600x400. Re-Encode via GD (Metadaten
// raus), ohne GD werden nur bereits exakt zugeschnittene Canvas-Daten
// angenommen (die sind metadatenfrei). GIF wird statisch (erstes Bild).
declare(strict_types=1);

function profileImageDir(): ?string
{
    $dir = __DIR__ . '/../uploads/profil';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return null;
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "php_admin_flag engine off\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|asp|aspx|shtml|html?)$\">\n  Require all denied\n</FilesMatch>\nOptions -ExecCGI\n");
    }
    return $dir;
}

/** Altes lokales Profilbild/Banner löschen (nur uploads/profil/). */
function profileImageDeleteLocal(string $path): void
{
    if (preg_match('#^uploads/profil/[A-Za-z0-9_\-]+\.(jpg|png|gif|webp)$#', $path)) {
        @unlink(__DIR__ . '/../' . $path);
    }
}

/**
 * Bild-Bytes validieren + (mit GD) neu kodieren/resizen.
 * $kind: avatar (quadratisch, max 512) | banner (4:1, max 1600x400).
 * Rückgabe: ok/path oder ok/error.
 */
function profileImageSaveBytes(string $bytes, int $memberId, string $kind): array
{
    $maxBytes = $kind === 'avatar' ? 2 * 1024 * 1024 : 3 * 1024 * 1024;
    if ($bytes === '' || strlen($bytes) > $maxBytes) {
        return ['ok' => false, 'error' => 'Das Bild ist zu groß (max. ' . ($kind === 'avatar' ? '2' : '3') . ' MB nach dem Zuschneiden).'];
    }
    $info = @getimagesizefromstring($bytes);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if ($info === false || !isset($allowed[$info['mime']])) {
        return ['ok' => false, 'error' => 'Nur Bilder als JPG, PNG, GIF oder WebP sind erlaubt.'];
    }
    [$w, $h] = [(int) $info[0], (int) $info[1]];
    if ($w < 32 || $h < 32 || $w > 6000 || $h > 6000) {
        return ['ok' => false, 'error' => 'Ungültige Bildgröße (' . $w . 'x' . $h . ').'];
    }
    if ($kind === 'avatar' && abs($w - $h) > 2) {
        return ['ok' => false, 'error' => 'Das Profilbild muss quadratisch zugeschnitten sein.'];
    }
    if ($kind === 'banner' && abs($w / max(1, $h) - 4.0) > 0.08) {
        return ['ok' => false, 'error' => 'Das Banner muss im Format 4:1 zugeschnitten sein.'];
    }
    $dir = profileImageDir();
    if ($dir === null) {
        return ['ok' => false, 'error' => 'Der Upload-Ordner konnte nicht angelegt werden.'];
    }
    $targetW = $kind === 'avatar' ? min(512, $w) : min(1600, $w);
    $targetH = $kind === 'avatar' ? $targetW : (int) round($targetW / 4);
    $ext = $allowed[$info['mime']];
    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return ['ok' => false, 'error' => 'Das Bild konnte nicht gelesen werden.'];
        }
        $dst = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $transparent);
        // Center-Crop auf Ziel-Seitenverhältnis (Canvas liefert schon exakt).
        $scale = max($targetW / $w, $targetH / $h);
        $cropW = (int) round($targetW / $scale);
        $cropH = (int) round($targetH / $scale);
        imagecopyresampled($dst, $src, 0, 0, (int) (($w - $cropW) / 2), (int) (($h - $cropH) / 2), $targetW, $targetH, $cropW, $cropH);
        imagedestroy($src);
        if ($ext === 'gif') {
            $ext = 'png'; // statisch, Animation geht beim Crop verloren
        }
        $name = $kind . '_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $ok = match ($ext) {
            'jpg' => imagejpeg($dst, $dir . '/' . $name, 88),
            'webp' => function_exists('imagewebp') ? imagewebp($dst, $dir . '/' . $name, 88) : imagepng($dst, $dir . '/' . ($name = substr($name, 0, -4) . 'png')),
            default => imagepng($dst, $dir . '/' . $name, 6),
        };
        imagedestroy($dst);
        if (!$ok) {
            return ['ok' => false, 'error' => 'Das Bild konnte nicht gespeichert werden.'];
        }
        return ['ok' => true, 'path' => 'uploads/profil/' . $name];
    }
    // Ohne GD: nur exakt passende Canvas-Ergebnisse direkt übernehmen.
    if ($w > $targetW || $h > $targetH) {
        return ['ok' => false, 'error' => 'Bitte das Bild im Editor zuschneiden (max. ' . $targetW . 'x' . $targetH . ').'];
    }
    $name = $kind . '_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (@file_put_contents($dir . '/' . $name, $bytes) === false) {
        return ['ok' => false, 'error' => 'Das Bild konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/profil/' . $name];
}

/** Canvas-Data-URL (data:image/...;base64,...) strikt parsen + speichern. */
function profileImageSaveDataUrl(string $dataUrl, int $memberId, string $kind): array
{
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', trim($dataUrl), $m)) {
        return ['ok' => false, 'error' => 'Ungültige Bilddaten aus dem Editor.'];
    }
    $bytes = base64_decode($m[2], true);
    if ($bytes === false) {
        return ['ok' => false, 'error' => 'Ungültige Bilddaten aus dem Editor.'];
    }
    return profileImageSaveBytes($bytes, $memberId, $kind);
}

/** Roh-Upload ohne JS/Canvas: validieren, serverseitig center-croppen. */
function profileImageHandleUpload(array $file, int $memberId, string $kind): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Der Bild-Upload ist fehlgeschlagen (Datei evtl. zu groß für den Server).'];
    }
    if ((int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Das Bild darf höchstens 8 MB groß sein.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Der Bild-Upload ist fehlgeschlagen.'];
    }
    $bytes = (string) @file_get_contents($tmp);
    // Rohbild darf rechteckig sein: GD-Center-Crop in SaveBytes, dafür
    // hier nur Typ/Größe vorprüfen und Maße an SaveBytes durchreichen,
    // indem wir bei Nicht-Quadrat/4:1 direkt über GD zuschneiden.
    $info = @getimagesizefromstring($bytes);
    if ($info === false || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
        return ['ok' => false, 'error' => 'Nur Bilder als JPG, PNG, GIF oder WebP sind erlaubt.'];
    }
    if (!function_exists('imagecreatefromstring')) {
        return profileImageSaveBytes($bytes, $memberId, $kind);
    }
    // Auf Zielverhältnis vor-croppen, dann normal speichern.
    $src = @imagecreatefromstring($bytes);
    if ($src === false) {
        return ['ok' => false, 'error' => 'Das Bild konnte nicht gelesen werden.'];
    }
    [$w, $h] = [imagesx($src), imagesy($src)];
    $ratio = $kind === 'avatar' ? 1.0 : 4.0;
    $cropW = $w;
    $cropH = (int) round($w / $ratio);
    if ($cropH > $h) {
        $cropH = $h;
        $cropW = (int) round($h * $ratio);
    }
    $dst = imagecrop($src, ['x' => (int) (($w - $cropW) / 2), 'y' => (int) (($h - $cropH) / 2), 'width' => $cropW, 'height' => $cropH]);
    imagedestroy($src);
    if ($dst === false) {
        return ['ok' => false, 'error' => 'Das Bild konnte nicht zugeschnitten werden.'];
    }
    ob_start();
    imagepng($dst);
    $png = (string) ob_get_clean();
    imagedestroy($dst);
    return profileImageSaveBytes($png, $memberId, $kind);
}
