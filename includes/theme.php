<?php
// v6.5: Theme-Manager — mehrere Stile, inspiriert vom Theme-Manager des
// Primetime-Network-Modells (dort u. a. forum_style_discord_night,
// forum_style_modern_cards, forum_style_classic_board — hier alles frisch
// geschrieben, kein Code aus dem Modell übernommen).
// Standard: discord_night (dunkles Discord-Night-Design, Discord-artige
// Farben, Karten mit abgerundeten Ecken, Blurple-Akzent). Alternativen:
// modern_cards (helles Karten-Design) und classic_board (klassisches
// Board-Design, eckiger, blau-grau). Die Auswahl wird serverseitig in
// Session + Cookie (1 Jahr) gespeichert und gilt für Frontend UND
// Admin-Panel. Umschalter: Header/Footer (Formular nach theme.php) und
// Admin-Topbar. Kein localStorage mehr — der Server entscheidet, damit
// das Theme auch nach Hard-Reload und auf dem Handy sofort stimmt.
declare(strict_types=1);

/** Alle Themes: Slug => Anzeige-Name. */
function availableThemes(): array
{
    return [
        'discord_night' => 'Discord Night',
        'modern_cards' => 'Modern Cards',
        'classic_board' => 'Classic Board',
    ];
}

/** Standard-Theme (dunkles Discord-Night-Design). */
function defaultTheme(): string
{
    return 'discord_night';
}

function isValidTheme(string $slug): bool
{
    return isset(availableThemes()[$slug]);
}

/** Aktuelles Theme: Session, sonst Cookie, sonst Standard. */
function currentTheme(): string
{
    $fromSession = (string) ($_SESSION['r2510_theme'] ?? '');
    if (isValidTheme($fromSession)) {
        return $fromSession;
    }
    $fromCookie = (string) ($_COOKIE['r2510_theme'] ?? '');
    if (isValidTheme($fromCookie)) {
        return $fromCookie;
    }
    return defaultTheme();
}

/** CSS-Klasse für <html>/<body>: theme-discord-night usw. */
function themeClass(): string
{
    return 'theme-' . str_replace('_', '-', currentTheme());
}

/** Theme setzen (Session + Cookie, 1 Jahr). Gibt false bei unbekanntem Slug. */
function setTheme(string $slug): bool
{
    if (!isValidTheme($slug)) {
        return false;
    }
    $_SESSION['r2510_theme'] = $slug;
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        $path = (defined('BASE_URL') ? (string) BASE_URL : '') . '/';
        setcookie('r2510_theme', $slug, time() + 365 * 86400, $path === '//' ? '/' : $path, '', false, false);
    }
    return true;
}

/** Umschalter-Formular (Header/Footer/Admin-Topbar). $next = Rücksprung-URL. */
function themeSwitcherHtml(string $next = ''): string
{
    if ($next === '') {
        $next = (string) ($_SERVER['REQUEST_URI'] ?? 'index.php');
    }
    $current = currentTheme();
    $html = '<form class="theme-switcher" action="' . e(url('theme.php')) . '" method="get">'
        . '<label class="theme-switcher-label" for="themeSelect">Design</label>'
        . '<select id="themeSelect" name="theme" aria-label="Design wählen" onchange="this.form.submit()">';
    foreach (availableThemes() as $slug => $label) {
        $html .= '<option value="' . e($slug) . '"' . ($slug === $current ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $html .= '</select>'
        . '<input type="hidden" name="next" value="' . e($next) . '">'
        . '<noscript><button class="btn btn-small" type="submit">OK</button></noscript>'
        . '</form>';
    return $html;
}
