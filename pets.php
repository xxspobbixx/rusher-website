<?php
// v7.0: Haustiere — 8 Haustiere mit Seltenheit, aktives Haustier neben dem
// Avatar mit Punkte-Bonus (+2/+5/+10/+15 %), füttern und leveln (Futter
// kostet 10 Punkte, +20 XP, Levelaufstieg je 100 XP). Nur Mitglieder.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/gamification.php';
requireMemberLogin('Bitte einloggen, um die Haustiere zu sehen.');
$me = currentMember();
if ($me === null) {
    header('Location: login.php');
    exit;
}
$pageTitle = 'Haustiere';
$active = 'members';
$pageCss = ['assets/css/pets.css'];
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'adoptieren') {
        $res = v70AdoptPet((int) $me['id'], (int) ($_POST['pet_id'] ?? 0));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'fuettern') {
        $res = v70FeedPet((int) $me['id'], (int) ($_POST['member_pet_id'] ?? 0));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    } elseif ($action === 'aktivieren') {
        $res = v70SetActivePet((int) $me['id'], (int) ($_POST['member_pet_id'] ?? 0));
        if ($res['ok']) {
            $msg = $res['msg'];
        } else {
            $error = $res['error'];
        }
    }
}
$pets = v70AllPets();
$mine = v70MyPets((int) $me['id']);
$ownedIds = array_column($mine, 'pet_id');
$activePet = v70ActivePet((int) $me['id']);
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">Gamification · Nur für Mitglieder</p>
    <h1>Haustiere</h1>
    <p class="muted">Dein Guthaben: <strong><?php echo (int) ($me['points'] ?? 0); ?> Punkte</strong> · Aktives Haustier: <strong><?php echo $activePet !== null ? e((string) $activePet['emoji'] . ' ' . $activePet['name'] . ' (Level ' . (int) $activePet['level'] . ', +' . (int) $activePet['bonus_percent'] . '% Punkte-Bonus)') : 'keines'; ?></strong> · Futter kostet 10 Punkte (+20 XP, Levelaufstieg je 100 XP).</p>
    <?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

    <h2>Alle Haustiere (8)</h2>
    <div class="cards">
      <?php foreach ($pets as $pet): ?>
        <?php $owned = in_array((int) $pet['id'], $ownedIds, true); ?>
        <article class="card">
          <div class="card-icon"><?php echo petAnimHtml((string) $pet['emoji'], (string) $pet['slug'], 'lg'); ?></div>
          <h3><?php echo e((string) $pet['name']); ?></h3>
          <p class="eyebrow"><?php echo e((string) $pet['rarity']); ?> · +<?php echo (int) $pet['bonus_percent']; ?>% Punkte-Bonus · <?php echo (int) $pet['price'] === 0 ? 'gratis' : (int) $pet['price'] . ' Punkte'; ?></p>
          <p class="muted small"><?php echo e((string) $pet['description']); ?></p>
          <?php if (!$owned): ?>
            <form method="post" action="pets.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="adoptieren">
              <input type="hidden" name="pet_id" value="<?php echo (int) $pet['id']; ?>">
              <button class="btn btn-small" type="submit"<?php echo (int) ($me['points'] ?? 0) < (int) $pet['price'] ? ' disabled' : ''; ?>>Adoptieren</button>
            </form>
          <?php else: ?><p class="muted small">Bereits adoptiert ✓</p><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>

    <h2>Deine Haustiere</h2>
    <?php if ($mine === []): ?>
      <p class="muted">Noch keine Haustiere — adoptiere oben dein erstes (der Hund ist gratis).</p>
    <?php else: ?>
      <ul class="news-list">
        <?php foreach ($mine as $mp): ?>
          <li>
            <?php echo petAnimHtml((string) $mp['emoji'], (string) ($mp['slug'] ?? ''), 'md'); ?> <strong><?php echo e((string) $mp['name']); ?></strong> · <?php echo e((string) $mp['rarity']); ?> · Level <?php echo (int) $mp['level']; ?> · <?php echo (int) $mp['xp']; ?>/100 XP · +<?php echo (int) $mp['bonus_percent']; ?>% Bonus
            <?php if ((int) $mp['is_active'] === 1): ?><span class="badge-repost">AKTIV</span><?php endif; ?>
            <form method="post" action="pets.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
              <input type="hidden" name="action" value="fuettern">
              <input type="hidden" name="member_pet_id" value="<?php echo (int) $mp['id']; ?>">
              <button class="btn btn-small" type="submit">Füttern (10 Punkte)</button>
            </form>
            <?php if ((int) $mp['is_active'] !== 1): ?>
              <form method="post" action="pets.php" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="action" value="aktivieren">
                <input type="hidden" name="member_pet_id" value="<?php echo (int) $mp['id']; ?>">
                <button class="btn btn-small btn-ghost" type="submit">Als aktiv setzen</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p><a href="shop.php">Punkte-Shop →</a> · <a href="rad.php">Glücksrad →</a> · <a href="games.php">Mini-Spiele →</a></p>
  </div>
</section>
<script src="<?php echo e(asset('assets/js/pets.js')); ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
