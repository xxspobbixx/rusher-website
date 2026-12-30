<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/v11.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
if ($me === null) { header('Location: login.php'); exit; }
if (!v11Enabled('weekly_poll')) { $pageTitle='Umfrage der Woche'; $active='members'; include __DIR__.'/includes/header.php'; echo '<section class="section"><div class="container narrow"><h1>Umfrage der Woche</h1><p class="muted">Diese Funktion ist aktuell deaktiviert.</p></div></section>'; include __DIR__.'/includes/footer.php'; exit; }
$pageTitle = 'Umfrage der Woche'; $active = 'members'; $msg=''; $error='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $res = null; 
$a=(string)($_POST['action']??'');
if($a==='abstimmen') $res=v11WeeklyPollVote((int)$me['id'],(int)($_POST['option_id']??0));
elseif($a==='erstellen') $res=v11WeeklyPollCreate($me,(string)($_POST['question']??''),explode("\n",(string)($_POST['options']??'')));

  if (is_array($res)) { if ($res['ok']) $msg=$res['msg']; else $error=$res['error']; $me=currentMember() ?? $me; } }
$csrf = csrf_token();
include __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
<?php if ($msg!==''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error!==''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<h1>🗳️ Umfrage der Woche</h1>
<?php $poll=v11WeeklyPoll(); $myVote=0; if($poll!==null){try{$st=getPDO()->prepare('SELECT option_id FROM {weekly_poll_votes} WHERE poll_id=:p AND member_id=:m');$st->execute([':p'=>(int)$poll['id'],':m'=>(int)$me['id']]);$myVote=(int)($st->fetchColumn()?:0);}catch(Throwable $e){}} ?>
<?php if($poll===null): ?><p class="muted">Diese Woche läuft noch keine Umfrage.</p>
<?php else: ?>
<h2><?php echo e($poll['question']); ?></h2>
<p class="muted small"><?php echo (int)$poll['total']; ?> Stimmen · läuft bis <?php echo e(date('d.m.Y H:i',strtotime((string)$poll['ends_at']))); ?> Uhr · Stimme änderbar</p>
<?php foreach($poll['options'] as $o): $pct=$poll['total']>0?(int)round((int)$o['votes']*100/$poll['total']):0; ?>
<form method="post" class="card"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="abstimmen"><input type="hidden" name="option_id" value="<?php echo (int)$o['id']; ?>">
<button class="btn <?php echo $myVote===(int)$o['id']?'':'btn-ghost'; ?>" type="submit"><?php echo $myVote===(int)$o['id']?'✓ ':''; ?><?php echo e($o['label']); ?></button>
<span class="muted"> <?php echo (int)$o['votes']; ?> (<?php echo $pct; ?>%)</span>
<div class="pet-bar" style="margin-top:6px"><i style="width:<?php echo $pct; ?>%"></i></div></form>
<?php endforeach; ?><?php endif; ?>
<?php if(v11IsTeam($me)&&$poll===null): ?>
<h2>Wochenumfrage erstellen (Team)</h2>
<form method="post" class="card"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="erstellen">
<p><label>Frage <input type="text" name="question" maxlength="255" required></label></p>
<p><label>Antworten (eine pro Zeile, 2–8)<br><textarea name="options" rows="5" required></textarea></label></p>
<button class="btn" type="submit">Erstellen</button></form>
<?php endif; ?>

</div></section>
<?php include __DIR__ . '/includes/footer.php'; ?>
