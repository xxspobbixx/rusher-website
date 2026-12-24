<?php
// Adventskalender (Plugin, v7.3) — 24 Türchen im Dezember, nur Mitglieder.
// Außerhalb Dezember Hinweis. Türchen öffnen: POST action=oeffnen, day.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.3-Fix: v70Award() für Punkte-Awards (sonst still übersprungen).
require_once __DIR__ . '/plugins/adventskalender/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
require_once __DIR__ . '/includes/theme.php';
requireMemberLogin('Bitte einloggen, um diese Seite zu sehen.');
$me = currentMember();
$pdo = getPDO();
$msg = '';
$error = '';
if (!isPluginActive('adventskalender')) {
    $error = 'Der Adventskalender ist deaktiviert.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'oeffnen') {
    csrf_check();
    $res = adventOpenDoor((int) $me['id'], (int) ($_POST['day'] ?? 0));
    if ($res['ok']) {
        $msg = (string) $res['msg'];
    } else {
        $error = (string) $res['error'];
    }
}
$opened = $me !== null ? adventOpenedDoors((int) $me['id']) : [];
$month = (int) date('n');
$today = (int) date('j');
?>
<?php $pageTitle = 'Adventskalender';
$active = 'members';
$pdo = getPDO();
include __DIR__ . '/includes/header.php'; ?>
<div class="page-head">
  <p class="kicker">🎄 DEZEMBER · MITGLIEDER</p>
  <h1>Adventskalender</h1>
  <p class="lead">Jeden Tag im Dezember ein Türchen — Punkte, Streak-Bonus an Tag 7, 14 und 24, und an Tag 24 ein exklusives Badge.</p>
</div>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
<?php if ($month !== 12): ?>
  <div class="card"><p>Der Adventskalender startet am 1. Dezember.</p></div>
<?php else: ?>
  <div class="card">
    <div class="advent-grid">
      <?php for ($d = 1; $d <= 24; $d++): ?>
        <?php $isOpen = in_array($d, $opened, true); $canOpen = $d <= $today && !$isOpen; ?>
        <div class="advent-door<?php echo $isOpen ? ' open' : ''; ?><?php echo $d === $today ? ' today' : ''; ?><?php echo $d === 24 ? ' advent-door-24' : ''; ?>">
          <span class="advent-num"><?php echo $d; ?></span>
          <?php if ($isOpen): ?><span class="advent-state">✅ geöffnet</span>
          <?php elseif ($canOpen): ?>
            <form method="post" action="advent.php">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="oeffnen">
              <input type="hidden" name="day" value="<?php echo $d; ?>">
              <button class="btn btn-small" type="submit">Öffnen</button>
            </form>
          <?php else: ?><span class="muted small">ab <?php echo $d; ?>. Dez.</span><?php endif; ?>
        </div>
      <?php endfor; ?>
    </div>
    <p class="muted small">Geöffnet: <?php echo count($opened); ?> von 24 Türchen.</p>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
