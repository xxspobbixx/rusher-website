<?php
// v6.3 Admin: Link-Sicherheit — erlaubte/verbotene Domains verwalten.
// Modus (Blockliste = Standard, oder Allowliste) + Listen in settings /
// Tabelle `link_domains`. Geprüft wird serverseitig bei Wall, Clips,
// Feedback und Gästebuch (includes/link_security.php). Abgelehnte
// Versuche stehen in `link_blocks` (nur Domain/URL/Quelle/Mitglied).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/link_security.php';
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
        if ($action === 'modus') {
            $mode = (string) ($_POST['link_mode'] ?? 'block') === 'allow' ? 'allow' : 'block';
            $pdo->prepare('INSERT INTO {settings} (`key`, `value`) VALUES (\'link_mode\', :v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
                ->execute([':v' => $mode]);
            $msg = $mode === 'allow'
                ? 'Modus gespeichert: Allowliste — nur gelistete Domains sind erlaubt.'
                : 'Modus gespeichert: Blockliste — alles erlaubt außer gelisteten Domains.';
            auditLog('link_modus_geaendert', 'Link-Modus → ' . $mode . '.');
        } elseif ($action === 'warnseite') {
            setSetting('external_link_warning_enabled', isset($_POST['warning_enabled']) ? '1' : '0');
            setSetting('external_link_trusted_skip', isset($_POST['trusted_skip']) ? '1' : '0');
            setSetting('external_link_warning_countdown', (string) max(0, min(30, (int) ($_POST['countdown'] ?? 0))));
            $msg = 'Warnseite-Einstellungen gespeichert.';
            auditLog('link_warnseite_geaendert', 'Externe-Link-Warnseite: ' . (isset($_POST['warning_enabled']) ? 'an' : 'aus') . ', Trusted-Skip: ' . (isset($_POST['trusted_skip']) ? 'an' : 'aus') . ', Countdown: ' . max(0, min(30, (int) ($_POST['countdown'] ?? 0))) . 's.');
        } elseif ($action === 'hinzufuegen') {
            $type = in_array((string) ($_POST['type'] ?? 'block'), ['allow', 'block', 'trusted'], true) ? (string) $_POST['type'] : 'block';
            $lines = preg_split('/\r\n|\r|\n/', (string) ($_POST['domains'] ?? '')) ?: [];
            $added = 0;
            $invalid = [];
            foreach ($lines as $line) {
                $domain = linkNormalizeDomain(trim($line));
                if ($domain === '') {
                    continue;
                }
                if (!linkIsValidDomain($domain)) {
                    $invalid[] = $line;
                    continue;
                }
                $pdo->prepare('INSERT IGNORE INTO {link_domains} (type, domain) VALUES (:t, :d)')
                    ->execute([':t' => $type, ':d' => $domain]);
                $added++;
            }
            $msg = $added > 0 ? $added . ' Eintrag/Einträge zur ' . ($type === 'allow' ? 'Allowliste' : 'Blockliste') . ' hinzugefügt.' : 'Keine Einträge hinzugefügt.';
            if ($added > 0) { auditLog('link_domain_hinzugefuegt', $added . ' Domain(s) zur ' . $type . '-Liste hinzugefügt.'); }
            if ($invalid !== []) {
                $err = 'Ungültig (übersprungen): ' . implode(', ', array_slice($invalid, 0, 5));
            }
        } elseif ($action === 'loeschen') {
            $pdo->prepare('DELETE FROM {link_domains} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'Eintrag gelöscht.';
            auditLog('link_domain_geloescht', 'Link-Domain-Eintrag #' . (int) ($_POST['id'] ?? 0) . ' gelöscht.');
        } elseif ($action === 'log_loeschen') {
            $pdo->prepare('DELETE FROM {link_blocks} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'Log-Eintrag gelöscht.';
        } elseif ($action === 'log_leeren') {
            $pdo->exec('DELETE FROM {link_blocks}');
            $msg = 'Abgelehnte Links (Log) geleert.';
            auditLog('link_log_geleert', 'Log der abgelehnten Links geleert.');
        }
    } catch (Throwable $ex) {
        $err = 'Fehler: Die Tabellen fehlen vermutlich noch — bitte migrate-v6.2-to-v6.3.sql ausführen oder den Reparatur-Modus (install/?repair=1) laufen lassen.';
    }
}

$mode = linkGetMode();
$allowList = [];
$blockList = [];
$trustedList = [];
try {
    foreach ($pdo->query('SELECT * FROM {link_domains} ORDER BY type ASC, domain ASC')->fetchAll() as $row) {
        if ((string) $row['type'] === 'allow') {
            $allowList[] = $row;
        } elseif ((string) $row['type'] === 'trusted') {
            $trustedList[] = $row;
        } else {
            $blockList[] = $row;
        }
    }
} catch (Throwable $ex) {
    $err = 'Tabellen fehlen noch — bitte migrate-v6.2-to-v6.3.sql ausführen oder den Reparatur-Modus (install/?repair=1) laufen lassen. Angezeigt werden die Standardwerte.';
    foreach (linkDefaultDomains('allow') as $d) {
        $allowList[] = ['id' => 0, 'type' => 'allow', 'domain' => $d];
    }
    foreach (linkDefaultDomains('block') as $d) {
        $blockList[] = ['id' => 0, 'type' => 'block', 'domain' => $d];
    }
    foreach (linkDefaultDomains('trusted') as $d) {
        $trustedList[] = ['id' => 0, 'type' => 'trusted', 'domain' => $d];
    }
}
$filterList = static function (array $rows) use ($q): array {
    if ($q === '') {
        return $rows;
    }
    return array_values(array_filter($rows, static fn(array $r): bool => str_contains(mb_strtolower((string) $r['domain'], 'UTF-8'), mb_strtolower($q, 'UTF-8'))));
};
$allowList = $filterList($allowList);
$trustedList = $filterList($trustedList);
$blockList = $filterList($blockList);
$blocks = linkGetRecentBlocks(50);
if ($q !== '') {
    $blocks = array_values(array_filter($blocks, static fn(array $r): bool => str_contains(mb_strtolower((string) ($r['domain'] ?? ''), 'UTF-8'), mb_strtolower($q, 'UTF-8'))));
}
admin_page_start('Link-Sicherheit', 'links-sicherheit', [
    'subtitle' => 'Welche Links dürfen Mitglieder in Wall, Clips, Feedback und Gästebuch teilen? Modus wählen, Listen pflegen, abgelehnte Versuche einsehen.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<div class="card">
  <h2>⚠️ Warnseite für externe Links</h2>
  <p class="muted small">Klickbare Links in Wall, Forum, Chat und Artikeln führen zuerst auf eine Warnseite (link.php), die Ziel-Domain und vollständige URL zeigt. Erst nach Bestätigung geht es weiter. Blockierte Domains bleiben blockiert.</p>
  <form method="post" action="links-sicherheit.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="warnseite">
    <label><input type="checkbox" name="warning_enabled" value="1"<?php echo linkWarningEnabled() ? ' checked' : ''; ?>> <strong>Warnseite aktiv</strong> (Standard an)</label>
    <label><input type="checkbox" name="trusted_skip" value="1"<?php echo linkTrustedSkipEnabled() ? ' checked' : ''; ?>> Vertrauenswürdige Domains (Liste unten) ohne Warnung öffnen</label>
    <label>Countdown in Sekunden (0 = aus) <input type="number" name="countdown" min="0" max="30" value="<?php echo linkWarningCountdown(); ?>"></label>
    <button class="btn" type="submit">Warnseite speichern</button>
  </form>
</div>

<div class="card">
  <h2>Modus</h2>
  <form method="post" action="links-sicherheit.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="modus">
    <label><input type="radio" name="link_mode" value="block"<?php echo $mode === 'block' ? ' checked' : ''; ?>> <strong>Blockliste</strong> (Standard) — alles erlaubt, außer gelistete Domains</label>
    <label><input type="radio" name="link_mode" value="allow"<?php echo $mode === 'allow' ? ' checked' : ''; ?>> <strong>Allowliste</strong> — nur gelistete Domains erlaubt, alles andere verboten</label>
    <p class="muted small">Die Blockliste gewinnt immer: Eine Domain, die auf beiden Listen steht, ist verboten. Subdomains sind mit abgedeckt (www.youtube.com gilt als youtube.com). IP-Adressen als Link sind immer verboten.</p>
    <button class="btn" type="submit">Modus speichern</button>
  </form>
</div>

<div class="card">
  <h2>Domain hinzufügen</h2>
  <form method="post" action="links-sicherheit.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="hinzufuegen">
    <label>Liste
      <select name="type">
        <option value="block">Blockliste (verbieten)</option>
        <option value="allow">Allowliste (erlauben)</option>
        <option value="trusted">Vertrauenswürdig (Warnseite überspringbar)</option>
      </select>
    </label>
    <label>Domains — eine pro Zeile (z. B. youtube.com, youtu.be, twitch.tv)
      <textarea name="domains" rows="4" placeholder="youtube.com&#10;youtu.be&#10;twitch.tv&#10;kick.com"></textarea>
    </label>
    <button class="btn" type="submit">Hinzufügen</button>
  </form>
</div>

<form method="get" action="links-sicherheit.php" class="filter-bar">
  <input type="search" name="q" placeholder="In Listen und Log suchen …" value="<?php echo e($q); ?>">
  <button class="btn" type="submit">Filtern</button>
  <?php if ($q !== ''): ?><a class="btn" href="links-sicherheit.php">Zurücksetzen</a><?php endif; ?>
</form>

<div class="card">
  <h2>Allowliste (<?php echo count($allowList); ?> Einträge)</h2>
  <?php if ($allowList === []): ?><p class="muted">Keine Einträge — es gelten die Standardwerte (YouTube, Twitch, Vimeo, Kick, Discord, GitHub).</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Domain</th><th>Aktion</th></tr></thead>
    <tbody>
      <?php foreach ($allowList as $r): ?><tr>
        <td><strong><?php echo e((string) $r['domain']); ?></strong></td>
        <td><?php if ((int) $r['id'] > 0): ?><form method="post" action="links-sicherheit.php" class="inline-form" data-confirm="Eintrag wirklich löschen?"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Löschen</button></form><?php else: ?><span class="muted small">Standardwert</span><?php endif; ?></td>
      </tr><?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Vertrauenswürdige Domains (<?php echo count($trustedList); ?> Einträge)</h2>
  <p class="muted small">Eigene Seite, YouTube, Twitch, Kick, Discord, GitHub, Epic. Sie überspringen die Warnseite nur, wenn oben „ohne Warnung öffnen“ aktiv ist oder ein Mitglied die Domain selbst gemerkt hat.</p>
  <?php if ($trustedList === []): ?><p class="muted">Keine Einträge — es gelten die Standardwerte.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Domain</th><th>Aktion</th></tr></thead>
    <tbody>
      <?php foreach ($trustedList as $r): ?><tr>
        <td><strong><?php echo e((string) $r['domain']); ?></strong></td>
        <td><?php if ((int) $r['id'] > 0): ?><form method="post" action="links-sicherheit.php" class="inline-form" data-confirm="Eintrag wirklich löschen?"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Löschen</button></form><?php else: ?><span class="muted small">Standardwert</span><?php endif; ?></td>
      </tr><?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Blockliste (<?php echo count($blockList); ?> Einträge)</h2>
  <?php if ($blockList === []): ?><p class="muted">Keine Einträge.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Domain</th><th>Aktion</th></tr></thead>
    <tbody>
      <?php foreach ($blockList as $r): ?><tr>
        <td><strong><?php echo e((string) $r['domain']); ?></strong></td>
        <td><?php if ((int) $r['id'] > 0): ?><form method="post" action="links-sicherheit.php" class="inline-form" data-confirm="Eintrag wirklich löschen?"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Löschen</button></form><?php else: ?><span class="muted small">Standardwert</span><?php endif; ?></td>
      </tr><?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Abgelehnte Links (Log, neueste <?php echo count($blocks); ?>)</h2>
  <p class="muted small">Nur Domain, gekürzte URL, Quelle und Mitglied — keine Passwörter, keine Beitragsinhalte.</p>
  <?php if ($blocks === []): ?><p class="muted">Noch keine abgelehnten Links.</p>
  <?php else: ?>
  <form method="post" action="links-sicherheit.php" class="inline-form" data-confirm="Log wirklich komplett leeren?"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="log_leeren"><button class="btn btn-small btn-danger" type="submit">Log leeren</button></form>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Datum</th><th>Domain</th><th>URL</th><th>Quelle</th><th>Mitglied</th><th>Aktion</th></tr></thead>
    <tbody>
      <?php foreach ($blocks as $b): ?><tr>
        <td><?php echo e(formatDate((string) $b['created_at'])); ?></td>
        <td><strong><?php echo e((string) $b['domain']); ?></strong></td>
        <td class="muted small"><?php echo e(mb_strlen((string) $b['url']) > 60 ? mb_substr((string) $b['url'], 0, 57) . '…' : (string) $b['url']); ?></td>
        <td><?php echo e((string) $b['source']); ?></td>
        <td><?php echo !empty($b['display_name']) ? e((string) $b['display_name']) . '<br><span class="muted small">@' . e((string) $b['username']) . '</span>' : '—'; ?></td>
        <td><form method="post" action="links-sicherheit.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="log_loeschen"><input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Löschen</button></form></td>
      </tr><?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
