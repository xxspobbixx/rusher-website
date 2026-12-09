<?php
// v6.5: Ankündigungs-Leiste — eine aktive Ankündigung (Tabelle
// `announcements`): Text, optionaler Link, Farbe, Start-/Ende-Datum,
// nur für Mitglieder oder für alle (auch Gäste). Deaktivierbar. Es kann
// immer nur eine Ankündigung aktiv sein — beim Aktivieren werden die
// anderen deaktiviert. Das Banner erscheint oben auf jeder Seite
// (Frontend + Admin-Panel, s. includes/announcements.php).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'speichern') {
        $text = trim((string) ($_POST['text'] ?? ''));
        $link = trim((string) ($_POST['link'] ?? ''));
        $color = announcementColor((string) ($_POST['farbe'] ?? ''));
        $starts = trim((string) ($_POST['start'] ?? ''));
        $ends = trim((string) ($_POST['ende'] ?? ''));
        $membersOnly = isset($_POST['nur_mitglieder']) ? 1 : 0;
        $active = isset($_POST['aktiv']) ? 1 : 0;
        if ($text === '' || mb_strlen($text) > 200) {
            $msg = 'Bitte einen Ankündigungstext angeben (max. 200 Zeichen).';
        } elseif ($link !== '' && filter_var($link, FILTER_VALIDATE_URL) === false) {
            $msg = 'Bitte einen gültigen Link angeben (http(s)://…) oder leer lassen.';
        } elseif (($starts !== '' && strtotime($starts) === false) || ($ends !== '' && strtotime($ends) === false)) {
            $msg = 'Bitte gültige Start-/Ende-Daten angeben (oder leer lassen).';
        } elseif ($starts !== '' && $ends !== '' && strtotime($ends) <= strtotime($starts)) {
            $msg = 'Das Ende muss nach dem Start liegen.';
        } else {
            if ($active === 1) {
                $pdo->exec('UPDATE {announcements} SET active = 0');
            }
            $stmt = $pdo->prepare('INSERT INTO {announcements} (text, link, color, members_only, active, starts_at, ends_at) VALUES (:t, :l, :c, :mo, :a, :s, :e)');
            $stmt->execute([
                ':t' => $text, ':l' => $link, ':c' => $color, ':mo' => $membersOnly, ':a' => $active,
                ':s' => $starts !== '' ? date('Y-m-d H:i:s', strtotime($starts)) : null,
                ':e' => $ends !== '' ? date('Y-m-d H:i:s', strtotime($ends)) : null,
            ]);
            $msg = $active === 1 ? 'Ankündigung gespeichert und aktiviert — sie erscheint jetzt oben auf jeder Seite.' : 'Ankündigung gespeichert (deaktiviert).';
            auditLog('ankuendigung_gespeichert', 'Ankündigung gespeichert' . ($active === 1 ? ' und aktiviert.' : ' (deaktiviert).'));
        }
    } elseif ($action === 'aktivieren') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->exec('UPDATE {announcements} SET active = 0');
        $pdo->prepare('UPDATE {announcements} SET active = 1 WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Ankündigung aktiviert.';
        auditLog('ankuendigung_aktiviert', 'Ankündigung #' . $id . ' aktiviert.');
    } elseif ($action === 'deaktivieren') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE {announcements} SET active = 0 WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Ankündigung deaktiviert — das Banner ist jetzt weg.';
        auditLog('ankuendigung_deaktiviert', 'Ankündigung #' . $id . ' deaktiviert.');
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM {announcements} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Ankündigung gelöscht.';
        auditLog('ankuendigung_geloescht', 'Ankündigung #' . $id . ' gelöscht.');
    }
}

$rows = [];
try {
    $rows = $pdo->query('SELECT * FROM {announcements} ORDER BY updated_at DESC, id DESC')->fetchAll();
} catch (Throwable $ex) {
    $rows = [];
}
$current = $rows[0] ?? null;
admin_page_start('Ankündigungen', 'ankuendigungen', [
    'subtitle' => 'Eine aktive Ankündigung erscheint als Banner oben auf jeder Seite — für alle oder nur für Mitglieder, mit Start- und Ende-Datum.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="ankuendigungen.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="speichern">
  <label>Ankündigungstext * (max. 200 Zeichen)
    <input type="text" name="text" maxlength="200" required value="<?php echo e((string) ($current['text'] ?? '')); ?>" placeholder="z. B. Am Freitag ist Community-Abend!">
  </label>
  <label>Link (optional, http(s)://…)
    <input type="text" name="link" maxlength="500" value="<?php echo e((string) ($current['link'] ?? '')); ?>" placeholder="z. B. https://…/events.php">
  </label>
  <label>Farbe
    <select name="farbe">
      <?php foreach (announcementColors() as $name => $hex): ?>
        <option value="<?php echo e($hex); ?>"<?php echo (string) ($current['color'] ?? '#16a34a') === $hex ? ' selected' : ''; ?>><?php echo e(ucfirst($name)); ?> (<?php echo e($hex); ?>)</option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Start (optional, leer = sofort)
    <input type="datetime-local" name="start" value="<?php echo !empty($current['starts_at']) ? e(date('Y-m-d\TH:i', strtotime((string) $current['starts_at']))) : ''; ?>">
  </label>
  <label>Ende (optional, leer = kein Ende)
    <input type="datetime-local" name="ende" value="<?php echo !empty($current['ends_at']) ? e(date('Y-m-d\TH:i', strtotime((string) $current['ends_at']))) : ''; ?>">
  </label>
  <label class="check"><input type="checkbox" name="nur_mitglieder" value="1"<?php echo !empty($current['members_only']) ? ' checked' : ''; ?>> Nur für eingeloggte Mitglieder anzeigen (sonst auch für Gäste)</label>
  <label class="check"><input type="checkbox" name="aktiv" value="1"<?php echo !empty($current['active']) ? ' checked' : ''; ?>> Ankündigung aktivieren (deaktiviert alle anderen)</label>
  <button class="btn" type="submit">Ankündigung speichern</button>
</form>
</div>

<h2>Alle Ankündigungen (<?php echo count($rows); ?>)</h2>
<?php if ($rows === []): ?>
  <p class="muted">Noch keine Ankündigung angelegt.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Text</th><th>Farbe</th><th>Zeitraum</th><th>Sichtbar für</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo e($r['text']); ?><?php if (!empty($r['link'])): ?><br><a href="<?php echo e($r['link']); ?>" target="_blank" rel="noopener"><?php echo e($r['link']); ?> ↗</a><?php endif; ?></td>
  <td><span class="badge" style="background:<?php echo e(announcementColor((string) $r['color'])); ?>;color:#fff"><?php echo e(announcementColor((string) $r['color'])); ?></span></td>
  <td><?php echo !empty($r['starts_at']) ? e(formatDate($r['starts_at'])) : 'sofort'; ?> – <?php echo !empty($r['ends_at']) ? e(formatDate($r['ends_at'])) : 'offen'; ?></td>
  <td><?php echo (int) $r['members_only'] === 1 ? 'Nur Mitglieder' : 'Alle (auch Gäste)'; ?></td>
  <td><?php echo (int) $r['active'] === 1 ? admin_badge('Aktiv', 'ok') : admin_badge('Inaktiv', 'muted'); ?></td>
  <td>
    <?php if ((int) $r['active'] !== 1): ?>
    <form method="post" action="ankuendigungen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="aktivieren"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small" type="submit">Aktivieren</button>
    </form>
    <?php else: ?>
    <form method="post" action="ankuendigungen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="deaktivieren"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Deaktivieren</button>
    </form>
    <?php endif; ?>
    <form method="post" action="ankuendigungen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
