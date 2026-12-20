-- rusher-website v7.9.4 — Store-Redesign im Microsoft-Store-Stil
-- Nur Design (store.php + assets/css/store.css), keine neuen Tabellen
-- (115), keine ENUM-Änderungen. Idempotent. Eigene
-- includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.9.4 — Store-Redesign im Microsoft-Store-Stil', 'Die Store-Seite sieht jetzt aus wie ein richtiger App-Store: Verlauf-Hero mit Suchleiste, Kategorie-Chips, Empfohlen-Bereich und App-Karten mit Kostenlos-Label und Download-Knopf. Die Detailseite hat große Kopfkarte, Statistik-Zeile und Screenshot-Galerie. Die riesigen Formularfelder auf dem Handy sind gefixt. Nur die Store-Seite wurde angepasst.', '7.9.4', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.9.4');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.9.4')
  ON DUPLICATE KEY UPDATE `value` = '7.9.4';
