<?php
// v6.8: Plugin-System — Plugins liegen in plugins/<slug>/ mit plugin.json
// (name, slug, version, author, description) + plugin.php als Einstieg.
// Aktivierung steht als JSON-Liste im Setting 'active_plugins'.
// Ein Plugin kann eine eigene Admin-Seite unter admin/plugin.php?plugin=<slug>
// öffnen — plugin.php wird dann eingebunden, aber NUR wenn das Plugin aktiv
// ist. Achtung: Plugins führen PHP-Code aus — Upload nur für Panel-Admins.
// ZIP-Upload (max. 5 MB): plugin.json Pflicht, kein Pfad-Traversal, keine
// gefährlichen Dateien außer plugin.php + Assets (.css/.js/.png/.jpg/.webp/.svg).
declare(strict_types=1);

/** Plugin-Verzeichnis (Ordner plugins/ im Seiten-Root). */
function pluginsDir(): string
{
    return __DIR__ . '/../plugins';
}

/** Slug normalisieren: klein, nur a-z0-9-_. */
function normalizePluginSlug(string $slug): string
{
    $slug = strtolower(trim($slug));
    return preg_match('/^[a-z0-9][a-z0-9\-_]*$/', $slug) === 1 ? $slug : '';
}

/** plugin.json eines Plugins lesen (null bei Fehler/Fehlen). */
function readPluginMeta(string $slug): ?array
{
    $slug = normalizePluginSlug($slug);
    if ($slug === '') {
        return null;
    }
    $file = pluginsDir() . '/' . $slug . '/plugin.json';
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data) || trim((string) ($data['name'] ?? '')) === '') {
        return null;
    }
    return [
        'name' => (string) $data['name'],
        'slug' => $slug,
        'version' => (string) ($data['version'] ?? '1.0'),
        'author' => (string) ($data['author'] ?? ''),
        'description' => (string) ($data['description'] ?? ''),
        // v7.3: optionale Kategorie (community, externe_dienste, sicherheit,
        // moderation, inhalt_design, system) — Standard: community.
        'category' => (string) ($data['category'] ?? 'community'),
    ];
}

/** Alle installierten Plugins: slug => Meta. */
function installedPlugins(): array
{
    $out = [];
    $dir = pluginsDir();
    if (is_dir($dir)) {
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $slug = normalizePluginSlug((string) $entry);
            if ($slug === '' || !is_dir($dir . '/' . $entry)) {
                continue;
            }
            $meta = readPluginMeta($slug);
            if ($meta !== null) {
                $out[$slug] = $meta;
            }
        }
    }
    return $out;
}

/** Aktive Plugins als Slug-Liste (Setting 'active_plugins', JSON). */
function activePlugins(): array
{
    $raw = (string) setting('active_plugins', '[]');
    $list = json_decode($raw, true);
    if (!is_array($list)) {
        return [];
    }
    $out = [];
    foreach ($list as $slug) {
        $slug = normalizePluginSlug((string) $slug);
        if ($slug !== '' && isset(installedPlugins()[$slug])) {
            $out[] = $slug;
        }
    }
    return array_values(array_unique($out));
}

/** Ist dieses Plugin aktiv? */
function isPluginActive(string $slug): bool
{
    return in_array(normalizePluginSlug($slug), activePlugins(), true);
}

/** Aktive-Liste speichern (nur installierte Slugs). */
function setActivePlugins(array $slugs): void
{
    $installed = installedPlugins();
    $out = [];
    foreach ($slugs as $slug) {
        $slug = normalizePluginSlug((string) $slug);
        if ($slug !== '' && isset($installed[$slug])) {
            $out[] = $slug;
        }
    }
    setSetting('active_plugins', json_encode(array_values(array_unique($out)), JSON_UNESCAPED_UNICODE));
}

/**
 * Plugin-ZIP prüfen. Gibt ['ok'=>true,'slug'=>..., 'meta'=>...] oder
 * ['ok'=>false,'error'=>...] zurück. Regeln wie beim Theme-Upload, aber:
 * plugin.json + plugin.php Pflicht; PHP nur als plugin.php im Stammverzeichnis;
 * sonst nur Assets (.css/.js/.png/.jpg/.webp/.svg) — auch in Unterordnern
 * (assets/). Kein Pfad-Traversal, keine versteckten Dateien, keine .htaccess.
 */
function validatePluginZip(string $tmpPath): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Die PHP-Erweiterung „zip" fehlt auf dem Server — Plugin-Upload ist nicht möglich.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpPath) !== true) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei ist kaputt oder kein ZIP-Archiv.'];
    }
    $names = [];
    $totalSize = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if ($stat === false) {
            continue;
        }
        $name = (string) $stat['name'];
        $names[] = $name;
        $totalSize += (int) $stat['size'];
    }
    $zip->close();
    if ($totalSize > 10 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei ist zu groß (entpackt über 10 MB).'];
    }
    $allowedExt = ['css', 'js', 'png', 'jpg', 'jpeg', 'webp', 'svg'];
    $hasJson = false;
    $hasPhp = false;
    $jsonContent = null;
    foreach ($names as $name) {
        if ($name === '' || str_ends_with($name, '/')) {
            continue;
        }
        if (str_contains($name, '..') || str_starts_with($name, '/') || str_starts_with($name, '\\')) {
            return ['ok' => false, 'error' => 'Ungültiger Dateipfad in der ZIP-Datei (kein „../" erlaubt): ' . $name];
        }
        if (str_starts_with(basename($name), '.')) {
            return ['ok' => false, 'error' => 'Versteckte Dateien sind nicht erlaubt: ' . $name];
        }
        $parts = explode('/', $name);
        if (count($parts) > 2 || (count($parts) === 2 && $parts[0] !== 'assets')) {
            return ['ok' => false, 'error' => 'Nur Dateien im Stammverzeichnis und im Ordner „assets/" erlaubt: ' . $name];
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === 'php') {
            if ($name !== 'plugin.php') {
                return ['ok' => false, 'error' => 'PHP ist nur als plugin.php im Stammverzeichnis erlaubt: ' . $name];
            }
            $hasPhp = true;
            continue;
        }
        if ($name === 'plugin.json') {
            $hasJson = true;
            continue;
        }
        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'error' => 'Dateityp nicht erlaubt: ' . $name . ' (erlaubt: plugin.php, plugin.json, .css, .js, .png, .jpg, .webp, .svg).'];
        }
    }
    if (!$hasJson) {
        return ['ok' => false, 'error' => 'Fehlende plugin.json — ein Plugin braucht eine plugin.json mit name und slug.'];
    }
    if (!$hasPhp) {
        return ['ok' => false, 'error' => 'Fehlende plugin.php — ein Plugin braucht eine plugin.php als Einstieg.'];
    }
    $zip2 = new ZipArchive();
    if ($zip2->open($tmpPath) !== true) {
        return ['ok' => false, 'error' => 'Die ZIP-Datei konnte nicht gelesen werden.'];
    }
    $jsonContent = $zip2->getFromName('plugin.json');
    $zip2->close();
    if (!is_string($jsonContent)) {
        return ['ok' => false, 'error' => 'plugin.json konnte nicht gelesen werden.'];
    }
    $meta = json_decode($jsonContent, true);
    if (!is_array($meta) || trim((string) ($meta['name'] ?? '')) === '') {
        return ['ok' => false, 'error' => 'plugin.json ist ungültig (kein gültiges JSON oder Feld „name" fehlt).'];
    }
    $slug = normalizePluginSlug((string) ($meta['slug'] ?? ''));
    if ($slug === '') {
        return ['ok' => false, 'error' => 'plugin.json: Feld „slug" fehlt oder ist ungültig (nur Kleinbuchstaben, Zahlen, - und _ erlaubt, z. B. „mein-plugin").'];
    }
    return ['ok' => true, 'slug' => $slug, 'meta' => $meta];
}

/** Ein Plugin-Verzeichnis rekursiv löschen (nur unter plugins/). */
function deletePluginDir(string $slug): bool
{
    $slug = normalizePluginSlug($slug);
    if ($slug === '') {
        return false;
    }
    $dir = realpath(pluginsDir() . '/' . $slug);
    $base = realpath(pluginsDir());
    if ($dir === false || $base === false || !str_starts_with($dir, $base . DIRECTORY_SEPARATOR)) {
        return false;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        if ($file->isDir()) {
            @rmdir($file->getPathname());
        } else {
            @unlink($file->getPathname());
        }
    }
    return @rmdir($dir);
}

/**
 * v7.3: plugin.php aktiver Plugins laden (nur Funktions-Definitionen —
 * die Datei gibt nichts aus; die Admin-Seite liegt in admin.php und wird
 * nur über admin/plugin.php geöffnet). Fehler in einem Plugin dürfen die
 * Seite nie brechen. Wird am Ende von includes/functions.php aufgerufen.
 */
function loadActivePlugins(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        foreach (activePlugins() as $slug) {
            $file = pluginsDir() . '/' . $slug . '/plugin.php';
            if (!is_file($file)) {
                continue;
            }
            try {
                require_once $file;
            } catch (Throwable $ex) {
            }
        }
    } catch (Throwable $ex) {
    }
}

/** Plugin-Einstellung lesen (Prefix plugin_<slug>_, Standard ''). */
function pluginSetting(string $slug, string $key, string $default = ''): string
{
    return setting('plugin_' . normalizePluginSlug($slug) . '_' . $key, $default);
}

/** Plugin-Einstellung schreiben (Prefix plugin_<slug>_). */
function pluginSetSetting(string $slug, string $key, string $value): void
{
    setSetting('plugin_' . normalizePluginSlug($slug) . '_' . $key, $value);
}

/** Ist diese Plugin-Einstellung gesetzt (nicht leer)? Für Geheimnisse (nur gesetzt/nicht gesetzt anzeigen). */
function pluginSettingSet(string $slug, string $key): bool
{
    return pluginSetting($slug, $key) !== '';
}

/**
 * v7.3: Einstellungs-Formular für ein Plugin (Admin-Seite). Felder:
 * ['key'=>..., 'label'=>..., 'type'=>'text'|'password'|'checkbox'|'textarea',
 *  'hint'=>..., 'secret'=>true]. Geheimnisse werden nie im Klartext
 * angezeigt (nur „gesetzt"/„nicht gesetzt"), leer lassen = behalten.
 * Speichert bei POST (CSRF wird vom Aufrufer geprüft — hier zusätzlich).
 * Gibt '' oder 'Gespeichert.' zurück.
 */
function pluginSettingsForm(string $slug, array $fields): string
{
    $slug = normalizePluginSlug($slug);
    $msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['plugin_einstellungen'] ?? '') === $slug) {
        csrf_check();
        foreach ($fields as $f) {
            $key = (string) ($f['key'] ?? '');
            if ($key === '') {
                continue;
            }
            if (($f['type'] ?? 'text') === 'checkbox') {
                pluginSetSetting($slug, $key, isset($_POST['ps_' . $key]) ? '1' : '0');
            } else {
                $val = trim((string) ($_POST['ps_' . $key] ?? ''));
                if (!empty($f['secret']) && $val === '') {
                    continue; // Geheimnis behalten.
                }
                pluginSetSetting($slug, $key, $val);
            }
        }
        $msg = 'Einstellungen gespeichert.';
    }
    $html = '';
    if ($msg !== '') {
        $html .= '<p class="alert">' . e($msg) . '</p>';
    }
    $html .= '<form method="post" action="" class="form-block">';
    $html .= '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    $html .= '<input type="hidden" name="plugin_einstellungen" value="' . e($slug) . '">';
    foreach ($fields as $f) {
        $key = (string) ($f['key'] ?? '');
        $label = (string) ($f['label'] ?? $key);
        $type = (string) ($f['type'] ?? 'text');
        $hint = (string) ($f['hint'] ?? '');
        $val = pluginSetting($slug, $key, (string) ($f['default'] ?? ''));
        $html .= '<label>' . e($label);
        if ($hint !== '') {
            $html .= ' <span class="muted small">' . e($hint) . '</span>';
        }
        if ($type === 'checkbox') {
            $html .= '<br><input type="checkbox" name="ps_' . e($key) . '" value="1"' . ($val === '1' ? ' checked' : '') . '> Aktiviert';
        } elseif ($type === 'textarea') {
            $html .= '<textarea name="ps_' . e($key) . '" rows="3">' . e($val) . '</textarea>';
        } elseif (!empty($f['secret'])) {
            $html .= '<br><span class="muted small">Status: ' . (pluginSettingSet($slug, $key) ? '✅ gesetzt' : '❌ nicht gesetzt') . ' — leer lassen = behalten.</span>';
            $html .= '<input type="password" name="ps_' . e($key) . '" autocomplete="off" placeholder="Neu setzen …">';
        } else {
            $html .= '<input type="text" name="ps_' . e($key) . '" value="' . e($val) . '">';
        }
        $html .= '</label>';
    }
    $html .= '<button class="btn" type="submit">Einstellungen speichern</button></form>';
    return $html;
}

/**
 * v7.3: Benachrichtigungs-Dispatcher — ruft alle aktiven
 * Benachrichtigungs-Plugins (Discord-Webhook, Telegram-Bridge) für neue
 * Inhalte (Wall/Forum/Event). Fehler werden ignoriert (nichts kaputt).
 */
function pluginNotifyNewContent(string $type, string $title, string $url): void
{
    if (!in_array($type, ['wall', 'forum', 'event'], true)) {
        return;
    }
    try {
        if (isPluginActive('discord-webhook') && function_exists('discordWebhookNotify')) {
            discordWebhookNotify($type, $title, $url);
        }
        if (isPluginActive('telegram-bridge') && function_exists('telegramBridgeNotify')) {
            telegramBridgeNotify($type, $title, $url);
        }
    } catch (Throwable $ex) {
    }
}
