<?php
// v6.5: „Was ist neu" — Übersicht nach dem Login: neue Wall-Beiträge von
// Freunden, neue Squad-Beiträge, neue Nachrichten, neue Feedback-Antworten
// seit dem letzten Login. Nur für eingeloggte Mitglieder, keine E-Mails.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/community.php';
requireMemberLogin('Bitte einloggen, um zu sehen, was es Neues gibt.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Was ist neu';
$active = 'members';
$since = whatsNewSince($me);
$news = getWhatsNew((int) $me['id'], $since);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Was ist neu</h1>
    <p class="muted">Alles Neue seit deinem letzten Login (<?php echo e(date('d.m.Y H:i', strtotime($since))); ?> Uhr). <?php echo $news['total'] === 0 ? 'Nichts Neues — du bist auf dem Laufenden!' : $news['total'] . ' neue Einträge.'; ?></p>

    <h2>Neue Nachrichten (<?php echo count($news['messages']); ?>)</h2>
    <?php if ($news['messages'] === []): ?>
      <p class="muted">Keine neuen Nachrichten.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['messages'] as $m): ?>
          <li><strong><a href="nachrichten.php?mit=<?php echo urlencode((string) $m['username']); ?>"><?php echo e($m['display_name']); ?></a></strong>
          <br><span class="muted small"><?php echo e(mb_strlen((string) $m['message']) > 120 ? mb_substr((string) $m['message'], 0, 117) . '…' : (string) $m['message']); ?> · <?php echo e(formatDate((string) $m['created_at'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Wall-Beiträge von Freunden (<?php echo count($news['wall_friends']); ?>)</h2>
    <?php if ($news['wall_friends'] === []): ?>
      <p class="muted">Keine neuen Wall-Beiträge von Freunden.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['wall_friends'] as $w): ?>
          <li><strong><a href="profil.php?user=<?php echo urlencode((string) $w['username']); ?>"><?php echo e($w['display_name']); ?></a></strong>
          <br><?php echo wallFormatContent((string) $w['content']); ?>
          <br><span class="muted small"><?php echo e(formatDate((string) $w['created_at'])); ?> · <a href="wall.php?id=<?php echo (int) $w['id']; ?>">Zum Beitrag →</a></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Squad-Beiträge (<?php echo count($news['squad_posts']); ?>)</h2>
    <?php if ($news['squad_posts'] === []): ?>
      <p class="muted">Keine neuen Beiträge in deinen Squads.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['squad_posts'] as $sp): ?>
          <li><strong><a href="squad-detail.php?id=<?php echo (int) $sp['squad_id']; ?>"><?php echo e($sp['squad_name']); ?></a></strong> — <a href="profil.php?user=<?php echo urlencode((string) $sp['username']); ?>"><?php echo e($sp['display_name']); ?></a>
          <br><?php echo nl2br(e((string) $sp['content'])); ?>
          <br><span class="muted small"><?php echo e(formatDate((string) $sp['created_at'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Feedback-Antworten (<?php echo count($news['feedback_answers']); ?>)</h2>    <?php if ($news['feedback_answers'] === []): ?>
      <p class="muted">Keine neuen Antworten auf deine Fragen oder dein Feedback.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['feedback_answers'] as $a): ?>
          <li><strong><?php echo e((string) $a['question']); ?></strong>
          <?php if (!empty($a['display_name'])): ?><br><span class="muted small">Antwort von <a href="profil.php?user=<?php echo urlencode((string) $a['username']); ?>"><?php echo e($a['display_name']); ?></a></span><?php endif; ?>
          <br><?php echo nl2br(e((string) ($a['answer'] ?? ''))); ?>
          <br><span class="muted small"><?php echo e(formatDate((string) ($a['answered_at'] ?? ''))); ?> · <?php echo !empty($a['is_feedback']) ? '<a href="feedback.php">Zum Feedback →</a>' : '<a href="profil.php">Zum Profil →</a>'; ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Neue Artikel (<?php echo count($news['articles']); ?>)</h2>
    <?php if ($news['articles'] === []): ?>
      <p class="muted">Keine neuen Artikel.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['articles'] as $a): ?>
          <li><strong><a href="artikel-detail.php?slug=<?php echo urlencode((string) $a['slug']); ?>"><?php echo e((string) $a['title']); ?></a></strong>
          <br><span class="muted small"><?php echo e((string) $a['category']); ?> · <?php echo e(formatDate((string) $a['published_at'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Neue Mitglieder (<?php echo count($news['members']); ?>)</h2>
    <?php if ($news['members'] === []): ?>
      <p class="muted">Keine neuen Mitglieder.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['members'] as $m): ?>
          <li><strong><a href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>"><?php echo e((string) $m['display_name']); ?></a></strong>
          <br><span class="muted small">@<?php echo e((string) $m['username']); ?> · dabei seit <?php echo e(formatDate((string) $m['created_at'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Neue Events (<?php echo count($news['events']); ?>)</h2>
    <?php if ($news['events'] === []): ?>
      <p class="muted">Keine neuen Events.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['events'] as $ev): ?>
          <li><strong><a href="events.php"><?php echo e((string) $ev['title']); ?></a></strong>
          <br><span class="muted small"><?php echo e(formatDate((string) $ev['event_date'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Neue Changelog-Einträge (<?php echo count($news['changelog']); ?>)</h2>
    <?php if ($news['changelog'] === []): ?>
      <p class="muted">Keine neuen Changelog-Einträge.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['changelog'] as $cl): ?>
          <li><strong><a href="neu.php"><?php echo e((string) $cl['title']); ?></a></strong>
          <?php if (!empty($cl['version'])): ?><span class="muted small">· v<?php echo e((string) $cl['version']); ?></span><?php endif; ?>
          <br><span class="muted small"><?php echo e(formatDate((string) $cl['created_at'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Neue Forum-Themen (<?php echo count($news['forum_topics']); ?>)</h2>
    <?php if ($news['forum_topics'] === []): ?>
      <p class="muted">Keine neuen Forum-Themen.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($news['forum_topics'] as $ft): ?>
          <li><strong><a href="forum-thema.php?id=<?php echo (int) $ft['id']; ?>"><?php echo e((string) $ft['title']); ?></a></strong>
          <br><span class="muted small"><?php echo e((string) $ft['category_name']); ?> · <?php echo e(formatDate((string) $ft['created_at'])); ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p><a class="btn btn-ghost" href="neu.php">Zum Changelog („Was ist neu?") →</a> <a class="btn btn-ghost" href="index.php">Zur Startseite →</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
