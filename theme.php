<?php
// v6.5: Theme-Umschalter — setzt das Design (Session + Cookie) und springt
// zur aufrufenden Seite zurück. Erreichbar für Gäste und Mitglieder.
// Nur relative Rücksprung-URLs innerhalb der Seite sind erlaubt
// (Datei im Projekt-Root oder in admin/, sonst Startseite).
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';

setTheme((string) ($_GET['theme'] ?? ''));

$next = (string) ($_GET['next'] ?? '');
$target = 'index.php';
if ($next !== '') {
    $parts = parse_url($next);
    if (is_array($parts) && empty($parts['scheme']) && empty($parts['host'])) {
        $path = ltrim((string) ($parts['path'] ?? ''), '/');
        $base = ltrim(defined('BASE_URL') ? (string) BASE_URL : '', '/');
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base) + 1);
        }
        if (preg_match('#^(admin/)?[A-Za-z0-9._-]+\.php$#', $path) === 1) {
            $target = $path;
            if (!empty($parts['query'])) {
                $target .= '?' . $parts['query'];
            }
        }
    }
}
header('Location: ' . $target);
exit;
