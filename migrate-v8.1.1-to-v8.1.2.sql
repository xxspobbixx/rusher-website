-- rusher-website v8.1.2 — Hotfix: Diagnose-Fehlalarm (Chat-Normalisierung).
-- Kein Schema-Wechsel: nur Changelog + Version, idempotent.
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.2 — Hotfix: Diagnose-Fehlalarm behoben', 'Die Diagnose meldete einen Fehler bei der Chat-Leiste, obwohl der Chat korrekt lud: Die Prüfung verbot ein Muster, das in der Normalisierungs-Funktion selbst steht. Die Prüfung kontrolliert jetzt, dass die Unterhaltungs-Liste vor dem Iterieren normalisiert wird. Kein Funktionswechsel am Chat.', '8.1.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.2')
  ON DUPLICATE KEY UPDATE `value` = '8.1.2';
