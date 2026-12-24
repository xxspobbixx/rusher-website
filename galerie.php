<?php
// v9.0.1: Profil-Galerie — Alben/Fotos, Likes, Kommentare, Melden.
// Gäste sehen nichts; private Alben nur der Inhaber.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gallery.php';
require_once __DIR__ . '/includes/reports.php';
require_once __DIR__ . '/includes/notifications.php';
$pageCss = ['assets/css/gallery.css'];
requireMemberLogin('Bitte einloggen, um die Galerie zu sehen.');
$me = currentMember();
if ($me === null) { header('Location: login.php'); exit; }
galleryEnsureTables();

function galleryJson(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- AJAX: Like / Kommentare / Melden ----------
if (isset($_GET['ajax'])) {
    $ajax = (string) $_GET['ajax'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();
    $photoId = (int) ($_REQUEST['photo_id'] ?? 0);
    $photo = $photoId > 0 ? galleryPhoto($photoId) : null;
    $albumForPhoto = $photo !== null ? galleryAlbum((int) $photo['album_id']) : null;
    $canView = $photo !== null && $albumForPhoto !== null && galleryCanViewAlbum($me, $albumForPhoto)
        && ((string) $photo['status'] === 'visible' || (int) $photo['member_id'] === (int) $me['id']);
    if ($ajax === 'like_album') {
        $album = galleryAlbum((int) ($_POST['album_id'] ?? 0));
        if ($album === null || !galleryCanViewAlbum($me, $album)) galleryJson(['ok' => false, 'error' => 'Album nicht gefunden.'], 404);
        $res = galleryToggleLike('album', (int) $album['id'], (int) $me['id']);
        if (($res['ok'] ?? false) && ($res['liked'] ?? false)) {
            notifyMember((int) $album['member_id'], 'gallery_like', (int) $me['id'], (int) $album['id'],
                '❤️ ' . $me['display_name'] . ' gefällt dein Album „' . $album['title'] . '“.', 'galerie.php?album=' . (int) $album['id']);
        }
        galleryJson($res);
    }
    if (!$canView) galleryJson(['ok' => false, 'error' => 'Foto nicht gefunden.'], 404);
    if ($ajax === 'like_photo') {
        $res = galleryToggleLike('photo', $photoId, (int) $me['id']);
        if (($res['ok'] ?? false) && ($res['liked'] ?? false)) {
            notifyMember((int) $photo['member_id'], 'gallery_like', (int) $me['id'], $photoId,
                '❤️ ' . $me['display_name'] . ' gefällt dein Foto in „' . $photo['album_title'] . '“.', 'galerie.php?album=' . (int) $photo['album_id'] . '&foto=' . $photoId);
        }
        galleryJson($res);
    }
    if ($ajax === 'comments') {
        $out = [];
        foreach (galleryComments($photoId, (int) $me['id']) as $c) {
            $out[] = ['id' => (int) $c['id'], 'name' => (string) $c['display_name'], 'username' => (string) $c['username'],
                'avatar' => (string) $c['avatar_url'], 'body' => (string) $c['body'], 'created' => (string) $c['created_at'],
                'own' => (int) $c['member_id'] === (int) $me['id'], 'likes' => (int) ($c['like_count'] ?? 0), 'liked' => !empty($c['liked'])];
        }
        galleryJson(['ok' => true, 'comments' => $out, 'count' => count($out)]);
    }
    if ($ajax === 'comment_add') {
        $body = trim((string) ($_POST['body'] ?? ''));
        if ($body === '' || mb_strlen($body) > 1000) galleryJson(['ok' => false, 'error' => 'Kommentar: 1–1000 Zeichen.'], 422);
        getPDO()->prepare('INSERT INTO {gallery_comments} (photo_id, member_id, body) VALUES (:p,:m,:b)')
            ->execute([':p' => $photoId, ':m' => (int) $me['id'], ':b' => $body]);
        $newId = (int) getPDO()->lastInsertId(); // vor notifyMember sichern
        notifyMember((int) $photo['member_id'], 'gallery_comment', (int) $me['id'], $photoId,
            '💬 ' . $me['display_name'] . ' hat dein Foto kommentiert: „' . mb_substr($body, 0, 80) . '“',
            'galerie.php?album=' . (int) $photo['album_id'] . '&foto=' . $photoId);
        $all = galleryComments($photoId, (int) $me['id']);
        galleryJson(['ok' => true, 'id' => $newId, 'count' => count($all),
            'comment' => ['id' => $newId, 'name' => (string) $me['display_name'], 'username' => (string) $me['username'],
                'avatar' => (string) ($me['avatar_url'] ?? ''), 'body' => $body, 'created' => date('Y-m-d H:i:s'),
                'own' => true, 'likes' => 0, 'liked' => false]]);
    }
    if ($ajax === 'comment_delete') {
        $cid = (int) ($_POST['comment_id'] ?? 0);
        $stmt = getPDO()->prepare('DELETE FROM {gallery_comments} WHERE id = :id AND member_id = :m');
        $stmt->execute([':id' => $cid, ':m' => (int) $me['id']]);
        galleryJson(['ok' => $stmt->rowCount() > 0, 'count' => count(galleryComments($photoId, (int) $me['id']))]);
    }
    if ($ajax === 'comment_like') {
        $cid = (int) ($_POST['comment_id'] ?? 0);
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {gallery_comments} WHERE id = :id AND photo_id = :p AND status = \'visible\'');
        $stmt->execute([':id' => $cid, ':p' => $photoId]);
        if ((int) $stmt->fetchColumn() === 0) galleryJson(['ok' => false, 'error' => 'Kommentar nicht gefunden.'], 404);
        galleryJson(galleryToggleCommentLike($cid, (int) $me['id']));
    }
    if ($ajax === 'report_photo' || $ajax === 'report_comment') {
        $category = (string) ($_POST['category'] ?? '');
        $details = trim((string) ($_POST['details'] ?? ''));
        if (!reportReasonCategoryValid($category)) galleryJson(['ok' => false, 'error' => 'Bitte einen Melde-Grund wählen.'], 422);
        if ($category === 'sonstiges' && $details === '') galleryJson(['ok' => false, 'error' => 'Bitte kurz beschreiben (Sonstiges).'], 422);
        if ($ajax === 'report_photo') {
            if ((int) $photo['member_id'] === (int) $me['id']) galleryJson(['ok' => false, 'error' => 'Eigenes Foto kannst du löschen statt melden.'], 422);
            $ok = reportCreate((int) $me['id'], 'galerie_foto', '', $photoId, $category, $details);
        } else {
            $cid = (int) ($_POST['comment_id'] ?? 0);
            $stmt = getPDO()->prepare('SELECT member_id FROM {gallery_comments} WHERE id = :id AND photo_id = :p LIMIT 1');
            $stmt->execute([':id' => $cid, ':p' => $photoId]);
            $owner = $stmt->fetchColumn();
            if ($owner === false) galleryJson(['ok' => false, 'error' => 'Kommentar nicht gefunden.'], 404);
            if ((int) $owner === (int) $me['id']) galleryJson(['ok' => false, 'error' => 'Eigenen Kommentar kannst du löschen.'], 422);
            $ok = reportCreate((int) $me['id'], 'galerie_kommentar', '', $cid, $category, $details);
        }
        galleryJson(['ok' => $ok, 'message' => $ok ? 'Danke, Meldung wurde gesendet.' : 'Meldung fehlgeschlagen.']);
    }
    galleryJson(['ok' => false, 'error' => 'Unbekannte Aktion.'], 400);
}

// ---------- Normale POST-Aktionen (Inhaber) ----------
$msg = ''; $errors = [];
$albumId = (int) ($_GET['album'] ?? $_POST['album_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $pdo = getPDO();
    if ($action === 'create_album') {
        $res = galleryCreateAlbum((int) $me['id'], (string) ($_POST['title'] ?? ''), (string) ($_POST['description'] ?? ''), (string) ($_POST['visibility'] ?? 'members'));
        if ($res['ok']) { header('Location: galerie.php?album=' . $res['id']); exit; }
        $errors[] = $res['error'];
    } elseif ($action === 'edit_album' || $action === 'delete_album') {
        $album = galleryAlbum($albumId);
        if ($album === null || (int) $album['member_id'] !== (int) $me['id']) {
            $errors[] = 'Album nicht gefunden.';
        } elseif ($action === 'delete_album') {
            if (galleryDeleteAlbum($albumId, (int) $me['id'])) { header('Location: galerie.php'); exit; }
            $errors[] = 'Album konnte nicht gelöscht werden.';
        } else {
            $title = trim((string) ($_POST['title'] ?? ''));
            $desc = trim((string) ($_POST['description'] ?? ''));
            $vis = in_array(($_POST['visibility'] ?? ''), ['members', 'private'], true) ? (string) $_POST['visibility'] : 'members';
            if ($title === '' || mb_strlen($title) > 120 || mb_strlen($desc) > 500) {
                $errors[] = 'Titel 1–120 Zeichen, Beschreibung max. 500.';
            } else {
                $pdo->prepare('UPDATE {gallery_albums} SET title = :t, description = :d, visibility = :v WHERE id = :id AND member_id = :m')
                    ->execute([':t' => $title, ':d' => $desc, ':v' => $vis, ':id' => $albumId, ':m' => (int) $me['id']]);
                $msg = 'Album gespeichert.';
            }
        }
    } elseif ($action === 'upload') {
        $album = galleryAlbum($albumId);
        if ($album === null || (int) $album['member_id'] !== (int) $me['id']) {
            $errors[] = 'Album nicht gefunden.';
        } else {
            $files = $_FILES['fotos'] ?? null;
            $count = 0;
            if (is_array($files) && is_array($files['name'] ?? null)) {
                foreach ($files['name'] as $i => $name) {
                    if ($name === '' || $count >= 20) continue;
                    $res = galleryHandlePhotoUpload(['name' => $name, 'type' => $files['type'][$i] ?? '', 'tmp_name' => $files['tmp_name'][$i] ?? '', 'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $files['size'][$i] ?? 0], (int) $me['id'], $albumId);
                    if ($res['ok']) $count++; else $errors[] = $res['error'];
                }
            }
            if ($count > 0) $msg = $count . ' Foto(s) hochgeladen.';
            elseif ($errors === []) $errors[] = 'Keine Fotos ausgewählt (max. 20 pro Upload).';
        }
    } elseif (in_array($action, ['delete_photo', 'move_photo', 'caption_photo', 'cover_photo', 'reorder_photo'], true)) {
        $photo = galleryPhoto((int) ($_POST['photo_id'] ?? 0));
        if ($photo === null || (int) $photo['member_id'] !== (int) $me['id']) {
            $errors[] = 'Foto nicht gefunden.';
        } elseif ($action === 'delete_photo') {
            galleryDeletePhotoRow($photo); $msg = 'Foto gelöscht.';
        } elseif ($action === 'caption_photo') {
            $caption = trim((string) ($_POST['caption'] ?? ''));
            if (mb_strlen($caption) > 500) $errors[] = 'Bildunterschrift max. 500 Zeichen.';
            else { $pdo->prepare('UPDATE {gallery_photos} SET caption = :c WHERE id = :id AND member_id = :m')->execute([':c' => $caption, ':id' => (int) $photo['id'], ':m' => (int) $me['id']]); $msg = 'Bildunterschrift gespeichert.'; }
        } elseif ($action === 'cover_photo') {
            $pdo->prepare('UPDATE {gallery_albums} SET cover_photo_id = :p WHERE id = :a AND member_id = :m')->execute([':p' => (int) $photo['id'], ':a' => (int) $photo['album_id'], ':m' => (int) $me['id']]);
            $msg = 'Album-Cover gesetzt.';
        } elseif ($action === 'move_photo') {
            $target = galleryAlbum((int) ($_POST['target_album_id'] ?? 0));
            if ($target === null || (int) $target['member_id'] !== (int) $me['id']) $errors[] = 'Ziel-Album nicht gefunden.';
            else {
                $ord = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+1 FROM {gallery_photos} WHERE album_id = :a');
                $ord->execute([':a' => (int) $target['id']]);
                $pdo->prepare('UPDATE {gallery_photos} SET album_id = :a, sort_order = :o WHERE id = :id AND member_id = :m')
                    ->execute([':a' => (int) $target['id'], ':o' => (int) $ord->fetchColumn(), ':id' => (int) $photo['id'], ':m' => (int) $me['id']]);
                $pdo->prepare('UPDATE {gallery_albums} SET cover_photo_id = NULL WHERE cover_photo_id = :p AND id <> :a')->execute([':p' => (int) $photo['id'], ':a' => (int) $target['id']]);
                $msg = 'Foto verschoben.';
            }
        } elseif ($action === 'reorder_photo') {
            $dir = (($_POST['direction'] ?? '') === 'up') ? -1 : 1;
            $stmt = $pdo->prepare('SELECT id, sort_order FROM {gallery_photos} WHERE album_id = :a AND status = \'visible\' ORDER BY sort_order, id');
            $stmt->execute([':a' => (int) $photo['album_id']]);
            $rows = $stmt->fetchAll() ?: [];
            foreach ($rows as $i => $row) {
                if ((int) $row['id'] === (int) $photo['id'] && isset($rows[$i + $dir])) {
                    $other = $rows[$i + $dir];
                    $pdo->prepare('UPDATE {gallery_photos} SET sort_order = :o WHERE id = :id')->execute([':o' => (int) $other['sort_order'], ':id' => (int) $photo['id']]);
                    $pdo->prepare('UPDATE {gallery_photos} SET sort_order = :o WHERE id = :id')->execute([':o' => (int) $photo['sort_order'], ':id' => (int) $other['id']]);
                    break;
                }
            }
            $msg = 'Reihenfolge geändert.';
        }
    }
}

// ---------- Ansicht ----------
$ownerName = trim((string) ($_GET['user'] ?? ''));
$owner = $ownerName !== '' ? getMemberByUsername($ownerName, false) : $me;
$album = $albumId > 0 ? galleryAlbum($albumId) : null;
if ($album !== null) {
    $owner = getMemberByUsername((string) $album['username'], false) ?: $owner;
}
$pageTitle = 'Galerie';
$active = 'members';
include __DIR__ . '/includes/header.php';
?>
<section class="section gallery-page">
  <div class="container">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php foreach ($errors as $err): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endforeach; ?>
    <?php if ($owner === null || !galleryCanViewOwner($me, $owner)): ?>
      <h1>📸 Galerie</h1>
      <p class="alert alert-error">Diese Galerie ist nicht sichtbar (privates Profil oder blockiert).</p>
    <?php elseif ($album !== null && !galleryCanViewAlbum($me, $album)): ?>
      <h1>📸 Galerie</h1>
      <p class="alert alert-error">Dieses Album ist privat oder nicht sichtbar.</p>
      <p><a href="galerie.php?user=<?php echo e((string) $owner['username']); ?>">← Alle Alben von <?php echo e((string) $owner['display_name']); ?></a></p>
    <?php elseif ($album !== null):
        $isOwn = (int) $album['member_id'] === (int) $me['id'];
        $photos = galleryPhotos((int) $album['id'], (int) $me['id']);
        $myAlbums = $isOwn ? galleryAlbumsFor((int) $me['id'], $me) : [];
        $albumLiked = false;
        try {
            $st = getPDO()->prepare('SELECT COUNT(*) FROM {gallery_album_likes} WHERE album_id = :a AND member_id = :m');
            $st->execute([':a' => (int) $album['id'], ':m' => (int) $me['id']]);
            $albumLiked = (int) $st->fetchColumn() > 0;
        } catch (Throwable $ex) {}
    ?>
      <p><a href="galerie.php?user=<?php echo e((string) $owner['username']); ?>">← Alben von <?php echo e((string) $owner['display_name']); ?></a></p>
      <h1>📸 <?php echo e((string) $album['title']); ?><?php echo $album['visibility'] === 'private' ? ' 🔒' : ''; ?></h1>
      <?php if ((string) $album['description'] !== ''): ?><p class="muted"><?php echo e((string) $album['description']); ?></p><?php endif; ?>
      <p>
        <button type="button" class="btn btn-small <?php echo $albumLiked ? '' : 'btn-ghost'; ?>" data-gallery-album-like="<?php echo (int) $album['id']; ?>">❤️ <span data-like-count><?php echo (int) ($album['like_count'] ?? 0); ?></span></button>
        <span class="muted small"><?php echo count($photos); ?> Foto(s) · von <a href="profil.php?user=<?php echo e((string) $owner['username']); ?>"><?php echo e((string) $owner['display_name']); ?></a></span>
      </p>
      <?php if ($isOwn): ?>
      <details class="gallery-panel">
        <summary>⬆️ Fotos hochladen</summary>
        <form method="post" enctype="multipart/form-data" class="form-block" data-gallery-upload>
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="upload">
          <input type="hidden" name="album_id" value="<?php echo (int) $album['id']; ?>">
          <div class="gallery-drop" data-gallery-drop>
            <p>Bilder hierher ziehen oder auswählen (max. 20, je 10 MB, JPG/PNG/GIF/WebP)</p>
            <input type="file" name="fotos[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple data-gallery-files>
            <div class="gallery-upload-preview" data-gallery-preview></div>
          </div>
          <button class="btn" type="submit">Hochladen</button>
        </form>
      </details>
      <details class="gallery-panel">
        <summary>✏️ Album bearbeiten / löschen</summary>
        <form method="post" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="edit_album">
          <input type="hidden" name="album_id" value="<?php echo (int) $album['id']; ?>">
          <label>Titel <input type="text" name="title" maxlength="120" value="<?php echo e((string) $album['title']); ?>" required></label>
          <label>Beschreibung <textarea name="description" rows="2" maxlength="500"><?php echo e((string) $album['description']); ?></textarea></label>
          <label>Sichtbarkeit
            <select name="visibility">
              <option value="members"<?php echo $album['visibility'] === 'members' ? ' selected' : ''; ?>>Für Mitglieder</option>
              <option value="private"<?php echo $album['visibility'] === 'private' ? ' selected' : ''; ?>>Privat (nur ich)</option>
            </select>
          </label>
          <button class="btn" type="submit">Speichern</button>
        </form>
        <form method="post" onsubmit="return confirm('Album mit allen Fotos wirklich löschen?')">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="delete_album">
          <input type="hidden" name="album_id" value="<?php echo (int) $album['id']; ?>">
          <button class="btn btn-ghost" type="submit">🗑️ Album löschen</button>
        </form>
      </details>
      <?php endif; ?>
      <?php if ($photos === []): ?>
        <p class="muted">Noch keine Fotos in diesem Album.</p>
      <?php else: ?>
      <div class="gallery-grid" data-gallery-grid>
        <?php foreach ($photos as $idx => $photo): ?>
        <figure class="gallery-item">
          <button type="button" class="gallery-thumb" data-gallery-open="<?php echo $idx; ?>"
            data-photo-id="<?php echo (int) $photo['id']; ?>"
            data-full="<?php echo e((string) $photo['file_path']); ?>"
            data-thumb="<?php echo e((string) ($photo['thumb_path'] !== '' ? $photo['thumb_path'] : $photo['file_path'])); ?>"
            data-caption="<?php echo e((string) $photo['caption']); ?>"
            data-likes="<?php echo (int) $photo['like_count']; ?>"
            data-liked="<?php echo !empty($photo['liked']) ? '1' : '0'; ?>"
            data-comments="<?php echo (int) $photo['comment_count']; ?>"
            data-own="<?php echo (int) $photo['member_id'] === (int) $me['id'] ? '1' : '0'; ?>">
            <img src="<?php echo e((string) ($photo['thumb_path'] !== '' ? $photo['thumb_path'] : $photo['file_path'])); ?>" alt="<?php echo e((string) ($photo['caption'] !== '' ? $photo['caption'] : 'Foto')); ?>" loading="lazy">
            <span class="gallery-item-meta">❤️ <?php echo (int) $photo['like_count']; ?> · 💬 <?php echo (int) $photo['comment_count']; ?></span>
          </button>
          <?php if ((string) $photo['caption'] !== ''): ?><figcaption><?php echo e((string) $photo['caption']); ?></figcaption><?php endif; ?>
          <?php if ($isOwn): ?>
          <details class="gallery-item-tools">
            <summary>Verwalten</summary>
            <form method="post" class="gallery-tool-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="album_id" value="<?php echo (int) $album['id']; ?>">
              <input type="hidden" name="photo_id" value="<?php echo (int) $photo['id']; ?>">
              <input type="text" name="caption" maxlength="500" value="<?php echo e((string) $photo['caption']); ?>" placeholder="Bildunterschrift">
              <button class="btn btn-small" name="action" value="caption_photo" type="submit">💾</button>
              <button class="btn btn-small btn-ghost" name="action" value="cover_photo" type="submit" title="Als Album-Cover">🖼️ Cover</button>
              <button class="btn btn-small btn-ghost" name="action" value="reorder_photo" type="submit" formnovalidate title="Nach vorne">◀</button>
              <input type="hidden" name="direction" value="up">
            </form>
            <form method="post" class="gallery-tool-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="album_id" value="<?php echo (int) $album['id']; ?>">
              <input type="hidden" name="photo_id" value="<?php echo (int) $photo['id']; ?>">
              <input type="hidden" name="direction" value="down">
              <button class="btn btn-small btn-ghost" name="action" value="reorder_photo" type="submit" title="Nach hinten">▶ Weiter</button>
              <select name="target_album_id" aria-label="Ziel-Album">
                <?php foreach ($myAlbums as $ma): if ((int) $ma['id'] === (int) $album['id']) continue; ?>
                <option value="<?php echo (int) $ma['id']; ?>"><?php echo e((string) $ma['title']); ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn btn-small btn-ghost" name="action" value="move_photo" type="submit">Verschieben</button>
              <button class="btn btn-small btn-ghost" name="action" value="delete_photo" type="submit" onclick="return confirm('Foto wirklich löschen?')">🗑️ Löschen</button>
            </form>
          </details>
          <?php endif; ?>
        </figure>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php $albumComments = galleryAlbumComments((int) $album['id'], (int) $me['id']); ?>
      <section class="gallery-album-comments" data-gallery-album-comments>
        <h2>💬 Kommentare im Album (<?php echo count($albumComments); ?>)</h2>
        <p class="muted small">Tippe auf ein Foto, um es groß zu sehen, durchzublättern und zu kommentieren.</p>
        <?php if ($albumComments === []): ?>
          <p class="muted" data-gallery-album-comments-empty>Noch keine Kommentare in diesem Album. Öffne ein Foto und schreib den ersten Kommentar.</p>
        <?php else: ?>
          <div class="gallery-album-comment-list">
          <?php foreach ($albumComments as $ac):
              $acIdx = -1;
              foreach ($photos as $pi => $pp) { if ((int) $pp['id'] === (int) $ac['photo_id']) { $acIdx = $pi; break; } }
          ?>
            <article class="gallery-album-comment">
              <?php if ($acIdx >= 0): ?>
              <button type="button" class="gallery-album-comment-thumb" data-gallery-open="<?php echo $acIdx; ?>" aria-label="Foto öffnen">
                <img src="<?php echo e((string) $ac['photo_thumb']); ?>" alt="" loading="lazy">
              </button>
              <?php endif; ?>
              <div class="gallery-album-comment-body">
                <strong><?php echo e((string) $ac['display_name']); ?></strong>
                <span class="muted small"><?php echo e(date('d.m.Y H:i', strtotime((string) $ac['created_at']) ?: time())); ?><?php echo (int) ($ac['like_count'] ?? 0) > 0 ? ' · ❤️ ' . (int) $ac['like_count'] : ''; ?></span>
                <p><?php echo e((string) $ac['body']); ?></p>
              </div>
            </article>
          <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php else:
        $isOwn = (int) $owner['id'] === (int) $me['id'];
        $albums = galleryAlbumsFor((int) $owner['id'], $me);
    ?>
      <h1>📸 Galerie von <?php echo e((string) $owner['display_name']); ?></h1>
      <p><a href="profil.php?user=<?php echo e((string) $owner['username']); ?>">← Zum Profil</a></p>
      <?php if ($isOwn): ?>
      <details class="gallery-panel" open>
        <summary>➕ Neues Album</summary>
        <form method="post" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="create_album">
          <label>Titel <input type="text" name="title" maxlength="120" required placeholder="z. B. Gaming-Setup"></label>
          <label>Beschreibung <textarea name="description" rows="2" maxlength="500"></textarea></label>
          <label>Sichtbarkeit
            <select name="visibility">
              <option value="members">Für Mitglieder</option>
              <option value="private">Privat (nur ich)</option>
            </select>
          </label>
          <button class="btn" type="submit">Album erstellen</button>
        </form>
      </details>
      <?php endif; ?>
      <?php if ($albums === []): ?>
        <p class="muted">Noch keine Alben<?php echo $isOwn ? ' — leg oben dein erstes Album an.' : '.'; ?></p>
      <?php else: ?>
      <div class="gallery-albums">
        <?php foreach ($albums as $a): $cover = (string) ($a['cover_path'] ?? '') !== '' ? (string) $a['cover_path'] : (string) ($a['first_path'] ?? ''); ?>
        <a class="gallery-album-card" href="galerie.php?album=<?php echo (int) $a['id']; ?>">
          <?php if ($cover !== ''): ?><img src="<?php echo e($cover); ?>" alt="" loading="lazy"><?php else: ?><span class="gallery-album-empty">📸</span><?php endif; ?>
          <strong><?php echo e((string) $a['title']); ?><?php echo $a['visibility'] === 'private' ? ' 🔒' : ''; ?></strong>
          <span class="muted small"><?php echo (int) $a['photo_count']; ?> Foto(s) · ❤️ <?php echo (int) $a['like_count']; ?></span>
          <?php if ((string) $a['description'] !== ''): ?><span class="muted small gallery-album-desc"><?php echo e((string) $a['description']); ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<div class="gallery-lightbox" data-gallery-lightbox hidden role="dialog" aria-modal="true" aria-label="Foto-Ansicht">
  <div class="gallery-lb-topbar">
    <span class="gallery-lb-counter" data-lb-counter aria-live="polite">1 / 1</span>
    <span class="gallery-lb-topbar-title" data-lb-title></span>
    <button type="button" class="gallery-lb-close" data-lb-close aria-label="Schließen">✕</button>
  </div>
  <div class="gallery-lb-stage" data-lb-stage>
    <button type="button" class="gallery-lb-nav is-prev" data-lb-prev aria-label="Vorheriges Foto">‹</button>
    <figure class="gallery-lb-main">
      <img data-lb-img alt="">
      <figcaption data-lb-caption></figcaption>
    </figure>
    <button type="button" class="gallery-lb-nav is-next" data-lb-next aria-label="Nächstes Foto">›</button>
  </div>
  <nav class="gallery-lb-thumbs" data-lb-thumbs aria-label="Fotos im Album"></nav>
  <aside class="gallery-lb-side" data-lb-side>
    <div class="gallery-lb-actions">
      <button type="button" class="btn btn-small" data-lb-like>❤️ <span data-lb-like-count>0</span></button>
      <button type="button" class="btn btn-small btn-ghost" data-lb-comments-jump>💬 <span data-lb-comment-count>0</span> Kommentare</button>
      <button type="button" class="btn btn-small btn-ghost" data-lb-report-toggle>🚩 Melden</button>
    </div>
    <form data-lb-report-form hidden>
      <label>Grund
        <select name="category" required>
          <option value="">Bitte wählen…</option>
          <?php foreach (reportReasonCategories() as $key => $label): ?>
          <option value="<?php echo e($key); ?>"><?php echo e($label); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Details (bei „Sonstiges“ Pflicht)
        <textarea name="details" rows="2" maxlength="500"></textarea>
      </label>
      <button class="btn btn-small" type="submit">Meldung senden</button>
      <p class="muted small" data-lb-report-msg></p>
    </form>
    <h3>💬 Kommentare (<span data-lb-comment-count>0</span>)</h3>
    <div class="gallery-comments" data-lb-comments></div>
    <form data-lb-comment-form class="gallery-lb-comment-form">
      <textarea name="body" rows="2" maxlength="1000" placeholder="Kommentar schreiben…" required></textarea>
      <button class="btn btn-small" type="submit">Kommentieren</button>
      <p class="muted small" data-lb-comment-msg role="status"></p>
    </form>
  </aside>
</div>
<input type="hidden" id="galleryCsrf" value="<?php echo e(csrf_token()); ?>">
<script src="<?php echo e(asset('assets/js/gallery.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
