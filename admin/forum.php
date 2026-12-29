<?php
// v6.7: Forum-Kategorien verwalten — anlegen/bearbeiten/löschen,
// Reihenfolge (sort_order), öffentlich lesbar (public_read) oder nur
// Mitglieder, sichtbar/unsichtbar. Eine Kategorie mit Themen kann
// nicht gelöscht werden (erst Themen löschen/verschieben).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/forum.php';
require_once __DIR__ . '/../includes/forum_theme.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/seo.php'; // v7.4.1: seoWriteStaticSitemap()
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'speichern') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $icon = trim((string) ($_POST['icon'] ?? '💬'));
        if (mb_strlen($icon) > 10) { $icon = '💬'; }
        $description = trim($_POST['description'] ?? '');
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $publicRead = isset($_POST['public_read']) ? 1 : 0;
        $visible = isset($_POST['visible']) ? 1 : 0;
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $error = 'Der Name braucht 2–100 Zeichen.';
        } elseif (mb_strlen($description) > 500) {
            $error = 'Die Beschreibung darf max. 500 Zeichen haben.';
        } elseif ($id > 0) {
            $pdo->prepare('UPDATE {forum_categories} SET name = :n, description = :d, sort_order = :s, public_read = :p, visible = :v, icon = :ic WHERE id = :id')
                ->execute([':n' => $name, ':d' => $description, ':s' => $sortOrder, ':p' => $publicRead, ':v' => $visible, ':ic' => $icon, ':id' => $id]);
            $msg = 'Kategorie gespeichert.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
            auditLog('forum_kategorie_bearbeitet', 'Forum-Kategorie #' . $id . ' („' . $name . '") bearbeitet.');
        } else {
            $pdo->prepare('INSERT INTO {forum_categories} (name, description, sort_order, public_read, visible, icon) VALUES (:n, :d, :s, :p, :v, :ic)')
                ->execute([':n' => $name, ':d' => $description, ':s' => $sortOrder, ':p' => $publicRead, ':v' => $visible, ':ic' => $icon]);
            $msg = 'Kategorie angelegt.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
            auditLog('forum_kategorie_angelegt', 'Forum-Kategorie „' . $name . '" angelegt.');
        }
    } elseif ($action === 'forum_theme') {
        $theme=(string)($_POST['forum_theme']??'auto'); if(!isset(forumThemes()[$theme]))$theme='auto';
        setSetting('forum_theme',$theme); $msg='Forum-Theme gespeichert: '.forumThemes()[$theme][0]; auditLog('forum_theme',$msg);
    } elseif ($action === 'loeschen') {
        $id = (int) ($_POST['id'] ?? 0);
        $count = 0;
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM {forum_topics} WHERE category_id = :id');
            $stmt->execute([':id' => $id]);
            $count = (int) $stmt->fetchColumn();
        }
        if ($id <= 0) {
            $error = 'Keine Kategorie gewählt.';
        } elseif ($count > 0) {
            $error = 'Diese Kategorie enthält noch ' . $count . ' ' . ($count === 1 ? 'Thema' : 'Themen') . ' und kann nicht gelöscht werden. Bitte erst die Themen löschen oder in eine andere Kategorie verschieben.';
        } else {
            $pdo->prepare('DELETE FROM {forum_categories} WHERE id = :id')->execute([':id' => $id]);
            $msg = 'Kategorie gelöscht.';
            // v7.4.1: Statische Sitemap neu erzeugen (nginx) — darf nie fehlschlagen.
            if (function_exists('seoWriteStaticSitemap')) { seoWriteStaticSitemap(); }
            auditLog('forum_kategorie_geloescht', 'Forum-Kategorie #' . $id . ' gelöscht.');
        }
    }
}
// v9.2.0: Warteschlange, Präfixe, Kategorie-Rechte, Verwarnungen.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action2 = (string) ($_POST['action'] ?? '');
    if ($action2 === 'warteschlange_einstellungen') {
        csrf_check();
        setSetting('forum_mod_queue_topics', isset($_POST['queue_topics']) ? '1' : '0');
        setSetting('forum_mod_queue_posts', isset($_POST['queue_posts']) ? '1' : '0');
        setSetting('forum_mod_queue_new_members_days', (string) max(0, (int) ($_POST['queue_days'] ?? 0)));
        $msg = 'Warteschlangen-Einstellungen gespeichert.';
        auditLog('forum_warteschlange_einstellungen', 'Moderations-Warteschlange eingestellt.');
    } elseif (in_array($action2, ['queue_freigeben', 'queue_ablehnen'], true)) {
        csrf_check();
        $newStatus = $action2 === 'queue_freigeben' ? 'approved' : 'rejected';
        if (($_POST['ziel'] ?? '') === 'beitrag') {
            $pdo->prepare('UPDATE {forum_posts} SET approval_status = :s WHERE id = :id')
                ->execute([':s' => $newStatus, ':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = $action2 === 'queue_freigeben' ? 'Beitrag freigegeben.' : 'Beitrag abgelehnt.';
        } else {
            $tid = (int) ($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE {forum_topics} SET approval_status = :s WHERE id = :id')->execute([':s' => $newStatus, ':id' => $tid]);
            $pdo->prepare("UPDATE {forum_posts} SET approval_status = :s WHERE topic_id = :id AND approval_status = 'pending'")->execute([':s' => $newStatus, ':id' => $tid]);
            $msg = $action2 === 'queue_freigeben' ? 'Thema freigegeben.' : 'Thema abgelehnt.';
        }
        auditLog('forum_' . $action2, $msg . ' (ID ' . (int) ($_POST['id'] ?? 0) . ')');
    } elseif ($action2 === 'gruppe_erwaehnung_einstellungen') {
        // v9.2.1: Gruppen-Erwähnungen (nur Admin/Mod löst aus).
        setSetting('forum_group_mention_max', (string) max(1, min(1000, (int) ($_POST['gm_max'] ?? 200))));
        setSetting('forum_group_mention_confirm_ab', (string) max(0, min(1000, (int) ($_POST['gm_confirm'] ?? 25))));
        setSetting('forum_group_mention_rate_per_hour', (string) max(0, min(100, (int) ($_POST['gm_rate'] ?? 5))));
        setSetting('forum_mention_notify_self', isset($_POST['notify_self']) ? '1' : '0');
        $msg = 'Gruppen-Erwähnung-Einstellungen gespeichert.';
        auditLog('forum_gruppe_erwaehnung_einstellungen', $msg);
    } elseif ($action2 === 'praefix_speichern' && forumTableExists('forum_prefixes')) {
        csrf_check();
        $pid = (int) ($_POST['id'] ?? 0);
        $pname = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 50);
        $pcolor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($_POST['color'] ?? '')) ? (string) $_POST['color'] : '#7C3AED';
        if ($pname === '') {
            $error = 'Präfix-Name fehlt.';
        } elseif ($pid > 0) {
            $pdo->prepare('UPDATE {forum_prefixes} SET name = :n, color = :c, sort_order = :s, active = :a WHERE id = :id')
                ->execute([':n' => $pname, ':c' => $pcolor, ':s' => (int) ($_POST['sort_order'] ?? 0), ':a' => isset($_POST['active']) ? 1 : 0, ':id' => $pid]);
            $msg = 'Präfix gespeichert.';
        } else {
            $pdo->prepare('INSERT INTO {forum_prefixes} (name, color, sort_order, active) VALUES (:n,:c,:s,:a) ON DUPLICATE KEY UPDATE color=VALUES(color), sort_order=VALUES(sort_order), active=VALUES(active)')
                ->execute([':n' => $pname, ':c' => $pcolor, ':s' => (int) ($_POST['sort_order'] ?? 0), ':a' => isset($_POST['active']) ? 1 : 0]);
            $msg = 'Präfix angelegt.';
        }
        auditLog('forum_praefix', 'Präfix „' . $pname . '" gespeichert.');
    } elseif ($action2 === 'praefix_loeschen' && forumTableExists('forum_prefixes')) {
        csrf_check();
        $pdo->prepare('DELETE FROM {forum_prefixes} WHERE id = :id')->execute([':id' => (int) ($_POST['id'] ?? 0)]);
        $msg = 'Präfix gelöscht.';
    } elseif ($action2 === 'kategorie_recht_speichern' && forumTableExists('forum_category_permissions')) {
        csrf_check();
        $catId = (int) ($_POST['category_id'] ?? 0);
        $type = in_array(($_POST['subject_type'] ?? ''), ['group', 'squad', 'member'], true) ? (string) $_POST['subject_type'] : 'group';
        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        if ($type === 'member' && trim((string) ($_POST['username'] ?? '')) !== '') {
            $st = $pdo->prepare('SELECT id FROM {members} WHERE username = :u LIMIT 1');
            $st->execute([':u' => trim((string) $_POST['username'])]);
            $subjectId = (int) $st->fetchColumn();
        }
        if ($catId <= 0 || $subjectId <= 0) {
            $error = 'Kategorie oder Ziel (Gruppe/Team/Mitglied) nicht gefunden.';
        } else {
            $pdo->prepare('INSERT INTO {forum_category_permissions} (category_id, subject_type, subject_id, can_read, can_post, can_create) VALUES (:c,:t,:s,:r,:p,:cr) ON DUPLICATE KEY UPDATE can_read=VALUES(can_read), can_post=VALUES(can_post), can_create=VALUES(can_create)')
                ->execute([':c' => $catId, ':t' => $type, ':s' => $subjectId,
                    ':r' => isset($_POST['can_read']) ? 1 : 0, ':p' => isset($_POST['can_post']) ? 1 : 0, ':cr' => isset($_POST['can_create']) ? 1 : 0]);
            $msg = 'Kategorie-Berechtigung gespeichert.';
            auditLog('forum_kategorie_recht', 'Recht für Kategorie #' . $catId . ' (' . $type . ' #' . $subjectId . ') gespeichert.');
        }
    } elseif ($action2 === 'kategorie_recht_loeschen' && forumTableExists('forum_category_permissions')) {
        csrf_check();
        $pdo->prepare('DELETE FROM {forum_category_permissions} WHERE category_id = :c AND subject_type = :t AND subject_id = :s')
            ->execute([':c' => (int) ($_POST['category_id'] ?? 0), ':t' => (string) ($_POST['subject_type'] ?? ''), ':s' => (int) ($_POST['subject_id'] ?? 0)]);
        $msg = 'Kategorie-Berechtigung gelöscht.';
    } elseif ($action2 === 'verwarnen_admin') {
        csrf_check();
        $st = $pdo->prepare('SELECT * FROM {members} WHERE username = :u LIMIT 1');
        $st->execute([':u' => trim((string) ($_POST['username'] ?? ''))]);
        $target = $st->fetch();
        if ($target === false) {
            $error = 'Mitglied nicht gefunden.';
        } else {
            // Panel-Admin verwarnt direkt (ohne Mitglieder-Mod-Check).
            if (forumTableExists('forum_warnings')) {
                $banDays = max(0, (int) ($_POST['sperre_tage'] ?? 0));
                $pdo->prepare('INSERT INTO {forum_warnings} (member_id, issued_by, reason, points, expires_at) VALUES (:m,0,:r,:p,:e)')
                    ->execute([':m' => (int) $target['id'], ':r' => mb_substr(trim((string) ($_POST['grund'] ?? '')), 0, 500),
                        ':p' => max(1, min(10, (int) ($_POST['punkte'] ?? 1))),
                        ':e' => $banDays > 0 ? date('Y-m-d H:i:s', time() + $banDays * 86400) : null]);
                if ($banDays > 0 && forumColumnExists('members', 'forum_posting_banned_until')) {
                    $pdo->prepare('UPDATE {members} SET forum_posting_banned_until = :u WHERE id = :id')
                        ->execute([':u' => date('Y-m-d H:i:s', time() + $banDays * 86400), ':id' => (int) $target['id']]);
                }
                notifyMember((int) $target['id'], 'moderation_warning', null, null,
                    '⚠️ Verwarnung im Forum: ' . mb_substr(trim((string) ($_POST['grund'] ?? '')), 0, 120), 'forum.php');
                auditLog('forum_verwarnung', 'Mitglied ' . (string) $target['username'] . ' vom Panel-Admin verwarnt.');
                $msg = 'Verwarnung für ' . (string) $target['username'] . ' gespeichert.';
            }
        }
    } elseif ($action2 === 'posting_sperre_aufheben') {
        csrf_check();
        if (forumColumnExists('members', 'forum_posting_banned_until')) {
            $pdo->prepare('UPDATE {members} SET forum_posting_banned_until = NULL WHERE id = :id')
                ->execute([':id' => (int) ($_POST['mitglied_id'] ?? 0)]);
        }
        $msg = 'Posting-Sperre aufgehoben.';
    }
}
$forumStats = forumStats();
$pendingTopics = [];
$pendingPosts = [];
try {
    $pendingTopics = $pdo->query("SELECT t.*, m.username, m.display_name, c.name AS category_name FROM {forum_topics} t JOIN {members} m ON m.id = t.member_id JOIN {forum_categories} c ON c.id = t.category_id WHERE t.approval_status = 'pending' ORDER BY t.created_at ASC")->fetchAll() ?: [];
    $pendingPosts = $pdo->query("SELECT p.*, m.username, m.display_name, t.title AS topic_title FROM {forum_posts} p JOIN {members} m ON m.id = p.member_id JOIN {forum_topics} t ON t.id = p.topic_id WHERE p.approval_status = 'pending' AND t.approval_status = 'approved' ORDER BY p.created_at ASC")->fetchAll() ?: [];
} catch (Throwable $ex) {}
$allPrefixes = forumPrefixes(false);
$catPerms = [];
try {
    $catPerms = $pdo->query('SELECT cp.*, c.name AS category_name FROM {forum_category_permissions} cp JOIN {forum_categories} c ON c.id = cp.category_id ORDER BY c.sort_order, cp.subject_type')->fetchAll() ?: [];
} catch (Throwable $ex) {}
$allGroups = [];
try { $allGroups = $pdo->query('SELECT id, name, slug FROM {member_groups} ORDER BY id')->fetchAll() ?: []; } catch (Throwable $ex) {}
$allGruppen = [];
try { $allGruppen = $pdo->query('SELECT id, name FROM {squads} ORDER BY name')->fetchAll() ?: []; } catch (Throwable $ex) {}
$recentWarnings = [];
try {
    $recentWarnings = $pdo->query('SELECT w.*, m.username, m.display_name, m.forum_posting_banned_until FROM {forum_warnings} w JOIN {members} m ON m.id = w.member_id ORDER BY w.created_at DESC LIMIT 20')->fetchAll() ?: [];
} catch (Throwable $ex) {}
$editId = (int) ($_GET['bearbeiten'] ?? 0);
$edit = $editId > 0 ? getForumCategory($editId) : null;
$rows = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM {forum_topics} t WHERE t.category_id = c.id) AS topics FROM {forum_categories} c ORDER BY c.sort_order ASC, c.id ASC')->fetchAll();
?>
<?php admin_page_start('Forum-Verwaltung', 'forum', [
    'subtitle' => 'Kategorien anlegen, sortieren und festlegen, ob Gäste sie lesen dürfen. Schreiben dürfen im Forum immer nur Mitglieder.',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<div class="card"><h2>🎨 Forum-Theme</h2><p class="muted">An Haupt-Theme angepasst: Farben, Schrift und Header bleiben von der Seite, Forum bekommt nur dezente Akzente. <strong>Automatisch</strong> folgt dem aktiven Site-Theme (aktuell: <?php echo e(activeThemeSlug()); ?> → <?php echo e(forumThemes()[forumThemeCurrent()][0]); ?>).</p>
<form method="post" action="forum.php"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="forum_theme">
<?php foreach(forumThemeGroups() as $group=>$groupLabel): ?><h3><?php echo e($groupLabel); ?></h3><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px">
<?php foreach(forumThemes() as $slug=>$ft): if(($ft[6]??'')!==$group)continue; ?><label style="border:2px solid <?php echo forumThemeSetting()===$slug?'var(--accent,#7c3aed)':'#ddd'; ?>;border-radius:16px;padding:12px;cursor:pointer;background:<?php echo e($ft[3]); ?>;color:<?php echo e($ft[5]); ?>">
<input type="radio" name="forum_theme" value="<?php echo e($slug); ?>"<?php echo forumThemeSetting()===$slug?' checked':''; ?>> <strong><?php echo e($ft[0]); ?></strong><br><small><?php echo e($ft[1]); ?></small>
<span style="display:block;margin-top:10px;background:<?php echo e($ft[2]); ?>;border:1px solid <?php echo e($ft[4]); ?>;border-radius:10px;padding:10px"><b style="color:<?php echo e($ft[4]); ?>">💬 Thema</b><br><small>Beitrag · Antworten</small></span></label><?php endforeach; ?>
</div><?php endforeach; ?><p><button class="btn" type="submit">Forum-Theme speichern</button> <a class="btn btn-ghost" href="../forum.php" target="_blank" rel="noopener">Forum ansehen ↗</a></p></form></div>
<div class="card">
<h2><?php echo $edit !== null ? 'Kategorie bearbeiten' : 'Neue Kategorie'; ?></h2>
<form method="post" action="forum.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="speichern">
  <input type="hidden" name="id" value="<?php echo $edit !== null ? (int) $edit['id'] : 0; ?>">
  <label>Name *
    <input type="text" name="name" required minlength="2" maxlength="100" value="<?php echo e((string) ($edit['name'] ?? '')); ?>">
  </label>
  <label>Beschreibung (max. 500 Zeichen)
    <textarea name="description" rows="2" maxlength="500"><?php echo e((string) ($edit['description'] ?? '')); ?></textarea>
  </label>
  <label>Icon (Emoji, z. B. 💬 🎮 💡)
    <input type="text" name="icon" maxlength="10" value="<?php echo e((string) ($edit['icon'] ?? '💬')); ?>">
  </label>
  <label>Reihenfolge
    <input type="number" name="sort_order" value="<?php echo (int) ($edit['sort_order'] ?? 0); ?>">
  </label>
  <label class="check"><input type="checkbox" name="public_read" value="1"<?php echo !empty($edit['public_read']) ? ' checked' : ''; ?>> Öffentlich lesbar (auch Gäste können die Themen lesen — schreiben dürfen nur Mitglieder)</label>
  <label class="check"><input type="checkbox" name="visible" value="1"<?php echo $edit === null || !empty($edit['visible']) ? ' checked' : ''; ?>> Sichtbar</label>
  <button class="btn" type="submit"><?php echo $edit !== null ? 'Speichern' : 'Kategorie anlegen'; ?></button>
  <?php if ($edit !== null): ?><a class="btn btn-ghost" href="forum.php">Abbrechen</a><?php endif; ?>
</form>
</div>
<div class="card"><div class="table-wrap">
<table class="admin-table">
<thead><tr><th>Reihenfolge</th><th>Name</th><th>Themen</th><th>Öffentlich lesbar</th><th>Sichtbar</th><th>Aktionen</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?php echo (int) $r['sort_order']; ?></td>
  <td><strong><?php echo e($r['name']); ?></strong><?php if (trim((string) $r['description']) !== ''): ?><br><span class="muted small"><?php echo e((string) $r['description']); ?></span><?php endif; ?></td>
  <td><?php echo (int) $r['topics']; ?></td>
  <td><?php echo !empty($r['public_read']) ? admin_badge('Ja', 'ok') : admin_badge('Nur Mitglieder', 'muted'); ?></td>
  <td><?php echo !empty($r['visible']) ? admin_badge('Ja', 'ok') : admin_badge('Nein', 'muted'); ?></td>
  <td>
    <a class="btn btn-small" href="forum.php?bearbeiten=<?php echo (int) $r['id']; ?>">Bearbeiten</a>
    <a class="btn btn-small btn-ghost" href="../forum-kategorie.php?id=<?php echo (int) $r['id']; ?>" target="_blank" rel="noopener">Ansehen ↗</a>
    <form method="post" action="forum.php" class="inline-form" data-confirm="Kategorie wirklich löschen? Nur möglich, wenn sie keine Themen enthält.">
      <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
      <input type="hidden" name="action" value="loeschen">
      <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
      <button type="submit" class="btn btn-small btn-danger">Löschen</button>
    </form>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div></div>
<?php if ($rows === []): ?><p class="muted">Noch keine Kategorien — lege oben die erste an.</p><?php endif; ?>
<div class="card">
<h2>📊 Forum-Statistik</h2>
<div class="table-wrap"><table class="admin-table"><tbody>
<tr><th>Kategorien</th><td><?php echo (int) $forumStats['categories']; ?></td><th>Themen</th><td><?php echo (int) $forumStats['topics']; ?> (<?php echo (int) $forumStats['topics_week']; ?> diese Woche)</td></tr>
<tr><th>Beiträge</th><td><?php echo (int) $forumStats['posts']; ?> (<?php echo (int) $forumStats['posts_week']; ?> diese Woche)</td><th>Aufrufe</th><td><?php echo (int) $forumStats['views']; ?></td></tr>
<tr><th>📌 Angepinnt</th><td><?php echo (int) $forumStats['pinned']; ?></td><th>🗄️ Archiviert (nur Admin/Mod)</th><td><?php echo (int) $forumStats['archived']; ?></td></tr>
<tr><th>⏳ Warteschlange</th><td><?php echo (int) $forumStats['pending_topics']; ?> Themen · <?php echo (int) $forumStats['pending_posts']; ?> Beiträge</td><th>📊 Umfragen</th><td><?php echo (int) $forumStats['polls']; ?> (<?php echo (int) $forumStats['poll_votes']; ?> Stimmen)</td></tr>
<tr><th>⚠️ Verwarnungen</th><td><?php echo (int) $forumStats['warnings']; ?></td><th>🚫 Posting-Sperren aktiv</th><td><?php echo (int) $forumStats['posting_banned']; ?></td></tr>
</tbody></table></div>
</div>

<div class="card">
<h2>⏳ Moderations-Warteschlange</h2>
<form method="post" action="forum.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="warteschlange_einstellungen">
  <label class="check"><input type="checkbox" name="queue_topics" value="1"<?php echo setting('forum_mod_queue_topics', '0') === '1' ? ' checked' : ''; ?>> Neue Themen erst nach Freigabe sichtbar</label>
  <label class="check"><input type="checkbox" name="queue_posts" value="1"<?php echo setting('forum_mod_queue_posts', '0') === '1' ? ' checked' : ''; ?>> Neue Antworten erst nach Freigabe sichtbar</label>
  <label>Nur für neue Mitglieder (Tage seit Registrierung, 0 = alle)
    <input type="number" name="queue_days" min="0" max="365" value="<?php echo (int) setting('forum_mod_queue_new_members_days', '0'); ?>">
  </label>
  <button class="btn" type="submit">Einstellungen speichern</button>
</form>
<?php if ($pendingTopics === [] && $pendingPosts === []): ?><p class="muted">Nichts wartet auf Freigabe.</p><?php endif; ?>
<?php foreach ($pendingTopics as $pt): ?>
  <p>📌 Thema: <a href="../forum-thema.php?id=<?php echo (int) $pt['id']; ?>" target="_blank" rel="noopener"><strong><?php echo e((string) $pt['title']); ?></strong></a>
  <span class="muted small">von <?php echo e((string) ($pt['display_name'] ?? $pt['username'])); ?> in <?php echo e((string) $pt['category_name']); ?></span>
  <form method="post" action="forum.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="queue_freigeben"><input type="hidden" name="ziel" value="thema"><input type="hidden" name="id" value="<?php echo (int) $pt['id']; ?>"><button class="btn btn-small" type="submit">✅ Freigeben</button></form>
  <form method="post" action="forum.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="queue_ablehnen"><input type="hidden" name="ziel" value="thema"><input type="hidden" name="id" value="<?php echo (int) $pt['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Ablehnen</button></form></p>
<?php endforeach; ?>
<?php foreach ($pendingPosts as $pp): ?>
  <p>💬 Antwort in <a href="../forum-thema.php?id=<?php echo (int) $pp['topic_id']; ?>" target="_blank" rel="noopener"><strong><?php echo e((string) $pp['topic_title']); ?></strong></a>
  <span class="muted small">von <?php echo e((string) ($pp['display_name'] ?? $pp['username'])); ?>: <?php echo e(mb_substr((string) $pp['content'], 0, 120)); ?></span>
  <form method="post" action="forum.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="queue_freigeben"><input type="hidden" name="ziel" value="beitrag"><input type="hidden" name="id" value="<?php echo (int) $pp['id']; ?>"><button class="btn btn-small" type="submit">✅ Freigeben</button></form>
  <form method="post" action="forum.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="queue_ablehnen"><input type="hidden" name="ziel" value="beitrag"><input type="hidden" name="id" value="<?php echo (int) $pp['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Ablehnen</button></form></p>
<?php endforeach; ?>
</div>

<div class="card">
<h2>👥 Gruppen-Erwähnungen (@Mitglied, @Team, @Alle)</h2>
<p class="muted">Nur Admins/Moderatoren können Gruppen erwähnen — alle Mitglieder der Gruppe bekommen eine Glocken-Benachrichtigung (PWA-Push hängt daran). Normale Mitglieder lösen mit @Mitglied nichts aus.</p>
<form method="post" action="forum.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="gruppe_erwaehnung_einstellungen">
  <label>Max. Empfänger pro Gruppen-Erwähnung <input type="number" name="gm_max" min="1" max="1000" value="<?php echo (int) setting('forum_group_mention_max', '200'); ?>"></label>
  <label>Bestätigung nötig ab Empfängern (0 = nie) <input type="number" name="gm_confirm" min="0" max="1000" value="<?php echo (int) setting('forum_group_mention_confirm_ab', '25'); ?>"></label>
  <label>Max. Gruppen-Erwähnungen pro Stunde und Person (0 = unbegrenzt) <input type="number" name="gm_rate" min="0" max="100" value="<?php echo (int) setting('forum_group_mention_rate_per_hour', '5'); ?>"></label>
  <label class="check"><input type="checkbox" name="notify_self" value="1"<?php echo setting('forum_mention_notify_self', '0') === '1' ? ' checked' : ''; ?>> Auch bei eigener @Erwähnung benachrichtigen (Standard aus)</label>
  <button class="btn" type="submit">Einstellungen speichern</button>
</form>
</div>

<div class="card">
<h2>🏷️ Präfixe</h2>
<?php foreach ($allPrefixes as $pfx): ?>
<form method="post" action="forum.php" class="forum-manage-grid">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="praefix_speichern">
  <input type="hidden" name="id" value="<?php echo (int) $pfx['id']; ?>">
  <span class="forum-badge" style="border-color:<?php echo e((string) $pfx['color']); ?>;color:<?php echo e((string) $pfx['color']); ?>"><?php echo e((string) $pfx['name']); ?></span>
  <label>Name <input type="text" name="name" maxlength="50" value="<?php echo e((string) $pfx['name']); ?>" required></label>
  <label>Farbe <input type="color" name="color" value="<?php echo e((string) $pfx['color']); ?>"></label>
  <label>Reihenfolge <input type="number" name="sort_order" value="<?php echo (int) $pfx['sort_order']; ?>"></label>
  <label class="check"><input type="checkbox" name="active" value="1"<?php echo !empty($pfx['active']) ? ' checked' : ''; ?>> Aktiv</label>
  <button class="btn btn-small" type="submit">Speichern</button>
</form>
<form method="post" action="forum.php" class="inline-form" data-confirm="Präfix wirklich löschen?">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="praefix_loeschen">
  <input type="hidden" name="id" value="<?php echo (int) $pfx['id']; ?>">
  <button class="btn btn-small btn-danger" type="submit">Löschen</button>
</form>
<?php endforeach; ?>
<h3>Neues Präfix</h3>
<form method="post" action="forum.php" class="forum-manage-grid">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="praefix_speichern">
  <input type="hidden" name="id" value="0">
  <label>Name <input type="text" name="name" maxlength="50" required placeholder="z. B. Hilfe"></label>
  <label>Farbe <input type="color" name="color" value="#7C3AED"></label>
  <label>Reihenfolge <input type="number" name="sort_order" value="0"></label>
  <label class="check"><input type="checkbox" name="active" value="1" checked> Aktiv</label>
  <button class="btn btn-small" type="submit">Anlegen</button>
</form>
</div>

<div class="card">
<h2>🔐 Kategorie-Berechtigungen (Gruppe / Team / Mitglied)</h2>
<p class="muted">Ohne Regeln gilt wie bisher: öffentlich lesbar oder nur Mitglieder, schreiben mit Forum-Recht. Sobald Regeln für eine Kategorie existieren, darf nur, wer eine passende Regel mit Häkchen hat (Admin/Mod immer).</p>
<?php foreach ($catPerms as $cp): ?>
<p><strong><?php echo e((string) $cp['category_name']); ?></strong> · <?php echo e((string) $cp['subject_type']); ?> #<?php echo (int) $cp['subject_id']; ?> ·
Lesen: <?php echo !empty($cp['can_read']) ? '✅' : '—'; ?> Antworten: <?php echo !empty($cp['can_post']) ? '✅' : '—'; ?> Themen erstellen: <?php echo !empty($cp['can_create']) ? '✅' : '—'; ?>
<form method="post" action="forum.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="kategorie_recht_loeschen"><input type="hidden" name="category_id" value="<?php echo (int) $cp['category_id']; ?>"><input type="hidden" name="subject_type" value="<?php echo e((string) $cp['subject_type']); ?>"><input type="hidden" name="subject_id" value="<?php echo (int) $cp['subject_id']; ?>"><button class="btn btn-small btn-danger" type="submit">Löschen</button></form></p>
<?php endforeach; ?>
<form method="post" action="forum.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="kategorie_recht_speichern">
  <label>Kategorie
    <select name="category_id"><?php foreach ($rows as $r): ?><option value="<?php echo (int) $r['id']; ?>"><?php echo e((string) $r['name']); ?></option><?php endforeach; ?></select>
  </label>
  <label>Ziel-Art
    <select name="subject_type"><option value="group">Gruppe</option><option value="squad">Gruppe</option><option value="member">Mitglied</option></select>
  </label>
  <label>Gruppe/Team-ID (bei Mitglied leer lassen)
    <select name="subject_id">
      <option value="0">— wählen —</option>
      <?php foreach ($allGroups as $g): ?><option value="<?php echo (int) $g['id']; ?>">Gruppe: <?php echo e((string) $g['name']); ?> (#<?php echo (int) $g['id']; ?>)</option><?php endforeach; ?>
      <?php foreach ($allGruppen as $sq): ?><option value="<?php echo (int) $sq['id']; ?>">Team: <?php echo e((string) $sq['name']); ?> (#<?php echo (int) $sq['id']; ?>)</option><?php endforeach; ?>
    </select>
  </label>
  <label>Mitglied-Benutzername (nur bei Ziel-Art Mitglied) <input type="text" name="username" maxlength="50" placeholder="Benutzername"></label>
  <label class="check"><input type="checkbox" name="can_read" value="1" checked> Lesen</label>
  <label class="check"><input type="checkbox" name="can_post" value="1"> Antworten</label>
  <label class="check"><input type="checkbox" name="can_create" value="1"> Themen erstellen</label>
  <button class="btn" type="submit">Berechtigung speichern</button>
</form>
</div>

<div class="card">
<h2>⚠️ Verwarnungen &amp; Posting-Sperren</h2>
<form method="post" action="forum.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="action" value="verwarnen_admin">
  <label>Benutzername <input type="text" name="username" maxlength="50" required></label>
  <label>Grund <input type="text" name="grund" maxlength="500" placeholder="Grund der Verwarnung"></label>
  <label>Punkte <input type="number" name="punkte" min="1" max="10" value="1"></label>
  <label>Posting-Sperre Tage (0 = keine) <input type="number" name="sperre_tage" min="0" max="365" value="0"></label>
  <button class="btn btn-danger" type="submit">Verwarnen</button>
</form>
<?php if ($recentWarnings === []): ?><p class="muted">Noch keine Verwarnungen.</p><?php endif; ?>
<?php foreach ($recentWarnings as $w): ?>
<p>⚠️ <strong><?php echo e((string) ($w['display_name'] ?? $w['username'])); ?></strong> · <?php echo (int) $w['points']; ?> Punkt(e) · <?php echo e(formatDate((string) $w['created_at'])); ?> · <?php echo e((string) $w['reason']); ?>
<?php if (!empty($w['forum_posting_banned_until']) && strtotime((string) $w['forum_posting_banned_until']) > time()): ?>
  <span class="muted">Posting-Sperre bis <?php echo e(formatDate((string) $w['forum_posting_banned_until'])); ?></span>
  <form method="post" action="forum.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="posting_sperre_aufheben"><input type="hidden" name="mitglied_id" value="<?php echo (int) $w['member_id']; ?>"><button class="btn btn-small" type="submit">Sperre aufheben</button></form>
<?php endif; ?></p>
<?php endforeach; ?>
</div>
<?php admin_page_end(); ?>
