<?php
// v7.3 Admin: Berechtigungs-Manager — Gruppen als Karten oben, darunter
// die Matrix der gewählten Gruppe, gruppiert nach Kategorien, mit
// Suche, Filter, „Alle an/aus" je Kategorie und „Berechtigungen testen"
// (effektive Rechte eines Mitglieds, nur Anzeige).
// Die Gruppe Admin hat immer alle Rechte (nicht änderbar, alle
// Checkboxen gesetzt + deaktiviert). admin.* und admin_panel sind nur
// für Admin setzbar — Mod/VIP/Member bekommen KEINEN Panel-Zugang.
// Systemgruppen (Gast/Gesperrt) sind nur Anzeige.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

$groups = allGroups();
$groupById = [];
foreach ($groups as $g) {
    $groupById[(int) $g['id']] = $g;
}
$selId = (int) ($_GET['gruppe'] ?? 0);
if ($selId <= 0 || !isset($groupById[$selId])) {
    // Standard: Member-Gruppe (is_default) oder erste Gruppe.
    foreach ($groups as $g) {
        if ((int) ($g['is_default'] ?? 0) === 1) {
            $selId = (int) $g['id'];
            break;
        }
    }
    if ($selId <= 0 && $groups !== []) {
        $selId = (int) $groups[0]['id'];
    }
}
$selGroup = $groupById[$selId] ?? null;
$selSlug = (string) ($selGroup['slug'] ?? '');
$selIsSystem = $selGroup !== null && (int) ($selGroup['is_system'] ?? 0) === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'speichern') {
    csrf_check();
    try {
        $gid = (int) ($_POST['gruppe_id'] ?? 0);
        $g = $groupById[$gid] ?? null;
        if ($g === null) {
            $err = 'Gruppe nicht gefunden.';
        } elseif ((string) $g['slug'] === 'admin' || (int) ($g['is_system'] ?? 0) === 1) {
            $err = 'Die Gruppe „' . (string) $g['name'] . '" kann hier nicht geändert werden (Admin/Systemgruppe).';
        } else {
            $posted = $_POST['perm'] ?? [];
            if (!is_array($posted)) {
                $posted = [];
            }
            $before = groupPermissions($g);
            $pdo->prepare('DELETE FROM {group_permissions} WHERE group_id = :g')->execute([':g' => $gid]);
            $allowedKeys = [];
            foreach (permissionList() as $key => $def) {
                if ($key === 'admin_panel') {
                    continue; // kein Panel-Zugang für Nicht-Admins.
                }
                if (str_starts_with($key, 'admin.')) {
                    continue; // v6.8: Admin-Einstellungen nur für die Admin-Gruppe.
                }
                if (!empty($posted[$key])) {
                    $allowedKeys[] = $key;
                }
            }
            foreach ($allowedKeys as $key) {
                $pdo->prepare('INSERT INTO {group_permissions} (group_id, permission_key, allowed) VALUES (:g, :k, 1)')
                    ->execute([':g' => $gid, ':k' => $key]);
            }
            $changed = [];
            foreach (permissionList() as $key => $def) {
                $was = !empty($before[$key]);
                $now = in_array($key, $allowedKeys, true);
                if ($was !== $now) {
                    $changed[] = $key . ' (' . ($now ? 'an' : 'aus') . ')';
                }
            }
            $msg = 'Berechtigungen für „' . (string) $g['name'] . '" gespeichert — sie gelten sofort.';
            auditLog('permission_change', 'Berechtigungen der Gruppe „' . (string) $g['name'] . '" geändert: ' . ($changed !== [] ? implode(', ', $changed) : 'keine Änderung') . '.');
            $selId = $gid;
            $selGroup = $g;
            $selSlug = (string) $g['slug'];
            $selIsSystem = false;
        }
    } catch (Throwable $ex) {
        $err = 'Fehler: ' . $ex->getMessage();
    }
}

$perms = permissionList();
$meta = permissionMeta();
$cats = permissionCategories();
$grouped = [];
foreach ($perms as $key => $def) {
    $cat = (string) ($meta[$key][0] ?? 'system');
    $grouped[$cat][$key] = $def;
}
// Kategorien in fester Reihenfolge, nur befüllte zeigen.
$catOrder = ['admin', 'moderation', 'inhalte', 'community', 'shop_spiele', 'system'];
$selPerms = $selGroup !== null ? groupPermissions($selGroup) : [];
$counts = [];
try {
    foreach ($pdo->query('SELECT group_id, COUNT(*) AS c FROM {members} WHERE group_id IS NOT NULL GROUP BY group_id')->fetchAll() as $r) {
        $counts[(int) $r['group_id']] = (int) $r['c'];
    }
} catch (Throwable $ex) {
}

// --- Berechtigungen testen (nur Anzeige) ---
$testMember = null;
$testPerms = null;
$testName = trim((string) ($_GET['testen'] ?? ''));
if ($testName !== '') {
    // v7.3-Fix: PDO (native Prepares) verbietet denselben benannten
    // Platzhalter zweimal — zwei getrennte Platzhalter verwenden.
    $stmt = $pdo->prepare('SELECT * FROM {members} WHERE username = :u1 OR display_name = :u2 LIMIT 1');
    $stmt->execute([':u1' => $testName, ':u2' => $testName]);
    $row = $stmt->fetch();
    if ($row !== false) {
        $testMember = $row;
        $testPerms = memberEffectivePermissions($row);
    } else {
        $err = 'Mitglied „' . $testName . '" nicht gefunden.';
    }
}

admin_page_start('Berechtigungen', 'berechtigungen', [
    'title' => 'Berechtigungen',
    'desc' => 'Welche Gruppe darf was? Die Gruppe Admin hat immer alle Rechte. Mod bekommt Moderations-Rechte im Frontend, aber KEINEN Zugang zum Admin-Panel.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<h2>Gruppen</h2>
<div class="cards">
  <?php foreach ($groups as $g): ?>
    <article class="card" style="border-top: 4px solid <?php echo e((string) $g['color']); ?>;">
      <h3><?php echo e((string) $g['name']); ?> <?php echo groupBadgePreview($g); ?></h3>
      <p class="muted small"><?php echo e((string) ($g['description'] ?? '')); ?></p>
      <p class="muted small"><?php echo $counts[(int) $g['id']] ?? 0; ?> Mitglieder<?php echo (int) ($g['is_default'] ?? 0) === 1 ? ' · ⭐ Standardgruppe' : ''; ?><?php echo (int) ($g['is_system'] ?? 0) === 1 ? ' · Systemgruppe' : ''; ?></p>
      <p><a class="btn btn-small<?php echo (int) $g['id'] === $selId ? '' : ' btn-ghost'; ?>" href="berechtigungen.php?gruppe=<?php echo (int) $g['id']; ?>"><?php echo (int) $g['id'] === $selId ? 'Ausgewählt' : 'Matrix anzeigen →'; ?></a></p>
    </article>
  <?php endforeach; ?>
</div>

<?php if ($selGroup !== null): ?>
<form method="post" action="berechtigungen.php?gruppe=<?php echo $selId; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="aktion" value="speichern">
  <input type="hidden" name="gruppe_id" value="<?php echo $selId; ?>">
  <div class="card">
    <h2>Matrix: <?php echo e((string) $selGroup['name']); ?> <?php echo groupBadgePreview($selGroup); ?></h2>
    <?php if ($selSlug === 'admin'): ?><p class="alert">Die Gruppe „Admin" hat immer alle Rechte — die Checkboxen sind nur Anzeige.</p>
    <?php elseif ($selIsSystem): ?><p class="alert">Systemgruppen sind nur Anzeige — ihre Rechte können hier nicht geändert werden.</p>
    <?php endif; ?>
    <div class="filter-bar">
      <label>Suche
        <input type="search" id="permSearch" placeholder="Berechtigung suchen …" oninput="permFilter()">
      </label>
      <label>Filter
        <select id="permFilter" onchange="permFilter()">
          <option value="alle">Alle</option>
          <option value="gesetzt">Nur gesetzte</option>
          <option value="fehlend">Nur fehlende</option>
        </select>
      </label>
      <button class="btn" type="submit">Speichern</button>
    </div>
    <div id="permList">
    <?php foreach ($catOrder as $cat): ?>
      <?php if (empty($grouped[$cat])) continue; ?>
      <div class="perm-cat" data-cat="<?php echo e($cat); ?>">
        <h3 class="perm-cat-head"><?php echo e($cats[$cat] ?? $cat); ?>
          <?php if ($selSlug !== 'admin' && !$selIsSystem): ?>
          <button type="button" class="btn btn-small btn-ghost" onclick="permToggleCat('<?php echo e($cat); ?>', true)">Alle an</button>
          <button type="button" class="btn btn-small btn-ghost" onclick="permToggleCat('<?php echo e($cat); ?>', false)">Alle aus</button>
          <?php endif; ?>
        </h3>
        <?php foreach ($grouped[$cat] as $key => $def): ?>
          <?php
          $checked = !empty($selPerms[$key]);
          $disabled = $selSlug === 'admin' || $selIsSystem || $key === 'admin_panel' || str_starts_with($key, 'admin.');
          $label = (string) ($meta[$key][1] ?? $def[1]);
          $desc = (string) ($meta[$key][2] ?? '');
          ?>
          <label class="perm-row" data-key="<?php echo e($key); ?>" data-name="<?php echo e(mb_strtolower($label . ' ' . $key . ' ' . $desc)); ?>" data-set="<?php echo $checked ? '1' : '0'; ?>">
            <input type="checkbox" name="perm[<?php echo e($key); ?>]" value="1"<?php echo $checked ? ' checked' : ''; ?><?php echo $disabled ? ' disabled' : ''; ?>>
            <span><strong><?php echo e($label); ?></strong> <code class="muted small"><?php echo e($key); ?></code><br><span class="muted small"><?php echo e($desc); ?><?php echo $disabled && $selSlug !== 'admin' && !$selIsSystem ? ' (Nur für die Admin-Gruppe setzbar.)' : ''; ?></span></span>
          </label>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    </div>
    <p class="muted" id="permEmpty" hidden>Keine Berechtigung passt zu Suche/Filter.</p>
    <p class="muted">Nicht gesetzte Checkboxen bedeuten: Gruppe darf das nicht. „Admin" und Systemgruppen sind gesperrt (Anzeige).</p>
    <button class="btn" type="submit">Berechtigungen speichern</button>
    <a class="btn btn-ghost" href="gruppen.php">← Zu den Gruppen</a>
  </div>
</form>
<script>
function permFilter() {
  var q = (document.getElementById('permSearch').value || '').toLowerCase();
  var f = document.getElementById('permFilter').value;
  var shown = 0;
  document.querySelectorAll('.perm-row').forEach(function (row) {
    var ok = (row.dataset.name || '').indexOf(q) !== -1;
    if (ok && f === 'gesetzt') ok = row.dataset.set === '1';
    if (ok && f === 'fehlend') ok = row.dataset.set === '0';
    row.style.display = ok ? '' : 'none';
    if (ok) shown++;
  });
  document.querySelectorAll('.perm-cat').forEach(function (cat) {
    var any = false;
    cat.querySelectorAll('.perm-row').forEach(function (row) { if (row.style.display !== 'none') any = true; });
    cat.style.display = any ? '' : 'none';
  });
  document.getElementById('permEmpty').hidden = shown > 0;
}
function permToggleCat(cat, on) {
  document.querySelectorAll('.perm-cat[data-cat="' + cat + '"] .perm-row input[type="checkbox"]:not(:disabled)').forEach(function (cb) {
    cb.checked = on;
    cb.closest('.perm-row').dataset.set = on ? '1' : '0';
  });
}
document.querySelectorAll('.perm-row input[type="checkbox"]').forEach(function (cb) {
  cb.addEventListener('change', function () { cb.closest('.perm-row').dataset.set = cb.checked ? '1' : '0'; });
});
</script>
<style>
.perm-cat-head { position: sticky; top: 0; background: var(--card, #fff); padding: 8px 0; z-index: 2; }
.perm-row { display: flex; gap: 10px; align-items: flex-start; padding: 8px 0; border-bottom: 1px solid var(--line, #e5e7eb); }
.perm-row input[type="checkbox"] { margin-top: 4px; width: 18px; height: 18px; }
</style>
<?php endif; ?>

<div class="card">
  <h2>Berechtigungen testen</h2>
  <p class="muted">Wähle ein Mitglied und sieh dir dessen effektive Berechtigungen an (Gruppe + Admin-Sonderfall) — nur Anzeige, keine Änderung.</p>
  <form method="get" action="berechtigungen.php" class="filter-bar">
    <input type="hidden" name="gruppe" value="<?php echo $selId; ?>">
    <label>Mitglied (Benutzername oder Anzeigename)
      <input type="text" name="testen" required maxlength="50" value="<?php echo e($testName); ?>" placeholder="z. B. Rusher2510">
    </label>
    <button class="btn btn-small" type="submit">Anzeigen</button>
  </form>
  <?php if ($testMember !== null && $testPerms !== null): ?>
    <?php
    $testGroup = null;
    foreach ($groups as $g) {
        if ((int) $g['id'] === (int) ($testMember['group_id'] ?? 0)) { $testGroup = $g; break; }
    }
    $yes = count(array_filter($testPerms));
    ?>
    <p><strong><?php echo e((string) ($testMember['display_name'] ?? $testMember['username'])); ?></strong> (@<?php echo e((string) $testMember['username']); ?>) · Gruppe: <?php echo $testGroup !== null ? e((string) $testGroup['name']) : '—'; ?><?php echo isPanelAdminForMember($testMember) ? ' · <span class="badge-repost">PANEL-ADMIN (alle Rechte)</span>' : ''; ?> · <?php echo $yes; ?> von <?php echo count($testPerms); ?> Rechten gesetzt.</p>
    <ul class="news-list">
      <?php foreach ($catOrder as $cat): ?>
        <?php if (empty($grouped[$cat])) continue; ?>
        <li><strong><?php echo e($cats[$cat] ?? $cat); ?></strong>
          <ul>
            <?php foreach ($grouped[$cat] as $key => $def): ?>
              <li><?php echo !empty($testPerms[$key]) ? '✅' : '❌'; ?> <?php echo e((string) ($meta[$key][1] ?? $def[1])); ?> <code class="muted small"><?php echo e($key); ?></code></li>
            <?php endforeach; ?>
          </ul>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
