<?php
// Tickets (Plugin, v7.3) — Support-Tickets für Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/plugins/tickets/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
require_once __DIR__ . '/includes/theme.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
$pdo = getPDO();
$msg = '';
$error = '';
if (!isPluginActive('tickets')) {
    $error = 'Tickets sind deaktiviert.';
}
$viewId = (int) ($_GET['ticket'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'neu' && $me !== null) {
    csrf_check();
    $res = ticketCreate((int) $me['id'], (string) ($_POST['betreff'] ?? ''), (string) ($_POST['kategorie'] ?? 'allgemein'), (string) ($_POST['nachricht'] ?? ''));
    if ($res['ok']) {
        $msg = 'Ticket erstellt — das Team meldet sich. (Nr. ' . (int) $res['id'] . ')';
    } else {
        $error = (string) $res['error'];
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'antwort' && $me !== null && $viewId > 0) {
    csrf_check();
    $res = ticketReply($viewId, (int) $me['id'], (string) ($_POST['nachricht'] ?? ''), false);
    if ($res['ok']) {
        $msg = 'Antwort gesendet.';
    } else {
        $error = (string) $res['error'];
    }
}
$mine = [];
$view = null;
$replies = [];
if ($me !== null && ticketsTableExists()) {
    $stmt = $pdo->prepare('SELECT * FROM {support_tickets} WHERE member_id = :m ORDER BY created_at DESC');
    $stmt->execute([':m' => (int) $me['id']]);
    $mine = $stmt->fetchAll();
    if ($viewId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM {support_tickets} WHERE id = :t AND member_id = :m');
        $stmt->execute([':t' => $viewId, ':m' => (int) $me['id']]);
        $view = $stmt->fetch();
        if ($view !== false) {
            $stmt = $pdo->prepare("SELECT r.*, COALESCE(m.display_name, 'Team') AS display_name FROM {ticket_replies} r LEFT JOIN {members} m ON m.id = r.member_id WHERE r.ticket_id = :t ORDER BY r.created_at ASC");
            $stmt->execute([':t' => $viewId]);
            $replies = $stmt->fetchAll();
        }
    }
}
?>
<?php $pageTitle = 'Tickets';
$active = 'members';
$pdo = getPDO();
include __DIR__ . '/includes/header.php'; ?>
<div class="page-head">
  <p class="kicker">🎫 SUPPORT · MITGLIEDER</p>
  <h1>Tickets</h1>
  <p class="lead">Fragen, Probleme oder Anliegen? Schreib ein Ticket — das Team antwortet hier.</p>
</div>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<?php if (isPluginActive('tickets')): ?>
<?php if ($view !== false && $view !== null): ?>
  <div class="card">
    <h2><?php echo e((string) $view['subject']); ?> — <?php echo e(ticketStatusLabel((string) $view['status'])); ?></h2>
    <p class="muted small"><?php echo e(ticketCategories()[(string) $view['category']] ?? (string) $view['category']); ?> · <?php echo e(formatDateTime((string) $view['created_at'])); ?></p>
    <?php foreach ($replies as $r): ?>
      <div class="card"><p><strong><?php echo e((string) $r['display_name']); ?></strong><?php echo ((int) $r['is_staff'] === 1) ? ' <span class="badge">Team</span>' : ''; ?> <span class="muted small"><?php echo e(formatDateTime((string) $r['created_at'])); ?></span></p><p><?php echo nl2br(e((string) $r['message'])); ?></p></div>
    <?php endforeach; ?>
    <?php if ($view['status'] !== 'geschlossen'): ?>
    <form method="post" action="tickets.php?ticket=<?php echo $viewId; ?>" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="antwort">
      <label>Deine Antwort
        <textarea name="nachricht" required maxlength="5000" rows="4"></textarea>
      </label>
      <button class="btn" type="submit">Antworten</button>
    </form>
    <?php else: ?><p class="muted">Dieses Ticket ist geschlossen.</p><?php endif; ?>
    <p><a class="btn btn-ghost" href="tickets.php">← Alle Tickets</a></p>
  </div>
<?php else: ?>
  <div class="card">
    <h2>Neues Ticket</h2>
    <form method="post" action="tickets.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="neu">
      <label>Betreff (max. 150 Zeichen)
        <input type="text" name="betreff" required maxlength="150">
      </label>
      <label>Kategorie
        <select name="kategorie">
          <?php foreach (ticketCategories() as $k => $v): ?><option value="<?php echo $k; ?>"><?php echo e($v); ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Nachricht (max. 5000 Zeichen)
        <textarea name="nachricht" required maxlength="5000" rows="5"></textarea>
      </label>
      <button class="btn" type="submit">Ticket erstellen</button>
    </form>
  </div>
  <div class="card">
    <h2>Meine Tickets (<?php echo count($mine); ?>)</h2>
    <?php if ($mine === []): ?><p class="muted">Du hast noch keine Tickets.</p>
    <?php else: ?>
    <ul class="news-list">
      <?php foreach ($mine as $t): ?>
        <li><a href="tickets.php?ticket=<?php echo (int) $t['id']; ?>"><?php echo e((string) $t['subject']); ?></a> — <?php echo e(ticketStatusLabel((string) $t['status'])); ?> · <?php echo e(formatDateTime((string) $t['created_at'])); ?></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
