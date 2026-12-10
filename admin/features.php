<?php
// v6.8 Admin: Feature-Schalter — zentrale Kachel-Liste aller Features
// (includes/features.php) mit Status aktiv/aus, technischer ID und
// Aktivieren/Deaktivieren. Jedes aktiv angebotene Feature wirkt wirklich:
// Aus = Funktion aus (Wortfilter, Auto-Mod, Flood-Schutz, Banner,
// Countdown, Zähler, Statistiken, Referral, Konfetti, Custom-CSS).
// 'darkmode_toggle' und 'push' sind nur als „in Vorbereitung" markiert
// (kein Schalter) — das Design regelt der Theme-Manager, Push braucht
// einen externen Dienst. Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'toggle') {
        $key = (string) ($_POST['feature'] ?? '');
        $defs = featureList();
        if (!isset($defs[$key]) || $defs[$key][3] !== 'aktiv') {
            $err = 'Dieses Feature kann hier nicht geschaltet werden.';
        } else {
            $new = !featureEnabled($key);
            featureSet($key, $new);
            $msg = 'Feature „' . $defs[$key][0] . '" (' . $key . ') ist jetzt ' . ($new ? 'aktiviert' : 'deaktiviert') . '.';
            auditLog('feature_gewechselt', 'Feature „' . $key . '" ' . ($new ? 'aktiviert' : 'deaktiviert') . '.');
        }
    } elseif ($action === 'wortfilter_speichern') {
        $words = trim((string) ($_POST['wortfilter_woerter'] ?? ''));
        $list = [];
        foreach (explode(',', $words) as $w) {
            $w = mb_strtolower(trim($w), 'UTF-8');
            if ($w !== '' && mb_strlen($w) <= 50) {
                $list[] = $w;
            }
        }
        setSetting('wortfilter_woerter', implode(', ', array_values(array_unique($list))));
        $msg = 'Wortfilter-Liste gespeichert (' . count($list) . ' Wörter).';
        auditLog('wortfilter_geandert', 'Wortfilter-Liste gespeichert (' . count($list) . ' Wörter).');
    } elseif ($action === 'custom_css_speichern') {
        $css = trim((string) ($_POST['custom_css'] ?? ''));
        if (mb_strlen($css) > 10000) {
            $err = 'Das Custom-CSS ist zu lang (max. 10.000 Zeichen).';
        } else {
            setSetting('custom_css', $css);
            $msg = 'Custom-CSS gespeichert.' . (featureEnabled('custom_css') ? '' : ' Hinweis: Das Feature „Eigenes CSS" ist noch aus — bitte oben aktivieren, damit es geladen wird.');
            auditLog('custom_css_geandert', 'Custom-CSS gespeichert (' . mb_strlen($css) . ' Zeichen).');
        }
    }
}

$defs = featureList();
$stats = visitorStats(7);
$wordsNow = setting('wortfilter_woerter', '');
$cssNow = setting('custom_css', '');

admin_page_start('Features', 'features', [
    'subtitle' => 'Zentrale Schalter für alle Zusatzfunktionen. Aus heißt wirklich aus — die Funktion ist dann auf der Seite deaktiviert.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<div class="card">
  <h2>Alle Features</h2>
  <div class="table-wrap"><table class="admin-table">
    <thead><tr><th>Feature</th><th>Technische ID</th><th>Status</th><th>Aktion</th></tr></thead>
    <tbody>
    <?php foreach ($defs as $key => [$label, $desc, $default, $status]): ?>
      <tr>
        <td><strong><?php echo e($label); ?></strong><br><span class="muted small"><?php echo e($desc); ?></span></td>
        <td><code>feature_<?php echo e($key); ?></code><?php if ($key === 'wartungsmodus'): ?><br><span class="muted small">Setting: maintenance_mode</span><?php endif; ?></td>
        <td>
          <?php if ($status === 'vorbereitung'): ?><?php echo admin_badge('In Vorbereitung', 'muted'); ?>
          <?php elseif ($status === 'verlinkt'): ?><?php echo featureEnabled($key) ? admin_badge('Aktiv', 'ok') : admin_badge('Aus', 'muted'); ?>
          <?php else: ?><?php echo featureEnabled($key) ? admin_badge('Aktiv', 'ok') : admin_badge('Aus', 'muted'); ?><?php endif; ?>
        </td>
        <td>
          <?php if ($status === 'vorbereitung'): ?><span class="muted small">Nicht verfügbar</span>
          <?php elseif ($status === 'verlinkt'): ?><a class="btn btn-small" href="einstellungen.php">Zu den Einstellungen →</a>
          <?php else: ?>
          <form method="post" action="features.php" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="feature" value="<?php echo e($key); ?>">
            <button class="btn btn-small" type="submit"><?php echo featureEnabled($key) ? 'Deaktivieren' : 'Aktivieren'; ?></button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted small">Hinweis: Der Wartungsmodus wird unter System → Einstellungen geschaltet (gleicher Schalter, nur ein Ort). Darkmode-Umschalter und Push sind als „in Vorbereitung" markiert — sie werden bewusst nicht angeboten: Das Design regelt der Theme-Manager (System → Themes, nur ein Theme aktiv), Push bräuchte einen externen Dienst.</p>
</div>

<div class="card">
  <h2>Wortfilter — gesperrte Wörter</h2>
  <p class="muted">Komma-getrennte Liste. Greift in Wall, Forum, Shoutbox und Gästebuch (ganzes Wort, Groß-/Kleinschreibung egal). Mit Auto-Mod werden Treffer automatisch ausgeblendet, ohne Auto-Mod wird der Beitrag abgelehnt.</p>
  <form method="post" action="features.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="wortfilter_speichern">
    <label>Gesperrte Wörter (Komma-getrennt)
      <input type="text" name="wortfilter_woerter" value="<?php echo e($wordsNow); ?>" maxlength="2000" placeholder="z. B. spamwort, beleidigung, werbung">
    </label>
    <button class="btn" type="submit">Wortliste speichern</button>
  </form>
</div>

<div class="card">
  <h2>Eigenes CSS (Custom CSS)</h2>
  <p class="muted">Wird geladen, wenn das Feature „Eigenes CSS" oben aktiv ist. Nur CSS — kein JavaScript, keine &lt;script&gt;-Tags, keine fremden @import-URLs.</p>
  <form method="post" action="features.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="custom_css_speichern">
    <label>Eigenes CSS (max. 10.000 Zeichen)
      <textarea name="custom_css" rows="8" maxlength="10000" placeholder="z. B. .site-header { background: #123456; }"><?php echo e($cssNow); ?></textarea>
    </label>
    <button class="btn" type="submit">Custom-CSS speichern</button>
  </form>
</div>

<div class="card">
  <h2>Besucher-Statistik — letzte 7 Tage</h2>
  <?php if ($stats === []): ?><p class="muted">Noch keine Daten (Tabelle fehlt auf alten DBs — bitte das Update ausführen — oder das Feature ist aus).</p>
  <?php else: ?>
  <ul>
    <?php foreach ($stats as $s): ?><li><?php echo e(formatDate((string) $s['date'])); ?>: <strong><?php echo (int) $s['visits']; ?></strong> Besuche</li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
<?php admin_page_end(); ?>
