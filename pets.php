<?php
// v10.3.9: Tamagotchi-Haustiere — Pflegewerte mit Verfall, Aktionen
// (füttern/streicheln/spielen/Gassi/waschen/schlafen), Haustier-Shop
// (Futter, Spielzeug, Pflege, Zubehör), Inventar, Verlauf. Nur Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/pets.php';
requireMemberLogin('Bitte einloggen, um die Haustiere zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Haustiere';
$active = 'members';
$pageCss = ['assets/css/pets.css'];
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $mpId = (int) ($_POST['member_pet_id'] ?? 0);
    $res = null;
    if ($action === 'adoptieren') {
        $res = v70AdoptPet((int) $me['id'], (int) ($_POST['pet_id'] ?? 0), (string) ($_POST['custom_name'] ?? ''));
    } elseif ($action === 'fuettern') {
        $res = v70FeedPet((int) $me['id'], $mpId);
    } elseif ($action === 'aktivieren') {
        $res = v70SetActivePet((int) $me['id'], $mpId);
    } elseif ($action === 'pflege') {
        $res = petCareDoAction((int) $me['id'], $mpId, (string) ($_POST['care_action'] ?? ''));
    } elseif ($action === 'kaufen') {
        $res = petShopBuy((int) $me['id'], (int) ($_POST['item_id'] ?? 0));
    } elseif ($action === 'item_einsetzen') {
        $res = petUseItem((int) $me['id'], $mpId, (int) ($_POST['item_id'] ?? 0));
    } elseif ($action === 'zubehoer_ablegen') {
        $res = petUnequipAccessory((int) $me['id'], $mpId);
    } elseif ($action === 'umbenennen') {
        $res = petRename((int) $me['id'], $mpId, (string) ($_POST['custom_name'] ?? ''));
    }
    if (is_array($res)) {
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
        $me = currentMember() ?? $me;
    }
}
$pets = v70AllPets();
$mine = petCareMyPets((int) $me['id']);
$ownedIds = array_column($mine, 'pet_id');
$activePet = null;
foreach ($mine as $mp) {
    if ((int) $mp['is_active'] === 1) {
        $activePet = $mp;
    }
}
$shopItems = petShopItems();
$inventory = petInventory((int) $me['id']);
$history = petCareHistory((int) $me['id']);
$categories = petShopCategories();
$statDefs = petCareStats();
$careDefs = petCareActions();
$csrf = csrf_token();
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Gamification · Nur für Mitglieder</p>
    <h1>🐾 Haustiere</h1>
    <p class="muted">Dein Guthaben: <strong><?php echo (int) ($me['points'] ?? 0); ?> Punkte</strong> · Aktives Haustier: <strong><?php echo $activePet !== null ? e((string) $activePet['emoji'] . ' ' . $activePet['display_name'] . ' (Level ' . (int) $activePet['level'] . ', +' . (int) $activePet['bonus_percent'] . '% Punkte-Bonus)') : 'keines'; ?></strong></p>
    <p class="muted small">Deine Haustiere wollen versorgt werden wie ein Tamagotchi: Sättigung, Glück, Energie und Sauberkeit sinken mit der Zeit. Füttern, streicheln, spielen, Gassi gehen, waschen und schlafen legen hält sie glücklich und gesund — keine Sorge, sie sterben nicht, werden aber traurig, wenn du sie vergisst. Täglich versorgen gibt es als Quest (+10 Punkte).</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <h2>Deine Haustiere</h2>
    <?php if ($mine === []): ?>
      <p class="muted">Noch keine Haustiere — adoptiere unten dein erstes (der Hund ist gratis).</p>
    <?php else: ?>
      <div class="pet-care-grid">
      <?php foreach ($mine as $mp): ?>
        <?php [$moodKey, $moodLabel, $moodEmoji] = $mp['mood']; ?>
        <article class="card pet-care-card">
          <div class="pet-care-head">
            <?php echo petCareAnimHtml($mp, 'lg'); ?>
            <div>
              <h3><?php echo e($mp['display_name']); ?> <?php if ((int) $mp['is_active'] === 1): ?><span class="badge-repost">AKTIV</span><?php endif; ?></h3>
              <p class="muted small"><?php echo e((string) $mp['name']); ?> · <?php echo e((string) $mp['rarity']); ?> · Level <?php echo (int) $mp['level']; ?> · +<?php echo (int) $mp['bonus_percent']; ?>% Bonus</p>
              <p class="pet-mood-label"><?php echo e($moodEmoji . ' ' . $moodLabel); ?><?php echo $mp['sleeping'] ? ' · schläft bis ' . e(date('H:i', (int) strtotime((string) $mp['sleeping_until']))) . ' Uhr' : ''; ?></p>
            </div>
          </div>
          <div class="pet-xp"><span>⭐ XP <?php echo (int) $mp['xp']; ?>/100</span><div class="pet-bar"><i style="width:<?php echo (int) $mp['xp']; ?>%"></i></div></div>
          <?php foreach ($statDefs as $key => $def): $val = (int) ($mp[$key] ?? 80); ?>
            <div class="pet-stat<?php echo $val < 25 ? ' pet-stat-low' : ''; ?>">
              <span><?php echo e($def['icon'] . ' ' . $def['label']); ?></span>
              <div class="pet-bar"><i style="width:<?php echo $val; ?>%"></i></div>
              <strong><?php echo $val; ?></strong>
            </div>
          <?php endforeach; ?>
          <?php if (min((int) $mp['hunger'], (int) $mp['happiness'], (int) $mp['energy'], (int) $mp['cleanliness']) < 25): ?>
            <p class="alert alert-error pet-warn">⚠️ <?php echo e($mp['display_name']); ?> braucht dringend Pflege!</p>
          <?php endif; ?>
          <div class="pet-actions">
            <?php foreach ($careDefs as $key => $def): ?>
              <?php if ($key === 'aufwecken' && !$mp['sleeping']) continue; ?>
              <?php if ($key === 'schlafen' && $mp['sleeping']) continue; ?>
              <?php $left = petCareCooldownLeft((int) $mp['id'], $key); ?>
              <form method="post" action="pets.php">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="action" value="pflege">
                <input type="hidden" name="care_action" value="<?php echo e($key); ?>">
                <input type="hidden" name="member_pet_id" value="<?php echo (int) $mp['id']; ?>">
                <button class="btn btn-small" type="submit"<?php echo ($left > 0 || ($mp['sleeping'] && $key !== 'aufwecken')) ? ' disabled' : ''; ?>><?php echo e($def['icon'] . ' ' . $def['label']); ?><?php echo $left > 0 ? ' (' . $left . ' Min.)' : ''; ?></button>
              </form>
            <?php endforeach; ?>
            <form method="post" action="pets.php">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
              <input type="hidden" name="action" value="fuettern">
              <input type="hidden" name="member_pet_id" value="<?php echo (int) $mp['id']; ?>">
              <button class="btn btn-small btn-ghost" type="submit"<?php echo $mp['sleeping'] ? ' disabled' : ''; ?>>🍗 Notfall-Futter (10 Punkte)</button>
            </form>
            <?php if ((int) $mp['is_active'] !== 1): ?>
              <form method="post" action="pets.php">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="action" value="aktivieren">
                <input type="hidden" name="member_pet_id" value="<?php echo (int) $mp['id']; ?>">
                <button class="btn btn-small btn-ghost" type="submit">Als aktiv setzen</button>
              </form>
            <?php endif; ?>
          </div>
          <?php if ($inventory !== []): ?>
            <form method="post" action="pets.php" class="pet-use-form">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
              <input type="hidden" name="action" value="item_einsetzen">
              <input type="hidden" name="member_pet_id" value="<?php echo (int) $mp['id']; ?>">
              <label>🎒 Aus dem Inventar:
                <select name="item_id">
                  <?php foreach ($inventory as $inv): ?>
                    <option value="<?php echo (int) $inv['id']; ?>"><?php echo e($inv['emoji'] . ' ' . $inv['name'] . ' (' . $categories[$inv['category']][0] . ', ' . (int) $inv['quantity'] . '×)'); ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <button class="btn btn-small" type="submit">Einsetzen</button>
            </form>
          <?php endif; ?>
          <?php if ((string) ($mp['equipped_accessory'] ?? '') !== ''): ?>
            <form method="post" action="pets.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
              <input type="hidden" name="action" value="zubehoer_ablegen">
              <input type="hidden" name="member_pet_id" value="<?php echo (int) $mp['id']; ?>">
              <button class="btn btn-small btn-ghost" type="submit"><?php echo e(petAccessoryEmoji((string) $mp['equipped_accessory'])); ?> Zubehör ablegen</button>
            </form>
          <?php endif; ?>
          <form method="post" action="pets.php" class="pet-rename-form">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
            <input type="hidden" name="action" value="umbenennen">
            <input type="hidden" name="member_pet_id" value="<?php echo (int) $mp['id']; ?>">
            <input type="text" name="custom_name" maxlength="30" placeholder="Eigener Name (z. B. Bello)" value="<?php echo e((string) ($mp['custom_name'] ?? '')); ?>">
            <button class="btn btn-small btn-ghost" type="submit">✏️ Umbenennen</button>
          </form>
        </article>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <h2>🛍️ Haustier-Shop</h2>
    <p class="muted small">Futter, Spielzeug, Pflege und Zubehör für deine Haustiere — mit Punkten kaufen, oben aus dem Inventar einsetzen. Zubehör wird sichtbar angelegt.</p>
    <?php foreach ($categories as $catKey => [$catLabel, $catIcon]): ?>
      <h3><?php echo e($catIcon . ' ' . $catLabel); ?></h3>
      <div class="cards pet-shop-grid">
      <?php foreach ($shopItems as $item): if ($item['category'] !== $catKey) continue; ?>
        <article class="card pet-shop-card">
          <div class="card-icon"><?php echo e((string) $item['emoji']); ?></div>
          <h4><?php echo e((string) $item['name']); ?></h4>
          <p class="muted small"><?php echo e((string) $item['description']); ?></p>
          <p class="eyebrow"><?php echo (int) $item['price']; ?> Punkte<?php echo (int) $item['consumable'] === 1 ? ' · Verbrauchsartikel' : ' · bleibt im Inventar'; ?></p>
          <form method="post" action="pets.php" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
            <input type="hidden" name="action" value="kaufen">
            <input type="hidden" name="item_id" value="<?php echo (int) $item['id']; ?>">
            <button class="btn btn-small" type="submit"<?php echo (int) ($me['points'] ?? 0) < (int) $item['price'] ? ' disabled' : ''; ?>>Kaufen</button>
          </form>
        </article>
      <?php endforeach; ?>
      </div>
    <?php endforeach; ?>

    <h2>🎒 Dein Haustier-Inventar</h2>
    <?php if ($inventory === []): ?>
      <p class="muted">Noch leer — kaufe oben Futter, Spielzeug oder Zubehör.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($inventory as $inv): ?>
          <li><?php echo e($inv['emoji'] . ' ' . $inv['name']); ?> · <?php echo e($categories[$inv['category']][0]); ?> · <strong><?php echo (int) $inv['quantity']; ?>×</strong></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Alle Haustiere (8)</h2>
    <div class="cards">
      <?php foreach ($pets as $pet): ?>
        <?php $owned = in_array((int) $pet['id'], $ownedIds, true); ?>
        <article class="card">
          <div class="card-icon"><?php echo petAnimHtml((string) $pet['emoji'], (string) $pet['slug'], 'lg'); ?></div>
          <h3><?php echo e((string) $pet['name']); ?></h3>
          <p class="eyebrow"><?php echo e((string) $pet['rarity']); ?> · +<?php echo (int) $pet['bonus_percent']; ?>% Punkte-Bonus · <?php echo (int) $pet['price'] === 0 ? 'gratis' : (int) $pet['price'] . ' Punkte'; ?></p>
          <p class="muted small"><?php echo e((string) $pet['description']); ?></p>
          <?php if (!$owned): ?>
            <form method="post" action="pets.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
              <input type="hidden" name="action" value="adoptieren">
              <input type="hidden" name="pet_id" value="<?php echo (int) $pet['id']; ?>">
              <input type="text" name="custom_name" maxlength="30" placeholder="Name (optional, z. B. Bello)" aria-label="Name für dein Haustier">
              <button class="btn btn-small" type="submit"<?php echo (int) ($me['points'] ?? 0) < (int) $pet['price'] ? ' disabled' : ''; ?>>Adoptieren</button>
            </form>
          <?php else: ?><p class="muted small">Bereits adoptiert ✓</p><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>

    <?php if ($history !== []): ?>
      <h2>📜 Pflege-Verlauf</h2>
      <ul class="news-list">
        <?php foreach ($history as $h): ?>
          <li><?php echo e(petCareActionLabel((string) $h['action'])); ?> — <strong><?php echo e(trim((string) ($h['custom_name'] ?? '')) !== '' ? (string) $h['custom_name'] : (string) $h['species']); ?></strong> <?php echo e((string) $h['detail']); ?> <span class="muted small">(+<?php echo (int) $h['xp_gained']; ?> XP · <?php echo e(date('d.m.Y H:i', (int) strtotime((string) $h['created_at']))); ?>)</span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p><a href="shop.php">Punkte-Shop →</a> · <a href="quests.php">Quests →</a> · <a href="badges.php">Badges →</a> · <a href="inventar.php">Inventar →</a></p>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/pets.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
