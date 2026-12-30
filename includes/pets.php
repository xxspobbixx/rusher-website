<?php
// v10.3.9: Tamagotchi-Haustiere — Pflegewerte (Hunger, Glück, Energie,
// Sauberkeit, Gesundheit), Verfall über Zeit, Pflege-Aktionen mit
// Abklingzeiten (füttern, streicheln, spielen, Gassi, waschen, schlafen),
// Stimmungen, Haustier-Shop (Futter, Spielzeug, Pflege, Zubehör),
// Inventar, Zubehör anlegen, Pflege-Verlauf, Quest, Badges und
// Vernachlässigungs-Warnung (kein Tod — Gesundheit sinkt nie unter 10).
declare(strict_types=1);
require_once __DIR__ . '/gamification.php';

/** Pflegewerte + Verfall pro Stunde (negativ = sinkt). */
function petCareStats(): array
{
    return [
        'hunger' => ['label' => 'Sättigung', 'icon' => '🍗', 'decay' => 4.0],
        'happiness' => ['label' => 'Glück', 'icon' => '😊', 'decay' => 3.0],
        'energy' => ['label' => 'Energie', 'icon' => '⚡', 'decay' => 3.0],
        'cleanliness' => ['label' => 'Sauberkeit', 'icon' => '🫧', 'decay' => 2.0],
        'health' => ['label' => 'Gesundheit', 'icon' => '❤️', 'decay' => 0.0],
    ];
}

/** Pflege-Aktionen: Abklingzeit (Minuten), Effekte, XP. */
function petCareActions(): array
{
    return [
        'streicheln' => ['label' => 'Streicheln', 'icon' => '🤲', 'cooldown' => 30, 'xp' => 5,
            'effects' => ['happiness' => 12], 'msg' => 'genießt die Streicheleinheiten'],
        'spielen' => ['label' => 'Spielen', 'icon' => '🎾', 'cooldown' => 60, 'xp' => 10,
            'effects' => ['happiness' => 18, 'energy' => -10, 'hunger' => -5], 'msg' => 'tobt fröhlich herum'],
        'gassi' => ['label' => 'Gassi gehen', 'icon' => '🦮', 'cooldown' => 120, 'xp' => 15,
            'effects' => ['happiness' => 15, 'energy' => -15, 'hunger' => -8, 'cleanliness' => -6], 'msg' => 'kommt glücklich vom Gassi zurück'],
        'waschen' => ['label' => 'Waschen', 'icon' => '🛁', 'cooldown' => 240, 'xp' => 8,
            'effects' => ['cleanliness' => 45, 'happiness' => -3], 'msg' => 'glänzt wieder wie neu'],
        'schlafen' => ['label' => 'Schlafen legen', 'icon' => '🌙', 'cooldown' => 0, 'xp' => 5,
            'effects' => [], 'msg' => 'kuschelt sich ein und schläft'],
        'aufwecken' => ['label' => 'Aufwecken', 'icon' => '☀️', 'cooldown' => 0, 'xp' => 2,
            'effects' => [], 'msg' => 'wacht ausgeschlafen auf'],
    ];
}

function petCareReady(): bool
{
    return v70TableExists('pet_shop_items') && v70TableExists('member_pet_inventory')
        && v70TableExists('pet_care_log') && v70ColumnExists('member_pets', 'hunger');
}

function petDisplayName(array $mp): string
{
    $custom = trim((string) ($mp['custom_name'] ?? ''));
    return $custom !== '' ? $custom : (string) ($mp['name'] ?? 'Haustier');
}

function petIsSleeping(array $mp): bool
{
    $until = (string) ($mp['sleeping_until'] ?? '');
    return $until !== '' && strtotime($until) > time();
}

/**
 * Verfall seit last_decay_at anwenden (mind. 15 Minuten Abstand, damit
 * Rundung nichts frisst). Gesundheit: sinkt bei vernachlässigten Werten,
 * erholt sich sonst langsam, fällt nie unter 10 (kein Tod).
 * Warn-Benachrichtigung max. 1× pro 24 h und Haustier.
 */
function petCareApplyDecay(array $mp): array
{
    if (!petCareReady() || !isset($mp['hunger'])) {
        return $mp;
    }
    $last = (string) ($mp['last_decay_at'] ?? '');
    $lastTs = $last !== '' ? (int) strtotime($last) : 0;
    if ($lastTs <= 0) {
        try {
            getPDO()->prepare('UPDATE {member_pets} SET last_decay_at = NOW() WHERE id = :id')
                ->execute([':id' => (int) $mp['id']]);
        } catch (Throwable $ex) {
        }
        $mp['last_decay_at'] = date('Y-m-d H:i:s');
        return $mp;
    }
    $elapsed = time() - $lastTs;
    if ($elapsed < 900) {
        return $mp;
    }
    $hours = min(24 * 14, $elapsed / 3600);
    $sleeping = petIsSleeping($mp);
    $stats = [];
    foreach (petCareStats() as $key => $def) {
        $val = (float) ($mp[$key] ?? 80);
        if ($key === 'energy' && $sleeping) {
            $val += 14.0 * $hours; // Schlaf regeneriert Energie
        } elseif ($key !== 'health') {
            $rate = $def['decay'] * ($sleeping ? 0.4 : 1.0);
            $val -= $rate * $hours;
        }
        $stats[$key] = max(0, min(100, (int) round($val)));
    }
    $neglected = min($stats['hunger'], $stats['happiness'], $stats['energy'], $stats['cleanliness']) < 25;
    $health = (float) ($mp['health'] ?? 100);
    $health += ($neglected ? -2.0 : 1.5) * $hours;
    $stats['health'] = max(10, min(100, (int) round($health)));
    try {
        $pdo = getPDO();
        $pdo->prepare('UPDATE {member_pets} SET hunger = :hu, happiness = :ha, energy = :en, cleanliness = :cl, health = :he, last_decay_at = NOW() WHERE id = :id')
            ->execute([':hu' => $stats['hunger'], ':ha' => $stats['happiness'], ':en' => $stats['energy'],
                ':cl' => $stats['cleanliness'], ':he' => $stats['health'], ':id' => (int) $mp['id']]);
        // Vernachlässigungs-Warnung (max. 1×/24 h), sanft statt Tod.
        $warned = (string) ($mp['neglect_notified_at'] ?? '');
        if ($neglected && ($warned === '' || strtotime($warned) < time() - 86400)) {
            $pdo->prepare('UPDATE {member_pets} SET neglect_notified_at = NOW() WHERE id = :id')
                ->execute([':id' => (int) $mp['id']]);
            $mp['neglect_notified_at'] = date('Y-m-d H:i:s');
            require_once __DIR__ . '/notifications.php';
            if (function_exists('notifyMember')) {
                notifyMember((int) $mp['member_id'], 'pet_care', null, (int) $mp['id'],
                    petDisplayName($mp) . ' braucht dich! Ein Pflegewert ist niedrig — schau bei deinem Haustier vorbei. 🐾',
                    'pets.php', true);
            }
        }
    } catch (Throwable $ex) {
    }
    foreach ($stats as $k => $v) {
        $mp[$k] = $v;
    }
    $mp['last_decay_at'] = date('Y-m-d H:i:s');
    return $mp;
}

/** Stimmung aus den Werten: [key, Label, Emoji]. */
function petMood(array $mp): array
{
    if (petIsSleeping($mp)) {
        return ['sleeping', 'Schläft', '💤'];
    }
    $hunger = (int) ($mp['hunger'] ?? 80);
    $happy = (int) ($mp['happiness'] ?? 80);
    $energy = (int) ($mp['energy'] ?? 80);
    $clean = (int) ($mp['cleanliness'] ?? 80);
    $health = (int) ($mp['health'] ?? 100);
    $avg = (int) round(($hunger + $happy + $energy + $clean + $health) / 5);
    if ($health < 35) {
        return ['sick', 'Fühlt sich nicht gut', '🤒'];
    }
    if ($hunger < 25) {
        return ['hungry', 'Hungrig', '🍽️'];
    }
    if ($energy < 25) {
        return ['sleepy', 'Müde', '🥱'];
    }
    if ($clean < 25) {
        return ['dirty', 'Braucht ein Bad', '🫧'];
    }
    if ($avg >= 75) {
        return ['happy', 'Glücklich', '😍'];
    }
    if ($avg >= 50) {
        return ['ok', 'Zufrieden', '😊'];
    }
    if ($avg >= 32) {
        return ['sad', 'Etwas traurig', '🥺'];
    }
    return ['neglected', 'Vernachlässigt', '😢'];
}

function petAccessoryEmoji(string $slug): string
{
    if ($slug === '' || !petCareReady()) {
        return '';
    }
    try {
        $stmt = getPDO()->prepare("SELECT emoji FROM {pet_shop_items} WHERE slug = :s AND category = 'zubehoer' LIMIT 1");
        $stmt->execute([':s' => $slug]);
        return (string) ($stmt->fetchColumn() ?: '');
    } catch (Throwable $ex) {
        return '';
    }
}

/** Animiertes Haustier mit Stimmung + Zubehör (Overlay). */
function petCareAnimHtml(array $mp, string $size = 'lg'): string
{
    [$moodKey] = petMood($mp);
    return petAnimHtml((string) ($mp['emoji'] ?? '🐾'), (string) ($mp['slug'] ?? ''), $size,
        $moodKey, petAccessoryEmoji((string) ($mp['equipped_accessory'] ?? '')));
}

/** Alle eigenen Haustiere inkl. Verfall/Stimmung. */
function petCareMyPets(int $memberId): array
{
    $out = [];
    foreach (v70MyPets($memberId) as $mp) {
        $mp = petCareApplyDecay($mp);
        $mp['mood'] = petMood($mp);
        $mp['display_name'] = petDisplayName($mp);
        $mp['sleeping'] = petIsSleeping($mp);
        $out[] = $mp;
    }
    return $out;
}

function petCareGetOwn(int $memberId, int $memberPetId): ?array
{
    foreach (petCareMyPets($memberId) as $mp) {
        if ((int) $mp['id'] === $memberPetId) {
            return $mp;
        }
    }
    return null;
}

/** Restliche Abklingzeit in Minuten (0 = bereit). */
function petCareCooldownLeft(int $memberPetId, string $action): int
{
    $defs = petCareActions();
    $cd = (int) ($defs[$action]['cooldown'] ?? 0);
    if ($cd <= 0 || !petCareReady()) {
        return 0;
    }
    try {
        $stmt = getPDO()->prepare('SELECT MAX(created_at) FROM {pet_care_log} WHERE member_pet_id = :p AND action = :a');
        $stmt->execute([':p' => $memberPetId, ':a' => $action]);
        $last = (string) ($stmt->fetchColumn() ?: '');
        if ($last === '') {
            return 0;
        }
        $left = $cd - (int) floor((time() - (int) strtotime($last)) / 60);
        return max(0, $left);
    } catch (Throwable $ex) {
        return 0;
    }
}

function petCareLog(int $memberId, int $memberPetId, string $action, string $detail, int $xp): void
{
    try {
        getPDO()->prepare('INSERT INTO {pet_care_log} (member_id, member_pet_id, action, detail, xp_gained) VALUES (:m, :p, :a, :d, :x)')
            ->execute([':m' => $memberId, ':p' => $memberPetId, ':a' => $action, ':d' => mb_substr($detail, 0, 255), ':x' => $xp]);
    } catch (Throwable $ex) {
    }
}

/** XP gutschreiben, Levelaufstieg je 100 XP. Gibt [level, leveled] zurück. */
function petCareGainXp(array $mp, int $xp): array
{
    $total = (int) $mp['xp'] + $xp;
    $level = (int) $mp['level'];
    $leveled = false;
    while ($total >= 100) {
        $total -= 100;
        $level++;
        $leveled = true;
    }
    try {
        getPDO()->prepare('UPDATE {member_pets} SET xp = :x, `level` = :l WHERE id = :id')
            ->execute([':x' => $total, ':l' => $level, ':id' => (int) $mp['id']]);
    } catch (Throwable $ex) {
    }
    return [$level, $leveled];
}

function petCareAfterAction(int $memberId, array $mp, string $action, string $detail, int $xp): string
{
    petCareLog($memberId, (int) $mp['id'], $action, $detail, $xp);
    [$level, $leveled] = petCareGainXp($mp, $xp);
    v70MarkQuestDone($memberId, 'haustier');
    v70CheckBadges($memberId);
    $msg = petDisplayName($mp) . ' ' . $detail . ' (+' . $xp . ' XP).';
    if ($leveled) {
        $msg .= ' Levelaufstieg — jetzt Level ' . $level . '! 🎉';
        require_once __DIR__ . '/notifications.php';
        if (function_exists('notifyMember')) {
            notifyMember($memberId, 'pet_care', null, (int) $mp['id'],
                petDisplayName($mp) . ' ist jetzt Level ' . $level . '! 🎉', 'pets.php', true);
        }
    }
    return $msg;
}

/** Pflege-Aktion ausführen (streicheln/spielen/gassi/waschen/schlafen/aufwecken). */
function petCareDoAction(int $memberId, int $memberPetId, string $action): array
{
    $defs = petCareActions();
    if (!isset($defs[$action]) || !petCareReady()) {
        return ['ok' => false, 'error' => 'Diese Aktion gibt es nicht.'];
    }
    $mp = petCareGetOwn($memberId, $memberPetId);
    if ($mp === null) {
        return ['ok' => false, 'error' => 'Haustier nicht gefunden.'];
    }
    $sleeping = petIsSleeping($mp);
    if ($sleeping && $action !== 'aufwecken') {
        return ['ok' => false, 'error' => petDisplayName($mp) . ' schläft gerade 💤 — wecke es erst auf.'];
    }
    if (!$sleeping && $action === 'aufwecken') {
        return ['ok' => false, 'error' => petDisplayName($mp) . ' ist schon wach.'];
    }
    if ($action === 'schlafen' && (int) $mp['energy'] >= 95) {
        return ['ok' => false, 'error' => petDisplayName($mp) . ' ist noch gar nicht müde.'];
    }
    $left = petCareCooldownLeft($memberPetId, $action);
    if ($left > 0) {
        return ['ok' => false, 'error' => $defs[$action]['label'] . ' geht wieder in ' . $left . ' Minuten.'];
    }
    $pdo = getPDO();
    if ($action === 'schlafen') {
        $pdo->prepare('UPDATE {member_pets} SET sleeping_until = DATE_ADD(NOW(), INTERVAL 8 HOUR), last_care_at = NOW() WHERE id = :id')
            ->execute([':id' => $memberPetId]);
    } elseif ($action === 'aufwecken') {
        $pdo->prepare('UPDATE {member_pets} SET sleeping_until = NULL, last_care_at = NOW() WHERE id = :id')
            ->execute([':id' => $memberPetId]);
    } else {
        $sets = [];
        $params = [':id' => $memberPetId];
        foreach ($defs[$action]['effects'] as $key => $delta) {
            $val = max(0, min(100, (int) $mp[$key] + (int) $delta));
            $sets[] = $key . ' = :' . $key;
            $params[':' . $key] = $val;
        }
        $sets[] = 'last_care_at = NOW()';
        $pdo->prepare('UPDATE {member_pets} SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }
    $msg = petCareAfterAction($memberId, $mp, $action, $defs[$action]['msg'], (int) $defs[$action]['xp']);
    return ['ok' => true, 'msg' => $msg];
}

/* ================= Haustier-Shop & Inventar ================= */

function petShopCategories(): array
{
    return [
        'futter' => ['Futter', '🍗'],
        'spielzeug' => ['Spielzeug', '🎾'],
        'pflege' => ['Pflege', '🛁'],
        'zubehoer' => ['Zubehör', '🎀'],
    ];
}

function petShopItems(): array
{
    if (!petCareReady()) {
        return [];
    }
    try {
        return getPDO()->query('SELECT * FROM {pet_shop_items} ORDER BY category ASC, sort_order ASC, price ASC')->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function petInventory(int $memberId): array
{
    if (!petCareReady()) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT i.quantity, s.* FROM {member_pet_inventory} i JOIN {pet_shop_items} s ON s.id = i.item_id WHERE i.member_id = :m AND i.quantity > 0 ORDER BY s.category ASC, s.sort_order ASC');
        $stmt->execute([':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function petShopBuy(int $memberId, int $itemId): array
{
    if (!petCareReady()) {
        return ['ok' => false, 'error' => 'Haustier-Shop ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM {pet_shop_items} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $itemId]);
    $item = $stmt->fetch();
    if ($item === false) {
        return ['ok' => false, 'error' => 'Diesen Artikel gibt es nicht.'];
    }
    if ((int) $item['consumable'] !== 1) {
        $has = $pdo->prepare('SELECT quantity FROM {member_pet_inventory} WHERE member_id = :m AND item_id = :i');
        $has->execute([':m' => $memberId, ':i' => $itemId]);
        if ((int) ($has->fetchColumn() ?: 0) > 0) {
            return ['ok' => false, 'error' => '„' . $item['name'] . '“ hast du schon.'];
        }
    }
    if (!v70SpendPoints($memberId, (int) $item['price'], 'haustier_shop', 'petshop-' . $itemId . '-' . $memberId . '-' . time())) {
        return ['ok' => false, 'error' => 'Nicht genug Punkte — „' . $item['name'] . '“ kostet ' . (int) $item['price'] . ' Punkte.'];
    }
    $pdo->prepare('INSERT INTO {member_pet_inventory} (member_id, item_id, quantity) VALUES (:m, :i, 1) ON DUPLICATE KEY UPDATE quantity = quantity + 1')
        ->execute([':m' => $memberId, ':i' => $itemId]);
    return ['ok' => true, 'msg' => '„' . $item['name'] . '“ gekauft (-' . (int) $item['price'] . ' Punkte).'];
}

/** Inventar-Item bei einem Haustier einsetzen (Futter/Pflege verbraucht, Spielzeug/Zubehör bleibt). */
function petUseItem(int $memberId, int $memberPetId, int $itemId): array
{
    if (!petCareReady()) {
        return ['ok' => false, 'error' => 'Haustier-Shop ist noch nicht eingerichtet (Migration fehlt).'];
    }
    $mp = petCareGetOwn($memberId, $memberPetId);
    if ($mp === null) {
        return ['ok' => false, 'error' => 'Haustier nicht gefunden.'];
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT i.quantity, s.* FROM {member_pet_inventory} i JOIN {pet_shop_items} s ON s.id = i.item_id WHERE i.member_id = :m AND i.item_id = :i LIMIT 1');
    $stmt->execute([':m' => $memberId, ':i' => $itemId]);
    $item = $stmt->fetch();
    if ($item === false || (int) $item['quantity'] <= 0) {
        return ['ok' => false, 'error' => 'Diesen Artikel hast du nicht im Inventar.'];
    }
    if (petIsSleeping($mp) && $item['category'] !== 'zubehoer') {
        return ['ok' => false, 'error' => petDisplayName($mp) . ' schläft gerade 💤 — wecke es erst auf.'];
    }
    if ($item['category'] === 'zubehoer') {
        $pdo->prepare('UPDATE {member_pets} SET equipped_accessory = :s WHERE id = :id')
            ->execute([':s' => (string) $item['slug'], ':id' => $memberPetId]);
        $msg = petCareAfterAction($memberId, $mp, 'zubehoer', 'trägt jetzt „' . $item['name'] . '“ ' . $item['emoji'], 3);
        return ['ok' => true, 'msg' => $msg];
    }
    $actionByCat = ['futter' => 'fuettern', 'spielzeug' => 'spielen_item', 'pflege' => 'pflege_item'];
    $action = $actionByCat[$item['category']] ?? 'item';
    $left = $item['category'] === 'spielzeug' ? petCareCooldownLeft($memberPetId, 'spielen_item') : 0;
    if ($left > 0) {
        return ['ok' => false, 'error' => 'Spielen geht wieder in ' . $left . ' Minuten.'];
    }
    $sets = [];
    $params = [':id' => $memberPetId];
    foreach (['hunger', 'happiness', 'energy', 'cleanliness', 'health'] as $key) {
        $delta = (int) ($item['effect_' . $key] ?? 0);
        if ($delta !== 0) {
            $sets[] = $key . ' = :' . $key;
            $params[':' . $key] = max(0, min(100, (int) $mp[$key] + $delta));
        }
    }
    $sets[] = 'last_care_at = NOW()';
    if ($item['category'] === 'futter') {
        $sets[] = 'fed_at = NOW()';
    }
    $pdo->prepare('UPDATE {member_pets} SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    if ((int) $item['consumable'] === 1) {
        $pdo->prepare('UPDATE {member_pet_inventory} SET quantity = quantity - 1 WHERE member_id = :m AND item_id = :i AND quantity > 0')
            ->execute([':m' => $memberId, ':i' => $itemId]);
    }
    $verb = ['futter' => 'frisst genüsslich', 'spielzeug' => 'spielt begeistert mit', 'pflege' => 'wird gepflegt mit'][$item['category']] ?? 'bekommt';
    $xp = $item['category'] === 'futter' ? 12 : 8;
    $msg = petCareAfterAction($memberId, $mp, $action, $verb . ' „' . $item['name'] . '“ ' . $item['emoji'], $xp);
    return ['ok' => true, 'msg' => $msg];
}

function petUnequipAccessory(int $memberId, int $memberPetId): array
{
    $mp = petCareGetOwn($memberId, $memberPetId);
    if ($mp === null) {
        return ['ok' => false, 'error' => 'Haustier nicht gefunden.'];
    }
    getPDO()->prepare("UPDATE {member_pets} SET equipped_accessory = '' WHERE id = :id")->execute([':id' => $memberPetId]);
    return ['ok' => true, 'msg' => 'Zubehör bei ' . petDisplayName($mp) . ' abgelegt.'];
}

/**
 * Haustier-Name prüfen: leer = Artname. 2–30 Zeichen, Buchstaben/Zahlen/
 * Leerzeichen/Bindestrich/Apostroph, keine Links, keine reservierten oder
 * beleidigenden Wörter. Gibt [ok, bereinigter Name, Fehler] zurück.
 */
function petValidateName(string $name): array
{
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if ($name === '') {
        return [true, '', ''];
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 30) {
        return [false, '', 'Der Name muss 2–30 Zeichen lang sein (leer = Artname).'];
    }
    if (!preg_match("/^[\p{L}\p{N}][\p{L}\p{N} \-'.]*$/u", $name)) {
        return [false, '', 'Im Namen sind nur Buchstaben, Zahlen, Leerzeichen, Bindestrich und Apostroph erlaubt.'];
    }
    if (preg_match('#(https?://|www\.|\.de\b|\.com\b|@)#i', $name)) {
        return [false, '', 'Links und E-Mail-Adressen sind im Haustier-Namen nicht erlaubt.'];
    }
    $lower = mb_strtolower($name);
    $blocked = ['admin', 'administrator', 'moderator', 'system', 'support', 'rusher2510',
        'fick', 'scheiss', 'scheiß', 'arsch', 'hure', 'nutte', 'wichser', 'fotze',
        'nigger', 'neger', 'nazi', 'hitler', 'fuck', 'shit', 'bitch', 'bastard'];
    foreach ($blocked as $word) {
        if (str_contains($lower, $word)) {
            return [false, '', 'Dieser Name ist nicht erlaubt — bitte wähle einen freundlichen Namen.'];
        }
    }
    return [true, $name, ''];
}

function petRename(int $memberId, int $memberPetId, string $name): array
{
    [$valid, $name, $nameError] = petValidateName($name);
    if (!$valid) {
        return ['ok' => false, 'error' => $nameError];
    }
    $mp = petCareGetOwn($memberId, $memberPetId);
    if ($mp === null) {
        return ['ok' => false, 'error' => 'Haustier nicht gefunden.'];
    }
    getPDO()->prepare('UPDATE {member_pets} SET custom_name = :n WHERE id = :id')
        ->execute([':n' => $name, ':id' => $memberPetId]);
    return ['ok' => true, 'msg' => $name !== '' ? 'Dein Haustier heißt jetzt „' . $name . '“.' : 'Name zurückgesetzt.'];
}

function petCareHistory(int $memberId, int $limit = 15): array
{
    if (!petCareReady()) {
        return [];
    }
    try {
        $stmt = getPDO()->prepare('SELECT l.*, p.name AS species, mp.custom_name FROM {pet_care_log} l JOIN {member_pets} mp ON mp.id = l.member_pet_id JOIN {pets} p ON p.id = mp.pet_id WHERE l.member_id = :m ORDER BY l.id DESC LIMIT ' . max(1, min(50, $limit)));
        $stmt->execute([':m' => $memberId]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function petCareActionLabel(string $action): string
{
    $defs = petCareActions();
    if (isset($defs[$action])) {
        return $defs[$action]['icon'] . ' ' . $defs[$action]['label'];
    }
    return ['fuettern' => '🍗 Gefüttert', 'spielen_item' => '🎾 Gespielt', 'pflege_item' => '🛁 Gepflegt',
        'zubehoer' => '🎀 Zubehör angelegt', 'adoptieren' => '🐾 Adoptiert'][$action] ?? $action;
}
