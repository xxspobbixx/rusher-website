<?php
// v6.5: Eigene Squad-Seite — Beschreibung, Mitgliederliste, Squad-Wall
// (Beiträge der Squad, eigene Tabelle `squad_posts` — bewusst getrennt von
// `wall_posts`, damit Squad-Beiträge nur auf der Squad-Seite und in
// „Was ist neu" auftauchen und beim Löschen eines Squads sauber
// mitgelöscht werden). Beitreten/Verlassen mit Berechtigung 'squad_join'.
// Nur eingeloggte Mitglieder. Der Admin kann Squads in admin/squad.php
// bearbeiten/löschen.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.4.1: v70CheckBadges() nach Squad-Beitritt
require_once __DIR__ . '/includes/link_security.php';
requireMemberLogin('Bitte einloggen, um Squads zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pdo = getPDO();
$msg = '';
$error = '';
$squadId = (int) ($_GET['id'] ?? 0);
$squad = null;
try {
    $stmt = $pdo->prepare('SELECT s.*, m.username AS leader_username, m.display_name AS leader_display FROM {squads} s JOIN {members} m ON m.id = s.created_by WHERE s.id = :id LIMIT 1');
    $stmt->execute([':id' => $squadId]);
    $squad = $stmt->fetch();
} catch (Throwable $ex) {
    $squad = false;
}
if ($squad === false || $squad === null) {
    $pageTitle = 'Squad nicht gefunden';
    $active = 'members';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><h1>Squad nicht gefunden</h1><p class="muted">Diesen Squad gibt es nicht (mehr). <a href="squads.php">Alle Squads ansehen →</a></p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$pageTitle = $squad['name'];
$active = 'members';

$isMember = false;
$myRole = '';
try {
    $stmt = $pdo->prepare('SELECT role FROM {squad_memberships} WHERE squad_id = :s AND member_id = :m LIMIT 1');
    $stmt->execute([':s' => $squadId, ':m' => (int) $me['id']]);
    $row = $stmt->fetch();
    if ($row !== false) {
        $isMember = true;
        $myRole = (string) $row['role'];
    }
} catch (Throwable $ex) {
}
$isLeader = $isMember && ($myRole === 'leader' || (int) $squad['created_by'] === (int) $me['id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'beitreten') {
        if (!memberCan($me, 'squad_join')) {
            $error = memberCanError($me, 'squad_join');
        } elseif ($isMember) {
            $error = 'Du bist schon Mitglied in diesem Squad.';
        } else {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM {squad_memberships} WHERE squad_id = ' . $squadId)->fetchColumn();
            if ((int) $squad['max_members'] > 0 && $count >= (int) $squad['max_members']) {
                $error = 'Dieser Squad ist voll (max. ' . (int) $squad['max_members'] . ' Mitglieder).';
            } else {
                $pdo->prepare("INSERT INTO {squad_memberships} (squad_id, member_id, role) VALUES (:s, :m, 'member')")
                    ->execute([':s' => $squadId, ':m' => (int) $me['id']]);
                $isMember = true;
                $msg = 'Willkommen im Squad „' . $squad['name'] . '"!';
                // v7.4.1: Badge-Prüfung (Badge „Teamplayer" +25).
                if (function_exists('v70CheckBadges')) {
                    v70CheckBadges((int) $me['id']);
                }
            }
        }
    } elseif ($action === 'verlassen') {
        if (!$isMember) {
            $error = 'Du bist kein Mitglied in diesem Squad.';
        } elseif ($isLeader) {
            $error = 'Als Squad-Leiter kannst du nicht austreten — bitte den Admin, den Squad zu löschen oder die Leitung zu übergeben.';
        } else {
            $pdo->prepare('DELETE FROM {squad_memberships} WHERE squad_id = :s AND member_id = :m')
                ->execute([':s' => $squadId, ':m' => (int) $me['id']]);
            $isMember = false;
            $msg = 'Du hast den Squad verlassen.';
        }
    } elseif ($action === 'posten') {
        $text = trim((string) ($_POST['beitrag'] ?? ''));
        if (!$isMember) {
            $error = 'Nur Squad-Mitglieder können hier posten. Bitte zuerst beitreten.';
        } elseif ($text === '' || mb_strlen($text) > 500) {
            $error = 'Der Beitrag darf nicht leer sein und höchstens 500 Zeichen lang.';
        } elseif (!floodCheck('squad_post', 'member:' . (int) $me['id'], 10, 1)) {
            $error = 'Bitte warte 10 Sekunden, bevor du den nächsten Beitrag schreibst.';
        } else {
            $linkCheck = linkCheckText($text, (int) $me['id'], 'wall');
            if (!$linkCheck['ok']) {
                $error = 'Dieser Link ist nicht erlaubt: ' . $linkCheck['domain'];
            } else {
                $pdo->prepare('INSERT INTO {squad_posts} (squad_id, member_id, content) VALUES (:s, :m, :c)')
                    ->execute([':s' => $squadId, ':m' => (int) $me['id'], ':c' => $text]);
                $msg = 'Beitrag im Squad gepostet!';
            }
        }
    } elseif ($action === 'beitrag_loeschen') {
        $postId = (int) ($_POST['post_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM {squad_posts} WHERE id = :id AND squad_id = :s LIMIT 1');
        $stmt->execute([':id' => $postId, ':s' => $squadId]);
        $post = $stmt->fetch();
        if ($post !== false && ((int) $post['member_id'] === (int) $me['id'] || $isLeader || isGroupModerator($me))) {
            $pdo->prepare('DELETE FROM {squad_posts} WHERE id = :id')->execute([':id' => $postId]);
            $msg = 'Beitrag gelöscht.';
        }
    }
}

$members = [];
try {
    $stmt = $pdo->prepare("SELECT sm.*, m.username, m.display_name, m.points, m.group_id, m.role FROM {squad_memberships} sm JOIN {members} m ON m.id = sm.member_id WHERE sm.squad_id = :s AND m.status = 'active' ORDER BY sm.role DESC, sm.joined_at ASC");
    $stmt->execute([':s' => $squadId]);
    $members = $stmt->fetchAll();
} catch (Throwable $ex) {
}
$posts = [];
try {
    $stmt = $pdo->prepare('SELECT sp.*, m.username, m.display_name, m.points, m.group_id, m.role FROM {squad_posts} sp JOIN {members} m ON m.id = sp.member_id WHERE sp.squad_id = :s AND m.status = \'active\' ORDER BY sp.created_at DESC, sp.id DESC LIMIT 30');
    $stmt->execute([':s' => $squadId]);
    $posts = $stmt->fetchAll();
} catch (Throwable $ex) {
}
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Squad · Nur für Mitglieder</p>
    <h1><?php echo e($squad['name']); ?></h1>
    <p class="muted"><?php echo $squad['game'] !== '' ? 'Spiel: <strong>' . e($squad['game']) . '</strong> · ' : ''; ?>Geleitet von <a href="profil.php?user=<?php echo urlencode((string) $squad['leader_username']); ?>"><?php echo e($squad['leader_display']); ?></a> · seit <?php echo e(formatDate($squad['created_at'])); ?><?php echo (int) $squad['max_members'] > 0 ? ' · max. ' . (int) $squad['max_members'] . ' Mitglieder' : ''; ?></p>
    <?php if (!empty($squad['description'])): ?><p><?php echo nl2br(e((string) $squad['description'])); ?></p><?php endif; ?>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>
    <p>
      <a href="squads.php">← Alle Squads</a> ·
      <a href="squad-suche.php">Squad-Suche</a>
    </p>
    <?php if ($isMember): ?>
      <?php if (!$isLeader): ?>
        <form method="post" action="squad-detail.php?id=<?php echo $squadId; ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="verlassen">
          <button class="btn btn-ghost" type="submit">Squad verlassen</button>
        </form>
      <?php else: ?>
        <p class="muted small">Du leitest diesen Squad.</p>
      <?php endif; ?>
    <?php else: ?>
      <?php if (memberCan($me, 'squad_join')): ?>
        <form method="post" action="squad-detail.php?id=<?php echo $squadId; ?>" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="beitreten">
          <button class="btn" type="submit">Squad beitreten</button>
        </form>
      <?php else: ?>
        <p class="alert alert-error"><?php echo e(memberCanError($me, 'squad_join')); ?></p>
      <?php endif; ?>
    <?php endif; ?>

    <h2>Mitglieder (<?php echo count($members); ?>)</h2>
    <?php if ($members === []): ?>
      <p class="muted">Noch keine Mitglieder.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($members as $m): ?>
          <li>
            <strong><a href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>"><?php echo e($m['display_name']); ?></a></strong>
            <?php echo groupBadgeHtml($m); ?> <?php echo levelBadgeHtml((int) ($m['points'] ?? 0)); ?>
            <span class="muted small"><?php echo $m['role'] === 'leader' ? 'Leiter' : 'Mitglied'; ?> · dabei seit <?php echo e(formatDate($m['joined_at'])); ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2>Squad-Wall</h2>
    <?php if ($isMember): ?>
      <form method="post" action="squad-detail.php?id=<?php echo $squadId; ?>" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="posten">
        <label>Beitrag für den Squad (max. 500 Zeichen)
          <textarea name="beitrag" rows="3" maxlength="500" required placeholder="Was gibt's Neues im Squad?"></textarea>
        </label>
        <button class="btn" type="submit">Posten</button>
      </form>
    <?php else: ?>
      <p class="muted">Nur Squad-Mitglieder können hier posten. <a href="squads.php">Squad beitreten</a> — oben auf dieser Seite.</p>
    <?php endif; ?>
    <?php if ($posts === []): ?>
      <p class="muted">Noch keine Beiträge im Squad.</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($posts as $p): ?>
          <li>
            <strong><a href="profil.php?user=<?php echo urlencode((string) $p['username']); ?>"><?php echo e($p['display_name']); ?></a></strong>
            <?php echo groupBadgeHtml($p); ?> <?php echo levelBadgeHtml((int) ($p['points'] ?? 0)); ?>
            <span class="muted small"><?php echo e(formatDate($p['created_at'])); ?> · <?php echo date('H:i', strtotime((string) $p['created_at'])); ?> Uhr</span>
            <p><?php echo nl2br(linkifyPlainText((string) $p['content'])); ?></p>
            <?php if ((int) $p['member_id'] === (int) $me['id'] || $isLeader || isGroupModerator($me)): ?>
              <form method="post" action="squad-detail.php?id=<?php echo $squadId; ?>" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="beitrag_loeschen">
                <input type="hidden" name="post_id" value="<?php echo (int) $p['id']; ?>">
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
