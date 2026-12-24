<?php
// v7.0: Admin — Punkte-Shop verwalten (Items anlegen, aktivieren/
// deaktivieren, löschen). Items sind in shop.php kauf- und verschenkbar.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/gamification.php';
require_once __DIR__ . '/../includes/shop.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'anlegen') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = (string) ($_POST['type'] ?? 'name_color');
        $price = max(0, (int) ($_POST['price'] ?? 0));
        $value = trim((string) ($_POST['value'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        $season = trim((string) ($_POST['season'] ?? ''));
        $rarity = (string) ($_POST['rarity'] ?? 'common');
        if (!isset(shopRarities()[$rarity])) $rarity = 'common';
        $category = (string) ($_POST['category'] ?? '');
        if ($category !== '' && (!isset(shopCategories()[$category]) || $category === 'alle')) $category = '';
        $bundleItems = trim((string) ($_POST['bundle_items'] ?? ''));
        $icon = mb_substr(trim((string) ($_POST['icon'] ?? '')), 0, 16);
        // v8.8.0: Kollektion / limitiert bis / Featured.
        $collection = (string) ($_POST['collection'] ?? '');
        if ($collection !== '' && !isset(shopCollections()[$collection])) $collection = '';
        $limitedUntil = trim((string) ($_POST['limited_until'] ?? ''));
        $limitedUntil = $limitedUntil !== '' && strtotime($limitedUntil) !== false ? date('Y-m-d H:i:s', strtotime($limitedUntil)) : null;
        $featured = isset($_POST['featured']) ? 1 : 0;
        if (!in_array($type, ['name_color', 'title', 'frame', 'glow', 'freezer', 'background', 'animated_color', 'chat_effect', 'booster', 'custom_title', 'badge', 'emoji_pack', 'bundle', 'profile_bg', 'banner_effect', 'anim_frame', 'name_effect', 'profile_theme', 'chat_bubble', 'wall_frame', 'badge_slot', 'profile_effect', 'avatar_decoration', 'profile_overlay', 'nameplate'], true)) {
            $error = 'Ungültiger Item-Typ.';
        } elseif ($name === '' || mb_strlen($name) > 100) {
            $error = 'Bitte einen Item-Namen angeben (max. 100 Zeichen).';
        } elseif ($value === '') {
            $error = 'Bitte einen Wert angeben (Farbe #rrggbb, Titel-Text, Rahmen-CSS-Klasse oder „freezer").';
        } else {
            $slug = strtolower((string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($name)));
            $slug = trim($slug, '-') . '-' . (string) time();
            if (v70ColumnExists('shop_items', 'collection')) {
                $stmt = $pdo->prepare('INSERT INTO {shop_items} (slug, name, `type`, price, `value`, description, season, rarity, category, bundle_items, icon, collection, limited_until, featured) VALUES (:s, :n, :t, :p, :v, :d, :se, :r, :c, :b, :i, :co, :lu, :f)');
                $stmt->execute([':s' => $slug, ':n' => $name, ':t' => $type, ':p' => $price, ':v' => $value, ':d' => $desc, ':se' => $season, ':r' => $rarity, ':c' => $category, ':b' => $bundleItems, ':i' => $icon, ':co' => $collection, ':lu' => $limitedUntil, ':f' => $featured]);
            } elseif (v70ColumnExists('shop_items', 'rarity')) {
                $stmt = $pdo->prepare('INSERT INTO {shop_items} (slug, name, `type`, price, `value`, description, season, rarity, category, bundle_items, icon) VALUES (:s, :n, :t, :p, :v, :d, :se, :r, :c, :b, :i)');
                $stmt->execute([':s' => $slug, ':n' => $name, ':t' => $type, ':p' => $price, ':v' => $value, ':d' => $desc, ':se' => $season, ':r' => $rarity, ':c' => $category, ':b' => $bundleItems, ':i' => $icon]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO {shop_items} (slug, name, `type`, price, `value`, description, season) VALUES (:s, :n, :t, :p, :v, :d, :se)');
                $stmt->execute([':s' => $slug, ':n' => $name, ':t' => $type, ':p' => $price, ':v' => $value, ':d' => $desc, ':se' => $season]);
            }
            $msg = 'Shop-Item angelegt.';
            auditLog('shop_item_angelegt', 'Shop-Item "' . $name . '" (' . $type . ', ' . $price . ' Punkte) angelegt.');
        }
    } elseif ($action === 'meta') {
        $rarity = (string) ($_POST['rarity'] ?? 'common');
        if (!isset(shopRarities()[$rarity])) $rarity = 'common';
        $category = (string) ($_POST['category'] ?? '');
        if ($category !== '' && (!isset(shopCategories()[$category]) || $category === 'alle')) $category = '';
        $collection = (string) ($_POST['collection'] ?? '');
        if ($collection !== '' && !isset(shopCollections()[$collection])) $collection = '';
        $limitedUntil = trim((string) ($_POST['limited_until'] ?? ''));
        $limitedUntil = $limitedUntil !== '' && strtotime($limitedUntil) !== false ? date('Y-m-d H:i:s', strtotime($limitedUntil)) : null;
        $featured = isset($_POST['featured']) ? 1 : 0;
        if (v70ColumnExists('shop_items', 'collection')) {
            $pdo->prepare('UPDATE {shop_items} SET rarity = :r, category = :c, bundle_items = :b, icon = :i, collection = :co, limited_until = :lu, featured = :f WHERE id = :id')
                ->execute([':r' => $rarity, ':c' => $category, ':b' => trim((string) ($_POST['bundle_items'] ?? '')), ':i' => mb_substr(trim((string) ($_POST['icon'] ?? '')), 0, 16), ':co' => $collection, ':lu' => $limitedUntil, ':f' => $featured, ':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'Seltenheit/Kategorie/Kollektion gespeichert.';
            auditLog('shop_item_meta', 'Shop-Item #' . (int) ($_POST['id'] ?? 0) . ' Meta geändert.');
        } elseif (v70ColumnExists('shop_items', 'rarity')) {
            $pdo->prepare('UPDATE {shop_items} SET rarity = :r, category = :c, bundle_items = :b, icon = :i WHERE id = :id')
                ->execute([':r' => $rarity, ':c' => $category, ':b' => trim((string) ($_POST['bundle_items'] ?? '')), ':i' => mb_substr(trim((string) ($_POST['icon'] ?? '')), 0, 16), ':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'Seltenheit/Kategorie gespeichert.';
            auditLog('shop_item_meta', 'Shop-Item #' . (int) ($_POST['id'] ?? 0) . ' Seltenheit/Kategorie geändert.');
        } else {
            $error = 'Migration v8.6.0 fehlt (Spalten rarity/category).';
        }
    } elseif ($action === 'umschalten') {
        $pdo->prepare('UPDATE {shop_items} SET active = 1 - active WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Shop-Item umgeschaltet.';
        auditLog('shop_item_umgeschaltet', 'Shop-Item #' . (int) ($_POST['id'] ?? 0) . ' aktiviert/deaktiviert.');
    } elseif ($action === 'loeschen') {
        $pdo->prepare('DELETE FROM {shop_items} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Shop-Item gelöscht (bereits gekaufte Exemplare im Inventar bleiben erhalten).';
        auditLog('shop_item_geloescht', 'Shop-Item #' . (int) ($_POST['id'] ?? 0) . ' gelöscht.');
    }
}
$items = v70ShopItems(false);
$typeLabels = ['name_color' => 'Namensfarbe', 'title' => 'Titel', 'frame' => 'Profilrahmen', 'glow' => 'Glow-Effekt', 'freezer' => 'Streak-Freezer', 'background' => 'Profilhintergrund', 'animated_color' => 'Animierte Namensfarbe', 'chat_effect' => 'Chat-Effekt', 'booster' => 'Punkte-Booster', 'custom_title' => 'Eigener Titel', 'badge' => 'Exklusives Badge', 'emoji_pack' => 'Emoji-Pack', 'bundle' => 'Bundle', 'profile_bg' => 'Profil-Hintergrund', 'banner_effect' => 'Banner-Effekt', 'anim_frame' => 'Animierter Rahmen', 'name_effect' => 'Namens-Effekt', 'profile_theme' => 'Profil-Theme', 'chat_bubble' => 'Chat-Bubble', 'wall_frame' => 'Wall-Post-Rahmen', 'badge_slot' => 'Badge-Slots', 'profile_effect' => 'Profil-Effekt', 'avatar_decoration' => 'Avatar-Dekoration', 'profile_overlay' => 'Profil-Effekt (Overlay)', 'nameplate' => 'Namensschild'];
?>
<?php admin_page_start('Punkte-Shop', 'shop'); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="shop.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="anlegen">
  <label>Item-Name
    <input type="text" name="name" maxlength="100" required placeholder="z. B. Goldene Namensfarbe">
  </label>
  <label>Typ
    <select name="type">
      <option value="name_color">Namensfarbe (Wert: #rrggbb)</option>
      <option value="title">Titel (Wert: Titel-Text)</option>
      <option value="frame">Profilrahmen (Wert: CSS-Klasse, z. B. gold/neon/minimal)</option>
      <option value="glow">Glow-Effekt (Wert: z. B. glow-gold)</option>
      <option value="freezer">Streak-Freezer (Wert: freezer)</option>
      <option value="background">Profilhintergrund (Wert: CSS-Farbverlauf, z. B. linear-gradient(...))</option>
      <option value="animated_color">Animierte Namensfarbe (Wert: fire/ocean/gold)</option>
      <option value="chat_effect">Chat-Effekt (Wert: #rrggbb für eigene Chat-Nachrichten)</option>
      <option value="booster">Punkte-Booster (Wert: booster, +24 h doppelte Punkte)</option>
      <option value="custom_title">Eigener Titel (Wert: custom_title, schaltet freie Titel-Eingabe frei)</option>
      <option value="badge">Exklusives Badge (Wert: Badge-Slug, z. B. shop-legende)</option>
      <option value="emoji_pack">Emoji-Pack (Wert: emoji_pack, schaltet extra Emojis frei)</option>
      <option value="bundle">Bundle (Wert: bundle, Inhalte unten als Slugs)</option>
      <option value="profile_bg">Profil-Hintergrund (Wert: CSS-Slug)</option>
      <option value="banner_effect">Banner-Effekt (Wert: CSS-Slug)</option>
      <option value="anim_frame">Animierter Rahmen (Wert: CSS-Slug)</option>
      <option value="name_effect">Namens-Effekt (Wert: CSS-Slug)</option>
      <option value="profile_theme">Profil-Theme (Wert: CSS-Slug)</option>
      <option value="chat_bubble">Chat-Bubble (Wert: CSS-Slug)</option>
      <option value="wall_frame">Wall-Post-Rahmen (Wert: CSS-Slug)</option>
      <option value="badge_slot">Badge-Slots (Wert: Anzahl, z. B. 2)</option>
      <option value="profile_effect">Profil-Effekt Partikel (Wert: CSS-Slug)</option>
      <option value="avatar_decoration">Avatar-Dekoration (Wert: CSS-Slug, z. B. schnee-ring)</option>
      <option value="profile_overlay">Profil-Effekt Overlay (Wert: CSS-Slug, z. B. aurora)</option>
      <option value="nameplate">Namensschild (Wert: CSS-Slug, z. B. galaxie)</option>
    </select>
  </label>
  <label>Preis (Punkte)
    <input type="number" name="price" min="0" value="100" required>
  </label>
  <label>Wert
    <input type="text" name="value" maxlength="255" required placeholder="#ffd700 oder Titel-Text">
  </label>
  <label>Beschreibung
    <input type="text" name="description" maxlength="255" placeholder="Kurzbeschreibung für den Shop">
  </label>
  <label>Saison (optional, z. B. Winter 2026 — leer = immer verfügbar)
    <input type="text" name="season" maxlength="50">
  </label>
  <label>Seltenheit
    <select name="rarity">
      <?php foreach (shopRarities() as $rk => $rm): ?><option value="<?php echo e($rk); ?>"><?php echo e($rm['label']); ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Kategorie (leer = automatisch aus Typ)
    <select name="category">
      <option value="">Automatisch</option>
      <?php foreach (shopCategories() as $ck => $cm): if ($ck === 'alle') continue; ?><option value="<?php echo e($ck); ?>"><?php echo e($cm['label']); ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Icon (Emoji, optional)
    <input type="text" name="icon" maxlength="16" placeholder="🎁">
  </label>
  <label>Bundle-Inhalte (nur Bundle: Item-Slugs, Komma-getrennt)
    <input type="text" name="bundle_items" maxlength="255" placeholder="farbe-tuerkis,titel-frisch-dabei">
  </label>
  <label>Kollektion (v8.8.0)
    <select name="collection">
      <option value="">Keine</option>
      <?php foreach (shopCollections() as $ck => $cm): ?><option value="<?php echo e($ck); ?>"><?php echo e($cm['icon'] . ' ' . $cm['label']); ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Limitiert bis (optional — danach nicht mehr kaufbar)
    <input type="datetime-local" name="limited_until">
  </label>
  <label><input type="checkbox" name="featured" value="1"> Featured (im Hero-Banner zeigen)</label>
  <button class="btn" type="submit">Shop-Item anlegen</button>
</form>
</div>

<h2>Alle Shop-Items (<?php echo count($items); ?>)</h2>
<?php if ($items === []): ?>
  <p class="muted">Noch keine Shop-Items — die Standard-Items werden bei der Migration angelegt.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Name</th><th>Typ</th><th>Preis</th><th>Wert</th><th>Saison</th><th>Seltenheit/Kategorie</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($items as $it): ?>
<tr>
  <td><?php echo e($it['name']); ?><?php if (!empty($it['description'])): ?><br><span class="muted small"><?php echo e($it['description']); ?></span><?php endif; ?></td>
  <td><?php echo e($typeLabels[(string) $it['type']] ?? (string) $it['type']); ?></td>
  <td><?php echo (int) $it['price']; ?> Punkte</td>
  <td><code><?php echo e($it['value']); ?></code></td>
  <td><?php echo e((string) $it['season']) !== '' ? e((string) $it['season']) : '—'; ?></td>
  <td>
    <form method="post" action="shop.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="meta"><input type="hidden" name="id" value="<?php echo (int) $it['id']; ?>">
      <select name="rarity" aria-label="Seltenheit">
        <?php foreach (shopRarities() as $rk => $rm): ?><option value="<?php echo e($rk); ?>"<?php echo shopRarityOf($it) === $rk ? ' selected' : ''; ?>><?php echo e($rm['label']); ?></option><?php endforeach; ?>
      </select>
      <select name="category" aria-label="Kategorie">
        <option value="">Auto (<?php echo e(shopCategories()[shopCategoryOf($it)]['label']); ?>)</option>
        <?php foreach (shopCategories() as $ck => $cm): if ($ck === 'alle') continue; ?><option value="<?php echo e($ck); ?>"<?php echo (string) ($it['category'] ?? '') === $ck ? ' selected' : ''; ?>><?php echo e($cm['label']); ?></option><?php endforeach; ?>
      </select>
      <input type="hidden" name="bundle_items" value="<?php echo e((string) ($it['bundle_items'] ?? '')); ?>">
      <input type="hidden" name="icon" value="<?php echo e((string) ($it['icon'] ?? '')); ?>">
      <select name="collection" aria-label="Kollektion">
        <option value="">Keine Kollektion</option>
        <?php foreach (shopCollections() as $ck => $cm): ?><option value="<?php echo e($ck); ?>"<?php echo (string) ($it['collection'] ?? '') === $ck ? ' selected' : ''; ?>><?php echo e($cm['label']); ?></option><?php endforeach; ?>
      </select>
      <input type="datetime-local" name="limited_until" aria-label="Limitiert bis" value="<?php echo !empty($it['limited_until']) ? e(date('Y-m-d\TH:i', strtotime((string) $it['limited_until']))) : ''; ?>">
      <label><input type="checkbox" name="featured" value="1"<?php echo (int) ($it['featured'] ?? 0) === 1 ? ' checked' : ''; ?>> Featured</label>
      <button class="btn btn-small btn-ghost" type="submit">Speichern</button>
    </form>
  </td>
  <td><?php echo (int) $it['active'] === 1 ? admin_badge('Aktiv', 'ok') : admin_badge('Deaktiviert', 'muted'); ?></td>
  <td>
    <form method="post" action="shop.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="umschalten"><input type="hidden" name="id" value="<?php echo (int) $it['id']; ?>">
      <button class="btn btn-small" type="submit"><?php echo (int) $it['active'] === 1 ? 'Deaktivieren' : 'Aktivieren'; ?></button>
    </form>
    <form method="post" action="shop.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $it['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<p class="muted">Mitglieder kaufen Items in <a href="../shop.php">shop.php</a> und können sie verschenken; gekauftes bleibt im Inventar, auch wenn das Item hier gelöscht wird.</p>
<?php admin_page_end(); ?>
