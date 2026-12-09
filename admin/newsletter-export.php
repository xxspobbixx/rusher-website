<?php
// CSV-Export der aktiven Newsletter-Abonnenten (keine HTML-Ausgabe).
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$pdo = getPDO();
$rows = $pdo->query('SELECT email, name, subscribed_at FROM {newsletter_subscribers} WHERE active = 1 ORDER BY subscribed_at DESC, id DESC')->fetchAll();
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="newsletter-abonnenten.csv"');
$out = fopen('php://output', 'wb');
if ($out !== false) {
    fputcsv($out, ['email', 'name', 'subscribed_at'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [(string) $r['email'], (string) $r['name'], (string) $r['subscribed_at']], ';');
    }
    fclose($out);
}
exit;
