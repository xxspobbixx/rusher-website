-- v8.9.0 -> v8.9.1: Meine Tickets nur im eigenen Profil (Plugin-Fix), kein Schema-Wechsel.
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.9.1 — Meine Tickets nur im eigenen Profil', 'Der Button „Meine Tickets“ erscheint nicht mehr auf fremden Profilen, sondern nur noch im eigenen Profil. Dazu gehört das Admin-Dashboard-Plugin v1.0.1 (Plugin Manager → Plugin-Updates). Avatar-Initialen sind global zentriert (Mitgliederliste, Profil, Wall, Chat, Shop-Vorschau, Galerie). Eigene Aktionen im Profil (Bearbeiten, Einstellungen, Inventar und Showcase, nächste Badges, Profilbesucher) bleiben nur für den Inhaber sichtbar und werden per Diagnose geprüft.', '8.9.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.9.1');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.9.1')
  ON DUPLICATE KEY UPDATE `value` = '8.9.1';
