<?php
// Gemeinsamer Fußbereich (Frontend).
// v8.1.7: Footer aufgeräumt — statt sechs Gruppen mit ~50 Links nur
// noch Marke + Socials und drei kuratierte Spalten (Community,
// Entdecken, Rechtliches, je max. 5 Links). Die Spalten-Links kommen
// weiter aus dem Menü-Manager (feste item_key-Auswahl unten): Label,
// URL, Reihenfolge-Einstellung, Sichtbarkeit und Deaktivieren im
// Menü-Manager werden respektiert, Mitglieder-Links werden für Gäste
// serverseitig gar nicht gerendert. Eigene Menü-Punkte erscheinen
// weiter in Navigation/mobilem Menü, aber nicht mehr im Footer.
// Entfernt: Suche-Formular, „Seiten"/„Mein Bereich"/„Folgen"/
// „Service"-Gruppen, Newsletter/Quiz/FAQ-Doppelungen, Statistik-Satz.
// Socials stehen einmal als Icon-Reihe bei der Marke (URLs aus den
// Einstellungen, Duplikate werden zusammengeführt).
declare(strict_types=1);
require_once __DIR__ . '/member_auth.php';
require_once __DIR__ . '/menu.php'; // Menü-Manager (Label/URL/Sichtbarkeit).
$footerLoggedIn = isMemberLoggedIn();
$footerIsPanelAdmin = isPanelAdmin();
$footerMenu = menuVisibleGrouped($footerLoggedIn, $footerIsPanelAdmin);
// Sichtbare Menü-Punkte nach item_key indizieren (Manager-Einstellungen
// wie Umbenennen, Deaktivieren, Sichtbarkeit sind hier schon drin).
$footerByKey = [];
foreach ($footerMenu as $footerGroupItems) {
    foreach ($footerGroupItems as $footerItem) {
        $footerByKey[(string) ($footerItem['item_key'] ?? '')] = $footerItem;
    }
}
// Kuratierte Footer-Spalten: [item_key, Fallback-Label, Fallback-URL,
// nur Mitglieder]. Fehlt ein Punkt im Manager, greift der Fallback —
// Mitglieder-Punkte bleiben für Gäste trotzdem versteckt.
$footerColumns = [
    t('nav.community') => [
        ['wall', 'Wall', 'wall.php', true],
        ['forum', 'Forum', 'forum.php', true],
        ['chat', 'Chat', 'chat.php', true],
        ['events', 'Events', 'events.php', false],
        ['store', 'Store', 'store.php', false],
    ],
    t('footer.discover') => [
        ['artikel', 'Artikel', 'artikel.php', false],
        ['news', 'News', 'news.php', false],
        ['streams', 'Streams', 'streams.php', false],
        ['clips', 'Clips', 'clips.php', true],
        ['projekte', 'Projekte', 'projekte.php', false],
        ['partner', 'Partner', 'partner.php', false],
    ],
];
$footerLegal = [
    [t('footer.imprint'), 'impressum.php'],
    [t('footer.privacy'), 'datenschutz.php'],
    [t('footer.contact'), 'kontakt.php'],
    [t('footer.rules'), 'regeln.php'],
    [t('footer.appeal'), 'einspruch.php'],
];
// Socials einmalig (Duplikat-URLs zusammenführen, leere auslassen).
$footerSocials = [];
foreach ([
    ['GitHub', '🐙', setting('github_url', 'https://github.com/xxspobbixx')],
    ['Twitch', '🟣', setting('twitch_url', 'https://twitch.tv/rusher2510_')],
    ['YouTube', '▶️', setting('youtube_url', 'https://m.youtube.com/channel/UCbnfWCsOZWsyabSiM5sQOsw')],
    ['Discord', '💬', setting('discord_url', 'https://discord.gg/fq32Umpqvn')],
] as [$footerSocialLabel, $footerSocialIcon, $footerSocialUrl]) {
    $footerSocialUrl = trim((string) $footerSocialUrl);
    if ($footerSocialUrl !== '' && !isset($footerSocials[$footerSocialUrl])) {
        $footerSocials[$footerSocialUrl] = [$footerSocialLabel, $footerSocialIcon];
    }
}
$footerOnline = 0;
try {
    if (function_exists('getCommunityStats')) {
        $footerStats = getCommunityStats();
        $footerOnline = (int) ($footerStats['online'] ?? 0);
    }
} catch (Throwable $ex) {
    $footerOnline = 0;
}
$footerVersion = setting('site_version', defined('SITE_VERSION') ? SITE_VERSION : '');
?>
</main>
<footer class="site-footer">
  <div class="container footer-inner">
    <div class="footer-brand">
      <span class="footer-logo">rusher<span class="accent">2510</span></span>
      <p class="muted">Gaming · Coding · Streaming<br>BUILD · PLAY · REPEAT</p>
      <?php if (activeThemeSlug() === 'weihnachten'): ?>
      <p class="xmas-footer-greeting">Merry Christmas</p>
      <p class="muted small"><?php echo e(t('footer.merry')); ?></p>
      <p class="xmas-footer-ornaments" aria-hidden="true">🔴 🟡 🟢 🔴 🟡 🟢</p>
      <?php endif; ?>
      <?php if ($footerSocials !== []): ?>
      <nav class="footer-socials" aria-label="Social Media">
        <?php foreach ($footerSocials as $footerSocialUrl => [$footerSocialLabel, $footerSocialIcon]): ?>
        <a href="<?php echo e($footerSocialUrl); ?>" target="_blank" rel="noopener" title="<?php echo e($footerSocialLabel); ?>" aria-label="<?php echo e($footerSocialLabel); ?>"><?php echo $footerSocialIcon; ?></a>
        <?php endforeach; ?>
      </nav>
      <?php endif; ?>
      <p class="muted small">🟢 <?php echo $footerOnline; ?> <?php echo e(t('footer.members_online')); ?></p>
    </div>
    <div class="footer-groups">
      <?php foreach ($footerColumns as $footerColTitle => $footerColItems): ?>
      <div class="footer-group">
        <h3><?php echo e($footerColTitle); ?></h3>
        <nav class="footer-nav">
          <?php foreach ($footerColItems as [$footerKey, $footerLabel, $footerUrl, $footerMembersOnly]): ?>
          <?php
          if ($footerMembersOnly && !$footerLoggedIn) { continue; }
          $footerItem = $footerByKey[$footerKey] ?? null;
          // Im Manager deaktiviert/versteckt: Punkt existiert in der DB,
          // ist aber nicht sichtbar -> auch im Footer weglassen. Nur
          // wenn der Punkt ganz fehlt, greift der Fallback.
          if ($footerItem === null && function_exists('menuAllItems')) {
              $footerKnown = false;
              foreach (menuAllItems() as $footerAny) {
                  if ((string) ($footerAny['item_key'] ?? '') === $footerKey) { $footerKnown = true; break; }
              }
              if ($footerKnown) { continue; }
          }
          $footerHref = $footerItem !== null ? (string) $footerItem['url'] : $footerUrl;
          $footerText = $footerItem !== null ? i18nMenuLabel($footerItem) : (isset(i18nDict()['menu.' . $footerKey]) ? t('menu.' . $footerKey) : $footerLabel);
          $footerNewTab = $footerItem !== null && !empty($footerItem['new_tab']);
          ?>
          <a href="<?php echo e($footerHref); ?>"<?php echo $footerNewTab ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo e($footerText); ?></a>
          <?php endforeach; ?>
        </nav>
      </div>
      <?php endforeach; ?>
      <div class="footer-group">
        <h3><?php echo e(t('footer.legal')); ?></h3>
        <nav class="footer-nav">
          <?php foreach ($footerLegal as [$footerLegalLabel, $footerLegalUrl]): ?>
          <a href="<?php echo e($footerLegalUrl); ?>"><?php echo e($footerLegalLabel); ?></a>
          <?php endforeach; ?>
        </nav>
      </div>
    </div>
  </div>
  <div class="container footer-bottom">
    <span>© <?php echo date('Y'); ?> rusher2510<?php echo $footerVersion !== '' ? ' · v' . e($footerVersion) : ''; ?></span>
    <?php echo i18nSwitcherHtml(); ?>
    <nav class="footer-bottom-nav">
      <?php if (!$footerLoggedIn): ?>
      <a href="login.php"><?php echo e(t('common.login')); ?></a>
      <a href="registrieren.php"><?php echo e(t('common.register')); ?></a>
      <?php endif; ?>
      <?php if ($footerIsPanelAdmin): ?><a href="admin/">Admin</a><?php endif; ?>
    </nav>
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
<script src="<?php echo e(asset('assets/js/voice-wave.js')); ?>"></script>
<script src="<?php echo e(asset('assets/js/chatbar.js')); ?>"></script>
<?php
    endif;
endif;
?>
<script src="<?php echo e(asset('assets/js/app.js')); ?>"></script>
<?php // v7.3: Plugin Countdown (JS-Ticker) + Plugin Saison-Effekte (Schnee/Konfetti). ?>
<script src="<?php echo e(asset('assets/js/countdown.js')); ?>"></script>
<?php if (function_exists('saisonEffectsHtml')): echo saisonEffectsHtml(); endif; ?>
<?php // v8.4.0: Schneefall nur im Weihnachts-Theme, im Admin abschaltbar
// (Admin -> System -> Themes), nicht im immersiven Clips-Feed.
if (activeThemeSlug() === 'weihnachten'
    && setting('christmas_snow', '1') === '1'
    && basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'clips.php'): ?>
<script src="<?php echo e(asset('assets/js/christmas.js')); ?>" defer></script>
<?php endif; ?>
</body>
</html>
