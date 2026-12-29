<?php
// v6.3: Benachrichtigungen — nur intern auf der Seite, KEINE E-Mails,
// kein Echtzeit-Push (Zähler per JS-Polling alle 60 s, notifications.php).
// Erzeugt bei: Freundschaftsanfrage/-annahme, Wall-Like/-Repost/-Kommentar,
// Kommentar-Like, AMA-Antwort, Feedback-Statusänderung.
// Typen: friend_request, friend_accepted, wall_like, wall_repost,
// wall_comment, comment_like, profile_answer, feedback_status,
// private_message, forum_reply, giveaway_win.
declare(strict_types=1);
require_once __DIR__.'/profile_settings.php';

function notificationDispatchColumnsExist(): bool {
    static $exists=null; if($exists!==null)return $exists;
    try{$st=getPDO()->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name LIKE '%notifications' AND column_name IN ('bell_visible','email_wanted','push_wanted','email_dispatched_at','push_dispatched_at')");$st->execute();$exists=(int)$st->fetchColumn()>=5;}catch(Throwable $e){$exists=false;}
    return $exists;
}
function notificationBellSql(string $alias=''): string {return notificationDispatchColumnsExist()?' AND '.($alias!==''?$alias.'.':'').'bell_visible = 1':'';}

/** Benachrichtigung anlegen (nicht an sich selbst, nicht an Gesperrte). */
function notifyMember(int $recipientId, string $type, ?int $actorId, ?int $relatedId, string $message, string $link, bool $allowSelf = false): void
{
    if ($recipientId <= 0 || ($actorId === $recipientId && !$allowSelf)) return;
    if (!array_key_exists($type,notifyTypes101())) $type='system';
    $message=mb_substr($message,0,255);
    try {
        $pdo=getPDO();
        $stmt=$pdo->prepare("SELECT status FROM {members} WHERE id = :id LIMIT 1");$stmt->execute([':id'=>$recipientId]);$row=$stmt->fetch();
        if($row===false||($row['status']??'')!=='active')return;
        if($actorId && isMutedBy($recipientId,$actorId))return;
        // Producer dedupe: event reminders (core + old plugin) once/day,
        // forum replies (author + subscriber paths) once/5 minutes.
        if($relatedId!==null && in_array($type,['event_reminder','forum_reply'],true)){
            $window=$type==='event_reminder'?'1 DAY':'5 MINUTE';
            $chk=$pdo->prepare("SELECT COUNT(*) FROM {notifications} WHERE member_id=:m AND type=:t AND related_id=:r AND created_at>=DATE_SUB(NOW(),INTERVAL $window)");
            $chk->execute([':m'=>$recipientId,':t'=>$type,':r'=>$relatedId]);if((int)$chk->fetchColumn()>0)return;
        }
        $prefs=notifyPrefGet($recipientId,$type);$bell=!empty($prefs['bell']);$email=!empty($prefs['email']);$push=!empty($prefs['push']);
        if(!$bell&&!$email&&!$push)return;
        $dispatch=notificationDispatchColumnsExist();
        if($dispatch){
            $pdo->prepare('INSERT INTO {notifications} (member_id,type,actor_member_id,related_id,message,link,bell_visible,email_wanted,push_wanted) VALUES (:m,:t,:a,:r,:msg,:l,:b,:ew,:pw)')
              ->execute([':m'=>$recipientId,':t'=>$type,':a'=>$actorId,':r'=>$relatedId,':msg'=>$message,':l'=>$link,':b'=>$bell?1:0,':ew'=>$email?1:0,':pw'=>$push?1:0]);
        }else{
            if(!$bell)return; // legacy DB: bell row only, plugins scan it
            $pdo->prepare('INSERT INTO {notifications} (member_id,type,actor_member_id,related_id,message,link) VALUES (:m,:t,:a,:r,:msg,:l)')
              ->execute([':m'=>$recipientId,':t'=>$type,':a'=>$actorId,':r'=>$relatedId,':msg'=>$message,':l'=>$link]);
        }
        $notificationId=(int)$pdo->lastInsertId();
        // Active email/PWA plugins own their channel and scan this row;
        // core sends only when inactive. Claim atomically before sending so
        // a later plugin scan respecting *_dispatched_at cannot duplicate.
        $emailPluginActive=function_exists('isPluginActive')&&isPluginActive('email-benachrichtigungen');
        $pushPluginActive=function_exists('isPluginActive')&&isPluginActive('pwa-app');
        if($email&&!$emailPluginActive){
            $claimed=true;
            if($dispatch){$cl=$pdo->prepare('UPDATE {notifications} SET email_dispatched_at=NOW() WHERE id=:id AND email_dispatched_at IS NULL');$cl->execute([':id'=>$notificationId]);$claimed=$cl->rowCount()===1;}
            if($claimed){try{require_once __DIR__.'/email_confirmation.php';$em=$pdo->prepare('SELECT email FROM {members} WHERE id=:id');$em->execute([':id'=>$recipientId]);$addr=(string)$em->fetchColumn();$abs=$link;if($abs!==''&&!preg_match('#^https?://#i',$abs)){$base=function_exists('emailConfirmationBaseUrl')?emailConfirmationBaseUrl():rtrim((string)setting('site_url','https://forum.rusher2510.de'),'/');$abs=$base.'/'.ltrim($abs,'/');}if($addr===''||!sendSystemMail($addr,'Neue Benachrichtigung: '.(notifyTypes101()[$type]??$type),$message."\n\n".$abs)){if($dispatch)$pdo->prepare('UPDATE {notifications} SET email_dispatched_at=NULL WHERE id=:id')->execute([':id'=>$notificationId]);}}catch(Throwable $e){if($dispatch){try{$pdo->prepare('UPDATE {notifications} SET email_dispatched_at=NULL WHERE id=:id')->execute([':id'=>$notificationId]);}catch(Throwable $e2){}}}}
        }
        if($push&&!$pushPluginActive&&function_exists('sendPushToMember')){
            $claimed=true;
            if($dispatch){$cl=$pdo->prepare('UPDATE {notifications} SET push_dispatched_at=NOW() WHERE id=:id AND push_dispatched_at IS NULL');$cl->execute([':id'=>$notificationId]);$claimed=$cl->rowCount()===1;}
            if($claimed){try{sendPushToMember($recipientId,'Benachrichtigung',$message,$link);}catch(Throwable $e){if($dispatch){try{$pdo->prepare('UPDATE {notifications} SET push_dispatched_at=NULL WHERE id=:id')->execute([':id'=>$notificationId]);}catch(Throwable $e2){}}}}
        }
    } catch (Throwable $ex) {}
}


/**
 * v9.2.0: Benachrichtigungen zu archivierten Forum-Themen sehen nur
 * Admins/Moderatoren (Archiv-Sichtbarkeit) — Liste und Zähler.
 * $alias = Tabellen-Alias von notifications ('n' oder '').
 */
function notificationArchiveSql(int $memberId, string $alias = 'n'): string
{
    try {
        if (function_exists('memberCan')) {
            $stmt = getPDO()->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $memberId]);
            $member = $stmt->fetch();
            if ($member !== false && memberCan($member, 'forum_moderate')) {
                return '';
            }
        }
    } catch (Throwable $ex) {
    }
    $a = $alias !== '' ? $alias . '.' : '';
    return " AND NOT (" . $a . "type IN ('forum_reply','forum_mention','forum_group_mention') AND EXISTS(SELECT 1 FROM {forum_topics} ft WHERE ft.id = " . $a . "related_id AND ft.is_archived = 1))";
}

/** Anzahl ungelesener Benachrichtigungen. */
function unreadNotificationCount(int $memberId): int
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM {notifications} WHERE member_id = :m AND is_read = 0' . notificationBellSql('') . notificationArchiveSql($memberId, ''));
        $stmt->execute([':m' => $memberId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}

/** Neueste Benachrichtigungen (mit Akteur-Name, falls vorhanden). */
function getNotifications(int $memberId, int $limit = 20, int $offset = 0): array
{
    $limit = max(1, min(50, $limit));
    $offset = max(0, $offset);
    try {
        $stmt = getPDO()->prepare('SELECT n.*, a.username AS actor_username, a.display_name AS actor_display_name FROM {notifications} n LEFT JOIN {members} a ON a.id = n.actor_member_id WHERE n.member_id = :m' . notificationBellSql('n') . notificationArchiveSql($memberId, 'n') . ' ORDER BY n.created_at DESC, n.id DESC LIMIT :lim OFFSET :off');
        $stmt->bindValue(':m', $memberId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return array_values(array_filter($stmt->fetchAll(),fn($n)=>empty($n['actor_member_id'])||((int)$n['actor_member_id']===$memberId)||(!isBlockedBetween($memberId,(int)$n['actor_member_id'])&&!isMutedBy($memberId,(int)$n['actor_member_id']))));
    } catch (Throwable $ex) {
        return [];
    }
}

/** Alle Benachrichtigungen eines Mitglieds als gelesen markieren. */
function markNotificationsRead(int $memberId): void
{
    try {
        getPDO()->prepare('UPDATE {notifications} SET is_read = 1 WHERE member_id = :m AND is_read = 0' . notificationBellSql('') . '')->execute([':m' => $memberId]);
    } catch (Throwable $ex) {
    }
}

/** Eine Benachrichtigung löschen (nur eigene). */
function deleteNotification(int $id, int $memberId): void
{
    try {
        getPDO()->prepare('DELETE FROM {notifications} WHERE id = :id AND member_id = :m')->execute([':id' => $id, ':m' => $memberId]);
    } catch (Throwable $ex) {
    }
}

/* ---- v10.3.0: Gruppierte Benachrichtigungen ----
   Gleiche Benachrichtigungen (gleicher Typ + gleiches Ziel) werden in
   Glocke und Liste zu einer Gruppe zusammengefasst, z. B. „Anna, Ben
   und 3 weitere haben deinen Wall-Beitrag gelikt.“ Ziel = related_id,
   sonst der Link. Freundschaftsanfragen gruppieren über den Link
   (alle Anfragen zusammen), private Nachrichten je Absender. */
function notificationGroupKey(array $n): string
{
    $type = (string) ($n['type'] ?? 'system');
    $related = (int) ($n['related_id'] ?? 0);
    if ($related > 0 && $type !== 'friend_request') return $type . ':' . $related;
    return $type . ':link:' . (string) ($n['link'] ?? '');
}

function notificationGroupSummary(array $group): string
{
    $actors = $group['actors'];
    $count = (int) $group['count'];
    if ($count <= 1 || $actors === []) return (string) $group['message'];
    // Bis 3 Akteure alle nennen, sonst 2 + Rest.
    $shown = array_slice($actors, 0, count($actors) <= 3 && $count <= 3 ? 3 : 2);
    $rest = count($actors) - count($shown);
    // Weitere Benachrichtigungen ohne (neuen) Akteur zählen mit.
    $rest += max(0, $count - count($actors));
    if (count($shown) > 1 && $rest === 0) {
        $last = array_pop($shown);
        $names = implode(', ', $shown) . (currentLang() === 'en' ? ' and ' : ' und ') . $last;
    } else {
        $names = implode(', ', $shown);
    }
    if ($rest === 1) $names = t('notif.and_one_other', ['names' => $names]);
    elseif ($rest > 1) $names = t('notif.and_others', ['names' => $names, 'n' => $rest]);
    $key = 'notif.group.' . (string) $group['type'];
    if (isset(i18nDict()[$key])) return t($key, ['actors' => $names, 'n' => $count]);
    return t('notif.group.generic', ['actors' => $names, 'n' => $count]);
}

/** Gruppierte Benachrichtigungen (neueste Gruppe zuerst). */
function getGroupedNotifications(int $memberId, int $limitGroups = 20): array
{
    $rows = getNotifications($memberId, 50);
    // Für viele Gruppen weiter zurück laden.
    if (count($rows) >= 50) {
        $rows = array_merge($rows, getNotifications($memberId, 50, 50), getNotifications($memberId, 50, 100));
    }
    $groups = [];
    foreach ($rows as $n) {
        $key = notificationGroupKey($n);
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'key' => $key, 'type' => (string) $n['type'], 'related_id' => (int) ($n['related_id'] ?? 0),
                'message' => (string) $n['message'], 'link' => (string) $n['link'],
                'created_at' => (string) $n['created_at'], 'count' => 0, 'unread' => 0,
                'actors' => [], 'ids' => [], 'is_read' => 1,
            ];
        }
        $groups[$key]['count']++;
        $groups[$key]['ids'][] = (int) $n['id'];
        if ((int) $n['is_read'] === 0) { $groups[$key]['unread']++; $groups[$key]['is_read'] = 0; }
        $actorName = trim((string) ($n['actor_display_name'] ?? ''));
        if ($actorName !== '' && !in_array($actorName, $groups[$key]['actors'], true)) {
            $groups[$key]['actors'][] = $actorName;
        }
    }
    $out = array_values($groups);
    foreach ($out as &$g) $g['summary'] = notificationGroupSummary($g);
    unset($g);
    return array_slice($out, 0, max(1, $limitGroups));
}

/** Ungelesene Gruppen (für die Glocke) statt einzelner Zeilen. */
function unreadNotificationGroupCount(int $memberId): int
{
    $n = 0;
    foreach (getGroupedNotifications($memberId, 100) as $g) {
        if ($g['unread'] > 0) $n++;
    }
    return $n;
}

/** Eine Gruppe als gelesen markieren / löschen (nur eigene IDs). */
function markNotificationGroupRead(int $memberId, array $ids): void
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if ($ids === []) return;
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = getPDO()->prepare("UPDATE {notifications} SET is_read = 1 WHERE member_id = ? AND id IN ($in)");
        $st->execute(array_merge([$memberId], $ids));
    } catch (Throwable $ex) {}
}
function deleteNotificationGroup(int $memberId, array $ids): void
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if ($ids === []) return;
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = getPDO()->prepare("DELETE FROM {notifications} WHERE member_id = ? AND id IN ($in)");
        $st->execute(array_merge([$memberId], $ids));
    } catch (Throwable $ex) {}
}
