-- rusher-website v7.2 — Migration von v7.1 auf v7.2 (REINES DESIGN-UPDATE)
-- Keine Tabellen- oder Spaltenänderung nötig: v7.2 ändert nur Design
-- (CSS in themes/*/style.css + assets/css/style.css, Admin-CSS,
-- Chatbar-CSS) und die HTML-Struktur von mein-profil.php / profil.php
-- (Profil-Hero mit Cover + großem Avatar, Statistik-Grid als Karten).
-- Alle Daten, URLs, Menüs, Berechtigungen und Funktionen bleiben wie
-- in v7.1. Idempotent: mehrfaches Importieren ist ungefährlich.
-- Für ein Update ist diese Datei NICHT nötig — v7.2-Dateien über die
-- alten kopieren (eigene includes/config.php NICHT überschreiben) und
-- install/?repair=1 aufrufen; der Installer legt fehlende Tabellen/
-- Spalten selbst an und setzt site_version = '7.2'. Alternativ diese
-- Datei importieren. Danach im Browser einmal hart neu laden (Strg+F5)
-- — alle CSS/JS-Links tragen jetzt ?v=7.2 (Cache-Buster gegen altes CSS).

-- v7.2: Version setzen (setzt kein Demo zurück, ändert keine Daten).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.2')
  ON DUPLICATE KEY UPDATE `value` = '7.2';

-- v7.2: Standard-Theme Primetime (hell) — stellt nur den alten Standard
-- 'discord-night' um; ein bewusst gewähltes anderes Theme bleibt.
UPDATE settings SET `value` = 'primetime' WHERE `key` = 'active_theme' AND `value` = 'discord-night';
