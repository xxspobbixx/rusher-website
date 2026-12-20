-- rusher-website v8.1.1 — Hotfix: Chat-Leiste (convs.forEach), Raum-Duplikate.
-- Gleicher Inhalt für Direkt-Updates von v8.1.0 / v8.0.2 / v8.0.1 / v8.0 /
-- v7.9.4 (Dateiname je nach Ausgangsversion). Für Ausgangsversionen vor
-- v8.1.0 zuerst die v8.1.0-Migration ausführen (neues Chat-System) —
-- der Updater nimmt die passende Datei zur installierten Version.
-- Kein Schema-Wechsel: nur Changelog + Version, idempotent.
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.1 — Hotfix: Chat-Leiste lädt wieder, keine Raum-Duplikate', 'Die Chat-Leiste zeigte „Chats konnten nicht geladen werden: convs.forEach is not a function“ und leere Raum-Listen, weil die API die Unterhaltungen als Objekt statt als Liste lieferte. Chat-Leiste und Chat-Seite normalisieren API-Listen jetzt robust, die API liefert zusätzlich eine flache Liste. Standard-Räume werden jetzt auch übersprungen, wenn ein Raum mit gleichem Namen schon existiert (keine Duplikate mehr), und das Löschen von Räumen im Admin-Panel nutzt eine Zwei-Schritt-Bestätigung in der Seite statt eines Browser-Dialogs.', '8.1.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.1')
  ON DUPLICATE KEY UPDATE `value` = '8.1.1';
