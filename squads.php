<?php
// v6.5: Community-Squads — Liste + Squad erstellen (nur eingeloggte Mitglieder).
// Hinweis: Das ist NICHT die Team-Seite squad.php (Tabelle `squad_members`,
// vom Admin gepflegt), sondern eigene Squads der Mitglieder (Tabellen
// `squads`, `squad_memberships`, `squad_posts`). Erstellen braucht die
// Berechtigung 'squad_create', Beitreten 'squad_join'.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.4.1: v70CheckBadges() nach Squad-Erstellung
requireMemberLogin('Bitte einloggen, um die Squads zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Squads';
$active = 'members';
$pdo = getPDO();
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'erstellen') {
        if (!memberCan($me, 'squad_create')) {
            $error = memberCanError($me, 'squad_create');
        } else {
            $name = trim((string) ($_POST['name'] ?? ''));
            $game = trim((string) ($_POST['spiel'] ?? ''));
            $desc = trim((string) ($_POST['beschreibung'] ?? ''));
            $max = (int) ($_POST['max_mitglieder'] ?? 0);
            if ($name === '' || mb_strlen($name) > 100) {
                $error = 'Bitte einen Squad-Namen angeben (max. 100 Zeichen).';
            } elseif (mb_strlen($game) > 100) {
                $error = 'Das Spiel darf höchstens 100 Zeichen lang sein.';
            } elseif (mb_strlen($desc) > 1000) {
                $error = 'Die Beschreibung darf höchstens 1000 Zeichen lang sein.';
            } elseif ($max < 0 || $max > 100) {
                $error = 'Max. Mitglieder: 0 = unbegrenzt, sonst 1–100.';
            } elseif (!floodCheck('squad_erstellen', 'member:' . (int) $me['id'], 60, 1)) {
                $error = 'Bitte warte eine Minute, bevor du den nächsten Squad erstellst.';
            } else {
                $pdo->prepare('INSERT INTO {squads} (name, game, description, created_by, max_members) VALUES (:n, :g, :d, :c, :m)')
                    ->execute([':n' => $name, ':g' => $game, ':d' => $desc, ':c' => (int) $me['id'], ':m' => $max]);
                $squadId = (int) $pdo->lastInsertId();
                $pdo->prepare("INSERT INTO {squad_memberships} (squad_id, member_id, role) VALUES (:s, :m, 'leader')")
                    ->execute([':s' => $squadId, ':m' => (int) $me['id']]);
                // v7.4.1: Badge-Prüfung (Badge „Teamplayer" +25).
                if (function_exists('v70CheckBadges')) {
                    v70CheckBadges((int) $me['id']);
                }
                header('Location: squad-detail.php?id=' . $squadId);
                exit;
            }
        }
    }
}

$squads = [];
try {
    $squads = $pdo->query('SELECT s.*, m.username AS leader_username, m.display_name AS leader_display,'
        . ' (SELECT COUNT(*) FROM {squad_memberships} sm WHERE sm.squad_id = s.id) AS member_count'
        . ' FROM {squads} s JOIN {members} m ON m.id = s.created_by ORDER BY s.created_at DESC, s.id DESC')->fetchAll();
} catch (Throwable $ex) {
    $squads = [];
}
$mySquads = [];
try {
    $stmt = $pdo->prepare('SELECT squad_id FROM {squad_memberships} WHERE member_id = :m');
    $stmt->execute([':m' => (int) $me['id']]);
    $mySquads = array_map('intval', array_column($stmt->fetchAll(), 'squad_id'));
} catch (Throwable $ex) {
    $mySquads = [];
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Community · Nur für Mitglieder</p>
    <h1>Squads</h1>
    <p class="muted">Eigene Squads der Community — mit eigener Seite, Mitgliederliste und Squad-Wall. Die Team-Seite des Admins steht weiterhin unter <a href="squad.php">Squad</a>.</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <?php if (memberCan($me, 'squad_create')): ?>
    <form method="post" action="squads.php" class="form-block">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="erstellen">
      <label>Squad-Name *
        <input type="text" name="name" maxlength="100" required placeholder="z. B. Nachtschicht-Squad">
      </label>
      <label>Spiel
        <input type="text" name="spiel" maxlength="100" placeholder="z. B. Valorant">
      </label>
      <label>Beschreibung (max. 1000 Zeichen)
        <textarea name="beschreibung" rows="3" maxlength="1000" placeholder="Worum geht es in eurem Squad?"></textarea>
      </label>
      <label>Max. Mitglieder (0 = unbegrenzt)
        <input type="number" name="max_mitglieder" min="0" max="100" value="0">
      </label>
      <button class="btn" type="submit">Squad erstellen</button>
    </form>
    <?php else: ?>
      <p class="alert alert-error"><?php echo e(memberCanError($me, 'squad_create')); ?></p>
    <?php endif; ?>

    <h2>Alle Squads (<?php echo count($squads); ?>)</h2>
    <?php if ($squads === []): ?>
      <p class="muted">Noch keine Squads — leg den ersten an!</p>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($squads as $sq): ?>
          <article class="card">
            <p class="eyebrow"><?php echo $sq['game'] !== '' ? e($sq['game']) : 'Community-Squad'; ?> · <?php echo (int) $sq['member_count']; ?> <?php echo (int) $sq['member_count'] === 1 ? 'Mitglied' : 'Mitglieder'; ?><?php echo (int) $sq['max_members'] > 0 ? ' (max. ' . (int) $sq['max_members'] . ')' : ''; ?></p>
            <h3><a href="squad-detail.php?id=<?php echo (int) $sq['id']; ?>"><?php echo e($sq['name']); ?></a></h3>
            <?php if (!empty($sq['description'])): ?><p><?php echo e(mb_strlen((string) $sq['description']) > 200 ? mb_substr((string) $sq['description'], 0, 197) . '…' : (string) $sq['description']); ?></p><?php endif; ?>
            <p class="muted small">Geleitet von <a href="profil.php?user=<?php echo urlencode((string) $sq['leader_username']); ?>"><?php echo e($sq['leader_display']); ?></a> · seit <?php echo e(formatDate($sq['created_at'])); ?><?php echo in_array((int) $sq['id'], $mySquads, true) ? ' · <strong>Du bist dabei</strong>' : ''; ?></p>
            <a href="squad-detail.php?id=<?php echo (int) $sq['id']; ?>">Squad ansehen →</a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
