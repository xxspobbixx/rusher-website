<?php
// v6.3 Admin: Gruppen verwalten (member_groups) — anlegen, bearbeiten,
// löschen. Standardgruppen Admin/Member und Systemgruppen Gast/Gesperrt
// sind NICHT löschbar (nur bearbeitbar). Pro Gruppe: Name, Farbe, Badge,
// Beschreibung, Sortierung, Standardgruppe für neue Mitglieder (nur eine).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

function groupSlug(string $name): string
{
    $slug = mb_strtolower(trim($name));
    $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-') ?: 'gruppe';
}

function groupColorOk(string $c): bool
{
    return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $c);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'speichern') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $color = trim((string) ($_POST['color'] ?? '#16a34a'));
            $badgeText = trim((string) ($_POST['badge_text'] ?? ''));
            $badgeColor = trim((string) ($_POST['badge_color'] ?? '#ffffff'));
            $desc = trim((string) ($_POST['description'] ?? ''));
            $sort = (int) ($_POST['sort_order'] ?? 0);
            $isDefault = isset($_POST['is_default']) ? 1 : 0;
            if ($name === '' || mb_strlen($name) > 50) {
                $err = 'Bitte einen Gruppennamen (max. 50 Zeichen) angeben.';
            } elseif (!groupColorOk($color) || !groupColorOk($badgeColor)) {
                $err = 'Farbe und Badge-Farbe müssen Hex-Werte sein (z.B. #dc2626).';
            } elseif (mb_strlen($badgeText) > 20) {
                $err = 'Der Badge-Text darf höchstens 20 Zeichen lang sein.';
            } elseif (mb_strlen($desc) > 255) {
                $err = 'Die Beschreibung darf höchstens 255 Zeichen lang sein.';
            } else {
                if ($isDefault === 1) {
                    $pdo->exec('UPDATE {member_groups} SET is_default = 0');
                }
                if ($id > 0) {
                    // Slug/Standardstatus von Systemgruppen bleibt unverändert.
                    $row = $pdo->prepare('SELECT slug, is_system FROM {member_groups} WHERE id = :id');
                    $row->execute([':id' => $id]);
                    $old = $row->fetch();
                    if ($old === false) {
                        $err = 'Gruppe nicht gefunden.';
                    } else {
                        $pdo->prepare('UPDATE {member_groups} SET name = :n, color = :c, badge_text = :b, badge_color = :bc, description = :d, is_default = :def, sort_order = :s WHERE id = :id')
                            ->execute([':n' => $name, ':c' => $color, ':b' => $badgeText, ':bc' => $badgeColor, ':d' => $desc, ':def' => $isDefault, ':s' => $sort, ':id' => $id]);
                        $msg = 'Gruppe „' . $name . '" gespeichert.';
                        auditLog('gruppe_geaendert', 'Gruppe „' . $name . '" bearbeitet.');
                    }
                } else {
                    $slug = groupSlug($name);
                    $pdo->prepare('INSERT INTO {member_groups} (name, slug, color, badge_text, badge_color, description, is_default, is_system, sort_order) VALUES (:n, :s, :c, :b, :bc, :d, :def, 0, :so)')
                        ->execute([':n' => $name, ':s' => $slug, ':c' => $color, ':b' => $badgeText, ':bc' => $badgeColor, ':d' => $desc, ':def' => $isDefault, ':so' => $sort]);
                    $msg = 'Gruppe „' . $name . '" angelegt.';
                    auditLog('gruppe_angelegt', 'Gruppe „' . $name . '" angelegt.');
                }
            }
        } elseif ($action === 'loeschen') {
            $id = (int) ($_POST['id'] ?? 0);
            $row = $pdo->prepare('SELECT * FROM {member_groups} WHERE id = :id');
            $row->execute([':id' => $id]);
            $g = $row->fetch();
            if ($g === false) {
                $err = 'Gruppe nicht gefunden.';
            } elseif (in_array((string) $g['slug'], ['admin', 'member'], true) || (int) $g['is_system'] === 1) {
                $err = 'Die Gruppe „' . $g['name'] . '" kann nicht gelöscht werden (Standard- bzw. Systemgruppe).';
            } elseif ((int) $g['is_default'] === 1) {
                $err = 'Die Standardgruppe für neue Mitglieder kann nicht gelöscht werden — bitte zuerst eine andere Gruppe als Standard setzen.';
            } else {
                // Mitglieder der Gruppe fallen auf "keine Gruppe" zurück
                // (Fallback: role → Member-Gruppe).
                $pdo->prepare('UPDATE {members} SET group_id = NULL WHERE group_id = :g')->execute([':g' => $id]);
                $pdo->prepare('DELETE FROM {group_permissions} WHERE group_id = :g')->execute([':g' => $id]);
                $pdo->prepare('DELETE FROM {member_groups} WHERE id = :id')->execute([':id' => $id]);
                $msg = 'Gruppe „' . $g['name'] . '" gelöscht. Ihre Mitglieder fallen auf die Standardgruppe zurück.';
                auditLog('gruppe_geloescht', 'Gruppe „' . $g['name'] . '" gelöscht.');
            }
        }
    } catch (Throwable $ex) {
        $err = str_contains($ex->getMessage(), '1062') ? 'Eine Gruppe mit diesem Namen existiert schon.' : 'Fehler: ' . $ex->getMessage();
    }
}

$groups = allGroups();
$counts = [];
try {
    foreach ($pdo->query('SELECT group_id, COUNT(*) AS c FROM {members} WHERE group_id IS NOT NULL GROUP BY group_id')->fetchAll() as $r) {
        $counts[(int) $r['group_id']] = (int) $r['c'];
    }
} catch (Throwable $ex) {
    // Mitglieder-Tabelle ohne group_id (alte DB) → 0.
}
$editId = (int) ($_GET['bearbeiten'] ?? 0);
$edit = null;
if ($editId > 0) {
    foreach ($groups as $g) {
        if ((int) $g['id'] === $editId) {
            $edit = $g;
            break;
        }
    }
}
admin_page_start('Gruppen', 'gruppen', [
    'title' => 'Gruppen',
    'desc' => 'Mitglieder-Gruppen mit Farbe und Profil-Badge. Neue Registrierungen bekommen die Standardgruppe. Admin und Member sind nicht löschbar, Gast und Gesperrt sind Systemgruppen.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<div class="card">
  <h2>Gruppen (<?php echo count($groups); ?>)</h2>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Gruppe</th><th>Badge</th><th>Beschreibung</th><th>Mitglieder</th><th>Standard</th><th>Aktion</th></tr></thead>
    <tbody>
    <?php foreach ($groups as $g): ?>
      <tr>
        <td><strong><?php echo e((string) $g['name']); ?></strong><br><span class="muted small"><?php echo e((string) $g['slug']); ?> · <?php echo e((string) $g['color']); ?></span></td>
        <td><?php echo groupBadgePreview($g); ?></td>
        <td><?php echo e((string) ($g['description'] ?? '')); ?></td>
        <td><?php echo $counts[(int) $g['id']] ?? 0; ?></td>
        <td><?php echo (int) ($g['is_default'] ?? 0) === 1 ? admin_badge('Standard', 'ok') : '—'; ?></td>
        <td>
          <a class="btn btn-small" href="gruppen.php?bearbeiten=<?php echo (int) $g['id']; ?>">Bearbeiten →</a>
          <?php if (!in_array((string) $g['slug'], ['admin', 'member'], true) && (int) ($g['is_system'] ?? 0) !== 1 && (int) ($g['is_default'] ?? 0) !== 1): ?>
          <form method="post" action="gruppen.php" class="inline-form" onsubmit="return confirm('Gruppe „<?php echo e(addslashes((string) $g['name'])); ?>“ wirklich löschen?');">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="loeschen">
            <input type="hidden" name="id" value="<?php echo (int) $g['id']; ?>">
            <button class="btn btn-small btn-danger" type="submit">Löschen</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted">Rechte pro Gruppe werden unter <a href="berechtigungen.php">Berechtigungen</a> vergeben. Die Gruppe „Admin“ hat immer alle Rechte, „Gesperrt“ keine.</p>
</div>
<div class="card">
  <h2><?php echo $edit !== null ? 'Gruppe bearbeiten: ' . e((string) $edit['name']) : 'Neue Gruppe anlegen'; ?></h2>
  <form method="post" action="gruppen.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="speichern">
    <input type="hidden" name="id" value="<?php echo $edit !== null ? (int) $edit['id'] : 0; ?>">
    <label>Name
      <input type="text" name="name" required maxlength="50" value="<?php echo $edit !== null ? e((string) $edit['name']) : ''; ?>" placeholder="z.B. VIP">
    </label>
    <label>Farbe (Gruppe)
      <input type="color" name="color" value="<?php echo $edit !== null ? e((string) $edit['color']) : '#16a34a'; ?>">
    </label>
    <label>Badge-Text (z.B. VIP, MOD, ADMIN — leer = kein Badge)
      <input type="text" name="badge_text" maxlength="20" value="<?php echo $edit !== null ? e((string) $edit['badge_text']) : ''; ?>">
    </label>
    <label>Badge-Textfarbe
      <input type="color" name="badge_color" value="<?php echo $edit !== null ? e((string) $edit['badge_color']) : '#ffffff'; ?>">
    </label>
    <label>Beschreibung
      <input type="text" name="description" maxlength="255" value="<?php echo $edit !== null ? e((string) $edit['description']) : ''; ?>">
    </label>
    <label>Sortierung
      <input type="number" name="sort_order" value="<?php echo $edit !== null ? (int) $edit['sort_order'] : 0; ?>">
    </label>
    <label><input type="checkbox" name="is_default" value="1"<?php echo $edit !== null && (int) ($edit['is_default'] ?? 0) === 1 ? ' checked' : ''; ?>> Standardgruppe für neue Mitglieder (nur eine Gruppe)</label>
    <button class="btn" type="submit">Speichern</button>
    <?php if ($edit !== null): ?><a class="btn btn-ghost" href="gruppen.php">Abbrechen</a><?php endif; ?>
  </form>
  <?php if ($edit !== null): ?><p class="muted">Badge-Vorschau: <?php echo groupBadgePreview($edit); ?></p><?php endif; ?>
</div>
<?php admin_page_end(); ?>
