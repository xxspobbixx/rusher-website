<?php
// v6.3 Admin: Berechtigungs-Matrix — Zeilen = Berechtigungen,
// Spalten = Gruppen, Checkboxen. Die Gruppe Admin hat immer alle Rechte
// (nicht änderbar, alle Checkboxen gesetzt + deaktiviert). Das Recht
// admin_panel ist nur für Admin änderbar — Mod/VIP/Member bekommen KEINEN
// Panel-Zugang. Systemgruppen (Gast/Gesperrt) sind nur Anzeige.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $groups = allGroups();
        $posted = $_POST['perm'] ?? [];
        if (!is_array($posted)) {
            $posted = [];
        }
        foreach ($groups as $g) {
            $gid = (int) $g['id'];
            $slug = (string) $g['slug'];
            if ($slug === 'admin') {
                continue; // Admin hat immer alle Rechte.
            }
            if ((int) ($g['is_system'] ?? 0) === 1) {
                continue; // Systemgruppen: nur Anzeige.
            }
            $pdo->prepare('DELETE FROM {group_permissions} WHERE group_id = :g')->execute([':g' => $gid]);
            $allowedKeys = [];
            foreach (permissionList() as $key => $def) {
                if ($key === 'admin_panel') {
                    continue; // kein Panel-Zugang für Nicht-Admins.
                }
                if (str_starts_with($key, 'admin.')) {
                    continue; // v6.8: Admin-Einstellungen nur für die Admin-Gruppe.
                }
                if (!empty($posted[$gid][$key])) {
                    $allowedKeys[] = $key;
                }
            }
            foreach ($allowedKeys as $key) {
                $pdo->prepare('INSERT INTO {group_permissions} (group_id, permission_key, allowed) VALUES (:g, :k, 1)')
                    ->execute([':g' => $gid, ':k' => $key]);
            }
        }
        $msg = 'Berechtigungen gespeichert — sie gelten sofort.';
        // v6.4: Berechtigungs-Änderung im Audit-Log.
        auditLog('berechtigungen_geaendert', 'Berechtigungs-Matrix gespeichert.');
    } catch (Throwable $ex) {
        $err = 'Fehler: ' . $ex->getMessage();
    }
}

$groups = allGroups();
$perms = permissionList();
$groupPerms = [];
foreach ($groups as $g) {
    $groupPerms[(int) $g['id']] = groupPermissions($g);
}
$currentArea = '';
admin_page_start('Berechtigungen', 'berechtigungen', [
    'title' => 'Berechtigungen',
    'desc' => 'Welche Gruppe darf was? Die Gruppe Admin hat immer alle Rechte. Mod bekommt Moderations-Rechte im Frontend, aber KEINEN Zugang zum Admin-Panel.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<form method="post" action="berechtigungen.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <div class="card">
    <div class="table-wrap"><table class="admin-table">
      <thead><tr><th>Berechtigung</th>
      <?php foreach ($groups as $g): ?><th><?php echo e((string) $g['name']); ?><br><?php echo groupBadgePreview($g); ?></th><?php endforeach; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($perms as $key => $def): ?>
        <?php if ($def[0] !== $currentArea): $currentArea = $def[0]; ?>
        <tr><td colspan="<?php echo count($groups) + 1; ?>"><strong><?php echo e($currentArea); ?></strong></td></tr>
        <?php endif; ?>
        <tr>
          <td><?php echo e($def[1]); ?><?php if ($key === 'admin_panel'): ?><br><span class="muted small">Nur Admin — für andere Gruppen nicht änderbar.</span><?php endif; ?></td>
          <?php foreach ($groups as $g): ?>
            <?php
            $gid = (int) $g['id'];
            $slug = (string) $g['slug'];
            $checked = !empty($groupPerms[$gid][$key]);
            $disabled = $slug === 'admin' || (int) ($g['is_system'] ?? 0) === 1 || $key === 'admin_panel';
            ?>
            <td><input type="checkbox" name="perm[<?php echo $gid; ?>][<?php echo e($key); ?>]" value="1"<?php echo $checked ? ' checked' : ''; ?><?php echo $disabled ? ' disabled' : ''; ?>></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted">Nicht gesetzte Checkboxen in der Tabelle bedeuten: Gruppe darf das nicht. Beim Speichern werden nur die gesetzten Rechte gespeichert. „Admin“ und die Systemgruppen sind gesperrt (Anzeige).</p>
    <button class="btn" type="submit">Berechtigungen speichern</button>
    <a class="btn btn-ghost" href="gruppen.php">← Zu den Gruppen</a>
  </div>
</form>
<?php admin_page_end(); ?>
