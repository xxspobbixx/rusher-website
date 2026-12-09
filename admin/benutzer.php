<?php
// Eigenes Passwort ändern.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $repeat = (string) ($_POST['new_password_repeat'] ?? '');
    $stmt = $pdo->prepare('SELECT password_hash FROM {users} WHERE id = :id');
    $stmt->execute([':id' => (int) $_SESSION['admin_id']]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($current, $user['password_hash'])) {
        $err = 'Aktuelles Passwort ist falsch.';
    } elseif (($pwErr = validatePassword($new)) !== '') {
        // v6.4: zentrale Passwort-Regel (mind. 8 Zeichen, Buchstabe + Zahl).
        $err = $pwErr;
    } elseif ($new !== $repeat) {
        $err = 'Die neuen Passwörter stimmen nicht überein.';
    } else {
        $oldHash = (string) $user['password_hash'];
        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE {users} SET password_hash = :h WHERE id = :id')->execute([
            ':h' => $newHash,
            ':id' => (int) $_SESSION['admin_id'],
        ]);
        // v6.3: Verknüpfte Admin-Mitgliedskonten mitlaufen lassen — alle
        // Mitglieder mit Rolle admin, deren Hash noch dem alten Panel-Hash
        // entspricht (angelegt/verknüpft über admin/mitglieder.php), bekommen
        // den neuen Hash. So bleibt der Mitglieder-Login mit dem neuen
        // Admin-Passwort möglich, ohne dass ein Passwort im Klartext
        // dupliziert wird. Andere Mitglieder sind nicht betroffen.
        $syncStmt = $pdo->prepare('UPDATE {members} SET password_hash = :h WHERE password_hash = :old AND role = \'admin\'');
        $syncStmt->execute([':h' => $newHash, ':old' => $oldHash]);
        $synced = $syncStmt->rowCount();
        $msg = 'Passwort geändert. Bitte merke es dir gut.' . ($synced > 0 ? ' ' . $synced . ' verknüpfte(s) Admin-Mitgliedskonto(s) wurde(n) mit synchronisiert.' : '');
        // v6.4: Passwort-Änderung im Audit-Log (ohne Passwort, nur Vorgang).
        auditLog('admin_passwort_geaendert', 'Eigenes Admin-Passwort geändert.');
    }
}
?>
<?php admin_page_start('Benutzer', 'benutzer'); ?>
<p>Angemeldet als: <strong><?php echo e($_SESSION['admin_user']); ?></strong></p>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="benutzer.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <label>Aktuelles Passwort<input type="password" name="current_password" required autocomplete="current-password"></label>
  <label>Neues Passwort (mind. 8 Zeichen, mind. 1 Buchstabe + 1 Zahl)<input type="password" name="new_password" required autocomplete="new-password"></label>
  <label>Neues Passwort wiederholen<input type="password" name="new_password_repeat" required autocomplete="new-password"></label>
  <button class="btn" type="submit">Passwort ändern</button>
</form>
</div>
<p class="muted">Hinweis: Nach dem Ändern gilt sofort das neue Passwort. Das Demo-Passwort aus der README solltest du direkt ersetzen.</p>
<?php admin_page_end(); ?>
