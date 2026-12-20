<?php
// v7.9: Store / Downloads — öffentliche Download-Seite wie ein
// App-Store (APKs, ZIP-Archive, Tools …). Je Eintrag einstellbar:
// öffentlich (Gäste), nur Mitglieder oder versteckt. Detailansicht
// per store.php?eintrag=<slug> (oder ?id=<id>), Suche, Kategorie-
// Filter und Sortierung in der Übersicht. Verwaltung: Admin →
// Community → Store. Mitglieder können weiterhin eigene APKs
// hochladen (apk-hochladen.php, Freigabe durch die Moderation) —
// freigegebene APKs erscheinen automatisch hier im Store.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/store.php';
storeSyncApks();
$me = currentMember();
$loggedIn = $me !== null;
$active = 'content';

// --- Detailansicht -------------------------------------------------
$detailKey = (string) ($_GET['eintrag'] ?? ($_GET['id'] ?? ''));
if ($detailKey !== '') {
    $storeItem = storeGetItem(ctype_digit($detailKey) ? (int) $detailKey : $detailKey);
    if ($storeItem === null || !storeItemVisible($storeItem, $loggedIn)) {
        if ($storeItem !== null && (string) $storeItem['visibility'] === 'members' && !$loggedIn) {
            requireMemberLogin('Bitte einloggen, um diesen Download zu sehen.');
        }
        header('Location: store.php');
        exit;
    }
    $storeFiles = storeItemFiles((int) $storeItem['id']);
    $storeLatest = $storeFiles[0] ?? null;
    $storeShots = storeItemScreenshots((int) $storeItem['id']);
    $pageTitle = (string) $storeItem['name'] . ' – Store';
    $pageDescription = mb_substr(trim((string) ($storeItem['short_description'] !== '' ? $storeItem['short_description'] : $storeItem['description'])), 0, 155);
    include __DIR__ . '/includes/header.php';
    ?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow"><a href="store.php">← Store / Downloads</a></p>
    <div class="store-detail-head">
      <?php if (!empty($storeItem['icon_path'])): ?><img class="store-icon store-icon-lg" src="<?php echo e((string) $storeItem['icon_path']); ?>" alt="Icon von <?php echo e((string) $storeItem['name']); ?>"><?php else: ?><span class="store-icon store-icon-lg store-icon-fallback" aria-hidden="true">📦</span><?php endif; ?>
      <div>
        <h1><?php echo e((string) $storeItem['name']); ?><?php if ($storeLatest !== null): ?> <span class="muted small">v<?php echo e((string) $storeLatest['version']); ?></span><?php endif; ?></h1>
        <p class="store-meta">
          <span class="store-badge"><?php echo e((string) $storeItem['category']); ?></span>
          <?php if (!empty($storeItem['featured'])): ?><span class="store-badge store-badge-featured">⭐ Empfohlen</span><?php endif; ?>
          <?php if ((string) $storeItem['visibility'] === 'members'): ?><span class="store-badge">🔒 Nur Mitglieder</span><?php endif; ?>
          <?php if ($storeLatest !== null): ?>· <?php echo storeFormatSize((int) $storeLatest['file_size']); ?> · .<?php echo e((string) $storeLatest['file_ext']); ?><?php endif; ?>
          · ⬇️ <?php echo (int) $storeItem['downloads']; ?> Downloads
          · Aktualisiert <?php echo e(formatDate((string) $storeItem['updated_at'])); ?>
        </p>
      </div>
    </div>
    <?php if ($storeShots !== []): ?>
    <div class="store-screenshots">
      <?php foreach ($storeShots as $shot): ?>
      <a href="<?php echo e((string) $shot['path']); ?>" target="_blank" rel="noopener"><img src="<?php echo e((string) $shot['path']); ?>" alt="Screenshot von <?php echo e((string) $storeItem['name']); ?>" loading="lazy"></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="card"><p><?php echo nl2br(e((string) $storeItem['description'])); ?></p></div>
    <?php if ($storeLatest !== null && in_array((string) $storeLatest['file_ext'], storeWarningExtensions(), true)): ?>
    <p class="alert">⚠️ <strong>Installation auf eigene Gefahr:</strong> Diese Datei ist ein Programm (<?php echo e(strtoupper((string) $storeLatest['file_ext'])); ?>). Lade sie nur herunter, wenn du der Quelle vertraust, und prüfe sie im Zweifel mit einem Virenscanner. Auf Android musst du ggf. die Installation aus unbekannten Quellen erlauben.</p>
    <?php endif; ?>
    <?php if ($storeLatest !== null): ?>
    <p><a class="btn" href="store-download.php?datei=<?php echo (int) $storeLatest['id']; ?>">⬇️ Herunterladen (v<?php echo e((string) $storeLatest['version']); ?>, <?php echo storeFormatSize((int) $storeLatest['file_size']); ?>)</a></p>
    <div class="card">
      <h2>Datei-Infos</h2>
      <ul class="store-fileinfo">
        <li><strong>Dateiname:</strong> <?php echo e((string) $storeLatest['original_name']); ?></li>
        <li><strong>Typ:</strong> .<?php echo e((string) $storeLatest['file_ext']); ?> · <strong>Größe:</strong> <?php echo storeFormatSize((int) $storeLatest['file_size']); ?></li>
        <?php if ((string) $storeLatest['sha256'] !== ''): ?><li><strong>SHA-256:</strong> <code class="store-sha"><?php echo e((string) $storeLatest['sha256']); ?></code></li><?php endif; ?>
        <li><strong>Downloads dieser Version:</strong> <?php echo (int) $storeLatest['downloads']; ?></li>
      </ul>
    </div>
    <?php else: ?>
    <div class="empty-state"><p>Für diesen Eintrag ist noch keine Datei hinterlegt.</p></div>
    <?php endif; ?>
    <?php if (count($storeFiles) > 1): ?>
    <h2>Versionsverlauf</h2>
    <ul class="news-list">
      <?php foreach ($storeFiles as $f): ?>
      <li>
        <strong>v<?php echo e((string) $f['version']); ?></strong> · <?php echo storeFormatSize((int) $f['file_size']); ?> · <?php echo e(formatDate((string) $f['created_at'])); ?> · ⬇️ <?php echo (int) $f['downloads']; ?>
        — <a href="store-download.php?datei=<?php echo (int) $f['id']; ?>">Herunterladen</a>
        <?php if (trim((string) $f['changelog']) !== ''): ?><br><span class="muted small"><?php echo nl2br(e((string) $f['changelog'])); ?></span><?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php elseif ($storeLatest !== null && trim((string) $storeLatest['changelog']) !== ''): ?>
    <h2>Änderungen in dieser Version</h2>
    <div class="card"><p><?php echo nl2br(e((string) $storeLatest['changelog'])); ?></p></div>
    <?php endif; ?>
  </div>
</section>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

// --- Übersicht -----------------------------------------------------
$search = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['kat'] ?? ''));
if ($category !== '' && !in_array($category, storeCategories(), true)) {
    $category = '';
}
$sort = (string) ($_GET['sort'] ?? 'neueste');
if (!in_array($sort, ['neueste', 'downloads', 'name'], true)) {
    $sort = 'neueste';
}
$storeItems = storeListItems($loggedIn, $search, $category, $sort);
$pageTitle = 'Store / Downloads';
$pageDescription = 'Downloads aus der rusher2510-Community: Apps (APK), ZIP-Archive und Tools mit Beschreibung, Version und Download-Zähler.';
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Downloads</p>
    <h1>🛍️ Store</h1>
    <p class="muted">Apps, Archive und Tools zum Herunterladen — mit Beschreibung, Version, Dateigröße und Download-Zähler.<?php if (!$loggedIn): ?> Manche Einträge sind nur für Mitglieder sichtbar — <a href="login.php?next=store.php">einloggen</a> oder <a href="registrieren.php">Mitglied werden</a>.<?php endif; ?></p>
    <form class="store-toolbar" method="get" action="store.php" role="search">
      <input type="search" name="q" value="<?php echo e($search); ?>" placeholder="Im Store suchen …" aria-label="Im Store suchen">
      <select name="kat" aria-label="Kategorie">
        <option value="">Alle Kategorien</option>
        <?php foreach (storeCategories() as $cat): ?>
        <option value="<?php echo e($cat); ?>"<?php echo $category === $cat ? ' selected' : ''; ?>><?php echo e($cat); ?></option>
        <?php endforeach; ?>
      </select>
      <select name="sort" aria-label="Sortierung">
        <option value="neueste"<?php echo $sort === 'neueste' ? ' selected' : ''; ?>>Neueste zuerst</option>
        <option value="downloads"<?php echo $sort === 'downloads' ? ' selected' : ''; ?>>Meistgeladen</option>
        <option value="name"<?php echo $sort === 'name' ? ' selected' : ''; ?>>Name A–Z</option>
      </select>
      <button class="btn btn-small" type="submit">Suchen</button>
      <?php if ($search !== '' || $category !== ''): ?><a class="btn btn-small btn-ghost" href="store.php">Zurücksetzen</a><?php endif; ?>
    </form>
    <?php if ($loggedIn): ?><p><a class="btn btn-small btn-ghost" href="apk-hochladen.php">⬆️ Eigene APK hochladen</a> <span class="muted small">(wird nach Freigabe durch die Moderation hier im Store gezeigt)</span></p><?php endif; ?>
    <?php if ($storeItems === []): ?>
      <div class="empty-state"><p><?php echo ($search !== '' || $category !== '') ? 'Keine Einträge gefunden — Suche oder Kategorie anpassen.' : 'Noch keine Downloads im Store.'; ?></p></div>
    <?php else: ?>
      <div class="store-grid">
        <?php foreach ($storeItems as $storeItem): ?>
          <article class="card store-card">
            <div class="store-card-head">
              <?php if (!empty($storeItem['icon_path'])): ?><img class="store-icon" src="<?php echo e((string) $storeItem['icon_path']); ?>" alt="Icon von <?php echo e((string) $storeItem['name']); ?>" loading="lazy"><?php else: ?><span class="store-icon store-icon-fallback" aria-hidden="true">📦</span><?php endif; ?>
              <div>
                <h3><a href="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>"><?php echo e((string) $storeItem['name']); ?></a><?php if (!empty($storeItem['latest_version'])): ?> <span class="muted small">v<?php echo e((string) $storeItem['latest_version']); ?></span><?php endif; ?></h3>
                <p class="store-meta"><span class="store-badge"><?php echo e((string) $storeItem['category']); ?></span><?php if (!empty($storeItem['featured'])): ?> <span class="store-badge store-badge-featured">⭐ Empfohlen</span><?php endif; ?><?php if ((string) $storeItem['visibility'] === 'members'): ?> <span class="store-badge">🔒 Nur Mitglieder</span><?php endif; ?></p>
              </div>
            </div>
            <p class="muted small"><?php echo e(mb_strlen((string) ($storeItem['short_description'] !== '' ? $storeItem['short_description'] : $storeItem['description'])) > 140 ? mb_substr((string) ($storeItem['short_description'] !== '' ? $storeItem['short_description'] : $storeItem['description']), 0, 137) . '…' : (string) ($storeItem['short_description'] !== '' ? $storeItem['short_description'] : $storeItem['description'])); ?></p>
            <p class="store-meta"><?php if (!empty($storeItem['latest_size'])): ?><?php echo storeFormatSize((int) $storeItem['latest_size']); ?> · <?php endif; ?>⬇️ <?php echo (int) $storeItem['downloads']; ?> Downloads · <?php echo e(formatDate((string) $storeItem['updated_at'])); ?></p>
            <p class="store-card-actions">
              <?php if (!empty($storeItem['latest_file_id'])): ?><a class="btn btn-small" href="store-download.php?datei=<?php echo (int) $storeItem['latest_file_id']; ?>">⬇️ Download</a><?php endif; ?>
              <a class="btn btn-small btn-ghost" href="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>">Details →</a>
            </p>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
