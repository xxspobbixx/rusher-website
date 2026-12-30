<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/v11.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
if ($me === null) { header('Location: login.php'); exit; }
if (!v11Enabled('streamplan')) { $pageTitle='Streamplan'; $active='members'; include __DIR__.'/includes/header.php'; echo '<section class="section"><div class="container narrow"><h1>Streamplan</h1><p class="muted">Diese Funktion ist aktuell deaktiviert.</p></div></section>'; include __DIR__.'/includes/footer.php'; exit; }
$pageTitle = 'Streamplan'; $active = 'members'; $msg=''; $error='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $res = null; 
$a=(string)($_POST['action']??'');
if($a==='eintragen') $res=v11StreamSave($me,$_POST);
elseif($a==='loeschen') $res=v11StreamDelete($me,(int)($_POST['id']??0));
elseif($a==='erinnerung') $res=v11StreamReminderToggle((int)$me['id'],(int)($_POST['id']??0),(int)($_POST['minutes']??30));

  if (is_array($res)) { if ($res['ok']) $msg=$res['msg']; else $error=$res['error']; $me=currentMember() ?? $me; } }
$csrf = csrf_token();
include __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
<?php if ($msg!==''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error!==''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<h1>📺 Streamplan</h1>
<p class="muted">Alle geplanten Streams. Mit Erinnerung wirst du benachrichtigt, sobald du im Zeitfenster die Seite besuchst (kein Cron nötig).</p>
<?php $streams=v11Streams(); $myRem=[]; try{$st=getPDO()->prepare('SELECT schedule_id FROM {stream_reminders} WHERE member_id=:m');$st->execute([':m'=>(int)$me['id']]);$myRem=array_map('intval',$st->fetchAll(PDO::FETCH_COLUMN));}catch(Throwable $e){} ?>
<?php if($streams===[]): ?><p class="muted">Aktuell keine Streams geplant.</p><?php endif; ?>
<div class="cards">
<?php foreach($streams as $s): ?>
<article class="card"><h3><?php echo e($s['title']); ?></h3>
<p class="eyebrow"><?php echo e($s['platform']); ?> · <?php echo e(date('D, d.m.Y H:i',$s['next_ts'])); ?> Uhr<?php echo (int)$s['repeat_weekly']===1?' · wöchentlich':''; ?><?php echo $s['next_ts']<=time()?' · 🔴 läuft/lief gerade':''; ?></p>
<?php if($s['description']!==''): ?><p class="muted small"><?php echo e($s['description']); ?></p><?php endif; ?>
<?php if($s['url']!==''): ?><p><a class="btn btn-small" href="<?php echo e($s['url']); ?>" target="_blank" rel="noopener">Zum Stream ↗</a></p><?php endif; ?>
<form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="erinnerung"><input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>">
<select name="minutes"><option value="0">zum Start</option><option value="15">15 Min. vorher</option><option value="30" selected>30 Min. vorher</option><option value="60">1 Std. vorher</option><option value="1440">1 Tag vorher</option></select>
<button class="btn btn-small <?php echo in_array((int)$s['id'],$myRem,true)?'':'btn-ghost'; ?>" type="submit"><?php echo in_array((int)$s['id'],$myRem,true)?'🔔 Erinnerung aktiv (aus)':'🔔 Erinnern'; ?></button></form>
<?php if(v11IsTeam($me)): ?><form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>"><button class="btn btn-small btn-ghost" type="submit">Löschen</button></form><?php endif; ?>
</article><?php endforeach; ?></div>
<?php if(v11IsTeam($me)): ?>
<h2>Stream eintragen (Team)</h2>
<form method="post" class="card"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="eintragen">
<p><label>Titel <input type="text" name="title" maxlength="150" required></label></p>
<p><label>Plattform <select name="platform"><option>Twitch</option><option>YouTube</option><option>Kick</option><option>Discord</option></select></label>
<label>Start <input type="datetime-local" name="starts_at" required></label></p>
<p><label>URL <input type="url" name="url" placeholder="https://…"></label></p>
<p><label>Beschreibung <input type="text" name="description" maxlength="500"></label></p>
<p><label><input type="checkbox" name="repeat_weekly" value="1"> Wöchentlich wiederholen</label></p>
<button class="btn" type="submit">Eintragen</button></form>
<?php endif; ?>

</div></section>
<?php include __DIR__ . '/includes/footer.php'; ?>
