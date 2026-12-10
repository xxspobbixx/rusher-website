<?php
// robots.txt (Plugin SEO-Paket, v7.3) — nur wenn das Plugin aktiv ist.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/plugins/seo-paket/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
require_once __DIR__ . '/includes/plugins.php';
header('Content-Type: text/plain; charset=utf-8');
if (!isPluginActive('seo-paket')) {
    echo "User-agent: *\nDisallow:\n";
    exit;
}
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$base = $host !== '' ? $scheme . '://' . $host . '/' : '/';
echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: /admin/\n";
echo "Disallow: /install/\n";
echo "Disallow: /storage/\n";
echo "Disallow: /login.php\n";
echo "Disallow: /registrieren.php\n";
echo "Sitemap: " . $base . "sitemap.php\n";
