<?php
// v7.0: Mini-Spiele — 12 Spiele gegen die KI bzw. gegen die Uhr, alle in
// reinem JS (assets/js/games.js, keine externen Libs). Jedes Spiel hat eine
// eigene Bestenliste (game_scores) und eine Punkte-Belohnung von max.
// 10 Punkten je Spiel und Tag. Nur für eingeloggte Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um die Mini-Spiele zu spielen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$games = v70Games();
// Punkte-Übergabe per AJAX (JSON-Antwort, kein Seiten-Reload).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'score') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        csrf_check();
    } catch (Throwable $ex) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'CSRF-Fehler.']);
        exit;
    }
    if (!memberCan($me, 'games_play')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => memberCanError($me, 'games_play')]);
        exit;
    }
    $res = v70SubmitGameScore((int) $me['id'], (string) ($_POST['game'] ?? ''), (int) ($_POST['score'] ?? 0));
    echo json_encode($res);
    exit;
}
$pageTitle = 'Mini-Spiele';
$active = 'members';
$game = (string) ($_GET['spiel'] ?? '');
if ($game !== '' && !isset($games[$game])) {
    $game = '';
}
$best = [];
foreach ($games as $key => $label) {
    $best[$key] = v70GameBest((int) $me['id'], $key);
}
$top = $game !== '' ? v70GameTopScores($game, 10) : [];
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Gamification · Nur für Mitglieder</p>
    <h1>Mini-Spiele</h1>
    <p class="muted">12 Spiele gegen die KI bzw. gegen die Uhr — reines JavaScript, keine externen Libs. Pro Spiel gibt es max. <strong>+10 Punkte pro Tag</strong> als Belohnung. Dein Guthaben: <strong><?php echo (int) ($me['points'] ?? 0); ?> Punkte</strong>.</p>
    <?php if ($game === ''): ?>
      <div class="cards">
        <?php foreach ($games as $key => $label): ?>
          <article class="card">
            <h3><?php echo e($label); ?></h3>
            <p class="muted small">Dein Bestwert: <strong><?php echo (int) $best[$key]; ?></strong></p>
            <a class="btn btn-small" href="games.php?spiel=<?php echo e($key); ?>">Spielen →</a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p><a href="games.php">← Alle Spiele</a></p>
      <h2><?php echo e($games[$game]); ?></h2>
      <p class="muted small">Dein Bestwert: <strong><?php echo (int) $best[$game]; ?></strong></p>
      <div id="gameArea" class="game-area" data-game="<?php echo e($game); ?>" data-csrf="<?php echo e(csrf_token()); ?>"></div>
      <p id="gameMsg" class="alert" style="display:none"></p>
      <script src="<?php echo e(asset('assets/js/games.js')); ?>"></script>
      <h2>Bestenliste — <?php echo e($games[$game]); ?></h2>
      <?php if ($top === []): ?>
        <p class="muted">Noch keine Punktestände — sei der Erste!</p>
      <?php else: ?>
        <ol class="news-list">
          <?php foreach ($top as $i => $row): ?>
            <li><strong>#<?php echo $i + 1; ?></strong> <?php echo e((string) $row['display_name']); ?> — <?php echo (int) $row['score']; ?> Punkte <span class="muted small">(<?php echo e(formatDate((string) $row['created_at'])); ?>)</span></li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    <?php endif; ?>
    <p><a href="shop.php">Punkte-Shop →</a> · <a href="rad.php">Glücksrad →</a> · <a href="badges.php">Badges →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
