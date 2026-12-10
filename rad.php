<?php
// v7.0: Glücksrad — 8 Segmente (2, 5, 10, 15, 25, 50, 100 Punkte +
// JACKPOT 250), 1x pro Tag, animiertes Rad (CSS/JS). Nur Mitglieder.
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
      <div class="wheel" id="wheel" aria-label="Glücksrad">
        <?php foreach ($segments as $i => $seg): ?>
          <div class="wheel-seg wheel-seg-<?php echo $i; ?>"><span><?php echo $seg === 250 ? 'JACKPOT' : (string) $seg; ?></span></div>
        <?php endforeach; ?>
      </div>
      <div class="wheel-pointer">▼</div>
    </div>
    <?php if ($canSpin): ?>
      <form method="post" action="rad.php" id="wheelForm" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="drehen">
        <button class="btn" type="submit" id="spinBtn">Jetzt drehen (1x pro Tag)</button>
      </form>
      <script>
      document.getElementById('wheelForm').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var wheel = document.getElementById('wheel');
        var btn = document.getElementById('spinBtn');
        btn.disabled = true;
        var spins = 5 * 360 + Math.floor(Math.random() * 360);
        wheel.style.transform = 'rotate(' + spins + 'deg)';
        setTimeout(function () { ev.target.submit(); }, 2600);
      });
      </script>
    <?php else: ?>
      <p class="alert">Du hast heute schon gedreht — morgen gibt es den nächsten Dreh.</p>
    <?php endif; ?>
    <?php if ($spin !== null): ?><p class="alert">Ergebnis: <strong><?php echo e((string) $spin['label']); ?></strong></p><?php endif; ?>
    <p><a href="shop.php">Punkte-Shop →</a> · <a href="games.php">Mini-Spiele →</a> · <a href="badges.php">Badges →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
