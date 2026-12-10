<?php
// v4: Shoutbox — kurze Nachrichten, NUR für eingeloggte Mitglieder.
// Max. 200 Zeichen, neueste 30. Moderatoren (Mitglieder-Rolle) und der
// Panel-Admin können Einträge löschen.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
requireMemberLogin('Bitte einloggen, um die Shoutbox zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Shoutbox';
$active = 'members';
$msg = '';
$error = '';
$pdo = getPDO();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'posten');
    if ($action === 'posten') {
        $text = trim($_POST['nachricht'] ?? '');
        // v6.3: Berechtigung — Gruppe muss shoutbox_post dürfen.
        if (!memberCan($me, 'shoutbox_post')) {
            $error = memberCanError($me, 'shoutbox_post');
        } elseif (memberIsChatBanned($me)) {
            // v6.8: Chat-Sperre — darf nicht in der Shoutbox schreiben.
            $error = 'Du bist für die Shoutbox gesperrt (Chat-Sperre). Bitte wende dich an einen Admin.';
        } elseif (ipBanCheck('posten', (int) $me['id'])) {
            $error = 'Diese IP-Adresse ist gesperrt.';
        } elseif ($text === '') {
            $error = 'Bitte eine Nachricht eingeben.';
        } elseif (mb_strlen($text) > 200) {
            $error = 'Die Nachricht darf höchstens 200 Zeichen lang sein.';
        } elseif (wordfilterCheck($text) !== '') {
            // v6.8: Wortfilter — Shoutbox-Einträge werden abgelehnt.
            $error = 'Deine Nachricht enthält ein gesperrtes Wort („' . wordfilterCheck($text) . '") — bitte anders formulieren.';
        } elseif (!floodCheck('shoutbox', 'member:' . (int) $me['id'], 10, 1)) {
            // v6.4: Flood-Schutz — max. 1 Shoutbox-Nachricht je 10 Sekunden.
            $error = 'Bitte warte 10 Sekunden, bevor du die nächste Nachricht schreibst.';
        } else {
            $pdo->prepare('INSERT INTO {shoutbox} (member_id, message) VALUES (:m, :msg)')->execute([':m' => (int) $me['id'], ':msg' => $text]);
            $msg = 'Geschrieben! (+1 Punkt)';
            awardPoints((int) $me['id'], 'shoutbox', 1, 'shout-' . (string) $pdo->lastInsertId());
        }
    } elseif ($action === 'loeschen' && (memberCan($me, 'shoutbox_delete_other') || isPanelAdmin())) {
        $pdo->prepare('DELETE FROM {shoutbox} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Eintrag gelöscht.';
    }
}
// v6.8: Shadow-Ban — Einträge shadow-gebannter Mitglieder sieht nur der Autor.
$shadowCond = shadowBanColumnExists() ? ' AND (m.shadow_banned = 0 OR m.id = ' . (int) $me['id'] . ')' : '';
$rows = $pdo->query("SELECT s.*, m.username, m.display_name, m.group_id, m.role, m.status FROM {shoutbox} s JOIN {members} m ON m.id = s.member_id WHERE m.status = 'active'" . $shadowCond . ' ORDER BY s.created_at DESC, s.id DESC LIMIT 30')->fetchAll();
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Shoutbox</h1>
    <p class="muted">Kurze Nachrichten an die Community — max. 200 Zeichen, neueste zuerst. Nur Mitglieder sehen die Shoutbox.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <form method="post" action="shoutbox.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="posten">
      <label>Nachricht (max. 200 Zeichen)
        <input type="text" name="nachricht" maxlength="200" required placeholder="Was gibt's Neues?">
      </label>
      <button class="btn" type="submit">Senden</button>
    </form>
    <?php if ($rows === []): ?>
      <p class="muted">Noch keine Nachrichten — sei der Erste!</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($rows as $r): ?>
          <li>
            <strong><a href="profil.php?user=<?php echo urlencode((string) $r['username']); ?>"><?php echo e($r['display_name']); ?></a></strong> <?php echo groupBadgeHtml($r); ?>
            <span class="muted small"><?php echo e(formatDate($r['created_at'])); ?></span>
            <p><?php echo nl2br(e($r['message'])); ?></p>
            <?php if (isMemberModerator() || isPanelAdmin()): ?>
              <form method="post" action="shoutbox.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="loeschen">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="link-danger" type="submit">Löschen</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
