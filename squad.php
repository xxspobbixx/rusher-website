<?php
// Gruppe / Team-Seite.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php'; // v7.0: LFG-Board
$squadLoggedIn = isMemberLoggedIn();
if (!$squadLoggedIn && !isAreaPublic('squad_public')) {
    requireMemberLogin('Bitte einloggen, um den Gruppe zu sehen.');
}
$pageTitle = 'Gruppe';
$active = 'squad';
$members = getGruppeMembers();
// v6.5: Community-Gruppen (eigene Gruppen der Mitglieder, Detailseiten).
$communityGruppen = [];
try {
    $communityGruppen = getPDO()->query('SELECT s.*, m.username AS leader_username, m.display_name AS leader_display,'
        . ' (SELECT COUNT(*) FROM {squad_memberships} sm WHERE sm.squad_id = s.id) AS member_count'
        . ' FROM {squads} s JOIN {members} m ON m.id = s.created_by ORDER BY s.created_at DESC, s.id DESC LIMIT 12')->fetchAll();
} catch (Throwable $ex) {
    $communityGruppen = [];
}
// v7.0: LFG-Board (Looking for Group) — 30-Minuten-Ablauf, feste Gruppen bleiben.
$lfgMsg = '';
$lfgError = '';
if ($squadLoggedIn) {
    $lfgMe = currentMember();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'lfg_erstellen' && $lfgMe !== null) {
        csrf_check();
        if (!memberCan($lfgMe, 'lfg_post')) {
            $lfgError = memberCanError($lfgMe, 'lfg_post');
        } else {
            $res = v70CreateLfg((int) $lfgMe['id'], $_POST);
            if ($res['ok']) { $lfgMsg = $res['msg']; } else { $lfgError = $res['error']; }
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'lfg_schliessen' && $lfgMe !== null) {
        csrf_check();
        $pdo = getPDO();
        $pdo->prepare("UPDATE {lfg_posts} SET status = 'closed' WHERE id = :id AND member_id = :m")->execute([':id' => (int) ($_POST['lfg_id'] ?? 0), ':m' => (int) $lfgMe['id']]);
        $lfgMsg = 'LFG-Eintrag geschlossen.';
    }
}
$lfgPosts = $squadLoggedIn ? v70ActiveLfgPosts() : [];
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Gruppe · Team</p>
    <h1>Mit wem ich zocke und baue.</h1>
    <p class="muted">Die Leute aus meiner Community und meinem Team.</p>
    <?php if ($lfgMsg !== ''): ?><p class="alert"><?php echo e($lfgMsg); ?></p><?php endif; ?>
    <?php if ($lfgError !== ''): ?><p class="alert alert-error"><?php echo e($lfgError); ?></p><?php endif; ?>
    <?php if ($squadLoggedIn): ?>
      <h2>Looking for Group (LFG)</h2>
      <p class="muted">Suche Mitspieler für die nächsten 30 Minuten — Einträge laufen automatisch ab. Feste Gruppen bleiben wie bisher unten.</p>
      <form method="post" action="squad.php" class="form-block">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
        <input type="hidden" name="action" value="lfg_erstellen">
        <label>Spiel
          <select name="game" required>
            <?php foreach (v70LfgGames() as $g): ?><option><?php echo e($g); ?></option><?php endforeach; ?>
          </select>
        </label>
        <label>Modus
          <select name="mode" required>
            <option>Ranked</option>
            <option selected>Casual</option>
            <option>Turnier</option>
          </select>
        </label>
        <label>Gruppengröße (1–4)
          <input type="number" name="size" min="1" max="4" value="2" required>
        </label>
        <label>Skill (z. B. Gold, Diamant, Anfänger)
          <input type="text" name="skill" maxlength="50" placeholder="Dein Skill-Level">
        </label>
        <label class="check"><input type="checkbox" name="mic" value="1"> Mikro vorhanden</label>
        <label>Region
          <input type="text" name="region" maxlength="50" placeholder="z. B. EU, DE">
        </label>
        <label>Notiz (max. 200 Zeichen)
          <input type="text" name="note" maxlength="200" placeholder="z. B. Nur entspannte Runden">
        </label>
        <button class="btn" type="submit">Suche als Owner starten</button>
      </form>
      <?php if ($lfgPosts === []): ?>
        <p class="muted">Gerade sucht niemand — starte oben die erste Suche!</p>
      <?php else: ?>
        <ul class="news-list">
          <?php foreach ($lfgPosts as $lfg): ?>
            <li>
              <strong><?php echo e((string) $lfg['game']); ?></strong> · <?php echo e((string) $lfg['mode']); ?> · <?php echo (int) $lfg['size']; ?> Spieler
              · <?php echo !empty($lfg['skill']) ? 'Skill: ' . e((string) $lfg['skill']) . ' · ' : ''; ?><?php echo !empty($lfg['mic']) ? '🎤 Mikro · ' : ''; ?><?php echo !empty($lfg['region']) ? e((string) $lfg['region']) . ' · ' : ''; ?>
              von <a href="profil.php?user=<?php echo urlencode((string) $lfg['username']); ?>"><?php echo e($lfg['display_name']); ?></a>
              <span class="muted small">· läuft <?php echo e(date('H:i', strtotime((string) $lfg['expires_at']))); ?> Uhr ab</span>
              <?php if (!empty($lfg['note'])): ?><br><span class="muted small"><?php echo e((string) $lfg['note']); ?></span><?php endif; ?>
              <?php if ($lfgMe !== null && (int) $lfg['member_id'] === (int) $lfgMe['id']): ?>
                <form method="post" action="squad.php" class="inline-form">
                  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                  <input type="hidden" name="action" value="lfg_schliessen">
                  <input type="hidden" name="lfg_id" value="<?php echo (int) $lfg['id']; ?>">
                  <button class="link-danger" type="submit">Schließen</button>
                </form>
              <?php else: ?>
                <a class="btn btn-small" href="chat.php?mit=<?php echo urlencode((string) $lfg['username']); ?>">Anschreiben →</a>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($squadLoggedIn): ?>
      <h2>Community-Gruppen</h2>
      <?php if ($communityGruppen === []): ?>
        <p class="muted">Noch keine Community-Gruppen — <a href="gruppen.php">leg den ersten an!</a></p>
      <?php else: ?>
        <div class="cards">
          <?php foreach ($communityGruppen as $sq): ?>
            <article class="card">
              <p class="eyebrow"><?php echo $sq['game'] !== '' ? e($sq['game']) : 'Community-Gruppe'; ?> · <?php echo (int) $sq['member_count']; ?> Mitglieder</p>
              <h3><a href="gruppe.php?id=<?php echo (int) $sq['id']; ?>"><?php echo e($sq['name']); ?></a></h3>
              <p class="muted small">Geleitet von <?php echo e($sq['leader_display']); ?></p>
              <a href="gruppe.php?id=<?php echo (int) $sq['id']; ?>">Gruppe ansehen →</a>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <p><a class="btn" href="gruppen.php">Alle Gruppen ansehen →</a></p>
    <?php endif; ?>
    <h2>Team</h2>
    <?php if ($members === []): ?>
      <p class="muted">Noch keine Team-Mitglieder eingetragen.</p>
    <?php else: ?>
      <div class="cards">
        <?php foreach ($members as $m): ?>
          <article class="card">
            <div class="card-icon">♥</div>
            <h3><?php echo e($m['name']); ?></h3>
            <p class="eyebrow"><?php echo e($m['role']); ?><?php echo $m['game'] !== '' ? ' · ' . e($m['game']) : ''; ?></p>
            <p><?php echo e($m['description']); ?></p>
            <?php if ($squadLoggedIn && !empty($m['url'])): ?><a href="<?php echo e($m['url']); ?>" target="_blank" rel="noopener">Profil ↗</a><?php elseif (!$squadLoggedIn): ?><span class="muted small">Links nur für Mitglieder — <a href="login.php">einloggen</a>.</span><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
