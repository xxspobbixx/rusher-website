<?php
// v7.9: Die APK-Downloads sind in den Store umgezogen (store.php) —
// alte Links/Bookmarks leiten dorthin um (Kategorie „Apps (APK)“).
// Eigene APKs hochladen geht weiterhin über apk-hochladen.php.
declare(strict_types=1);
header('Location: store.php?kat=' . urlencode('Apps (APK)'), true, 302);
exit;
