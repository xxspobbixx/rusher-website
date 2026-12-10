<?php
// Mein Profil (v3): Übersicht für eingeloggte Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.0: Streak, Haustier, Badges, Export, Regeln
require_once __DIR__ . '/includes/community.php'; // getProfileGallery() (v6.3)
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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sitzungen_abmelden') {
    csrf_check();
    $revoked = revokeOtherSessions('member', (int) $member['id']);
    $sessionMsg = $revoked . ' andere Sitzung(en) abgemeldet.';
}
$mySessions = getUserSessions('member', (int) $member['id']);
$totpEnabled = (int) ($member['totp_enabled'] ?? 0) === 1;
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Mitglieder</p>
    <h1>Willkommen, <?php echo e($member['display_name']); ?>! <?php echo groupBadgeHtml($member); ?></h1>
    <?php if ($welcome): ?><p class="alert">🎉 Dein Konto ist angelegt — willkommen in der Community! Hier siehst du deine Daten auf einen Blick.</p><?php endif; ?>
    <div class="profile-head">
      <?php if (!empty($member['avatar_url'])): ?>
        <img class="avatar avatar-xl" src="<?php echo e($member['avatar_url']); ?>" alt="Dein Avatar">
      <?php else: ?>
        <span class="avatar avatar-xl" aria-hidden="true"><?php echo e(memberInitials($member)); ?></span>
      <?php endif; ?>
      <div>
        <p><strong><?php echo e($member['display_name']); ?></strong> <?php echo groupBadgeHtml($member); ?> · @<?php echo e($member['username']); ?></p>
        <p><span class="role-badge role-<?php echo e($member['role']); ?>"><?php echo e(memberRoleLabel((string) $member['role'])); ?></span>
        <span class="muted small"><?php echo e(profileVisibilityLabel($member)); ?></span></p>
      </div>
    </div>
    <ul class="facts">
      <li><span>E-Mail</span><strong><?php echo e($member['email']); ?></strong></li>
      <li><span>Dabei seit</span><strong><?php echo e(formatDate($member['created_at'])); ?></strong></li>
      <li><span>Zuletzt eingeloggt</span><strong><?php echo e(memberLastSeen($member['last_activity'], $member['last_login'])); ?></strong></li>
      <li><span>Gästebuch-Einträge</span><strong><?php echo $guestbookCount; ?></strong></li>
      <li><span>Profilbesucher</span><strong><?php echo (int) $member['profile_views']; ?></strong></li>
      <li><span>Gemerkte Inhalte</span><strong><?php echo count($favorites); ?></strong></li>
    </ul>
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
        <li><strong>Gamification:</strong> <a href="shop.php">Punkte-Shop</a> · <a href="pets.php">Haustiere</a> · <a href="rad.php">Glücksrad</a> · <a href="games.php">Mini-Spiele</a> · <a href="badges.php">Badges</a> · <a href="umfragen.php">Umfragen</a> · <a href="wettbewerbe.php">Wettbewerbe</a></li>
        <li><strong>Deine Daten:</strong> <a href="daten-export.php">Als JSON exportieren</a> (ohne Passwort-Hashes/TOTP) · <a href="regeln.php">Regeln (Version <?php echo v70RulesVersion(); ?>)</a><?php echo v70MemberNeedsRules($member) ? ' — <strong>bitte bestätigen!</strong>' : ' — bestätigt ✓'; ?></li>
      </ul>
      <p><a href="profil-bearbeiten.php">Sichtbarkeit &amp; Unsichtbar-Modus ändern →</a> · <a href="freunde.php">Freunde verwalten →</a></p>
    <?php $refLink = referralLink($member); if ($refLink !== ''): ?>
    <h2>Empfehlungsprogramm</h2>
    <p>Dein Referral-Link: <code><?php echo e($refLink); ?></code><br><span class="muted small">Wer sich über deinen Link anmeldet, bringt dir +25 Punkte.</span></p>
    <?php endif; ?>
    </div>
    <?php if (!empty($_SESSION['r2510_daily_bonus'])): $db = $_SESSION['r2510_daily_bonus']; unset($_SESSION['r2510_daily_bonus']); ?><p class="alert">☀️ Tagesbonus: +<?php echo (int) $db['bonus']; ?> Punkte — Login-Streak: <?php echo (int) $db['streak']; ?> Tage<?php echo !empty($db['frozen']) ? ' (ein Streak-Freezer hat deinen Streak gerettet ❄️)' : ''; ?>!</p><?php endif; ?>
    <p><a class="btn" href="profil-bearbeiten.php">Profil bearbeiten</a>
    <a class="btn btn-ghost" href="profil.php?user=<?php echo urlencode((string) $member['username']); ?>">Öffentliches Profil ansehen</a>
    <a class="btn btn-ghost" href="wall.php">Zur Wall</a>
    <a class="btn btn-ghost" href="feedback.php">Feedback-Board</a>
    <a class="btn btn-ghost" href="clips.php">Clips-Feed</a>
    <a class="btn btn-ghost" href="gaestebuch.php">Zum Gästebuch</a></p>

    <h2>Meine Galerie</h2>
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
        <p>2FA ist <strong>aktiviert</strong> für dein Konto (noch <?php echo backupCodesRemaining('members', (int) $member['id']); ?> Backup-Codes übrig). <a href="zwei-faktor.php">Verwalten →</a></p>
      <?php else: ?>
        <p>2FA ist <strong>nicht aktiviert</strong>. Mit 2FA brauchst du beim Login zusätzlich einen 6-stelligen Code aus deiner Authenticator-App. <a href="zwei-faktor.php">Jetzt einrichten →</a></p>
      <?php endif; ?>
    </div>
    <h2 id="sitzungen">Meine Sitzungen</h2>
    <?php if ($sessionMsg !== ''): ?><p class="alert"><?php echo e($sessionMsg); ?></p><?php endif; ?>
    <?php if ($mySessions === []): ?>
      <p class="muted">Keine Sitzungen gefunden.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($mySessions as $s): ?>
        <li><strong><?php echo e((string) ($s['ip'] ?? '')); ?></strong> · <span class="muted small"><?php echo e(mb_substr((string) ($s['user_agent'] ?? ''), 0, 60)); ?></span><br>
        <span class="muted small">Angemeldet: <?php echo e((string) ($s['created_at'] ?? '')); ?> · Zuletzt aktiv: <?php echo e((string) ($s['last_activity'] ?? '')); ?></span>
        <?php if ((int) $s['id'] === (int) ($_SESSION['session_record_member'] ?? 0)): ?> <span class="role-badge">Diese Sitzung</span><?php endif; ?></li>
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
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
