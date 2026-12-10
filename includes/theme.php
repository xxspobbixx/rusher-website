<?php
// v6.7: Theme-Manager wie bei WordPress — nur EIN Theme ist aktiv, für
// die ganze Seite (Frontend + Admin-Panel). Der Admin wählt es unter
// System → Themes (admin/themes.php); Mitglieder und Gäste können das
// Design NICHT mehr wechseln — es gibt keinen Umschalter mehr im
// Header/Footer/Admin-Topbar und theme.php wechselt nichts mehr.
// Themes liegen in themes/<slug>/ mit theme.json + style.css (dazu
// optional admin.css + screenshot.png). Das aktive Theme steht in
// settings.active_theme (Standard 'primetime'). Fehlt der
// Theme-Ordner oder die CSS-Datei, greift das eingebaute Fallback-CSS
// aus assets/css/. Alte Slugs mit Unterstrich (discord_night) werden
// auf Bindestrich gemappt, damit alte Einstellungen weiter funktionieren.
declare(strict_types=1);

/** Eingebaute Themes — können im Theme-Manager nicht gelöscht werden. */
function builtinThemes(): array
{
    // v6.8: + 5 eingebaute Saison-Themes (nicht löschbar, nur aktivierbar).
    return ['primetime', 'discord-night', 'modern-cards', 'classic-board', 'weihnachten', 'halloween', 'sommer', 'winter', 'fruehling'];
}

/** Slug normalisieren: klein, Unterstrich → Bindestrich, nur a-z0-9-_. */
function normalizeThemeSlug(string $slug): string
{
    $slug = strtolower(trim(str_replace('_', '-', $slug)));
    return preg_match('/^[a-z0-9][a-z0-9\-_]*$/', $slug) === 1 ? $slug : '';
}

/** theme.json eines Themes lesen (null bei Fehler/Fehlen). */
function readThemeMeta(string $slug): ?array
{
    $slug = normalizeThemeSlug($slug);
    if ($slug === '') {
        return null;
    }
    $file = __DIR__ . '/../themes/' . $slug . '/theme.json';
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
        'author_uri' => (string) ($data['author_uri'] ?? ''),
        'builtin' => in_array($slug, builtinThemes(), true),
        // v6.8: Saison-Themes (themes/<slug>/theme.json: "season": true).
        'season' => (bool) ($data['season'] ?? false),
        'category' => (string) ($data['category'] ?? ''),
    ];
}

/** Fallback-Meta für ein eingebautes Theme (wenn theme.json fehlt). */
function builtinThemeFallbackMeta(string $slug): array
{
    $names = [
        'primetime' => 'Primetime',
        'discord-night' => 'Discord Night',
        'modern-cards' => 'Modern Cards',
        'classic-board' => 'Classic Board',
        'weihnachten' => 'Weihnachten',
        'halloween' => 'Halloween',
        'sommer' => 'Sommer',
        'winter' => 'Winter',
        'fruehling' => 'Frühling',
    ];
    return [
        'name' => $names[$slug] ?? $slug,
        'slug' => $slug,
        'version' => SITE_VERSION,
        'author' => 'rusher2510',
        'description' => 'Eingebautes Theme.',
        'author_uri' => '',
        'builtin' => true,
    ];
}

/** Alle installierten Themes: slug => Meta (aus themes/<slug>/theme.json). */
function installedThemes(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $out = [];
    $dir = __DIR__ . '/../themes';
    if (is_dir($dir)) {
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $slug = normalizeThemeSlug((string) $entry);
            if ($slug === '' || !is_dir($dir . '/' . $entry)) {
                continue;
            }
            $meta = readThemeMeta($slug);
            if ($meta !== null) {
                $out[$slug] = $meta;
            }
        }
    }
    // Eingebaute Themes immer anbieten, auch wenn der Ordner fehlt.
    foreach (builtinThemes() as $slug) {
        if (!isset($out[$slug])) {
            $out[$slug] = readThemeMeta($slug) ?? builtinThemeFallbackMeta($slug);
        }
    }
    $cache = $out;
    return $cache;
}

/** Alle Themes: Slug => Anzeige-Name (für Listen/Auswahl). */
function availableThemes(): array
{
    $out = [];
    foreach (installedThemes() as $slug => $meta) {
        $out[$slug] = (string) $meta['name'];
    }
    return $out;
}

/** Standard-Theme (helles Primetime-Design, ab v7.2). */
function defaultTheme(): string
{
    return 'primetime';
}

/** Ist das ein installiertes Theme? */
function isValidTheme(string $slug): bool
{
    $slug = normalizeThemeSlug($slug);
    return $slug !== '' && isset(installedThemes()[$slug]);
}

/** Das aktive Theme (settings.active_theme, sonst Standard). */
function activeThemeSlug(): string
{
    $slug = normalizeThemeSlug(setting('active_theme', defaultTheme()));
    if ($slug === '' || !isValidTheme($slug)) {
        return defaultTheme();
    }
    return $slug;
}

/** Aktuelles Theme (Alias — früher Session/Cookie, jetzt seitenweit eins). */
function currentTheme(): string
{
    return activeThemeSlug();
}

/** CSS-Klasse für <html>/<body>: theme-discord-night usw. */
function themeClass(): string
{
    return 'theme-' . activeThemeSlug();
}

/**
 * URL der CSS-Datei des aktiven Themes.
 * $kind: 'frontend' (style.css) oder 'admin' (admin.css).
 * Fehlt die Datei, greift das eingebaute Fallback-CSS aus assets/css/.
 */
function themeCssUrl(string $kind): string
{
    $file = $kind === 'admin' ? 'admin.css' : 'style.css';
    $slug = activeThemeSlug();
    $rel = 'themes/' . $slug . '/' . $file;
    if (is_file(__DIR__ . '/../' . $rel)) {
        return url($rel) . '?v=' . ASSET_VERSION;
    }
    return asset('assets/css/' . $file);
}

/** Vorschaubild eines Themes (screenshot.png) oder '' (Platzhalter). */
function themeScreenshotUrl(string $slug): string
{
    $slug = normalizeThemeSlug($slug);
    if ($slug === '') {
        return '';
    }
    $rel = 'themes/' . $slug . '/screenshot.png';
    return is_file(__DIR__ . '/../' . $rel) ? url($rel) . '?v=' . ASSET_VERSION : '';
}
