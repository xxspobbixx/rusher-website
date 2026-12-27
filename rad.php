<?php
// v10.2.0 Glücksrad: robustes SVG, 8 gleiche 45°-Segmente,
// Punkte-/Item-/Secret-Geschenk-Preise, Animation landet exakt.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
require_once __DIR__ . '/includes/wheel.php';
requireMemberLogin('Bitte einloggen, um das Glücksrad zu drehen.');
$me=currentMember(); if($me===null){header('Location: login.php');exit;}
$pageTitle='Glücksrad';$active='members';$msg='';$error='';$spin=null;
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();if((string)($_POST['action']??'')==='drehen'){$res=wheelSpin102((int)$me['id']);if($res['ok']){$spin=$res;$msg=$res['msg'];$me=currentMember()??$me;}else $error=$res['error'];}}
$canSpin=v70CanSpinToday((int)$me['id']);
$segments=wheelSegments102();
$wheelTarget=$spin!==null?(int)$spin['segment_index']:null;
if($wheelTarget===null&&!$canSpin){try{$s=getPDO()->prepare('SELECT segment_index FROM {wheel_spins} WHERE member_id=:m AND DATE(created_at)=CURDATE() ORDER BY id DESC LIMIT 1');$s->execute([':m'=>(int)$me['id']]);$v=$s->fetchColumn();$wheelTarget=$v===false||$v===null?null:(int)$v;}catch(Throwable $e){}}
$wheelFinalDeg=$wheelTarget===null?0:(360-$wheelTarget*45)%360;
$history=wheelHistory102((int)$me['id'],10);
include __DIR__.'/includes/header.php';
?>
<section class="section"><div class="container narrow">
<p class="eyebrow">Gamification · Nur für Mitglieder</p><h1>🎡 Glücksrad</h1>
<p class="muted">Ein Dreh pro Tag — Punkte, Shop-Items, limitierte Items oder das <strong>Secret Geschenk</strong>. Dein Guthaben: <strong><?= (int)($me['points']??0) ?> Punkte</strong>.</p>
<?php if($msg!==''):?><p class="alert" id="wheelMsg" <?= $spin!==null?'hidden':'' ?>><?=e($msg)?></p><?php endif;?>
<?php if($error!==''):?><p class="alert alert-error"><?=e($error)?></p><?php endif;?>
<div class="wheel-wrap">
<svg class="wheel-svg" id="wheel" viewBox="0 0 400 400" role="img" aria-label="Glücksrad mit 8 gleich großen Segmenten" style="transform:rotate(<?= $spin===null?$wheelFinalDeg:0 ?>deg)">
<?php foreach($segments as $i=>$seg):
 $a1=deg2rad(-90-22.5+$i*45);$a2=deg2rad(-90+22.5+$i*45);$am=deg2rad(-90+$i*45);
 $x1=200+190*cos($a1);$y1=200+190*sin($a1);$x2=200+190*cos($a2);$y2=200+190*sin($a2);
 $lx=200+122*cos($am);$ly=200+122*sin($am);
 $words=explode(' ',(string)$seg['label']);$line1=implode(' ',array_slice($words,0,2));$line2=implode(' ',array_slice($words,2));
?>
<path d="M200 200 L<?=round($x1,2)?> <?=round($y1,2)?> A190 190 0 0 1 <?=round($x2,2)?> <?=round($y2,2)?> Z" fill="<?=e((string)$seg['color'])?>" stroke="#fff" stroke-width="3"/>
<text x="<?=round($lx,2)?>" y="<?=round($ly-8,2)?>" text-anchor="middle" class="wheel-svg-icon"><?=e((string)$seg['icon'])?></text>
<text x="<?=round($lx,2)?>" y="<?=round($ly+16,2)?>" text-anchor="middle" class="wheel-svg-label"><?=e($line1)?></text>
<?php if($line2!==''):?><text x="<?=round($lx,2)?>" y="<?=round($ly+34,2)?>" text-anchor="middle" class="wheel-svg-label"><?=e($line2)?></text><?php endif;?>
<?php endforeach;?>
<circle cx="200" cy="200" r="38" fill="#fff" stroke="#e5e7eb" stroke-width="5"/>
<text x="200" y="212" text-anchor="middle" font-size="30">🎡</text>
</svg>
<div class="wheel-pointer" aria-hidden="true">▼</div>
</div>
<?php if($canSpin):?>
<form method="post" action="rad.php" id="wheelForm" class="form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="drehen"><button class="btn" type="submit" id="spinBtn">Jetzt drehen (1x pro Tag)</button></form>
<script>document.getElementById('wheelForm').addEventListener('submit',function(){document.getElementById('spinBtn').disabled=true;});</script>
<?php else:?><p class="alert">Du hast heute schon gedreht — morgen gibt es den nächsten Dreh.</p><?php endif;?>
<?php if($spin!==null):?>
<div class="wheel-reveal" id="wheelReveal" hidden role="dialog" aria-modal="true" aria-label="Glücksrad Gewinn">
 <div class="wheel-reveal-card"><div class="wheel-reveal-icon"><?=!empty($spin['is_secret'])?'🎁':($spin['kind']==='item'?'🎁':($spin['kind']==='voucher'?'🎟️':'🪙'))?></div>
 <h2><?=!empty($spin['is_secret'])?'Secret Geschenk enthüllt!':'Du hast gewonnen!'?></h2>
 <p><strong><?=e((string)$spin['label'])?></strong></p>
 <?php if(!empty($spin['voucher_code'])):?><p>Gutschein-Code: <code><?=e((string)$spin['voucher_code'])?></code> — im <a href="shop.php">Punkte-Shop</a> beim Kauf eingeben.</p><?php endif;?>
 <?php if($spin['kind']==='item'):?><p>Das Item liegt in deinem <a href="inventar.php">Inventar</a>.</p><?php endif;?>
 <button class="btn" type="button" id="wheelRevealClose">Super!</button></div>
</div>
<script>
(function(){var wheel=document.getElementById('wheel');var finalDeg=<?=$wheelFinalDeg?>;
requestAnimationFrame(function(){requestAnimationFrame(function(){wheel.style.transform='rotate('+(5*360+finalDeg)+'deg)';});});
setTimeout(function(){var m=document.getElementById('wheelMsg');if(m)m.hidden=false;var r=document.getElementById('wheelReveal');if(r)r.hidden=false;},4700);
var c=document.getElementById('wheelRevealClose');if(c)c.addEventListener('click',function(){document.getElementById('wheelReveal').hidden=true;});
})();
</script>
<?php endif;?>
<?php if($history):?><h2>Deine letzten Gewinne</h2><ul class="news-list"><?php foreach($history as $h):?><li><?=!empty($h['is_secret'])?'🎁 ':''?><strong><?=e((string)$h['prize_label'])?></strong> <span class="muted small"><?=e(formatDate((string)$h['created_at']))?></span></li><?php endforeach;?></ul><?php endif;?>
<p><a href="shop.php">Punkte-Shop →</a> · <a href="inventar.php">Inventar →</a> · <a href="games.php">Mini-Spiele →</a></p>
</div></section>
<?php include __DIR__.'/includes/footer.php';?>
