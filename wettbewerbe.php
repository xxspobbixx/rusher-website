<?php
// v7.0: Wettbewerbe — Admin legt an (admin/wettbewerbe.php), Mitglieder
// nehmen teil, Gewinner legt der Admin fest (mit Benachrichtigung).
// Nur für eingeloggte Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um die Wettbewerbe zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Wettbewerbe';
$active = 'members';
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ((string) ($_POST['action'] ?? '') === 'teilnehmen') {
        if (!memberCan($me, 'competitions_join')) {
            $error = memberCanError($me, 'competitions_join');
        } else {
            $res = v70JoinCompetition((int) $me['id'], (int) ($_POST['competition_id'] ?? 0), trim((string) ($_POST['notiz'] ?? '')));
            if ($res['ok']) {
                $msg = $res['msg'];
            } else {
                $error = $res['error'];
            }
        }
    }
}
$comps = v70AllCompetitions();
$myEntries = [];
if (v70TableExists('competition_entries')) {
    $stmt = getPDO()->prepare('SELECT competition_id FROM {competition_entries} WHERE member_id = :m');
    $stmt->execute([':m' => (int) $me['id']]);
    $myEntries = $stmt->fetchAll(PDO::FETCH_COLUMN);
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Wettbewerbe</h1>
    <p class="muted">Nimm teil und gewinne Preise — den Gewinner legt der Admin fest und benachrichtigt ihn.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($comps === []): ?>
      <p class="muted">Noch keine Wettbewerbe — der Admin legt sie im Panel an.</p>
    <?php else: ?>
      <?php foreach ($comps as $comp): ?>
        <?php $closed = (string) $comp['status'] !== 'open' || (!empty($comp['ends_at']) && strtotime((string) $comp['ends_at']) < time()); $joined = in_array((int) $comp['id'], array_map('intval', $myEntries), true); ?>
        <article class="card">
          <h2><?php echo e((string) $comp['title']); ?></h2>
          <p><?php echo nl2br(e((string) $comp['description'])); ?></p>
          <p class="muted small">Preis: <strong><?php echo e((string) $comp['prize']); ?></strong> · <?php echo $closed ? 'Beendet' : 'Offen'; ?><?php echo !empty($comp['ends_at']) ? ' · bis ' . e(formatDate((string) $comp['ends_at'])) : ''; ?></p>
          <?php if (!empty($comp['winner_member_id'])): ?>
            <p class="alert">Gewinner: <strong><?php echo e((string) ($comp['winner_display'] ?? $comp['winner_username'])); ?></strong> — Glückwunsch!</p>
          <?php elseif ($joined): ?>
            <p class="alert">Du nimmst teil ✓</p>
          <?php elseif (!$closed): ?>
            <form method="post" action="wettbewerbe.php" class="form-block">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="teilnehmen">
              <input type="hidden" name="competition_id" value="<?php echo (int) $comp['id']; ?>">
              <label>Notiz (optional, max. 500 Zeichen)
                <textarea name="notiz" rows="2" maxlength="500" placeholder="z. B. dein Beitrag zum Wettbewerb"></textarea>
              </label>
              <button class="btn btn-small" type="submit">Teilnehmen</button>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
