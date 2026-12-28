<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo=getPDO(); $msg=''; $err=''; $shownPassword=''; $shownFor='';
function demoGenPassword(): string { return 'Demo-'.bin2hex(random_bytes(5)).'-'.random_int(10,99); }
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    $action=(string)($_POST['action']??'');
    try {
        if (in_array($action,['demo_admin_enable','demo_member_enable'],true)) {
            $pw=trim((string)($_POST['password']??'')); if($pw==='') $pw=demoGenPassword();
            if (($e=validatePassword($pw))!=='') throw new RuntimeException($e);
            $hash=password_hash($pw,PASSWORD_DEFAULT);
            if ($action==='demo_admin_enable') {
                $pdo->prepare("INSERT INTO {users} (username,password_hash,is_demo,demo_enabled) VALUES ('demo-admin',:h,1,1) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash),is_demo=1,demo_enabled=1,totp_enabled=0,totp_secret=NULL")->execute([':h'=>$hash]);
                $shownFor='Demo-Admin (admin/login.php, Benutzername demo-admin)';
            } else {
                $pdo->prepare("INSERT INTO {members} (username,email,password_hash,display_name,role,status,is_demo,email_confirmed_at) VALUES ('demo','demo@example.invalid',:h,'Demo-Mitglied','member','active',1,NOW()) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash),status='active',is_demo=1,role='member'")->execute([':h'=>$hash]);
                $shownFor='Demo-Mitglied (login.php, Benutzername demo)';
            }
            $shownPassword=$pw; $msg='Aktiviert. Passwort wird nur jetzt einmal angezeigt — bitte kopieren.';
            auditLog('demo_konto',$shownFor.' aktiviert/Passwort zurückgesetzt.');
        } elseif ($action==='demo_admin_disable') {
            $pdo->exec("UPDATE {users} SET demo_enabled=0 WHERE username='demo-admin' AND is_demo=1"); $msg='Demo-Admin deaktiviert.';
        } elseif ($action==='demo_member_disable') {
            $pdo->exec("UPDATE {members} SET status='deactivated' WHERE username='demo' AND is_demo=1"); $msg='Demo-Mitglied deaktiviert.';
        } elseif ($action==='demo_cleanup') {
            $n=$pdo->exec("DELETE wp FROM {wall_posts} wp JOIN {members} m ON m.id=wp.member_id WHERE m.is_demo=1 AND wp.created_at < DATE_SUB(NOW(),INTERVAL 7 DAY)");
            $msg='Alte Demo-Wall-Beiträge bereinigt: '.(int)$n;
        }
    } catch(Throwable $ex){ $err=$ex->getMessage(); }
}
$da=$pdo->query("SELECT username,demo_enabled FROM {users} WHERE username='demo-admin'")->fetch();
$dm=$pdo->query("SELECT username,status FROM {members} WHERE username='demo'")->fetch();
admin_page_start('Demo-Konten','demo',['subtitle'=>'Demo-Admin nur ansehen · Demo-Mitglied eingeschränkt · standardmäßig deaktiviert']);
?>
<?php if($msg):?><p class="alert"><?php echo e($msg)?></p><?php endif;?>
<?php if($err):?><p class="alert alert-error"><?php echo e($err)?></p><?php endif;?>
<?php if($shownPassword!==''):?><div class="card" style="border:2px solid #f59e0b"><h2>🔑 Einmalig: <?php echo e($shownFor)?></h2><p style="font-size:1.3rem"><code><?php echo e($shownPassword)?></code></p><p class="muted">Wird nicht gespeichert und nach Verlassen der Seite nicht wieder angezeigt.</p></div><?php endif;?>
<div class="card"><h2>👀 Demo-Admin</h2><p>Status: <strong><?php echo ($da&&!empty($da['demo_enabled']))?'aktiv':'deaktiviert'?></strong> · Benutzername <code>demo-admin</code> · Login über Admin-Panel. Kann alles ansehen, aber nichts ändern; E-Mails/IPs/Secrets maskiert, kein Export/Backup/Update/Plugin-Änderung.</p>
<form method="post"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="demo_admin_enable"><label>Passwort (leer = generieren)<input type="text" name="password" autocomplete="off"></label><button class="btn">Aktivieren / Passwort zurücksetzen</button></form>
<form method="post" style="margin-top:8px"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="demo_admin_disable"><button class="btn btn-ghost">Deaktivieren</button></form></div>
<div class="card"><h2>🧪 Demo-Mitglied</h2><p>Status: <strong><?php echo ($dm&&$dm['status']==='active')?'aktiv':'deaktiviert'?></strong> · Benutzername <code>demo</code>. Keine PMs, keine E-Mail-/Passwortänderung, keine Käufe/Uploads; max. 3 mit [Demo] markierte Wall-Testbeiträge pro Stunde.</p>
<form method="post"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="demo_member_enable"><label>Passwort (leer = generieren)<input type="text" name="password" autocomplete="off"></label><button class="btn">Aktivieren / Passwort zurücksetzen</button></form>
<form method="post" style="margin-top:8px"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="demo_member_disable"><button class="btn btn-ghost">Deaktivieren</button></form>
<form method="post" style="margin-top:8px"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token())?>"><input type="hidden" name="action" value="demo_cleanup"><button class="btn btn-ghost">Demo-Beiträge älter als 7 Tage löschen</button></form></div>
<?php admin_page_end(); ?>
