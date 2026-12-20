<?php
// v6.8 Admin: Bereinigung — alte Daten nach Typ und Alter löschen
// (Chat-Nachrichten, erledigte Meldungen, Benachrichtigungen,
// Login-Verlauf; Standard 90 Tage, wählbar 30/90/180/365), inaktive Konten
// (länger als X Tage nicht eingeloggt, max. 50 pro Lauf) inkl. Daten löschen,
// Team-Übersicht „heute aktiv". Löschen nur nach Vorschau + Bestätigung,
// jeder Lauf landet im Audit-Log. Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/community.php'; // deleteWallPostCompletely()
require_once __DIR__ . '/../includes/forum.php'; // deleteForumPostCompletely(), deleteForumTopicCompletely()
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

$allowedAges = [30, 90, 180, 365];
$age = (int) ($_POST['alter'] ?? $_GET['alter'] ?? 90);
if (!in_array($age, $allowedAges, true)) {
    $age = 90;
}
$types = [
    'chat_messages' => 'Chat-Nachrichten (Räume + privat)',
    'chat_reports_done' => 'Erledigte Chat-Meldungen (geprüft/abgelehnt)',
    'reports_done' => 'Erledigte Meldungen (geprüft/abgelehnt)',
    'notifications' => 'Benachrichtigungen',
    'login_history' => 'Login-Verlauf',
];
$selectedTypes = $_POST['typen'] ?? $_GET['typen'] ?? array_keys($types);
if (is_string($selectedTypes)) {
    // Ein einzelner Wert (z. B. ohne [] im Feldnamen) gilt als ein Typ.
    $selectedTypes = [$selectedTypes];
}
if (!is_array($selectedTypes)) {
    $selectedTypes = [];
}
$selectedTypes = array_values(array_intersect($selectedTypes, array_keys($types)));
$deleteInactive = isset($_POST['inaktive']) || isset($_GET['inaktive']);

/** Anzahl löschbarer Zeilen je Typ (älter als $age Tage). */
function cleanupCounts(PDO $pdo, int $age, array $types): array
{
    $out = [];
    $sqls = [
        'chat_messages' => 'SELECT COUNT(*) FROM {chat_messages} WHERE created_at < DATE_SUB(NOW(), INTERVAL :age DAY)',
        'chat_reports_done' => "SELECT COUNT(*) FROM {chat_reports} WHERE status <> 'open' AND created_at < DATE_SUB(NOW(), INTERVAL :age DAY)",
        'reports_done' => "SELECT COUNT(*) FROM {reports} WHERE status <> 'open' AND created_at < DATE_SUB(NOW(), INTERVAL :age DAY)",
        'notifications' => 'SELECT COUNT(*) FROM {notifications} WHERE created_at < DATE_SUB(NOW(), INTERVAL :age DAY)',
        'login_history' => 'SELECT COUNT(*) FROM {login_history} WHERE created_at < DATE_SUB(NOW(), INTERVAL :age DAY)',
    ];
    foreach ($types as $t) {
        try {
            $stmt = $pdo->prepare($sqls[$t]);
            $stmt->execute([':age' => $age]);
            $out[$t] = (int) $stmt->fetchColumn();
        } catch (Throwable $ex) {
            $out[$t] = 0;
        }
    }
    return $out;
}

/** Inaktive Konten: nicht eingeloggt seit $age Tagen (max. 50), mit letztem Login. */
function inactiveAccounts(PDO $pdo, int $age): array
{
    try {
        $stmt = $pdo->prepare('SELECT id, username, display_name, last_login, created_at FROM {members} WHERE last_login IS NOT NULL AND last_login < DATE_SUB(NOW(), INTERVAL :age DAY) ORDER BY last_login ASC LIMIT 50');
        $stmt->execute([':age' => $age]);
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

$counts = cleanupCounts($pdo, $age, array_keys($types));
$inactive = inactiveAccounts($pdo, $age);

// Schritt 2: Löschen nach Bestätigung (POST mit bestaetigen=1).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bestaetigen'])) {
    csrf_check();
    $deleted = [];
    $sqls = [
        'chat_messages' => 'DELETE FROM {chat_messages} WHERE created_at < DATE_SUB(NOW(), INTERVAL :age DAY) LIMIT 50',
        'chat_reports_done' => "DELETE FROM {chat_reports} WHERE status <> 'open' AND created_at < DATE_SUB(NOW(), INTERVAL :age DAY) LIMIT 50",
        'reports_done' => "DELETE FROM {reports} WHERE status <> 'open' AND created_at < DATE_SUB(NOW(), INTERVAL :age DAY) LIMIT 50",
        'notifications' => 'DELETE FROM {notifications} WHERE created_at < DATE_SUB(NOW(), INTERVAL :age DAY) LIMIT 50',
        'login_history' => 'DELETE FROM {login_history} WHERE created_at < DATE_SUB(NOW(), INTERVAL :age DAY) LIMIT 50',
    ];
    foreach ($selectedTypes as $t) {
        try {
            $stmt = $pdo->prepare($sqls[$t]);
            $stmt->execute([':age' => $age]);
            $deleted[$t] = $stmt->rowCount();
        } catch (Throwable $ex) {
            $deleted[$t] = 0;
        }
    }
    $deletedMembers = 0;
    if ($deleteInactive) {
        foreach ($inactive as $m) {
            $mid = (int) $m['id'];
            try {
                // Wall-Beiträge (mit Likes/Kommentaren/Bild) sauber löschen.
                foreach ($pdo->query('SELECT id FROM {wall_posts} WHERE member_id = ' . $mid)->fetchAll() as $row) {
                    deleteWallPostCompletely((int) $row['id']);
                }
                // Forum-Beiträge/-Themen des Mitglieds löschen.
                foreach ($pdo->query('SELECT id FROM {forum_posts} WHERE member_id = ' . $mid)->fetchAll() as $row) {
                    deleteForumPostCompletely((int) $row['id']);
                }
                foreach ($pdo->query('SELECT id FROM {forum_topics} WHERE member_id = ' . $mid)->fetchAll() as $row) {
                    deleteForumTopicCompletely((int) $row['id']);
                }
                // Gästebuch bleibt als Gast-Eintrag mit altem Namen erhalten.
                $pdo->prepare('UPDATE {guestbook} SET member_id = NULL WHERE member_id = :m')->execute([':m' => $mid]);
                // v8.1.0: Chat-Daten des Mitglieds (Nachrichten, Reaktionen,
                // Raum-Mitgliedschaften, Lesestände, Sanktionen, Meldungen).
                foreach ([
                    'DELETE FROM {chat_reactions} WHERE member_id = :m',
                    'DELETE FROM {chat_room_members} WHERE member_id = :m',
                    'DELETE FROM {chat_reads} WHERE member_id = :m',
                    'DELETE FROM {chat_typing} WHERE member_id = :m',
                    'DELETE FROM {chat_prefs} WHERE member_id = :m',
                    'DELETE FROM {chat_sanctions} WHERE member_id = :m',
                    'DELETE FROM {chat_reports} WHERE reporter_id = :m',
                    'DELETE FROM {chat_messages} WHERE sender_id = :m OR recipient_id = :m',
                ] as $chatSql) {
                    try { $pdo->prepare($chatSql)->execute([':m' => $mid]); } catch (Throwable $ex) {}
                }
                $pdo->prepare('DELETE FROM {notifications} WHERE member_id = :m1 OR actor_member_id = :m2')->execute([':m1' => $mid, ':m2' => $mid]);
                $pdo->prepare('DELETE FROM {member_favorites} WHERE member_id = :m')->execute([':m' => $mid]);
                $pdo->prepare('DELETE FROM {points_log} WHERE member_id = :m')->execute([':m' => $mid]);
                $pdo->prepare('DELETE FROM {password_resets} WHERE member_id = :m')->execute([':m' => $mid]);
                $pdo->prepare('DELETE FROM {friends} WHERE requester_id = :m1 OR addressee_id = :m2')->execute([':m1' => $mid, ':m2' => $mid]);
                $pdo->prepare('DELETE FROM {blocks} WHERE blocker_id = :m1 OR blocked_id = :m2')->execute([':m1' => $mid, ':m2' => $mid]);
                $pdo->prepare('DELETE FROM {squad_memberships} WHERE member_id = :m')->execute([':m' => $mid]);
                $pdo->prepare('DELETE FROM {wall_likes} WHERE member_id = :m')->execute([':m' => $mid]);
                $pdo->prepare('DELETE FROM {wall_comment_likes} WHERE member_id = :m')->execute([':m' => $mid]);
                $pdo->prepare('DELETE FROM {wall_comments} WHERE member_id = :m')->execute([':m' => $mid]);
                $pdo->prepare('DELETE FROM {members} WHERE id = :m')->execute([':m' => $mid]);
                $deletedMembers++;
            } catch (Throwable $ex) {
                // Ein Mitglied darf den Lauf nicht abbrechen — weiter mit dem nächsten.
            }
        }
    }
    $summary = [];
    foreach ($deleted as $t => $n) {
        $summary[] = $types[$t] . ': ' . $n;
    }
    if ($deleteInactive) {
        $summary[] = 'Inaktive Konten: ' . $deletedMembers;
    }
    $msg = 'Bereinigung abgeschlossen (älter als ' . $age . ' Tage, max. 50 je Typ/Konten): ' . implode(' · ', $summary) . '.';
    auditLog('bereinigung', 'Bereinigung (älter als ' . $age . ' Tage): ' . implode(' · ', $summary) . '.');
    $counts = cleanupCounts($pdo, $age, array_keys($types));
    $inactive = inactiveAccounts($pdo, $age);
}

// Team-Übersicht „heute aktiv": Panel-Admins (user_sessions) + Mod/Admin-Mitglieder.
$team = [];
try {
    $team = $pdo->query("SELECT u.username AS name, 'Panel-Admin' AS rolle, MAX(s.last_activity) AS letzte FROM {users} u LEFT JOIN {user_sessions} s ON s.user_type = 'admin' AND s.user_id = u.id GROUP BY u.id, u.username ORDER BY u.username ASC")->fetchAll();
} catch (Throwable $ex) {
}
$teamMembers = [];
try {
    $teamMembers = $pdo->query("SELECT m.display_name AS name, g.name AS rolle, m.last_activity AS letzte FROM {members} m JOIN {member_groups} g ON g.id = m.group_id WHERE g.slug IN ('admin', 'moderator') AND m.status = 'active' ORDER BY m.last_activity DESC LIMIT 20")->fetchAll();
} catch (Throwable $ex) {
}

admin_page_start('Bereinigung', 'bereinigung', [
    'subtitle' => 'Alte Daten und inaktive Konten löschen — nur nach Vorschau und Bestätigung, max. 50 pro Lauf, jeder Lauf steht im Audit-Log.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<div class="card">
  <h2>Alte Daten löschen</h2>
  <form method="post" action="bereinigung.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <label>Alter (löschen, was älter ist als …)
      <select name="alter">
        <?php foreach ($allowedAges as $a): ?><option value="<?php echo $a; ?>"<?php echo $age === $a ? ' selected' : ''; ?>><?php echo $a; ?> Tage</option><?php endforeach; ?>
      </select>
    </label>
    <p class="muted">Vorschau (älter als <?php echo $age; ?> Tage):</p>
    <ul>
      <?php foreach ($types as $key => $label): ?>
      <li><label><input type="checkbox" name="typen[]" value="<?php echo e($key); ?>"<?php echo in_array($key, $selectedTypes, true) ? ' checked' : ''; ?>> <?php echo e($label); ?> — <strong><?php echo (int) ($counts[$key] ?? 0); ?></strong> Einträge (max. 50 pro Lauf)</label></li>
      <?php endforeach; ?>
      <li><label><input type="checkbox" name="inaktive" value="1"<?php echo $deleteInactive ? ' checked' : ''; ?>> Inaktive Konten löschen (länger als <?php echo $age; ?> Tage nicht eingeloggt, inkl. ihrer Daten) — <strong><?php echo count($inactive); ?></strong> Konten gefunden (max. 50 pro Lauf)</label></li>
    </ul>
    <?php if ($deleteInactive && $inactive !== []): ?>
    <p class="muted small">Diese Konten würden gelöscht: <?php echo e(implode(', ', array_map(static fn(array $m): string => (string) $m['username'] . ' (zuletzt ' . (string) $m['last_login'] . ')', $inactive))); ?></p>
    <?php endif; ?>
    <p class="muted small">Gelöscht wird nur, was älter ist als das gewählte Alter — neuere Daten bleiben. Erledigte Meldungen sind nur geprüfte/abgeleitete Meldungen; offene Meldungen werden nie gelöscht. Inaktive Konten ohne Login (last_login leer) werden nicht gelöscht — nur Konten, die sich schon einmal eingeloggt haben und seitdem inaktiv sind.</p>
    <button class="btn btn-danger" type="submit" name="bestaetigen" value="1" onclick="return confirm('Wirklich löschen? Das kann nicht rückgängig gemacht werden. Bitte vorher ein Backup anlegen (System → Export & Backup).');">Ausgewähltes jetzt löschen</button>
  </form>
</div>

<div class="card">
  <h2>Team — heute aktiv</h2>
  <p class="muted">Panel-Admins und Moderatoren/Admin-Mitglieder mit letzter Aktivität.</p>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Name</th><th>Rolle</th><th>Letzte Aktivität</th><th>Heute aktiv?</th></tr></thead>
    <tbody>
    <?php foreach ($team as $t): $todayActive = !empty($t['letzte']) && substr((string) $t['letzte'], 0, 10) === date('Y-m-d'); ?>
      <tr><td><?php echo e((string) $t['name']); ?></td><td><?php echo e((string) $t['rolle']); ?></td><td><?php echo e((string) ($t['letzte'] ?? '—')); ?></td><td><?php echo $todayActive ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td></tr>
    <?php endforeach; ?>
    <?php foreach ($teamMembers as $t): $todayActive = !empty($t['letzte']) && substr((string) $t['letzte'], 0, 10) === date('Y-m-d'); ?>
      <tr><td><?php echo e((string) $t['name']); ?></td><td>Mitglied · <?php echo e((string) $t['rolle']); ?></td><td><?php echo e((string) ($t['letzte'] ?? '—')); ?></td><td><?php echo $todayActive ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php admin_page_end(); ?>
