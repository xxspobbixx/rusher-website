<?php
// v5: Feedback-Board — Mitglieder posten Ideen/Feedback und liken sie.
// Nur eingeloggte Mitglieder. Der Admin setzt den Status (offen / in Arbeit /
// umgesetzt / abgelehnt) im Admin-Panel (admin/feedback.php).
declare(strict_types=1);
require_once __DIR__ . '/includes/community.php';
requireMemberLogin('Bitte einloggen, um das Feedback-Board zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Feedback';
$active = 'members';
$pdo = getPDO();
$msg = '';
$error = '';
$statusFilter = (string) ($_GET['status'] ?? '');
if (!in_array($statusFilter, ['open', 'in_progress', 'done', 'declined'], true)) {
    $statusFilter = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'posten') {
        $title = trim((string) ($_POST['titel'] ?? ''));
        $content = trim((string) ($_POST['inhalt'] ?? ''));
        if (!memberCan($me, 'feedback_post')) {
            $error = memberCanError($me, 'feedback_post');
        } elseif ($title === '' || $content === '') {
            $error = 'Bitte Titel und Beschreibung angeben.';
        } elseif (mb_strlen($title) > 150) {
            $error = 'Der Titel darf höchstens 150 Zeichen lang sein.';
        } elseif (mb_strlen($content) > 2000) {
            $error = 'Die Beschreibung darf höchstens 2000 Zeichen lang sein.';
        } elseif (($linkCheck = linkCheckText($title . ' ' . $content, (int) $me['id'], 'feedback')) && !$linkCheck['ok']) {
            $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
        } elseif (!floodCheck('feedback', 'member:' . (int) $me['id'], 10, 1)) {
            // v6.4: Flood-Schutz — max. 1 Feedback je 10 Sekunden.
            $error = 'Bitte warte 10 Sekunden, bevor du das nächste Feedback schreibst.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO {feedback_posts} (member_id, title, content) VALUES (:m, :t, :c)');
            $stmt->execute([':m' => (int) $me['id'], ':t' => $title, ':c' => $content]);
            awardPoints((int) $me['id'], 'feedback', 2, 'fb-' . (string) $pdo->lastInsertId());
            $msg = 'Danke für dein Feedback! (+2 Punkte)';
        }
    } elseif ($action === 'liken') {
        $id = (int) ($_POST['id'] ?? 0);
        if (!memberCan($me, 'feedback_like')) {
            $error = memberCanError($me, 'feedback_like');
        } else {
        try {
            $pdo->prepare('INSERT INTO {feedback_likes} (feedback_id, member_id) VALUES (:f, :m)')->execute([':f' => $id, ':m' => (int) $me['id']]);
        } catch (Throwable $ex) {
            $pdo->prepare('DELETE FROM {feedback_likes} WHERE feedback_id = :f AND member_id = :m')->execute([':f' => $id, ':m' => (int) $me['id']]);
        }
        }
    } elseif ($action === 'loeschen' && isCommunityModerator()) {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM {feedback_likes} WHERE feedback_id = :id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM {feedback_posts} WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Feedback gelöscht.';
    }
}

$rows = getFeedbackPosts((int) $me['id'], $statusFilter, 30);
// v7.4.1-Bugfix (Live-Audit 2026-12-10): Der Zähler war korrekt
// („In Arbeit: 1"), aber alle Karten zeigten „Offen" — getFeedbackPosts()
// lieferte f.* und danach m.status, das denselben Array-Schlüssel
// 'status' überschrieb ('active' → Label „Offen"). Seit v7.4.1 liefert
// getFeedbackPosts() f.status als feedback_status (s. community.php);
// Zähler und Liste nutzen denselben Mitglieder-Filter (m.status='active').
// Die v7.3-Annahme (Zähler ohne Mitglieder-Filter) war falsch.
$statusCounts = [];
foreach ($pdo->query("SELECT f.status, COUNT(*) AS c FROM {feedback_posts} f JOIN {members} m ON m.id = f.member_id WHERE m.status = 'active' GROUP BY f.status")->fetchAll() as $r) {
    $statusCounts[$r['status']] = (int) $r['c'];
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Feedback-Board</h1>
    <p class="muted">Ideen, Wünsche und Feedback zur Seite — liken, was dir gefällt. Der Admin setzt den Status (offen / in Arbeit / umgesetzt / abgelehnt).</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <form method="post" action="feedback.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="posten">
      <label>Titel (max. 150 Zeichen)
        <input type="text" name="titel" maxlength="150" required placeholder="Kurzer Titel für deine Idee">
      </label>
      <label>Beschreibung (max. 2000 Zeichen)
        <textarea name="inhalt" rows="4" maxlength="2000" required placeholder="Was wünschst du dir? Was stört dich?"></textarea>
      </label>
      <button class="btn" type="submit">Feedback posten</button>
    </form>

    <div class="filter-bar" role="group" aria-label="Nach Status filtern">
      <a class="filter-btn<?php echo $statusFilter === '' ? ' active' : ''; ?>" href="feedback.php">Alle (<?php echo array_sum($statusCounts); ?>)</a>
      <?php foreach (['open' => 'Offen', 'in_progress' => 'In Arbeit', 'done' => 'Umgesetzt', 'declined' => 'Abgelehnt'] as $s => $label): ?>
        <a class="filter-btn<?php echo $statusFilter === $s ? ' active' : ''; ?>" href="feedback.php?status=<?php echo $s; ?>"><?php echo $label; ?> (<?php echo $statusCounts[$s] ?? 0; ?>)</a>
      <?php endforeach; ?>
    </div>

    <?php if ($rows === []): ?>
      <p class="muted">Noch kein Feedback<?php echo $statusFilter !== '' ? ' mit diesem Status' : ''; ?> — sei der Erste!</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($rows as $r): ?>
          <li>
            <span class="status-badge <?php echo e(feedbackStatusClass((string) ($r['feedback_status'] ?? $r['status']))); ?>"><?php echo e(feedbackStatusLabel((string) ($r['feedback_status'] ?? $r['status']))); ?></span>
            <strong><?php echo e($r['title']); ?></strong>
            <span class="muted small">von <a href="profil.php?user=<?php echo urlencode((string) $r['username']); ?>"><?php echo e($r['display_name']); ?></a> <?php echo groupBadgeHtml($r); ?> · <?php echo e(formatDate($r['created_at'])); ?></span>
            <p><?php echo nl2br(linkifyPlainText((string) $r['content'])); ?></p>
            <form method="post" action="feedback.php<?php echo $statusFilter !== '' ? '?status=' . $statusFilter : ''; ?>" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="liken">
              <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
              <button class="wall-btn<?php echo $r['liked_by_me'] ? ' wall-btn-active' : ''; ?>" type="submit">♥ <?php echo (int) $r['like_count']; ?> <?php echo $r['liked_by_me'] ? 'Geliked' : 'Liken'; ?></button>
            </form>
            <?php if (isCommunityModerator()): ?>
              <form method="post" action="feedback.php" class="inline-form" data-confirm="Feedback wirklich löschen?">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="loeschen">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="link-danger" type="submit">Löschen</button>
              </form>
            <?php endif; ?>
            <a class="muted small" href="melden.php?typ=feedback&amp;id=<?php echo (int) $r['id']; ?>">Melden</a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
