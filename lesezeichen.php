<?php
declare(strict_types=1);
require_once __DIR__.'/includes/member_auth.php';
require_once __DIR__.'/includes/forum.php';
requireMemberLogin('Bitte einloggen, um deine Lesezeichen zu sehen.');
$me=currentMember();if($me===null){header('Location: login.php');exit;}
$pdo=getPDO();$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();$type=(string)($_POST['typ']??'');$id=(int)($_POST['id']??0);
 try{
  if($type==='wall')$pdo->prepare('DELETE FROM {wall_saved} WHERE member_id=:m AND post_id=:id')->execute([':m'=>(int)$me['id'],':id'=>$id]);
  elseif($type==='forum')$pdo->prepare('DELETE FROM {forum_bookmarks} WHERE member_id=:m AND topic_id=:id')->execute([':m'=>(int)$me['id'],':id'=>$id]);
  elseif($type==='clip')$pdo->prepare('DELETE FROM {clip_saves} WHERE member_id=:m AND clip_id=:id')->execute([':m'=>(int)$me['id'],':id'=>$id]);
  $msg='Lesezeichen entfernt.';
 }catch(Throwable $ex){$msg='Lesezeichen konnte nicht entfernt werden.';}
}
$filter=in_array($_GET['typ']??'', ['alle','wall','forum','clips'],true)?$_GET['typ']:'alle';
$items=[];
try{$st=$pdo->prepare("SELECT 'wall' typ,w.id,w.member_id autor_id,w.audience,w.content titel,w.created_at datum,s.created_at gespeichert,m.display_name autor FROM {wall_saved} s JOIN {wall_posts} w ON w.id=s.post_id JOIN {members} m ON m.id=w.member_id WHERE s.member_id=:m AND w.status='visible'");$st->execute([':m'=>(int)$me['id']]);$items=array_merge($items,array_values(array_filter($st->fetchAll(),fn($r)=>canViewAuthorContent($me,(int)$r['autor_id'],'privacy_posts',(string)($r['audience']??'members')))));}catch(Throwable $ex){}
try{$st=$pdo->prepare("SELECT 'forum' typ,t.id,t.member_id autor_id,t.category_id,t.title titel,t.created_at datum,b.created_at gespeichert,m.display_name autor FROM {forum_bookmarks} b JOIN {forum_topics} t ON t.id=b.topic_id JOIN {members} m ON m.id=t.member_id WHERE b.member_id=:m AND t.status<>'hidden' AND COALESCE(t.is_archived,0)=0");$st->execute([':m'=>(int)$me['id']]);$rows=$st->fetchAll();foreach($rows as $r){$cs=$pdo->prepare('SELECT * FROM {forum_categories} WHERE id=:id');$cs->execute([':id'=>(int)$r['category_id']]);$cat=$cs->fetch();if($cat&&forumCategoryCan($me,$cat,'read')&&canViewAuthorContent($me,(int)$r['autor_id'],'privacy_posts'))$items[]=$r;}}catch(Throwable $ex){}
try{$st=$pdo->prepare("SELECT 'clip' typ,c.id,c.member_id autor_id,c.title titel,c.created_at datum,s.created_at gespeichert,m.display_name autor FROM {clip_saves} s JOIN {clips} c ON c.id=s.clip_id JOIN {members} m ON m.id=c.member_id WHERE s.member_id=:m AND c.visible=1");$st->execute([':m'=>(int)$me['id']]);$items=array_merge($items,privacyFilterRows($me,$st->fetchAll(),'autor_id','privacy_posts'));}catch(Throwable $ex){}
usort($items,fn($a,$b)=>strcmp((string)$b['gespeichert'],(string)$a['gespeichert']));
if($filter!=='alle')$items=array_values(array_filter($items,fn($i)=>$i['typ']===($filter==='clips'?'clip':$filter)));
$pageTitle='Lesezeichen';$active='members';include __DIR__.'/includes/header.php';
?>
<section class="section"><div class="container narrow"><p class="eyebrow">Mein Bereich</p><h1>Lesezeichen</h1><p class="muted">Gespeicherte Wall-Beiträge, Forum-Themen und Clips an einem Ort.</p>
<?php if($msg):?><p class="alert"><?=e($msg)?></p><?php endif;?>
<nav class="group-tabs" style="display:flex;gap:8px;flex-wrap:wrap"><?php foreach(['alle'=>'Alle','wall'=>'Wall','forum'=>'Forum','clips'=>'Clips'] as $k=>$l):?><a class="btn btn-small <?=$filter===$k?'':'btn-ghost'?>" href="lesezeichen.php?typ=<?=$k?>"><?=$l?></a><?php endforeach;?></nav>
<?php foreach($items as $i):$url=$i['typ']==='wall'?'wall.php?id='.(int)$i['id']:($i['typ']==='forum'?'forum-thema.php?id='.(int)$i['id']:'clips.php?clip='.(int)$i['id']);?>
<article class="card"><p class="eyebrow"><?=e(strtoupper((string)$i['typ']))?> · <?=e($i['autor'])?> · gespeichert <?=e(formatDate($i['gespeichert']))?></p>
<h3><a href="<?=e($url)?>"><?=e(mb_substr((string)($i['titel']?:'Ohne Titel'),0,180))?></a></h3>
<form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="typ" value="<?=e($i['typ'])?>"><input type="hidden" name="id" value="<?=(int)$i['id']?>"><button class="btn btn-small btn-ghost">Lesezeichen entfernen</button></form></article>
<?php endforeach;?><?php if(!$items):?><p class="muted">Noch keine Lesezeichen in dieser Kategorie.</p><?php endif;?>
</div></section><?php include __DIR__.'/includes/footer.php';?>
