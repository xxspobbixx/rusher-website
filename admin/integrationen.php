<?php
// v7.3: Umbenannt — die Hauptseite heißt „Plugin Manager" (admin/plugins.php).
// Diese Datei leitet nur noch weiter (alte Links bleiben gültig).
declare(strict_types=1);
header('Location: plugins.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''));
exit;
