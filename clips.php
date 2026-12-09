<?php
// v5: Clips-Feed — nur eine Link-Liste, kein Upload. Mitglieder teilen Links
// zu Twitch-/YouTube-Clips u. ä. Nur eingeloggte Mitglieder (Namen + Links
// bleiben hinter dem Login). Der Admin kann Einträge ausblenden.
declare(strict_types=1);
require_once __DIR__ . '/includes/community.php';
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'posten') {
        $title = trim((string) ($_POST['titel'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        if (!memberCan($me, 'clips_share')) {
            $error = memberCanError($me, 'clips_share');
        } elseif ($title === '' || $url === '') {
            $error = 'Bitte Titel und Link angeben.';
        } elseif (mb_strlen($title) > 150) {
            $error = 'Der Titel darf höchstens 150 Zeichen lang sein.';
        } elseif (!isValidProfileUrl($url)) {
            $error = 'Bitte eine gültige http(s)-URL angeben.';
        } elseif (($linkCheck = linkCheckUrl($url, (int) $me['id'], 'clips')) && !$linkCheck['ok']) {
            $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
        } elseif (($titleCheck = linkCheckText($title, (int) $me['id'], 'clips')) && !$titleCheck['ok']) {
            $error = 'Dieser Link ist nicht erlaubt: ' . $titleCheck['domain'];
        } else {
            $pdo->prepare('INSERT INTO {clips} (member_id, title, url, platform) VALUES (:m, :t, :u, :p)')
                ->execute([':m' => (int) $me['id'], ':t' => $title, ':u' => $url, ':p' => clipPlatformFromUrl($url)]);
            $msg = 'Clip hinzugefügt!';
        }
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT member_id FROM {clips} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if ($row !== false && ((int) $row['member_id'] === (int) $me['id'] || isCommunityModerator())) {
            $pdo->prepare('DELETE FROM {clips} WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Clip gelöscht.';
        }
    }
}

$rows = getClips(30);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Clips-Feed</h1>
    <p class="muted">Die besten Clips aus der Community — als Link-Liste (Twitch, YouTube u. a.). Kein Upload, nur Links. Nur Mitglieder sehen den Feed.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <form method="post" action="clips.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="posten">
      <label>Titel (max. 150 Zeichen)
        <input type="text" name="titel" maxlength="150" required placeholder="z. B. Bester Clutch der Woche">
      </label>
      <label>Link zum Clip
        <input type="url" name="url" required placeholder="https://www.twitch.tv/…/clip/… oder https://youtu.be/…">
      </label>
      <button class="btn" type="submit">Clip teilen</button>
    </form>

    <?php if ($rows === []): ?>
      <p class="muted">Noch keine Clips — teile den ersten!</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($rows as $r): ?>
          <li>
            <span class="eyebrow"><?php echo e($r['platform']); ?></span><br>
            <strong><?php echo e($r['title']); ?></strong>
            <span class="muted small">von <a href="profil.php?user=<?php echo urlencode((string) $r['username']); ?>"><?php echo e($r['display_name']); ?></a> · <?php echo e(formatDate($r['created_at'])); ?></span>
            <p><a class="btn btn-small" href="<?php echo e($r['url']); ?>" target="_blank" rel="noopener">Clip ansehen ↗</a>
            <?php if ((int) $r['member_id'] === (int) $me['id'] || isCommunityModerator()): ?>
              <form method="post" action="clips.php" class="inline-form" data-confirm="Clip wirklich löschen?">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="loeschen">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="link-danger" type="submit">Löschen</button>
              </form>
            <?php endif; ?>
            </p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
