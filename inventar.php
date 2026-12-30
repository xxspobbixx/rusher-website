<?php
// v8.7.0: Inventar — eigene Shop-Items an-/ablegen, Badge-Showcase
// (max. 5 + Slot-Items) wählen, Badge-Sammlung, erhaltene Geschenke
// und Kaufverlauf. Nur eigenes Inventar, nur für Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/pets.php'; // v10.3.9 Tamagotchi (inkl. Gamification)
require_once __DIR__ . '/includes/profile_v8.php';
require_once __DIR__ . '/includes/shop.php'; // v8.8.0 Wunschliste
requireMemberLogin('Bitte einloggen, um dein Inventar zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$myId = (int) $me['id'];
$pageTitle = 'Inventar';
$active = 'members';
$pageCss = ['assets/css/badges.css', 'assets/css/profile-shop.css', 'assets/css/wishlist.css', 'assets/css/pets.css'];
$bodyClass = 'inventar-page';
$msg = '';
$error = '';
v70CheckBadges($myId);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'remove') { $res=shopWishlistToggle($myId,(int)($_POST['item_id']??0)); if($res['ok']){$msg=(string)$res['msg'];}else{$error=(string)$res['error'];} }
    elseif ($action === 'priority') { $res=shopWishlistSetPriority($myId,(int)($_POST['item_id']??0),(int)($_POST['priority']??2)); if($res['ok']){$msg=(string)$res['msg'];}else{$error=(string)$res['error'];} }
    elseif ($action === 'move') { $res=shopWishlistMove($myId,(int)($_POST['item_id']??0),(string)($_POST['direction']??'down')); if($res['ok']){$msg=(string)$res['msg'];}else{$error=(string)$res['error'];} }
    elseif ($action === 'wunschliste') {
        $res = shopWishlistToggle($myId, (int) ($_POST['item_id'] ?? 0));
        if ($res['ok']) { $msg = (string) $res['msg']; } else { $error = (string) $res['error']; }
    } elseif ($action === 'toggle') {
        $res = v70InventoryToggle($myId, (int) ($_POST['inventar_id'] ?? 0));
        if ($res['ok']) {
            $msg = (string) $res['msg'];
        } else {
            $error = (string) $res['error'];
        }
    } elseif ($action === 'showcase') {
        $limit = badgeShowcaseLimit($myId);
        $ownIds = array_map(static fn($b) => (int) $b['id'], v70MyBadges($myId));
        $picked = [];
        foreach ((array) ($_POST['showcase'] ?? []) as $bid) {
            $bid = (int) $bid;
            if (in_array($bid, $ownIds, true) && !in_array($bid, $picked, true)) {
                $picked[] = $bid;
            }
        }
        if (count($picked) > $limit) {
            $error = 'Du kannst höchstens ' . $limit . ' Showcase-Badges wählen (mehr Slots gibt es im Punkte-Shop).';
            $picked = array_slice($picked, 0, $limit);
        }
        $extras = profileV8GetExtras($myId, (string) ($me['frame_style'] ?? 'none'));
        $extras['pinned_badges'] = json_encode($picked);
        if (profileV8SaveExtras($myId, $extras)) {
            $msg = 'Showcase-Badges gespeichert — sie stehen jetzt neben deinem Namen im Profil.';
        } else {
            $error = 'Showcase konnte nicht gespeichert werden.';
        }
    }
}
$inventory = v70Inventory($myId);
$myBadges = v70MyBadges($myId);
$extras = profileV8GetExtras($myId, (string) ($me['frame_style'] ?? 'none'));
$showcaseIds = array_map('intval', profileV8ParseList((string) ($extras['pinned_badges'] ?? '')));
$showcaseLimit = badgeShowcaseLimit($myId);
$tiers = badgeTiers();
$typeLabels = [
    'name_color' => 'Namensfarbe', 'animated_color' => 'Animierte Namensfarbe', 'title' => 'Titel',
    'custom_title' => 'Eigener Titel', 'frame' => 'Profilrahmen', 'glow' => 'Glow-Effekt',
    'background' => 'Profil-Hintergrund', 'chat_effect' => 'Chat-Effekt', 'booster' => 'Booster',
    'freezer' => 'Streak-Freezer', 'badge' => 'Badge', 'emoji_pack' => 'Emoji-Pack', 'bundle' => 'Bundle',
    'profile_bg' => 'Profil-Hintergrund', 'banner_effect' => 'Banner-Effekt', 'anim_frame' => 'Animierter Rahmen',
    'name_effect' => 'Namens-Effekt', 'profile_theme' => 'Profil-Theme', 'chat_bubble' => 'Chat-Bubble',
    'wall_frame' => 'Wall-Post-Rahmen', 'badge_slot' => 'Badge-Slots', 'profile_effect' => 'Profil-Effekt',
    'avatar_decoration' => 'Avatar-Dekoration', 'profile_overlay' => 'Profil-Effekt (Overlay)', 'nameplate' => 'Namensschild',
];
$consumable = ['freezer', 'booster', 'badge', 'bundle'];
$gifts = array_values(array_filter($inventory, static fn($i) => !empty($i['gifted_by'])));
$giftNames = [];
foreach ($gifts as $g) {
    $gid = (int) $g['gifted_by'];
    if (!isset($giftNames[$gid])) {
        $giftNames[$gid] = 'einem Mitglied';
        try {
            $stmt = getPDO()->prepare('SELECT display_name, username FROM {members} WHERE id = :m LIMIT 1');
            $stmt->execute([':m' => $gid]);
            $row = $stmt->fetch();
            if ($row) {
                $giftNames[$gid] = (string) ($row['display_name'] ?: $row['username']);
            }
        } catch (Throwable $ex) {
        }
    }
}
$history = [];
try {
    $stmt = getPDO()->prepare("SELECT action, points, created_at FROM {points_log} WHERE member_id = :m AND (action LIKE 'shop%' OR action = 'badge') ORDER BY created_at DESC, id DESC LIMIT 20");
    $stmt->execute([':m' => $myId]);
    $history = $stmt->fetchAll();
} catch (Throwable $ex) {
}
// v8.8.0: Inventar nach Typ gruppiert (Dekorationen/Effekte/Namensschilder zuerst).
$invGroups = [];
$groupOrder = ['avatar_decoration', 'profile_overlay', 'nameplate', 'profile_bg', 'banner_effect', 'anim_frame', 'name_effect', 'profile_theme', 'chat_bubble', 'wall_frame', 'profile_effect', 'badge_slot', 'frame', 'name_color', 'animated_color', 'title', 'custom_title', 'glow', 'background', 'chat_effect', 'emoji_pack', 'badge', 'booster', 'freezer', 'bundle'];
foreach ($inventory as $inv) { $invGroups[(string) $inv['type']][] = $inv; }
uksort($invGroups, static function (string $a, string $b) use ($groupOrder): int {
    $ia = array_search($a, $groupOrder, true); $ib = array_search($b, $groupOrder, true);
    return [($ia === false ? 99 : $ia), $a] <=> [($ib === false ? 99 : $ib), $b];
});
$wishlistItemsInv = shopWishlistItems($myId,'priority',true);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Gamification · Nur für dich sichtbar</p>
    <h1>🎒 Mein Inventar</h1>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <?php $myPets1038 = petCareMyPets($myId); if ($myPets1038 !== []): ?>
    <h2>🐾 Meine Haustiere (<?php echo count($myPets1038); ?>)</h2>
    <div class="pet-strip">
      <?php foreach ($myPets1038 as $mp1038): ?>
        <a class="pet-strip-item" href="pets.php"><?php echo petCareAnimHtml($mp1038, 'lg'); ?><span class="small"><?php echo e($mp1038['display_name']); ?> Lv.<?php echo (int) $mp1038['level']; ?> · <?php echo e($mp1038['mood'][2]); ?><?php echo (int) $mp1038['is_active'] === 1 ? ' · AKTIV' : ''; ?></span></a>
      <?php endforeach; ?>
    </div>
    <p class="muted small">Tippe ein Haustier an — es reagiert. Pflegen, füttern und aktiv setzen geht auf der <a href="pets.php">Haustier-Seite</a>.</p>
    <?php endif; ?>
    <h2>👤 Meine Items (<?php echo count($inventory); ?>)</h2>
    <?php if ($inventory === []): ?>
      <p class="muted">Noch keine Items — im <a href="shop.php">Punkte-Shop</a> gibt es Rahmen, Effekte, Themes und mehr.</p>
    <?php else: ?>
    <?php foreach ($invGroups as $gType => $gItems): ?>
    <h3><?php echo e($typeLabels[$gType] ?? $gType); ?> (<?php echo count($gItems); ?>)</h3>
    <div class="inv-grid">
      <?php foreach ($gItems as $inv): $activeItem = (int) $inv['is_active'] === 1; ?>
      <article class="inv-card<?php echo $activeItem ? ' is-active' : ''; ?>">
        <h3><?php echo e((string) ($inv['icon'] ?? '') !== '' ? (string) $inv['icon'] . ' ' : ''); ?><?php echo e((string) $inv['name']); ?></h3>
        <p class="muted small"><?php echo e($typeLabels[(string) $inv['type']] ?? (string) $inv['type']); ?> · <?php echo (int) $inv['price']; ?> Punkte · seit <?php echo e(formatDate((string) $inv['bought_at'])); ?><?php if (!empty($inv['gifted_by'])): ?> · 🎁 Geschenk von <?php echo e($giftNames[(int) $inv['gifted_by']] ?? 'einem Mitglied'); ?><?php endif; ?></p>
        <p class="muted small"><?php echo e((string) $inv['description']); ?></p>
        <?php if ($activeItem): ?><p><span class="badge-repost">AKTIV / ANGELEGT</span></p><?php endif; ?>
        <?php if (!in_array((string) $inv['type'], $consumable, true)): ?>
        <form method="post" action="inventar.php" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="toggle">
          <input type="hidden" name="inventar_id" value="<?php echo (int) $inv['id']; ?>">
          <button class="btn btn-small<?php echo $activeItem ? ' btn-ghost' : ''; ?>" type="submit"><?php echo $activeItem ? 'Ablegen' : 'Anlegen'; ?></button>
        </form>
        <?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <h2 style="margin-top:34px">🏅 Badge-Showcase (max. <?php echo $showcaseLimit; ?>)</h2>
    <p class="muted">Wähle bis zu <?php echo $showcaseLimit; ?> verdiente Badges, die wie bei Discord neben deinem Namen im Profil stehen. Mehr Slots gibt es im <a href="shop.php?kat=profil">Punkte-Shop (Profil)</a>.</p>
    <?php if ($myBadges === []): ?>
      <p class="muted">Noch keine Badges verdient — schau dir die <a href="badges.php">101 Badges</a> an.</p>
    <?php else: ?>
    <form method="post" action="inventar.php">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="showcase">
      <div class="showcase-pick">
        <?php foreach ($myBadges as $b): ?>
        <label>
          <input type="checkbox" name="showcase[]" value="<?php echo (int) $b['id']; ?>"<?php echo in_array((int) $b['id'], $showcaseIds, true) ? ' checked' : ''; ?>>
          <span aria-hidden="true" style="font-size:1.4rem"><?php echo e((string) $b['icon']); ?></span>
          <span><strong><?php echo e((string) $b['name']); ?></strong><br><small class="muted"><?php echo e($tiers[(string) ($b['tier'] ?? 'bronze')][0] ?? 'Bronze'); ?> · <?php echo e(formatDate((string) $b['awarded_at'])); ?></small></span>
        </label>
        <?php endforeach; ?>
      </div>
      <p style="margin-top:14px"><button class="btn" type="submit">Showcase speichern</button></p>
    </form>
    <?php endif; ?>

    <h2 style="margin-top:34px">❤️ Meine Wunschliste (<?php echo count(array_filter($wishlistItemsInv,fn($i)=>empty($i['fulfilled_at']))); ?>)</h2>
    <?php if ($wishlistItemsInv === []): ?><div class="wishlist-empty"><div class="big">🤍</div><p class="muted">Noch keine Wünsche — im Punkte-Shop auf das Herz tippen.</p></div>
    <?php else: ?><div class="wishlist-grid"><?php foreach ($wishlistItemsInv as $wit) shopWishlistCardHtml($wit,['owner'=>true]); ?></div><?php endif; ?>
    <p><a href="wunschliste.php">Wunschliste verwalten →</a> · <a href="shop.php">Zum Punkte-Shop →</a></p>
    <?php if ($gifts !== []): ?>
    <h2 style="margin-top:34px">🎁 Erhaltene Geschenke (<?php echo count($gifts); ?>)</h2>
    <ul>
      <?php foreach ($gifts as $g): ?><li><strong><?php echo e((string) $g['name']); ?></strong> <span class="muted small">von <?php echo e($giftNames[(int) $g['gifted_by']] ?? 'einem Mitglied'); ?> · <?php echo e(formatDate((string) $g['bought_at'])); ?></span></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if ($history !== []): ?>
    <h2 style="margin-top:34px">🧾 Kauf- &amp; Badge-Verlauf</h2>
    <ul>
      <?php foreach ($history as $h): ?><li><span class="muted small"><?php echo e(formatDate((string) $h['created_at'])); ?></span> <?php echo e((string) $h['action']); ?> <strong><?php echo (int) $h['points'] >= 0 ? '+' : ''; ?><?php echo (int) $h['points']; ?> Punkte</strong></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <p><a href="badges.php">🏅 Alle Badges →</a> · <a href="shop.php">🛍️ Punkte-Shop →</a> · <a href="mein-profil.php">👤 Mein Profil →</a></p>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/pets.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
