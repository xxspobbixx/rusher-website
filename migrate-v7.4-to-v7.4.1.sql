-- rusher-website v7.4.1 — Migration von v7.4 auf v7.4.1 (Hotfix)
-- Hotfix nach dem Live-Audit 2026-12-10: statische Sitemap, Diagnose-
-- SEO-Gruppe, Impressum & Datenschutz, Feedback-Status, Haustier-
-- Seltenheit „Gewöhnlich", Hero-Mitgliederzahl, doppelte Links/Footer,
-- Badge-Prüfung sofort beim Forum-Beitrag (Punkte-Ursache, s. README).
-- Idempotent: mehrfaches Importieren ist ungefährlich. Kein Löschen
-- von Live-Daten (der doppelte GitHub-Link und die generischen
-- Projekt-URLs auf der Live-Seite werden NICHT geändert — das muss
-- Florian im Admin selbst tun, s. README). Auch per Update-Manager
-- (ein Klick) oder install/?repair=1 ausführbar.
-- Hinweis: Die neuen/geänderten Dateien (impressum.php, datenschutz.php,
-- includes/seo.php, sitemap.php, admin/seo.php, admin/diagnose.php,
-- includes/community.php, feedback.php, forum-*.php, freunde.php,
-- squads.php, squad-detail.php, includes/footer.php, index.php,
-- includes/gamification.php) müssen vor oder mit der Migration auf
-- den Server kopiert werden.

-- v7.4.1: Haustier-Seltenheit „Gewoehnlich" → „Gewöhnlich",
-- „Legendaer" → „Legendär" (Tippfehler im pets.php-Eyebrow).
-- ENUM-Lehre aus v7.3 (Warning 1265): Ein UPDATE auf einen Wert, der
-- im alten ENUM nicht vorkommt, schlägt selbst fehl — man kann nicht
-- erst die Daten umschreiben und dann das ENUM ändern. Reihenfolge:
-- 1. ENUM um die neuen Werte ERWEITERN (Obermenge, kann nicht
--    fehlschlagen), 2. Daten umschreiben, 3. ENUM auf die neuen Werte
--    verengen (jetzt sicher, keine alten Werte mehr vorhanden).
ALTER TABLE pets MODIFY rarity ENUM('Gewoehnlich', 'Selten', 'Episch', 'Legendaer', 'Gewöhnlich', 'Legendär') NOT NULL DEFAULT 'Gewoehnlich';
UPDATE pets SET rarity = 'Gewöhnlich' WHERE rarity = 'Gewoehnlich';
UPDATE pets SET rarity = 'Legendär' WHERE rarity = 'Legendaer';
ALTER TABLE pets MODIFY rarity ENUM('Gewöhnlich', 'Selten', 'Episch', 'Legendär') NOT NULL DEFAULT 'Gewöhnlich';

-- v7.4.1: Impressum & Datenschutz (Platzhalter — bitte im Admin unter
-- System → Einstellungen ausfüllen). INSERT IGNORE: Falls Florian die
-- Felder schon ausgefüllt hat, bleiben seine Werte erhalten.
INSERT IGNORE INTO settings (`key`, `value`) VALUES
('impressum_name', '[Name hier eintragen]'),
('impressum_adresse', '[Straße und Hausnummer, PLZ Ort]'),
('impressum_email', '[E-Mail-Adresse]'),
('impressum_text', 'Angaben gemäß § 5 TMG.'),
('datenschutz_text', '[Bitte hier die Datenschutzerklärung eintragen: Wer speichert welche Daten, wozu, wie lange — z. B. Mitgliederdaten, Logins, Cookies.]');

-- v7.4.1: Version setzen.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.4.1')
  ON DUPLICATE KEY UPDATE `value` = '7.4.1';

-- v7.4.1: Changelog-Eintrag (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.4.1 — Hotfix: Sitemap, Diagnose, Impressum & Punkte', 'Hotfix nach dem Live-Audit vom 10.12.2026: Sitemap liegt jetzt als echte statische Datei vor (nginx ignoriert .htaccess-Rewrites — /sitemap.xml lieferte vorher die Startseite statt XML) und wird bei jedem Speichern von Artikeln, News, Events und Forum-Kategorien neu erzeugt, dazu ein Button unter System → SEO. Die Diagnose-SEO-Gruppe zeigte „fehlt" auch bei bestandenen Checks — behoben. Neue öffentliche Seiten Impressum und Datenschutz (Footer-Links, Inhalt unter System → Einstellungen). Feedback-Status werden wieder korrekt angezeigt, Haustier-Seltenheit heißt jetzt „Gewöhnlich" statt „Gewoehnlich", der Hero zeigt bei wenigen Mitgliedern die genaue Zahl, doppelte Links/Footer-Einträge entfernt und Badges (z. B. „Diskutant" +25) werden jetzt sofort beim Forum-Beitrag vergeben statt erst beim nächsten badges.php-Besuch.', '7.4.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.4.1');
