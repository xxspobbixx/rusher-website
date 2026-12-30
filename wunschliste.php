<?php
// v10.3.7: Punkte-Shop-Wunschliste wie bei Discord — pro Mitglied,
// im Profil sichtbar (Privatsphäre), andere können Wünsche schenken.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/profile_settings.php';
require_once __DIR__ . '/includes/shop.php';
requireMemberLogin('Bitte einloggen, um Wunschlisten zu sehen.');
$me=currentMember(); if($me===null){header('Location: login.php');exit;}
$username=trim((string)($_GET['user']??''));
$target=$username!==''?getMemberByUsername($username):$me;
if($target===null||(string)($target['status']??'active')!=='active'){http_response_code(404);$pageTitle='Wunschliste nicht gefunden';$active='members';$pageCss=['assets/css/wishlist.css'];include __DIR__.'/includes/header.php';echo '<section class="section"><div class="container narrow"><h1>Wunschliste nicht gefunden.</h1><p class="muted">Dieses Mitglied existiert nicht oder ist nicht aktiv.</p></div></section>';include __DIR__.'/includes/footer.php';exit;}
$isOwner=(int)$me['id']===(int)$target['id'];
if(!$isOwner && !privacyAllows($me,$target,'privacy_wishlist')){
  http_response_code(403);$pageTitle='Wunschliste';$active='members';$pageCss=['assets/css/wishlist.css'];include __DIR__.'/includes/header.php';
  echo '<section class="section"><div class="container narrow"><h1>❤️ Wunschliste</h1><p class="alert alert-error">Diese Wunschliste ist für dich nicht sichtbar.</p><p><a href="profil.php?user='.e(urlencode((string)$target['username'])).'">← Zum Profil</a></p></div></section>';include __DIR__.'/includes/footer.php';exit;
}
$msg='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  csrf_check();$action=(string)($_POST['action']??'');$itemId=(int)($_POST['item_id']??0);
  if($isOwner&&$action==='remove'){$res=shopWishlistToggle((int)$me['id'],$itemId);}
  elseif($isOwner&&$action==='priority'){$res=shopWishlistSetPriority((int)$me['id'],$itemId,(int)($_POST['priority']??2));}
  elseif($isOwner&&$action==='move'){$res=shopWishlistMove((int)$me['id'],$itemId,(string)($_POST['direction']??'down'));}
  elseif(!$isOwner&&$action==='gift'){
    if(!memberCan($me,'shop_kaufen')){$res=['ok'=>false,'error'=>memberCanError($me,'shop_kaufen')];}
    else{$res=shopWishlistGift((int)$me['id'],(int)$target['id'],$itemId);if($res['ok'])$me=currentMember()??$me;}
  }else{$res=['ok'=>false,'error'=>'Diese Aktion ist hier nicht erlaubt.'];}
  if(!empty($res['ok']))$msg=(string)$res['msg'];else$error=(string)($res['error']??'Aktion fehlgeschlagen.');
}
$sort=(string)($_GET['sort']??'priority');if(!in_array($sort,['priority','added','oldest','price_asc','price_desc','name'],true))$sort='priority';
$items=shopWishlistItems((int)$target['id'],$sort,$isOwner);
$open=array_values(array_filter($items,fn($i)=>empty($i['fulfilled_at'])));
$fulfilled=array_values(array_filter($items,fn($i)=>!empty($i['fulfilled_at'])));
$total=array_sum(array_map(fn($i)=>(int)$i['wish_price'],$open));
$pageTitle=$isOwner?'Meine Wunschliste':'Wunschliste von '.$target['display_name'];$active='members';$pageCss=['assets/css/shop.css','assets/css/profile-shop.css','assets/css/wishlist.css'];
include __DIR__.'/includes/header.php';
?>
<section class="section"><div class="container">
<p class="eyebrow"><a href="shop.php">🛒 Punkte-Shop</a> · <a href="profil.php?user=<?=e(urlencode((string)$target['username']))?>">Profil</a></p>
<div class="wishlist-head"><h1>❤️ <?=e($isOwner?'Meine Wunschliste':'Wunschliste von '.$target['display_name'])?> (<?=count($open)?>)</h1>
<div class="wishlist-stats"><span>🎁 <?=count($open)?> offene Wünsche</span><span>🪙 <?=number_format($total,0,',','.')?> Punkte gesamt</span><?php if($isOwner):?><span>✅ <?=count($fulfilled)?> erfüllt</span><?php endif;?><span>Dein Guthaben: <?=number_format((int)($me['points']??0),0,',','.')?></span></div></div>
<?php if($msg):?><p class="alert"><?=e($msg)?></p><?php endif;?><?php if($error):?><p class="alert alert-error"><?=e($error)?></p><?php endif;?>
<nav class="wishlist-sort" aria-label="Wunschliste sortieren"><?php foreach(['priority'=>'🔥 Priorität','added'=>'🆕 Zuletzt hinzugefügt','oldest'=>'⏳ Älteste zuerst','price_asc'=>'🪙 Preis aufsteigend','price_desc'=>'💎 Preis absteigend','name'=>'🔤 Name'] as $k=>$l):?><a class="<?=$sort===$k?'active':''?>" href="wunschliste.php?<?=e(http_build_query(array_filter(['user'=>$isOwner?null:$target['username'],'sort'=>$k])))?>"><?=e($l)?></a><?php endforeach;?></nav>
<?php if($open===[]):?>
<div class="wishlist-empty"><div class="big">🤍</div><h2>Noch keine Wünsche</h2><p class="muted"><?=e($isOwner?'Tippe im Punkte-Shop bei einem Item auf das Herz, dann erscheint es hier und in deinem Profil.':'Hier stehen aktuell keine offenen Wünsche.')?></p><?php if($isOwner):?><p><a class="btn" href="shop.php">Im Punkte-Shop stöbern</a></p><?php endif;?></div>
<?php else:?><div class="wishlist-grid"><?php foreach($open as $it)shopWishlistCardHtml($it,['owner'=>$isOwner,'viewer_points'=>(int)($me['points']??0),'target_username'=>(string)$target['username']]);?></div><?php endif;?>
<?php if($isOwner&&$fulfilled!==[]):?><h2 style="margin-top:34px">✅ Erfüllte Wünsche (<?=count($fulfilled)?>)</h2><div class="wishlist-grid"><?php foreach($fulfilled as $it)shopWishlistCardHtml($it,['owner'=>true]);?></div><?php endif;?>
<?php if($isOwner):?><p class="muted small" style="margin-top:20px">Sichtbarkeit: <a href="einstellungen.php?tab=privatsphaere">Einstellungen → Privatsphäre → Punkte-Shop-Wunschliste</a>. Nur eingeloggte Mitglieder können sie je nach Einstellung sehen und dir Wünsche schenken.</p><?php endif;?>
</div></section>
<?php include __DIR__.'/includes/footer.php'; ?>
