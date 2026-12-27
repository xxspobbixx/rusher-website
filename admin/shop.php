<?php
// v7.0: Admin — Punkte-Shop verwalten (Items anlegen, aktivieren/
// deaktivieren, löschen). Items sind in shop.php kauf- und verschenkbar.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/gamification.php';
require_once __DIR__ . '/../includes/shop.php';
require_once __DIR__ . '/../includes/wheel.php';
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
    } elseif ($action === 'voucher_anlegen') {
        $code=strtoupper(preg_replace('/[^A-Za-z0-9_-]/','',trim((string)($_POST['code']??''))));
        $type=in_array($_POST['discount_type']??'',['percent','fixed'],true)?$_POST['discount_type']:'percent';
        $value=max(1,(int)($_POST['discount_value']??10)); if($type==='percent')$value=min(95,$value);
        $exp=trim((string)($_POST['expires_at']??''));$exp=$exp!==''&&strtotime($exp)!==false?date('Y-m-d H:i:s',strtotime($exp)):null;
        if($code==='')$error='Bitte Gutschein-Code angeben.';
        else{try{$pdo->prepare('INSERT INTO {shop_vouchers} (code,discount_type,discount_value,min_points,category,max_uses,max_per_user,expires_at,active) VALUES (:c,:t,:v,:min,:cat,:mu,:mpu,:exp,1)')->execute([':c'=>$code,':t'=>$type,':v'=>$value,':min'=>max(0,(int)($_POST['min_points']??0)),':cat'=>(string)($_POST['category']??''),':mu'=>max(0,(int)($_POST['max_uses']??0)),':mpu'=>max(0,(int)($_POST['max_per_user']??1)),':exp'=>$exp]);$msg='Gutschein '.$code.' angelegt.';auditLog('shop_voucher','Gutschein '.$code.' angelegt.');}catch(Throwable $e){$error='Gutschein-Code existiert schon oder Migration fehlt.';}}
    } elseif ($action === 'voucher_umschalten') {
        $pdo->prepare('UPDATE {shop_vouchers} SET active=1-active WHERE id=:id')->execute([':id'=>(int)($_POST['id']??0)]);$msg='Gutschein umgeschaltet.';
    } elseif ($action === 'voucher_loeschen') {
        $pdo->prepare('DELETE FROM {shop_vouchers} WHERE id=:id')->execute([':id'=>(int)($_POST['id']??0)]);$msg='Gutschein gelöscht.';
    } elseif ($action === 'offer_anlegen') {
        $scope=in_array($_POST['scope_type']??'',['item','category','collection','bundle'],true)?$_POST['scope_type']:'category';
        $starts=trim((string)($_POST['starts_at']??''));$starts=$starts!==''&&strtotime($starts)!==false?date('Y-m-d H:i:s',strtotime($starts)):null;
        $ends=trim((string)($_POST['ends_at']??''));$ends=$ends!==''&&strtotime($ends)!==false?date('Y-m-d H:i:s',strtotime($ends)):null;
        try{$pdo->prepare('INSERT INTO {shop_offers} (label,scope_type,scope_value,percent,starts_at,ends_at,active) VALUES (:l,:s,:v,:p,:st,:en,1)')->execute([':l'=>trim((string)($_POST['label']??'Sale')),':s'=>$scope,':v'=>trim((string)($_POST['scope_value']??'')),':p'=>max(1,min(95,(int)($_POST['percent']??10))),':st'=>$starts,':en'=>$ends]);$msg='Sonderangebot angelegt.';auditLog('shop_offer','Sonderangebot angelegt.');}catch(Throwable $e){$error='Angebot konnte nicht angelegt werden (Migration?).';}
    } elseif ($action === 'offer_umschalten') {
        $pdo->prepare('UPDATE {shop_offers} SET active=1-active WHERE id=:id')->execute([':id'=>(int)($_POST['id']??0)]);$msg='Angebot umgeschaltet.';
    } elseif ($action === 'offer_loeschen') {
        $pdo->prepare('DELETE FROM {shop_offers} WHERE id=:id')->execute([':id'=>(int)($_POST['id']??0)]);$msg='Angebot gelöscht.';
    } elseif ($action === 'wheel_segment') {
        $idx=max(0,min(7,(int)($_POST['segment_index']??0)));
        $kind=in_array($_POST['kind']??'',['points','item','random_item','secret'],true)?$_POST['kind']:'points';
        $data=[':idx'=>$idx,':label'=>mb_substr(trim((string)($_POST['label']??'Preis')),0,80),':icon'=>mb_substr(trim((string)($_POST['icon']??'🎁')),0,16),':color'=>preg_match('/^#[0-9a-fA-F]{6}$/',(string)($_POST['color']??''))?$_POST['color']:'#7C3AED',':kind'=>$kind,':points'=>max(0,(int)($_POST['points']??0)),':item'=>((int)($_POST['shop_item_id']??0))?:null,':rarity'=>(string)($_POST['rarity']??''),':weight'=>max(1,(int)($_POST['weight']??1)),':fallback'=>max(0,(int)($_POST['fallback_points']??25))];
        $exists=$pdo->prepare('SELECT id FROM {wheel_prize_pool} WHERE segment_index=:idx ORDER BY id LIMIT 1');$exists->execute([':idx'=>$idx]);$id=(int)($exists->fetchColumn()?:0);
        if($id>0){$data[':id']=$id;unset($data[':idx']);$pdo->prepare('UPDATE {wheel_prize_pool} SET label=:label,icon=:icon,color=:color,kind=:kind,points=:points,shop_item_id=:item,rarity=:rarity,weight=:weight,fallback_points=:fallback,active=1 WHERE id=:id')->execute($data);}
        else $pdo->prepare('INSERT INTO {wheel_prize_pool} (segment_index,label,icon,color,kind,points,shop_item_id,rarity,weight,fallback_points,active) VALUES (:idx,:label,:icon,:color,:kind,:points,:item,:rarity,:weight,:fallback,1)')->execute($data);
        $msg='Glücksrad-Segment '.($idx+1).' gespeichert.';auditLog('wheel_segment','Glücksrad-Segment '.$idx.' geändert.');
    } elseif ($action === 'secret_anlegen') {
        $kind=in_array($_POST['kind']??'',['points','item','random_item','voucher'],true)?$_POST['kind']:'points';
        $pdo->prepare('INSERT INTO {wheel_prize_pool} (segment_index,label,icon,color,kind,points,shop_item_id,rarity,weight,fallback_points,voucher_percent,voucher_fixed,active) VALUES (-1,:label,\'🎁\',\'#ec4899\',:kind,:points,:item,:rarity,:weight,:fallback,:vp,:vf,1)')
          ->execute([':label'=>mb_substr(trim((string)($_POST['label']??'Secret Preis')),0,80),':kind'=>$kind,':points'=>max(0,(int)($_POST['points']??0)),':item'=>((int)($_POST['shop_item_id']??0))?:null,':rarity'=>(string)($_POST['rarity']??''),':weight'=>max(1,(int)($_POST['weight']??1)),':fallback'=>max(0,(int)($_POST['fallback_points']??50)),':vp'=>max(0,min(95,(int)($_POST['voucher_percent']??0))),':vf'=>max(0,(int)($_POST['voucher_fixed']??0))]);
        $msg='Secret-Preis angelegt.';
    } elseif ($action === 'secret_loeschen') {
        $pdo->prepare('DELETE FROM {wheel_prize_pool} WHERE id=:id AND segment_index=-1')->execute([':id'=>(int)($_POST['id']??0)]);$msg='Secret-Preis gelöscht.';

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

<?php
$vouchers=[];$offers=[];$secretPool=[];
try{$vouchers=$pdo->query('SELECT * FROM {shop_vouchers} ORDER BY created_at DESC')->fetchAll()?:[];}catch(Throwable $e){}
try{$offers=$pdo->query('SELECT * FROM {shop_offers} ORDER BY created_at DESC')->fetchAll()?:[];}catch(Throwable $e){}
try{$secretPool=$pdo->query('SELECT * FROM {wheel_prize_pool} WHERE segment_index=-1 ORDER BY id')->fetchAll()?:[];}catch(Throwable $e){}
?>
<h2>🎟️ Gutscheine / Coupons</h2>
<div class="card"><form method="post" action="shop.php">
<input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="voucher_anlegen">
<label>Code<input name="code" maxlength="40" required placeholder="z. B. SOMMER20"></label>
<label>Rabatt-Typ<select name="discount_type"><option value="percent">Prozent %</option><option value="fixed">Feste Punkte</option></select></label>
<label>Wert<input type="number" name="discount_value" min="1" value="10" required></label>
<label>Mindestpreis (Punkte)<input type="number" name="min_points" min="0" value="0"></label>
<label>Kategorie (leer = alle)<select name="category"><option value="">Alle</option><?php foreach(shopCategories() as $ck=>$cm):if($ck==='alle')continue;?><option value="<?=e($ck)?>"><?=e($cm['label'])?></option><?php endforeach;?></select></label>
<label>Max. Einlösungen gesamt (0 = unbegrenzt)<input type="number" name="max_uses" min="0" value="0"></label>
<label>Max. pro Mitglied (0 = unbegrenzt)<input type="number" name="max_per_user" min="0" value="1"></label>
<label>Ablauf<input type="datetime-local" name="expires_at"></label>
<button class="btn" type="submit">Gutschein anlegen</button></form>
<?php foreach($vouchers as $v):?><p><code><?=e($v['code'])?></code> — <?=$v['discount_type']==='percent'?(int)$v['discount_value'].'%':(int)$v['discount_value'].' Punkte'?> · genutzt <?=(int)$v['used_count']?><?=(int)$v['max_uses']>0?' / '.(int)$v['max_uses']:''?> · <?=!empty($v['active'])?'aktiv':'inaktiv'?><?=!empty($v['expires_at'])?' · bis '.e(formatDate((string)$v['expires_at'])):''?>
<form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=(int)$v['id']?>"><button class="btn btn-small btn-ghost" name="action" value="voucher_umschalten">Umschalten</button><button class="btn btn-small btn-danger" name="action" value="voucher_loeschen">Löschen</button></form></p><?php endforeach;?>
</div>
<h2>🔥 Sonderangebote / Sale</h2>
<div class="card"><form method="post" action="shop.php">
<input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="offer_anlegen">
<label>Label<input name="label" maxlength="100" value="Sale"></label>
<label>Gilt für<select name="scope_type"><option value="category">Kategorie</option><option value="collection">Kollektion</option><option value="item">Einzel-Item (ID oder Slug)</option><option value="bundle">Bundles (Wert leer/Kollektion/Slug)</option></select></label>
<label>Wert (Kategorie/Kollektion/Item-ID/Slug)<input name="scope_value" maxlength="80" placeholder="z. B. profil, silvester, 123"></label>
<label>Rabatt %<input type="number" name="percent" min="1" max="95" value="20" required></label>
<label>Start<input type="datetime-local" name="starts_at"></label><label>Ende<input type="datetime-local" name="ends_at"></label>
<button class="btn" type="submit">Angebot anlegen</button></form>
<?php foreach($offers as $o):?><p><strong><?=e($o['label'])?></strong> -<?=(int)$o['percent']?>% · <?=e($o['scope_type'])?>: <?=e($o['scope_value'])?> · <?=!empty($o['active'])?'aktiv':'inaktiv'?>
<form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=(int)$o['id']?>"><button class="btn btn-small btn-ghost" name="action" value="offer_umschalten">Umschalten</button><button class="btn btn-small btn-danger" name="action" value="offer_loeschen">Löschen</button></form></p><?php endforeach;?>
</div>
<h2>🎡 Glücksrad-Preise</h2>
<div class="card">
<?php foreach(wheelSegments102() as $seg):?>
<form method="post" action="shop.php" class="form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="wheel_segment"><input type="hidden" name="segment_index" value="<?=(int)$seg['segment_index']?>">
<strong>Segment <?=(int)$seg['segment_index']+1?></strong>
<label>Label<input name="label" maxlength="80" value="<?=e((string)$seg['label'])?>"></label>
<label>Icon<input name="icon" maxlength="16" value="<?=e((string)$seg['icon'])?>"></label>
<label>Farbe<input type="color" name="color" value="<?=e((string)$seg['color'])?>"></label>
<label>Preis-Typ<select name="kind"><?php foreach(['points'=>'Punkte','item'=>'Festes Item','random_item'=>'Zufälliges Item','secret'=>'Secret Geschenk'] as $k=>$l):?><option value="<?=$k?>"<?=$seg['kind']===$k?' selected':''?>><?=$l?></option><?php endforeach;?></select></label>
<label>Punkte<input type="number" name="points" min="0" value="<?=(int)($seg['points']??0)?>"></label>
<label>Festes Item-ID (optional)<input type="number" name="shop_item_id" min="0" value="<?=(int)($seg['shop_item_id']??0)?>"></label>
<label>Item-Seltenheit (Zufall)<select name="rarity"><option value="">Alle</option><?php foreach(shopRarities() as $rk=>$rm):?><option value="<?=$rk?>"<?=($seg['rarity']??'')===$rk?' selected':''?>><?=e($rm['label'])?></option><?php endforeach;?></select></label>
<label>Gewicht (Chance)<input type="number" name="weight" min="1" value="<?=(int)($seg['weight']??1)?>"></label>
<label>Ersatz-Punkte bei Duplikat/kein Item<input type="number" name="fallback_points" min="0" value="<?=(int)($seg['fallback_points']??25)?>"></label>
<button class="btn btn-small" type="submit">Segment speichern</button></form><hr>
<?php endforeach;?>
<h3>🎁 Secret-Geschenk-Pool</h3>
<?php foreach($secretPool as $sp):?><p><strong><?=e($sp['label'])?></strong> · <?=e($sp['kind'])?> · Gewicht <?=(int)$sp['weight']?>
<form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="secret_loeschen"><input type="hidden" name="id" value="<?=(int)$sp['id']?>"><button class="btn btn-small btn-danger">Löschen</button></form></p><?php endforeach;?>
<form method="post" action="shop.php"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="secret_anlegen">
<label>Label<input name="label" maxlength="80" required placeholder="Secret: ..."></label>
<label>Typ<select name="kind"><option value="points">Punkte</option><option value="random_item">Zufälliges Item</option><option value="item">Festes Item</option><option value="voucher">Gutschein</option></select></label>
<label>Punkte<input type="number" name="points" min="0" value="75"></label>
<label>Festes Item-ID<input type="number" name="shop_item_id" min="0" value="0"></label>
<label>Seltenheit<select name="rarity"><option value="">Alle</option><?php foreach(shopRarities() as $rk=>$rm):?><option value="<?=$rk?>"><?=e($rm['label'])?></option><?php endforeach;?></select></label>
<label>Gewicht<input type="number" name="weight" min="1" value="10"></label>
<label>Ersatz-Punkte<input type="number" name="fallback_points" min="0" value="50"></label>
<label>Gutschein %<input type="number" name="voucher_percent" min="0" max="95" value="0"></label>
<label>Gutschein Punkte<input type="number" name="voucher_fixed" min="0" value="0"></label>
<button class="btn" type="submit">Secret-Preis anlegen</button></form>
</div>
<p class="muted">Mitglieder kaufen Items in <a href="../shop.php">shop.php</a> und können sie verschenken; gekauftes bleibt im Inventar, auch wenn das Item hier gelöscht wird.</p>
<?php admin_page_end(); ?>
