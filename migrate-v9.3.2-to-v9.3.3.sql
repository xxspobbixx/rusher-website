-- v9.3.2 -> v9.3.3: Admin-Login-URL nicht mehr öffentlich zeigen.
-- Mitglieder-Login (login.php) nur noch einfacher Mitglieder-Text,
-- Wartungsseite ohne Admin-Login-Knopf. Kein Schema-Wechsel (151 Tabellen).
-- Idempotent, Version bewusst als LETZTE Anweisung.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.3.3 — Admin-Login nicht mehr öffentlich verlinkt', 'Die Mitglieder-Loginseite zeigt nur noch den einfachen Mitglieder-Login ohne Admin-Login-URL und ohne Admin-Erklärung. Auch die Wartungsseite verlinkt den Admin-Login nicht mehr. Kein Schema-Wechsel, weiter 151 Tabellen.', '9.3.3', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.3.3');

-- Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.3.3')
  ON DUPLICATE KEY UPDATE `value` = '9.3.3';
