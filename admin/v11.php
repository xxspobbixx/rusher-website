<?php
// v11.0.0 Admin: Feature-Schalter für die v11-Funktionen. Gespeichert
// als settings-Schlüssel v11_* ('1' = an, '0' = aus) über setSetting() /
// settingBool() aus includes/functions.php — die Funktionen selbst
// prüfen denselben Schlüssel. Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$msg = '';
$err = '';

// Schlüssel => [Beschriftung, Beschreibung]. Standard ist AN ('1'),
// solange in der settings-Tabelle nichts anderes steht.
$v11Features = [
    'v11_streamplan' => ['Streamplan', 'Stream-Termine / Wochenplan für Streams anzeigen.'],
    'v11_birthdays' => ['Geburtstage', 'Geburtstage von Mitgliedern anzeigen und gratulieren.'],
    'v11_daily_reward' => ['Tägliche Belohnung', 'Punkte-Belohnung für den täglichen Login.'],
    'v11_weekly_poll' => ['Wochenumfrage', 'Wöchentliche Umfrage für die Community.'],
    'v11_lfg' => ['Mitspieler-Suche (LFG)', '„Looking for Group" — Mitspieler für Spiele suchen und finden.'],
    'v11_guestbook' => ['Gästebuch', 'Gästebuch auf Profilen / der Seite.'],
    'v11_clip_playlists' => ['Clip-Playlists', 'Clips in Playlists sammeln und abspielen.'],
    'v11_chat_extras' => ['Chat-Extras', 'Zusatzfunktionen im Chat (z. B. Reaktionen, Extras im Composer).'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $an = [];
        $aus = [];
        foreach ($v11Features as $key => [$label, $desc]) {
            $aktiv = !empty($_POST[$key]);
            setSetting($key, $aktiv ? '1' : '0');
            if ($aktiv) {
                $an[] = $label;
            } else {
                $aus[] = $label;
            }
        }
        $msg = 'v11-Features gespeichert. Aktiv: ' . ($an !== [] ? implode(', ', $an) : 'keine')
            . '. Aus: ' . ($aus !== [] ? implode(', ', $aus) : 'keine') . '.';
        auditLog('v11_features', 'v11-Feature-Schalter gespeichert (an: '
            . ($an !== [] ? implode(', ', $an) : 'keine') . '; aus: '
            . ($aus !== [] ? implode(', ', $aus) : 'keine') . ').');
    } catch (Throwable $ex) {
        $err = 'Speichern fehlgeschlagen: ' . $ex->getMessage();
    }
}

admin_page_start('v11-Features', 'v11', [
    'subtitle' => 'Schalter für die Funktionen der Version 11. Aus heißt wirklich aus — die Funktion ist dann auf der Seite deaktiviert.',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<div class="card">
  <h2>v11-Funktionen ein-/ausschalten</h2>
  <form method="post" action="v11.php" class="form-block">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <?php foreach ($v11Features as $key => [$label, $desc]): ?>
      <?php $aktiv = settingBool($key, true); ?>
      <label class="check">
        <input type="checkbox" name="<?php echo e($key); ?>" value="1"<?php echo $aktiv ? ' checked' : ''; ?>>
        <strong><?php echo e($label); ?></strong>
        <?php echo $aktiv ? admin_badge('Aktiv', 'ok') : admin_badge('Aus', 'muted'); ?>
        <br><span class="muted small"><?php echo e($desc); ?> Setting: <code><?php echo e($key); ?></code></span>
      </label>
    <?php endforeach; ?>
    <button class="btn" type="submit">Schalter speichern</button>
  </form>
  <p class="muted small">Die Schalter werden in der settings-Tabelle gespeichert und wirken sofort, ohne Neustart oder Cronjob.</p>
</div>
<?php admin_page_end(); ?>
