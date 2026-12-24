<?php
// v6.7: Theme-Manager wie bei WordPress — nur EIN Theme ist aktiv
// (Frontend + Admin-Panel, settings.active_theme). Liste aller
// installierten Themes, Aktivieren, Löschen (aktives + eingebaute
// Themes nicht löschbar) und Upload als ZIP (max. 5 MB).
// Sicherheitsregeln für den Upload: ZIP muss theme.json + style.css
// im Stammverzeichnis enthalten, theme.json muss gültig sein, Slug nur
// a-z0-9-_, kein Pfad-Traversal (../), KEINE PHP-Dateien (nur CSS,
// Bilder png/jpg/webp/svg, theme.json, screenshot.png). SVG wird auf
// <script>/javascript: geprüft. Fehler werden klar angezeigt.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$error = '';

/** Theme-Verzeichnis rekursiv löschen (ohne Symlinks zu folgen). */
function themeDeleteDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isLink() || $item->isFile()) {
            @unlink($item->getPathname());
        } elseif ($item->isDir()) {
            @rmdir($item->getPathname());
        }
    }
    @rmdir($dir);
}

/**
 * Theme-ZIP prüfen. Gibt ['ok'=>true,'slug'=>..., 'meta'=>...] oder
 * ['ok'=>false,'error'=>...] zurück. Prüft alle Einträge VOR dem
 * Entpacken (kein Traversal, keine PHP-/Script-Dateien, nur erlaubte
 * Typen, theme.json + style.css vorhanden, Slug gültig).
 */
function themeValidateZip(string $zipPath): array
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei ist kaputt oder kein ZIP-Archiv.'];
    }
    $allowedExt = ['css', 'png', 'jpg', 'jpeg', 'webp', 'svg', 'json'];
    $badExt = ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'exe', 'sh', 'js', 'html', 'htm', 'htaccess'];
    $hasThemeJson = false;
    $hasStyleCss = false;
    $themeJsonRaw = null;
    $totalBytes = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if ($stat === false) {
            $zip->close();
            return ['ok' => false, 'error' => 'Die ZIP-Datei konnte nicht gelesen werden.'];
        }
        $name = (string) $stat['name'];
        $totalBytes += (int) $stat['size'];
        if ($totalBytes > 10 * 1024 * 1024) {
            $zip->close();
            return ['ok' => false, 'error' => 'Die ZIP-Datei ist zu groß (entpackt über 10 MB).'];
        }
        // Verzeichnisse: nur Stammverzeichnis erlaubt, kein Traversal.
        if (str_ends_with($name, '/')) {
            if (str_contains($name, '..') || str_starts_with($name, '/') || substr_count($name, '/') > 1) {
                $zip->close();
                return ['ok' => false, 'error' => 'Ungültiger Ordner in der ZIP-Datei: ' . $name];
            }
            continue;
        }
        if (str_starts_with($name, '/') || str_starts_with($name, '\\') || str_contains($name, '..') || str_contains($name, '\\') || substr_count($name, '/') > 0) {
            $zip->close();
            return ['ok' => false, 'error' => 'Ungültiger Dateipfad in der ZIP-Datei (nur Dateien im Stammverzeichnis erlaubt, kein „../"): ' . $name];
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, $badExt, true)) {
            $zip->close();
            return ['ok' => false, 'error' => 'PHP-/Script-Dateien sind in Themes nicht erlaubt: ' . $name . ' (Themes dürfen nur CSS, Bilder und theme.json enthalten).'];
        }
        if (!in_array($ext, $allowedExt, true)) {
            $zip->close();
            return ['ok' => false, 'error' => 'Dateityp nicht erlaubt: ' . $name . ' (erlaubt: .css, .png, .jpg, .webp, .svg, theme.json).'];
        }
        if ($name === 'theme.json') {
            $hasThemeJson = true;
            $themeJsonRaw = $zip->getFromIndex($i);
        }
        if ($name === 'style.css') {
            $hasStyleCss = true;
        }
        if ($ext === 'svg') {
            $content = (string) $zip->getFromIndex($i);
            if (preg_match('/<script|javascript\s*:|on\w+\s*=/i', $content) === 1) {
                $zip->close();
                return ['ok' => false, 'error' => 'SVG-Datei enthält Script-Code und wird abgelehnt: ' . $name];
            }
        }
        if ($ext === 'json' && $name !== 'theme.json') {
            $zip->close();
            return ['ok' => false, 'error' => 'Nur theme.json als JSON-Datei erlaubt: ' . $name];
        }
    }
    if (!$hasThemeJson) {
        $zip->close();
        return ['ok' => false, 'error' => 'Fehlende theme.json — ein Theme braucht eine theme.json mit name und slug (siehe Anleitung unten).'];
    }
    if (!$hasStyleCss) {
        $zip->close();
        return ['ok' => false, 'error' => 'Fehlende style.css — ein Theme braucht eine style.css im Stammverzeichnis.'];
    }
    $meta = json_decode((string) $themeJsonRaw, true);
    if (!is_array($meta) || trim((string) ($meta['name'] ?? '')) === '') {
        $zip->close();
        return ['ok' => false, 'error' => 'theme.json ist ungültig (kein gültiges JSON oder Feld „name" fehlt).'];
    }
    $slug = normalizeThemeSlug((string) ($meta['slug'] ?? ''));
    if ($slug === '') {
        $zip->close();
        return ['ok' => false, 'error' => 'theme.json: Feld „slug" fehlt oder ist ungültig (nur Kleinbuchstaben, Zahlen, - und _ erlaubt, z. B. „mein-theme").'];
    }
    $zip->close();
    return ['ok' => true, 'slug' => $slug, 'meta' => $meta];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'aktivieren') {
        $slug = normalizeThemeSlug((string) ($_POST['slug'] ?? ''));
        if ($slug === '' || !isValidTheme($slug)) {
            $error = 'Dieses Theme ist nicht installiert oder der Slug ist ungültig.';
        } else {
            setSetting('active_theme', $slug);
            $meta = readThemeMeta($slug);
            $msg = 'Theme „' . ($meta['name'] ?? $slug) . '" ist jetzt aktiv (gilt für die ganze Seite, Frontend + Admin-Panel).';
            auditLog('theme_aktiviert', 'Theme aktiviert: ' . $slug . ' („' . ($meta['name'] ?? $slug) . '").');
        }
    } elseif ($action === 'schnee') {
        // v8.4.0: Schneefall des Weihnachts-Themes an/aus.
        setSetting('christmas_snow', isset($_POST['christmas_snow']) ? '1' : '0');
        $msg = 'Schneefall im Weihnachts-Theme ist jetzt ' . (isset($_POST['christmas_snow']) ? 'an' : 'aus') . '.';
        auditLog('theme_schnee', 'Weihnachts-Schneefall: ' . (isset($_POST['christmas_snow']) ? 'an' : 'aus') . '.');
    } elseif ($action === 'loeschen') {
        $slug = normalizeThemeSlug((string) ($_POST['slug'] ?? ''));
        $active = activeThemeSlug();
        if ($slug === '') {
            $error = 'Kein Theme gewählt.';
        } elseif ($slug === $active) {
            $error = 'Das aktive Theme kann nicht gelöscht werden. Bitte zuerst ein anderes Theme aktivieren.';
        } elseif (in_array($slug, builtinThemes(), true)) {
            $error = 'Eingebaute Themes (Discord Night, Modern Cards, Classic Board) können nicht gelöscht werden — nur durch Aktivieren eines anderen Themes deaktiviert.';
        } elseif (!is_dir(__DIR__ . '/../themes/' . $slug)) {
            $error = 'Dieses Theme ist nicht installiert.';
        } else {
            themeDeleteDir(__DIR__ . '/../themes/' . $slug);
            $msg = 'Theme „' . $slug . '" gelöscht.';
            auditLog('theme_geloescht', 'Theme gelöscht: ' . $slug . '.');
        }
    } elseif ($action === 'hochladen') {
        $file = $_FILES['theme_zip'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = 'Keine ZIP-Datei hochgeladen oder Upload fehlgeschlagen (Fehler-Code ' . (int) ($file['error'] ?? 0) . ').';
        } elseif ((int) $file['size'] > 5 * 1024 * 1024) {
            $error = 'Die ZIP-Datei ist größer als 5 MB.';
        } elseif (!str_ends_with(strtolower((string) $file['name']), '.zip')) {
            $error = 'Bitte eine .zip-Datei hochladen.';
        } else {
            $check = themeValidateZip((string) $file['tmp_name']);
            if (!$check['ok']) {
                $error = $check['error'];
            } else {
                $slug = (string) $check['slug'];
                $target = __DIR__ . '/../themes/' . $slug;
                if (is_dir($target)) {
                    $error = 'Ein Theme mit dem Slug „' . $slug . '" existiert schon. Bitte zuerst das alte Theme löschen oder den Slug in der theme.json ändern.';
                } else {
                    $zip = new ZipArchive();
                    if ($zip->open((string) $file['tmp_name']) !== true || $zip->extractTo($target) !== true) {
                        $zip->close();
                        themeDeleteDir($target);
                        $error = 'Die ZIP-Datei konnte nicht entpackt werden.';
                    } else {
                        $zip->close();
                        // Nach dem Entpacken: Symlinks entfernen (Sicherheit).
                        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
                        foreach ($it as $item) {
                            if ($item->isLink()) {
                                @unlink($item->getPathname());
                            }
                        }
                        $msg = 'Theme „' . (string) ($check['meta']['name'] ?? $slug) . '" hochgeladen. Du kannst es jetzt unten aktivieren.';
                        auditLog('theme_hochgeladen', 'Theme hochgeladen: ' . $slug . ' („' . (string) ($check['meta']['name'] ?? $slug) . '").');
                    }
                }
            }
        }
    }
}
$themes = installedThemes();
$active = activeThemeSlug();
?>
<?php admin_page_start('Themes', 'themes', [
    'subtitle' => 'Nur EIN Theme ist aktiv — für die ganze Seite (Frontend + Admin-Panel). Mitglieder und Gäste können das Design nicht wechseln.',
]); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-error"><?php echo e($error); ?></p><?php endif; ?>

<div class="card">
  <h2>Theme hochladen</h2>
  <p class="muted">ZIP-Datei (max. 5 MB) mit <code>theme.json</code> + <code>style.css</code> im Stammverzeichnis. Erlaubt sind nur CSS, Bilder (<code>.png</code>, <code>.jpg</code>, <code>.webp</code>, <code>.svg</code> ohne Script), <code>theme.json</code> und <code>screenshot.png</code> — <strong>keine PHP-Dateien</strong> (Sicherheit). Nach dem Upload erscheint das Theme unten in der Liste und kann aktiviert werden.</p>
  <form method="post" action="themes.php" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="hochladen">
    <label>Theme-ZIP (max. 5 MB)
      <input type="file" name="theme_zip" accept=".zip" required>
    </label>
    <button class="btn" type="submit">Theme hochladen</button>
  </form>
</div>

<div class="card">
  <h2>🎄 Weihnachts-Theme</h2>
  <p class="muted">Das modernisierte Weihnachts-Theme (Tannengrün, Rot, Gold, Lichterkette, „Merry Christmas“-Schriftzug) wird mit v8.4.0 automatisch aktiviert. Zurück geht es jederzeit unten über „Aktivieren“ beim Primetime-Theme.</p>
  <form method="post" action="themes.php">
    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
    <input type="hidden" name="action" value="schnee">
    <label class="check"><input type="checkbox" name="christmas_snow" value="1"<?php echo setting('christmas_snow', '1') === '1' ? ' checked' : ''; ?>> ❄️ Schneefall im Weihnachts-Theme anzeigen</label>
    <button class="btn btn-small" type="submit">Speichern</button>
  </form>
</div>

<h2>Installierte Themes (<?php echo count($themes); ?>)</h2>
<div class="cards">
<?php foreach ($themes as $slug => $meta): ?>
  <?php $shot = themeScreenshotUrl($slug); $isActive = $slug === $active; ?>
  <article class="card">
    <?php if ($shot !== ''): ?>
      <p><img src="<?php echo e($shot); ?>" alt="Vorschau: <?php echo e((string) $meta['name']); ?>" style="width:100%;border-radius:10px;border:1px solid var(--line);"></p>
    <?php else: ?>
      <p><span class="muted small" style="display:block;border:1px dashed var(--line);border-radius:10px;padding:24px;text-align:center;">Keine Vorschau vorhanden</span></p>
    <?php endif; ?>
    <h3><?php echo e((string) $meta['name']); ?> <?php if ($isActive): ?><span class="badge badge-ok">Aktiv</span><?php else: ?><span class="badge badge-muted">Inaktiv</span><?php endif; ?> <?php if (!empty($meta['season'])): ?><span class="badge badge-info">Saison</span><?php endif; ?></h3>
    <p class="muted small">Slug: <code><?php echo e($slug); ?></code><br>Version: <?php echo e((string) $meta['version']); ?> · Autor: <?php echo e((string) $meta['author'] !== '' ? (string) $meta['author'] : '—'); ?><?php if (!empty($meta['author_uri'])): ?> · <a href="<?php echo e((string) $meta['author_uri']); ?>" target="_blank" rel="noopener">Autor-Website ↗</a><?php endif; ?><br><?php echo !empty($meta['builtin']) ? 'Eingebautes Theme (nicht löschbar)' : 'Hochgeladenes Theme'; ?></p>
    <?php if (trim((string) $meta['description']) !== ''): ?><p><?php echo e((string) $meta['description']); ?></p><?php endif; ?>
    <div class="filter-bar">
      <?php if (!$isActive): ?>
        <form method="post" action="themes.php" class="inline-form">
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="aktivieren">
          <input type="hidden" name="slug" value="<?php echo e($slug); ?>">
          <button class="btn btn-small" type="submit">Aktivieren</button>
        </form>
      <?php endif; ?>
      <?php if (!$isActive && empty($meta['builtin'])): ?>
        <form method="post" action="themes.php" class="inline-form" data-confirm='Theme „<?php echo e((string) $meta['name']); ?>“ wirklich löschen?' >
          <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
          <input type="hidden" name="action" value="loeschen">
          <input type="hidden" name="slug" value="<?php echo e($slug); ?>">
          <button class="btn btn-small btn-danger" type="submit">Löschen</button>
        </form>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>
</div>

<div class="card">
  <h2>Eigenes Theme bauen</h2>
  <p class="muted">Ein Theme ist ein Ordner <code>themes/&lt;slug&gt;/</code> mit mindestens <code>theme.json</code> und <code>style.css</code> (optional <code>admin.css</code> für das Admin-Panel und <code>screenshot.png</code> als Vorschaubild, empfohlen 800×500). Als ZIP hochladen — oder den Ordner direkt auf den Server kopieren. Die <code>style.css</code> muss das komplette Frontend-CSS enthalten (Variablen + Layout); die eingebauten Themes in <code>themes/discord-night/</code> usw. sind gute Vorlagen.</p>
  <pre><code>{
  "name": "Mein Theme",
  "slug": "mein-theme",
  "version": "1.0",
  "author": "Dein Name",
  "description": "Kurze Beschreibung des Themes.",
  "author_uri": "https://example.de/"
}</code></pre>
  <p class="muted small">Regeln: <code>slug</code> nur Kleinbuchstaben, Zahlen, <code>-</code> und <code>_</code>. Kein PHP, kein JavaScript im Theme — nur CSS und Bilder. Der Slug in der <code>theme.json</code> bestimmt den Ordnernamen.</p>
</div>
<?php admin_page_end(); ?>
