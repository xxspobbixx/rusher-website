<?php
// v6.7: Event / Gewinnspiel anlegen / bearbeiten — inkl. max. Teilnehmer,
// Anmeldeschluss, Gewinnspiel-Flag + Gewinn.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/events.php'; // eventIsGiveaway()
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/seo.php'; // v7.4.1: seoWriteStaticSitemap()
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$row = ['title' => '', 'description' => '', 'event_date' => '', 'location' => '', 'type' => 'event', 'visible' => 1, 'max_participants' => null, 'registration_deadline' => null, 'is_giveaway' => 0, 'prize' => '', 'winner_member_id' => null, 'giveaway_drawn_at' => null];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM {events} WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $found = $stmt->fetch();
    if ($found) {
        $row = $found;
    } else {
        $id = 0;
    }
}
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $type = trim($_POST['type'] ?? 'event');
    if ($type !== 'event' && $type !== 'gewinnspiel') {
        $type = 'event';
    }
    $dateRaw = trim($_POST['event_date'] ?? '');
    $eventDate = null;
    if ($dateRaw !== '') {
        $eventDate = str_replace('T', ' ', $dateRaw);
        if (strlen($eventDate) === 16) {
            $eventDate .= ':00';
        }
    }
    $deadlineRaw = trim($_POST['registration_deadline'] ?? '');
    $deadline = null;
    if ($deadlineRaw !== '') {
        $deadline = str_replace('T', ' ', $deadlineRaw);
        if (strlen($deadline) === 16) {
            $deadline .= ':00';
        }
    }
    $maxParticipants = trim($_POST['max_participants'] ?? '');
    $maxParticipants = $maxParticipants === '' ? null : max(0, (int) $maxParticipants);
    $isGiveaway = isset($_POST['is_giveaway']) ? 1 : 0;
    if ($isGiveaway === 1) {
        $type = 'gewinnspiel'; // Typ-Spalte bleibt aus Kompatibilität synchron
    }
    $data = [
        ':title' => trim($_POST['title'] ?? ''),
        ':description' => trim($_POST['description'] ?? ''),
        ':event_date' => $eventDate,
        ':location' => trim($_POST['location'] ?? ''),
        ':type' => $type,
        ':visible' => isset($_POST['visible']) ? 1 : 0,
        ':max_participants' => $maxParticipants,
        ':registration_deadline' => $deadline,
        ':is_giveaway' => $isGiveaway,
        ':prize' => trim($_POST['prize'] ?? ''),
    ];
    if ($data[':title'] === '') {
        $msg = 'Titel ist Pflicht.';
    } elseif ($id > 0) {
        $data[':id'] = $id;
        $pdo->prepare('UPDATE {events} SET title=:title, description=:description, event_date=:event_date, location=:location, type=:type, visible=:visible, max_participants=:max_participants, registration_deadline=:registration_deadline, is_giveaway=:is_giveaway, prize=:prize WHERE id=:id')->execute($data);
        $msg = 'Event gespeichert.';
        // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
        if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
    } else {
        $pdo->prepare('INSERT INTO {events} (title, description, event_date, location, type, visible, max_participants, registration_deadline, is_giveaway, prize) VALUES (:title, :description, :event_date, :location, :type, :visible, :max_participants, :registration_deadline, :is_giveaway, :prize)')->execute($data);
        $id = (int) $pdo->lastInsertId();
        // v7.3: Plugins — neues Event an Discord/Telegram melden.
        pluginNotifyNewContent('event', (string) $data[':title'], url('events.php'));
        $msg = 'Event angelegt.';
    }
    $row = array_merge($row, ['title' => $data[':title'], 'description' => $data[':description'], 'event_date' => $data[':event_date'], 'location' => $data[':location'], 'type' => $data[':type'], 'visible' => $data[':visible'], 'max_participants' => $data[':max_participants'], 'registration_deadline' => $data[':registration_deadline'], 'is_giveaway' => $data[':is_giveaway'], 'prize' => $data[':prize']]);
}
$dateValue = $row['event_date'] !== '' && $row['event_date'] !== null ? date('Y-m-d\TH:i', strtotime((string) $row['event_date'])) : '';
$deadlineValue = !empty($row['registration_deadline']) ? date('Y-m-d\TH:i', strtotime((string) $row['registration_deadline'])) : '';
?>
<?php admin_page_start(($id > 0 ? 'Event bearbeiten' : 'Neues Event'), 'events', [
    'actions' => '<a class="btn btn-ghost" href="events.php">← Zurück zu Events</a>',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="events-bearbeiten.php<?php echo $id > 0 ? '?id=' . $id : ''; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Titel *<input type="text" name="title" required maxlength="200" value="<?php echo e((string) $row['title']); ?>"></label>
  <label>Beschreibung<textarea name="description" rows="5"><?php echo e((string) $row['description']); ?></textarea></label>
  <label>Datum<input type="datetime-local" name="event_date" value="<?php echo e($dateValue); ?>"></label>
  <label>Ort<input type="text" name="location" maxlength="200" value="<?php echo e((string) $row['location']); ?>"></label>
  <label>Max. Teilnehmer (leer = unbegrenzt)
    <input type="number" name="max_participants" min="0" value="<?php echo $row['max_participants'] !== null && $row['max_participants'] !== '' ? (int) $row['max_participants'] : ''; ?>" placeholder="z. B. 20">
  </label>
  <label>Anmeldeschluss / Teilnahmeschluss (leer = keiner)
    <input type="datetime-local" name="registration_deadline" value="<?php echo e($deadlineValue); ?>">
  </label>
  <label class="check"><input type="checkbox" name="is_giveaway" value="1" <?php echo !empty($row['is_giveaway']) ? 'checked' : ''; ?>> Gewinnspiel (statt normalem Event — Teilnahme per Klick, Auslosung über die Event-Liste)</label>
  <label>Gewinn (nur bei Gewinnspiel)
    <input type="text" name="prize" maxlength="255" value="<?php echo e((string) ($row['prize'] ?? '')); ?>" placeholder="z. B. 50 € Steam-Guthaben">
  </label>
  <?php if (!empty($row['winner_member_id'])): ?>
    <p class="alert">🏆 Bereits ausgelost — Gewinner-ID <?php echo (int) $row['winner_member_id']; ?> (<?php echo e((string) ($row['giveaway_drawn_at'] ?? '')); ?>). Die Auslosung ist endgültig.</p>
  <?php endif; ?>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $row['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
  <a href="events.php">Zurück zur Liste</a>
</form>
</div>
<?php admin_page_end(); ?>
