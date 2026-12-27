<?php
// Mein Profil (v3): Übersicht für eingeloggte Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.0: Streak, Haustier, Badges, Export, Regeln
require_once __DIR__ . '/includes/community.php'; // getProfileGallery() (v6.3)
require_once __DIR__ . '/includes/profile_v8.php'; // v8.0: Discord-Style-Profil
$pageCss = ['assets/css/profile.css', 'assets/css/badges.css', 'assets/css/profile-shop.css']; // v8.7.0
requireMemberLogin();
$member = currentMember();
if ($member === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Mein Profil';
$active = 'members';
$favorites = getMemberFavorites((int) $member['id']);
$guestbookCount = countGuestbookByMember((int) $member['id']);
$welcome = isset($_GET['welcome']);
// v6.4: Sitzungen — „Alle anderen abmelden" + Liste.
$sessionMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action']??'',['sitzungen_abmelden','sitzung_abmelden'],true)) {
    csrf_check();
    if(($_POST['action']??'')==='sitzung_abmelden'){$sessionMsg=revokeSessionRecord('member',(int)$member['id'],(int)($_POST['session_id']??0))?'Gerät abgemeldet.':'Diese Sitzung kann hier nicht abgemeldet werden.';}
    else{$revoked = revokeOtherSessions('member', (int) $member['id']);$sessionMsg = $revoked . ' andere Sitzung(en) abgemeldet.';}
}
$mySessions = getUserSessions('member', (int) $member['id']);
$totpEnabled = (int) ($member['totp_enabled'] ?? 0) === 1;
// v7.2: Sitzungen lesbar — rohen User-Agent zu „Browser · OS" kürzen
// (statt 60-Zeichen-Rohstring über mehrere Zeilen).
function shortUserAgent72(string $ua): string
{
    $os = 'Unbekanntes Gerät';
    if (stripos($ua, 'Android') !== false) { $os = 'Android'; }
    elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) { $os = 'iOS'; }
    elseif (stripos($ua, 'Windows') !== false) { $os = 'Windows'; }
    elseif (stripos($ua, 'Mac OS') !== false) { $os = 'macOS'; }
    elseif (stripos($ua, 'Linux') !== false) { $os = 'Linux'; }
    $browser = 'Browser';
    if (stripos($ua, 'Edg/') !== false || stripos($ua, 'Edge/') !== false) { $browser = 'Edge'; }
    elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) { $browser = 'Opera'; }
    elseif (stripos($ua, 'Firefox/') !== false) { $browser = 'Firefox'; }
    elseif (stripos($ua, 'Chrome/') !== false) { $browser = 'Chrome'; }
    elseif (stripos($ua, 'Safari/') !== false) { $browser = 'Safari'; }
    return $os . ' · ' . $browser;
}
// v8.0: Discord-Style-Daten für die eigene Vorschau.
$profileExtras = profileV8GetExtras((int) $member['id'], (string) ($member['frame_style'] ?? 'none'));
$profileStats = profileV8Stats((int) $member['id']);
$myBadgesAll = function_exists('v70MyBadges') ? v70MyBadges((int) $member['id']) : [];
[$pinnedBadges, $restBadges] = profileV8SortBadges($myBadgesAll, $profileExtras);
$showcaseIds = array_map('intval', profileV8ParseList((string) ($profileExtras['pinned_badges'] ?? '')));
$showcaseLimit = function_exists('badgeShowcaseLimit') ? badgeShowcaseLimit((int) $member['id']) : 5;
$shopDisplay870 = v70ShopDisplay((int) $member['id']);
$favoriteGames = profileV8FavoriteGames($profileExtras, $member);
$memberPoints = (int) ($member['points'] ?? 0);
$memberLvl = memberLevel($memberPoints);
include __DIR__ . '/includes/header.php';
?>
<section class="section profile-page">
  <div class="container narrow profile-container">
    <p class="eyebrow">Mitglieder</p>
    <div class="profile-hero <?php echo e(trim(($shopDisplay870['profile_bg'] !== '' ? 'profile-bg-' . $shopDisplay870['profile_bg'] . ' ' : '') . ($shopDisplay870['profile_theme'] !== '' ? 'profile-theme-' . $shopDisplay870['profile_theme'] . ' ' : '') . ($shopDisplay870['profile_effect'] !== '' ? 'profile-effect-' . $shopDisplay870['profile_effect'] : '') . (($shopDisplay870['profile_overlay'] ?? '') !== '' ? ' profile-overlay-' . $shopDisplay870['profile_overlay'] : ''))); ?>">
      <?php $shopBgMe = v70ShopDisplay((int) $member['id']); ?>
      <?php if (!empty($profileExtras['banner_url'])): ?>
        <div class="profile-hero-cover"><img src="<?php echo e($profileExtras['banner_url']); ?>" alt="Dein Profil-Banner"></div>
      <?php elseif (!empty($member['cover_image'] ?? '')): ?>
        <div class="profile-hero-cover"><img src="<?php echo e($member['cover_image']); ?>" alt="Dein Cover-Bild"></div>
      <?php elseif (($profileExtras['banner_preset'] ?? 'verlauf') !== 'verlauf'): ?>
        <div class="profile-hero-cover profile-banner-<?php echo e($profileExtras['banner_preset']); ?>" aria-hidden="true"></div>
      <?php elseif (!empty($shopBgMe['background'])): ?>
        <div class="profile-hero-cover" style="background: <?php echo e($shopBgMe['background']); ?>"></div>
      <?php elseif (!empty($member['cover_color'] ?? '')): ?>
        <div class="profile-hero-cover" style="background: <?php echo e($member['cover_color']); ?>"></div>
      <?php else: ?>
        <div class="profile-hero-cover profile-banner-verlauf" aria-hidden="true"></div>
      <?php endif; ?>
      <div class="profile-hero-body">
        <div class="profile-hero-avatar <?php echo e(profileV8FrameClass($profileExtras)); ?><?php echo $shopDisplay870['anim_frame'] !== '' ? ' anim-frame-' . e($shopDisplay870['anim_frame']) : ''; ?>">
          <?php if (!empty($member['avatar_url'])): ?>
            <img class="avatar avatar-xl" src="<?php echo e($member['avatar_url']); ?>" alt="Dein Avatar">
          <?php else: ?>
            <span class="avatar avatar-xl" aria-hidden="true"><?php echo e(memberInitials($member)); ?></span>
          <?php endif; ?>
          <?php echo avatarDecorationHtml((int) $member['id']); ?>
        </div>
        <div class="profile-hero-info">
          <h1 class="profile-hero-name">Willkommen, <?php echo v70StyledName($member); ?>!<?php echo badgeRowHtml($myBadgesAll, $showcaseIds, 8, $showcaseLimit); ?></h1>
          <?php if (!empty($member['profile_title'] ?? '')): ?><p class="profile-hero-status">💬 <?php echo e($member['profile_title']); ?></p><?php endif; ?>
          <p class="profile-hero-meta">@<?php echo e($member['username']); ?> · <?php echo e(profileVisibilityLabel($member)); ?></p>
          <div class="profile-hero-badges"><?php echo groupBadgeHtml($member); ?> <?php echo levelBadgeHtml($memberPoints); ?></div>
          <?php $streamPill = profileV8StreamPillHtml($member, $profileExtras); if ($streamPill !== ''): ?><p><?php echo $streamPill; ?></p><?php endif; ?>
          <div class="profile-hero-actions profile-hero-actions--stack">
            <a class="btn" href="profil-bearbeiten.php">✏️ Profil bearbeiten</a>
            <a class="btn btn-ghost" href="profil-bearbeiten.php">✏️ Einstellungen</a>
            <button class="btn btn-ghost btn-icon" type="button" title="Profil-Link kopieren" onclick="navigator.clipboard && navigator.clipboard.writeText(location.origin + '/profil.php?user=<?php echo urlencode((string) $member['username']); ?>'); this.textContent = '✓';">🔗</button>
          </div>
        </div>
      </div>
      <div class="profile-stats" aria-label="Meine Profil-Statistik">
        <div class="profile-stat"><strong><?php echo $memberPoints; ?></strong><span>Punkte</span></div>
        <div class="profile-stat"><strong>Level <?php echo $memberLvl; ?></strong><span><?php echo e(levelName($memberLvl)); ?></span></div>
        <div class="profile-stat"><strong><?php echo (int) $profileStats['wall_posts']; ?></strong><span>Wall-Beiträge</span></div>
        <div class="profile-stat"><strong><?php echo (int) $profileStats['friends']; ?></strong><span>Freunde</span></div>
        <div class="profile-stat"><strong><?php echo e(formatDate($member['created_at'])); ?></strong><span>Dabei seit</span></div>
      </div>
    </div>
    <nav class="profile-tabs" data-profile-tabs role="tablist" aria-label="Profil-Bereiche">
      <button type="button" data-tab="uebersicht" role="tab">Übersicht</button>
      <button type="button" data-tab="wall" role="tab">Wall</button>
      <button type="button" data-tab="galerie" role="tab">Galerie</button>
      <button type="button" data-tab="badges" role="tab">Badges</button>
      <button type="button" data-tab="aktivitaeten" role="tab">Aktivitäten</button>
    </nav>
    <?php if ($pinnedBadges !== [] || $favoriteGames !== []): ?>
    <div class="profile-card">
      <h2>🎨 Mein Discord-Profil</h2>
      <?php if ($pinnedBadges !== []): ?>
      <div class="profile-badge-grid">
        <?php foreach ($pinnedBadges as $b): ?>
        <div class="profile-badge-card is-pinned"><span class="profile-badge-icon" aria-hidden="true"><?php echo e((string) $b['icon']); ?></span><span><strong><?php echo e((string) $b['name']); ?></strong><small>📌 Angepinnt</small></span></div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($favoriteGames !== []): ?><p class="profile-chips" style="margin-top:12px"><?php foreach ($favoriteGames as $game): ?><span class="profile-chip">🎮 <?php echo e($game); ?></span><?php endforeach; ?></p><?php endif; ?>
      <p class="muted small">Banner, Rahmen, angepinnte Badges, Lieblingsspiele und Stream-Status: <a href="profil-bearbeiten.php#discord-profil">Profil gestalten →</a></p>
    </div>
    <?php else: ?>
    <p class="muted">🎨 Neu: <a href="profil-bearbeiten.php#discord-profil">Discord-Style-Profil gestalten</a> — Banner, Avatar-Rahmen, angepinnte Badges, Lieblingsspiele und Stream-Status.</p>
    <?php endif; ?>
    <?php // v7.6: Willkommens-Ablauf (neue Konten < 30 Tage). ?>
    <?php echo welcomeCardHtml($member, 'mein-profil.php'); ?>
    <?php if (!empty($member['bio'])): ?>
    <div class="card details-card">
      <h2>Über mich</h2>
      <p><?php echo nl2br(e($member['bio'])); ?></p>
    </div>
    <?php endif; ?>
    <div class="card details-card">
      <h2>Details</h2>
      <ul class="details-list">
        <li><span class="details-label">E-Mail</span><span class="details-value"><?php echo e($member['email']); ?></span></li>
        <li><span class="details-label">Dabei seit</span><span class="details-value"><?php echo e(formatDate($member['created_at'])); ?></span></li>
        <li><span class="details-label">Zuletzt eingeloggt</span><span class="details-value"><?php echo e(memberLastSeen($member['last_activity'], $member['last_login'])); ?></span></li>
        <li><span class="details-label">Gästebuch-Einträge</span><span class="details-value"><?php echo $guestbookCount; ?></span></li>
        <li><span class="details-label">Profilbesucher</span><span class="details-value"><?php echo (int) $member['profile_views']; ?></span></li>
        <li><span class="details-label">Gemerkte Inhalte</span><span class="details-value"><?php echo count($favorites); ?></span></li>
      </ul>
    </div>
    <div class="card privacy-box">
      <h2>Was ist von mir sichtbar?</h2>
      <ul>
        <li><strong>Öffentlich (ohne Login):</strong> nichts von deinem Profil — keine Namen, keine E-Mails, keine Profile. Gäste sehen nur Zahlen (z. B. Mitglieder gesamt).</li>
        <li><strong>Nur für eingeloggte Mitglieder:</strong> <?php echo $member['profile_visibility'] === 'friends' ? 'dein Profil nur für deine Freunde' : ($member['profile_visibility'] === 'private' ? 'dein Profil für niemanden außer dir' : 'dein Profil (Name, Bio, Links, Lieblingsspiel)'); ?>. Deine E-Mail sieht <strong>niemand</strong> außer dir und dem Admin.</li>
        <li><strong>„Zuletzt online" / Online-Status:</strong> <?php echo (bool) ($member['invisible_mode'] ?? 0) ? 'aus — du bist unsichtbar (kein Online-Zähler, keine „Zuletzt online"-Zeit).' : 'an — eingeloggte Mitglieder sehen, ob du online bist.'; ?></li>
        <li><strong>Profilbesucher:</strong> nur du siehst deinen Zähler (<?php echo (int) $member['profile_views']; ?>) und die Besucherliste — andere Mitglieder sehen sie nicht. Unsichtbare Mitglieder werden gar nicht erfasst.</li>
        <li><strong>Wall, Feedback, AMA, Clips:</strong> nur für eingeloggte Mitglieder sichtbar — Gäste sehen weder Namen noch Inhalte.</li>
        <li><strong>Punkte:</strong> <?php echo (int) ($member['points'] ?? 0); ?> Punkte (Registrierung +10, Gästebuch-Eintrag +5, Wall-Beitrag +5, Kommentar +2, Like erhalten +1, Feedback +2, AMA-Antwort +2, Quiz: +2 je richtiger Antwort, Shoutbox +1, Login +5/Tag). Die Top-Liste sehen nur Mitglieder.</li>
        <li><strong>Login-Streak:</strong> <?php echo (int) ($member['login_streak'] ?? 0); ?> Tage in Folge · Streak-Freezer: <?php echo (int) ($member['streak_freezer'] ?? 0); ?> · Tagesbonus +5 Punkte (jede 7. Streak-Woche +20 extra).</li>
        <li><strong>Gamification:</strong> <a href="shop.php">Punkte-Shop</a> · <a href="pets.php">Haustiere</a> · <a href="rad.php">Glücksrad</a> · <a href="games.php">Mini-Spiele</a> · <a href="badges.php">Badges</a> · <a href="inventar.php">Inventar</a> · <a href="umfragen.php">Umfragen</a> · <a href="wettbewerbe.php">Wettbewerbe</a></li>
        <li><strong>Deine Daten:</strong> <a href="daten-export.php">Als JSON exportieren</a> (ohne Passwort-Hashes/TOTP) · <a href="regeln.php">Regeln (Version <?php echo v70RulesVersion(); ?>)</a><?php echo v70MemberNeedsRules($member) ? ' — <strong>bitte bestätigen!</strong>' : ' — bestätigt ✓'; ?></li>
      </ul>
      <p><a href="profil-bearbeiten.php">Sichtbarkeit &amp; Unsichtbar-Modus ändern →</a> · <a href="freunde.php">Freunde verwalten →</a><?php if (isPluginActive('benachrichtigungs-einstellungen')): ?> · <a href="notifications.php">🔔 Benachrichtigungen ein/aus →</a><?php endif; ?></p>
    <?php $refLink = referralLink($member); if ($refLink !== ''): ?>
    <h2>Empfehlungsprogramm</h2>
    <p>Dein Referral-Link: <code><?php echo e($refLink); ?></code><br><span class="muted small">Wer sich über deinen Link anmeldet, bringt dir +25 Punkte.</span></p>
    <?php endif; ?>
    </div>
    <?php if (!empty($_SESSION['r2510_daily_bonus'])): $db = $_SESSION['r2510_daily_bonus']; unset($_SESSION['r2510_daily_bonus']); ?><p class="alert">☀️ Tagesbonus: +<?php echo (int) $db['bonus']; ?> Punkte — Login-Streak: <?php echo (int) $db['streak']; ?> Tage<?php echo !empty($db['frozen']) ? ' (ein Streak-Freezer hat deinen Streak gerettet ❄️)' : ''; ?>!</p><?php endif; ?>
    <p><a class="btn btn-ghost" href="profil.php?user=<?php echo urlencode((string) $member['username']); ?>">Öffentliches Profil ansehen</a>
    <a class="btn btn-ghost" href="wall.php">Zur Wall</a>
    <a class="btn btn-ghost" href="feedback.php">Feedback-Board</a>
    <a class="btn btn-ghost" href="clips.php">Clips-Feed</a>
    <a class="btn btn-ghost" href="gaestebuch.php">Zum Gästebuch</a></p>

    <h2>📸 Meine Galerie</h2>
    <p><a class="btn" href="galerie.php">Alben & Fotos verwalten →</a></p>
    <h3>Wall-Fotos</h3>
    <?php $myGallery = getProfileGallery((int) $member['id'], 30, (int) $member['id']); ?>
    <?php if ($myGallery === []): ?>
      <p class="muted">Noch keine Fotos geteilt. Teile ein Foto auf der Wall, dann erscheint es hier.</p>
    <?php else: ?>
      <div class="gallery-grid">
        <?php foreach ($myGallery as $g): ?>
        <figure class="gallery-item">
          <a class="wall-lightbox-link" href="<?php echo e($g['gallery_src']); ?>"><img src="<?php echo e($g['gallery_src']); ?>" alt="Mein Foto" loading="lazy"></a>
          <figcaption><span class="muted small"><?php echo e(formatDate($g['created_at'])); ?></span> · <a href="wall.php?id=<?php echo (int) $g['id']; ?>">Zum Beitrag</a></figcaption>
        </figure>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <h2>Sicherheit</h2>
    <div class="card">
      <h3>Zwei-Faktor-Authentifizierung (2FA)</h3>
      <?php if ($totpEnabled): ?>
        <p>Authenticator-2FA ist <strong>aktiviert</strong> für dein Konto (noch <?php echo backupCodesRemaining('members', (int) $member['id']); ?> Backup-Codes übrig). <a href="zwei-faktor.php">Verwalten →</a></p>
      <?php else: ?>
        <p>Authenticator-2FA ist <strong>nicht aktiviert</strong>. Alternativ oder zusätzlich geht E-Mail-2FA: <strong><?=!empty($member['email_2fa_enabled'])?'aktiviert':'nicht aktiviert'?></strong>. <a href="zwei-faktor.php">Jetzt einrichten →</a></p>
      <?php endif; ?>
    </div>
    <h2 id="sitzungen">Meine Sitzungen</h2>
    <?php if ($sessionMsg !== ''): ?><p class="alert"><?php echo e($sessionMsg); ?></p><?php endif; ?>
    <?php if ($mySessions === []): ?>
      <p class="muted">Keine Sitzungen gefunden.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($mySessions as $s): ?>
        <li><strong><?php echo e(shortUserAgent72((string) ($s['user_agent'] ?? ''))); ?></strong><?php if ((int) $s['id'] === (int) ($_SESSION['session_record_member'] ?? 0)): ?> <span class="role-badge">Diese Sitzung</span><?php endif; ?><br>
        <span class="muted small">IP <?php echo e((string) ($s['ip'] ?? '')); ?> · Angemeldet: <?php echo e((string) ($s['created_at'] ?? '')); ?> · Zuletzt aktiv: <?php echo e((string) ($s['last_activity'] ?? '')); ?></span><?php if((int)$s['id']!==(int)($_SESSION['session_record_member']??0)):?><form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="sitzung_abmelden"><input type="hidden" name="session_id" value="<?=(int)$s['id']?>"><button class="btn btn-small btn-ghost">Dieses Gerät abmelden</button></form><?php endif;?></li>
        <?php endforeach; ?>
      </ul>
      <form method="post" action="mein-profil.php">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="sitzungen_abmelden">
        <button class="btn btn-ghost" type="submit">Alle anderen Sitzungen abmelden</button>
      </form>
    <?php endif; ?>

    <h2 id="merkliste">Meine Merkliste</h2>
    <?php if ($favorites === []): ?>
      <p class="muted">Noch nichts gemerkt. Auf Artikel- und Projektseiten findest du den ♥-Button.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($favorites as $f): ?>
          <li>
            <span class="muted small"><?php echo e($f['type']); ?> · gemerkt am <?php echo e(formatDate($f['since'])); ?></span>
            <strong><a href="<?php echo e($f['url']); ?>"><?php echo e($f['title']); ?></a></strong>
            <form method="post" action="favoriten-toggle.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="item_type" value="<?php echo e($f['item_type']); ?>">
              <input type="hidden" name="item_id" value="<?php echo (int) $f['item_id']; ?>">
              <input type="hidden" name="return" value="mein-profil.php">
              <button type="submit" class="link-danger">Entfernen</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php require_once __DIR__ . '/includes/v90.php'; $v90acts = v90ProfileActivity((int) $member['id']); ?>
    <div class="profile-card">
      <h2>🕘 Aktivitäten</h2>
      <?php if ($v90acts === []): ?><p class="muted">Noch keine Aktivitäten.</p><?php else: ?>
      <ul class="news-list">
      <?php foreach ($v90acts as $act): ?><li><span class="muted small"><?php echo e($act['kind']); ?> · <?php echo e(formatDate($act['at'])); ?></span><br><?php echo e($act['text']); ?></li><?php endforeach; ?>
      </ul><?php endif; ?>
      <p class="muted small"><a href="wall.php?user=<?php echo urlencode((string) $member['username']); ?>">Meine Wall</a> · <a href="galerie.php">Meine Galerie</a> · <a href="badges.php">Meine Badges</a></p>
    </div>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/profile-tabs.js')); ?>"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
