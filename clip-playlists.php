<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/v11.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
if ($me === null) { header('Location: login.php'); exit; }
if (!v11Enabled('clip_playlists')) { $pageTitle='Clip-Playlists'; $active='members'; include __DIR__.'/includes/header.php'; echo '<section class="section"><div class="container narrow"><h1>Clip-Playlists</h1><p class="muted">Diese Funktion ist aktuell deaktiviert.</p></div></section>'; include __DIR__.'/includes/footer.php'; exit; }
$pageTitle = 'Clip-Playlists'; $active = 'members'; $msg=''; $error='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); $res = null; 
$a=(string)($_POST['action']??'');
if($a==='erstellen') $res=v11PlaylistCreate((int)$me['id'],(string)($_POST['title']??''),(string)($_POST['description']??''),(string)($_POST['visibility']??'members'));
elseif($a==='hinzufuegen') $res=v11PlaylistAddClip((int)$me['id'],(int)($_POST['playlist_id']??0),(int)($_POST['clip_id']??0));
elseif($a==='loeschen') $res=v11PlaylistDelete((int)$me['id'],(int)($_POST['playlist_id']??0));

  if (is_array($res)) { if ($res['ok']) $msg=$res['msg']; else $error=$res['error']; $me=currentMember() ?? $me; } }
$csrf = csrf_token();
include __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="container narrow">
<?php if ($msg!==''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error!==''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<h1>🎬 Clip-Playlists</h1>
<p class="muted">Sammle deine Lieblings-Clips in Playlists — öffentlich für Mitglieder oder privat.</p>
<form method="post" class="card"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="erstellen">
<p><label>Titel <input type="text" name="title" maxlength="120" required></label>
<label>Sichtbarkeit <select name="visibility"><option value="members">Mitglieder</option><option value="private">Privat</option></select></label></p>
<p><label>Beschreibung <input type="text" name="description" maxlength="300"></label></p>
<button class="btn" type="submit">Playlist erstellen</button></form>
<?php $playlists=v11Playlists((int)$me['id']); $recentClips=[]; try{$recentClips=getPDO()->query('SELECT id,title FROM {clips} ORDER BY id DESC LIMIT 30')->fetchAll();}catch(Throwable $e){} ?>
<?php if($playlists===[]): ?><p class="muted">Noch keine Playlists.</p><?php endif; ?>
<?php foreach($playlists as $pl): ?>
<article class="card"><h3>🎬 <?php echo e($pl['title']); ?> <span class="muted small">(<?php echo (int)$pl['clip_count']; ?> Clips · von <?php echo e($pl['username']); ?><?php echo $pl['visibility']==='private'?' · 🔒 privat':''; ?>)</span></h3>
<?php if($pl['description']!==''): ?><p class="muted small"><?php echo e($pl['description']); ?></p><?php endif; ?>
<?php $clips=v11PlaylistClips((int)$me['id'],(int)$pl['id']); ?>
<?php if($clips===[]): ?><p class="muted small">Noch leer.</p><?php else: ?><ol><?php foreach($clips as $c): ?><li><a href="clips.php"><?php echo e($c['title']); ?></a> <span class="muted small">von <?php echo e($c['username']); ?></span></li><?php endforeach; ?></ol><?php endif; ?>
<?php if((int)$pl['member_id']===(int)$me['id']): ?>
<form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="hinzufuegen"><input type="hidden" name="playlist_id" value="<?php echo (int)$pl['id']; ?>">
<select name="clip_id"><?php foreach($recentClips as $rc): ?><option value="<?php echo (int)$rc['id']; ?>"><?php echo e($rc['title']); ?></option><?php endforeach; ?></select>
<button class="btn btn-small" type="submit">Clip hinzufügen</button></form>
<form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="playlist_id" value="<?php echo (int)$pl['id']; ?>"><button class="btn btn-small btn-ghost" type="submit">Playlist löschen</button></form>
<?php endif; ?></article>
<?php endforeach; ?>

</div></section>
<?php include __DIR__ . '/includes/footer.php'; ?>
