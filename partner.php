<?php
// v9.3.0: Partner-Seite — Karten mit Logo/Banner, Kategorie, Links
// (Website/Discord/Twitch/YouTube/Kick), Suche + Filter, Klick-Zähler
// über ?klick=<id>&ziel=<feld>, „Partner werden“-Bewerbung.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/partner.php';
require_once __DIR__ . '/includes/link_security.php';

// Klick-Zähler + Weiterleitung (nur aktive Partner, nur http/https).
if (isset($_GET['klick'])) {
    $zielFelder = ['website_url', 'discord_url', 'twitch_url', 'youtube_url', 'kick_url'];
    $ziel = in_array((string) ($_GET['ziel'] ?? ''), $zielFelder, true) ? (string) $_GET['ziel'] : 'website_url';
    $target = '';
    try {
        $stmt = getPDO()->prepare("SELECT $ziel AS url FROM {partners} WHERE id = :id AND active = 1");
        $stmt->execute([':id' => (int) $_GET['klick']]);
        $target = partnerValidUrl((string) ($stmt->fetchColumn() ?: ''));
        // v9.3.1: Erst Warnseite bestätigen, dann zählen + weiterleiten.
        if ($target !== '' && linkNeedsWarning($target)) {
            header('Location: link.php?t=' . rawurlencode(linkWarningToken($target, ['partner_id' => (int) $_GET['klick'], 'partner_field' => $ziel])));
            exit;
        }
        if ($target !== '' && linkDomainBlocked(linkHostFromUrl($target))) {
            $target = '';
        }
        if ($target !== '') {
            getPDO()->prepare('UPDATE {partners} SET clicks = clicks + 1 WHERE id = :id')->execute([':id' => (int) $_GET['klick']]);
        }
    } catch (Throwable $ex) {
        $target = '';
    }
    header('Location: ' . ($target !== '' ? $target : 'partner.php'));
    exit;
}

$pageTitle = 'Partner';
$active = 'partner';
$pageCss = ['assets/css/partner.css'];
$bodyClass = 'partner-page';
$loggedIn = isMemberLoggedIn();
$me = $loggedIn ? currentMember() : null;
$msg = '';
$error = '';

// Bewerbung „Partner werden“ (Gäste + Mitglieder, Spam-Limit per Session).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bewerben') {
    csrf_check();
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
    $website = partnerValidUrl((string) ($_POST['website_url'] ?? ''));
    $contact = mb_substr(trim((string) ($_POST['contact'] ?? '')), 0, 190);
    $category = in_array((string) ($_POST['category'] ?? ''), partnerCategories(), true) ? (string) $_POST['category'] : 'Community';
    $message = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 2000);
    $last = (int) ($_SESSION['partner_apply_last'] ?? 0);
    if ($name === '' || $website === '' || $contact === '') {
        $error = 'Bitte Name, gültige Website (https://…) und Kontakt ausfüllen.';
    } elseif (time() - $last < 300) {
        $error = 'Bitte kurz warten, bevor du eine weitere Bewerbung sendest.';
    } else {
        try {
            getPDO()->prepare('INSERT INTO {partner_applications} (member_id, name, website_url, discord_url, category, contact, message, status) VALUES (:mid, :name, :web, :dc, :cat, :contact, :msg, \'offen\')')
                ->execute([
                    ':mid' => $me !== null ? (int) $me['id'] : null,
                    ':name' => $name, ':web' => $website,
                    ':dc' => partnerValidUrl((string) ($_POST['discord_url'] ?? '')),
                    ':cat' => $category, ':contact' => $contact, ':msg' => $message,
                ]);
            $_SESSION['partner_apply_last'] = time();
            $msg = 'Danke! Deine Partner-Bewerbung ist eingegangen — wir melden uns bei dir.';
        } catch (Throwable $ex) {
            $error = 'Bewerbung konnte nicht gespeichert werden. Bitte später erneut versuchen.';
        }
    }
}

$search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$category = in_array((string) ($_GET['kategorie'] ?? ''), partnerCategories(), true) ? (string) $_GET['kategorie'] : '';
$partners = partnerList(true, $search, $category);
$stats = partnerStats();
include __DIR__ . '/includes/header.php';
?>
<section class="section partner-hero">
  <div class="container">
    <p class="eyebrow">🤝 Partner &amp; Freunde</p>
    <h1>Unsere Partner</h1>
    <p class="partner-hero-text">Communitys, Server, Streamer und Projekte, mit denen wir zusammenarbeiten und die wir gerne empfehlen.</p>
    <?php if ($stats['active'] > 0): ?><p class="muted"><?php echo (int) $stats['active']; ?> aktive Partner</p><?php endif; ?>
  </div>
</section>
<section class="section">
  <div class="container">
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <form class="partner-filter" method="get" action="partner.php" role="search">
      <input type="search" name="q" value="<?php echo e($search); ?>" placeholder="Partner suchen …" aria-label="Partner suchen">
      <select name="kategorie" aria-label="Kategorie">
        <option value="">Alle Kategorien</option>
        <?php foreach (partnerCategories() as $cat): ?>
        <option value="<?php echo e($cat); ?>"<?php echo $category === $cat ? ' selected' : ''; ?>><?php echo e($cat); ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn" type="submit">Suchen</button>
      <?php if ($search !== '' || $category !== ''): ?><a class="btn btn-ghost" href="partner.php">Zurücksetzen</a><?php endif; ?>
    </form>

    <?php if ($partners === []): ?>
    <article class="partner-empty">
      <p class="partner-empty-icon" aria-hidden="true">🤝</p>
      <h2><?php echo ($search !== '' || $category !== '') ? 'Keine Partner gefunden' : 'Noch keine Partner eingetragen'; ?></h2>
      <p class="muted"><?php echo ($search !== '' || $category !== '') ? 'Versuch es mit einem anderen Suchbegriff oder einer anderen Kategorie.' : 'Du hast eine Community, einen Server oder ein Projekt und willst Partner werden? Bewirb dich unten!'; ?></p>
    </article>
    <?php else: ?>
    <div class="partner-grid">
      <?php foreach ($partners as $p): echo partnerCardHtml($p); endforeach; ?>
    </div>
    <?php endif; ?>

    <article class="partner-apply" id="partner-werden">
      <h2>🚀 Partner werden</h2>
      <p class="muted">Du betreibst eine Community, einen Gameserver, einen Stream oder ein Projekt und willst hier erscheinen? Schick uns eine kurze Bewerbung — nach Prüfung schalten wir dich frei.</p>
      <form method="post" action="partner.php#partner-werden" class="partner-apply-form">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="bewerben">
        <label>Name / Projekt * <input type="text" name="name" maxlength="120" required placeholder="z. B. Steel-Assassins"></label>
        <label>Website * <input type="url" name="website_url" maxlength="500" required placeholder="https://…"></label>
        <label>Discord (optional) <input type="url" name="discord_url" maxlength="500" placeholder="https://discord.gg/…"></label>
        <label>Kategorie
          <select name="category">
            <?php foreach (partnerCategories() as $cat): ?><option value="<?php echo e($cat); ?>"><?php echo e($cat); ?></option><?php endforeach; ?>
          </select>
        </label>
        <label>Kontakt * <input type="text" name="contact" maxlength="190" required placeholder="E-Mail oder Discord-Name"></label>
        <label class="partner-apply-wide">Nachricht <textarea name="message" rows="4" maxlength="2000" placeholder="Erzähl kurz, wer ihr seid und was ihr macht …"></textarea></label>
        <p class="partner-apply-wide"><button class="btn" type="submit">Bewerbung senden</button></p>
      </form>
    </article>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
