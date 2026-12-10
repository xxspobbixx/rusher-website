-- rusher-website v7.4.2 — Migration von v7.4.1 auf v7.4.2
-- Footer neu gruppiert (Seiten / Rechtliches / Folgen, wie Primetime),
-- neue öffentliche Seiten Kontakt (kontakt.php) + Einspruch gegen Sperre
-- (einspruch.php) mit Admin-Ansichten, vollständige Datenschutzerklärung
-- (27 Abschnitte, angepasst von test.srv-src.de) + Impressum-Rechtstexte,
-- echte Social-URLs als neue Defaults, Diagnose-Gruppe „Rechtliches".
-- Idempotent: mehrfaches Importieren ist ungefährlich. Kein Löschen von
-- Live-Daten: Die Social-URLs und die Rechtstexte werden NUR geändert,
-- wenn der aktuelle Wert noch der alte Standard/Platzhalter ist — was
-- Florian selbst eingetragen hat, bleibt. Die Links-Tabelle wird NICHT
-- angefasst (Live-Links bitte im Admin selbst korrigieren, s. README).
-- Auch per Update-Manager (ein Klick) oder install/?repair=1 ausführbar.
-- Hinweis: Die neuen/geänderten Dateien (includes/footer.php, kontakt.php,
-- einspruch.php, admin/kontakt.php, admin/einsprueche.php, datenschutz.php,
-- impressum.php, includes/seo.php, includes/admin_layout.php,
-- admin/diagnose.php, admin/index.php, database.sql) müssen vor oder mit
-- der Migration auf den Server kopiert werden.

-- v7.4.2: Neue Tabellen (Kontaktanfragen + Einsprüche gegen Sperren).
CREATE TABLE IF NOT EXISTS contact_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(255) NOT NULL,
  subject VARCHAR(150) NOT NULL DEFAULT '',
  message TEXT NOT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  status ENUM('neu', 'gelesen', 'beantwortet') NOT NULL DEFAULT 'neu',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_status (status),
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ban_appeals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  email VARCHAR(255) NOT NULL,
  reason TEXT NOT NULL,
  status ENUM('offen', 'in_pruefung', 'angenommen', 'abgelehnt') NOT NULL DEFAULT 'offen',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  decided_by INT UNSIGNED NULL,
  decided_at TIMESTAMP NULL,
  INDEX idx_status (status),
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v7.4.2: Echte Social-URLs als neue Defaults — NUR, wenn der Wert noch
-- der alte generische Standard ist (Florians eigene URLs bleiben).
-- Quelle: öffentlicher Footer von test.srv-src.de (Florians eigene
-- andere Seite). Damit sind die offenen Punkte „echter Discord-Invite"
-- und „echter YouTube-Kanal" erledigt.
UPDATE settings SET `value` = 'https://github.com/xxspobbixx' WHERE `key` = 'github_url' AND `value` = 'https://github.com/rusher2510';
UPDATE settings SET `value` = 'https://twitch.tv/rusher2510_' WHERE `key` = 'twitch_url' AND `value` = 'https://www.twitch.tv/Rusher2510_';
UPDATE settings SET `value` = 'https://m.youtube.com/channel/UCbnfWCsOZWsyabSiM5sQOsw' WHERE `key` = 'youtube_url' AND `value` IN ('https://www.youtube.com/', 'https://www.youtube.com');
UPDATE settings SET `value` = 'https://discord.gg/fq32Umpqvn' WHERE `key` = 'discord_url' AND `value` IN ('https://discord.com/', 'https://discord.com');

-- v7.4.2: Impressum-Rechtstexte (Haftungsausschluss, Links, Urheberrechte,
-- Rechtsverstöße + Datenschutz-Generator-Hinweis, aus dem Impressum von
-- test.srv-src.de, angepasst auf rusher2510). NUR, wenn der Text noch der
-- v7.4.1-Platzhalter ist — Florians eigener Text bleibt. Name/Adresse/
-- E-Mail bleiben bewusst Platzhalter ([Name hier eintragen] usw., KEINE
-- erfundenen Daten — das „Max Mustermann"-Beispiel aus dem Vorbild wurde
-- NICHT übernommen).
UPDATE settings SET `value` = 'Haftungsausschluss: Die Inhalte dieses Onlineangebotes wurden sorgfältig und nach unserem aktuellen Kenntnisstand erstellt, dienen jedoch nur der Information und entfalten keine rechtlich bindende Wirkung, sofern es sich nicht um gesetzlich verpflichtende Informationen (z. B. das Impressum, die Datenschutzerklärung, AGB oder verpflichtende Belehrungen von Verbrauchern) handelt. Wir behalten uns vor, die Inhalte vollständig oder teilweise zu ändern oder zu löschen, soweit vertragliche Verpflichtungen unberührt bleiben. Alle Angebote sind freibleibend und unverbindlich.

Links auf fremde Webseiten: Die Inhalte fremder Webseiten, auf die wir direkt oder indirekt verweisen, liegen außerhalb unseres Verantwortungsbereiches und wir machen sie uns nicht zu Eigen. Für alle Inhalte und Nachteile, die aus der Nutzung der in den verlinkten Webseiten aufrufbaren Informationen entstehen, übernehmen wir keine Verantwortung.

Urheberrechte und Markenrechte: Alle auf dieser Website dargestellten Inhalte, wie Texte, Fotografien, Grafiken, Marken und Warenzeichen sind durch die jeweiligen Schutzrechte (Urheberrechte, Markenrechte) geschützt. Die Verwendung, Vervielfältigung usw. unterliegen unseren Rechten oder den Rechten der jeweiligen Urheber bzw. Rechteinhaber.

Hinweise auf Rechtsverstöße: Sollten Sie innerhalb unseres Internetauftritts Rechtsverstöße bemerken, bitten wir Sie uns auf diese hinzuweisen. Wir werden rechtswidrige Inhalte und Links nach Kenntnisnahme unverzüglich entfernen.

Erstellt mit kostenlosem Datenschutz-Generator.de von Dr. Thomas Schwenke' WHERE `key` = 'impressum_text' AND `value` = 'Angaben gemäß § 5 TMG.';

-- v7.4.2: Vollständige Datenschutzerklärung (27 Abschnitte, Stand
-- 10.12.2026), angepasst von test.srv-src.de: kein Social Login, kein
-- Push, kein reCAPTCHA (Mathe-Captcha), Tickets nur sofern das Plugin
-- aktiv ist, Kontaktformular in § 20. NUR, wenn der Text noch der
-- v7.4.1-Platzhalter ist — Florians eigener Text bleibt.
-- WICHTIG: Die c/o-Adresse (IP-Management #9149, Ludwig-Erhard-Straße 18,
-- 20459 Hamburg) stammt aus der Vorlage und ist von Florian noch zu
-- prüfen/bestätigen (s. README) — sie ist NICHT verifiziert.
UPDATE settings SET `value` = 'Datenschutzerklärung — rusher2510 (https://forum.rusher2510.de)

Stand: 10. Dezember 2026

1. Verantwortlicher

Verantwortlich für die Datenverarbeitung auf dieser Webseite ist:

c/o IP-Management #9149
Ludwig-Erhard-Straße 18
20459 Hamburg

E-Mail: [Datenschutz-Kontakt / E-Mail-Adresse]
Webseite: https://forum.rusher2510.de

2. Allgemeine Hinweise zur Datenverarbeitung

Der Schutz deiner persönlichen Daten ist uns wichtig. Wir behandeln personenbezogene Daten vertraulich und entsprechend den geltenden Datenschutzvorschriften, insbesondere der Datenschutz-Grundverordnung (DSGVO), sowie dieser Datenschutzerklärung.

Diese Webseite bietet neben öffentlich zugänglichen Inhalten verschiedene Community-Funktionen. Dazu gehören unter anderem Benutzerkonten, Profile, private Nachrichten, Chats, Foren, Gruppen, Pinnwände und weitere interaktive Funktionen.

Bei der Nutzung dieser Funktionen werden personenbezogene Daten verarbeitet, soweit dies zur Bereitstellung der jeweiligen Dienste erforderlich ist.

3. Hosting und Server-Log-Dateien

Diese Webseite wird auf einem externen Server betrieben.

Beim Aufruf der Webseite können durch den Webserver beziehungsweise den Hosting-Anbieter automatisch Informationen in sogenannten Server-Log-Dateien verarbeitet werden.

Dazu können insbesondere gehören:

- IP-Adresse des zugreifenden Geräts
- Datum und Uhrzeit des Zugriffs
- Aufgerufene Webseite beziehungsweise URL
- Übertragene Datenmenge
- Browsertyp und Browserversion
- Verwendetes Betriebssystem
- Referrer-URL
- HTTP-Statuscode

Die Verarbeitung erfolgt zur technischen Bereitstellung der Webseite, zur Sicherstellung des stabilen Betriebs sowie zur Erkennung und Abwehr von Angriffen.

Rechtsgrundlage: Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse).

Die Speicherung und Löschung dieser Daten richten sich nach den tatsächlichen Speicherfristen des Hosting-Anbieters und den gesetzlichen Aufbewahrungspflichten.

4. Cookies und lokale Speicherung

Unsere Webseite verwendet technisch notwendige Session-Cookies sowie lokale Speicherfunktionen des Browsers.

Diese werden insbesondere für folgende Zwecke verwendet:

- Aufrechterhaltung von Anmeldesitzungen
- Authentifizierung angemeldeter Mitglieder
- Schutz vor Cross-Site-Request-Forgery (CSRF)
- Speicherung bestimmter Einstellungen
- Speicherung der Bestätigung des Cookie-Hinweises
- Speicherung von Empfehlungsinformationen, sofern das Empfehlungsprogramm aktiviert ist

Der Cookie-Hinweis verwendet den lokalen Browserspeicher (Local Storage), um zu speichern, ob der Hinweis bereits bestätigt wurde.

Bei aktiviertem Empfehlungsprogramm kann zusätzlich ein Cookie mit einer Gültigkeit von bis zu 30 Tagen gesetzt werden.

Technisch notwendige Speicherungen erfolgen auf Grundlage der gesetzlichen Ausnahmen gemäß § 25 Abs. 2 TDDDG, soweit deren Voraussetzungen erfüllt sind.

Für nicht notwendige Cookies oder vergleichbare Speicherzugriffe wird eine vorherige Einwilligung eingeholt, sofern dies gesetzlich erforderlich ist.

5. Registrierung und Benutzerkonten

Besucher können sich auf unserer Webseite registrieren, sofern die Registrierung freigeschaltet ist.

Dabei können insbesondere folgende personenbezogene Daten erhoben und gespeichert werden:

- Benutzername
- E-Mail-Adresse
- Passwort (ausschließlich in gehashter Form)
- Anzeigename
- Profilbeschreibung
- Profilfarbe
- Registrierungszeitpunkt
- Weitere freiwillige Profilangaben

Je nach aktivierten Funktionen können zusätzliche Angaben verarbeitet werden, beispielsweise:

- Wohnort
- Geburtstag
- Lieblingsspiel
- Discord-Benutzername
- Persönlicher Webseitenlink
- Profilbild und Titelbild
- Benutzerdefinierte Profilfelder
- Benutzerstatus

Die Daten werden zur Erstellung und Verwaltung des Benutzerkontos sowie zur Bereitstellung der Community-Funktionen verwendet.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO.

Die Kontodaten werden grundsätzlich gespeichert, solange das Benutzerkonto besteht. Nach einer Kontolöschung werden personenbezogene Daten gelöscht, soweit keine gesetzlichen Aufbewahrungspflichten oder sonstigen berechtigten Gründe für eine weitere Speicherung bestehen.

6. Anmeldung und Kontosicherheit

Bei der Anmeldung werden die eingegebenen Zugangsdaten überprüft.

Zum Schutz der Benutzerkonten können folgende Sicherheitsfunktionen eingesetzt werden:

- Begrenzung fehlgeschlagener Anmeldeversuche
- Schutz vor automatisierten Anmeldeversuchen
- Zwei-Faktor-Authentifizierung
- Login-Historie, sofern aktiviert
- Erkennung mehrfacher Benutzerkonten, sofern aktiviert

Bei aktivierter Mehrfach-Konten-Erkennung können IP-Adressen beziehungsweise technische Geräteinformationen zur Erkennung möglicher Mehrfachregistrierungen miteinander verglichen werden.

Fehlgeschlagene und erfolgreiche Anmeldeversuche können abhängig von den aktivierten Funktionen protokolliert werden.

Rechtsgrundlage: Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse an der Sicherheit der Benutzerkonten und der Webseite).

7. Benutzerprofile und Community-Funktionen

Angemeldete Mitglieder können eigene Profile erstellen und verwalten.

Dazu gehören unter anderem:

- Profilbilder und Titelbilder
- Persönliche Beschreibungen
- Profilinformationen
- Freundeslisten
- Profilbesuche
- Pinnwandeinträge
- Kommentare und Reaktionen
- Geteilte Bilder und Videos
- Öffentliche Profilinformationen

Je nach persönlichen Sichtbarkeitseinstellungen können bestimmte Informationen anderen Mitgliedern angezeigt werden.

Bei der Nutzung dieser Funktionen werden die eingegebenen Inhalte dem jeweiligen Benutzerkonto zugeordnet.

Bitte beachte, dass Informationen, die du öffentlich in deinem Profil oder in Community-Bereichen veröffentlichst, von anderen Mitgliedern eingesehen und gegebenenfalls gespeichert werden können.

8. Pinnwand, Forum, Gruppen und Beiträge

Unsere Webseite bietet verschiedene Möglichkeiten zur Veröffentlichung und zum Austausch von Inhalten.

Dazu zählen:

- Pinnwandbeiträge
- Kommentare und Reaktionen
- Forenbeiträge und Antworten
- Gruppen und Gruppenbeiträge
- Umfragen
- Geteilte Bilder und Videos
- Hashtags und Beiträge
- Meldungen und Moderationsfunktionen

Bei der Nutzung dieser Funktionen werden die erstellten Inhalte zusammen mit der zugehörigen Benutzerkennung und dem jeweiligen Erstellungszeitpunkt gespeichert.

Die Verarbeitung erfolgt zur Bereitstellung der Community-Funktionen und zur Verwaltung der veröffentlichten Inhalte.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO sowie gegebenenfalls Art. 6 Abs. 1 lit. f DSGVO.

9. Private Nachrichten und Chat

Mitglieder können über die Webseite private Nachrichten austauschen und an öffentlichen beziehungsweise geschlossenen Chat-Channels teilnehmen.

Dabei werden insbesondere folgende Daten verarbeitet:

- Absender und Empfänger
- Nachrichteninhalte
- Zeitpunkte der Nachrichten
- Zugehörigkeit zu Chat-Unterhaltungen
- Gelesen- und Ungelesen-Status
- Reaktionen auf Nachrichten
- Anhänge und Medien

Je nach aktivierten Erweiterungen können außerdem Sprachnachrichten, Bilder, GIFs und weitere Dateianhänge übertragen werden.

Private Nachrichten sind für die jeweiligen Gesprächsteilnehmer bestimmt. Administratoren und Moderatoren können im Rahmen ihrer tatsächlichen Berechtigungen und der Moderationsfunktionen Zugriff auf bestimmte Inhalte erhalten.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO sowie gegebenenfalls Art. 6 Abs. 1 lit. f DSGVO.

10. Profilbesucher und Online-Status

Sofern die entsprechenden Funktionen aktiviert sind, können Profilaufrufe und Online-Aktivitäten verarbeitet werden.

Dabei können unter anderem folgende Informationen gespeichert werden:

- Aufgerufenes Benutzerprofil
- Kennung des Besuchers
- Zeitpunkt des Profilbesuchs
- Online- beziehungsweise Aktivitätsstatus

Die Profilbesucher-Funktion kann einen Unsichtbar-Modus sowie eine automatische Löschung von Einträgen nach einem festgelegten Zeitraum unterstützen.

11. Ticketsystem und Support

Sofern das Tickets-Plugin aktiviert ist, kann unsere Webseite ein integriertes Ticketsystem zur Bearbeitung von Supportanfragen bereitstellen.

Wenn du ein Support-Ticket erstellst, werden die darin enthaltenen Informationen verarbeitet.

Dazu können gehören:

- Benutzerkennung
- Betreff und Beschreibung
- Nachrichten innerhalb des Tickets
- Anhänge
- Erstellungszeitpunkt
- Bearbeitungsstatus
- Antworten des Support-Teams

Die Daten werden ausschließlich zur Bearbeitung der jeweiligen Anfrage und zur Dokumentation des Vorgangs verwendet.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO beziehungsweise Art. 6 Abs. 1 lit. f DSGVO.

12. Hochgeladene Dateien und Medien

Mitglieder können abhängig von den verfügbaren Funktionen Dateien und Medien hochladen.

Hierzu gehören beispielsweise:

- Profilbilder
- Titelbilder
- Pinnwandbilder
- Chat-Anhänge
- Sprachnachrichten
- Videos und Clips
- Weitere unterstützte Mediendateien

Die hochgeladenen Dateien werden auf dem für die Webseite verwendeten Server gespeichert und können abhängig von der jeweiligen Funktion anderen Mitgliedern angezeigt werden.

Die Dateien werden grundsätzlich so lange gespeichert, wie sie für den jeweiligen Zweck benötigt werden oder dem Benutzerkonto zugeordnet sind.

Bei einer Kontolöschung werden zugehörige Dateien gelöscht, soweit keine gesetzlichen oder sonstigen berechtigten Gründe für eine weitere Speicherung bestehen.

13. Social Login und externe Anmeldedienste

Eine Anmeldung über externe Dienste (z. B. Discord, Google, GitHub) wird auf dieser Webseite derzeit nicht angeboten.

14. Twitch, YouTube und Spotify

Auf unserer Webseite können Inhalte externer Medienplattformen eingebunden werden.

Hierzu können insbesondere gehören:

- Twitch-Livestreams und Twitch-Chats
- YouTube-Videos
- Spotify-Musik und Inhalte

Beim Aufruf einer Seite mit entsprechenden Einbindungen kann eine Verbindung zu den Servern der jeweiligen Anbieter hergestellt werden.

Dabei können insbesondere die IP-Adresse, Browserinformationen und weitere technische Informationen übertragen werden.

Die Anbieter können außerdem eigene Cookies oder vergleichbare Technologien einsetzen.

Die Einbindung solcher Inhalte erfolgt nur im Rahmen der jeweils geltenden datenschutzrechtlichen Anforderungen. Soweit eine Einwilligung erforderlich ist, muss diese vor der Übertragung an den Drittanbieter eingeholt werden.

Weitere Informationen findest du in den Datenschutzbestimmungen der jeweiligen Anbieter.

15. GitHub-Projekte und RSS-News

Unsere Webseite kann öffentliche Projektinformationen über die GitHub-API abrufen.

Hierbei können beispielsweise folgende Informationen abgerufen werden:

- Projektname
- Beschreibung
- Programmiersprache
- Sterne und Forks
- Weitere öffentliche Repository-Informationen

Darüber hinaus können externe RSS-Feeds eingebunden werden.

Die RSS-Inhalte werden serverseitig abgerufen und auf unserer Webseite dargestellt.

Beim Abruf externer Inhalte kann eine Verbindung zu den Servern der jeweiligen Anbieter hergestellt werden. Dabei können technische Informationen über den Server unserer Webseite übertragen werden.

Es gelten ergänzend die Datenschutzbestimmungen der jeweiligen Drittanbieter.

16. Discord- und Telegram-Integration

Sofern aktiviert, können bestimmte Funktionen unserer Webseite mit Discord oder Telegram verbunden werden.

Hierbei können beispielsweise folgende Inhalte übertragen werden:

- Community-Beiträge
- Forenbeiträge
- Ticketinformationen
- Benachrichtigungen
- Neuigkeiten
- Weitere vom Administrator konfigurierte Ereignisse

Die Übertragung erfolgt über die jeweils eingerichteten Schnittstellen und Webhooks.

Soweit personenbezogene Daten an Discord oder Telegram übertragen werden, erfolgt dies im Rahmen der jeweiligen Integration und ihrer konkreten Konfiguration.

Es gelten zusätzlich die Datenschutzbestimmungen der jeweiligen Anbieter.

17. Push-Benachrichtigungen

Push-Benachrichtigungen werden derzeit nicht angeboten.

18. Google reCAPTCHA

Google reCAPTCHA wird nicht verwendet. Zum Schutz vor automatisierten Anfragen setzen wir eine Rechenaufgabe (Mathe-Captcha) ein.

19. Besucherstatistik

Sofern das Statistik-Modul aktiviert ist, werden Seitenaufrufe zur Auswertung der Webseiten-Nutzung erfasst.

Dabei wird insbesondere die aufgerufene URL beziehungsweise ein gekürzter Pfad gespeichert.

Die Statistik dient der Auswertung der Nutzung und der Verbesserung unseres Angebots.

Die im Anwendungscode vorhandene Besucherstatistik speichert Seitenaufrufe und entfernt entsprechende Einträge nach 90 Tagen.

Eine weitergehende Verarbeitung, insbesondere die Zusammenführung mit anderen Informationen, erfolgt nur, wenn entsprechende Funktionen tatsächlich aktiviert sind.

Rechtsgrundlage: Art. 6 Abs. 1 lit. f DSGVO, soweit die Voraussetzungen eines berechtigten Interesses vorliegen.

20. Kontaktaufnahme

Du kannst uns über das Kontaktformular auf dieser Webseite (kontakt.php) oder per E-Mail kontaktieren.

Wenn du uns kontaktierst, werden die von dir übermittelten Angaben verarbeitet.

Hierzu gehören insbesondere:

- E-Mail-Adresse
- Name, sofern angegeben
- Inhalt der Nachricht
- Zeitpunkt der Kontaktaufnahme
- Weitere freiwillig übermittelte Informationen

Beim Kontaktformular werden zusätzlich deine IP-Adresse und der Bearbeitungsstatus deiner Anfrage gespeichert.

Die Daten werden ausschließlich zur Bearbeitung deiner Anfrage verwendet.

Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO, sofern die Anfrage mit einem Vertragsverhältnis zusammenhängt, andernfalls Art. 6 Abs. 1 lit. f DSGVO oder Art. 6 Abs. 1 lit. a DSGVO, sofern eine Einwilligung erforderlich ist.

21. Datensicherheit

Wir setzen technische und organisatorische Sicherheitsmaßnahmen ein, um personenbezogene Daten vor unbefugtem Zugriff, Verlust, Manipulation und Missbrauch zu schützen.

Hierzu gehören unter anderem:

- Passwort-Hashing
- Geschützte Anmeldesitzungen
- CSRF-Schutz
- Zugriffsbeschränkungen
- Rollen- und Berechtigungssystem
- Begrenzung von Anmeldeversuchen
- Sicherheits-Header
- Schutz vor unzulässigen Dateiuploads

Die Datenübertragung erfolgt bei Verwendung einer HTTPS-Verbindung verschlüsselt.

22. Empfänger und Weitergabe von Daten

Personenbezogene Daten werden grundsätzlich nicht zu Werbezwecken verkauft.

Eine Weitergabe kann erfolgen, soweit dies zur Bereitstellung unserer Webseite erforderlich ist oder eine gesetzliche Verpflichtung besteht.

Mögliche Empfänger sind:

- Hosting- und Serveranbieter
- Technische Dienstleister
- Datenbank- und Infrastrukturbetreiber
- Medienplattformen
- Discord und Telegram, sofern entsprechende Integrationen aktiviert sind

Eine Übermittlung in Staaten außerhalb der Europäischen Union beziehungsweise des Europäischen Wirtschaftsraums kann bei der Nutzung bestimmter Drittanbieter nicht ausgeschlossen werden.

Eine solche Übermittlung erfolgt nur unter Beachtung der gesetzlichen Voraussetzungen der Art. 44 ff. DSGVO.

23. Speicherdauer und Löschung

Personenbezogene Daten werden nur so lange gespeichert, wie dies für den jeweiligen Verarbeitungszweck erforderlich ist.

Nach Wegfall des jeweiligen Zwecks werden die Daten gelöscht, sofern keine gesetzlichen Aufbewahrungspflichten oder sonstigen rechtlichen Gründe entgegenstehen.

Die konkreten Speicherfristen können je nach Datenart und Funktion unterschiedlich sein.

24. Deine Rechte als betroffene Person

Du hast im Rahmen der gesetzlichen Voraussetzungen folgende Rechte:

- Auskunft (Art. 15 DSGVO): Du kannst Auskunft über deine gespeicherten personenbezogenen Daten verlangen.
- Berichtigung (Art. 16 DSGVO): Du kannst unrichtige Daten berichtigen lassen.
- Löschung (Art. 17 DSGVO): Du kannst die Löschung deiner personenbezogenen Daten verlangen.
- Einschränkung (Art. 18 DSGVO): Du kannst unter bestimmten Voraussetzungen die Verarbeitung einschränken lassen.
- Datenübertragbarkeit (Art. 20 DSGVO): Du kannst deine Daten in einem gängigen maschinenlesbaren Format erhalten.
- Widerspruch (Art. 21 DSGVO): Du kannst einer Verarbeitung widersprechen, sofern die gesetzlichen Voraussetzungen vorliegen.
- Widerruf (Art. 7 Abs. 3 DSGVO): Eine erteilte Einwilligung kannst du jederzeit mit Wirkung für die Zukunft widerrufen.

Zur Ausübung deiner Rechte kannst du dich jederzeit über die oben angegebene Kontaktadresse an uns wenden.

25. Beschwerderecht bei einer Datenschutzaufsichtsbehörde

Du hast das Recht, dich bei einer zuständigen Datenschutzaufsichtsbehörde über die Verarbeitung deiner personenbezogenen Daten zu beschweren.

Eine Übersicht der Datenschutzaufsichtsbehörden findest du unter: https://www.datenschutzkonferenz-online.de/

26. Automatisierte Entscheidungsfindung

Eine ausschließlich automatisierte Entscheidungsfindung einschließlich Profiling im Sinne des Art. 22 DSGVO findet nach dem vorgesehenen Betriebskonzept nicht statt.

Automatisierte technische Sicherheits- und Moderationsfunktionen können jedoch eingesetzt werden, beispielsweise zur Erkennung von Spam, zur Begrenzung von Anmeldeversuchen oder zur Unterstützung der Moderation.

27. Änderungen dieser Datenschutzerklärung

Wir behalten uns vor, diese Datenschutzerklärung anzupassen, wenn sich technische Funktionen, gesetzliche Vorgaben oder die Art der Datenverarbeitung ändern.

Es gilt jeweils die auf dieser Webseite veröffentlichte aktuelle Fassung.

Letzte Aktualisierung: 10. Dezember 2026' WHERE `key` = 'datenschutz_text' AND `value` = '[Bitte hier die Datenschutzerklärung eintragen: Wer speichert welche Daten, wozu, wie lange — z. B. Mitgliederdaten, Logins, Cookies.]';

-- v7.4.2: Version setzen.
INSERT INTO settings (`key`, `value`) VALUES ('site_version', '7.4.2')
  ON DUPLICATE KEY UPDATE `value` = '7.4.2';

-- v7.4.2: Changelog-Eintrag (nur anlegen, wenn die Version noch fehlt).
INSERT INTO changelog (title, `text`, version, `public`, created_at)
SELECT 'v7.4.2 — Footer neu, Kontakt & Einspruch, Datenschutz komplett', 'Footer neu gruppiert wie bei Primetime (Seiten, Rechtliches, Folgen mit echten GitHub/Twitch/YouTube/Discord-Links). Zwei neue öffentliche Seiten: Kontaktformular (kontakt.php, Mathe-Captcha, Admin unter Inhalte → Kontaktanfragen) und Einspruch gegen Sperre (einspruch.php, Admin unter Community → Einsprüche, kein automatisches Entsperren). Datenschutzerklärung komplett (27 Abschnitte, Stand 10.12.2026, angepasst von test.srv-src.de: kein Social Login, kein Push, kein reCAPTCHA, Tickets nur sofern Plugin aktiv) und Impressum-Rechtstexte übernommen — Name/Adresse/E-Mail bleiben Platzhalter, die c/o-Adresse in der Datenschutzerklärung ist von Florian zu prüfen. Neue Diagnose-Gruppe „Rechtliches". „Frage des Tages" bewusst nicht im Footer verlinkt (Plugin inaktiv).', '7.4.2', 1, NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM changelog WHERE version = '7.4.2');
