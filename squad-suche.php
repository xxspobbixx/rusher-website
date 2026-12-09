<?php
// v4: Squad-Suche — Mitspieler gesucht. Nur für eingeloggte Mitglieder
// sichtbar und erstellbar. Einträge laufen ab (Ablaufdatum, Standard +7 Tage)
// und verschwinden danach automatisch aus der Liste.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
requireMemberLogin('Bitte einloggen, um die Squad-Suche zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Squad-Suche';
$active = 'squad';
$msg = '';
$error = '';
$pdo = getPDO();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'erstellen');
    if ($action === 'erstellen') {
        // v6.3: Berechtigung — Gruppe muss squad_search_post dürfen.
        if (!memberCan($me, 'squad_search_post')) {
            $error = memberCanError($me, 'squad_search_post');
        } else {
        $game = trim($_POST['spiel'] ?? '');
        $mode = (string) ($_POST['modus'] ?? 'casual');
        $note = trim($_POST['notiz'] ?? '');
        $days = (int) ($_POST['tage'] ?? 7);
        if (!in_array($mode, ['ranked', 'casual'], true)) {
            $mode = 'casual';
        }
        if ($days < 1 || $days > 30) {
            $days = 7;
        }
        if ($game === '' || mb_strlen($game) > 100) {
            $error = 'Bitte ein Spiel angeben (max. 100 Zeichen).';
        } elseif (mb_strlen($note) > 200) {
            $error = 'Die Notiz darf höchstens 200 Zeichen lang sein.';
        } else {
            $pdo->prepare('INSERT INTO {squad_search} (member_id, game, mode, note, expires_at) VALUES (:m, :g, :mode, :n, DATE_ADD(NOW(), INTERVAL :d DAY))')->execute([
                ':m' => (int) $me['id'], ':g' => $game, ':mode' => $mode, ':n' => $note, ':d' => $days,
            ]);
            $msg = 'Dein Squad-Suche-Eintrag ist live (läuft in ' . $days . ' Tagen ab).';
        }
        }
    } elseif ($action === 'loeschen') {
        $pdo->prepare('DELETE FROM {squad_search} WHERE id = :id AND member_id = :m')->execute([':id' => (int) ($_POST['id'] ?? 0), ':m' => (int) $me['id']]);
        $msg = 'Eintrag gelöscht.';
    }
}
$entries = getSquadSearchEntries();
// v6.5: Community-Squads verlinken auf die Detailseiten.
$squadList = [];
try {
    $squadList = getPDO()->query('SELECT s.*, m.display_name AS leader_display,'
        . ' (SELECT COUNT(*) FROM {squad_memberships} sm WHERE sm.squad_id = s.id) AS member_count'
        . ' FROM {squads} s JOIN {members} m ON m.id = s.created_by ORDER BY s.created_at DESC, s.id DESC LIMIT 12')->fetchAll();
} catch (Throwable $ex) {
    $squadList = [];
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Squad · Nur für Mitglieder</p>
    <h1>Squad-Suche</h1>
    <p class="muted">Mitspieler gesucht? Eintrag anlegen — Spiel, Modus (Ranked / Casual), Ablaufdatum. Abgelaufene Einträge verschwinden automatisch.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <form method="post" action="squad-suche.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="erstellen">
      <label>Spiel *
        <input type="text" name="spiel" maxlength="100" required placeholder="z. B. Valorant">
      </label>
      <label>Modus
        <select name="modus">
          <option value="casual">Casual</option>
          <option value="ranked">Ranked</option>
        </select>
      </label>
      <label>Notiz (optional, max. 200 Zeichen)
        <input type="text" name="notiz" maxlength="200" placeholder="z. B. Abends ab 19 Uhr, Mikro vorhanden">
      </label>
      <label>Läuft ab in (Tage)
        <select name="tage">
          <option value="3">3 Tage</option>
          <option value="7" selected>7 Tage</option>
          <option value="14">14 Tage</option>
          <option value="30">30 Tage</option>
        </select>
      </label>
      <button class="btn" type="submit">Eintrag erstellen</button>
    </form>
    <h2>Community-Squads</h2>
    <?php if ($squadList === []): ?>
      <p class="muted">Noch keine Squads — <a href="squads.php">leg den ersten an!</a></p>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($squadList as $sq): ?>
          <article class="card">
            <p class="eyebrow"><?php echo $sq['game'] !== '' ? e($sq['game']) : 'Community-Squad'; ?> · <?php echo (int) $sq['member_count']; ?> Mitglieder</p>
            <h3><a href="squad-detail.php?id=<?php echo (int) $sq['id']; ?>"><?php echo e($sq['name']); ?></a></h3>
            <p class="muted small">Geleitet von <?php echo e($sq['leader_display']); ?></p>
            <a href="squad-detail.php?id=<?php echo (int) $sq['id']; ?>">Squad ansehen →</a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <h2>Aktuelle Einträge (<?php echo count($entries); ?>)</h2>
    <?php if ($entries === []): ?>
      <p class="muted">Keine aktiven Einträge — leg den ersten an!</p>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($entries as $en): ?>
          <article class="card">
            <p class="eyebrow"><?php echo e($en['mode'] === 'ranked' ? 'Ranked' : 'Casual'); ?> · läuft ab <?php echo e(formatDate($en['expires_at'])); ?></p>
            <h3><?php echo e($en['game']); ?></h3>
            <?php if (!empty($en['note'])): ?><p><?php echo e($en['note']); ?></p><?php endif; ?>
            <p class="muted small">von <a href="profil.php?user=<?php echo urlencode((string) $en['username']); ?>"><?php echo e($en['display_name']); ?></a></p>
            <?php if ((int) $en['member_id'] === (int) $me['id']): ?>
              <form method="post" action="squad-suche.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="loeschen">
                <input type="hidden" name="id" value="<?php echo (int) $en['id']; ?>">
                <button class="link-danger" type="submit">Eintrag löschen</button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
