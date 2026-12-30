<?php
// v7.0: Gamification + Wall & Community — zentrale Helfer.
// Punkte-Shop, Haustiere, Glücksrad, Mini-Spiele, Badges, Login-Streak,
// Tagesaufgaben, Onboarding, Stories, Reaktionen, Entwürfe, Merken,
// Forum-Voting/Beste Antwort/Abos, LFG, Umfragen, Wettbewerbe, Changelog,
// Regel-Bestätigung, Daten-Export. Alle Funktionen sind defensiv:
// Fehlt eine v7.0-Tabelle (alte DB ohne Migration), liefern sie leere
// Werte bzw. false zurück, statt eine Seite zu brechen.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/points.php';

/** Existiert eine Tabelle (mit Prefix)? */
function v70TableExists(string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }
    try {
        getPDO()->query('SELECT 1 FROM {' . $table . '} LIMIT 1');
        $cache[$table] = true;
    } catch (Throwable $ex) {
        $cache[$table] = false;
    }
    return $cache[$table];
}

/** Existiert eine Spalte in einer Tabelle (mit Prefix)? */
function v70ColumnExists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        // Hinweis: SHOW COLUMNS ... LIKE ? geht NICHT mit echten Prepared
        // Statements (MariaDB lehnt Platzhalter in SHOW ab) — deshalb
        // INFORMATION_SCHEMA mit gebundenen Parametern.
        $realTable = (defined('DB_PREFIX') ? (string) DB_PREFIX : '') . $table;
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
        $stmt->execute([':t' => $realTable, ':c' => $column]);
        $cache[$key] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

/** Punkte ausgeben (negativ über awardPoints) — nur wenn genug da ist. */
function v70SpendPoints(int $memberId, int $points, string $action, string $refKey): bool
{
    if ($points <= 0) {
        return false;
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT points FROM {members} WHERE id = :m LIMIT 1');
    $stmt->execute([':m' => $memberId]);
    if ((int) ($stmt->fetchColumn() ?: 0) < $points) {
        return false;
    }
    return awardPoints($memberId, $action, -$points, $refKey);
}

/** Aktiver Punkte-Bonus des aktiven Haustiers (Prozent). */
function v70PetBonusPercent(int $memberId): int
{
    if (!v70TableExists('member_pets') || !v70TableExists('pets')) {
        return 0;
    }
    try {
        $stmt = getPDO()->prepare('SELECT p.bonus_percent FROM {member_pets} mp JOIN {pets} p ON p.id = mp.pet_id WHERE mp.member_id = :m AND mp.is_active = 1 LIMIT 1');
        $stmt->execute([':m' => $memberId]);
        return (int) ($stmt->fetchColumn() ?: 0);
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Punkte vergeben inkl. Haustier-Bonus (Bonus auf volle Punkte, mind. +0). */
function v70Award(int $memberId, string $action, int $points, string $refKey = ''): bool
{
    if ($points <= 0) {
        return false;
    }
    $bonus = v70PetBonusPercent($memberId);
    if ($bonus > 0) {
        $points += (int) round($points * $bonus / 100);
    }
    // v7.3: Punkte-Booster — doppelte Punkte, solange der Booster läuft.
    if (v70BoosterActive($memberId)) {
        $points *= 2;
    }
    return awardPoints($memberId, $action, $points, $refKey);
}

/** Läuft der Punkte-Booster dieses Mitglieds noch? (Spalte members.booster_until, v7.3.) */
function v70BoosterActive(int $memberId): bool
{
    if (!v70ColumnExists('members', 'booster_until')) {
        return false;
    }
    try {
        $stmt = getPDO()->prepare('SELECT booster_until FROM {members} WHERE id = :m LIMIT 1');
        $stmt->execute([':m' => $memberId]);
        $until = (string) ($stmt->fetchColumn() ?: '');
        return $until !== '' && strtotime($until) > time();
    } catch (Throwable $ex) {
        return false;
    }
}

/** Booster-Endzeit (oder '' wenn kein Booster läuft). */
function v70BoosterUntil(int $memberId): string
{
    if (!v70BoosterActive($memberId)) {
        return '';
    }
    try {
        $stmt = getPDO()->prepare('SELECT booster_until FROM {members} WHERE id = :m LIMIT 1');
        $stmt->execute([':m' => $memberId]);
        return (string) ($stmt->fetchColumn() ?: '');
    } catch (Throwable $ex) {
        return '';
    }
}

/** Chat-Farben (aktiver Chat-Effekt) für mehrere Mitglieder: id => '#rrggbb'. */
function v70ChatColors(array $memberIds): array
{
    $out = [];
    $ids = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn(int $i): bool => $i > 0)));
    if ($ids === []) {
        return $out;
    }
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = getPDO()->prepare('SELECT mi.member_id, si.value FROM {member_inventory} mi JOIN {shop_items} si ON si.id = mi.shop_item_id WHERE mi.member_id IN (' . $in . ") AND mi.is_active = 1 AND si.type = 'chat_effect'");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['member_id']] = (string) $r['value'];
        }
    } catch (Throwable $ex) {
    }
    return $out;
}

/* ================= Punkte-Shop ================= */

function v70ShopItems(bool $activeOnly = true): array
{
    if (!v70TableExists('shop_items')) {
        return [];
    }
    try {
        $sql = 'SELECT * FROM {shop_items}' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY price ASC, id ASC';
        return getPDO()->query($sql)->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v70ShopItem(int $id): ?array
{
    if (!v70TableExists('shop_items')) {
        return null;
    }
    $stmt = getPDO()->prepare('SELECT * FROM {shop_items} WHERE id = :id AND active = 1 LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** Item kaufen (optional als Geschenk an ein anderes Mitglied). */
function v70ShopBuy(int $buyerId, int $itemId, ?string $giftToUsername = null): array
{
    // v7.4.1: Nach jedem erfolgreichen Kauf läuft v70CheckBadges() —
    // vorher wurde das Badge „Shopping-Queen/King" (+25) erst beim
    // nächsten Login/badges.php-Besuch vergeben (gleiche Ursache wie
    // beim Forum-Badge, s. forum-thema.php).
    $item = v70ShopItem($itemId);
    if ($item === null) {
        return ['ok' => false, 'error' => 'Dieses Item gibt es nicht.'];
    }
    $pdo = getPDO();
    $ownerId = $buyerId;
    $giftedBy = null;
    if ($giftToUsername !== null && trim($giftToUsername) !== '') {
        $gift = getMemberByUsername(trim($giftToUsername));
        if ($gift === null) {
            return ['ok' => false, 'error' => 'Das Mitglied „' . trim($giftToUsername) . '“ gibt es nicht.'];
        }
        $ownerId = (int) $gift['id'];
        $giftedBy = $buyerId;
    }
    $type = (string) $item['type'];
    if ($type === 'freezer') {
        // Freezer ist verbrauchbar: sofort auf den Käufer/die Beschenkte buchen.
        if (!v70SpendPoints($buyerId, (int) $item['price'], 'shop_freezer', 'shop-' . $itemId . '-' . $buyerId . '-' . time())) {
            return ['ok' => false, 'error' => 'Nicht genug Punkte für dieses Item.'];
        }
        $pdo->prepare('UPDATE {members} SET streak_freezer = streak_freezer + 1 WHERE id = :m')->execute([':m' => $ownerId]);
        $pdo->prepare('INSERT INTO {member_inventory} (member_id, shop_item_id, gifted_by, is_active) VALUES (:m, :i, :g, 0)')->execute([':m' => $ownerId, ':i' => $itemId, ':g' => $giftedBy]);
        v70CheckBadges($ownerId);
        return ['ok' => true, 'msg' => 'Streak-Freezer gekauft' . ($giftedBy !== null ? ' und verschenkt' : '') . ' — er schützt deinen Streak bei einem verpassten Tag.'];
    }
    if ($type === 'booster') {
        // v7.3: Punkte-Booster ist verbrauchbar: +24 h doppelte Punkte.
        if (!v70SpendPoints($buyerId, (int) $item['price'], 'shop_booster', 'shop-' . $itemId . '-' . $buyerId . '-' . time())) {
            return ['ok' => false, 'error' => 'Nicht genug Punkte für dieses Item.'];
        }
        if (v70ColumnExists('members', 'booster_until')) {
            $pdo->prepare('UPDATE {members} SET booster_until = CASE WHEN booster_until IS NOT NULL AND booster_until > NOW() THEN booster_until + INTERVAL 24 HOUR ELSE NOW() + INTERVAL 24 HOUR END WHERE id = :m')->execute([':m' => $ownerId]);
        }
        $pdo->prepare('INSERT INTO {member_inventory} (member_id, shop_item_id, gifted_by, is_active) VALUES (:m, :i, :g, 0)')->execute([':m' => $ownerId, ':i' => $itemId, ':g' => $giftedBy]);
        v70CheckBadges($ownerId);
        return ['ok' => true, 'msg' => 'Punkte-Booster gekauft' . ($giftedBy !== null ? ' und verschenkt' : '') . ' — 24 Stunden lang doppelte Punkte!'];
    }
    if ($type === 'badge') {
        // v7.3: Exklusives Badge — wird direkt im Badge-System freigeschaltet.
        if (!v70TableExists('badges') || !v70TableExists('member_badges')) {
            return ['ok' => false, 'error' => 'Badges sind noch nicht eingerichtet (Migration fehlt).'];
        }
        $badgeStmt = $pdo->prepare('SELECT id, name FROM {badges} WHERE slug = :s LIMIT 1');
        $badgeStmt->execute([':s' => (string) $item['value']]);
        $badge = $badgeStmt->fetch();
        if ($badge === false) {
            return ['ok' => false, 'error' => 'Dieses Badge ist (noch) nicht eingerichtet.'];
        }
        $hasStmt = $pdo->prepare('SELECT COUNT(*) FROM {member_badges} WHERE member_id = :m AND badge_id = :b');
        $hasStmt->execute([':m' => $ownerId, ':b' => (int) $badge['id']]);
        if ((int) $hasStmt->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Dieses Badge hast du schon freigeschaltet.'];
        }
        if (!v70SpendPoints($buyerId, (int) $item['price'], 'shop_badge', 'shop-' . $itemId . '-' . $buyerId . '-' . time())) {
            return ['ok' => false, 'error' => 'Nicht genug Punkte für dieses Item.'];
        }
        $pdo->prepare('INSERT INTO {member_badges} (member_id, badge_id) VALUES (:m, :b)')->execute([':m' => $ownerId, ':b' => (int) $badge['id']]);
        $pdo->prepare('INSERT INTO {member_inventory} (member_id, shop_item_id, gifted_by, is_active) VALUES (:m, :i, :g, 0)')->execute([':m' => $ownerId, ':i' => $itemId, ':g' => $giftedBy]);
        v70CheckBadges($ownerId);
        return ['ok' => true, 'msg' => 'Badge „' . (string) $badge['name'] . '" freigeschaltet' . ($giftedBy !== null ? ' und verschenkt' : '') . ' — zu sehen unter Badges.'];
    }
    // v7.3-Fix: Bereits gekaufte (nicht verbrauchbare) Items nicht erneut
    // verkaufen — sonst könnte man sich denselben Artikel immer wieder
    // kaufen und Punkte verlieren. (Freezer/Booster/Badge sind oben
    // verbrauchbar bzw. prüfen selbst.)
    $ownedStmt = $pdo->prepare('SELECT COUNT(*) FROM {member_inventory} WHERE member_id = :m AND shop_item_id = :i');
    $ownedStmt->execute([':m' => $ownerId, ':i' => $itemId]);
    if ((int) $ownedStmt->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Dieses Item hast du schon gekauft — du findest es in deinem Inventar.'];
    }
    if (!v70SpendPoints($buyerId, (int) $item['price'], 'shop_kauf', 'shop-' . $itemId . '-' . $buyerId . '-' . time())) {
        return ['ok' => false, 'error' => 'Nicht genug Punkte für dieses Item.'];
    }
    $pdo->prepare('INSERT INTO {member_inventory} (member_id, shop_item_id, gifted_by, is_active) VALUES (:m, :i, :g, 0)')->execute([':m' => $ownerId, ':i' => $itemId, ':g' => $giftedBy]);
    v70MarkQuestDone($ownerId, 'shop');
    v70CheckBadges($ownerId);
        return ['ok' => true, 'msg' => '„' . $item['name'] . '“ gekauft' . ($giftedBy !== null ? ' und verschenkt' : '') . ' — du findest es in deinem Inventar.'];
}

function v70Inventory(int $memberId): array
{
    if (!v70TableExists('member_inventory')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT mi.*, si.name, si.type, si.price, si.value, si.description, si.season, si.icon, si.rarity, si.category FROM {member_inventory} mi JOIN {shop_items} si ON si.id = mi.shop_item_id WHERE mi.member_id = :m ORDER BY mi.bought_at DESC, mi.id DESC');
        $stmt->execute([':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/** Ein Inventar-Item aktivieren (pro Typ nur eines aktiv) / deaktivieren. */
function v70InventoryToggle(int $memberId, int $inventoryId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT mi.*, si.type FROM {member_inventory} mi JOIN {shop_items} si ON si.id = mi.shop_item_id WHERE mi.id = :id AND mi.member_id = :m LIMIT 1');
    $stmt->execute([':id' => $inventoryId, ':m' => $memberId]);
    $row = $stmt->fetch();
    if ($row === false) {
        return ['ok' => false, 'error' => 'Item nicht gefunden.'];
    }
    if ((int) $row['is_active'] === 1) {
        $pdo->prepare('UPDATE {member_inventory} SET is_active = 0 WHERE id = :id')->execute([':id' => $inventoryId]);
        return ['ok' => true, 'msg' => 'Item deaktiviert.'];
    }
    $pdo->prepare('UPDATE {member_inventory} mi JOIN {shop_items} si ON si.id = mi.shop_item_id SET mi.is_active = 0 WHERE mi.member_id = :m AND si.type = :t')->execute([':m' => $memberId, ':t' => (string) $row['type']]);
    $pdo->prepare('UPDATE {member_inventory} SET is_active = 1 WHERE id = :id')->execute([':id' => $inventoryId]);
    return ['ok' => true, 'msg' => 'Item aktiviert.'];
}

/** Aktive Shop-Anzeige eines Mitglieds: Farbe, Titel, Rahmen, Glow, Hintergrund, Chat-Farbe, eigener Titel, Emoji-Pack. */
function v70ShopDisplay(int $memberId): array
{
    // v8.8.0: Cache global, damit v70ShopDisplayBatch() ihn für
    // Listen (Mitglieder/Wall/Chat) mit EINER Abfrage füllen kann.
    if (isset($GLOBALS['v70ShopDisplayCache'][$memberId])) {
        return $GLOBALS['v70ShopDisplayCache'][$memberId];
    }
    $out = ['color' => '', 'title' => '', 'frame' => 'none', 'glow' => false, 'background' => '', 'chat_color' => '', 'custom_title' => false, 'emoji_pack' => false,
        // v8.7.0 Profil-Shop-Items (Wert = CSS-Klassen-Slug)
        'profile_bg' => '', 'banner_effect' => '', 'anim_frame' => '', 'name_effect' => '', 'profile_theme' => '', 'chat_bubble' => '', 'wall_frame' => '', 'badge_slots' => 0, 'profile_effect' => '',
        // v8.8.0 Discord-Profil-Shop
        'avatar_decoration' => '', 'profile_overlay' => '', 'nameplate' => ''];
    foreach (v70Inventory($memberId) as $it) {
        if ((int) $it['is_active'] !== 1) {
            continue;
        }
        match ((string) $it['type']) {
            'name_color' => $out['color'] = (string) $it['value'],
            'animated_color' => $out['color'] = 'anim:' . (string) $it['value'],
            'title' => $out['title'] = (string) $it['value'],
            'frame' => $out['frame'] = (string) $it['value'],
            'glow' => $out['glow'] = true,
            'background' => $out['background'] = (string) $it['value'],
            'chat_effect' => $out['chat_color'] = (string) $it['value'],
            'custom_title' => $out['custom_title'] = true,
            'emoji_pack' => $out['emoji_pack'] = true,
            'profile_bg' => $out['profile_bg'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'banner_effect' => $out['banner_effect'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'anim_frame' => $out['anim_frame'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'name_effect' => $out['name_effect'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'profile_theme' => $out['profile_theme'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'chat_bubble' => $out['chat_bubble'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'wall_frame' => $out['wall_frame'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'badge_slot' => $out['badge_slots'] = max($out['badge_slots'], (int) $it['value']),
            'profile_effect' => $out['profile_effect'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'avatar_decoration' => $out['avatar_decoration'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'profile_overlay' => $out['profile_overlay'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            'nameplate' => $out['nameplate'] = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']),
            default => null,
        };
    }
    return $GLOBALS['v70ShopDisplayCache'][$memberId] = $out;
}

/** HTML für einen Mitgliedernamen mit gekaufter Shop-Farbe. */
function v70StyledName(array $member): string
{
    $style = v70ShopDisplay((int) ($member['id'] ?? 0));
    $name = e((string) ($member['display_name'] ?? $member['username'] ?? ''));
    if (($style['name_effect'] ?? '') !== '') {
        $inner = '<span class="name-effect-' . e((string) $style['name_effect']) . '">' . $name . '</span>';
    } elseif ($style['color'] === 'rainbow') {
        $inner = '<span class="shop-rainbow">' . $name . '</span>';
    } elseif (str_starts_with($style['color'], 'anim:')) {
        $anim = preg_replace('/[^a-z0-9\-]/', '', substr($style['color'], 5));
        $inner = '<span class="shop-anim-' . $anim . '">' . $name . '</span>';
    } elseif ($style['color'] !== '') {
        $inner = '<span style="color:' . e($style['color']) . '">' . $name . '</span>';
    } else {
        $inner = $name;
    }
    // v8.8.0: Namensschild hinter dem Namen (Wall/Chat/Profil/Listen).
    if (($style['nameplate'] ?? '') !== '') {
        return '<span class="nameplate nameplate-' . e((string) $style['nameplate']) . '">' . $inner . '</span>';
    }
    return $inner;
}

/** v8.8.0: Avatar-Dekorations-Overlay (leer, wenn keine angelegt). */
function avatarDecorationHtml(int $memberId): string
{
    $deco = (string) (v70ShopDisplay($memberId)['avatar_decoration'] ?? '');
    if ($deco === '') {
        return '';
    }
    return '<span class="avatar-decoration avatar-decoration-' . e($deco) . '" aria-hidden="true"></span>';
}

/**
 * v8.8.0: Shop-Anzeige für viele Mitglieder mit einer Abfrage in den
 * Cache laden (Mitgliederliste/Wall/Chat ohne N+1).
 */
function v70ShopDisplayBatch(array $memberIds): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn(int $i): bool => $i > 0)));
    $todo = array_values(array_filter($ids, static fn(int $i): bool => !isset($GLOBALS['v70ShopDisplayCache'][$i])));
    if ($todo === [] || !v70TableExists('member_inventory')) {
        return;
    }
    try {
        $in = implode(',', array_fill(0, count($todo), '?'));
        $stmt = getPDO()->prepare('SELECT mi.member_id, si.type, si.value FROM {member_inventory} mi JOIN {shop_items} si ON si.id = mi.shop_item_id WHERE mi.member_id IN (' . $in . ') AND mi.is_active = 1');
        $stmt->execute($todo);
        $byMember = [];
        foreach ($stmt->fetchAll() as $r) {
            $byMember[(int) $r['member_id']][] = $r;
        }
        foreach ($todo as $id) {
            $out = ['color' => '', 'title' => '', 'frame' => 'none', 'glow' => false, 'background' => '', 'chat_color' => '', 'custom_title' => false, 'emoji_pack' => false,
                'profile_bg' => '', 'banner_effect' => '', 'anim_frame' => '', 'name_effect' => '', 'profile_theme' => '', 'chat_bubble' => '', 'wall_frame' => '', 'badge_slots' => 0, 'profile_effect' => '',
                'avatar_decoration' => '', 'profile_overlay' => '', 'nameplate' => ''];
            foreach ($byMember[$id] ?? [] as $it) {
                $v = preg_replace('/[^a-z0-9\-]/', '', (string) $it['value']);
                match ((string) $it['type']) {
                    'name_color' => $out['color'] = (string) $it['value'],
                    'animated_color' => $out['color'] = 'anim:' . (string) $it['value'],
                    'title' => $out['title'] = (string) $it['value'],
                    'frame' => $out['frame'] = (string) $it['value'],
                    'glow' => $out['glow'] = true,
                    'background' => $out['background'] = (string) $it['value'],
                    'chat_effect' => $out['chat_color'] = (string) $it['value'],
                    'custom_title' => $out['custom_title'] = true,
                    'emoji_pack' => $out['emoji_pack'] = true,
                    'badge_slot' => $out['badge_slots'] = max($out['badge_slots'], (int) $it['value']),
                    'profile_bg', 'banner_effect', 'anim_frame', 'name_effect', 'profile_theme', 'chat_bubble', 'wall_frame', 'profile_effect', 'avatar_decoration', 'profile_overlay', 'nameplate' => $out[(string) $it['type']] = $v,
                    default => null,
                };
            }
            $GLOBALS['v70ShopDisplayCache'][$id] = $out;
        }
    } catch (Throwable $ex) {
    }
}

/* ================= Haustiere ================= */

function v70AllPets(): array
{
    if (!v70TableExists('pets')) {
        return [];
    }
    try {
        return getPDO()->query('SELECT * FROM {pets} ORDER BY price ASC, id ASC')->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v70MyPets(int $memberId): array
{
    if (!v70TableExists('member_pets')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT mp.*, p.name, p.slug, p.rarity, p.emoji, p.bonus_percent, p.price, p.description FROM {member_pets} mp JOIN {pets} p ON p.id = mp.pet_id WHERE mp.member_id = :m ORDER BY mp.adopted_at DESC');
        $stmt->execute([':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v70ActivePet(int $memberId): ?array
{
    foreach (v70MyPets($memberId) as $pet) {
        if ((int) $pet['is_active'] === 1) {
            return $pet;
        }
    }
    return null;
}

/** v10.3.8: Animiertes Haustier (Idle je Tierart, Hover/Tap-Reaktion). */
function petAnimHtml(string $emoji, string $slug = '', string $size = 'md', string $mood = '', string $accessory = ''): string
{
    $known = ['hund','katze','hase','fuchs','eule','panda','einhorn','drache'];
    $slug = in_array($slug, $known, true) ? $slug : '';
    $size = in_array($size, ['sm','md','lg'], true) ? $size : 'md';
    $moods = ['happy','ok','sad','neglected','hungry','sleepy','sleeping','dirty','sick'];
    $mood = in_array($mood, $moods, true) ? $mood : '';
    $acc = $accessory !== '' ? '<span class="pet-accessory" aria-hidden="true">' . e($accessory) . '</span>' : '';
    return '<span class="pet-anim pet-anim-' . $size . ($slug !== '' ? ' pet-' . $slug : '') . ($mood !== '' ? ' pet-mood-' . $mood : '') . '" data-pet-anim tabindex="0" role="img" aria-label="Haustier"><span class="pet-body">' . e($emoji) . '</span>' . $acc . '</span>';
}
/** Tierart aus einem Emoji erkennen (Shop-Icons). */
function petSlugForEmoji(string $emoji): string
{
    return ['🐶'=>'hund','🐕'=>'hund','🐱'=>'katze','🐈'=>'katze','🐰'=>'hase','🐇'=>'hase','🦊'=>'fuchs','🦉'=>'eule','🐼'=>'panda','🦄'=>'einhorn','🐲'=>'drache','🐉'=>'drache'][$emoji] ?? '';
}
function v70AdoptPet(int $memberId, int $petId, string $customName = ''): array
{
    if (!v70TableExists('pets') || !v70TableExists('member_pets')) {
        return ['ok' => false, 'error' => 'Haustiere sind noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM {pets} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $petId]);
    $pet = $stmt->fetch();
    if ($pet === false) {
        return ['ok' => false, 'error' => 'Dieses Haustier gibt es nicht.'];
    }
    $has = $pdo->prepare('SELECT COUNT(*) FROM {member_pets} WHERE member_id = :m AND pet_id = :p');
    $has->execute([':m' => $memberId, ':p' => $petId]);
    if ((int) $has->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Dieses Haustier hast du schon.'];
    }
    $customName = trim($customName);
    if ($customName !== '' && function_exists('petValidateName')) {
        [$valid, $customName, $nameError] = petValidateName($customName);
        if (!$valid) {
            return ['ok' => false, 'error' => $nameError];
        }
    }
    if ((int) $pet['price'] > 0 && !v70SpendPoints($memberId, (int) $pet['price'], 'haustier', 'pet-' . $petId . '-' . $memberId . '-' . time())) {
        return ['ok' => false, 'error' => 'Nicht genug Punkte für dieses Haustier.'];
    }
    if ($customName !== '' && v70ColumnExists('member_pets', 'custom_name')) {
        $pdo->prepare('INSERT INTO {member_pets} (member_id, pet_id, custom_name) VALUES (:m, :p, :n)')->execute([':m' => $memberId, ':p' => $petId, ':n' => $customName]);
    } else {
        $pdo->prepare('INSERT INTO {member_pets} (member_id, pet_id) VALUES (:m, :p)')->execute([':m' => $memberId, ':p' => $petId]);
    }
    v70CheckBadges($memberId);
    return ['ok' => true, 'msg' => 'Du hast „' . ($customName !== '' ? $customName : $pet['name']) . '“ adoptiert! Aktiviere es, damit es dich begleitet und dir +' . (int) $pet['bonus_percent'] . '% Punkte-Bonus gibt.'];
}

/** Füttern: 10 Punkte → +20 XP, Levelaufstieg je 100 XP. */
function v70FeedPet(int $memberId, int $memberPetId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT mp.*, p.name FROM {member_pets} mp JOIN {pets} p ON p.id = mp.pet_id WHERE mp.id = :id AND mp.member_id = :m LIMIT 1');
    $stmt->execute([':id' => $memberPetId, ':m' => $memberId]);
    $row = $stmt->fetch();
    if ($row === false) {
        return ['ok' => false, 'error' => 'Haustier nicht gefunden.'];
    }
    if (!v70SpendPoints($memberId, 10, 'haustier_futter', 'feed-' . $memberPetId . '-' . time())) {
        return ['ok' => false, 'error' => 'Futter kostet 10 Punkte — du hast nicht genug.'];
    }
    $xp = (int) $row['xp'] + 20;
    $level = (int) $row['level'];
    $leveled = false;
    while ($xp >= 100) {
        $xp -= 100;
        $level++;
        $leveled = true;
    }
    $pdo->prepare('UPDATE {member_pets} SET xp = :xp, `level` = :lv, fed_at = NOW()' . (v70ColumnExists('member_pets', 'hunger') ? ', hunger = LEAST(100, hunger + 30)' : '') . ' WHERE id = :id')->execute([':xp' => $xp, ':lv' => $level, ':id' => $memberPetId]);
    return ['ok' => true, 'msg' => '„' . $row['name'] . '“ wurde gefüttert (+20 XP).' . ($leveled ? ' Levelaufstieg — jetzt Level ' . $level . '!' : '')];
}

function v70SetActivePet(int $memberId, int $memberPetId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id FROM {member_pets} WHERE id = :id AND member_id = :m LIMIT 1');
    $stmt->execute([':id' => $memberPetId, ':m' => $memberId]);
    if ($stmt->fetch() === false) {
        return ['ok' => false, 'error' => 'Haustier nicht gefunden.'];
    }
    $pdo->prepare('UPDATE {member_pets} SET is_active = 0 WHERE member_id = :m')->execute([':m' => $memberId]);
    $pdo->prepare('UPDATE {member_pets} SET is_active = 1 WHERE id = :id')->execute([':id' => $memberPetId]);
    return ['ok' => true, 'msg' => 'Aktives Haustier gesetzt — es erscheint jetzt neben deinem Avatar und gibt dir den Punkte-Bonus.'];
}

/* ================= Glücksrad ================= */

function v70WheelSegments(): array
{
    return [2, 5, 10, 15, 25, 50, 100, 250];
}

function v70CanSpinToday(int $memberId): bool
{
    if (!v70TableExists('wheel_spins')) {
        return false;
    }
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {wheel_spins} WHERE member_id = :m AND DATE(created_at) = CURDATE()');
    $stmt->execute([':m' => $memberId]);
    return (int) $stmt->fetchColumn() === 0;
}

function v70SpinWheel(int $memberId): array
{
    require_once __DIR__ . '/wheel.php';
    return wheelSpin102($memberId);
}

/* ================= Mini-Spiele ================= */

function v70Games(): array
{
    return [
        'tictactoe' => 'Tic-Tac-Toe',
        'snake' => 'Snake',
        'memory' => 'Memory',
        'game2048' => '2048',
        'minesweeper' => 'Minesweeper',
        'flappy' => 'Flappy Bird',
        'rps' => 'Schere Stein Papier',
        'reaction' => 'Reaktionszeit',
        'mathrace' => 'Mathe-Rennen',
        'wordpuzzle' => 'Worträtsel',
        'towerdefense' => 'Tower Defense',
        'tetris' => 'Tetris',
    ];
}

/** Spielstand speichern + Punkte (max. 10 Punkte je Spiel und Tag). */
function v70SubmitGameScore(int $memberId, string $game, int $score): array
{
    $games = v70Games();
    if (!isset($games[$game])) {
        return ['ok' => false, 'error' => 'Unbekanntes Spiel.'];
    }
    if ($score < 0 || $score > 100000) {
        return ['ok' => false, 'error' => 'Ungültiger Punktestand.'];
    }
    if (!v70TableExists('game_scores')) {
        return ['ok' => false, 'error' => 'Spielstände sind noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $pdo->prepare('INSERT INTO {game_scores} (member_id, game, score) VALUES (:m, :g, :s)')->execute([':m' => $memberId, ':g' => $game, ':s' => $score]);
    // Punkte-Belohnung: max. 10 Punkte je Spiel und Tag (Einmal-Schutz über ref_key).
    $rewarded = v70Award($memberId, 'spiel', 10, 'game-' . $game . '-' . date('Y-m-d') . '-' . $memberId);
    // v7.3: Tagesbonus fürs Spielen — +5 Punkte, 1x pro Tag, egal welches Spiel.
    $dailyBonus = v70Award($memberId, 'spiel_tagesbonus', 5, 'game-daily-' . date('Y-m-d') . '-' . $memberId);
    v70MarkQuestDone($memberId, 'spiel');
    v70CheckBadges($memberId);
    return ['ok' => true, 'msg' => 'Punktestand gespeichert!' . ($rewarded ? ' +10 Punkte (Tagesbelohnung für ' . $games[$game] . ').' : ' Die Tagesbelohnung für heute hast du schon erhalten.') . ($dailyBonus ? ' +5 Tagesbonus fürs Spielen!' : '')];
}

function v70GameTopScores(string $game, int $limit = 10): array
{
    if (!v70TableExists('game_scores')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT gs.score, gs.created_at, m.username, m.display_name FROM {game_scores} gs JOIN {members} m ON m.id = gs.member_id WHERE gs.game = :g AND m.status = \'active\' ORDER BY gs.score DESC, gs.created_at ASC LIMIT :lim');
        $stmt->bindValue(':g', $game);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v70GameBest(int $memberId, string $game): int
{
    if (!v70TableExists('game_scores')) {
        return 0;
    }
    $stmt = getPDO()->prepare('SELECT MAX(score) FROM {game_scores} WHERE member_id = :m AND game = :g');
    $stmt->execute([':m' => $memberId, ':g' => $game]);
    return (int) ($stmt->fetchColumn() ?: 0);
}

/* ================= Badges ================= */

function v70AllBadges(): array
{
    if (!v70TableExists('badges')) {
        return [];
    }
    try {
        return getPDO()->query('SELECT * FROM {badges} ORDER BY sort_order ASC, points ASC, id ASC')->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v70MyBadges(int $memberId): array
{
    if (!v70TableExists('member_badges')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT b.*, mb.awarded_at FROM {member_badges} mb JOIN {badges} b ON b.id = mb.badge_id WHERE mb.member_id = :m ORDER BY mb.awarded_at DESC');
        $stmt->execute([':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}


/** v8.7.0: Badge-Kategorien (Schlüssel => [Label, Icon]). */
function badgeCategories(): array
{
    return [
        'start' => ['Start', '🚀'], 'wall' => ['Wall', '📰'],
        'interaktion' => ['Kommentare & Reaktionen', '❤️'], 'forum' => ['Forum', '💭'],
        'chat' => ['Chat', '💬'], 'clips' => ['Clips & Stories', '🎬'],
        'freunde' => ['Freunde & Folgen', '🤝'], 'quests' => ['Quests, Streak & Level', '🎯'],
        'shop' => ['Shop, Geschenke & Glücksrad', '🛍️'], 'events' => ['Events', '🎟️'],
        'gaming' => ['Gaming & Stream', '🎮'], 'saison' => ['Saison & Weihnachten', '🎄'],
        'meilensteine' => ['Meilensteine', '🏆'],
    ];
}

/** v8.7.0: Badge-Stufen (Schlüssel => [Label, Farbe]). */
function badgeTiers(): array
{
    return [
        'bronze' => ['Bronze', '#b45309'], 'silber' => ['Silber', '#64748b'],
        'gold' => ['Gold', '#d97706'], 'diamant' => ['Diamant', '#0891b2'],
    ];
}

/** v8.7.0: Badge-Seltenheiten (Schlüssel => [Label, Farbe]). */
function badgeRarities(): array
{
    return [
        'gewoehnlich' => ['Gewöhnlich', '#6b7280'], 'selten' => ['Selten', '#2563eb'],
        'episch' => ['Episch', '#7C3AED'], 'legendaer' => ['Legendär', '#d97706'],
    ];
}

/** v8.7.0: Regel-Schlüssel für Admin-Auswahl (Metrik => Label). */
function badgeRuleKeys(): array
{
    return [
        '' => '— manuell / Shop / Saison —', 'logins' => 'Login-Tage', 'streak' => 'Login-Streak',
        'points' => 'Punkte', 'level' => 'Level', 'profile_fields' => 'Profil-Felder (max. 3)',
        'email_confirmed' => 'E-Mail bestätigt', 'welcome_done' => 'Willkommen fertig', 'twofa' => '2FA aktiv',
        'wall_posts' => 'Wall-Beiträge', 'wall_media' => 'Wall-Medien', 'reposts_given' => 'Reposts',
        'wall_saved' => 'Gespeicherte Beiträge', 'comments' => 'Kommentare',
        'reactions_given' => 'Reaktionen vergeben', 'reactions_received' => 'Reaktionen erhalten',
        'comment_likes_given' => 'Kommentar-Likes', 'forum_topics' => 'Forum-Themen',
        'forum_posts' => 'Forum-Beiträge', 'forum_votes' => 'Forum-Bewertungen', 'best_answers' => 'Beste Antworten',
        'chat_messages' => 'Chat-Nachrichten', 'chat_voice' => 'Sprachnachrichten', 'chat_images' => 'Chat-Bilder',
        'chat_reactions' => 'Chat-Reaktionen', 'clips' => 'Clips', 'clip_likes_received' => 'Clip-Likes erhalten',
        'clip_comments' => 'Clip-Kommentare', 'stories' => 'Stories', 'story_reactions' => 'Story-Reaktionen',
        'friends' => 'Freunde', 'follows_given' => 'Gefolgt', 'followers' => 'Follower',
        'quests_done' => 'Quests abgeschlossen', 'shop' => 'Shop-Items', 'gifts_given' => 'Geschenke verschenkt',
        'daily_claims' => 'Tages-Gratis abgeholt', 'wheel' => 'Glücksrad-Drehs', 'wheel_jackpot' => 'Jackpot',
        'events_joined' => 'Event-Anmeldungen', 'games' => 'Mini-Spiele', 'pets' => 'Haustiere', 'pet_care' => 'Haustier-Pflege', 'pet_level' => 'Haustier-Level',
        'squad' => 'Team-Mitgliedschaft', 'squad_posts' => 'Gruppenbeiträge', 'lfg_posts' => 'LFG-Beiträge',
        'poll_votes' => 'Umfragen', 'competitions' => 'Wettbewerbe', 'advent_opens' => 'Advents-Türchen',
        'christmas_posts' => 'Dezember-Wall-Beiträge', 'december_logins' => 'Dezember-Login-Tage',
        'member_days' => 'Mitgliedsdauer (Tage)', 'badges_earned' => 'Badges freigeschaltet',
    ];
}

/**
 * v8.7.0: Discord-artige Badge-Zeile fürs Profil (neben dem Namen).
 * Showcase-Badges (max. 5, in Wahl-Reihenfolge) zuerst, sonst die
 * neuesten verdienten. Max. $max Icons, Rest als +N. Tooltip per
 * title + Fokus/Tap (CSS). Nur verdiente Badges — keine Fortschritte.
 */
function badgeRowHtml(array $earnedBadges, array $showcaseIds = [], int $max = 8, int $showcaseLimit = 5): string
{
    if ($earnedBadges === []) {
        return '';
    }
    $byId = [];
    foreach ($earnedBadges as $b) {
        $byId[(int) ($b['id'] ?? 0)] = $b;
    }
    $ordered = [];
    foreach ($showcaseIds as $id) {
        $id = (int) $id;
        if (isset($byId[$id]) && count($ordered) < max(1, $showcaseLimit)) {
            $ordered[] = $byId[$id];
            unset($byId[$id]);
        }
    }
    foreach ($earnedBadges as $b) {
        if (isset($byId[(int) ($b['id'] ?? 0)])) {
            $ordered[] = $b;
        }
    }
    $tiers = badgeTiers();
    $html = '<span class="badge-row" aria-label="Verdiente Badges">';
    foreach (array_slice($ordered, 0, $max) as $b) {
        $tier = (string) ($b['tier'] ?? 'bronze');
        $color = $tiers[$tier][1] ?? '#b45309';
        $tip = (string) ($b['name'] ?? 'Badge');
        if (!empty($b['awarded_at'])) {
            $tip .= ' · ' . formatDate((string) $b['awarded_at']);
        }
        $html .= '<span class="badge-row-item tier-' . e($tier) . '" tabindex="0" role="img"'
            . ' style="--badge-tier:' . e($color) . '" title="' . e($tip) . '" aria-label="' . e($tip) . '"'
            . ' data-tip="' . e($tip) . '">' . e((string) ($b['icon'] ?? '🏅')) . '</span>';
    }
    $rest = count($ordered) - $max;
    if ($rest > 0) {
        $html .= '<a class="badge-row-more" href="badges.php" title="Alle Badges ansehen">+' . $rest . '</a>';
    }
    return $html . '</span>';
}

/** v8.7.0: Showcase-Limit = 5 + aktive Badge-Slot-Items aus dem Shop. */
function badgeShowcaseLimit(int $memberId): int
{
    try {
        return 5 + max(0, (int) (v70ShopDisplay($memberId)['badge_slots'] ?? 0));
    } catch (Throwable $ex) {
        return 5;
    }
}

/** Metriken für die automatische Badge-Vergabe. */
function v70BadgeMetrics(int $memberId): array
{
    $pdo = getPDO();
    $count = static function (string $table, string $where, array $params = []) use ($pdo): int {
        if (!v70TableExists($table)) {
            return 0;
        }
        try {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM {' . $table . '} WHERE ' . $where);
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        } catch (Throwable $ex) {
            return 0;
        }
    };
    $join = static function (string $sql, array $params) use ($pdo): int {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        } catch (Throwable $ex) {
            return 0;
        }
    };
    $m = [':m' => $memberId];
    $points = 0;
    $streak = 0;
    $profileFields = 0;
    $emailConfirmed = 0;
    $welcomeDone = 0;
    $twofa = 0;
    $memberDays = 0;
    try {
        $stmt = $pdo->prepare('SELECT points, login_streak, bio, avatar_url, favorite_game, email_confirmed_at, welcome_completed_at, totp_enabled, created_at FROM {members} WHERE id = :m LIMIT 1');
        $stmt->execute($m);
        $row = $stmt->fetch() ?: [];
        $points = (int) ($row['points'] ?? 0);
        $streak = (int) ($row['login_streak'] ?? 0);
        foreach (['bio', 'avatar_url', 'favorite_game'] as $f) {
            if (trim((string) ($row[$f] ?? '')) !== '') {
                $profileFields++;
            }
        }
        $emailConfirmed = !empty($row['email_confirmed_at']) ? 1 : 0;
        $welcomeDone = !empty($row['welcome_completed_at']) ? 1 : 0;
        $twofa = (int) ($row['totp_enabled'] ?? 0) === 1 ? 1 : 0;
        if (!empty($row['created_at'])) {
            $memberDays = max(0, (int) floor((time() - (int) strtotime((string) $row['created_at'])) / 86400));
        }
    } catch (Throwable $ex) {
    }
    $logins = $join("SELECT COUNT(DISTINCT DATE(created_at)) FROM {points_log} WHERE member_id = :m AND action = 'login_tagesbonus'", $m);
    $decemberLogins = $join("SELECT COUNT(DISTINCT DATE(created_at)) FROM {points_log} WHERE member_id = :m AND action = 'login_tagesbonus' AND MONTH(created_at) = 12", $m);
    // v8.7.0-Fix: friends hat requester_id/addressee_id (vorher falsch
    // member_id/friend_id -> Freunde-Badges blieben immer bei 0).
    $friends = $count('friends', "(requester_id = :m OR addressee_id = :m2) AND status = 'accepted'", [':m' => $memberId, ':m2' => $memberId]);
    return [
        'logins' => $logins,
        'december_logins' => $decemberLogins,
        'points' => $points,
        'level' => function_exists('memberLevel') ? memberLevel($points) : 1,
        'streak' => $streak,
        'profile_fields' => $profileFields,
        'email_confirmed' => $emailConfirmed,
        'welcome_done' => $welcomeDone,
        'twofa' => $twofa,
        'member_days' => $memberDays,
        'wall_posts' => $count('wall_posts', 'member_id = :m AND repost_of IS NULL', $m),
        'wall_media' => $count('wall_posts', "member_id = :m AND repost_of IS NULL AND (COALESCE(image_path,'') <> '' OR COALESCE(image_url,'') <> '' OR COALESCE(video_url,'') <> '')", $m),
        'christmas_posts' => $count('wall_posts', 'member_id = :m AND repost_of IS NULL AND MONTH(created_at) = 12', $m),
        'reposts_given' => $count('wall_reposts', 'member_id = :m', $m),
        'wall_saved' => $count('wall_saved', 'member_id = :m', $m),
        'comments' => $count('wall_comments', 'member_id = :m', $m),
        'reactions_given' => $count('wall_reactions', 'member_id = :m', $m),
        'reactions_received' => $join('SELECT COUNT(*) FROM {wall_reactions} r JOIN {wall_posts} p ON p.id = r.post_id WHERE p.member_id = :m AND r.member_id <> :m2', [':m' => $memberId, ':m2' => $memberId]),
        'comment_likes_given' => $count('wall_comment_likes', 'member_id = :m', $m),
        'forum_topics' => $count('forum_topics', 'member_id = :m', $m),
        'forum_posts' => $count('forum_posts', 'member_id = :m', $m),
        'forum_votes' => $count('forum_post_votes', 'member_id = :m', $m),
        'best_answers' => $join('SELECT COUNT(*) FROM {forum_topics} t JOIN {forum_posts} p ON p.id = t.best_post_id WHERE p.member_id = :m', $m),
        'chat_messages' => $count('chat_messages', 'sender_id = :m AND is_deleted = 0', $m),
        'chat_voice' => $count('chat_messages', "sender_id = :m AND is_deleted = 0 AND COALESCE(voice_path,'') <> ''", $m),
        'chat_images' => $count('chat_messages', "sender_id = :m AND is_deleted = 0 AND COALESCE(image_path,'') <> ''", $m),
        'chat_reactions' => $count('chat_reactions', 'member_id = :m', $m),
        'clips' => $count('clips', 'member_id = :m', $m),
        'clip_likes_received' => $join('SELECT COUNT(*) FROM {clip_likes} l JOIN {clips} c ON c.id = l.clip_id WHERE c.member_id = :m AND l.member_id <> :m2', [':m' => $memberId, ':m2' => $memberId]),
        'clip_comments' => $count('clip_comments', 'member_id = :m', $m),
        'stories' => $count('wall_stories', 'member_id = :m', $m),
        'story_reactions' => $count('story_reactions', 'member_id = :m', $m),
        'friends' => $friends,
        'follows_given' => $count('member_follows', 'follower_id = :m', $m),
        'followers' => $count('member_follows', 'followed_id = :m', $m),
        'quests_done' => $count('member_daily_quests', 'member_id = :m AND done = 1', $m),
        'games' => $count('game_scores', 'member_id = :m', $m),
        'wheel' => $count('wheel_spins', 'member_id = :m', $m),
        'wheel_jackpot' => $count('wheel_spins', 'member_id = :m AND prize >= 250', $m),
        'pets' => $count('member_pets', 'member_id = :m', $m),
        'pet_care' => $count('pet_care_log', 'member_id = :m', $m),
        'pet_level' => $join('SELECT COALESCE(MAX(`level`),0) FROM {member_pets} WHERE member_id = :m', $m),
        'shop' => $count('member_inventory', 'member_id = :m', $m),
        'gifts_given' => $count('member_inventory', 'gifted_by = :m', $m),
        'daily_claims' => $count('shop_daily_claims', 'member_id = :m', $m),
        'events_joined' => $count('event_registrations', "member_id = :m AND status IN ('registered','waitlist')", $m),
        'squad' => $count('squad_memberships', 'member_id = :m', $m),
        'squad_posts' => $count('squad_posts', 'member_id = :m', $m),
        'lfg_posts' => $count('lfg_posts', 'member_id = :m', $m),
        'poll_votes' => $count('poll_votes', 'member_id = :m', $m),
        'competitions' => $count('competition_entries', 'member_id = :m', $m),
        'advent_opens' => $count('advent_opens', 'member_id = :m', $m),
        'badges_earned' => $count('member_badges', 'member_id = :m', $m),
    ];
}

/** Badges automatisch vergeben (Login, Punkte, Beiträge …). Gibt neue Badges zurück. */
function v70CheckBadges(int $memberId): array
{
    $badges = v70AllBadges();
    if ($badges === []) {
        return [];
    }
    $new = [];
    $pdo = getPDO();
    // v8.7.0: zwei Durchläufe, damit Meilensteine (badges_earned)
    // im selben Check mit auslösen, wenn andere Badges fallen.
    for ($pass = 0; $pass < 2; $pass++) {
    $metrics = v70BadgeMetrics($memberId);
    $mine = array_column(v70MyBadges($memberId), 'id');
    $awardedThisPass = 0;
    foreach ($badges as $badge) {
        $key = (string) $badge['rule_key'];
        if ($key === '' || in_array((int) $badge['id'], $mine, true)) {
            continue;
        }
        if (($metrics[$key] ?? 0) >= (int) $badge['rule_value']) {
            try {
                $pdo->prepare('INSERT IGNORE INTO {member_badges} (member_id, badge_id) VALUES (:m, :b)')->execute([':m' => $memberId, ':b' => (int) $badge['id']]);
                if ((int) $badge['points'] > 0) {
                    awardPoints($memberId, 'badge', (int) $badge['points'], 'badge-' . $badge['slug'] . '-' . $memberId);
                }
                if (function_exists('notifyMember')) {
                    notifyMember($memberId, 'badge', null, (int) $badge['id'], 'Neues Badge: ' . $badge['name'] . ' (+' . (int) $badge['points'] . ' Punkte)!', 'badges.php');
                }
                // v7.3: Plugin Saison-Effekte — Konfetti bei Badge-Freischaltung.
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['konfetti'] = 1;
                }
                $new[] = $badge;
                $awardedThisPass++;
            } catch (Throwable $ex) {
            }
        }
    }
    if ($awardedThisPass === 0) {
        break;
    }
    }
    return $new;
}

/* ================= Login-Streak + Tagesbonus ================= */

/**
 * Täglicher Login: +5 Punkte, Streak-Zähler. Ein verpasster Tag wird
 * durch einen Streak-Freezer gerettet (sonst Streak zurück auf 1).
 * Wird aus memberLogin() aufgerufen — nur einmal je Tag (ref_key).
 */
function v70ProcessDailyLogin(array $member): array
{
    $memberId = (int) $member['id'];
    $today = date('Y-m-d');
    $last = (string) ($member['streak_last_date'] ?? '');
    if ($last === $today) {
        return ['streak' => (int) ($member['login_streak'] ?? 0), 'bonus' => 0, 'frozen' => false, 'already' => true];
    }
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $beforeYesterday = date('Y-m-d', strtotime('-2 days'));
    $streak = 1;
    $frozen = false;
    if ($last === $yesterday) {
        $streak = (int) ($member['login_streak'] ?? 0) + 1;
    } elseif ($last === $beforeYesterday && (int) ($member['streak_freezer'] ?? 0) > 0) {
        $streak = (int) ($member['login_streak'] ?? 0) + 1;
        $frozen = true;
        getPDO()->prepare('UPDATE {members} SET streak_freezer = streak_freezer - 1 WHERE id = :m')->execute([':m' => $memberId]);
    }
    getPDO()->prepare('UPDATE {members} SET login_streak = :s, streak_last_date = :d WHERE id = :m')->execute([':s' => $streak, ':d' => $today, ':m' => $memberId]);
    $bonus = 5 + ($streak % 7 === 0 ? 20 : 0); // jede 7. Streak-Woche +20 extra
    v70Award($memberId, 'login_tagesbonus', $bonus, 'login-' . $today . '-' . $memberId);
    v70MarkQuestDone($memberId, 'login');
    $newBadges = v70CheckBadges($memberId);
    if (function_exists('notifyMember') && $streak >= 3) {
        notifyMember($memberId, 'streak', null, 0, 'Login-Streak: ' . $streak . ' Tage in Folge! (+' . $bonus . ' Punkte)', 'mein-profil.php');
    }
    return ['streak' => $streak, 'bonus' => $bonus, 'frozen' => $frozen, 'already' => false, 'badges' => $newBadges];
}

/* ================= Tagesaufgaben & Onboarding ================= */

function v70QuestDefinitions(): array
{
    return [
        'login' => ['label' => 'Heute einloggen', 'points' => 5],
        'wall' => ['label' => 'Einen Wall-Beitrag schreiben', 'points' => 10],
        'kommentar' => ['label' => 'Einen Kommentar schreiben', 'points' => 5],
        'reaktion' => ['label' => 'Auf einen Beitrag reagieren', 'points' => 5],
        'spiel' => ['label' => 'Ein Mini-Spiel spielen', 'points' => 10],
        'haustier' => ['label' => 'Dein Haustier versorgen', 'points' => 10],
    ];
}

/** Tagesaufgabe als erledigt markieren (+Punkte, einmal je Tag). */
function v70MarkQuestDone(int $memberId, string $key): bool
{
    $defs = v70QuestDefinitions();
    if (!isset($defs[$key]) || !v70TableExists('member_daily_quests')) {
        return false;
    }
    $pdo = getPDO();
    try {
        $stmt = $pdo->prepare('INSERT INTO {member_daily_quests} (member_id, quest_key, quest_date, done) VALUES (:m, :k, CURDATE(), 1) ON DUPLICATE KEY UPDATE done = 1');
        $stmt->execute([':m' => $memberId, ':k' => $key]);
        if ($stmt->rowCount() > 0) {
            // rowCount 1 = neu angelegt (Punkte), 2 = Update (schon erledigt).
            // Sicherer: Punkte nur bei INSERT — rowCount() ist bei
            // ON DUPLICATE KEY UPDATE 1 bei INSERT, 2 bei UPDATE.
            if ((int) $stmt->rowCount() === 1) {
                awardPoints($memberId, 'tagesaufgabe', (int) $defs[$key]['points'], 'quest-' . $key . '-' . date('Y-m-d') . '-' . $memberId);
                v70CheckBadges($memberId); // v8.7.0: Quest-Badges sofort
                return true;
            }
        }
    } catch (Throwable $ex) {
    }
    return false;
}

function v70TodaysQuests(int $memberId): array
{
    $defs = v70QuestDefinitions();
    $done = [];
    if (v70TableExists('member_daily_quests')) {
        try {
            $stmt = getPDO()->prepare('SELECT quest_key FROM {member_daily_quests} WHERE member_id = :m AND quest_date = CURDATE() AND done = 1');
            $stmt->execute([':m' => $memberId]);
            $done = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $ex) {
        }
    }
    $out = [];
    foreach ($defs as $key => $def) {
        $out[] = ['key' => $key, 'label' => $def['label'], 'points' => $def['points'], 'done' => in_array($key, $done, true)];
    }
    return $out;
}

/** Onboarding: 6 Schritte — Profilbild, Über-mich, erster Wall-Beitrag, erster Freund, Gruppe, Forum-Beitrag. */
function v70OnboardingSteps(array $member): array
{
    $pdo = getPDO();
    $id = (int) $member['id'];
    $hasWall = $hasForum = $hasGruppe = $hasFriend = false;
    try {
        $hasWall = (int) $pdo->query('SELECT COUNT(*) FROM {wall_posts} WHERE member_id = ' . $id . ' AND repost_of IS NULL')->fetchColumn() > 0;
    } catch (Throwable $ex) {
    }
    try {
        $hasForum = (int) $pdo->query('SELECT COUNT(*) FROM {forum_posts} WHERE member_id = ' . $id)->fetchColumn() > 0;
    } catch (Throwable $ex) {
    }
    try {
        $hasGruppe = (int) $pdo->query('SELECT COUNT(*) FROM {squad_memberships} WHERE member_id = ' . $id)->fetchColumn() > 0;
    } catch (Throwable $ex) {
    }
    try {
        $hasFriend = (int) $pdo->query('SELECT COUNT(*) FROM {friends} WHERE (requester_id = ' . $id . ' OR addressee_id = ' . $id . ") AND status = 'accepted'")->fetchColumn() > 0; // v7.6: Spalten heißen requester_id/addressee_id (vorher member_id/friend_id = nie erledigt)
    } catch (Throwable $ex) {
    }
    return [
        ['key' => 'avatar', 'label' => 'Profilbild hochladen', 'link' => 'profil-bearbeiten.php', 'done' => trim((string) ($member['avatar_url'] ?? '')) !== ''],
        ['key' => 'bio', 'label' => 'Über-mich-Text schreiben', 'link' => 'profil-bearbeiten.php', 'done' => trim((string) ($member['bio'] ?? '')) !== ''],
        ['key' => 'wall', 'label' => 'Ersten Wall-Beitrag schreiben', 'link' => 'wall.php', 'done' => $hasWall],
        ['key' => 'freund', 'label' => 'Ersten Freund finden', 'link' => 'mitglieder.php', 'done' => $hasFriend],
        ['key' => 'squad', 'label' => 'Einer Gruppe beitreten', 'link' => 'gruppen.php', 'done' => $hasGruppe],
        ['key' => 'forum', 'label' => 'Ersten Forum-Beitrag schreiben', 'link' => 'forum.php', 'done' => $hasForum],
    ];
}

/** Wöchentliche Top 5 nach Punkten der letzten 7 Tage. */
function v70WeeklyTop5(): array
{
    return v70WeeklyTop(5);
}

/** v8.2.1: Wöchentliche Top-Mitglieder (letzte 7 Tage), Limit frei wählbar. */
function v70WeeklyTop(int $limit = 10): array
{
    $limit = max(1, min(50, $limit));
    try {
        $stmt = getPDO()->query("SELECT m.id, m.username, m.display_name, m.avatar_url, m.points, SUM(pl.points) AS wpoints FROM {points_log} pl JOIN {members} m ON m.id = pl.member_id WHERE pl.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND m.status = 'active' GROUP BY pl.member_id ORDER BY wpoints DESC, m.username ASC LIMIT " . $limit);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= Stories (24h) ================= */

function v70PruneExpiredStories(): void
{
    if (!v70TableExists('wall_stories')) {
        return;
    }
    try {
        getPDO()->prepare('DELETE FROM {wall_stories} WHERE expires_at <= NOW()')->execute();
    } catch (Throwable $ex) {
    }
}

function v70CreateWallStory(int $memberId, string $text, string $imagePath = ''): array
{
    if (trim($text) === '' && $imagePath === '') {
        return ['ok' => false, 'error' => 'Bitte einen Text eingeben oder ein Bild hochladen.'];
    }
    if (mb_strlen($text) > 200) {
        return ['ok' => false, 'error' => 'Eine Story darf höchstens 200 Zeichen haben.'];
    }
    v70PruneExpiredStories();
    getPDO()->prepare('INSERT INTO {wall_stories} (member_id, `text`, image_path, expires_at) VALUES (:m, :t, :i, DATE_ADD(NOW(), INTERVAL 24 HOUR))')->execute([':m' => $memberId, ':t' => $text, ':i' => $imagePath]);
    return ['ok' => true, 'msg' => 'Story erstellt — sie ist 24 Stunden sichtbar.'];
}

function v70ActiveWallStories(int $limit = 20, int $viewerId = 0): array
{
    v70PruneExpiredStories();
    if (!v70TableExists('wall_stories')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT ws.*, m.username, m.display_name, m.avatar_url FROM {wall_stories} ws JOIN {members} m ON m.id = ws.member_id WHERE ws.expires_at > NOW() AND m.status = \'active\' ORDER BY ws.created_at DESC LIMIT :lim');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows=$stmt->fetchAll(); return $viewerId>0?privacyFilterRows(['id'=>$viewerId,'status'=>'active'],$rows,'member_id','privacy_posts'):[];
    } catch (Throwable $ex) {
        return [];
    }
}

function v70ViewWallStory(int $storyId): void
{
    if (!v70TableExists('wall_stories')) {
        return;
    }
    try {
        getPDO()->prepare('UPDATE {wall_stories} SET views = views + 1 WHERE id = :id')->execute([':id' => $storyId]);
    } catch (Throwable $ex) {
    }
}

/* ================= Wall: Reaktionen, Entwürfe, Merken ================= */

function v70Reactions(): array
{
    return [
        'like' => '👍 Like',
        'liebe' => '❤️ Liebe',
        'haha' => '😂 Haha',
        'wow' => '😮 Wow',
        'traurig' => '😢 Traurig',
        'wuetend' => '😡 Wütend',
    ];
}

function v70SetWallReaction(int $memberId, int $postId, string $reaction): array
{
    if (!isset(v70Reactions()[$reaction]) || !v70TableExists('wall_reactions')) {
        return ['ok' => false, 'error' => 'Unbekannte Reaktion.'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT reaction FROM {wall_reactions} WHERE post_id = :p AND member_id = :m LIMIT 1');
    $stmt->execute([':p' => $postId, ':m' => $memberId]);
    $old = $stmt->fetchColumn();
    if ($old === $reaction) {
        // Gleiche Reaktion nochmal = zurücknehmen.
        $pdo->prepare('DELETE FROM {wall_reactions} WHERE post_id = :p AND member_id = :m')->execute([':p' => $postId, ':m' => $memberId]);
        if ($reaction === 'like') {
            $pdo->prepare('DELETE FROM {wall_likes} WHERE post_id = :p AND member_id = :m')->execute([':p' => $postId, ':m' => $memberId]);
        }
        return ['ok' => true, 'msg' => 'Reaktion zurückgenommen.'];
    }
    $pdo->prepare('INSERT INTO {wall_reactions} (post_id, member_id, reaction) VALUES (:p, :m, :r) ON DUPLICATE KEY UPDATE reaction = VALUES(reaction)')->execute([':p' => $postId, ':m' => $memberId, ':r' => $reaction]);
    if ($reaction === 'like') {
        try {
            $pdo->prepare('INSERT IGNORE INTO {wall_likes} (post_id, member_id) VALUES (:p, :m)')->execute([':p' => $postId, ':m' => $memberId]);
            $aStmt = $pdo->prepare('SELECT member_id FROM {wall_posts} WHERE id = :id LIMIT 1');
            $aStmt->execute([':id' => $postId]);
            $aRow = $aStmt->fetch();
            if ($aRow !== false) {
                awardPoints((int) $aRow['member_id'], 'wall_like_erhalten', 1, 'walllike-' . $postId . '-' . $memberId);
            }
        } catch (Throwable $ex) {
        }
    } elseif ($old === 'like') {
        $pdo->prepare('DELETE FROM {wall_likes} WHERE post_id = :p AND member_id = :m')->execute([':p' => $postId, ':m' => $memberId]);
    }
    v70MarkQuestDone($memberId, 'reaktion');
    return ['ok' => true, 'msg' => 'Reaktion gespeichert.'];
}

function v70WallReactionCounts(int $postId): array
{
    $out = array_fill_keys(array_keys(v70Reactions()), 0);
    if (!v70TableExists('wall_reactions')) {
        return $out;
    }
    try {
        $stmt = getPDO()->prepare('SELECT reaction, COUNT(*) AS c FROM {wall_reactions} WHERE post_id = :p GROUP BY reaction');
        $stmt->execute([':p' => $postId]);
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['reaction']] = (int) $row['c'];
        }
    } catch (Throwable $ex) {
    }
    return $out;
}

function v70MyWallReaction(int $memberId, int $postId): string
{
    if (!v70TableExists('wall_reactions')) {
        return '';
    }
    $stmt = getPDO()->prepare('SELECT reaction FROM {wall_reactions} WHERE post_id = :p AND member_id = :m LIMIT 1');
    $stmt->execute([':p' => $postId, ':m' => $memberId]);
    return (string) ($stmt->fetchColumn() ?: '');
}

/** Spoiler-Syntax ||text|| → klickbarer Spoiler (auf bereits escaptem HTML). */
function v70RenderSpoilers(string $html): string
{
    return preg_replace_callback(
        '/\|\|(.+?)\|\|/s',
        static fn(array $m): string => '<span class="spoiler" onclick="this.classList.toggle(\'spoiler-open\')" title="Spoiler — klicken zum Anzeigen">' . $m[1] . '</span>',
        $html
    ) ?? $html;
}

function v70SaveWallDraft(int $memberId, string $content, string $imageUrl = '', string $videoUrl = ''): void
{
    if (!v70TableExists('wall_drafts')) {
        return;
    }
    try {
        getPDO()->prepare('INSERT INTO {wall_drafts} (member_id, content, image_url, video_url) VALUES (:m, :c, :i, :v) ON DUPLICATE KEY UPDATE content = VALUES(content), image_url = VALUES(image_url), video_url = VALUES(video_url)')->execute([':m' => $memberId, ':c' => $content, ':i' => $imageUrl, ':v' => $videoUrl]);
    } catch (Throwable $ex) {
    }
}

function v70LoadWallDraft(int $memberId): array
{
    if (!v70TableExists('wall_drafts')) {
        return ['content' => '', 'image_url' => '', 'video_url' => ''];
    }
    $stmt = getPDO()->prepare('SELECT content, image_url, video_url FROM {wall_drafts} WHERE member_id = :m LIMIT 1');
    $stmt->execute([':m' => $memberId]);
    $row = $stmt->fetch();
    return $row === false ? ['content' => '', 'image_url' => '', 'video_url' => ''] : $row;
}

function v70ToggleWallSaved(int $memberId, int $postId): array
{
    if (!v70TableExists('wall_saved')) {
        return ['ok' => false, 'error' => 'Merken ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id FROM {wall_saved} WHERE member_id = :m AND post_id = :p LIMIT 1');
    $stmt->execute([':m' => $memberId, ':p' => $postId]);
    if ($stmt->fetch() !== false) {
        $pdo->prepare('DELETE FROM {wall_saved} WHERE member_id = :m AND post_id = :p')->execute([':m' => $memberId, ':p' => $postId]);
        return ['ok' => true, 'saved' => false, 'msg' => 'Beitrag nicht mehr gemerkt.'];
    }
    $ps=$pdo->prepare('SELECT * FROM {wall_posts} WHERE id=:p LIMIT 1');$ps->execute([':p'=>$postId]);$post=$ps->fetch();if(!$post||!canViewWallPostRow(['id'=>$memberId,'status'=>'active'],$post))return ['ok'=>false,'error'=>'Beitrag nicht sichtbar.'];
    $pdo->prepare('INSERT INTO {wall_saved} (member_id, post_id) VALUES (:m, :p)')->execute([':m' => $memberId, ':p' => $postId]);
    return ['ok' => true, 'saved' => true, 'msg' => 'Beitrag gemerkt — du findest ihn unter „Gemerkte Beiträge“.'];
}

function v70IsWallSaved(int $memberId, int $postId): bool
{
    if (!v70TableExists('wall_saved')) {
        return false;
    }
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {wall_saved} WHERE member_id = :m AND post_id = :p');
    $stmt->execute([':m' => $memberId, ':p' => $postId]);
    return (int) $stmt->fetchColumn() > 0;
}

function v70MySavedPosts(int $memberId, int $limit = 30): array
{
    if (!v70TableExists('wall_saved')) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT ws.created_at AS saved_at, wp.*, m.username, m.display_name, m.avatar_url, m.points, m.verified FROM {wall_saved} ws JOIN {wall_posts} wp ON wp.id = ws.post_id JOIN {members} m ON m.id = wp.member_id WHERE ws.member_id = :m AND wp.status = \'visible\' ORDER BY ws.created_at DESC LIMIT :lim');
        $stmt->bindValue(':m', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_values(array_filter($stmt->fetchAll(),fn($r)=>canViewWallPostRow(['id'=>$memberId,'status'=>'active'],$r)));
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= Forum: Voting, Beste Antwort, Abos ================= */

function v70ForumVoteScore(int $postId): int
{
    if (!v70TableExists('forum_post_votes')) {
        return 0;
    }
    $stmt = getPDO()->prepare('SELECT COALESCE(SUM(vote), 0) FROM {forum_post_votes} WHERE post_id = :p');
    $stmt->execute([':p' => $postId]);
    return (int) $stmt->fetchColumn();
}

function v70MyForumVote(int $memberId, int $postId): int
{
    if (!v70TableExists('forum_post_votes')) {
        return 0;
    }
    $stmt = getPDO()->prepare('SELECT vote FROM {forum_post_votes} WHERE post_id = :p AND member_id = :m LIMIT 1');
    $stmt->execute([':p' => $postId, ':m' => $memberId]);
    return (int) ($stmt->fetchColumn() ?: 0);
}

function v70VoteForumPost(int $memberId, int $postId, int $vote): array
{
    if (!in_array($vote, [1, -1], true) || !v70TableExists('forum_post_votes')) {
        return ['ok' => false, 'error' => 'Ungültige Stimme.'];
    }
    $pdo = getPDO();
    $old = v70MyForumVote($memberId, $postId);
    if ($old === $vote) {
        $pdo->prepare('DELETE FROM {forum_post_votes} WHERE post_id = :p AND member_id = :m')->execute([':p' => $postId, ':m' => $memberId]);
        return ['ok' => true, 'msg' => 'Stimme zurückgenommen.'];
    }
    $pdo->prepare('INSERT INTO {forum_post_votes} (post_id, member_id, vote) VALUES (:p, :m, :v) ON DUPLICATE KEY UPDATE vote = VALUES(vote)')->execute([':p' => $postId, ':m' => $memberId, ':v' => $vote]);
    return ['ok' => true, 'msg' => $vote === 1 ? 'Hochgevotet.' : 'Runtergevotet.'];
}

function v70SetBestAnswer(int $memberId, int $topicId, int $postId, bool $isCreator, bool $isMod): array
{
    if (!$isCreator && !$isMod) {
        return ['ok' => false, 'error' => 'Nur der Themen-Ersteller oder ein Moderator kann die beste Antwort markieren.'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id FROM {forum_posts} WHERE id = :p AND topic_id = :t LIMIT 1');
    $stmt->execute([':p' => $postId, ':t' => $topicId]);
    if ($stmt->fetch() === false) {
        return ['ok' => false, 'error' => 'Antwort nicht gefunden.'];
    }
    $pdo->prepare('UPDATE {forum_topics} SET best_post_id = :p, is_solved = 1 WHERE id = :t')->execute([':p' => $postId, ':t' => $topicId]);
    return ['ok' => true, 'msg' => 'Beste Antwort markiert — Thema ist gelöst.'];
}

function v70ToggleForumSubscription(int $memberId, int $topicId): array
{
    if (!v70TableExists('forum_subscriptions')) {
        return ['ok' => false, 'error' => 'Abos sind noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id FROM {forum_subscriptions} WHERE topic_id = :t AND member_id = :m LIMIT 1');
    $stmt->execute([':t' => $topicId, ':m' => $memberId]);
    if ($stmt->fetch() !== false) {
        $pdo->prepare('DELETE FROM {forum_subscriptions} WHERE topic_id = :t AND member_id = :m')->execute([':t' => $topicId, ':m' => $memberId]);
        return ['ok' => true, 'subscribed' => false, 'msg' => 'Abo beendet.'];
    }
    $pdo->prepare('INSERT INTO {forum_subscriptions} (topic_id, member_id) VALUES (:t, :m)')->execute([':t' => $topicId, ':m' => $memberId]);
    return ['ok' => true, 'subscribed' => true, 'msg' => 'Thema abonniert — du bekommst eine Benachrichtigung bei neuen Antworten.'];
}

function v70IsForumSubscribed(int $memberId, int $topicId): bool
{
    if (!v70TableExists('forum_subscriptions')) {
        return false;
    }
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {forum_subscriptions} WHERE topic_id = :t AND member_id = :m');
    $stmt->execute([':t' => $topicId, ':m' => $memberId]);
    return (int) $stmt->fetchColumn() > 0;
}

/** Abonnenten eines Themas bei einer neuen Antwort benachrichtigen. */
function v70NotifyForumSubscribers(int $topicId, int $exceptMemberId, int $postId, string $topicTitle): void
{
    if (!v70TableExists('forum_subscriptions') || !function_exists('notifyMember')) {
        return;
    }
    try {
        $stmt = getPDO()->prepare('SELECT s.member_id FROM {forum_subscriptions} s JOIN {forum_topics} t ON t.id=s.topic_id WHERE s.topic_id = :t AND s.member_id != :e AND s.member_id != t.member_id');
        $stmt->execute([':t' => $topicId, ':e' => $exceptMemberId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $mid) {
            notifyMember((int) $mid, 'forum_reply', $exceptMemberId, $postId, 'Neue Antwort im abonnierten Thema „' . mb_substr($topicTitle, 0, 80) . '“. ', 'forum-thema.php?id=' . $topicId . '#post-' . $postId);
        }
    } catch (Throwable $ex) {
    }
}

/* ================= Gruppe-LFG ================= */

function v70LfgGames(): array
{
    return ['Fortnite', 'Valorant', 'Minecraft', 'CS2', 'Rocket League'];
}

function v70CreateLfg(int $memberId, array $data): array
{
    $game = (string) ($data['game'] ?? '');
    $mode = (string) ($data['mode'] ?? '');
    $size = max(1, min(4, (int) ($data['size'] ?? 2)));
    if (!in_array($game, v70LfgGames(), true)) {
        return ['ok' => false, 'error' => 'Bitte ein Spiel wählen.'];
    }
    if (!in_array($mode, ['Ranked', 'Casual', 'Turnier'], true)) {
        return ['ok' => false, 'error' => 'Bitte einen Modus wählen.'];
    }
    $pdo = getPDO();
    $pdo->prepare('INSERT INTO {lfg_posts} (member_id, game, mode, `size`, skill, mic, region, note, expires_at) VALUES (:m, :g, :mo, :s, :sk, :mic, :r, :n, DATE_ADD(NOW(), INTERVAL 30 MINUTE))')->execute([
        ':m' => $memberId,
        ':g' => $game,
        ':mo' => $mode,
        ':s' => $size,
        ':sk' => mb_substr(trim((string) ($data['skill'] ?? '')), 0, 50),
        ':mic' => !empty($data['mic']) ? 1 : 0,
        ':r' => mb_substr(trim((string) ($data['region'] ?? '')), 0, 50),
        ':n' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 200),
    ]);
    return ['ok' => true, 'msg' => 'LFG-Eintrag erstellt — er läuft nach 30 Minuten automatisch ab.'];
}

function v70ActiveLfgPosts(): array
{
    if (!v70TableExists('lfg_posts')) {
        return [];
    }
    try {
        getPDO()->prepare("UPDATE {lfg_posts} SET status = 'closed' WHERE status = 'open' AND expires_at <= NOW()")->execute();
        $stmt = getPDO()->query("SELECT l.*, m.username, m.display_name, m.avatar_url FROM {lfg_posts} l JOIN {members} m ON m.id = l.member_id WHERE l.status = 'open' AND l.expires_at > NOW() AND m.status = 'active' ORDER BY l.created_at DESC LIMIT 30");
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

/* ================= Clips: Upload / Likes / Kommentare ================= */

/** Kurzvideos hochladen (MP4/WebM, max. 50 MB) — Härtung wie Wall-Bilder. */
function v70HandleClipUpload(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Der Video-Upload ist fehlgeschlagen.'];
    }
    if ((int) ($file['size'] ?? 0) > 50 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Das Video darf höchstens 50 MB groß sein.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Der Video-Upload ist fehlgeschlagen.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) ($finfo->file($tmp) ?: '');
    $allowed = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Nur MP4- oder WebM-Videos sind erlaubt.'];
    }
    $dir = __DIR__ . '/../uploads/clips';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'error' => 'Der Upload-Ordner konnte nicht angelegt werden.'];
    }
    $name = 'clip_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Das Video konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/clips/' . $name];
}

function v70ToggleClipLike(int $memberId, int $clipId): array
{
    if (!v70TableExists('clip_likes')) {
        return ['ok' => false, 'error' => 'Likes sind noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id FROM {clip_likes} WHERE clip_id = :c AND member_id = :m LIMIT 1');
    $stmt->execute([':c' => $clipId, ':m' => $memberId]);
    if ($stmt->fetch() !== false) {
        $pdo->prepare('DELETE FROM {clip_likes} WHERE clip_id = :c AND member_id = :m')->execute([':c' => $clipId, ':m' => $memberId]);
        return ['ok' => true, 'liked' => false, 'msg' => 'Like zurückgenommen.'];
    }
    $pdo->prepare('INSERT INTO {clip_likes} (clip_id, member_id) VALUES (:c, :m)')->execute([':c' => $clipId, ':m' => $memberId]);
    return ['ok' => true, 'liked' => true, 'msg' => 'Clip gelikt.'];
}

function v70ClipStats(int $clipId): array
{
    $out = ['likes' => 0, 'comments' => 0, 'views' => 0];
    try {
        $pdo = getPDO();
        $out['likes'] = (int) $pdo->query('SELECT COUNT(*) FROM {clip_likes} WHERE clip_id = ' . (int) $clipId)->fetchColumn();
        $out['comments'] = (int) $pdo->query('SELECT COUNT(*) FROM {clip_comments} WHERE clip_id = ' . (int) $clipId)->fetchColumn();
        $out['views'] = (int) $pdo->query('SELECT views FROM {clips} WHERE id = ' . (int) $clipId)->fetchColumn();
    } catch (Throwable $ex) {
    }
    return $out;
}

/* ================= Umfragen & Wettbewerbe ================= */

function v70AllPolls(bool $openOnly = false): array
{
    if (!v70TableExists('polls')) {
        return [];
    }
    try {
        $sql = 'SELECT * FROM {polls}' . ($openOnly ? " WHERE status = 'open'" : '') . ' ORDER BY created_at DESC, id DESC';
        return getPDO()->query($sql)->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v70PollResults(int $pollId): array
{
    $out = ['options' => [], 'votes' => [], 'total' => 0, 'my_vote' => null];
    if (!v70TableExists('polls')) {
        return $out;
    }
    $stmt = getPDO()->prepare('SELECT * FROM {polls} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $pollId]);
    $poll = $stmt->fetch();
    if ($poll === false) {
        return $out;
    }
    $options = json_decode((string) $poll['options'], true);
    $out['options'] = is_array($options) ? array_values($options) : [];
    $out['votes'] = array_fill(0, count($out['options']), 0);
    try {
        $vStmt = getPDO()->prepare('SELECT option_index, COUNT(*) AS c FROM {poll_votes} WHERE poll_id = :p GROUP BY option_index');
        $vStmt->execute([':p' => $pollId]);
        foreach ($vStmt->fetchAll() as $row) {
            $idx = (int) $row['option_index'];
            if (isset($out['votes'][$idx])) {
                $out['votes'][$idx] = (int) $row['c'];
                $out['total'] += (int) $row['c'];
            }
        }
    } catch (Throwable $ex) {
    }
    return $out;
}

function v70VotePoll(int $memberId, int $pollId, int $optionIndex): array
{
    $results = v70PollResults($pollId);
    if ($results['options'] === [] || !isset($results['options'][$optionIndex])) {
        return ['ok' => false, 'error' => 'Umfrage oder Option nicht gefunden.'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT status, ends_at FROM {polls} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $pollId]);
    $poll = $stmt->fetch();
    if ($poll === false || (string) $poll['status'] !== 'open' || (!empty($poll['ends_at']) && strtotime((string) $poll['ends_at']) < time())) {
        return ['ok' => false, 'error' => 'Diese Umfrage ist beendet.'];
    }
    try {
        $pdo->prepare('INSERT INTO {poll_votes} (poll_id, option_index, member_id) VALUES (:p, :o, :m)')->execute([':p' => $pollId, ':o' => $optionIndex, ':m' => $memberId]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Du hast bei dieser Umfrage schon abgestimmt.'];
    }
    return ['ok' => true, 'msg' => 'Stimme abgegeben — danke!'];
}

function v70AllCompetitions(): array
{
    if (!v70TableExists('competitions')) {
        return [];
    }
    try {
        return getPDO()->query('SELECT c.*, m.username AS winner_username, m.display_name AS winner_display FROM {competitions} c LEFT JOIN {members} m ON m.id = c.winner_member_id ORDER BY c.created_at DESC, c.id DESC')->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v70JoinCompetition(int $memberId, int $competitionId, string $note = ''): array
{
    if (!v70TableExists('competition_entries')) {
        return ['ok' => false, 'error' => 'Wettbewerbe sind noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT status, ends_at FROM {competitions} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $competitionId]);
    $comp = $stmt->fetch();
    if ($comp === false || (string) $comp['status'] !== 'open' || (!empty($comp['ends_at']) && strtotime((string) $comp['ends_at']) < time())) {
        return ['ok' => false, 'error' => 'Dieser Wettbewerb ist beendet.'];
    }
    try {
        $pdo->prepare('INSERT INTO {competition_entries} (competition_id, member_id, note) VALUES (:c, :m, :n)')->execute([':c' => $competitionId, ':m' => $memberId, ':n' => mb_substr($note, 0, 500)]);
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Du nimmst an diesem Wettbewerb schon teil.'];
    }
    return ['ok' => true, 'msg' => 'Du nimmst teil — viel Glück!'];
}

/* ================= Changelog & Regeln ================= */

function v70AllChangelog(bool $publicOnly = false): array
{
    if (!v70TableExists('changelog')) {
        return [];
    }
    try {
        $sql = 'SELECT * FROM {changelog}' . ($publicOnly ? ' WHERE `public` = 1' : '') . ' ORDER BY created_at DESC, id DESC LIMIT 50';
        return getPDO()->query($sql)->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function v70RulesVersion(): int
{
    return (int) setting('rules_version', '1');
}

function v70RulesText(): string
{
    return (string) setting('rules_text', '');
}

function v70MemberNeedsRules(array $member): bool
{
    return v70RulesVersion() > (int) ($member['rules_accepted_version'] ?? 0);
}

function v70AcceptRules(int $memberId): void
{
    getPDO()->prepare('UPDATE {members} SET rules_accepted_version = :v WHERE id = :m')->execute([':v' => v70RulesVersion(), ':m' => $memberId]);
}

/* ================= Daten-Export ================= */

function v70MemberExportData(int $memberId): array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT id, username, email, display_name, bio, favorite_game, avatar_url, cover_image, profile_color, profile_song, signature, points, login_streak, streak_freezer, profile_title, frame_style, created_at, last_login FROM {members} WHERE id = :m LIMIT 1');
    $stmt->execute([':m' => $memberId]);
    $member = $stmt->fetch() ?: [];
    $fetch = static function (string $table, string $where) use ($pdo, $memberId): array {
        if (!v70TableExists($table)) {
            return [];
        }
        try {
            $stmt = $pdo->prepare('SELECT * FROM {' . $table . '} WHERE ' . $where . ' ORDER BY id DESC LIMIT 200');
            $stmt->execute([':m' => $memberId]);
            return $stmt->fetchAll();
        } catch (Throwable $ex) {
            return [];
        }
    };
    return [
        'exported_at' => date('c'),
        'site_version' => SITE_VERSION,
        'member' => $member,
        'wall_posts' => $fetch('wall_posts', 'member_id = :m'),
        'wall_comments' => $fetch('wall_comments', 'member_id = :m'),
        'friends' => $fetch('friends', 'member_id = :m OR friend_id = :m'),
        'points_log' => $fetch('points_log', 'member_id = :m'),
        'badges' => v70MyBadges($memberId),
        'inventory' => v70Inventory($memberId),
        'pets' => v70MyPets($memberId),
        'game_scores' => $fetch('game_scores', 'member_id = :m'),
        'wheel_spins' => $fetch('wheel_spins', 'member_id = :m'),
        'saved_posts' => v70MySavedPosts($memberId),
    ];
}
