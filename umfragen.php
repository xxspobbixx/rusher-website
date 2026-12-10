<?php
// v7.0: Umfragen — Mitglieder stimmen ab (einmal je Umfrage), Ergebnisse
// mit Prozenten. Anlegen nur im Admin-Panel (admin/umfragen.php).
// Nur für eingeloggte Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um die Umfragen zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Umfragen';
$active = 'members';
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ((string) ($_POST['action'] ?? '') === 'abstimmen') {
        if (!memberCan($me, 'polls_vote')) {
            $error = memberCanError($me, 'polls_vote');
        } else {
            $res = v70VotePoll((int) $me['id'], (int) ($_POST['poll_id'] ?? 0), (int) ($_POST['option'] ?? -1));
            if ($res['ok']) {
                $msg = $res['msg'];
            } else {
                $error = $res['error'];
            }
        }
    }
}
$polls = v70AllPolls();
$myVotes = [];
if (v70TableExists('poll_votes')) {
    $stmt = getPDO()->prepare('SELECT poll_id, option_index FROM {poll_votes} WHERE member_id = :m');
    $stmt->execute([':m' => (int) $me['id']]);
    foreach ($stmt->fetchAll() as $row) {
        $myVotes[(int) $row['poll_id']] = (int) $row['option_index'];
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Umfragen</h1>
    <p class="muted">Stimme ab — einmal je Umfrage. Die Ergebnisse siehst du direkt nach deiner Stimme.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($polls === []): ?>
      <p class="muted">Noch keine Umfragen — der Admin legt sie im Panel an.</p>
    <?php else: ?>
      <?php foreach ($polls as $poll): ?>
        <?php $res = v70PollResults((int) $poll['id']); $voted = isset($myVotes[(int) $poll['id']]); $closed = (string) $poll['status'] !== 'open' || (!empty($poll['ends_at']) && strtotime((string) $poll['ends_at']) < time()); ?>
        <article class="card">
          <h2><?php echo e((string) $poll['title']); ?></h2>
          <p><?php echo nl2br(e((string) $poll['question'])); ?></p>
          <p class="muted small"><?php echo $closed ? 'Beendet' : 'Offen'; ?><?php echo !empty($poll['ends_at']) ? ' · bis ' . e(formatDate((string) $poll['ends_at'])) : ''; ?> · <?php echo (int) $res['total']; ?> Stimmen</p>
          <?php if (!$voted && !$closed): ?>
            <form method="post" action="umfragen.php" class="form-block">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="abstimmen">
              <input type="hidden" name="poll_id" value="<?php echo (int) $poll['id']; ?>">
              <?php foreach ($res['options'] as $i => $opt): ?>
                <label class="check"><input type="radio" name="option" value="<?php echo $i; ?>" required> <?php echo e((string) $opt); ?></label>
              <?php endforeach; ?>
              <button class="btn btn-small" type="submit">Abstimmen</button>
            </form>
          <?php else: ?>
            <?php foreach ($res['options'] as $i => $opt): ?>
              <?php $pct = $res['total'] > 0 ? (int) round($res['votes'][$i] / $res['total'] * 100) : 0; ?>
              <p><?php echo e((string) $opt); ?> — <?php echo (int) $res['votes'][$i]; ?> Stimmen (<?php echo $pct; ?> %)<?php echo ($voted && $myVotes[(int) $poll['id']] === $i) ? ' · <strong>deine Stimme</strong>' : ''; ?></p>
              <div class="progress"><div class="progress-bar" style="width:<?php echo $pct; ?>%"></div></div>
            <?php endforeach; ?>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
