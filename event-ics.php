<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/events.php';
require_once __DIR__ . '/includes/groups.php';
requireMemberLogin('Bitte einloggen, um den Kalender-Export zu nutzen.');
$id=(int)($_GET['id']??0);$me=currentMember();$event=getEventById($id);
if($event===null||empty($event['visible'])){http_response_code(404);echo 'Event nicht gefunden.';exit;}
if(!empty($event['squad_id'])){$g=communityGroupById((int)$event['squad_id']);if($g===null||!groupCanSeeContent($g,groupMembership((int)$g['id'],(int)$me['id']),$me)){http_response_code(404);echo 'Event nicht gefunden.';exit;}}
$hours=24;try{$st=getPDO()->prepare('SELECT reminder_hours FROM {event_registrations} WHERE event_id=:e AND member_id=:m');$st->execute([':e'=>$id,':m'=>(int)$me['id']]);$v=$st->fetchColumn();if($v!==false)$hours=(int)$v;}catch(Throwable $ex){}
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="event-'.$id.'.ics"');
echo eventIcs($event,$hours);
