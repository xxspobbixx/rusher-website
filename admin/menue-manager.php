<?php
// v7.9 Admin: Menü-Manager — Menüpunkte selbst einstellen: Label,
// Gruppe, Reihenfolge (hoch/runter), Sichtbarkeit (Alle / Nur Gäste /
// Nur Mitglieder / Nur Admins), deaktivieren, eigene Punkte anlegen
// (intern/extern, neuer Tab), eigene Punkte löschen, Standard wieder
// herstellen. Gilt für Desktop-Navigation, mobiles Menü und Footer.
// Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/menu.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
menuSeedDefaults();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'speichern') {
            $id = (int) ($_POST['id'] ?? 0);
            $label = trim((string) ($_POST['label'] ?? ''));
            $group = (string) ($_POST['menu_group'] ?? '');
            $visibility = (string) ($_POST['visibility'] ?? 'all');
            if ($label === '' || !isset(menuGroups()[$group]) || !isset(menuVisibilities()[$visibility])) {
                throw new RuntimeException('Bitte Label, Gruppe und Sichtbarkeit prüfen.');
            }
            $stmt = $pdo->prepare('SELECT * FROM {menu_items} WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $item = $stmt->fetch();
            if ($item === false) {
                throw new RuntimeException('Menüpunkt nicht gefunden.');
            }
            $url = (string) $item['url'];
            if (!empty($item['is_custom'])) {
                $check = menuValidateUrl((string) ($_POST['url'] ?? ''));
                if (!$check['ok']) {
                    throw new RuntimeException((string) $check['error']);
                }
                $url = (string) $check['url'];
            }
            $pdo->prepare('UPDATE {menu_items} SET label = :label, url = :url, icon = :icon, menu_group = :grp, visibility = :vis, enabled = :en, new_tab = :tab WHERE id = :id')
                ->execute([
                    ':label' => mb_substr($label, 0, 80),
                    ':url' => $url,
                    ':icon' => mb_substr(trim((string) ($_POST['icon'] ?? '')), 0, 10),
                    ':grp' => $group,
                    ':vis' => $visibility,
                    ':en' => isset($_POST['enabled']) && $_POST['enabled'] === '1' ? 1 : 0,
                    ':tab' => isset($_POST['new_tab']) && $_POST['new_tab'] === '1' ? 1 : 0,
                    ':id' => $id,
                ]);
            $msg = 'Menüpunkt „' . $label . '“ gespeichert.';
            auditLog('menue_bearbeitet', 'Menüpunkt „' . $label . '“ (ID ' . $id . ') bearbeitet.');
        } elseif ($action === 'anlegen') {
            $label = trim((string) ($_POST['label'] ?? ''));
            $group = (string) ($_POST['menu_group'] ?? 'inhalte');
            $visibility = (string) ($_POST['visibility'] ?? 'all');
            $check = menuValidateUrl((string) ($_POST['url'] ?? ''));
            if ($label === '' || !isset(menuGroups()[$group]) || !isset(menuVisibilities()[$visibility])) {
                throw new RuntimeException('Bitte Label, Gruppe und Sichtbarkeit prüfen.');
            }
            if (!$check['ok']) {
                throw new RuntimeException((string) $check['error']);
            }
            $stmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM {menu_items} WHERE menu_group = :grp');
            $stmt->execute([':grp' => $group]);
            $pdo->prepare('INSERT INTO {menu_items} (item_key, label, url, icon, menu_group, sort_order, visibility, enabled, new_tab, is_custom) VALUES (NULL, :label, :url, :icon, :grp, :sort, :vis, 1, :tab, 1)')
                ->execute([
                    ':label' => mb_substr($label, 0, 80),
                    ':url' => (string) $check['url'],
                    ':icon' => mb_substr(trim((string) ($_POST['icon'] ?? '🔗')), 0, 10),
                    ':grp' => $group,
                    ':sort' => (int) $stmt->fetchColumn(),
                    ':vis' => $visibility,
                    ':tab' => isset($_POST['new_tab']) && $_POST['new_tab'] === '1' ? 1 : 0,
                ]);
            $msg = 'Menüpunkt „' . $label . '“ angelegt.';
            auditLog('menue_angelegt', 'Eigener Menüpunkt „' . $label . '“ (' . (string) $check['url'] . ') angelegt.');
        } elseif ($action === 'loeschen') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM {menu_items} WHERE id = :id AND is_custom = 1');
            $stmt->execute([':id' => $id]);
            $item = $stmt->fetch();
            if ($item === false) {
                throw new RuntimeException('Nur eigene Menüpunkte können gelöscht werden — Standard-Punkte bitte deaktivieren.');
            }
            $pdo->prepare('DELETE FROM {menu_items} WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Menüpunkt „' . (string) $item['label'] . '“ gelöscht.';
            auditLog('menue_geloescht', 'Eigener Menüpunkt „' . (string) $item['label'] . '“ gelöscht.');
        } elseif ($action === 'hoch' || $action === 'runter') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM {menu_items} WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $item = $stmt->fetch();
            if ($item === false) {
                throw new RuntimeException('Menüpunkt nicht gefunden.');
            }
            $dir = $action === 'hoch' ? '<' : '>';
            $order = $action === 'hoch' ? 'DESC' : 'ASC';
            $stmt = $pdo->prepare("SELECT * FROM {menu_items} WHERE menu_group = :grp AND (sort_order $dir :sort OR (sort_order = :sort2 AND id $dir :id)) ORDER BY sort_order $order, id $order LIMIT 1");
            $stmt->execute([':grp' => (string) $item['menu_group'], ':sort' => (int) $item['sort_order'], ':sort2' => (int) $item['sort_order'], ':id' => $id]);
            $neighbor = $stmt->fetch();
            if ($neighbor !== false) {
                $pdo->prepare('UPDATE {menu_items} SET sort_order = :s WHERE id = :id')
                    ->execute([':s' => (int) $neighbor['sort_order'], ':id' => $id]);
                $pdo->prepare('UPDATE {menu_items} SET sort_order = :s WHERE id = :id')
                    ->execute([':s' => (int) $item['sort_order'], ':id' => (int) $neighbor['id']]);
                $msg = 'Reihenfolge geändert.';
            }
        } elseif ($action === 'reset') {
            menuSeedDefaults(true);
            $msg = 'Standard-Menü wiederhergestellt (eigene Punkte bleiben erhalten).';
            auditLog('menue_reset', 'Menü auf Standard zurückgesetzt.');
        }
    } catch (RuntimeException $ex) {
        $err = $ex->getMessage();
    }
}

$items = $pdo->query('SELECT * FROM {menu_items} ORDER BY sort_order, id')->fetchAll();
$byGroup = [];
foreach ($items as $item) {
    $byGroup[(string) $item['menu_group']][] = $item;
}
admin_page_start('Menü-Manager', 'menue-manager', [
    'title' => 'Menü-Manager',
    'desc' => 'Menüpunkte für Desktop, Handy-Menü und Footer einstellen: Sichtbarkeit, Reihenfolge, deaktivieren, eigene Punkte.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<div class="card">
  <p class="muted">Hier stellst du ein, welche Menüpunkte <strong>Gäste</strong>, <strong>eingeloggte Mitglieder</strong> und <strong>Admins</strong> sehen. Deaktivierte Punkte verschwinden überall (Desktop, Handy-Menü, Footer). <strong>Wichtig:</strong> Deaktivieren versteckt nur den Menüeintrag — die Seite selbst bleibt über ihre Adresse erreichbar und ihre Zugriffsregeln ändern sich nicht (z. B. bleibt die Wall nur für Mitglieder, auch wenn du den Wall-Punkt ausblendest). Standard-Punkte kannst du umbenennen, verschieben und deaktivieren, aber nicht löschen; eigene Punkte kannst du auch löschen.</p>
  <form method="post" action="menue-manager.php" class="inline-form" onsubmit="return confirm('Standard-Menü wiederherstellen? Deine Änderungen an Standard-Punkten gehen verloren, eigene Punkte bleiben.');">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="reset">
    <button class="btn btn-small btn-ghost" type="submit">↺ Standard-Menü wiederherstellen</button>
  </form>
</div>

<div class="card">
  <h2>Eigenen Menüpunkt hinzufügen</h2>
  <form method="post" action="menue-manager.php">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="anlegen">
    <label>Label
      <input type="text" name="label" required maxlength="80" placeholder="z. B. Mein Twitch-Kanal">
    </label>
    <label>URL (intern z. B. wall.php oder extern https://…)
      <input type="text" name="url" required placeholder="https://… oder seite.php">
    </label>
    <label>Icon (Emoji, fürs Handy-Menü)
      <input type="text" name="icon" maxlength="10" value="🔗">
    </label>
    <label>Gruppe
      <select name="menu_group">
        <?php foreach (menuGroups() as $key => $label): ?>
        <option value="<?php echo e($key); ?>"<?php echo $key === 'inhalte' ? ' selected' : ''; ?>><?php echo e($label); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Sichtbar für
      <select name="visibility">
        <?php foreach (menuVisibilities() as $key => $label): ?>
        <option value="<?php echo e($key); ?>"><?php echo e($label); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="check"><input type="checkbox" name="new_tab" value="1"> In neuem Tab öffnen (für externe Links)</label>
    <button class="btn" type="submit">Menüpunkt hinzufügen</button>
  </form>
</div>

<?php foreach (menuGroups() as $groupKey => $groupLabel): ?>
<?php if (empty($byGroup[$groupKey])) { continue; } ?>
<div class="card">
  <h2><?php echo e($groupLabel); ?> (<?php echo count($byGroup[$groupKey]); ?>)</h2>
  <?php foreach ($byGroup[$groupKey] as $item): ?>
  <form method="post" action="menue-manager.php" style="border-top:1px solid var(--line,#e5e7eb);padding:10px 0">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="speichern">
    <input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
      <label style="flex:2 1 160px">Label
        <input type="text" name="label" required maxlength="80" value="<?php echo e((string) $item['label']); ?>">
      </label>
      <label style="flex:0 1 70px">Icon
        <input type="text" name="icon" maxlength="10" value="<?php echo e((string) $item['icon']); ?>">
      </label>
      <label style="flex:2 1 180px">URL<?php echo empty($item['is_custom']) ? ' (Standard)' : ''; ?>
        <input type="text" name="url" value="<?php echo e((string) $item['url']); ?>"<?php echo empty($item['is_custom']) ? ' readonly' : ''; ?>>
      </label>
      <label style="flex:1 1 140px">Gruppe
        <select name="menu_group">
          <?php foreach (menuGroups() as $key => $label): ?>
          <option value="<?php echo e($key); ?>"<?php echo $groupKey === $key ? ' selected' : ''; ?>><?php echo e($label); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label style="flex:1 1 150px">Sichtbar für
        <select name="visibility">
          <?php foreach (menuVisibilities() as $key => $label): ?>
          <option value="<?php echo e($key); ?>"<?php echo (string) $item['visibility'] === $key ? ' selected' : ''; ?>><?php echo e($label); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:center;margin-top:6px">
      <label class="check"><input type="checkbox" name="enabled" value="1"<?php echo !empty($item['enabled']) ? ' checked' : ''; ?>> Aktiv (aus = überall versteckt)</label>
      <label class="check"><input type="checkbox" name="new_tab" value="1"<?php echo !empty($item['new_tab']) ? ' checked' : ''; ?>> Neuer Tab</label>
      <?php if (!empty($item['is_custom'])): ?><span class="muted small">eigener Punkt</span><?php endif; ?>
      <button class="btn btn-small" type="submit">Speichern</button>
      <button class="btn btn-small btn-ghost" type="submit" form="menu-up-<?php echo (int) $item['id']; ?>" title="Nach oben">↑</button>
      <button class="btn btn-small btn-ghost" type="submit" form="menu-down-<?php echo (int) $item['id']; ?>" title="Nach unten">↓</button>
      <?php if (!empty($item['is_custom'])): ?>
      <button class="btn btn-small btn-danger" type="submit" form="menu-del-<?php echo (int) $item['id']; ?>">Löschen</button>
      <?php endif; ?>
    </div>
  </form>
  <?php foreach (['up' => 'hoch', 'down' => 'runter'] as $suffix => $act): ?>
  <form id="menu-<?php echo $suffix; ?>-<?php echo (int) $item['id']; ?>" method="post" action="menue-manager.php" class="inline-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="<?php echo $act; ?>">
    <input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
  </form>
  <?php endforeach; ?>
  <?php if (!empty($item['is_custom'])): ?>
  <form id="menu-del-<?php echo (int) $item['id']; ?>" method="post" action="menue-manager.php" class="inline-form" onsubmit="return confirm('Diesen eigenen Menüpunkt wirklich löschen?');">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="loeschen">
    <input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
  </form>
  <?php endif; ?>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>
<?php admin_page_end(); ?>
