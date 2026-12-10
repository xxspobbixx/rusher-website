<?php
// v7.0: „Was ist neu?“ (Changelog) — Admin pflegt Einträge
// (admin/changelog.php). Gäste sehen nur öffentliche Einträge,
// Mitglieder sehen alle.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
$me = currentMember();
$pageTitle = 'Was ist neu?';
$active = 'community';
$entries = v70AllChangelog($me === null);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Changelog</p>
    <h1>Was ist neu?</h1>
    <p class="muted">Alle Änderungen und neuen Features — der Admin pflegt die Einträge im Panel.<?php echo $me === null ? ' Als Gast siehst du nur die öffentlichen Einträge.' : ''; ?></p>
    <?php if ($entries === []): ?>
      <p class="muted">Noch keine Einträge.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($entries as $entry): ?>
          <li>
            <strong><?php echo e((string) $entry['title']); ?></strong>
            <?php if (!empty($entry['version'])): ?><span class="muted small">· v<?php echo e((string) $entry['version']); ?></span><?php endif; ?>
            <span class="muted small">· <?php echo e(formatDate((string) $entry['created_at'])); ?></span>
            <?php if ((int) $entry['public'] !== 1): ?><span class="badge-repost">NUR MITGLIEDER</span><?php endif; ?>
            <p><?php echo nl2br(e((string) $entry['text'])); ?></p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($me === null): ?><p><a class="btn" href="login.php">Einloggen, um alles zu sehen →</a></p><?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
