-- v8.9.1 -> v8.9.2: Admin-Panel komplett mobil angepasst, kein Schema-Wechsel.
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.9.2 — Admin-Panel mobil angepasst', 'Das komplette Admin-Panel ist jetzt für Handys angepasst: Tabellen (u. a. Mitglieder) werden zu Karten mit Spaltennamen, Filter und Formulare stapeln sich, Buttons sind mindestens 44px hoch, Sidebar und Topbar passen in 360/390px Breite und nichts läuft mehr seitlich aus dem Bild. Dazu wegklickbarer Update-Hinweis im Admin-Panel (auch Plugin-Updates) und Admin-Dashboard-Plugin v1.0.2 mit mobilen Karten, Tabs und Aufgabenliste (Plugin Manager → Plugin-Updates).', '8.9.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.9.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.9.2')
  ON DUPLICATE KEY UPDATE `value` = '8.9.2';
