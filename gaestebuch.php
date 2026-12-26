<?php
// v4: Gästebuch — lesen UND schreiben NUR EINGELOGGT (guestbook_public = 0).
// Keine Gast-Einträge mehr: wer schreibt, schreibt mit seinem Profil-Namen.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/link_security.php';
requireMemberArea('guestbook_public', 'das Gästebuch');
$pageTitle = 'Gästebuch';
$active = 'guestbook';
$msg = '';
$error = '';
$member = currentMember();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'eintragen');
    if ($action === 'freigeben' && $member !== null && (memberCan($member, 'guestbook_approve') || isPanelAdmin())) {
        // v6.3: Moderation direkt im Gästebuch (Recht guestbook_approve).
        $id = (int) ($_POST['id'] ?? 0);
        getPDO()->prepare('UPDATE {guestbook} SET approved = 1 WHERE id = :id')->execute([':id' => $id]);
        $msg = 'Eintrag freigegeben.';
    } elseif ($action === 'eintragen') {
        $message = trim($_POST['message'] ?? '');
        $name = $member !== null ? $member['display_name'] : '';
        if ($member === null) {
            $error = 'Bitte einloggen, um einen Eintrag zu schreiben.';
        } elseif (!memberCan($member, 'guestbook_post')) {
            $error = memberCanError($member, 'guestbook_post');
        } elseif ($message === '') {
            $error = 'Bitte eine Nachricht ausfüllen.';
        } elseif (mb_strlen($message) > 1000) {
            $error = 'Name oder Nachricht ist zu lang.';
        } elseif (($linkCheck = linkCheckText($message, (int) $member['id'], 'gaestebuch')) && !$linkCheck['ok']) {
            $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
        } elseif (wordfilterCheck($message) !== '') {
            // v6.8: Wortfilter — Gästebuch-Einträge werden abgelehnt.
            $error = 'Dein Eintrag enthält ein gesperrtes Wort („' . wordfilterCheck($message) . '") — bitte anders formulieren.';
        } elseif (!floodCheck('gaestebuch', 'member:' . (int) $member['id'], 10, 1)) {
            // v6.4: Flood-Schutz — max. 1 Gästebuch-Eintrag je 10 Sekunden.
            $error = 'Bitte warte 10 Sekunden, bevor du den nächsten Eintrag schreibst.';
        } else {
            $stmt = getPDO()->prepare('INSERT INTO {guestbook} (name, message, approved, member_id) VALUES (:name, :message, 0, :mid)');
            $stmt->execute([
                ':name' => $name,
                ':message' => $message,
                ':mid' => $member !== null ? (int) $member['id'] : null,
            ]);
            awardPoints((int) $member['id'], 'gaestebuch', 5, 'gb-' . (string) getPDO()->lastInsertId());
            $msg = 'Danke! Dein Eintrag wird nach Prüfung freigeschaltet. (+5 Punkte)';
        }
    }
}
$entries = getApprovedGuestbook(50, $member !== null ? (int) $member['id'] : 0);
// Moderatoren sehen zusätzlich die wartenden Einträge mit Freigabe-Button.
$pending = [];
if (isMemberModerator()) {
    $pending = getPDO()->query('SELECT * FROM {guestbook} WHERE approved = 0 ORDER BY created_at DESC, id DESC')->fetchAll();
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Gästebuch</p>
    <h1>Sag Hallo!</h1>
    <p class="muted">Hinterlasse einen Gruß — Einträge werden vor der Veröffentlichung kurz geprüft.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <?php if ($member !== null): ?>
      <p class="alert">Du schreibst als <strong><?php echo e($member['display_name']); ?></strong> (@<?php echo e($member['username']); ?>). Dein Eintrag wird mit deinem Profil verknüpft.</p>
    <?php endif; ?>
    <form method="post" action="gaestebuch.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="eintragen">
      <?php /* v4: kein Gast-Name mehr — Einträge nur eingeloggte Mitglieder. */ ?>
      <label>Nachricht *
        <textarea name="message" rows="4" maxlength="1000" required></textarea>
      </label>
      <button class="btn" type="submit">Eintragen</button>
    </form>
    <?php if ($pending !== []): ?>
      <h2>Wartet auf Freigabe (nur für Moderatoren sichtbar)</h2>
      <ul class="news-list">
        <?php foreach ($pending as $p): ?>
          <li>
            <strong><?php echo e($p['name']); ?></strong>
            <span class="muted small"><?php echo e(formatDate($p['created_at'])); ?></span>
            <p><?php echo nl2br(linkifyPlainText((string) $p['message'])); ?></p>
            <form method="post" action="gaestebuch.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="freigeben">
              <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
              <button class="btn btn-small" type="submit">Freigeben</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <h2>Einträge</h2>
    <?php if ($entries === []): ?>
      <p class="muted">Noch keine Einträge — sei der Erste!</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($entries as $en): ?>
          <li>
            <strong><?php echo e($en['name']); ?></strong> <?php echo !empty($en['member_id']) ? groupBadgeHtml($en) : ''; ?>
            <span class="muted small"><?php echo e(formatDate($en['created_at'])); ?></span>
            <p><?php echo nl2br(linkifyPlainText((string) $en['message'])); ?></p>
            <p class="muted small"><a href="melden.php?typ=gaestebuch&amp;id=<?php echo (int) $en['id']; ?>">Eintrag melden</a></p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
