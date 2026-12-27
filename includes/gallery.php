<?php
// v9.0.1: Profil-Galerie — Alben, Fotos, Likes, Kommentare, Melden.
// Sichtbarkeit: Gäste nie; private Alben nur Inhaber; Mitglieder-Alben
// nur, wenn Profil sichtbar (canViewMemberProfile) und keine Blockierung.
declare(strict_types=1);
require_once __DIR__ . '/profile_settings.php';

function galleryEnsureTables(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo = getPDO();
        $pdo->exec("CREATE TABLE IF NOT EXISTS {gallery_albums} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, title VARCHAR(120) NOT NULL, description VARCHAR(500) NOT NULL DEFAULT '', cover_photo_id INT UNSIGNED NULL, visibility ENUM('members','private') NOT NULL DEFAULT 'members', sort_order INT NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_member (member_id, visibility)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {gallery_photos} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, album_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, file_path VARCHAR(500) NOT NULL, thumb_path VARCHAR(500) NOT NULL DEFAULT '', caption VARCHAR(500) NOT NULL DEFAULT '', width INT NOT NULL DEFAULT 0, height INT NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0, status ENUM('visible','hidden') NOT NULL DEFAULT 'visible', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_album (album_id, sort_order), INDEX idx_member (member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {gallery_photo_likes} (photo_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (photo_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {gallery_album_likes} (album_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (album_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {gallery_comment_likes} (comment_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (comment_id, member_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {gallery_comments} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, photo_id INT UNSIGNED NOT NULL, member_id INT UNSIGNED NOT NULL, body VARCHAR(1000) NOT NULL, status ENUM('visible','hidden') NOT NULL DEFAULT 'visible', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_photo (photo_id, status, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $ex) {
    }
}

function galleryCanViewOwner(?array $viewer, array $owner): bool
{
    if ($viewer === null) return false;
    if ((int) $viewer['id'] === (int) $owner['id']) return true;
    if (function_exists('isBlockedBetween') && isBlockedBetween((int) $viewer['id'], (int) $owner['id'])) return false;
    if (!privacyAllows($viewer,$owner,'privacy_photos')) return false;
    return function_exists('canViewMemberProfile') ? canViewMemberProfile($viewer, $owner) : true;
}

function galleryAlbum(int $albumId): ?array
{
    galleryEnsureTables();
    try {
        $stmt = getPDO()->prepare('SELECT a.*, m.username, m.display_name, m.avatar_url, m.is_public, m.profile_visibility, m.status AS owner_status FROM {gallery_albums} a JOIN {members} m ON m.id = a.member_id WHERE a.id = :id LIMIT 1');
        $stmt->execute([':id' => $albumId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    } catch (Throwable $ex) { return null; }
}

function galleryCanViewAlbum(?array $viewer, array $album): bool
{
    if ($viewer === null) return false;
    if ((int) $viewer['id'] === (int) $album['member_id']) return true;
    if (($album['visibility'] ?? 'members') !== 'members') return false;
    $owner = ['id' => (int) $album['member_id'], 'is_public' => $album['is_public'] ?? 1,
        'profile_visibility' => $album['profile_visibility'] ?? 'members', 'status' => $album['owner_status'] ?? 'active'];
    return galleryCanViewOwner($viewer, $owner);
}

function galleryAlbumsFor(int $ownerId, ?array $viewer): array
{
    galleryEnsureTables();
    try {
        $own = $viewer !== null && (int) $viewer['id'] === $ownerId;
        $sql = 'SELECT a.*, (SELECT COUNT(*) FROM {gallery_photos} p WHERE p.album_id = a.id AND p.status = \'visible\') AS photo_count,'
            . ' (SELECT COUNT(*) FROM {gallery_album_likes} l WHERE l.album_id = a.id) AS like_count,'
            . ' (SELECT COALESCE(NULLIF(p2.thumb_path,\'\'), p2.file_path) FROM {gallery_photos} p2 WHERE p2.id = a.cover_photo_id) AS cover_path,'
            . ' (SELECT COALESCE(NULLIF(p3.thumb_path,\'\'), p3.file_path) FROM {gallery_photos} p3 WHERE p3.album_id = a.id AND p3.status = \'visible\' ORDER BY p3.sort_order, p3.id LIMIT 1) AS first_path'
            . ' FROM {gallery_albums} a WHERE a.member_id = :m' . ($own ? '' : " AND a.visibility = 'members'")
            . ' ORDER BY a.sort_order, a.created_at DESC';
        $stmt = getPDO()->prepare($sql);
        $stmt->execute([':m' => $ownerId]);
        $rows=$stmt->fetchAll() ?: [];
        if(!$own && ($viewer===null||!privacyAllows($viewer,['id'=>$ownerId,'status'=>'active'],'privacy_photos')))return [];
        return $rows;
    } catch (Throwable $ex) { return []; }
}

function galleryPhotos(int $albumId, int $viewerId): array
{
    galleryEnsureTables();
    try {
        $stmt = getPDO()->prepare(
            'SELECT p.*, (SELECT COUNT(*) FROM {gallery_photo_likes} l WHERE l.photo_id = p.id) AS like_count,'
            . ' (SELECT COUNT(*) FROM {gallery_comments} c WHERE c.photo_id = p.id AND c.status = \'visible\') AS comment_count,'
            . ' EXISTS(SELECT 1 FROM {gallery_photo_likes} l2 WHERE l2.photo_id = p.id AND l2.member_id = :v) AS liked'
            . ' FROM {gallery_photos} p WHERE p.album_id = :a AND p.status = \'visible\' ORDER BY p.sort_order, p.id');
        $stmt->execute([':a' => $albumId, ':v' => $viewerId]);
        return $viewerId>0?privacyFilterRows(['id'=>$viewerId,'status'=>'active'],$stmt->fetchAll()?:[],'member_id','privacy_posts'):[];
    } catch (Throwable $ex) { return []; }
}

function galleryPhoto(int $photoId): ?array
{
    galleryEnsureTables();
    try {
        $stmt = getPDO()->prepare('SELECT p.*, a.visibility, a.title AS album_title, m.username, m.display_name, m.avatar_url, m.is_public, m.profile_visibility, m.status AS owner_status FROM {gallery_photos} p JOIN {gallery_albums} a ON a.id = p.album_id JOIN {members} m ON m.id = p.member_id WHERE p.id = :id LIMIT 1');
        $stmt->execute([':id' => $photoId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    } catch (Throwable $ex) { return null; }
}

function galleryCreateAlbum(int $memberId, string $title, string $desc, string $visibility): array
{
    galleryEnsureTables();
    $title = trim($title);
    if ($title === '' || mb_strlen($title) > 120) return ['ok' => false, 'error' => 'Album-Titel: 1–120 Zeichen.'];
    if (mb_strlen($desc) > 500) return ['ok' => false, 'error' => 'Beschreibung max. 500 Zeichen.'];
    if (!in_array($visibility, ['members', 'private'], true)) $visibility = 'members';
    try {
        $pdo = getPDO();
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM {gallery_albums} WHERE member_id = :m');
        $cnt->execute([':m' => $memberId]);
        if ((int) $cnt->fetchColumn() >= 50) return ['ok' => false, 'error' => 'Maximal 50 Alben.'];
        $pdo->prepare('INSERT INTO {gallery_albums} (member_id, title, description, visibility) VALUES (:m,:t,:d,:v)')
            ->execute([':m' => $memberId, ':t' => $title, ':d' => trim($desc), ':v' => $visibility]);
        return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
    } catch (Throwable $ex) { return ['ok' => false, 'error' => 'Album konnte nicht angelegt werden.']; }
}

function galleryDeletePhotoRow(array $photo): void
{
    foreach (['file_path', 'thumb_path'] as $col) {
        $path = (string) ($photo[$col] ?? '');
        if (preg_match('#^uploads/galerie/[A-Za-z0-9_\-]+\.(jpg|png|gif|webp)$#', $path)) {
            @unlink(__DIR__ . '/../' . $path);
        }
    }
    $pdo = getPDO();
    try { $pdo->prepare('DELETE cl FROM {gallery_comment_likes} cl JOIN {gallery_comments} c ON c.id = cl.comment_id WHERE c.photo_id = :id')->execute([':id' => (int) $photo['id']]); } catch (Throwable $ex) {}
    foreach (['gallery_photo_likes', 'gallery_comments'] as $t) {
        try { $pdo->prepare('DELETE FROM {' . $t . '} WHERE photo_id = :id')->execute([':id' => (int) $photo['id']]); } catch (Throwable $ex) {}
    }
    try { $pdo->prepare('UPDATE {gallery_albums} SET cover_photo_id = NULL WHERE cover_photo_id = :id')->execute([':id' => (int) $photo['id']]); } catch (Throwable $ex) {}
    $pdo->prepare('DELETE FROM {gallery_photos} WHERE id = :id')->execute([':id' => (int) $photo['id']]);
}

function galleryDeleteAlbum(int $albumId, int $memberId): bool
{
    galleryEnsureTables();
    $album = galleryAlbum($albumId);
    if ($album === null || (int) $album['member_id'] !== $memberId) return false;
    try {
        $stmt = getPDO()->prepare('SELECT * FROM {gallery_photos} WHERE album_id = :a');
        $stmt->execute([':a' => $albumId]);
        foreach ($stmt->fetchAll() ?: [] as $photo) galleryDeletePhotoRow($photo);
        getPDO()->prepare('DELETE FROM {gallery_album_likes} WHERE album_id = :a')->execute([':a' => $albumId]);
        getPDO()->prepare('DELETE FROM {gallery_albums} WHERE id = :a AND member_id = :m')->execute([':a' => $albumId, ':m' => $memberId]);
        return true;
    } catch (Throwable $ex) { return false; }
}

/** Foto-Upload: validieren, max 1920px, Thumb 480px, Metadaten raus (GD). */
function galleryHandlePhotoUpload(array $file, int $memberId, int $albumId, string $caption = ''): array
{
    galleryEnsureTables();
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload fehlgeschlagen: ' . (string) ($file['name'] ?? 'Foto')];
    }
    if ((int) ($file['size'] ?? 0) > 10 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Foto max. 10 MB: ' . (string) ($file['name'] ?? '')];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) return ['ok' => false, 'error' => 'Upload fehlgeschlagen.'];
    $bytes = (string) @file_get_contents($tmp);
    $info = @getimagesizefromstring($bytes);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if ($info === false || !isset($allowed[$info['mime']]) || (int) $info[0] < 32 || (int) $info[1] < 32 || (int) $info[0] > 8000 || (int) $info[1] > 8000) {
        return ['ok' => false, 'error' => 'Nur JPG/PNG/GIF/WebP, min. 32px: ' . (string) ($file['name'] ?? '')];
    }
    $dir = __DIR__ . '/../uploads/galerie';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return ['ok' => false, 'error' => 'Upload-Ordner fehlt.'];
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "php_admin_flag engine off\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|asp|aspx|shtml|html?)$\">\n  Require all denied\n</FilesMatch>\nOptions -ExecCGI\n");
    }
    $base = 'foto_' . $memberId . '_' . bin2hex(random_bytes(8));
    $ext = $allowed[$info['mime']];
    $w = (int) $info[0]; $h = (int) $info[1];
    $thumbPath = '';
    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring($bytes);
        if ($src === false) return ['ok' => false, 'error' => 'Bild konnte nicht gelesen werden.'];
        $save = static function ($im, string $path, string $ext): bool {
            return match ($ext) {
                'jpg' => imagejpeg($im, $path, 88),
                'webp' => function_exists('imagewebp') ? imagewebp($im, $path, 88) : imagepng($im, $path),
                'gif' => imagegif($im, $path),
                default => imagepng($im, $path, 6),
            };
        };
        $scale = min(1.0, 1920 / max($w, $h));
        $nw = max(1, (int) round($w * $scale)); $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false); imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        if (!$save($dst, $dir . '/' . $base . '.' . $ext, $ext)) { imagedestroy($src); imagedestroy($dst); return ['ok' => false, 'error' => 'Foto konnte nicht gespeichert werden.']; }
        imagedestroy($dst);
        $ts = min(1.0, 480 / max($w, $h));
        $tw = max(1, (int) round($w * $ts)); $th = max(1, (int) round($h * $ts));
        $thumb = imagecreatetruecolor($tw, $th);
        imagealphablending($thumb, false); imagesavealpha($thumb, true);
        imagecopyresampled($thumb, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        if ($save($thumb, $dir . '/' . $base . '_thumb.' . $ext, $ext)) $thumbPath = 'uploads/galerie/' . $base . '_thumb.' . $ext;
        imagedestroy($thumb); imagedestroy($src);
        $w = $nw; $h = $nh;
    } else {
        if (@file_put_contents($dir . '/' . $base . '.' . $ext, $bytes) === false) return ['ok' => false, 'error' => 'Foto konnte nicht gespeichert werden.'];
    }
    try {
        $pdo = getPDO();
        $ord = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+1 FROM {gallery_photos} WHERE album_id = :a');
        $ord->execute([':a' => $albumId]);
        $pdo->prepare('INSERT INTO {gallery_photos} (album_id, member_id, file_path, thumb_path, caption, width, height, sort_order) VALUES (:a,:m,:f,:t,:c,:w,:h,:o)')
            ->execute([':a' => $albumId, ':m' => $memberId, ':f' => 'uploads/galerie/' . $base . '.' . $ext, ':t' => $thumbPath,
                ':c' => mb_substr(trim($caption), 0, 500), ':w' => $w, ':h' => $h, ':o' => (int) $ord->fetchColumn()]);
        return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
    } catch (Throwable $ex) { return ['ok' => false, 'error' => 'Foto konnte nicht gespeichert werden.']; }
}

function galleryToggleLike(string $kind, int $targetId, int $memberId): array
{
    galleryEnsureTables();
    $table = $kind === 'album' ? 'gallery_album_likes' : 'gallery_photo_likes';
    $col = $kind === 'album' ? 'album_id' : 'photo_id';
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {' . $table . '} WHERE ' . $col . ' = :t AND member_id = :m');
        $stmt->execute([':t' => $targetId, ':m' => $memberId]);
        $liked = (int) $stmt->fetchColumn() > 0;
        if ($liked) {
            $pdo->prepare('DELETE FROM {' . $table . '} WHERE ' . $col . ' = :t AND member_id = :m')->execute([':t' => $targetId, ':m' => $memberId]);
        } else {
            $pdo->prepare('INSERT IGNORE INTO {' . $table . '} (' . $col . ', member_id) VALUES (:t,:m)')->execute([':t' => $targetId, ':m' => $memberId]);
        }
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM {' . $table . '} WHERE ' . $col . ' = :t');
        $cnt->execute([':t' => $targetId]);
        return ['ok' => true, 'liked' => !$liked, 'count' => (int) $cnt->fetchColumn()];
    } catch (Throwable $ex) { return ['ok' => false, 'error' => 'Like fehlgeschlagen.']; }
}

function galleryComments(int $photoId, int $viewerId = 0): array
{
    galleryEnsureTables();
    try {
        $stmt = getPDO()->prepare('SELECT c.*, m.username, m.display_name, m.avatar_url,'
            . ' (SELECT COUNT(*) FROM {gallery_comment_likes} cl WHERE cl.comment_id = c.id) AS like_count,'
            . ' EXISTS(SELECT 1 FROM {gallery_comment_likes} cl2 WHERE cl2.comment_id = c.id AND cl2.member_id = :v) AS liked'
            . ' FROM {gallery_comments} c JOIN {members} m ON m.id = c.member_id WHERE c.photo_id = :p AND c.status = \'visible\' ORDER BY c.created_at, c.id');
        $stmt->execute([':p' => $photoId, ':v' => $viewerId]);
        return $viewerId>0?privacyFilterRows(['id'=>$viewerId,'status'=>'active'],$stmt->fetchAll()?:[],'member_id','privacy_posts'):[];
    } catch (Throwable $ex) { return []; }
}

/** Neueste Kommentare im ganzen Album (für die Album-Seite). */
function galleryAlbumComments(int $albumId, int $viewerId = 0, int $limit = 30): array
{
    galleryEnsureTables();
    try {
        $stmt = getPDO()->prepare('SELECT c.*, m.username, m.display_name, m.avatar_url,'
            . ' p.caption AS photo_caption, COALESCE(NULLIF(p.thumb_path,\'\'), p.file_path) AS photo_thumb,'
            . ' (SELECT COUNT(*) FROM {gallery_comment_likes} cl WHERE cl.comment_id = c.id) AS like_count,'
            . ' EXISTS(SELECT 1 FROM {gallery_comment_likes} cl2 WHERE cl2.comment_id = c.id AND cl2.member_id = :v) AS liked'
            . ' FROM {gallery_comments} c JOIN {gallery_photos} p ON p.id = c.photo_id AND p.album_id = :a AND p.status = \'visible\''
            . ' JOIN {members} m ON m.id = c.member_id WHERE c.status = \'visible\' ORDER BY c.created_at DESC, c.id DESC LIMIT ' . max(1, min(100, $limit)));
        $stmt->execute([':a' => $albumId, ':v' => $viewerId]);
        return $viewerId>0?privacyFilterRows(['id'=>$viewerId,'status'=>'active'],$stmt->fetchAll()?:[],'member_id','privacy_posts'):[];
    } catch (Throwable $ex) { return []; }
}

function galleryToggleCommentLike(int $commentId, int $memberId): array
{
    galleryEnsureTables();
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {gallery_comment_likes} WHERE comment_id = :c AND member_id = :m');
        $stmt->execute([':c' => $commentId, ':m' => $memberId]);
        $liked = (int) $stmt->fetchColumn() > 0;
        if ($liked) {
            $pdo->prepare('DELETE FROM {gallery_comment_likes} WHERE comment_id = :c AND member_id = :m')->execute([':c' => $commentId, ':m' => $memberId]);
        } else {
            $pdo->prepare('INSERT IGNORE INTO {gallery_comment_likes} (comment_id, member_id) VALUES (:c,:m)')->execute([':c' => $commentId, ':m' => $memberId]);
        }
        $cnt = $pdo->prepare('SELECT COUNT(*) FROM {gallery_comment_likes} WHERE comment_id = :c');
        $cnt->execute([':c' => $commentId]);
        return ['ok' => true, 'liked' => !$liked, 'count' => (int) $cnt->fetchColumn()];
    } catch (Throwable $ex) { return ['ok' => false, 'error' => 'Like fehlgeschlagen.']; }
}
