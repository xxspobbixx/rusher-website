<?php
// v6.7: Events & Gewinnspiele — Anmeldung (mit max. Teilnehmern und
// Anmeldeschluss), Gewinnspiel-Teilnahme (einmal pro Mitglied) und
// Auslosung durch den Admin. Gewinnspiele sind Events mit
// is_giveaway = 1 (Typ-Spalte bleibt aus Kompatibilität synchron).
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/notifications.php'; // notifyMember() für die Gewinner-Benachrichtigung

/** Ist das Event ein Gewinnspiel? (Flag oder alter Typ). */
function eventIsGiveaway(array $event): bool
{
    return !empty($event['is_giveaway']) || (string) ($event['type'] ?? '') === 'gewinnspiel';
}

/** Angemeldete Teilnehmer eines Events (nur Status 'registered'). */
function getEventRegistrations(int $eventId): array
{
    $stmt = getPDO()->prepare('SELECT r.*, m.username, m.display_name FROM {event_registrations} r JOIN {members} m ON m.id = r.member_id WHERE r.event_id = :e AND r.status = \'registered\' ORDER BY r.created_at ASC');
    $stmt->execute([':e' => $eventId]);
    return $stmt->fetchAll();
}

/** Anzahl angemeldeter Teilnehmer. */
function countEventRegistrations(int $eventId): int
{
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {event_registrations} WHERE event_id = :e AND status = \'registered\'');
    $stmt->execute([':e' => $eventId]);
    return (int) $stmt->fetchColumn();
}

/** Ist das Mitglied für dieses Event angemeldet? */
function isEventRegistered(int $eventId, int $memberId): bool
{
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {event_registrations} WHERE event_id = :e AND member_id = :m AND status = \'registered\'');
    $stmt->execute([':e' => $eventId, ':m' => $memberId]);
    return (int) $stmt->fetchColumn() > 0;
}

/** Ist die Anmeldung noch offen (kein Anmeldeschluss oder nicht vorbei)? */
function eventRegistrationOpen(array $event): bool
{
    $deadline = (string) ($event['registration_deadline'] ?? '');
    if ($deadline === '') {
        return true;
    }
    return strtotime($deadline) > time();
}

/** Ist das Event ausgebucht (max. Teilnehmer erreicht)? */
function eventIsFull(array $event): bool
{
    $max = (int) ($event['max_participants'] ?? 0);
    if ($max <= 0) {
        return false;
    }
    return countEventRegistrations((int) $event['id']) >= $max;
}

/** Gewinnspiel-Teilnahmen eines Events (Mitglied + Name, neueste zuerst). */
function getGiveawayEntries(int $eventId): array
{
    $stmt = getPDO()->prepare('SELECT g.*, m.username, m.display_name FROM {giveaway_entries} g LEFT JOIN {members} m ON m.id = g.member_id WHERE g.event_id = :e ORDER BY g.created_at ASC');
    $stmt->execute([':e' => $eventId]);
    return $stmt->fetchAll();
}

/** Anzahl Gewinnspiel-Teilnahmen (nur mit Mitglied). */
function countGiveawayEntries(int $eventId): int
{
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {giveaway_entries} WHERE event_id = :e AND member_id IS NOT NULL');
    $stmt->execute([':e' => $eventId]);
    return (int) $stmt->fetchColumn();
}

/** Nimmt das Mitglied schon am Gewinnspiel teil? */
function isGiveawayEntered(int $eventId, int $memberId): bool
{
    $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {giveaway_entries} WHERE event_id = :e AND member_id = :m');
    $stmt->execute([':e' => $eventId, ':m' => $memberId]);
    return (int) $stmt->fetchColumn() > 0;
}

/** Ist die Teilnahme am Gewinnspiel noch offen (Teilnahmeschluss)? */
function giveawayEntryOpen(array $event): bool
{
    return eventRegistrationOpen($event);
}

/** Darf jetzt ausgelost werden? Nur nach Teilnahmeschluss (oder nach
 * dem Event-Datum, wenn kein Schluss gesetzt ist) und nur einmal. */
function giveawayCanDraw(array $event): bool
{
    if (!eventIsGiveaway($event)) {
        return false;
    }
    if (!empty($event['giveaway_drawn_at']) || !empty($event['winner_member_id'])) {
        return false; // schon ausgelost — Gewinner ist fix
    }
    $deadline = (string) ($event['registration_deadline'] ?? '');
    if ($deadline !== '') {
        return strtotime($deadline) <= time();
    }
    return strtotime((string) $event['event_date']) < time();
}

/** Gewinner-Mitglied eines Gewinnspiels (oder null). */
function getGiveawayWinner(array $event): ?array
{
    $winnerId = (int) ($event['winner_member_id'] ?? 0);
    if ($winnerId <= 0) {
        return null;
    }
    $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $winnerId]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Gewinnspiel auslosen: einen zufälligen Teilnehmer (mit Mitglied)
 * wählen, als Gewinner speichern + per Glocke benachrichtigen
 * (Typ giveaway_win). Gibt den Gewinner zurück oder null (z. B. keine
 * Teilnehmer oder schon ausgelost).
 */
function drawGiveawayWinner(int $eventId): ?array
{
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM {events} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();
    if ($event === false || !giveawayCanDraw($event)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT member_id FROM {giveaway_entries} WHERE event_id = :e AND member_id IS NOT NULL ORDER BY RAND() LIMIT 1');
    $stmt->execute([':e' => $eventId]);
    $winnerId = (int) $stmt->fetchColumn();
    if ($winnerId <= 0) {
        return null;
    }
    $pdo->prepare('UPDATE {events} SET winner_member_id = :w, giveaway_drawn_at = NOW() WHERE id = :e AND giveaway_drawn_at IS NULL')
        ->execute([':w' => $winnerId, ':e' => $eventId]);
    $winner = getGiveawayWinner(array_merge($event, ['winner_member_id' => $winnerId]));
    if ($winner !== null) {
        notifyMember($winnerId, 'giveaway_win', null, $eventId, 'Glückwunsch! Du hast das Gewinnspiel „' . (string) $event['title'] . '" gewonnen.', 'events.php');
    }
    return $winner;
}

/** v10.0.0: .ics im Kern (kein Plugin noetig), inkl. VALARM. */
function eventIcs(array $event, int $reminderHours = 24): string {
    $ts = strtotime((string)($event['event_date'] ?? 'now')) ?: time();
    $esc = static fn(string $s): string => str_replace(['\\',',',';',"\r","\n"],['\\\\','\\,','\\;','','\\n'],$s);
    $lines=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Rusher-Website//Events//DE','BEGIN:VEVENT','UID:event-'.(int)$event['id'].'@rusher-website','DTSTAMP:'.gmdate('Ymd\THis\Z'),'DTSTART:'.gmdate('Ymd\THis\Z',$ts),'DTEND:'.gmdate('Ymd\THis\Z',$ts+7200),'SUMMARY:'.$esc((string)$event['title']),'DESCRIPTION:'.$esc((string)($event['description']??'')),'LOCATION:'.$esc((string)($event['location']??''))];
    if($reminderHours>0){$lines[]='BEGIN:VALARM';$lines[]='TRIGGER:-PT'.$reminderHours.'H';$lines[]='ACTION:DISPLAY';$lines[]='DESCRIPTION:'.$esc((string)$event['title']);$lines[]='END:VALARM';}
    $lines[]='END:VEVENT';$lines[]='END:VCALENDAR';return implode("\r\n",$lines)."\r\n";
}
/** v10.0.0: Erinnerungen nach persoenlicher Vorlaufzeit, einmalig. */
function eventReminderCheckCore(): void {
    try{$pdo=getPDO();$rows=$pdo->query("SELECT r.event_id,r.member_id,r.reminder_hours,e.title,e.event_date FROM {event_registrations} r JOIN {events} e ON e.id=r.event_id WHERE r.status='registered' AND r.reminder_hours>0 AND r.reminder_sent_at IS NULL AND e.event_date>NOW() AND e.event_date<=DATE_ADD(NOW(),INTERVAL r.reminder_hours HOUR) LIMIT 100")->fetchAll();
    foreach($rows as $r){notifyMember((int)$r['member_id'],'event_reminder',null,(int)$r['event_id'],'Erinnerung: „'.$r['title'].'“ startet am '.date('d.m.Y H:i',strtotime((string)$r['event_date'])).' Uhr.','events.php');
      $pdo->prepare('UPDATE {event_registrations} SET reminder_sent_at=NOW() WHERE event_id=:e AND member_id=:m')->execute([':e'=>(int)$r['event_id'],':m'=>(int)$r['member_id']]);}
    }catch(Throwable $ex){}
}
