<?php
// Gemeinsamer Fußbereich (Frontend).
// v6.3: gleiche Gruppen wie im Hauptmenü, kurz gehalten. Gäste sehen keine
// Mitglieder-Links (serverseitig in PHP); der Admin-Link erscheint nur,
// wenn der Panel-Admin eingeloggt ist.
declare(strict_types=1);
require_once __DIR__ . '/member_auth.php';
$github = setting('github_url', 'https://github.com/rusher2510');
$footerLoggedIn = isMemberLoggedIn();
$footerIsPanelAdmin = isPanelAdmin();
?>
</main>
<footer class="site-footer">
  <div class="container footer-inner">
    <div>
      <strong>rusher<span class="accent">2510</span></strong>
      <p class="muted">Gaming · Coding · Streaming<br>BUILD · PLAY · REPEAT</p>
      <form class="footer-search" action="suche.php" method="get" role="search">
        <input type="search" name="q" placeholder="Suchen …" aria-label="Suche" required>
        <button class="btn btn-small" type="submit">Suchen</button>
      </form>
    </div>
    <div class="footer-groups">
      <div class="footer-group">
        <h3>Inhalte</h3>
        <nav class="footer-nav">
          <a href="index.php">Start</a>
          <a href="projekte.php">Projekte</a>
          <a href="artikel.php">Artikel</a>
          <a href="news.php">News</a>
          <a href="streams.php">Streams</a>
          <a href="quiz.php">Quiz</a>
          <a href="events.php">Events</a>
          <a href="faq.php">FAQ</a>
        </nav>
      </div>
      <?php if ($footerLoggedIn): ?>
      <div class="footer-group">
        <h3>Community</h3>
        <nav class="footer-nav">
          <a href="wall.php">Wall</a>
          <a href="mitglieder.php">Mitglieder</a>
          <a href="shoutbox.php">Shoutbox</a>
          <a href="freunde.php">Freunde</a>
          <a href="squad.php">Squad</a>
          <a href="squads.php">Squads</a>
          <a href="nachrichten.php">Nachrichten</a>
          <a href="neuigkeiten.php">Was ist neu</a>
          <a href="punkte.php">Top-Punkte</a>
          <a href="gaestebuch.php">Gästebuch</a>
          <a href="feedback.php">Feedback</a>
          <a href="clips.php">Clips</a>
        </nav>
      </div>
      <div class="footer-group">
        <h3>Mein Bereich</h3>
        <nav class="footer-nav">
          <a href="mein-profil.php">Mein Profil</a>
          <a href="mein-profil.php#merkliste">Favoriten</a>
          <a href="profil-bearbeiten.php">Profil bearbeiten</a>
          <a href="logout.php">Logout</a>
        </nav>
      </div>
      <?php endif; ?>
      <div class="footer-group">
        <h3>Service</h3>
        <nav class="footer-nav">
          <a href="suche.php">Suche</a>
          <a href="newsletter.php">Newsletter</a>
          <?php if (!$footerLoggedIn): ?>
            <a href="login.php">Login</a>
            <a href="registrieren.php">Registrieren</a>
          <?php endif; ?>
          <?php if ($footerIsPanelAdmin): ?><a href="admin/">Admin</a><?php endif; ?>
        </nav>
      </div>
    </div>
    <div>
      <?php echo themeSwitcherHtml(); ?>
      <a class="btn btn-small" href="<?php echo e($github); ?>" target="_blank" rel="noopener">GitHub ↗</a>
      <p class="muted small">© <?php echo date('Y'); ?> rusher2510 · Alle Inhalte aus der Datenbank</p>
    </div>
  </div>
</footer>
<script src="<?php echo e(asset('assets/js/app.js')); ?>"></script>
</body>
</html>
