<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/link_security.php';
require_once __DIR__ . '/includes/groups.php';
requireMemberLogin('Bitte einloggen, um Gruppen zu sehen.');
$me=currentMember(); if($me===null){header('Location: login.php');exit;}
$pdo=getPDO(); $gid=(int)($_GET['id']??$_POST['gruppe_id']??0); $group=communityGroupById($gid);
if(!$group){http_response_code(404);$pageTitle='Gruppe nicht gefunden';$active='members';include __DIR__.'/includes/header.php';echo '<section class="section"><div class="container narrow"><h1>Gruppe nicht gefunden</h1><p><a href="gruppen.php">Alle Gruppen</a></p></div></section>';include __DIR__.'/includes/footer.php';exit;}
$membership=groupMembership($gid,(int)$me['id']); $isMember=groupIsMember($membership); $myRole=$isMember?(string)$membership['role']:'';
$isOwner=groupIsOwner($group,$membership,(int)$me['id']); $canMod=groupCanModerate($membership,$me); $canAdmin=groupCanAdmin($membership,$me);
if(!groupCanView($group,$membership,$me)){http_response_code(404);$pageTitle='Gruppe nicht gefunden';$active='members';include __DIR__.'/includes/header.php';echo '<section class="section"><div class="container narrow"><h1>Gruppe nicht gefunden</h1><p class="muted">Diese Gruppe ist versteckt oder nur für Mitglieder sichtbar.</p><p><a href="gruppen.php">Alle Gruppen</a></p></div></section>';include __DIR__.'/includes/footer.php';exit;}
$canContent=groupCanSeeContent($group,$membership,$me);
$msg='';$error='';$tab=in_array($_GET['tab']??'', ['wall','mitglieder','events','fotos','dateien','chat','moderation','einstellungen'], true)?$_GET['tab']:'wall';
if(!$canContent && !in_array($tab,['wall','mitglieder'],true)) $tab='wall';
$refresh=function()use(&$group,&$membership,&$isMember,&$myRole,&$isOwner,&$canMod,&$canAdmin,&$canContent,$gid,$me){$group=communityGroupById($gid);$membership=groupMembership($gid,(int)$me['id']);$isMember=groupIsMember($membership);$myRole=$isMember?(string)$membership['role']:'';$isOwner=groupIsOwner($group,$membership,(int)$me['id']);$canMod=groupCanModerate($membership,$me);$canAdmin=groupCanAdmin($membership,$me);$canContent=groupCanSeeContent($group,$membership,$me);};

if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$action=(string)($_POST['action']??'');
 $targetId=(int)($_POST['member_id']??0);$postId=(int)($_POST['post_id']??0);
 if($action==='beitreten'){
   if($isMember)$error='Du bist schon Mitglied.';
   elseif(!memberCan($me,'squad_join'))$error=memberCanError($me,'squad_join');
   elseif(($membership['status']??'')==='banned')$error='Du bist in dieser Gruppe gesperrt.';
   elseif((int)$group['max_members']>0 && (int)$group['member_count']>=(int)$group['max_members'])$error='Diese Gruppe ist voll.';
   elseif($group['join_mode']==='open'){
     $pdo->prepare("INSERT INTO {squad_memberships} (squad_id,member_id,role,status) VALUES (:g,:m,'member','active') ON DUPLICATE KEY UPDATE status='active',role='member'")->execute([':g'=>$gid,':m'=>(int)$me['id']]);
     $msg='Willkommen in der Gruppe!';groupSyncChatMembers($gid);if(function_exists('v70CheckBadges'))v70CheckBadges((int)$me['id']);
   } elseif($group['join_mode']==='request'){
     $pdo->prepare("INSERT INTO {squad_join_requests} (squad_id,member_id,message,status) VALUES (:g,:m,:msg,'pending') ON DUPLICATE KEY UPDATE message=VALUES(message),status='pending',decided_by=NULL,decided_at=NULL")->execute([':g'=>$gid,':m'=>(int)$me['id'],':msg'=>mb_substr(trim((string)($_POST['nachricht']??'')),0,500)]);
     groupNotifyTeam($gid,'group_request',(int)$me['id'],$me['display_name'].' möchte der Gruppe '.$group['name'].' beitreten.');
     $msg='Beitrittsanfrage gesendet.';
   } else $error='Diese Gruppe ist nur auf Einladung zugänglich.';
 } elseif($action==='einladung_annehmen'){
   $st=$pdo->prepare("SELECT id FROM {squad_invites} WHERE squad_id=:g AND member_id=:m AND status='pending'");$st->execute([':g'=>$gid,':m'=>(int)$me['id']]);
   if($st->fetch()){$pdo->prepare("INSERT INTO {squad_memberships} (squad_id,member_id,role,status) VALUES (:g,:m,'member','active') ON DUPLICATE KEY UPDATE status='active'")->execute([':g'=>$gid,':m'=>(int)$me['id']]);$pdo->prepare("UPDATE {squad_invites} SET status='accepted' WHERE squad_id=:g AND member_id=:m")->execute([':g'=>$gid,':m'=>(int)$me['id']]);groupSyncChatMembers($gid);$msg='Einladung angenommen.';}else $error='Keine offene Einladung.';
 } elseif($action==='verlassen'){
   if(!$isMember)$error='Du bist kein Mitglied.';elseif($isOwner)$error='Als Besitzer musst du zuerst den Besitz übertragen oder die Gruppe löschen.';
   else{$pdo->prepare('DELETE FROM {squad_memberships} WHERE squad_id=:g AND member_id=:m')->execute([':g'=>$gid,':m'=>(int)$me['id']]);groupSyncChatMembers($gid);$msg='Du hast die Gruppe verlassen.';}
 } elseif($action==='posten' || $action==='beitrag_bearbeiten'){
   if(!$isMember)$error='Nur Gruppenmitglieder können posten.';
   else{
     $content=trim((string)($_POST['beitrag']??''));$video=trim((string)($_POST['video_url']??''));$link=trim((string)($_POST['link_url']??''));
     $pollQ=trim((string)($_POST['umfrage_frage']??''));$pollOpts=array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',(string)($_POST['umfrage_optionen']??'')))));
     if(mb_strlen($content)>2000)$error='Beitrag max. 2000 Zeichen.';
     elseif($video!==''&&!isValidWallVideoUrl($video))$error='Video-Link wird nicht unterstützt (YouTube, Twitch, Vimeo, Kick).';
     elseif($link!==''&&!preg_match('#^https?://#i',$link))$error='Link muss mit http:// oder https:// beginnen.';
     elseif($pollQ!==''&&(count($pollOpts)<2||count($pollOpts)>8))$error='Umfrage braucht 2–8 Antworten (eine pro Zeile).';
     else{
       foreach([$content,$video,$link] as $txt){if($txt!==''){ $chk=linkCheckText($txt,(int)$me['id'],'wall'); if(!$chk['ok']){$error='Link nicht erlaubt: '.$chk['domain'];break;}}}
       $img=groupUploadImage($_FILES['bild']??[],(int)$me['id'],'post');$file=groupUploadFile($_FILES['datei']??[],(int)$me['id']);
       if(!$img['ok'])$error=$img['error'];elseif(!$file['ok'])$error=$file['error'];
       elseif($content===''&&$img['path']===''&&$video===''&&$link===''&&$file['path']===''&&$pollQ==='')$error='Bitte Text, Bild, Video, Link, Datei oder Umfrage angeben.';
       elseif($action==='posten'){
         $status=(!empty($group['post_approval'])&&!$canMod)?'pending':'visible';
         $pdo->prepare('INSERT INTO {squad_posts} (squad_id,member_id,content,image_path,video_url,link_url,file_path,file_name,poll_question,poll_options,status) VALUES (:g,:m,:c,:i,:v,:l,:f,:fn,:pq,:po,:s)')
           ->execute([':g'=>$gid,':m'=>(int)$me['id'],':c'=>$content,':i'=>$img['path'],':v'=>$video,':l'=>$link,':f'=>$file['path'],':fn'=>$file['name'],':pq'=>$pollQ,':po'=>$pollQ!==''?json_encode($pollOpts,JSON_UNESCAPED_UNICODE):null,':s'=>$status]);
         $msg=$status==='pending'?'Beitrag eingereicht und wartet auf Freigabe.':'Beitrag gepostet.';
         if($status==='visible')groupNotifyMembers($gid,'group_post',(int)$me['id'],$me['display_name'].' hat in '.$group['name'].' gepostet.');
         else groupNotifyTeam($gid,'group_post',(int)$me['id'],'Neuer Beitrag wartet in '.$group['name'].' auf Freigabe.');
       } else {
         $st=$pdo->prepare('SELECT * FROM {squad_posts} WHERE id=:p AND squad_id=:g');$st->execute([':p'=>$postId,':g'=>$gid]);$old=$st->fetch();
         if(!$old||((int)$old['member_id']!==(int)$me['id']&&!$canMod))$error='Beitrag darfst du nicht bearbeiten.';
         else{$pdo->prepare('UPDATE {squad_posts} SET content=:c,video_url=:v,link_url=:l,image_path=IF(:i=\'\',image_path,:i),file_path=IF(:f=\'\',file_path,:f),file_name=IF(:fn=\'\',file_name,:fn),poll_question=:pq,poll_options=:po,edited_at=NOW() WHERE id=:p')
           ->execute([':c'=>$content,':v'=>$video,':l'=>$link,':i'=>$img['path'],':f'=>$file['path'],':fn'=>$file['name'],':pq'=>$pollQ,':po'=>$pollQ!==''?json_encode($pollOpts,JSON_UNESCAPED_UNICODE):null,':p'=>$postId]);$msg='Beitrag bearbeitet.';}
       }
     }
   }
 } elseif(in_array($action,['beitrag_loeschen','beitrag_anpinnen','beitrag_freigeben','beitrag_ablehnen'],true)){
   $st=$pdo->prepare('SELECT * FROM {squad_posts} WHERE id=:p AND squad_id=:g');$st->execute([':p'=>$postId,':g'=>$gid]);$post=$st->fetch();
   if(!$post)$error='Beitrag nicht gefunden.';
   elseif($action==='beitrag_loeschen'&&((int)$post['member_id']===(int)$me['id']||$canMod)){
     $pdo->prepare('DELETE FROM {squad_post_comments} WHERE post_id=:p')->execute([':p'=>$postId]);$pdo->prepare('DELETE FROM {squad_post_reactions} WHERE post_id=:p')->execute([':p'=>$postId]);$pdo->prepare('DELETE FROM {squad_poll_votes} WHERE post_id=:p')->execute([':p'=>$postId]);$pdo->prepare('DELETE FROM {squad_posts} WHERE id=:p')->execute([':p'=>$postId]);$msg='Beitrag gelöscht.';
   } elseif($canMod&&$action==='beitrag_anpinnen'){$pdo->prepare('UPDATE {squad_posts} SET is_pinned=1-is_pinned WHERE id=:p')->execute([':p'=>$postId]);$msg='Anpinnen geändert.';}
   elseif($canMod&&$action==='beitrag_freigeben'){$pdo->prepare("UPDATE {squad_posts} SET status='visible' WHERE id=:p")->execute([':p'=>$postId]);groupNotify((int)$post['member_id'],'group_post',(int)$me['id'],$gid,'Dein Beitrag in '.$group['name'].' wurde freigegeben.');$msg='Beitrag freigegeben.';}
   elseif($canMod&&$action==='beitrag_ablehnen'){$pdo->prepare("UPDATE {squad_posts} SET status='hidden' WHERE id=:p")->execute([':p'=>$postId]);$msg='Beitrag abgelehnt/ausgeblendet.';}
   else $error='Keine Berechtigung.';
 } elseif($action==='kommentieren'){
   $text=trim((string)($_POST['kommentar']??''));
   if(!$isMember)$error='Nur Mitglieder können kommentieren.';elseif($text===''||mb_strlen($text)>1000)$error='Kommentar 1–1000 Zeichen.';
   else{$st=$pdo->prepare("SELECT member_id FROM {squad_posts} WHERE id=:p AND squad_id=:g AND status='visible'");$st->execute([':p'=>$postId,':g'=>$gid]);$post=$st->fetch();if(!$post)$error='Beitrag nicht gefunden.';else{$pdo->prepare('INSERT INTO {squad_post_comments} (post_id,member_id,content) VALUES (:p,:m,:c)')->execute([':p'=>$postId,':m'=>(int)$me['id'],':c'=>$text]);groupNotify((int)$post['member_id'],'group_comment',(int)$me['id'],$gid,$me['display_name'].' hat deine Gruppenbeitrag kommentiert.');$msg='Kommentar gepostet.';}}
 } elseif($action==='kommentar_loeschen'){
   $cid=(int)($_POST['comment_id']??0);$st=$pdo->prepare('SELECT c.* FROM {squad_post_comments} c JOIN {squad_posts} p ON p.id=c.post_id WHERE c.id=:c AND p.squad_id=:g');$st->execute([':c'=>$cid,':g'=>$gid]);$c=$st->fetch();
   if($c&&((int)$c['member_id']===(int)$me['id']||$canMod)){$pdo->prepare('DELETE FROM {squad_post_comments} WHERE id=:c')->execute([':c'=>$cid]);$msg='Kommentar gelöscht.';}else $error='Keine Berechtigung.';
 } elseif($action==='reaktion'){
   if(!$isMember)$error='Nur Mitglieder können reagieren.';
   else{$reaction=in_array($_POST['reaktion']??'', ['like','love','haha','wow','sad','angry'],true)?$_POST['reaktion']:'like';
     $st=$pdo->prepare('SELECT reaction FROM {squad_post_reactions} WHERE post_id=:p AND member_id=:m');$st->execute([':p'=>$postId,':m'=>(int)$me['id']]);$old=$st->fetchColumn();
     if($old===$reaction)$pdo->prepare('DELETE FROM {squad_post_reactions} WHERE post_id=:p AND member_id=:m')->execute([':p'=>$postId,':m'=>(int)$me['id']]);
     else $pdo->prepare('INSERT INTO {squad_post_reactions} (post_id,member_id,reaction) VALUES (:p,:m,:r) ON DUPLICATE KEY UPDATE reaction=VALUES(reaction)')->execute([':p'=>$postId,':m'=>(int)$me['id'],':r'=>$reaction]);
     $msg='Reaktion gespeichert.';}
 } elseif($action==='umfrage_abstimmen'){
   if(!$isMember)$error='Nur Mitglieder können abstimmen.';
   else{$opt=max(0,min(7,(int)($_POST['option']??0)));$pdo->prepare('INSERT INTO {squad_poll_votes} (post_id,member_id,option_index) VALUES (:p,:m,:o) ON DUPLICATE KEY UPDATE option_index=VALUES(option_index)')->execute([':p'=>$postId,':m'=>(int)$me['id'],':o'=>$opt]);$msg='Stimme gezählt.';}
 } elseif($action==='mitglied_einladen'){
   if(!$canAdmin)$error='Nur Besitzer/Admins können einladen.';
   else{$username=trim((string)($_POST['username']??''));$st=$pdo->prepare("SELECT id,display_name FROM {members} WHERE username=:u AND status='active'");$st->execute([':u'=>$username]);$target=$st->fetch();
     if(!$target)$error='Mitglied nicht gefunden.';elseif(groupMembership($gid,(int)$target['id'])&&groupIsMember(groupMembership($gid,(int)$target['id'])))$error='Ist schon Mitglied.';
     else{$pdo->prepare("INSERT INTO {squad_invites} (squad_id,member_id,invited_by,status) VALUES (:g,:m,:by,'pending') ON DUPLICATE KEY UPDATE invited_by=VALUES(invited_by),status='pending'")->execute([':g'=>$gid,':m'=>(int)$target['id'],':by'=>(int)$me['id']]);groupNotify((int)$target['id'],'group_invite',(int)$me['id'],$gid,'Du wurdest in die Gruppe '.$group['name'].' eingeladen.');$msg='Einladung gesendet.';}}
 } elseif($action==='anfrage_entscheiden'){
   if(!$canMod)$error='Keine Berechtigung.';
   else{$decision=($_POST['entscheidung']??'')==='annehmen'?'approved':'rejected';$pdo->prepare('UPDATE {squad_join_requests} SET status=:s,decided_by=:by,decided_at=NOW() WHERE squad_id=:g AND member_id=:m')->execute([':s'=>$decision,':by'=>(int)$me['id'],':g'=>$gid,':m'=>$targetId]);
     if($decision==='approved'){$pdo->prepare("INSERT INTO {squad_memberships} (squad_id,member_id,role,status) VALUES (:g,:m,'member','active') ON DUPLICATE KEY UPDATE status='active'")->execute([':g'=>$gid,':m'=>$targetId]);groupSyncChatMembers($gid);}
     groupNotify($targetId,'group_request',(int)$me['id'],$gid,'Deine Beitrittsanfrage für '.$group['name'].' wurde '.($decision==='approved'?'angenommen':'abgelehnt').'.');$msg='Anfrage entschieden.';}
 } elseif($action==='rolle_setzen'){
   $role=in_array($_POST['rolle']??'', ['admin','moderator','member'],true)?$_POST['rolle']:'member';$target=groupMembership($gid,$targetId);
   if(!$target||!groupIsMember($target))$error='Mitglied nicht gefunden.';
   elseif((int)($group['owner_id']?:$group['created_by'])===$targetId)$error='Besitzerrolle kann nur per Übertragung geändert werden.';
   elseif($role==='admin'&&!$isOwner)$error='Nur der Besitzer kann Admins ernennen.';
   elseif(!$canAdmin)$error='Nur Besitzer/Admins können Rollen ändern.';
   elseif(!$isOwner&&groupRoleRank((string)$target['role'])>=3)$error='Admins kann nur der Besitzer ändern.';
   else{$pdo->prepare('UPDATE {squad_memberships} SET role=:r WHERE squad_id=:g AND member_id=:m')->execute([':r'=>$role,':g'=>$gid,':m'=>$targetId]);groupSyncChatMembers($gid);groupNotify($targetId,'group_role',(int)$me['id'],$gid,'Deine Rolle in '.$group['name'].' ist jetzt '.groupRoleLabel($role).'.');$msg='Rolle geändert.';}
 } elseif(in_array($action,['mitglied_entfernen','mitglied_sperren','mitglied_entsperren'],true)){
   $target=groupMembership($gid,$targetId);
   if(!$target)$error='Mitglied nicht gefunden.';elseif((int)($group['owner_id']?:$group['created_by'])===$targetId)$error='Besitzer kann nicht entfernt/gesperrt werden.';
   elseif(!$canMod||(!$isOwner&&groupRoleRank((string)$target['role'])>=groupRoleRank($myRole)&&!isGroupModerator($me)))$error='Keine Berechtigung für dieses Mitglied.';
   else{
     if($action==='mitglied_entfernen')$pdo->prepare('DELETE FROM {squad_memberships} WHERE squad_id=:g AND member_id=:m')->execute([':g'=>$gid,':m'=>$targetId]);
     elseif($action==='mitglied_sperren')$pdo->prepare("UPDATE {squad_memberships} SET status='banned',role='member' WHERE squad_id=:g AND member_id=:m")->execute([':g'=>$gid,':m'=>$targetId]);
     else $pdo->prepare("UPDATE {squad_memberships} SET status='active' WHERE squad_id=:g AND member_id=:m")->execute([':g'=>$gid,':m'=>$targetId]);
     groupSyncChatMembers($gid);$msg='Mitglied aktualisiert.';
   }
 } elseif($action==='besitz_uebertragen'){
   $target=groupMembership($gid,$targetId);
   if(!$isOwner)$error='Nur der Besitzer kann den Besitz übertragen.';
   elseif(!$target||!groupIsMember($target)||$targetId===(int)$me['id'])$error='Bitte ein anderes aktives Gruppenmitglied wählen.';
   elseif(($_POST['bestaetigung']??'')!=='UEBERTRAGEN')$error='Bitte zur Bestätigung UEBERTRAGEN eingeben.';
   else{
     $pdo->beginTransaction();
     $pdo->prepare("UPDATE {squad_memberships} SET role='admin' WHERE squad_id=:g AND member_id=:m")->execute([':g'=>$gid,':m'=>(int)$me['id']]);
     $pdo->prepare("UPDATE {squad_memberships} SET role='owner' WHERE squad_id=:g AND member_id=:m")->execute([':g'=>$gid,':m'=>$targetId]);
     $pdo->prepare('UPDATE {squads} SET owner_id=:o WHERE id=:g')->execute([':o'=>$targetId,':g'=>$gid]);
     $pdo->commit();groupSyncChatMembers($gid);groupNotify($targetId,'group_role',(int)$me['id'],$gid,'Du bist jetzt Besitzer der Gruppe '.$group['name'].'.');$msg='Besitz übertragen. Du bist jetzt Admin.';
   }
 } elseif($action==='einstellungen_speichern'){
   if(!$canAdmin)$error='Nur Besitzer/Admins können Einstellungen ändern.';
   else{
     $name=trim((string)($_POST['name']??''));$desc=trim((string)($_POST['beschreibung']??''));$rules=trim((string)($_POST['regeln']??''));
     $vis=in_array($_POST['sichtbarkeit']??'', ['public','private','hidden'],true)?$_POST['sichtbarkeit']:'public';$join=in_array($_POST['beitritt']??'', ['open','request','invite'],true)?$_POST['beitritt']:'open';
     $avatar=groupUploadImage($_FILES['avatar']??[],(int)$me['id'],'avatar');$cover=groupUploadImage($_FILES['cover']??[],(int)$me['id'],'cover');
     if($name===''||mb_strlen($name)>100)$error='Gruppenname ungültig.';elseif(!$avatar['ok'])$error=$avatar['error'];elseif(!$cover['ok'])$error=$cover['error'];
     else{$pdo->prepare('UPDATE {squads} SET name=:n,game=:game,description=:d,rules=:r,category=:c,tags=:t,visibility=:v,join_mode=:j,post_approval=:a,max_members=:max,avatar_path=IF(:av=\'\',avatar_path,:av),cover_path=IF(:co=\'\',cover_path,:co) WHERE id=:g')
       ->execute([':n'=>$name,':game'=>trim((string)($_POST['spiel']??'')),':d'=>$desc,':r'=>$rules,':c'=>trim((string)($_POST['kategorie']??'')),':t'=>trim((string)($_POST['tags']??'')),':v'=>$vis,':j'=>$join,':a'=>isset($_POST['post_approval'])?1:0,':max'=>max(0,min(10000,(int)($_POST['max_mitglieder']??0))),':av'=>$avatar['path'],':co'=>$cover['path'],':g'=>$gid]);$msg='Gruppeneinstellungen gespeichert.';}
   }
 } elseif($action==='chat_erstellen'){
   if(!$canAdmin)$error='Nur Besitzer/Admins können den Gruppenchat einrichten.';
   else{$res=groupEnsureChat($group,(int)$me['id']);if($res['ok']){header('Location: chat.php?chat=room:'.(int)$res['room_id']);exit;}$error=$res['error'];}
 } elseif($action==='event_erstellen'){
   if(!$canMod)$error='Nur Besitzer/Admins/Moderatoren können Gruppenevents erstellen.';
   else{$title=trim((string)($_POST['titel']??''));$date=trim((string)($_POST['datum']??''));$desc=trim((string)($_POST['beschreibung']??''));$loc=trim((string)($_POST['ort']??''));
     $ts=strtotime($date);if($title===''||!$ts)$error='Bitte Titel und Datum angeben.';
     else{$pdo->prepare('INSERT INTO {events} (title,description,event_date,location,type,visible,squad_id) VALUES (:t,:d,:date,:l,:type,1,:g)')->execute([':t'=>$title,':d'=>$desc,':date'=>date('Y-m-d H:i:s',$ts),':l'=>$loc,':type'=>'gruppe',':g'=>$gid]);groupNotifyMembers($gid,'group_post',(int)$me['id'],'Neues Event in '.$group['name'].': '.$title);$msg='Gruppenevent erstellt.';}}
 } elseif($action==='gruppe_loeschen'){
   if(!$isOwner&&!isGroupModerator($me))$error='Nur Besitzer kann die Gruppe löschen.';
   elseif(($_POST['bestaetigung']??'')!=='LOESCHEN')$error='Bitte zur Bestätigung LOESCHEN eingeben.';
   else{groupDelete($gid);header('Location: gruppen.php?tab=meine');exit;}
 }
 $refresh();
}
$pageTitle=(string)$group['name'];$active='members';$pageCss=['assets/css/groups.css'];
$members=[];$posts=[];$requests=[];$events=[];$pending=[];
if($canContent){try{$st=$pdo->prepare("SELECT sm.*,m.username,m.display_name,m.avatar_url,m.last_activity,m.invisible_mode,m.current_activity FROM {squad_memberships} sm JOIN {members} m ON m.id=sm.member_id WHERE sm.squad_id=:g ORDER BY FIELD(sm.role,'owner','leader','admin','moderator','member'),m.display_name");$st->execute([':g'=>$gid]);$members=$st->fetchAll();}catch(Throwable $ex){}}
if($canContent){try{$st=$pdo->prepare("SELECT p.*,m.username,m.display_name,m.avatar_url FROM {squad_posts} p JOIN {members} m ON m.id=p.member_id WHERE p.squad_id=:g AND (p.status='visible' OR p.member_id=:me OR :mod=1) ORDER BY p.is_pinned DESC,p.created_at DESC,p.id DESC LIMIT 50");$st->execute([':g'=>$gid,':me'=>(int)$me['id'],':mod'=>$canMod?1:0]);$posts=$st->fetchAll();}catch(Throwable $ex){}}
if($canMod){try{$st=$pdo->prepare("SELECT r.*,m.username,m.display_name FROM {squad_join_requests} r JOIN {members} m ON m.id=r.member_id WHERE r.squad_id=:g AND r.status='pending' ORDER BY r.created_at");$st->execute([':g'=>$gid]);$requests=$st->fetchAll();$pending=array_values(array_filter($posts,fn($p)=>$p['status']==='pending'));}catch(Throwable $ex){}}
if($canContent){try{$st=$pdo->prepare('SELECT * FROM {events} WHERE squad_id=:g AND visible=1 ORDER BY event_date ASC');$st->execute([':g'=>$gid]);$events=$st->fetchAll();}catch(Throwable $ex){}}
$hasInvite=false;try{$st=$pdo->prepare("SELECT COUNT(*) FROM {squad_invites} WHERE squad_id=:g AND member_id=:m AND status='pending'");$st->execute([':g'=>$gid,':m'=>(int)$me['id']]);$hasInvite=(int)$st->fetchColumn()>0;}catch(Throwable $ex){}
$hasRequest=false;try{$st=$pdo->prepare("SELECT COUNT(*) FROM {squad_join_requests} WHERE squad_id=:g AND member_id=:m AND status='pending'");$st->execute([':g'=>$gid,':m'=>(int)$me['id']]);$hasRequest=(int)$st->fetchColumn()>0;}catch(Throwable $ex){}
include __DIR__.'/includes/header.php';
?>
<section class="section groups-page"><div class="container">
<div class="group-hero">
<?php if(!empty($group['cover_path'])):?><img class="group-cover" src="<?=e($group['cover_path'])?>" alt=""><?php else:?><div class="group-cover group-cover-fallback"></div><?php endif;?>
<div class="group-hero-body"><?php if(!empty($group['avatar_path'])):?><img class="group-avatar large" src="<?=e($group['avatar_path'])?>" alt=""><?php else:?><span class="group-avatar large group-avatar-fallback">👥</span><?php endif;?>
<div><p class="eyebrow"><?=e(groupVisibilityLabel((string)$group['visibility']))?> Gruppe · <?=e(groupJoinLabel((string)$group['join_mode']))?></p><h1><?=e($group['name'])?></h1>
<p class="muted"><?=(int)$group['member_count']?> Mitglieder · Besitzer <a href="profil.php?user=<?=urlencode((string)$group['owner_username'])?>"><?=e($group['owner_display'])?></a><?php if($isMember):?> · Du: <?=e(groupRoleLabel($myRole))?><?php endif;?></p></div></div></div>
<?php if($msg):?><p class="alert"><?=e($msg)?></p><?php endif;?><?php if($error):?><p class="alert alert-error"><?=e($error)?></p><?php endif;?>
<?php if(!$isMember):?><div class="card">
<?php if($group['description']):?><p><?=nl2br(e((string)$group['description']))?></p><?php endif;?>
<?php if(!empty($group['rules'])):?><h3>Gruppenregeln</h3><p><?=nl2br(e((string)$group['rules']))?></p><?php endif;?>
<?php if($hasInvite):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><button class="btn" name="action" value="einladung_annehmen">Einladung annehmen</button></form>
<?php elseif($hasRequest):?><p class="muted">Deine Beitrittsanfrage wartet auf Freigabe.</p>
<?php elseif($group['join_mode']==='open'):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><button class="btn" name="action" value="beitreten">Gruppe beitreten</button></form>
<?php elseif($group['join_mode']==='request'):?><form method="post" class="form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><label>Nachricht an die Moderatoren<textarea name="nachricht" maxlength="500"></textarea></label><button class="btn" name="action" value="beitreten">Beitritt anfragen</button></form>
<?php else:?><p class="muted">Beitritt nur auf Einladung.</p><?php endif;?></div><?php endif;?>
<nav class="group-tabs">
<?php foreach(['wall'=>'Wall','mitglieder'=>'Mitglieder','events'=>'Events','fotos'=>'Fotos','dateien'=>'Dateien','chat'=>'Chat'] as $key=>$label):?><a class="<?=$tab===$key?'active':''?>" href="gruppe.php?id=<?=$gid?>&tab=<?=$key?>"><?=$label?></a><?php endforeach;?>
<?php if($canMod):?><a class="<?=$tab==='moderation'?'active':''?>" href="gruppe.php?id=<?=$gid?>&tab=moderation">Moderation<?php if($requests||$pending):?> (<?=count($requests)+count($pending)?>)<?php endif;?></a><?php endif;?>
<?php if($canAdmin):?><a class="<?=$tab==='einstellungen'?'active':''?>" href="gruppe.php?id=<?=$gid?>&tab=einstellungen">Einstellungen</a><?php endif;?>
</nav>
<?php if(!$canContent):?><p class="muted">Inhalte und Mitgliederliste sehen nur Gruppenmitglieder.</p>
<?php elseif($tab==='wall'):?>
<?php if($group['description']||!empty($group['rules'])):?><details class="card"><summary>Über diese Gruppe & Regeln</summary><?php if($group['description']):?><p><?=nl2br(e((string)$group['description']))?></p><?php endif;?><?php if(!empty($group['rules'])):?><h3>Regeln</h3><p><?=nl2br(e((string)$group['rules']))?></p><?php endif;?></details><?php endif;?>
<?php if($isMember):?><form method="post" enctype="multipart/form-data" class="card form-block group-composer"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="posten">
<label>Beitrag<textarea name="beitrag" rows="3" maxlength="2000" placeholder="Was gibt es Neues in der Gruppe?"></textarea></label>
<label>Bild<input type="file" name="bild" accept="image/*"></label>
<label>Video-Link<input name="video_url" placeholder="YouTube, Twitch, Vimeo oder Kick"></label>
<label>Link<input name="link_url" placeholder="https://…"></label>
<label>Datei<input type="file" name="datei"></label>
<details><summary>Umfrage hinzufügen</summary><label>Frage<input name="umfrage_frage" maxlength="255"></label><label>Antworten, eine pro Zeile<textarea name="umfrage_optionen" rows="4"></textarea></label></details>
<button class="btn">Posten</button><?php if(!empty($group['post_approval'])&&!$canMod):?><span class="muted small">Beiträge werden vor Anzeige freigegeben.</span><?php endif;?></form><?php endif;?>
<?php foreach($posts as $p):
 $comments=[];try{$st=$pdo->prepare("SELECT c.*,m.username,m.display_name FROM {squad_post_comments} c JOIN {members} m ON m.id=c.member_id WHERE c.post_id=:p AND c.status='visible' ORDER BY c.created_at");$st->execute([':p'=>(int)$p['id']]);$comments=$st->fetchAll();}catch(Throwable $ex){}
 $reactions=[];try{$st=$pdo->prepare('SELECT reaction,COUNT(*) c FROM {squad_post_reactions} WHERE post_id=:p GROUP BY reaction');$st->execute([':p'=>(int)$p['id']]);foreach($st->fetchAll() as $r)$reactions[$r['reaction']]=(int)$r['c'];}catch(Throwable $ex){}
 $pollOpts=$p['poll_question']?json_decode((string)$p['poll_options'],true):[];$votes=[];$myVote=null;if($pollOpts){try{$st=$pdo->prepare('SELECT option_index,COUNT(*) c FROM {squad_poll_votes} WHERE post_id=:p GROUP BY option_index');$st->execute([':p'=>(int)$p['id']]);foreach($st->fetchAll() as $r)$votes[(int)$r['option_index']]=(int)$r['c'];$st=$pdo->prepare('SELECT option_index FROM {squad_poll_votes} WHERE post_id=:p AND member_id=:m');$st->execute([':p'=>(int)$p['id'],':m'=>(int)$me['id']]);$v=$st->fetchColumn();$myVote=$v===false?null:(int)$v;}catch(Throwable $ex){}}
?>
<article class="card group-post" id="beitrag-<?=(int)$p['id']?>">
<p><strong><a href="profil.php?user=<?=urlencode((string)$p['username'])?>"><?=e($p['display_name'])?></a></strong> <span class="muted small"><?=e(formatDate($p['created_at']))?><?php if(!empty($p['is_pinned'])):?> · 📌 Angepinnt<?php endif;?><?php if($p['status']==='pending'):?> · ⏳ Wartet auf Freigabe<?php endif;?><?php if(!empty($p['edited_at'])):?> · bearbeitet<?php endif;?></span></p>
<?php if($p['content']):?><p><?=nl2br(linkifyPlainText((string)$p['content']))?></p><?php endif;?>
<?php if(!empty($p['image_path'])):?><img class="group-post-image" src="<?=e($p['image_path'])?>" alt=""><?php endif;?>
<?php if(!empty($p['video_url'])):?><?=wallVideoHtml((string)$p['video_url'])?><?php endif;?>
<?php if(!empty($p['link_url'])):?><p><?=linkifyPlainText((string)$p['link_url'])?></p><?php endif;?>
<?php if(!empty($p['file_path'])):?><p>📎 <a href="<?=e($p['file_path'])?>" download><?=e($p['file_name']?:'Datei herunterladen')?></a></p><?php endif;?>
<?php if($pollOpts):?><div class="group-poll"><strong><?=e($p['poll_question'])?></strong><?php $total=max(1,array_sum($votes));foreach($pollOpts as $i=>$opt):$c=$votes[$i]??0;?><form method="post" class="group-poll-option"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="umfrage_abstimmen"><input type="hidden" name="post_id" value="<?=(int)$p['id']?>"><button class="btn btn-small <?=$myVote===$i?'':'btn-ghost'?>" name="option" value="<?=$i?>"><?=e($opt)?> · <?=$c?> (<?=round($c*100/$total)?>%)</button></form><?php endforeach;?></div><?php endif;?>
<div class="group-reactions"><?php foreach(['like'=>'👍','love'=>'❤️','haha'=>'😂','wow'=>'😮','sad'=>'😢','angry'=>'😡'] as $key=>$icon):?><form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="reaktion"><input type="hidden" name="post_id" value="<?=(int)$p['id']?>"><button class="btn btn-small btn-ghost" name="reaktion" value="<?=$key?>"><?=$icon?> <?=$reactions[$key]??0?></button></form><?php endforeach;?></div>
<div class="group-post-actions">
<?php if($canMod):?><form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="post_id" value="<?=(int)$p['id']?>"><button class="btn btn-small btn-ghost" name="action" value="beitrag_anpinnen"><?=!empty($p['is_pinned'])?'Pin lösen':'Anpinnen'?></button><?php if($p['status']==='pending'):?><button class="btn btn-small" name="action" value="beitrag_freigeben">Freigeben</button><button class="btn btn-small btn-ghost" name="action" value="beitrag_ablehnen">Ablehnen</button><?php endif;?></form><?php endif;?>
<a class="btn btn-small btn-ghost" href="melden.php?typ=gruppenbeitrag&id=<?=(int)$p['id']?>">Melden</a>
<?php if((int)$p['member_id']===(int)$me['id']||$canMod):?><details><summary>Bearbeiten</summary><form method="post" enctype="multipart/form-data" class="form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="beitrag_bearbeiten"><input type="hidden" name="post_id" value="<?=(int)$p['id']?>"><textarea name="beitrag" maxlength="2000"><?=e($p['content'])?></textarea><input name="video_url" value="<?=e($p['video_url'])?>" placeholder="Video-Link"><input name="link_url" value="<?=e($p['link_url'])?>" placeholder="Link"><label>Bild ersetzen<input type="file" name="bild" accept="image/*"></label><button class="btn btn-small">Speichern</button></form></details>
<form method="post" class="inline-form" onsubmit="return confirm('Beitrag löschen?')"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="beitrag_loeschen"><input type="hidden" name="post_id" value="<?=(int)$p['id']?>"><button class="link-danger">Löschen</button></form><?php endif;?>
</div>
<div class="group-comments"><?php foreach($comments as $c):?><p><strong><?=e($c['display_name'])?></strong> <?=nl2br(linkifyPlainText((string)$c['content']))?> <span class="muted small"><?=e(formatDate($c['created_at']))?></span><?php if((int)$c['member_id']===(int)$me['id']||$canMod):?> <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="kommentar_loeschen"><input type="hidden" name="comment_id" value="<?=(int)$c['id']?>"><button class="link-danger">×</button></form><?php endif;?></p><?php endforeach;?>
<?php if($isMember):?><form method="post" class="group-comment-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="kommentieren"><input type="hidden" name="post_id" value="<?=(int)$p['id']?>"><input name="kommentar" maxlength="1000" placeholder="Kommentar schreiben" required><button class="btn btn-small">Senden</button></form><?php endif;?></div>
</article><?php endforeach;?>
<?php if(!$posts):?><p class="muted">Noch keine Beiträge.</p><?php endif;?>
<?php elseif($tab==='mitglieder'):?>
<?php if($canAdmin):?><form method="post" class="card form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="mitglied_einladen"><label>Mitglied einladen (Benutzername)<input name="username" maxlength="20" required></label><button class="btn">Einladen</button></form><?php endif;?>
<div class="group-members"><?php foreach($members as $m):?><article class="card group-member"><strong><a href="profil.php?user=<?=urlencode((string)$m['username'])?>"><?=e($m['display_name'])?></a></strong> <span class="role-badge"><?=e(groupRoleLabel((string)$m['role']))?></span><?php if(($m['status']??'active')==='banned'):?> <span class="role-badge">Gesperrt</span><?php endif;?>
<p class="muted small">@<?=e($m['username'])?><?php if(function_exists('memberIsOnline')&&memberIsOnline($m['last_activity'],(bool)$m['invisible_mode'])):?> · <span class="online-text">online</span><?php if(!empty($m['current_activity'])):?> · <?=e($m['current_activity'])?><?php endif;?><?php endif;?></p>
<?php if($canAdmin&&(int)$m['member_id']!==(int)($group['owner_id']?:$group['created_by'])):?><form method="post" class="group-role-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="member_id" value="<?=(int)$m['member_id']?>">
<select name="rolle"><option value="member" <?=$m['role']==='member'?'selected':''?>>Mitglied</option><option value="moderator" <?=$m['role']==='moderator'?'selected':''?>>Moderator</option><?php if($isOwner):?><option value="admin" <?=$m['role']==='admin'?'selected':''?>>Admin</option><?php endif;?></select>
<button class="btn btn-small" name="action" value="rolle_setzen">Rolle speichern</button>
<?php if($canMod):?><button class="btn btn-small btn-ghost" name="action" value="mitglied_entfernen">Entfernen</button><?php if(($m['status']??'active')==='banned'):?><button class="btn btn-small btn-ghost" name="action" value="mitglied_entsperren">Entsperren</button><?php else:?><button class="btn btn-small btn-ghost" name="action" value="mitglied_sperren">Sperren</button><?php endif;?><?php endif;?></form><?php endif;?>
</article><?php endforeach;?></div>
<?php elseif($tab==='events'):?>
<?php if($canMod):?><form method="post" class="card form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="event_erstellen"><label>Titel<input name="titel" maxlength="200" required></label><label>Datum und Zeit<input type="datetime-local" name="datum" required></label><label>Ort<input name="ort" maxlength="200"></label><label>Beschreibung<textarea name="beschreibung"></textarea></label><button class="btn">Event erstellen</button></form><?php endif;?>
<?php foreach($events as $ev):?><article class="card"><h3><?=e($ev['title'])?></h3><p><?=e(formatDate($ev['event_date']))?> <?=date('H:i',strtotime((string)$ev['event_date']))?> Uhr<?php if($ev['location']):?> · <?=e($ev['location'])?><?php endif;?></p><p><?=nl2br(e((string)$ev['description']))?></p><a class="btn btn-small" href="events.php">Anmelden / Kalender</a> <a class="btn btn-small btn-ghost" href="event-ics.php?id=<?=(int)$ev['id']?>">.ics herunterladen</a></article><?php endforeach;?><?php if(!$events):?><p class="muted">Keine Gruppenevents.</p><?php endif;?>
<?php elseif($tab==='fotos'):?><div class="group-photos"><?php foreach($posts as $p): if(!empty($p['image_path'])):?><a href="#beitrag-<?=(int)$p['id']?>"><img src="<?=e($p['image_path'])?>" alt=""></a><?php endif; endforeach;?></div>
<?php elseif($tab==='dateien'):?><?php foreach($posts as $p): if(!empty($p['file_path'])):?><p class="card">📎 <a href="<?=e($p['file_path'])?>" download><?=e($p['file_name'])?></a> <span class="muted small">von <?=e($p['display_name'])?></span></p><?php endif; endforeach;?>
<?php elseif($tab==='chat'):?><div class="card"><h2>Gruppenchat</h2><?php if(!empty($group['chat_room_id'])):?><p>Der private Chatraum ist mit dieser Gruppe verbunden. Nur aktive Gruppenmitglieder sind darin.</p><a class="btn" href="chat.php?chat=room:<?=(int)$group['chat_room_id']?>">Gruppenchat öffnen</a>
<?php elseif($canAdmin):?><p>Noch kein Gruppenchat eingerichtet.</p><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><button class="btn" name="action" value="chat_erstellen">Gruppenchat erstellen</button></form>
<?php else:?><p class="muted">Noch kein Gruppenchat eingerichtet.</p><?php endif;?></div>
<?php elseif($tab==='moderation'&&$canMod):?>
<h2>Beitrittsanfragen</h2><?php foreach($requests as $r):?><article class="card"><strong><?=e($r['display_name'])?></strong> @<?=e($r['username'])?><?php if($r['message']):?><p><?=e($r['message'])?></p><?php endif;?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="anfrage_entscheiden"><input type="hidden" name="member_id" value="<?=(int)$r['member_id']?>"><button class="btn btn-small" name="entscheidung" value="annehmen">Annehmen</button><button class="btn btn-small btn-ghost" name="entscheidung" value="ablehnen">Ablehnen</button></form></article><?php endforeach;?><?php if(!$requests):?><p class="muted">Keine offenen Anfragen.</p><?php endif;?>
<h2>Beiträge zur Freigabe</h2><?php foreach($pending as $p):?><article class="card"><strong><?=e($p['display_name'])?></strong><p><?=e($p['content'])?></p><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="post_id" value="<?=(int)$p['id']?>"><button class="btn btn-small" name="action" value="beitrag_freigeben">Freigeben</button><button class="btn btn-small btn-ghost" name="action" value="beitrag_ablehnen">Ablehnen</button></form></article><?php endforeach;?><?php if(!$pending):?><p class="muted">Keine wartenden Beiträge.</p><?php endif;?>
<?php elseif($tab==='einstellungen'&&$canAdmin):?>
<form method="post" enctype="multipart/form-data" class="card form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="einstellungen_speichern">
<label>Name<input name="name" maxlength="100" required value="<?=e($group['name'])?>"></label><label>Kategorie<input name="kategorie" value="<?=e($group['category'])?>"></label><label>Spiel/Thema<input name="spiel" value="<?=e($group['game'])?>"></label><label>Tags<input name="tags" value="<?=e($group['tags'])?>"></label>
<label>Beschreibung<textarea name="beschreibung" rows="4"><?=e($group['description'])?></textarea></label><label>Regeln<textarea name="regeln" rows="4"><?=e($group['rules']??'')?></textarea></label>
<label>Sichtbarkeit<select name="sichtbarkeit"><?php foreach(['public'=>'Öffentlich','private'=>'Privat','hidden'=>'Versteckt'] as $v=>$l):?><option value="<?=$v?>" <?=$group['visibility']===$v?'selected':''?>><?=$l?></option><?php endforeach;?></select></label>
<label>Beitritt<select name="beitritt"><?php foreach(['open'=>'Offen','request'=>'Mit Freigabe','invite'=>'Nur Einladung'] as $v=>$l):?><option value="<?=$v?>" <?=$group['join_mode']===$v?'selected':''?>><?=$l?></option><?php endforeach;?></select></label>
<label>Max. Mitglieder<input type="number" name="max_mitglieder" min="0" max="10000" value="<?=(int)$group['max_members']?>"></label>
<label>Gruppenbild<input type="file" name="avatar" accept="image/*"></label><label>Titelbild<input type="file" name="cover" accept="image/*"></label>
<label class="check"><input type="checkbox" name="post_approval" value="1" <?=!empty($group['post_approval'])?'checked':''?>> Beiträge erst freigeben</label>
<button class="btn">Einstellungen speichern</button></form>
<?php if($isOwner):?><div class="card"><h2>Besitz übertragen</h2><p>Der neue Besitzer bekommt alle Rechte. Du wirst Admin.</p><form method="post" class="form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="besitz_uebertragen">
<label>Neuer Besitzer<select name="member_id" required><?php foreach($members as $m)if((int)$m['member_id']!==(int)$me['id']&&($m['status']??'active')==='active'):?><option value="<?=(int)$m['member_id']?>"><?=e($m['display_name'])?> (@<?=e($m['username'])?>, <?=e(groupRoleLabel((string)$m['role']))?>)</option><?php endif;?></select></label>
<label>Zur Bestätigung UEBERTRAGEN eingeben<input name="bestaetigung" required></label><button class="btn">Besitz übertragen</button></form></div>
<div class="card danger"><h2>Gruppe löschen</h2><form method="post" class="form-block" onsubmit="return confirm('Gruppe wirklich endgültig löschen?')"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="gruppe_loeschen"><label>Zur Bestätigung LOESCHEN eingeben<input name="bestaetigung" required></label><button class="btn btn-danger">Gruppe löschen</button></form></div><?php endif;?>
<?php endif;?>
<?php if($isMember&&!$isOwner):?><form method="post" class="group-leave" onsubmit="return confirm('Gruppe verlassen?')"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><button class="btn btn-ghost" name="action" value="verlassen">Gruppe verlassen</button></form><?php endif;?>
<p><a href="gruppen.php">← Alle Gruppen</a> · <a href="melden.php?typ=gruppe&id=<?=$gid?>">Gruppe melden</a></p>
</div></section>
<?php include __DIR__.'/includes/footer.php'; ?>
