-- v9.3.0 -> v9.3.1: Externe Links klickbar + Warnseite (link.php).
-- Idempotent: ENUM vollständig (allow/block/trusted), Seeds INSERT IGNORE,
-- Version bewusst als LETZTE Anweisung.

-- Vertrauenswürdige Domains als dritter Listentyp (vollständige ENUM-Liste!).
ALTER TABLE link_domains MODIFY type ENUM('allow', 'block', 'trusted') NOT NULL DEFAULT 'block';

-- Persönlich gemerkte Domains pro Mitglied ("Domain merken" auf der Warnseite).
CREATE TABLE IF NOT EXISTS member_link_trust (
  member_id INT UNSIGNED NOT NULL,
  domain VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (member_id, domain),
  INDEX idx_member_link_trust_member (member_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Standard-vertrauenswürdige Domains (Admin → Link-Sicherheit pflegbar).
INSERT IGNORE INTO link_domains (type, domain) VALUES
  ('trusted', 'rusher2510.de'), ('trusted', 'youtube.com'), ('trusted', 'youtu.be'),
  ('trusted', 'youtube-nocookie.com'), ('trusted', 'twitch.tv'), ('trusted', 'clips.twitch.tv'),
  ('trusted', 'player.twitch.tv'), ('trusted', 'kick.com'), ('trusted', 'player.kick.com'),
  ('trusted', 'discord.com'), ('trusted', 'discord.gg'), ('trusted', 'github.com'),
  ('trusted', 'epicgames.com'), ('trusted', 'store.epicgames.com');

-- Warnseite: Standard AN, Trusted-Skip AUS (Bestätigung immer zeigen,
-- Admin kann vertrauenswürdige Domains ohne Warnung öffnen lassen),
-- Countdown AUS (0 Sekunden).
INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('external_link_warning_enabled', '1'),
  ('external_link_trusted_skip', '0'),
  ('external_link_warning_countdown', '0');

INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v9.3.1 — Externe Links mit Warnseite', 'Links in Wall-Beiträgen und Kommentaren, Forum, Chat, Artikeln, News, Feedback und Gästebuch sind jetzt klickbar. Externe Links führen zuerst auf eine Warnseite (link.php) mit Ziel-Domain und vollständiger URL; erst nach „Weiter zur externen Seite“ geht es weiter, Abbrechen führt zurück. Optional Domain merken (pro Mitglied/Session), Countdown einstellbar, vertrauenswürdige Domains (eigene Seite, YouTube, Twitch, Kick, Discord, GitHub, Epic) in Admin → Link-Sicherheit pflegbar und auf Wunsch ohne Warnung. Blockierte Domains bleiben blockiert, Tokens signiert mit Ablauf, kein offener Redirect. Partner-Klicks zählen erst nach Bestätigung. Schema: 151 Tabellen (member_link_trust neu).', '9.3.1', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '9.3.1');

-- Version setzen — bewusst als LETZTE Anweisung.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '9.3.1')
  ON DUPLICATE KEY UPDATE `value` = '9.3.1';
