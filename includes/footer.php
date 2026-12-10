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
          <a href="forum.php">Forum</a>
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
      <a class="btn btn-small" href="<?php echo e($github); ?>" target="_blank" rel="noopener">GitHub ↗</a>
      <p class="muted small">© <?php echo date('Y'); ?> rusher2510 · Alle Inhalte aus der Datenbank</p>
    </div>
  </div>
</footer>
<?php
// v6.8: Konfetti bei Levelaufstieg (nur JS/CSS, keine Lib) — Flag kommt
// aus awardPoints() (includes/functions.php), wird hier einmal gezeigt.
if (!empty($_SESSION['r2510_level_up'])):
    $lvl = (int) $_SESSION['r2510_level_up'];
    unset($_SESSION['r2510_level_up']);
?>
<script>
(function () {
  'use strict';
  var colors = ['#5865f2', '#57f287', '#f1c40f', '#ff7518', '#ff9ebb', '#5dade2'];
  for (var i = 0; i < 80; i++) {
    var s = document.createElement('span');
    s.style.cssText = 'position:fixed;top:-12px;left:' + (Math.random() * 100) + 'vw;width:8px;height:12px;background:' + colors[i % colors.length] + ';z-index:9999;pointer-events:none;transition:top 2.6s linear,transform 2.6s linear;transform:rotate(' + (Math.random() * 360) + 'deg)';
    document.body.appendChild(s);
    (function (el, delay) {
      setTimeout(function () { el.style.top = '105vh'; el.style.transform = 'rotate(720deg)'; }, delay);
      setTimeout(function () { el.remove(); }, delay + 2800);
    })(s, Math.random() * 500);
  }
  var note = document.createElement('div');
  note.textContent = 'Glückwunsch — du hast Level <?php echo $lvl; ?> erreicht!';
  note.style.cssText = 'position:fixed;top:16px;left:50%;transform:translateX(-50%);background:#5865f2;color:#fff;padding:10px 18px;border-radius:10px;z-index:10000;box-shadow:0 8px 24px rgba(0,0,0,.35)';
  document.body.appendChild(note);
  setTimeout(function () { note.remove(); }, 5000);
})();
</script>
<?php endif; ?>
<script src="<?php echo e(asset('assets/js/app.js')); ?>"></script>
</body>
</html>
