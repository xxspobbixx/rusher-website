<?php
// Gemeinsamer Fußbereich (Frontend).
// v7.4.2: Gruppen wie bei Primetime (test.srv-src.de) — „Seiten",
// „Rechtliches" und „Folgen" für alle (auch Gäste), dazu „Community" und
// „Mein Bereich" nur für eingeloggte Mitglieder (serverseitig in PHP).
// „Feedback & Ideen" bleibt in „Community" (braucht Member-Login —
// Gäste bekommen keinen toten Link). „Frage des Tages" ist bewusst NICHT
// verlinkt: frage.php braucht Member-Login UND das Plugin
// 'frage-des-tages' ist standardmäßig inaktiv. Der Admin-Link erscheint
// nur, wenn der Panel-Admin eingeloggt ist.
declare(strict_types=1);
require_once __DIR__ . '/member_auth.php';
require_once __DIR__ . '/menu.php'; // v7.9: Footer-Gruppen aus dem Menü-Manager.
$github = setting('github_url', 'https://github.com/xxspobbixx');
$twitch = setting('twitch_url', 'https://twitch.tv/rusher2510_');
$youtube = setting('youtube_url', 'https://m.youtube.com/channel/UCbnfWCsOZWsyabSiM5sQOsw');
$discord = setting('discord_url', 'https://discord.gg/fq32Umpqvn');
$footerLoggedIn = isMemberLoggedIn();
$footerIsPanelAdmin = isPanelAdmin();
$footerMenu = menuVisibleGrouped($footerLoggedIn, $footerIsPanelAdmin);
$footerOnline = 0;
try {
    if (function_exists('getCommunityStats')) {
        $footerStats = getCommunityStats();
        $footerOnline = (int) ($footerStats['online'] ?? 0);
    }
} catch (Throwable $ex) {
    $footerOnline = 0;
}
?>
</main>
<footer class="site-footer">
  <div class="container footer-inner">
    <div>
      <span style="font-weight:700">rusher<span class="accent">2510</span></span>
      <p class="muted">Gaming · Coding · Streaming<br>BUILD · PLAY · REPEAT</p>
      <form class="footer-search" action="suche.php" method="get" role="search">
        <input type="search" name="q" placeholder="Suchen …" aria-label="Suche" required>
        <button class="btn btn-small" type="submit">Suchen</button>
      </form>
    </div>
    <div class="footer-groups">
      <div class="footer-group">
        <h3>Seiten</h3>
        <nav class="footer-nav">
          <?php foreach (array_merge($footerMenu['top'] ?? [], $footerMenu['inhalte'] ?? []) as $fi): ?>
          <?php if ((string) $fi['visibility'] === 'admin') { continue; } ?>
          <a href="<?php echo e((string) $fi['url']); ?>"<?php echo !empty($fi['new_tab']) ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo e((string) $fi['label']); ?></a>
          <?php endforeach; ?>
        </nav>
      </div>
      <?php if ($footerLoggedIn && !empty($footerMenu['community'])): ?>
      <div class="footer-group">
        <h3>Community</h3>
        <nav class="footer-nav">
          <?php foreach (($footerMenu['community'] ?? []) as $fi): ?>
          <a href="<?php echo e((string) $fi['url']); ?>"<?php echo !empty($fi['new_tab']) ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo e((string) $fi['label']); ?></a>
          <?php endforeach; ?>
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
        <h3>Rechtliches</h3>
        <nav class="footer-nav">
          <a href="impressum.php">Impressum</a>
          <a href="datenschutz.php">Datenschutz</a>
          <a href="kontakt.php">Kontakt</a>
          <a href="faq.php">FAQ &amp; Hilfe</a>
          <a href="newsletter.php">Newsletter</a>
          <a href="quiz.php">Quiz</a>
          <a href="regeln.php">Regeln</a>
          <a href="einspruch.php">Einspruch gegen Sperre</a>
          <?php if ($footerIsPanelAdmin): ?><a href="admin/">Admin</a><?php endif; ?>
        </nav>
      </div>
      <div class="footer-group">
        <h3>Folgen</h3>
        <nav class="footer-nav">
          <a href="<?php echo e($github); ?>" target="_blank" rel="noopener">GitHub ↗</a>
          <a href="<?php echo e($twitch); ?>" target="_blank" rel="noopener">Twitch ↗</a>
          <a href="<?php echo e($youtube); ?>" target="_blank" rel="noopener">YouTube ↗</a>
          <a href="<?php echo e($discord); ?>" target="_blank" rel="noopener">Discord ↗</a>
        </nav>
      </div>
      <div class="footer-group">
        <h3>Service</h3>
        <nav class="footer-nav">
          <a href="suche.php">Suche</a>
          <?php if (!$footerLoggedIn): ?>
            <a href="login.php">Login</a>
            <a href="registrieren.php">Registrieren</a>
          <?php endif; ?>
        </nav>
      </div>
    </div>
    <div>
      <p class="muted small">© <?php echo date('Y'); ?> rusher2510 · Alle Inhalte aus der Datenbank</p>
      <p class="muted small">🟢 <?php echo $footerOnline; ?> Mitglieder online</p>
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
<?php
// v8.1: Chat-Leiste unten auf jeder Seite — NUR für eingeloggte
// Mitglieder (serverseitig, Gäste sehen sie nicht), nicht auf der
// Chat-Seite selbst (dort ist der Chat schon offen). Räume + private
// Chats, Online-Liste, neuer Chat; Fenster synchron zur Chat-Seite
// über dieselbe API (assets/js/chatbar.js, Polling 3 s / 10 s).
if ($footerLoggedIn && basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'chat.php'):
    $chatbarMember = currentMember();
    if ($chatbarMember !== null):
        require_once __DIR__ . '/chatbar.php';
        $chatbar = chatbarData((int) $chatbarMember['id']);
?>
<div id="chatbar" data-csrf="<?php echo e(csrf_token()); ?>" data-me="<?php echo (int) $chatbarMember['id']; ?>" data-me-name="<?php echo e((string) ($chatbarMember['username'] ?? '')); ?>" data-unread="<?php echo (int) $chatbar['unread_total']; ?>">
  <button type="button" id="chatbarChatsBtn" aria-expanded="false" aria-controls="chatbarPanel">💬 <span class="chatbar-label">Chats</span><span class="chatbar-badge" id="chatbarBadge"<?php echo (int) $chatbar['unread_total'] === 0 ? ' hidden' : ''; ?>><?php echo (int) $chatbar['unread_total'] > 0 ? (int) $chatbar['unread_total'] : ''; ?></span><span class="chatbar-badge chatbar-badge-mention" id="chatbarMentionBadge"<?php echo (int) $chatbar['unread_mentions'] === 0 ? ' hidden' : ''; ?> title="Erwähnungen"><?php echo (int) $chatbar['unread_mentions'] > 0 ? '@' . (int) $chatbar['unread_mentions'] : ''; ?></span></button>
  <a id="chatbarPageBtn" href="chat.php" title="Chat-Seite öffnen (synchron mit dieser Leiste)">↗ <span class="chatbar-label">Chat-Seite</span></a>
  <button type="button" id="chatbarOnlineBtn">🟢 <span class="chatbar-label">Online (<span id="chatbarOnlineCount"><?php echo (int) $chatbar['online_count']; ?></span>)</span></button>
  <button type="button" id="chatbarNewBtn">✉️ <span class="chatbar-label">Neuer Chat</span></button>
  <span class="chatbar-spacer"></span>
  <span class="chatbar-hint">Räume &amp; private Chats — synchron zur Chat-Seite</span>
</div>
<div class="chatbar-panel" id="chatbarPanel" hidden>
  <div class="chatbar-panel-head">
    <div class="chatbar-tabs" role="tablist" aria-label="Chat-Leiste">
      <button type="button" data-chatbar-tab="chats" class="active">💬 Chats</button>
      <button type="button" data-chatbar-tab="rooms">🚪 Räume</button>
      <button type="button" data-chatbar-tab="online">🟢 Online</button>
      <button type="button" data-chatbar-tab="new">✉️ Neu</button>
    </div>
    <button type="button" class="chatbar-icon-btn" id="chatbarPanelClose" aria-label="Chat-Leiste schließen">✕</button>
  </div>
  <label class="chatbar-search">
    <span aria-hidden="true">🔎</span>
    <input type="search" id="chatbarSearch" placeholder="Chats, Mitglieder, Texte suchen …" maxlength="80" autocomplete="off" aria-label="Suchen">
  </label>
  <div class="chatbar-search-tabs" id="chatbarSearchTabs" hidden>
    <button type="button" data-chatbar-search-tab="chats" class="active">Chats</button>
    <button type="button" data-chatbar-search-tab="members">Mitglieder</button>
    <button type="button" data-chatbar-search-tab="messages">Texte</button>
  </div>
  <p class="chatbar-status" id="chatbarStatus" role="status">Chats werden geladen …</p>
  <div class="chatbar-panel-scroll" id="chatbarPanelScroll">
    <div id="chatbarTabChats"><ul class="chatbar-list" id="chatbarChatList"></ul></div>
    <div id="chatbarTabRooms" hidden>
      <h3 class="chatbar-section-title">Meine Räume</h3>
      <ul class="chatbar-list" id="chatbarRoomList"></ul>
      <h3 class="chatbar-section-title">🌐 Öffentliche Räume</h3>
      <ul class="chatbar-list" id="chatbarPublicList"></ul>
    </div>
    <div id="chatbarTabOnline" hidden><ul class="chatbar-list" id="chatbarOnlineList"></ul></div>
    <div id="chatbarTabNew" hidden>
      <p class="chatbar-status">Mitglied suchen und privaten Chat starten:</p>
      <ul class="chatbar-list" id="chatbarNewList"></ul>
    </div>
    <div id="chatbarSearchResults" hidden></div>
  </div>
  <p class="chatbar-panel-foot"><a href="chat.php">Chat-Seite öffnen →</a></p>
</div>
<div id="chatbarWindows"></div>
<div class="chatbar-modal-backdrop" id="chatbarModalBackdrop" hidden>
  <div class="chatbar-modal" role="dialog" aria-modal="true" aria-labelledby="chatbarModalTitle">
    <h2 id="chatbarModalTitle">Hinweis</h2>
    <div id="chatbarModalBody"></div>
    <div class="chatbar-modal-actions" id="chatbarModalActions"></div>
  </div>
</div>
<script src="<?php echo e(asset('assets/js/chatbar.js')); ?>"></script>
<?php
    endif;
endif;
?>
<script src="<?php echo e(asset('assets/js/app.js')); ?>"></script>
<?php // v7.3: Plugin Countdown (JS-Ticker) + Plugin Saison-Effekte (Schnee/Konfetti). ?>
<script src="<?php echo e(asset('assets/js/countdown.js')); ?>"></script>
<?php if (function_exists('saisonEffectsHtml')): echo saisonEffectsHtml(); endif; ?>
</body>
</html>
