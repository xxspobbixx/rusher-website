<?php
// v8.8.0: Punkte-Shop (Variable $shopItemsAll, weil header.php $items fürs Menü überschreibt)
// Punkte-Shop wie Discords Profil-Shop — Tabs (Start,
// Avatar-Dekorationen, Profil-Effekte, Namensschilder, Bundles,
// Saison/Limitiert), Featured-Carousel mit Countdown, Kollektions-
// Reihen (Weihnachten/Galaxie/Neon/Natur/Gaming), Live-Vorschau mit
// Anprobieren, Wunschliste. Alte ?kat=-Links (Rahmen/Titel/Booster/
// Effekte/Bundles/Profil) funktionieren weiter. Nur für Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/pets.php'; // v10.3.9 Tamagotchi (inkl. Gamification)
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
$pageCss = ['assets/css/shop.css', 'assets/css/profile-shop.css', 'assets/css/wishlist.css', 'assets/css/pets.css'];
$bodyClass = 'shop-page';
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'wunschliste') {
        // v8.8.0 Wunschliste: AJAX (JSON) oder normales POST.
        $res = shopWishlistToggle((int) $me['id'], (int) ($_POST['item_id'] ?? 0));
        if ((string) ($_POST['ajax'] ?? '') === '1') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($res['ok']) {
            $msg = (string) $res['msg'];
        } else {
            $error = (string) $res['error'];
        }
    } elseif ($action === 'kaufen' || $action === 'verschenken') {
        if (!memberCan($me, 'shop_kaufen')) {
            $error = memberCanError($me, 'shop_kaufen');
        } else {
            $gift = $action === 'verschenken' ? trim((string) ($_POST['geschenk_an'] ?? '')) : null;
            if ($action === 'verschenken' && $gift === '') {
                $error = 'Bitte ein Mitglied für das Geschenk auswählen.';
            } else {
                $res = shopPurchase((int) $me['id'], (int) ($_POST['item_id'] ?? 0), $gift, (string)($_POST['voucher_code'] ?? ''));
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

$shopItemsAll = shopItemsWithCounts();
$categories = shopCategories();
$tabs = shopTabs();
$collections = shopCollections();
// v8.8.0: Tab-Navigation; ?kat= (alt) bleibt als Kategorie-Filter.
$tab = (string) ($_GET['tab'] ?? '');
$kat = (string) ($_GET['kat'] ?? '');
$legacyKat = $kat !== '' && isset($categories[$kat]) && $kat !== 'alle';
if (!isset($tabs[$tab])) {
    $tab = $legacyKat && $kat === 'bundles' ? 'bundles' : 'start';
}
if (!$legacyKat) {
    $kat = 'alle';
}
$q = trim((string) ($_GET['q'] ?? ''));
$sort = (string) ($_GET['sort'] ?? 'beliebt');
if (!in_array($sort, ['beliebt', 'preis_auf', 'preis_ab', 'neu', 'name'], true)) {
    $sort = 'beliebt';
}
$baseItems = $legacyKat
    ? array_values(array_filter($shopItemsAll, static fn(array $it): bool => shopCategoryOf($it) === $kat))
    : shopTabItems($shopItemsAll, $tab);
$filtered = array_values(array_filter($baseItems, static function (array $it) use ($q): bool {
    return $q === '' || mb_stripos((string) $it['name'] . ' ' . (string) $it['description'] . ' ' . (string) ($it['collection'] ?? ''), $q) !== false;
}));
usort($filtered, static function (array $a, array $b) use ($sort): int {
    return match ($sort) {
        'preis_auf' => [(int) $a['price'], (int) $a['id']] <=> [(int) $b['price'], (int) $b['id']],
        'preis_ab' => [(int) $b['price'], (int) $a['id']] <=> [(int) $a['price'], (int) $b['id']],
        'neu' => [(string) ($b['created_at'] ?? ''), (int) $b['id']] <=> [(string) ($a['created_at'] ?? ''), (int) $a['id']],
        'name' => [(string) $a['name']] <=> [(string) $b['name']],
        default => [(int) ($b['buy_count'] ?? 0), (int) $a['price']] <=> [(int) ($a['buy_count'] ?? 0), (int) $b['price']],
    };
});
$catCounts = ['alle' => count($shopItemsAll)];
foreach ($shopItemsAll as $it) {
    $c = shopCategoryOf($it);
    $catCounts[$c] = ($catCounts[$c] ?? 0) + 1;
}
$tabCounts = [];
foreach (array_keys($tabs) as $tk) {
    $tabCounts[$tk] = count(shopTabItems($shopItemsAll, $tk));
}
$inventory = v70Inventory((int) $me['id']);
$owned = [];
foreach ($inventory as $inv) {
    $owned[(int) $inv['shop_item_id']] = (int) $inv['is_active'];
}
$wishlist = shopWishlistIds((int) $me['id']);
$wishlistItems = shopWishlistItems((int) $me['id']);
$points = (int) ($me['points'] ?? 0);
$progress = levelProgress($points);
$level = (int) $progress['level'];
$boosterUntil = v70BoosterUntil((int) $me['id']);
$freezerCount = (int) ($me['streak_freezer'] ?? 0);
$daily = shopDailyReward((int) $me['id']);
$dailyClaimed = shopDailyClaimed((int) $me['id']);
$popular = shopPopularItems($shopItemsAll);
$newItems = shopNewItems($shopItemsAll);
$featured = shopFeaturedItems($shopItemsAll);
$isChristmas = function_exists('activeThemeSlug') && activeThemeSlug() === 'weihnachten';
$christmasItems = $isChristmas ? shopChristmasItems($shopItemsAll) : [];
$giftCandidates = shopGiftCandidates((int) $me['id']);
$showSections = $tab === 'start' && !$legacyKat && $q === '';
$initial = mb_strtoupper(mb_substr((string) ($me['display_name'] ?? $me['username'] ?? 'R'), 0, 1));
$myDisplay = v70ShopDisplay((int) $me['id']);
$myName = (string) ($me['display_name'] ?? $me['username'] ?? 'Dein Name');

/** Vorschau-Visual je Item-Typ (CSS statt Bilddateien). */
function shopPreviewHtml(array $it, string $initial): string
{
    $type = (string) $it['type'];
    $value = (string) $it['value'];
    $icon = trim((string) ($it['icon'] ?? ''));
    $safeColor = preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : '';
    $cls = preg_replace('/[^a-z0-9\-]/', '', $value);
    switch ($type) {
        case 'avatar_decoration':
            return '<span class="shop-prev-deco"><span class="shop-prev-avatar">' . e($initial) . '</span><span class="avatar-decoration avatar-decoration-' . e($cls) . '" aria-hidden="true"></span></span>';
        case 'profile_overlay':
            return '<span class="shop-prev-profile profile-overlay-' . e($cls) . '"><span class="shop-prev-avatar">' . e($initial) . '</span><span class="shop-prev-name">Dein Name</span></span>';
        case 'nameplate':
            return '<span class="nameplate nameplate-' . e($cls) . ' shop-prev-nameplate">Dein Name</span>';
        case 'frame':
            return '<span class="shop-prev-avatar frame-' . e($cls) . '">' . e($initial) . '</span>';
        case 'name_color':
            if ($value === 'rainbow') {
                return '<span class="shop-prev-name shop-rainbow">Dein Name</span>';
            }
            return '<span class="shop-prev-name" style="color:' . e($safeColor !== '' ? $safeColor : '#7C3AED') . '">Dein Name</span>';
        case 'animated_color':
            return '<span class="shop-prev-name shop-anim-' . e($cls) . '">Dein Name</span>';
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
            return '<span class="shop-prev-profile ' . e($type === 'profile_bg' ? 'profile-bg-' : 'profile-theme-') . e($cls) . '"><span class="shop-prev-avatar">' . e($initial) . '</span><span class="shop-prev-name">Dein Name</span></span>';
        case 'banner_effect':
        case 'profile_effect':
            return '<span class="shop-prev-profile ' . e($type === 'banner_effect' ? 'banner-effect-' : 'profile-effect-') . e($cls) . '"><span class="shop-prev-avatar">' . e($initial) . '</span></span>';
        case 'anim_frame':
            return '<span class="shop-prev-avatar anim-frame-' . e($cls) . '">' . e($initial) . '</span>';
        case 'name_effect':
            return '<span class="shop-prev-name name-effect-' . e($cls) . '">Dein Name</span>';
        case 'chat_bubble':
            return '<span class="shop-prev-chat chat-bubble-' . e($cls) . '">Hallo! 👋</span>';
        case 'wall_frame':
            return '<span class="shop-prev-wallpost wall-frame-' . e($cls) . '"><strong>Dein Name</strong><br>Dein Wall-Beitrag ✨</span>';
        case 'badge_slot':
            return '<span class="shop-prev-icon">🏅+' . (int) $value . '</span>';
        case 'bundle':
            $petSlug = petSlugForEmoji($icon);
            if ($petSlug !== '') { return '<span class="shop-prev-icon">' . petAnimHtml($icon, $petSlug, 'lg') . '</span>'; }
            return '<span class="shop-prev-icon">' . e($icon !== '' ? $icon : '🎁') . '</span>';
        default:
            $fallback = ['booster' => '🚀', 'freezer' => '🧊', 'badge' => '🏅', 'emoji_pack' => '😀'][$type] ?? '✨';
            $petSlug = petSlugForEmoji($icon);
            if ($petSlug !== '') { return '<span class="shop-prev-icon">' . petAnimHtml($icon, $petSlug, 'lg') . '</span>'; }
            return '<span class="shop-prev-icon">' . e($icon !== '' ? $icon : $fallback) . '</span>';
    }
}

/** Anprobieren-Attribute für die Live-Vorschau (v8.8.0). */
function shopTryAttrs(array $it, array $allItems): string
{
    $parts = ['data-try-name="' . e((string) $it['name']) . '"'];
    $apply = static function (array $x) use (&$parts): void {
        $v = preg_replace('/[^a-z0-9\-]/', '', (string) $x['value']);
        $attr = match ((string) $x['type']) {
            'avatar_decoration' => 'data-try-deco="' . e($v) . '"',
            'profile_overlay' => 'data-try-overlay="' . e($v) . '"',
            'nameplate' => 'data-try-nameplate="' . e($v) . '"',
            'anim_frame' => 'data-try-avatar-class="anim-frame-' . e($v) . '"',
            'frame' => 'data-try-avatar-class="frame-' . e($v) . '"',
            'name_effect' => 'data-try-name-class="name-effect-' . e($v) . '"',
            'profile_bg' => 'data-try-card-class="profile-bg-' . e($v) . '"',
            'profile_theme' => 'data-try-card-class="profile-theme-' . e($v) . '"',
            'profile_effect' => 'data-try-card-class="profile-effect-' . e($v) . '"',
            default => '',
        };
        if ($attr !== '') {
            $parts[] = $attr;
        }
    };
    if ((string) $it['type'] === 'bundle') {
        foreach (shopBundleContents($it, $allItems) as $c) {
            $apply($c);
        }
    } else {
        $apply($it);
    }
    return implode(' ', $parts);
}

/** Eine Item-Karte rendern. */
function shopCardHtml(array $it, array $owned, int $points, string $initial, array $allItems, array $wishlist = []): void
{
    static $cardSeq = 0;
    $cardSeq++;
    $uid = (int) $it['id'] . '-' . $cardSeq;
    $rarity = shopRarityOf($it);
    $rarityMeta = shopRarities()[$rarity];
    $isOwned = isset($owned[(int) $it['id']]);
    $isActive = ($owned[(int) $it['id']] ?? 0) === 1;
    $consumable = in_array((string) $it['type'], ['freezer', 'booster'], true);
    $sale = shopSalePrice($it); $price = (int)$sale['new']; $stockLeft = shopItemStockLeft($it);
    $expired = !shopItemAvailable($it);
    $limitedUntil = trim((string) ($it['limited_until'] ?? ''));
    $collection = (string) ($it['collection'] ?? '');
    $contents = (string) $it['type'] === 'bundle' ? shopBundleContents($it, $allItems) : [];
    $savings = shopBundleSavings($it, $allItems);
    $wished = isset($wishlist[(int) $it['id']]);
    ?>
    <article class="shop-card rarity-<?php echo e($rarity); ?>">
      <div class="shop-card-preview"><?php echo shopPreviewHtml($it, $initial); ?>
        <?php $cardPetSlug = petSlugForEmoji(trim((string) ($it['icon'] ?? ''))); if ($cardPetSlug !== ''): ?><span class="shop-card-pet"><?php echo petAnimHtml(trim((string) $it['icon']), $cardPetSlug, 'md'); ?></span><?php endif; ?>
        <?php if($sale['percent']>0):?><span class="shop-sale-badge">SALE -<?=$sale['percent']?>%</span><?php endif;?>
        <?php if(!empty($it['animated'])):?><span class="shop-animated-badge">✨ Animiert</span><?php endif;?>
        <span class="shop-rarity" style="--rarity:<?php echo e($rarityMeta['color']); ?>"><?php echo e($rarityMeta['label']); ?></span>
        <?php if ((int) ($it['buy_count'] ?? 0) > 0): ?><span class="shop-buycount"><?php echo (int) $it['buy_count']; ?>× gekauft</span><?php endif; ?>
        <form method="post" action="shop.php" class="shop-wish-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="wunschliste">
          <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
          <button class="shop-wish-btn" type="submit" data-wish-btn="<?php echo (int) $it['id']; ?>" aria-pressed="<?php echo $wished ? 'true' : 'false'; ?>" title="<?php echo $wished ? 'Von der Wunschliste entfernen' : 'Auf die Wunschliste'; ?>" aria-label="Wunschliste: <?php echo e((string) $it['name']); ?>"><?php echo $wished ? '❤️' : '🤍'; ?></button>
        </form>
      </div>
      <h3><?php echo e((string) $it['name']); ?></h3>
      <?php if ($collection !== '' && isset(shopCollections()[$collection])): ?><p class="shop-collection-label"><?php echo e(shopCollections()[$collection]['icon'] . ' Kollektion ' . shopCollections()[$collection]['label']); ?></p><?php endif; ?>
      <p class="muted small shop-desc"><?php echo e((string) $it['description']); ?><?php echo !empty($it['season']) ? ' · Saison: ' . e((string) $it['season']) : ''; ?></p>
      <?php if($stockLeft!==null):?><p class="shop-stock<?=$stockLeft===0?' shop-stock-out':''?>"><?=$stockLeft===0?'Ausverkauft':'Nur noch '.$stockLeft.' Stück verfügbar'?></p><?php endif;?>
      <?php if ($expired): ?>
        <p><span class="shop-expired">⏳ Limitiert — <?=$stockLeft===0?'ausverkauft':'abgelaufen'?><?php echo $isOwned ? ' (deins bleibt nutzbar)' : ''; ?></span></p>
      <?php elseif ($limitedUntil !== ''): ?>
        <p><span class="shop-countdown" data-countdown-to="<?php echo e($limitedUntil); ?>">⏳ Limitiert bis <?php echo e(formatDate($limitedUntil)); ?></span></p>
      <?php endif; ?>
      <?php if ($contents !== []): ?>
        <p class="shop-bundle-contents">Enthält: <?php echo e(implode(' + ', array_map(static fn(array $c): string => (string) $c['name'], $contents))); ?><?php if ($savings > 0): ?><br><strong>Du sparst <?php echo number_format($savings, 0, ',', '.'); ?> Punkte</strong> gegenüber dem Einzelkauf.<?php endif; ?></p>
      <?php endif; ?>
      <p class="shop-price">🪙 <?php if($sale['percent']>0):?><span class="shop-old-price"><?=number_format($sale['old'],0,',','.')?></span> <span class="shop-sale-price"><?=number_format($price,0,',','.')?> Punkte</span><?php else:?><?=number_format($price,0,',','.')?> Punkte<?php endif;?>
        <?php if ($isActive): ?><span class="badge-repost">AKTIV</span><?php elseif ($isOwned && !$consumable): ?><span class="badge-repost">GEKAUFT</span><?php endif; ?>
      </p>
      <div class="shop-card-actions">
        <button class="btn btn-small btn-ghost shop-try-btn" type="button" data-tryon <?php echo shopTryAttrs($it, $allItems); ?>>👀 Anprobieren</button>
        <form method="post" action="shop.php" class="shop-wish-form shop-wish-form-wide">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="wunschliste">
          <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
          <button class="btn btn-small btn-ghost shop-wish-wide-btn" type="submit" data-wish-btn="<?php echo (int) $it['id']; ?>" data-wish-wide="1" aria-pressed="<?php echo $wished ? 'true' : 'false'; ?>" title="<?php echo $wished ? 'Von der Wunschliste entfernen' : 'Auf die Wunschliste'; ?>"><span data-wish-heart><?php echo $wished ? '❤️' : '🤍'; ?></span> <span data-wish-label><?php echo $wished ? 'Auf deiner Wunschliste' : 'Auf die Wunschliste'; ?></span></button>
        </form>
      </div>
      <?php if ((!$isOwned || $consumable) && !$expired): ?>
        <div class="shop-card-actions">
          <form method="post" action="shop.php" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="kaufen">
            <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
            <input class="shop-voucher-input" type="text" name="voucher_code" maxlength="40" placeholder="Gutschein-Code (optional)" autocomplete="off">
            <button class="btn btn-small" type="submit"<?php echo $points < $price ? ' disabled title="Nicht genug Punkte"' : ''; ?>>Kaufen</button>
          </form>
          <button class="btn btn-small btn-ghost" type="button" data-gift-toggle="<?php echo e($uid); ?>" aria-expanded="false">🎁 Verschenken</button>
        </div>
        <form method="post" action="shop.php" class="shop-gift-form" id="gift-<?php echo e($uid); ?>" hidden>
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="verschenken">
          <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
          <label>Gutschein-Code (optional)<input type="text" name="voucher_code" maxlength="40" placeholder="z. B. WILLKOMMEN10" autocomplete="off"></label>
          <label>An Mitglied (Benutzername suchen)
            <input type="text" name="geschenk_an" list="shop-gift-members" maxlength="30" placeholder="Benutzername" autocomplete="off" required>
          </label>
          <button class="btn btn-small" type="submit"<?php echo $points < $price ? ' disabled title="Nicht genug Punkte"' : ''; ?>>Geschenk senden</button>
        </form>
      <?php elseif ($expired && !$isOwned): ?>
        <p class="muted small">Dieses limitierte Item ist abgelaufen und nicht mehr kaufbar.</p>
      <?php else: ?>
        <p class="muted small">Schon gekauft — im <a href="inventar.php">Inventar</a> anlegen.</p>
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

    <?php $activeOffers=shopActiveOffers(); if($activeOffers):?><div class="shop-offer-banner">🔥 Sonderangebote: <?=e(implode(' · ',array_map(fn($o)=>($o['label']?:'Sale').' -'.(int)$o['percent'].'%',array_slice($activeOffers,0,3))))?> — Sale-Preise stehen direkt an den Items. Gutschein-Code beim Kauf eingeben.</div><?php endif;?>
    <div class="shop-layout">
      <div class="shop-main">
        <nav class="shop-tabs" aria-label="Shop-Bereiche">
          <?php foreach ($tabs as $key => $t): ?>
            <a class="shop-tab<?php echo $tab === $key && !$legacyKat ? ' active' : ''; ?>" href="shop.php?tab=<?php echo e($key); ?>"><?php echo e($t['icon'] . ' ' . $t['label']); ?> <span class="shop-tab-count"><?php echo (int) ($tabCounts[$key] ?? 0); ?></span></a>
          <?php endforeach; ?>
        </nav>
        <nav class="shop-legacy-chips" aria-label="Weitere Kategorien">
          <?php foreach ($categories as $key => $cat): if ($key === 'alle' || $key === 'bundles') continue; ?>
            <a class="shop-tab<?php echo $legacyKat && $kat === $key ? ' active' : ''; ?>" href="shop.php?kat=<?php echo e($key); ?>"><?php echo e($cat['icon'] . ' ' . $cat['label']); ?> <span class="shop-tab-count"><?php echo (int) ($catCounts[$key] ?? 0); ?></span></a>
          <?php endforeach; ?>
        </nav>
        <form method="get" action="shop.php" class="shop-search">
          <?php if ($legacyKat): ?><input type="hidden" name="kat" value="<?php echo e($kat); ?>"><?php else: ?><input type="hidden" name="tab" value="<?php echo e($tab); ?>"><?php endif; ?>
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

        <?php if ($showSections && $featured !== []): ?>
          <div class="shop-featured">
            <div class="shop-featured-head">
              <h2>⭐ Featured &amp; Limitiert</h2>
              <span class="shop-carousel-btns">
                <button class="btn btn-small btn-ghost" type="button" data-carousel-prev aria-label="Zurück">‹</button>
                <button class="btn btn-small btn-ghost" type="button" data-carousel-next aria-label="Weiter">›</button>
              </span>
            </div>
            <div class="shop-row" data-carousel><?php foreach ($featured as $it) shopCardHtml($it, $owned, $points, $initial, $shopItemsAll, $wishlist); ?></div>
          </div>
        <?php endif; ?>

        <?php if ($showSections): ?>
          <?php foreach ($collections as $ck => $cm): $colItems = shopCollectionItems($shopItemsAll, $ck); if ($colItems === []) continue; ?>
            <h2><?php echo e($cm['icon'] . ' Kollektion ' . $cm['label']); ?></h2>
            <div class="shop-row"><?php foreach ($colItems as $it) shopCardHtml($it, $owned, $points, $initial, $shopItemsAll, $wishlist); ?></div>
          <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($showSections && $christmasItems !== []): ?>
          <h2>🎄 Weihnachten im Shop</h2>
          <div class="shop-grid"><?php foreach ($christmasItems as $it) shopCardHtml($it, $owned, $points, $initial, $shopItemsAll, $wishlist); ?></div>
        <?php endif; ?>

        <?php if ($showSections && $popular !== []): ?>
          <h2>🔥 Beliebte Items</h2>
          <div class="shop-grid"><?php foreach ($popular as $it) shopCardHtml($it, $owned, $points, $initial, $shopItemsAll, $wishlist); ?></div>
        <?php endif; ?>

        <?php if ($showSections && $newItems !== []): ?>
          <h2>✨ Neu im Shop</h2>
          <div class="shop-grid"><?php foreach ($newItems as $it) shopCardHtml($it, $owned, $points, $initial, $shopItemsAll, $wishlist); ?></div>
        <?php endif; ?>

        <h2><?php echo $legacyKat ? e($categories[$kat]['icon'] . ' ' . $categories[$kat]['label']) : e($tabs[$tab]['icon'] . ' ' . $tabs[$tab]['label']); ?> <span class="muted small">(<?php echo count($filtered); ?> Items)</span></h2>
        <?php if ($filtered === []): ?>
          <p class="muted">Keine Items gefunden — versuch einen anderen Bereich oder eine andere Suche.</p>
        <?php else: ?>
          <div class="shop-grid"><?php foreach ($filtered as $it) shopCardHtml($it, $owned, $points, $initial, $shopItemsAll, $wishlist); ?></div>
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
        <p><a href="inventar.php">Inventar →</a> · <a href="punkte.php">Punkte &amp; Level →</a> · <a href="badges.php">Badges →</a> · <a href="pets.php">Haustiere →</a></p>
      </div>

      <aside class="shop-side">
        <div class="card shop-side-card shop-preview-card" id="shopPreview">
          <h3>👀 Live-Vorschau
            <button class="btn btn-small btn-ghost shop-preview-toggle" type="button" data-preview-toggle aria-expanded="true">Einklappen</button>
          </h3>
          <div class="shop-preview-body" data-preview-body>
            <div class="shop-preview-mock<?php echo $myDisplay['profile_overlay'] !== '' ? ' profile-overlay-' . e($myDisplay['profile_overlay']) : ''; ?><?php echo $myDisplay['profile_effect'] !== '' ? ' profile-effect-' . e($myDisplay['profile_effect']) : ''; ?>" data-preview-card data-own-overlay="<?php echo e($myDisplay['profile_overlay']); ?>" data-own-card-class="<?php echo e(trim(($myDisplay['profile_effect'] !== '' ? 'profile-effect-' . $myDisplay['profile_effect'] : ''))); ?>">
              <span class="shop-preview-badge" data-preview-badge hidden>👀 Vorschau — noch nicht gekauft</span>
              <span class="avatar-deco-wrap">
                <span class="shop-prev-avatar" data-preview-avatar data-own-avatar-class="<?php echo e($myDisplay['anim_frame'] !== '' ? 'anim-frame-' . $myDisplay['anim_frame'] : ''); ?>"><?php echo e($initial); ?></span>
                <span class="avatar-decoration<?php echo $myDisplay['avatar_decoration'] !== '' ? ' avatar-decoration-' . e($myDisplay['avatar_decoration']) : ''; ?>" data-preview-deco data-own-deco="<?php echo e($myDisplay['avatar_decoration']); ?>" aria-hidden="true"></span>
              </span>
              <p class="shop-preview-name"><span class="<?php echo $myDisplay['nameplate'] !== '' ? 'nameplate nameplate-' . e($myDisplay['nameplate']) : ''; ?>" data-preview-nameplate data-own-nameplate="<?php echo e($myDisplay['nameplate']); ?>"><span data-preview-name data-own-name-class="<?php echo e($myDisplay['name_effect'] !== '' ? 'name-effect-' . $myDisplay['name_effect'] : ''); ?>"><?php echo e($myName); ?></span></span></p>
              <p class="muted small">@<?php echo e((string) $me['username']); ?> · Level <?php echo $level; ?></p>
              <p class="shop-preview-label muted small" data-preview-label>So sieht dein Profil aktuell aus. Tippe bei einem Item auf „Anprobieren“.</p>
              <button class="btn btn-small btn-ghost" type="button" data-preview-reset hidden>Vorschau zurücksetzen</button>
            </div>
          </div>
        </div>
        <?php $shopPet = null; foreach (petCareMyPets((int) $me['id']) as $sp1039) { if ((int) $sp1039['is_active'] === 1) { $shopPet = $sp1039; } } ?>
        <div class="card shop-side-card shop-pet-card">
          <h3>🐾 Dein Haustier</h3>
          <?php if ($shopPet !== null): ?>
            <p><?php echo petCareAnimHtml($shopPet, 'lg'); ?> <strong><?php echo e($shopPet['display_name']); ?></strong> Lv.<?php echo (int) $shopPet['level']; ?> <span class="muted small">(+<?php echo (int) $shopPet['bonus_percent']; ?>% Punkte-Bonus)</span></p>
            <p class="muted small"><?php echo e($shopPet['mood'][2] . ' ' . $shopPet['mood'][1]); ?> · 🍗 <?php echo (int) $shopPet['hunger']; ?> · 😊 <?php echo (int) $shopPet['happiness']; ?> · ⚡ <?php echo (int) $shopPet['energy']; ?></p>
          <?php else: ?>
            <p><?php echo petAnimHtml('🐶', 'hund', 'lg'); ?> <?php echo petAnimHtml('🐱', 'katze', 'lg'); ?> <?php echo petAnimHtml('🐰', 'hase', 'lg'); ?></p>
            <p class="muted small">Noch kein Haustier — der Hund ist gratis.</p>
          <?php endif; ?>
          <p><a class="btn btn-small" href="pets.php">Haustiere ansehen →</a></p>
        </div>
        <div class="card shop-side-card">
          <h3>❤️ Deine Wunschliste (<?php echo count($wishlistItems); ?>)</h3>
          <?php if ($wishlistItems === []): ?><p class="muted small">Noch leer — tippe bei einem Item auf „🤍 Auf die Wunschliste“, dann erscheint es hier und in deinem Profil.</p>
          <?php else: ?><ul class="shop-earn"><?php foreach (array_slice($wishlistItems,0,6) as $wit): ?><li><?php echo e(shopWishlistPriorities()[(int)($wit['wish_priority']??2)]); ?> <?php echo e((string) $wit['name']); ?> — 🪙 <?php echo number_format((int) $wit['wish_price'], 0, ',', '.'); ?><?php if (shopItemExpired($wit)): ?> <span class="shop-expired">abgelaufen</span><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?>
          <p><a class="btn btn-small" href="wunschliste.php">Wunschliste öffnen →</a></p>
        </div>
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
<div class="shop-wish-toast" data-wish-toast role="status" aria-live="polite" hidden></div>
<datalist id="shop-gift-members">
  <?php foreach ($giftCandidates as $cand): ?>
    <option value="<?php echo e((string) $cand['username']); ?>" label="<?php echo e((string) $cand['display_name']); ?>"></option>
  <?php endforeach; ?>
</datalist>
<script src="<?php echo e(asset('assets/js/shop.js')); ?>" defer></script>
<script src="<?php echo e(asset('assets/js/pets.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
