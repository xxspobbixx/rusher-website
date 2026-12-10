<?php
// v7.0: Clips als Kurzvideo-Feed — Links wie bisher PLUS Kurzvideos
// (MP4/WebM, max. 50 MB, Upload nur Mitglieder mit Berechtigung
// clips_upload, Härtung wie Wall-Bilder). Tabs Featured/Meine,
// Likes/Kommentare/Aufrufe. Nur eingeloggte Mitglieder. Der Admin kann
// Einträge ausblenden und als Featured markieren.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um den Clips-Feed zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Clips';
$active = 'members';
$pdo = getPDO();
$msg = '';
$error = '';
$tab = (string) ($_GET['tab'] ?? 'alle');
if (!in_array($tab, ['alle', 'featured', 'meine'], true)) {
    $tab = 'alle';
}
$isMod = isCommunityModerator();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'posten') {
        $title = trim((string) ($_POST['titel'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        $filePath = '';
        if (!empty($_FILES['video']['name'] ?? '')) {
            if (!memberCan($me, 'clips_upload')) {
                $error = memberCanError($me, 'clips_upload');
            } else {
                $up = v70HandleClipUpload($_FILES['video'], (int) $me['id']);
                if (!$up['ok']) {
                    $error = $up['error'];
                } else {
                    $filePath = $up['path'];
                }
            }
        }
        if ($error === '') {
            if (!memberCan($me, 'clips_share')) {
                $error = memberCanError($me, 'clips_share');
            } elseif ($title === '') {
                $error = 'Bitte einen Titel angeben.';
            } elseif (mb_strlen($title) > 150) {
                $error = 'Der Titel darf höchstens 150 Zeichen lang sein.';
            } elseif ($filePath === '' && $url === '') {
                $error = 'Bitte einen Link angeben oder ein Video hochladen.';
            } elseif ($url !== '' && !isValidProfileUrl($url)) {
                $error = 'Bitte eine gültige http(s)-URL angeben.';
            } elseif ($url !== '' && ($linkCheck = linkCheckUrl($url, (int) $me['id'], 'clips')) && !$linkCheck['ok']) {
                $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
            } elseif (($titleCheck = linkCheckText($title, (int) $me['id'], 'clips')) && !$titleCheck['ok']) {
                $error = 'Dieser Link ist nicht erlaubt: ' . $titleCheck['domain'];
            } else {
                $type = $filePath !== '' ? 'upload' : 'link';
                if (v70ColumnExists('clips', 'file_path')) {
                    $pdo->prepare("INSERT INTO {clips} (member_id, title, url, platform, file_path, `type`) VALUES (:m, :t, :u, :p, :f, :ty)")
                        ->execute([':m' => (int) $me['id'], ':t' => $title, ':u' => $url, ':p' => $url !== '' ? clipPlatformFromUrl($url) : 'Upload', ':f' => $filePath, ':ty' => $type]);
                } else {
                    $pdo->prepare('INSERT INTO {clips} (member_id, title, url, platform) VALUES (:m, :t, :u, :p)')
                        ->execute([':m' => (int) $me['id'], ':t' => $title, ':u' => $url, ':p' => $url !== '' ? clipPlatformFromUrl($url) : 'Upload']);
                }
                $msg = 'Clip hinzugefügt!';
            }
        }
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT member_id, file_path FROM {clips} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if ($row !== false && ((int) $row['member_id'] === (int) $me['id'] || $isMod)) {
            if (!empty($row['file_path']) && is_file(__DIR__ . '/' . (string) $row['file_path'])) {
                @unlink(__DIR__ . '/' . (string) $row['file_path']);
            }
            $pdo->prepare('DELETE FROM {clips} WHERE id = :id')->execute([':id' => $id]);
            try {
                $pdo->prepare('DELETE FROM {clip_likes} WHERE clip_id = :id')->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM {clip_comments} WHERE clip_id = :id')->execute([':id' => $id]);
            } catch (Throwable $ex) {
            }
            $msg = 'Clip gelöscht.';
        }
    } elseif ($action === 'liken') {
        $res = v70ToggleClipLike((int) $me['id'], (int) ($_POST['id'] ?? 0));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'kommentieren') {
        $id = (int) ($_POST['id'] ?? 0);
        $text = trim((string) ($_POST['kommentar'] ?? ''));
        if ($text === '' || mb_strlen($text) > 500) {
            $error = 'Bitte einen Kommentar eingeben (max. 500 Zeichen).';
        } else {
            $pdo->prepare('INSERT INTO {clip_comments} (clip_id, member_id, content) VALUES (:c, :m, :t)')->execute([':c' => $id, ':m' => (int) $me['id'], ':t' => $text]);
            $msg = 'Kommentar gepostet.';
        }
    } elseif ($action === 'featured' && $isMod) {
        $pdo->prepare('UPDATE {clips} SET featured = 1 - featured WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Featured-Status umgeschaltet.';
    } elseif ($action === 'ansehen') {
        // Aufruf zählen (einmal je Seitenaufruf, kein Missbrauchsschutz nötig).
        $pdo->prepare('UPDATE {clips} SET views = views + 1 WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $stmt = $pdo->prepare('SELECT * FROM {clips} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $clip = $stmt->fetch();
        if ($clip !== false && !empty($clip['file_path'])) {
            header('Location: ' . (string) $clip['file_path']);
            exit;
        }
        if ($clip !== false && !empty($clip['url'])) {
            header('Location: ' . (string) $clip['url']);
            exit;
        }
    }
}

$where = "c.visible = 1";
$params = [];
if ($tab === 'featured') {
    $where .= ' AND c.featured = 1';
} elseif ($tab === 'meine') {
    $where .= ' AND c.member_id = :me';
    $params[':me'] = (int) $me['id'];
}
$stmt = $pdo->prepare('SELECT c.*, m.username, m.display_name FROM {clips} c JOIN {members} m ON m.id = c.member_id WHERE ' . $where . " AND m.status = 'active' ORDER BY c.created_at DESC, c.id DESC LIMIT 30");
$stmt->execute($params);
$rows = $stmt->fetchAll();
$commentsByClip = [];
$likedByMe = [];
if ($rows !== []) {
    $ids = array_column($rows, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    try {
        $cStmt = $pdo->prepare('SELECT cc.*, m.username, m.display_name FROM {clip_comments} cc JOIN {members} m ON m.id = cc.member_id WHERE cc.clip_id IN (' . $in . ') ORDER BY cc.created_at ASC, cc.id ASC');
        $cStmt->execute($ids);
        foreach ($cStmt->fetchAll() as $cRow) {
            $commentsByClip[(int) $cRow['clip_id']][] = $cRow;
        }
        $lStmt = $pdo->prepare('SELECT clip_id FROM {clip_likes} WHERE member_id = :m AND clip_id IN (' . $in . ')');
        $lStmt->bindValue(':m', (int) $me['id'], PDO::PARAM_INT);
        foreach ($ids as $i => $cid) { $lStmt->bindValue($i + 1, (int) $cid, PDO::PARAM_INT); }
        $lStmt->execute();
        $likedByMe = array_map('intval', $lStmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $ex) {
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Clips-Feed</h1>
    <p class="muted">Die besten Clips aus der Community — als Link (Twitch, YouTube u. a.) oder als hochgeladenes Kurzvideo (MP4/WebM, max. 50 MB). Nur Mitglieder sehen den Feed.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <p>
      <a class="btn btn-small<?php echo $tab === 'alle' ? '' : ' btn-ghost'; ?>" href="clips.php?tab=alle">Alle</a>
      <a class="btn btn-small<?php echo $tab === 'featured' ? '' : ' btn-ghost'; ?>" href="clips.php?tab=featured">⭐ Featured</a>
      <a class="btn btn-small<?php echo $tab === 'meine' ? '' : ' btn-ghost'; ?>" href="clips.php?tab=meine">Meine Clips</a>
    </p>

    <form method="post" action="clips.php" enctype="multipart/form-data" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="posten">
      <label>Titel (max. 150 Zeichen)
        <input type="text" name="titel" maxlength="150" required placeholder="z. B. Bester Clutch der Woche">
      </label>
      <label>Link zum Clip (optional, wenn kein Upload)
        <input type="url" name="url" placeholder="https://www.twitch.tv/…/clip/… oder https://youtu.be/…">
      </label>
      <label>Video hochladen (optional, MP4/WebM, max. 50 MB)
        <input type="file" name="video" accept="video/mp4,video/webm">
      </label>
      <button class="btn" type="submit">Clip teilen</button>
    </form>

    <?php if ($rows === []): ?>
      <p class="muted">Noch keine Clips<?php echo $tab === 'featured' ? ' mit Featured-Status' : ($tab === 'meine' ? ' von dir' : ''); ?> — teile den ersten!</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($rows as $r): $stats = v70ClipStats((int) $r['id']); ?>
          <li>
            <span class="eyebrow"><?php echo e($r['platform']); ?><?php echo !empty($r['featured']) ? ' · ⭐ FEATURED' : ''; ?><?php echo !empty($r['file_path']) ? ' · 📹 Upload' : ''; ?></span><br>
            <strong><?php echo e($r['title']); ?></strong>
            <span class="muted small">von <a href="profil.php?user=<?php echo urlencode((string) $r['username']); ?>"><?php echo e($r['display_name']); ?></a> · <?php echo e(formatDate($r['created_at'])); ?> · 👁 <?php echo (int) $stats['views']; ?> Aufrufe · ♥ <?php echo (int) $stats['likes']; ?> · 💬 <?php echo (int) $stats['comments']; ?></span>
            <p>
              <?php if (!empty($r['file_path'])): ?>
                <video src="<?php echo e($r['file_path']); ?>" controls preload="metadata" class="clip-video"></video><br>
              <?php endif; ?>
              <form method="post" action="clips.php?tab=<?php echo e($tab); ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="ansehen">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="btn btn-small" type="submit">Clip ansehen ↗</button>
              </form>
              <form method="post" action="clips.php?tab=<?php echo e($tab); ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="liken">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="wall-btn<?php echo in_array((int) $r['id'], $likedByMe, true) ? ' wall-btn-active' : ''; ?>" type="submit">♥ <?php echo (int) $stats['likes']; ?></button>
              </form>
              <?php if ($isMod): ?>
                <form method="post" action="clips.php?tab=<?php echo e($tab); ?>" class="inline-form">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="featured">
                  <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                  <button class="btn btn-small btn-ghost" type="submit"><?php echo !empty($r['featured']) ? 'Featured entfernen' : 'Als Featured markieren'; ?></button>
                </form>
              <?php endif; ?>
              <?php if ((int) $r['member_id'] === (int) $me['id'] || $isMod): ?>
                <form method="post" action="clips.php?tab=<?php echo e($tab); ?>" class="inline-form" data-confirm="Clip wirklich löschen?">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="loeschen">
                  <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                  <button class="link-danger" type="submit">Löschen</button>
                </form>
              <?php endif; ?>
            </p>
            <?php if (!empty($commentsByClip[(int) $r['id']])): ?>
              <ul class="comment-list">
                <?php foreach ($commentsByClip[(int) $r['id']] as $c): ?>
                  <li class="comment-item"><a href="profil.php?user=<?php echo urlencode((string) $c['username']); ?>"><strong><?php echo e($c['display_name']); ?></strong></a> <span class="muted small"><?php echo e(formatDate($c['created_at'])); ?></span><p><?php echo nl2br(e((string) $c['content'])); ?></p></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
            <form method="post" action="clips.php?tab=<?php echo e($tab); ?>" class="form-block comment-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="kommentieren">
              <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
              <label>Kommentar (max. 500 Zeichen)
                <input type="text" name="kommentar" maxlength="500" required placeholder="Schreib einen Kommentar …">
              </label>
              <button class="btn btn-small" type="submit">Kommentieren</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
