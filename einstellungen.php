<?php
declare(strict_types=1);
require_once __DIR__.'/includes/member_auth.php';
require_once __DIR__.'/includes/profile_settings.php';
require_once __DIR__.'/includes/security.php';
require_once __DIR__.'/includes/email_blocklist.php';
$pageCss=['assets/css/profile.css','assets/css/settings.css'];
requireMemberLogin('Bitte einloggen, um deine Einstellungen zu ändern.');
$member=currentMember(); if(!$member){header('Location: login.php');exit;}
$pageTitle=t('settings.title');$active='members';$pdo=getPDO();$msg='';$errors=[];
$tab=(string)($_GET['tab']??$_POST['tab']??'profil');
$tabs=['profil'=>t('settings.tab.profil'),'privatsphaere'=>t('settings.tab.privatsphaere'),'benachrichtigungen'=>t('settings.tab.benachrichtigungen'),'sicherheit'=>t('settings.tab.sicherheit'),'darstellung'=>t('settings.tab.darstellung'),'medien'=>t('settings.tab.medien'),'beitraege'=>t('settings.tab.beitraege'),'daten'=>t('settings.tab.daten')];
if(!isset($tabs[$tab]))$tab='profil';
function audSelect(string $name,string $value):void{$o=['members'=>'Eingeloggte Mitglieder','friends'=>'Nur Freunde','only_me'=>'Nur ich'];echo '<select name="'.e($name).'">';foreach($o as $k=>$l)echo '<option value="'.$k.'"'.($value===$k?' selected':'').'>'.$l.'</option>';echo '</select>';}
function checkField(string $name,string $label,$value):void{echo '<label class="settings-check"><input type="checkbox" name="'.e($name).'" value="1"'.(!empty($value)?' checked':'').'> '.e($label).'</label>';}
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$action=(string)($_POST['action']??'');
 try{
  if($action==='profil'){
   $display=trim((string)$_POST['display_name']);$bio=trim((string)$_POST['bio']);$game=trim((string)$_POST['favorite_game']);
   if($display===''||mb_strlen($display)>50)$errors[]='Anzeige-Name fehlt oder ist zu lang.';
   if(mb_strlen($bio)>500)$errors[]='Bio maximal 500 Zeichen.';
   $urls=[];foreach(['twitch_url','youtube_url','discord_url','github_url'] as $k){$urls[$k]=trim((string)($_POST[$k]??''));if($urls[$k]!==''&&filter_var($urls[$k],FILTER_VALIDATE_URL)===false)$errors[]='Ungültige URL: '.$k;}
   if(!$errors){$pdo->prepare('UPDATE {members} SET display_name=:d,bio=:b,favorite_game=:g,twitch_url=:tw,youtube_url=:yt,discord_url=:dc,github_url=:gh WHERE id=:id')->execute([':d'=>$display,':b'=>$bio,':g'=>mb_substr($game,0,100),':tw'=>$urls['twitch_url'],':yt'=>$urls['youtube_url'],':dc'=>$urls['discord_url'],':gh'=>$urls['github_url'],':id'=>(int)$member['id']]);
    profileDetailsSave((int)$member['id'],$_POST);$msg='Profil gespeichert.';$member=currentMember();}
  } elseif($action==='username'){
   $new=trim((string)$_POST['username']);profileSettingsEnsureTables();
   $s=$pdo->prepare('SELECT MAX(changed_at) FROM {member_username_history} WHERE member_id=:m');$s->execute([':m'=>(int)$member['id']]);$last=$s->fetchColumn();
   if(!isValidMemberUsername($new)||in_array(strtolower($new),['admin','system','support','moderator','rusher2510','hilfe','team'],true))$errors[]='Benutzername ungültig oder reserviert (3–20 Zeichen).';
   elseif($last&&strtotime((string)$last)>time()-30*86400)$errors[]='Benutzername kann nur alle 30 Tage geändert werden.';
   else{$s=$pdo->prepare('SELECT COUNT(*) FROM {members} WHERE username=:u AND id<>:id');$s->execute([':u'=>$new,':id'=>(int)$member['id']]);if((int)$s->fetchColumn())$errors[]='Benutzername ist vergeben.';
    else{$pdo->prepare('UPDATE {members} SET username=:u WHERE id=:id')->execute([':u'=>$new,':id'=>(int)$member['id']]);$pdo->prepare('INSERT INTO {member_username_history}(member_id,old_username,new_username) VALUES(:m,:o,:n)')->execute([':m'=>(int)$member['id'],':o'=>$member['username'],':n'=>$new]);$_SESSION['member_username']=$new;$msg='Benutzername geändert. Neue Profil-URL: profil.php?user='.urlencode($new);$member=currentMember();}}
  } elseif(in_array($action,['privatsphaere','darstellung','medien','beitraege'],true)){
   $vals=$_POST;
   $cb=['privatsphaere'=>['tag_review','mention_review'],'darstellung'=>['reduce_motion','high_contrast','underline_links','show_badges','show_level','show_join_date','show_last_seen'],'medien'=>['autoplay_videos','autoplay_clips','data_saver'],'beitraege'=>[]];foreach($cb[$action]??[] as $k)$vals[$k]=!empty($_POST[$k])?1:0;
   if($action==='profil'){}
   profileSettingsSave((int)$member['id'],$vals);
   if($action==='privatsphaere'){
     $vis=(string)($vals['privacy_profile']??'members');$legacy=$vis==='friends'?'friends':($vis==='only_me'?'private':'members');
     $pdo->prepare('UPDATE {members} SET profile_visibility=:v,is_public=:p,invisible_mode=:i WHERE id=:id')->execute([':v'=>$legacy,':p'=>$legacy==='private'?0:1,':i'=>($vals['privacy_online']??'')==='only_me'?1:0,':id'=>(int)$member['id']]);
   }
   if($action==='darstellung'&&isset($_POST['language'])){i18nRemember(i18nNormalize((string)$_POST['language']));}
   if($action==='darstellung'&&isset($_POST['color_mode'])){try{$pdo->prepare('UPDATE {members} SET color_mode=:c WHERE id=:id')->execute([':c'=>in_array($_POST['color_mode'],['auto','light','dark'],true)?$_POST['color_mode']:'auto',':id'=>(int)$member['id']]);setColorModeCookie((string)$_POST['color_mode']);}catch(Throwable $e){}}
   $msg='Einstellungen gespeichert.';
  } elseif($action==='sections'){
   $order=[];$hidden=[];foreach(['about','featured','wishlist','friends','groups','badges','photos','activity'] as $sec){$order[$sec]=(int)($_POST['order_'.$sec]??99);if(empty($_POST['show_'.$sec]))$hidden[]=$sec;}
   asort($order);profileSettingsSave((int)$member['id'],['profile_sections'=>implode(',',array_keys($order)),'hidden_sections'=>implode(',',$hidden),'featured_friends'=>preg_replace('/[^0-9,]/','',(string)$_POST['featured_friends']),'featured_groups'=>preg_replace('/[^0-9,]/','',(string)$_POST['featured_groups']),'featured_photos'=>preg_replace('/[^0-9,]/','',(string)$_POST['featured_photos'])]);$msg='Profil-Bereiche gespeichert.';
  } elseif($action==='notify'){
   foreach(notifyTypes101() as $type=>$label){$pdo->prepare('INSERT INTO {member_notify_prefs}(member_id,type,enabled,email_enabled,push_enabled) VALUES(:m,:t,:b,:e,:p) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),email_enabled=VALUES(email_enabled),push_enabled=VALUES(push_enabled)')->execute([':m'=>(int)$member['id'],':t'=>$type,':b'=>!empty($_POST['bell'][$type])?1:0,':e'=>!empty($_POST['email'][$type])?1:0,':p'=>!empty($_POST['push'][$type])?1:0]);}
   $msg='Benachrichtigungen gespeichert.';
  } elseif($action==='unblock'||$action==='unmute'){
   $other=(int)$_POST['other_id'];$table=$action==='unblock'?'blocks':'member_mutes';$a=$action==='unblock'?'blocker_id':'muter_id';$b=$action==='unblock'?'blocked_id':'muted_id';
   $pdo->prepare("DELETE FROM {{$table}} WHERE $a=:a AND $b=:b")->execute([':a'=>(int)$member['id'],':b'=>$other]);$msg=$action==='unblock'?'Blockierung aufgehoben.':'Stummschaltung aufgehoben.';
  } elseif($action==='tag_review'){
   $pdo->prepare("UPDATE {member_tag_reviews} SET status=:s,decided_at=NOW() WHERE id=:id AND member_id=:m")->execute([':s'=>($_POST['decision']??'')==='approve'?'approved':'rejected',':id'=>(int)$_POST['review_id'],':m'=>(int)$member['id']]);$msg='Prüfung gespeichert.';
  } elseif($action==='password'){
   if(!password_verify((string)$_POST['old_password'],(string)$member['password_hash']))$errors[]='Aktuelles Passwort ist falsch.';
   elseif(strlen((string)$_POST['new_password'])<8||$_POST['new_password']!==$_POST['new_password_repeat'])$errors[]='Neues Passwort mindestens 8 Zeichen und zweimal gleich.';
   else{$pdo->prepare('UPDATE {members} SET password_hash=:h WHERE id=:id')->execute([':h'=>password_hash((string)$_POST['new_password'],PASSWORD_DEFAULT),':id'=>(int)$member['id']]);revokeOtherSessions('member',(int)$member['id']);$msg='Passwort geändert, andere Geräte abgemeldet.';}
  } elseif($action==='email'){
   $email=trim((string)$_POST['email']);
   if(!filter_var($email,FILTER_VALIDATE_EMAIL)||emailIsBlocked($email))$errors[]='E-Mail ungültig oder nicht erlaubt.';
   else{$s=$pdo->prepare('SELECT COUNT(*) FROM {members} WHERE email=:e AND id<>:id');$s->execute([':e'=>$email,':id'=>(int)$member['id']]);if((int)$s->fetchColumn())$errors[]='E-Mail bereits vergeben.';else{$pdo->prepare('UPDATE {members} SET email=:e,email_confirmed_at=NULL WHERE id=:id')->execute([':e'=>$email,':id'=>(int)$member['id']]);$msg='E-Mail geändert. Bitte neue Adresse bestätigen, falls Bestätigung aktiv ist.';$member=currentMember();}}
  } elseif($action==='session_revoke'){
   $msg=revokeSessionRecord('member',(int)$member['id'],(int)$_POST['session_id'])?'Gerät abgemeldet.':'Sitzung konnte nicht abgemeldet werden.';
  } elseif($action==='deactivate'||$action==='delete'){
   if(!password_verify((string)$_POST['password'],(string)$member['password_hash']))$errors[]='Passwort ist falsch.';
   elseif($action==='delete'&&(string)$_POST['confirm']!=='LOESCHEN')$errors[]='Bitte LOESCHEN zur Bestätigung eingeben.';
   else{
     if($action==='deactivate'){$pdo->prepare("UPDATE {members} SET status='deactivated',is_public=0,profile_visibility='private' WHERE id=:id")->execute([':id'=>(int)$member['id']]);}
     else{$anon='geloescht'.(int)$member['id'];$pdo->prepare("UPDATE {members} SET username=:u,display_name='Gelöschtes Mitglied',email=:e,password_hash=:h,bio='',avatar_url='',twitch_url='',youtube_url='',discord_url='',github_url='',status='deactivated',is_public=0,profile_visibility='private',totp_enabled=0,totp_secret=NULL,email_2fa_enabled=0 WHERE id=:id")->execute([':u'=>$anon,':e'=>$anon.'@example.invalid',':h'=>password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),':id'=>(int)$member['id']]);}
     revokeOtherSessions('member',(int)$member['id']);session_destroy();header('Location: index.php');exit;
   }
  }
 }catch(Throwable $e){$errors[]='Speichern fehlgeschlagen: '.$e->getMessage();}
}
$settings=profileSettingsGet((int)$member['id']);$details=profileDetailsGet((int)$member['id']);
include __DIR__.'/includes/header.php';
?>
<section class="section"><div class="container settings-wrap">
<p class="eyebrow"><?=e(t('nav.my_area'))?></p><h1><?=e(t('settings.title'))?></h1>
<p class="muted">Alles an einem Ort. Mitglied-Inhalte bleiben hinter Login; „Öffentlich“ wird deshalb höchstens „eingeloggte Mitglieder“.</p>
<?php if($msg):?><p class="alert"><?=e($msg)?></p><?php endif;?><?php foreach($errors as $err):?><p class="alert alert-error"><?=e($err)?></p><?php endforeach;?>
<nav class="settings-tabs" aria-label="Einstellungsbereiche"><?php foreach($tabs as $k=>$l):?><a class="<?=$tab===$k?'active':''?>" href="einstellungen.php?tab=<?=$k?>"><?=e($l)?></a><?php endforeach;?></nav>

<?php if($tab==='profil'):?>
<div class="settings-card"><h2>Profil</h2><p><a class="btn" href="profil-bearbeiten.php">Avatar, Banner/Cover und Profil-Design bearbeiten</a> <a class="btn btn-ghost" href="profil.php?user=<?=urlencode((string)$member['username'])?>">Profil ansehen</a></p>
<form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="profil"><input type="hidden" name="action" value="profil">
<label>Anzeige-Name<input name="display_name" maxlength="50" value="<?=e($member['display_name'])?>" required></label>
<label>Bio<textarea name="bio" maxlength="500" rows="4"><?=e($member['bio'])?></textarea></label>
<div class="settings-grid"><label>Ort<input name="location" maxlength="120" value="<?=e($details['location'])?>"></label><label>Website<input type="url" name="website_url" value="<?=e($details['website_url'])?>"></label>
<label>Geburtstag<input type="date" name="birthday" value="<?=e((string)$details['birthday'])?>"></label><label>Geschlecht (optional)<input name="gender" maxlength="60" value="<?=e($details['gender'])?>"></label>
<label>Pronomen (optional)<input name="pronouns" maxlength="60" value="<?=e($details['pronouns'])?>"></label><label>Lieblingsspiel<input name="favorite_game" maxlength="100" value="<?=e($member['favorite_game'])?>"></label></div>
<label>Interessen<input name="interests" maxlength="500" value="<?=e($details['interests'])?>" placeholder="Gaming, Coding, Streaming"></label>
<label>Plattformen<input name="platforms" maxlength="255" value="<?=e($details['platforms'])?>" placeholder="PC, PlayStation, Xbox, Switch, Handy"></label>
<h3>Verbundene Konten / Links</h3><div class="settings-grid">
<label>Twitch<input type="url" name="twitch_url" value="<?=e($member['twitch_url'])?>"></label><label>YouTube<input type="url" name="youtube_url" value="<?=e($member['youtube_url'])?>"></label>
<label>Discord<input type="url" name="discord_url" value="<?=e($member['discord_url'])?>"></label><label>GitHub<input type="url" name="github_url" value="<?=e($member['github_url'])?>"></label>
<label>Kick<input type="url" name="kick_url" value="<?=e($details['kick_url'])?>"></label></div>
<button class="btn">Profil speichern</button></form></div>
<div class="settings-card"><h2>Benutzername & Profil-URL</h2><p>Aktuell: <strong>@<?=e($member['username'])?></strong><br><code>profil.php?user=<?=e(urlencode((string)$member['username']))?></code><br><span class="muted">Änderung alle 30 Tage.</span></p>
<form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="profil"><input type="hidden" name="action" value="username"><label>Neuer Benutzername<input name="username" maxlength="20" pattern="[A-Za-z0-9_-]{3,20}" required></label><button class="btn">Benutzername ändern</button></form></div>
<div class="settings-card"><h2>Profil-Bereiche</h2><p class="muted">Reihenfolge mit Zahlen, Sichtbarkeit per Häkchen. Hervorgehobene IDs kommagetrennt.</p>
<form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="profil"><input type="hidden" name="action" value="sections">
<?php $labels=['about'=>'Über mich','featured'=>'Hervorgehoben','wishlist'=>'Wunschliste','friends'=>'Freunde','groups'=>'Gruppen','badges'=>'Badges','photos'=>'Fotos','activity'=>'Aktivitäten'];$order=array_flip(explode(',',$settings['profile_sections']));$hidden=explode(',',$settings['hidden_sections']);foreach($labels as $k=>$l):?>
<div class="settings-row"><label><input type="checkbox" name="show_<?=$k?>" value="1" <?=in_array($k,$hidden,true)?'':'checked'?>> <?=e($l)?></label><input type="number" name="order_<?=$k?>" min="1" max="99" value="<?=(int)($order[$k]??99)+1?>" aria-label="Reihenfolge <?=e($l)?>"></div><?php endforeach;?>
<label>Hervorgehobene Freunde (IDs)<input name="featured_friends" value="<?=e($settings['featured_friends'])?>"></label>
<label>Hervorgehobene Gruppen (IDs)<input name="featured_groups" value="<?=e($settings['featured_groups'])?>"></label>
<label>Hervorgehobene Fotos (IDs)<input name="featured_photos" value="<?=e($settings['featured_photos'])?>"></label>
<button class="btn">Bereiche speichern</button></form></div>

<?php elseif($tab==='privatsphaere'):?>
<div class="settings-card"><h2>Privatsphäre</h2><form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="privatsphaere"><input type="hidden" name="action" value="privatsphaere">
<?php $fields=['privacy_profile'=>'Wer sieht mein Profil?','privacy_fields'=>'Wer sieht Profilfelder (Ort, Geburtstag, Links)?','privacy_friends'=>'Wer sieht meine Freundesliste?','privacy_posts'=>'Wer sieht meine Beiträge?','privacy_photos'=>'Wer sieht meine Fotos?','privacy_groups'=>'Wer sieht meine Gruppen?','privacy_activity'=>'Wer sieht meine Aktivität?','privacy_online'=>'Wer sieht Online-Status?','privacy_search'=>'Wer findet mich in der Suche?','privacy_wishlist'=>'Wer sieht meine Punkte-Shop-Wunschliste?','who_message'=>'Wer darf mir schreiben?','who_friend'=>'Wer darf Freundschaftsanfragen senden?','who_comment'=>'Wer darf bei mir kommentieren?','allow_tags'=>'Wer darf mich markieren?','allow_mentions'=>'Wer darf mich erwähnen?'];foreach($fields as $k=>$l):?><label><?=e($l)?><?php audSelect($k,(string)$settings[$k]);?></label><?php endforeach;?>
<?php checkField('tag_review','Markierungen erst nach meiner Prüfung anzeigen',$settings['tag_review']);checkField('mention_review','Erwähnungen erst nach meiner Prüfung anzeigen',$settings['mention_review']);?>
<button class="btn">Privatsphäre speichern</button></form></div>
<?php profileSettingsEnsureTables();$blocks=[];$mutes=[];$reviews=[];try{$s=$pdo->prepare('SELECT b.blocked_id id,m.display_name,m.username FROM {blocks} b JOIN {members} m ON m.id=b.blocked_id WHERE b.blocker_id=:m');$s->execute([':m'=>(int)$member['id']]);$blocks=$s->fetchAll();$s=$pdo->prepare('SELECT x.muted_id id,m.display_name,m.username FROM {member_mutes} x JOIN {members} m ON m.id=x.muted_id WHERE x.muter_id=:m');$s->execute([':m'=>(int)$member['id']]);$mutes=$s->fetchAll();$s=$pdo->prepare("SELECT r.*,m.display_name FROM {member_tag_reviews} r JOIN {members} m ON m.id=r.actor_id WHERE r.member_id=:m AND r.status='pending' ORDER BY r.id DESC");$s->execute([':m'=>(int)$member['id']]);$reviews=$s->fetchAll();}catch(Throwable $e){}?>
<div class="settings-card"><h2>Blockiert & stummgeschaltet</h2>
<?php if(!$blocks&&!$mutes):?><p class="muted">Niemand blockiert oder stummgeschaltet.</p><?php endif;?>
<?php foreach($blocks as $r):?><form method="post" class="settings-row"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="privatsphaere"><input type="hidden" name="action" value="unblock"><input type="hidden" name="other_id" value="<?=(int)$r['id']?>"><span>🚫 <?=e($r['display_name'])?> @<?=e($r['username'])?></span><button class="btn btn-small btn-ghost">Entblocken</button></form><?php endforeach;?>
<?php foreach($mutes as $r):?><form method="post" class="settings-row"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="privatsphaere"><input type="hidden" name="action" value="unmute"><input type="hidden" name="other_id" value="<?=(int)$r['id']?>"><span>🔇 <?=e($r['display_name'])?> @<?=e($r['username'])?></span><button class="btn btn-small btn-ghost">Stumm aufheben</button></form><?php endforeach;?>
<h3>Markierungen zur Prüfung</h3><?php if(!$reviews):?><p class="muted">Keine offenen Markierungen.</p><?php endif;?>
<?php foreach($reviews as $r):?><form method="post" class="settings-row"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="privatsphaere"><input type="hidden" name="action" value="tag_review"><input type="hidden" name="review_id" value="<?=(int)$r['id']?>"><span><?=e($r['display_name'])?>: <?=e($r['excerpt'])?></span><span><button class="btn btn-small" name="decision" value="approve">Anzeigen</button> <button class="btn btn-small btn-ghost" name="decision" value="reject">Ablehnen</button></span></form><?php endforeach;?></div>

<?php elseif($tab==='benachrichtigungen'):?>
<div class="settings-card"><h2>Benachrichtigungen</h2><p class="muted">Pro Typ Glocke, E-Mail und Push getrennt. E-Mail/Push nur, wenn Versand/PWA eingerichtet ist.</p>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="benachrichtigungen"><input type="hidden" name="action" value="notify">
<div class="settings-table-wrap"><table class="settings-table"><thead><tr><th>Typ</th><th>Glocke</th><th>E-Mail</th><th>Push</th></tr></thead><tbody>
<?php foreach(notifyTypes101() as $type=>$label):$p=notifyPrefGet((int)$member['id'],$type);?><tr><td><?=e($label)?></td><?php foreach(['bell','email','push'] as $ch):?><td><input type="checkbox" name="<?=$ch?>[<?=$type?>]" value="1" <?=$p[$ch]?'checked':''?> aria-label="<?=e($label.' '.$ch)?>"></td><?php endforeach;?></tr><?php endforeach;?>
</tbody></table></div><button class="btn">Benachrichtigungen speichern</button></form></div>

<?php elseif($tab==='sicherheit'):?>
<div class="settings-card"><h2>Sicherheit</h2><p>Authenticator-2FA: <strong><?=!empty($member['totp_enabled'])?'aktiv':'nicht aktiv'?></strong> · E-Mail-2FA: <strong><?=!empty($member['email_2fa_enabled'])?'aktiv':'nicht aktiv'?></strong></p><p><a class="btn" href="zwei-faktor.php">2FA verwalten</a></p>
<form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="sicherheit"><input type="hidden" name="action" value="password"><h3>Passwort ändern</h3><label>Aktuelles Passwort<input type="password" name="old_password" required autocomplete="current-password"></label><label>Neues Passwort<input type="password" name="new_password" minlength="8" required autocomplete="new-password"></label><label>Wiederholen<input type="password" name="new_password_repeat" minlength="8" required autocomplete="new-password"></label><button class="btn">Passwort ändern</button></form>
<form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="sicherheit"><input type="hidden" name="action" value="email"><h3>E-Mail ändern</h3><label>E-Mail<input type="email" name="email" value="<?=e($member['email'])?>" required></label><button class="btn">E-Mail ändern</button></form></div>
<div class="settings-card"><h2>Sitzungen & Geräte</h2><?php foreach(getUserSessions('member',(int)$member['id']) as $s):?><form method="post" class="settings-row"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="sicherheit"><input type="hidden" name="action" value="session_revoke"><input type="hidden" name="session_id" value="<?=(int)$s['id']?>"><span><?=e(mb_substr((string)$s['user_agent'],0,80))?><br><small class="muted"><?=e((string)$s['ip'])?> · <?=e((string)$s['last_activity'])?><?=(int)$s['id']===(int)($_SESSION['session_record_member']??0)?' · diese Sitzung':''?></small></span><?php if((int)$s['id']!==(int)($_SESSION['session_record_member']??0)):?><button class="btn btn-small btn-ghost">Abmelden</button><?php endif;?></form><?php endforeach;?>
<h3>Login-Verlauf</h3><?php try{$s=$pdo->prepare('SELECT * FROM {login_history} WHERE member_id=:m ORDER BY id DESC LIMIT 20');$s->execute([':m'=>(int)$member['id']]);foreach($s->fetchAll() as $r)echo '<p class="muted small">'.e((string)($r['created_at']??$r['login_at']??'')).' · '.e((string)($r['ip']??'')).' · '.e(mb_substr((string)($r['user_agent']??''),0,70)).'</p>';}catch(Throwable $e){echo '<p class="muted">Kein Verlauf verfügbar.</p>';}?></div>

<?php elseif($tab==='darstellung'):?>
<div class="settings-card"><h2>Darstellung & Barrierefreiheit</h2><form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="darstellung"><input type="hidden" name="action" value="darstellung">
<label>Farbmodus<select name="color_mode"><?php foreach(['auto'=>'Automatisch','light'=>'Hell','dark'=>'Dunkel'] as $k=>$l):?><option value="<?=$k?>" <?=($member['color_mode']??'auto')===$k?'selected':''?>><?=$l?></option><?php endforeach;?></select></label>
<?php if(i18nEnabled()):?><label><?=e(t('settings.language'))?><select name="language"><?php foreach(i18nAllLanguages() as $code=>$row):if(empty($row['active']))continue;?><option value="<?=e($code)?>" <?=currentLang()===$code?'selected':''?>><?=e($row['flag'].' '.$row['name'])?></option><?php endforeach;?></select><small class="muted"><?=e(t('settings.language_hint'))?></small></label><?php endif;?>
<label>Zeitzone<select name="timezone"><?php foreach(['Europe/Berlin','Europe/Vienna','Europe/Zurich','UTC'] as $tz):?><option <?=$settings['timezone']===$tz?'selected':''?>><?=$tz?></option><?php endforeach;?></select></label>
<div class="settings-grid"><label>Datumsformat<select name="date_format"><?php foreach(['d.m.Y','Y-m-d','d/m/Y'] as $f):?><option <?=$settings['date_format']===$f?'selected':''?>><?=$f?></option><?php endforeach;?></select></label>
<label>Zeitformat<select name="time_format"><?php foreach(['H:i'=>'24 Stunden','h:i A'=>'12 Stunden'] as $k=>$l):?><option value="<?=$k?>" <?=$settings['time_format']===$k?'selected':''?>><?=$l?></option><?php endforeach;?></select></label>
<label>Schriftgröße<select name="font_size"><?php foreach(['small'=>'Klein','normal'=>'Normal','large'=>'Groß','xlarge'=>'Sehr groß'] as $k=>$l):?><option value="<?=$k?>" <?=$settings['font_size']===$k?'selected':''?>><?=$l?></option><?php endforeach;?></select></label></div>
<?php checkField('reduce_motion','Bewegung/Animationen reduzieren',$settings['reduce_motion']);checkField('high_contrast','Hoher Kontrast',$settings['high_contrast']);checkField('underline_links','Links unterstreichen',$settings['underline_links']);checkField('show_badges','Badges anzeigen',$settings['show_badges']);checkField('show_level','Level anzeigen',$settings['show_level']);checkField('show_join_date','Beitrittsdatum anzeigen',$settings['show_join_date']);checkField('show_last_seen','Zuletzt online anzeigen',$settings['show_last_seen']);?>
<button class="btn">Darstellung speichern</button></form></div>

<?php elseif($tab==='medien'):?>
<div class="settings-card"><h2>Medien</h2><form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="medien"><input type="hidden" name="action" value="medien">
<?php checkField('autoplay_videos','Videos automatisch abspielen',$settings['autoplay_videos']);checkField('autoplay_clips','Clips automatisch abspielen',$settings['autoplay_clips']);checkField('data_saver','Datensparmodus (weniger Autoplay/Vorschauen)',$settings['data_saver']);?>
<label>Medienqualität<select name="media_quality"><?php foreach(['auto'=>'Automatisch','low'=>'Niedrig','medium'=>'Mittel','high'=>'Hoch'] as $k=>$l):?><option value="<?=$k?>" <?=$settings['media_quality']===$k?'selected':''?>><?=$l?></option><?php endforeach;?></select></label>
<button class="btn">Medien speichern</button></form></div>

<?php elseif($tab==='beitraege'):?>
<div class="settings-card"><h2>Beiträge & Gruppen</h2><form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="beitraege"><input type="hidden" name="action" value="beitraege">
<label>Standard-Zielgruppe Wall<?php audSelect('wall_default_audience',(string)$settings['wall_default_audience']);?></label>
<label>Standard-Zielgruppe Gruppenbeiträge<?php audSelect('group_default_audience',(string)$settings['group_default_audience']);?></label>
<p class="muted">Gruppenbeiträge bleiben zusätzlich durch die jeweilige Gruppe begrenzt. Chaträume erstellt weiterhin nur der Admin im Admin-Panel.</p>
<button class="btn">Standards speichern</button></form></div>

<?php else:?>
<div class="settings-card"><h2>Daten & Konto</h2><p><a class="btn" href="daten-export.php">Meine Daten als JSON exportieren</a></p>
<form method="post" class="settings-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="daten"><input type="hidden" name="action" value="deactivate"><h3>Konto deaktivieren</h3><p class="muted">Profil wird versteckt und Login gesperrt, bis ein Admin es reaktiviert.</p><label>Passwort<input type="password" name="password" required></label><button class="btn btn-ghost">Konto deaktivieren</button></form>
<form method="post" class="settings-form danger"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="tab" value="daten"><input type="hidden" name="action" value="delete"><h3>Konto löschen / anonymisieren</h3><p class="muted">Persönliche Daten und Links werden entfernt, Beiträge bleiben anonym als „Gelöschtes Mitglied“ bestehen.</p><label>Passwort<input type="password" name="password" required></label><label>Bestätigung<input name="confirm" placeholder="LOESCHEN" required></label><button class="btn">Konto endgültig anonymisieren</button></form></div>
<?php endif;?>
</div></section>
<?php include __DIR__.'/includes/footer.php';?>
