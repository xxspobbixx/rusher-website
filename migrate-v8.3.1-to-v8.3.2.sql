-- v8.3.1 -> v8.3.2 Stories mobil angepasst (Ring ohne graue Box,
-- Viewer immersiv, Antwort/Reaktionen unten). Kein Schema-Wechsel.
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.3.2 — Stories mobil angepasst', 'Story-Ring auf der Wall ohne graue Box: runder Avatar mit Farbverlauf-Ring (gesehen = grau), Video-/Anzahl-Badge, Name darunter. Story-Viewer jetzt richtig immersiv: Fortschritts-Segmente und Kopfzeile mit Avatar, Name und Zeit oben, Ton und Schließen rechts, Medium mittig mit unscharfem Hintergrund, Text darüber, Reaktionen und Antwortfeld fest unten (Safe-Area). Eigene Story zeigt Aufrufe und Löschen unten statt überlappend oben. Chat-Leiste und Kopfzeile werden im Viewer ausgeblendet, Halten pausiert, Tippen links/rechts blättert.', '8.3.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.3.2');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.3.2')
  ON DUPLICATE KEY UPDATE `value` = '8.3.2';
