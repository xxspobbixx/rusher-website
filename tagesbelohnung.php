<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/v11.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
if ($me === null) { header('Location: login.php'); exit; }
if (!v11Enabled('daily_reward')) { $pageTitle='Tagesbelohnung'; $active='members'; include __DIR__.'/includes/header.php'; echo '<section class="section"><div class="container narrow"><h1>Tagesbelohnung</h1><p class="muted">Diese Funktion ist aktuell deaktiviert.</p></div></section>'; include __DIR__.'/includes/footer.php'; exit; }
$pageTitle = 'Tagesbelohnung'; $active = 'members'; $msg=''; $error='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $res = null; 
if((string)($_POST['action']??'')==='abholen') $res=v11DailyRewardClaim((int)$me['id']);

  if (is_array($res)) { if ($res['ok']) $msg=$res['msg']; else $error=$res['error']; $me=currentMember() ?? $me; } }
$csrf = csrf_token();
include __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
<?php if ($msg!==''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error!==''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<h1>🎁 Tagesbelohnung</h1>
<?php $state=v11DailyRewardState((int)$me['id']); $table=v11DailyRewardTable(); ?>
<p class="muted">Jeden Tag abholen und die Streak halten: Tag 7 gibt den Jackpot. Aktuelle Streak: <strong><?php echo (int)$state['streak']; ?> Tage</strong> · Login-Streak: <strong><?php echo (int)($me['login_streak']??0); ?> Tage</strong></p>
<div class="cards">
<?php foreach($table as $day=>$pts): ?><article class="card"<?php echo $day===$state['next_day']?' style="outline:2px solid var(--accent,#7c3aed)"':''; ?>><h3>Tag <?php echo $day; ?><?php echo $day===7?' 🏆':''; ?></h3><p><strong><?php echo $pts; ?> Punkte</strong></p><?php if($day<$state['next_day']||($state['claimed_today']&&$day===$state['next_day'])): ?><p class="muted small">✓ erledigt</p><?php endif; ?></article><?php endforeach; ?>
</div>
<?php if(!$state['claimed_today']): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="abholen"><button class="btn" type="submit">🎁 Tag <?php echo (int)$state['next_day']; ?> abholen (+<?php echo (int)$state['next_points']; ?> Punkte)</button></form>
<?php else: ?><p class="alert">Heute schon abgeholt ✓ — morgen geht es weiter.</p><?php endif; ?>

</div></section>
<?php include __DIR__ . '/includes/footer.php'; ?>
