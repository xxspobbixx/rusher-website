<?php
// v9.3.0 Admin: Partner verwalten (CRUD, Logo/Banner-Upload,
// Reihenfolge, aktiv/hervorgehoben, Klick-Statistik, Bewerbungen).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/partner.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';

$fields = ['name', 'category', 'description', 'logo', 'banner', 'website_url', 'discord_url', 'twitch_url', 'youtube_url', 'kick_url'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'speichern') {
            $id = (int) ($_POST['id'] ?? 0);
            $data = [];
            foreach ($fields as $f) {
                $data[$f] = trim((string) ($_POST[$f] ?? ''));
            }
            $data['name'] = mb_substr($data['name'], 0, 120);
            $data['description'] = mb_substr($data['description'], 0, 1000);
            if (!in_array($data['category'], partnerCategories(), true)) {
                $data['category'] = 'Community';
            }
            foreach (['website_url', 'discord_url', 'twitch_url', 'youtube_url', 'kick_url'] as $f) {
                if ($data[$f] !== '' && partnerValidUrl($data[$f]) === '') {
                    throw new RuntimeException('Ungültige URL bei ' . $f . ' — nur http/https.');
                }
                $data[$f] = partnerValidUrl($data[$f]);
            }
            foreach (['logo', 'banner'] as $kind) {
                $upload = partnerHandleImageUpload($_FILES[$kind . '_file'] ?? [], $kind);
                if (!$upload['ok']) {
                    throw new RuntimeException($upload['error']);
                }
                if ($upload['path'] !== '') {
                    $data[$kind] = $upload['path'];
                } elseif ($data[$kind] !== '' && partnerImageSrc($data[$kind]) === '') {
                    throw new RuntimeException('Ungültige Bild-URL bei ' . $kind . '.');
                } else {
                    $data[$kind] = partnerImageSrc($data[$kind]);
                }
            }
            if ($data['name'] === '') {
                throw new RuntimeException('Bitte einen Namen eintragen.');
            }
            $data['active'] = isset($_POST['active']) ? 1 : 0;
            $data['featured'] = isset($_POST['featured']) ? 1 : 0;
            $data['sort_order'] = (int) ($_POST['sort_order'] ?? 0);
            if ($id > 0) {
                $old = $pdo->prepare('SELECT logo, banner FROM {partners} WHERE id = :id');
                $old->execute([':id' => $id]);
                $oldRow = $old->fetch() ?: [];
                $set = implode(', ', array_map(static fn(string $f): string => "$f = :$f", [...$fields, 'active', 'featured', 'sort_order']));
                $stmt = $pdo->prepare("UPDATE {partners} SET $set WHERE id = :id");
                foreach ($data as $k => $v) {
                    $stmt->bindValue(':' . $k, $v);
                }
                $stmt->bindValue(':id', $id, PDO::PARAM_INT);
                $stmt->execute();
                foreach (['logo', 'banner'] as $kind) {
                    if (!empty($oldRow[$kind]) && $oldRow[$kind] !== $data[$kind]) {
                        partnerDeleteImageFile((string) $oldRow[$kind]);
                    }
                }
                $msg = 'Partner gespeichert.';
            } else {
                if ($data['sort_order'] === 0) {
                    $data['sort_order'] = (int) $pdo->query('SELECT COALESCE(MAX(sort_order),0)+10 FROM {partners}')->fetchColumn();
                }
                $cols = [...$fields, 'active', 'featured', 'sort_order'];
                $stmt = $pdo->prepare('INSERT INTO {partners} (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')');
                foreach ($data as $k => $v) {
                    $stmt->bindValue(':' . $k, $v);
                }
                $stmt->execute();
                $msg = 'Partner angelegt.';
            }
            if (function_exists('auditLog')) {
                auditLog('partner_speichern', $data['name']);
            }
        } elseif ($action === 'loeschen') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT logo, banner, name FROM {partners} WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch() ?: [];
            $pdo->prepare('DELETE FROM {partners} WHERE id = :id')->execute([':id' => $id]);
            partnerDeleteImageFile((string) ($row['logo'] ?? ''));
            partnerDeleteImageFile((string) ($row['banner'] ?? ''));
            $msg = 'Partner gelöscht.';
            if (function_exists('auditLog')) {
                auditLog('partner_loeschen', (string) ($row['name'] ?? $id));
            }
        } elseif ($action === 'toggle') {
            $col = ($_POST['feld'] ?? '') === 'featured' ? 'featured' : 'active';
            $pdo->prepare("UPDATE {partners} SET $col = 1 - $col WHERE id = :id")->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            $msg = 'Partner aktualisiert.';
        } elseif ($action === 'sortieren') {
            // Drag&Drop-Reihenfolge (IDs kommagetrennt) oder Hoch/Runter.
            $ids = array_filter(array_map('intval', explode(',', (string) ($_POST['reihenfolge'] ?? ''))));
            if ($ids !== []) {
                $sort = 10;
                foreach ($ids as $pid) {
                    $pdo->prepare('UPDATE {partners} SET sort_order = :s WHERE id = :id')->execute([':s' => $sort, ':id' => $pid]);
                    $sort += 10;
                }
            } else {
                $id = (int) ($_POST['id'] ?? 0);
                $dir = ($_POST['richtung'] ?? '') === 'hoch' ? -15 : 15;
                $pdo->prepare('UPDATE {partners} SET sort_order = sort_order + :d WHERE id = :id')->execute([':d' => $dir, ':id' => $id]);
            }
            $msg = 'Reihenfolge gespeichert.';
        } elseif ($action === 'bewerbung') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM {partner_applications} WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $app = $stmt->fetch();
            if (is_array($app)) {
                if (($_POST['entscheidung'] ?? '') === 'annehmen') {
                    $sort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order),0)+10 FROM {partners}')->fetchColumn();
                    $pdo->prepare('INSERT INTO {partners} (name, category, description, website_url, discord_url, sort_order, active) VALUES (:name, :cat, :desc, :web, :dc, :sort, 1)')
                        ->execute([':name' => $app['name'], ':cat' => $app['category'], ':desc' => mb_substr((string) $app['message'], 0, 1000),
                            ':web' => $app['website_url'], ':dc' => $app['discord_url'], ':sort' => $sort]);
                    $pdo->prepare("UPDATE {partner_applications} SET status = 'angenommen' WHERE id = :id")->execute([':id' => $id]);
                    $msg = 'Bewerbung angenommen — Partner ist jetzt aktiv (Logo/Beschreibung kannst du unten pflegen).';
                } else {
                    $pdo->prepare("UPDATE {partner_applications} SET status = 'abgelehnt' WHERE id = :id")->execute([':id' => $id]);
                    $msg = 'Bewerbung abgelehnt.';
                }
                if (function_exists('auditLog')) {
                    auditLog('partner_bewerbung', (string) $app['name'] . ' → ' . (string) ($_POST['entscheidung'] ?? ''));
                }
            }
        }
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
}

$partners = partnerList(false, '', '', 500);
$applications = [];
try {
    $applications = $pdo->query("SELECT * FROM {partner_applications} ORDER BY (status = 'offen') DESC, id DESC LIMIT 50")->fetchAll();
} catch (Throwable $ex) {
}
$stats = partnerStats();
$edit = null;
if (isset($_GET['bearbeiten'])) {
    foreach ($partners as $p) {
        if ((int) $p['id'] === (int) $_GET['bearbeiten']) {
            $edit = $p;
        }
    }
}
$form = $edit ?? array_fill_keys([...$fields, 'sort_order'], '') + ['id' => 0, 'active' => 1, 'featured' => 0];

admin_page_start('Partner', 'partner', [
    'subtitle' => 'Partner-Seite pflegen: Logo/Banner, Links, Reihenfolge, Hervorhebung und Bewerbungen. Öffentlich unter partner.php.',
    'actions' => '<a class="btn" href="../partner.php" target="_blank" rel="noopener">Partner-Seite ansehen ↗</a>',
]);
?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<div class="card">
  <h2>Statistik</h2>
  <p>🤝 <?php echo (int) $stats['total']; ?> Partner gesamt · ✅ <?php echo (int) $stats['active']; ?> aktiv · ★ <?php echo (int) $stats['featured']; ?> hervorgehoben · 🖱️ <?php echo (int) $stats['clicks']; ?> Klicks · 📥 <?php echo (int) $stats['applications_open']; ?> offene Bewerbungen</p>
</div>

<div class="card">
  <h2><?php echo $edit !== null ? 'Partner bearbeiten: ' . e((string) $edit['name']) : 'Neuen Partner anlegen'; ?></h2>
  <form method="post" action="partner.php" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="speichern">
    <input type="hidden" name="id" value="<?php echo (int) $form['id']; ?>">
    <label>Name * <input type="text" name="name" maxlength="120" required value="<?php echo e((string) $form['name']); ?>"></label>
    <label>Kategorie
      <select name="category">
        <?php foreach (partnerCategories() as $cat): ?><option value="<?php echo e($cat); ?>"<?php echo (string) $form['category'] === $cat ? ' selected' : ''; ?>><?php echo e($cat); ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Beschreibung <textarea name="description" rows="3" maxlength="1000"><?php echo e((string) $form['description']); ?></textarea></label>
    <label>Logo-Upload (JPG/PNG/GIF/WebP, max. 4 MB) <input type="file" name="logo_file" accept="image/jpeg,image/png,image/gif,image/webp"></label>
    <label>oder Logo-URL / Pfad <input type="text" name="logo" maxlength="500" value="<?php echo e((string) $form['logo']); ?>" placeholder="https://… oder uploads/partner/…"></label>
    <label>Banner-Upload <input type="file" name="banner_file" accept="image/jpeg,image/png,image/gif,image/webp"></label>
    <label>oder Banner-URL / Pfad <input type="text" name="banner" maxlength="500" value="<?php echo e((string) $form['banner']); ?>"></label>
    <label>Website <input type="url" name="website_url" maxlength="500" value="<?php echo e((string) $form['website_url']); ?>" placeholder="https://…"></label>
    <label>Discord <input type="url" name="discord_url" maxlength="500" value="<?php echo e((string) $form['discord_url']); ?>" placeholder="https://discord.gg/…"></label>
    <label>Twitch <input type="url" name="twitch_url" maxlength="500" value="<?php echo e((string) $form['twitch_url']); ?>"></label>
    <label>YouTube <input type="url" name="youtube_url" maxlength="500" value="<?php echo e((string) $form['youtube_url']); ?>"></label>
    <label>Kick <input type="url" name="kick_url" maxlength="500" value="<?php echo e((string) $form['kick_url']); ?>" placeholder="https://kick.com/…"></label>
    <label>Reihenfolge (kleiner = weiter vorne) <input type="number" name="sort_order" value="<?php echo e((string) $form['sort_order']); ?>"></label>
    <label class="check"><input type="checkbox" name="active" value="1"<?php echo !empty($form['active']) ? ' checked' : ''; ?>> Aktiv (öffentlich sichtbar)</label>
    <label class="check"><input type="checkbox" name="featured" value="1"<?php echo !empty($form['featured']) ? ' checked' : ''; ?>> Hervorgehoben (★, zuerst + Startseiten-Teaser)</label>
    <p><button class="btn" type="submit"><?php echo $edit !== null ? 'Speichern' : 'Partner anlegen'; ?></button>
    <?php if ($edit !== null): ?><a class="btn btn-ghost" href="partner.php">Abbrechen</a><?php endif; ?></p>
  </form>
</div>

<div class="card">
  <h2>Alle Partner (<?php echo count($partners); ?>)</h2>
  <p class="muted small">Ziehen zum Sortieren (Desktop) oder ↑/↓-Knöpfe (Handy).</p>
  <div class="table-wrap">
  <table class="admin-table" id="partnerTable">
    <thead><tr><th>Partner</th><th>Kategorie</th><th>Status</th><th>Klicks</th><th>Reihenfolge</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($partners as $p): ?>
    <tr draggable="true" data-partner-id="<?php echo (int) $p['id']; ?>">
      <td>
        <?php $logo = partnerImageSrc((string) $p['logo']); ?>
        <?php if ($logo !== ''): ?><img src="../<?php echo e($logo); ?>" alt="" width="36" height="36" style="border-radius:9px;object-fit:cover;vertical-align:middle"> <?php endif; ?>
        <strong><?php echo e((string) $p['name']); ?></strong><?php echo !empty($p['featured']) ? ' ★' : ''; ?>
      </td>
      <td><?php echo e((string) $p['category']); ?></td>
      <td><?php echo !empty($p['active']) ? admin_badge('Aktiv', 'ok') : admin_badge('Inaktiv', 'muted'); ?></td>
      <td><?php echo (int) $p['clicks']; ?></td>
      <td>
        <?php echo (int) $p['sort_order']; ?>
        <form method="post" action="partner.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="sortieren"><input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>"><input type="hidden" name="richtung" value="hoch"><button class="btn btn-small" type="submit" aria-label="Nach oben">↑</button></form>
        <form method="post" action="partner.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="sortieren"><input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>"><input type="hidden" name="richtung" value="runter"><button class="btn btn-small" type="submit" aria-label="Nach unten">↓</button></form>
      </td>
      <td>
        <a class="btn btn-small" href="partner.php?bearbeiten=<?php echo (int) $p['id']; ?>">Bearbeiten</a>
        <form method="post" action="partner.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="feld" value="active"><input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>"><button class="btn btn-small" type="submit"><?php echo !empty($p['active']) ? 'Deaktivieren' : 'Aktivieren'; ?></button></form>
        <form method="post" action="partner.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="feld" value="featured"><input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>"><button class="btn btn-small" type="submit"><?php echo !empty($p['featured']) ? '★ entfernen' : '★ Hervorheben'; ?></button></form>
        <form method="post" action="partner.php" class="inline-form" data-confirm="Partner wirklich löschen?"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="loeschen"><input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>"><button class="btn btn-small btn-danger" type="submit">Löschen</button></form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($partners === []): ?><p class="muted">Noch keine Partner — lege oben den ersten an.</p><?php endif; ?>
  <form method="post" action="partner.php" id="partnerSortForm">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="sortieren">
    <input type="hidden" name="reihenfolge" id="partnerSortIds" value="">
  </form>
</div>

<div class="card">
  <h2>Bewerbungen (<?php echo count($applications); ?>)</h2>
  <?php if ($applications === []): ?><p class="muted">Keine Bewerbungen.</p><?php endif; ?>
  <?php foreach ($applications as $app): ?>
  <article style="border-top:1px solid var(--line,#E2E8F0);padding:12px 0">
    <p><strong><?php echo e((string) $app['name']); ?></strong> · <?php echo e((string) $app['category']); ?> ·
      <?php echo admin_badge((string) $app['status'], $app['status'] === 'offen' ? 'warn' : ($app['status'] === 'angenommen' ? 'ok' : 'muted')); ?>
      <span class="muted small"><?php echo e((string) $app['created_at']); ?></span></p>
    <p class="small">Website: <a href="<?php echo e((string) $app['website_url']); ?>" target="_blank" rel="noopener"><?php echo e((string) $app['website_url']); ?></a>
    <?php if ((string) $app['discord_url'] !== ''): ?> · Discord: <?php echo e((string) $app['discord_url']); ?><?php endif; ?>
    · Kontakt: <?php echo e((string) $app['contact']); ?></p>
    <?php if (trim((string) $app['message']) !== ''): ?><p><?php echo nl2br(e((string) $app['message'])); ?></p><?php endif; ?>
    <?php if ($app['status'] === 'offen'): ?>
    <form method="post" action="partner.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="bewerbung"><input type="hidden" name="id" value="<?php echo (int) $app['id']; ?>"><input type="hidden" name="entscheidung" value="annehmen"><button class="btn btn-small" type="submit">✅ Annehmen + aktiv schalten</button></form>
    <form method="post" action="partner.php" class="inline-form" data-confirm="Bewerbung ablehnen?"><input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>"><input type="hidden" name="action" value="bewerbung"><input type="hidden" name="id" value="<?php echo (int) $app['id']; ?>"><input type="hidden" name="entscheidung" value="ablehnen"><button class="btn btn-small btn-danger" type="submit">Ablehnen</button></form>
    <?php endif; ?>
  </article>
  <?php endforeach; ?>
</div>
<script>
(function(){'use strict';var tbody=document.querySelector('#partnerTable tbody');if(!tbody)return;var drag=null;
tbody.addEventListener('dragstart',function(e){drag=e.target.closest('tr');});
tbody.addEventListener('dragover',function(e){e.preventDefault();var row=e.target.closest('tr');if(!drag||!row||row===drag)return;
var rect=row.getBoundingClientRect();var after=(e.clientY-rect.top)>rect.height/2;
tbody.insertBefore(drag,after?row.nextSibling:row);});
tbody.addEventListener('dragend',function(){if(!drag)return;drag=null;
var ids=Array.from(tbody.querySelectorAll('tr[data-partner-id]')).map(function(r){return r.getAttribute('data-partner-id');});
document.getElementById('partnerSortIds').value=ids.join(',');
document.getElementById('partnerSortForm').submit();});})();
</script>
<?php admin_page_end(); ?>
