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
// v7.0 Paket C: Chat-Leiste unten auf jeder Seite — NUR für eingeloggte
// Mitglieder (serverseitig, Gäste sehen sie nicht). Chats mit ungelesenen
// Zählern, Channels (Shoutbox-Kanäle), Online-Liste, Sound-Schalter,
// Alle-als-gelesen. Fenster: assets/js/chatbar.js (Polling alle 5 s).
if ($footerLoggedIn):
    $chatbarMember = currentMember();
    if ($chatbarMember !== null):
        require_once __DIR__ . '/chatbar.php';
        $chatbar = chatbarData((int) $chatbarMember['id']);
?>
<div id="chatbar" data-csrf="<?php echo e(csrf_token()); ?>" data-me="<?php echo (int) $chatbarMember['id']; ?>" data-unread="<?php echo (int) $chatbar['unread_total']; ?>" data-channel="allgemein" data-shoutbox="<?php echo !empty($chatbar['shoutbox_enabled']) ? '1' : '0'; ?>">
  <button type="button" id="chatbarChatsBtn">💬 <span class="chatbar-label">Chats</span><span class="chatbar-badge" id="chatbarChatsBadge"<?php echo (int) $chatbar['unread_private'] === 0 ? ' hidden' : ''; ?>><?php echo (int) $chatbar['unread_private'] > 0 ? (int) $chatbar['unread_private'] : ''; ?></span></button>
  <?php if (!empty($chatbar['shoutbox_enabled'])): ?>
  <button type="button" id="chatbarChannelsBtn">📢 <span class="chatbar-label">Channels</span><span class="chatbar-badge"<?php echo array_sum($chatbar['unread_channels']) === 0 ? ' hidden' : ''; ?>><?php echo array_sum($chatbar['unread_channels']) > 0 ? (int) array_sum($chatbar['unread_channels']) : ''; ?></span></button>
  <?php endif; ?>
  <a id="chatbarPageBtn" href="chat.php" title="Chat-Seite öffnen (synchron mit dieser Leiste)">↗ <span class="chatbar-label">Chat-Seite öffnen</span></a>
  <button type="button" id="chatbarOnlineBtn">🟢 <span class="chatbar-label">Online (<?php echo count($chatbar['online']); ?>)</span></button>
  <button type="button" id="chatbarNewBtn">✉️ <span class="chatbar-label">Neuer Chat</span></button>
  <span class="chatbar-spacer"></span>
  <button type="button" id="chatbarSoundBtn">🔔 <span class="chatbar-label">Sound an</span></button>
  <button type="button" id="chatbarReadAllBtn">✓ <span class="chatbar-label">Alle gelesen</span></button>
  <span class="chatbar-badge" id="chatbarTotalBadge"<?php echo (int) $chatbar['unread_total'] === 0 ? ' hidden' : ''; ?>><?php echo (int) $chatbar['unread_total'] > 0 ? (int) $chatbar['unread_total'] : ''; ?></span>
</div>
<button type="button" id="chatbarFab" aria-label="Chat öffnen">💬</button>
<div class="chatbar-panel" id="chatbarChatsPanel" hidden>
  <h3>Chats</h3>
  <?php if ($chatbar['chats'] === [] && $chatbar['groups'] === []): ?>
    <p class="muted small">Noch keine Chats — starte unten einen neuen Chat oder schau, wer online ist.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($chatbar['chats'] as $c): ?>
        <li>
          <?php if (!empty($c['avatar_url'])): ?><img class="chatbar-avatar" src="<?php echo e((string) $c['avatar_url']); ?>" alt="Avatar von <?php echo e((string) $c['display_name']); ?>"><?php else: ?><span class="chatbar-avatar" aria-hidden="true"><?php echo e(memberInitials($c)); ?></span><?php endif; ?>
          <div class="chatbar-chat-main"><a href="#" data-chat-open data-chat-kind="u" data-chat-id="<?php echo (int) $c['partner_id']; ?>" data-chat-title="<?php echo e((string) $c['display_name']); ?>"><?php echo e((string) $c['display_name']); ?></a>
          <?php if ((int) $c['unread'] > 0): ?><span class="chatbar-badge"><?php echo (int) $c['unread']; ?></span><?php endif; ?>
          <span class="chatbar-chat-preview"><?php echo e(chatbarPreview((string) $c['last']['message'])); ?></span></div></li>
      <?php endforeach; ?>
      <?php foreach ($chatbar['groups'] as $g): ?>
        <li>👥 <div class="chatbar-chat-main"><a href="#" data-chat-open data-chat-kind="g" data-chat-id="<?php echo (int) $g['id']; ?>" data-chat-title="<?php echo e((string) $g['name']); ?>"><?php echo e((string) $g['name']); ?></a>
          <?php if (!empty($chatbar['unread_groups'][(int) $g['id']])): ?><span class="chatbar-badge"><?php echo (int) $chatbar['unread_groups'][(int) $g['id']]; ?></span><?php endif; ?>
          <span class="chatbar-chat-preview"><?php echo (int) $g['member_count']; ?> Mitglieder</span></div></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <p><a href="chat.php">Chat-Seite öffnen →</a></p>
</div>
<?php if (!empty($chatbar['shoutbox_enabled'])): ?>
<div class="chatbar-panel" id="chatbarChannelsPanel" hidden>
  <h3>Channels</h3>
  <div class="chatbar-channel-tabs">
    <?php foreach ($chatbar['channels'] as $ch): ?>
      <button type="button" data-channel-tab="<?php echo e($ch['key']); ?>"<?php echo $ch['key'] === 'allgemein' ? ' class="active"' : ''; ?>><?php echo e($ch['label']); ?><?php echo (int) $ch['unread'] > 0 ? ' (' . (int) $ch['unread'] . ')' : ''; ?></button>
    <?php endforeach; ?>
  </div>
  <ul id="chatbarChannelList"></ul>
  <form id="chatbarChannelForm" class="form-block">
    <input type="text" name="text" maxlength="200" placeholder="In den Kanal schreiben … (max. 200 Zeichen)" required>
    <button class="btn btn-small" type="submit">Senden</button>
  </form>
  <p class="muted small"><a href="chat.php">Zur Chat-Seite →</a></p>
</div>
<?php endif; ?>
<div class="chatbar-panel" id="chatbarOnlinePanel" hidden>
  <h3>Gerade online</h3>
  <ul id="chatbarOnlineList">
    <?php if ($chatbar['online'] === []): ?><li class="muted small">Gerade niemand online.</li>
    <?php else: foreach ($chatbar['online'] as $o): ?>
      <li>
        <?php if (!empty($o['avatar_url'])): ?><img class="chatbar-avatar" src="<?php echo e((string) $o['avatar_url']); ?>" alt="Avatar von <?php echo e((string) $o['display_name']); ?>"><?php else: ?><span class="chatbar-avatar" aria-hidden="true"><?php echo e(memberInitials($o)); ?></span><?php endif; ?>
        <div class="chatbar-chat-main"><a href="#" data-chat-open data-chat-kind="u" data-chat-id="<?php echo (int) $o['id']; ?>" data-chat-title="<?php echo e((string) $o['display_name']); ?>"><span class="online-dot"></span> <?php echo e((string) $o['display_name']); ?></a></div></li>
    <?php endforeach; endif; ?>
  </ul>
</div>
<div class="chatbar-panel" id="chatbarNewPanel" hidden>
  <h3>Neuer Chat</h3>
  <form id="chatbarNewForm" class="form-block">
    <label>Mitglied suchen (Benutzername)
      <input type="text" name="username" maxlength="20" required placeholder="z. B. codekatze">
    </label>
    <button class="btn btn-small" type="submit">Chat starten →</button>
  </form>
</div>
<div id="chatbarWindows"></div>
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
