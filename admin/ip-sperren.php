<?php
// v6.3 Admin: IP-Sperren — gesperrte IPs verwalten (Tabelle `banned_ips`).
// Gesperrte IPs können sich nicht registrieren, nicht im Mitglieder-Login
// anmelden und keine Wall-/Shoutbox-Beiträge schreiben (includes/ip_bans.php).
// Der Panel-Admin-Login (admin/) wird von einer IP-Sperre NICHT blockiert,
// damit sich der Admin nicht selbst aussperrt. Treffer stehen in `ip_ban_hits`.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ip_bans.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';
$q = trim((string) ($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'hinzufuegen') {
            $ip = trim((string) ($_POST['ip'] ?? ''));
            $reason = trim((string) ($_POST['grund'] ?? ''));
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                $err = 'Bitte eine gültige IPv4- oder IPv6-Adresse angeben.';
            } elseif (mb_strlen($reason) > 255) {
                $err = 'Der Grund darf höchstens 255 Zeichen lang sein.';
            } else {
                $pdo->prepare('INSERT INTO {banned_ips} (ip, reason, banned_by_admin_id) VALUES (:ip, :r, :a)')
                    ->execute([':ip' => $ip, ':r' => $reason, ':a' => (int) $_SESSION['admin_id']]);
                $msg = 'IP ' . $ip . ' gesperrt.';
                auditLog('ip_gesperrt', 'IP ' . $ip . ' gesperrt.' . ($reason !== '' ? ' Grund: ' . $reason : ''));
            }
        } elseif ($action === 'loeschen') {
            $pdo->prepare('DELETE FROM {banned_ips} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'IP-Sperre gelöscht.';
            auditLog('ip_entsperrt', 'IP-Sperre #' . (int) ($_POST['id'] ?? 0) . ' gelöscht.');
        } elseif ($action === 'hit_loeschen') {
            $pdo->prepare('DELETE FROM {ip_ban_hits} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'Treffer gelöscht.';
        } elseif ($action === 'hits_leeren') {
            $pdo->exec('DELETE FROM {ip_ban_hits}');
            $msg = 'Alle Treffer gelöscht.';
        }
    } catch (Throwable $ex) {
        $err = str_contains($ex->getMessage(), 'Duplicate') || str_contains($ex->getMessage(), '1062')
            ? 'Diese IP ist bereits gesperrt.'
            : 'Fehler: ' . $ex->getMessage();
    }
}

$ips = [];
try {
    $where = '';
    $params = [];
    if ($q !== '') {
        $where = 'WHERE ip LIKE :q OR reason LIKE :q2';
        $params = [':q' => '%' . $q . '%', ':q2' => '%' . $q . '%'];
    }
    $stmt = $pdo->prepare('SELECT * FROM {banned_ips} ' . $where . ' ORDER BY created_at DESC, id DESC LIMIT 200');
    $stmt->execute($params);
    $ips = $stmt->fetchAll();
} catch (Throwable $ex) {
    $err = 'Tabelle `banned_ips` fehlt — bitte das Update ausführen (install/?repair=1 oder migrate-v6.2-to-v6.3.sql).';
}
$hits = ipBanGetRecentHits(50);
admin_page_start('IP-Sperren', 'ip-sperren', [
    'title' => 'IP-Sperren',
    'desc' => 'Gesperrte IP-Adressen können sich nicht registrieren, nicht im Mitglieder-Login anmelden und keine Wall-/Shoutbox-Beiträge schreiben. Der Admin-Login (admin/) ist davon nicht betroffen.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>
<div class="card">
  <h2>IP sperren</h2>
  <form method="post" action="ip-sperren.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="hinzufuegen">
    <label>IP-Adresse (IPv4 oder IPv6)
      <input type="text" name="ip" required maxlength="45" placeholder="z.B. 203.0.113.42" autocomplete="off">
    </label>
    <label>Grund (optional)
      <input type="text" name="grund" maxlength="255" placeholder="z.B. Spam, Bot">
    </label>
    <button class="btn btn-danger" type="submit">IP sperren</button>
  </form>
</div>
<div class="card">
  <h2>Gesperrte IPs (<?php echo count($ips); ?>)</h2>
  <form method="get" action="ip-sperren.php" class="filter-bar">
    <input type="search" name="q" placeholder="IP oder Grund suchen …" value="<?php echo e($q); ?>">
    <button class="btn" type="submit">Filtern</button>
    <?php if ($q !== ''): ?><a class="btn" href="ip-sperren.php">Zurücksetzen</a><?php endif; ?>
  </form>
  <?php if ($ips === []): ?>
    <p class="muted">Keine IPs gesperrt.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>IP</th><th>Grund</th><th>Gesperrt am</th><th>Aktion</th></tr></thead>
    <tbody>
    <?php foreach ($ips as $r): ?>
      <tr>
        <td><code><?php echo e((string) $r['ip']); ?></code></td>
        <td><?php echo e((string) ($r['reason'] ?? '')) !== '' ? e((string) $r['reason']) : '—'; ?></td>
        <td><?php echo e(formatDate((string) $r['created_at'])); ?></td>
        <td><form method="post" action="ip-sperren.php" class="inline-form" onsubmit="return confirm('IP-Sperre für <?php echo e(addslashes((string) $r['ip'])); ?> wirklich löschen?');">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="loeschen">
          <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
          <button class="btn btn-small btn-ghost" type="submit">Löschen</button>
        </form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<div class="card">
  <h2>Letzte Sperr-Treffer (<?php echo count($hits); ?>)</h2>
  <p class="muted">Versuche von gesperrten IPs, sich zu registrieren, anzumelden oder zu posten. IPs sind nur hier im Admin-Panel sichtbar, nicht öffentlich.</p>
  <?php if ($hits === []): ?>
    <p class="muted">Keine Treffer bisher.</p>
  <?php else: ?>
  <form method="post" action="ip-sperren.php" class="inline-form" onsubmit="return confirm('Alle Treffer wirklich löschen?');">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="hits_leeren">
    <button class="btn btn-small btn-ghost" type="submit">Alle Treffer löschen</button>
  </form>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>IP</th><th>Aktion</th><th>Mitglied</th><th>Zeit</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($hits as $h): ?>
      <tr>
        <td><code><?php echo e((string) $h['ip']); ?></code></td>
        <td><?php echo e((string) $h['aktion']); ?></td>
        <td><?php echo !empty($h['username']) ? e((string) $h['username']) : '—'; ?></td>
        <td><?php echo e(formatDate((string) $h['created_at'])); ?></td>
        <td><form method="post" action="ip-sperren.php" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="hit_loeschen">
          <input type="hidden" name="id" value="<?php echo (int) $h['id']; ?>">
          <button class="btn btn-small btn-ghost" type="submit">Löschen</button>
        </form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
