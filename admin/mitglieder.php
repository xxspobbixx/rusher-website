<?php
// Admin: Mitglieder verwalten (v3) — Liste mit Suche/Filter + Paginierung.
// Hinweis: Das ist die Verwaltung der Mitglieder-Tabelle `members`.
// Admin-Logins stehen separat in `users` (Admin-Panel → Benutzer).
// v6.3: „Panel-Admin als Mitglied" — der Panel-Admin kann sich im
// Mitglieder-Login (login.php) mit seinen Admin-Zugangsdaten anmelden,
// sobald hier ein verknüpftes Mitgliedskonto existiert. Dabei wird kein
// zweites Passwort im Klartext gespeichert: Das Mitgliedskonto bekommt
// denselben Passwort-Hash wie der Panel-Admin (Kopie des Hashes aus
// `users`). Bei einer Passwortänderung im Panel (admin/benutzer.php)
// läuft der Hash der verknüpften Admin-Mitglieder mit.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/member_auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$linkMsg = '';
$linkErr = '';
// Panel-Admin-Zeile (Hash-Quelle für die Verknüpfung).
$panelAdmin = null;
$adminStmt = $pdo->prepare('SELECT id, username, password_hash FROM {users} WHERE id = :id LIMIT 1');
$adminStmt->execute([':id' => (int) $_SESSION['admin_id']]);
$panelAdmin = $adminStmt->fetch();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['link_admin'])) {
    csrf_check();
    $linkAction = (string) ($_POST['link_admin'] ?? '');
    if ($panelAdmin === false) {
        $linkErr = 'Panel-Admin nicht gefunden.';
    } elseif ($linkAction === 'create') {
        $newUser = trim((string) ($_POST['link_username'] ?? ''));
        $newEmail = trim((string) ($_POST['link_email'] ?? ''));
        $newDisplay = trim((string) ($_POST['link_display'] ?? '')) !== '' ? trim((string) $_POST['link_display']) : $newUser;
        if (!isValidMemberUsername($newUser)) {
            $linkErr = 'Benutzername ungültig (3–20 Zeichen, Buchstaben, Zahlen, _ und -).';
        } elseif (filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false) {
            $linkErr = 'Bitte eine gültige E-Mail-Adresse angeben.';
        } elseif (mb_strlen($newDisplay) > 50) {
            $linkErr = 'Anzeigename zu lang (max. 50 Zeichen).';
        } elseif (getMemberByUsername($newUser, false) !== null) {
            $linkErr = 'Ein Mitglied mit diesem Benutzernamen existiert schon — bitte unten „Bestehendes Mitglied verknüpfen" nutzen.';
        } else {
            try {
                $pdo->prepare('INSERT INTO {members} (username, email, password_hash, display_name, role, status) VALUES (:u, :e, :h, :d, \'admin\', \'active\')')
                    ->execute([':u' => $newUser, ':e' => $newEmail, ':h' => (string) $panelAdmin['password_hash'], ':d' => $newDisplay]);
                $linkMsg = 'Mitgliedskonto „' . $newUser . '" (Rolle Admin) für den Panel-Admin angelegt. Der Panel-Admin kann sich jetzt im Mitglieder-Login mit seinem Admin-Passwort als „' . $newUser . '" anmelden.';
                auditLog('mitglied_verknuepft', 'Panel-Admin als Mitglied „' . $newUser . '" angelegt.');
            } catch (Throwable $ex) {
                $linkErr = 'Konnte nicht angelegt werden (Benutzername oder E-Mail schon vergeben?).';
            }
        }
    } elseif ($linkAction === 'existing') {
        $memberId = (int) ($_POST['link_member_id'] ?? 0);
        $target = null;
        if ($memberId > 0) {
            $tStmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
            $tStmt->execute([':id' => $memberId]);
            $target = $tStmt->fetch();
        }
        if ($target === false || $target === null) {
            $linkErr = 'Mitglied nicht gefunden.';
        } else {
            $pdo->prepare('UPDATE {members} SET password_hash = :h, role = \'admin\' WHERE id = :id')
                ->execute([':h' => (string) $panelAdmin['password_hash'], ':id' => (int) $target['id']]);
            $linkMsg = 'Mitglied „' . $target['username'] . '" mit dem Panel-Admin verknüpft (Rolle Admin, Passwort synchronisiert). Der Panel-Admin kann sich jetzt im Mitglieder-Login mit seinem Admin-Passwort als „' . $target['username'] . '" anmelden.' . ($target['status'] !== 'active' ? ' Hinweis: Das Mitglied ist gesperrt — erst entsperren, dann funktioniert der Login.' : '');
            auditLog('mitglied_verknuepft', 'Bestehendes Mitglied „' . $target['username'] . '" mit dem Panel-Admin verknüpft.');
        }
    }
}
$allMembers = $pdo->query('SELECT id, username, display_name, role FROM {members} ORDER BY username ASC LIMIT 200')->fetchAll();
$linkedMember = $panelAdmin !== false ? getMemberByUsername((string) $panelAdmin['username'], false) : null;
// v6.3: Gruppe je Mitglied ändern (Dropdown in der Liste). Die role-Spalte
// wird parallel mitgeführt (admin/moderator/member), group_id ist führend.
$groupMsg = '';
$groupErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['group_action'])) {
    csrf_check();
    $gidMember = (int) ($_POST['group_member_id'] ?? 0);
    $newGroupId = (int) ($_POST['group_id'] ?? 0);
    $gRow = $newGroupId > 0 ? groupById($newGroupId) : null;
    if ($gRow === null || (int) ($gRow['is_system'] ?? 0) === 1) {
        $groupErr = 'Bitte eine zuweisbare Gruppe wählen (Gast/Gesperrt sind Systemgruppen).';
    } else {
        $tStmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
        $tStmt->execute([':id' => $gidMember]);
        $gTarget = $tStmt->fetch();
        if ($gTarget === false) {
            $groupErr = 'Mitglied nicht gefunden.';
        } else {
            $roleMap = ['admin' => 'admin', 'moderator' => 'moderator'];
            $newRole = $roleMap[(string) $gRow['slug']] ?? 'member';
            $pdo->prepare('UPDATE {members} SET group_id = :g, role = :r WHERE id = :id')
                ->execute([':g' => $newGroupId, ':r' => $newRole, ':id' => $gidMember]);
            $groupMsg = 'Mitglied „' . $gTarget['username'] . '" ist jetzt in der Gruppe „' . $gRow['name'] . '" (Badge ' . $gRow['badge_text'] . ').';
            auditLog('gruppe_geaendert', 'Mitglied „' . $gTarget['username'] . '" in Gruppe „' . $gRow['name'] . '" verschoben.');
        }
    }
}
// v6.3: Account-Sperre — Sperren/Entsperren je Mitglied (nur members, der
// Panel-Admin steht in `users` und kann hier nicht gesperrt werden).
// Entsperren setzt status auf 'active' und löscht Grund/Datum (kein Verlauf).
$banMsg = '';
$banErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ban_action'])) {
    csrf_check();
    $banId = (int) ($_POST['ban_member_id'] ?? 0);
    $banAction = (string) $_POST['ban_action'];
    $target = null;
    if ($banId > 0) {
        $tStmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
        $tStmt->execute([':id' => $banId]);
        $target = $tStmt->fetch();
    }
    if ($target === false || $target === null) {
        $banErr = 'Mitglied nicht gefunden.';
    } elseif ($banAction === 'sperren') {
        $reason = trim((string) ($_POST['ban_reason'] ?? ''));
        if (mb_strlen($reason) > 255) {
            $banErr = 'Der Sperr-Grund darf höchstens 255 Zeichen lang sein.';
        } else {
            $pdo->prepare("UPDATE {members} SET status = 'banned', banned_reason = :r, banned_at = NOW(), banned_by_admin_id = :a WHERE id = :id")
                ->execute([':r' => $reason, ':a' => (int) $_SESSION['admin_id'], ':id' => $banId]);
            $banMsg = 'Mitglied „' . $target['username'] . '" gesperrt.' . ($reason !== '' ? ' Grund: ' . $reason : '');
            auditLog('mitglied_gesperrt', 'Mitglied „' . $target['username'] . '" gesperrt.' . ($reason !== '' ? ' Grund: ' . $reason : ''));
        }
    } elseif ($banAction === 'entsperren') {
        $pdo->prepare("UPDATE {members} SET status = 'active', banned_reason = '', banned_at = NULL, banned_by_admin_id = NULL WHERE id = :id")
            ->execute([':id' => $banId]);
        $banMsg = 'Mitglied „' . $target['username'] . '" entsperrt — Login und Profil funktionieren wieder. Grund und Sperr-Datum wurden gelöscht.';
        auditLog('mitglied_entsperrt', 'Mitglied „' . $target['username'] . '" entsperrt.');
    }
}
// v6.8: Inline-Aktionen je Zeile — Chat-Sperre, Verifizierung, Shadow-Ban,
// Löschen (ohne Detailseite). Spalten members.chat_banned / verified /
// shadow_banned (Migration v6.7->v6.8, sonst Fehlermeldung + Repair-Hinweis).
$inlineMsg = '';
$inlineErr = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inline_action'])) {
    csrf_check();
    $iId = (int) ($_POST['inline_member_id'] ?? 0);
    $iAction = (string) $_POST['inline_action'];
    $tStmt = $pdo->prepare('SELECT * FROM {members} WHERE id = :id LIMIT 1');
    $tStmt->execute([':id' => $iId]);
    $iTarget = $tStmt->fetch();
    if ($iTarget === false) {
        $inlineErr = 'Mitglied nicht gefunden.';
    } elseif (!in_array($iAction, ['chat_ban', 'chat_unban', 'verify', 'unverify', 'shadow_ban', 'shadow_unban', 'delete', 'email_confirm'], true)) {
        $inlineErr = 'Unbekannte Aktion.';
    } elseif ($iAction === 'email_confirm') {
        // v7.6: E-Mail manuell bestätigen (falls die Mail nicht ankam).
        if (adminConfirmMemberEmail($iId)) {
            $inlineMsg = 'E-Mail von „' . $iTarget['username'] . '“ manuell bestätigt — Login ist jetzt möglich.';
            auditLog('mitglied_email_bestaetigt', 'E-Mail von „' . $iTarget['username'] . '“ manuell bestätigt (Mitglieder-Liste).');
        } else {
            $inlineErr = 'E-Mail konnte nicht bestätigt werden — fehlt die v7.6-Spalte? Bitte das Update ausführen (install/?repair=1).';
        }
    } elseif ($iAction === 'delete') {
        // Wie admin/mitglied-bearbeiten.php: Favoriten + Reset-Links löschen,
        // Gästebuch bleibt als Gast-Eintrag mit altem Namen erhalten.
        $pdo->prepare('DELETE FROM {member_favorites} WHERE member_id = :id')->execute([':id' => $iId]);
        $pdo->prepare('DELETE FROM {password_resets} WHERE member_id = :id')->execute([':id' => $iId]);
        try { $pdo->prepare('DELETE FROM {email_confirmations} WHERE member_id = :id')->execute([':id' => $iId]); } catch (Throwable $ex) {}
        $pdo->prepare('UPDATE {guestbook} SET member_id = NULL WHERE member_id = :id')->execute([':id' => $iId]);
        $pdo->prepare('DELETE FROM {members} WHERE id = :id')->execute([':id' => $iId]);
        $inlineMsg = 'Mitglied „' . $iTarget['username'] . '" gelöscht.';
        auditLog('mitglied_geloescht', 'Mitglied „' . $iTarget['username'] . '" gelöscht (Mitglieder-Liste, Inline-Aktion).');
    } else {
        $map = [
            'chat_ban' => ['chat_banned', 1, 'mitglied_chat_gesperrt', 'Chat-Sperre für „%s" gesetzt — kann nicht mehr in der Shoutbox schreiben.'],
            'chat_unban' => ['chat_banned', 0, 'mitglied_chat_entsperrt', 'Chat-Sperre für „%s" aufgehoben.'],
            'verify' => ['verified', 1, 'mitglied_verifiziert', 'Mitglied „%s" verifiziert (Badge ✓).'],
            'unverify' => ['verified', 0, 'mitglied_verifizierung_entfernt', 'Verifizierung für „%s" entfernt.'],
            'shadow_ban' => ['shadow_banned', 1, 'mitglied_shadow_ban', 'Shadow-Ban für „%s" gesetzt — Beiträge nur noch für ihn selbst sichtbar.'],
            'shadow_unban' => ['shadow_banned', 0, 'mitglied_shadow_ban_aufgehoben', 'Shadow-Ban für „%s" aufgehoben.'],
        ];
        [$col, $val, $logAction, $tpl] = $map[$iAction];
        try {
            $pdo->prepare('UPDATE {members} SET ' . $col . ' = :v WHERE id = :id')->execute([':v' => $val, ':id' => $iId]);
            $inlineMsg = sprintf($tpl, $iTarget['username']);
            auditLog($logAction, sprintf($tpl, $iTarget['username']));
        } catch (Throwable $ex) {
            $inlineErr = 'Spalte „' . $col . '" fehlt in der Datenbank — bitte das Update ausführen (install/?repair=1).';
        }
    }
}
$perPage = 20;
$page = max(1, (int) ($_GET['seite'] ?? 1));
$q = trim((string) ($_GET['q'] ?? ''));
$role = (string) ($_GET['rolle'] ?? '');
$status = (string) ($_GET['status'] ?? '');
if (!in_array($role, ['member', 'moderator', 'admin'], true)) {
    $role = '';
}
if (!in_array($status, ['active', 'banned'], true)) {
    $status = '';
}
// v6.3: Filter nach Gruppe.
$groupFilter = (int) ($_GET['gruppe'] ?? 0);
$assignableGroups = array_values(array_filter(allGroups(), static fn(array $g): bool => (int) ($g['is_system'] ?? 0) !== 1));
if ($groupFilter > 0 && groupById($groupFilter) === null) {
    $groupFilter = 0;
}
$where = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(username LIKE :q1 OR display_name LIKE :q2 OR email LIKE :q3)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}
if ($role !== '') {
    $where[] = 'role = :role';
    $params[':role'] = $role;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($groupFilter > 0) {
    $where[] = 'group_id = :gid';
    $params[':gid'] = $groupFilter;
}
$whereSql = implode(' AND ', $where);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM {members} WHERE ' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
if ($page > $pages) {
    $page = $pages;
}
$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare('SELECT * FROM {members} WHERE ' . $whereSql . ' ORDER BY created_at DESC, id DESC LIMIT :lim OFFSET :off');
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();
$base = 'mitglieder.php?' . http_build_query(array_filter(['q' => $q !== '' ? $q : null, 'rolle' => $role !== '' ? $role : null, 'status' => $status !== '' ? $status : null, 'gruppe' => $groupFilter > 0 ? $groupFilter : null]));
?>
<?php admin_page_start('Mitglieder', 'mitglieder'); ?>
<p class="muted"><?php echo $total; ?> <?php echo $total === 1 ? 'Mitglied' : 'Mitglieder'; ?> · Mitglieder-Logins sind getrennt vom Admin-Login (Tabelle <code>members</code>, Admins in <code>users</code>).</p>
<?php if ($linkMsg !== ''): ?><p class="alert"><?php echo e($linkMsg); ?></p><?php endif; ?>
<?php if ($linkErr !== ''): ?><p class="alert alert-error"><?php echo e($linkErr); ?></p><?php endif; ?>
<?php if ($banMsg !== ''): ?><p class="alert"><?php echo e($banMsg); ?></p><?php endif; ?>
<?php if ($banErr !== ''): ?><p class="alert alert-error"><?php echo e($banErr); ?></p><?php endif; ?>
<?php if ($groupMsg !== ''): ?><p class="alert"><?php echo e($groupMsg); ?></p><?php endif; ?>
<?php if ($groupErr !== ''): ?><p class="alert alert-error"><?php echo e($groupErr); ?></p><?php endif; ?>
<?php if ($inlineMsg !== ''): ?><p class="alert"><?php echo e($inlineMsg); ?></p><?php endif; ?>
<?php if ($inlineErr !== ''): ?><p class="alert alert-error"><?php echo e($inlineErr); ?></p><?php endif; ?>
<details class="card">
  <summary>Panel-Admin als Mitglied</summary>
  <p class="muted">Angemeldeter Panel-Admin: <strong><?php echo e((string) ($panelAdmin['username'] ?? '')); ?></strong> ·
  <?php if ($linkedMember !== null): ?>Verknüpftes Mitglied mit demselben Benutzernamen: <strong><?php echo e($linkedMember['display_name']); ?></strong> (@<?php echo e($linkedMember['username']); ?>, Rolle <?php echo e(memberRoleLabel((string) $linkedMember['role'])); ?>, <?php echo e($linkedMember['status']); ?>) — der Panel-Admin kann sich im Mitglieder-Login mit seinem Admin-Passwort anmelden.<?php else: ?>Noch kein Mitgliedskonto mit demselben Benutzernamen — unten anlegen oder ein bestehendes Mitglied verknüpfen.<?php endif; ?></p>
  <form method="post" action="mitglieder.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="link_admin" value="create">
    <label>Neues Mitgliedskonto für den Panel-Admin — Benutzername
      <input type="text" name="link_username" value="<?php echo e((string) ($panelAdmin['username'] ?? '')); ?>" required maxlength="20">
    </label>
    <label>E-Mail (Pflicht, steht in der users-Tabelle nicht drin)
      <input type="email" name="link_email" required maxlength="255" placeholder="admin@beispiel.de">
    </label>
    <label>Anzeigename (optional)
      <input type="text" name="link_display" maxlength="50" placeholder="z. B. Rusher2510">
    </label>
    <p class="muted small">Das Mitgliedskonto bekommt die Rolle „Admin" und denselben Passwort-Hash wie der Panel-Admin — kein zweites Passwort, keine Klartext-Kopie. Bei einer Passwortänderung im Panel läuft der Hash mit.</p>
    <button class="btn" type="submit">Mitgliedskonto für Panel-Admin anlegen</button>
  </form>
  <form method="post" action="mitglieder.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="link_admin" value="existing">
    <label>Bestehendes Mitglied mit dem Panel-Admin verknüpfen
      <select name="link_member_id" required>
        <?php foreach ($allMembers as $am): ?><option value="<?php echo (int) $am['id']; ?>"><?php echo e($am['display_name']); ?> (@<?php echo e($am['username']); ?>, <?php echo e(memberRoleLabel((string) $am['role'])); ?>)</option><?php endforeach; ?>
      </select>
    </label>
    <p class="muted small">Setzt die Rolle des gewählten Mitglieds auf „Admin" und synchronisiert sein Passwort mit dem Panel-Admin-Passwort. Praktisch, wenn der Admin schon ein Mitgliedskonto mit anderem Namen hat (z. B. Rusher2510).</p>
    <button class="btn" type="submit">Ausgewähltes Mitglied verknüpfen</button>
  </form>
</details>
<form method="get" action="mitglieder.php" class="filter-bar">
  <input type="search" name="q" placeholder="Name oder E-Mail suchen …" value="<?php echo e($q); ?>">
  <select name="rolle">
    <option value="">Alle Rollen</option>
    <option value="member"<?php echo $role === 'member' ? ' selected' : ''; ?>>Mitglied</option>
    <option value="moderator"<?php echo $role === 'moderator' ? ' selected' : ''; ?>>Moderator</option>
    <option value="admin"<?php echo $role === 'admin' ? ' selected' : ''; ?>>Admin</option>
  </select>
  <select name="status">
    <option value="">Alle Status</option>
    <option value="active"<?php echo $status === 'active' ? ' selected' : ''; ?>>Aktiv</option>
    <option value="banned"<?php echo $status === 'banned' ? ' selected' : ''; ?>>Gesperrt</option>
  </select>
  <select name="gruppe">
    <option value="0">Alle Gruppen</option>
    <?php foreach ($assignableGroups as $ag): ?><option value="<?php echo (int) $ag['id']; ?>"<?php echo $groupFilter === (int) $ag['id'] ? ' selected' : ''; ?>><?php echo e((string) $ag['name']); ?></option><?php endforeach; ?>
  </select>
  <button class="btn" type="submit">Filtern</button>
  <?php if ($q !== '' || $role !== '' || $status !== '' || $groupFilter > 0): ?><a class="btn" href="mitglieder.php">Zurücksetzen</a><?php endif; ?>
</form>
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Name</th><th>E-Mail</th><th>E-Mail bestätigt</th><th>Rolle</th><th>Gruppe</th><th>Status</th><th>Sichtbarkeit</th><th>Punkte</th><th>Beitritt</th><th>Zuletzt online</th><th>Aktion</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><strong><?php echo e($r['display_name']); ?></strong> <?php echo verifiedBadgeHtml($r); ?><br><span class="muted small">@<?php echo e($r['username']); ?></span><?php if ((int) ($r['chat_banned'] ?? 0) === 1): ?><br><?php echo admin_badge('Chat-Sperre', 'warn'); ?><?php endif; ?><?php if ((int) ($r['shadow_banned'] ?? 0) === 1): ?><br><?php echo admin_badge('Shadow-Ban', 'danger'); ?> <span class="muted small">Beiträge nur für ihn sichtbar</span><?php endif; ?></td>
  <td><?php echo e($r['email']); ?></td>
  <td><?php if (!array_key_exists('email_confirmed_at', $r)): ?><span class="muted small">— (v7.6-Spalte fehlt)</span><?php elseif (!empty($r['email_confirmed_at'])): ?><?php echo admin_badge('Bestätigt', 'ok'); ?><br><span class="muted small"><?php echo e(formatDate((string) $r['email_confirmed_at'])); ?></span><?php else: ?><?php echo admin_badge('Nicht bestätigt', 'warn'); ?><br><span class="muted small">Login blockiert, bis die Mail bestätigt wird</span>
    <form method="post" action="mitglieder.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="inline_action" value="email_confirm">
      <input type="hidden" name="inline_member_id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small" type="submit" title="Konto ohne Mail-Link aktivieren">Manuell bestätigen</button>
    </form><?php endif; ?></td>
  <td><?php echo e(memberRoleLabel((string) $r['role'])); ?></td>
  <td><?php echo groupBadgeHtml($r); ?> <?php echo e(memberGroup($r)['name']); ?></td>
  <td><?php echo $r['status'] === 'banned' ? admin_badge('Gesperrt', 'danger') : admin_badge('Aktiv', 'ok'); ?><?php if ($r['status'] === 'banned'): ?><br><span class="muted small"><?php echo trim((string) ($r['banned_reason'] ?? '')) !== '' ? 'Grund: ' . e((string) $r['banned_reason']) . '<br>' : ''; ?><?php echo !empty($r['banned_at']) ? 'seit ' . e(formatDate((string) $r['banned_at'])) : ''; ?></span><?php endif; ?></td>
  <td><?php echo e(profileVisibilityLabel($r)); ?><?php echo (bool) ($r['invisible_mode'] ?? 0) ? '<br><span class="muted small">unsichtbar</span>' : ''; ?></td>
  <td><?php echo (int) ($r['points'] ?? 0); ?></td>
  <td><?php echo e(formatDate($r['created_at'])); ?></td>
  <td><?php echo $r['last_login'] ? e(formatDate($r['last_login'])) : '—'; ?></td>
  <td>
    <a class="btn btn-small" href="mitglied-bearbeiten.php?id=<?php echo (int) $r['id']; ?>">Bearbeiten →</a>
    <?php if ($r['status'] === 'banned'): ?>
    <form method="post" action="mitglieder.php" class="inline-form" onsubmit="return confirm('Mitglied „<?php echo e(addslashes((string) $r['username'])); ?>“ wirklich entsperren?');">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="ban_action" value="entsperren">
      <input type="hidden" name="ban_member_id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-ghost" type="submit">Entsperren</button>
    </form>
    <?php else: ?>
    <form method="post" action="mitglieder.php" class="inline-form" onsubmit="return confirm('Mitglied „<?php echo e(addslashes((string) $r['username'])); ?>“ wirklich sperren? Es kann sich dann nicht mehr einloggen.');">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="ban_action" value="sperren">
      <input type="hidden" name="ban_member_id" value="<?php echo (int) $r['id']; ?>">
      <input type="text" name="ban_reason" placeholder="Grund (optional, z.B. Spam)" maxlength="255" size="20">
      <button class="btn btn-small btn-danger" type="submit">Sperren</button>
    </form>
    <?php endif; ?>
    <form method="post" action="mitglieder.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="group_action" value="1">
      <input type="hidden" name="group_member_id" value="<?php echo (int) $r['id']; ?>">
      <select name="group_id">
        <?php foreach ($assignableGroups as $ag): ?><option value="<?php echo (int) $ag['id']; ?>"<?php echo (int) (memberGroup($r)['id'] ?? 0) === (int) $ag['id'] ? ' selected' : ''; ?>><?php echo e((string) $ag['name']); ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-small btn-ghost" type="submit">Gruppe setzen</button>
    </form>
    <?php $chatBanned = (int) ($r['chat_banned'] ?? 0) === 1; $isVerified = (int) ($r['verified'] ?? 0) === 1; $isShadow = (int) ($r['shadow_banned'] ?? 0) === 1; ?>
    <form method="post" action="mitglieder.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="inline_action" value="<?php echo $chatBanned ? 'chat_unban' : 'chat_ban'; ?>">
      <input type="hidden" name="inline_member_id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-ghost" type="submit" title="Mitglied kann dann nicht mehr in der Shoutbox schreiben"><?php echo $chatBanned ? 'Chat-Sperre aufheben' : 'Chat sperren'; ?></button>
    </form>
    <form method="post" action="mitglieder.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="inline_action" value="<?php echo $isVerified ? 'unverify' : 'verify'; ?>">
      <input type="hidden" name="inline_member_id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-ghost" type="submit" title="Verifizierungs-Haken (✓-Badge) neben dem Namen"><?php echo $isVerified ? 'Verifizierung entfernen' : 'Verifizieren ✓'; ?></button>
    </form>
    <form method="post" action="mitglieder.php" class="inline-form">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="inline_action" value="<?php echo $isShadow ? 'shadow_unban' : 'shadow_ban'; ?>">
      <input type="hidden" name="inline_member_id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-ghost" type="submit" title="Beiträge des Mitglieds sind dann nur noch für ihn selbst sichtbar (Wall, Forum, Shoutbox, Gästebuch)"><?php echo $isShadow ? 'Shadow-Ban aufheben' : 'Shadow-Ban'; ?></button>
    </form>
    <form method="post" action="mitglieder.php" class="inline-form" onsubmit="return confirm('Mitglied „<?php echo e(addslashes((string) $r['username'])); ?>“ wirklich LÖSCHEN? Favoriten und Reset-Links werden mitgelöscht, Gästebuch-Einträge bleiben als Gast-Einträge erhalten.');">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="inline_action" value="delete">
      <input type="hidden" name="inline_member_id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php if ($rows === []): ?><p class="muted">Keine Mitglieder gefunden.</p><?php endif; ?>
<?php if ($pages > 1): ?>
<p class="pagination">Seite <?php echo $page; ?> von <?php echo $pages; ?>
<?php if ($page > 1): ?> <a class="btn btn-small btn-ghost" href="<?php echo e($base . '&seite=' . ($page - 1)); ?>">← Zurück</a><?php endif; ?>
<?php if ($page < $pages): ?> <a class="btn btn-small btn-ghost" href="<?php echo e($base . '&seite=' . ($page + 1)); ?>">Weiter →</a><?php endif; ?></p>
<?php endif; ?>
<?php admin_page_end(); ?>
