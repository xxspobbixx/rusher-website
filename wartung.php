<?php
// v6.5: Wartungsseite — wird im Wartungsmodus (Einstellungen → Wartungsmodus)
// allen außer Panel-Admins gezeigt. Login für Admins bleibt über
// admin/login.php erreichbar. Eigenständige Seite (kein Header-Menü),
// damit sie auch ohne Login und ohne Navigation funktioniert.
declare(strict_types=1);
require_once __DIR__ . '/includes/member_auth.php';
$wartungMsg = setting('maintenance_message', 'Wir arbeiten gerade an der Seite — bitte in Kürze wieder vorbeischauen.');
http_response_code(503);
?>
<!DOCTYPE html>
<html lang="de" class="<?php echo e(themeClass()); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Wartungsarbeiten · <?php echo e(setting('site_title', 'rusher2510')); ?></title>
<link rel="stylesheet" href="<?php echo e(asset('assets/css/style.css')); ?>">
</head>
<body>
<main>
<section class="section">
  <div class="container narrow">
    <p class="eyebrow">rusher2510</p>
    <h1>Wartungsarbeiten</h1>
    <p class="lead"><?php echo nl2br(e($wartungMsg)); ?></p>
    <p class="muted">Die Seite ist gleich wieder da. Mitglieder und Gäste sehen währenddessen nur diese Seite — der Admin-Login bleibt erreichbar.</p>
    <p><a class="btn" href="admin/login.php">Admin-Login →</a></p>
  </div>
</section>
</main>
</body>
</html>
