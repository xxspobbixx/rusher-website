<?php
// Eigenes Profil bearbeiten (v3) — nur eingeloggt.
// Profil-Daten, Links, Sichtbarkeit, E-Mail- und Passwort-Änderung.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/email_blocklist.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.0: Cover-Bild, Profilfarbe, Song, Signatur
require_once __DIR__ . '/includes/community.php'; // v7.0: handleWallImageUpload() für Cover-Bild
require_once __DIR__ . '/includes/profile_v8.php'; // v8.0: Discord-Style-Profil
require_once __DIR__ . '/includes/profile_image.php'; // v8.9.0: Avatar-/Banner-Crop
$pageCss = ['assets/css/profile.css', 'assets/css/profile-shop.css'];
requireMemberLogin();
$member = currentMember();
if ($member === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Profil bearbeiten';
$active = 'members';
$errors = [];
$msg = '';
$section = (string) ($_POST['section'] ?? 'profil');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pdo = getPDO();
    // v6.3: Profil-Anpassung (Cover/Titel/Rahmen) nur mit profile_customize.
    // E-Mail-/Passwort-Änderung bleibt immer möglich.
    if ($section === 'profil' && !memberCan($member, 'profile_customize')) {
        $errors[] = memberCanError($member, 'profile_customize');
    } elseif ($section === 'profil') {
        $displayName = trim($_POST['display_name'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        $game = trim($_POST['favorite_game'] ?? '');
        $avatarUrl = trim($_POST['avatar_url'] ?? '');
        $twitch = trim($_POST['twitch_url'] ?? '');
        $youtube = trim($_POST['youtube_url'] ?? '');
        $discord = trim($_POST['discord_url'] ?? '');
        $github = trim($_POST['github_url'] ?? '');
        // v4: Sichtbarkeit members / friends / private (is_public bleibt als
        // Legacy-Spalte synchron: private => is_public = 0).
        $visibility = (string) ($_POST['profile_visibility'] ?? 'members');
        if (!in_array($visibility, ['members', 'friends', 'private'], true)) {
            $visibility = 'members';
        }
        $isPublic = $visibility === 'private' ? 0 : 1;
        // v7.0: Profil-Tiefe — Cover-Bild (Upload), Profilfarbe, Profil-Song, Signatur.
        $profileColor = trim($_POST['profile_color'] ?? '');
        $profileSong = trim($_POST['profile_song'] ?? '');
        $signature = trim($_POST['signature'] ?? '');
        $coverImage = (string) ($member['cover_image'] ?? '');
        // v8.9.0: Profilbild-Upload mit Crop (Canvas) / Roh-Upload / Entfernen.
        $oldAvatarUrl = (string) ($member['avatar_url'] ?? '');
        if ($avatarUrl === '' && str_starts_with($oldAvatarUrl, 'uploads/profil/')) {
            $avatarUrl = $oldAvatarUrl; // lokales Bild bleibt ohne Änderung
        }
        if ((int) ($_POST['avatar_entfernen'] ?? 0) === 1) {
            profileImageDeleteLocal($oldAvatarUrl);
            $avatarUrl = '';
        }
        if (trim((string) ($_POST['avatar_crop_data'] ?? '')) !== '') {
            $upAvatar = profileImageSaveDataUrl((string) $_POST['avatar_crop_data'], (int) $member['id'], 'avatar');
            if (!$upAvatar['ok']) { $errors[] = $upAvatar['error']; }
            else { profileImageDeleteLocal($oldAvatarUrl); $avatarUrl = $upAvatar['path']; }
        } elseif (!empty($_FILES['avatar_bild']['name'] ?? '')) {
            $upAvatar = profileImageHandleUpload($_FILES['avatar_bild'], (int) $member['id'], 'avatar');
            if (!$upAvatar['ok']) { $errors[] = $upAvatar['error']; }
            elseif ($upAvatar['path'] !== '') { profileImageDeleteLocal($oldAvatarUrl); $avatarUrl = $upAvatar['path']; }
        }
        if (!empty($_FILES['cover_bild']['name'] ?? '')) {
            $up = handleWallImageUpload($_FILES['cover_bild'], (int) $member['id']);
            if (!$up['ok']) { $errors[] = $up['error']; } else { $coverImage = $up['path']; }
        }
        if ($profileColor !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $profileColor)) {
            $errors[] = 'Profilfarbe: bitte eine Farbe im Format #rrggbb angeben (oder leer lassen).';
        }
        if ($profileSong !== '' && filter_var($profileSong, FILTER_VALIDATE_URL) === false) {
            $errors[] = 'Profil-Song: bitte eine gültige http(s)-URL angeben (YouTube/Spotify).';
        }
        if (mb_strlen($signature) > 200) {
            $errors[] = 'Die Signatur darf höchstens 200 Zeichen lang sein.';
        }
        $coverColor = trim($_POST['cover_color'] ?? '');
        $profileTitle = trim($_POST['profile_title'] ?? '');
        // v7.3: Freie Titel-Eingabe nur mit gekauftem „Eigener Titel"-Item aus
        // dem Shop — sonst bleibt der bisherige Titel unverändert.
        $shopStyleNow = v70ShopDisplay((int) $member['id']);
        if (!$shopStyleNow['custom_title'] && $profileTitle !== (string) ($member['profile_title'] ?? '')) {
            $profileTitle = (string) ($member['profile_title'] ?? '');
        }
        // v8.0: Discord-Style-Extras (Banner, Rahmen, Pins, Spiele, Stream).
        $extrasNow = profileV8GetExtras((int) $member['id'], (string) ($member['frame_style'] ?? 'none'));
        $avatarFrame = (string) ($_POST['avatar_frame'] ?? $extrasNow['avatar_frame']);
        if (!isset(profileV8Frames()[$avatarFrame])) {
            $errors[] = 'Ungültiger Avatar-Rahmen.';
            $avatarFrame = 'none';
        } elseif (!profileV8FrameAllowed($avatarFrame, (int) ($member['points'] ?? 0))) {
            $frameInfo = profileV8Frames()[$avatarFrame];
            $errors[] = 'Der Rahmen „' . $frameInfo[0] . '" ist erst ab Level ' . (int) $frameInfo[1] . ' (' . levelName((int) $frameInfo[1]) . ') verfügbar — du bist Level ' . memberLevel((int) ($member['points'] ?? 0)) . '.';
        }
        // Legacy-Spalte synchron halten (neue Rahmen kennt sie nicht).
        $frameStyle = in_array($avatarFrame, ['none', 'gold', 'neon', 'minimal'], true) ? $avatarFrame : 'none';
        $bannerPreset = (string) ($_POST['banner_preset'] ?? 'verlauf');
        if (!isset(profileV8BannerPresets()[$bannerPreset])) {
            $bannerPreset = 'verlauf';
        }
        $bannerUrl = (string) $extrasNow['banner_url'];
        if ((int) ($_POST['banner_entfernen'] ?? 0) === 1) {
            $bannerUrl = '';
        }
        if (trim((string) ($_POST['banner_crop_data'] ?? '')) !== '') {
            $upBanner = profileImageSaveDataUrl((string) $_POST['banner_crop_data'], (int) $member['id'], 'banner');
            if (!$upBanner['ok']) { $errors[] = $upBanner['error']; }
            else { profileImageDeleteLocal($bannerUrl); $bannerUrl = $upBanner['path']; }
        } elseif (!empty($_FILES['banner_bild']['name'] ?? '')) {
            $upBanner = profileImageHandleUpload($_FILES['banner_bild'], (int) $member['id'], 'banner');
            if (!$upBanner['ok']) { $errors[] = $upBanner['error']; }
            elseif ($upBanner['path'] !== '') { profileImageDeleteLocal($bannerUrl); $bannerUrl = $upBanner['path']; }
        }
        // Angepinnte Badges: nur eigene, max. 6.
        $ownBadgeIds = array_map(static fn($b) => (int) $b['id'], function_exists('v70MyBadges') ? v70MyBadges((int) $member['id']) : []);
        $pinnedBadges = [];
        foreach ((array) ($_POST['pinned_badges'] ?? []) as $bid) {
            $bid = (int) $bid;
            if (in_array($bid, $ownBadgeIds, true) && !in_array($bid, $pinnedBadges, true)) {
                $pinnedBadges[] = $bid;
            }
        }
        $showcaseLimit = function_exists('badgeShowcaseLimit') ? badgeShowcaseLimit((int) $member['id']) : 5;
        if (count($pinnedBadges) > $showcaseLimit) {
            $errors[] = 'Du kannst höchstens ' . $showcaseLimit . ' Showcase-Badges wählen (mehr Slots im Punkte-Shop).';
            $pinnedBadges = array_slice($pinnedBadges, 0, $showcaseLimit);
        }
        // Lieblingsspiele: Komma-Liste, max. 8, je max. 50 Zeichen.
        $favoriteGames = [];
        foreach (explode(',', (string) ($_POST['favorite_games'] ?? '')) as $g) {
            $g = trim($g);
            if ($g === '') { continue; }
            if (mb_strlen($g) > 50) { $errors[] = 'Jedes Lieblingsspiel darf höchstens 50 Zeichen lang sein.'; break; }
            if (!in_array($g, $favoriteGames, true)) { $favoriteGames[] = $g; }
        }
        if (count($favoriteGames) > 8) {
            $errors[] = 'Du kannst höchstens 8 Lieblingsspiele eintragen.';
            $favoriteGames = array_slice($favoriteGames, 0, 8);
        }
        $streamStatusText = trim((string) ($_POST['stream_status_text'] ?? ''));
        if (mb_strlen($streamStatusText) > 120) {
            $errors[] = 'Der Stream-Status darf höchstens 120 Zeichen lang sein.';
        }
        $streamLive = (int) ($_POST['stream_live'] ?? 0) === 1 ? 1 : 0;
        $invisible = (int) ($_POST['invisible_mode'] ?? 0) === 1 ? 1 : 0;
        $colorMode = in_array($_POST['color_mode'] ?? '', ['auto','light','dark'], true) ? $_POST['color_mode'] : 'auto';
        if (!isValidCoverColor($coverColor)) {
            $errors[] = 'Cover-Farbe: bitte eine Farbe im Format #rrggbb angeben (oder leer lassen).';
        }
        if (mb_strlen($profileTitle) > 50) {
            $errors[] = 'Der Titel darf höchstens 50 Zeichen lang sein.';
        }
        if (!isValidFrameStyle($frameStyle)) {
            $errors[] = 'Ungültiger Rahmen.';
        }
        if ($displayName === '' || mb_strlen($displayName) > 50) {
            $errors[] = 'Der Anzeige-Name darf nicht leer sein und höchstens 50 Zeichen lang.';
        }
        if (mb_strlen($bio) > 500) {
            $errors[] = 'Die Bio darf höchstens 500 Zeichen lang sein.';
        }
        if (mb_strlen($game) > 100) {
            $errors[] = 'Das Lieblingsspiel darf höchstens 100 Zeichen lang sein.';
        }
        if (!str_starts_with($avatarUrl, 'uploads/profil/') && !isValidAvatarUrl($avatarUrl)) {
            $errors[] = 'Avatar-URL: bitte eine http(s)-Adresse zu einem Bild (jpg, png, gif, webp) angeben oder oben ein Profilbild hochladen.';
        }
        foreach (['Twitch' => $twitch, 'YouTube' => $youtube, 'Discord' => $discord, 'GitHub' => $github] as $label => $url) {
            if (!isValidProfileUrl($url)) {
                $errors[] = $label . ': bitte eine gültige http(s)-URL angeben (oder leer lassen).';
            }
        }
        if ($errors === []) {
            $extra = '';
            $extraParams = [];
            if (v70ColumnExists('members', 'cover_image')) { $extra .= ', cover_image = :ci, profile_color = :pc, profile_song = :ps, signature = :sg'; $extraParams = [':ci' => $coverImage, ':pc' => $profileColor, ':ps' => $profileSong, ':sg' => $signature]; }
            $pdo->prepare('UPDATE {members} SET display_name = :d, bio = :b, favorite_game = :g, avatar_url = :a, twitch_url = :t, youtube_url = :y, discord_url = :dc, github_url = :gh, is_public = :p, profile_visibility = :v, cover_color = :c, profile_title = :ti, frame_style = :f, invisible_mode = :inv' . $extra . ' WHERE id = :id')->execute(array_merge([
                ':d' => $displayName, ':b' => $bio, ':g' => $game, ':a' => $avatarUrl,
                ':t' => $twitch, ':y' => $youtube, ':dc' => $discord, ':gh' => $github,
                ':p' => $isPublic, ':v' => $visibility, ':c' => $coverColor, ':ti' => $profileTitle,
                ':f' => $frameStyle, ':inv' => $invisible, ':id' => (int) $member['id'],
            ], $extraParams));
            $extrasSaved = profileV8SaveExtras((int) $member['id'], [
                'banner_url' => $bannerUrl,
                'banner_preset' => $bannerPreset,
                'avatar_frame' => $avatarFrame,
                'pinned_badges' => json_encode($pinnedBadges),
                'favorite_games' => json_encode($favoriteGames, JSON_UNESCAPED_UNICODE),
                'stream_status_text' => $streamStatusText,
                'stream_live' => $streamLive,
            ]);
            try{$pdo->prepare('UPDATE {members} SET color_mode=:cm WHERE id=:id')->execute([':cm'=>$colorMode,':id'=>(int)$member['id']]);if(function_exists('setColorModeCookie'))setColorModeCookie($colorMode);}catch(Throwable $ex){}
            $msg = $extrasSaved
                ? 'Profil gespeichert.'
                : 'Profil gespeichert. Hinweis: Banner/Rahmen/Stream-Status konnten noch nicht gespeichert werden (v8.0-Tabelle fehlt) — bitte später erneut versuchen.';
            $member = currentMember();
        }
    } elseif ($section === 'email') {
        $email = trim($_POST['email'] ?? '');
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Bitte eine gültige E-Mail-Adresse eingeben.';
        } elseif (emailIsBlocked($email)) {
            // v6.3: Wegwerf-/Trash-Mail gesperrt (Sperrliste im Admin-Panel).
            $errors[] = 'Diese E-Mail-Adresse ist nicht erlaubt, bitte benutze eine echte E-Mail-Adresse.';
        } elseif ($email !== $member['email']) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM {members} WHERE email = :e AND id <> :id');
            $stmt->execute([':e' => $email, ':id' => (int) $member['id']]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors[] = 'Diese E-Mail-Adresse ist bereits vergeben.';
            } else {
                // v7.6: Neue Adresse muss erneut bestätigt werden
                // (Schalter an) — Bestätigungsmail an die neue Adresse.
                // Die aktuelle Sitzung bleibt bestehen, aber der nächste
                // Login geht erst nach dem Bestätigen.
                $reconfirm = emailConfirmationEnabled() && emailConfirmationColumnExists();
                if ($reconfirm) {
                    $pdo->prepare('UPDATE {members} SET email = :e, email_confirmed_at = NULL WHERE id = :id')->execute([':e' => $email, ':id' => (int) $member['id']]);
                    $member['email'] = $email;
                    $member['email_confirmed_at'] = null;
                    $mailOk = sendEmailConfirmationMail($member);
                    $msg = $mailOk
                        ? 'E-Mail-Adresse geändert. Bitte bestätige die neue Adresse über den Link in der Bestätigungsmail (48 Stunden gültig) — sonst kannst du dich nach dem Abmelden nicht mehr einloggen.'
                        : 'E-Mail-Adresse geändert, aber die Bestätigungsmail konnte nicht verschickt werden. Bitte fordere sie auf der Seite „E-Mail bestätigen“ erneut an oder melde dich beim Admin.';
                } else {
                    $pdo->prepare('UPDATE {members} SET email = :e WHERE id = :id')->execute([':e' => $email, ':id' => (int) $member['id']]);
                    $msg = 'E-Mail-Adresse geändert.';
                }
                $member = currentMember();
            }
        } else {
            $msg = 'E-Mail-Adresse ist unverändert.';
        }
    } elseif ($section === 'passwort') {
        $old = (string) ($_POST['old_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $repeat = (string) ($_POST['new_password_repeat'] ?? '');
        if (!password_verify($old, $member['password_hash'])) {
            $errors[] = 'Das alte Passwort ist falsch.';
        } elseif (($pwErr = validatePassword($new)) !== '') {
            // v6.4: zentrale Passwort-Regel (mind. 8 Zeichen, Buchstabe + Zahl).
            $errors[] = $pwErr;
        } elseif ($new !== $repeat) {
            $errors[] = 'Die neuen Passwörter stimmen nicht überein.';
        } else {
            $pdo->prepare('UPDATE {members} SET password_hash = :h WHERE id = :id')->execute([
                ':h' => password_hash($new, PASSWORD_DEFAULT), ':id' => (int) $member['id'],
            ]);
            if(function_exists('revokeOtherSessions'))revokeOtherSessions('member',(int)$member['id']);
            $msg = 'Passwort geändert. Andere Sitzungen wurden abgemeldet.';
        }
    }
}
$profileExtras = profileV8GetExtras((int) $member['id'], (string) ($member['frame_style'] ?? 'none'));
$myBadges = function_exists('v70MyBadges') ? v70MyBadges((int) $member['id']) : [];
$pinnedIds = array_map('intval', profileV8ParseList((string) $profileExtras['pinned_badges']));
$myLevel = memberLevel((int) ($member['points'] ?? 0));
$shopDisplayEdit = v70ShopDisplay((int) $member['id']);
include __DIR__ . '/includes/header.php';
?>
<section class="section profile-page">
  <div class="container narrow profile-container">
    <p class="eyebrow"><a href="mein-profil.php">← Mein Profil</a></p>
    <h1>Profil bearbeiten</h1>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php foreach ($errors as $err): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endforeach; ?>

    <h2>Profil</h2>
    <form method="post" action="profil-bearbeiten.php" enctype="multipart/form-data" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="section" value="profil">
      <label>Benutzername <span class="muted small">(kann nicht geändert werden)</span>
        <input type="text" value="<?php echo e($member['username']); ?>" disabled>
      </label>
      <label>Anzeige-Name *
        <input type="text" name="display_name" maxlength="50" value="<?php echo e($member['display_name']); ?>" required>
      </label>
      <label>Lieblingsspiel
        <input type="text" name="favorite_game" maxlength="100" value="<?php echo e($member['favorite_game']); ?>">
      </label>
      <label>Bio <span class="muted small">max. 500 Zeichen</span>
        <textarea name="bio" rows="3" maxlength="500"><?php echo e($member['bio']); ?></textarea>
      </label>
      <fieldset class="profile-edit-fieldset image-editor" data-image-editor="avatar"<?php echo str_starts_with((string) $member['avatar_url'], 'uploads/profil/') ? ' data-existing-src="' . e($member['avatar_url']) . '"' : ''; ?>>
        <legend>🖼️ Profilbild</legend>
        <div class="image-editor-drop" data-editor-drop>
          <canvas class="image-editor-canvas is-avatar" data-editor-canvas width="512" height="512" aria-label="Profilbild zuschneiden: ziehen zum Verschieben, Pinch zum Zoomen"></canvas>
          <p class="muted small">Bild hierher ziehen oder auswählen · Ziehen = verschieben · Pinch/Zoom = Größe · GIF wird statisch (erstes Bild)</p>
          <input type="file" name="avatar_bild" accept="image/jpeg,image/png,image/gif,image/webp" data-editor-file>
        </div>
        <div class="image-editor-controls">
          <button type="button" class="btn btn-small btn-ghost" data-editor-action="zoom-out" aria-label="Verkleinern">−</button>
          <input type="range" min="1" max="3" step="0.01" value="1" data-editor-zoom aria-label="Zoom">
          <button type="button" class="btn btn-small btn-ghost" data-editor-action="zoom-in" aria-label="Vergrößern">+</button>
          <button type="button" class="btn btn-small btn-ghost" data-editor-action="rotate">↻ Drehen</button>
          <button type="button" class="btn btn-small btn-ghost" data-editor-action="reset">Zurücksetzen</button>
          <button type="button" class="btn btn-small btn-ghost" data-editor-action="remove">Entfernen</button>
        </div>
        <label class="image-editor-quality">Qualität <input type="range" min="0.6" max="0.95" step="0.01" value="0.88" data-editor-quality></label>
        <p class="muted small" data-editor-info>Ausgabe 512×512, max. 8 MB Original.</p>
        <div class="image-editor-previews">
          <span class="image-editor-preview-wrap <?php echo e(profileV8FrameClass($profileExtras)); ?><?php echo $shopDisplayEdit['anim_frame'] !== '' ? ' anim-frame-' . e($shopDisplayEdit['anim_frame']) : ''; ?>">
            <canvas class="image-editor-preview is-circle" data-editor-preview width="192" height="192"></canvas>
            <?php if ($shopDisplayEdit['avatar_decoration'] !== ''): ?><span class="avatar-decoration avatar-decoration-<?php echo e($shopDisplayEdit['avatar_decoration']); ?>" aria-hidden="true"></span><?php endif; ?>
          </span>
          <canvas class="image-editor-preview is-square" data-editor-preview width="192" height="192"></canvas>
          <span class="<?php echo $shopDisplayEdit['nameplate'] !== '' ? 'nameplate nameplate-' . e($shopDisplayEdit['nameplate']) : ''; ?>"><span class="<?php echo $shopDisplayEdit['name_effect'] !== '' ? 'name-effect-' . e($shopDisplayEdit['name_effect']) : ''; ?>"><?php echo e($member['display_name']); ?></span></span>
        </div>
        <input type="hidden" name="avatar_crop_data" value="" data-editor-data>
        <label class="check" style="display:none"><input type="checkbox" name="avatar_entfernen" value="1" data-editor-remove> Profilbild entfernen</label>
      </fieldset>
      <label>Avatar-URL <span class="muted small">alternativ extern, http(s) + Bild-Endung; Upload oben hat Vorrang</span>
        <input type="url" name="avatar_url" maxlength="500" value="<?php echo e(str_starts_with((string) $member['avatar_url'], 'uploads/') ? '' : $member['avatar_url']); ?>" placeholder="https://…/avatar.png">
      </label>
      <label>Twitch-URL <input type="url" name="twitch_url" maxlength="500" value="<?php echo e($member['twitch_url']); ?>"></label>
      <label>YouTube-URL <input type="url" name="youtube_url" maxlength="500" value="<?php echo e($member['youtube_url']); ?>"></label>
      <label>Discord-URL <input type="url" name="discord_url" maxlength="500" value="<?php echo e($member['discord_url']); ?>"></label>
      <label>GitHub-URL <input type="url" name="github_url" maxlength="500" value="<?php echo e($member['github_url']); ?>"></label>
      <label>Profil-Sichtbarkeit <span class="muted small">Gäste sehen dein Profil nie — egal, was du hier wählst.</span>
        <select name="profile_visibility">
          <option value="members"<?php echo (($member['profile_visibility'] ?? 'members') === 'members') ? ' selected' : ''; ?>>Für eingeloggte Mitglieder sichtbar</option>
          <option value="friends"<?php echo (($member['profile_visibility'] ?? '') === 'friends') ? ' selected' : ''; ?>>Nur für meine Freunde sichtbar</option>
          <option value="private"<?php echo (($member['profile_visibility'] ?? '') === 'private') ? ' selected' : ''; ?>>Nur für mich (versteckt)</option>
        </select>
      </label>
      <label>Titel <span class="muted small">optional, max. 50 Zeichen — steht unter deinem Namen<?php $shopStyleForm = v70ShopDisplay((int) $member['id']); if (!$shopStyleForm['custom_title']): ?> · freie Titel gibt es im <a href="shop.php?kat=custom_title">Punkte-Shop („Eigener Titel", 1000 Punkte)</a><?php endif; ?></span>
        <input type="text" name="profile_title" maxlength="50" value="<?php echo e((string) ($member['profile_title'] ?? '')); ?>" placeholder="z. B. Nachtzocker"<?php echo $shopStyleForm['custom_title'] ? '' : ' disabled'; ?>>
      </label>
      <label>Cover-Bild <span class="muted small">optional, 1600x500 empfohlen, JPG/PNG/GIF/WebP, max. 2 MB</span>
        <input type="file" name="cover_bild" accept="image/jpeg,image/png,image/gif,image/webp">
        <?php if (!empty($member['cover_image'])): ?><br><img src="<?php echo e($member['cover_image']); ?>" alt="Aktuelles Cover-Bild" class="profile-cover-preview"><?php endif; ?>
      </label>
      <label>Profilfarbe <span class="muted small">optional, z. B. #5865f2 — färbt deinen Namen im Profil</span>
        <input type="color" name="profile_color" value="<?php echo e(((string) ($member['profile_color'] ?? '') !== '') ? (string) $member['profile_color'] : '#5865f2'); ?>">
      </label>
      <label>Profil-Song <span class="muted small">optional, YouTube- oder Spotify-Link (kein Autoplay)</span>
        <input type="url" name="profile_song" maxlength="500" value="<?php echo e((string) ($member['profile_song'] ?? '')); ?>" placeholder="https://www.youtube.com/watch?v=… oder https://open.spotify.com/track/…">
      </label>
      <label>Signatur <span class="muted small">optional, max. 200 Zeichen — sichtbar im Forum</span>
        <input type="text" name="signature" maxlength="200" value="<?php echo e((string) ($member['signature'] ?? '')); ?>" placeholder="z. B. BUILD · PLAY · REPEAT">
      </label>
      <label>Cover-Farbe <span class="muted small">optional, z. B. #22c55e</span>
        <input type="color" name="cover_color" value="<?php echo e(((string) ($member['cover_color'] ?? '') !== '') ? (string) $member['cover_color'] : '#22c55e'); ?>">
      </label>
      <fieldset class="profile-edit-fieldset" id="discord-profil">
        <legend>🎨 Discord-Style-Profil</legend>
        <div class="image-editor" data-image-editor="banner"<?php echo str_starts_with((string) $profileExtras['banner_url'], 'uploads/profil/') ? ' data-existing-src="' . e($profileExtras['banner_url']) . '"' : ''; ?>>
          <p style="margin:0 0 6px"><strong>Profil-Banner</strong> <span class="muted small">optional, 1600×400 (4:1), JPG/PNG/GIF/WebP — hat Vorrang vor Cover-Bild und Verlauf</span></p>
          <div class="image-editor-drop" data-editor-drop>
            <canvas class="image-editor-canvas is-banner" data-editor-canvas width="960" height="240" aria-label="Banner zuschneiden"></canvas>
            <p class="muted small">Bild hierher ziehen oder auswählen · Ziehen/Pinch zum Anpassen</p>
            <input type="file" name="banner_bild" accept="image/jpeg,image/png,image/gif,image/webp" data-editor-file>
          </div>
          <div class="image-editor-controls">
            <button type="button" class="btn btn-small btn-ghost" data-editor-action="zoom-out">−</button>
            <input type="range" min="1" max="3" step="0.01" value="1" data-editor-zoom aria-label="Zoom">
            <button type="button" class="btn btn-small btn-ghost" data-editor-action="zoom-in">+</button>
            <button type="button" class="btn btn-small btn-ghost" data-editor-action="rotate">↻ Drehen</button>
            <button type="button" class="btn btn-small btn-ghost" data-editor-action="reset">Zurücksetzen</button>
          </div>
          <label class="image-editor-quality">Qualität <input type="range" min="0.6" max="0.95" step="0.01" value="0.88" data-editor-quality></label>
          <p class="muted small" data-editor-info>Ausgabe 1600×400.</p>
          <canvas class="image-editor-preview is-banner-preview" data-editor-preview width="480" height="120"></canvas>
          <input type="hidden" name="banner_crop_data" value="" data-editor-data>
        </div>
        <?php if (!empty($profileExtras['banner_url'])): ?>
        <label class="check" style="display:flex;gap:8px;align-items:center;font-weight:400;">
          <input type="checkbox" name="banner_entfernen" value="1" style="width:auto;"> Banner-Bild entfernen (dann gilt der Verlauf unten)
        </label>
        <?php endif; ?>
        <p style="margin:12px 0 6px"><strong>Banner-Verlauf</strong> <span class="muted small">wird gezeigt, wenn kein Banner-/Cover-Bild gesetzt ist</span></p>
        <div class="profile-preset-row">
          <?php foreach (profileV8BannerPresets() as $presetKey => $presetLabel): ?>
          <label class="profile-preset">
            <input type="radio" name="banner_preset" value="<?php echo e($presetKey); ?>"<?php echo ($profileExtras['banner_preset'] === $presetKey) ? ' checked' : ''; ?> style="width:auto;">
            <span class="profile-preset-swatch profile-banner-<?php echo e($presetKey); ?>" aria-hidden="true"></span><?php echo e($presetLabel); ?>
          </label>
          <?php endforeach; ?>
        </div>
        <label style="margin-top:14px">Avatar-Rahmen <span class="muted small">du bist Level <?php echo $myLevel; ?> (<?php echo e(levelName($myLevel)); ?>) — höhere Rahmen schalten sich mit dem Level frei</span>
          <select name="avatar_frame">
            <?php foreach (profileV8Frames() as $frameKey => [$frameLabel, $frameMinLevel]): $frameLocked = $myLevel < (int) $frameMinLevel; ?>
            <option value="<?php echo e($frameKey); ?>"<?php echo ($profileExtras['avatar_frame'] === $frameKey) ? ' selected' : ''; ?><?php echo $frameLocked ? ' disabled' : ''; ?>><?php echo e($frameLabel); ?><?php echo $frameLocked ? ' 🔒 ab Level ' . (int) $frameMinLevel . ' (' . e(levelName((int) $frameMinLevel)) . ')' : ''; ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <p style="margin:14px 0 6px"><strong>Angepinnte Badges</strong> <span class="muted small">max. 6 — stehen oben in deinem Profil</span></p>
        <?php if ($myBadges === []): ?>
          <p class="muted small">Du hast noch keine Badges. <a href="badges.php">So bekommst du Badges →</a></p>
        <?php else: ?>
          <div class="profile-badge-checks">
            <?php foreach ($myBadges as $b): ?>
            <label class="profile-badge-check">
              <input type="checkbox" name="pinned_badges[]" value="<?php echo (int) $b['id']; ?>"<?php echo in_array((int) $b['id'], $pinnedIds, true) ? ' checked' : ''; ?>>
              <span><?php echo e((string) $b['icon']); ?> <?php echo e((string) $b['name']); ?></span>
            </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <label style="margin-top:14px">Lieblingsspiele <span class="muted small">mit Komma trennen, max. 8 — leer = dein Lieblingsspiel von oben</span>
          <input type="text" name="favorite_games" maxlength="420" value="<?php echo e(implode(', ', profileV8ParseList((string) $profileExtras['favorite_games']))); ?>" placeholder="z. B. Minecraft, Valorant, Rocket League">
        </label>
        <label>Stream-Status <span class="muted small">max. 120 Zeichen, steht als Pille in deinem Profil</span>
          <input type="text" name="stream_status_text" maxlength="120" value="<?php echo e((string) $profileExtras['stream_status_text']); ?>" placeholder="z. B. Ranked-Grind bis Mitternacht">
        </label>
        <label class="check" style="display:flex;gap:8px;align-items:center;font-weight:400;">
          <input type="checkbox" name="stream_live" value="1"<?php echo (int) $profileExtras['stream_live'] === 1 ? ' checked' : ''; ?> style="width:auto;"> 🔴 Ich bin gerade live (roter Live-Punkt im Profil<?php echo !empty($member['twitch_url']) ? ', verlinkt auf deinen Twitch-Kanal' : ' — trag oben deine Twitch-URL ein, damit die Pille verlinkt'; ?>)
        </label>
      </fieldset>
      <label>Farbmodus (wird in deinem Konto gespeichert und gilt auf allen Geräten)
        <select name="color_mode"><?php foreach(['auto'=>'Automatisch (Gerät)','light'=>'Hell','dark'=>'Dunkel'] as $v=>$l):?><option value="<?=$v?>" <?=($member['color_mode']??'auto')===$v?'selected':''?>><?=$l?></option><?php endforeach;?></select>
      </label>
      <label class="check" style="display:flex;gap:8px;align-items:center;font-weight:400;">
        <input type="checkbox" name="invisible_mode" value="1"<?php echo (bool) ($member['invisible_mode'] ?? 0) ? ' checked' : ''; ?> style="width:auto;"> Unsichtbar sein (kein Online-Status, keine „Zuletzt online"-Zeit, nicht im Online-Zähler)
      </label>
      <p class="muted small">Deine E-Mail-Adresse wird nie öffentlich angezeigt — auch nicht für eingeloggte Mitglieder. Sie steht nur in deinem eigenen Profil und im Admin-Panel.</p>
      <button class="btn btn-block" type="submit">Profil speichern</button>
    </form>

    <h2>E-Mail ändern</h2>
    <form method="post" action="profil-bearbeiten.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="section" value="email">
      <label>Neue E-Mail-Adresse
        <input type="email" name="email" maxlength="255" value="<?php echo e($member['email']); ?>" required>
      </label>
      <?php if (emailConfirmationEnabled()): ?><p class="muted small">Nach dem Ändern schicken wir eine Bestätigungsmail an die neue Adresse. Bitte den Link darin klicken (48 Stunden gültig), sonst ist der nächste Login blockiert.</p><?php endif; ?>
      <button class="btn btn-block" type="submit">E-Mail ändern</button>
    </form>

    <h2>Passwort ändern</h2>
    <form method="post" action="profil-bearbeiten.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="section" value="passwort">
      <label>Altes Passwort
        <input type="password" name="old_password" required autocomplete="current-password">
      </label>
      <label>Neues Passwort (mind. 8 Zeichen, mind. 1 Buchstabe + 1 Zahl)
        <input type="password" name="new_password" minlength="8" required autocomplete="new-password">
      </label>
      <label>Neues Passwort wiederholen
        <input type="password" name="new_password_repeat" minlength="8" required autocomplete="new-password">
      </label>
      <button class="btn btn-block" type="submit">Passwort ändern</button>
    </form>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/avatar-crop.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
