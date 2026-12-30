<?php
// v11.0.0 Admin: Wochenbericht — letzte 7 Tage im Vergleich zu den
// 7 Tagen davor (neue Mitglieder, Wall, Forum, Chat, Punkte, Shop,
// Haustier-Pflege, Top-Mitglieder). Wird beim Aufruf live aus der DB
// berechnet („lazy", kein Cronjob, nichts wird gespeichert).
// Nur Panel-Admins (requireLogin wie alle Admin-Seiten).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();

/**
 * Eine Kennzahl für beide Zeiträume holen.
 * $sql muss :from/:to als Platzhalter nutzen und einen Zahlenwert liefern.
 * Fehlt eine Tabelle (alte DB vor einem Update), kommt null zurück und
 * die Zeile wird als „nicht verfügbar" angezeigt statt die Seite zu brechen.
 *
 * @return array{0: ?int, 1: ?int} [letzte 7 Tage, 7 Tage davor]
 */
function wochenberichtWerte(PDO $pdo, string $sql): array
{
    $werte = [];
    foreach ([['-7 days', 'now'], ['-14 days', '-7 days']] as [$from, $to]) {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':from' => date('Y-m-d H:i:s', strtotime($from)),
                ':to' => date('Y-m-d H:i:s', strtotime($to)),
            ]);
            $werte[] = (int) $stmt->fetchColumn();
        } catch (Throwable $ex) {
            $werte[] = null;
        }
    }
    return [$werte[0], $werte[1]];
}

// [Beschriftung, SQL mit :from/:to, Hinweis]
$kennzahlen = [
    ['Neue Mitglieder',
        'SELECT COUNT(*) FROM {members} WHERE created_at >= :from AND created_at < :to',
        'Registrierungen im Zeitraum'],
    ['Wall-Beiträge',
        'SELECT COUNT(*) FROM {wall_posts} WHERE created_at >= :from AND created_at < :to',
        ''],
    ['Wall-Kommentare',
        'SELECT COUNT(*) FROM {wall_comments} WHERE created_at >= :from AND created_at < :to',
        ''],
    ['Forum-Themen',
        'SELECT COUNT(*) FROM {forum_topics} WHERE created_at >= :from AND created_at < :to',
        'Neu eröffnete Themen'],
    ['Forum-Beiträge',
        'SELECT COUNT(*) FROM {forum_posts} WHERE created_at >= :from AND created_at < :to',
        'Antworten inkl. Startbeiträge'],
    ['Chat-Nachrichten',
        'SELECT COUNT(*) FROM {chat_messages} WHERE is_deleted = 0 AND created_at >= :from AND created_at < :to',
        'Ohne gelöschte Nachrichten'],
    ['Vergebene Punkte',
        'SELECT COALESCE(SUM(points), 0) FROM {points_log} WHERE points > 0 AND created_at >= :from AND created_at < :to',
        'Nur Gutschriften, keine Abzüge/Käufe'],
    ['Shop-Käufe',
        'SELECT COUNT(*) FROM {member_inventory} WHERE gifted_by IS NULL AND bought_at >= :from AND bought_at < :to',
        'Punkte-Shop, ohne Geschenke'],
    ['Haustier-Pflegeaktionen',
        'SELECT COUNT(*) FROM {pet_care_log} WHERE created_at >= :from AND created_at < :to',
        'Füttern, Spielen, Waschen usw.'],
];

$zeilen = [];
foreach ($kennzahlen as [$label, $sql, $hinweis]) {
    [$aktuell, $vorher] = wochenberichtWerte($pdo, $sql);
    $zeilen[] = ['label' => $label, 'hinweis' => $hinweis, 'aktuell' => $aktuell, 'vorher' => $vorher];
}

// Top-Mitglieder der letzten 7 Tage: einmal nach verdienten Punkten,
// einmal nach Aktivität (Wall + Forum + Chat zusammen).
$seit = date('Y-m-d H:i:s', strtotime('-7 days'));
$topPunkte = [];
try {
    $stmt = $pdo->prepare(
        'SELECT m.username, m.display_name, SUM(p.points) AS wert
         FROM {points_log} p JOIN {members} m ON m.id = p.member_id
         WHERE p.points > 0 AND p.created_at >= :seit
         GROUP BY m.id, m.username, m.display_name
         ORDER BY wert DESC LIMIT 5'
    );
    $stmt->execute([':seit' => $seit]);
    $topPunkte = $stmt->fetchAll();
} catch (Throwable $ex) {
    $topPunkte = [];
}
$topAktiv = [];
try {
    $stmt = $pdo->prepare(
        'SELECT m.username, m.display_name, COUNT(*) AS wert FROM (
             SELECT member_id FROM {wall_posts} WHERE created_at >= :s1
             UNION ALL SELECT member_id FROM {wall_comments} WHERE created_at >= :s2
             UNION ALL SELECT member_id FROM {forum_posts} WHERE created_at >= :s3
             UNION ALL SELECT sender_id AS member_id FROM {chat_messages} WHERE is_deleted = 0 AND created_at >= :s4
         ) a JOIN {members} m ON m.id = a.member_id
         GROUP BY m.id, m.username, m.display_name
         ORDER BY wert DESC LIMIT 5'
    );
    $stmt->execute([':s1' => $seit, ':s2' => $seit, ':s3' => $seit, ':s4' => $seit]);
    $topAktiv = $stmt->fetchAll();
} catch (Throwable $ex) {
    $topAktiv = [];
}

$vonAktuell = formatDate(date('Y-m-d', strtotime('-7 days')));
$bisAktuell = formatDate(date('Y-m-d'));
$vonVorher = formatDate(date('Y-m-d', strtotime('-14 days')));
$bisVorher = formatDate(date('Y-m-d', strtotime('-7 days')));

admin_page_start('Wochenbericht', 'wochenbericht', [
    'subtitle' => 'Letzte 7 Tage (' . $vonAktuell . ' – ' . $bisAktuell . ') im Vergleich zu den 7 Tagen davor ('
        . $vonVorher . ' – ' . $bisVorher . '). Wird beim Aufruf live berechnet — kein Cronjob nötig.',
]);
?>
<div class="card">
  <h2>📊 Kennzahlen: diese Woche vs. Woche davor</h2>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Kennzahl</th><th>Letzte 7 Tage</th><th>7 Tage davor</th><th>Veränderung</th></tr></thead>
    <tbody>
    <?php foreach ($zeilen as $z): ?>
      <tr>
        <td><strong><?php echo e($z['label']); ?></strong>
          <?php if ($z['hinweis'] !== ''): ?><br><span class="muted small"><?php echo e($z['hinweis']); ?></span><?php endif; ?>
        </td>
        <?php if ($z['aktuell'] === null || $z['vorher'] === null): ?>
          <td colspan="3"><?php echo admin_badge('Nicht verfügbar', 'muted'); ?> <span class="muted small">Tabelle fehlt — bitte das Update ausführen.</span></td>
        <?php else: ?>
          <?php $diff = $z['aktuell'] - $z['vorher']; ?>
          <td><strong><?php echo number_format($z['aktuell'], 0, ',', '.'); ?></strong></td>
          <td><?php echo number_format($z['vorher'], 0, ',', '.'); ?></td>
          <td>
            <?php if ($diff > 0): ?>
              <?php echo admin_badge('▲ +' . number_format($diff, 0, ',', '.')
                  . ($z['vorher'] > 0 ? ' (+' . number_format($diff / $z['vorher'] * 100, 0, ',', '.') . ' %)' : ''), 'ok'); ?>
            <?php elseif ($diff < 0): ?>
              <?php echo admin_badge('▼ ' . number_format($diff, 0, ',', '.')
                  . ($z['vorher'] > 0 ? ' (' . number_format($diff / $z['vorher'] * 100, 0, ',', '.') . ' %)' : ''), 'warn'); ?>
            <?php else: ?>
              <?php echo admin_badge('± 0', 'muted'); ?>
            <?php endif; ?>
          </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted small">Zeiträume: „Letzte 7 Tage" = jetzt minus 7 Tage bis jetzt, „7 Tage davor" = der gleich lange Zeitraum davor. Die Prozentangabe bezieht sich auf die Vorwoche.</p>
</div>

<div class="card">
  <h2>🏆 Top-Mitglieder der letzten 7 Tage</h2>
  <h3>Meiste verdiente Punkte</h3>
  <?php if ($topPunkte === []): ?>
    <p class="muted">Keine Punkte in den letzten 7 Tagen vergeben (oder Tabelle fehlt).</p>
  <?php else: ?>
    <ol>
    <?php foreach ($topPunkte as $r): ?>
      <li><strong><?php echo e((string) ($r['display_name'] !== '' && $r['display_name'] !== null ? $r['display_name'] : $r['username'])); ?></strong>
        <span class="muted small">(<?php echo e((string) $r['username']); ?>)</span> — <?php echo number_format((int) $r['wert'], 0, ',', '.'); ?> Punkte</li>
    <?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <h3>Aktivste Mitglieder (Wall + Forum + Chat)</h3>
  <?php if ($topAktiv === []): ?>
    <p class="muted">Keine Beiträge in den letzten 7 Tagen (oder Tabellen fehlen).</p>
  <?php else: ?>
    <ol>
    <?php foreach ($topAktiv as $r): ?>
      <li><strong><?php echo e((string) ($r['display_name'] !== '' && $r['display_name'] !== null ? $r['display_name'] : $r['username'])); ?></strong>
        <span class="muted small">(<?php echo e((string) $r['username']); ?>)</span> — <?php echo number_format((int) $r['wert'], 0, ',', '.'); ?> Beiträge/Nachrichten</li>
    <?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <p class="muted small">Aktivität zählt Wall-Beiträge, Wall-Kommentare, Forum-Beiträge und Chat-Nachrichten zusammen (ohne gelöschte Chat-Nachrichten).</p>
</div>
<?php admin_page_end(); ?>
