<?php
// Events-Seite: Events + Gewinnspiele, Anmeldung zum Gewinnspiel per Formular.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$eventsMember = currentMember();
$pageTitle = 'Events';
$active = 'events';
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'giveaway') {
    csrf_check();
    // v4: Gewinnspiel-Teilnahme nur für eingeloggte Mitglieder — Name und
    // E-Mail kommen aus dem Account (E-Mail wird nie angezeigt/eingegeben).
    if ($eventsMember === null) {
        $error = 'Bitte einloggen, um am Gewinnspiel teilzunehmen.';
        $event = null;
    } else {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $name = $eventsMember['display_name'];
        $email = $eventsMember['email'];
        $event = $eventId > 0 ? getEventById($eventId) : null;
    }
    if (!isset($event)) {
        // (Login-Fehler oben)
    } elseif ($event === null || $event['type'] !== 'gewinnspiel') {
        $error = 'Dieses Gewinnspiel existiert nicht.';
    } else {
        try {
            $stmt = getPDO()->prepare('INSERT INTO {giveaway_entries} (event_id, name, email) VALUES (:eid, :name, :email)');
            $stmt->execute([':eid' => $eventId, ':name' => $name, ':email' => $email]);
            $msg = 'Du bist dabei! Viel Glück beim Gewinnspiel "' . $event['title'] . '".';
        } catch (Throwable $ex) {
            $error = 'Diese E-Mail nimmt bereits teil oder es gab einen Fehler.';
        }
    }
}
$events = getEvents(true);
$pastEvents = getEvents(false);
$pastEvents = array_values(array_filter($pastEvents, static fn(array $ev): bool => strtotime((string) $ev['event_date']) < strtotime('today')));
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Events &amp; Gewinnspiele</p>
    <h1>Was als Nächstes ansteht.</h1>
    <p class="muted">Streams, Community-Events und Gewinnspiele — alle Termine im Überblick.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($events === []): ?>
      <p class="muted">Aktuell stehen keine Events an.</p>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($events as $ev): ?>
          <article class="card">
            <p class="eyebrow"><?php echo $ev['type'] === 'gewinnspiel' ? '🎁 Gewinnspiel' : '📅 Event'; ?> · <?php echo e(formatDate($ev['event_date'])); ?></p>
            <h3><?php echo e($ev['title']); ?></h3>
            <p><?php echo e($ev['description']); ?></p>
            <?php if ($ev['location'] !== ''): ?><p class="muted small">Ort: <?php echo e($ev['location']); ?></p><?php endif; ?>
            <?php if ($ev['type'] === 'gewinnspiel'): ?>
              <?php if ($eventsMember !== null): ?>
              <form method="post" action="events.php" class="form-block">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="giveaway">
                <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                <p class="muted small">Du nimmst als <strong><?php echo e($eventsMember['display_name']); ?></strong> teil (E-Mail aus deinem Account).</p>
                <button class="btn btn-small" type="submit">Teilnehmen</button>
              </form>
              <?php else: ?>
              <p class="muted small">Gewinnspiel-Teilnahme nur für Mitglieder — <a href="login.php">einloggen</a> oder <a href="registrieren.php">registrieren</a>.</p>
              <?php endif; ?>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($pastEvents !== []): ?>
      <h2>Vergangene Events</h2>
      <ul class="news-list">
        <?php foreach ($pastEvents as $ev): ?>
          <li><strong><?php echo e($ev['title']); ?></strong> <span class="muted small"><?php echo e(formatDate($ev['event_date'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
