<?php
// v7.0: Glücksrad — 8 Segmente (2, 5, 10, 15, 25, 50, 100 Punkte +
// JACKPOT 250), 1x pro Tag. v8.6.1: 8 gleich große 45°-Segmente
// (conic-gradient), Animation landet exakt auf dem Server-Segment
// (Segment i Mitte oben bei Drehung 360 - i*45), mobil max. 86vw.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um das Glücksrad zu drehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Glücksrad';
$active = 'members';
$msg = '';
$error = '';
$spin = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ((string) ($_POST['action'] ?? '') === 'drehen') {
        $res = v70SpinWheel((int) $me['id']);
        if ($res['ok']) {
            $spin = $res;
            $msg = $res['msg'];
            $me = currentMember() ?? $me;
        } else {
            $error = $res['error'];
        }
    }
}
$canSpin = v70CanSpinToday((int) $me['id']);
$segments = v70WheelSegments();
// v8.6.1: Ziel-Segment vom Server (frischer Dreh oder heutiger Dreh),
// damit das Rad exakt darauf landet statt zufällig zu drehen.
$wheelTarget = null;
if ($spin !== null && isset($spin['segment_index'])) {
    $wheelTarget = (int) $spin['segment_index'];
} elseif (!$canSpin) {
    try {
        $stmt = getPDO()->prepare('SELECT prize FROM {wheel_spins} WHERE member_id = :m AND DATE(created_at) = CURDATE() ORDER BY id DESC LIMIT 1');
        $stmt->execute([':m' => (int) $me['id']]);
        $todayPrize = $stmt->fetchColumn();
        if ($todayPrize !== false) {
            $idx = array_search((int) $todayPrize, $segments, true);
            $wheelTarget = $idx === false ? null : (int) $idx;
        }
    } catch (Throwable) {
        $wheelTarget = null;
    }
}
$wheelFinalDeg = $wheelTarget === null ? 0 : (360 - $wheelTarget * 45) % 360;
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Gamification · Nur für Mitglieder</p>
    <h1>Glücksrad</h1>
    <p class="muted">Ein Dreh pro Tag — 2, 5, 10, 15, 25, 50 oder 100 Punkte, mit etwas Glück den <strong>JACKPOT mit 250 Punkten</strong>. Dein Guthaben: <strong><?php echo (int) ($me['points'] ?? 0); ?> Punkte</strong>.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <div class="wheel-wrap">
      <div class="wheel" id="wheel" role="img" aria-label="Glücksrad mit 8 gleich großen Segmenten: 2, 5, 10, 15, 25, 50, 100 Punkte und JACKPOT 250"<?php echo $spin === null && $wheelTarget !== null ? ' style="transform: rotate(' . $wheelFinalDeg . 'deg)"' : ''; ?>>
        <?php foreach ($segments as $i => $seg): ?>
          <div class="wheel-seg wheel-seg-<?php echo $i; ?>"><span style="--a: <?php echo $i * 45; ?>deg"><?php echo $seg === 250 ? 'JACKPOT' : (string) $seg; ?></span></div>
        <?php endforeach; ?>
        <div class="wheel-hub" aria-hidden="true">🎡</div>
      </div>
      <div class="wheel-pointer" aria-hidden="true">▼</div>
    </div>
    <?php if ($canSpin): ?>
      <form method="post" action="rad.php" id="wheelForm" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="drehen">
        <button class="btn" type="submit" id="spinBtn">Jetzt drehen (1x pro Tag)</button>
      </form>
      <script>
      document.getElementById('wheelForm').addEventListener('submit', function () {
        document.getElementById('spinBtn').disabled = true;
      });
      </script>
    <?php else: ?>
      <p class="alert">Du hast heute schon gedreht — morgen gibt es den nächsten Dreh.</p>
    <?php endif; ?>
    <?php if ($spin !== null): ?>
      <p class="alert" id="wheelResult" hidden>Ergebnis: <strong><?php echo e((string) $spin['label']); ?></strong></p>
      <script>
      (function () {
        var wheel = document.getElementById('wheel');
        var finalDeg = <?php echo $wheelFinalDeg; ?>;
        requestAnimationFrame(function () {
          requestAnimationFrame(function () {
            wheel.style.transform = 'rotate(' + (5 * 360 + finalDeg) + 'deg)';
          });
        });
        setTimeout(function () {
          var r = document.getElementById('wheelResult');
          if (r) { r.hidden = false; }
        }, 4700);
      })();
      </script>
    <?php endif; ?>
    <p><a href="shop.php">Punkte-Shop →</a> · <a href="games.php">Mini-Spiele →</a> · <a href="badges.php">Badges →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
