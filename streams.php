<?php
// Streams-Seite: Links zu Twitch / YouTube / Discord / GitHub aus der DB.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Gaming & Streams';
$active = 'streams';
$streams = getLinks('stream');
$socials = getLinks('social');
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Gaming &amp; Streams</p>
    <h1>Live &amp; Community.</h1>
    <p class="muted">Gaming, Livestreams und die Plattformen, auf denen du mich findest.</p>
    <?php // v7.3: Plugin Twitch-Status — Live-Badge. ?>
    <?php if (function_exists('twitchStatusBadge')): echo twitchStatusBadge(); endif; ?>
    <?php if ($streams === [] && $socials === []): ?>
      <p class="muted">Noch keine Stream-Links eingetragen.</p>
    <?php endif; ?>
    <?php if ($streams !== []): ?>
      <h2>Streams &amp; Kanäle</h2>
      <div class="cards">
        <?php foreach ($streams as $l): ?>
          <article class="card">
            <h3><?php echo e($l['title']); ?></h3>
            <a class="btn" href="<?php echo e($l['url']); ?>" target="_blank" rel="noopener">Öffnen ↗</a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($socials !== []): ?>
      <h2>Community</h2>
      <div class="cards">
        <?php foreach ($socials as $l): ?>
          <article class="card">
            <h3><?php echo e($l['title']); ?></h3>
            <a class="btn btn-ghost" href="<?php echo e($l['url']); ?>" target="_blank" rel="noopener">Öffnen ↗</a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="muted">Hinweis: Stream-Zeiten und Ankündigungen findest du auch in den News.</p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
