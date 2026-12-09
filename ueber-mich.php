<?php
// Über-mich-Seite. Text und Links kommen aus der DB (settings / links).
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
$pageTitle = 'Über mich';
$active = 'about';
$about = setting('about_text', 'Ich bin 31 Jahre alt und begeistere mich für Gaming, Technik und Softwareentwicklung.');
$skills = getLinks('skill');
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Über mich</p>
    <h1>Wer hinter rusher2510 steckt.</h1>
    <p class="lead"><?php echo nl2br(e($about)); ?></p>
    <div class="facts">
      <div><strong>31</strong><span>Jahre</span></div>
      <div><strong>PHP · CSS · JS</strong><span>Webentwicklung</span></div>
      <div><strong>Bots &amp; Tools</strong><span>Automatisierung</span></div>
      <div><strong>Windows · Linux · Docker</strong><span>Desktop &amp; Server</span></div>
    </div>
    <h2>Was ich mache</h2>
    <ul>
      <li>Webseiten, Bots und Tools — von der Idee bis zum laufenden System.</li>
      <li>Webentwicklung mit PHP, CSS und JavaScript.</li>
      <li>Automatisierung, Bots und kleine Helfer für Gaming, Community und Livestreams.</li>
      <li>Projekte auf Windows, Linux und mit Docker.</li>
    </ul>
    <?php if ($skills !== []): ?>
      <h2>Schwerpunkte</h2>
      <p class="tags">
        <?php foreach ($skills as $s): ?><span><?php echo e($s['title']); ?></span> <?php endforeach; ?>
      </p>
    <?php endif; ?>
    <p><a class="btn" href="projekte.php">Meine Projekte ansehen ↗</a></p>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
