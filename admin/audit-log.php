<?php
// v6.4 Admin: Audit-Log — wer hat wann was im Admin-Panel gemacht?
// Filter: Admin (Benutzername), Aktion, Datum (von/bis), Suche in Details.
// Paginierung: 25 Einträge je Seite. Nur Panel-Admins.
// Geloggt wird u. a.: Admin-Login/Logout, Mitglied sperren/entsperren,
// Gruppe ändern, Berechtigung ändern, Einstellungen ändern, Beitrag /
// Gästebuch / Feedback löschen, Link-/E-Mail-/IP-Sperrliste ändern,
// 2FA ein-/ausschalten, Login-Sperre aufheben, Passwort ändern.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();

$filterAdmin = trim((string) ($_GET['admin'] ?? ''));
$filterAction = trim((string) ($_GET['aktion'] ?? ''));
$filterFrom = trim((string) ($_GET['von'] ?? ''));
$filterTo = trim((string) ($_GET['bis'] ?? ''));
$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['seite'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

$actions = [];
$total = 0;
$rows = [];
try {
    $actions = array_column(
        $pdo->query('SELECT DISTINCT action FROM {admin_audit_log} ORDER BY action ASC')->fetchAll(),
        'action'
    );
    $where = ['1 = 1'];
    $params = [];
    if ($filterAdmin !== '') { $where[] = 'admin_username LIKE :admin'; $params[':admin'] = '%' . $filterAdmin . '%'; }
    if ($filterAction !== '') { $where[] = 'action = :act'; $params[':act'] = $filterAction; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterFrom) === 1) { $where[] = 'created_at >= :von'; $params[':von'] = $filterFrom . ' 00:00:00'; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterTo) === 1) { $where[] = 'created_at <= :bis'; $params[':bis'] = $filterTo . ' 23:59:59'; }
    if ($search !== '') { $where[] = '(details LIKE :q OR admin_username LIKE :q2)'; $params[':q'] = '%' . $search . '%'; $params[':q2'] = '%' . $search . '%'; }
    $whereSql = implode(' AND ', $where);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM {admin_audit_log} WHERE ' . $whereSql);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT * FROM {admin_audit_log} WHERE ' . $whereSql . ' ORDER BY created_at DESC, id DESC LIMIT :lim OFFSET :off');
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
} catch (Throwable $ex) {
    $rows = [];
    $total = 0;
}
$pages = max(1, (int) ceil($total / $perPage));
if ($page > $pages) { $page = $pages; }
$baseQuery = http_build_query(array_filter([
    'admin' => $filterAdmin, 'aktion' => $filterAction, 'von' => $filterFrom,
    'bis' => $filterTo, 'q' => $search,
], static fn($v) => $v !== ''));

admin_page_start('Audit-Log', 'audit-log', [
    'subtitle' => 'Protokoll aller Admin-Aktionen (' . $total . ' Einträge). Nur Moderation: <a href="modlog.php">Mod-Log →</a>',
]);
?>
<form method="get" action="audit-log.php" class="filter-bar">
  <input type="search" name="admin" placeholder="Admin (Benutzername)" value="<?php echo e($filterAdmin); ?>" aria-label="Nach Admin filtern">
  <select name="aktion" aria-label="Nach Aktion filtern">
    <option value="">Alle Aktionen</option>
    <?php foreach ($actions as $a): ?>
    <option value="<?php echo e($a); ?>"<?php echo $filterAction === $a ? ' selected' : ''; ?>><?php echo e($a); ?></option>
    <?php endforeach; ?>
  </select>
  <label>von <input type="date" name="von" value="<?php echo e($filterFrom); ?>"></label>
  <label>bis <input type="date" name="bis" value="<?php echo e($filterTo); ?>"></label>
  <input type="search" name="q" placeholder="Suche in Details" value="<?php echo e($search); ?>" aria-label="In Details suchen">
  <button class="btn btn-small" type="submit">Filtern</button>
  <?php if ($baseQuery !== ''): ?><a class="btn btn-small btn-ghost" href="audit-log.php">Filter zurücksetzen</a><?php endif; ?>
</form>
<?php if ($rows === []): ?>
  <p class="muted">Keine Einträge gefunden (Tabelle fehlt auf alten DBs — bitte das Update ausführen, danach werden neue Aktionen geloggt).</p>
<?php else: ?>
<div class="table-wrap"><table class="admin-table">
  <thead><tr><th>Zeit</th><th>Admin</th><th>Aktion</th><th>Details</th><th>IP</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?php echo e((string) $r['created_at']); ?></td>
      <td><?php echo e((string) $r['admin_username']); ?></td>
      <td><code><?php echo e((string) $r['action']); ?></code></td>
      <td><?php echo e((string) $r['details']); ?></td>
      <td><?php echo e((string) $r['ip']); ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="muted">Seite <?php echo $page; ?> von <?php echo $pages; ?> · <?php echo $total; ?> Einträge gesamt</p>
<p>
  <?php if ($page > 1): ?><a class="btn btn-small" href="audit-log.php?seite=<?php echo $page - 1; ?><?php echo $baseQuery !== '' ? '&amp;' . e($baseQuery) : ''; ?>">← Zurück</a><?php endif; ?>
  <?php if ($page < $pages): ?><a class="btn btn-small" href="audit-log.php?seite=<?php echo $page + 1; ?><?php echo $baseQuery !== '' ? '&amp;' . e($baseQuery) : ''; ?>">Weiter →</a><?php endif; ?>
</p>
<?php endif; ?>
<?php admin_page_end(); ?>
