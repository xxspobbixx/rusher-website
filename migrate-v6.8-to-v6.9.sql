-- rusher-website v6.9 — Migration von v6.8 auf v6.9
-- Neu: Ein-Klick-Update (admin/update.php, assets/js/admin.js) — ein
-- Button startet alle 6 Update-Schritte automatisch nacheinander
-- (Backup, Download, Entpacken, Dateien kopieren, DB-Migration,
-- Prüfung), mit Fortschrittsbalken und Schritt-Status live im Browser.
-- Die Schritt-für-Schritt-Logik bleibt als Fallback erhalten
-- (Weiter-Button, falls JavaScript aus ist oder ein Schritt per
-- fetch fehlschlägt). CSRF, POST-only, Backup vorher, Wartungsmodus
-- während des Updates und Audit-Log bleiben wie bisher.
-- Keine neuen Tabellen oder Spalten in v6.9 — nur site_version 6.9.
-- Keine bestehenden Daten werden geändert oder gelöscht.
-- Hinweis: Für ein Update ist diese Datei NICHT nötig — v6.9-Dateien
-- über die alten kopieren (eigene includes/config.php NICHT
-- überschreiben) und install/?repair=1 aufrufen; der Installer legt
-- die neuen Tabellen/Spalten selbst an und setzt site_version = '6.9'.
-- Alternativ diese Datei importieren. Danach im Browser einmal hart
-- neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt ?v=6.9.

-- ============================================================
-- v6.9: Ein-Klick-Update (keine Schema-Änderung)
-- ============================================================
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '6.9')
ON DUPLICATE KEY UPDATE `value` = '6.9';
