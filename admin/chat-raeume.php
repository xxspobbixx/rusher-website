<?php
// v8.0.2 Admin: Chat-Räume — nur der Panel-Admin legt Räume
// (Gruppen-Chats) an, bearbeitet und löscht sie hier. Mitglieder und
// Moderatoren können nirgends Räume erstellen (chat.php, Chat-Leiste,
// nachrichten.php, chat-api.php lehnen serverseitig ab). Öffentliche
// Räume kann jedes Mitglied in der Chat-App betreten, private nur
// per Einladung (Mitglieder-Auswahl hier). Der Hilfe-Chatbot wird
// automatisch Mitglied (Moderation im Raum). Nur Panel-Admins.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/chat.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$err = '';
$editId = (int) ($_GET['bearbeiten'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'anlegen' || $action === 'speichern') {
            $memberIds = array_map('intval', (array) ($_POST['mitglieder'] ?? []));
            $name = (string) ($_POST['name'] ?? '');
            $description = (string) ($_POST['beschreibung'] ?? '');
            $icon = (string) ($_POST['icon'] ?? '💬');
            $isPublic = isset($_POST['oeffentlich']) && $_POST['oeffentlich'] === '1';
            if ($action === 'anlegen') {
                $res = chatAdminCreateRoom($name, $description, $icon, $isPublic, $memberIds, (int) ($_POST['besitzer'] ?? 0));
                if (!$res['ok']) {
                    throw new RuntimeException($res['error']);
                }
                $msg = $res['msg'];
                auditLog('chat_raum_angelegt', 'Chat-Raum „' . trim($name) . '“ (ID ' . (int) $res['id'] . ', ' . ($isPublic ? 'öffentlich' : 'privat') . ') im Admin-Panel angelegt.');
            } else {
                $id = (int) ($_POST['id'] ?? 0);
                $res = chatAdminUpdateRoom($id, $name, $description, $icon, $isPublic, $memberIds);
                if (!$res['ok']) {
                    throw new RuntimeException($res['error']);
                }
                $msg = $res['msg'];
                $editId = $id;
                auditLog('chat_raum_bearbeitet', 'Chat-Raum „' . trim($name) . '“ (ID ' . $id . ') im Admin-Panel bearbeitet.');
            }
        } elseif ($action === 'loeschen') {
            $id = (int) ($_POST['id'] ?? 0);
            $res = chatAdminDeleteRoom($id);
            if (!$res['ok']) {
                throw new RuntimeException($res['error']);
            }
            $msg = $res['msg'];
            $editId = 0;
            auditLog('chat_raum_geloescht', 'Chat-Raum ID ' . $id . ' im Admin-Panel gelöscht (inkl. Nachrichten).');
        }
    } catch (Throwable $ex) {
        $err = $ex->getMessage();
    }
}

$rooms = chatAdminRooms();
$members = [];
try {
    $members = $pdo->query("SELECT id, username, display_name, role FROM {members} WHERE status = 'active' AND bio NOT LIKE 'Hilfe-Chatbot%' ORDER BY display_name ASC")->fetchAll();
} catch (Throwable $ex) {
}
$botId = chatBotMemberId();
$editRoom = null;
$editMemberIds = [];
foreach ($rooms as $room) {
    if ((int) $room['id'] === $editId) {
        $editRoom = $room;
        $editMemberIds = array_map('intval', array_column(chatGroupMembers($editId), 'id'));
        break;
    }
}
admin_page_start('Chat-Räume', 'chat-raeume', [
    'subtitle' => 'Nur du legst hier Räume an — Mitglieder und Moderatoren können keine Räume erstellen.',
]);
?>
<p class="muted">Nur du legst hier Räume an — Mitglieder und Moderatoren können keine Räume erstellen (auch nicht über die Chat-App oder die Chat-Leiste). Öffentliche Räume kann jedes Mitglied in der Chat-App betreten, private nur die hier eingeladenen Mitglieder.<?php echo $botId > 0 ? ' Der Hilfe-Chatbot wird automatisch Mitglied und moderiert im Raum mit.' : ' Hinweis: Es wurde kein Hilfe-Chatbot-Konto gefunden — der Bot wird erst Mitglied, wenn das Plugin einmal gelaufen ist.'; ?></p>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($err !== ''): ?><p class="alert alert-error"><?php echo e($err); ?></p><?php endif; ?>

<h2><?php echo $editRoom !== null ? 'Raum bearbeiten' : 'Neuen Raum anlegen'; ?></h2>
<form method="post" action="chat-raeume.php<?php echo $editRoom !== null ? '?bearbeiten=' . (int) $editRoom['id'] : ''; ?>" class="form-block">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="<?php echo $editRoom !== null ? 'speichern' : 'anlegen'; ?>">
  <?php if ($editRoom !== null): ?><input type="hidden" name="id" value="<?php echo (int) $editRoom['id']; ?>"><?php endif; ?>
  <label>Raum-Name (max. 100 Zeichen)
    <input type="text" name="name" maxlength="100" required placeholder="z. B. Allgemein, Zocker-Runde, Ankündigungen" value="<?php echo e((string) ($editRoom['name'] ?? '')); ?>">
  </label>
  <label>Beschreibung / Thema (optional, max. 255 Zeichen)
    <input type="text" name="beschreibung" maxlength="255" placeholder="Worum geht es in diesem Raum?" value="<?php echo e((string) ($editRoom['description'] ?? '')); ?>">
  </label>
  <label>Symbol (Emoji)
    <input type="text" name="icon" maxlength="16" placeholder="💬" value="<?php echo e((string) ($editRoom['icon'] ?? '💬')); ?>" style="max-width:120px;">
  </label>
  <label style="display:block;">
    <input type="checkbox" name="oeffentlich" value="1"<?php echo !empty($editRoom['is_public']) ? ' checked' : ''; ?> style="width:auto;">
    Öffentlich — jedes Mitglied kann in der Chat-App beitreten (sonst nur eingeladene Mitglieder)
  </label>
  <?php if ($editRoom === null): ?>
  <label>Raum-Admin / Besitzer (optional — sonst erstes ausgewähltes Mitglied)
    <select name="besitzer">
      <option value="0">— automatisch —</option>
      <?php foreach ($members as $m): ?>
      <option value="<?php echo (int) $m['id']; ?>"><?php echo e((string) $m['display_name']); ?> (@<?php echo e((string) $m['username']); ?>)</option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php endif; ?>
  <label>Mitglieder einladen (Suche filtert die Liste)
    <input type="search" id="raumMitgliederSuche" placeholder="Name oder Benutzername …" autocomplete="off">
  </label>
  <div id="raumMitgliederListe" style="max-height:260px;overflow:auto;border:1px solid var(--line,#ddd);border-radius:12px;padding:10px;">
    <?php if ($members === []): ?>
    <p class="muted">Keine aktiven Mitglieder gefunden.</p>
    <?php endif; ?>
    <?php foreach ($members as $m): ?>
    <label class="raum-mitglied" data-suche="<?php echo e(mb_strtolower((string) $m['display_name'] . ' ' . (string) $m['username'])); ?>" style="display:block;padding:3px 0;">
      <input type="checkbox" name="mitglieder[]" value="<?php echo (int) $m['id']; ?>"<?php echo in_array((int) $m['id'], $editMemberIds, true) ? ' checked' : ''; ?> style="width:auto;">
      <?php echo e((string) $m['display_name']); ?> <span class="muted small">@<?php echo e((string) $m['username']); ?><?php echo ($m['role'] ?? '') !== 'member' ? ' · ' . e((string) $m['role']) : ''; ?></span>
    </label>
    <?php endforeach; ?>
  </div>
  <p>
    <button class="btn" type="submit"><?php echo $editRoom !== null ? 'Raum speichern' : 'Raum anlegen'; ?></button>
    <?php if ($editRoom !== null): ?><a class="btn btn-ghost" href="chat-raeume.php">Abbrechen</a><?php endif; ?>
  </p>
</form>
<script>
(function () {
  var suche = document.getElementById('raumMitgliederSuche');
  if (!suche) return;
  suche.addEventListener('input', function () {
    var q = suche.value.trim().toLowerCase();
    document.querySelectorAll('.raum-mitglied').forEach(function (el) {
      el.style.display = (!q || el.dataset.suche.indexOf(q) !== -1) ? 'block' : 'none';
    });
  });
})();
</script>

<h2>Alle Räume (<?php echo count($rooms); ?>)</h2>
<?php if ($rooms === []): ?>
<p class="muted">Noch keine Räume — lege oben den ersten an.</p>
<?php else: ?>
<input type="search" class="table-search" placeholder="In Tabelle suchen …" aria-label="In Tabelle suchen">
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Raum</th><th>Mitglieder</th><th>Nachrichten</th><th>Besitzer</th><th>Angelegt</th><th>Sichtbarkeit</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rooms as $r): ?>
<tr>
  <td><strong><?php echo e((string) ($r['icon'] ?? '💬')); ?> <?php echo e((string) $r['name']); ?></strong>
    <?php if (!empty($r['description'])): ?><br><span class="muted small"><?php echo e((string) $r['description']); ?></span><?php endif; ?>
    <?php if (!empty($r['created_by_admin'])): ?><br><span class="muted small">vom Admin angelegt</span><?php endif; ?></td>
  <td><?php echo (int) $r['member_count']; ?></td>
  <td><?php echo (int) $r['message_count']; ?></td>
  <td><?php echo $r['owner_name'] !== '' ? e((string) $r['owner_name']) . ' <span class="muted small">@' . e((string) $r['owner_username']) . '</span>' : '<span class="muted">—</span>'; ?></td>
  <td><?php echo e(formatDate((string) $r['created_at'])); ?></td>
  <td><?php echo !empty($r['is_public']) ? '🌍 Öffentlich (beitretbar)' : '🔒 Privat (Einladung)'; ?></td>
  <td>
    <a class="btn btn-small btn-ghost" href="../chat.php?chat=group:<?php echo (int) $r['id']; ?>" target="_blank" rel="noopener">Öffnen</a>
    <a class="btn btn-small btn-ghost" href="chat-raeume.php?bearbeiten=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <form method="post" action="chat-raeume.php" class="inline-form" onsubmit="return confirm('Raum „<?php echo e(addslashes((string) $r['name'])); ?>“ wirklich löschen? Alle Nachrichten darin werden gelöscht.');">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button class="btn btn-small btn-danger" type="submit">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php endif; ?>
<?php admin_page_end(); ?>
