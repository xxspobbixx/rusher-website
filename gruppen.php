<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/groups.php';
requireMemberLogin('Bitte einloggen, um Gruppen zu sehen.');
$me = currentMember(); if ($me === null) { header('Location: login.php'); exit; }
$pdo = getPDO(); $msg=''; $error='';
$pageTitle='Gruppen'; $active='members'; $pageCss=['assets/css/groups.css'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check(); $action=(string)($_POST['action']??'');
    if ($action==='erstellen') {
        if (!memberCan($me,'squad_create')) $error=memberCanError($me,'squad_create');
        else {
            $name=trim((string)($_POST['name']??'')); $game=trim((string)($_POST['spiel']??'')); $desc=trim((string)($_POST['beschreibung']??''));
            $rules=trim((string)($_POST['regeln']??'')); $cat=trim((string)($_POST['kategorie']??'')); $tags=trim((string)($_POST['tags']??''));
            $vis=in_array($_POST['sichtbarkeit']??'', ['public','private','hidden'], true)?$_POST['sichtbarkeit']:'public';
            $join=in_array($_POST['beitritt']??'', ['open','request','invite'], true)?$_POST['beitritt']:'open';
            $max=max(0,min(10000,(int)($_POST['max_mitglieder']??0))); $approval=isset($_POST['post_approval'])?1:0;
            if ($name===''||mb_strlen($name)>100) $error='Bitte eine Gruppennamen angeben (max. 100 Zeichen).';
            elseif (mb_strlen($desc)>2000||mb_strlen($rules)>3000) $error='Beschreibung oder Regeln sind zu lang.';
            elseif (!floodCheck('gruppe_erstellen','member:'.(int)$me['id'],60,1)) $error='Bitte warte eine Minute, bevor du die nächste Gruppe erstellst.';
            else {
                $avatar=groupUploadImage($_FILES['avatar']??[],(int)$me['id'],'avatar');
                $cover=groupUploadImage($_FILES['cover']??[],(int)$me['id'],'cover');
                if (!$avatar['ok']) $error=$avatar['error']; elseif (!$cover['ok']) $error=$cover['error'];
                else {
                    $pdo->prepare('INSERT INTO {squads} (name,game,description,rules,category,tags,visibility,join_mode,post_approval,avatar_path,cover_path,created_by,owner_id,max_members) VALUES (:n,:g,:d,:r,:c,:t,:v,:j,:a,:av,:co,:by,:o,:m)')
                      ->execute([':n'=>$name,':g'=>$game,':d'=>$desc,':r'=>$rules,':c'=>$cat,':t'=>$tags,':v'=>$vis,':j'=>$join,':a'=>$approval,':av'=>$avatar['path'],':co'=>$cover['path'],':by'=>(int)$me['id'],':o'=>(int)$me['id'],':m'=>$max]);
                    $id=(int)$pdo->lastInsertId();
                    $pdo->prepare('UPDATE {squads} SET slug=:s WHERE id=:id')->execute([':s'=>groupSlug($name,$id),':id'=>$id]);
                    $pdo->prepare("INSERT INTO {squad_memberships} (squad_id,member_id,role,status) VALUES (:g,:m,'owner','active')")->execute([':g'=>$id,':m'=>(int)$me['id']]);
                    if (function_exists('v70CheckBadges')) v70CheckBadges((int)$me['id']);
                    header('Location: gruppe.php?id='.$id); exit;
                }
            }
        }
    } elseif ($action==='einladung_annehmen' || $action==='einladung_ablehnen') {
        $gid=(int)($_POST['gruppe_id']??0);
        $st=$pdo->prepare("SELECT * FROM {squad_invites} WHERE squad_id=:g AND member_id=:m AND status='pending' LIMIT 1"); $st->execute([':g'=>$gid,':m'=>(int)$me['id']]);
        if ($st->fetch()) {
            if ($action==='einladung_annehmen') {
                $pdo->prepare("INSERT INTO {squad_memberships} (squad_id,member_id,role,status) VALUES (:g,:m,'member','active') ON DUPLICATE KEY UPDATE status='active'")->execute([':g'=>$gid,':m'=>(int)$me['id']]);
                $pdo->prepare("UPDATE {squad_invites} SET status='accepted' WHERE squad_id=:g AND member_id=:m")->execute([':g'=>$gid,':m'=>(int)$me['id']]);
                groupSyncChatMembers($gid); header('Location: gruppe.php?id='.$gid); exit;
            }
            $pdo->prepare("UPDATE {squad_invites} SET status='declined' WHERE squad_id=:g AND member_id=:m")->execute([':g'=>$gid,':m'=>(int)$me['id']]);
            $msg='Einladung abgelehnt.';
        }
    }
}
$q=trim((string)($_GET['q']??'')); $tab=in_array($_GET['tab']??'', ['meine','entdecken','einladungen'], true)?$_GET['tab']:'entdecken';
$where=[];$params=[];
if ($tab==='meine') { $where[]="EXISTS(SELECT 1 FROM {squad_memberships} mine WHERE mine.squad_id=s.id AND mine.member_id=:me AND mine.status='active')"; $params[':me']=(int)$me['id']; }
else { $where[]="(s.visibility='public' OR EXISTS(SELECT 1 FROM {squad_memberships} mine WHERE mine.squad_id=s.id AND mine.member_id=:me AND mine.status='active'))"; $params[':me']=(int)$me['id']; }
if ($q!=='') { $where[]='(s.name LIKE :q OR s.description LIKE :q OR s.game LIKE :q OR s.category LIKE :q OR s.tags LIKE :q)'; $params[':q']='%'.$q.'%'; }
$sql='SELECT s.*,o.username owner_username,o.display_name owner_display,(SELECT COUNT(*) FROM {squad_memberships} sm WHERE sm.squad_id=s.id AND sm.status=\'active\') member_count,(SELECT role FROM {squad_memberships} mine WHERE mine.squad_id=s.id AND mine.member_id=:me2 AND mine.status=\'active\' LIMIT 1) my_role FROM {squads} s JOIN {members} o ON o.id=COALESCE(NULLIF(s.owner_id,0),s.created_by) WHERE '.implode(' AND ',$where).' ORDER BY s.updated_at DESC,s.id DESC LIMIT 100';
$params[':me2']=(int)$me['id'];
try{$st=$pdo->prepare($sql);$st->execute($params);$groups=array_values(array_filter($st->fetchAll(),fn($g)=>!empty($g['my_role'])||privacyAllows($me,['id'=>(int)($g['owner_id']?:$g['created_by']),'status'=>'active'],'privacy_groups')));}catch(Throwable $ex){$groups=[];$error='Gruppen konnten nicht geladen werden. Bitte Update/Repair ausführen.';}
$invites=[];
try{$st=$pdo->prepare("SELECT i.*,s.name,s.description,m.display_name inviter FROM {squad_invites} i JOIN {squads} s ON s.id=i.squad_id JOIN {members} m ON m.id=i.invited_by WHERE i.member_id=:m AND i.status='pending' ORDER BY i.created_at DESC");$st->execute([':m'=>(int)$me['id']]);$invites=$st->fetchAll();}catch(Throwable $ex){}
include __DIR__.'/includes/header.php';
?>
<section class="section groups-page"><div class="container">
<p class="eyebrow">Community · Nur für Mitglieder</p><h1>Gruppen</h1>
<p class="muted">Deine Gruppen, neue Communitys und Einladungen an einem Ort.</p>
<?php if($msg):?><p class="alert"><?=e($msg)?></p><?php endif;?><?php if($error):?><p class="alert alert-error"><?=e($error)?></p><?php endif;?>
<nav class="group-tabs"><a class="<?=$tab==='entdecken'?'active':''?>" href="gruppen.php?tab=entdecken">Entdecken</a><a class="<?=$tab==='meine'?'active':''?>" href="gruppen.php?tab=meine">Meine Gruppen</a><a class="<?=$tab==='einladungen'?'active':''?>" href="gruppen.php?tab=einladungen">Einladungen<?php if($invites):?> (<?=count($invites)?>)<?php endif;?></a></nav>
<form method="get" class="group-search"><input type="hidden" name="tab" value="<?=e($tab)?>"><input type="search" name="q" value="<?=e($q)?>" placeholder="Gruppen suchen: Name, Spiel, Kategorie, Tags"><button class="btn">Suchen</button></form>
<?php if($tab==='einladungen'):?>
 <?php if(!$invites):?><p class="muted">Keine offenen Einladungen.</p><?php endif;?>
 <?php foreach($invites as $inv):?><article class="card group-card"><h3><?=e($inv['name'])?></h3><p><?=e($inv['description'])?></p><p class="muted small">Eingeladen von <?=e($inv['inviter'])?></p>
 <form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="gruppe_id" value="<?=(int)$inv['squad_id']?>"><button class="btn btn-small" name="action" value="einladung_annehmen">Annehmen</button><button class="btn btn-small btn-ghost" name="action" value="einladung_ablehnen">Ablehnen</button></form></article><?php endforeach;?>
<?php else:?>
<div class="group-grid">
<?php foreach($groups as $g):?><article class="card group-card">
 <?php if(!empty($g['cover_path'])):?><img class="group-card-cover" src="<?=e($g['cover_path'])?>" alt=""><?php endif;?>
 <div class="group-card-head"><?php if(!empty($g['avatar_path'])):?><img class="group-avatar" src="<?=e($g['avatar_path'])?>" alt=""><?php else:?><span class="group-avatar group-avatar-fallback">👥</span><?php endif;?><div><h3><a href="gruppe.php?id=<?=(int)$g['id']?>"><?=e($g['name'])?></a></h3><p class="muted small"><?=e(groupVisibilityLabel((string)$g['visibility']))?> · <?=(int)$g['member_count']?> Mitglieder<?php if($g['my_role']):?> · <?=e(groupRoleLabel((string)$g['my_role']))?><?php endif;?></p></div></div>
 <?php if($g['description']):?><p><?=e(mb_substr((string)$g['description'],0,220))?></p><?php endif;?>
 <p class="muted small"><?=e($g['category']?:($g['game']?:'Community'))?> · Besitzer: <?=e($g['owner_display'])?></p>
 <a class="btn btn-small" href="gruppe.php?id=<?=(int)$g['id']?>">Gruppe öffnen</a></article><?php endforeach;?>
</div>
<?php if(!$groups):?><p class="muted">Keine Gruppen gefunden.</p><?php endif;?>
<?php endif;?>
<details class="card group-create"><summary><strong>Neue Gruppe erstellen</strong></summary>
<?php if(memberCan($me,'squad_create')):?><form method="post" enctype="multipart/form-data" class="form-block">
<input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="erstellen">
<label>Gruppenname *<input name="name" maxlength="100" required></label>
<label>Kategorie<input name="kategorie" maxlength="80" placeholder="Gaming, Coding, Streaming …"></label>
<label>Spiel / Thema<input name="spiel" maxlength="100"></label>
<label>Tags<input name="tags" maxlength="255" placeholder="minecraft, community, events"></label>
<label>Beschreibung<textarea name="beschreibung" rows="3" maxlength="2000"></textarea></label>
<label>Gruppenregeln<textarea name="regeln" rows="3" maxlength="3000"></textarea></label>
<label>Sichtbarkeit<select name="sichtbarkeit"><option value="public">Öffentlich – Mitglieder sehen Inhalte</option><option value="private">Privat – nur Mitglieder sehen Inhalte</option><option value="hidden">Versteckt – nur Mitglieder/Eingeladene finden sie</option></select></label>
<label>Beitritt<select name="beitritt"><option value="open">Offen</option><option value="request">Anfrage mit Freigabe</option><option value="invite">Nur Einladung</option></select></label>
<label>Max. Mitglieder (0 = unbegrenzt)<input type="number" name="max_mitglieder" min="0" max="10000" value="0"></label>
<label>Gruppenbild<input type="file" name="avatar" accept="image/*"></label>
<label>Titelbild<input type="file" name="cover" accept="image/*"></label>
<label class="check"><input type="checkbox" name="post_approval" value="1"> Beiträge erst nach Freigabe anzeigen</label>
<button class="btn">Gruppe erstellen</button></form><?php else:?><p class="alert alert-error"><?=e(memberCanError($me,'squad_create'))?></p><?php endif;?>
</details>
</div></section>
<?php include __DIR__.'/includes/footer.php'; ?>
