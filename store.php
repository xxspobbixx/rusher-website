<?php
// v7.9.4: Store-Redesign im Microsoft-Store-Stil (nur store.php,
// assets/css/store.css). v7.9: Store / Downloads — öffentliche Download-Seite wie ein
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
$pageCss = ['assets/css/store.css'];
/** v7.9.4: Symbol je Kategorie für die Chips/Karten (MS-Store-Look). */
function storeCategoryIcon(string $cat): string {
    $c = mb_strtolower($cat);
    return match (true) {
        str_contains($c, 'apk') || str_contains($c, 'app') => '📱',
        str_contains($c, 'zip') || str_contains($c, 'archiv') => '🗜️',
        str_contains($c, 'tool') => '🛠️',
        str_contains($c, 'spiel') || str_contains($c, 'game') => '🎮',
        str_contains($c, 'musik') || str_contains($c, 'audio') => '🎵',
        str_contains($c, 'video') => '🎬',
        str_contains($c, 'bild') || str_contains($c, 'foto') => '🖼️',
        str_contains($c, 'dokument') || str_contains($c, 'pdf') => '📄',
        default => '📦',
    };
}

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
<div class="store-page">
  <div class="store-container">
    <a class="store-back" href="store.php">← Store</a>
    <div class="store-detail-hero">
      <?php if (!empty($storeItem['icon_path'])): ?><img class="store-app-icon" src="<?php echo e((string) $storeItem['icon_path']); ?>" alt="Icon von <?php echo e((string) $storeItem['name']); ?>"><?php else: ?><span class="store-app-icon" aria-hidden="true"><?php echo storeCategoryIcon((string) $storeItem['category']); ?></span><?php endif; ?>
      <div class="store-detail-main">
        <h1><?php echo e((string) $storeItem['name']); ?></h1>
        <p class="store-detail-cat"><?php echo storeCategoryIcon((string) $storeItem['category']); ?> <?php echo e((string) $storeItem['category']); ?><?php if (!empty($storeItem['featured'])): ?> · <span class="store-badge store-badge-featured">⭐ Empfohlen</span><?php endif; ?><?php if ((string) $storeItem['visibility'] === 'members'): ?> · <span class="store-badge store-badge-lock">🔒 Nur Mitglieder</span><?php endif; ?></p>
        <?php if ($storeLatest !== null): ?>
        <a class="store-get store-get-big" href="store-download.php?datei=<?php echo (int) $storeLatest['id']; ?>">⬇️ Herunterladen</a>
        <span class="store-free" style="margin-left:10px;">Kostenlos</span>
        <?php else: ?>
        <p class="store-app-meta">Für diesen Eintrag ist noch keine Datei hinterlegt.</p>
        <?php endif; ?>
      </div>
    </div>

    <div class="store-stats">
      <div class="store-stat"><strong>⬇️ <?php echo (int) $storeItem['downloads']; ?></strong><span>Downloads</span></div>
      <?php if ($storeLatest !== null): ?>
      <div class="store-stat"><strong><?php echo storeFormatSize((int) $storeLatest['file_size']); ?></strong><span>Größe</span></div>
      <div class="store-stat"><strong>v<?php echo e((string) $storeLatest['version']); ?></strong><span>Version</span></div>
      <div class="store-stat"><strong>.<?php echo e((string) $storeLatest['file_ext']); ?></strong><span>Dateityp</span></div>
      <?php endif; ?>
      <div class="store-stat"><strong><?php echo e(formatDate((string) $storeItem['updated_at'])); ?></strong><span>Aktualisiert</span></div>
    </div>

    <?php if ($storeShots !== []): ?>
    <h2 class="store-section-title">Screenshots</h2>
    <div class="store-shots">
      <?php foreach ($storeShots as $shot): ?>
      <a href="<?php echo e((string) $shot['path']); ?>" target="_blank" rel="noopener"><img src="<?php echo e((string) $shot['path']); ?>" alt="Screenshot von <?php echo e((string) $storeItem['name']); ?>" loading="lazy"></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (trim((string) $storeItem['description']) !== ''): ?>
    <div class="store-panel"><h2>Beschreibung</h2><p><?php echo nl2br(e((string) $storeItem['description'])); ?></p></div>
    <?php endif; ?>

    <?php if ($storeLatest !== null && in_array((string) $storeLatest['file_ext'], storeWarningExtensions(), true)): ?>
    <p class="store-warn">⚠️ <strong>Installation auf eigene Gefahr:</strong> Diese Datei ist ein Programm (<?php echo e(strtoupper((string) $storeLatest['file_ext'])); ?>). Lade sie nur herunter, wenn du der Quelle vertraust, und prüfe sie im Zweifel mit einem Virenscanner. Auf Android musst du ggf. die Installation aus unbekannten Quellen erlauben.</p>
    <?php endif; ?>

    <?php if ($storeLatest !== null): ?>
    <div class="store-panel">
      <h2>Datei-Infos</h2>
      <ul class="store-fileinfo">
        <li><strong>Dateiname:</strong> <?php echo e((string) $storeLatest['original_name']); ?></li>
        <li><strong>Typ:</strong> .<?php echo e((string) $storeLatest['file_ext']); ?> · <strong>Größe:</strong> <?php echo storeFormatSize((int) $storeLatest['file_size']); ?></li>
        <?php if ((string) $storeLatest['sha256'] !== ''): ?><li><strong>SHA-256:</strong> <code class="store-sha"><?php echo e((string) $storeLatest['sha256']); ?></code></li><?php endif; ?>
        <li><strong>Downloads dieser Version:</strong> <?php echo (int) $storeLatest['downloads']; ?></li>
      </ul>
    </div>
    <?php endif; ?>

    <?php if (count($storeFiles) > 1): ?>
    <div class="store-panel">
      <h2>Versionsverlauf</h2>
      <ul class="store-versions">
        <?php foreach ($storeFiles as $f): ?>
        <li>
          <strong>v<?php echo e((string) $f['version']); ?></strong> · <?php echo storeFormatSize((int) $f['file_size']); ?> · <?php echo e(formatDate((string) $f['created_at'])); ?> · ⬇️ <?php echo (int) $f['downloads']; ?>
          — <a href="store-download.php?datei=<?php echo (int) $f['id']; ?>">Herunterladen</a>
          <?php if (trim((string) $f['changelog']) !== ''): ?><br><span class="store-app-meta"><?php echo nl2br(e((string) $f['changelog'])); ?></span><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php elseif ($storeLatest !== null && trim((string) $storeLatest['changelog']) !== ''): ?>
    <div class="store-panel"><h2>Änderungen in dieser Version</h2><p><?php echo nl2br(e((string) $storeLatest['changelog'])); ?></p></div>
    <?php endif; ?>
  </div>
</div>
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
$storeFeatured = ($search === '' && $category === '') ? array_values(array_filter($storeItems, static fn(array $i): bool => !empty($i['featured']))) : [];
$pageTitle = 'Store / Downloads';
$pageDescription = 'Downloads aus der rusher2510-Community: Apps (APK), ZIP-Archive und Tools mit Beschreibung, Version und Download-Zähler.';
include __DIR__ . '/includes/header.php';
$storeCard = static function (array $storeItem): void { ?>
          <article class="store-app-card">
            <?php if (!empty($storeItem['icon_path'])): ?><img class="store-app-icon" src="<?php echo e((string) $storeItem['icon_path']); ?>" alt="Icon von <?php echo e((string) $storeItem['name']); ?>" loading="lazy"><?php else: ?><span class="store-app-icon" aria-hidden="true"><?php echo storeCategoryIcon((string) $storeItem['category']); ?></span><?php endif; ?>
            <h3><a href="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>"><?php echo e((string) $storeItem['name']); ?></a></h3>
            <p class="store-app-cat"><?php echo e((string) $storeItem['category']); ?><?php if (!empty($storeItem['featured'])): ?> · ⭐ Empfohlen<?php endif; ?><?php if ((string) $storeItem['visibility'] === 'members'): ?> · 🔒 Nur Mitglieder<?php endif; ?></p>
            <p class="store-app-desc"><?php echo e((string) ($storeItem['short_description'] !== '' ? $storeItem['short_description'] : $storeItem['description'])); ?></p>
            <p class="store-app-meta"><?php if (!empty($storeItem['latest_version'])): ?>v<?php echo e((string) $storeItem['latest_version']); ?> · <?php endif; ?><?php if (!empty($storeItem['latest_size'])): ?><?php echo storeFormatSize((int) $storeItem['latest_size']); ?> · <?php endif; ?>⬇️ <?php echo (int) $storeItem['downloads']; ?></p>
            <div class="store-app-foot">
              <span class="store-free">Kostenlos</span>
              <?php if (!empty($storeItem['latest_file_id'])): ?><a class="store-get" href="store-download.php?datei=<?php echo (int) $storeItem['latest_file_id']; ?>">Download</a><?php else: ?><a class="store-get" href="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>">Details</a><?php endif; ?>
            </div>
          </article>
<?php }; ?>
<div class="store-page">
  <div class="store-hero">
    <div class="store-container">
      <h1>🛍️ Store</h1>
      <p class="store-hero-sub">Apps, Archive und Tools aus der Community — kostenlos herunterladen.<?php if (!$loggedIn): ?> Manche Einträge sind nur für Mitglieder sichtbar — <a href="login.php?next=store.php">einloggen</a> oder <a href="registrieren.php">Mitglied werden</a>.<?php endif; ?></p>
      <form class="store-search" method="get" action="store.php" role="search">
        <?php if ($category !== ''): ?><input type="hidden" name="kat" value="<?php echo e($category); ?>"><?php endif; ?>
        <?php if ($sort !== 'neueste'): ?><input type="hidden" name="sort" value="<?php echo e($sort); ?>"><?php endif; ?>
        <input type="search" name="q" value="<?php echo e($search); ?>" placeholder="Apps und Downloads suchen …" aria-label="Im Store suchen">
        <button type="submit">Suchen</button>
      </form>
    </div>
  </div>
  <div class="store-container">
    <div class="store-bar">
      <nav class="store-chips" aria-label="Kategorien">
        <a class="store-chip<?php echo $category === '' ? ' active' : ''; ?>" href="store.php<?php echo $search !== '' || $sort !== 'neueste' ? '?' . e(http_build_query(array_filter(['q' => $search, 'sort' => $sort !== 'neueste' ? $sort : '']))) : ''; ?>">🏠 Alle</a>
        <?php foreach (storeCategories() as $cat): ?>
        <a class="store-chip<?php echo $category === $cat ? ' active' : ''; ?>" href="store.php?<?php echo e(http_build_query(array_filter(['q' => $search, 'kat' => $cat, 'sort' => $sort !== 'neueste' ? $sort : '']))); ?>"><?php echo storeCategoryIcon($cat); ?> <?php echo e($cat); ?></a>
        <?php endforeach; ?>
      </nav>
      <form class="store-sort" method="get" action="store.php">
        <?php if ($search !== ''): ?><input type="hidden" name="q" value="<?php echo e($search); ?>"><?php endif; ?>
        <?php if ($category !== ''): ?><input type="hidden" name="kat" value="<?php echo e($category); ?>"><?php endif; ?>
        <label for="storeSort">Sortieren</label>
        <select id="storeSort" name="sort" onchange="this.form.submit()">
          <option value="neueste"<?php echo $sort === 'neueste' ? ' selected' : ''; ?>>Neueste zuerst</option>
          <option value="downloads"<?php echo $sort === 'downloads' ? ' selected' : ''; ?>>Meistgeladen</option>
          <option value="name"<?php echo $sort === 'name' ? ' selected' : ''; ?>>Name A–Z</option>
        </select>
        <noscript><button class="store-get" type="submit">OK</button></noscript>
      </form>
    </div>
    <?php if ($loggedIn): ?><p class="store-upload-row"><a class="store-chip" href="apk-hochladen.php">⬆️ Eigene APK hochladen</a> <span class="store-app-meta">wird nach Freigabe durch die Moderation hier gezeigt</span></p><?php endif; ?>

    <?php if ($storeItems === []): ?>
      <div class="store-empty">
        <span class="store-empty-icon" aria-hidden="true">🛍️</span>
        <h2><?php echo ($search !== '' || $category !== '') ? 'Nichts gefunden' : 'Noch keine Downloads'; ?></h2>
        <p><?php echo ($search !== '' || $category !== '') ? 'Keine Einträge gefunden — Suche oder Kategorie anpassen.' : 'Hier erscheinen bald Apps und Dateien zum Herunterladen.'; ?></p>
        <?php if ($search !== '' || $category !== ''): ?><p><a class="store-get" href="store.php">Alle anzeigen</a></p><?php endif; ?>
      </div>
    <?php else: ?>
      <?php if ($storeFeatured !== []): ?>
      <h2 class="store-section-title">⭐ Empfohlen</h2>
      <div class="store-featured">
        <?php foreach ($storeFeatured as $storeItem): ?>
        <article class="store-feature-card">
          <?php if (!empty($storeItem['icon_path'])): ?><img class="store-app-icon" src="<?php echo e((string) $storeItem['icon_path']); ?>" alt="Icon von <?php echo e((string) $storeItem['name']); ?>" loading="lazy"><?php else: ?><span class="store-app-icon" aria-hidden="true"><?php echo storeCategoryIcon((string) $storeItem['category']); ?></span><?php endif; ?>
          <div class="store-feature-main">
            <h3><a href="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>"><?php echo e((string) $storeItem['name']); ?></a></h3>
            <p class="store-app-cat"><?php echo e((string) $storeItem['category']); ?> · ⬇️ <?php echo (int) $storeItem['downloads']; ?> Downloads</p>
            <p class="store-app-meta"><?php echo e(mb_substr((string) ($storeItem['short_description'] !== '' ? $storeItem['short_description'] : $storeItem['description']), 0, 110)); ?></p>
            <div class="store-app-foot">
              <span class="store-free">Kostenlos</span>
              <?php if (!empty($storeItem['latest_file_id'])): ?><a class="store-get" href="store-download.php?datei=<?php echo (int) $storeItem['latest_file_id']; ?>">Download</a><?php endif; ?>
            </div>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <h2 class="store-section-title"><?php echo $category !== '' ? e($category) : ($search !== '' ? 'Suchergebnisse' : 'Alle Downloads'); ?></h2>
      <div class="store-grid">
        <?php foreach ($storeItems as $storeItem) { $storeCard($storeItem); } ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
