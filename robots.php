<?php
// robots.txt (v7.4: CORE — kein Plugin nötig, wird von robots.txt im
// Paket-Root ergänzt; diese Datei dient als Fallback, falls die
// statische robots.txt beim Update nicht mitkopiert wurde).
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo.php';
header('Content-Type: text/plain; charset=utf-8');
$static = __DIR__ . '/robots.txt';
if (is_file($static)) {
    echo file_get_contents($static);
    exit;
}
echo seoDefaultRobotsTxt(seoSiteUrl());
