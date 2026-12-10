<?php
// XML-Sitemap (Plugin SEO-Paket, v7.3) — öffentliche Seiten, Artikel,
// Events. Nur wenn das Plugin aktiv ist.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/plugins/seo-paket/plugin.php'; // v7.3: Plugin-Funktionen auch bei inaktivem Plugin verfügbar (nur Funktions-Definitionen).
require_once __DIR__ . '/includes/plugins.php';
header('Content-Type: application/xml; charset=utf-8');
if (!isPluginActive('seo-paket')) {
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
    exit;
}
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$base = $host !== '' ? $scheme . '://' . $host . '/' : '/';
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach (seoSitemapUrls() as $path => $date) {
    echo '  <url><loc>' . e($base . ltrim($path, '/')) . '</loc><lastmod>' . e($date) . '</lastmod></url>' . "\n";
}
echo '</urlset>';
