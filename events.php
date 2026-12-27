<?php
// v6.7: Events-Seite — Events + Gewinnspiele.
// Events: Mitglied kann sich anmelden/abmelden (max. Teilnehmer +
// Anmeldeschluss beachten), Teilnehmerliste nur für Mitglieder.
// Gewinnspiele (is_giveaway): ein Klick = eine Teilnahme (einmal pro
// Mitglied), Teilnahme zurückziehbar, Gewinner wird nach der Auslosung
// angezeigt (+ Benachrichtigung an den Gewinner).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/events.php';
require_once __DIR__ . '/includes/seo.php'; // v7.4: Event-JSON-LD.
$eventsMember = currentMember();
$pageTitle = 'Events';
$pageDescription = 'Events und Gewinnspiele der rusher2510-Community: Termine, Anmeldung und Teilnahme — Gaming, Coding und Streaming live erleben.';
$active = 'events';
// v7.4: Event-JSON-LD für die kommenden Events (max. 3).
try {
    $seoJsonLd = seoEventsJsonLd(array_slice(getEvents(true), 0, 3));
} catch (Throwable $ex) {
    $seoJsonLd = '';
}
$msg = '';
$error = '';
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $eventId = (int) ($_POST['event_id'] ?? 0);
    $event = $eventId > 0 ? getEventById($eventId) : null;
    if ($eventsMember === null) {
        $error = 'Bitte einloggen, um dich anzumelden oder teilzunehmen.';
    } elseif ($event === null) {
        $error = 'Dieses Event existiert nicht.';
    } elseif (!memberCan($eventsMember, 'events_participate')) {
        $error = memberCanError($eventsMember, 'events_participate');
    } elseif ($action === 'anmelden' && !eventIsGiveaway($event)) {
        if (!eventRegistrationOpen($event)) {
            $error = 'Die Anmeldung für dieses Event ist geschlossen (Anmeldeschluss vorbei).';
        } elseif (eventIsFull($event) && !isEventRegistered($eventId, (int) $eventsMember['id'])) {
            // v7.3: Plugin Event-Warteliste — ausgebucht = Warteliste statt Fehler.
            if (function_exists('waitlistRegisterStatus') && waitlistRegisterStatus($eventId, (int) $eventsMember['id']) === 'waitlist') {
                $pdo->prepare("INSERT INTO {event_registrations} (event_id, member_id, status) VALUES (:e, :m, 'waitlist') ON DUPLICATE KEY UPDATE status = 'waitlist'")
                    ->execute([':e' => $eventId, ':m' => (int) $eventsMember['id']]);
                $pos = function_exists('waitlistPosition') ? waitlistPosition($eventId, (int) $eventsMember['id']) : 0;
                $msg = 'Das Event ist ausgebucht — du stehst auf der Warteliste' . ($pos > 0 ? ' (Position ' . $pos . ')' : '') . '. Bei einer Absage rückst du automatisch nach.';
            } else {
                $error = 'Dieses Event ist ausgebucht (max. ' . (int) $event['max_participants'] . ' Teilnehmer).';
            }
        } else {
            $reminderHours=in_array((int)($_POST['reminder_hours']??24),[0,1,3,24,72],true)?(int)($_POST['reminder_hours']??24):24;
            $pdo->prepare("INSERT INTO {event_registrations} (event_id, member_id, status, reminder_hours, reminder_sent_at) VALUES (:e, :m, 'registered', :rh, NULL) ON DUPLICATE KEY UPDATE status='registered',reminder_hours=VALUES(reminder_hours),reminder_sent_at=NULL")
                ->execute([':e'=>$eventId,':m'=>(int)$eventsMember['id'],':rh'=>$reminderHours]);
            $msg = 'Du bist für „' . $event['title'] . '" angemeldet.';
            require_once __DIR__ . '/includes/gamification.php'; v70CheckBadges((int) $eventsMember['id']); // v8.7.0 Event-Badges
        }
    } elseif ($action === 'erinnerung') {
        $rh=in_array((int)($_POST['reminder_hours']??24),[0,1,3,24,72],true)?(int)($_POST['reminder_hours']??24):24;
        $pdo->prepare('UPDATE {event_registrations} SET reminder_hours=:rh,reminder_sent_at=NULL WHERE event_id=:e AND member_id=:m')->execute([':rh'=>$rh,':e'=>$eventId,':m'=>(int)$eventsMember['id']]);
        $msg=$rh>0?'Erinnerung '.$rh.' Stunde(n) vor dem Event gespeichert.':'Event-Erinnerung ausgeschaltet.';
    } elseif ($action === 'abmelden' && !eventIsGiveaway($event)) {
        $pdo->prepare("UPDATE {event_registrations} SET status = 'cancelled' WHERE event_id = :e AND member_id = :m")
            ->execute([':e' => $eventId, ':m' => (int) $eventsMember['id']]);
        // v7.3: Plugin Event-Warteliste — nach Absage automatisch nachrücken.
        $promoted = function_exists('waitlistPromote') ? waitlistPromote($eventId) : 0;
        $msg = $promoted > 0
            ? 'Du bist für „' . $event['title'] . '" abgemeldet. Ein Mitglied von der Warteliste ist nachgerückt.'
            : 'Du bist für „' . $event['title'] . '" abgemeldet.';
    } elseif ($action === 'giveaway' && eventIsGiveaway($event)) {
        if (!giveawayEntryOpen($event)) {
            $error = 'Der Teilnahmeschluss für dieses Gewinnspiel ist vorbei.';
        } elseif (isGiveawayEntered($eventId, (int) $eventsMember['id'])) {
            $error = 'Du nimmst an diesem Gewinnspiel schon teil (einmal pro Mitglied).';
        } else {
            try {
                $pdo->prepare('INSERT INTO {giveaway_entries} (event_id, member_id, name, email) VALUES (:e, :m, :n, :em)')
                    ->execute([':e' => $eventId, ':m' => (int) $eventsMember['id'], ':n' => $eventsMember['display_name'], ':em' => $eventsMember['email']]);
                $msg = 'Du bist dabei! Viel Glück beim Gewinnspiel "' . $event['title'] . '".';
            } catch (Throwable $ex) {
                $error = 'Du nimmst an diesem Gewinnspiel schon teil oder es gab einen Fehler.';
            }
        }
    } elseif ($action === 'giveaway_zurueck' && eventIsGiveaway($event)) {
        $pdo->prepare('DELETE FROM {giveaway_entries} WHERE event_id = :e AND member_id = :m')
            ->execute([':e' => $eventId, ':m' => (int) $eventsMember['id']]);
        $msg = 'Deine Teilnahme am Gewinnspiel „' . $event['title'] . '" wurde zurückgezogen.';
    }
}
// v7.3: Plugin Events-Plus — Erinnerungen 1 Tag vor Events prüfen.
eventReminderCheckCore();
if (function_exists('eventsReminderCheck')) eventsReminderCheck();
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
          <?php $isGiveaway = eventIsGiveaway($ev); $winner = $isGiveaway ? getGiveawayWinner($ev) : null; ?>
          <article class="card">
            <p class="eyebrow"><?php echo $isGiveaway ? '🎁 Gewinnspiel' : '📅 Event'; ?> · <?php echo e(formatDate($ev['event_date'])); ?></p>
            <h3><?php echo e($ev['title']); ?></h3>
            <p><?php echo e($ev['description']); ?></p>
            <?php if ($ev['location'] !== ''): ?><p class="muted small">Ort: <?php echo e($ev['location']); ?></p><?php endif; ?>
            <?php if ($eventsMember !== null): ?><p><a class="btn btn-small btn-ghost" href="event-ics.php?id=<?php echo (int) $ev['id']; ?>">📅 In den Kalender (.ics)</a></p><?php endif; ?>
            <?php if ($isGiveaway && trim((string) ($ev['prize'] ?? '')) !== ''): ?><p><strong>Gewinn:</strong> <?php echo e((string) $ev['prize']); ?></p><?php endif; ?>
            <?php if (!empty($ev['registration_deadline'])): ?><p class="muted small"><?php echo $isGiveaway ? 'Teilnahmeschluss' : 'Anmeldeschluss'; ?>: <?php echo e(date('d.m.Y H:i', strtotime((string) $ev['registration_deadline']))); ?> Uhr</p><?php endif; ?>
            <?php if ($isGiveaway): ?>
              <?php $entries = countGiveawayEntries((int) $ev['id']); ?>
              <p class="muted small"><span class="event-count"><?php echo $entries; ?></span> <?php echo $entries === 1 ? 'Teilnahme' : 'Teilnahmen'; ?></p>
              <?php if ($winner !== null): ?>
                <p class="giveaway-winner">🏆 <strong>Gewinner: <?php echo e((string) ($winner['display_name'] ?? $winner['username'])); ?></strong><br><span class="muted small">Ausgelost am <?php echo e(date('d.m.Y H:i', strtotime((string) $ev['giveaway_drawn_at']))); ?> Uhr</span></p>
              <?php elseif ($eventsMember !== null): ?>
                <?php if (isGiveawayEntered((int) $ev['id'], (int) $eventsMember['id'])): ?>
                  <p class="muted small">Du nimmst teil. 🍀</p>
                  <form method="post" action="events.php" class="form-block">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="giveaway_zurueck">
                    <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                    <button class="btn btn-small btn-ghost" type="submit">Teilnahme zurückziehen</button>
                  </form>
                <?php elseif (giveawayEntryOpen($ev)): ?>
                  <form method="post" action="events.php" class="form-block">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="giveaway">
                    <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                    <p class="muted small">Du nimmst als <strong><?php echo e($eventsMember['display_name']); ?></strong> teil (E-Mail aus deinem Account).</p>
                    <button class="btn btn-small" type="submit">Teilnehmen</button>
                  </form>
                <?php else: ?>
                  <p class="muted small">Der Teilnahmeschluss ist vorbei.</p>
                <?php endif; ?>
              <?php else: ?>
                <p class="muted small">Gewinnspiel-Teilnahme nur für Mitglieder — <a href="login.php">einloggen</a> oder <a href="registrieren.php">registrieren</a>.</p>
              <?php endif; ?>
            <?php else: ?>
              <?php $regCount = countEventRegistrations((int) $ev['id']); $max = (int) ($ev['max_participants'] ?? 0); ?>
              <p class="muted small"><span class="event-count"><?php echo $regCount; ?></span><?php echo $max > 0 ? ' / ' . $max : ''; ?> Teilnehmer<?php echo $max > 0 && $regCount >= $max ? ' — <strong>ausgebucht</strong>' : ''; ?></p>
              <?php if ($eventsMember !== null): ?>
                <?php if (isEventRegistered((int) $ev['id'], (int) $eventsMember['id'])): ?>
                  <p class="muted small">Du bist angemeldet. ✓</p>
                  <form method="post" action="events.php" class="form-block"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="erinnerung"><input type="hidden" name="event_id" value="<?php echo (int)$ev['id']; ?>"><label>Erinnerung<select name="reminder_hours"><option value="24">1 Tag vorher</option><option value="3">3 Stunden vorher</option><option value="1">1 Stunde vorher</option><option value="72">3 Tage vorher</option><option value="0">Keine</option></select></label><button class="btn btn-small btn-ghost">Erinnerung speichern</button></form>
                  <form method="post" action="events.php" class="form-block">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="abmelden">
                    <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                    <button class="btn btn-small btn-ghost" type="submit">Abmelden</button>
                  </form>
                <?php elseif (!eventRegistrationOpen($ev)): ?>
                  <p class="muted small">Die Anmeldung ist geschlossen (Anmeldeschluss vorbei).</p>
                <?php elseif (function_exists('isEventWaitlisted') && isEventWaitlisted((int) $ev['id'], (int) $eventsMember['id'])): ?>
                  <p class="muted small">Du stehst auf der Warteliste<?php $wp = function_exists('waitlistPosition') ? waitlistPosition((int) $ev['id'], (int) $eventsMember['id']) : 0; echo $wp > 0 ? ' (Position ' . $wp . ')' : ''; ?>. Bei einer Absage rückst du automatisch nach.</p>
                  <form method="post" action="events.php" class="form-block">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="abmelden">
                    <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                    <button class="btn btn-small btn-ghost" type="submit">Von Warteliste abmelden</button>
                  </form>
                <?php elseif (eventIsFull($ev)): ?>
                  <?php if (isPluginActive('event-warteliste')): ?>
                    <p class="muted small">Ausgebucht — du kannst dich auf die Warteliste setzen.</p>
                    <form method="post" action="events.php" class="form-block">
                      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                      <input type="hidden" name="action" value="anmelden">
                      <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                      <button class="btn btn-small" type="submit">Auf Warteliste setzen</button>
                    </form>
                  <?php else: ?>
                    <p class="muted small">Ausgebucht — Anmeldung nicht mehr möglich.</p>
                  <?php endif; ?>
                <?php else: ?>
                  <form method="post" action="events.php" class="form-block">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="anmelden">
                    <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                    <label>Erinnerung<select name="reminder_hours"><option value="24">1 Tag vorher</option><option value="3">3 Stunden vorher</option><option value="1">1 Stunde vorher</option><option value="72">3 Tage vorher</option><option value="0">Keine</option></select></label><button class="btn btn-small" type="submit">Anmelden</button>
                  </form>
                <?php endif; ?>
                <?php $regs = getEventRegistrations((int) $ev['id']); ?>
                <?php if ($regs !== []): ?>
                  <details>
                    <summary class="muted small">Teilnehmerliste (<?php echo count($regs); ?>) — nur für Mitglieder sichtbar</summary>
                    <ul class="participant-list">
                      <?php foreach ($regs as $r): ?><li><?php echo e((string) ($r['display_name'] ?? $r['username'])); ?></li><?php endforeach; ?>
                    </ul>
                  </details>
                <?php endif; ?>
              <?php else: ?>
                <p class="muted small">Anmeldung nur für Mitglieder — <a href="login.php">einloggen</a> oder <a href="registrieren.php">registrieren</a>.</p>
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
          <li><strong><?php echo e($ev['title']); ?></strong> <span class="muted small"><?php echo e(formatDate($ev['event_date'])); ?></span><?php if (eventIsGiveaway($ev)): ?><?php $w = getGiveawayWinner($ev); ?><?php if ($w !== null): ?> <span class="muted small">— Gewinner: <?php echo e((string) ($w['display_name'] ?? $w['username'])); ?></span><?php endif; ?><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
