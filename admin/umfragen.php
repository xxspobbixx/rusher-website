<?php
// v7.0: Admin — Umfragen verwalten (anlegen, schließen, löschen).
// Mitglieder stimmen in umfragen.php ab (Berechtigung polls_vote).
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
        $question = trim((string) ($_POST['question'] ?? ''));
        $options = array_values(array_filter(array_map('trim', explode("\n", (string) ($_POST['options'] ?? '')))));
        $ends = trim((string) ($_POST['ends_at'] ?? ''));
        if ($title === '' || mb_strlen($title) > 150) {
            $error = 'Bitte einen Titel angeben (max. 150 Zeichen).';
        } elseif ($question === '') {
            $error = 'Bitte eine Frage angeben.';
        } elseif (count($options) < 2 || count($options) > 10) {
            $error = 'Bitte 2 bis 10 Antwort-Optionen angeben (eine pro Zeile).';
        } elseif ($ends !== '' && strtotime($ends) === false) {
            $error = 'Bitte ein gültiges Enddatum angeben (oder leer lassen).';
        } else {
            $pdo->prepare('INSERT INTO {polls} (title, question, options, status, ends_at) VALUES (:t, :q, :o, :s, :e)')->execute([
                ':t' => $title, ':q' => $question, ':o' => json_encode($options, JSON_UNESCAPED_UNICODE),
                ':s' => 'open', ':e' => $ends !== '' ? date('Y-m-d H:i:s', strtotime($ends)) : null,
            ]);
            $msg = 'Umfrage angelegt.';
            auditLog('umfrage_angelegt', 'Umfrage "' . $title . '" angelegt.');
        }
    } elseif ($action === 'schliessen') {
        $pdo->prepare("UPDATE {polls} SET status = 'closed' WHERE id = :id")->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Umfrage geschlossen.';
        auditLog('umfrage_geschlossen', 'Umfrage #' . (int) ($_POST['id'] ?? 0) . ' geschlossen.');
    } elseif ($action === 'oeffnen') {
        $pdo->prepare("UPDATE {polls} SET status = 'open' WHERE id = :id")->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Umfrage wieder geöffnet.';
        auditLog('umfrage_geoeffnet', 'Umfrage #' . (int) ($_POST['id'] ?? 0) . ' geöffnet.');
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM {poll_votes} WHERE poll_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM {polls} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Umfrage mit allen Stimmen gelöscht.';
        auditLog('umfrage_geloescht', 'Umfrage #' . $id . ' gelöscht.');
    }
}
$polls = v70AllPolls(false);
?>
<?php admin_page_start('Umfragen', 'umfragen'); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="umfragen.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="anlegen">
  <label>Titel
    <input type="text" name="title" maxlength="150" required placeholder="z. B. Nächstes Community-Event">
  </label>
  <label>Frage
    <textarea name="question" rows="2" required placeholder="Was möchtest du die Community fragen?"></textarea>
  </label>
  <label>Antwort-Optionen (2–10, eine pro Zeile)
    <textarea name="options" rows="4" required placeholder="Fortnite&#10;Valorant&#10;Minecraft&#10;CS2"></textarea>
  </label>
  <label>Endet am (optional)
    <input type="datetime-local" name="ends_at">
  </label>
  <button class="btn" type="submit">Umfrage anlegen</button>
</form>
</div>

<h2>Alle Umfragen (<?php echo count($polls); ?>)</h2>
<?php if ($polls === []): ?>
  <p class="muted">Noch keine Umfrage angelegt.</p>
<?php else: ?>
<div class="card"><div class="table-wrap"><table class="admin-table">
<thead><tr><th>Titel / Frage</th><th>Optionen</th><th>Stimmen</th><th>Status</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($polls as $p): $res = v70PollResults((int) $p['id']); ?>
<tr>
  <td><strong><?php echo e($p['title']); ?></strong><br><span class="muted small"><?php echo e($p['question']); ?></span><br><span class="muted small"><?php echo e(formatDate($p['created_at'])); ?><?php echo !empty($p['ends_at']) ? ' · endet ' . e(formatDate($p['ends_at'])) : ''; ?></span></td>
  <td><?php foreach ($res['options'] as $i => $opt): ?><?php echo e($opt); ?>: <?php echo (int) ($res['votes'][$i] ?? 0); ?> (<?php echo (int) ($res['percent'][$i] ?? 0); ?>%)<br><?php endforeach; ?></td>
  <td><?php echo (int) $res['total']; ?></td>
  <td><?php echo (string) $p['status'] === 'open' ? admin_badge('Offen', 'ok') : admin_badge('Geschlossen', 'muted'); ?></td>
  <td>
    <?php if ((string) $p['status'] === 'open'): ?>
    <form method="post" action="umfragen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="schliessen"><input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
      <button class="btn btn-small btn-secondary" type="submit">Schließen</button>
    </form>
    <?php else: ?>
    <form method="post" action="umfragen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="oeffnen"><input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
      <button class="btn btn-small" type="submit">Öffnen</button>
    </form>
    <?php endif; ?>
    <form method="post" action="umfragen.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
