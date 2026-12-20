-- rusher-website v8.1.7 — Spielserver-Karte im Dark Mode lesbar.
-- Nur Changelog + Version, idempotent. Kein Schema-Wechsel.
-- Eigene includes/config.php NICHT überschreiben, Demo-Inhalte NICHT anhaken.
-- Danach im Plugin Manager Spielserver-Status auf v1.1.1 aktualisieren.

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v8.1.7 — Spielserver-Karte im Dark Mode lesbar', 'Die Karte „Unser Spielserver“ war im Dark Mode weiß mit fast weißer Schrift und damit kaum lesbar, auch die Server-Adresse. Ursache wie früher beim Discord-Widget: Das Plugin nutzte die nicht existierende Design-Variable --card-bg. Jetzt nutzt die Karte --card, --text, --muted, --line und --bg2 und ist hell wie dunkel gut lesbar; das Core-CSS sichert zusätzlich alte Plugin-Stände ab. Bitte danach im Plugin Manager Spielserver-Status auf v1.1.1 aktualisieren. Kein Schema-Wechsel.', '8.1.7', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '8.1.7');

-- Version setzen — bewusst als LETZTE Anweisung (Lehre aus v7.3.1).
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '8.1.7')
  ON DUPLICATE KEY UPDATE `value` = '8.1.7';
