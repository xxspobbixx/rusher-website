<?php
// v6.4 Mitglieder: 2FA (TOTP) einrichten / verwalten — optional.
// Ablauf: „Einrichten“ erzeugt ein Secret (Base32) + otpauth-URL; der
// Code aus der Authenticator-App bestätigt die Einrichtung, erst dann
// wird 2FA aktiv. Danach werden 10 Backup-Codes einmalig angezeigt
// (nur als Hash in der DB gespeichert). Deaktivieren nur mit aktuellem
// Passwort + Code. v7.6: QR-Code (Inline-SVG, includes/qr.php) zum
// Scannen; Secret + otpauth-URL bleiben als Fallback stehen.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
requireMemberLogin();
$member = currentMember();
if ($member === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Zwei-Faktor-Authentifizierung';
$active = 'members';
$pdo = getPDO();
$msg = '';
$err = '';
$showBackupCodes = null;

// Aktuellen Stand frisch laden (totp-Spalten).
try{$stmt=$pdo->prepare('SELECT totp_secret, totp_enabled, totp_backup_codes, email_2fa_enabled FROM {members} WHERE id=:id LIMIT 1');$stmt->execute([':id'=>(int)$member['id']]);$totp=$stmt->fetch()?:[];}catch(Throwable $ex){$totp=[];}
$emailEnabled=!empty($totp['email_2fa_enabled']);
if(false){$stmt = $pdo->prepare('SELECT totp_secret, totp_enabled, totp_backup_codes FROM {members} WHERE id = :id LIMIT 1');
$stmt->execute([':id' => (int) $member['id']]);
$totp = $stmt->fetch() ?: ['totp_secret' => null, 'totp_enabled' => 0, 'totp_backup_codes' => null];}
$enabled = (int) ($totp['totp_enabled'] ?? 0) === 1 && !empty($totp['totp_secret']);
$remaining = backupCodesRemaining('members', (int) $member['id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'setup_start') {
        $_SESSION['member_2fa_setup_secret'] = totpGenerateSecret();
        unset($_SESSION['member_2fa_backup_plain']);
    } elseif ($action === 'setup_confirm') {
        $secret = (string) ($_SESSION['member_2fa_setup_secret'] ?? '');
        $code = trim((string) ($_POST['code'] ?? ''));
        if ($secret === '') {
            $err = 'Bitte zuerst auf „Einrichten“ klicken, um ein Secret zu erzeugen.';
        } elseif (!totpVerify($secret, $code)) {
            $err = 'Der Code stimmt nicht — bitte den aktuellen Code aus der Authenticator-App eingeben.';
        } else {
            $codes = backupCodesGenerate(10);
            $pdo->prepare('UPDATE {members} SET totp_secret = :s, totp_enabled = 1, totp_backup_codes = :b WHERE id = :id')
                ->execute([':s' => $secret, ':b' => json_encode($codes['hashes']), ':id' => (int) $member['id']]);
            $_SESSION['member_2fa_backup_plain'] = $codes['plain'];
            unset($_SESSION['member_2fa_setup_secret']);
            $showBackupCodes = $codes['plain'];
            $enabled = true;
            $remaining = 10;
            $msg = 'Zwei-Faktor-Authentifizierung ist jetzt aktiviert! Bitte die Backup-Codes unten sicher aufbewahren — sie werden nur jetzt einmal angezeigt.';
        }
    } elseif ($action === 'disable') {
        $password = (string) ($_POST['password'] ?? '');
        $code = trim((string) ($_POST['code'] ?? ''));
        $row = $pdo->prepare('SELECT password_hash, totp_secret FROM {members} WHERE id = :id LIMIT 1');
        $row->execute([':id' => (int) $member['id']]);
        $me = $row->fetch();
        if ($me === false || !password_verify($password, (string) $me['password_hash'])) {
            $err = 'Das Passwort ist falsch.';
        } elseif (!totpVerify((string) ($me['totp_secret'] ?? ''), $code) && !backupCodeUse('members', (int) $member['id'], $code)) {
            $err = 'Der Code ist falsch.';
        } else {
            $pdo->prepare('UPDATE {members} SET totp_secret = NULL, totp_enabled = 0, totp_backup_codes = NULL WHERE id = :id')
                ->execute([':id' => (int) $member['id']]);
            unset($_SESSION['member_2fa_setup_secret'], $_SESSION['member_2fa_backup_plain']);
            $enabled = false;
            $remaining = 0;
            $msg = 'Zwei-Faktor-Authentifizierung ist jetzt deaktiviert.';
        }
    } elseif ($action==='email_setup_send') {
        if(empty($member['email_confirmed_at'])&&function_exists('emailConfirmationEnabled')&&emailConfirmationEnabled())$err='Bitte zuerst deine E-Mail-Adresse bestätigen.';
        else $msg=email2faSend($member,'setup')?'Testcode geschickt. Gib ihn unten ein, um E-Mail-2FA zu aktivieren.':'Testcode konnte nicht geschickt werden (60 Sekunden warten / Mailversand prüfen).';
    } elseif ($action==='email_setup_confirm') {
        if(email2faVerify((int)$member['id'],(string)($_POST['code']??''),'setup')){$pdo->prepare('UPDATE {members} SET email_2fa_enabled=1 WHERE id=:id')->execute([':id'=>(int)$member['id']]);$emailEnabled=true;$msg='E-Mail-2FA ist aktiviert.';}
        else $err='Der E-Mail-Code ist falsch oder abgelaufen.';
    } elseif ($action==='email_disable') {
        $row=$pdo->prepare('SELECT password_hash FROM {members} WHERE id=:id');$row->execute([':id'=>(int)$member['id']]);$me=$row->fetch();
        if(!$me||!password_verify((string)($_POST['password']??''),(string)$me['password_hash']))$err='Das Passwort ist falsch.';
        elseif(!email2faVerify((int)$member['id'],(string)($_POST['code']??''),'setup'))$err='Bitte zuerst einen Code anfordern und den gültigen Code eingeben.';
        else{$pdo->prepare('UPDATE {members} SET email_2fa_enabled=0 WHERE id=:id')->execute([':id'=>(int)$member['id']]);$emailEnabled=false;$msg='E-Mail-2FA ist deaktiviert.';}
    } elseif ($action === 'backup_neu') {
        // Neue Backup-Codes erzeugen (alte werden ungültig) — nur mit Code.
        $code = trim((string) ($_POST['code'] ?? ''));
        if (!$enabled || !totpVerify((string) ($totp['totp_secret'] ?? ''), $code)) {
            $err = 'Der Code ist falsch — neue Backup-Codes wurden nicht erzeugt.';
        } else {
            $codes = backupCodesGenerate(10);
            $pdo->prepare('UPDATE {members} SET totp_backup_codes = :b WHERE id = :id')
                ->execute([':b' => json_encode($codes['hashes']), ':id' => (int) $member['id']]);
            $_SESSION['member_2fa_backup_plain'] = $codes['plain'];
            $showBackupCodes = $codes['plain'];
            $remaining = 10;
            $msg = 'Neue Backup-Codes erzeugt — die alten sind jetzt ungültig. Bitte die neuen Codes sicher aufbewahren.';
        }
    }
}
// Einmalig anzuzeigende Backup-Codes aus der Session holen (nur 1x).
if ($showBackupCodes === null && !empty($_SESSION['member_2fa_backup_plain'])) {
    $showBackupCodes = $_SESSION['member_2fa_backup_plain'];
    unset($_SESSION['member_2fa_backup_plain']);
}
$setupSecret = (string) ($_SESSION['member_2fa_setup_secret'] ?? '');
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mitglieder · Sicherheit</p>
    <h1>Zwei-Faktor-Authentifizierung (2FA)</h1>
    <p class="muted">Mit 2FA brauchst du beim Login zusätzlich einen 6-stelligen Code aus deiner Authenticator-App (z. B. Google Authenticator, Microsoft Authenticator, FreeOTP). Das Secret bleibt nur in der Datenbank dieser Seite — kein externer Dienst.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

    <?php if ($showBackupCodes !== null): ?>
    <div class="card">
      <h2>Deine Backup-Codes — nur jetzt sichtbar!</h2>
      <p><strong>Bitte sofort sicher aufbewahren</strong> (z. B. Passwort-Manager oder ausgedruckt). Jeder Code funktioniert nur einmal — falls du dein Handy verlierst, kommst du mit einem Backup-Code wieder rein. Sie werden danach nirgends mehr angezeigt.</p>
      <ul>
        <?php foreach ($showBackupCodes as $c): ?><li><code><?php echo e($c); ?></code></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <?php if (!$enabled): ?>
      <?php if ($setupSecret === ''): ?>
      <div class="card">
        <h2>2FA ist nicht aktiviert</h2>
        <p>So richtest du 2FA ein: Klicke auf „Einrichten“, scanne den QR-Code mit deiner Authenticator-App (oder trage Secret/otpauth-URL manuell ein) und bestätige mit dem aktuellen Code.</p>
        <form method="post" action="zwei-faktor.php">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="setup_start">
          <button class="btn" type="submit">2FA einrichten</button>
        </form>
      </div>
      <?php else: ?>
      <div class="card">
        <h2>Schritt 1: QR-Code scannen oder Secret eintragen</h2>
        <?php echo totpQrHtml(totpAuthUrl($setupSecret, (string) $member['username'])); ?>
        <p><strong>Secret (manuell eintippen):</strong> <code><?php echo e($setupSecret); ?></code></p>
        <p><strong>otpauth-URL (zum Kopieren in Apps, die eine URL annehmen):</strong><br><code style="word-break:break-all"><?php echo e(totpAuthUrl($setupSecret, (string) $member['username'])); ?></code></p>
        <p class="muted small">Konto in der App: rusher2510 / <?php echo e((string) $member['username']); ?>. Der QR-Code wird auf dieser Seite erzeugt (kein externer Dienst).</p>
        <h2>Schritt 2: Code bestätigen</h2>
        <form method="post" action="zwei-faktor.php" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="setup_confirm">
          <label>6-stelliger Code aus der App
            <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456">
          </label>
          <button class="btn" type="submit">2FA aktivieren</button>
        </form>
        <form method="post" action="zwei-faktor.php">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="setup_start">
          <button class="btn btn-ghost" type="submit">Neues Secret erzeugen</button>
        </form>
      </div>
      <?php endif; ?>
    <?php else: ?>
      <div class="card">
        <h2>2FA ist aktiviert</h2>
        <p>Beim Login brauchst du zusätzlich den 6-stelligen Code aus deiner Authenticator-App. Noch <strong><?php echo $remaining; ?> von 10 Backup-Codes</strong> übrig.</p>
        <h3>Neue Backup-Codes erzeugen</h3>
        <p class="muted">Alte Codes werden dabei ungültig. Bitte den aktuellen Code aus der App eingeben.</p>
        <form method="post" action="zwei-faktor.php" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="backup_neu">
          <label>6-stelliger Code aus der App
            <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="6">
          </label>
          <button class="btn" type="submit">Neue Backup-Codes erzeugen</button>
        </form>
        <h3>2FA deaktivieren</h3>
        <p class="muted">Nur mit deinem Passwort und einem gültigen Code möglich.</p>
        <form method="post" action="zwei-faktor.php" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="disable">
          <label>Aktuelles Passwort
            <input type="password" name="password" required autocomplete="current-password">
          </label>
          <label>6-stelliger Code (oder ein Backup-Code)
            <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="9">
          </label>
          <button class="btn btn-ghost" type="submit">2FA deaktivieren</button>
        </form>
      </div>
    <?php endif; ?>
    <div class="card"><h2>E-Mail-2FA</h2><p>Status: <strong><?=$emailEnabled?'aktiviert':'nicht aktiviert'?></strong> für <?=e(email2faMask((string)$member['email']))?>. Codes sind 10 Minuten gültig, einmalig und werden nur als Hash gespeichert. Aktivierung erst nach erfolgreichem Testcode — so sperrst du dich bei fehlendem Mailversand nicht aus.</p>
<form method="post" class="form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="email_setup_send"><button class="btn btn-ghost">Code an meine E-Mail senden</button></form>
<?php if(!$emailEnabled):?><form method="post" class="form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="email_setup_confirm"><label>Testcode<input name="code" inputmode="numeric" maxlength="6" required></label><button class="btn">E-Mail-2FA aktivieren</button></form>
<?php else:?><form method="post" class="form-block"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="email_disable"><label>Passwort<input type="password" name="password" required></label><label>E-Mail-Code<input name="code" inputmode="numeric" maxlength="6" required></label><button class="btn btn-ghost">E-Mail-2FA deaktivieren</button></form><?php endif;?></div>
<p><a href="mein-profil.php">← Zurück zu Mein Profil</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
