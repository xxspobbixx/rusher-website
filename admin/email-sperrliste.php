<?php
// v6.3 Admin: E-Mail-Sperrliste — Wegwerf-/Trash-Mail-Domains (und optional
// einzelne Adressen) blockieren. Geprüft wird serverseitig bei der
// Registrierung und bei E-Mail-Änderungen (includes/email_blocklist.php).
// Abgelehnte Versuche stehen in `email_blocks_log` — nur Domain +
// SHA-256-Hash der E-Mail, NIE die volle E-Mail im Klartext.
// Es wird KEINE Bestätigungs-Mail verschickt.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/email_blocklist.php';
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
            $type = (string) ($_POST['type'] ?? 'domain') === 'address' ? 'address' : 'domain';
            $lines = preg_split('/\r\n|\r|\n/', (string) ($_POST['values'] ?? '')) ?: [];
            $added = 0;
            $invalid = [];
            foreach ($lines as $line) {
                $value = trim(mb_strtolower($line, 'UTF-8'));
                if ($value === '') {
                    continue;
                }
                if (!emailBlockIsValid($type, $value)) {
                    $invalid[] = $line;
                    continue;
                }
                $pdo->prepare('INSERT IGNORE INTO {email_blocklist} (type, value) VALUES (:t, :v)')
                    ->execute([':t' => $type, ':v' => $value]);
                $added++;
            }
            $msg = $added > 0 ? $added . ' Eintrag/Einträge zur Sperrliste hinzugefügt.' : 'Keine Einträge hinzugefügt.';
            if ($added > 0) { auditLog('email_sperrliste_hinzugefuegt', $added . ' Eintrag/Einträge zur E-Mail-Sperrliste hinzugefügt.'); }
            if ($invalid !== []) {
                $err = 'Ungültig (übersprungen): ' . implode(', ', array_slice($invalid, 0, 5));
            }
        } elseif ($action === 'loeschen') {
            $pdo->prepare('DELETE FROM {email_blocklist} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'Eintrag gelöscht.';
            auditLog('email_sperrliste_geloescht', 'E-Mail-Sperrlisten-Eintrag #' . (int) ($_POST['id'] ?? 0) . ' gelöscht.');
        } elseif ($action === 'log_loeschen') {
            $pdo->prepare('DELETE FROM {email_blocks_log} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'Log-Eintrag gelöscht.';
        } elseif ($action === 'log_leeren') {
            $pdo->exec('DELETE FROM {email_blocks_log}');
            $msg = 'Abgelehnte E-Mail-Versuche (Log) geleert.';
            auditLog('email_log_geleert', 'Log der abgelehnten E-Mail-Versuche geleert.');
        }
    } catch (Throwable $ex) {
        $err = 'Fehler: Die Tabellen fehlen vermutlich noch — bitte migrate-v6.2-to-v6.3.sql ausführen oder den Reparatur-Modus (install/?repair=1) laufen lassen.';
    }
}

$entries = [];
$fromDb = true;
try {
    $entries = $pdo->query('SELECT * FROM {email_blocklist} ORDER BY type ASC, value ASC')->fetchAll();
} catch (Throwable $ex) {
    $fromDb = false;
    $err = 'Tabellen fehlen noch — bitte migrate-v6.2-to-v6.3.sql ausführen oder den Reparatur-Modus (install/?repair=1) laufen lassen. Angezeigt werden die Standardwerte.';
}
if (!$fromDb || $entries === []) {
    foreach (emailDefaultBlocklist() as $d) {
        $entries[] = ['id' => 0, 'type' => 'domain', 'value' => $d, 'created_at' => null];
    }
}
if ($q !== '') {
    $entries = array_values(array_filter($entries, static fn(array $r): bool => str_contains(mb_strtolower((string) $r['value'], 'UTF-8'), mb_strtolower($q, 'UTF-8'))));
}
$logs = emailGetRecentBlocks(50);
if ($q !== '') {
    $logs = array_values(array_filter($logs, static fn(array $r): bool => str_contains(mb_strtolower((string) ($r['email_domain'] ?? ''), 'UTF-8'), mb_strtolower($q, 'UTF-8'))));
}
admin_page_start('E-Mail-Sperrliste', 'email-sperrliste', [
    'subtitle' => 'Wegwerf-/Trash-Mail blockieren: Registrierung und E-Mail-Änderung werden gegen diese Liste geprüft. Seit v7.6 wird zusätzlich eine Bestätigungsmail verschickt (Schalter unter System → Einstellungen).',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<div class="card">
  <h2>Eintrag hinzufügen</h2>
  <form method="post" action="email-sperrliste.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="hinzufuegen">
    <label>Typ
      <select name="type">
        <option value="domain">Domain (z. B. tempmail.com — Subdomains mit abgedeckt)</option>
        <option value="address">Einzelne E-Mail-Adresse (z. B. spam@beispiel.de)</option>
      </select>
    </label>
    <label>Werte — einer pro Zeile
      <textarea name="values" rows="4" placeholder="tempmail.com&#10;guerrillamail.com&#10;10minutemail.com"></textarea>
    </label>
    <button class="btn" type="submit">Hinzufügen</button>
  </form>
</div>

<form method="get" action="email-sperrliste.php" class="filter-bar">
  <input type="search" name="q" placeholder="In Sperrliste und Log suchen …" value="<?php echo e($q); ?>">
  <button class="btn" type="submit">Filtern</button>
  <?php if ($q !== ''): ?><a class="btn" href="email-sperrliste.php">Zurücksetzen</a><?php endif; ?>
</form>

<div class="card">
  <h2>Sperrliste (<?php echo count($entries); ?> Einträge)</h2>
  <?php if ($entries === []): ?><p class="muted">Keine Einträge.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Typ</th><th>Wert</th><th>Aktion</th></tr></thead>
    <tbody>
      <?php foreach ($entries as $r): ?><tr>
        <td><?php echo (string) $r['type'] === 'address' ? admin_badge('Adresse', 'info') : admin_badge('Domain', 'muted'); ?></td>
        <td><strong><?php echo e((string) $r['value']); ?></strong></td>
        <td><?php if ((int) $r['id'] > 0): ?><form method="post" action="email-sperrliste.php" class="inline-form" data-confirm="Eintrag wirklich löschen?"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Löschen</button></form><?php else: ?><span class="muted small">Standardwert</span><?php endif; ?></td>
      </tr><?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Abgelehnte E-Mail-Versuche (Log, neueste <?php echo count($logs); ?>)</h2>
  <p class="muted small">Nur die Domain und ein SHA-256-Hash der E-Mail — die volle E-Mail-Adresse steht hier bewusst NICHT im Klartext.</p>
  <?php if ($logs === []): ?><p class="muted">Noch keine abgelehnten Versuche.</p>
  <?php else: ?>
  <form method="post" action="email-sperrliste.php" class="inline-form" data-confirm="Log wirklich komplett leeren?"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="log_leeren"><button class="btn btn-small btn-danger" type="submit">Log leeren</button></form>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Datum</th><th>Domain</th><th>E-Mail-Hash (SHA-256)</th><th>Aktion</th></tr></thead>
    <tbody>
      <?php foreach ($logs as $b): ?><tr>
        <td><?php echo e(formatDate((string) $b['created_at'])); ?></td>
        <td><strong><?php echo e((string) $b['email_domain']); ?></strong></td>
        <td class="muted small"><?php echo e(mb_substr((string) $b['email_hash'], 0, 16)); ?>…</td>
        <td><form method="post" action="email-sperrliste.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="log_loeschen"><input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Löschen</button></form></td>
      </tr><?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
