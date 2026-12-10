<?php
// XML-Sitemap (v7.4: CORE — kein Plugin nötig). Nur öffentliche Seiten,
// Artikel, News, Events und öffentlich lesbare Forum-Kategorien.
// Mitglieder-URLs (Wall, Mitglieder, Profile, Nachrichten, Shoutbox,
// Squads, APK …) erscheinen hier NICHT. Erreichbar als /sitemap.xml
// (Rewrite in .htaccess) und als /sitemap.php.
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo.php';
header('Content-Type: application/xml; charset=utf-8');
$base = seoSiteUrl();
if ($base === '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $base = $host !== '' ? $scheme . '://' . $host : '';
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach (seoSitemapUrls() as $path => $date) {
    echo '  <url><loc>' . e($base . '/' . ltrim($path, '/')) . '</loc><lastmod>' . e($date) . '</lastmod></url>' . "\n";
}
echo '</urlset>';
