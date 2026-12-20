-- rusher-website v8.1.6 — Footer aufgeräumt (kompakt, 3 Spalten).
-- Nur Changelog + Version, idempotent. Kein Schema-Wechsel.
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.6 — Footer aufgeräumt', 'Der Footer war mit sechs Gruppen und rund 50 Links zu voll. Jetzt: Marke mit Social-Icons (GitHub, Twitch, YouTube, Discord — je einmal) und drei Spalten Community, Entdecken und Rechtliches mit je höchstens fünf Links, dazu eine schmale Unterleiste mit Copyright und Version. Entfernt sind das Suche-Formular und die Gruppen Seiten, Mein Bereich, Folgen und Service samt Doppelungen. Die Spalten-Links kommen weiter aus dem Menü-Manager — Umbenennen, Deaktivieren und Sichtbarkeit werden respektiert, Mitglieder-Links bleiben für Gäste versteckt. Kein Schema-Wechsel.', '8.1.6', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.6');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.6')
  ON DUPLICATE KEY UPDATE `value` = '8.1.6';
