<?php
// v8.0: Entwickler-Seite im Store — entwickler.php?id=<Mitglied-ID>
// (alternativ ?user=<Benutzername>). Zeigt Avatar, Name, Bio und alle
// für den Besucher sichtbaren Store-Einträge des Entwicklers
// (store_items.developer_id oder eigene, freigegebene APKs), dazu
// Gesamt-Downloads und Durchschnittsbewertung. Versteckte Einträge
// erscheinen nie, „nur Mitglieder“ nur für Eingeloggte; die Bio wird
// Gästen nur bei öffentlichem Profil gezeigt.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/store.php';
storeSyncApks();
$me = currentMember();
$loggedIn = $me !== null;
$active = 'content';
$pageCss = ['assets/css/store.css'];

/** Symbol je Kategorie (wie im Store). */
function devCategoryIcon(string $cat): string
{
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

$devId = (int) ($_GET['id'] ?? 0);
$devUser = trim((string) ($_GET['user'] ?? ''));
$developer = null;
try {
    if ($devId > 0) {
        $stmt = getPDO()->prepare("SELECT id, username, display_name, avatar_url, bio, is_public, created_at FROM {members} WHERE id = :id AND status = 'active' LIMIT 1");
        $stmt->execute([':id' => $devId]);
        $developer = $stmt->fetch() ?: null;
    } elseif ($devUser !== '') {
        $stmt = getPDO()->prepare("SELECT id, username, display_name, avatar_url, bio, is_public, created_at FROM {members} WHERE username = :u AND status = 'active' LIMIT 1");
        $stmt->execute([':u' => $devUser]);
        $developer = $stmt->fetch() ?: null;
    }
} catch (Throwable $ex) {
    $developer = null;
}
if ($developer === null) {
    header('Location: store.php');
    exit;
}
$devName = (string) ($developer['display_name'] !== '' ? $developer['display_name'] : $developer['username']);
$devItems = storeDeveloperItems((int) $developer['id'], $loggedIn);
$devDownloads = array_sum(array_map(static fn(array $i): int => (int) $i['downloads'], $devItems));
// Durchschnittsbewertung gewichtet über alle sichtbaren Einträge.
$devRatingSum = 0.0;
$devRatingCount = 0;
foreach ($devItems as $devItem) {
    $summary = storeRatingSummary($devItem);
    $devRatingSum += $summary['avg'] * $summary['count'];
    $devRatingCount += $summary['count'];
}
$devRatingAvg = $devRatingCount > 0 ? $devRatingSum / $devRatingCount : 0.0;
$showBio = trim((string) $developer['bio']) !== ''
    && ($loggedIn || !empty($developer['is_public']));
$pageTitle = $devName . ' – Entwickler im Store';
$pageDescription = 'Downloads und Apps von ' . $devName . ' im rusher2510-Store.';
include __DIR__ . '/includes/header.php';
?>
<div class="store-page">
  <div class="store-container">
    <a class="store-back" href="store.php">← Store</a>
    <div class="store-detail-hero store-dev-hero">
      <?php if (!empty($developer['avatar_url'])): ?><img class="store-dev-avatar" src="<?php echo e((string) $developer['avatar_url']); ?>" alt="Avatar von <?php echo e($devName); ?>"><?php else: ?><span class="store-dev-avatar store-avatar-fallback" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($devName, 0, 1))); ?></span><?php endif; ?>
      <div class="store-detail-main">
        <h1><?php echo e($devName); ?></h1>
        <p class="store-detail-cat">👨‍💻 Entwickler im Store · <a href="profil.php?user=<?php echo e(urlencode((string) $developer['username'])); ?>">Profil ansehen</a></p>
        <?php if ($showBio): ?><p class="store-dev-bio"><?php echo nl2br(e((string) $developer['bio'])); ?></p><?php endif; ?>
        <?php if ($devRatingCount > 0): ?><p class="store-rating-line"><?php echo storeStarsHtml($devRatingAvg, $devRatingCount); ?></p><?php endif; ?>
      </div>
    </div>

    <div class="store-stats">
      <div class="store-stat"><strong><?php echo count($devItems); ?></strong><span><?php echo count($devItems) === 1 ? 'Eintrag' : 'Einträge'; ?> im Store</span></div>
      <div class="store-stat"><strong>⬇️ <?php echo $devDownloads; ?></strong><span>Downloads gesamt</span></div>
      <?php if ($devRatingCount > 0): ?><div class="store-stat"><strong><?php echo e(number_format($devRatingAvg, 1, ',', '.')); ?> ★</strong><span><?php echo $devRatingCount; ?> <?php echo $devRatingCount === 1 ? 'Bewertung' : 'Bewertungen'; ?></span></div><?php endif; ?>
      <div class="store-stat"><strong><?php echo e(formatDate((string) $developer['created_at'])); ?></strong><span>Mitglied seit</span></div>
    </div>

    <h2 class="store-section-title">Downloads von <?php echo e($devName); ?></h2>
    <?php if ($devItems === []): ?>
      <div class="store-empty">
        <span class="store-empty-icon" aria-hidden="true">📦</span>
        <h2>Keine sichtbaren Einträge</h2>
        <p><?php echo $loggedIn ? 'Dieser Entwickler hat aktuell keine Einträge im Store.' : 'Für Gäste sind hier keine Einträge sichtbar — manche Downloads sind nur für Mitglieder. '; ?><?php if (!$loggedIn): ?><a href="login.php?next=<?php echo e(urlencode('entwickler.php?id=' . (int) $developer['id'])); ?>">Einloggen</a><?php endif; ?></p>
      </div>
    <?php else: ?>
      <div class="store-grid">
        <?php foreach ($devItems as $devItem): ?>
          <article class="store-app-card">
            <?php if (!empty($devItem['icon_path'])): ?><img class="store-app-icon" src="<?php echo e((string) $devItem['icon_path']); ?>" alt="Icon von <?php echo e((string) $devItem['name']); ?>" loading="lazy"><?php else: ?><span class="store-app-icon" aria-hidden="true"><?php echo devCategoryIcon((string) $devItem['category']); ?></span><?php endif; ?>
            <h3><a href="store.php?eintrag=<?php echo e((string) $devItem['slug']); ?>"><?php echo e((string) $devItem['name']); ?></a></h3>
            <p class="store-app-cat"><?php echo e((string) $devItem['category']); ?><?php if (!empty($devItem['featured'])): ?> · ⭐ Empfohlen<?php endif; ?><?php if ((string) $devItem['visibility'] === 'members'): ?> · 🔒 Nur Mitglieder<?php endif; ?></p>
            <?php $itemRating = storeRatingSummary($devItem); ?>
            <?php if ($itemRating['count'] > 0): ?><p class="store-rating-line"><?php echo storeStarsHtml($itemRating['avg'], $itemRating['count']); ?></p><?php endif; ?>
            <p class="store-app-desc"><?php echo e((string) ($devItem['short_description'] !== '' ? $devItem['short_description'] : $devItem['description'])); ?></p>
            <p class="store-app-meta"><?php if (!empty($devItem['latest_version'])): ?>v<?php echo e((string) $devItem['latest_version']); ?> · <?php endif; ?><?php if (!empty($devItem['latest_size'])): ?><?php echo storeFormatSize((int) $devItem['latest_size']); ?> · <?php endif; ?>⬇️ <?php echo (int) $devItem['downloads']; ?></p>
            <div class="store-app-foot">
              <span class="store-free">Kostenlos</span>
              <?php if (!empty($devItem['latest_file_id'])): ?><a class="store-get" href="store-download.php?datei=<?php echo (int) $devItem['latest_file_id']; ?>">Download</a><?php else: ?><a class="store-get" href="store.php?eintrag=<?php echo e((string) $devItem['slug']); ?>">Details</a><?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
