<?php
// v9.3.0: Berechtigungen sind jetzt Teil des Gruppen-Editors
// (admin/gruppen.php#matrix). Diese Seite leitet nur noch weiter und
// übernimmt dabei eine übergebene Matrix-Gruppe (?matrix=<id>).
declare(strict_types=1);

$matrix = (int) ($_GET['matrix'] ?? 0);
$target = 'gruppen.php' . ($matrix > 0 ? '?matrix=' . $matrix : '') . '#matrix';
header('Location: ' . $target, true, 302);
exit;
