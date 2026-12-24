<?php
// v8.6.0: Punkte-Shop-Redesign — Guthaben + Level/XP oben, Filter
// (Alle/Rahmen/Titel/Booster/Effekte/Bundles), Suche/Sortierung,
// Item-Karten mit Vorschau + Seltenheit, Kaufen + Verschenken,
// Beliebte/Neue Items, Tages-Gratis, aktive Booster, Weihnachts-
// Sektion bei aktivem Weihnachts-Theme. Nur für Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/shop.php';
require_once __DIR__ . '/includes/points.php';
requireMemberLogin('Bitte einloggen, um den Punkte-Shop zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Punkte-Shop';
$active = 'members';
$pageCss = ['assets/css/shop.css', 'assets/css/profile-shop.css']; // v8.7.0 Profil-Vorschau
$bodyClass = 'shop-page';
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'kaufen' || $action === 'verschenken') {
        if (!memberCan($me, 'shop_kaufen')) {
            $error = memberCanError($me, 'shop_kaufen');
        } else {
            $gift = $action === 'verschenken' ? trim((string) ($_POST['geschenk_an'] ?? '')) : null;
            if ($action === 'verschenken' && $gift === '') {
                $error = 'Bitte ein Mitglied für das Geschenk auswählen.';
            } else {
                $res = shopPurchase((int) $me['id'], (int) ($_POST['item_id'] ?? 0), $gift);
                if ($res['ok']) {
                    $msg = $res['msg'];
                    $me = currentMember() ?? $me;
                } else {
                    $error = $res['error'];
                }
            }
        }
    } elseif ($action === 'tages_gratis') {
        $res = shopClaimDaily((int) $me['id']);
        if ($res['ok']) {
            $msg = $res['msg'];
            $me = currentMember() ?? $me;
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'aktivieren') {
        $res = v70InventoryToggle((int) $me['id'], (int) ($_POST['inventar_id'] ?? 0));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    }
}

$items = shopItemsWithCounts();
$categories = shopCategories();
$kat = (string) ($_GET['kat'] ?? 'alle');
if (!isset($categories[$kat])) {
    $kat = 'alle';
}
$q = trim((string) ($_GET['q'] ?? ''));
$sort = (string) ($_GET['sort'] ?? 'beliebt');
if (!in_array($sort, ['beliebt', 'preis_auf', 'preis_ab', 'neu', 'name'], true)) {
    $sort = 'beliebt';
}
$filtered = array_values(array_filter($items, static function (array $it) use ($kat, $q): bool {
    if ($kat !== 'alle' && shopCategoryOf($it) !== $kat) {
        return false;
    }
    if ($q !== '' && mb_stripos((string) $it['name'] . ' ' . (string) $it['description'], $q) === false) {
        return false;
    }
    return true;
}));
usort($filtered, static function (array $a, array $b) use ($sort): int {
    return match ($sort) {
        'preis_auf' => [(int) $a['price'], (int) $a['id']] <=> [(int) $b['price'], (int) $b['id']],
        'preis_ab' => [(int) $b['price'], (int) $a['id']] <=> [(int) $a['price'], (int) $b['id']],
        'neu' => [(string) ($b['created_at'] ?? ''), (int) $b['id']] <=> [(string) ($a['created_at'] ?? ''), (int) $b['id']],
        'name' => [(string) $a['name']] <=> [(string) $b['name']],
        default => [(int) ($b['buy_count'] ?? 0), (int) $a['price']] <=> [(int) ($a['buy_count'] ?? 0), (int) $b['price']],
    };
});
$catCounts = ['alle' => count($items)];
foreach ($items as $it) {
    $c = shopCategoryOf($it);
    $catCounts[$c] = ($catCounts[$c] ?? 0) + 1;
}
$inventory = v70Inventory((int) $me['id']);
$owned = [];
foreach ($inventory as $inv) {
    $owned[(int) $inv['shop_item_id']] = (int) $inv['is_active'];
}
$points = (int) ($me['points'] ?? 0);
$progress = levelProgress($points);
$level = (int) $progress['level'];
$boosterUntil = v70BoosterUntil((int) $me['id']);
$freezerCount = (int) ($me['streak_freezer'] ?? 0);
$daily = shopDailyReward((int) $me['id']);
$dailyClaimed = shopDailyClaimed((int) $me['id']);
$popular = shopPopularItems($items);
$newItems = shopNewItems($items);
$isChristmas = function_exists('activeThemeSlug') && activeThemeSlug() === 'weihnachten';
$christmasItems = $isChristmas ? shopChristmasItems($items) : [];
$giftCandidates = shopGiftCandidates((int) $me['id']);
$showSections = $kat === 'alle' && $q === '';
$initial = mb_strtoupper(mb_substr((string) ($me['display_name'] ?? $me['username'] ?? 'R'), 0, 1));

/** Vorschau-Visual je Item-Typ (CSS statt Bilddateien). */
function shopPreviewHtml(array $it, string $initial): string
{
    $type = (string) $it['type'];
    $value = (string) $it['value'];
    $icon = trim((string) ($it['icon'] ?? ''));
    $safeColor = preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : '';
    switch ($type) {
        case 'frame':
            $cls = preg_replace('/[^a-z0-9\-]/', '', $value);
            return '<span class="shop-prev-avatar frame-' . e($cls) . '">' . e($initial) . '</span>';
        case 'name_color':
            if ($value === 'rainbow') {
                return '<span class="shop-prev-name shop-rainbow">Dein Name</span>';
            }
            return '<span class="shop-prev-name" style="color:' . e($safeColor !== '' ? $safeColor : '#7C3AED') . '">Dein Name</span>';
        case 'animated_color':
            $anim = preg_replace('/[^a-z0-9\-]/', '', $value);
            return '<span class="shop-prev-name shop-anim-' . e($anim) . '">Dein Name</span>';
        case 'title':
        case 'custom_title':
            return '<span class="shop-prev-title">' . e($type === 'custom_title' ? 'Dein Titel' : $value) . '</span>';
        case 'background':
            $bg = str_contains($value, 'gradient') ? preg_replace('/[^a-zA-Z0-9#(),.\s%\-]/', '', $value) : '';
            return '<span class="shop-prev-bg" style="background:' . e($bg !== '' ? $bg : 'linear-gradient(135deg,#7C3AED,#2563eb)') . '"><span class="shop-prev-avatar">' . e($initial) . '</span></span>';
        case 'chat_effect':
            return '<span class="shop-prev-chat" style="--chat-c:' . e($safeColor !== '' ? $safeColor : '#7C3AED') . '">Hallo! 👋</span>';
        case 'glow':
            return '<span class="shop-prev-avatar shop-prev-glow">' . e($initial) . '</span>';
        case 'profile_bg':
        case 'profile_theme':
            $cls = preg_replace('/[^a-z0-9\-]/', '', $value);
            return '<span class="shop-prev-profile ' . e($type === 'profile_bg' ? 'profile-bg-' : 'profile-theme-') . e($cls) . '"><span class="shop-prev-avatar">' . e($initial) . '</span><span class="shop-prev-name">Dein Name</span></span>';
        case 'banner_effect':
        case 'profile_effect':
            $cls = preg_replace('/[^a-z0-9\-]/', '', $value);
            return '<span class="shop-prev-profile ' . e($type === 'banner_effect' ? 'banner-effect-' : 'profile-effect-') . e($cls) . '"><span class="shop-prev-avatar">' . e($initial) . '</span></span>';
        case 'anim_frame':
            $cls = preg_replace('/[^a-z0-9\-]/', '', $value);
            return '<span class="shop-prev-avatar anim-frame-' . e($cls) . '">' . e($initial) . '</span>';
        case 'name_effect':
            $cls = preg_replace('/[^a-z0-9\-]/', '', $value);
            return '<span class="shop-prev-name name-effect-' . e($cls) . '">Dein Name</span>';
        case 'chat_bubble':
            $cls = preg_replace('/[^a-z0-9\-]/', '', $value);
            return '<span class="shop-prev-chat chat-bubble-' . e($cls) . '">Hallo! 👋</span>';
        case 'wall_frame':
            $cls = preg_replace('/[^a-z0-9\-]/', '', $value);
            return '<span class="shop-prev-wallpost wall-frame-' . e($cls) . '"><strong>Dein Name</strong><br>Dein Wall-Beitrag ✨</span>';
        case 'badge_slot':
            return '<span class="shop-prev-icon">🏅+' . (int) $value . '</span>';
        case 'bundle':
            return '<span class="shop-prev-icon">🎁</span>';
        default:
            $fallback = ['booster' => '🚀', 'freezer' => '🧊', 'badge' => '🏅', 'emoji_pack' => '😀'][$type] ?? '✨';
            return '<span class="shop-prev-icon">' . e($icon !== '' ? $icon : $fallback) . '</span>';
    }
}

/** Eine Item-Karte rendern. */
function shopCardHtml(array $it, array $owned, int $points, string $initial, array $allItems): void
{
    $rarity = shopRarityOf($it);
    $rarityMeta = shopRarities()[$rarity];
    $isOwned = isset($owned[(int) $it['id']]);
    $isActive = ($owned[(int) $it['id']] ?? 0) === 1;
    $consumable = in_array((string) $it['type'], ['freezer', 'booster'], true);
    $price = (int) $it['price'];
    $contents = (string) $it['type'] === 'bundle' ? shopBundleContents($it, $allItems) : [];
    ?>
    <article class="shop-card rarity-<?php echo e($rarity); ?>">
      <div class="shop-card-preview"><?php echo shopPreviewHtml($it, $initial); ?>
        <span class="shop-rarity" style="--rarity:<?php echo e($rarityMeta['color']); ?>"><?php echo e($rarityMeta['label']); ?></span>
        <?php if ((int) ($it['buy_count'] ?? 0) > 0): ?><span class="shop-buycount"><?php echo (int) $it['buy_count']; ?>× gekauft</span><?php endif; ?>
      </div>
      <h3><?php echo e((string) $it['name']); ?></h3>
      <p class="muted small"><?php echo e((string) $it['description']); ?><?php echo !empty($it['season']) ? ' · Saison: ' . e((string) $it['season']) : ''; ?></p>
      <?php if ($contents !== []): ?>
        <p class="shop-bundle-contents">Enthält: <?php echo e(implode(' + ', array_map(static fn(array $c): string => (string) $c['name'], $contents))); ?></p>
      <?php endif; ?>
      <p class="shop-price">🪙 <?php echo number_format($price, 0, ',', '.'); ?> Punkte
        <?php if ($isActive): ?><span class="badge-repost">AKTIV</span><?php elseif ($isOwned && !$consumable): ?><span class="badge-repost">GEKAUFT</span><?php endif; ?>
      </p>
      <?php if (!$isOwned || $consumable): ?>
        <div class="shop-card-actions">
          <form method="post" action="shop.php" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="kaufen">
            <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
            <button class="btn btn-small" type="submit"<?php echo $points < $price ? ' disabled title="Nicht genug Punkte"' : ''; ?>>Kaufen</button>
          </form>
          <button class="btn btn-small btn-ghost" type="button" data-gift-toggle="<?php echo (int) $it['id']; ?>" aria-expanded="false">🎁 Verschenken</button>
        </div>
        <form method="post" action="shop.php" class="shop-gift-form" id="gift-<?php echo (int) $it['id']; ?>" hidden>
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="verschenken">
          <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
          <label>An Mitglied (Benutzername suchen)
            <input type="text" name="geschenk_an" list="shop-gift-members" maxlength="30" placeholder="Benutzername" autocomplete="off" required>
          </label>
          <button class="btn btn-small" type="submit"<?php echo $points < $price ? ' disabled title="Nicht genug Punkte"' : ''; ?>>Geschenk senden</button>
        </form>
      <?php else: ?>
        <p class="muted small">Schon gekauft — unten im Inventar aktivieren.</p>
      <?php endif; ?>
    </article>
    <?php
}

include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Gamification · Nur für Mitglieder</p>
    <h1>🛍️ Punkte-Shop</h1>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <div class="shop-hero">
      <div class="shop-balance">
        <span class="shop-balance-label">Dein Guthaben</span>
        <strong class="shop-balance-value">🪙 <?php echo number_format($points, 0, ',', '.'); ?> <small>Punkte</small></strong>
        <span class="muted small">🧊 Streak-Freezer: <?php echo $freezerCount; ?><?php if ($boosterUntil !== ''): ?> · 🚀 Booster bis <?php echo e(formatDateTime($boosterUntil)); ?><?php endif; ?></span>
      </div>
      <div class="shop-level">
        <div class="shop-level-head"><strong>Level <?php echo $level; ?> · <?php echo e(levelName($level)); ?></strong>
          <span class="muted small"><?php echo $progress['next_at'] === null ? 'Max-Level erreicht 🏆' : 'noch ' . (int) $progress['points_to_next'] . ' Punkte bis Level ' . ($level + 1); ?></span></div>
        <div class="shop-xpbar" role="progressbar" aria-valuenow="<?php echo (int) $progress['percent']; ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?php echo (int) $progress['percent']; ?>%"></span></div>
        <span class="muted small"><?php echo (int) $progress['percent']; ?> % zum nächsten Level · <a href="quests.php">Tägliche Quests →</a></span>
      </div>
    </div>

    <div class="shop-layout">
      <div class="shop-main">
        <nav class="shop-tabs" aria-label="Shop-Kategorien">
          <?php foreach ($categories as $key => $cat): ?>
            <a class="shop-tab<?php echo $kat === $key ? ' active' : ''; ?>" href="shop.php?kat=<?php echo e($key); ?>"><?php echo e($cat['icon'] . ' ' . $cat['label']); ?> <span class="shop-tab-count"><?php echo (int) ($catCounts[$key] ?? 0); ?></span></a>
          <?php endforeach; ?>
        </nav>
        <form method="get" action="shop.php" class="shop-search">
          <input type="hidden" name="kat" value="<?php echo e($kat); ?>">
          <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Item suchen …" aria-label="Item suchen">
          <select name="sort" aria-label="Sortierung">
            <option value="beliebt"<?php echo $sort === 'beliebt' ? ' selected' : ''; ?>>Beliebteste</option>
            <option value="neu"<?php echo $sort === 'neu' ? ' selected' : ''; ?>>Neueste</option>
            <option value="preis_auf"<?php echo $sort === 'preis_auf' ? ' selected' : ''; ?>>Preis aufsteigend</option>
            <option value="preis_ab"<?php echo $sort === 'preis_ab' ? ' selected' : ''; ?>>Preis absteigend</option>
            <option value="name"<?php echo $sort === 'name' ? ' selected' : ''; ?>>Name A–Z</option>
          </select>
          <button class="btn btn-small" type="submit">Suchen</button>
        </form>

        <?php if ($showSections && $christmasItems !== []): ?>
          <h2>🎄 Weihnachten im Shop</h2>
          <div class="shop-grid"><?php foreach ($christmasItems as $it) shopCardHtml($it, $owned, $points, $initial, $items); ?></div>
        <?php endif; ?>

        <?php if ($showSections && $popular !== []): ?>
          <h2>🔥 Beliebte Items</h2>
          <div class="shop-grid"><?php foreach ($popular as $it) shopCardHtml($it, $owned, $points, $initial, $items); ?></div>
        <?php endif; ?>

        <?php if ($showSections && $newItems !== []): ?>
          <h2>✨ Neu im Shop</h2>
          <div class="shop-grid"><?php foreach ($newItems as $it) shopCardHtml($it, $owned, $points, $initial, $items); ?></div>
        <?php endif; ?>

        <h2><?php echo e($categories[$kat]['icon'] . ' ' . $categories[$kat]['label']); ?> <span class="muted small">(<?php echo count($filtered); ?> Items)</span></h2>
        <?php if ($filtered === []): ?>
          <p class="muted">Keine Items gefunden — versuch eine andere Kategorie oder Suche.</p>
        <?php else: ?>
          <div class="shop-grid"><?php foreach ($filtered as $it) shopCardHtml($it, $owned, $points, $initial, $items); ?></div>
        <?php endif; ?>

        <h2>🎒 Dein Inventar</h2>
        <?php if ($inventory === []): ?>
          <p class="muted">Noch nichts gekauft — die günstigsten Artikel gibt es schon ab 25 Punkten!</p>
        <?php else: ?>
          <ul class="shop-inventory">
            <?php foreach ($inventory as $inv): ?>
              <li>
                <strong><?php echo e((string) $inv['name']); ?></strong>
                <span class="muted small"><?php echo (int) $inv['price']; ?> Punkte<?php if (!empty($inv['gifted_by'])): ?> · 🎁 Geschenk<?php endif; ?></span>
                <?php if ((int) $inv['is_active'] === 1): ?><span class="badge-repost">AKTIV</span><?php endif; ?>
                <?php if (!in_array((string) $inv['type'], ['freezer', 'booster', 'badge', 'bundle'], true)): ?>
                <form method="post" action="shop.php" class="inline-form">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="aktivieren">
                  <input type="hidden" name="inventar_id" value="<?php echo (int) $inv['id']; ?>">
                  <button class="btn btn-small btn-ghost" type="submit"><?php echo (int) $inv['is_active'] === 1 ? 'Deaktivieren' : 'Aktivieren'; ?></button>
                </form>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <p><a href="punkte.php">Punkte &amp; Level →</a> · <a href="badges.php">Badges →</a> · <a href="pets.php">Haustiere →</a></p>
      </div>

      <aside class="shop-side">
        <div class="card shop-side-card shop-daily">
          <h3>🎁 Tägliches Gratis-Item</h3>
          <p class="shop-daily-reward"><?php echo e((string) $daily['icon']); ?> <strong><?php echo e((string) $daily['label']); ?></strong></p>
          <?php if ($dailyClaimed): ?>
            <p class="muted small">Heute schon abgeholt — morgen wartet die nächste Belohnung.</p>
            <button class="btn btn-small" type="button" disabled>Abgeholt ✓</button>
          <?php else: ?>
            <p class="muted small">Jeden Tag eine neue Belohnung, einmal abholen.</p>
            <form method="post" action="shop.php">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="tages_gratis">
              <button class="btn btn-small" type="submit">Gratis abholen</button>
            </form>
          <?php endif; ?>
        </div>
        <div class="card shop-side-card">
          <h3>🚀 Aktuelle Booster</h3>
          <?php if ($boosterUntil !== ''): ?>
            <p><strong>Punkte-Booster aktiv</strong><br><span class="muted small">Doppelte Punkte bis <?php echo e(formatDateTime($boosterUntil)); ?></span></p>
          <?php else: ?>
            <p class="muted small">Kein Booster aktiv — hol dir einen für 24 h doppelte Punkte.</p>
          <?php endif; ?>
          <p class="muted small">🧊 Streak-Freezer im Vorrat: <strong><?php echo $freezerCount; ?></strong></p>
        </div>
        <div class="card shop-side-card">
          <h3>🪙 So verdienst du Punkte</h3>
          <ul class="shop-earn">
            <li>Täglicher Login: <strong>+5</strong> (Streak-Bonus +20)</li>
            <li>Wall-Beitrag +5 · Kommentar +2 · Like erhalten +1</li>
            <li>Tägliche Quests &amp; Tages-Gratis hier im Shop</li>
            <li>Quiz +2 je Antwort · Glücksrad bis 250, 1×/Tag</li>
            <li>Mini-Spiele bis +10/Spiel/Tag · Empfehlung +25</li>
          </ul>
          <p><a href="quests.php">Quests ansehen →</a></p>
        </div>
      </aside>
    </div>
  </div>
</section>
<datalist id="shop-gift-members">
  <?php foreach ($giftCandidates as $cand): ?>
    <option value="<?php echo e((string) $cand['username']); ?>" label="<?php echo e((string) $cand['display_name']); ?>"></option>
  <?php endforeach; ?>
</datalist>
<script src="<?php echo e(asset('assets/js/shop.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
