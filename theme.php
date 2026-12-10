<?php
// v6.7: Kein Nutzer-Theme-Wechsel mehr — es gibt nur EIN aktives Theme
// für die ganze Seite, das der Admin unter System → Themes wählt
// (admin/themes.php, settings.active_theme). Diese Datei existiert nur
// noch aus Kompatibilität (alte Links/Lesezeichen) und leitet immer auf
// die Startseite weiter. Session-/Cookie-Auswahl aus v6.5 wird ignoriert.
declare(strict_types=1);
header('Location: index.php');
exit;
