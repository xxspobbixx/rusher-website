<?php
// Eigenes Profil bearbeiten (v3) — nur eingeloggt.
// Profil-Daten, Links, Sichtbarkeit, E-Mail- und Passwort-Änderung.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/email_blocklist.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.0: Cover-Bild, Profilfarbe, Song, Signatur
require_once __DIR__ . '/includes/community.php'; // v7.0: handleWallImageUpload() für Cover-Bild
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
        $frameStyle = (string) ($_POST['frame_style'] ?? 'none');
        $invisible = (int) ($_POST['invisible_mode'] ?? 0) === 1 ? 1 : 0;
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
        if (!isValidAvatarUrl($avatarUrl)) {
            $errors[] = 'Avatar-URL: bitte eine http(s)-Adresse zu einem Bild (jpg, png, gif, webp) angeben — kein Datei-Upload in v3.';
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
            $msg = 'Profil gespeichert.';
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
            $msg = 'Passwort geändert.';
        }
    }
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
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
      <label>Avatar-URL <span class="muted small">optional, http(s) + Bild-Endung; leer = Initialen-Avatar</span>
        <input type="url" name="avatar_url" maxlength="500" value="<?php echo e($member['avatar_url']); ?>" placeholder="https://…/avatar.png">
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
      <label>Rahmen
        <select name="frame_style">
          <option value="none"<?php echo (($member['frame_style'] ?? 'none') === 'none') ? ' selected' : ''; ?>>Kein Rahmen</option>
          <option value="gold"<?php echo (($member['frame_style'] ?? '') === 'gold') ? ' selected' : ''; ?>>Gold</option>
          <option value="neon"<?php echo (($member['frame_style'] ?? '') === 'neon') ? ' selected' : ''; ?>>Neon</option>
          <option value="minimal"<?php echo (($member['frame_style'] ?? '') === 'minimal') ? ' selected' : ''; ?>>Minimal</option>
        </select>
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
<?php include __DIR__ . '/includes/footer.php'; ?>
