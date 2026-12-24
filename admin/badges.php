<?php
// v8.7.0: Admin — Badges verwalten (Liste mit Vergabe-Zähler,
// anlegen, bearbeiten: Name/Icon/Beschreibung/Punkte/Regel/Kategorie/
// Stufe/Seltenheit, löschen nur ohne Vergaben).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/gamification.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';
$categories = badgeCategories();
$tiers = badgeTiers();
$rarities = badgeRarities();
$ruleKeys = badgeRuleKeys();
$hasMeta = v70ColumnExists('badges', 'category');

function adminBadgeInput(): array
{
    return [
        'name' => trim((string) ($_POST['name'] ?? '')),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'icon' => mb_substr(trim((string) ($_POST['icon'] ?? '🏅')), 0, 10),
        'points' => max(0, min(10000, (int) ($_POST['points'] ?? 0))),
        'rule_key' => (string) ($_POST['rule_key'] ?? ''),
        'rule_value' => max(0, (int) ($_POST['rule_value'] ?? 0)),
        'category' => (string) ($_POST['category'] ?? 'start'),
        'tier' => (string) ($_POST['tier'] ?? 'bronze'),
        'rarity' => (string) ($_POST['rarity'] ?? 'gewoehnlich'),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $in = adminBadgeInput();
    if (!isset($ruleKeys[$in['rule_key']])) $in['rule_key'] = '';
    if (!isset($categories[$in['category']])) $in['category'] = 'start';
    if (!isset($tiers[$in['tier']])) $in['tier'] = 'bronze';
    if (!isset($rarities[$in['rarity']])) $in['rarity'] = 'gewoehnlich';
    if ($action === 'anlegen' || $action === 'bearbeiten') {
        if ($in['name'] === '' || mb_strlen($in['name']) > 100) {
            $error = 'Bitte einen Badge-Namen angeben (max. 100 Zeichen).';
        } elseif ($in['rule_key'] !== '' && $in['rule_value'] < 1) {
            $error = 'Bitte einen Zielwert ab 1 für die automatische Vergabe angeben.';
        } elseif (!$hasMeta) {
            $error = 'Migration v8.7.0 fehlt (Spalten category/tier/rarity).';
        } elseif ($action === 'anlegen') {
            $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($in['name'])), '-');
            $slug = ($slug !== '' ? $slug : 'badge') . '-' . time();
            $pdo->prepare('INSERT INTO {badges} (slug, name, description, icon, points, rule_key, rule_value, category, tier, rarity, sort_order) VALUES (:s,:n,:d,:i,:p,:rk,:rv,:c,:t,:r,999)')
                ->execute([':s' => $slug, ':n' => $in['name'], ':d' => $in['description'], ':i' => $in['icon'], ':p' => $in['points'], ':rk' => $in['rule_key'], ':rv' => $in['rule_value'], ':c' => $in['category'], ':t' => $in['tier'], ':r' => $in['rarity']]);
            $msg = 'Badge angelegt.';
            auditLog('badge_angelegt', 'Badge "' . $in['name'] . '" angelegt.');
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE {badges} SET name=:n, description=:d, icon=:i, points=:p, rule_key=:rk, rule_value=:rv, category=:c, tier=:t, rarity=:r WHERE id=:id')
                ->execute([':n' => $in['name'], ':d' => $in['description'], ':i' => $in['icon'], ':p' => $in['points'], ':rk' => $in['rule_key'], ':rv' => $in['rule_value'], ':c' => $in['category'], ':t' => $in['tier'], ':r' => $in['rarity'], ':id' => $id]);
            $msg = 'Badge gespeichert.';
            auditLog('badge_bearbeitet', 'Badge #' . $id . ' bearbeitet.');
        }
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM {member_badges} WHERE badge_id = :id');
        $stmt->execute([':id' => $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $error = 'Badge wurde schon vergeben und kann nicht gelöscht werden.';
        } else {
            $pdo->prepare('DELETE FROM {badges} WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Badge gelöscht.';
            auditLog('badge_geloescht', 'Badge #' . $id . ' gelöscht.');
        }
    }
}
$badges = [];
try {
    $badges = $pdo->query('SELECT b.*, COUNT(mb.id) AS awarded FROM {badges} b LEFT JOIN {member_badges} mb ON mb.badge_id = b.id GROUP BY b.id ORDER BY b.sort_order ASC, b.points ASC, b.id ASC')->fetchAll();
} catch (Throwable $ex) {
    $error = 'Badges-Tabelle nicht erreichbar (Migration fehlt?).';
}
$edit = null;
if (isset($_GET['edit'])) {
    foreach ($badges as $b) {
        if ((int) $b['id'] === (int) $_GET['edit']) $edit = $b;
    }
}
admin_page_start('Badges', 'badges', ['subtitle' => count($badges) . ' Badges · automatische Vergabe über Regel + Zielwert']);
if ($msg !== '') echo '<p class="alert">' . e($msg) . '</p>';
if ($error !== '') echo '<p class="alert alert-error">' . e($error) . '</p>';
$form = $edit ?? ['name' => '', 'description' => '', 'icon' => '🏅', 'points' => 25, 'rule_key' => '', 'rule_value' => 1, 'category' => 'start', 'tier' => 'bronze', 'rarity' => 'gewoehnlich'];
?>
<div class="card">
  <h2><?php echo $edit ? '✏️ Badge bearbeiten' : '➕ Badge anlegen'; ?></h2>
  <form method="post" action="badges.php">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="<?php echo $edit ? 'bearbeiten' : 'anlegen'; ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?php echo (int) $edit['id']; ?>"><?php endif; ?>
    <label>Name <input type="text" name="name" maxlength="100" required value="<?php echo e((string) $form['name']); ?>"></label>
    <label>Icon (Emoji) <input type="text" name="icon" maxlength="10" value="<?php echo e((string) $form['icon']); ?>"></label>
    <label>Beschreibung <input type="text" name="description" maxlength="255" value="<?php echo e((string) $form['description']); ?>"></label>
    <label>Punkte-Belohnung <input type="number" name="points" min="0" max="10000" value="<?php echo (int) $form['points']; ?>"></label>
    <label>Regel (automatische Vergabe)
      <select name="rule_key">
        <?php foreach ($ruleKeys as $k => $label): ?><option value="<?php echo e($k); ?>"<?php echo (string) $form['rule_key'] === $k ? ' selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Zielwert <input type="number" name="rule_value" min="0" value="<?php echo (int) $form['rule_value']; ?>"></label>
    <label>Kategorie
      <select name="category">
        <?php foreach ($categories as $k => [$label, $icon]): ?><option value="<?php echo e($k); ?>"<?php echo (string) ($form['category'] ?? 'start') === $k ? ' selected' : ''; ?>><?php echo e($icon . ' ' . $label); ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Stufe
      <select name="tier">
        <?php foreach ($tiers as $k => [$label, $color]): ?><option value="<?php echo e($k); ?>"<?php echo (string) ($form['tier'] ?? 'bronze') === $k ? ' selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Seltenheit
      <select name="rarity">
        <?php foreach ($rarities as $k => [$label, $color]): ?><option value="<?php echo e($k); ?>"<?php echo (string) ($form['rarity'] ?? 'gewoehnlich') === $k ? ' selected' : ''; ?>><?php echo e($label); ?></option><?php endforeach; ?>
      </select>
    </label>
    <p><button class="btn" type="submit"><?php echo $edit ? 'Speichern' : 'Anlegen'; ?></button>
    <?php if ($edit): ?><a class="btn btn-ghost" href="badges.php">Abbrechen</a><?php endif; ?></p>
  </form>
</div>
<div class="card">
  <h2>🏅 Alle Badges (<?php echo count($badges); ?>)</h2>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Badge</th><th>Kategorie</th><th>Stufe / Seltenheit</th><th>Regel</th><th>Punkte</th><th>Vergeben</th><th>Aktion</th></tr></thead>
    <tbody>
    <?php foreach ($badges as $b): ?>
      <tr>
        <td><?php echo e((string) $b['icon']); ?> <strong><?php echo e((string) $b['name']); ?></strong><br><span class="muted small"><?php echo e((string) $b['description']); ?></span></td>
        <td><?php echo e($categories[(string) ($b['category'] ?? 'start')][1] ?? ''); ?> <?php echo e($categories[(string) ($b['category'] ?? 'start')][0] ?? (string) ($b['category'] ?? '')); ?></td>
        <td><?php echo e($tiers[(string) ($b['tier'] ?? 'bronze')][0] ?? 'Bronze'); ?> / <?php echo e($rarities[(string) ($b['rarity'] ?? 'gewoehnlich')][0] ?? 'Gewöhnlich'); ?></td>
        <td><?php echo (string) $b['rule_key'] !== '' ? e(($ruleKeys[(string) $b['rule_key']] ?? (string) $b['rule_key']) . ' ≥ ' . (int) $b['rule_value']) : '<span class="muted">manuell/Shop</span>'; ?></td>
        <td>+<?php echo (int) $b['points']; ?></td>
        <td><?php echo (int) $b['awarded']; ?>×</td>
        <td>
          <a class="btn btn-small btn-ghost" href="badges.php?edit=<?php echo (int) $b['id']; ?>">Bearbeiten</a>
          <?php if ((int) $b['awarded'] === 0): ?>
          <form method="post" action="badges.php" class="inline-form" data-confirm="Badge wirklich löschen?">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="loeschen">
            <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
            <button class="btn btn-small btn-ghost" type="submit">Löschen</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php admin_page_end(); ?>
