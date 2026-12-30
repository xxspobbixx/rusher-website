<?php
// v4: Profilseite — NUR EINGELOGGT (members_public = 0, Standard).
// Gäste bekommen KEIN 404 und KEINE Auskunft, ob das Profil existiert:
// immer die freundliche Login-Seite (Weiterleitung auf login.php).
// E-Mail wird NIE angezeigt. "Zuletzt online" nur für eingeloggte Mitglieder.
// Profilbesucher-Zähler nur für Inhaber (und Admin im Panel) sichtbar.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/profile_settings.php';
require_once __DIR__ . '/includes/link_security.php';
require_once __DIR__ . '/includes/pets.php'; // v10.3.9 Tamagotchi (inkl. Gamification) // v7.0: Shop-Style, Haustier, Streak, Badges
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/profile_v8.php'; // v8.0: Discord-Style-Profil
require_once __DIR__ . '/includes/shop.php'; // v10.3.7 Wunschliste
require_once __DIR__ . '/includes/v11.php'; // v11.0.0 Profil-Gästebuch
$pageCss = ['assets/css/profile.css', 'assets/css/badges.css', 'assets/css/profile-shop.css', 'assets/css/wishlist.css', 'assets/css/pets.css']; // v8.7.0/v10.3.7
$username = trim((string) ($_GET['user'] ?? ''));
$viewer = currentMember();
// Gäste: immer Login-Hinweis — keine Unterscheidung existiert / existiert nicht.
if ($viewer === null && !isAreaPublic('members_public')) {
    requireMemberLogin('Bitte einloggen, um Profile zu sehen.');
}
$member = $username !== '' ? getMemberForProfile($username) : null;
// v6.3: Berechtigung — Gruppe muss members_profiles_view dürfen.
if ($viewer !== null && $member !== null && !memberCan($viewer, 'members_profiles_view')) {
    http_response_code(403);
    $pageTitle = 'Profil';
    $active = 'members';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><h1>Profil</h1><p class="alert alert-error">' . e(memberCanError($viewer, 'members_profiles_view')) . '</p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$ownHidden = false;
if ($member !== null && $viewer !== null && (int) $viewer['id'] === (int) $member['id'] && (int) $member['is_public'] === 0) {
    $ownHidden = true;
}
if ($member === null || !canViewMemberProfile($viewer, $member)) {
    // v6.3: Gesperrtes Profil bekommt eine eigene Meldung (nur für
    // eingeloggte Betrachter — Gäste landen oben schon beim Login).
    $bannedTarget = $username !== '' ? getMemberByUsername($username, false) : null;
    if ($bannedTarget !== null && $bannedTarget['status'] === 'banned') {
        http_response_code(403);
        $pageTitle = 'Profil gesperrt';
        $active = 'members';
        include __DIR__ . '/includes/header.php';
        echo '<section class="section"><div class="container narrow"><h1>Dieses Profil ist gesperrt.</h1><p class="muted">Das Mitglied wurde von einem Admin gesperrt.</p><p><a href="mitglieder.php">← Zur Mitgliederliste</a></p></div></section>';
        include __DIR__ . '/includes/footer.php';
        exit;
    }
    // Gleiche Seite für "existiert nicht" und "versteckt / nur Freunde /
    // blockiert" — verrät nichts über das Profil.
    http_response_code(404);
    $pageTitle = 'Profil nicht gefunden';
    $active = 'members';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><h1>Profil nicht gefunden.</h1><p class="muted">Dieses Mitglied existiert nicht, ist gesperrt oder hat sein Profil nur für sich bzw. nur für Freunde sichtbar gemacht.</p><p><a href="mitglieder.php">← Zur Mitgliederliste</a></p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$friendStatus = $viewer !== null ? getFriendStatus((int) $viewer['id'], (int) $member['id']) : 'none';
$isOwner = $viewer !== null && (int) $viewer['id'] === (int) $member['id'];
if (!$isOwner) {
    $pdo = getPDO();
    $pdo->prepare('UPDATE {members} SET profile_views = profile_views + 1 WHERE id = :id')->execute([':id' => (int) $member['id']]);
    $member['profile_views'] = (int) $member['profile_views'] + 1;
    // v5: Besucher erfassen (nur eingeloggte, nicht-unsichtbare Mitglieder).
    recordProfileVisit((int) $member['id'], $viewer);
}
$guestbookCount = countGuestbookByMember((int) $member['id']);
// v5: Profil-Wall (neueste Beiträge des Mitglieds), AMA-Fragen, Besucherliste.
$profileWall = [];
$profileQuestions = [];
$profileVisitors = [];
$amaMsg = '';
$amaError = '';
try {
    $profileWall = $viewer !== null ? getWallPosts((int) $viewer['id'], ['member_id' => (int) $member['id'], 'limit' => 5]) : [];
    $profileQuestions = getProfileQuestions((int) $member['id'], $isOwner || isCommunityModerator());
    if ($isOwner) {
        $profileVisitors = getProfileVisitors((int) $member['id'], 10);
    }
} catch (Throwable $ex) {
    $profileWall = [];
    $profileQuestions = [];
    $profileVisitors = [];
}
// v5: AMA — Frage stellen / beantworten / verstecken (nur eingeloggte Mitglieder).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $viewer !== null) {
    csrf_check();
    $amaAction = (string) ($_POST['ama_action'] ?? '');
    if ($amaAction === 'gaestebuch' && v11Enabled('guestbook')) {
        $gbRes = v11GuestbookAdd((int) $viewer['id'], (int) $member['id'], (string) ($_POST['gaestebuch_text'] ?? ''));
        if ($gbRes['ok']) { $amaMsg = $gbRes['msg']; } else { $amaError = $gbRes['error']; }
    } elseif ($amaAction === 'gaestebuch_loeschen' && v11Enabled('guestbook')) {
        $gbRes = v11GuestbookDelete($viewer, (int) ($_POST['eintrag_id'] ?? 0));
        if ($gbRes['ok']) { $amaMsg = $gbRes['msg']; } else { $amaError = $gbRes['error']; }
    }
    if ($amaAction === 'fragen' && !$isOwner) {
        $q = trim((string) ($_POST['frage'] ?? ''));
        // v6.3: Berechtigung — Gruppe muss profile_questions_ask dürfen.
        if (!memberCan($viewer, 'profile_questions_ask')) {
            $amaError = memberCanError($viewer, 'profile_questions_ask');
        } elseif ($q === '' || mb_strlen($q) > 500) {
            $amaError = 'Bitte eine Frage eingeben (max. 500 Zeichen).';
        } else {
            getPDO()->prepare('INSERT INTO {profile_questions} (profile_member_id, asker_member_id, question) VALUES (:p, :a, :q)')
                ->execute([':p' => (int) $member['id'], ':a' => (int) $viewer['id'], ':q' => $q]);
            $amaMsg = 'Frage gestellt!';
            $profileQuestions = getProfileQuestions((int) $member['id'], $isOwner || isCommunityModerator());
        }
    } elseif ($amaAction === 'antworten' && $isOwner) {
        $qid = (int) ($_POST['frage_id'] ?? 0);
        $answer = trim((string) ($_POST['antwort'] ?? ''));
        // v6.3: Berechtigung — Gruppe muss profile_questions_answer dürfen.
        if (!memberCan($viewer, 'profile_questions_answer')) {
            $amaError = memberCanError($viewer, 'profile_questions_answer');
        } elseif ($answer === '' || mb_strlen($answer) > 2000) {
            $amaError = 'Bitte eine Antwort eingeben (max. 2000 Zeichen).';
        } else {
            getPDO()->prepare("UPDATE {profile_questions} SET answer = :a, status = 'answered', answered_at = NOW() WHERE id = :id AND profile_member_id = :p")
                ->execute([':a' => $answer, ':id' => $qid, ':p' => (int) $member['id']]);
            awardPoints((int) $member['id'], 'ama', 2, 'ama-' . $qid);
            $amaMsg = 'Antwort gespeichert! (+2 Punkte)';
            // v6.3: Benachrichtigung an den Fragesteller.
            $asker = getPDO()->prepare('SELECT asker_member_id FROM {profile_questions} WHERE id = :id LIMIT 1');
            $asker->execute([':id' => $qid]);
            $aRow = $asker->fetch();
            if ($aRow !== false) {
                notifyMember((int) $aRow['asker_member_id'], 'profile_answer', (int) $member['id'], $qid, $member['display_name'] . ' hat deine Profil-Frage beantwortet.', 'profil.php?user=' . urlencode((string) $member['username']));
            }
            $profileQuestions = getProfileQuestions((int) $member['id'], true);
        }
    } elseif ($amaAction === 'verstecken' && ($isOwner || isCommunityModerator())) {
        $qid = (int) ($_POST['frage_id'] ?? 0);
        getPDO()->prepare("UPDATE {profile_questions} SET status = 'hidden' WHERE id = :id AND profile_member_id = :p")
            ->execute([':id' => $qid, ':p' => (int) $member['id']]);
        $amaMsg = 'Frage versteckt.';
        $profileQuestions = getProfileQuestions((int) $member['id'], true);
    }
}
$pageTitle = $member['display_name'] . ' (@' . $member['username'] . ')';
$active = 'members';
$profileSettings101=profileSettingsGet((int)$member['id']);$profileDetails101=profileDetailsGet((int)$member['id']);$canFields101=privacyAllows($viewer,$member,'privacy_fields');$sections101=profileSections($profileSettings101);
$links = [
    'Twitch' => $member['twitch_url'],
    'YouTube' => $member['youtube_url'],
    'Discord' => $member['discord_url'],
    'GitHub' => $member['github_url'], 'Kick'=>$profileDetails101['kick_url'], 'Website'=>$profileDetails101['website_url'],
]; if(!$canFields101)$links=[];
// v8.0: Discord-Style-Daten (Extras, Statistik, Badges, Spiele).
$profileExtras = profileV8GetExtras((int) $member['id'], (string) ($member['frame_style'] ?? 'none'));
$profileStats = profileV8Stats((int) $member['id']);
$memberBadgesAll = function_exists('v70MyBadges') ? v70MyBadges((int) $member['id']) : [];
[$pinnedBadges, $restBadges] = profileV8SortBadges($memberBadgesAll, $profileExtras);
// v8.7.0: Showcase-IDs + Limit (5 + Shop-Slots), Shop-Profil-Items.
$showcaseIds = array_map('intval', profileV8ParseList((string) ($profileExtras['pinned_badges'] ?? '')));
$showcaseLimit = function_exists('badgeShowcaseLimit') ? badgeShowcaseLimit((int) $member['id']) : 5;
$shopDisplay870 = v70ShopDisplay((int) $member['id']);
$profileShopClasses = trim(implode(' ', array_filter([
    $shopDisplay870['profile_bg'] !== '' ? 'profile-bg-' . $shopDisplay870['profile_bg'] : '',
    $shopDisplay870['profile_theme'] !== '' ? 'profile-theme-' . $shopDisplay870['profile_theme'] : '',
    $shopDisplay870['profile_effect'] !== '' ? 'profile-effect-' . $shopDisplay870['profile_effect'] : '',
    ($shopDisplay870['profile_overlay'] ?? '') !== '' ? 'profile-overlay-' . $shopDisplay870['profile_overlay'] : '',
])));
$favoriteGames = profileV8FavoriteGames($profileExtras, $member);
$memberPoints = (int) ($member['points'] ?? 0);
$memberLvl = memberLevel($memberPoints);
include __DIR__ . '/includes/header.php';
?>
<section class="section profile-page">
  <div class="container narrow profile-container">
    <p class="eyebrow"><a href="mitglieder.php">← Mitglieder</a></p>
    <div class="profile-hero <?php echo e($profileShopClasses); ?>">
      <?php $shopBgOther = v70ShopDisplay((int) $member['id']); ?>
      <?php if (!empty($profileExtras['banner_url'])): ?>
        <div class="profile-hero-cover <?php echo $shopDisplay870['banner_effect'] !== '' ? 'banner-effect-' . e($shopDisplay870['banner_effect']) : ''; ?>"><img src="<?php echo e($profileExtras['banner_url']); ?>" alt="Banner von <?php echo e($member['display_name']); ?>"></div>
      <?php elseif (!empty($member['cover_image'])): ?>
        <div class="profile-hero-cover <?php echo $shopDisplay870['banner_effect'] !== '' ? 'banner-effect-' . e($shopDisplay870['banner_effect']) : ''; ?>"><img src="<?php echo e($member['cover_image']); ?>" alt="Cover-Bild von <?php echo e($member['display_name']); ?>"></div>
      <?php elseif (($profileExtras['banner_preset'] ?? 'verlauf') !== 'verlauf'): ?>
        <div class="profile-hero-cover <?php echo $shopDisplay870['banner_effect'] !== '' ? 'banner-effect-' . e($shopDisplay870['banner_effect']) : ''; ?> profile-banner-<?php echo e($profileExtras['banner_preset']); ?>" aria-hidden="true"></div>
      <?php elseif (!empty($shopBgOther['background'])): ?>
        <div class="profile-hero-cover <?php echo $shopDisplay870['banner_effect'] !== '' ? 'banner-effect-' . e($shopDisplay870['banner_effect']) : ''; ?>" style="background: <?php echo e($shopBgOther['background']); ?>"></div>
      <?php elseif (!empty($member['cover_color'])): ?>
        <div class="profile-hero-cover <?php echo $shopDisplay870['banner_effect'] !== '' ? 'banner-effect-' . e($shopDisplay870['banner_effect']) : ''; ?>" style="background: <?php echo e($member['cover_color']); ?>"></div>
      <?php else: ?>
        <div class="profile-hero-cover <?php echo $shopDisplay870['banner_effect'] !== '' ? 'banner-effect-' . e($shopDisplay870['banner_effect']) : ''; ?> profile-banner-verlauf" aria-hidden="true"></div>
      <?php endif; ?>
      <div class="profile-hero-body">
        <div class="profile-hero-avatar <?php echo e(profileV8FrameClass($profileExtras)); ?><?php echo $shopDisplay870['anim_frame'] !== '' ? ' anim-frame-' . e($shopDisplay870['anim_frame']) : ''; ?>">
          <?php if (!empty($member['avatar_url'])): ?>
            <img class="avatar avatar-xl" src="<?php echo e($member['avatar_url']); ?>" alt="Avatar von <?php echo e($member['display_name']); ?>">
          <?php else: ?>
            <span class="avatar avatar-xl" aria-hidden="true"><?php echo e(memberInitials($member)); ?></span>
          <?php endif; ?>
          <?php echo avatarDecorationHtml((int) $member['id']); ?>
          <?php if (memberIsOnline($member['last_activity'], (bool) ($member['invisible_mode'] ?? 0)) && privacyAllows($viewer,$member,'privacy_online') && !empty($profileSettings101['show_last_seen'])): ?><span class="online-dot" aria-hidden="true"></span><?php endif; ?>
        </div>
        <div class="profile-hero-info">
          <h1 class="profile-hero-name"><?php echo v70StyledName($member); ?><?php echo badgeRowHtml($memberBadgesAll, $showcaseIds, 8, $showcaseLimit); ?></h1>
          <?php if (!empty($member['profile_title'])): ?><p class="profile-hero-status">💬 <?php echo e($member['profile_title']); ?></p><?php endif; ?>
          <p class="profile-hero-meta">@<?php echo e($member['username']); ?> · <?php echo e(memberRoleLabel((string) ($member['role'] ?? 'member'))); ?><?php if (memberIsOnline($member['last_activity'], (bool) ($member['invisible_mode'] ?? 0)) && privacyAllows($viewer,$member,'privacy_online') && !empty($profileSettings101['show_last_seen'])): ?> · <span class="online-text">online</span><?php endif; ?></p>
          <div class="profile-hero-badges"><?php echo verifiedBadgeHtml($member); ?> <?php echo groupBadgeHtml($member); ?> <?php echo levelBadgeHtml($memberPoints); ?></div>
          <?php $streamPill = profileV8StreamPillHtml($member, $profileExtras); if ($streamPill !== ''): ?><p><?php echo $streamPill; ?></p><?php endif; ?>
          <?php if ($isOwner): ?>
          <div class="profile-hero-actions profile-hero-actions--stack">
            <a class="btn" href="profil-bearbeiten.php">✏️ Profil bearbeiten</a>
            <a class="btn btn-ghost" href="einstellungen.php">⚙️ Einstellungen</a>
            <button class="btn btn-ghost btn-icon" type="button" title="Profil-Link kopieren" onclick="navigator.clipboard && navigator.clipboard.writeText(location.href); this.textContent = '✓';">🔗</button>
          </div>
          <?php else: ?>
          <div class="profile-hero-actions">
            <?php if ($friendStatus === 'none'): ?>
            <form method="post" action="freunde.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="aktion" value="anfrage-post">
              <input type="hidden" name="username" value="<?php echo e($member['username']); ?>">
              <button class="btn" type="submit">Freundschaftsanfrage senden</button>
            </form>
            <?php elseif ($friendStatus === 'pending_sent'): ?><span class="muted small">Freundschaftsanfrage gesendet.</span>
            <?php elseif ($friendStatus === 'pending_received'): ?><a class="btn" href="freunde.php">Anfrage annehmen →</a>
            <?php elseif ($friendStatus === 'friends'): ?><span class="muted small">Ihr seid befreundet.</span><?php endif; ?>
            <form method="post" action="freunde.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="aktion" value="stumm-post"><input type="hidden" name="username" value="<?php echo e($member['username']); ?>"><button class="btn btn-ghost" type="submit">Stumm schalten</button></form><a class="btn btn-ghost" href="melden.php?typ=profil&amp;id=<?php echo (int) $member['id']; ?>">Melden</a>
            <form method="post" action="freunde.php" class="inline-form" data-confirm="Wirklich blockieren? Ihr seht euch dann gegenseitig nicht mehr.">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="aktion" value="blockieren-post">
              <input type="hidden" name="username" value="<?php echo e($member['username']); ?>">
              <button class="btn btn-ghost" type="submit">Blockieren</button>
            </form>
            <button class="btn btn-ghost btn-icon" type="button" title="Profil-Link kopieren" onclick="navigator.clipboard && navigator.clipboard.writeText(location.href); this.textContent = '✓';">🔗</button>
          </div>
          <?php endif; ?>
        </div>
      </div>
      <div class="profile-hero-extra">

        <?php $shopStyle = v70ShopDisplay((int) $member['id']); $activePet = null; foreach (petCareMyPets((int) $member['id']) as $ap1039) { if ((int) $ap1039['is_active'] === 1) { $activePet = $ap1039; } } ?>
        <?php if ($shopStyle['title'] !== ''): ?><p class="muted">🏷️ Shop-Titel: <strong><?php echo e($shopStyle['title']); ?></strong></p><?php endif; ?>
        <?php if ($activePet !== null): ?><p class="muted"><?php echo petCareAnimHtml($activePet, 'md'); ?> <?php echo e($activePet['display_name']); ?> Lv.<?php echo (int) $activePet['level']; ?> <span class="muted small">(+<?php echo (int) $activePet['bonus_percent']; ?>% Punkte-Bonus) · <?php echo e($activePet['mood'][2] . ' ' . $activePet['mood'][1]); ?></span> <a href="pets.php">Haustier pflegen →</a></p><?php endif; ?>
        <?php if ((int) ($member['login_streak'] ?? 0) > 0): ?><p class="muted">🔥 Login-Streak: <strong><?php echo (int) $member['login_streak']; ?> Tage</strong><?php echo (int) ($member['streak_freezer'] ?? 0) > 0 ? ' · ❄️ ' . (int) $member['streak_freezer'] . ' Streak-Freezer' : ''; ?></p><?php endif; ?>
        <?php if (!empty($member['profile_song'])): ?><p class="muted">🎵 Profil-Song: <a href="<?php echo e($member['profile_song']); ?>" target="_blank" rel="noopener">Anhören ↗</a> (kein Autoplay)</p><?php endif; ?>
        <?php if (!empty($member['signature'])): ?><p class="muted">✒️ Signatur: <em><?php echo e($member['signature']); ?></em></p><?php endif; ?>
        <?php if ($ownHidden): ?><p class="alert">Dein Profil ist versteckt — nur du siehst diese Seite. Ändern unter <a href="profil-bearbeiten.php">Profil bearbeiten</a>.</p><?php endif; ?>
      </div>
      <div class="profile-stats" aria-label="Profil-Statistik">
        <div class="profile-stat"><strong><?php echo $memberPoints; ?></strong><span>Punkte</span></div>
        <div class="profile-stat"><strong>Level <?php echo $memberLvl; ?></strong><span><?php echo e(levelName($memberLvl)); ?></span></div>
        <?php if ($viewer !== null): ?>
        <div class="profile-stat"><strong><?php echo (int) $profileStats['wall_posts']; ?></strong><span>Wall-Beiträge</span></div>
        <div class="profile-stat"><strong><?php echo (int) $profileStats['friends']; ?></strong><span>Freunde</span></div>
        <?php endif; ?>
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
    <?php if(in_array('featured',$sections101,true)&&($profileSettings101['featured_friends']||$profileSettings101['featured_groups']||$profileSettings101['featured_photos'])):?><div class="profile-card"><h2>⭐ Hervorgehoben</h2><p class="muted">Freunde: <?=e($profileSettings101['featured_friends']?:'—')?> · Gruppen: <?=e($profileSettings101['featured_groups']?:'—')?> · Fotos: <?=e($profileSettings101['featured_photos']?:'—')?></p></div><?php endif;?>
<?php if (in_array('badges',$sections101,true)&&!empty($profileSettings101['show_badges'])&&($pinnedBadges !== [] || $restBadges !== [])): ?>
    <div class="profile-card">
      <h2>🏅 Badges (<?php echo count($pinnedBadges) + count($restBadges); ?>)</h2>
      <?php if ($pinnedBadges !== []): ?>
      <div class="profile-badge-grid">
        <?php foreach ($pinnedBadges as $b): ?>
        <div class="profile-badge-card is-pinned" title="<?php echo e((string) ($b['description'] ?? '')); ?>">
          <span class="profile-badge-icon" aria-hidden="true"><?php echo e((string) $b['icon']); ?></span>
          <span><strong><?php echo e((string) $b['name']); ?></strong><small>📌 Angepinnt<?php echo !empty($b['description']) ? ' · ' . e((string) $b['description']) : ''; ?></small></span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($restBadges !== []): ?>
      <div class="badge-grid" style="margin-top:12px">
        <?php foreach ($restBadges as $b): $bt = badgeTiers()[(string) ($b['tier'] ?? 'bronze')] ?? ['Bronze', '#b45309']; ?>
        <div class="badge-card" style="--badge-tier:<?php echo e($bt[1]); ?>" title="<?php echo e((string) ($b['description'] ?? '')); ?>">
          <div class="badge-icon" aria-hidden="true"><?php echo e((string) $b['icon']); ?></div>
          <h3><?php echo e((string) $b['name']); ?></h3>
          <p class="muted small"><?php echo e($bt[0]); ?> · <?php echo e(formatDate((string) ($b['awarded_at'] ?? ''))); ?></p>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($isOwner): // v8.7.0: Fortschritt nur für den Inhaber, nie für andere ?>
      <?php $allBadges870 = v70AllBadges(); $metrics870 = v70BadgeMetrics((int) $member['id']); $earnedIds870 = array_map(static fn($b) => (int) $b['id'], $memberBadgesAll); $locked870 = array_values(array_filter($allBadges870, static fn($b) => !in_array((int) $b['id'], $earnedIds870, true) && (string) ($b['rule_key'] ?? '') !== '')); usort($locked870, static fn($a, $b) => (($metrics870[(string) $b['rule_key']] ?? 0) / max(1, (int) $b['rule_value'])) <=> (($metrics870[(string) $a['rule_key']] ?? 0) / max(1, (int) $a['rule_value']))); ?>
      <h3 style="margin-top:18px">🔒 Nächste Badges (nur für dich)</h3>
      <div class="badge-grid">
        <?php foreach (array_slice($locked870, 0, 6) as $b): $cur = (int) ($metrics870[(string) $b['rule_key']] ?? 0); $tgt = max(1, (int) $b['rule_value']); $pr = (int) floor(min(100, $cur / $tgt * 100)); ?>
        <div class="badge-card is-locked">
          <div class="badge-icon" aria-hidden="true"><?php echo e((string) $b['icon']); ?></div>
          <h3><?php echo e((string) $b['name']); ?></h3>
          <div class="badge-bar"><div style="width:<?php echo $pr; ?>%"></div></div>
          <p class="muted small"><?php echo $cur; ?> / <?php echo $tgt; ?> (<?php echo $pr; ?> %)</p>
        </div>
        <?php endforeach; ?>
      </div>
      <p class="muted small"><a href="inventar.php">🎒 Inventar &amp; Showcase wählen →</a></p>
      <?php endif; ?>
      <p class="muted small"><a href="badges.php">Alle Badges ansehen →</a></p>
    </div>
    <?php endif; ?>

    <?php if ($favoriteGames !== []): ?>
    <div class="profile-card">
      <h2>🎮 Lieblingsspiele</h2>
      <p class="profile-chips"><?php foreach ($favoriteGames as $game): ?><span class="profile-chip">🎮 <?php echo e($game); ?></span><?php endforeach; ?></p>
    </div>
    <?php endif; ?>
    <?php if (in_array('about',$sections101,true)&&!empty($member['bio'])): ?>
    <div class="card details-card">
      <h2>Über mich</h2>
      <p><?php echo nl2br(e($member['bio'])); ?></p>
    </div>
    <?php endif; ?>
    <div class="card details-card">
      <h2>Details</h2>
      <ul class="details-list">
        <?php if($canFields101):?><?php foreach(['location'=>'Ort','birthday'=>'Geburtstag','gender'=>'Geschlecht','pronouns'=>'Pronomen','interests'=>'Interessen','platforms'=>'Plattformen'] as $fk=>$fl):?><?php if(!empty($profileDetails101[$fk])):?><li><span class="details-label"><?=$fl?></span><span class="details-value"><?=e($fk==='birthday'?formatDate((string)$profileDetails101[$fk]):(string)$profileDetails101[$fk])?></span></li><?php endif;?><?php endforeach;?><?php endif;?><?php if (!empty($member['favorite_game'])): ?><li><span class="details-label">Lieblingsspiel</span><span class="details-value"><?php echo e($member['favorite_game']); ?></span></li><?php endif; ?>
        <li><span class="details-label">Dabei seit</span><span class="details-value"><?php echo e(formatDate($member['created_at'])); ?></span></li>
        <?php if(privacyAllows($viewer,$member,'privacy_online')&&!empty($profileSettings101['show_last_seen'])):?><li><span class="details-label">Zuletzt online</span><span class="details-value"><?php echo e(memberLastSeen($member['last_activity'], $member['last_login'], (bool) ($member['invisible_mode'] ?? 0))); ?></span></li><?php endif;?>
        <li><span class="details-label">Gästebuch-Einträge</span><span class="details-value"><?php echo $guestbookCount; ?></span></li>
        <?php if ($isOwner): ?><li><span class="details-label">Profilbesucher</span><span class="details-value"><?php echo (int) $member['profile_views']; ?></span></li><?php endif; ?>
        <li><span class="details-label">Punkte</span><span class="details-value"><?php echo (int) ($member['points'] ?? 0); ?> · Level <?php echo memberLevel((int) ($member['points'] ?? 0)); ?> (<?php echo e(levelName(memberLevel((int) ($member['points'] ?? 0)))); ?>)</span></li>
        <li><span class="details-label">Login-Streak</span><span class="details-value"><?php echo (int) ($member['login_streak'] ?? 0); ?> Tage · Tagesbonus +5 Punkte</span></li>
        <?php if (!empty($member['profile_title'])): ?><li><span class="details-label">Titel</span><span class="details-value"><?php echo e($member['profile_title']); ?></span></li><?php endif; ?>
      </ul>
    </div>
    <?php $shownLinks = array_filter($links, static fn($u) => trim((string) $u) !== ''); ?>
    <?php if ($shownLinks !== []): ?>
      <h2>Links</h2>
      <p class="profile-social">
        <?php foreach ($shownLinks as $label => $url): ?>
          <a class="btn btn-small btn-ghost" href="<?php echo e(function_exists('linkExternalHref')?linkExternalHref((string)$url,$viewer?(int)$viewer['id']:0):$url); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($label); ?> ↗</a>
        <?php endforeach; ?>
      </p>
    <?php endif; ?>

    <?php
      // Freundesliste des Profil-Inhabers (nur sichtbare Profile, nur für
      // eingeloggte Mitglieder — nie für Gäste, nie E-Mails).
      $friendsList = [];
      try {
          $stmt = getPDO()->prepare("SELECT m.username, m.display_name, m.avatar_url FROM {friends} f JOIN {members} m ON m.id = CASE WHEN f.requester_id = :me THEN f.addressee_id ELSE f.requester_id END WHERE f.status = 'accepted' AND (f.requester_id = :me2 OR f.addressee_id = :me3) AND m.status = 'active' AND m.is_public = 1 ORDER BY m.display_name ASC LIMIT 20");
          $stmt->execute([':me' => (int) $member['id'], ':me2' => (int) $member['id'], ':me3' => (int) $member['id']]);
          $friendsList = $stmt->fetchAll();
      } catch (Throwable $ex) { $friendsList = []; }
    ?>
    <?php if ($viewer !== null && in_array('wishlist',$sections101,true) && privacyAllows($viewer,$member,'privacy_wishlist')): $wishProfile=shopWishlistItems((int)$member['id']); ?>
      <div class="card details-card">
        <h2>❤️ Wunschliste (<?php echo count($wishProfile); ?>)</h2>
        <?php if ($wishProfile === []): ?>
          <p class="muted"><?php echo $isOwner ? 'Noch keine Wünsche — tippe im Punkte-Shop bei einem Item auf das Herz.' : 'Aktuell keine offenen Wünsche.'; ?></p>
        <?php else: ?>
          <div class="wishlist-grid wishlist-profile-grid"><?php foreach (array_slice($wishProfile,0,6) as $wit) shopWishlistCardHtml($wit,['owner'=>$isOwner,'form_action'=>'wunschliste.php','viewer_points'=>(int)($viewer['points']??0),'target_username'=>(string)$member['username']]); ?></div>
        <?php endif; ?>
        <p><a class="btn btn-small" href="wunschliste.php<?php echo $isOwner?'':'?user='.e(urlencode((string)$member['username'])); ?>"><?php echo $isOwner?'Meine Wunschliste verwalten':'Alle Wünsche ansehen'; ?> →</a></p>
      </div>
    <?php endif; ?>
    <?php if ($viewer !== null && in_array('friends',$sections101,true)&&privacyAllows($viewer,$member,'privacy_friends') && $friendsList !== []): ?>
      <h2>Freunde</h2>
      <p class="profile-friend-list"><?php foreach ($friendsList as $fr): ?><a class="btn btn-small btn-ghost" href="profil.php?user=<?php echo urlencode((string) $fr['username']); ?>"><?php echo e($fr['display_name']); ?></a><?php endforeach; ?></p>
    <?php endif; ?>

    <?php if ($viewer !== null && in_array('groups',$sections101,true)&&privacyAllows($viewer,$member,'privacy_groups') && $profileStats['squads'] !== []): ?>
      <h2>Gruppen</h2>
      <p class="profile-friend-list"><?php foreach ($profileStats['squads'] as $sq): ?><a class="btn btn-small btn-ghost" href="gruppe.php?id=<?php echo (int) $sq['id']; ?>">🛡️ <?php echo e((string) $sq['name']); ?><?php echo !empty($sq['game']) ? ' · ' . e((string) $sq['game']) : ''; ?><?php echo ($sq['role'] ?? '') === 'leader' ? ' · Besitzer' : ''; ?></a><?php endforeach; ?></p>
    <?php endif; ?>

    <?php if ($viewer !== null): ?>
      <h2>Wall von <?php echo e($member['display_name']); ?></h2>
      <?php if ($profileWall === []): ?>
        <p class="muted">Noch keine Wall-Beiträge.</p>
      <?php else: ?>
        <ul class="wall-list">
          <?php foreach ($profileWall as $p): ?>
            <li class="wall-post">
              <span class="muted small"><?php echo e(formatDate($p['created_at'])); ?><?php echo !empty($p['repost_of']) ? ' · ↻ Repost' : ''; ?></span>
              <?php if (!empty($p['repost_of'])): ?>
                <?php if ($p['original'] !== null): ?>
                  <p>↻ <strong><a href="profil.php?user=<?php echo urlencode((string) $p['original']['username']); ?>"><?php echo e($p['original']['display_name']); ?></a></strong>: <?php echo wallFormatContent((string) $p['original']['content']); ?></p>
                  <?php echo wallVideoHtml((string) ($p['original']['video_url'] ?? '')); ?>
                <?php else: ?>
                  <p class="muted small">Das Original wurde gelöscht.</p>
                <?php endif; ?>
              <?php else: ?>
                <p><?php echo wallFormatContent((string) $p['content']); ?></p>
                <?php if (!empty($p['image_url'])): ?><p><img class="wall-image" src="<?php echo e($p['image_url']); ?>" alt="Bild zum Wall-Beitrag" loading="lazy"></p><?php endif; ?>
                <?php if (!empty($p['image_path'])): ?><p><a class="wall-lightbox-link" href="<?php echo e($p['image_path']); ?>"><img class="wall-image wall-upload-image" src="<?php echo e($p['image_path']); ?>" alt="Hochgeladenes Bild" loading="lazy"></a></p><?php endif; ?>
                <?php echo wallVideoHtml((string) ($p['video_url'] ?? '')); ?>
              <?php endif; ?>
              <p class="muted small">♥ <?php echo (int) $p['like_count']; ?> · ↻ <?php echo (int) $p['repost_count']; ?> · 💬 <?php echo (int) ($p['comment_count'] ?? 0); ?></p>
            </li>
          <?php endforeach; ?>
        </ul>
        <p><a href="wall.php?user=<?php echo urlencode((string) $member['username']); ?>">Alle Beiträge auf der Wall →</a></p>
      <?php endif; ?>

      <h2>📸 Galerie</h2>
      <p><a class="btn btn-small" href="galerie.php?user=<?php echo e(urlencode((string) $member['username'])); ?>">Alben ansehen →</a></p>
      <h3>Wall-Fotos</h3>
      <?php $gallery = getProfileGallery((int) $member['id'], 30, $viewer !== null ? (int) $viewer['id'] : 0); ?>
      <?php if ($gallery === []): ?>
        <p class="muted">Noch keine Fotos geteilt.<?php if ($isOwner): ?> Teile ein Foto auf der Wall, dann erscheint es hier.<?php endif; ?></p>
      <?php else: ?>
        <div class="gallery-grid">
          <?php foreach ($gallery as $g): ?>
          <figure class="gallery-item">
            <a class="wall-lightbox-link" href="<?php echo e($g['gallery_src']); ?>"><img src="<?php echo e($g['gallery_src']); ?>" alt="Foto von <?php echo e($member['display_name']); ?>" loading="lazy"></a>
            <figcaption><span class="muted small"><?php echo e(formatDate($g['created_at'])); ?></span> · <a href="wall.php?id=<?php echo (int) $g['id']; ?>">Zum Beitrag</a></figcaption>
          </figure>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <h2>Fragen (AMA)</h2>
      <?php if ($amaMsg !== ''): ?><p class="alert"><?php echo e($amaMsg); ?></p><?php endif; ?>
      <?php if ($amaError !== ''): ?><p class="alert alert-error"><?php echo e($amaError); ?></p><?php endif; ?>
      <?php if (!$isOwner): ?>
        <form method="post" action="profil.php?user=<?php echo urlencode((string) $member['username']); ?>" class="form-block">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="ama_action" value="fragen">
          <label>Stell <?php echo e($member['display_name']); ?> eine Frage (max. 500 Zeichen)
            <textarea name="frage" rows="2" maxlength="500" required placeholder="Deine Frage …"></textarea>
          </label>
          <button class="btn btn-small" type="submit">Frage stellen</button>
        </form>
      <?php endif; ?>
      <?php if ($profileQuestions === []): ?>
        <p class="muted">Noch keine Fragen — stell die erste!</p>
      <?php else: ?>
        <ul class="news-list">
          <?php foreach ($profileQuestions as $q): ?>
            <li>
              <strong>Frage von <a href="profil.php?user=<?php echo urlencode((string) $q['asker_username']); ?>"><?php echo e($q['asker_name']); ?></a></strong>
              <span class="muted small"><?php echo e(formatDate($q['created_at'])); ?><?php echo $q['status'] === 'hidden' ? ' · versteckt (nur für dich sichtbar)' : ''; ?></span>
              <p><?php echo nl2br(e($q['question'])); ?></p>
              <?php if (!empty($q['answer'])): ?>
                <p><strong>Antwort:</strong> <?php echo nl2br(e($q['answer'])); ?></p>
              <?php elseif ($isOwner): ?>
                <form method="post" action="profil.php?user=<?php echo urlencode((string) $member['username']); ?>" class="form-block">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="ama_action" value="antworten">
                  <input type="hidden" name="frage_id" value="<?php echo (int) $q['id']; ?>">
                  <label>Deine Antwort (max. 2000 Zeichen)
                    <textarea name="antwort" rows="3" maxlength="2000" required></textarea>
                  </label>
                  <button class="btn btn-small" type="submit">Antworten</button>
                </form>
              <?php else: ?>
                <p class="muted small">Noch nicht beantwortet.</p>
              <?php endif; ?>
              <?php if ($isOwner || isCommunityModerator()): ?>
                <?php if ($q['status'] !== 'hidden'): ?>
                <form method="post" action="profil.php?user=<?php echo urlencode((string) $member['username']); ?>" class="inline-form">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="ama_action" value="verstecken">
                  <input type="hidden" name="frage_id" value="<?php echo (int) $q['id']; ?>">
                  <button class="link-danger" type="submit">Verstecken</button>
                </form>
                <?php endif; ?>
                <a class="muted small" href="melden.php?typ=frage&amp;id=<?php echo (int) $q['id']; ?>">Melden</a>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php if ($isOwner && $profileVisitors !== []): ?>
        <h2>Letzte Besucher</h2>
        <ul class="news-list">
          <?php foreach ($profileVisitors as $v): ?>
            <li><strong><a href="profil.php?user=<?php echo urlencode((string) $v['username']); ?>"><?php echo e($v['display_name']); ?></a></strong> <span class="muted small"><?php echo e(formatDate($v['visited_at'])); ?></span></li>
          <?php endforeach; ?>
        </ul>
        <p class="muted small">Nur du siehst diese Liste. Unsichtbare Mitglieder werden nicht erfasst.</p>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($viewer !== null && v11Enabled('guestbook')): $gbEntries = v11GuestbookEntries((int) $member['id']); ?>
    <div class="profile-card">
      <h2>📖 Profil-Gästebuch (<?php echo count($gbEntries); ?>)</h2>
      <?php if ($gbEntries === []): ?><p class="muted">Noch keine Einträge — schreib den ersten Gruß!</p><?php endif; ?>
      <ul class="news-list">
      <?php foreach ($gbEntries as $gb): ?><li><a href="profil.php?user=<?php echo e(urlencode((string) $gb['username'])); ?>"><strong><?php echo e($gb['display_name'] !== '' ? $gb['display_name'] : $gb['username']); ?></strong></a> <span class="muted small"><?php echo e(date('d.m.Y H:i', strtotime((string) $gb['created_at']))); ?></span><br><?php echo e($gb['message']); ?>
      <?php if ((int) $gb['author_id'] === (int) $viewer['id'] || $isOwner || isCommunityModerator()): ?><form method="post" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="ama_action" value="gaestebuch_loeschen"><input type="hidden" name="eintrag_id" value="<?php echo (int) $gb['id']; ?>"><button class="btn btn-small btn-ghost" type="submit">Löschen</button></form><?php endif; ?></li><?php endforeach; ?>
      </ul>
      <?php if (!$isOwner): ?>
      <form method="post"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="ama_action" value="gaestebuch">
      <p><textarea name="gaestebuch_text" rows="3" maxlength="500" placeholder="Netten Gruß ins Gästebuch schreiben …" required></textarea></p>
      <button class="btn btn-small" type="submit">📖 Eintragen</button></form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php require_once __DIR__ . '/includes/v90.php'; $v90acts = ($viewer !== null&&in_array('activity',$sections101,true)&&privacyAllows($viewer,$member,'privacy_activity')) ? v90ProfileActivity((int) $member['id']) : []; ?>
    <div class="profile-card">
      <h2>🕘 Aktivitäten</h2>
      <?php if ($v90acts === []): ?><p class="muted">Noch keine Aktivitäten.</p><?php else: ?>
      <ul class="news-list">
      <?php foreach ($v90acts as $act): ?><li><span class="muted small"><?php echo e($act['kind']); ?> · <?php echo e(formatDate($act['at'])); ?></span><br><?php echo e($act['text']); ?></li><?php endforeach; ?>
      </ul><?php endif; ?>
    </div>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/profile-tabs.js')); ?>"></script>
<script src="<?php echo e(asset('assets/js/pets.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
