<?php
declare(strict_types=1);
// v10.1.0: Zentrales Profil-/Einstellungszentrum + granularer Datenschutz.

function profileSettingsDefaults(): array {
    return [
        'privacy_profile'=>'members','privacy_fields'=>'members','privacy_friends'=>'friends',
        'privacy_posts'=>'members','privacy_photos'=>'members','privacy_groups'=>'members',
        'privacy_activity'=>'friends','privacy_online'=>'members','privacy_search'=>'members','privacy_wishlist'=>'members',
        'who_message'=>'members','who_friend'=>'members','who_comment'=>'members',
        'tag_review'=>1,'mention_review'=>0,'allow_tags'=>'friends','allow_mentions'=>'members',
        'language'=>'de','timezone'=>'Europe/Berlin','date_format'=>'d.m.Y','time_format'=>'H:i',
        'font_size'=>'normal','reduce_motion'=>0,'high_contrast'=>0,'underline_links'=>0,
        'autoplay_videos'=>0,'autoplay_clips'=>0,'media_quality'=>'auto','data_saver'=>0,
        'wall_default_audience'=>'members','group_default_audience'=>'members',
        'profile_sections'=>'about,featured,wishlist,friends,groups,badges,photos,activity',
        'hidden_sections'=>'','featured_friends'=>'','featured_groups'=>'','featured_photos'=>'',
        'show_badges'=>1,'show_level'=>1,'show_join_date'=>1,'show_last_seen'=>1,
    ];
}
function profileSettingsEnsureTables(): void {
    static $done=false; if($done)return; $done=true;
    try{$pdo=getPDO();
        $pdo->exec("CREATE TABLE IF NOT EXISTS {member_settings} (member_id INT UNSIGNED PRIMARY KEY, settings_json LONGTEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {member_profile_details} (member_id INT UNSIGNED PRIMARY KEY, location VARCHAR(120) NOT NULL DEFAULT '', website_url VARCHAR(500) NOT NULL DEFAULT '', birthday DATE NULL, gender VARCHAR(60) NOT NULL DEFAULT '', pronouns VARCHAR(60) NOT NULL DEFAULT '', interests VARCHAR(500) NOT NULL DEFAULT '', platforms VARCHAR(255) NOT NULL DEFAULT '', kick_url VARCHAR(500) NOT NULL DEFAULT '', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {member_mutes} (muter_id INT UNSIGNED NOT NULL, muted_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(muter_id,muted_id), INDEX idx_muted(muted_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {member_tag_reviews} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, actor_id INT UNSIGNED NOT NULL, kind ENUM('tag','mention') NOT NULL, context VARCHAR(80) NOT NULL DEFAULT '', related_id INT UNSIGNED NOT NULL DEFAULT 0, excerpt VARCHAR(255) NOT NULL DEFAULT '', status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL, INDEX idx_tag_member(member_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {member_username_history} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, member_id INT UNSIGNED NOT NULL, old_username VARCHAR(20) NOT NULL, new_username VARCHAR(20) NOT NULL, changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_username_member(member_id,changed_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }catch(Throwable $e){}
}
function profileSettingsGet(int $memberId): array {
    $cache=&$GLOBALS['profileSettingsCache']; if(!is_array($cache))$cache=[]; if(isset($cache[$memberId]))return $cache[$memberId];
    profileSettingsEnsureTables(); $out=profileSettingsDefaults();
    try{$s=getPDO()->prepare('SELECT settings_json FROM {member_settings} WHERE member_id=:m');$s->execute([':m'=>$memberId]);$j=$s->fetchColumn();$a=is_string($j)?json_decode($j,true):null;if(is_array($a))$out=array_merge($out,array_intersect_key($a,$out));else{$l=getPDO()->prepare('SELECT profile_visibility,is_public,invisible_mode FROM {members} WHERE id=:m');$l->execute([':m'=>$memberId]);$lr=$l->fetch();if(is_array($lr)){$vis=(string)($lr['profile_visibility']??'members');$out['privacy_profile']=$vis==='private'||empty($lr['is_public'])?'only_me':($vis==='friends'?'friends':'members');if(!empty($lr['invisible_mode']))$out['privacy_online']='only_me';}}}catch(Throwable $e){}
    return $cache[$memberId]=$out;
}
function profileSettingsSave(int $memberId,array $values): array {
    profileSettingsEnsureTables(); $cur=profileSettingsGet($memberId); $aud=['public','members','friends','only_me'];
    foreach($values as $k=>$v){ if(!array_key_exists($k,$cur))continue;
        if(str_starts_with($k,'privacy_')||str_starts_with($k,'who_')||str_starts_with($k,'allow_')||str_ends_with($k,'_audience')) $v=in_array($v,$aud,true)?$v:$cur[$k];
        elseif(is_int($cur[$k])) $v=!empty($v)?1:0;
        else $v=mb_substr(trim((string)$v),0,1000);
        $cur[$k]=$v;
    }
    // Privacy floor: member content never public for guests on this site.
    foreach(['privacy_profile','privacy_fields','privacy_friends','privacy_posts','privacy_photos','privacy_groups','privacy_activity','privacy_online','privacy_search','privacy_wishlist','wall_default_audience'] as $k){ if($cur[$k]==='public')$cur[$k]='members'; }
    $pdo=getPDO();$pdo->prepare('INSERT INTO {member_settings}(member_id,settings_json) VALUES(:m,:j) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json)')->execute([':m'=>$memberId,':j'=>json_encode($cur,JSON_UNESCAPED_UNICODE)]);
    $GLOBALS['profileSettingsCache'][$memberId]=$cur;
    return $cur;
}
function profileDetailsGet(int $memberId): array {
    profileSettingsEnsureTables();$d=['location'=>'','website_url'=>'','birthday'=>'','gender'=>'','pronouns'=>'','interests'=>'','platforms'=>'','kick_url'=>''];
    try{$s=getPDO()->prepare('SELECT * FROM {member_profile_details} WHERE member_id=:m');$s->execute([':m'=>$memberId]);$r=$s->fetch();if(is_array($r))$d=array_merge($d,array_intersect_key($r,$d));}catch(Throwable $e){}
    return $d;
}
function profileDetailsSave(int $memberId,array $v): void {
    profileSettingsEnsureTables();$d=profileDetailsGet($memberId);
    foreach($d as $k=>$_){ if(array_key_exists($k,$v))$d[$k]=trim((string)$v[$k]); }
    foreach(['website_url','kick_url'] as $k){ if($d[$k]!==''&&!preg_match('#^https?://#i',$d[$k]))$d[$k]='https://'.$d[$k]; if($d[$k]!==''&&filter_var($d[$k],FILTER_VALIDATE_URL)===false)$d[$k]=''; }
    if($d['birthday']!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$d['birthday']))$d['birthday']='';
    $pdo=getPDO();$pdo->prepare('INSERT INTO {member_profile_details}(member_id,location,website_url,birthday,gender,pronouns,interests,platforms,kick_url) VALUES(:m,:location,:website_url,:birthday,:gender,:pronouns,:interests,:platforms,:kick_url) ON DUPLICATE KEY UPDATE location=VALUES(location),website_url=VALUES(website_url),birthday=VALUES(birthday),gender=VALUES(gender),pronouns=VALUES(pronouns),interests=VALUES(interests),platforms=VALUES(platforms),kick_url=VALUES(kick_url)')
      ->execute([':m'=>$memberId,':location'=>mb_substr($d['location'],0,120),':website_url'=>mb_substr($d['website_url'],0,500),':birthday'=>$d['birthday']?:null,':gender'=>mb_substr($d['gender'],0,60),':pronouns'=>mb_substr($d['pronouns'],0,60),':interests'=>mb_substr($d['interests'],0,500),':platforms'=>mb_substr($d['platforms'],0,255),':kick_url'=>mb_substr($d['kick_url'],0,500)]);
}
function audienceAllows(?array $viewer,array $target,string $audience): bool {
    if($viewer!==null&&(int)$viewer['id']===(int)$target['id'])return true;
    if(($target['status']??'active')!=='active')return false;
    if($viewer!==null&&isBlockedBetween((int)$viewer['id'],(int)$target['id']))return false;
    return match($audience){'public','members'=>$viewer!==null,'friends'=>$viewer!==null&&isFriend((int)$viewer['id'],(int)$target['id']),'only_me'=>false,default=>false};
}
function privacyAllows(?array $viewer,array $target,string $key): bool {
    $s=profileSettingsGet((int)$target['id']);return audienceAllows($viewer,$target,(string)($s[$key]??'members'));
}
function isMutedBy(int $memberId,int $otherId): bool {profileSettingsEnsureTables();try{$s=getPDO()->prepare('SELECT COUNT(*) FROM {member_mutes} WHERE muter_id=:a AND muted_id=:b');$s->execute([':a'=>$memberId,':b'=>$otherId]);return (int)$s->fetchColumn()>0;}catch(Throwable $e){return false;}}
function interactionAllows(array $actor,array $target,string $key): bool {return audienceAllows($actor,$target,(string)(profileSettingsGet((int)$target['id'])[$key]??'members'));}

function canViewAuthorContent(?array $viewer,int $authorId,string $privacyKey='privacy_posts',?string $audience=null): bool {
    if($viewer!==null&&(int)$viewer['id']===$authorId)return true;
    if($viewer===null)return false;
    if(isBlockedBetween((int)$viewer['id'],$authorId)||isMutedBy((int)$viewer['id'],$authorId))return false;
    $author=['id'=>$authorId,'status'=>'active'];
    if($audience!==null&&!audienceAllows($viewer,$author,$audience))return false;
    return privacyAllows($viewer,$author,$privacyKey);
}
function privacyFilterRows(?array $viewer,array $rows,string $authorKey='member_id',string $privacyKey='privacy_posts',?string $audienceKey=null): array {
    return array_values(array_filter($rows,fn($r)=>canViewAuthorContent($viewer,(int)($r[$authorKey]??0),$privacyKey,$audienceKey!==null?(string)($r[$audienceKey]??'members'):null)));
}
function canViewWallPostRow(?array $viewer,array $post): bool {
    if(($post['status']??'visible')!=='visible'&&($viewer===null||(int)$viewer['id']!==(int)($post['member_id']??0)))return false;
    return canViewAuthorContent($viewer,(int)($post['member_id']??0),'privacy_posts',(string)($post['audience']??'members'));
}
function mentionAllowed(array $actor,array $target): bool {return interactionAllows($actor,$target,'allow_mentions')&&!isMutedBy((int)$target['id'],(int)$actor['id']);}
function onlineVisibleTo(?array $viewer,array $target): bool {return privacyAllows($viewer,$target,'privacy_online')&&empty($target['invisible_mode']);}
function searchVisibleTo(?array $viewer,array $target): bool {return $viewer!==null&&((int)$viewer['id']===(int)$target['id']||privacyAllows($viewer,$target,'privacy_search'));}
function profileSections(array $settings): array {
    $all=['about','featured','wishlist','friends','groups','badges','photos','activity'];
    $order=array_values(array_filter(array_map('trim',explode(',',(string)$settings['profile_sections'])),fn($x)=>in_array($x,$all,true)));
    foreach($all as $x)if(!in_array($x,$order,true))$order[]=$x;
    $hidden=array_filter(array_map('trim',explode(',',(string)$settings['hidden_sections'])));
    return array_values(array_diff($order,$hidden));
}
function notifyChannels(): array {return ['bell','email','push'];}
function notifyTypes101(): array {return [
 'friend_request'=>'Freundschaftsanfragen','friend_accepted'=>'Freundschaft angenommen','private_message'=>'Private Nachrichten','follow'=>'Neue Follower',
 'wall_like'=>'Wall-Likes','wall_comment'=>'Wall-Kommentare','wall_repost'=>'Wall-Reposts','comment_like'=>'Kommentar-Likes','story_reaction'=>'Story-Reaktionen',
 'forum_reply'=>'Forum-Antworten','forum_mention'=>'Forum-Erwähnungen','forum_group_mention'=>'Forum-Gruppen-Erwähnungen','chat_mention'=>'Chat-Erwähnungen','group_message'=>'Gruppen-Nachrichten',
 'group_invite'=>'Gruppen-Einladungen','group_request'=>'Gruppen-Anfragen','group_post'=>'Gruppen-Beiträge','group_comment'=>'Gruppen-Kommentare','group_role'=>'Gruppen-Rollen',
 'gallery_like'=>'Galerie-Likes','gallery_comment'=>'Galerie-Kommentare','event_reminder'=>'Event-Erinnerungen','event_waitlist'=>'Event-Warteliste','giveaway_win'=>'Gewinnspiele','competition'=>'Wettbewerbe','poll'=>'Umfragen',
 'badge'=>'Badges','streak'=>'Login-Serie','wheel'=>'Glücksrad','shop_gift'=>'Shop-Geschenke','ticket_reply'=>'Ticket-Antworten','feedback_status'=>'Feedback-Status','profile_answer'=>'Profil-Antworten',
 'apk_approved'=>'Store-Freigaben','quiz_approved'=>'Quiz-Freigaben','store_update'=>'Store-Updates','store_review'=>'Store-Bewertungen','moderation_warning'=>'Moderations-Hinweise','pet_care'=>'Haustier-Pflege','system'=>'System'];}
function notifyPrefGet(int $memberId,string $type): array {
    $out=['bell'=>1,'email'=>0,'push'=>1];
    try{$s=getPDO()->prepare('SELECT enabled,email_enabled,push_enabled FROM {member_notify_prefs} WHERE member_id=:m AND type=:t');$s->execute([':m'=>$memberId,':t'=>$type]);$r=$s->fetch();if($r)$out=['bell'=>(int)$r['enabled'],'email'=>(int)($r['email_enabled']??0),'push'=>(int)($r['push_enabled']??1)];}catch(Throwable $e){try{$s=getPDO()->prepare('SELECT enabled FROM {member_notify_prefs} WHERE member_id=:m AND type=:t');$s->execute([':m'=>$memberId,':t'=>$type]);$r=$s->fetch();if($r)$out['bell']=(int)$r['enabled'];}catch(Throwable $e2){}}
    return $out;
}
function notifyChannelEnabled(int $memberId,string $type,string $channel): bool {$p=notifyPrefGet($memberId,$type);return !empty($p[$channel]);}
function recordMentionReviews(string $text,array $actor,string $context,int $relatedId): void {
 profileSettingsEnsureTables(); if(!preg_match_all('/@([A-Za-z0-9_-]{3,20})/',$text,$m))return;
 foreach(array_unique($m[1]) as $username){try{$s=getPDO()->prepare("SELECT * FROM {members} WHERE username=:u AND status='active'");$s->execute([':u'=>$username]);$t=$s->fetch();if(!$t||(int)$t['id']===(int)$actor['id'])continue;$set=profileSettingsGet((int)$t['id']);if(!audienceAllows($actor,$t,(string)$set['allow_mentions']))continue;if(!empty($set['mention_review'])||!empty($set['tag_review']))getPDO()->prepare('INSERT INTO {member_tag_reviews}(member_id,actor_id,kind,context,related_id,excerpt) VALUES(:m,:a,:k,:c,:r,:e)')->execute([':m'=>(int)$t['id'],':a'=>(int)$actor['id'],':k'=>'mention',':c'=>$context,':r'=>$relatedId,':e'=>mb_substr($text,0,255)]);}catch(Throwable $e){}}
}
function memberDateFormat(?string $date,?array $viewer=null): string {if(!$date)return ''; $ts=strtotime($date);if(!$ts)return ''; $set=$viewer?profileSettingsGet((int)$viewer['id']):profileSettingsDefaults(); try{$tz=new DateTimeZone($set['timezone']);}catch(Throwable $e){$tz=new DateTimeZone('Europe/Berlin');} return (new DateTimeImmutable('@'.$ts))->setTimezone($tz)->format($set['date_format'].' '.$set['time_format']);}
