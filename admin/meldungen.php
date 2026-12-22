<?php
// v8.3.1 Admin: Meldungen prüfen — Karten mit Ziel-Vorschau, Melde-Grund-
// Kategorie, Ansehen-Link und direkten Aktionen (Ausblenden, Inhalt
// löschen, Verwarnen, Geprüft/Ablehnen). Filter: Typ, Status, Kategorie,
// Suche. Aktionen zentral in includes/reports.php.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reports.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $msg = reportHandleAdminAction((string) ($_POST['action'] ?? ''), (int) ($_POST['id'] ?? 0));
}

$typFilter = (string) ($_GET['typ'] ?? '');
if ($typFilter !== '' && !isset(reportTypeLabels()[$typFilter])) {
    $typFilter = '';
}
$statusFilter = (string) ($_GET['status'] ?? 'offen');
if (!in_array($statusFilter, ['offen', 'erledigt', 'alle'], true)) {
    $statusFilter = 'offen';
}
$kategorie = (string) ($_GET['kategorie'] ?? '');
if ($kategorie !== '' && !reportReasonCategoryValid($kategorie)) {
    $kategorie = '';
}
$suche = trim((string) ($_GET['q'] ?? ''));

$open = 0;
$categoryCounts = [];
$typeCounts = [];
try {
    $open = (int) $pdo->query("SELECT COUNT(*) FROM {reports} WHERE status = 'open'")->fetchColumn();
    foreach ($pdo->query("SELECT reason_category, COUNT(*) AS n FROM {reports} WHERE status = 'open' GROUP BY reason_category")->fetchAll() as $cc) {
        $categoryCounts[(string) $cc['reason_category']] = (int) $cc['n'];
    }
    foreach ($pdo->query("SELECT target_type, COUNT(*) AS n FROM {reports} WHERE status = 'open' GROUP BY target_type")->fetchAll() as $tc) {
        $typeCounts[(string) $tc['target_type']] = (int) $tc['n'];
    }
} catch (Throwable $ex) {
}

$where = ['1 = 1'];
$params = [];
if ($statusFilter === 'offen') {
    $where[] = "r.status = 'open'";
} elseif ($statusFilter === 'erledigt') {
    $where[] = "r.status <> 'open'";
}
if ($typFilter !== '') {
    $where[] = 'r.target_type = ?';
    $params[] = $typFilter;
}
if ($kategorie !== '') {
    try {
        $pdo->query('SELECT reason_category FROM {reports} LIMIT 1');
        $where[] = 'r.reason_category = ?';
        $params[] = $kategorie;
    } catch (Throwable $ex) {
    }
}
if ($suche !== '') {
    $where[] = '(r.reason LIKE ? OR m.username LIKE ? OR m.display_name LIKE ? OR CAST(r.target_id AS CHAR) = ?)';
    $like = '%' . $suche . '%';
    array_push($params, $like, $like, $like, $suche);
}
$stmt = $pdo->prepare('SELECT r.*, m.username AS reporter_name, m.display_name AS reporter_display FROM {reports} r LEFT JOIN {members} m ON m.id = r.reporter_id WHERE ' . implode(' AND ', $where) . ' ORDER BY r.created_at DESC, r.id DESC LIMIT 50');
$stmt->execute($params);
$rows = $stmt->fetchAll();
$keepQuery = 'status=' . urlencode($statusFilter)
    . ($typFilter !== '' ? '&typ=' . urlencode($typFilter) : '')
    . ($kategorie !== '' ? '&kategorie=' . urlencode($kategorie) : '')
    . ($suche !== '' ? '&q=' . urlencode($suche) : '');

admin_page_start('Meldungen (' . $open . ' offen)', 'meldungen', [
    'subtitle' => 'Alle Meldungen mit Vorschau des gemeldeten Inhalts, Melde-Grund und direkten Aktionen: Ansehen, Ausblenden, Inhalt löschen, Verwarnen, Geprüft/Ablehnen. Der Melder bleibt anonym — nur der Admin sieht, wer gemeldet hat.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<form method="get" action="meldungen.php" class="filter-bar">
  <select name="status" aria-label="Nach Status filtern">
    <option value="offen"<?php echo $statusFilter === 'offen' ? ' selected' : ''; ?>>Nur offene</option>
    <option value="erledigt"<?php echo $statusFilter === 'erledigt' ? ' selected' : ''; ?>>Nur erledigte</option>
    <option value="alle"<?php echo $statusFilter === 'alle' ? ' selected' : ''; ?>>Offene + erledigte</option>
  </select>
  <select name="typ" aria-label="Nach Typ filtern">
    <option value="">Alle Typen</option>
    <?php foreach (reportTypeLabels() as $tKey => $tLabel): ?>
      <option value="<?php echo e($tKey); ?>"<?php echo $typFilter === $tKey ? ' selected' : ''; ?>><?php echo e($tLabel); ?> (<?php echo (int) ($typeCounts[$tKey] ?? 0); ?> offen)</option>
    <?php endforeach; ?>
  </select>
  <select name="kategorie" aria-label="Nach Melde-Grund filtern">
    <option value="">Alle Melde-Gründe</option>
    <?php foreach (reportReasonCategories() as $catKey => $catLabel): ?>
      <option value="<?php echo e($catKey); ?>"<?php echo $kategorie === $catKey ? ' selected' : ''; ?>><?php echo e($catLabel); ?> (<?php echo (int) ($categoryCounts[$catKey] ?? 0); ?> offen)</option>
    <?php endforeach; ?>
  </select>
  <input type="search" name="q" value="<?php echo e($suche); ?>" placeholder="Suchen (Grund, Melder, Ziel-ID) …" aria-label="Meldungen suchen">
  <button class="btn btn-small" type="submit">Filtern</button>
  <a class="btn btn-small btn-ghost" href="moderation.php?typ=meldung">Moderations-Queue →</a>
</form>
<h2>Meldungen (<?php echo count($rows); ?>)</h2>
<?php if ($rows === []): ?><p class="muted">Keine Meldungen in dieser Auswahl.</p>
<?php else: ?>
<?php foreach ($rows as $r): ?>
<?php echo reportCardHtml($r, 'meldungen.php', $keepQuery); ?>
<?php endforeach; ?>
<?php endif; ?>
<?php admin_page_end(); ?>
