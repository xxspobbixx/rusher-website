<?php
// Gruppe verwalten (Liste + Löschen per POST + CSRF).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/groups.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $stmt = $pdo->prepare('DELETE FROM {squad_members} WHERE id = :id');
    $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);
    $msg = 'Team-Mitglied gelöscht.';
}
// v6.5: Community-Gruppen (Tabellen squads/squad_memberships/squad_posts)
// bearbeiten + löschen. Löschen entfernt auch Mitgliedschaften + Beiträge.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'squad_delete') {
    csrf_check();
    $sid = (int) ($_POST['id'] ?? 0);
groupDelete($sid);
    $msg = 'Community-Gruppe gelöscht (inkl. Mitgliedschaften und Beiträgen).';
    auditLog('squad_geloescht', 'Community-Gruppe #' . $sid . ' gelöscht.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'squad_update') {
    csrf_check();
    $sid = (int) ($_POST['id'] ?? 0);
    $sName = trim((string) ($_POST['name'] ?? ''));
    $sGame = trim((string) ($_POST['spiel'] ?? ''));
    $sDesc = trim((string) ($_POST['beschreibung'] ?? ''));
    $sMax = (int) ($_POST['max_mitglieder'] ?? 0);
    if ($sName === '' || mb_strlen($sName) > 100 || mb_strlen($sDesc) > 1000 || $sMax < 0 || $sMax > 100) {
        $msg = 'Gruppe konnte nicht gespeichert werden (Name 1–100 Zeichen, Beschreibung max. 1000, max. Mitglieder 0–100).';
    } else {
        $pdo->prepare('UPDATE {squads} SET name = :n, game = :g, description = :d, max_members = :m WHERE id = :s')
            ->execute([':n' => $sName, ':g' => $sGame, ':d' => $sDesc, ':m' => $sMax, ':s' => $sid]);
        $msg = 'Community-Gruppe gespeichert.';
        auditLog('squad_bearbeitet', 'Community-Gruppe #' . $sid . ' bearbeitet.');
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'squad_chat_erstellen') {
    csrf_check();
    $sid = (int) ($_POST['id'] ?? 0);
    $grp = communityGroupById($sid);
    if (!$grp) {
        $msg = 'Gruppe nicht gefunden.';
    } elseif (!empty($grp['chat_room_id'])) {
        groupSyncChatMembers($sid);
        $msg = 'Gruppenchat ist bereits verknüpft; Mitglieder wurden synchronisiert.';
    } else {
        $res = groupAdminEnsureChat($grp);
        if ($res['ok']) {
            $msg = 'Privater Gruppenchat erstellt und mit der Gruppe verknüpft.';
            auditLog('gruppenchat_erstellt', 'Gruppenchat-Raum #' . (int) $res['room_id'] . ' für Community-Gruppe #' . $sid . ' im Admin-Panel erstellt.');
        } else {
            $msg = $res['error'];
        }
    }
}
$rows = $pdo->query('SELECT * FROM {squad_members} ORDER BY sort_order ASC, id ASC')->fetchAll();
// v6.5: Community-Gruppen laden (falls die Tabellen noch fehlen: leer).
$communityGruppen = [];
try {
    $communityGruppen = $pdo->query('SELECT s.*, m.username AS leader_username, m.display_name AS leader_display,'
        . ' (SELECT COUNT(*) FROM {squad_memberships} sm WHERE sm.squad_id = s.id) AS member_count'
        . ' FROM {squads} s JOIN {members} m ON m.id = COALESCE(NULLIF(s.owner_id,0),s.created_by) ORDER BY s.created_at DESC, s.id DESC')->fetchAll();
} catch (Throwable $ex) {
    $communityGruppen = [];
}
$editGruppe = null;
$editId = (int) ($_GET['squad'] ?? 0);
if ($editId > 0) {
    foreach ($communityGruppen as $cs) {
        if ((int) $cs['id'] === $editId) {
            $editGruppe = $cs;
            break;
        }
    }
}
?>
<?php admin_page_start('Team & Gruppen', 'squad', [
    'actions' => '<a class="btn" href="squad-bearbeiten.php">+ Neues Team-Mitglied</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Name</th><th>Rolle</th><th>Spiel</th><th>Sichtbar</th><th>Reihenfolge</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e($r['name']); ?></td>
  <td><?php echo e($r['role']); ?></td>
  <td><?php echo e($r['game']); ?></td>
  <td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td><?php echo (int) $r['sort_order']; ?></td>
  <td>
    <a class="btn btn-small" href="squad-bearbeiten.php?id=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <form method="post" action="squad.php" class="inline-form" data-confirm="Team-Mitglied wirklich löschen?">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button type="submit" class="btn btn-small btn-danger">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php if ($rows === []): ?><p class="muted">Noch keine Team-Mitglieder vorhanden.</p><?php endif; ?>

<h2>Community-Gruppen (<?php echo count($communityGruppen); ?>)</h2>
<p class="muted">Eigene Gruppen der Mitglieder (Frontend: gruppen.php) — hier bearbeiten oder löschen. Löschen entfernt auch Mitgliedschaften und Gruppenbeiträge. Private Gruppenchats legt nur der Panel-Admin hier an; Gruppen-Besitzer/Admins/Moderatoren können keine Chaträume erstellen. Bereits verknüpfte Gruppenchats bleiben bestehen.</p>
<?php if ($editGruppe !== null): ?>
<div class="card">
<form method="post" action="squad.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="squad_update">
  <input type="hidden" name="id" value="<?php echo (int) $editGruppe['id']; ?>">
  <label>Gruppe-Name *
    <input type="text" name="name" maxlength="100" required value="<?php echo e($editGruppe['name']); ?>">
  </label>
  <label>Spiel
    <input type="text" name="spiel" maxlength="100" value="<?php echo e((string) $editGruppe['game']); ?>">
  </label>
  <label>Beschreibung (max. 1000 Zeichen)
    <textarea name="beschreibung" rows="3" maxlength="1000"><?php echo e((string) $editGruppe['description']); ?></textarea>
  </label>
  <label>Max. Mitglieder (0 = unbegrenzt)
    <input type="number" name="max_mitglieder" min="0" max="100" value="<?php echo (int) $editGruppe['max_members']; ?>">
  </label>
  <button class="btn" type="submit">Gruppe speichern</button>
  <a class="btn btn-ghost" href="squad.php">Abbrechen</a>
</form>
</div>
<?php endif; ?>
<?php if ($communityGruppen === []): ?>
  <p class="muted">Noch keine Community-Gruppen.</p>
<?php else: ?>
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Name</th><th>Spiel</th><th>Besitzer</th><th>Sichtbarkeit</th><th>Beitritt</th><th>Mitglieder</th><th>Gruppenchat</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($communityGruppen as $cs): ?>
<tr>
  <td><?php echo e($cs['name']); ?></td>
  <td><?php echo e((string) $cs['game']); ?></td>
  <td><?php echo e($cs['leader_display']); ?> <span class="muted small">@<?php echo e($cs['leader_username']); ?></span></td>
  <td><?php echo e(groupVisibilityLabel((string)($cs['visibility'] ?? 'public'))); ?></td><td><?php echo e(groupJoinLabel((string)($cs['join_mode'] ?? 'open'))); ?></td><td><?php echo (int) $cs['member_count']; ?><?php echo (int) $cs['max_members'] > 0 ? ' / ' . (int) $cs['max_members'] : ''; ?></td>
  <td><?php if (!empty($cs['chat_room_id'])): ?><?php echo admin_badge('Verknüpft', 'ok'); ?><?php else: ?><form method="post" action="squad.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="squad_chat_erstellen"><input type="hidden" name="id" value="<?php echo (int) $cs['id']; ?>"><button type="submit" class="btn btn-small">Chat erstellen</button></form><?php endif; ?></td>
  <td>
    <a class="btn btn-small" href="../gruppe.php?id=<?php echo (int) $cs['id']; ?>" target="_blank" rel="noopener">Ansehen ↗</a>
    <a class="btn btn-small" href="squad.php?squad=<?php echo (int) $cs['id']; ?>">Bearbeiten</a>
    <form method="post" action="squad.php" class="inline-form" data-confirm="Community-Gruppe „<?php echo e(addslashes((string) $cs['name'])); ?>“ wirklich löschen? Auch Mitgliedschaften und Beiträge werden gelöscht.">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="squad_delete">
      <input type="hidden" name="id" value="<?php echo (int) $cs['id']; ?>">
      <button type="submit" class="btn btn-small btn-danger">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
