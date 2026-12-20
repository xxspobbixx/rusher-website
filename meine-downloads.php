<?php
// v8.0: Meine Downloads — eigener Download-Verlauf aus dem Store
// (store_downloads_log, nur eingeloggte Mitglieder; Gäste werden nie
// protokolliert). Je Eintrag: zuletzt heruntergeladene Version,
// Datum, Anzahl, erneuter Download der neuesten Version und ein
// „Update verfügbar“-Hinweis, wenn es eine neuere Datei gibt als die
// zuletzt heruntergeladene. Verlauf kann komplett geleert werden.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/store.php';
requireMemberLogin('Bitte einloggen, um deine Downloads zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$active = 'content';
$pageCss = ['assets/css/store.css'];
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ((string) ($_POST['action'] ?? '') === 'verlauf_leeren') {
        $msg = storeClearMyDownloads((int) $me['id'])
            ? 'Dein Download-Verlauf wurde geleert.'
            : 'Der Verlauf konnte nicht geleert werden.';
    }
}

$myDownloads = storeMyDownloads((int) $me['id']);
$updateCount = count(array_filter($myDownloads, static fn(array $r): bool => !empty($r['update_available'])));
$pageTitle = 'Meine Downloads – Store';
$pageDescription = 'Dein Download-Verlauf aus dem rusher2510-Store mit Update-Hinweisen.';
include __DIR__ . '/includes/header.php';
?>
<div class="store-page">
  <div class="store-container">
    <a class="store-back" href="store.php">← Store</a>
    <h1 class="store-my-title">⬇️ Meine Downloads</h1>
    <p class="store-app-meta">Alles, was du im Store heruntergeladen hast — mit Hinweis, wenn eine neuere Version da ist. Gespeichert wird nur dein eigener Verlauf (keine IP-Adresse); Gäste werden nicht protokolliert.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($updateCount > 0): ?><p class="alert">🔄 Für <?php echo $updateCount; ?> <?php echo $updateCount === 1 ? 'Eintrag ist' : 'Einträge sind'; ?> eine neue Version verfügbar.</p><?php endif; ?>

    <?php if (!storeDownloadsLogExists()): ?>
      <div class="store-empty">
        <span class="store-empty-icon" aria-hidden="true">⬇️</span>
        <h2>Noch nicht verfügbar</h2>
        <p>Der Download-Verlauf wird gerade eingerichtet — schau bald wieder vorbei. <a href="store.php">Zum Store</a></p>
      </div>
    <?php elseif ($myDownloads === []): ?>
      <div class="store-empty">
        <span class="store-empty-icon" aria-hidden="true">⬇️</span>
        <h2>Noch keine Downloads</h2>
        <p>Du hast im Store noch nichts heruntergeladen. <a href="store.php">Stöbere im Store</a> — deine Downloads erscheinen dann hier.</p>
      </div>
    <?php else: ?>
      <ul class="store-my-list">
        <?php foreach ($myDownloads as $row): ?>
        <li class="store-my-item">
          <?php if (!empty($row['icon_path'])): ?><img class="store-app-icon store-my-icon" src="<?php echo e((string) $row['icon_path']); ?>" alt="Icon von <?php echo e((string) $row['name']); ?>" loading="lazy"><?php else: ?><span class="store-app-icon store-my-icon" aria-hidden="true">📦</span><?php endif; ?>
          <div class="store-my-main">
            <h3><a href="store.php?eintrag=<?php echo e((string) $row['slug']); ?>"><?php echo e((string) $row['name']); ?></a>
              <?php if (!empty($row['update_available'])): ?><span class="store-badge store-badge-update">🔄 Update verfügbar: v<?php echo e((string) $row['latest_version']); ?></span><?php endif; ?>
            </h3>
            <p class="store-app-meta">
              <?php echo e((string) $row['category']); ?> ·
              heruntergeladen: v<?php echo e((string) ($row['downloaded_version'] ?? '?')); ?> am <?php echo e(formatDate((string) $row['downloaded_at'])); ?>
              <?php if ((int) $row['download_count'] > 1): ?> · <?php echo (int) $row['download_count']; ?>× heruntergeladen<?php endif; ?>
              <?php if (empty($row['update_available']) && !empty($row['latest_version'])): ?> · aktuellste Version<?php endif; ?>
            </p>
          </div>
          <div class="store-my-actions">
            <?php if (!empty($row['latest_file_id'])): ?>
            <a class="store-get" href="store-download.php?datei=<?php echo (int) $row['latest_file_id']; ?>"><?php echo !empty($row['update_available']) ? '⬇️ Update laden' : '⬇️ Erneut laden'; ?></a>
            <?php endif; ?>
            <a class="store-chip" href="store.php?eintrag=<?php echo e((string) $row['slug']); ?>">Details</a>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
      <form class="store-my-clear" method="post" action="meine-downloads.php" onsubmit="return confirm('Deinen kompletten Download-Verlauf wirklich löschen?');">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="verlauf_leeren">
        <button class="store-link-btn store-link-danger" type="submit">🗑️ Verlauf leeren</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
