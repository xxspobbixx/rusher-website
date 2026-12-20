<?php
// v4: Shoutbox — kurze Nachrichten, NUR für eingeloggte Mitglieder.
// Max. 200 Zeichen, neueste 30. Moderatoren (Mitglieder-Rolle) und der
// Panel-Admin können Einträge löschen.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
// v8.0.1: Shoutbox standardmäßig AUS (nur Chat-Leiste + chat.php).
// Aus = Weiterleitung zur Chat-Seite mit Hinweis; Daten bleiben und
// Admin → System → Einstellungen → „Shoutbox aktiv" stellt sie wieder her.
if (function_exists('shoutboxEnabled') && !shoutboxEnabled()) {
    header('Location: chat.php?hinweis=shoutbox-aus');
    exit;
}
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
// v7.0: Shoutbox-Kanäle (Allgemein/Gaming/Off-Topic/Technik) — auch als
// Tabs in der Chat-Leiste (chat-api.php: channel_send / channel_messages).
require_once __DIR__ . '/includes/chat.php';
$kanal = (string) ($_GET['kanal'] ?? 'allgemein');
if (!isset(chatChannels()[$kanal])) { $kanal = 'allgemein'; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'posten');
    if ($action === 'posten') {
        // v7.0: Alle Prüfungen (Berechtigung, Chat-Sperre, IP-Sperre,
        // Länge, Wortfilter, Flood) + Punkte liegen im Helfer
        // chatPostChannelMessage() — kein doppelter Flood-Check.
        $res = chatPostChannelMessage($me, (string) ($_POST['kanal'] ?? $kanal), trim($_POST['nachricht'] ?? ''));
        if ($res['ok']) { $msg = $res['msg']; } else { $error = $res['error']; }
    } elseif ($action === 'loeschen' && (memberCan($me, 'shoutbox_delete_other') || isPanelAdmin())) {
        $pdo->prepare('DELETE FROM {shoutbox} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Eintrag gelöscht.';
    }
}
// v6.8: Shadow-Ban — Einträge shadow-gebannter Mitglieder sieht nur der Autor.
// v7.1: Verlauf mit "Mehr laden" (30 pro Seite) + Gesamtzahl.
$proSeite = 30;
$seite = max(1, (int) ($_GET['seite'] ?? 1));
$offset = ($seite - 1) * $proSeite;
$gesamt = chatChannelCount($kanal);
$rows = chatChannelMessages($kanal, $proSeite, $offset);
// Shadow-Ban-Filter wie bisher (Autor sieht eigene Einträge trotzdem).
$rows = array_values(array_filter($rows, static fn(array $r): bool => ((int) ($r['member_id'] ?? 0)) === (int) $me['id'] || empty($r['shadow_banned'] ?? null)));
$bis = min($gesamt, $offset + count($rows));
$hatMehr = $gesamt > $offset + $proSeite;
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Shoutbox</h1>
    <p class="muted">Kurze Nachrichten an die Community — max. 200 Zeichen, neueste zuerst. Kanal: <strong><?php echo e(chatChannelLabel($kanal)); ?></strong>. Nur Mitglieder sehen die Shoutbox. Die Kanäle gibt es auch als Tabs in der Chat-Leiste unten.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <p>
      <?php foreach (chatChannels() as $kKey => $kLabel): ?>
        <a class="btn btn-small<?php echo $kanal === $kKey ? '' : ' btn-ghost'; ?>" href="shoutbox.php?kanal=<?php echo e($kKey); ?>"><?php echo e($kLabel); ?></a>
      <?php endforeach; ?>
    </p>
    <div class="shoutbox-card">
      <div class="shoutbox-card-head">💬 Shoutbox · <?php echo e(chatChannelLabel($kanal)); ?></div>
      <div class="shoutbox-card-body">
    <form method="post" action="shoutbox.php?kanal=<?php echo e($kanal); ?>" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="posten">
      <input type="hidden" name="kanal" value="<?php echo e($kanal); ?>">
      <label>Nachricht (max. 200 Zeichen)
        <input type="text" name="nachricht" maxlength="200" required placeholder="Was gibt's Neues?" class="emoji-input" data-char-count="#shoutCount">
      </label>
      <p class="char-count" id="shoutCount">0 / 200 Zeichen</p>
      <button class="btn" type="submit">Senden</button>
    </form>
      </div>
    </div>
    <p class="shout-count">Kanal <strong><?php echo e(chatChannelLabel($kanal)); ?></strong>: <?php echo $gesamt === 0 ? 'noch keine Nachrichten' : 'zeige ' . ($offset + 1) . '–' . $bis . ' von ' . $gesamt . ' Nachrichten'; ?><?php echo $seite > 1 ? ' · Seite ' . $seite : ''; ?></p>
    <?php if ($rows === []): ?>
      <p class="muted">Noch keine Nachrichten — sei der Erste!</p>
    <?php else: ?>
      <ul class="shout-list">
        <?php foreach ($rows as $r): ?>
          <li class="shout-item">
            <?php if (!empty($r['avatar_url'])): ?><img class="msg-avatar" src="<?php echo e((string) $r['avatar_url']); ?>" alt="Avatar von <?php echo e($r['display_name']); ?>"><?php else: ?><span class="msg-avatar" aria-hidden="true"><?php echo e(memberInitials($r)); ?></span><?php endif; ?>
            <div class="shout-item-main">
            <strong><a href="profil.php?user=<?php echo urlencode((string) $r['username']); ?>"><?php echo e($r['display_name']); ?></a></strong> <?php echo groupBadgeHtml($r); ?>
            <span class="muted small"><?php echo e(formatDateTime($r['created_at'])); ?></span>
            <p><?php echo nl2br(e($r['message'])); ?></p>
            <?php if (isMemberModerator() || isPanelAdmin()): ?>
              <form method="post" action="shoutbox.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="loeschen">
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <button class="link-danger" type="submit">Löschen</button>
              </form>
            <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($hatMehr): ?>
        <p class="load-more-wrap"><a class="btn btn-secondary" href="shoutbox.php?kanal=<?php echo e($kanal); ?>&amp;seite=<?php echo $seite + 1; ?>">Mehr laden ↓</a></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/emoji-picker.js')); ?>"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
