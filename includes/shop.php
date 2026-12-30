<?php
// v8.6.0: Punkte-Shop-Redesign — Kategorien, Seltenheiten, Bundles,
// atomarer Kauf/Verschenken mit Benachrichtigung, Tages-Gratis-Item,
// Beliebte/Neue Items. Baut auf shop_items/member_inventory (v7.0/v7.3)
// und den Gamification-Helfern auf; alle Funktionen defensiv, falls
// die v8.6-Spalten/Tabelle in einer alten DB noch fehlen.
declare(strict_types=1);

require_once __DIR__ . '/gamification.php';

/** Shop-Kategorien (Filter-Leiste) mit Label + Icon. */
function shopCategories(): array
{
    return [
        'alle' => ['label' => 'Alle', 'icon' => '🛍️'],
        'rahmen' => ['label' => 'Rahmen', 'icon' => '🖼️'],
        'titel' => ['label' => 'Titel', 'icon' => '🏷️'],
        'booster' => ['label' => 'Booster', 'icon' => '🚀'],
        'effekte' => ['label' => 'Effekte', 'icon' => '✨'],
        'bundles' => ['label' => 'Bundles', 'icon' => '🎁'],
        'profil' => ['label' => 'Profil', 'icon' => '👤'], // v8.7.0
    ];
}

/** Kategorie eines Items: gespeicherte Kategorie, sonst aus dem Typ. */
function shopCategoryOf(array $item): string
{
    $cat = trim((string) ($item['category'] ?? ''));
    if ($cat !== '' && isset(shopCategories()[$cat]) && $cat !== 'alle') {
        return $cat;
    }
    return match ((string) ($item['type'] ?? '')) {
        'frame', 'background' => 'rahmen',
        'title', 'custom_title', 'badge' => 'titel',
        'booster', 'freezer' => 'booster',
        'bundle' => 'bundles',
        'profile_bg', 'banner_effect', 'anim_frame', 'name_effect', 'profile_theme', 'chat_bubble', 'wall_frame', 'badge_slot', 'profile_effect', 'avatar_decoration', 'profile_overlay', 'nameplate' => 'profil',
        default => 'effekte',
    };
}

/** Seltenheiten: grau/blau/lila/gold. */
function shopRarities(): array
{
    return [
        'common' => ['label' => 'Gewöhnlich', 'color' => '#9ca3af'],
        'rare' => ['label' => 'Selten', 'color' => '#3b82f6'],
        'epic' => ['label' => 'Episch', 'color' => '#a855f7'],
        'legendary' => ['label' => 'Legendär', 'color' => '#f59e0b'],
    ];
}

function shopRarityOf(array $item): string
{
    $r = (string) ($item['rarity'] ?? 'common');
    return isset(shopRarities()[$r]) ? $r : 'common';
}

/** Alle aktiven Items inkl. Kaufzähler (Beliebtheit). */
function shopItemsWithCounts(): array
{
    if (!v70TableExists('shop_items')) {
        return [];
    }
    try {
        $sql = 'SELECT si.*, COUNT(mi.id) AS buy_count FROM {shop_items} si'
            . ' LEFT JOIN {member_inventory} mi ON mi.shop_item_id = si.id'
            . ' WHERE si.active = 1 GROUP BY si.id ORDER BY si.price ASC, si.id ASC';
        return getPDO()->query($sql)->fetchAll();
    } catch (Throwable $ex) {
        return v70ShopItems();
    }
}

/** Beliebteste Items (meiste Käufe, mind. 1). */
function shopPopularItems(array $items, int $limit = 4): array
{
    $with = array_values(array_filter($items, static fn(array $i): bool => (int) ($i['buy_count'] ?? 0) > 0));
    usort($with, static fn(array $a, array $b): int => [(int) $b['buy_count'], (int) $a['price']] <=> [(int) $a['buy_count'], (int) $b['price']]);
    return array_slice($with, 0, $limit);
}

/** Neueste Items nach Anlage-Datum. */
function shopNewItems(array $items, int $limit = 4): array
{
    $sorted = $items;
    usort($sorted, static fn(array $a, array $b): int => [(string) ($b['created_at'] ?? ''), (int) $b['id']] <=> [(string) ($a['created_at'] ?? ''), (int) $a['id']]);
    return array_slice($sorted, 0, $limit);
}

/** Weihnachts-Items (Saison Weihnachten/Winter) — dezente Sektion. */
function shopChristmasItems(array $items): array
{
    return array_values(array_filter($items, static function (array $i): bool {
        $s = mb_strtolower((string) ($i['season'] ?? ''));
        return str_contains($s, 'weihnacht') || str_contains($s, 'christmas');
    }));
}

/** Bundle-Inhalte: Slugs aus bundle_items als Item-Zeilen. */
function shopBundleContents(array $item, array $allItems): array
{
    $slugs = array_filter(array_map('trim', explode(',', (string) ($item['bundle_items'] ?? ''))));
    if ($slugs === []) {
        return [];
    }
    $bySlug = [];
    foreach ($allItems as $i) {
        if (isset($i['slug'])) { $bySlug[(string) $i['slug']] = $i; }
    }
    $out = [];
    foreach ($slugs as $slug) {
        if (isset($bySlug[$slug])) {
            $out[] = $bySlug[$slug];
        }
    }
    return $out;
}

/**
 * Tages-Gratis-Belohnung (rotiert deterministisch nach Datum):
 * Punkte oder ein günstiges Item; schon besessene Items werden
 * durch Punkte ersetzt, damit sich das Abholen immer lohnt.
 */
function shopDailyReward(int $memberId, ?string $date = null): array
{
    $date = $date ?? date('Y-m-d');
    $pool = [
        ['kind' => 'points', 'points' => 25, 'label' => '25 Punkte', 'icon' => '🪙'],
        ['kind' => 'item', 'slug' => 'streak-freezer', 'points' => 30, 'label' => 'Streak-Freezer', 'icon' => '🧊'],
        ['kind' => 'points', 'points' => 40, 'label' => '40 Punkte', 'icon' => '🪙'],
        ['kind' => 'item', 'slug' => 'emoji-pack-starter', 'points' => 50, 'label' => 'Emoji-Pack Starter', 'icon' => '😀'],
        ['kind' => 'points', 'points' => 60, 'label' => '60 Punkte', 'icon' => '💰'],
        ['kind' => 'item', 'slug' => 'farbe-tuerkis', 'points' => 40, 'label' => 'Namensfarbe Türkis', 'icon' => '🎨'],
        ['kind' => 'points', 'points' => 100, 'label' => '100 Punkte', 'icon' => '💎'],
    ];
    $idx = (int) (crc32($date) % count($pool));
    if ($idx < 0) {
        $idx += count($pool);
    }
    $reward = $pool[$idx];
    $reward['date'] = $date;
    if ($reward['kind'] === 'item') {
        $stmt = getPDO()->prepare('SELECT * FROM {shop_items} WHERE slug = :s AND active = 1 LIMIT 1');
        $stmt->execute([':s' => $reward['slug']]);
        $item = $stmt->fetch();
        if ($item === false) {
            $reward = ['kind' => 'points', 'points' => $reward['points'], 'label' => $reward['points'] . ' Punkte', 'icon' => '🪙', 'date' => $date];
        } else {
            $reward['item'] = $item;
            // Verbrauchbares (Freezer) darf man immer bekommen; sonst
            // bei Besitz auf Punkte ausweichen.
            if ((string) $item['type'] !== 'freezer') {
                $own = getPDO()->prepare('SELECT COUNT(*) FROM {member_inventory} WHERE member_id = :m AND shop_item_id = :i');
                $own->execute([':m' => $memberId, ':i' => (int) $item['id']]);
                if ((int) $own->fetchColumn() > 0) {
                    $reward = ['kind' => 'points', 'points' => $reward['points'], 'label' => $reward['points'] . ' Punkte', 'icon' => '🪙', 'date' => $date];
                }
            }
        }
    }
    return $reward;
}

/** Hat das Mitglied das Tages-Gratis heute schon abgeholt? */
function shopDailyClaimed(int $memberId, ?string $date = null): bool
{
    if (!v70TableExists('shop_daily_claims')) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {shop_daily_claims} WHERE member_id = :m AND claim_date = :d');
        $stmt->execute([':m' => $memberId, ':d' => $date ?? date('Y-m-d')]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Tages-Gratis abholen — genau 1x pro Tag (Unique-Index + Transaktion). */
function shopClaimDaily(int $memberId): array
{
    if (!v70TableExists('shop_daily_claims')) {
        return ['ok' => false, 'error' => 'Das Tages-Gratis ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $reward = shopDailyReward($memberId);
    try {
        $pdo->beginTransaction();
        // Claim-Zeile zuerst: der Unique-Index (member_id, claim_date)
        // macht Doppel-Abholen auch bei parallelen Klicks unmöglich.
        $pdo->prepare('INSERT INTO {shop_daily_claims} (member_id, claim_date, reward_kind, reward_value, shop_item_id) VALUES (:m, :d, :k, :v, :i)')
            ->execute([
                ':m' => $memberId,
                ':d' => $reward['date'],
                ':k' => $reward['kind'],
                ':v' => $reward['kind'] === 'points' ? (string) $reward['points'] : (string) $reward['slug'],
                ':i' => isset($reward['item']) ? (int) $reward['item']['id'] : null,
            ]);
        if ($reward['kind'] === 'points') {
            $pdo->prepare('UPDATE {members} SET points = points + :p WHERE id = :m')->execute([':p' => (int) $reward['points'], ':m' => $memberId]);
            $pdo->prepare('INSERT INTO {points_log} (member_id, action, points, ref_key) VALUES (:m, :a, :p, :r)')
                ->execute([':m' => $memberId, ':a' => 'shop_tages_gratis', ':p' => (int) $reward['points'], ':r' => 'shop-daily-' . $reward['date']]);
        } else {
            $item = $reward['item'];
            if ((string) $item['type'] === 'freezer') {
                $pdo->prepare('UPDATE {members} SET streak_freezer = streak_freezer + 1 WHERE id = :m')->execute([':m' => $memberId]);
            }
            $pdo->prepare('INSERT INTO {member_inventory} (member_id, shop_item_id, gifted_by, is_active) VALUES (:m, :i, NULL, 0)')
                ->execute([':m' => $memberId, ':i' => (int) $item['id']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Dein Tages-Gratis hast du heute schon abgeholt — morgen gibt es das nächste!'];
    }
    return ['ok' => true, 'msg' => '🎁 Tages-Gratis abgeholt: ' . $reward['label'] . '!'];
}

/**
 * Item atomar kaufen oder verschenken (v8.6): Punkte-Abzug nur bei
 * ausreichendem Guthaben (bedingtes UPDATE in Transaktion), Bundles
 * packen alle Inhalte aus, Beschenkte bekommen eine Benachrichtigung.
 */
function shopPurchase(int $buyerId, int $itemId, ?string $giftToUsername = null, string $voucherCode = ''): array
{
    $item = v70ShopItem($itemId);
    if ($item === null) {
        return ['ok' => false, 'error' => 'Dieses Item gibt es nicht.'];
    }
    // v8.8.0: Limitierte Items nach Ablauf serverseitig sperren
    // (gekaufte Items bleiben im Inventar nutzbar).
    if (!shopItemAvailable($item)) {
        return ['ok' => false, 'error' => shopItemStockLeft($item)===0 ? 'Dieses limitierte Item ist ausverkauft.' : 'Dieses limitierte Item ist leider abgelaufen und nicht mehr kaufbar.'];
    }
    $pdo = getPDO();
    $ownerId = $buyerId;
    $giftedBy = null;
    if ($giftToUsername !== null && trim($giftToUsername) !== '') {
        $gift = getMemberByUsername(trim($giftToUsername));
        if ($gift === null || (string) ($gift['status'] ?? 'active') !== 'active') {
            return ['ok' => false, 'error' => 'Das Mitglied „' . trim($giftToUsername) . '“ gibt es nicht.'];
        }
        if ((int) $gift['id'] === $buyerId) {
            return ['ok' => false, 'error' => 'An dich selbst kannst du nichts verschenken — kauf es einfach normal.'];
        }
        $ownerId = (int) $gift['id'];
        $giftedBy = $buyerId;
    }

    // Bundle-Inhalte auflösen (Bundle selbst landet auch im Inventar,
    // damit „gekauft“/Beliebtheit stimmen).
    $contents = [];
    if ((string) $item['type'] === 'bundle') {
        $contents = shopBundleContents($item, v70ShopItems(false));
        if ($contents === []) {
            return ['ok' => false, 'error' => 'Dieses Bundle ist aktuell nicht verfügbar.'];
        }
    }
    $deliver = array_merge([$item], $contents);
    $sale = shopSalePrice($item); $price = (int)$sale['new']; $voucher=null; $voucherDiscount=0;
    if (trim($voucherCode)!=='') {
        $voucher=shopVoucherByCode($voucherCode);
        if($voucher===null)return ['ok'=>false,'error'=>'Dieser Gutschein-Code ist ungültig.'];
        $vd=shopVoucherDiscount($voucher,$item,$price,$buyerId);
        if(!$vd['ok'])return $vd;
        $voucherDiscount=(int)$vd['discount'];$price=(int)$vd['price'];
    }

    try {
        $pdo->beginTransaction();
        // Käufer-Zeile sperren, damit parallele Käufe nicht überziehen.
        $lock = $pdo->prepare('SELECT points FROM {members} WHERE id = :m FOR UPDATE');
        $lock->execute([':m' => $buyerId]);
        $balance = (int) ($lock->fetchColumn() ?: 0);
        if ($balance < $price) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Nicht genug Punkte für dieses Item (du hast ' . $balance . ', es kostet ' . $price . ').'];
        }
        // Besitz-Prüfung für nicht verbrauchbare Items (Bundle: Inhalte,
        // die man schon hat, werden übersprungen statt doppelt zu landen).
        $ownStmt = $pdo->prepare('SELECT COUNT(*) FROM {member_inventory} WHERE member_id = :m AND shop_item_id = :i');
        $toDeliver = [];
        foreach ($deliver as $d) {
            $consumable = in_array((string) $d['type'], ['freezer', 'booster'], true);
            if (!$consumable) {
                $ownStmt->execute([':m' => $ownerId, ':i' => (int) $d['id']]);
                if ((int) $ownStmt->fetchColumn() > 0) {
                    if ((int) $d['id'] === $itemId && (string) $item['type'] !== 'bundle') {
                        $pdo->rollBack();
                        return ['ok' => false, 'error' => ($giftedBy !== null ? 'Dieses Item hat das Mitglied schon.' : 'Dieses Item hast du schon gekauft — du findest es in deinem Inventar.')];
                    }
                    continue;
                }
            }
            $toDeliver[] = $d;
        }
        if ($toDeliver === []) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Alle Inhalte hast du schon — nichts zu kaufen.'];
        }
        // Atomarer Abzug: nur wenn Guthaben reicht.
        $deduct = $pdo->prepare('UPDATE {members} SET points = points - :p WHERE id = :m AND points >= :p2');
        $deduct->execute([':p' => $price, ':m' => $buyerId, ':p2' => $price]);
        if ($deduct->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Nicht genug Punkte für dieses Item.'];
        }
        if (isset($item['stock_total']) && $item['stock_total']!==null && $item['stock_total']!=='') {
            $st=$pdo->prepare('UPDATE {shop_items} SET stock_sold=stock_sold+1 WHERE id=:i AND stock_sold<stock_total');$st->execute([':i'=>$itemId]);
            if($st->rowCount()!==1){$pdo->rollBack();return ['ok'=>false,'error'=>'Dieses limitierte Item ist gerade ausverkauft.'];}
        }
        if ($voucher!==null) {
            $vu=$pdo->prepare('UPDATE {shop_vouchers} SET used_count=used_count+1 WHERE id=:v AND active=1 AND (max_uses=0 OR used_count<max_uses)');$vu->execute([':v'=>(int)$voucher['id']]);
            if($vu->rowCount()!==1){$pdo->rollBack();return ['ok'=>false,'error'=>'Dieser Gutschein ist bereits aufgebraucht.'];}
            // Re-check per-user inside transaction
            if((int)$voucher['max_per_user']>0){$rc=$pdo->prepare('SELECT COUNT(*) FROM {shop_voucher_redemptions} WHERE voucher_id=:v AND member_id=:m');$rc->execute([':v'=>(int)$voucher['id'],':m'=>$buyerId]);if((int)$rc->fetchColumn()>=(int)$voucher['max_per_user']){$pdo->rollBack();return ['ok'=>false,'error'=>'Du hast diesen Gutschein schon eingelöst.'];}}
            $pdo->prepare('INSERT INTO {shop_voucher_redemptions} (voucher_id,member_id,shop_item_id,discount_points) VALUES (:v,:m,:i,:d)')->execute([':v'=>(int)$voucher['id'],':m'=>$buyerId,':i'=>$itemId,':d'=>$voucherDiscount]);
        }
        $pdo->prepare('INSERT INTO {points_log} (member_id, action, points, ref_key) VALUES (:m, :a, :p, :r)')
            ->execute([':m' => $buyerId, ':a' => 'shop_kauf', ':p' => -$price, ':r' => 'shop-' . $itemId . '-' . $buyerId . '-' . time() . '-' . bin2hex(random_bytes(3))]);

        foreach ($toDeliver as $d) {
            $type = (string) $d['type'];
            if ($type === 'freezer') {
                $pdo->prepare('UPDATE {members} SET streak_freezer = streak_freezer + 1 WHERE id = :m')->execute([':m' => $ownerId]);
            } elseif ($type === 'booster') {
                if (v70ColumnExists('members', 'booster_until')) {
                    $pdo->prepare('UPDATE {members} SET booster_until = CASE WHEN booster_until IS NOT NULL AND booster_until > NOW() THEN booster_until + INTERVAL 24 HOUR ELSE NOW() + INTERVAL 24 HOUR END WHERE id = :m')->execute([':m' => $ownerId]);
                }
            } elseif ($type === 'badge') {
                $badgeStmt = $pdo->prepare('SELECT id FROM {badges} WHERE slug = :s LIMIT 1');
                $badgeStmt->execute([':s' => (string) $d['value']]);
                $badgeId = (int) ($badgeStmt->fetchColumn() ?: 0);
                if ($badgeId > 0) {
                    $pdo->prepare('INSERT IGNORE INTO {member_badges} (member_id, badge_id) VALUES (:m, :b)')->execute([':m' => $ownerId, ':b' => $badgeId]);
                }
            }
            $pdo->prepare('INSERT INTO {member_inventory} (member_id, shop_item_id, gifted_by, is_active) VALUES (:m, :i, :g, 0)')
                ->execute([':m' => $ownerId, ':i' => (int) $d['id'], ':g' => $giftedBy]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Kauf fehlgeschlagen — bitte noch einmal versuchen.'];
    }

    foreach ($toDeliver as $d) { shopWishlistMarkFulfilled($ownerId, (int) $d['id'], $buyerId); }
    if ($giftedBy !== null && function_exists('notifyMember')) {
        $buyerStmt = $pdo->prepare('SELECT id, username, display_name, status FROM {members} WHERE id = :m LIMIT 1');
        $buyerStmt->execute([':m' => $buyerId]);
        $buyer = $buyerStmt->fetch() ?: [];
        $buyerName = (string) ($buyer['display_name'] ?? $buyer['username'] ?? 'Ein Mitglied');
        notifyMember($ownerId, 'shop_gift', $buyerId, $itemId, '🎁 ' . $buyerName . ' hat dir „' . (string) $item['name'] . '“ aus dem Punkte-Shop geschenkt!', 'shop.php');
    }
    v70MarkQuestDone($ownerId, 'shop');
    v70CheckBadges($ownerId);
    $what = (string) $item['type'] === 'bundle' ? 'Bundle „' . (string) $item['name'] . '“' : '„' . (string) $item['name'] . '“';
    $extra=($sale['percent']>0?' Sale -'.$sale['percent'].'%':'').($voucherDiscount>0?', Gutschein -'.$voucherDiscount.' Punkte':'');
    return ['ok' => true, 'price'=>$price,'old_price'=>(int)$sale['old'],'discount'=>$voucherDiscount,'msg' => $what . ' für '.$price.' Punkte gekauft'.$extra . ($giftedBy !== null ? ' und verschenkt 🎁' : ' — du findest es in deinem Inventar') . '.'];
}

/** Mitglieder für die Geschenk-Suche (aktiv, ohne einen selbst). */
function shopGiftCandidates(int $exceptId, int $limit = 200): array
{
    try {
        $stmt = getPDO()->prepare("SELECT id, username, display_name, status FROM {members} WHERE status = 'active' AND id <> :m ORDER BY display_name ASC LIMIT :lim");
        $stmt->bindValue(':m', $exceptId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows=$stmt->fetchAll();
        if(function_exists('privacyFilterRows'))$rows=privacyFilterRows(['id'=>$exceptId,'status'=>'active'],$rows,'id','privacy_search');
        return array_map(fn($r)=>['username'=>$r['username'],'display_name'=>$r['display_name']],$rows);
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= v8.8.0 Discord-Profil-Shop ================= */

/** Shop-Tabs wie Discords Profil-Shop. */
function shopTabs(): array
{
    return [
        'start' => ['label' => 'Start', 'icon' => '🏠'],
        'dekorationen' => ['label' => 'Avatar-Dekorationen', 'icon' => '🎀'],
        'effekte' => ['label' => 'Profil-Effekte', 'icon' => '✨'],
        'namensschilder' => ['label' => 'Namensschilder', 'icon' => '🪪'],
        'bundles' => ['label' => 'Bundles', 'icon' => '🎁'],
        'saison' => ['label' => 'Saison / Limitiert', 'icon' => '⏳'],
    ];
}

/** Kollektionen (Reihen auf der Start-Seite). */
function shopCollections(): array
{
    return [
        'weihnachten' => ['label' => 'Weihnachten', 'icon' => '🎄'],
        'galaxie' => ['label' => 'Galaxie', 'icon' => '🪐'],
        'neon' => ['label' => 'Neon', 'icon' => '💜'],
        'natur' => ['label' => 'Natur', 'icon' => '🌿'],
        'gaming' => ['label' => 'Gaming', 'icon' => '🎮'],
        'silvester' => ['label' => 'Silvester', 'icon' => '🎆'],
        'valentin' => ['label' => 'Valentin', 'icon' => '💘'],
        'ostern' => ['label' => 'Ostern', 'icon' => '🐰'],
        'sommer' => ['label' => 'Sommer', 'icon' => '☀️'],
        'halloween' => ['label' => 'Halloween', 'icon' => '🎃'],
    ];
}

/** Ist ein limitiertes Item abgelaufen? (Ohne limited_until: nie.) */
function shopItemExpired(array $item, ?int $now = null): bool
{
    $until = trim((string) ($item['limited_until'] ?? ''));
    if ($until === '') {
        return false;
    }
    $ts = strtotime($until);
    return $ts !== false && $ts < ($now ?? time());
}

/** Items eines Tabs (Start = alle, Saison = limitiert/Saison). */
function shopTabItems(array $items, string $tab): array
{
    return array_values(array_filter($items, static function (array $i) use ($tab): bool {
        $type = (string) ($i['type'] ?? '');
        return match ($tab) {
            'dekorationen' => $type === 'avatar_decoration',
            'effekte' => in_array($type, ['profile_overlay', 'profile_effect', 'banner_effect', 'glow', 'chat_effect', 'animated_color', 'name_effect'], true),
            'namensschilder' => $type === 'nameplate',
            'bundles' => $type === 'bundle',
            'saison' => trim((string) ($i['limited_until'] ?? '')) !== '' || trim((string) ($i['season'] ?? '')) !== '',
            default => true,
        };
    }));
}

/** Featured-Items fürs Hero-Banner (nicht abgelaufen zuerst). */
function shopFeaturedItems(array $items, int $limit = 8): array
{
    $featured = array_values(array_filter($items, static fn(array $i): bool => (int) ($i['featured'] ?? 0) === 1 && !shopItemExpired($i)));
    if ($featured === []) {
        $featured = array_values(array_filter($items, static fn(array $i): bool => trim((string) ($i['limited_until'] ?? '')) !== '' && !shopItemExpired($i)));
    }
    return array_slice($featured, 0, $limit);
}

/** Items einer Kollektion. */
function shopCollectionItems(array $items, string $collection): array
{
    return array_values(array_filter($items, static fn(array $i): bool => (string) ($i['collection'] ?? '') === $collection));
}

/** Bundle-Ersparnis gegenüber Einzelkauf (0, wenn kein Bundle). */
function shopBundleSavings(array $item, array $allItems): int
{
    if ((string) ($item['type'] ?? '') !== 'bundle') {
        return 0;
    }
    $sum = 0;
    foreach (shopBundleContents($item, $allItems) as $c) {
        $sum += (int) $c['price'];
    }
    return max(0, $sum - (int) $item['price']);
}

/** Wunschlisten-Item-IDs eines Mitglieds (item_id => true). */
function shopWishlistIds(int $memberId): array
{
    if (!v70TableExists('shop_wishlist')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT item_id FROM {shop_wishlist} WHERE member_id = :m');
        $stmt->execute([':m' => $memberId]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['item_id']] = true;
        }
        return $out;
    } catch (Throwable $ex) {
        return [];
    }
}

/** Wunschliste umschalten. Rückgabe: ['ok','wished','msg'|'error']. */
function shopWishlistToggle(int $memberId, int $itemId): array
{
    if (!v70TableExists('shop_wishlist')) {
        return ['ok' => false, 'error' => 'Die Wunschliste ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $item = v70ShopItem($itemId);
    if ($item === null) {
        return ['ok' => false, 'error' => 'Dieses Item gibt es nicht.'];
    }
    try {
        $pdo = getPDO();
        $del = $pdo->prepare('DELETE FROM {shop_wishlist} WHERE member_id = :m AND item_id = :i');
        $del->execute([':m' => $memberId, ':i' => $itemId]);
        if ($del->rowCount() > 0) {
            return ['ok' => true, 'wished' => false, 'msg' => '„' . (string) $item['name'] . '“ von der Wunschliste entfernt.'];
        }
        $pdo->prepare('INSERT IGNORE INTO {shop_wishlist} (member_id, item_id) VALUES (:m, :i)')
            ->execute([':m' => $memberId, ':i' => $itemId]);
        return ['ok' => true, 'wished' => true, 'msg' => '„' . (string) $item['name'] . '“ auf deine Wunschliste gesetzt ❤️'];
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Wunschliste konnte nicht gespeichert werden.'];
    }
}

/* ================= v10.3.7 Punkte-Shop-Wunschliste ================= */
function shopWishlistPriorities(): array { return [1=>'🔥 Top-Wunsch',2=>'❤️ Wunsch',3=>'💭 Irgendwann']; }
function shopWishlistColumnExists(string $col): bool { return function_exists('v70ColumnExists') && v70ColumnExists('shop_wishlist',$col); }
function shopWishlistItems(int $memberId,string $sort='priority',bool $includeFulfilled=false): array {
    if(!v70TableExists('shop_wishlist'))return [];
    $hasPriority=shopWishlistColumnExists('priority'); $hasOrder=shopWishlistColumnExists('sort_order'); $hasFulfilled=shopWishlistColumnExists('fulfilled_at');
    $order=match($sort){
      'added'=>'w.created_at DESC,w.id DESC',
      'oldest'=>'w.created_at ASC,w.id ASC',
      'price_asc'=>'si.price ASC,w.id ASC',
      'price_desc'=>'si.price DESC,w.id ASC',
      'name'=>'si.name ASC,w.id ASC',
      default=>($hasPriority?'w.priority ASC,':'').($hasOrder?'w.sort_order ASC,':'').'w.created_at ASC,w.id ASC'
    };
    try{
      $sql='SELECT si.*,w.id AS wishlist_id,w.created_at AS wished_at'
        .($hasPriority?',w.priority AS wish_priority':',2 AS wish_priority')
        .($hasOrder?',w.sort_order AS wish_sort_order':',0 AS wish_sort_order')
        .($hasFulfilled?',w.fulfilled_at,w.fulfilled_by':',NULL AS fulfilled_at,NULL AS fulfilled_by')
        .' FROM {shop_wishlist} w JOIN {shop_items} si ON si.id=w.item_id WHERE w.member_id=:m AND si.active=1'
        .($hasFulfilled&&!$includeFulfilled?' AND w.fulfilled_at IS NULL':'')
        .' ORDER BY '.($hasFulfilled?'w.fulfilled_at IS NOT NULL ASC,':'').$order;
      $st=getPDO()->prepare($sql);$st->execute([':m'=>$memberId]);$rows=$st->fetchAll()?:[];
      foreach($rows as &$r){$sale=shopSalePrice($r);$r['wish_price']=(int)$sale['new'];$r['wish_old_price']=(int)$sale['old'];$r['wish_sale_percent']=(int)$sale['percent'];}
      return $rows;
    }catch(Throwable $e){return [];}
}
function shopWishlistCount(int $memberId,bool $includeFulfilled=false): int { return count(shopWishlistItems($memberId,'priority',$includeFulfilled)); }
function shopWishlistSetPriority(int $memberId,int $itemId,int $priority): array {
    if(!shopWishlistColumnExists('priority'))return ['ok'=>false,'error'=>'Wunschlisten-Priorität ist noch nicht eingerichtet (Migration fehlt).'];
    $priority=max(1,min(3,$priority));
    try{$st=getPDO()->prepare('UPDATE {shop_wishlist} SET priority=:p WHERE member_id=:m AND item_id=:i AND fulfilled_at IS NULL');$st->execute([':p'=>$priority,':m'=>$memberId,':i'=>$itemId]);
      return $st->rowCount()>0?['ok'=>true,'msg'=>'Priorität gespeichert: '.shopWishlistPriorities()[$priority]]:['ok'=>false,'error'=>'Dieses Item steht nicht auf deiner offenen Wunschliste.'];
    }catch(Throwable $e){return ['ok'=>false,'error'=>'Priorität konnte nicht gespeichert werden.'];}
}
function shopWishlistMove(int $memberId,int $itemId,string $direction): array {
    if(!shopWishlistColumnExists('sort_order'))return ['ok'=>false,'error'=>'Wunschlisten-Sortierung ist noch nicht eingerichtet (Migration fehlt).'];
    $items=shopWishlistItems($memberId,'priority');$idx=null;
    foreach($items as $i=>$it)if((int)$it['id']===$itemId){$idx=$i;break;}
    if($idx===null)return ['ok'=>false,'error'=>'Dieses Item steht nicht auf deiner offenen Wunschliste.'];
    $swap=$direction==='up'?$idx-1:$idx+1;
    if($swap<0||$swap>=count($items))return ['ok'=>true,'msg'=>'Schon ganz '.($direction==='up'?'oben':'unten').'.'];
    // Reihenfolge normalisieren, dann Nachbarn tauschen (Priorität bleibt führend).
    try{$pdo=getPDO();$pdo->beginTransaction();
      foreach($items as $i=>$it)$pdo->prepare('UPDATE {shop_wishlist} SET sort_order=:s WHERE member_id=:m AND item_id=:i')->execute([':s'=>($i+1)*10,':m'=>$memberId,':i'=>(int)$it['id']]);
      $pdo->prepare('UPDATE {shop_wishlist} SET sort_order=:s WHERE member_id=:m AND item_id=:i')->execute([':s'=>($swap+1)*10,':m'=>$memberId,':i'=>$itemId]);
      $pdo->prepare('UPDATE {shop_wishlist} SET sort_order=:s WHERE member_id=:m AND item_id=:i')->execute([':s'=>($idx+1)*10,':m'=>$memberId,':i'=>(int)$items[$swap]['id']]);
      $pdo->commit();return ['ok'=>true,'msg'=>'Wunschliste neu sortiert.'];
    }catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();return ['ok'=>false,'error'=>'Sortierung konnte nicht gespeichert werden.'];}
}
function shopWishlistMarkFulfilled(int $memberId,int $itemId,int $byId): void {
    if(!shopWishlistColumnExists('fulfilled_at'))return;
    try{getPDO()->prepare('UPDATE {shop_wishlist} SET fulfilled_at=NOW(),fulfilled_by=:b WHERE member_id=:m AND item_id=:i AND fulfilled_at IS NULL')->execute([':b'=>$byId,':m'=>$memberId,':i'=>$itemId]);}catch(Throwable $e){}
}
function shopWishlistGift(int $buyerId,int $targetId,int $itemId): array {
    if($buyerId===$targetId)return ['ok'=>false,'error'=>'Deine eigenen Wünsche kannst du normal im Shop kaufen.'];
    $found=false;foreach(shopWishlistItems($targetId) as $it)if((int)$it['id']===$itemId){$found=true;break;}
    if(!$found)return ['ok'=>false,'error'=>'Dieser Wunsch ist nicht mehr offen oder nicht sichtbar.'];
    $target=null;try{$st=getPDO()->prepare("SELECT username FROM {members} WHERE id=:m AND status='active' LIMIT 1");$st->execute([':m'=>$targetId]);$target=$st->fetch();}catch(Throwable $e){}
    if(!$target)return ['ok'=>false,'error'=>'Dieses Mitglied gibt es nicht.'];
    $res=shopPurchase($buyerId,$itemId,(string)$target['username']);
    if(!empty($res['ok'])){$res['msg'].=' Der Wunsch wurde als erfüllt markiert 🎉';}
    return $res;
}
function shopWishlistCardHtml(array $it,array $opts=[]): void {
    $owner=!empty($opts['owner']);$formAction=(string)($opts['form_action']??'');$formAttr=$formAction!==''?' action="'.e($formAction).'"':'';$viewerPoints=(int)($opts['viewer_points']??0);$targetUsername=(string)($opts['target_username']??'');
    $fulfilled=!empty($it['fulfilled_at']);$expired=shopItemExpired($it);$price=(int)($it['wish_price']??$it['price']);
    $rarity=shopRarities()[shopRarityOf($it)]??['label'=>'','color'=>'#999'];
    echo '<article class="wishlist-card'.($fulfilled?' is-fulfilled':'').'">';
    echo '<div class="wishlist-card-icon" aria-hidden="true">'.e(trim((string)($it['icon']??''))!==''?(string)$it['icon']:'🎁').'</div>';
    echo '<div class="wishlist-card-main"><h3>'.e((string)$it['name']).'</h3>';
    echo '<p class="muted small"><span style="color:'.e((string)$rarity['color']).'">● '.e((string)$rarity['label']).'</span> · '.e(shopWishlistPriorities()[(int)($it['wish_priority']??2)]??'❤️ Wunsch').' · seit '.e(formatDate((string)($it['wished_at']??''))).'</p>';
    if(trim((string)($it['description']??''))!=='')echo '<p class="muted small">'.e((string)$it['description']).'</p>';
    echo '<p class="wishlist-price">🪙 '.number_format($price,0,',','.').' Punkte';
    if((int)($it['wish_sale_percent']??0)>0)echo ' <s>'.number_format((int)$it['wish_old_price'],0,',','.').'</s> <span class="shop-sale-badge">-'.(int)$it['wish_sale_percent'].'%</span>';
    if($expired)echo ' <span class="shop-expired">abgelaufen</span>';
    if($fulfilled)echo ' <strong class="wishlist-fulfilled">✅ Erfüllt</strong>';
    echo '</p></div><div class="wishlist-card-actions">';
    if($owner){
      if(!$fulfilled){
        echo '<form method="post"'.$formAttr.' class="wishlist-inline"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="priority"><input type="hidden" name="item_id" value="'.(int)$it['id'].'"><label class="sr-only" for="wish-prio-'.(int)$it['id'].'">Priorität</label><select id="wish-prio-'.(int)$it['id'].'" name="priority" onchange="this.form.submit()">';
        foreach(shopWishlistPriorities() as $pv=>$pl)echo '<option value="'.$pv.'"'.((int)($it['wish_priority']??2)===$pv?' selected':'').'>'.e($pl).'</option>';
        echo '</select></form>';
        echo '<span class="wishlist-move"><form method="post" class="wishlist-inline"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="move"><input type="hidden" name="item_id" value="'.(int)$it['id'].'"><button class="btn btn-small btn-ghost" name="direction" value="up" title="Nach oben" aria-label="Nach oben">↑</button><button class="btn btn-small btn-ghost" name="direction" value="down" title="Nach unten" aria-label="Nach unten">↓</button></form></span>';
      }
      echo '<form method="post"'.$formAttr.' class="wishlist-inline"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="remove"><input type="hidden" name="item_id" value="'.(int)$it['id'].'"><button class="btn btn-small btn-ghost" type="submit">'.($fulfilled?'Aus Liste entfernen':'❤️ Entfernen').'</button></form>';
    } elseif(!$fulfilled && $targetUsername!==''){
      $disabled=$expired||$viewerPoints<$price;
      echo '<form method="post" action="wunschliste.php?user='.e(urlencode($targetUsername)).'" onsubmit="return confirm(\'Diesen Wunsch für '.$price.' Punkte schenken?\')"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="gift"><input type="hidden" name="item_id" value="'.(int)$it['id'].'"><button class="btn btn-small" type="submit"'.($disabled?' disabled title="'.($expired?'Abgelaufen':'Nicht genug Punkte').'"':'').'>🎁 Wunsch schenken</button></form>';
      if(!$expired&&$viewerPoints<$price)echo '<span class="muted small">Dir fehlen '.number_format($price-$viewerPoints,0,',','.').' Punkte</span>';
    }
    echo '</div></article>';
}

/* ================= v10.2.0 Angebote/Gutscheine/Bestand ================= */
function shopCollections102(): array { return shopCollections(); }
function shopItemStockLeft(array $item): ?int {
    if (!isset($item['stock_total']) || $item['stock_total']===null || $item['stock_total']==='') return null;
    return max(0,(int)$item['stock_total']-(int)($item['stock_sold']??0));
}
function shopItemAvailable(array $item): bool {
    if (shopItemExpired($item)) return false;
    if (!empty($item['starts_at']) && strtotime((string)$item['starts_at'])>time()) return false;
    $left=shopItemStockLeft($item); return $left===null||$left>0;
}
function shopActiveOffers(): array {
    static $cache=null; if($cache!==null)return $cache; $cache=[];
    if(!v70TableExists('shop_offers'))return $cache;
    try{$cache=getPDO()->query("SELECT * FROM {shop_offers} WHERE active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW()) ORDER BY percent DESC")->fetchAll()?:[];}catch(Throwable $e){}
    return $cache;
}
function shopBestOffer(array $item): ?array {
    $best=null;
    foreach(shopActiveOffers() as $o){
        $match=match((string)$o['scope_type']){
            'item'=>(string)$o['scope_value']===(string)$item['id']||(string)$o['scope_value']===(string)($item['slug']??''),
            'category'=>(string)$o['scope_value']===shopCategoryOf($item),
            'collection'=>(string)$o['scope_value']===(string)($item['collection']??''),
            'bundle'=>(string)($item['type']??'')==='bundle'&&((string)$o['scope_value']===''||(string)$o['scope_value']===(string)($item['collection']??'')||(string)$o['scope_value']===(string)($item['slug']??'')),
            default=>false};
        if($match&&($best===null||(int)$o['percent']>(int)$best['percent']))$best=$o;
    }
    return $best;
}
function shopSalePrice(array $item): array {
    $old=(int)$item['price'];$offer=shopBestOffer($item);$percent=$offer?max(0,min(95,(int)$offer['percent'])):0;
    $new=$percent>0?max(0,(int)floor($old*(100-$percent)/100)):$old;
    return ['old'=>$old,'new'=>$new,'percent'=>$percent,'offer'=>$offer];
}
function shopVoucherByCode(string $code): ?array {
    $code=strtoupper(trim($code)); if($code===''||!v70TableExists('shop_vouchers'))return null;
    try{$s=getPDO()->prepare('SELECT * FROM {shop_vouchers} WHERE UPPER(code)=:c LIMIT 1');$s->execute([':c'=>$code]);$r=$s->fetch();return $r?:null;}catch(Throwable $e){return null;}
}
function shopVoucherDiscount(array $voucher,array $item,int $price,int $buyerId): array {
    if(empty($voucher['active']))return ['ok'=>false,'error'=>'Dieser Gutschein ist nicht aktiv.'];
    if(!empty($voucher['expires_at'])&&strtotime((string)$voucher['expires_at'])<time())return ['ok'=>false,'error'=>'Dieser Gutschein ist abgelaufen.'];
    if($price<(int)$voucher['min_points'])return ['ok'=>false,'error'=>'Gutschein erst ab '.(int)$voucher['min_points'].' Punkten einlösbar.'];
    if((string)$voucher['category']!==''&&(string)$voucher['category']!==shopCategoryOf($item))return ['ok'=>false,'error'=>'Gutschein gilt nicht für diese Kategorie.'];
    if((int)$voucher['max_uses']>0&&(int)$voucher['used_count']>=(int)$voucher['max_uses'])return ['ok'=>false,'error'=>'Dieser Gutschein ist bereits aufgebraucht.'];
    if((int)$voucher['max_per_user']>0&&v70TableExists('shop_voucher_redemptions')){
        $s=getPDO()->prepare('SELECT COUNT(*) FROM {shop_voucher_redemptions} WHERE voucher_id=:v AND member_id=:m');$s->execute([':v'=>(int)$voucher['id'],':m'=>$buyerId]);
        if((int)$s->fetchColumn()>=(int)$voucher['max_per_user'])return ['ok'=>false,'error'=>'Du hast diesen Gutschein schon eingelöst.'];
    }
    $discount=(string)$voucher['discount_type']==='percent'?(int)floor($price*max(0,min(95,(int)$voucher['discount_value']))/100):min($price,(int)$voucher['discount_value']);
    return ['ok'=>true,'discount'=>$discount,'price'=>max(0,$price-$discount)];
}
