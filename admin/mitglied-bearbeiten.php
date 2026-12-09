<?php
// Admin: Mitglied bearbeiten (v3) — Daten, Rolle, Status, Passwort-Reset, Löschen.
// Löschen: Favoriten werden mitgelöscht, Gästebuch-Einträge bleiben als
// Gast-Einträge mit dem alten Namen erhalten (member_id wird auf NULL gesetzt).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../includes/email_blocklist.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$member = $stmt->fetch();
if ($member === false) {
    http_response_code(404);
    echo 'Mitglied nicht gefunden. <a href="mitglieder.php">Zurück zur Liste</a>';
    exit;
}
$msg = '';
$errors = [];
$tempPassword = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'save') {
        $displayName = trim($_POST['display_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        $game = trim($_POST['favorite_game'] ?? '');
        $role = (string) ($_POST['role'] ?? 'member');
        $status = (string) ($_POST['status'] ?? 'active');
        $visibility = (string) ($_POST['profile_visibility'] ?? 'members');
        if (!in_array($visibility, ['members', 'friends', 'private'], true)) {
            $visibility = 'members';
        }
        $isPublic = $visibility === 'private' ? 0 : 1;
        if ($displayName === '' || mb_strlen($displayName) > 50) {
            $errors[] = 'Der Anzeige-Name darf nicht leer sein und höchstens 50 Zeichen lang.';
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Bitte eine gültige E-Mail-Adresse eingeben.';
        } elseif (emailIsBlocked($email)) {
            // v6.3: Wegwerf-/Trash-Mail gesperrt (Sperrliste im Admin-Panel).
            $errors[] = 'Diese E-Mail-Adresse ist nicht erlaubt, bitte benutze eine echte E-Mail-Adresse.';
        }
        if (!in_array($role, ['member', 'moderator', 'admin'], true)) {
            $errors[] = 'Ungültige Rolle.';
        }
        if (!in_array($status, ['active', 'banned'], true)) {
            $errors[] = 'Ungültiger Status.';
        }
        if (mb_strlen($bio) > 500) {
            $errors[] = 'Die Bio darf höchstens 500 Zeichen lang sein.';
        }
        if (mb_strlen($game) > 100) {
            $errors[] = 'Das Lieblingsspiel darf höchstens 100 Zeichen lang sein.';
        }
        if ($errors === []) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM {members} WHERE email = :e AND id <> :id');
            $stmt->execute([':e' => $email, ':id' => $id]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors[] = 'Diese E-Mail-Adresse ist bereits vergeben.';
            } else {
                $pdo->prepare('UPDATE {members} SET display_name = :d, email = :e, bio = :b, favorite_game = :g, role = :r, status = :s, is_public = :p, profile_visibility = :v WHERE id = :id')->execute([
                    ':d' => $displayName, ':e' => $email, ':b' => $bio, ':g' => $game,
                    ':r' => $role, ':s' => $status, ':p' => $isPublic, ':v' => $visibility, ':id' => $id,
                ]);
                $msg = 'Mitglied gespeichert.';
                auditLog('mitglied_bearbeitet', 'Mitglied „' . $member['username'] . '" bearbeitet (Rolle: ' . $role . ', Status: ' . $status . ').');
            }
        }
    } elseif ($action === 'reset_password') {
        $tempPassword = bin2hex(random_bytes(6)); // 12 Zeichen, einmalig angezeigt
        $pdo->prepare('UPDATE {members} SET password_hash = :h WHERE id = :id')->execute([
            ':h' => password_hash($tempPassword, PASSWORD_DEFAULT), ':id' => $id,
        ]);
        $pdo->prepare('DELETE FROM {password_resets} WHERE member_id = :id')->execute([':id' => $id]);
        $msg = 'Temporäres Passwort gesetzt — bitte dem Mitglied sicher mitteilen. Es wird nur hier einmal angezeigt.';
        auditLog('mitglied_passwort_reset', 'Temporär-Passwort für Mitglied „' . $member['username'] . '" gesetzt.');
    } elseif ($action === 'delete') {
        $confirm = trim((string) ($_POST['confirm'] ?? ''));
        if ($confirm !== 'LÖSCHEN') {
            $errors[] = 'Zum Löschen bitte „LÖSCHEN“ in das Bestätigungsfeld schreiben.';
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM {member_favorites} WHERE member_id = :id')->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM {password_resets} WHERE member_id = :id')->execute([':id' => $id]);
                // Gästebuch-Einträge bleiben als Gast-Einträge mit altem Namen erhalten.
                $pdo->prepare('UPDATE {guestbook} SET member_id = NULL WHERE member_id = :id')->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM {members} WHERE id = :id')->execute([':id' => $id]);
                $pdo->commit();
                auditLog('mitglied_geloescht', 'Mitglied „' . $member['username'] . '" gelöscht.');
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            header('Location: mitglieder.php');
            exit;
        }
    }
    $stmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $member = $stmt->fetch();
    if ($member === false) {
        header('Location: mitglieder.php');
        exit;
    }
}
$stmt = $pdo->prepare('SELECT COUNT(*) FROM {member_favorites} WHERE member_id = :id');
$stmt->execute([':id' => $id]);
$favCount = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM {guestbook} WHERE member_id = :id');
$stmt->execute([':id' => $id]);
$gbCount = (int) $stmt->fetchColumn();
?>
<?php admin_page_start('Mitglied bearbeiten', 'mitglieder', [
    'actions' => '<a class="btn btn-ghost" href="mitglieder.php">← Zurück zu Mitglieder</a>',
]); ?>
<p><a href="mitglieder.php">← Zur Mitgliederliste</a> · <a href="../profil.php?user=<?php echo urlencode((string) $member['username']); ?>" target="_blank" rel="noopener">Öffentliches Profil ansehen ↗</a></p>
<p class="muted">Benutzername: <strong>@<?php echo e($member['username']); ?></strong> · Beitritt: <?php echo e(formatDate($member['created_at'])); ?> · Zuletzt online: <?php echo $member['last_login'] ? e(formatDate($member['last_login'])) : '—'; ?> · Profilbesucher: <?php echo (int) $member['profile_views']; ?> · Favoriten: <?php echo $favCount; ?> · Gästebuch-Einträge: <?php echo $gbCount; ?></p>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($tempPassword !== ''): ?><p class="alert"><strong>Temporäres Passwort (nur einmal sichtbar):</strong> <code><?php echo e($tempPassword); ?></code><br>Bitte dem Mitglied sicher mitteilen und zum Ändern nach dem Login auffordern.</p><?php endif; ?>
<?php foreach ($errors as $err): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endforeach; ?>

<h2>Daten &amp; Rolle</h2>
<form method="post" action="mitglied-bearbeiten.php?id=<?php echo $id; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Anzeige-Name
    <input type="text" name="display_name" maxlength="50" value="<?php echo e($member['display_name']); ?>" required>
  </label>
  <label>E-Mail
    <input type="email" name="email" maxlength="255" value="<?php echo e($member['email']); ?>" required>
  </label>
  <label>Lieblingsspiel
    <input type="text" name="favorite_game" maxlength="100" value="<?php echo e($member['favorite_game']); ?>">
  </label>
  <label>Bio
    <textarea name="bio" rows="3" maxlength="500"><?php echo e($member['bio']); ?></textarea>
  </label>
  <label>Rolle
    <select name="role">
      <option value="member"<?php echo $member['role'] === 'member' ? ' selected' : ''; ?>>Mitglied</option>
      <option value="moderator"<?php echo $member['role'] === 'moderator' ? ' selected' : ''; ?>>Moderator (darf Gästebuch freigeben)</option>
      <option value="admin"<?php echo $member['role'] === 'admin' ? ' selected' : ''; ?>>Admin (Mitglieder-Rolle, kein Panel-Admin)</option>
    </select>
  </label>
  <label>Status
    <select name="status">
      <option value="active"<?php echo $member['status'] === 'active' ? ' selected' : ''; ?>>Aktiv</option>
      <option value="banned"<?php echo $member['status'] === 'banned' ? ' selected' : ''; ?>>Gesperrt (kann sich nicht einloggen, Profil nicht sichtbar)</option>
    </select>
  </label>
  <label>Profil-Sichtbarkeit <span class="muted small">Admin kann einzelne Mitglieder auf „versteckt" setzen — Gäste sehen Profile nie.</span>
    <select name="profile_visibility">
      <option value="members"<?php echo (($member['profile_visibility'] ?? 'members') === 'members') ? ' selected' : ''; ?>>Für eingeloggte Mitglieder</option>
      <option value="friends"<?php echo (($member['profile_visibility'] ?? '') === 'friends') ? ' selected' : ''; ?>>Nur Freunde</option>
      <option value="private"<?php echo (($member['profile_visibility'] ?? '') === 'private') ? ' selected' : ''; ?>>Versteckt (nur für das Mitglied selbst)</option>
    </select>
  </label>
  <button class="btn" type="submit">Speichern</button>
</form>

<h2>Passwort zurücksetzen</h2>
<p class="muted">Setzt ein neues Temporär-Passwort (12 Zeichen, nur als Hash gespeichert). Alte Reset-Links werden ungültig.</p>
<form method="post" action="mitglied-bearbeiten.php?id=<?php echo $id; ?>" data-confirm="Wirklich ein neues Temporär-Passwort setzen? Das alte Passwort wird ungültig.">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="reset_password">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <button class="btn" type="submit">Temporär-Passwort setzen</button>
</form>

<h2>Mitglied löschen</h2>
<p class="muted">Favoriten und Reset-Links werden mitgelöscht. Gästebuch-Einträge bleiben als Gast-Einträge mit dem alten Namen erhalten. Zum Bestätigen „LÖSCHEN“ eingeben.</p>
<form method="post" action="mitglied-bearbeiten.php?id=<?php echo $id; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="id" value="<?php echo $id; ?>">
  <label>Bestätigung (LÖSCHEN eingeben)
    <input type="text" name="confirm" autocomplete="off" placeholder="LÖSCHEN">
  </label>
  <button class="btn" type="submit" style="background:#7f1d1d;border-color:#991b1b">Mitglied endgültig löschen</button>
</form>
<?php admin_page_end(); ?>
