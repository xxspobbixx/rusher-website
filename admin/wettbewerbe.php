<?php
// v7.0: Admin — Wettbewerbe verwalten (anlegen, Gewinner bestimmen,
// schließen, löschen). Mitglieder nehmen in wettbewerbe.php teil
// (Berechtigung competitions_join).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/gamification.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'anlegen') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        $prize = trim((string) ($_POST['prize'] ?? ''));
        $ends = trim((string) ($_POST['ends_at'] ?? ''));
        if ($title === '' || mb_strlen($title) > 150) {
            $error = 'Bitte einen Titel angeben (max. 150 Zeichen).';
        } elseif ($desc === '') {
            $error = 'Bitte eine Beschreibung angeben.';
        } elseif ($ends !== '' && strtotime($ends) === false) {
            $error = 'Bitte ein gültiges Enddatum angeben (oder leer lassen).';
        } else {
            $pdo->prepare('INSERT INTO {competitions} (title, description, prize, ends_at, status) VALUES (:t, :d, :p, :e, :s)')->execute([
                ':t' => $title, ':d' => $desc, ':p' => $prize, ':e' => $ends !== '' ? date('Y-m-d H:i:s', strtotime($ends)) : null, ':s' => 'open',
            ]);
            $msg = 'Wettbewerb angelegt.';
            auditLog('wettbewerb_angelegt', 'Wettbewerb "' . $title . '" angelegt.');
        }
    } elseif ($action === 'gewinner') {
        $id = (int) ($_POST['id'] ?? 0);
        $winnerId = (int) ($_POST['winner_member_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT member_id FROM {competition_entries} WHERE competition_id = :c AND member_id = :m LIMIT 1');
        $stmt->execute([':c' => $id, ':m' => $winnerId]);
        if ($stmt->fetch() === false) {
            $error = 'Der Gewinner muss ein Teilnehmer dieses Wettbewerbs sein.';
        } else {
            $pdo->prepare("UPDATE {competitions} SET winner_member_id = :w, status = 'closed' WHERE id = :id")->execute([':w' => $winnerId, ':id' => $id]);
            try {
                notifyMember($winnerId, 'competition', null, $id, 'Du hast den Wettbewerb gewonnen! Schau im Wettbewerbs-Bereich nach.', 'wettbewerbe.php');
            } catch (Throwable $ex) {
            }
            $msg = 'Gewinner gesetzt und Wettbewerb geschlossen — der Gewinner wurde benachrichtigt.';
            auditLog('wettbewerb_gewinner', 'Wettbewerb #' . $id . ': Gewinner Mitglied #' . $winnerId . '.');
        }
    } elseif ($action === 'schliessen') {
        $pdo->prepare("UPDATE {competitions} SET status = 'closed' WHERE id = :id")->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Wettbewerb geschlossen.';
        auditLog('wettbewerb_geschlossen', 'Wettbewerb #' . (int) ($_POST['id'] ?? 0) . ' geschlossen.');
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM {competition_entries} WHERE competition_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM {competitions} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Wettbewerb mit allen Teilnahmen gelöscht.';
        auditLog('wettbewerb_geloescht', 'Wettbewerb #' . $id . ' gelöscht.');
    }
}
$comps = v70AllCompetitions();
$entriesByComp = [];
$membersById = [];
if ($comps !== []) {
    $ids = array_column($comps, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $eStmt = $pdo->prepare('SELECT ce.*, m.username, m.display_name FROM {competition_entries} ce JOIN {members} m ON m.id = ce.member_id WHERE ce.competition_id IN (' . $in . ') ORDER BY ce.created_at ASC');
    $eStmt->execute($ids);
    foreach ($eStmt->fetchAll() as $eRow) {
        $entriesByComp[(int) $eRow['competition_id']][] = $eRow;
        $membersById[(int) $eRow['member_id']] = (string) $eRow['display_name'] . ' (@' . (string) $eRow['username'] . ')';
    }
}
?>
<?php admin_page_start('Wettbewerbe', 'wettbewerbe'); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="wettbewerbe.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="anlegen">
  <label>Titel
    <input type="text" name="title" maxlength="150" required placeholder="z. B. Bester Clip des Monats">
  </label>
  <label>Beschreibung
    <textarea name="description" rows="3" required placeholder="Worum geht es? Was müssen Teilnehmer tun?"></textarea>
  </label>
  <label>Preis (optional)
    <input type="text" name="prize" maxlength="200" placeholder="z. B. 500 Punkte + exklusiver Titel">
  </label>
  <label>Endet am (optional)
    <input type="datetime-local" name="ends_at">
  </label>
  <button class="btn" type="submit">Wettbewerb anlegen</button>
</form>
</div>

<h2>Alle Wettbewerbe (<?php echo count($comps); ?>)</h2>
<?php if ($comps === []): ?>
  <p class="muted">Noch kein Wettbewerb angelegt.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Titel / Preis</th><th>Teilnehmer</th><th>Gewinner</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($comps as $c): $ents = $entriesByComp[(int) $c['id']] ?? []; ?>
<tr>
  <td><strong><?php echo e($c['title']); ?></strong><br><span class="muted small"><?php echo e($c['description']); ?></span><br><span class="muted small"><?php echo e(formatDate($c['created_at'])); ?><?php echo !empty($c['ends_at']) ? ' · endet ' . e(formatDate($c['ends_at'])) : ''; ?><?php echo !empty($c['prize']) ? ' · Preis: ' . e($c['prize']) : ''; ?></span></td>
  <td><?php echo count($ents); ?><?php if ($ents !== []): ?><br><span class="muted small"><?php foreach (array_slice($ents, 0, 5) as $en): ?><?php echo e((string) $en['display_name']); ?><br><?php endforeach; ?><?php echo count($ents) > 5 ? '… + ' . (count($ents) - 5) . ' weitere' : ''; ?></span><?php endif; ?></td>
  <td><?php echo !empty($c['winner_member_id']) ? e($membersById[(int) $c['winner_member_id']] ?? ('Mitglied #' . (int) $c['winner_member_id'])) : '—'; ?></td>
  <td><?php echo (string) $c['status'] === 'open' ? admin_badge('Offen', 'ok') : admin_badge('Geschlossen', 'muted'); ?></td>
  <td>
    <?php if ((string) $c['status'] === 'open' && $ents !== []): ?>
    <form method="post" action="wettbewerbe.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="gewinner"><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
      <label>Gewinner
        <select name="winner_member_id">
          <?php foreach ($ents as $en): ?><option value="<?php echo (int) $en['member_id']; ?>"><?php echo e((string) $en['display_name']); ?> (@<?php echo e((string) $en['username']); ?>)</option><?php endforeach; ?>
        </select>
      </label>
      <button class="btn btn-small" type="submit">Gewinner bestimmen</button>
    </form>
    <?php endif; ?>
    <?php if ((string) $c['status'] === 'open'): ?>
    <form method="post" action="wettbewerbe.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="schliessen"><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Schließen</button>
    </form>
    <?php endif; ?>
    <form method="post" action="wettbewerbe.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
