<?php
// v6.3 Admin: IP-Sperren — gesperrte IPs verwalten (Tabelle `banned_ips`).
// Gesperrte IPs können sich nicht registrieren, nicht im Mitglieder-Login
// anmelden und keine Wall-/Shoutbox-Beiträge schreiben (includes/ip_bans.php).
// Der Panel-Admin-Login (admin/) wird von einer IP-Sperre NICHT blockiert,
// damit sich der Admin nicht selbst aussperrt. Treffer stehen in `ip_ban_hits`.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ip_bans.php';
require_once __DIR__ . '/../includes/ip_guard.php';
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
        } elseif ($action === 'guard_save') {
            $countries = array_filter(array_map(static fn($c) => strtoupper(trim((string) $c)), (array) ($_POST['countries'] ?? [])));
            setSetting('ip_guard_country_enabled', isset($_POST['country_enabled']) ? '1' : '0');
            setSetting('ip_guard_country_mode', ($_POST['country_mode'] ?? 'block') === 'allow' ? 'allow' : 'block');
            setSetting('ip_guard_countries', implode(',', $countries));
            setSetting('ip_guard_country_scopes', implode(',', array_intersect(['site','register','login'], (array) ($_POST['country_scopes'] ?? []))) ?: 'site');
            setSetting('ip_guard_vpn_enabled', isset($_POST['vpn_enabled']) ? '1' : '0');
            setSetting('ip_guard_vpn_sensitivity', in_array($_POST['vpn_sensitivity'] ?? 'vpn', ['vpn','proxy','hosting'], true) ? (string) $_POST['vpn_sensitivity'] : 'vpn');
            setSetting('ip_guard_vpn_scopes', implode(',', array_intersect(['site','register','login'], (array) ($_POST['vpn_scopes'] ?? []))) ?: 'site');
            setSetting('ip_guard_whitelist_ips', trim((string) ($_POST['whitelist_ips'] ?? '')));
            setSetting('ip_guard_whitelist_members', trim((string) ($_POST['whitelist_members'] ?? '')));
            $msg = 'Länder-/VPN-Sperre gespeichert.';
            auditLog('ip_guard', 'Länder-/VPN-Sperre-Einstellungen geändert.');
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

<?php $guard = ipGuardConfig(); $guardCountries = ipGuardCountries(); $selCountries = array_filter(explode(',', $guard['countries'])); ?>
<div class="card">
  <h2>🌍 Länder- &amp; VPN-Sperre</h2>
  <p class="muted">Standard <strong>AUS</strong>. Erkennung über ip-api.com (Land, Proxy/VPN, Hosting), Ergebnis 24 Std. gecacht (nur IP-Hash gespeichert), bei API-Fehler wird niemand blockiert (Fail-open). Admins und Whitelist werden nie blockiert. Datenschutz-Hinweis: Für die Prüfung wird die IP-Adresse an ip-api.com übermittelt — bitte in der Datenschutzerklärung erwähnen.</p>
  <form method="post" action="ip-sperren.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="guard_save">
    <label><input type="checkbox" name="country_enabled" value="1" <?php echo $guard['country_enabled'] ? 'checked' : ''; ?>> Länder-Sperre aktiv</label>
    <label>Modus
      <select name="country_mode">
        <option value="block" <?php echo $guard['country_mode'] === 'block' ? 'selected' : ''; ?>>Ausgewählte Länder sperren (Blocklist)</option>
        <option value="allow" <?php echo $guard['country_mode'] === 'allow' ? 'selected' : ''; ?>>Nur ausgewählte Länder erlauben (Allowlist)</option>
      </select>
    </label>
    <label>Länder (Mehrfachauswahl, Strg/Cmd gedrückt halten)
      <select name="countries[]" multiple size="10">
        <?php foreach ($guardCountries as $code => $name): ?>
        <option value="<?php echo e($code); ?>" <?php echo in_array($code, $selCountries, true) ? 'selected' : ''; ?>><?php echo e($name); ?> (<?php echo e($code); ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <fieldset><legend>Länder-Sperre gilt für</legend>
      <?php foreach (['site'=>'Ganze Website','register'=>'Registrierung','login'=>'Login'] as $sc=>$lbl): ?>
      <label><input type="checkbox" name="country_scopes[]" value="<?php echo $sc; ?>" <?php echo in_array($sc, explode(',', $guard['country_scopes']), true) ? 'checked' : ''; ?>> <?php echo $lbl; ?></label>
      <?php endforeach; ?>
    </fieldset>
    <label><input type="checkbox" name="vpn_enabled" value="1" <?php echo $guard['vpn_enabled'] ? 'checked' : ''; ?>> VPN-/Proxy-Erkennung aktiv</label>
    <label>Empfindlichkeit
      <select name="vpn_sensitivity">
        <option value="vpn" <?php echo $guard['vpn_sensitivity'] === 'vpn' ? 'selected' : ''; ?>>Nur VPN/Proxy</option>
        <option value="proxy" <?php echo $guard['vpn_sensitivity'] === 'proxy' ? 'selected' : ''; ?>>VPN/Proxy + Hosting</option>
        <option value="hosting" <?php echo $guard['vpn_sensitivity'] === 'hosting' ? 'selected' : ''; ?>>VPN/Proxy + Hosting + Server-IPs</option>
      </select>
    </label>
    <fieldset><legend>VPN-Sperre gilt für</legend>
      <?php foreach (['site'=>'Ganze Website','register'=>'Registrierung','login'=>'Login'] as $sc=>$lbl): ?>
      <label><input type="checkbox" name="vpn_scopes[]" value="<?php echo $sc; ?>" <?php echo in_array($sc, explode(',', $guard['vpn_scopes']), true) ? 'checked' : ''; ?>> <?php echo $lbl; ?></label>
      <?php endforeach; ?>
    </fieldset>
    <label>Whitelist IPs (kommagetrennt, nie blockiert)
      <input type="text" name="whitelist_ips" value="<?php echo e($guard['whitelist_ips']); ?>" placeholder="z.B. 203.0.113.42">
    </label>
    <label>Whitelist Mitglieder-IDs (kommagetrennt)
      <input type="text" name="whitelist_members" value="<?php echo e($guard['whitelist_members']); ?>" placeholder="z.B. 1,2">
    </label>
    <p class="muted">Gesperrte Besucher sehen eine Sperr-Seite: bei Land mit „Zugang aus deinem Land (Name / Code) ist gesperrt“, bei VPN mit eigenem Grund — jeweils mit Kontakt-Link. Kontakt-/Impressum-/Datenschutz-Seite bleiben erreichbar.</p>
    <button class="btn" type="submit">Speichern</button>
  </form>
  <?php
    $guardLog = [];
    try { $guardLog = $pdo->query('SELECT * FROM {ip_guard_log} ORDER BY created_at DESC, id DESC LIMIT 30')->fetchAll(); } catch (Throwable $ex) {}
  ?>
  <h3>Letzte blockierte Zugriffe (<?php echo count($guardLog); ?>)</h3>
  <?php if ($guardLog === []): ?><p class="muted">Keine blockierten Zugriffe bisher.</p>
  <?php else: ?><div class="table-wrap"><table class="admin-table"><thead><tr><th>Grund</th><th>Land</th><th>Bereich</th><th>Zeit</th></tr></thead><tbody>
    <?php foreach ($guardLog as $g): ?><tr><td><?php echo e((string) $g['reason']); ?></td><td><?php echo e((string) $g['country_code']); ?></td><td><?php echo e((string) $g['scope']); ?></td><td><?php echo e(formatDate((string) $g['created_at'])); ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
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
