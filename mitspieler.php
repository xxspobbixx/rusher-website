<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/v11.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
if ($me === null) { header('Location: login.php'); exit; }
if (!v11Enabled('lfg')) { $pageTitle='Mitspieler-Suche'; $active='members'; include __DIR__.'/includes/header.php'; echo '<section class="section"><div class="container narrow"><h1>Mitspieler-Suche</h1><p class="muted">Diese Funktion ist aktuell deaktiviert.</p></div></section>'; include __DIR__.'/includes/footer.php'; exit; }
$pageTitle = 'Mitspieler-Suche'; $active = 'members'; $msg=''; $error='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $res = null; 
$a=(string)($_POST['action']??'');
if($a==='erstellen') $res=v11LfgCreate((int)$me['id'],$_POST);
elseif($a==='interesse') $res=v11LfgInterest((int)$me['id'],(int)($_POST['id']??0));

  if (is_array($res)) { if ($res['ok']) $msg=$res['msg']; else $error=$res['error']; $me=currentMember() ?? $me; } }
$csrf = csrf_token();
include __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
<?php if ($msg!==''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error!==''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<h1>🎮 Mitspieler-Suche</h1>
<p class="muted">Finde Mitspieler für deine nächste Runde. Suchen laufen automatisch ab.</p>
<h2>Neue Suche</h2>
<form method="post" class="card"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="erstellen">
<p><label>Spiel <select name="game"><option>Minecraft</option><option>Fortnite</option><option>Valorant</option><option>CS2</option><option>Rocket League</option></select></label>
<label>Modus <select name="mode"><option>Casual</option><option>Ranked</option><option>Turnier</option></select></label>
<label>Teamgröße <input type="number" name="size" value="2" min="2" max="10"></label></p>
<p><label>Skill <input type="text" name="skill" maxlength="50" placeholder="z. B. Gold / Anfänger"></label>
<label>Region <input type="text" name="region" maxlength="50" placeholder="EU"></label>
<label><input type="checkbox" name="mic" value="1"> Mikrofon nötig</label></p>
<p><label>Notiz <input type="text" name="note" maxlength="200"></label>
<label>Gültig (Std.) <input type="number" name="hours" value="6" min="1" max="72"></label></p>
<button class="btn" type="submit">Suche veröffentlichen</button></form>
<h2>Offene Suchen</h2>
<?php $list=v11LfgList(); if($list===[]): ?><p class="muted">Gerade sucht niemand — starte die erste Suche!</p><?php endif; ?>
<div class="cards">
<?php foreach($list as $l): ?><article class="card"><h3><?php echo e($l['game']); ?> · <?php echo e($l['mode']); ?></h3>
<p class="muted small">von <a href="profil.php?id=<?php echo (int)$l['member_id']; ?>"><?php echo e($l['display_name']!==''?$l['display_name']:$l['username']); ?></a> · Team <?php echo (int)$l['size']; ?><?php echo $l['skill']!==''?' · '.e($l['skill']):''; ?><?php echo $l['region']!==''?' · '.e($l['region']):''; ?><?php echo (int)$l['mic']===1?' · 🎤 Mikro':''; ?> · <?php echo (int)$l['interested']; ?> interessiert · bis <?php echo e(date('d.m. H:i',strtotime((string)$l['expires_at']))); ?></p>
<?php if($l['note']!==''): ?><p><?php echo e($l['note']); ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="interesse"><input type="hidden" name="id" value="<?php echo (int)$l['id']; ?>">
<button class="btn btn-small" type="submit"><?php echo (int)$l['member_id']===(int)$me['id']?'Suche schließen':'🙋 Ich bin dabei'; ?></button></form></article><?php endforeach; ?>
</div>

</div></section>
<?php include __DIR__ . '/includes/footer.php'; ?>
