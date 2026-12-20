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
// v8.0: Bewertungen/Rezensionen, Folgen-Button mit Update-Hinweisen,
// Entwickler-Link (entwickler.php), Sortierung „Beste Bewertung“,
// Link zu „Meine Downloads“ (meine-downloads.php). Fehlen die neuen
// Tabellen noch (Migration ausstehend), bleiben die neuen Bereiche
// einfach weg.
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

// --- v8.0: Aktionen auf der Detailseite (Bewerten, Folgen, Melden) --
// Alle Aktionen nur für eingeloggte Mitglieder, mit CSRF-Schutz und
// Flood-Limit; danach Redirect zurück zur Detailseite (PRG), Meldung
// über die Session (Flash).
$storeFlash = $_SESSION['store_flash'] ?? null;
unset($_SESSION['store_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $postKey = (string) ($_POST['eintrag'] ?? '');
    $postItem = $postKey !== '' ? storeGetItem(ctype_digit($postKey) ? (int) $postKey : $postKey) : null;
    if ($postItem === null || !storeItemVisible($postItem, $loggedIn)) {
        header('Location: store.php');
        exit;
    }
    if (!$loggedIn || $me === null) {
        requireMemberLogin('Bitte einloggen, um im Store zu bewerten oder einem Eintrag zu folgen.');
    }
    $itemId = (int) $postItem['id'];
    $memberId = (int) $me['id'];
    $anchor = '';
    $flash = null;
    $floodOk = static fn(string $scope, int $window, int $max): bool => !function_exists('floodCheck')
        || floodCheck($scope, 'member:' . $memberId, $window, $max);
    if ($action === 'folgen') {
        $nowFollowing = storeToggleFollow($itemId, $memberId);
        $flash = $nowFollowing === null
            ? ['error', 'Folgen ist gerade nicht möglich.']
            : ['ok', $nowFollowing
                ? 'Du folgst „' . (string) $postItem['name'] . '“ — bei neuen Versionen bekommst du eine Benachrichtigung.'
                : 'Du folgst „' . (string) $postItem['name'] . '“ nicht mehr.'];
    } elseif ($action === 'bewertung_speichern') {
        $anchor = '#bewertungen';
        $rating = (int) ($_POST['rating'] ?? 0);
        $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 120);
        $body = mb_substr(trim((string) ($_POST['body'] ?? '')), 0, 2000);
        if (!storeReviewsExist()) {
            $flash = ['error', 'Bewertungen sind gerade nicht möglich.'];
        } elseif ($rating < 1 || $rating > 5) {
            $flash = ['error', 'Bitte 1 bis 5 Sterne auswählen.'];
        } elseif ($title === '' && $body === '') {
            $flash = ['error', 'Bitte einen Titel oder einen Text zu deiner Bewertung schreiben.'];
        } elseif (!$floodOk('store_review', 3600, 10)) {
            $flash = ['error', 'Zu viele Bewertungen in kurzer Zeit — bitte später erneut versuchen.'];
        } elseif (storeSaveReview($itemId, $memberId, $rating, $title, $body)) {
            $flash = ['ok', 'Danke! Deine Bewertung wurde gespeichert.'];
        } else {
            $flash = ['error', 'Die Bewertung konnte nicht gespeichert werden.'];
        }
    } elseif ($action === 'bewertung_loeschen') {
        $anchor = '#bewertungen';
        $review = storeGetReview((int) ($_POST['review_id'] ?? 0));
        $isMod = function_exists('isMemberModerator') && isMemberModerator();
        if ($review === null || (int) $review['item_id'] !== $itemId
            || ((int) $review['member_id'] !== $memberId && !$isMod)) {
            $flash = ['error', 'Diese Bewertung kannst du nicht löschen.'];
        } elseif (storeDeleteReview((int) $review['id'])) {
            $flash = ['ok', 'Bewertung gelöscht.'];
        } else {
            $flash = ['error', 'Die Bewertung konnte nicht gelöscht werden.'];
        }
    } elseif ($action === 'bewertung_melden') {
        $anchor = '#bewertungen';
        $review = storeGetReview((int) ($_POST['review_id'] ?? 0));
        $reason = trim((string) ($_POST['grund'] ?? ''));
        if ($review === null || (int) $review['item_id'] !== $itemId) {
            $flash = ['error', 'Bewertung nicht gefunden.'];
        } elseif ((int) $review['member_id'] === $memberId) {
            $flash = ['error', 'Du kannst deine eigene Bewertung nicht melden — du kannst sie oben löschen.'];
        } elseif (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            $flash = ['error', 'Bitte einen Grund angeben (5–500 Zeichen).'];
        } elseif (!$floodOk('store_review_report', 3600, 10)) {
            $flash = ['error', 'Zu viele Meldungen in kurzer Zeit — bitte später erneut versuchen.'];
        } elseif (storeReportReview((int) $review['id'], $memberId, $reason)) {
            $flash = ['ok', 'Danke! Deine Meldung wurde an die Moderation geschickt und wird geprüft.'];
        } else {
            $flash = ['error', 'Die Meldung konnte nicht gesendet werden.'];
        }
    }
    if ($flash !== null) {
        $_SESSION['store_flash'] = $flash;
    }
    header('Location: store.php?eintrag=' . urlencode((string) $postItem['slug']) . $anchor);
    exit;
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
    // v8.0: Entwickler, Bewertung, Folgen, Rezensionen.
    $storeItemId = (int) $storeItem['id'];
    $storeDev = storeDeveloperForItem($storeItem);
    $storeRating = storeRatingSummaryForItem($storeItemId, $storeItem);
    $storeReviews = storeReviewsForItem($storeItemId);
    $storeMyReview = $loggedIn && $me !== null ? storeReviewByMember($storeItemId, (int) $me['id']) : null;
    $storeFollowing = $loggedIn && $me !== null && storeIsFollowing($storeItemId, (int) $me['id']);
    $storeFollowers = storeFollowerCount($storeItemId);
    $storeIsMod = $loggedIn && function_exists('isMemberModerator') && isMemberModerator();
    $pageTitle = (string) $storeItem['name'] . ' – Store';
    $pageDescription = mb_substr(trim((string) ($storeItem['short_description'] !== '' ? $storeItem['short_description'] : $storeItem['description'])), 0, 155);
    include __DIR__ . '/includes/header.php';
    ?>
<div class="store-page">
  <div class="store-container">
    <a class="store-back" href="store.php">← Store</a>
    <?php if (is_array($storeFlash)): ?><p class="alert<?php echo ($storeFlash[0] ?? '') === 'error' ? ' alert-error' : ''; ?>"><?php echo e((string) ($storeFlash[1] ?? '')); ?></p><?php endif; ?>
    <div class="store-detail-hero">
      <?php if (!empty($storeItem['icon_path'])): ?><img class="store-app-icon" src="<?php echo e((string) $storeItem['icon_path']); ?>" alt="Icon von <?php echo e((string) $storeItem['name']); ?>"><?php else: ?><span class="store-app-icon" aria-hidden="true"><?php echo storeCategoryIcon((string) $storeItem['category']); ?></span><?php endif; ?>
      <div class="store-detail-main">
        <h1><?php echo e((string) $storeItem['name']); ?></h1>
        <p class="store-detail-cat"><?php echo storeCategoryIcon((string) $storeItem['category']); ?> <?php echo e((string) $storeItem['category']); ?><?php if (!empty($storeItem['featured'])): ?> · <span class="store-badge store-badge-featured">⭐ Empfohlen</span><?php endif; ?><?php if ((string) $storeItem['visibility'] === 'members'): ?> · <span class="store-badge store-badge-lock">🔒 Nur Mitglieder</span><?php endif; ?></p>
        <?php if ($storeDev !== null): ?><p class="store-dev-line">von <a href="entwickler.php?id=<?php echo (int) $storeDev['id']; ?>"><?php echo e((string) ($storeDev['display_name'] !== '' ? $storeDev['display_name'] : $storeDev['username'])); ?></a></p><?php endif; ?>
        <?php if ($storeRating['count'] > 0): ?><p class="store-rating-line"><a href="#bewertungen"><?php echo storeStarsHtml($storeRating['avg'], $storeRating['count']); ?></a></p><?php endif; ?>
        <div class="store-detail-actions">
        <?php if ($storeLatest !== null): ?>
        <a class="store-get store-get-big" href="store-download.php?datei=<?php echo (int) $storeLatest['id']; ?>">⬇️ Herunterladen</a>
        <span class="store-free">Kostenlos</span>
        <?php else: ?>
        <p class="store-app-meta">Für diesen Eintrag ist noch keine Datei hinterlegt.</p>
        <?php endif; ?>
        <?php if ($loggedIn && storeFollowsExist()): ?>
        <form class="store-follow-form" method="post" action="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="folgen">
          <input type="hidden" name="eintrag" value="<?php echo e((string) $storeItem['slug']); ?>">
          <button class="store-follow-btn<?php echo $storeFollowing ? ' active' : ''; ?>" type="submit" aria-pressed="<?php echo $storeFollowing ? 'true' : 'false'; ?>"><?php echo $storeFollowing ? '🔔 Du folgst' : '🔕 Folgen'; ?><?php if ($storeFollowers > 0): ?> <span class="store-follow-count">(<?php echo $storeFollowers; ?>)</span><?php endif; ?></button>
        </form>
        <?php elseif (!$loggedIn && storeFollowsExist()): ?>
        <a class="store-follow-btn" href="login.php?next=<?php echo e(urlencode('store.php?eintrag=' . (string) $storeItem['slug'])); ?>">🔕 Folgen</a>
        <?php endif; ?>
        </div>
        <?php if ($loggedIn && storeFollowsExist()): ?><p class="store-app-meta">Folgen = Benachrichtigung bei neuen Versionen.</p><?php endif; ?>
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
      <?php if ($storeRating['count'] > 0): ?><div class="store-stat"><strong><?php echo storeStarsHtml($storeRating['avg'], $storeRating['count'], false); ?> <?php echo e(number_format($storeRating['avg'], 1, ',', '.')); ?></strong><span><?php echo $storeRating['count']; ?> <?php echo $storeRating['count'] === 1 ? 'Bewertung' : 'Bewertungen'; ?></span></div><?php endif; ?>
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

    <?php if (storeReviewsExist()): ?>
    <div class="store-panel" id="bewertungen">
      <h2>Bewertungen<?php if ($storeRating['count'] > 0): ?> <?php echo storeStarsHtml($storeRating['avg'], $storeRating['count']); ?><?php endif; ?></h2>
      <?php if ($loggedIn): ?>
      <form class="store-review-form" method="post" action="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>#bewertungen">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="bewertung_speichern">
        <input type="hidden" name="eintrag" value="<?php echo e((string) $storeItem['slug']); ?>">
        <p class="store-review-form-title"><?php echo $storeMyReview !== null ? 'Deine Bewertung bearbeiten' : 'Deine Bewertung schreiben'; ?></p>
        <fieldset class="store-star-input">
          <legend>Deine Sterne</legend>
          <?php for ($star = 5; $star >= 1; $star--): ?>
          <input type="radio" id="storeStar<?php echo $star; ?>" name="rating" value="<?php echo $star; ?>" required<?php echo $storeMyReview !== null && (int) $storeMyReview['rating'] === $star ? ' checked' : ''; ?>>
          <label for="storeStar<?php echo $star; ?>" title="<?php echo $star; ?> <?php echo $star === 1 ? 'Stern' : 'Sterne'; ?>" aria-label="<?php echo $star; ?> <?php echo $star === 1 ? 'Stern' : 'Sterne'; ?>">★</label>
          <?php endfor; ?>
        </fieldset>
        <label>Titel
          <input class="store-input" type="text" name="title" maxlength="120" value="<?php echo e((string) ($storeMyReview['title'] ?? '')); ?>" placeholder="z. B. Läuft super">
        </label>
        <label>Deine Meinung
          <textarea class="store-input" name="body" rows="4" maxlength="2000" placeholder="Was gefällt dir, was nicht?"><?php echo e((string) ($storeMyReview['body'] ?? '')); ?></textarea>
        </label>
        <button class="store-get" type="submit"><?php echo $storeMyReview !== null ? 'Bewertung aktualisieren' : 'Bewertung absenden'; ?></button>
        <span class="store-app-meta">Eine Bewertung pro Mitglied — du kannst sie jederzeit ändern oder löschen.</span>
      </form>
      <?php if ($storeMyReview !== null): ?>
      <form class="store-review-delete" method="post" action="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>#bewertungen" onsubmit="return confirm('Deine Bewertung wirklich löschen?');">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="bewertung_loeschen">
        <input type="hidden" name="eintrag" value="<?php echo e((string) $storeItem['slug']); ?>">
        <input type="hidden" name="review_id" value="<?php echo (int) $storeMyReview['id']; ?>">
        <button class="store-link-btn store-link-danger" type="submit">🗑️ Meine Bewertung löschen</button>
      </form>
      <?php endif; ?>
      <?php else: ?>
      <p class="store-app-meta"><a href="login.php?next=<?php echo e(urlencode('store.php?eintrag=' . (string) $storeItem['slug'])); ?>">Einloggen</a>, um selbst zu bewerten.</p>
      <?php endif; ?>

      <?php if ($storeReviews === []): ?>
      <p class="store-app-meta">Noch keine Bewertungen — sei die erste Stimme!</p>
      <?php else: ?>
      <ul class="store-reviews">
        <?php foreach ($storeReviews as $review): ?>
        <?php $reviewName = (string) ($review['display_name'] !== '' ? $review['display_name'] : $review['username']); ?>
        <li class="store-review">
          <div class="store-review-head">
            <?php if (!empty($review['avatar_url'])): ?><img class="store-avatar" src="<?php echo e((string) $review['avatar_url']); ?>" alt="Avatar von <?php echo e($reviewName); ?>" loading="lazy"><?php else: ?><span class="store-avatar store-avatar-fallback" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($reviewName, 0, 1))); ?></span><?php endif; ?>
            <div class="store-review-meta">
              <a href="profil.php?user=<?php echo e(urlencode((string) $review['username'])); ?>"><strong><?php echo e($reviewName); ?></strong></a>
              <span class="store-app-meta"><?php echo e(formatDate((string) $review['created_at'])); ?><?php if (!empty($review['updated_at']) && (string) $review['updated_at'] !== (string) $review['created_at']): ?> · bearbeitet<?php endif; ?></span>
              <span><?php echo storeStarsHtml((float) $review['rating'], 1, false); ?></span>
            </div>
          </div>
          <?php if (trim((string) $review['title']) !== ''): ?><p class="store-review-title"><?php echo e((string) $review['title']); ?></p><?php endif; ?>
          <?php if (trim((string) $review['body']) !== ''): ?><p class="store-review-body"><?php echo nl2br(e((string) $review['body'])); ?></p><?php endif; ?>
          <?php if ($loggedIn && $me !== null && (int) $review['member_id'] !== (int) $me['id']): ?>
          <details class="store-review-report">
            <summary>🚩 Melden</summary>
            <form method="post" action="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>#bewertungen">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="bewertung_melden">
              <input type="hidden" name="eintrag" value="<?php echo e((string) $storeItem['slug']); ?>">
              <input type="hidden" name="review_id" value="<?php echo (int) $review['id']; ?>">
              <label>Grund (5–500 Zeichen)
                <textarea class="store-input" name="grund" rows="2" maxlength="500" required placeholder="z. B. Beleidigung, Spam …"></textarea>
              </label>
              <button class="store-get" type="submit">Meldung senden</button>
            </form>
          </details>
          <?php endif; ?>
          <?php if ($storeIsMod && $me !== null && (int) $review['member_id'] !== (int) $me['id']): ?>
          <form class="store-review-delete" method="post" action="store.php?eintrag=<?php echo e((string) $storeItem['slug']); ?>#bewertungen" onsubmit="return confirm('Diese Bewertung als Moderation wirklich löschen?');">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="bewertung_loeschen">
            <input type="hidden" name="eintrag" value="<?php echo e((string) $storeItem['slug']); ?>">
            <input type="hidden" name="review_id" value="<?php echo (int) $review['id']; ?>">
            <button class="store-link-btn store-link-danger" type="submit">🛡️ Als Moderation löschen</button>
          </form>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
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
if (!in_array($sort, ['neueste', 'downloads', 'name', 'bewertung'], true)) {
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
            <?php $cardRating = storeRatingSummary($storeItem); ?>
            <?php if ($cardRating['count'] > 0): ?><p class="store-rating-line"><?php echo storeStarsHtml($cardRating['avg'], $cardRating['count']); ?></p><?php endif; ?>
            <?php if (!empty($storeItem['developer_member_id'])): ?><p class="store-dev-line">von <a href="entwickler.php?id=<?php echo (int) $storeItem['developer_member_id']; ?>"><?php echo e((string) ($storeItem['developer_name'] !== '' && $storeItem['developer_name'] !== null ? $storeItem['developer_name'] : $storeItem['developer_username'])); ?></a></p><?php endif; ?>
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
          <option value="bewertung"<?php echo $sort === 'bewertung' ? ' selected' : ''; ?>>Beste Bewertung</option>
          <option value="name"<?php echo $sort === 'name' ? ' selected' : ''; ?>>Name A–Z</option>
        </select>
        <noscript><button class="store-get" type="submit">OK</button></noscript>
      </form>
    </div>
    <?php if (is_array($storeFlash)): ?><p class="alert<?php echo ($storeFlash[0] ?? '') === 'error' ? ' alert-error' : ''; ?>"><?php echo e((string) ($storeFlash[1] ?? '')); ?></p><?php endif; ?>
    <?php if ($loggedIn): ?><p class="store-upload-row"><a class="store-chip" href="apk-hochladen.php">⬆️ Eigene APK hochladen</a> <a class="store-chip" href="meine-downloads.php">⬇️ Meine Downloads</a> <span class="store-app-meta">eigene APK wird nach Freigabe durch die Moderation hier gezeigt</span></p><?php endif; ?>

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
            <?php $featRating = storeRatingSummary($storeItem); ?>
            <?php if ($featRating['count'] > 0): ?><p class="store-rating-line"><?php echo storeStarsHtml($featRating['avg'], $featRating['count']); ?></p><?php endif; ?>
            <?php if (!empty($storeItem['developer_member_id'])): ?><p class="store-dev-line">von <a href="entwickler.php?id=<?php echo (int) $storeItem['developer_member_id']; ?>"><?php echo e((string) ($storeItem['developer_name'] !== '' && $storeItem['developer_name'] !== null ? $storeItem['developer_name'] : $storeItem['developer_username'])); ?></a></p><?php endif; ?>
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
