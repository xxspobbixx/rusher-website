<?php
// v7.0: Punkte-Shop — Punkte ausgeben für Namensfarben, Titel,
// Profilrahmen (inkl. Saison-Rahmen), Glow-Effekt und Streak-Freezer.
// Jedes Item kann an ein anderes Mitglied verschenkt werden.
// Inventar mit Aktivieren/Deaktivieren. Nur für eingeloggte Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um den Punkte-Shop zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Punkte-Shop';
$active = 'members';
$pdo = getPDO();
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'kaufen') {
        if (!memberCan($me, 'shop_kaufen')) {
            $error = memberCanError($me, 'shop_kaufen');
        } else {
            $gift = trim((string) ($_POST['geschenk_an'] ?? ''));
            $res = v70ShopBuy((int) $me['id'], (int) ($_POST['item_id'] ?? 0), $gift !== '' ? $gift : null);
            if ($res['ok']) {
                $msg = $res['msg'];
                $me = currentMember() ?? $me;
            } else {
                $error = $res['error'];
            }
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
$items = v70ShopItems();
$typeLabels = [
    'name_color' => 'Namensfarben',
    'title' => 'Titel',
    'frame' => 'Profilrahmen',
    'background' => 'Profilhintergründe',
    'animated_color' => 'Animierte Namensfarben',
    'chat_effect' => 'Chat-Effekte',
    'booster' => 'Punkte-Booster',
    'custom_title' => 'Eigene Titel',
    'badge' => 'Exklusive Badges',
    'emoji_pack' => 'Emoji-Packs',
    'glow' => 'Effekte',
    'freezer' => 'Streak-Schutz',
];
$typeRanges = [
    'name_color' => '25–400 Punkte', 'title' => '50–2500 Punkte', 'frame' => '75–4000 Punkte',
    'background' => '200–800 Punkte', 'animated_color' => '500–1500 Punkte', 'chat_effect' => '300 Punkte',
    'booster' => '400 Punkte', 'custom_title' => '1000 Punkte', 'badge' => '500–2000 Punkte',
    'emoji_pack' => '50 Punkte', 'glow' => '1500 Punkte', 'freezer' => '150 Punkte',
];
$kat = (string) ($_GET['kat'] ?? 'alle');
if ($kat !== 'alle' && !isset($typeLabels[$kat])) {
    $kat = 'alle';
}
$grouped = [];
foreach ($items as $it) {
    $grouped[(string) $it['type']][] = $it;
}
$inventory = v70Inventory((int) $me['id']);
$owned = []; // shop_item_id => is_active
foreach ($inventory as $inv) {
    $owned[(int) $inv['shop_item_id']] = (int) $inv['is_active'];
}
$points = (int) ($me['points'] ?? 0);
$boosterUntil = v70BoosterUntil((int) $me['id']);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Gamification · Nur für Mitglieder</p>
    <h1>Punkte-Shop</h1>
    <p class="muted">Gib deine Punkte für Namensfarben, Titel, Profilrahmen, Hintergründe, Chat-Effekte, Booster und exklusive Badges aus. Jedes Item kann auch an ein anderes Mitglied verschenkt werden. Dein Guthaben: <strong><?php echo $points; ?> Punkte</strong> · Streak-Freezer im Vorrat: <strong><?php echo (int) ($me['streak_freezer'] ?? 0); ?></strong><?php if ($boosterUntil !== ''): ?> · 🚀 <strong>Booster aktiv bis <?php echo e(formatDateTime($boosterUntil)); ?> (doppelte Punkte)</strong><?php endif; ?></p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <h2>So verdienst du Punkte</h2>
    <ul class="news-list">
      <li>Täglicher Login: <strong>+5 Punkte</strong> (Streak-Bonus: jede 7. Streak-Woche +20 extra)</li>
      <li>Wall-Beitrag: +5 · Kommentar: +2 · Like erhalten: +1 · Gästebuch: +5 · Feedback: +2</li>
      <li>Quiz: +2 je richtiger Antwort · Shoutbox: +1 · Registrierung: +10 · Empfehlung: +25</li>
      <li>Mini-Spiel: max. +10 Punkte je Spiel und Tag · <strong>Tagesbonus fürs Spielen: +5 (1x/Tag)</strong> · Glücksrad: 2–250 Punkte, 1x pro Tag</li>
      <li><strong>Erste Forum-Antwort: +10 (einmalig)</strong> · Haustier-Bonus: aktives Haustier gibt +2/+5/+10/+15 % auf Punkte-Belohnungen · <strong>Punkte-Booster: doppelte Punkte für 24 h (Shop)</strong></li>
    </ul>

    <div class="shop-tabs" role="tablist" aria-label="Shop-Kategorien">
      <a class="shop-tab<?php echo $kat === 'alle' ? ' active' : ''; ?>" href="shop.php">Alle (<?php echo count($items); ?>)</a>
      <?php foreach ($typeLabels as $type => $label): ?>
        <?php if (empty($grouped[$type])) continue; ?>
        <a class="shop-tab<?php echo $kat === $type ? ' active' : ''; ?>" href="shop.php?kat=<?php echo e($type); ?>"><?php echo e($label); ?> (<?php echo count($grouped[$type]); ?>)</a>
      <?php endforeach; ?>
    </div>

    <?php foreach ($typeLabels as $type => $label): ?>
      <?php if (empty($grouped[$type]) || ($kat !== 'alle' && $kat !== $type)) continue; ?>
      <h2><?php echo e($label); ?> <span class="muted small">(<?php echo e($typeRanges[$type] ?? ''); ?>)</span></h2>
      <div class="cards shop-grid">
        <?php foreach ($grouped[$type] as $it): ?>
          <?php $isOwned = isset($owned[(int) $it['id']]); $isActive = ($owned[(int) $it['id']] ?? 0) === 1; $consumable = in_array($type, ['freezer', 'booster', 'badge'], true); ?>
          <article class="card shop-card">
            <h3><?php echo e((string) $it['name']); ?></h3>
            <p class="muted small"><?php echo e((string) $it['description']); ?><?php echo !empty($it['season']) ? ' · Saison: ' . e((string) $it['season']) : ''; ?></p>
            <p><strong><?php echo (int) $it['price']; ?> Punkte</strong>
            <?php if ($isActive): ?> <span class="badge-repost">AKTIV</span>
            <?php elseif ($isOwned): ?> <span class="badge-repost">GEKAUFT</span><?php endif; ?></p>
            <?php if (!$isOwned || $consumable): ?>
            <form method="post" action="shop.php<?php echo $kat !== 'alle' ? '?kat=' . e($kat) : ''; ?>" class="form-block">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="kaufen">
              <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
              <label>Verschenken an (optional, Benutzername)
                <input type="text" name="geschenk_an" maxlength="20" placeholder="Leer = für dich selbst">
              </label>
              <button class="btn btn-small" type="submit"<?php echo $points < (int) $it['price'] ? ' disabled' : ''; ?>>Kaufen</button>
            </form>
            <?php else: ?>
            <p class="muted small">Schon gekauft — im Inventar unten aktivieren.</p>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>

    <h2>Dein Inventar</h2>
    <?php if ($inventory === []): ?>
      <p class="muted">Noch nichts gekauft — stöbere oben im Sortiment. Die günstigsten Artikel gibt es schon ab 25 Punkten!</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($inventory as $inv): ?>
          <li>
            <strong><?php echo e((string) $inv['name']); ?></strong> · <?php echo (int) $inv['price']; ?> Punkte
            <?php if (!empty($inv['gifted_by'])): ?><span class="muted small">· Geschenk</span><?php endif; ?>
            <?php if ((int) $inv['is_active'] === 1): ?><span class="badge-repost">AKTIV</span><?php endif; ?>
            <?php if (!in_array((string) $inv['type'], ['freezer', 'booster', 'badge'], true)): ?>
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
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
