<?php
// v4: Mitgliederliste — standardmäßig NUR EINGELOGGT (members_public = 0).
// Admin kann sie in admin/einstellungen.php öffentlich schalten.
// Nur aktive Mitglieder mit sichtbarem Profil (nicht 'private').
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
require_once __DIR__ . '/includes/profile_settings.php';
requireMemberArea('members_public', 'die Mitgliederliste');
// v6.3: Berechtigung — Gruppe muss members_list_view dürfen (gilt nur für
// eingeloggte Mitglieder; Gäste regelt members_public oben).
$listViewer = currentMember();
if ($listViewer !== null && !memberCan($listViewer, 'members_list_view')) {
    $pageTitle = 'Mitglieder';
    $active = 'members';
    include __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container narrow"><h1>Mitgliederliste</h1><p class="alert alert-error">' . e(memberCanError($listViewer, 'members_list_view')) . '</p></div></section>';
    include __DIR__ . '/includes/footer.php';
    exit;
}
$pageTitle = 'Mitglieder';
$active = 'members';
$perPage = 12;
$page = max(1, (int) ($_GET['seite'] ?? 1));
$q = trim((string) ($_GET['q'] ?? ''));
$role = (string) ($_GET['rolle'] ?? '');
if (!in_array($role, ['member', 'moderator', 'admin'], true)) {
    $role = '';
}
$sort = (string) ($_GET['sort'] ?? 'neueste');
if (!in_array($sort, ['neueste', 'name'], true)) {
    $sort = 'neueste';
}
$pdo = getPDO();
$where = ["status = 'active'", 'is_public = 1', "(profile_visibility IS NULL OR profile_visibility <> 'private')"];
$params = [];
if ($q !== '') {
    $where[] = '(username LIKE :q1 OR display_name LIKE :q2)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
}
if ($role !== '') {
    $where[] = 'role = :role';
    $params[':role'] = $role;
}
$whereSql = implode(' AND ', $where);
$stmt = $pdo->prepare('SELECT COUNT(*) FROM {members} WHERE ' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
if ($page > $pages) {
    $page = $pages;
}
$offset = ($page - 1) * $perPage;
$order = $sort === 'name' ? 'display_name ASC, username ASC' : 'created_at DESC, id DESC';
$stmt = $pdo->prepare('SELECT * FROM {members} WHERE ' . $whereSql . ' ORDER BY ' . $order . ' LIMIT :lim OFFSET :off');
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$members = $stmt->fetchAll(); if($listViewer!==null)$members=array_values(array_filter($members,fn($m)=>(int)$m['id']===(int)$listViewer['id']||privacyAllows($listViewer,$m,'privacy_search')));
// v8.8.0: Dekoration/Namensschild aller Listeneinträge in einer Abfrage.
require_once __DIR__ . '/includes/gamification.php';
v70ShopDisplayBatch(array_map(static fn(array $m): int => (int) $m['id'], $members));
$pageCss = ['assets/css/profile-shop.css'];
$base = 'mitglieder.php?' . http_build_query(array_filter(['q' => $q !== '' ? $q : null, 'rolle' => $role !== '' ? $role : null, 'sort' => $sort]));
include __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container">
    <p class="eyebrow">Community</p>
    <h1>👥 Mitglieder</h1>
    <p class="muted"><?php echo $total; ?> <?php echo $total === 1 ? 'Mitglied' : 'Mitglieder'; ?> · Nur sichtbare, aktive Profile eingeloggter Mitglieder.</p>
    <form method="get" action="mitglieder.php" class="filter-bar">
      <input type="search" name="q" placeholder="Name suchen …" value="<?php echo e($q); ?>" aria-label="Mitglieder suchen">
      <select name="rolle" aria-label="Nach Rolle filtern">
        <option value="">Alle Rollen</option>
        <option value="member"<?php echo $role === 'member' ? ' selected' : ''; ?>>Mitglied</option>
        <option value="moderator"<?php echo $role === 'moderator' ? ' selected' : ''; ?>>Moderator</option>
        <option value="admin"<?php echo $role === 'admin' ? ' selected' : ''; ?>>Admin</option>
      </select>
      <select name="sort" aria-label="Sortierung">
        <option value="neueste"<?php echo $sort === 'neueste' ? ' selected' : ''; ?>>Neueste zuerst</option>
        <option value="name"<?php echo $sort === 'name' ? ' selected' : ''; ?>>Name (A–Z)</option>
      </select>
      <button class="btn btn-small" type="submit">Filtern</button>
      <?php if ($q !== '' || $role !== ''): ?><a class="btn btn-small btn-ghost" href="mitglieder.php">Zurücksetzen</a><?php endif; ?>
    </form>
    <?php if ($members === []): ?>
      <p class="muted">Keine Mitglieder gefunden.</p>
    <?php else: ?>
      <div class="cards member-grid">
        <?php foreach ($members as $m): ?>
          <article class="card member-card">
            <div class="member-card-main">
              <a class="member-head" href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>">
                <span class="avatar-deco-wrap">
                <?php if (!empty($m['avatar_url'])): ?>
                  <img class="avatar avatar-lg" src="<?php echo e($m['avatar_url']); ?>" alt="Avatar von <?php echo e($m['display_name']); ?>">
                <?php else: ?>
                  <span class="avatar avatar-lg" aria-hidden="true"><?php echo e(memberInitials($m)); ?></span>
                <?php endif; ?>
                <?php echo avatarDecorationHtml((int) $m['id']); ?>
                </span>
                <?php if (memberIsOnline($m['last_activity'], (bool) ($m['invisible_mode'] ?? 0))): ?><span class="online-dot" aria-hidden="true"></span><?php endif; ?>
                <span>
                  <strong><?php echo v70StyledName($m); ?></strong> <?php echo verifiedBadgeHtml($m); ?> <?php echo groupBadgeHtml($m); ?> <?php echo levelBadgeHtml((int) ($m['points'] ?? 0)); ?>
                  <span class="muted small">@<?php echo e($m['username']); ?></span>
                  <?php if (memberIsOnline($m['last_activity'], (bool) ($m['invisible_mode'] ?? 0))): ?><span class="online-text">online</span><?php endif; ?>
                </span>
              </a>
              <?php if (!empty($m['favorite_game'])): ?><p class="muted small">🎮 <?php echo e($m['favorite_game']); ?></p><?php endif; ?>
              <p class="muted small">Dabei seit <?php echo e(formatDate($m['created_at'])); ?><br>Zuletzt online: <?php echo e(memberLastSeen($m['last_activity'], $m['last_login'], (bool) ($m['invisible_mode'] ?? 0))); ?></p>
            </div>
            <a class="btn btn-small member-card-btn" href="profil.php?user=<?php echo urlencode((string) $m['username']); ?>">Profil</a>
          </article>
        <?php endforeach; ?>
      </div>
      <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="Seiten">
          <?php if ($page > 1): ?><a class="btn btn-small btn-ghost" href="<?php echo e($base . '&seite=' . ($page - 1)); ?>">← Zurück</a><?php endif; ?>
          <span class="muted">Seite <?php echo $page; ?> von <?php echo $pages; ?></span>
          <?php if ($page < $pages): ?><a class="btn btn-small btn-ghost" href="<?php echo e($base . '&seite=' . ($page + 1)); ?>">Weiter →</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
