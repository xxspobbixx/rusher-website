<?php
// v6.7: Events / Gewinnspiele verwalten — Liste + Löschen, Teilnehmer
// einsehen/entfernen, Gewinnspiel-Auslosung (einmalig, nur nach
// Teilnahmeschluss, Gewinner wird gespeichert + benachrichtigt).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/events.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM {event_registrations} WHERE event_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM {giveaway_entries} WHERE event_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM {events} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Event gelöscht (inkl. Anmeldungen und Gewinnspiel-Teilnahmen).';
        auditLog('event_geloescht', 'Event #' . $id . ' gelöscht.');
    } elseif ($action === 'auslosen') {
        $stmt = $pdo->prepare('SELECT * FROM {events} WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $event = $stmt->fetch();
        if ($event === false) {
            $error = 'Event nicht gefunden.';
        } elseif (!giveawayCanDraw($event)) {
            if (!empty($event['giveaway_drawn_at']) || !empty($event['winner_member_id'])) {
                $error = 'Dieses Gewinnspiel wurde schon ausgelost — der Gewinner ist fix und kann nicht erneut gezogen werden.';
            } elseif (!empty($event['registration_deadline'])) {
                $error = 'Auslosung erst nach dem Teilnahmeschluss möglich (' . date('d.m.Y H:i', strtotime((string) $event['registration_deadline'])) . ' Uhr).';
            } else {
                $error = 'Auslosung erst nach dem Event-Datum möglich (kein Teilnahmeschluss gesetzt).';
            }
        } else {
            $winner = drawGiveawayWinner($id);
            if ($winner === null) {
                $error = 'Auslosung nicht möglich — es gibt keine Teilnehmer mit Mitglieds-Account.';
            } else {
                $msg = 'Gewinner ausgelost: ' . (string) ($winner['display_name'] ?? $winner['username']) . ' — der Gewinner wurde per Glocke benachrichtigt.';
                auditLog('giveaway_ausgelost', 'Gewinnspiel #' . $id . ' („' . (string) $event['title'] . '") ausgelost, Gewinner: ' . (string) ($winner['display_name'] ?? $winner['username']));
            }
        }
    } elseif ($action === 'teilnehmer_entfernen') {
        $memberId = (int) ($_POST['member_id'] ?? 0);
        $pdo->prepare("UPDATE {event_registrations} SET status = 'cancelled' WHERE event_id = :e AND member_id = :m")->execute([':e' => $id, ':m' => $memberId]);
        $msg = 'Teilnehmer entfernt.';
    } elseif ($action === 'eintrag_entfernen') {
        $memberId = (int) ($_POST['member_id'] ?? 0);
        $pdo->prepare('DELETE FROM {giveaway_entries} WHERE event_id = :e AND member_id = :m')->execute([':e' => $id, ':m' => $memberId]);
        $msg = 'Gewinnspiel-Teilnahme entfernt.';
    }
}
$showId = (int) ($_GET['teilnehmer'] ?? 0);
$rows = $pdo->query('SELECT e.*, (SELECT COUNT(*) FROM {giveaway_entries} g WHERE g.event_id = e.id AND g.member_id IS NOT NULL) AS entries, (SELECT COUNT(*) FROM {event_registrations} r WHERE r.event_id = e.id AND r.status = \'registered\') AS regs FROM {events} e ORDER BY e.event_date DESC, e.id DESC')->fetchAll();
$showEvent = null;
$showRegs = [];
$showEntries = [];
if ($showId > 0) {
    foreach ($rows as $r) {
        if ((int) $r['id'] === $showId) {
            $showEvent = $r;
            break;
        }
    }
    if ($showEvent !== null) {
        $showRegs = getEventRegistrations($showId);
        $showEntries = getGiveawayEntries($showId);
    }
}
?>
<?php admin_page_start('Events & Gewinnspiele', 'events', [
    'actions' => '<a class="btn" href="events-bearbeiten.php">+ Neues Event</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Titel</th><th>Typ</th><th>Datum</th><th>Ort</th><th>Teilnehmer</th><th>Anmeldeschluss</th><th>Gewinner</th><th>Sichtbar</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<?php $isG = eventIsGiveaway($r); $winner = $isG ? getGiveawayWinner($r) : null; ?>
<tr>
  <td><?php echo e($r['title']); ?><?php if ($isG && trim((string) ($r['prize'] ?? '')) !== ''): ?><br><span class="muted small">Gewinn: <?php echo e((string) $r['prize']); ?></span><?php endif; ?></td>
  <td><?php echo e($isG ? 'Gewinnspiel' : 'Event'); ?></td>
  <td><?php echo e(formatDate($r['event_date'])); ?></td>
  <td><?php echo e($r['location']); ?></td>
  <td>
    <?php if ($isG): ?><?php echo (int) $r['entries']; ?> Teilnahmen
    <?php else: ?><?php echo (int) $r['regs']; ?><?php echo (int) ($r['max_participants'] ?? 0) > 0 ? ' / ' . (int) $r['max_participants'] : ''; ?> angemeldet<?php endif; ?>
    <br><a class="btn btn-small btn-ghost" href="events.php?teilnehmer=<?php echo (int) $r['id']; ?>">Teilnehmer ansehen →</a>
  </td>
  <td><?php echo !empty($r['registration_deadline']) ? e(date('d.m.Y H:i', strtotime((string) $r['registration_deadline']))) : '—'; ?></td>
  <td>
    <?php if (!$isG): ?>—<?php elseif ($winner !== null): ?>🏆 <?php echo e((string) ($winner['display_name'] ?? $winner['username'])); ?><br><span class="muted small"><?php echo e(date('d.m.Y H:i', strtotime((string) $r['giveaway_drawn_at']))); ?> Uhr</span>
    <?php elseif (giveawayCanDraw($r)): ?>
      <form method="post" action="events.php" class="inline-form" data-confirm="Gewinnspiel wirklich auslosen? Ein Gewinner wird zufällig gezogen, gespeichert und benachrichtigt. Danach ist keine erneute Auslosung möglich.">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="auslosen">
        <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
        <button type="submit" class="btn btn-small">🎲 Auslosen</button>
      </form>
    <?php else: ?>noch nicht ausgelost<?php endif; ?>
  </td>
  <td><?php echo $r['visible'] ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td>
    <a class="btn btn-small" href="events-bearbeiten.php?id=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <form method="post" action="events.php" class="inline-form" data-confirm="Event wirklich löschen? Anmeldungen und Gewinnspiel-Teilnahmen werden mitgelöscht.">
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
<?php if ($rows === []): ?><p class="muted">Noch keine Events vorhanden.</p><?php endif; ?>

<?php if ($showEvent !== null): ?>
<div class="card">
  <h2>Teilnehmer: <?php echo e($showEvent['title']); ?></h2>
  <?php if (eventIsGiveaway($showEvent)): ?>
    <h3>Gewinnspiel-Teilnahmen (<?php echo count($showEntries); ?>)</h3>
    <?php if ($showEntries === []): ?><p class="muted">Noch keine Teilnahmen.</p>
    <?php else: ?>
      <ul class="participant-list">
        <?php foreach ($showEntries as $en): ?>
          <li><?php echo e((string) ($en['display_name'] ?? $en['name'] ?? '—')); ?> <span class="muted small"><?php echo e(date('d.m.Y H:i', strtotime((string) $en['created_at']))); ?> Uhr</span>
            <?php if (!empty($en['member_id'])): ?>
              <form method="post" action="events.php?teilnehmer=<?php echo (int) $showEvent['id']; ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="eintrag_entfernen">
                <input type="hidden" name="id" value="<?php echo (int) $showEvent['id']; ?>">
                <input type="hidden" name="member_id" value="<?php echo (int) $en['member_id']; ?>">
                <button class="link-danger" type="submit">Entfernen</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  <?php else: ?>
    <h3>Anmeldungen (<?php echo count($showRegs); ?>)</h3>
    <?php if ($showRegs === []): ?><p class="muted">Noch keine Anmeldungen.</p>
    <?php else: ?>
      <ul class="participant-list">
        <?php foreach ($showRegs as $rg): ?>
          <li><?php echo e((string) ($rg['display_name'] ?? $rg['username'])); ?> <span class="muted small"><?php echo e(date('d.m.Y H:i', strtotime((string) $rg['created_at']))); ?> Uhr</span>
            <form method="post" action="events.php?teilnehmer=<?php echo (int) $showEvent['id']; ?>" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="teilnehmer_entfernen">
              <input type="hidden" name="id" value="<?php echo (int) $showEvent['id']; ?>">
              <input type="hidden" name="member_id" value="<?php echo (int) $rg['member_id']; ?>">
              <button class="link-danger" type="submit">Entfernen</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  <?php endif; ?>
  <p><a href="events.php">← Zurück zur Liste</a></p>
</div>
<?php endif; ?>
<?php admin_page_end(); ?>
