-- rusher-website v7.5 — Migration von v7.4.2 auf v7.5
-- Plugin-Updates über das offizielle Plugin-Repository auf GitHub
-- (xxspobbixx/rusher-website-plugins, öffentlich, kein Token): Der
-- Plugin Manager prüft das Repository (Manifest plugins.json über die
-- GitHub-API, Download über codeload.github.com), zeigt „Update auf
-- vX verfügbar" und aktualisiert jedes Plugin EINZELN per Klick mit
-- denselben Schritten wie der Update-Manager der Seite (Backup des
-- Plugin-Ordners → Download → Entpacken → plugin.json prüfen →
-- Ersetzen → Fertig). Nicht installierte Plugins aus dem Repository
-- können per Klick installiert werden. Neues Plugin
-- „Ankündigungs-Banner & Laufschrift" (deaktiviert mitgeliefert).
-- Idempotent: mehrfaches Importieren ist ungefährlich. Keine neuen
-- Tabellen, keine ENUM-Änderungen — nur Einstellungen + Version.
-- Auch per Update-Manager (ein Klick) oder install/?repair=1 ausführbar.
-- Hinweis: Die neuen/geänderten Dateien (includes/plugin_updates.php,
-- admin/plugins.php, admin/diagnose.php,
-- plugins/ankuendigung-laufschrift/, database.sql) müssen vor oder mit
-- der Migration auf den Server kopiert werden.

-- v7.5: Einstellungen für die Plugin-Update-Prüfung (nur anlegen,
-- wenn sie fehlen — ein selbst eingestelltes Repository bleibt).
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('plugin_update_repo', 'xxspobbixx/rusher-website-plugins'),
  ('plugin_update_last_check', '0'),
  ('plugin_update_manifest', ''),
  ('plugin_update_last_error', '');

-- v7.5: Version setzen.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.5')
  ON DUPLICATE KEY UPDATE `value` = '7.5';

-- v7.5: Changelog-Eintrag (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.5 — Plugin-Updates über GitHub + Ankündigungs-Banner & Laufschrift', 'Der Plugin Manager prüft jetzt das offizielle Plugin-Repository auf GitHub (xxspobbixx/rusher-website-plugins, öffentlich, kein Token nötig) auf neue Plugin-Versionen: Button „Nach Plugin-Updates suchen", automatische Prüfung höchstens 1× pro Stunde, Badge „Update auf vX verfügbar" und jedes Plugin einzeln per Klick aktualisierbar — wie beim Update-Manager der Seite mit Backup des Plugin-Ordners, Download, Entpacken, Prüfung, Ersetzen und Fertig-Meldung. Einstellungen und Aktiv-Status bleiben erhalten, bei einem Fehler bleibt die alte Version unverändert. Plugins aus dem Repository, die noch nicht installiert sind, können per Klick installiert werden. Neu mitgeliefert (deaktiviert): das Plugin „Ankündigungs-Banner & Laufschrift" wie bei Primetime Network. Neue Diagnose-Gruppe „Plugin-Updates".', '7.5', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.5');
