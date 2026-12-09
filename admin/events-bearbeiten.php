<?php
// Event / Gewinnspiel anlegen / bearbeiten.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$row = ['title' => '', 'description' => '', 'event_date' => '', 'location' => '', 'type' => 'event', 'visible' => 1];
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
    $data = [
        ':title' => trim($_POST['title'] ?? ''),
        ':description' => trim($_POST['description'] ?? ''),
        ':event_date' => $eventDate,
        ':location' => trim($_POST['location'] ?? ''),
        ':type' => $type,
        ':visible' => isset($_POST['visible']) ? 1 : 0,
    ];
    if ($data[':title'] === '') {
        $msg = 'Titel ist Pflicht.';
    } elseif ($id > 0) {
        $data[':id'] = $id;
        $pdo->prepare('UPDATE {events} SET title=:title, description=:description, event_date=:event_date, location=:location, type=:type, visible=:visible WHERE id=:id')->execute($data);
        $msg = 'Event gespeichert.';
    } else {
        $pdo->prepare('INSERT INTO {events} (title, description, event_date, location, type, visible) VALUES (:title, :description, :event_date, :location, :type, :visible)')->execute($data);
        $id = (int) $pdo->lastInsertId();
        $msg = 'Event angelegt.';
    }
    $row = array_merge($row, ['title' => $data[':title'], 'description' => $data[':description'], 'event_date' => $data[':event_date'], 'location' => $data[':location'], 'type' => $data[':type'], 'visible' => $data[':visible']]);
}
$dateValue = $row['event_date'] !== '' && $row['event_date'] !== null ? date('Y-m-d\TH:i', strtotime((string) $row['event_date'])) : '';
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
  <label>Typ
    <select name="type">
      <option value="event" <?php echo $row['type'] === 'event' ? 'selected' : ''; ?>>Event</option>
      <option value="gewinnspiel" <?php echo $row['type'] === 'gewinnspiel' ? 'selected' : ''; ?>>Gewinnspiel</option>
    </select>
  </label>
  <label class="check"><input type="checkbox" name="visible" value="1" <?php echo $row['visible'] ? 'checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit">Speichern</button>
  <a href="events.php">Zurück zur Liste</a>
</form>
</div>
<?php admin_page_end(); ?>
