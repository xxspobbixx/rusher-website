<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/v11.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
if ($me === null) { header('Location: login.php'); exit; }
if (!v11Enabled('birthdays')) { $pageTitle='Geburtstage'; $active='members'; include __DIR__.'/includes/header.php'; echo '<section class="section"><div class="container narrow"><h1>Geburtstage</h1><p class="muted">Diese Funktion ist aktuell deaktiviert.</p></div></section>'; include __DIR__.'/includes/footer.php'; exit; }
$pageTitle = 'Geburtstage'; $active = 'members'; $msg=''; $error='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $res = null; 
  if (is_array($res)) { if ($res['ok']) $msg=$res['msg']; else $error=$res['error']; $me=currentMember() ?? $me; } }
$csrf = csrf_token();
include __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
<?php if ($msg!==''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error!==''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<h1>🎂 Geburtstagskalender</h1>
<p class="muted">Geburtstage der nächsten 30 Tage (nur Tag/Monat, nur für Mitglieder). Dein Geburtstag steht in deinen Profil-Einstellungen.</p>
<?php $list=v11Birthdays(30); ?>
<?php if($list===[]): ?><p class="muted">Keine Geburtstage in den nächsten 30 Tagen.</p><?php endif; ?>
<ul class="news-list">
<?php foreach($list as $b): ?><li>🎂 <a href="profil.php?id=<?php echo (int)$b['id']; ?>"><strong><?php echo e($b['display_name']!==''?$b['display_name']:$b['username']); ?></strong></a> · <?php echo e(date('d.m.',$b['next_ts'])); ?> · <?php echo (int)$b['in_days']===0?'<strong>heute! 🎉</strong>':'in '.(int)$b['in_days'].' Tagen'; ?></li><?php endforeach; ?>
</ul>

</div></section>
<?php include __DIR__ . '/includes/footer.php'; ?>
