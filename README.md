# rusher2510 — Persönliche Website mit Admin-Panel (v11.0.1)

**Neu in v11.0.1:** Keine .sql-Dateien mehr im Paket/Repo — Installations-Schema und alle Migrationen liegen eingebettet in `includes/migrations_data.php`; Installer und Ein-Klick-Update (inkl. Update-Ketten ab alten Versionen) laufen unverändert automatisch, nichts muss von Hand importiert werden. **Vorher v11.0.0 (großes Update):** Tamagotchi-Haustiere mit Namensvergabe bei Adoption, Streamplan mit Erinnerungen, Geburtstagskalender, Tagesbelohnung/Streak, Umfrage der Woche, Mitspieler-Suche, Profil-Gästebuch, Clip-Playlists, Admin-Wochenbericht, Sicherheits-Check, v11-Feature-Schalter und Chat-Erweiterungen (Umfragen, Suche, Lesezeichen, Threads, geplante Nachrichten, Erinnerungen, Slow-Mode, Sticker, Link-Vorschauen, Ungelesen-Sprung) — alles ohne Cronjob, lazy beim Seitenaufruf. 190 Tabellen, Migration eingebettet (früher `migrate-v10.3.8-to-v11.0.0.sql`, seit v11.0.1 in `includes/migrations_data.php`). **Details Tamagotchi:** Tamagotchi-Haustiere: Pflegewerte Sättigung/Glück/Energie/Sauberkeit/Gesundheit mit Verfall über Zeit, Aktionen füttern/streicheln/spielen/Gassi/waschen/schlafen mit Abklingzeiten, Stimmungen mit Animationen, sanfte Vernachlässigungs-Warnung statt Tod (Gesundheit min. 10). Haustier-Shop mit Futter, Spielzeug, Pflege und Zubehör (Schleife/Cap/Schal/Sonnenbrille/Zylinder/Goldkrone) für Punkte, Inventar, Zubehör sichtbar anlegen, eigener Haustier-Name, Pflege-Verlauf, Tagesquest „Haustier versorgen“, neue Badges und Benachrichtigungstyp. Migration idempotent, Version zuletzt. **Vorher v10.3.8:** Wunschliste im Shop sichtbar: beschrifteter Button „Auf die Wunschliste“ auf jeder Item-Karte (mobil 44 px), Herz-Button vergrößert, AJAX mit Toast-Rückmeldung ohne Neuladen, Toggle-Status überall synchron. Alle Shop-Karten gleich hoch/lang (Grid-Reihen, Titel geklammert, Buttons unten bündig, mobil 2 gleich große Spalten). Haustiere animiert je Tierart (Schwanz-Wackeln, Blinzeln, Hüpfen, Kopf-Neigen, Schweben/Glitzer, Flattern) in Shop/Inventar/Profil/Haustier-Seite, Hover-/Tap-Reaktion mit Herz, Reduced Motion respektiert. Diagnose 891/891, 171 Tabellen. **Vorher v10.3.7:** Punkte-Shop-Wunschliste pro Mitglied wie bei Discord: Herz im Shop, eigene Seite `wunschliste.php`, Profil-Bereich mit Anzahl, Prioritäten und eigener Reihenfolge, Sortierung nach Priorität/Datum/Preis/Name, Leerzustand, eigene Privatsphäre-Einstellung und Wünsche direkt schenken (danach als erfüllt markiert). Shop/Inventar/Profil nutzen dieselbe Liste, Diagnose 882/882, 171 Tabellen. **Vorher v10.3.6:** Übersetzung site-weit repariert (EN komplettes UI inkl. dynamischer Texte, User-Content geschützt), Admin → Sprachen mit an/aus, Standardsprache, Sprachen/Flaggen, Wörterbuch-Editor, JSON-Import/Export, Kernsprachen FR/ES/NL/PL/TR. Diagnose 872/872, 171 Tabellen. **Vorher v10.3.5:** Mobiles Menü mit nur einem kompakten Suchfeld (Eingabe + Icon-Button in einer Zeile, nur Mitglieder), „Menü durchsuchen“ entfernt, Kacheln unverändert. Diagnose 859/859. **Vorher v10.3.4:** Globale Suche nur für eingeloggte Mitglieder. Diagnose 855/855. **Vorher v10.3.3:** Forum-Themes ans Haupt-Theme angepasst: Automatisch folgt aktivem Site-Theme, 8 site-passende Themes (Primetime, Weihnachten, Neon Arcade, Pixel Quest, Community Hub, Creator Blog, Cyberpunk Overdrive, Streamer Nature), Klassiker dezenter mit Site-Farben/Schrift/Header, Admin-Picker gruppiert mit Vorschau. Diagnose 850/850. **Vorher v10.3.2:** Forum-Themes im Admin wählbar (Discord Dark, Facebook Light, Reddit Cards, Modern Glass Standard, Gaming Neon, Minimal Clean) mit Vorschau, nur Forum inkl. Editor/mobil, unabhängig vom Site-Theme. Diagnose 844/844. **Vorher v10.3.1:** Übersetzung DE/EN repariert (Umschalter gewinnt per Session/Cookie, Kernseiten Homepage/Login/Wall/Einstellungen/Footer werden übersetzt, Sprache bleibt) und mobiler Header entzerrt (Logo lesbar, Sprache im mobilen Menü, kompakte Buttons). Diagnose 838/838, 170 Tabellen, Migration `migrate-v10.3.0-to-v10.3.1.sql` idempotent. **Vorher v10.3.0:** Globale Suche (`suche.php`) über Wall, Forum, Gruppen (inkl. Gruppenbeiträge), Clips, Mitglieder, Artikel, Projekte und FAQ mit Typ-Tabs, Autocomplete und Hervorhebung — Gäste nur öffentliche Inhalte, Mitglieder-Inhalte mit denselben Privacy-Regeln wie auf den Seiten (Zielgruppen, Blockieren/Stummschalten, versteckte Gruppen nur für Mitglieder, keine E-Mails). Wall-Umfragen direkt im Beitrag: Frage, 2–10 Antworten, Laufzeit (1 Std.–7 Tage/kein Ende), Mehrfachauswahl, Ergebnis-Sichtbarkeit (immer/nach Abstimmen/nach Ende), Stimme ändern, Prozentbalken, Gewinner, Beenden durch Autor/Moderator oder automatisch mit Benachrichtigung. Benachrichtigungen gruppiert: gleicher Typ + gleiches Ziel wird in Glocke, mobilem Badge und Liste zu einer Gruppe („Anna, Ben und 3 weitere haben deinen Wall-Beitrag gelikt.“), Gruppe als gelesen/löschen. Mehrsprachigkeit Deutsch/Englisch: UI-Übersetzung für Navigation, Header/Footer, Suche, Benachrichtigungen, Einstellungen-Tabs und Wall-Umfragen; Sprache je Mitglied in den Einstellungen, Gäste per Cookie, Umschalter DE/EN in Header und Footer. Schema: 170 Tabellen (3 neu), Migration `migrate-v10.2.5-to-v10.3.0.sql` idempotent, Version zuletzt. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v10.2.5:** SEO-Text „Über die Community“ auf der Startseite unter Admin → System → SEO bearbeitbar (Absätze/Zwischenüberschriften), Standardtext aktualisiert: Chat/Wall statt Shoutbox.

**Neu in v10.2.4:** Cloud-Backup zu Dropbox, Google Drive, WebDAV/Nextcloud oder SFTP (PHP/cURL) unter Admin → Backups: Test, manueller/automatischer Upload nach Backup, Ordner, Cloud-Aufbewahrung, Status/Log, Cloud-Liste und Download zurück für Restore. Secrets maskiert, Demo-Admin blockiert.

**Neu in v10.2.3:** Demo-Konten (Demo-Mitglied + Demo-Admin nur ansehen), standardmäßig deaktiviert. Aktivierung/Passwort-Reset unter Admin → System → Demo-Konten; Passwort wird einmalig angezeigt. Demo-Admin: alle Änderungen serverseitig blockiert, sensible Daten maskiert, kein Export/Backup. Demo-Mitglied: keine PM/E-Mail/Passwort/Käufe/Uploads, max. 3 markierte Wall-Testbeiträge/Stunde.

**Neu in v10.2.2:** Direkt nach Admin-Login prüft das Dashboard frisch auf Website- und Plugin-Updates und zeigt verfügbare Updates prominent oben mit Version, Release-Notizen und Update-Button. Wegklicken gilt nur für diese Admin-Sitzung; beim nächsten Login erscheint der Hinweis wieder. Gäste/Mitglieder sehen nichts davon.

**Neu in v10.2.1:** **Logo-Klick** — Eingeloggte Mitglieder kommen per Klick auf Logo/Seitenname oben links direkt zur Wall (`wall.php`), Gäste weiterhin zur Startseite (`index.php`). Gilt für alle Themes und mobil (gemeinsamer Header); Admin-Panel-Logo bleibt Admin-Dashboard. Migration `migrate-v10.2.0-to-v10.2.1.sql` ist KUMULATIV (enthält v10.1.0 + v10.2.0 + v10.2.1, idempotent, Version zuletzt, weiter 167 Tabellen) und heilt auch halb aktualisierte Stände (Dateien v10.2.x, DB noch v10.0.0). Der Updater fährt außerdem eine Migrations-Kette ab der Datenbank-Version und vergleicht die wirksame Version als Minimum aus Dateien und DB. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v10.2.0:** **Punkte-Shop Ausbau + Glücksrad-Preise** — 36 neue animierte/limitierte Items (Avatar-Dekorationen, Profil-Overlays/-Effekte, Namensschilder, Rahmen, Chat-Bubbles, Wall-Rahmen, Silvester-/Valentin-Bundles) mit Bestand, Countdown und Sale-Badges. Admin-Gutscheine (Prozent/feste Punkte, Ablauf, Max-Einlösungen gesamt/pro Mitglied, Mindestpreis, Kategorie) beim Kauf/Verschenken einlösbar, Sonderangebote pro Item/Kategorie/Kollektion/Bundle mit Zeitfenster und Alt-/Neu-Preis. Neues robustes SVG-Glücksrad mit 8 gleichen Segmenten: Punkte, zufällige/feste Shop-Items, limitierte Items und Secret Geschenk (Punkte/animiertes oder legendäres Item/Gutschein) mit Reveal-Modal, Admin-Preispool/Gewichten/Seltenheit, Duplikat-Ersatzpunkten, Verlauf und Benachrichtigung. Schema: 167 Tabellen (5 neu), Migration `migrate-v10.1.0-to-v10.2.0.sql` idempotent, Version zuletzt. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v10.1.0:** **Ausführliche Profil-Einstellungen** — neues Einstellungszentrum (`einstellungen.php`) mit Profil, Privatsphäre, Benachrichtigungen, Sicherheit, Darstellung, Medien, Beiträge & Gruppen sowie Daten & Konto. Neue Profilfelder (Ort, Website, Geburtstag, Geschlecht/Pronomen optional, Interessen, Plattformen, Kick), Benutzername mit 30-Tage-Cooldown, Profil-Bereiche sortieren/ausblenden und Hervorhebungen. Granulare Zielgruppen für Profil/Felder/Freunde/Beiträge/Fotos/Gruppen/Aktivität/Online/Suche, Regeln für Nachrichten/Anfragen/Kommentare/Markierungen/Erwähnungen, Blockier-/Stumm-Listen und Markierungsprüfung. Benachrichtigungen pro Typ für Glocke/E-Mail/Push, Passwort/E-Mail/2FA/Sitzungen/Login-Verlauf, Sprache/Zeitzone/Formate/Schriftgröße/Barrierefreiheit, Autoplay/Datensparmodus/Qualität, Wall-Zielgruppen, Datenexport, Deaktivierung und Konto-Anonymisierung. Mitglied-Inhalte bleiben hinter Login. Privacy wird auch auf Reposts, gespeicherten Beiträgen, Kommentaren, Stories/Clips, Forum/Gruppen, Online-Listen, Suche/Autocomplete und Erwähnungen durchgesetzt; Benachrichtigungs-ENUM vollständig inkl. follow/story_reaction/system, Dispatch-Claim gegen doppelte E-Mail/Push mit Plugins. Schema: 162 Tabellen (5 neu), Migration `migrate-v10.0.0-to-v10.1.0.sql` idempotent, Version zuletzt, Diagnose 776/776. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v10.0.0:** **Gruppen wie ein soziales Netzwerk, im eigenen Rusher-Stil** — Squads heißen jetzt **Gruppen** (`gruppen.php`, alte Links leiten weiter): Cover/Avatar, Beschreibung/Regeln, Kategorie/Tags, öffentlich/privat/verborgen, Beitritt offen/per Anfrage/nur Einladung, Einladungen, Mitgliederliste mit Besitzer/Admin/Moderator/Mitglied, Moderatoren und Admins ernennen/entfernen, Besitz mit Bestätigung übertragen (alter Besitzer wird Admin), Gruppen-Wall mit Text/Bild/Video/Link/Datei/Umfrage, Reaktionen, Kommentaren, Anpinnen, Bearbeiten/Löschen/Melden, Beitrags-Freigabe und Moderationsbereich, privater Gruppenchat (nur Panel-Admin erstellt/verknüpft ihn unter Team & Gruppen; Besitzer/Admins/Moderatoren können keine Chaträume erstellen, bereits verknüpfte bleiben), Events/Fotos/Dateien, Suche/Entdecken/Meine Gruppen, Benachrichtigungen und Admin-Übersicht. Dazu: Freunde mit Online-Status und „gerade aktiv …“, Sprachnachrichten mit Wellenform, Wall-Beiträge planen, gemeinsame Lesezeichen für Wall/Forum/Clips, Event-Kalender (.ics) mit persönlicher Erinnerung, Farbmodus Automatisch/Hell/Dunkel am Konto gespeichert, E-Mail-2FA zusätzlich zu TOTP (Code gehasht, 10 Minuten, Setup nur mit Testcode) und Sitzungen/Geräte einzeln abmelden. Schema: 157 Tabellen (6 neu), Migration `migrate-v9.3.3-to-v10.0.0.sql` idempotent, Version zuletzt. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v9.3.3:** **Admin-Login nicht mehr öffentlich verlinkt** — Die Mitglieder-Loginseite (`login.php`) zeigt nur noch „Melde dich mit deinem Mitglieder-Konto an.“ ohne Admin-Login-URL und ohne Panel-Admin-Erklärung. Auch die Wartungsseite (`wartung.php`) hat keinen Admin-Login-Knopf mehr, und Hinweise auf das Admin-Panel wurden auf öffentlichen Seiten (News, Chat-Fehler, Shop) neutral formuliert. Der Admin-Login selbst bleibt unverändert erreichbar, nur nicht mehr verlinkt. Kein Schema-Wechsel, weiter 151 Tabellen, Migration `migrate-v9.3.2-to-v9.3.3.sql` idempotent, Version zuletzt. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v9.3.2:** **GitHub-Name korrigiert** — Florian heißt auf GitHub **xxspobbixx**, nicht rusher2510. Die Migration `migrate-v9.3.1-to-v9.3.2.sql` ersetzt alle falschen `github.com/rusher2510`-Links (auch `www.`/http/Großschreibung/Pfade dahinter) in Einstellungen (`github_url`), Links, Projekten, Partner-Websites und im Profil des Mitglieds Rusher2510 durch `github.com/xxspobbixx`. Code-Defaults zeigten bereits auf xxspobbixx. Kein Schema-Wechsel, weiter 151 Tabellen, Migration idempotent, Version zuletzt. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v9.3.1:** **Externe Links mit Warnseite** — Links in Wall-Beiträgen und Kommentaren, Forum, Chat (Seite + Leiste), Artikeln, News, Feedback, Gästebuch und Squads sind jetzt klickbar. Externe Links führen zuerst auf `link.php` mit Ziel-Domain und vollständiger URL; erst „Weiter zur externen Seite“ leitet weiter, „Abbrechen / Zurück“ bricht ab. Optional „Domain merken“ pro Mitglied/Session, Countdown einstellbar (Standard aus), vertrauenswürdige Domains (eigene Seite, YouTube, Twitch, Kick, Discord, GitHub, Epic) in Admin → Link-Sicherheit pflegbar und auf Wunsch ohne Warnung öffnbar (Standard: Warnung immer). Blockierte Domains bleiben blockiert und nicht klickbar, Tokens HMAC-signiert mit Ablauf, nur http/https, kein offener Redirect. Partner-Klicks zählen erst nach Bestätigung. Schema: 151 Tabellen (`member_link_trust` neu), Migration v9.3.0 → v9.3.1 idempotent, Version zuletzt. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v9.3.0:** **Moderne Startseite** (Glas-Hero mit Farb-Orbs, Live-Status Minecraft/Discord/Twitch + Kick-Karte bei gesetzter Kick-URL, Count-up-Zahlen, Forum-Highlights nur für Mitglieder, Punkte-Shop-/Badge-Teaser, Partner-Teaser, Reveal-Animationen reduced-motion-sicher, Bereiche abschaltbar), **Partner-Seite** `partner.php` (Karten mit Logo/Banner, Kategorie, Website/Discord/Twitch/YouTube/Kick, Suche/Filter, Klick-Zähler, Partner-werden-Bewerbung; Verwaltung Admin → Community → Partner mit CRUD/Upload/Reihenfolge/Statistik/Bewerbungen; Plugin-Daten werden übernommen) und **Gruppen- & Berechtigungs-Editor** (Admin → Gruppen: Karten Farbe/Icon/Badge/Nameplate, CRUD/Klonen, Matrix Erlauben/Verbieten/Erben mit Eltern-Gruppen, Presets Member/VIP/Mod/Admin, Vergleich, effektive Rechte je Mitglied, Bulk-Zuweisung, Import/Export JSON, Drag-Priorität, Audit-Log, Aussperr-Schutz). Schema: 150 Tabellen (`partners`, `partner_applications` neu), Migration v9.2.2 → v9.3.0 idempotent, Version zuletzt. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden. Danach optional: Kick-URL in Admin → Einstellungen eintragen, Partner in Admin → Community → Partner pflegen.

**Neu in v9.2.2:** **Kick-Streaming direkt in der Wall** (kein Plugin) — Kick-Links im Video-Link-Feld eines Wall-Beitrags werden als Player eingebettet: Live-Kanal `kick.com/kanal`, Video/VOD `kick.com/video/id` oder `kick.com/kanal/videos/id`, Clip `kick.com/kanal/clips/id` (auch `?clip=…`) und Player-Links `player.kick.com/kanal` bzw. `player.kick.com/video/id`. Player lädt lazy von `player.kick.com` (CSP `frame-src` ergänzt), Kanal/ID streng geprüft, fremde Domains und reservierte Kick-Pfade abgelehnt, Kick in der Standard-Link-Allowlist und als Plattform bei externen Clips. Hinweis: Kick dokumentiert offiziell den Live-Player; Video-/Clip-Links werden auf denselben Player-Host abgebildet. Schema unverändert 148 Tabellen, Migration v9.2.1 → v9.2.2 idempotent, Version zuletzt. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v9.2.1:** **Gruppen-Erwähnungen im Forum** — Admins/Moderatoren erwähnen mit `@Mitglied`, `@Team`, `@Admin`, `@Moderator`, `@VIP` oder `@Alle` eine ganze Benutzergruppe, alle Mitglieder der Gruppe bekommen eine Glocken-Benachrichtigung (PWA-Push hängt daran), mit Gruppen-Autocomplete inkl. Empfängerzahl, Bestätigung bei vielen Empfängern, Max-Empfängern, Rate-Limit pro Stunde, Dedupe mit Direkt-Erwähnungen und Audit-Log (Einstellungen in Admin → Forum); normale Mitglieder lösen mit `@Mitglied` nichts aus und sehen kein Highlight. Direkt-Erwähnungen `@Name` benachrichtigen fremde Mitglieder zuverlässig (Selbst-Erwähnung optional). **Live-Test-Fixes:** Umfragen speichern zuverlässig (Antworten per Zeile, Komma oder Semikolon, z. B. `Ja, Nein`; Validierung statt stillem Verwerfen; nachträglich anlegen/ändern in „Thema verwalten“), Moderations-Aktionen (Anpinnen, Archivieren, Verschieben, Zusammenführen, Abtrennen, Schließen, Löschen) als offene Moderations-Karte auf der Themen-Seite (verknüpfter Panel-Admin zählt als Moderator), Markdown-Codeblöcke mit drei Backticks, Entwürfe mit Präfix/Art/Tags/Umfrage + Zähler und sauberem Löschen nach Absenden. Schema: 148 Tabellen (`forum_mention_log` neu), Migration v9.2.0 → v9.2.1 idempotent, Version zuletzt, Test-Themen 12/13 mit `[TEST]`-Titel werden archiviert/gelöscht. Update per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v9.2.0:** Großes Forum-Update. **Anpinnen** jetzt überall: Checkbox „📌 Thema oben anpinnen" beim Erstellen (nur Moderatoren/Admins, serverseitig geprüft), Knopf „📌 Anpinnen / Pin lösen" auf der Themen-Seite und in „Thema verwalten", Schnell-Knopf direkt in der Themenliste jeder Kategorie, Filter „📌 Angepinnt", Badge „📌 ANGEPINNT", angepinnte Themen immer oben, unbegrenzt, mit Audit-Log und Benachrichtigungen; die Migration pinnt die Hilfe-/Info-Themen (IDs 2–11, nur bei exaktem Titel) direkt an. **Archivierte Themen sehen nur noch Admins/Moderatoren** — nicht in Forum-Übersicht, Kategorie, Suche, Neuigkeiten, Benachrichtigungen oder per Direkt-Link (404); Entarchivieren stellt die Sichtbarkeit wieder her. Dazu 18 neue Forum-Funktionen: (1) Themen zusammenführen / Beiträge abtrennen, (2) Umfragen im Thema mit Abstimmen + Ergebnissen, (3) Bearbeitungsverlauf mit Wiederherstellen, (4) @Erwähnungen mit Autocomplete + Benachrichtigung, (5) Entwürfe mit Autosave, (6) Anhänge/Bilder in Beiträgen, (7) Code-Blöcke mit Syntax-Highlight + Kopier-Knopf, (8) Spoiler/Tabellen/Zitat-Boxen + Editor-Leiste, (9) Frage-Labels + Gelöst/beste Antwort, (10) Moderations-Warteschlange für neue Themen/Antworten (Admin → Forum, Standard aus, optional nur neue Mitglieder), (11) Verwarnungen mit Posting-Sperre, (12) Kategorie-Berechtigungen pro Gruppe/Team/Mitglied, (13) Präfixe Hilfe/Bug/Idee/Ankündigung mit Farben (Admin-CRUD), (14) ähnliche Themen, (15) Teilen-Link + QR-Code, (16) „Alles als gelesen markieren", (17) Top-Themen + aktivste Mitglieder der Woche, (18) Forum-Statistik im Admin. Neues Schema: 147 Tabellen (7 neu), Migration v9.1.0 → v9.2.0 idempotent, Version zuletzt. Update von v9.1.0 per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v9.1.0:** Galerie-Viewer repariert und Forum groß ausgebaut (Archiv, Sperre, Verschieben, Gelöst/Beste Antwort, Tags, Soft-Delete/Wiederherstellen, Hervorheben, Lesezeichen, Zitat, Reaktionen per AJAX, Suche mit Filtern). Galerie: große Pfeile, Zähler, Thumbnail-Leiste, Wischen, Kommentar-Panel mit Schreiben ohne Neuladen, Kommentar-Likes und Melden; Album-Kommentare auf der Album-Seite. Update von v9.0.0 per Ein-Klick, Demo-Inhalte NICHT anhaken, hart neu laden.

**Neu in v9.0.0:** SMTP-Kern mit Test-Mail und Verwaltung unbestätigter Konten (Admin → E-Mail & SMTP), 2FA-Pflicht und Sicherheits-Status, automatische Backups mit Cron/Download/Wiederherstellung (Admin → Backups), Stream-Karte mit nächstem Termin und Countdown, angepinnte Chat-Nachricht pro Raum, Profil-Tabs (Übersicht/Wall/Galerie/Badges/Aktivitäten).

**Update auf v9.0.0 (von v8.9.2):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=9.0.0`. Demo-Inhalte NICHT anhaken. Danach: SMTP unter Admin → E-Mail & SMTP eintragen und Test-Mail senden, 2FA unter Admin → Sicherheit einrichten, Backup-Zeitplan unter Admin → Backups einschalten.

**Update auf v8.9.0 (von v8.8.0):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.9.0`. Demo-Inhalte NICHT anhaken.

**Neu in v8.8.0: Punkte-Shop wie Discords Profil-Shop** — Tabs Start, Avatar-Dekorationen, Profil-Effekte, Namensschilder, Bundles und Saison/Limitiert (alte Kategorien Rahmen/Titel/Booster/Effekte/Profil und alte `?kat=`-Links bleiben erreichbar). Featured-Banner mit limitierten Items + Countdown, Kollektions-Reihen Weihnachten, Galaxie, Neon, Natur und Gaming, Neu/Beliebt. 32 neue Items: 13 Avatar-Dekorationen (Schnee-Ring, Tannen-Kranz, Rentier-Ohren, Eis-Kristalle, Sternen-/Herz-Orbit, Galaxie-Ring, Neon-Flügel, Flammen-Ring, Blatt-Kranz, Regenbogen-Ring, Pixel-Krone, Katzen-Ohren), 7 Profil-Effekte/Overlays (Schneefall, Aurora, Sternenregen, Neon-Gitter, Blätterfall, Pixel-Regen, Konfetti), 7 Namensschilder und 5 Komplett-Bundles mit Rabatt (200–900 Punkte Ersparnis). Live-Vorschau (Desktop sticky, Handy unten einklappbar): jedes Item an eigenem Avatar/Namen/Profilkarte anprobieren, klar als Vorschau markiert, mit Zurücksetzen. Wunschliste mit Herzen (AJAX), limitierte Items mit Countdown — nach Ablauf serverseitig nicht mehr kaufbar, gekaufte bleiben nutzbar (Weihnachten bis 06.01.2027). Angelegte Dekorationen/Effekte/Namensschilder sichtbar in Profil, Wall, Chat und Mitgliederliste (Batch-Lookup, kein N+1), Inventar nach Typ gruppiert inkl. Wunschliste. Admin → Punkte-Shop pflegt Kollektion, Limitiert-bis und Featured. Neue Spalten `shop_items.collection/limited_until/featured`, neue Tabelle `shop_wishlist` (130 Tabellen), Animationen dezent und reduced-motion-sicher.

**Update auf v8.8.0 (von v8.7.0):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.8.0`. Demo-Inhalte NICHT anhaken.

**Neu in v8.7.0: 101 Badges, Profil-Badges & Inventar, Profil-Shop** — 74 neue verdienbare Badges (101 gesamt, 98 automatisch verdienbar) in 13 Kategorien (Start, Wall, Interaktion, Forum, Chat, Clips & Stories, Freunde & Folgen, Quests & Level, Shop & Glücksrad, Events, Gaming, Saison/Weihnachten, Meilensteine) mit Stufen Bronze/Silber/Gold/Diamant, Seltenheiten, Fortschritt und Punkte-Belohnung. Vergabe automatisch bei der Aktion plus Nachprüfung beim Login und auf der Badges-Seite, Benachrichtigung bei Freischaltung. Badges-Seite neu mit Filtern/Suche/Sortierung. Profil wie Discord: Badge-Zeile neben dem Namen mit Tooltip, bis zu 5 Showcase-Badges (mehr Slots im Shop), Sammlung mit Fortschritt nur für dich. Neue Inventar-Seite (Items an-/ablegen, Showcase, Geschenke, Verlauf). 23 neue Profil-Shop-Items: Hintergründe, Banner-Effekte, animierte Rahmen, Namens-Effekte, Profil-Themes, Chat-Bubbles, Wall-Post-Rahmen, Badge-Slots, Partikel Schnee/Sterne/Herzen (dezent, abschaltbar, reduced-motion). Admin → Badges. Kein neues Tabellen-Schema (129 Tabellen).

**Update auf v8.7.0 (von v8.6.1):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.7.0`. Demo-Inhalte NICHT anhaken.

**Neu in v8.6.1: Punkte-Shop mobil repariert** — Die Shop-Karten (Guthaben, Level, Tägliches Gratis-Item, Aktuelle Booster) liefen auf dem Handy rechts aus dem Bild, weil Grid-Spalten ohne `minmax(0,1fr)` von breiten Inhalten (Filter-Leiste, Item-Karten) über die Bildschirmbreite gedrückt wurden. Fix nur in `assets/css/shop.css`: `min-width:0`/`max-width:100%` auf allen Shop-Containern, Filter-Leiste scrollt seitlich, Suche/Sortierung und Kaufen/Verschenken-Knöpfe umbrechen, Item-Grid einspaltig auf schmalen Displays. Dazu Glücksrad repariert: 8 gleich große 45°-Segmente (2/5/10/15/25/50/100/JACKPOT 250, conic-gradient statt skewY), aufrechte Beschriftung, Zeiger oben, Animation landet exakt auf dem Server-Segment (360 − i×45), mobil max. 86vw. Kein Schema-Wechsel (129 Tabellen).

**Update auf v8.6.1 (von v8.6.0):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.6.1`. Demo-Inhalte NICHT anhaken.

**Neu in v8.6.0: Punkte-Shop neu — Guthaben, Seltenheiten, Bundles & Tages-Gratis** — Oben Punkte-Guthaben groß plus Level mit XP-Fortschrittsbalken, darunter Filter-Leiste (Alle/Rahmen/Titel/Booster/Effekte/Bundles) mit Suche und Sortierung. Item-Karten mit CSS-Vorschau (Rahmen/Namensfarbe/Titel/Chat-Effekt), Seltenheit grau/blau/lila/gold, Preis, Kaufzähler und Knöpfen Kaufen + Verschenken (Mitglieder-Suche, Benachrichtigung an Beschenkte, Punkte atomar abgebucht). Neu: Bundles (Starter/Gamer/Weihnachten), tägliches Gratis-Item (1x/Tag, rotierende Punkte/Items), Beliebte Items + Neu im Shop, Sidebar mit aktiven Boostern und „So verdienst du Punkte“, dezente Weihnachts-Sektion bei aktivem Weihnachts-Theme. Admin pflegt Seltenheit/Kategorie/Icon/Bundle-Inhalte. Neue Tabelle `shop_daily_claims` (129 Tabellen).

**Update auf v8.6.0 (von v8.5.0, direkt auch von v8.4.0):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.6.0`. Demo-Inhalte NICHT anhaken.


**Neu in v8.5.0: Startseite neu — Status-Karten, Wall-Vorschau & Premium-Design** — Oben zwei Status-Karten: Minecraft-Server (online/offline, Spieler, Version, Ping, Adresse `mc.viper.ipv64.net:25565` mit Kopier-Knopf; Daten aus dem Plugin „Spielserver-Status", sonst Core-Abfrage mit Cache) und Discord (Online-Zahl + Mitglieder + Beitreten-Knopf; Daten aus dem Plugin „Discord-Widget", sonst nur der Einladungs-Link aus den Einstellungen). Die injizierten Plugin-Karten erscheinen auf der Startseite nicht mehr doppelt, ihre Einstellungen bleiben die Quelle. Darunter Hero „Hey, ich bin rusher2510." mit Tags und Mitgliederzahl, Twitch-Live-Banner nur wenn der Kanal wirklich live ist (Plugin „Twitch-Status", ohne Zugangsdaten versteckt), neueste Wall-Beiträge mit Bild/Clip/Reaktionen/Hashtags nur für Mitglieder (Gäste sehen einen Teaser mit Login-Knopf), neueste Projekte (Tech-Tags, GitHub-Link wenn hinterlegt) und Artikel als Karten, nächstes Event mit Countdown, Community-Zahlen mit Top 5 der Woche (Gäste sehen nur XP-Werte, keine Namen) und für Mitglieder die eigene Level/XP/Quest-Übersicht mit Link zu `quests.php`. Design: Violett `#7C3AED` → Blau-Verläufe, runde Karten, dezente Schatten, hell/dunkel/automatisch, mobil kompakt (`assets/css/home.css` + `assets/js/home.js`, nur auf der Startseite). Das Weihnachts-Theme bleibt aktiv und integriert: Merry-Christmas-Schriftzug kompakt im Hero, Girlande und Schneefall wie bisher. Jeder Bereich ist in Admin → System → Einstellungen („Startseite — Bereiche") einzeln abschaltbar. Kein Schema-Wechsel (128 Tabellen).

**Update auf v8.5.0 (von v8.4.0, direkt auch von v8.3.3):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.5.0`. Demo-Inhalte NICHT anhaken.



**Neu in v8.4.0: Weihnachts-Theme modernisiert + aktiviert** — Tannengrün, Rot und Gold, Glas-Karten, hell und dunkel lesbar. Girlande mit blinkenden Lichtern im Header, Weihnachtsmütze auf dem Logo, großer „Merry Christmas“-Schriftzug mit „Frohe Weihnachten von Rusher2510“ auf der Startseite, Ornamente im Footer, sanfter Schneefall (abschaltbar in Admin → System → Themes, nicht im Clips-Feed), festliche Akzente an Buttons/Badges/Wall/Clips/Chat und ein golden leuchtendes Advent-Türchen 24. Das Update aktiviert das Weihnachts-Theme automatisch; zurück geht es in Admin → System → Themes über „Aktivieren“ beim Primetime-Theme. Kein Schema-Wechsel (128 Tabellen).

**Update auf v8.4.0 (von v8.3.3, direkt auch von v8.3.2):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.4.0`. Demo-Inhalte NICHT anhaken.


**Neu in v8.3.2: Stories mobil angepasst** — Story-Ring ohne graue Box (runder Avatar, Farbverlauf-Ring, gesehen grau, Video-/Anzahl-Badge), Viewer immersiv mit Fortschritt/Kopf oben, Medium mittig, Reaktionen und Antwortfeld fest unten, eigene Story mit Aufrufen/Löschen unten, Chat-Leiste im Viewer ausgeblendet. Kein Schema-Wechsel (128 Tabellen).

**Update auf v8.3.2 (von v8.3.1, direkt auch von v8.3.0):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.3.2`. Demo-Inhalte NICHT anhaken.

**Neu in v8.3.1: Meldungen verbessert** — Melden wie bei Facebook/Reels mit standardisierten Gründen (Spam, Betrug/Scam, Hassrede/Diskriminierung, Belästigung/Mobbing, Gewalt, Nacktheit/sexuelle Inhalte, Falschinformationen, Urheberrechtsverletzung, Gefährliche Inhalte/Selbstverletzung, Illegale Inhalte, Sonstiges) plus optionalen Details — auf der Melden-Seite, bei Clips (Bottom-Sheet) und im Chat. Im Admin-Panel (Moderation + Meldungen) zeigen Karten eine Vorschau des gemeldeten Inhalts mit Autor, Kategorie-Badge und Ansehen-Link; direkt aus der Meldung: Ausblenden/Einblenden, Inhalt löschen, Mitglied verwarnen oder sperren, Geprüft/Ablehnen. Filter nach Typ/Status/Melde-Grund mit Zählern, Suche, mobil als Karten. Neue Spalten `reports.reason_category` + `chat_reports.reason_category`, Benachrichtigungs-Typ `moderation_warning` (128 Tabellen).

**Update auf v8.3.1 (von v8.3.0, direkt auch von v8.2.2):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.3.1`. Demo-Inhalte NICHT anhaken.

**Neu in v8.3.0: Clips im TikTok-Style + Video-Stories** — Vollbild-Feed mit Autoplay (stumm), Tippen für Pause/Ton, Doppel-Tipp für Like, Fortschrittsbalken, unscharfem Hintergrund statt schwarzer Balken und Aktionen rechts: Folgen, Like, Kommentare (Bottom-Sheet mit Kommentar-Likes), Repost auf die Wall, Merken, Teilen, Melden. Tabs „Für dich / Folge ich / Neu“, Suche und Hashtags, Upload mit Drag & Drop, Vorschau, Cover-Bild und Fortschrittsbalken (MP4/WebM/MOV bis 100 MB, externe Links weiter möglich). Neue Clips erscheinen auf Wunsch als schöne Vorschau-Karte auf der Wall. Stories unterstützen jetzt Videos (bis 50 MB) mit Viewer, Fortschritts-Segmenten, Halten = Pause, Reaktionen und Antwort per Chat; Ringe zeigen Gesehen/Ungesehen. 6 neue Tabellen (128 gesamt).

**Update auf v8.3.0 (von v8.2.2, direkt auch von v8.2.1):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.3.0`. Demo-Inhalte NICHT anhaken.

**Neu in v8.2.0: Chat-Bridges (Discord + Telegram, beide Richtungen)** — Neues Plugin **Chat-Bridges v1.0.0** verbindet Chat-Räume mit Discord-Channels und Telegram-Gruppen: Website-Nachrichten erscheinen dort, und wer in Discord/Telegram schreibt, landet als `[Discord] Name` bzw. `[Telegram] Name` mit Avatar im Raum. Kern-Hooks (`chatBridgesAfterMessage`, `chatBridgeInsertMessage`, Sync beim Chat-Polling max. alle 5 s, optional Cron-URL mit Geheimnis), Bridge-Spalten an `chat_messages` (`source`/`external_id`/`author_name`/`author_avatar`, Dedupe per Unique-Index) und 4 Bridge-Tabellen (Mapping/State/Queue/Log) — 122 Tabellen. Einrichtung im Plugin Manager (Bot-Tokens maskiert, Raum-Zuordnungen, Test-Knöpfe, Anleitung). AutoMod-Wortfilter gilt auch eingehend, keine Schleifen/Dubletten.

**Update auf v8.2.0 (von v8.1.7, direkt auch von v8.1.6):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.2.0`. Demo-Inhalte NICHT anhaken. Anschließend im Plugin Manager **Chat-Bridges** installieren/aktivieren und Discord-/Telegram-Bots einrichten.

**Neu in v8.1.7: Spielserver-Karte im Dark Mode lesbar** — Die Karte „Unser Spielserver“ war dunkel weiß mit fast weißer Schrift (Plugin nutzte die nicht existierende Variable `--card-bg`). Jetzt nutzt sie `--card`/`--text`/`--muted`/`--line`/`--bg2` wie die Discord-Karte, inkl. lesbarer Adress-Pille; das Core-CSS sichert auch alte Plugin-Stände ab. Dazu Plugin **Spielserver-Status v1.1.1** im Plugin Manager aktualisieren. Kein Schema-Wechsel, 118 Tabellen.

**Update auf v8.1.7 (von v8.1.6, direkt auch von v8.1.5):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.1.7`. Demo-Inhalte NICHT anhaken. Anschließend im Plugin Manager **Spielserver-Status** auf v1.1.1 aktualisieren.

**Neu in v8.1.5: Hotfix Diagnose-Fehlalarm** — Die Diagnose meldete „Echter Raumname“ als Fehler, obwohl der Chat korrekt den echten Raumnamen zeigt: Im Prüf-Muster interpolierte PHP die Variable `$room` (undefiniert), das Muster konnte nie treffen. Muster jetzt in einfachen Anführungszeichen, alle Diagnose-Muster auf denselben Fehler geprüft. Kein Funktionswechsel, kein Schema-Wechsel, 118 Tabellen.

**Update auf v8.1.5 (von v8.1.4, direkt auch von v8.1.3):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.1.5`. Demo-Inhalte NICHT anhaken.

**Neu in v8.1.3: Direkte Sprachnachrichten + GIFs** — Ein 🎤-Knopf in Chat-Leiste und Chat-Seite: Tippen fragt direkt den Browser um Mikrofon-Zugriff und nimmt in der Seite auf, keine App-Auswahl mehr. Ursache war `Permissions-Policy: microphone=()`, die jede Aufnahme blockierte; jetzt `microphone=(self)`. Audiodatei-Upload nur noch als kleiner Ersatz-Link im Fehler-Dialog. Kein Schema-Wechsel, 118 Tabellen.

**Update auf v8.1.3 (von v8.1.2, direkt auch von v8.1.1):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.1.3`. Demo-Inhalte NICHT anhaken.

**Neu in v8.1.1: Hotfix Chat-Leiste + Raum-Duplikate** — „convs.forEach is not a function“ in der Chat-Leiste behoben (API lieferte Unterhaltungen als Objekt {rooms,privates,all}, JS erwartete eine Liste; beide Seiten jetzt robust normalisiert, API liefert zusätzlich `conversations_all`). Standard-Räume überspringen vorhandene Räume jetzt auch bei gleichem Namen (keine Duplikate wie Allgemein ×2). Raum löschen im Admin-Panel mit Zwei-Schritt-Bestätigung in der Seite statt Browser-Dialog. Kein Schema-Wechsel, 118 Tabellen.

**Update auf v8.1.1 (von v8.1.0, direkt auch von v8.0.2/v8.0.1/v8.0/v7.9.4):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.1.1`. Demo-Inhalte NICHT anhaken.

**Neu in v8.1.0: Neues Chat-System (ein System statt drei)** — Chat-Leiste + Chat-Seite (`chat.php`) laufen auf neuen Tabellen (`chat_rooms`, `chat_room_members`, `chat_messages`, `chat_reactions`, `chat_reads`, `chat_typing`, `chat_sanctions`, `chat_reports`, `chat_bot_log`, `chat_prefs`): öffentliche/private Räume (nur der Panel-Admin legt sie an: Admin → Community → Chat-Räume, inkl. Ein-Klick-Standard-Räume Allgemein/Gaming-Talk/Stream-Chat/Memes & Clips/Hilfe & Support, Mitglieder/Rollen, Slowmode, Sperre, Statistik, Meldungen, Sanktionen, Nachrichtensuche), private Chats, Bilder, Sprachnachrichten, Antworten, Reaktionen, Erwähnungen, Tipp-/Leseanzeige, Melden, Mute/Ban. Die alte Shoutbox ist entfernt (Seite + Admin-Seite leiten auf Chat bzw. Chat-Räume um; Shoutbox-Verlauf wird bei der Migration verworfen — vorher Backup machen!). Bestehende Gruppen-/Privat-Chats werden in die neuen Tabellen übernommen. Hilfe-Chatbot v2.0.0 arbeitet in Räumen + privatem Bot-Chat. 118 Tabellen.

**Update auf v8.1.0 (von v8.0.2, direkt auch von v8.0.1/v8.0/v7.9.4):** Admin → System → Update (Ein-Klick), vorher Backup (System → Export & Backup). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.1.0`. Demo-Inhalte NICHT anhaken. Danach Plugin Hilfe-Chatbot v2.0.0 im Plugin Manager aktualisieren und ggf. unter Admin → Community → Chat-Räume die Standard-Räume anlegen.

**Neu in v8.0.2: Chat-Räume nur über das Admin-Panel** — Nur der Panel-Admin legt Räume (Gruppen-Chats) an: Admin → Community → Chat-Räume (Name, Beschreibung/Thema, Emoji-Symbol, öffentlich zum Beitreten oder privat nur per Einladung, Mitglieder-Auswahl mit Suche, Besitzer, bearbeiten, löschen inkl. Nachrichten, Audit-Log; Hilfe-Chatbot wird automatisch Mitglied). Mitglieder und Moderatoren können nirgends Räume erstellen — Erstellen-Button/-Formular in `chat.php` und `nachrichten.php` entfernt, `chat-api.php?action=create_group` lehnt mit 403 ab („Chat-Räume kann nur der Admin im Admin-Panel anlegen.“), alte Kern-Funktion `chatCreateGroup()` gesperrt. Öffentliche Räume stehen in der Chat-App unter „Öffentliche Räume“ zum Beitreten. Private 1:1-Chats und bestehende Räume bleiben unverändert. Neue Spalten `chat_groups.description/icon/is_public/created_by_admin`, 120 Tabellen.

**Update auf v8.0.2 (von v8.0.1, direkt auch von v8.0/v7.9.4):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.0.2`. Demo-Inhalte NICHT anhaken.

**Neu in v8.0.1: Chat-Konsolidierung** — Nur noch ZWEI Chat-Systeme, immer synchron: moderne Chat-Leiste unten + Chat-Seite (`chat.php`, Deep-Link `chat.php?chat=u-ID`/`g-ID`), gleiche API/Tabellen, gleiche Ungelesen-Zähler/Lesebestätigung, Bilder + Sprachnachrichten + Zitate + Reaktionen (jetzt auch in Gruppen) in beiden. Die Shoutbox ist standardmäßig AUS (Seite leitet auf `chat.php?hinweis=shoutbox-aus` um, Kanal-Tabs/Menüpunkt weg, `channel_send` blockiert; Daten bleiben, Admin → System → Einstellungen → „Shoutbox aktiv" stellt alles wieder her). Bot-Hooks im Kern (`hilfeBotChatModerate` vor dem Senden, `hilfeBotChatMessage` danach) für Hilfe-Chatbot v1.2.0 in Gruppen- + privaten Chats; Chat-Sperre gilt in beiden Systemen. Discord-Karte im Dark Mode lesbar (Core-CSS + Plugin discord-widget v1.1.1). 120 Tabellen.

**Update auf v8.0.1 (von v8.0, direkt auch von v7.9.4):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.0.1`. Demo-Inhalte NICHT anhaken. Danach Plugin Hilfe-Chatbot v1.2.0 (+ Discord-Widget v1.1.1) im Plugin Manager aktualisieren.

**Neu in v8.0: Großes Update** — 1) Einheitliches neues Design für die ganze Seite (Design-System `assets/css/design.css`, Primetime-Look, Karten Radius 16–18, Verlauf Violett→Blau→Türkis, kompakte Formularfelder, kein Überlauf auf dem Handy; Store-Download-Knöpfe bleiben in der Karte). 2) Dark Mode Hell/Dunkel/Automatisch (Handy-Einstellung), Umschalter im Kopfbereich, für Mitglieder gespeichert (`members.color_mode`), Gäste per Cookie, ohne Flackern. 3) Discord-Profile: Banner (Upload oder Verlauf), Avatar-Rahmen (levelgebunden), Abzeichen-Vitrine (angepinnt), Lieblingsspiele, Stream-Status/Live-Pille, Statistik. 5) Chat-App (`chat.php`) wie WhatsApp: private + Gruppen-Chats, Bilder, Sprachnachrichten (Aufnahme im Browser), Emoji, Reaktionen, Antworten, Melden, Tipp-/Leseanzeige, Push über Benachrichtigungen. 13) Store groß: Bewertungen + Kommentare, Folgen mit Update-Hinweisen, Entwickler-Seiten (`entwickler.php`), Meine Downloads (`meine-downloads.php`). 119 Tabellen.

**Update auf v8.0 (von v7.9.4, direkt auch von v7.9.3/v7.9.2/v7.9.1):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=8.0`. Demo-Inhalte NICHT anhaken.

**Neu in v7.9.4: Store-Redesign im Microsoft-Store-Stil** — Nur die Store-Seite angepasst: Verlauf-Hero mit Suchleiste, Kategorie-Chips, Empfohlen-Bereich, App-Karten mit „Kostenlos“ + Download-Knopf, Detailseite mit Kopfkarte, Statistik und Screenshot-Galerie. Die riesigen Such-/Filterfelder auf dem Handy sind gefixt (feste Feldhöhe). Eigenes `assets/css/store.css`, wird nur auf `store.php` geladen.

**Update auf v7.9.4 (von v7.9.3, direkt auch von v7.9.2/v7.9.1):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=7.9.4`. Demo-Inhalte NICHT anhaken.
**Neu in v7.9.3 (Hotfix): Store-Eintrag löschen** — Gelöschte Store-Einträge aus den APK-Downloads kamen immer wieder, weil `storeSyncApks()` sie bei jedem Aufruf neu angelegt hat. Neue Tombstone-Tabelle `store_sync_excluded` (114 → 115 Tabellen): gelöschte Einträge bleiben gelöscht, die APK selbst bleibt unter APK-Downloads bestehen (ihre Dateien werden nicht mitgelöscht). APK dort löschen entfernt auch den Store-Eintrag. Lösch-Fehler werden jetzt angezeigt statt still zu scheitern.

**Update auf v7.9.3 (von v7.9.2, direkt auch von v7.9.1/v7.9):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=7.9.3`. Demo-Inhalte NICHT anhaken. Den hartnäckigen Eintrag nach dem Update einmal löschen — dann bleibt er weg.

**Neu in v7.9.2 (Hotfix): APK-/Store-Upload repariert** — Datei größer als `post_max_size` ergab vorher nur „Ungültiges CSRF-Token“ (PHP verwirft dann den ganzen POST) — jetzt klare Meldung mit den aktuellen Limits. Admin-Store prüft die Datei vor dem Anlegen (kein leerer versteckter Eintrag mehr, der den Store leer wirken ließ), neue Store-Einträge sind standardmäßig öffentlich, effektives Upload-Limit wird im Admin + Mitglieder-Upload angezeigt, `uploads/store/` + `uploads/apk/` werden bei Bedarf angelegt, APK-Upload geht auch ohne PHP-`zip`-Erweiterung (Warnung statt Abbruch). Keine neuen Tabellen.

**Update auf v7.9.2 (von v7.9.1, direkt auch von v7.9):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=7.9.2`. Demo-Inhalte NICHT anhaken. Für große APKs im Hosting `upload_max_filesize` + `post_max_size` erhöhen (nginx: `client_max_body_size`).

Gaming · Coding · Streaming. Helles Primetime-Design (Lavendel-Weiß,
Verlauf Violett → Blau → Türkis), nach dem Look von
https://test.srv-src.de/ (nur als Vorbild, kein 1:1-Klon, keine fremden
Assets, alles frisch geschrieben).
**Neu in v7.9.1 (Hotfix): Mobiles Menü repariert** — Das Menü-Overlay lag in `<header>`; dessen `backdrop-filter` macht den Header zum Bezugsrahmen für `position: fixed`, das Overlay war nur headerhoch und der Rest lag transparent über der Seite (Kacheln abgeschnitten, Banner schien durch). Overlay steht jetzt außerhalb des Headers, ist echtes Vollbild (`100dvh`, deckender Hintergrund, z-index 1000, eigene Scrollfläche, Scroll-Sperre, Safe-Area), JS hängt es defensiv ans `<body>` und schließt bei Desktop-Breite. Keine neuen Tabellen.

**Update auf v7.9.1 (von v7.9, direkt auch von v7.6/v7.7/v7.8):** Admin → System → Update (Ein-Klick). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1`. Danach hart neu laden (Strg+F5), CSS/JS tragen `?v=7.9.1`. Demo-Inhalte NICHT anhaken.

**Neu in v7.9: Mobiles Menü neu, Store / Downloads, Menü-Manager, Wall als Startseite nach Login** — siehe Abschnitt „Neu in v7.9" unten. Kurz: Das Handy-Menü ist ein kompaktes Overlay mit Suche, Schnellzugriffen und Icon-Kacheln statt langer Liste. Neuer Store (store.php) wie ein App-Store für APKs, ZIP-Archive und andere Dateien (Admin → Community → Store), bestehende APK-Downloads automatisch übernommen. Neuer Menü-Manager (Admin → Community → Menü-Manager): Sichtbarkeit für Gäste/Mitglieder/Admins, deaktivieren, Reihenfolge, eigene Punkte. Nach dem Mitglieder-Login geht es standardmäßig auf die Wall.

**Update auf v7.9 (von v7.6, v7.7 oder v7.8):** Am einfachsten über Admin → System → Update (Ein-Klick-Update). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1` aufrufen — oder `migrate-v7.8-to-v7.9.sql` (bzw. v7.7/v7.6) importieren. Danach hart neu laden (Strg+F5), CSS/JS tragen jetzt `?v=7.9`. Demo-Inhalte beim Update NICHT anhaken.

**Neu in v7.8: Wall-Redesign** — siehe Abschnitt „Neu in v7.8" unten. Kurz: Die Wall sieht jetzt aus wie im Modell (test.srv-src.de, nur Design-Vorbild): Stories-Reihe mit Farb-Ring, zweifarbiger Titel „Community Wall", Composer-Karte, Sidebar-Widgets „Tägliche Quests" (mit Fortschrittsbalken), „Top 5 Mitglieder" und „Trends" (echte Hashtag-Zählung), Beitrags-Karten mit Online-Punkt, Level-Pille, Hashtag-Chips und runden Reaktions-Buttons. Moderatoren/Admins können Beiträge anpinnen (stehen dann oben, gelbes Badge). Alle bisherigen Wall-Funktionen bleiben, Wall weiterhin nur für Mitglieder.

**Update auf v7.8 (von v7.6 oder v7.7):** Am einfachsten über Admin → System → Update (Ein-Klick-Update) — das Update geht direkt von v7.6 (live) auf v7.8 und enthält die v7.7-Captcha-Funktion gleich mit (Standard bleibt Mathe-Aufgabe). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1` aufrufen — oder `migrate-v7.6-to-v7.8.sql` bzw. `migrate-v7.7-to-v7.8.sql` importieren. Danach hart neu laden (Strg+F5), CSS/JS tragen jetzt `?v=7.8`. Demo-Inhalte beim Update NICHT anhaken.

**Neu in v7.7: Captcha-Anbieter bei der Registrierung** — siehe Abschnitt „Neu in v7.7" unten. Kurz: Spamschutz für die Registrierung wählbar unter System → Einstellungen: Mathe-Aufgabe wie bisher (Standard), Google reCAPTCHA v2, hCaptcha, Cloudflare Turnstile oder keins. Site-/Secret-Key je Anbieter getrennt, Secret nie im Klartext im Admin, Mathe-Fallback bei fehlenden Schlüsseln.

**Update auf v7.7 (von v7.6):** Am einfachsten über Admin → System → Update (Ein-Klick-Update). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1` aufrufen — oder nur `migrate-v7.6-to-v7.7.sql` importieren. Danach hart neu laden (Strg+F5), CSS/JS tragen jetzt `?v=7.7`. Demo-Inhalte beim Update NICHT anhaken. Standard bleibt die Mathe-Aufgabe — wer reCAPTCHA/hCaptcha/Turnstile will, trägt danach unter System → Einstellungen → Captcha die Schlüssel ein (Anleitung unten) und testet eine Registrierung. **Datenschutz:** Externe Anbieter erhalten u. a. die IP-Adresse der Besucher — bitte in der Datenschutzerklärung erwähnen.

**Neu in v7.6: E-Mail-Bestätigung, QR-Code für 2FA, Willkommens-Ablauf** — siehe Abschnitt „Neu in v7.6" unten. Kurz: Neue Mitglieder bestätigen ihre E-Mail-Adresse per Mail-Link (48 Stunden gültig), bevor sie sich einloggen können (Standard AN, abschaltbar; Bestand automatisch bestätigt). Die 2FA-Einrichtung zeigt einen QR-Code zum Scannen (Secret/URL bleiben Fallback). Neue Mitglieder bekommen eine Willkommens-Checkliste (Profil, Wall, Freund, Squad, Forum) mit einmalig +50 Punkten.

**Update auf v7.6 (von v7.5):** Am einfachsten über Admin → System → Update (Ein-Klick-Update). Alternativ Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1` aufrufen — oder nur `migrate-v7.5-to-v7.6.sql` importieren. Danach im Browser einmal hart neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt `?v=7.6`. Demo-Inhalte beim Update NICHT anhaken. **Wichtig nach dem Update:** Einmal selbst eine Test-Registrierung machen und prüfen, ob die Bestätigungsmail ankommt (auch Spam-Ordner). Versand über die SMTP-Einstellungen des Plugins „E-Mail-Benachrichtigungen" (Plugin Manager), falls dort eingerichtet, sonst per PHP `mail()` mit Absender aus System → Einstellungen („Absender-E-Mail"). Kommt keine Mail an: SMTP im Plugin einrichten, Konten unter Community → Mitglieder manuell bestätigen oder die E-Mail-Bestätigung unter System → Einstellungen ausschalten.

**Neu in v7.5: Plugin-Updates über GitHub + Ankündigungs-Banner & Laufschrift** — siehe Abschnitt „Neu in v7.5" unten. Kurz: Der Plugin Manager prüft das offizielle Plugin-Repository `xxspobbixx/rusher-website-plugins` (öffentlich, kein Token) auf neue Plugin-Versionen und aktualisiert jedes Plugin einzeln per Klick — wie der Update-Manager der Seite, mit Backup, Fortschritts-Schritten und Rollback-Schutz. Dazu das neue Plugin „Ankündigungs-Banner & Laufschrift" (deaktiviert mitgeliefert).

**Update auf v7.5 (von v7.4.2):** Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1` aufrufen — oder nur `migrate-v7.4.2-to-v7.5.sql` importieren. Danach im Browser einmal hart neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt `?v=7.5`. Demo-Inhalte beim Update NICHT anhaken. Nach dem Update: Admin → Plugin Manager öffnen und einmal „Nach Plugin-Updates suchen" klicken (das Plugin-Repository muss auf GitHub angelegt und öffentlich sein).

**Neu in v7.4.2: Footer neu, Kontakt & Einspruch, Datenschutz komplett** — siehe Abschnitt „Neu in v7.4.2" unten. Kurz: Footer-Gruppen wie bei Primetime (Seiten, Rechtliches, Folgen mit den echten GitHub/Twitch/YouTube/Discord-Links), zwei neue öffentliche Seiten (Kontaktformular + Einspruch gegen Sperre, jeweils mit Admin-Ansicht), vollständige Datenschutzerklärung (27 Abschnitte) und Impressum-Rechtstexte — Name/Adresse/E-Mail bleiben Platzhalter.

**Update auf v7.4.2 (von v7.4.1):** Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1` aufrufen — oder nur `migrate-v7.4.1-to-v7.4.2.sql` importieren. Danach im Browser einmal hart neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt `?v=7.4.2`. Demo-Inhalte beim Update NICHT anhaken. Nach dem Update: Impressum-Angaben unter System → Einstellungen ausfüllen (s. unten), einmal `/sitemap.xml` aufrufen.

**Neu in v7.4.1: Hotfix nach dem Live-Audit 2026-12-10** — siehe Abschnitt „Neu in v7.4.1" unten. Kurz: statische Sitemap (nginx-Fix), Diagnose-SEO-Gruppe repariert, Impressum & Datenschutz als neue Seiten, Feedback-Status, „Gewöhnlich"-Tippfehler, genaue Mitgliederzahl im Hero, doppelte Links entfernt, Badges sofort beim Forum-Beitrag.

**Update auf v7.4.1 (von v7.4):** Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1` aufrufen — oder nur `migrate-v7.4-to-v7.4.1.sql` importieren. Danach im Browser einmal hart neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt `?v=7.4.1`. Demo-Inhalte beim Update NICHT anhaken. Nach dem Update: Impressum & Datenschutz unter System → Einstellungen ausfüllen (s. unten), einmal `/sitemap.xml` aufrufen.

**Neu in v7.4: SEO-Update (Seobility-Check 2026-12-10: On-page 73 %)** — siehe Abschnitt „Neu in v7.4" unten. Kurz: Meta-Descriptions auf jeder öffentlichen Seite, längere Titel, Canonical-URLs, Robots-Meta, Open Graph + Twitter Cards, Favicon, JSON-LD, echte robots.txt und Sitemap, SEO-Text auf der Startseite und eine neue Admin-Seite System → SEO.

**Update auf v7.4 (von v7.3.1):** Dateien drüberkopieren (eigene `includes/config.php` NICHT überschreiben), dann `install/?repair=1` aufrufen — oder nur `migrate-v7.3.1-to-v7.4.sql` importieren. Danach im Browser einmal hart neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt `?v=7.4`. Demo-Inhalte beim Update NICHT anhaken.

**Neu in v7.3.1: Hotfix für das fehlgeschlagene Live-Update v7.2 → v7.3**
— siehe Abschnitt „Neu in v7.3.1" unten. Kurz: Benachrichtigungs-Typen
repariert, halb aktualisierte Datenbanken werden vervollständigt, und
die Versionsanzeige lügt nach einer fehlgeschlagenen Migration nicht
mehr.
**Update auf v7.3.1 (von v7.3, auch aus dem halb aktualisierten
Live-Stand):** Am einfachsten über System → Update (Ein-Klick-Update)
nach dem GitHub-Release — der Update-Manager führt die gefixte
Migration `migrate-v7.3-to-v7.3.1.sql` aus. Alternativ: Dateien
drüberkopieren (eigene `includes/config.php` NICHT überschreiben),
dann `install/?repair=1` aufrufen, oder nur
`migrate-v7.3-to-v7.3.1.sql` importieren. Danach im Browser einmal
hart neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt `?v=7.3.1`.
**Wichtig — KEIN v7.2-Backup wiederherstellen:** Die Live-Seite steht
seit dem abgebrochenen v7.2 → v7.3-Update halb aktualisiert da
(Dateien v7.3, Datenbank-Migration nicht fertig). Das v7.2-Backup
NICHT wiederherstellen: Die Dateien sind schon v7.3, und eine
Wiederherstellung würde die Forum-Kategorien und Changelog-Einträge
verlieren, die am 2026-12-10 nach dem v7.2-Backup live angelegt wurden.
Einfach auf v7.3.1 aktualisieren — die Migration vervollständigt die
Datenbank (alle v7.3-Tabellen, die noch fehlen, werden angelegt, die
Benachrichtigungs-Typen repariert, `site_version` auf 7.3.1 gesetzt).
**Update von v7.2 auf v7.3:** Dateien drüberkopieren (eigene
`includes/config.php` NICHT überschreiben), dann `install/?repair=1`
aufrufen — der Installer legt die neuen Tabellen an (`integrations`,
`apks`, `apk_versions`, `apk_downloads`, `forum_attachments`,
`permission_meta`, `advent_opens`, `daily_questions`, `daily_answers`,
`support_tickets`, `ticket_replies`, `member_quizzes`,
`member_quiz_questions`, `member_notify_prefs`, `content_revisions`,
`error_log`) und setzt `site_version` = `7.3` (alte Daten bleiben, kein
manueller Import nötig). Alternativ nur `migrate-v7.2-to-v7.3.sql`
importieren (in diesem Paket bereits gefixt — siehe „Neu in v7.3.1").
Danach im Browser einmal hart neu laden (Strg+F5) — alle
CSS/JS-Links tragen jetzt `?v=7.3`. Das Update geht nach dem
GitHub-Release auch über System → Update (Ein-Klick-Update).
**Neu in v7.3: Plugin Manager + Diagnose-Ausbau + Shop, APK, Forum,
Berechtigungs-Manager, 20 Plugins + Bugfixes** — siehe Abschnitt
„Neu in v7.3" unten. Alle URLs, Menüs und Berechtigungen bleiben wie in
v7.2. Der Updater (`includes/update.php`) hat seit v7.3.1 den
Versions-Fix (siehe „Neu in v7.3.1"), inkl. codeload-Fallback über
`codeload.github.com`, falls der Download von
`release-assets.githubusercontent.com` fehlschlägt.
**v7.3.1 ist ein normales Release (kein Pre-Release):** Das GitHub-Release
v7.3.1 bitte als **„Latest"** veröffentlichen, NICHT als „Pre-release".
Der Update-Manager findet es dann als normales Update.
**Hinweis:** Die Regeln (Version 1, aus v7.0) muss jedes Mitglied
einmalig beim nächsten Login bestätigen (`regeln.php`). Wenn der Admin
später Text oder Version der Regeln ändert (Admin → Einstellungen),
müssen alle Mitglieder sie erneut bestätigen.

## Neu in v7.8

- **Wall-Redesign nach dem Modell** (test.srv-src.de, nur Design-Vorbild, Code frisch): Stories-Reihe unter dem Kopfbereich (runde Avatare mit Indigo/Cyan-Ring + Name, zuerst „+ Deine Story" als gestrichelter Kreis, Formular klappt auf), großer zweifarbiger Titel „Community **Wall**" mit Untertitel, Composer-Karte (Avatar, Name + @Name · Level, Formatierungs-Leiste B/I/Link/Spoiler/Emoji, großes Textfeld „Was gibt's Neues, <Name>? Nutze @mentions und #hashtags …", YouTube-/Video-Link, Bild-Upload und Bild-URL, „Anonym posten", Pillen-„Posten"-Knopf im Verlauf, Entwurf-Knopf).
- **Sidebar-Widgets** (Desktop rechts, Handy gestapelt zwischen Composer und Beiträgen): „🎯 Tägliche Quests" mit XP, 0/1-Stand und Fortschrittsbalken, „🏆 Top 5 Mitglieder" mit Platz, Avatar, Name und XP (Punkte der letzten 7 Tage), „🔥 Trends" mit den häufigsten Hashtags der letzten 30 Tage inkl. Beitrags-Zähler (echte Zählung aus sichtbaren Beiträgen, keine erfundenen Werte).
- **Beitrags-Karten:** weiß, großer Radius, Avatar mit grünem Online-Punkt (Aktivität < 15 Min., unsichtbare Mitglieder ohne Punkt), Name + gelbes „📌 Angepinnt"-Badge, „@name · Datum, Uhrzeit", ⋯-Menü (Öffnen, Melden, Anpinnen/Loslösen für Mods/Admins, Löschen), Level-Pille „⭐ Lvl X · Y XP", Hashtag-Chips, sechs runde Reaktions-Buttons ❤️ 😂 😮 😢 😡 👍 mit Zähler, rechts Repost/Teilen/Merken, Kommentarfeld „Kommentar schreiben …" + „Kommentar"-Knopf direkt unter jedem Beitrag.
- **Anpinnen:** Neue Spalte `wall_posts.is_pinned`; Moderatoren und Admins pinnen über das ⋯-Menü an, angepinnte Beiträge stehen oben. Ohne gelaufene Migration läuft die Wall wie bisher (kein SQL-Fehler, Anpinnen meldet dann den Repair-Hinweis).
- **Alles Bisherige bleibt:** Posten (Text/Bild-Upload/Bild-URL/Video/anonym/Entwurf), Reaktionen, Repost, Merken + gemerkte Beiträge, Teilen, Kommentare + Kommentar-Likes, Löschen, Melden, Stories, Quests, Top 5, Hashtag- und Profil-Filter, Einzelansicht, Paginierung, Berechtigungen, Wortfilter, Flood-Schutz. Die Wall bleibt nur für eingeloggte Mitglieder sichtbar (Gäste werden zum Login geschickt).
- **Technik:** Neues, nur auf der Wall geladenes `assets/css/wall.css` (auf `.wall-section` beschränkt, nutzt Theme-Variablen — andere Themes bleiben lesbar), Cache-Busting über `?v=7.8`. Migrationen `migrate-v7.7-to-v7.8.sql` und `migrate-v7.6-to-v7.8.sql` (Direkt-Update von der Live-v7.6, enthält die v7.7-Captcha-Einstellungen mit Standard Mathe-Aufgabe), beide idempotent, keine neuen Tabellen (weiter 110), keine ENUM-Änderungen, Version wird zuletzt gesetzt. Diagnose: neue Gruppe „v7.8".

## Neu in v7.7

### Captcha-Anbieter bei der Registrierung (13.12.2026)

- **Auswahl unter System → Einstellungen → „Captcha bei der Registrierung":** Kein Captcha (nicht empfohlen), Mathe-Aufgabe (Standard wie bisher, kein externer Dienst), Google reCAPTCHA v2 („Ich bin kein Roboter"), hCaptcha oder Cloudflare Turnstile. Gilt nur für die Registrierung (`registrieren.php`); Kontakt- und Einspruch-Formular behalten die Mathe-Aufgabe.
- **Schlüssel einrichten (je Anbieter Site-Key + Secret-Key, Domain eintragen, z. B. `forum.rusher2510.de`):**
  - **reCAPTCHA:** https://www.google.com/recaptcha/admin → neue Website, Typ „reCAPTCHA v2" → „Ich bin kein Roboter" → Domain eintragen → Site-Key + Secret-Key kopieren.
  - **hCaptcha:** https://www.hcaptcha.com → Konto → „New Site" → Domain eintragen → Site-Key; Secret-Key steht im Konto unter „Settings".
  - **Turnstile:** Cloudflare-Dashboard → „Turnstile" → „Add widget" → Domain eintragen → Site-Key + Secret-Key kopieren.
  - Danach im Admin Anbieter wählen, beide Schlüssel eintragen, speichern und eine Test-Registrierung machen.
- **Speicherung:** Schlüssel je Anbieter getrennt (`captcha_<anbieter>_site_key` / `_secret_key` in der settings-Tabelle) — ein Anbieterwechsel löscht die anderen Schlüssel nicht. Secret-Keys werden im Admin nie im Klartext wieder ausgegeben (nur „gespeichert"-Anzeige), leer lassen = unverändert, Lösch-Checkbox entfernt sie.
- **Fail-safe:** Externer Anbieter gewählt, aber Schlüssel fehlen → Registrierung nutzt automatisch die Mathe-Aufgabe, Warnung in Einstellungen + Diagnose (nie ohne Captcha, nie komplett gesperrt). Prüfung serverseitig über den offiziellen Siteverify-Endpunkt des Anbieters (Secret + Token + Besucher-IP, 5 s Timeout). Ist der Endpunkt nicht erreichbar, wird die Registrierung abgelehnt (fail closed, Meldung mit Bitte um erneuten Versuch, Eintrag im Server-Log) — im Notfall im Admin auf „Mathe-Aufgabe" zurückschalten. Formularwerte bleiben bei Fehlern erhalten (Passwort ausgenommen).
- **CSP:** Die Content-Security-Policy erlaubt Skript-/Frame-/Connect-Quellen des Anbieters nur, solange ein externer Anbieter aktiv ist (reCAPTCHA: google.com/gstatic.com, hCaptcha: *.hcaptcha.com, Turnstile: challenges.cloudflare.com); bei Mathe/Keins bleibt sie exakt wie bisher.
- **Datenschutz-Hinweis:** Bei externen Anbietern lädt der Browser des Besuchers ein Skript von Google, hCaptcha bzw. Cloudflare und übermittelt u. a. die IP-Adresse an den Anbieter. Das gehört in die Datenschutzerklärung (wird nicht automatisch geändert).
- **Diagnose:** Neue Gruppe „v7.7" (Dateien, Funktionen, Einstellungen, Anbieter-Status mit Warnung bei fehlenden Schlüsseln, CSP-Status). Weiter 110 Tabellen, keine ENUM-Änderungen, Migration `migrate-v7.6-to-v7.7.sql` idempotent (nur Einstellungen, Standard `captcha_provider = 'math'`), setzt `site_version` 7.7 als letzte Anweisung.

## Neu in v7.6

### E-Mail-Bestätigung, QR-Code für 2FA, Willkommens-Ablauf (13.12.2026)

- **E-Mail-Bestätigung bei der Registrierung (Standard AN):** Neue Konten werden unbestätigt angelegt und bekommen eine Bestätigungsmail mit Link auf `email-bestaetigen.php` (Token nur als SHA-256-Hash in der neuen Tabelle `email_confirmations`, 48 Stunden gültig, einmalig). Erst nach dem Klick ist der Login möglich; vorher zeigt der Login (nach richtiger Passwortprüfung) eine klare Meldung mit Link zu „Bestätigungsmail erneut senden" (generische Antwort, max. 3 Mails/Stunde je Konto, max. 10/Stunde je IP). Punkte (+10 Registrierung, +25 für den Werber) gibt es erst nach dem Bestätigen. Schalter + Absender-E-Mail unter System → Einstellungen; Schalter AUS = wie bisher sofortiger Login (auch für schon angelegte unbestätigte Konten — Notausgang, falls der Mailversand nicht geht). **Bestandsschutz:** Alle vorhandenen Mitglieder sind automatisch bestätigt (Spalten-Standard `CURRENT_TIMESTAMP` + einmaliges Grandfather-Update mit Flag, damit ein späterer Repair keine echt unbestätigten Konten bestätigt), Admins (`users`) sind nicht betroffen. Admin → Mitglieder zeigt den Bestätigungs-Status mit „Manuell bestätigen"-Button (Audit-Log). Ändert ein Mitglied seine E-Mail im Profil, muss die neue Adresse erneut bestätigt werden. Versand: SMTP-Einstellungen des Plugins „E-Mail-Benachrichtigungen", falls aktiv und eingerichtet, sonst PHP `mail()`. Schlägt der Versand fehl, bleibt das Konto angelegt (Hinweis auf erneut senden/Admin, Fehler im Server-Log). Die Seite ist `noindex` + robots-Disallow wie der Login.
- **QR-Code für 2FA:** Admin (System → Sicherheit) und Mitglieder (`zwei-faktor.php`) sehen bei der Einrichtung einen QR-Code als Inline-SVG (`includes/qr.php`, eigene Implementierung, kein externer Dienst, keine externe Lib) über Secret und otpauth-URL, die als Fallback stehen bleiben. Fehlt `qr.php`, geht die Einrichtung wie bisher ohne QR-Code.
- **Willkommens-Ablauf für neue Mitglieder (Standard AN):** Checklisten-Karte auf Startseite, „Mein Profil" und Wall — nur eingeloggt und nur in den ersten 30 Tagen. Schritte, bei jedem Laden frisch aus der DB erkannt: Profil ausfüllen (Avatar UND Bio), erster Wall-Beitrag, Freund hinzufügen (gesendete Anfrage reicht, Annahme nicht nötig), Squad beitreten/erstellen, im Forum vorstellen (Thema oder Antwort). Fortschrittsbalken, jeder Schritt verlinkt auf die richtige Seite. Abschluss: einmalig +50 Punkte (unter System → Einstellungen änderbar, auch 0) + Benachrichtigung (bestehender Typ `badge`, kein neues ENUM). „Ausblenden" beendet den Ablauf dauerhaft ohne Belohnung; nach Abschluss/Ausblenden erscheint die Karte nie wieder. Ersetzt die alte v7.0-Onboarding-Liste auf der Wall (deren Freund-Schritt wegen falscher Spaltennamen nie als erledigt galt — gefixt). Hinweis: Das Plugin „Willkommens-Paket" zeigt auf der Wall eine eigene Fortschritts-Karte — wer den neuen Ablauf nutzt, kann das Plugin im Plugin Manager deaktivieren, damit nichts doppelt erscheint.
- **Diagnose:** Neue Gruppe „v7.6" (Dateien, Funktionen inkl. `qr_svg()`, Einstellungen, unbestätigte Konten zählen) plus neue Tabelle/Spalten in den Tabellen-/Spalten-Checks. Jetzt 110 Tabellen, keine ENUM-Verkleinerungen (alle Zwischen-`MODIFY`s in `database.sql` stehen auf der finalen Obermenge — sonst brach der Repair-Modus mit vorhandenen Zeilen späterer Typen wie `badge`-Benachrichtigungen mit Warning 1265 ab), Migration `migrate-v7.5-to-v7.6.sql` ist idempotent und setzt `site_version` 7.6 als letzte Anweisung (erst nach erfolgreicher Migration).

## Neu in v7.5

### Plugin-Updates über GitHub + Ankündigungs-Banner & Laufschrift (11.12.2026)

- **Eigenes Plugin-Repository:** Alle Plugins liegen ab jetzt zusätzlich im öffentlichen GitHub-Repository `xxspobbixx/rusher-website-plugins` — nur die Plugins (`plugins/<slug>/` mit `plugin.json` + `plugin.php`), dazu `plugins.json` als Manifest (Name, Version, Beschreibung, Pfad je Plugin) und eine README. Kein Seiten-Code, keine Konfiguration, keine Zugangsdaten.
- **Plugin Manager prüft das Repository:** Admin → Plugin Manager hat eine neue Karte „Plugin-Updates (GitHub-Repository)" mit Button „Nach Plugin-Updates suchen" und automatischer Prüfung höchstens 1× pro Stunde (Cache wie beim Seiten-Update-Manager). Das Manifest wird über die GitHub-API gelesen (`api.github.com/repos/xxspobbixx/rusher-website-plugins/contents/plugins.json`), der Download läuft als Repo-ZIP über `codeload.github.com` — die beiden Hosts, die der Live-Server nachweislich erreicht (`release-assets.githubusercontent.com` wird bewusst nicht benutzt, dort gab es Timeouts). Öffentliches Repository, **kein GitHub-Token**, keine Token-Einstellung.
- **Jedes Plugin einzeln per Klick aktualisieren** — wie beim Update-Manager der Seite, nur pro Plugin: Badge „Update auf vX verfügbar" in der Update-Karte und in der Plugin-Liste, ein Klick startet die 6 Schritte mit Fortschrittsbalken: 1 Backup des aktuellen Plugin-Ordners (`storage/backups/plugin-<slug>-v<alt>-<Zeitstempel>/`), 2 Download, 3 Entpacken (nur dieses Plugin), 4 `plugin.json` prüfen (Slug + Version müssen stimmen), 5 Dateien atomar ersetzen, 6 Version verifizieren + aufräumen. Einstellungen (`plugin_<slug>_*`) und Aktiv-Status bleiben erhalten; schlägt ein Schritt fehl, bleibt die alte Version unverändert und es gibt eine klare deutsche Fehlermeldung. Ohne JavaScript läuft alles in einem Durchlauf mit Schritt-Liste. Jeder Lauf steht im Audit-Log (`plugin_aktualisiert` / `plugin_installiert` / `plugin_update_fehlgeschlagen` / `plugin_update_pruefung`).
- **„Alle Plugins aktualisieren"** erscheint als Zusatz-Button, wenn mehr als ein Update verfügbar ist — die Einzel-Buttons pro Plugin bleiben der Hauptweg.
- **Nicht installierte Plugins aus dem Repository** werden in der Update-Karte aufgelistet und können per Klick installiert werden (gleicher Ablauf, danach unten aktivieren).
- **Repository einstellbar:** In der Update-Karte kann das Repository (`owner/name`) geändert werden (Standard `xxspobbixx/rusher-website-plugins`, Setting `plugin_update_repo`). Kein Token-Feld.
- **Neues Plugin „Ankündigungs-Banner & Laufschrift"** (`ankuendigung-laufschrift`, deaktiviert mitgeliefert, Einstellungen im Plugin Manager): Ankündigungs-Banner unter dem Header plus Laufschrift (Ticker) oben auf jeder Seite — wie bei Primetime Network. Hinweis: Die Seite hat Banner/Laufschrift auch im Core — bei Nutzung des Plugins die Core-Versionen ausschalten, damit nichts doppelt erscheint.
- **Diagnose:** Neue Gruppe „Plugin-Updates" (Repository-Einstellung, Modul vorhanden, Manifest-Status — offline nur Warnung, kein harter Fehler). Weiter 109 Tabellen, keine ENUM-Änderungen, Migration `migrate-v7.4.2-to-v7.5.sql` ist idempotent (nur Einstellungen + `site_version` 7.5 + Changelog).
- **Wichtig für den ersten Einsatz:** Das Repository `xxspobbixx/rusher-website-plugins` muss auf GitHub angelegt, öffentlich und mit den Plugins + `plugins.json` befüllt sein (main-Branch), sonst meldet die Prüfung einen klaren 404-Fehler. Der echte Abruf kann erst danach live getestet werden.

## Neu in v7.4.2

### Footer neu, Kontakt & Einspruch, Datenschutz komplett (10.12.2026)

- **Footer neu gruppiert — wie bei Primetime (https://test.srv-src.de/):** Die Gruppen heißen jetzt „Seiten" (Start, Über mich, Projekte, Artikel, News, Streams, Quiz, Events, FAQ), „Rechtliches" (Impressum, Datenschutz, Kontakt, FAQ & Hilfe, Newsletter, Quiz, Regeln, Einspruch gegen Sperre, Admin nur für Panel-Admins) und „Folgen" (GitHub, Twitch, YouTube, Discord — alle mit den echten URLs aus den Einstellungen, `target="_blank" rel="noopener"`). „Community" und „Mein Bereich" bleiben nur für eingeloggte Mitglieder (serverseitig), „Service" bleibt mit Suche + Login/Registrieren für Gäste. Alle Footer-Links für Gäste führen auf echte, öffentliche Seiten — kein toter Link.
- **„Feedback & Ideen" bleibt in „Community":** `feedback.php` braucht Member-Login — Gäste bekommen bewusst keinen Link darauf (sonst ein toter Link). Eingeloggte Mitglieder finden Feedback wie bisher unter „Community".
- **„Frage des Tages" bewusst NICHT verlinkt:** `frage.php` existiert, braucht aber Member-Login UND das Plugin `frage-des-tages` ist standardmäßig inaktiv — ein Footer-Link würde Gäste auf eine Login-Wand bzw. Mitglieder auf eine inaktive Seite führen. Erst verlinken, wenn das Plugin aktiviert ist.
- **Echte Social-URLs als neue Defaults:** GitHub https://github.com/xxspobbixx, Twitch https://twitch.tv/rusher2510_, YouTube https://m.youtube.com/channel/UCbnfWCsOZWsyabSiM5sQOsw, Discord https://discord.gg/fq32Umpqvn — aus dem öffentlichen Footer von Florians eigener anderer Seite (test.srv-src.de). Damit sind die offenen Punkte „echter Discord-Invite" und „echter YouTube-Kanal" aus dem Live-Audit erledigt. Die Migration ändert die URLs nur, wenn sie noch auf den alten generischen Standards stehen — was Florian schon selbst eingetragen hat, bleibt. Auch die Links-Seeds in `database.sql` (frische Installationen) nutzen die neuen URLs; Live-Links werden von der Migration NICHT angefasst.
- **Neue öffentliche Seite Kontakt (`kontakt.php`):** Name, E-Mail (Pflicht, validiert), Betreff (optional), Nachricht (max. 2000 Zeichen), Mathe-Captcha, Flood-Schutz (1 je 10 s je IP), Link-Sicherheit. Kein Mail-Versand — die Anfrage landet in der neuen Tabelle `contact_messages` (Status neu/gelesen/beantwortet) und wird im Admin unter Inhalte → Kontaktanfragen bearbeitet (Filter, Status setzen, Löschen, Sidebar-Badge für neue Anfragen). Steht in der Sitemap.
- **Neue öffentliche Seite Einspruch gegen Sperre (`einspruch.php`):** Benutzername, E-Mail, Begründung, Mathe-Captcha, Flood-Schutz. Auch für ausgeloggte (gesperrte) Mitglieder nutzbar. Landet in der neuen Tabelle `ban_appeals` (Status offen/in Prüfung/angenommen/abgelehnt), Admin unter Community → Einsprüche (Filter, Status setzen, Löschen, Sidebar-Badge für offene Einsprüche, Link zur Mitglieder-Suche, wenn der Benutzername existiert). **Kein automatisches Entsperren:** Bei „angenommen" muss der Admin das Mitglied unter Mitglieder selbst entsperren.
- **Datenschutz komplett (27 Abschnitte, Stand 10. Dezember 2026):** Die Platzhalter-Erklärung aus v7.4.1 ist ersetzt durch die vollständige, angepasste Erklärung von test.srv-src.de (alle 27 Abschnitte, rusher2510, https://forum.rusher2510.de). Anpassungen an das, was diese Seite wirklich kann: **kein Social Login** (§ 13: wird derzeit nicht angeboten), **keine Push-Benachrichtigungen** (§ 17), **kein Google reCAPTCHA** (§ 18: stattdessen Mathe-Captcha), **keine Passkey-Anmeldung und keine E-Mail-Verifizierung** (§ 6 entfernt; 2FA, Login-Sperre und Login-Historie bleiben), **Ticketsystem nur sofern das Tickets-Plugin aktiviert ist** (§ 11), Discord/Telegram nur sofern aktiviert (§ 16), Kontaktformular zusätzlich zur E-Mail in § 20. Der E-Mail-Platzhalter `[Datenschutz-Kontakt / E-Mail-Adresse]` wird zur Anzeige automatisch durch die Impressum-E-Mail ersetzt, sobald sie unter System → Einstellungen eingetragen ist.
- **Impressum-Rechtstexte übernommen:** Der freie Impressum-Text enthält jetzt standardmäßig die Rechtstexte aus dem Impressum von test.srv-src.de (Haftungsausschluss, Links auf fremde Webseiten, Urheberrechte und Markenrechte, Hinweise auf Rechtsverstöße, plus den Hinweis „Erstellt mit kostenlosem Datenschutz-Generator.de von Dr. Thomas Schwenke"), angepasst auf rusher2510 / https://forum.rusher2510.de.
- **Was NICHT kopiert wurde — bitte prüfen/ausfüllen:** Die Impressum-Vorlage zeigt in manchen Versionen ein „Max Mustermann, Musterstraße 12, 12345 Musterstadt"-Beispiel — das wurde **bewusst NICHT übernommen**. Name, Adresse und E-Mail im Impressum bleiben klare Platzhalter (`[Name hier eintragen]` usw.); das Dashboard warnt, solange sie stehen. **Die c/o-Adresse in der Datenschutzerklärung (c/o IP-Management #9149, Ludwig-Erhard-Straße 18, 20459 Hamburg) stammt aus der Vorlage von test.srv-src.de und ist von Florian noch zu prüfen/bestätigen** — sie wird hier NICHT als verifiziert dargestellt. Außerdem noch offen: echte Discord-/YouTube-Links sind jetzt Standard (s. oben), Admin-2FA weiterhin nicht aktiviert (Dashboard warnt).
- **Sitemap + Diagnose:** `kontakt.php` und `einspruch.php` stehen in der Sitemap (`includes/seo.php`, statische `sitemap.xml` neu erzeugt) und brauchen keine robots-Änderung (öffentliche Seiten, Allow). Neue Diagnose-Gruppe „Rechtliches" (4 Checks: Footer-Links Impressum/Datenschutz, beide neuen Seiten vorhanden). Neue Tabellen: 109 statt 107.
- **Update-Hinweis:** Die Migration überschreibt Florians eigene Texte/URLs nie (nur Platzhalter/Standardwerte werden ersetzt). In `database.sql` steht der Impressum-/Datenschutz-Seed jetzt als `INSERT IGNORE`, damit auch ein Repair (`install/?repair=1`) Florians eigenen Text nicht zurücksetzt.

## Neu in v7.4.1

### Hotfix nach dem Live-Audit vom 10.12.2026 (16:52–16:57 Uhr, Seite schon auf v7.4)

- **Sitemap — statische Datei statt Rewrite (nginx-Fix):** Der Live-Server läuft mit nginx — `.htaccess`-Rewrites greifen dort nicht. Deshalb lieferte `/sitemap.xml` die Startseiten-HTML statt XML, obwohl `robots.txt` darauf verweist. Neu: `includes/seo.php` hat `seoSitemapXml()` und `seoWriteStaticSitemap()`; im Paket-Root liegt eine echte `sitemap.xml` (nur öffentliche URLs, keine Mitglieder-URLs). Sie wird automatisch neu erzeugt beim Speichern von Artikeln, News, Events und Forum-Kategorien, bei Neuinstallation/Repair im Installer (Schritt 5) und per Button „Sitemap neu erzeugen" unter System → SEO (mit Status-Anzeige: vorhanden/Größe/Stand). `sitemap.php` bleibt der dynamische Fallback für Apache mit Rewrite. **nginx-Snippet** (falls die statische Datei einmal veraltet sein sollte — normalerweise nicht nötig, weil sie bei jedem Speichern neu geschrieben wird):
  ```
  location = /sitemap.xml { try_files $uri /sitemap.php; }
  ```
  Achtung: Auf nginx gelten auch die anderen `.htaccess`-Regeln nicht (HTTPS-Weiterleitung, Upload-Schutz in `uploads/`). Wer nginx nutzt, sollte diese Regeln in der nginx-Konfiguration nachbauen — das ist Server-Konfiguration, kein Teil dieses Pakets.
- **Diagnose-SEO-Gruppe — Anzeige verdreht:** Die Diagnose zeigte 223/223 OK, aber alle 14 SEO-Zeilen trugen im Text „fehlt" (z. B. „fehlt — v7.4-Dateien vollständig hochladen") — obwohl die Checks bestanden waren. Ursache: Das Detail wurde bei den SEO-Checks immer übergeben, egal ob bestanden oder nicht; die Darstellung zeigt jedes nicht-leere Detail an. Jetzt wird das Detail nur bei fehlgeschlagenen Checks übergeben (Datei- und Live-Checks). Neu dazu: ein Check für die statische `sitemap.xml` (gültiges XML).
- **Impressum & Datenschutz — neue öffentliche Seiten:** `impressum.php` und `datenschutz.php`, für Gäste sichtbar, Footer-Links unter „Service" (für Gäste UND Mitglieder). Inhalt unter System → Einstellungen (Name, Adresse, E-Mail, freier Text) — **Platzhalter bitte ausfüllen** (`[Name hier eintragen]` usw., keine Daten erfunden). Solange Platzhalter stehen, zeigt das Admin-Dashboard eine Warnung. Beide Seiten stehen in der Sitemap und in der `robots.txt`-Allow-Liste (sie sind öffentliche Seiten).
- **Feedback-Status — echte Ursache gefunden:** Der Filter zählte korrekt „In Arbeit: 1", aber beide Karten zeigten „Offen". Ursache: `getFeedbackPosts()` in `includes/community.php` selektierte `f.*` und danach `m.status` — in PDO überschreibt der spätere gleiche Array-Schlüssel `status` den Feedback-Status mit dem Mitglieder-Status (`active` → Label „Offen"). Jetzt: `f.status AS feedback_status`, `m.status AS member_status`; `feedback.php` nutzt `feedback_status`. Die v7.3-Annahme (Zähler ohne Mitglieder-Filter) war falsch — Zähler und Liste hatten denselben Filter, nur die Anzeige war kaputt. Gleicher Fehler an anderen Stellen geprüft: Gästebuch, Shoutbox, Wall, Wall-Kommentare, APK — dort gibt es keine `status`-Kollision.
- **Punkte-Sprung 31 → 56 — Ursache gefunden und behoben:** Im Audit zeigte das Profil erst 31 Punkte, Punkte-Liste/Mitgliederliste/Badges/Glücksrad dagegen 56; nach erneutem Login zeigte auch das Profil 56 (+25 ohne Kauf oder Beitrag). Die +25 waren **legitim, aber verspätet**: Das Badge „Diskutant" (erster Forum-Beitrag, +25) war mit dem Willkommens-Thema schon verdient, wurde aber erst vergeben, als der Audit-Browser `badges.php` aufrief. Grund: `v70CheckBadges()` lief nur bei Login (Tagesbonus), auf `badges.php`, bei Wall-Beiträgen, Glücksrad und Spielen — **nicht** beim Forum-Beitrag. Der Login um 15:52 Uhr war außerdem eine Sitzungs-Wiederherstellung (schon eingeloggt), also lief auch kein Tages-Login mit Badge-Prüfung. Alle Anzeigen lesen frisch aus der DB — es gab keinen veralteten Cache und keinen doppelten Award (`ref_key` + `INSERT IGNORE` schützen). 31 Punkte = Registrierung 10 + Badge „Erste Schritte" 10 + Wall-Beitrag 5 + Shoutbox 1 + Tagesbonus 5; 31 + 25 (Diskutant) = 56. **Fix:** `v70CheckBadges()` läuft jetzt sofort nach jedem Forum-Thema und jeder Forum-Antwort, nach Freundschafts-Annahme (beide Seiten), Squad-Beitritt und Squad-Erstellung sowie nach jedem Shop-Kauf (auch Geschenke). Damit kann kein Badge mehr „hängen" und die Punkteanzeige springt nicht mehr.
- **„Gewoehnlich" → „Gewöhnlich":** Die Haustier-Seltenheit in `pets.php` zeigte „Gewoehnlich". Gefixt in `database.sql` (ENUM jetzt `Gewöhnlich/Selten/Episch/Legendär`) und in der Migration in drei Schritten nach der ENUM-Lehre aus v7.3 (Warning 1265): erst ENUM um die neuen Werte erweitern (Obermenge), dann die Daten umschreiben, dann ENUM auf die neuen Werte verengen — ein direktes UPDATE auf einen Wert, den das alte ENUM nicht kennt, schlägt selbst fehl.
- **Hero „5+ Mitglieder" bei genau 5 Mitgliedern:** Jetzt die genaue Zahl unter 10 Mitgliedern („5 Mitglieder"), erst ab 10 „N+ Mitglieder".
- **Doppelte Einträge entfernt:** Footer hatte „Squad" (`squad.php`, Admin-Team-Seite) und „Squads" (`squads.php`, Community-Squads) doppelt — jetzt nur noch „Squads". Auf Admin → Inhalte → Links stand der Einleitungstext doppelt (Untertitel + Absatz) — der Absatz ist weg. Die drei Projekt-Platzhalter in `database.sql` zeigten alle auf die generische `https://github.com/rusher2510` (doppelt zum GitHub-Link unter Links) — Neuinstallationen bekommen jetzt leere Projekt-URLs (kein „Ansehen"-Button, bis echte Links eingetragen sind).
- **Was Florian selbst tun muss (kein Teil dieses Hotfixes):** Impressum & Datenschutz unter System → Einstellungen ausfüllen; den doppelten GitHub-Link auf der Live-Seite unter Admin → Inhalte → Links selbst löschen (die Migration löscht keine Live-Daten); echte Projekt-Links unter Admin → Inhalte → Projekte eintragen; Admin-2FA aktivieren (Dashboard warnt weiterhin). **Update v7.4.2:** Die Discord-/YouTube-Links stehen seit v7.4.2 auf den echten URLs (Migration ändert sie nur, wenn sie noch generisch waren) — bitte einmal im Footer prüfen.

## Neu in v7.4

### SEO-Update nach dem Seobility-Check (On-page 73 % am 2026-12-10)

Der kostenlose Seobility-Check der Startseite ergab: Meta 87 %, Page quality 50 %, Page structure 100 %, Link structure 78 %, Server config 100 %, External factors 3 % (Backlinks und Social-Reichweite — die lassen sich nicht im Code beheben und werden hier auch nicht geschönt). Alles, was im Code behebbar war, ist in v7.4 drin:

- **Zentrales SEO-Modul `includes/seo.php` (Core, kein Plugin nötig):** Meta-Description auf jeder öffentlichen Seite (Startseite: „Rusher-Website – Gaming, Coding & Streaming Community: Mitglieder, Wall, Squads, Forum, Events und mehr. Jetzt Mitglied werden."; Artikel/Projekte/News/Events/Forum aus dem Inhalt, Login/Registrieren kurz und eigene), längere keyword-reiche Titel („<Seitentitel> | rusher2510 – Gaming, Coding & Streaming", Startseite: „rusher2510 – Gaming, Coding & Streaming Community"), Canonical-URLs ohne Tracking-Parameter und ohne `?seite=1` auf Seite 1, Robots-Meta (`index,follow` öffentlich; `noindex,follow` Login/Registrieren; `noindex,nofollow` Mitglieder-Seiten für Gäste), Open Graph + Twitter Cards (`summary_large_image`) auf allen öffentlichen Seiten, Favicon + Apple-Touch-Icon (`assets/img/favicon.svg`, SVG mit Verlauf und „</>"), JSON-LD (Organization + WebSite auf der Startseite, Article auf Artikel-Seiten, Event auf der Events-Seite).
- **robots.txt + Sitemap (Core, kein Plugin nötig):** echte `robots.txt` im Paket-Root (Allow all, Mitglieder- und Admin-Pfade gesperrt, `Sitemap: https://forum.rusher2510.de/sitemap.xml`) und `sitemap.php` — erreichbar als `/sitemap.xml` (Rewrite in `.htaccess`) — mit öffentlichen Seiten, Artikeln, News, Events und öffentlich lesbaren Forum-Kategorien (mit `lastmod` aus der DB). Mitglieder-URLs stehen NICHT in der Sitemap. **Hinweis v7.4.1:** Der Rewrite greift auf nginx nicht — seit v7.4.1 liegt eine echte statische `sitemap.xml` im Paket-Root (s. „Neu in v7.4.1").
- **Startseite:** neuer SEO-Text „Über die Community" (~430 Wörter, sichtbar für Gäste, unter den bestehenden Bereichen) über Gaming, Coding, Streaming, Forum, Wall, Squads und Events — echter Inhalt, kein Keyword-Stuffing. Fette Tags auf der Startseite reduziert (Gäste: 0 `<strong>`/`<b>`; vorher bis zu 16 durch Stories-, Fakten- und News-Titel). Genau ein H1 pro Seite, keine übersprungenen oder leeren Überschriften.
- **Admin: System → SEO (`admin/seo.php`):** Standard-Meta-Description, Titel-Suffix und Seiten-URL (kanonischer Host) bearbeiten, robots.txt direkt bearbeiten (mit Schreibbarkeits-Prüfung), Sitemap-Link. Änderungen stehen im Audit-Log.
- **Diagnose (`admin/diagnose.php`):** neue Gruppe „SEO" — Modul/Header/Favicon/OG-Bild/robots.txt/Sitemap/SEO-Text als Datei-Prüfungen plus Live-Prüfung der Startseite (Meta, Canonical, Favicon, genau ein H1, JSON-LD), wenn die Seite per HTTP erreichbar ist.
- **Login-Seiten-Hinweis (Seobility-Diskrepanz):** Seobility meldete die geprüfte Seite als Login-Seite („Rusher's Forum - Anmelden", Logo `/wp-content/themes/rusher/images/rusher-logo-black.png`). Das ist NICHT unsere Seite: Im Code gibt es kein WordPress, keinen `/wp-content`-Pfad und keine Weiterleitung von `/` auf `login.php` — die Startseite liefert Gästen und Crawlern direkt HTTP 200 mit Hero, Projekten und Artikeln. Einzig der Wartungsmodus leitet (auf `wartung.php`, nicht auf Login) und Mitglieder-Seiten leiten Gäste auf `login.php` — beides korrekt so. Vermutlich hat Seobility eine alte/zwischengespeicherte WordPress-Version der Domain oder eine andere URL geprüft. Zur Sicherheit: Die Login-Seite heißt jetzt „Anmelden | rusher2510 – Gaming, Coding & Streaming" (kein Hauptseiten-Titel mehr) und trägt `noindex,follow`, damit sie nie als Startseite gewertet wird.

## Neu in v7.3.1

### Hotfix: Fehlgeschlagenes Live-Update v7.2 → v7.3 repariert
- **Was passiert war (2026-12-10):** Das Update auf v7.3 brach in
Schritt 5 (Datenbank-Migration) ab. Ursache: Die v7.3-Migration hat
den Benachrichtigungs-Typ (`notifications.type`) neu definiert und
dabei sechs Typen gestrichen, die es seit v7.0 gibt — `poll`,
`competition`, `badge`, `wheel`, `streak`, `group_message`. Die
Live-Datenbank enthält solche Zeilen (Badge-, Streak- und
Glücksrad-Benachrichtigungen aus v7.0), also schlug das `ALTER TABLE`
mit `SQLSTATE[01000] Warning 1265 „Data truncated for column 'type'"`
fehl und die Migration brach ab. Die Dateien waren zu dem Zeitpunkt
schon v7.3, die Datenbank aber nicht fertig migriert — die Seite
zeigte v7.3 an, obwohl die Migration nie durchlief.
- **Benachrichtigungs-Typen repariert:** Die ENUM-Liste enthält jetzt
alle 22 Typen: alle 17 aus v7.2 + `event_reminder`, `event_waitlist`
(neu in v7.3) + `apk_approved`, `ticket_reply`, `quiz_approved`
(APK-/Ticket-/Quiz-Freigaben). Vor dem `ALTER` werden unbekannte
Typen per `UPDATE ... SET type = 'wall_like'` abgesichert, damit die
Änderung nie wieder an vorhandenen Daten scheitern kann. Vorhandene
Badge-/Streak-/Umfrage-Zeilen bleiben erhalten — sie werden nicht
gelöscht oder geleert. Gefixt an drei Stellen: in der neuen Migration
`migrate-v7.3-to-v7.3.1.sql`, in der korrigierten
`migrate-v7.2-to-v7.3.sql` (wer frisch von v7.2 aktualisiert, läuft
nicht mehr in denselben Fehler) und in `database.sql`
(Neuinstallationen). Die anderen ENUM-Änderungen der v7.3-Migration
(`shop_items`, `reports`, `event_registrations`) wurden geprüft: Sie
fügen nur Werte hinzu und streichen nichts — dort war nichts zu
reparieren.
- **Halb aktualisierte Datenbanken werden vervollständigt:** Die
Migration `migrate-v7.3-to-v7.3.1.sql` wiederholt alle idempotenten
Anweisungen aus dem v7.3-Teil nach dem fehlerhaften `ALTER`
(Berechtigung `apk_upload`, Tabelle `permission_meta` mit 58
Einträgen, Plugin-Tabellen `advent_opens`, `daily_questions`,
`daily_answers`, `support_tickets`, `ticket_replies`,
`member_quizzes`, `member_quiz_questions`, `member_notify_prefs`,
`content_revisions`, `error_log`) — alles `CREATE TABLE IF NOT
EXISTS` / `INSERT IGNORE`, also ungefährlich mehrfach ausführbar.
Danach steht `site_version` auf 7.3.1. Es wird nichts gelöscht.
- **Versionsanzeige lügt nicht mehr:** Der Updater hat die Version
bisher schon in Schritt 4 (Dateien kopieren) in `config.php` auf das
Ziel gesetzt — vor der Migration. Nach einem Abbruch in Schritt 5
zeigte die Seite die neue Version an, obwohl die Datenbank alt war.
Seit v7.3.1 wird `config.php` erst in Schritt 5 NACH erfolgreicher
Migration gepatcht, und Schritt 6 prüft danach: Datenbank
(`site_version`) UND `config.php` (`SITE_VERSION`) müssen die
Ziel-Version zeigen, sonst meldet das Update FEHLER statt Erfolg
(neue Funktionen `updateVerifyInstalledVersion()` /
`updateReadLiveConfigVersion()` in `includes/update.php`). Ein-Klick-
Ablauf, CSRF, Backup, Wartungsmodus und Audit-Log sind unverändert.
- **Regressionstest neu:** `tests/e2e-v7.3.1-hotfix.php` (CLI) legt
eine v7.2-Datenbank an, sät Benachrichtigungen der Typen `badge`,
`streak`, `poll`, `wheel`, `competition` und `group_message` und
prüft: Die alte v7.3-Migration schlägt mit Warning 1265 fehl, die
gefixte läuft durch und die Zeilen behalten ihre Typen; die
halb aktualisierte Datenbank wird durch v7.3.1 vollständig; die
Neuinstallation hat 107 Tabellen und `site_version` 7.3.1; der
Updater zeigt nach einer fehlgeschlagenen Migration weiterhin die
alte Version an. Aufruf: `php tests/e2e-v7.3.1-hotfix.php` (braucht
MariaDB/MySQL lokal, Benutzer `root` ohne Passwort).
- **Sonst nichts geändert:** Keine neuen Funktionen, keine
Design-Änderungen, gleiche Dateistruktur, 107 Tabellen, alle
Mitglieder-Inhalte weiter nur nach Login sichtbar.

## Neu in v7.3

### Plugin Manager (System → Plugin Manager)
- **Eine Oberfläche für alles** (`admin/plugins.php`): Kern-Funktionen (Feature-Schalter + Kern-Systeme) und hochgeladene Plugins — wie bei WordPress, Vorbild test.srv-src.de (dort heißen sie „Integrationen"), frischer Code, nichts von dort kopiert. Die alte Seite `admin/integrationen.php` ist nur noch eine Weiterleitung auf `admin/plugins.php`. Intern heißen die Technik-Dateien weiterhin `includes/integrationen.php` / Tabelle `integrations` — sichtbar ist überall „Plugin Manager" / „Plugins".
- **Kern-Plugins** (Tabelle `integrations`, 31 Einträge): alle Feature-Schalter aus v6.8 (Wartungsmodus, Ankündigungs-Leiste, Countdown, Online-Zähler, Wochen-Statistik, Wortfilter, Flood-Schutz, Auto-Mod, Empfehlungsprogramm, Besucher-Statistik, Konfetti, Custom CSS, Darkmode-Umschalter + Push als „In Vorbereitung") plus Kern-Systeme (Theme-Manager, Update-Manager, Sicherheit & 2FA, Forum, Events, Shop, Haustiere, Mini-Spiele, Badges, Chat, Wall, Squads, Umfragen, Wettbewerbe, Clips, Newsletter, Export & Backup). Ein Feature-Schalter schaltet hier wirklich den Schalter (gleiche `feature_*`-Einstellung); Kern-Systeme sind nicht abschaltbar („Kernfunktion").
- **ZIP-Upload (max. 5 MB), Hauptformat plugin.json**: Plugin-Paket (`plugin.json` mit `name`, `slug`, `version`, `description` + `plugin.php` als Einstieg, `plugins/<slug>/`, altes Plugin-System aus v6.8, funktioniert weiter). Alternativ wird auch ein Paket mit `integration.json` akzeptiert (mit `id`, `name`, `version`, `description`; optional `category`, `autoload`, `admin_nav`, `deploy`). Nach dem Upload werden Dateien installiert und das Plugin aktiviert (plugin.json-Format: nach dem Upload bitte unten aktivieren).
- **Deploy**: `deploy` kopiert Dateien aus dem Paket an ihre Ziele im Seiten-Root (Stammverzeichnis, `includes/`, `admin/`, `assets/`, `themes/`, `integrations/`, `plugins/`). Ohne `deploy` landen alle Dateien unter `integrations/<id>/`. `autoload`-Dateien werden bei jedem Seitenaufruf geladen, `admin_nav`-Einträge öffnen eigene Admin-Seiten (`admin/integration.php?integration=<id>`). `includes/config.php` kann nicht überschrieben werden, kein Pfad-Traversal (`../`), keine versteckten Dateien, SVG wird auf `<script>`/`javascript:` geprüft. **Warnung: Plugins führen PHP-Code aus — nur aus vertrauenswürdigen Quellen installieren.**
- **Suche + Filter** (Verbesserung gegenüber dem Vorbild): Suche nach Name/ID/Beschreibung, Status-Filter (Alle/Aktiv/Inaktiv/In Vorbereitung), Kategorie-Filter (Externe Dienste, Sicherheit, Moderation, Community, Inhalt & Design, System). Button „Alle aktivieren & deployen" oben über der Liste. Paket-Format mit JSON-Beispiel (Tickets) unten auf der Seite.
- **Löschen**: nur hochgeladene Plugins, nach Bestätigung. Eigener Ordner + DB-Zeile + Aktivierung werden entfernt; Dateien, die per `deploy` nach `includes/` oder `admin/` kopiert wurden, bleiben aus Sicherheitsgründen erhalten (Hinweis auf der Seite).
- **Beispiel-Plugin** (`plugins/beispiel-plugin/`, deaktiviert): `plugin.json` + `plugin.php` + `admin.php` mit Info-Seite.
- **Audit-Log**: `plugin_aktiviert`, `plugin_deaktiviert`, `plugin_alle_aktiviert`, `plugin_hochgeladen`, `plugin_geloescht`.

### Diagnose-Selbsttest ausgebaut (System → Diagnose)
- **Alle 107 Tabellen** (91 aus v7.2 + 16 neue aus v7.3: `integrations`, `apks`, `apk_versions`, `apk_downloads`, `forum_attachments`, `permission_meta`, `advent_opens`, `daily_questions`, `daily_answers`, `support_tickets`, `ticket_replies`, `member_quizzes`, `member_quiz_questions`, `member_notify_prefs`, `content_revisions`, `error_log`) als Tabellen-Checks, dazu neue Spalten-Checks nur für Spalten, die es wirklich gibt: `members.points`, `members.login_streak`, `members.streak_last_date`, `members.verified`, `members.shadow_banned`, `members.referred_by`, `members.totp_enabled`, `members.invisible_mode`, `members.last_activity`, `members.status`, `wall_posts.image_path`, `wall_posts.anonymous`, `wall_posts.status`, `shoutbox.channel`, `chat_group_messages.reply_to`, `chat_group_messages.image_path`, `member_badges.awarded_at`, `integrations.status`. (Hinweis: `members.streak` heißt in echt `login_streak`, `members.is_verified` heißt `verified`, `members.show_online` heißt `invisible_mode`, `wall_posts.hidden` gibt es nicht — Ausblenden läuft über `status='hidden'` —, `wall_posts.image` heißt `image_path`, `chat_messages.reported` gibt es nicht — Meldungen laufen über die `reports`-Tabelle, Typ `chat_nachricht`.)
- **Neue Query-Checks**: Wall-Posts mit hidden, Top-Punkte (Mitglied mit den meisten Punkten), Gesamt-Punkte, vergebene Badges (`member_badges`), Shadow-Ban-Liste, gemeldete Chat-Nachrichten.
- **Neue Funktions-Checks**: `memberCan`, `awardPoints`, `formatDateTime`, `integrationList`, `isIntegrationActive`, `getWhatsNew` — und dass `includes/integrationen.php` + `includes/plugins.php` laden.
- **Gruppe „Plugins"**: Tabelle PLUGIN / STATUS (DB) / AKTIV? / IM MENÜ? für forum, events, shop, pets, spiele, chat, wall.
- **System-Info am Ende**: PHP-Version, DB-Name, Site-URL, aktives Theme, installierte Version, Fehleranzeige-Status. Die alten System-Checks (PHP/DB-Version, beschreibbare Upload-Ordner, php-zip/php-curl) bleiben als Gruppe „System & Umgebung".
- **Darstellung wie beim Vorbild**: Ergebnis-Pille „X/Y OK", grüner Kasten bei Erfolg, roter Kasten mit klickbarem Link zu `install/?repair=1` bei Fehlern, zweispaltige Checkliste mit ✅/❌. Der Test läuft beim Laden automatisch, keine Reparatur-Schaltfläche (nur der Repair-Link).

### „Was ist neu" repariert (neuigkeiten.php)
- **Bug aus dem Live-Audit 2026-12-10**: Die Seite zeigte 0 überall, obwohl es neue Artikel, Mitglieder, Events, Changelog-Einträge und Forum-Themen gab. Ursache: `getWhatsNew()` zählte nur persönliche Inhalte (eigene Nachrichten, Wall-Beiträge von Freunden, eigene Squads, eigenes Feedback) — ein Mitglied ohne Freunde/Squads sah immer 0.
- **Fix**: Fünf neue Abschnitte mit echten Zählern seit dem letzten Login — neue Artikel, neue Mitglieder, neue Events, neue Changelog-Einträge, neue Forum-Themen. Auch der Startseiten-Block „Was ist neu" zählt sie jetzt mit. Beim ersten Login gilt die Registrierung als „seit" (vorher: `last_login` war noch leer → 0).
- **Footer-Link**: „Was ist neu" im Footer führt jetzt auf den echten Changelog (`neu.php`) statt auf die persönliche Übersicht (`neuigkeiten.php`). Die Übersicht verlinkt ebenfalls auf den Changelog.

### Weitere Bugfixes aus dem Live-Audit
- **Feedback-Zähler**: Der Filter zählte „In Arbeit: 1", aber keine Karte zeigte „In Arbeit". Ursache: Die Zählung lief ohne den Mitglieder-Filter der Liste — Feedback von gesperrten/inaktiven Mitgliedern wurde gezählt, aber nicht angezeigt. Die Zählung nutzt jetzt denselben Filter (`members.status = 'active'`) wie die Liste.
- **Doppelter GitHub-Link**: Der Seed-Eintrag „Bots & Automatisierung" → `github.com/rusher2510` (doppelt zu „GitHub") wurde aus `database.sql` für Neuinstallationen entfernt. Auf der Live-Seite wird nichts gelöscht — der doppelte Eintrag bleibt dort stehen, bis Florian ihn im Admin (Inhalte → Links) selbst löscht.
- **Golem-RSS-Feed**: Die Seed-URL (`https://rss.golem.de/rss.php?feed=ATOM1.0`) konnte vom Builder aus nicht geprüft werden (Proxy blockt den Abruf); die URL entspricht Golems dokumentiertem ATOM-Feed und wurde nicht geändert. Falls der Feed auf dem Live-Server weiterhin „nicht erreichbar" meldet, liegt es am Abruf vom Server (z. B. `allow_url_fopen`/Firewall), nicht an der URL — Admin kann den Feed unter Inhalte → Feeds ändern oder deaktivieren.
- **Social-Links**: Discord-Einladung und YouTube-Kanal sind im Admin unter System → Einstellungen bereits als Textfelder editierbar (`discord_url`, `youtube_url`) — es fehlte nichts. **Die echten URLs stehen noch aus: Florian muss seine Discord-Einladung und seinen YouTube-Kanal-Link schicken, damit sie eingetragen werden können. Es wurden keine URLs geraten.**

### Punkte-Shop ausgebaut (shop.php, admin/shop.php)
- **39 Artikel statt 19**: neue günstige Artikel, damit der Shop erreichbar wird — Namensfarbe Türkis/Orange je 25 Punkte, Titel „Frisch dabei" 50 Punkte, Profilrahmen Einfach 75 Punkte, Emoji-Pack Starter 50 Punkte (12 extra Emojis im Emoji-Picker). Streak-Freezer (150) bleibt.
- **Neue Kategorien**: Profilhintergründe (200–800, Lavendel/Sonnenuntergang/Ozean/Wald/Mitternacht), animierte Namensfarben (Feuer 500, Ozean 800, Gold 1500), Chat-Effekte (Blau/Lila/Gold je 300 — färben den Absendernamen in Chats), Punkte-Booster (400, doppelte Punkte für 24h), eigener Titel (1000, frei wählbar in „Profil bearbeiten" nach Kauf), exklusive Badges (Shop-VIP 500, Shop-Legende 2000 — nur über den Shop, keine Auto-Vergabe).
- **Neue Punkte-Awards**: Tagesbonus fürs Spielen eines Mini-Spiels +5 (max. 1×/Tag, `spiel_tagesbonus`) und erste Forum-Antwort +10 (einmalig pro Mitglied, `forum_antwort_erste`, ref_key-Schutz). Wall-Beitrag +5 und Tageslogin +5 bleiben wie bisher.
- **Shop-Seite im Primetime-Design**: Kategorien als Filter-Tabs mit Preisspannen, Artikel als Karten mit Preis und Besitz-Status („Gekauft"/„Aktiv"), Kauf-Button deaktiviert bei zu wenigen Punkten, Booster-Restzeit im Inventar. Admin-Seite: Artikel anlegen/bearbeiten/löschen wie bisher, plus alle neuen Kategorien im Typ-Menü.

### APK-Downloads neu (apk.php, admin/apk.php)
- **Frontend** (`apk.php`, nur Mitglieder): Liste freigegebener APKs als Karten mit Icon/Bild, Name, Version, Beschreibung, Größe, Download-Zähler, Hochlader, Datum, Download-Button. Detailseite `apk-detail.php?id=…` mit voller Beschreibung, Bild und Versionsverlauf (ältere Versionen mit Download) sowie Melden-Button.
- **Upload** (`apk-hochladen.php`, Berechtigung `apk_upload`): Name, Version (z. B. 1.2.0), Beschreibung (max. 2000 Zeichen), APK-Datei (nur `.apk`, max. 100 MB, Prüfung: ZIP-Struktur mit `AndroidManifest.xml`, MIME `application/vnd.android.package-archive` oder `application/zip`), Bild/Icon (JPG/PNG/WebP, max. 2 MB, wie Wall-Bilder geprüft). Speicherung unter `uploads/apk/` mit Zufallsname, `.htaccess` ohne Script-Ausführung. **Upload landet nicht sofort live, sondern in der Moderations-Queue** (Typ `apk`, `admin/moderation.php`) — erst nach Freigabe sichtbar. Hinweis auf der Seite: nur eigene APKs bzw. APKs mit Vertriebsrecht hochladen.
- **Admin** (`admin/apk.php`): Liste aller APKs (freigegeben/wartend/abgelehnt), freigeben/ablehnen/löschen (löscht auch die Datei), Statistiken (Downloads gesamt). Download-Zähler pro APK (Tabelle `apk_downloads`, eigene Downloads des Hochladers werden nicht gezählt). Audit-Log: `apk_freigegeben`, `apk_abgelehnt`, `apk_geloescht`, `apk_hochgeladen`.
- **Menü**: „APK-Downloads" unter Community (nur Mitglieder), Admin-Menü unter Inhalte. Link-Safety für die Beschreibung wie bei der Wall.

### Forum: Datei-Upload + Design neu (forum.php, forum-kategorie.php, forum-thema.php)
- **Datei-Upload** beim Erstellen eines Themas und bei Antworten: optional, max. 10 MB pro Datei, max. 3 Dateien pro Beitrag. Erlaubt: Bilder (JPG, PNG, GIF, WebP), PDF, ZIP, TXT, APK (gleiche Prüfung wie APK-Downloads). Verboten: PHP/HTML/JS/SVG/Scripts. Prüfung wie bei Wall-Bildern (`getimagesize` für Bilder, MIME-Check, Zufallsname, `uploads/forum/`, `.htaccess` ohne Script-Ausführung). Neue Tabelle `forum_attachments`.
- **Anzeige**: Anhänge unter dem Beitrag als Liste (Dateiname, Größe, Download-Link `forum-anhang.php`); Bilder direkt als Vorschaubild mit Lightbox. Eigene Anhänge beim Bearbeiten löschbar, Mod/Admin kann fremde Anhänge löschen. Gelöschte Beiträge/Themen löschen auch ihre Dateien.
- **Design neu im Primetime-System**: Kategorien als Karten mit Icon (neues Feld, Admin kann es ändern), Name, Beschreibung, Themen-/Beiträge-Zähler und „Letzter Beitrag" (Titel, Autor, Zeit) rechts. Themenliste als Zeilen-Karten mit Avatar, Titel, Badge (Angepinnt/Geschlossen), Antworten-Zähler, Aufrufe (neue Spalte `views`, einmal pro Sitzung gezählt), letzter Beitrag mit Avatar + Zeit, Seitenzahlen. Themenansicht: Beiträge als Karten mit Avatar + Name + Badge + Punkte links, Inhalt rechts, Antworten/Reaktionen darunter, Anhänge als Liste/Vorschau, Antwort-Formular als moderne Karte mit Datei-Upload-Feld und Zeichen-Zähler. Breadcrumbs (Forum / Kategorie / Thema), Suchfeld oben, „Neues Thema" als blauer Primär-Button. Mobil einspaltig, keine Überläufe. URLs, Berechtigungen und Moderation bleiben wie in v7.1/v7.2.

### Berechtigungs-Manager ausgebaut (admin/berechtigungen.php, admin/gruppen.php)
- **Übersicht**: Gruppen als Karten oben (Name, Farbe, Badge, Mitgliederzahl, „Standardgruppe"-Markierung), darunter die Matrix der gewählten Gruppe.
- **Matrix besser**: Berechtigungen nach Kategorien gruppiert (Admin, Moderation, Inhalte, Community, Shop & Spiele, System) mit Kategorie-Überschriften, je Berechtigung deutscher Name + einzeilige Beschreibung (was sie erlaubt), Suchfeld (filtert live per JS), Filter Alle/Nur gesetzte/Nur fehlende, pro Kategorie „Alle an"/„Alle aus", Sticky-Kopfzeile beim Scrollen, Speichern-Button oben und unten.
- **Gruppen verwalten**: eigene Gruppe anlegen (Name, Farbe, Badge-Text, Beschreibung), Gruppe duplizieren („Kopieren" — Kopie mit allen Berechtigungen der Quelle), Gruppe bearbeiten, Gruppe löschen (nur wenn 0 Mitglieder und nicht Systemgruppe; mit Bestätigung). Systemgruppen Admin/Mod/VIP/Member/Gast/Gesperrt nicht löschbar, Admin nicht umbenennbar.
- **Vorschau „Wirkt sich aus auf"**: je Gruppe die ersten 10 Mitglieder mit Link zur Mitgliederliste; Funktion „Berechtigungen testen": Admin wählt ein Mitglied und sieht dessen effektive Berechtigungen (Gruppe + Admin-Sonderfall) als Liste mit ✅/❌ — nur Anzeige, keine Änderung.
- **Deutsche Namen/Beschreibungen in der DB**: neue Tabelle `permission_meta` (58 Schlüssel, idempotent befüllt) — die Matrix liest sie von dort, Fallback auf den Schlüssel selbst. Sicherheit wie bisher: nur Panel-Admins, CSRF, `admin.*`-Schlüssel nur für die Admin-Gruppe setzbar, Admin-Gruppe immer alle Rechte (Checkboxen deaktiviert mit Hinweis). Audit-Log: `permission_change`, `group_created`, `group_deleted`, `group_copied`.

### 20 Plugins (alle deaktiviert, im Plugin Manager aktivieren)
Alle Plugins liegen unter `plugins/<slug>/` mit `plugin.json` (Version 1.0.0) + `plugin.php` + `admin.php`, sind standardmäßig **deaktiviert** und prüfen in ihrem Code, ob sie aktiv sind. Einstellungen in der `settings`-Tabelle mit Prefix `plugin_<slug>_`. Alle Texte deutsch, alle Seiten im Primetime-Design.
- **Discord-Webhook** (Externe Dienste): Sendet neue Wall-Beiträge, Forum-Themen und Events an einen Discord-Webhook. Admin-Seite mit Webhook-URL (nur „gesetzt"/„nicht gesetzt"), Event-Auswahl (Wall/Forum/Event) und Test-Button. Kein Senden ohne URL oder wenn inaktiv.
- **Telegram-Bridge** (Externe Dienste): Wie Discord-Webhook, aber an einen Telegram-Chat (Bot-Token + Chat-ID, nur „gesetzt"/„nicht gesetzt", Test-Button, gleiche Event-Auswahl).
- **Twitch-Status** (Externe Dienste): Live-Status (🔴 LIVE / Offline) des Twitch-Kanals (Standard: Rusher2510_) auf Startseite und streams.php. Ohne Client-ID nur Hinweis „Live-Status nicht eingerichtet" — kein Fehler.
- **Adventskalender** (Community): Im Dezember 24 Türchen auf `advent.php` (nur Mitglieder), eins pro Tag, 5–50 Punkte, Streak-Bonus an Tag 7/14/24, Badge an Tag 24. Außerhalb Dezember Hinweis „Der Adventskalender startet am 1. Dezember."
- **Frage des Tages** (Community): Jeden Tag eine Frage auf `frage.php` (nur Mitglieder), Antworten anderer erst nach der eigenen Antwort sichtbar, +5 Punkte (1×/Tag). Admin-Seite zum Anlegen von Fragen; 30 Fragen als Seed.
- **Willkommens-Paket** (Community): Onboarding-Checkliste für neue Mitglieder (Profilbild, Bio, erster Wall-Beitrag, erster Freund) mit +25 Punkten bei Abschluss — Fortschritt auf der Wall für neue Mitglieder (erste 7 Tage), danach ausgeblendet.
- **Link-Vorschau** (Inhalt & Design): Vorschaukarte (Titel + Domain) unter Wall-Beiträgen für den ersten externen Link (serverseitig, Timeout 3 s; bei Fehler keine Karte, kein Absturz).
- **SEO-Paket** (Inhalt & Design): Meta-Tags + Open Graph + Canonical auf allen öffentlichen Seiten, `robots.php` (robots.txt) und `sitemap.php` (XML-Sitemap mit öffentlichen Seiten, Artikeln, Events). Nur aktiv, wenn das Plugin aktiv ist.
- **Countdown** (Inhalt & Design): Countdown bis zum nächsten Event auf der Startseite (Tage/Stunden/Minuten/Sekunden, JS), in den Plugin-Einstellungen an/aus; ohne kommendes Event kein Countdown.
- **Saison-Effekte** (Inhalt & Design): Schneeflocken im Winter (Dezember–Februar) und Konfetti bei Erfolgen (Badge-Freischaltung, Level-Up) — reines JS/CSS, abschaltbar.
- **Tickets** (Community): Support-Tickets für Mitglieder (`tickets.php`): erstellen (Betreff, Kategorie, Nachricht), eigene Tickets einsehen, Antworten vom Team, Status Offen/In Arbeit/Geschlossen. Admin-Seite: alle Tickets, antworten, Status setzen, schließen.
- **Quiz-Editor** (Community): Mitglieder erstellen eigene Quizze (`quiz-erstellen.php`, 3–10 Fragen, je 4 Antworten, 1 richtige), andere spielen sie; neue Quizze erst nach Freigabe durch Mod/Admin sichtbar (Moderations-Queue, Typ `quiz`). +2 Punkte je richtiger Antwort.
- **Gäste-Hilfe** (Community): Hilfe-Chat nur für Gäste auf `hilfe.php` (eingeloggte Mitglieder werden aufs Forum geleitet): FAQ-Antworten auf Stichwörter, admin-konfigurierbare Begrüßung + Standardantwort. Footer-Link „Hilfe" für Gäste.
- **Freunde-Vorschläge** (Community): „Kennst du …?" auf `freunde.php` — Mitglieder mit gemeinsamen Freunden oder gleicher Squad, max. 5, nur wenn aktiv.
- **Events-Plus** (Community): Kalender-Export (.ics) für einzelne Events (`event-ics.php`, Button auf events.php) und Erinnerung per Benachrichtigung 1 Tag vor einem Event, an dem man teilnimmt.
- **Event-Warteliste** (Community): Teilnehmerlimit mit Warteliste und automatischem Nachrücken bei Absage (Status `registered`/`waitlist` in `event_registrations`, Limit in Admin → Events). Nur wirksam, wenn aktiv — sonst wie bisher „ausgebucht".
- **Wochen-Statistik** (System): Wöchentliche Auswertung auf `wochenstatistik.php` (nur Mitglieder): Top 5 der Woche (Punkte, Wall-Beiträge, Forum-Antworten), neue Mitglieder der Woche, aktivste Themen — aus echten Daten der letzten 7 Tage.
- **Benachrichtigungs-Einstellungen** (System): Mitglieder schalten Benachrichtigungen pro Typ ein/aus (in Benachrichtigungen, aufklappbare Einstellungen) — die Glocke schickt dann nur die eingeschalteten Typen. Link auch in „Mein Profil".
- **Versionsverlauf** (System): Sichert vor jedem Speichern den alten Stand von Artikeln und News (letzte 10 pro Eintrag, Tabelle `content_revisions`) und stellt ihn über die Plugin-Admin-Seite wieder her (der aktuelle Stand wird vorher als neue Revision gesichert).
- **Fehler-Alarm** (System): Protokolliert fatale PHP-Fehler (E_ERROR/E_PARSE, ohne Passwörter/Geheimnisse, nur Datei/Zeile/Meldung gekürzt) in der Tabelle `error_log` und zeigt die letzten 50 in der Plugin-Admin-Seite. Kein Mail-Versand.

### Behobene Fehler (E2E-Tests am 2026-12-10, alle mit Test nachgewiesen)
- **Countdown-Plugin brach die Startseite ab**: `countdownHtml()` hing `' 00:00:00'` an ein volles DATETIME (`event_date` ist z. B. `2026-12-19 19:00:00`) — `strtotime()` lieferte `false`, `date()` warf in PHP 8 einen TypeError, die Startseite brach mitten im Hero ab (Twitch-Badge und Saison-Effekte kamen nie zur Ausgabe). Fix: `strtotime($date)` mit False-Prüfung.
- **Wall-Punkte gingen verloren (`wall-0`)**: `awardPoints()` wurde erst nach Tagesaufgabe/Badge-Checks aufgerufen — `lastInsertId()` lieferte dann 0 bzw. eine fremde ID, der ref_key `wall-0` blockierte per Dedup alle weiteren Wall-Awards. Fix: Post-ID sofort nach dem INSERT sichern; Award läuft jetzt über `v70Award()` (dadurch greifen auch Punkte-Booster ×2 und Haustier-Bonus).
- **Advent/Frage/Quiz vergaben keine Punkte**: Die Seiten luden `includes/gamification.php` nicht — `v70Award()` existierte im Request nicht und wurde still übersprungen (Türchen/Antwort waren in der DB, Punkte 0). Fix: `gamification.php` in `advent.php`, `frage.php`, `quiz-erstellen.php` nachgeladen.
- **Shop verkaufte bereits gekaufte Artikel erneut**: `v70ShopBuy()` prüfte nicht, ob das Mitglied das Item schon besitzt — Punkte wurden jedes Mal abgezogen. Fix: Bereits gekaufte (nicht verbrauchbare) Items werden abgelehnt („Dieses Item hast du schon gekauft").
- **Forum-Benachrichtigung mit falscher Antwort-ID**: `v70NotifyForumSubscribers()` bekam `lastInsertId()` nach den Anhang-INSERTs (letzte Anhang-ID bzw. 0). Fix: die gesicherte `$replyPostId` verwenden.
- **Quiz-Freigabe fehlte in der zentralen Moderations-Queue**: Freigabe lief nur über die Plugin-Admin-Seite. Neu: Abschnitt „Mitglieder-Quizze" in `admin/moderation.php` (Typ `quiz`, freigeben/ablehnen, Zähler in `moderationOpenCount()`).
- **Berechtigungs-Vorschau 500**: `username = :u OR display_name = :u` — PDO (native Prepares) verbietet denselben benannten Platzhalter zweimal. Fix: `:u1`/`:u2`. Gleiches Muster systematisch gesucht und behoben: Benachrichtigungs-Einstellungen (`ON DUPLICATE KEY UPDATE enabled = :e` → `VALUES(enabled)` — Speichern war vorher unmöglich), Freunde-Vorschläge (Parameterzahl + `:m`-Doppelungen — Vorschläge waren immer leer), Willkommens-Paket (Freunde-Zähler), Bereinigung (`admin/bereinigung.php`, 4 DELETEs — Vorfehler aus v6.8).
- **Tickets-Adminseite 500**: `getMemberByUsername()` (aus `includes/member_auth.php`) war im Admin-Plugin-Kontext nicht geladen. Fix: `admin/plugin.php` lädt `member_auth.php` mit.
- **Plugin-Upload**: Hinweis — das `plugin.json`-Format nutzt das Feld `slug` (nicht `id`); `id` gilt nur für das `integration.json`-Format.

## Neu in v7.2

### Primetime-Look: helles Standard-Theme (statt Discord Night dunkel)
- **Neues Standard-Theme „Primetime"** (`themes/primetime/`): Hintergrund #EEF2FF (helles Lavendel-Blau), Karten #FFFFFF, Text #0F172A, Sekundärtext #5B6B82, Borders #E2E8F0, Primärblau #2563EB, Verlauf Violett #7C3AED → Blau #2563EB → Türkis #06B6D4, Footer/Chat-Leiste dunkel #0F172A/#111827. Discord Night bleibt als alternatives Theme im Theme-Manager (Admin → System → Themes) — Standard ist jetzt hell. Alle 9 Themes (primetime, discord-night, modern-cards, classic-board + 5 Saison-Themes) im gleichen System, Fallback-CSS in `assets/css/` ist jetzt ebenfalls Primetime.
- **Verlauf wiederholt sich konsequent**: Ticker (Ankündigungs-Banner, ca. 45 px, weiße Laufschrift), Hero, Story-Ringe, Avatar-Ringe, Shoutbox-Kopfleiste.
- **Header**: sticky, ca. 78 px, weiß (helles Theme), Logo mit `</>`-Marke im Verlauf + Wortmarke „rusher2510_", rechts runde Icon-Buttons (Glocke 48 px) + Hamburger. Die Glocke ist ein eigenes Icon rechts — kein grauer Kreis mehr neben dem Logo.
- **Typografie**: EINE Schrift (System-Fonts) — die Monospace-Kicker („MITGLIEDER", „COMMUNITY · NUR FÜR MITGLIEDER") sind weg, Kicker sind jetzt klein/grau in der normalen Schrift. H1 Handy 28–32 px (Desktop max. 40 px), Fließtext 15–16 px, Buttons 15–16 px, Karten-Padding 16–20 px, Spacing-Raster 8/16/24 px. Kontraste erhöht (Sekundärtext dunkler, Pillen/Badges mit Textfarbe statt Grau auf Grau).
- **Footer**: dunkel (#0F172A), mobil einspaltig gestapelt (vorher enges 3-spaltiges Raster), unten „© 2026 … · 🟢 N Mitglieder online". Die Chat-Leiste unten ist dunkel (#111827, ca. 56 px), der schwebende Chat-Button ist 56 px und sitzt auf dem Handy über der Leiste (bottom 68 px) — er verdeckt keinen Footer-/Formular-Inhalt mehr, der Footer hat auf dem Handy unten 110 px Luft.
- **Hamburger-Menü**: Der Gruppen-Button (z. B. „Community") bekommt keine Lila-Fläche mehr — nur einen dezenten Unterstrich. Die Lila-Fläche markiert nur die echte Seite (z. B. „Nachrichten" im Untermenü). Der Admin-Link erscheint weiterhin nur bei aktiver Panel-Admin-Session (`$_SESSION['admin_id']`, nur per Admin-Login gesetzt) — ein reiner Member-Login sieht ihn nicht (geprüft: `login.php` setzt keine Admin-Session, auch nicht beim verknüpften Admin-Mitgliedskonto).

### Profilseiten komplett neu (mein-profil.php, profil.php) — kein Statistik-Grid mehr
- **Profil-Hero im Primetime-Look, EIN Muster für eigenes und fremdes Profil**: Cover vollbreit (235 px, keine runden Ecken oben), darunter ca. 100 px freie Fläche in Hintergrundfarbe — der Avatar ÜBERLAPPT das Cover NICHT mehr. Avatar linksbündig, 140 px Ø, kreisrund, Verlauf-Ring Orange → Türkis → Violett + violetter Glow. Darunter Name 36–40 px extrafett, Status (Profil-Titel, türkis, z. B. „💬 Langeweile") 18 px, „👑 Admin"-Pille (weiß, graue Border, vollrund, 14 px), Haustier-Zeile („🐱 Garfield Lv.1"), Badges, Online-Status.
- **Details-Karte statt Statistik-Grid** (das ist der Fix für den Screenshot-Bug): „Über mich"-Karte + „Details"-Karte mit Label/Wert-Zeilen (Label links grau 14 px, Wert rechts dunkel 15 px, E-Mail mit `word-break: break-all`). Kein 3-spaltiges Grid mehr — „AllesDabei seit" und die E-Mail-Überlappung sind damit unmöglich. Gilt für beide Profilseiten; die E-Mail steht nur im eigenen Profil, nie im fremden.
- **Aktionen einheitlich**: Eigenes Profil: „✏️ Profil bearbeiten" + „✏️ Einstellungen" als volle Breite gestapelt (48 px, weiß, graue Border) + „🔗 Teilen"-Icon-Button (kopiert den Profil-Link). Fremdes Profil: gleiche Button-Reihe, gleiche Größe (Freundschaftsanfrage / Melden / Blockieren / Teilen). Online-Punkt sitzt unten rechts AM Avatar (weißer Ring), in der Mitgliederliste genauso.
- **Sitzungen lesbar**: Statt rohem User-Agent-String („Android · Chrome, diese Sitzung"), IP klein/grau, Button einheitlich. „Meine Statistik" als separates zweites Grid gibt es nicht mehr — alle Profil-Statistiken stehen in der einen Details-Karte.
- **Erfolge (badges.php)**: Gesperrte Badges nicht mehr Grau auf Grau (volle Deckkraft, gestrichelter Rahmen, „OFFEN"-Pille mit sichtbarer Border statt kleinem grauem Text).
- **Profil bearbeiten**: Die 3 Speicher-Buttons (Profil / E-Mail / Passwort) sind jetzt alle volle Breite, 48 px hoch (`btn-block`); Bio ist eine Textarea mit 3 Zeilen.

### Startseite, Wall, Mitglieder, Shoutbox, Forum, Nachrichten
- **Startseite**: Kompakter Hero im Primetime-Verlauf (weiße Headline ca. 40 px, weißer Button + transparenter Button mit weißem Rahmen, „👥 N+ Mitglieder"), Chips statt Monospace-Pillen. „Was dich erwartet"-Karten kompakt (`align-items: start`, kein 500-px-Stretch, kein hängender Hover-Rahmen auf Touch). „Community in Zahlen": Zahlen 28 px statt riesig. Leere Bereiche (Projekte/Artikel/News) als kleine `.empty-state`-Boxen statt großer Platzhalter-Karten. News-Liste ist eine normale 1-spaltige Liste (kein horizontales Scrollen, keine abgeschnittene 3. Karte).
- **Wall**: Reihenfolge neu — Komponist GANZ OBEN (nach der Begrüßung „Willkommen zurück!"), danach Stories, Checkliste, Tages-Quests, Top 5, dann die Beiträge. Komponist als weiße Karte (Avatar 48 px mit Verlauf-Ring, Format-Buttons kleine weiße Quadrate Radius 10 px, Textarea, YouTube-Feld, blauer „Posten"-Button, „🎭 Anonym posten"-Checkbox mit Label in einer Zeile). Format-Hinweis steht vollständig darunter und bricht um. Stories-Zeile hell-lavendel, Story-Kreis ca. 92 px mit Verlauf-Ring, „Deine Story"-Kreis mit weißem „+" (fokussiert das Eingabefeld); auf dem Handy einspaltig, nichts abgeschnitten (Story-Eingabe volle Breite). Beiträge: weiße Karten, Kopf Avatar 40 px + Name 16 px fett + Datum grau 13 px, Bild volle Breite Radius 12 px, Reaktionen als Pills in eigener Zeile, Merken/Teilen/Reposten kleiner in der zweiten Zeile, Kommentarfeld hellgrau vollrund + blauer ➤-Button. Überschriften „🎯 Tages-Quests" und „🏆 Top 5 dieser Woche", H1 „📋 Wall".
- **Mitgliederliste**: H1 „👥 Mitglieder" + Anzahl, Filter als Raster (Suche + Rolle + Sortierung + Filtern-Button in einer Zeile, auf dem Handy alles volle Breite inkl. Button), 1-spaltige Liste, je Zeile weiße Karte (Avatar 56 px mit Online-Punkt, Name 17 px fett, Gruppen-Badge + Status türkis, „online" grün bzw. „Zuletzt online …" grau, rechts blauer „Profil"-Button, alle gleich breit). Der Badge zeigt die GRUPPE des Mitglieds (`groupBadgeHtml`) — die separate rote Rollen-Pille („Admin") ist aus der Liste entfernt.
- **Shoutbox**: Karte mit dunkelblau/violetter Kopfleiste („💬 Shoutbox · Kanal") + Eingabe + Senden-Button.
- **Gästebuch**: Eingabefeld weiß, Border #E2E8F0, Radius 12 px, ca. 48 px hoch, blauer „Eintragen"-Button; Bilder 2-spaltiges Grid, 8 px Gap, quadratisch, Radius 12 px.
- **Forum**: Schöner Leerzustand (`.empty-state`) mit „Erste Kategorie erstellen"-Button für Admins statt nur „Noch keine Kategorien vorhanden." auf leerer Seite.
- **Nachrichten**: Einleitung auf 1–2 Zeilen Begrüßung gekürzt, die 7-zeilige Funktions-Dokumentation steckt jetzt in einem aufklappbaren „ℹ️ Wie funktionieren die Chats?"-Hinweisfeld.
- **Datei-Buttons**: Der native „Datei auswählen"-Button ist jetzt gestylt (blau, abgerundet) statt grauem System-Button.

### Überlappungs-Bugfix (aus v7.2, bleibt)
- Alle mehrspaltigen Grids (Profil-Statistiken, Dashboard-Statistiken, Mitgliederliste, Startseiten-Karten) sind unter 768 px einspaltig; `min-width: 0` + `word-break: break-all`/`overflow-wrap: anywhere` auf allen Karten/Grid-Items; kein Element läuft über ein anderes; kein horizontales Scrollen (320/375/768 px geprüft).
- Hinweis: Die Checkbox „Auch als Forum-Beitrag posten" und eine „Meine Statistik"-Sektion existieren im v7.1/v7.2-Code nicht (sie stammten vom älteren Live-Stand) — die zugrunde liegenden Probleme (Checkbox-Label entkoppelt, zwei verschiedene Statistik-Muster) sind trotzdem behoben: Alle Checkboxen (Anonym, Unsichtbar-Modus) haben Label in einer Zeile, alle Statistiken folgen dem einen Details-Karten-Muster.

## Neu in v7.1

### Design-Überarbeitung (alle Bereiche, alle 8 Themes)
- **Design-System mit CSS-Variablen** (`themes/<slug>/style.css` + `admin.css`): Farben, Abstände, Radien (12–16 px), Schatten, Schriftgrößen, Fokus-Ringe. Discord Night bleibt Standard-Theme; alle Themes (discord-night, modern-cards, classic-board + 5 Saison-Themes) modernisiert, bessere Kontraste, abgerundete Karten mit weichen Schatten und Hover-Effekten. Theme-Manager und nur-ein-Theme-aktiv bleiben wie bisher.
- **Layout**: Sticky Header mit Blur, aktive Seite klar markiert (Akzent-Unterstrich), aufgeräumter Footer, einheitliche Container-Breiten und Abstände, moderne Karten-Grids (Startseite, Wall, Mitglieder, Forum, Squads).
- **Komponenten**: Einheitliche Buttons (Primär/Sekundär/Gefahr, Hover/Disabled/Fokus-Ring), Formulare mit Fokus-Ring, moderne Tabellen mit Hover-Zeilen, Badges/Chips, Tabs, Benachrichtigungs-Dropdown (bleibt jetzt im Viewport, auf dem Handy fixiert).
- **Startseite & Wall**: Modernerer Hero (kompaktere Typo auf Desktop, größere Abstände), Wall-Posts als moderne Karten (Avatar, Name, Zeit, Reaktionen als Pills, Kommentar-Bereich abgesetzt), Stories als runde Kreise mit Akzent-Ring.
- **Desktop-Typo kompakter**: H1 max. ca. 42 px statt 48–56 px, Fließtext 16 px — auf dem Handy weiterhin gut lesbar.
- **Admin-Panel** (`themes/<slug>/admin.css`): gleiche Variablen, moderneres Design (Sidebar, Topbar, Stat-Karten mit Hover, Tabellen, Buttons). Tabellen scrollen auf dem Handy nur innerhalb der Tabelle (`.table-wrap`), nie die ganze Seite.
- **Responsiv**: Alle Breakpoints (320/375/425/768/1024/1280/1440/1920+) geprüft, kein horizontales Scrollen.

### Chat-Design (nach Live-Befund forum.rusher2510.de)
- **Echte Sprechblasen** (`nachrichten.php` + Chat-Fenster): eigene Nachrichten rechts in Blurple (#5865f2, weißer Text), andere links in Kartenfarbe — mit Avatar/Initialen-Kreis, Name + Uhrzeit deutsch („10.12.2026, 03:06", ohne Sekunden), dezenter Lesebestätigung („✓✓ gelesen 03:06"). Chat-Liste (Posteingang/Archiv/Online) mit Avatar, Vorschau und ungelesenen Zählern. Eingabefeld als abgerundete Leiste mit rundem Senden-Button.
- **Chat-Panels im dunklen Theme**: Chat-Leiste, Chat-Fenster und Channel-Panels nutzen jetzt die Theme-Variablen — kein weißer Fremdkörper mehr.
- **Schwebender Chat-Button**: nur noch 56 px (statt ca. 80 px), sitzt über der Leiste bzw. mit Abstand zum Rand; die Seite hat unten Platz, damit er keine Eingabefelder oder Footer-Texte mehr verdeckt.
- **Chat-Leiste auf dem Handy**: eine Zeile, nur Icons + Badges (kein Umbruch auf zwei Zeilen mehr).
- **Emoji-Picker** (reines JS, keine externe Lib): in den Nachrichten-Formularen, in der Shoutbox und erweitert in den Chat-Fenstern (48 Emojis im Formular, 36 im Fenster).
- **Nachrichten-Formular vereinheitlicht**: kein „Betreff"-Feld, Button heißt überall „Senden" (war im v7.0-Code bereits so — der Live-Befund stammte von einem älteren Stand).

### Shoutbox-Bugfixes (nach Live-Befund)
- **Kanal-Filter gefixt**: Ursache war die fehlende Spalte `shoutbox.channel` in der Live-DB (v7.0-Migration nicht gelaufen) — der alte Fallback lieferte dann ungefiltert dieselben Nachrichten in jedem Kanal. v7.1: Die Migration legt die Spalte idempotent an (`migrate-v7.0-to-v7.1.sql`, auch per Repair-Modus), und der Code gibt bei fehlender Spalte keine falschen (ungefilterten) Daten mehr zurück, sondern meldet ehrlich, dass `install/?repair=1` nötig ist. Filter jetzt pro Kanal getestet.
- **Neue Kanäle**: „Hilfe" und „Suche Spieler" (Kanäle der Live-Seite) — bisherige Nachrichten in diesen Kanälen bleiben sichtbar.
- **Verlauf mit „Mehr laden"**: 30 Nachrichten pro Seite, „Zeige X–Y von Z Nachrichten", statt bisher nur der neuesten Seite ohne Verlauf.
- **Datum + Uhrzeit**: Shoutbox zeigt jetzt deutsches Datum + Uhrzeit („10.12.2026, 03:06") statt nur das Datum.
- **Zeichenzähler**: „X / 200 Zeichen" unter dem Eingabefeld, wird rot bei vollem Limit.
- **Avatare** in der Shoutbox-Liste (Bild oder Initialen).

### Sonstiges
- **Daten-Export**: `site_version` im JSON-Export nutzt jetzt die echte Version (vorher fest „7.0" verdrahtet).
- **Updater unverändert**: `includes/update.php` (inkl. codeload-Fallback über `codeload.github.com`) und `admin/update.php` sind aus v7.0 unverändert übernommen.

## Neu in v7.0

### Paket A — Gamification
- **Punkte-Shop** (`shop.php`, nur Mitglieder): Namensfarben (100–400 Pkt), Titel (400–2500 Pkt), Profilrahmen (500–4000 Pkt, inkl. Saison-Rahmen), Glow-Effekt (1500 Pkt), Streak-Freezer (150 Pkt). Jedes Item verschenkbar, Inventar mit Aktivieren/Deaktivieren. Verdienst-Übersicht (Login +5, Beitrag +10, Kommentar +5, Like +1, Spiel +10). Admin: `admin/shop.php`.
- **Haustiere** (`pets.php`): 8 Haustiere (Hund, Katze, Hase, Fuchs, Panda, Einhorn, Drache, Eule), Seltenheit Gewöhnlich/Selten/Episch/Legendär, aktives Haustier neben dem Avatar mit Punkte-Bonus (+2/+5/+10%), füttern und leveln (Futter kostet Punkte).
- **Glücksrad** (`rad.php`): 8 Segmente (2, 5, 10, 15, 25, 50, 100 Punkte + JACKPOT 250), 1× pro Tag, animiertes Rad (CSS/JS).
- **Mini-Spiele** (`games.php`): 12 Spiele gegen die KI in reinem JS/PHP ohne externe Libs (Tic-Tac-Toe, Snake, Memory, 2048, Minesweeper, Flappy Bird, Schere Stein Papier, Reaktionszeit, Mathe-Rennen, Worträtsel, Tower Defense, Tetris), je eigene Bestenliste, max. 10 Punkte/Spiel/Tag.
- **Badges** (`badges.php`): 24 Badges mit Punkte-Belohnung, Status Abgeschlossen/Offen, Fortschritt, automatische Vergabe (Login, Punkte, Beiträge).
- **Login-Streak + Tagesbonus**: täglicher Login +5 Punkte, Streak-Zähler, Streak-Freezer schützt einen verpassten Tag (+20 Extra jede 7. Streak-Woche). Anzeige im Profil + auf der Wall.

### Paket B — Wall & Community
- **Stories (24h)** auf der Wall: Bild oder Text, max. 24h, danach automatisch weg (Prüfung beim Laden), Story-Reihe oben auf der Wall mit „+ Story", Betrachter-Zähler.
- **Onboarding + Tagesaufgaben + wöchentliche Top 5** auf der Wall: „Dein Start: X von 6 erledigt" (Profilbild, Über-mich, erster Wall-Beitrag, erster Freund, Squad beitreten, Forum-Beitrag) mit Weiter-Link und 3-Tage-Ausblenden. Tagesaufgaben mit Tages-Reset. Wöchentliche Top 5 nach Punkten der Woche.
- **Wall-Verbesserungen**: 6 Reaktionen (Like, Liebe, Haha, Wow, Traurig, Wütend) mit Zählern, anonymes Posten (Autor nur für Admins sichtbar), Spoiler-Syntax `||text||`, Entwürfe speichern, Beiträge merken (eigene Seite), Teilen (Link kopieren), Zitieren/Repost wie bisher. Composer mit Fett/Kursiv, Link, Emoji-Auswahl.
- **Forum**: Up-/Down-Voting pro Antwort, Beste Antwort markieren (Themen-Ersteller + Mod), Themen abonnieren (Benachrichtigung bei neuer Antwort), Signatur unter jedem Beitrag.
- **Squad-LFG-Board** (`squad.php`): Spiel (Fortnite, Valorant, Minecraft, CS2, Rocket League), Modus (Ranked/Casual/Turnier), Größe 1–4, Skill, Mikro, Region, 30-Minuten-Ablauf, „Suche als Owner starten". Feste Squads bleiben wie bisher.
- **Clips als Kurzvideo-Feed** (`clips.php`): Kurzvideos (MP4/WebM, max. 50 MB, Upload nur mit Berechtigung `clips_upload`, Härtung wie Wall-Bilder) plus Links wie bisher, Tabs Featured/Meine, Likes/Kommentare/Aufrufe.
- **Profil-Tiefe**: Cover-Bild (1600×500), Profilfarbe, Profil-Song (YouTube/Spotify-Link, kein Autoplay), Signatur (max. 200 Zeichen, im Forum sichtbar), Empfehlungs-Link (`registrieren.php?ref=username`, +25 Punkte), Daten-Export als JSON (`daten-export.php`, ohne Passwort-Hashes/TOTP).
- **Umfragen + Wettbewerbe + „Was ist neu?"**: `umfragen.php`, `wettbewerbe.php` (Admin legt an, Mitglieder nehmen teil, Gewinner per Admin mit Benachrichtigung), `neu.php` (Changelog, Admin pflegt Einträge, Gäste sehen nur öffentliche). Admin: `admin/umfragen.php`, `admin/wettbewerbe.php`, `admin/changelog.php`.
- **Regel-Bestätigung**: Wenn der Admin die Regeln aktualisiert (`rules_version` + `rules_text` in Admin → Einstellungen), müssen Mitglieder beim nächsten Login die Regeln erneut bestätigen (`regeln.php`), sonst kein Zugang zur Community.

### Paket C — Private Chats & Chat-Leiste (viel besser als test.srv-src.de)
- **Private Chats** (`nachrichten.php`): echte Unterhaltungen mit Verlauf, Nachrichten max. 2000 Zeichen, Link-Sicherheit + Flood 1/10s wie bisher. NEU: Lesebestätigung (gelesen/Uhrzeit), Tipp-Anzeige („X schreibt…", Polling alle 3s), Online-Status des Partners (grüner Punkt, „zuletzt online"), Nachrichten-Reaktionen (6 Emojis wie Wall), Antworten/Zitieren, eigene Nachricht bearbeiten (max. 5 Min, „bearbeitet"-Markierung), Bild-Anhang (JPG/PNG/GIF/WebP max. 2 MB, `uploads/chat/`), Suche in Unterhaltungen, Nachricht als ungelesen markieren, Chat archivieren/stummschalten (keine Glocke für diesen Chat).
- **Lösch- & Melde-Regeln (bindend)**: Einzelne eigene Nachrichten können in privaten Chats NICHT gelöscht werden — nur der ganze Chat-Tab (eigene Ansicht, Partner sieht die Unterhaltung weiter). In Gruppen-Chats dürfen Nutzer eigene Nachrichten NICHT löschen, nur Mod/Admin (`moderate.delete`). Jede Nachricht (privat + Gruppe) kann gemeldet werden → landet in `admin/moderation.php` mit Typ `chat_nachricht` und eigenem Zähler-Tab. Gemeldete Nachrichten sind gesperrt: kein Löschen/Bearbeiten durch den Nutzer, kein Chat-Tab-Löschen bei offener Meldung („Diese Unterhaltung enthält eine gemeldete Nachricht und kann erst nach der Moderation gelöscht werden."). Mod/Admin können gemeldete Nachrichten in der Queue löschen/freigeben (Freigabe hebt die Sperre auf). Bearbeiten: privat erlaubt (max. 5 Min), in Gruppen nur Mod/Admin.
- **Gruppen-Chats**: ohne Limit bei den Mitgliedern, Name + Bild, Mitglieder hinzufügen/entfernen (Ersteller/Admin), verlassen.
- **Chat-Leiste** unten auf jeder Seite (nur eingeloggte Mitglieder, Gäste sehen sie nicht): links „Chats" mit ungelesenen Zählern, Mitte „Channels" (Shoutbox-Kanäle Allgemein/Gaming/Off-Topic/Technik), rechts Sound an/aus + Alle als gelesen. Klick öffnet ein schwebendes Fenster unten rechts (minimieren/maximieren/schließen, max. 3 nebeneinander), Nachrichten per Polling alle 5s ohne Neuladen, Tipp-Anzeige + Lesebestätigung im Fenster, Emoji-Auswahl, Bild-Anhang, neue Nachricht direkt aus der Leiste (Mitglieder-Suche). Online-Liste: wer gerade online ist (letzte Aktivität < 5 Min), Klick startet den Chat. Benachrichtigungs-Sound nur bei neuer Nachricht + Sound an + Tab sichtbar, visuelles Blinken des Chat-Tabs. Mobil: Leiste wird zum runden Chat-Button unten rechts, Fenster im Vollbild.
- **Besser als test.srv-src.de**: dort gibt es nur eine einfache 2-Spalten-Inbox mit 500-Zeichen-Limit und keine Details bei 0 Chats sowie eine einfache Leiste (Chats/Channels/Sound). v7.0 hat dagegen: 2000 statt 500 Zeichen, Lesebestätigungen mit Uhrzeit, Tipp-Anzeige, Online-Status, Reaktionen, Antworten/Zitieren, Bearbeiten, Bild-Anhänge, Suche, Archivieren/Stummschalten, Gruppen-Chats ohne Limit, Melden mit Moderations-Queue, ungelesene Zähler pro Chat und pro Kanal, Online-Liste mit Direkt-Chat, mehrere Fenster nebeneinander, Sound mit Tab-Sichtbarkeits-Check und Blinken, mobile Vollbild-Fenster.

## Neu in v6.9

### Ein-Klick-Update
- **Ein Button statt sechs Klicks** (Admin → System → Update): „Update
  installieren (ein Klick)" startet Backup, Download, Entpacken,
  Dateien kopieren, DB-Migration und Prüfung automatisch nacheinander.
- **Fortschrittsanzeige live:** Fortschrittsbalken (0–100 %), aktueller
  Schritt mit Text („Backup wird erstellt…", „Download läuft…",
  „Dateien werden kopiert…", „Datenbank wird aktualisiert…",
  „Prüfung…") und Häkchen je abgeschlossenem Schritt; Button ist
  währenddessen deaktiviert.
- **Sicher wie bisher:** CSRF-Token je Schritt, nur POST (kein Update
  per GET), Backup automatisch vor dem Update, Wartungsmodus während
  des Updates an und danach aus, Abbruch bei Fehler mit Fehlermeldung
  und Wiederherstellung aus dem Backup, Audit-Log.
- **Fallback:** Ohne JavaScript oder wenn ein Schritt per fetch
  fehlschlägt, bleibt der manuelle „Weiter"-Button (Schritt für
  Schritt) sichtbar. Das JS versteht auch die HTML-Antwort des
  Update-Managers aus v6.8 (die ersten Schritte laufen noch mit der
  alten Server-Version, erst Schritt 4 ersetzt die Update-Dateien).
- Keine neuen Tabellen/Spalten — nur `site_version` 6.9.

## Neu in v6.8

### Paket A — Diagnose, Sicherheit, Moderation
- **Diagnose-Selbsttest** (Admin → System → Diagnose, nur Panel-Admins):
  Prüft alle 59 Tabellen, wichtige Spalten (u. a. die neuen
  `members`-Spalten), zentrale Abfragen (Mitglieder/Wall/Forum zählen),
  zentrale Dateien/Funktionen, PHP-/DB-Version, Schreibrechte für
  `uploads/`, `uploads/wall/`, `storage/backups/`, `storage/updates/`,
  `cache/`, `plugins/`, `themes/` und ob `php-zip`/`php-curl` da sind.
  Ergebnis als Liste mit ✅ / ❌ je Prüfung + Gesamtzahl
  „X/Y bestanden" und Systemdaten (PHP, DB, Version, Speicher,
  Uploads). Keine automatische Reparatur — bei Fehlern Link auf
  `install/?repair=1`.
- **Sicherheits-Checkliste** (Admin → System → Sicherheit, oben auf der
  Seite): HTTPS an, Session HttpOnly, DEBUG aus, `config.php` geschützt
  (nicht per Web lesbar — wird live geprüft), Security-Header aktiv,
  2FA für Admin aktiv?, Updates aktuell (mit Link zum Update-Manager),
  Backups vorhanden? — je Punkt Status OK/Warnung/nicht prüfbar plus
  Empfehlung.
- **Mitgliederliste Inline-Aktionen** (Admin → Mitglieder, ohne
  Detailseite): pro Zeile direkt Sperren/Entsperren (wie bisher),
  Chat-Sperre (Mitglied kann nicht in der Shoutbox schreiben),
  Verifizierungs-Haken (✓-Badge neben dem Namen — auch in der
  Mitgliederliste, im Profil und in der Wall), Shadow-Ban (Beiträge des
  Mitglieds nur für ihn selbst sichtbar, andere sehen sie nicht — mit
  Hinweis in der Liste), Gruppe/Rolle per Dropdown (wie bisher),
  Löschen. Neue Spalten `members`: `chat_banned`, `verified`,
  `shadow_banned` (alle TINYINT). Shadow-Ban greift in Wall, Forum,
  Shoutbox und Gästebuch (inkl. Galerie, Kommentare und Forum-Suche).
- **Feinere Berechtigungsschlüssel** (Admin → Berechtigungen, Matrix):
  neu `admin.settings`, `admin.users`, `moderate.reports`,
  `moderate.ban`, `moderate.chat`, `moderate.delete`, `content.post`,
  `content.comment`, `content.upload`, `content.groups`,
  `content.forum`, `special.vip_badge`, `special.bypass_slowmode` —
  zusätzlich zu den bisherigen Rechten (nichts entfernt). Admin/Mod:
  alle; VIP: Inhalte + VIP-Badge, keine Moderation; Member: Inhalte,
  kein VIP-Badge, keine Moderation. `admin.*` ist nur für die
  Admin-Gruppe setzbar.
- **Meldungen nach Typ + Mod-Log** (Admin → Moderation): Tabs mit
  Zählern (Alle Meldungen, Mitglieder, Beiträge, Gruppen, Private
  Nachrichten, Bearbeitet), Filter Erledigt/Offen/Alle. Neue
  Meldungs-Typen `gruppe` (Gruppe/Squad) und `nachricht` (Private
  Nachricht) — auch über `melden.php?typ=gruppe|nachricht` meldbar.
  Mod-Log (Admin → System → Mod-Log, zusätzlich zum Audit-Log): letzte
  100 Einträge mit Zeit, Moderator, Aktion, Ziel — erfasst Moderation,
  Gruppen-/Rollen-Zuweisungen, Anpinnen, Bereinigung, Sperren,
  Verifizierung/Shadow-Ban, Feature-/Plugin-Änderungen.
  (Massen-E-Mail gibt es als Funktion in v6.8 nicht — der Mod-Log
  kennt die Aktion `massen_email` bereits, falls sie später kommt.)
- **Bereinigung** (Admin → System → Bereinigung, nur Panel-Admins):
  Alte Daten nach Typ und Alter löschen (Private Nachrichten, Shoutbox,
  erledigte Meldungen, Benachrichtigungen, Login-Verlauf; Standard
  90 Tage, wählbar 30/90/180/365 Tage), inaktive Konten (länger als
  X Tage nicht eingeloggt, inkl. Daten) löschen, max. 50 pro Lauf,
  Team-Übersicht „heute aktiv" mit letzter Aktivität (Panel-Admins +
  Mod/Admin-Mitglieder). Löschen nur nach Vorschau + Bestätigung und
  mit Audit-Log. Offene Meldungen werden nie gelöscht.

### Paket B — Features & Plugins
- **Feature-Schalter** (Admin → System → Features, nur Panel-Admins):
  Zentrale Kachel-Liste mit je Status aktiv/aus, technischer ID
  (`feature_<key>`) und Aktivieren/Deaktivieren. Jedes Feature wirkt
  wirklich (aus = Funktion aus): Ankündigungs-Leiste, Countdown
  (Startseite, nächstes Event), Online-Zähler, Wochen-Statistik,
  Wortfilter (+ Wortliste, greift in Wall, Forum, Shoutbox,
  Gästebuch), Flood-Schutz (Rate-Limit), Auto-Mod (Beiträge mit
  gesperrten Wörtern werden automatisch ausgeblendet statt abgelehnt),
  Empfehlungsprogramm (Referral-Link `registrieren.php?ref=benutzername`,
  +25 Punkte pro Anmeldung, `members.referred_by`), Besucher-Statistik
  (Tabelle `visitor_stats`, letzte 7 Tage auf der Features-Seite),
  Konfetti bei Levelaufstieg (nur JS/CSS), Eigenes CSS (Admin-CSS,
  nur CSS, kein JS). Wartungsmodus ist verlinkt (System →
  Einstellungen, gleicher Schalter). Darkmode-Umschalter und Push sind
  als „in Vorbereitung" markiert und werden nicht angeboten: Das Design
  regelt der Theme-Manager, Push bräuchte einen externen Dienst.
- **Plugin-System** (Admin → System → Plugins, nur Panel-Admins):
  Liste installierter Plugins (`plugins/<slug>/` mit `plugin.json`:
  name, slug, version, author, description + `plugin.php` als
  Einstieg), ZIP-Upload (max. 5 MB, `plugin.json` Pflicht, kein
  Pfad-Traversal, keine gefährlichen Dateien außer `plugin.php` +
  Assets), Aktivieren/Deaktivieren/Löschen, „Alle aktivieren"-Button.
  Ein Plugin kann eine eigene Admin-Seite unter
  `admin/plugin.php?plugin=<slug>` öffnen (nur wenn aktiv).
  Beispiel-Plugin `beispiel-plugin` liegt bei (zeigt nur eine
  Info-Seite, standardmäßig deaktiviert). Warnung auf der Seite:
  Plugins führen PHP-Code aus — nur aus vertrauenswürdigen Quellen.
- **Saison-Themes** (Admin → System → Themes): 5 zusätzliche eingebaute
  Themes — Weihnachten, Halloween, Sommer, Winter, Frühling (jeweils
  `theme.json` + `style.css` + `admin.css`, eigene Farbpaletten, sonst
  gleiche Struktur wie Discord Night). Im Theme-Manager als „Saison"
  markiert, aktivierbar wie andere Themes, nicht löschbar.

### Bugfix Update-Manager (in v6.8)
- **Download-Whitelist:** `includes/update.php` —
  `release-assets.githubusercontent.com` ergänzt. GitHubs
  `browser_download_url` leitet auf diesen Host weiter; v6.6/v6.7
  brachen deshalb in Schritt 2 (Download) mit „Die Adresse zeigt auf
  einen nicht erlaubten Host (release-assets.githubusercontent.com)"
  ab. Der Mock-Test in v6.6 zeigte nur auf
  `objects.githubusercontent.com` und hat den Fehler nicht gefunden —
  der v6.8-Test nutzt einen Mock-GitHub-Server, der den Asset-Download
  auf `release-assets.githubusercontent.com` weiterleitet (302).

**Update von v6.6 auf v6.7:** Dateien drüberkopieren (eigene
`includes/config.php` NICHT überschreiben), dann `install/?repair=1`
aufrufen — der Installer legt die neuen Tabellen (`forum_categories`,
`forum_topics`, `forum_posts`, `forum_topic_reads`,
`event_registrations`), die neuen Event-Spalten, die neuen
Berechtigungen (`forum_read`, `forum_post`, `forum_moderate`), die
ENUM-Erweiterungen und `settings.active_theme` selbst an und setzt
`site_version` = `6.7` (alte Daten bleiben, kein manueller Import
nötig). Alternativ nur `migrate-v6.6-to-v6.7.sql` importieren. Danach
im Browser einmal hart neu laden (Strg+F5) — alle CSS/JS-Links tragen
jetzt `?v=6.7`. **Ab v6.6 geht es einfacher:** Admin-Panel → System →
Update prüft GitHub-Releases und installiert Updates per Button (mit
Backup vorher) — siehe Abschnitt „Update-Manager". Das geht hier aber
noch manuell per ZIP/Repair, weil v6.7 noch nicht auf GitHub ist.
**Wichtig beim Repair-Lauf:** Im Schritt „Seite & Admin" das bisherige
Admin-Passwort erneut eingeben und **„Demo-Inhalte" NICHT anhaken**
(sonst werden Demo-Inhalte zurückgesetzt).
**v6.7 ist ein normales Release (kein Pre-Release):** Das GitHub-Release
v6.7 bitte als **„Latest"** veröffentlichen, NICHT als „Pre-release".
Der Update-Manager findet es dann als normales Update.
**Update von v6.5 auf v6.6 (alt):** Dateien drüberkopieren (eigene
`includes/config.php` NICHT überschreiben), dann `install/?repair=1`
aufrufen — der Installer legt die neuen Update-Manager-Einstellungen
(`update_last_check`, `update_latest_version`) selbst an
und setzt `site_version` = `6.6` (keine neuen Tabellen, alte Daten bleiben,
kein manueller Import nötig). Alternativ nur `migrate-v6.5-to-v6.6.sql`
importieren. Danach im Browser einmal hart neu laden (Strg+F5) — alle
CSS/JS-Links tragen jetzt `?v=6.6`. **Ab v6.6 geht es einfacher:**
Admin-Panel → System → Update prüft GitHub-Releases und installiert
Updates per Button (mit Backup vorher) — siehe Abschnitt „Update-Manager".
**v6.6 ist ein Pre-Release (Beta/Test):** Das GitHub-Release v6.6 bitte als
**„Pre-release"** markieren, NICHT als „Latest". Der Update-Manager liest
die Release-Liste (inkl. Pre-Releases) und findet v6.6 deshalb trotzdem.
**Update von v6.4 auf v6.5 (alt):** Dateien drüberkopieren (eigene
`includes/config.php` NICHT überschreiben), dann `install/?repair=1`
aufrufen — der Installer legt die neuen Tabellen (`private_messages`,
`squads`, `squad_memberships`, `squad_posts`, `announcements`), die neue
Berechtigung `nachrichten`, die Level-/Wartungs-Einstellungen und die
ENUM-Erweiterungen selbst an und setzt `site_version` = `6.5` — insgesamt
53 Tabellen (alte Daten bleiben, kein manueller Import nötig). Alternativ
nur `migrate-v6.4-to-v6.5.sql` importieren. Danach im Browser einmal hart
neu laden (Strg+F5) — alle CSS/JS-Links tragen jetzt `?v=6.5`.
**Installer-Fix in v6.5:**
Der Reparatur-Modus (`?repair=1`) funktionierte in v6.4 nur bei
abgebrochenen Installationen — bei einer installierten Seite (Sperrdatei
vorhanden) zeigte der Installer nur „Bereits installiert". In v6.5 läuft
`?repair=1` auch auf installierten Seiten (startet bei Schritt 3,
Datenbank). Außerdem werden die `group_permissions`-Seeds jetzt immer
angelegt (auch ohne Demo), damit neue Berechtigungen wie `nachrichten`
nach einem Update wirklich in der DB stehen.

## Neu in v6.7

- **Forum (neu, als Ergänzung zur Wall):** Kategorien (Admin → Forum:
  anlegen/bearbeiten/löschen, Reihenfolge, öffentlich lesbar oder nur
  Mitglieder — Standard nur Mitglieder, schreiben dürfen immer nur
  Mitglieder), Themen + Antworten (max. 5000 Zeichen, Flood-Schutz
  1/10 s, Link-Sicherheit wie bei der Wall), anpinnen/schließen durch
  Mod/Admin, eigene Antwort bearbeiten/löschen, Antworten
  ausblenden/löschen durch Mod/Admin, ungelesene Themen (●, je
  Mitglied), Benachrichtigung bei Antwort aufs eigene Thema
  (`forum_reply`), Forum-Suche (`forum-suche.php`, auch in der normalen
  Suche für Mitglieder), Melden von Themen/Antworten (landet in der
  Moderations-Queue). Neue Tabellen: `forum_categories`,
  `forum_topics`, `forum_posts`, `forum_topic_reads`. Neue
  Berechtigungen: `forum_read`, `forum_post`, `forum_moderate`
  (Admin/Mod: alle; Member/VIP: lesen + schreiben; Gast: keine).
- **Events: Anmeldung:** Mitglied meldet sich an/ab (Tabelle
  `event_registrations`, Status `registered`/`cancelled`),
  Teilnehmerliste nur für Mitglieder sichtbar, max. Teilnehmer + 
  Anmeldeschluss (Admin legt fest, sonst unbegrenzt/kein Schluss),
  „ausgebucht"-Hinweis bei vollem Event. Admin → Events: max.
  Teilnehmer + Anmeldeschluss bearbeiten, Teilnehmerliste einsehen,
  Teilnehmer entfernen.
- **Gewinnspiele (Teil von Events):** Flag `is_giveaway` + Gewinn
  (`prize`) + Teilnahmeschluss, Teilnahme per Klick (einmal pro
  Mitglied, Tabelle `giveaway_entries` jetzt mit `member_id`),
  Teilnahme zurückziehbar. Admin-Auslosung per Button (Zufall, ein
  Gewinner, nur nach Teilnahmeschluss, einmalig — danach ist der
  Gewinner fix), Gewinner wird im Gewinnspiel angezeigt und per Glocke
  benachrichtigt (`giveaway_win`).
- **Responsives CSS:** Breakpoints 320 / 375 / 425 / 768 / 1024 /
  1280 / 1440 / 1920+ (mobile-first, kein horizontales Scrollen) für
  Frontend (`style.css`) und Admin-Panel (`admin.css`): Navigation
  (Handy-Menü/Akkordeon), Karten, Formulare/Buttons, Wall-Bilder,
  Forum-Tabellen (auf kleinen Bildschirmen Spalten ausgeblendet bzw.
  scrollbar im Container), Admin-Tabellen (horizontal scrollbar im
  Container, kompaktere Schrift/Padding auf dem Handy). Hinweis: Die
  Prüfung erfolgte per Viewport-Meta + Media-Queries + HTML/CSS-Check
  (kein echter mobiler Browser im Test möglich).
- **Theme-Manager (wie bei WordPress, statt Nutzer-Auswahl):** Nur EIN
  Theme ist aktiv (Frontend + Admin-Panel), der Admin wählt es unter
  System → Themes. Der Nutzer-Umschalter im Header/Footer/Admin-Topbar
  ist entfernt, `theme.php` leitet nur noch auf die Startseite weiter.
  Themes liegen in `themes/<slug>/` mit `theme.json` + `style.css`
  (optional `admin.css` + `screenshot.png`); aktives Theme in
  `settings.active_theme` (Standard `discord-night`). Upload als ZIP
  (max. 5 MB, geprüft: `theme.json` + `style.css` Pflicht, Slug nur
  a-z0-9-_, kein Pfad-Traversal, keine PHP-Dateien). Die drei
  bisherigen Themes sind eingebaut: Discord Night, Modern Cards,
  Classic Board (nicht löschbar, nur deaktivierbar). `assets/css/`
  bleibt als Fallback, falls ein Theme-Ordner fehlt.
- **GitHub-Token entfernt:** Das Repo ist öffentlich — Update-Prüfung
  und ZIP-Download laufen immer ohne Token. Kein Token-Feld mehr
  (weder auf der Update-Seite noch unter Einstellungen); ein früher
  hinterlegter Token wird beim Update automatisch gelöscht.

## Neu in v6.6

### Update-Manager (Admin-Panel → System → Update)
- **Update-Prüfung per Button** (und automatisch beim Öffnen der Seite):
  Liest die GitHub Releases API des Repos `xxspobbixx/rusher-website`
  und vergleicht den Tag (z. B. `v6.6`) mit der installierten Version.
  Das Repo ist **öffentlich** — die Prüfung funktioniert **ohne Token**.
  Es gibt kein Token-Feld mehr (weder auf der Update-Seite noch unter
  Einstellungen): Prüfung und Download laufen immer ohne GitHub-Token.
  Ergebnis:
  aktuelle Version, neueste Version, Release-Titel, Veröffentlichungsdatum,
  Release-Notizen und Download-Link. Wenn kein Update da ist: „Du bist auf
  dem neuesten Stand (vX.Y)". Das Admin-Dashboard zeigt einen Hinweis,
  wenn eine neuere Version bekannt ist — ohne bei jedem Aufruf die
  GitHub-API anzufragen (Cache: letzte Prüfung max. 1 Stunde, in
  `settings`: `update_last_check`, `update_latest_version`).
  **Hinweis:** Die Prüfung liest die Release-Liste (inkl. Pre-Releases),
  nicht nur das „Latest"-Release — sonst würde ein Pre-Release wie v6.6
  (Beta/Test) nie als Update gefunden.
- **Backup per Button (Pflicht-Schritt vor jedem Update):** Datenbank-Backup
  als SQL-Dump (gleiche Logik wie Export & Backup) + Datei-Backup als ZIP
  der gesamten Installation (ohne `cache/`, ohne `.git`, ohne die
  Backup-Ordner selbst; `uploads/` wird mitgenommen). Backups landen in
  `storage/backups/` (neues Verzeichnis, `.htaccess`: kein Web-Zugriff),
  Dateiname mit Datum + Version, z. B. `backup-v6.5-2026-12-10-0030.zip` /
  `.sql`. Liste mit Download + Löschen + Wiederherstellen auf der
  Update-Seite. Wer direkt auf „Update installieren" klickt, bekommt
  zuerst automatisch ein Backup.
- **Update-Installation per Button (ohne manuellen Upload):** Schritt für
  Schritt mit Fortschritts-Anzeige (Seite lädt je Schritt neu, kein
  externes JS): 1. Backup anlegen, 2. Release-ZIP von GitHub herunterladen
  (Asset `rusher-website-vX.Y.zip`, max. 50 MB, ZIP-Integrität geprüft,
  nur Hosts `api.github.com` / `github.com` / `objects.githubusercontent.com`
  / `codeload.github.com` / `release-assets.githubusercontent.com` (v6.8: GitHub leitet
  den Asset-Download auf release-assets weiter), 3. ZIP entpacken (Pfad-Traversal-Schutz),
  4. Wartungsmodus an + Dateien kopieren, 5. Datenbank-Migration aus dem
  Paket ausführen (`migrate-vA-to-vB.sql`, gleiche Logik wie der
  Repair-Modus des Installers), 6. `site_version` prüfen, Cache leeren,
  Wartungsmodus aus, Ergebnis-Seite. **Nicht überschrieben werden:**
  `includes/config.php` (Zugangsdaten — nur die Versionsnummer wird
  angepasst), `storage/installed.lock`, `storage/backups/`,
  `storage/updates/`, `uploads/`. Die `.htaccess` aus dem Paket wird
  übernommen. Bei einem Fehler in einem Schritt: Abbruch, Wartungsmodus
  aus, Fehlermeldung mit Schritt, Backup wiederherstellen anbieten
  (Button „Wiederherstellen" — Dateien + DB zurückspielen).
  Audit-Log-Einträge für Prüfung, Backup, Update-Start/Erfolg/Fehler und
  Wiederherstellung. Nur Panel-Admins, CSRF-Token bei jedem Schritt, kein
  Update über GET-Links. Voraussetzung auf dem Server: PHP-Erweiterungen
  `zip` und `curl` (sonst klare Fehlermeldung auf der Update-Seite).
  Die Wiederherstellung spielt Dateien + Datenbank aus dem Backup zurück;
  Dateien, die erst durch das Update neu hinzugekommen sind, werden dabei
  auch wieder gelöscht (Liste in `storage/updates/last-update-files.json`).
  `config.php`, `uploads/`, `storage/` und `cache/` werden beim
  Löschen nie angefasst.
- **Kein Token nötig:** Das Repo ist öffentlich — Update-Prüfung und
  ZIP-Download laufen immer ohne GitHub-Token. Es gibt kein Token-Feld
  mehr (weder auf der Update-Seite noch unter System → Einstellungen).
  Ein früher hinterlegter Token wird beim Update auf v6.7 automatisch
  aus den Einstellungen gelöscht (`migrate-v6.6-to-v6.7.sql`).
- **Was bei Fehlern zu tun ist:** Fehlermeldung lesen (Schritt steht dabei),
  Wartungsmodus ist dann schon aus. Backup auf der Update-Seite
  wiederherstellen (Dateien + Datenbank zurück auf den Stand vor dem Update),
  dann das Update erneut versuchen. Steht im Audit-Log (System → Audit-Log),
  was genau passiert ist. Tritt der Fehler immer wieder auf (z. B. kein
  `zip`/`curl` auf dem Server, kein Schreibrecht), die Meldung auf der
  Update-Seite beachten und das Update notfalls wie bisher von Hand machen:
  ZIP herunterladen, Dateien drüberkopieren (`config.php` nicht
  überschreiben), `install/?repair=1` aufrufen.


## Neu in v6.5

### Theme-System (Design wie im Primetime-Network-Vorbild)
- **Drei Stile, serverseitig umschaltbar** (Session + Cookie, 1 Jahr, gilt
  für Frontend UND Admin-Panel): **Discord Night** (Standard — dunkles
  Discord-Night-Design, Discord-artige Farben `#1e1f22`/`#2b2d31`, Karten
  mit abgerundeten Ecken, Blurple-Akzent `#5865f2`), **Modern Cards**
  (helles Karten-Design, weiß, weiche Schatten) und **Classic Board**
  (klassisches Board-Design, eckig, blau-grau). Umschalter: kleines
  Auswahlfeld oben im Header, unten im Footer und in der Admin-Topbar
  (`theme.php?theme=…` springt zur aufrufenden Seite zurück). Kein
  localStorage mehr — der Server setzt die Klasse am `<html>`/`<body>`,
  damit das Theme auch nach Hard-Reload und auf dem Handy sofort stimmt.
  Alle Farben laufen über CSS-Variablen (`assets/css/style.css`,
  `assets/css/admin.css`); das Layout wechselt mit dem Theme nicht.
  Vorbild war nur der Theme-Manager des Modells (u. a.
  `forum_style_discord_night`, `forum_style_modern_cards`,
  `forum_style_classic_board`) — alles frisch geschrieben, kein Code
  aus dem Modell übernommen.

### Paket A — Community
- **Private Nachrichten** (`nachrichten.php`, nur eingeloggte Mitglieder
  mit Berechtigung `nachrichten` — Admin/Mod/VIP/Member: ja, Gast: nein):
  Posteingang (neueste Nachricht je Gesprächspartner, ungelesene
  markiert), Unterhaltung je Mitglied (`?mit=benutzername`), Nachricht
  schreiben (max. 2000 Zeichen, Link-Sicherheit wie bei der Wall,
  Flood-Schutz 1 Nachricht je 10 Sekunden), gelesen/ungelesen, eigene
  Nachricht löschen, Blockierte können keine Nachricht schicken
  (bestehendes Block-System, beide Richtungen). Neue Nachricht erzeugt
  eine Benachrichtigung (Glocke). Tabelle `private_messages`.
- **Eigene Squad-Seiten** (`squads.php` Liste + Erstellen,
  `squad-detail.php?id=…`): Beschreibung, Mitgliederliste, Squad-Wall
  (eigene Tabelle `squad_posts` — bewusst getrennt von `wall_posts`,
  damit Squad-Beiträge nur auf der Squad-Seite + in „Was ist neu"
  auftauchen und beim Löschen eines Squads sauber mitgelöscht werden),
  Beitreten/Verlassen (Berechtigung `squad_join`), Erstellen durch
  Mitglieder mit `squad_create` (max. Mitglieder einstellbar, 0 =
  unbegrenzt; Leiter kann nicht austreten). Der Admin kann Squads in
  `admin/squad.php` bearbeiten/löschen. Squad-Seite (`squad.php`) und
  Squad-Suche (`squad-suche.php`) verlinken auf die Detailseiten.
  Tabellen `squads`, `squad_memberships`, `squad_posts`. Hinweis: Das
  ist NICHT die Team-Seite `squad.php` (Tabelle `squad_members`, vom
  Admin gepflegt) — die bleibt wie bisher.
- **Punkte mit Leveln/Badges** (`includes/points.php`, Level in
  `admin/punkte.php` konfigurierbar, Standard: Level 1 ab 0, Level 2 ab
  100, Level 3 ab 250, Level 4 ab 500, Level 5 ab 1000; Namen: Neuling,
  Stammgast, Profi, Veteran, Legende): Level-Badge im Profil,
  Mitgliederliste, Wall (Beiträge + Kommentare), Squad-Seiten und
  Top-Punkte-Seite (`punkte.php`, mit Fortschrittsbalken zum nächsten
  Level). Punktevergabe NEU: Wall-Beitrag +5 (vorher +2), Kommentar +2,
  Like erhalten +1 — sonst unverändert (Registrierung +10, Gästebuch
  +5, Feedback +2, Quiz +2 je richtiger Antwort, Shoutbox +1). Keine
  Negativpunkte; Punkte gibt es nur einmal pro Aktion (Einmal-Schutz
  über `ref_key` in `points_log`): Ein Like zurückzunehmen zieht keine
  Punkte ab, erneutes Liken vergibt keine neuen Punkte.
- **„Was ist neu"** (`neuigkeiten.php`, plus Block auf der Startseite
  für eingeloggte Mitglieder): neue Wall-Beiträge von Freunden, neue
  Squad-Beiträge, neue Nachrichten, neue Feedback-Antworten
  (AMA-Antworten auf eigene Fragen + Statusänderungen eigener
  Feedback-Einträge) seit dem letzten Login (`member_prev_login` wird
  beim Login in der Session gespeichert, bevor `last_login` auf JETZT
  gesetzt wird). Einfach, ohne E-Mail.

### Paket B — Admin-Alltag
- **Zentrale Moderations-Queue** (`admin/moderation.php`, auch im
  Dashboard als Stat-Karte + Sidebar-Badge): alle offenen Meldungen,
  ausgeblendete Wall-Beiträge, wartende Gästebuch-Einträge und offenes
  Feedback an einer Stelle, mit Aktionen Freigeben/Ausblenden/Löschen/
  Status setzen, Filter nach Typ/Status. „Mitglied sperren" ist zur
  Mitglieder-Bearbeitung verlinkt. Löschen landet im Audit-Log.
- **Ankündigungs-Leiste** (`admin/ankuendigungen.php`, Tabelle
  `announcements`): eine aktive Ankündigung (Text max. 200 Zeichen,
  optionaler Link, Farbe, Start-/Ende-Datum), oben auf jeder Seite als
  Banner (Frontend + Admin-Panel) — für alle (auch Gäste) oder nur für
  Mitglieder, deaktivierbar. Es kann immer nur eine Ankündigung aktiv
  sein (Aktivieren deaktiviert die anderen).
- **Wartungsmodus** (`admin/einstellungen.php` → Wartungsmodus):
  Schalter an/aus + eigene Wartungs-Nachricht. Panel-Admins kommen
  trotzdem rein, Mitglieder/Gäste sehen nur die Wartungsseite
  (`wartung.php`, HTTP 503), der Admin-Login (`admin/login.php`,
  `admin/login-2fa.php`) bleibt erreichbar. Durchsetzung in
  `includes/config.php` (nicht installiert/CLI/Installer ausgenommen).
- **Export & Backup** (`admin/export.php`, nur Panel-Admins): CSV-Export
  für Mitglieder (OHNE Passwort-Hashes, ohne TOTP-Secrets/Backup-Codes),
  Newsletter-Abonnenten, News und Artikel; Datenbank-Backup als
  SQL-Dump-Download (Struktur per `SHOW CREATE TABLE` + Daten als
  `INSERT`-Statements, per PHP erzeugt — kein mysqldump-Binary).
  **Achtung: Das Backup enthält die Mitglieder-Passwort-Hashes (bcrypt)
  — die Datei sicher aufbewahren (nicht öffentlich ablegen, nicht per
  E-Mail verschicken) und nach dem Herunterladen ggf. löschen.** Exporte
  und Backups landen im Audit-Log.

v6.3 entschlackt das **Menü** (Desktop: Start, Inhalte, Community, Über mich,
Suche, Mein Bereich — der Rest in Dropdowns; Handy: Akkordeons statt 20 Einträge
untereinander; Gäste sehen keine Community-/Mitglieder-Tabs, der Admin-Link
erscheint nur für den Panel-Admin), macht den **Panel-Admin im Mitglieder-Login**
nutzbar (nach Verknüpfung im Admin-Panel unter Mitglieder → „Panel-Admin als
Mitglied\"), bringt **Wall-Videos** (YouTube/Twitch/Vimeo als Embed-Link, kein
Upload), eine **Link-Sicherheit** im Admin-Panel (Blockliste/Allowliste für
Domains, Prüfung bei Wall/Clips/Feedback/Gästebuch, Log der abgelehnten Links),
eine **E-Mail-Sperrliste** (Wegwerf-Domains bei Registrierung und
E-Mail-Änderung blockiert, Log nur mit Domain + SHA-256-Hash),
**Account- und IP-Sperren** (Mitglied sperren/entsperren mit Grund und Datum in
Mitglieder-Verwaltung; IPs sperren unter Community → IP-Sperren — blockiert
Registrierung, Mitglieder-Login und Wall-/Shoutbox-Posten, der Admin-Login ist
nicht betroffen; Treffer-Log), ein **Berechtigungssystem mit Gruppen**
(Admin/Moderator/VIP/Member + Systemgruppen Gast/Gesperrt; Gruppen und
Berechtigungs-Matrix unter Community → Gruppen/Berechtigungen; Profil-Badge
neben dem Namen auf Profil, Mitgliederliste, Wall, Shoutbox, Gästebuch und
Feedback; neue Mitglieder bekommen die Standardgruppe Member; Mod bekommt
Moderations-Rechte im Frontend, aber KEINEN Admin-Panel-Zugang — der läuft
weiter über die separate users-Tabelle), **Wall-Kommentare** (max. 500 Zeichen,
Link-Sicherheit wie bei Beiträgen, älteste zuerst, likebar, eigene löschen,
Mod/Admin fremde löschen), eine **Benachrichtigungs-Glocke** im Header
(Zähler, Dropdown mit den neuesten 5, „Alle als gelesen", Seite
notifications.php, Zähler-Polling alle 60 s — keine E-Mails, kein Push;
erzeugt bei Freundschaftsanfrage/-annahme, Wall-Like/-Repost/-Kommentar,
Kommentar-Like, AMA-Antwort und Feedback-Statusänderung), **Bilder-Upload in
der Wall** (JPG/PNG/GIF/WebP, max. 2 MB, zufälliger Dateiname nach
uploads/wall/, MIME-Prüfung per getimagesize, .htaccess schaltet PHP im
Ordner ab — keine SVG/HTML/PHP; Lightbox per eigenem JS/CSS; Löschen des
Beitrags löscht auch die Datei; der Installer prüft im System-Check, ob
uploads/wall/ schreibbar ist) und eine **Profil-Galerie** (auf profil.php und
mein-profil.php, live aus den Wall-Beiträgen des Mitglieds abgeleitet —
hochgeladene Bilder plus Bild-URLs, aber nur von nach der Link-Sicherheit
erlaubten Domains; keine eigene Tabelle, kein eigener Upload; Raster 3
Spalten Desktop / 2 Handy, Lightbox, Datum + „Zum Beitrag"; gelöschte oder
ausgeblendete Beiträge verschwinden automatisch; Gäste und gesperrte
Mitglieder sehen keine Galerie; wer keine Bilder posten darf, erzeugt auch
keine Galerie-Bilder). Die E-Mail ist bei der Registrierung Pflicht — es wird
aber **keine Bestätigungs-Mail** verschickt, man kann sich direkt nach der
Registrierung einloggen.
**Update von v6.3 auf v6.4:** Dateien drüberkopieren (eigene
`includes/config.php` NICHT überschreiben), dann `install/?repair=1`
aufrufen — der Installer legt die neuen Spalten (`users`/`members`:
`totp_secret`, `totp_enabled`, `totp_backup_codes`) und die neuen Tabellen
`login_attempts`, `login_history`, `user_sessions`, `admin_audit_log`,
`flood_log` selbst an und setzt `site_version` = `6.4` — insgesamt
48 Tabellen (alte Daten bleiben, kein manueller Import nötig). Alternativ
nur `migrate-v6.3-to-v6.4.sql` importieren. **Nach dem Update unbedingt:
2FA im Admin-Panel unter System → Sicherheit einrichten** (Admin-Login →
Secret in der Authenticator-App eintragen → Code bestätigen → 10
Backup-Codes sicher aufbewahren). Bis 2FA eingerichtet ist, funktioniert
der Admin-Login weiter mit Passwort, das Dashboard zeigt aber eine
deutliche Warnung.
v6.4 ist das **Sicherheits-Update**: **2FA (TOTP, RFC 6238)** für den Admin
(Pflicht — einrichten unter System → Sicherheit) und optional für Mitglieder
(Mein Profil → Zwei-Faktor, Seite `zwei-faktor.php`); TOTP ist komplett in
PHP selbst implementiert (HMAC-SHA1, Base32-Secret, 30-Sekunden-Fenster,
±1 Schritt Toleranz, `otpauth://`-URL zum Kopieren) — kein externer Dienst,
keine externe Lib, **kein QR-Code** (bräuchte eine externe Lib — stattdessen
Secret-Text + otpauth-URL zur manuellen Eingabe in der Authenticator-App);
dazu **10 Backup-Codes** (nur als Hash in der DB, einmal verwendbar, werden
beim Einrichten einmalig angezeigt). **Login-Sperre gegen Raten:** nach
5 Fehlversuchen in 15 Minuten (Benutzername ODER IP) ist der Login (Admin
UND Mitglieder) für 15 Minuten gesperrt („Zu viele Fehlversuche, bitte in
15 Minuten erneut versuchen.“); der Zähler wird bei erfolgreichem Login
zurückgesetzt, der Admin kann Sperren unter System → Sicherheit aufheben.
**Mathe-Captcha bei der Registrierung** (z. B. „3 + 4 = ?“, serverseitig
geprüft, Session-basiert, kein externer Dienst). **Sitzungen &
Login-Verlauf:** jede Anmeldung legt einen Eintrag in `user_sessions` an
(IP, Browser, letzter Login, „Diese Sitzung“), Logout löscht ihn,
Sitzungen ohne Aktivität werden nach 30 Tagen bereinigt; Mitglieder sehen
ihre Sitzungen unter Mein Profil und können mit „Alle anderen Sitzungen
abmelden“ alle anderen Sitzungen widerrufen (die betroffenen Browser
werden beim nächsten Aufruf ausgeloggt); der Admin sieht die letzten
Logins unter System → Sicherheit (Filter: Admin/Mitglied,
erfolgreich/fehlgeschlagen). **Audit-Log:** alle wichtigen Admin-Aktionen
(Login/Logout, Mitglied sperren/entsperren, Gruppe ändern, Berechtigung
ändern, Einstellungen ändern, Beitrag/Gästebuch/Feedback löschen,
Link-/E-Mail-/IP-Sperrliste ändern, 2FA ein-/ausschalten, Passwort ändern)
landen in `admin_audit_log` und sind unter System → Audit-Log mit Filter
(Admin, Aktion, Datum), Suche und Paginierung einsehbar. **Passwort-Regeln
(zentral, `includes/security.php`):** mind. 8 Zeichen, mind. 1 Buchstabe +
1 Zahl — gilt bei Registrierung, Passwort-Änderung, Passwort-Reset und im
Installer für das Admin-Passwort (die Demo-Passwörter aus der README
erfüllen die Regel weiterhin); dazu eine einfache Passwort-Stärke-Anzeige
im Formular (JS, ohne Lib). **Flood-Schutz:** Wall/Shoutbox/Feedback/
Gästebuch max. 1 Beitrag je 10 Sekunden je Mitglied, Registrierung max.
3 pro Stunde je IP — bei Überschreitung eine klare Fehlermeldung, kein
harter Ban. **Security-Header & Upload-Härtung:** `X-Content-Type-Options:
nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`,
`Permissions-Policy` und eine CSP-Basis werden von PHP
(`includes/config.php` → `includes/security.php`) und zusätzlich von der
`.htaccess` gesetzt. Die CSP erlaubt eigene CSS/JS/Bilder, https-Bilder
sowie YouTube-/Twitch-/Vimeo-Embeds; `unsafe-inline` ist bewusst drin,
weil die Templates Inline-Styles und `onsubmit`-Bestätigungen nutzen —
ohne wäre die Seite kaputt (eine strengere CSP bräuchte erst ein
Refactoring aller Inline-Handler). `uploads/` und `uploads/wall/` haben
eine `.htaccess`, die PHP-Ausführung abschaltet und alle Endungen außer
Bildern sperrt. Das Dashboard warnt außerdem, wenn 2FA für den Admin
nicht aktiviert ist, und wenn das Admin-Passwort noch dem Demo-Seed-Hash
aus `database.sql` entspricht (nur Hash-Vergleich, kein Klartext-Passwort
im Code — der Installer legt nie einen Admin mit diesem Hash an; die
Warnung greift nur, falls der Demo-Hash von Hand auf einen Admin kopiert
wurde). Alle v6.3-Sicherheiten bleiben: Passwort-Hash, Prepared Statements,
CSRF, Link-Sicherheit, E-Mail-Sperrliste, Account-/IP-Sperren, Gruppen/
Berechtigungen, Mitglieder-Bereiche nur nach Login, Installer-Sperre.
**Update von v6.2 auf v6.3:** Dateien drüberkopieren (eigene
`includes/config.php` NICHT überschreiben), dann `install/?repair=1`
aufrufen — der Installer legt die neuen Spalten (`wall_posts.video_url`,
`wall_posts.image_path`, `members.banned_reason/banned_at/banned_by_admin_id`,
`members.group_id`) und die neuen Tabellen `link_domains`, `link_blocks`,
`email_blocklist`, `email_blocks_log`, `banned_ips`, `ip_ban_hits`,
`member_groups`, `group_permissions`, `wall_comments`, `wall_comment_likes`,
`notifications` selbst an, mappt bestehende Mitglieder auf Gruppen (role
admin → Admin, moderator → Mod, sonst Member) und setzt `site_version` =
`6.3` — insgesamt 43 Tabellen (alte Daten bleiben, kein manueller Import
nötig). Alternativ nur `migrate-v6.2-to-v6.3.sql` importieren. Alle Menü-Links
und Seiten-URLs bleiben wie bisher erreichbar; der Newsletter ist kein
Haupt-Menüpunkt mehr (nur noch Footer + Startseite, `newsletter.php` bleibt
erreichbar). Hinweis: Der Squad ist eine vom Admin gepflegte Team-Seite
(admin/squad.php) — die Rechte squad_create/squad_join sind für künftige
Frontend-Aktionen hinterlegt, es gibt (noch) keine
Frontend-Erstellung/Beitritt. Kommentar-Likes sind eingebaut
(`wall_comment_likes`). Entsperren eines Mitglieds setzt den Status auf
„aktiv" und löscht Grund und Sperr-Datum (kein Sperr-Verlauf).
v6.2 behebt den **Installer-Fehler „0/32 Tabellen angelegt"** aus v6.1:
Dort lief der Import stillschweigend über 0 Anweisungen, wenn
`database.sql` auf dem Server fehlte, leer oder nicht lesbar war
(z. B. unvollständig hochgeladen) — `file_get_contents()` lieferte
dann `false`/leer, der Import-Loop hatte 0 Fehler UND 0 Erfolge,
und erst die Tabellen-Prüfung meldete „0/32" ohne jede Ursache.
Reproduziert (PHP 8.3, MariaDB 10.11): fehlende/leere `database.sql`
= exakt 0/32 bei 0 Fehlern; mit intakter Datei und CREATE TABLE-Recht
= 32/32; ohne CREATE TABLE-Recht dagegen 58 fehlgeschlagene
Anweisungen mit echtem MySQL-Fehler „1142 CREATE command denied".
v6.2 prüft `database.sql` VOR dem Import (fehlt/leer = sofortige,
klare Meldung statt 0/32), führt Statements ohne Kommentar-Header
aus, testet die CREATE TABLE-Rechte schon in Schritt 3, legt nach
dem Import alle Tabellen noch einmal per CREATE TABLE IF NOT EXISTS
an (Sicherheitsnetz) und prüft sie über INFORMATION_SCHEMA.
**Es muss nichts von Hand importiert werden — der Installer erledigt
alles.** Wer in Schritt 3 eine Rechte-Meldung bekommt, muss nur im
Hoster-Panel dem DB-Benutzer das CREATE TABLE-Recht auf die
Datenbank geben.
v6.1 behebt einen **Fehler im v6-Installer**: Der Installer führte die Zeilen
`CREATE DATABASE rusher_website` / `USE rusher_website` aus `database.sql`
aus (die Klassifizierung griff wegen eines führenden Zeilenumbruchs nach
den Kommentaren nicht) und legte dadurch alle Tabellen in der Datenbank
`rusher_website` an statt in der eingetragenen Datenbank (z. B. `muse`) —
der Admin-INSERT schlug dann mit `Table 'muse.users' doesn't exist` fehl.
v6.1 entfernt diese Zeilen beim Import, benutzt immer nur die eingetragene
Datenbank, funktioniert auch **ohne CREATE DATABASE-Recht** (wenn die
Datenbank schon existiert, z. B. vom Hoster angelegt), prüft nach dem
Import alle Tabellen und bietet bei abgebrochenen Installationen einen
**Reparatur-Modus** an.
v6 erweitert v5 um einen **WordPress-artigen Seiten-Installer** (`install/`,
5 Schritte, System-Check, Datenbank-Test, Admin-Anlage, Demo-Inhalte optional)
sowie die passende **Weiterleitung zum Installer** bei nicht installierter Seite,
Tabellen-Präfix-Unterstützung und `migrate-v5-to-v6.sql` für bestehende
Installationen.
v5 erweitert v4 um ein **komplett neu gestaltetes Admin-Panel** (Sidebar,
Topbar, Statistik-Dashboard mit eigenen Canvas-Diagrammen, Moderations-Queue),
die **Community-Wall** (Beiträge, Likes, Reposts, Hashtags), das
**Feedback-Board**, **Profil-AMA** (Fragen & Antworten), eine **Profilbesucher-Liste**,
den **Clips-Feed** (nur Link-Liste, kein Upload) — und eine konsequente
**Privatsphäre auch in der Navigation**: Gäste sehen keine Tabs/Links zu
Mitglieder-Bereichen (serverseitig in PHP, nicht nur per CSS versteckt).
v4 erweitert v3 um **Privatsphäre (Login-Pflicht für Mitglieder-Inhalte)**,
einen **CSS-Fix für Handy-Chrome** (BASE_URL + `?v=4`), eine **HTTPS-Weiterleitung**
und Primetime-Features (Freunde, Blockieren/Melden, Shoutbox, Punkte, Squad-Suche).
v3 erweitert v2 um ein vollständiges **Mitglieder-System** (Registrierung,
Login, Profile, Rollen, Favoriten, Passwort-Reset), Gästebuch-Moderation
durch Moderatoren, Online-Status und Mitglieder-Verwaltung im Admin-Panel.
Ideen dafür stammen aus den Dateinamen eines anderen Projekts
(test.srv-src.de) — dessen Code wurde **nicht** kopiert, alles in v3 ist
frisch in PHP/MySQL/CSS/JS geschrieben.

**Tech-Stack — nur das:** PHP 8 (ohne Framework, ohne Composer),
MySQL (PDO, Prepared Statements), CSS, JavaScript.
Kein Node, kein Framework, keine externen CSS-/JS-Bibliotheken.

## Installation (XAMPP / LAMP)

**Neuinstallation — per Installer (empfohlen, wie bei WordPress):**
1. Projektordner in das Webverzeichnis kopieren, z. B. `htdocs/rusher-website`
   (XAMPP) oder `/var/www/html/rusher-website` (LAMP). Eine Datenbank muss
   noch nicht existieren — der Installer legt sie an, wenn der DB-Benutzer
   das Recht `CREATE DATABASE` hat. **Wenn dein Hoster die Datenbank schon
   angelegt hat (z. B. mit dem Namen `muse`), trage im Installer genau
   diesen Namen ein** — der Installer benutzt sie dann einfach, ohne
   eine andere Datenbank anzulegen und ohne CREATE DATABASE-Recht.
2. Im Browser öffnen: `http://localhost/rusher-website/` — die Seite leitet
   automatisch auf `install/` weiter, solange sie nicht installiert ist.
3. Installer durchlaufen (5 Schritte, alles auf Deutsch):
   - **Schritt 1 — Willkommen:** Was der Installer macht, Voraussetzungen.
     Ist die Seite schon installiert, steht hier „Bereits installiert".
   - **Schritt 2 — System-Check:** PHP ≥ 8.0, PDO, pdo_mysql, JSON, Session,
     Schreibrechte für `includes/config.php`, `cache/` und `storage/`.
     SimpleXML und mbstring sind nur Warnungen (für RSS bzw. mit Polyfill).
     Weiter geht es nur, wenn alle Pflicht-Checks grün sind.
   - **Schritt 3 — Datenbank:** Host (Standard `localhost`), Datenbank-Name,
     Benutzer, Passwort, optionaler **Tabellen-Präfix** (z. B. `r2510_` —
     praktisch, wenn mehrere Seiten eine Datenbank teilen). Button
     „Verbindung testen" prüft die Verbindung per AJAX, ohne die Seite neu
     zu laden — und ob die eingetragene Datenbank schon existiert und
     erreichbar ist. **Neu in v6.2:** Der Test legt eine temporäre
     Test-Tabelle an (und löscht sie wieder) und prüft so, ob der
     DB-Benutzer in dieser Datenbank Tabellen anlegen darf. Fehlt das
     Recht, meldet Schritt 3 sofort den echten MySQL-Fehler — statt
     erst in Schritt 5 mit 0/32 Tabellen dazustehen. Der Installer benutzt
     immer nur die hier eingetragene Datenbank (keine andere!) und importiert
     danach `database.sql` (mit Präfix, falls gesetzt). Vor dem Import
     prüft er, ob `database.sql` vollständig vorhanden ist; nach dem Import
     legt er alle Tabellen noch einmal per CREATE TABLE IF NOT EXISTS an
     (Sicherheitsnetz) und prüft sie über INFORMATION_SCHEMA.
   - **Schritt 4 — Seite & Admin:** Seitentitel, Seiten-Beschreibung,
     Admin-Benutzername, Admin-E-Mail, Admin-Passwort (mind. 8 Zeichen,
     mit Bestätigung) und die Checkbox **„Demo-Inhalte anlegen"**
     (Standard an: Projekte/Artikel/Demo-Mitglieder aus `database.sql`;
     aus: nur leere Tabellen + Admin).
   - **Schritt 5 — Installation:** Tabellen anlegen, Einstellungen
     speichern, Admin anlegen (`password_hash`), Demo-Inhalte optional —
     danach **„Fertig!"** mit Links zur Startseite und zum Admin-Panel.
     Schlägt Schritt 5 fehl (z. B. Tabellen fehlen), wird keine Sperrdatei
     angelegt und der Installer zeigt genau an, welches Statement
     fehlschlug und welche Tabellen fehlen. Wenn `includes/config.php`
     schon geschrieben wurde, aber keine Sperrdatei existiert, bietet
     der Installer beim nächsten Aufruf **„Installation fortsetzen /
     Tabellen erneut anlegen"** an (Reparatur-Modus).
4. Nach der Installation: Ordner `install/` löschen (oder umbenennen).
   Auch ohne Löschen ist er gesperrt: Sobald `storage/installed.lock`
   existiert, zeigt `install/` nur noch „Bereits installiert" an. Für eine
   Neuinstallation die Sperrdatei löschen (und `includes/config.php`
   zurücksetzen) — siehe Sicherheitshinweise unten.
   Admin-Panel: `http://localhost/rusher-website/admin/`

**Neuinstallation — manuell: wird nicht mehr angeboten.**
Alles erledigt der Installer (siehe oben) — kein phpMyAdmin, kein
`mysql`-Import, keine SQL-Datei von Hand. Wer den Installer nicht
nutzen will, kann `includes/config.example.php` nach
`includes/config.php` kopieren, die Zugangsdaten eintragen,
`INSTALLED` auf `true` setzen und eine leere
`storage/installed.lock` anlegen — die Tabellen legt dann aber
trotzdem der Installer an (`install/?repair=1` aufrufen).

**Wenn die Installation mit „0/32 Tabellen" fehlschlägt:**
1. **Meldung „database.sql fehlt/leer":** Das v6.2-Paket wurde nicht
   vollständig hochgeladen. Alle Dateien erneut hochladen, inkl.
   `database.sql` im Hauptordner der Seite (ca. 29 KB, muss
   `CREATE TABLE` enthalten). Danach den Installer erneut starten.
2. **Meldung „keine Tabellen anlegen darf" (Schritt 3 oder 5):**
   Im Hoster-Panel dem eingetragenen DB-Benutzer das Recht
   `CREATE TABLE` (am besten auch `ALTER`, `INDEX`, `DROP`) auf
   die eingetragene Datenbank geben — z. B. auf `muse`. Danach den
   Installer erneut starten. Es muss nichts importiert werden.
3. **Abgebrochene Installation fortsetzen:** `install/` aufrufen —
   der Installer bietet „Installation fortsetzen / Tabellen erneut
   anlegen" an (Reparatur-Modus, legt fehlende Tabellen neu an,
   vorhandene bleiben erhalten).

**Update von v2 auf v3:**
1. Neue Dateien über die v2-Dateien kopieren (alle Dateien, inkl. `admin/`,
   `includes/`, neue Frontend-Seiten, `assets/`).
2. Nur die neuen Tabellen/Spalten anlegen (alte Daten bleiben):
   `mysql -u root -p rusher_website < migrate-v2-to-v3.sql`
   (Alternativ: `database.sql` komplett neu importieren — dann gehen
   v2-Inhalte verloren, Seeds werden neu angelegt.)
3. Die Demo-Mitglieder aus der Migration sind standardmäßig auskommentiert.
   Wer sie braucht, entfernt die Kommentarzeichen im Seed-Block von
   `migrate-v2-to-v3.sql` vor dem Import (Passwort: `demo12345`).

**Update von v3 auf v4:**
1. Neue Dateien über die v3-Dateien kopieren (alle Dateien, inkl. `admin/`,
   `includes/`, neue Frontend-Seiten `freunde.php`, `melden.php`,
   `shoutbox.php`, `punkte.php`, `squad-suche.php`, `assets/`).
2. Nur die neuen Tabellen/Spalten anlegen (alte Daten bleiben):
   `mysql -u root -p rusher_website < migrate-v3-to-v4.sql`
   Bestehende Mitglieder behalten ihre Sichtbarkeit (`is_public = 0` wird
   zu `profile_visibility = 'private'`) und bekommen 10 Startpunkte.
   Die Migration stellt außerdem die konkreten Links ein (GitHub-Profil
   `github.com/rusher2510`, Twitch-Kanal `twitch.tv/Rusher2510_`).
3. Danach im Browser einmal hart neu laden (Strg+F5) oder einfach die Seite
   öffnen — alle CSS/JS-Links tragen jetzt `?v=4`, der Browser lädt neu.
4. `.htaccess` leitet jetzt HTTP → HTTPS weiter (außer localhost). Auf
   Servern ohne HTTPS muss die Weiterleitung in der `.htaccess` auskommentiert
   werden, sonst ist die Seite nicht erreichbar.

**Update von v6.1 auf v6.2 (ohne manuellen Import):**
1. Neue Dateien über die v6.1-Dateien kopieren (alle Dateien, inkl. `install/`,
   `includes/`, neue Frontend-Seiten, `assets/`). Die eigene
   `includes/config.php` **nicht** überschreiben.
2. Im Browser `install/?repair=1` aufrufen — der Installer legt fehlende
   Tabellen selbst an und setzt `site_version` = `6.2` (alte Daten bleiben,
   keine neuen Tabellen). Die Datei `migrate-v6.1-to-v6.2.sql` liegt nur
   bei, sie wird für das Update nicht gebraucht.
3. Danach im Browser einmal hart neu laden (Strg+F5) — alle CSS/JS-Links
   tragen jetzt `?v=6.2`.
   **Wer mit v6.1 eine fehlgeschlagene Installation hatte („0/32 Tabellen"):**
   v6.2-Dateien drüberkopieren, dann `install/` aufrufen — der Installer
   bietet „Installation fortsetzen / Tabellen erneut anlegen" an. Vorher
   prüfen: Liegt `database.sql` vollständig im Hauptordner? Hat der
   DB-Benutzer CREATE TABLE-Recht auf die eingetragene Datenbank
   (z. B. `muse`)? Beides meldet der Installer jetzt selbst, bevor er
   Tabellen anlegt. Falls Tabellen in einer falschen Datenbank
   (z. B. `rusher_website`) gelandet sind, diese leere Datenbank im
   Hoster-Panel löschen; in der richtigen Datenbank (`muse`) ggf.
   unvollständige Tabellen löschen oder einfach den Reparatur-Modus
   laufen lassen (er legt fehlende Tabellen per
   `CREATE TABLE IF NOT EXISTS` neu an).
   Alternativ ganz von vorn: `storage/installed.lock` und
   `includes/config.php` löschen, Tabellen in der Datenbank leeren,
   dann den Installer ab Schritt 1 durchlaufen.

**Update von v5 auf v6:**
1. Neue Dateien über die v5-Dateien kopieren (alle Dateien, inkl. `install/`,
   `includes/`, neue Frontend-Seiten, `assets/`). Die eigene
   `includes/config.php` **nicht** überschreiben — die Vorlage liegt als
   `includes/config.example.php` bei.
2. Nur die Versionsnummer setzen (alte Daten bleiben, keine neuen Tabellen):
   `mysql -u root -p rusher_website < migrate-v5-to-v6.sql`
   Die Migration setzt nur `site_version` = `6`.
3. Danach im Browser einmal hart neu laden (Strg+F5) oder einfach die Seite
   öffnen — alle CSS/JS-Links tragen jetzt `?v=6`, der Browser lädt neu.
   Wer v5 noch nicht installiert hat, nutzt direkt den Installer
   (siehe oben) — eine Migration ist dann nicht nötig.
   Wer v6 frisch installiert und danach `install/` löscht, braucht die
   Migration ebenfalls nicht.

**Update von v4 auf v5:**
1. Neue Dateien über die v4-Dateien kopieren (alle Dateien, inkl. `admin/`,
   `includes/`, neue Frontend-Seiten `wall.php`, `feedback.php`, `clips.php`,
   `assets/`). Die alten `admin_nav.php` gibt es nicht mehr — sie wurde durch
   `includes/admin_layout.php` (Sidebar + Topbar) ersetzt; die Datei kann
   gelöscht werden.
2. Nur die neuen Tabellen/Spalten anlegen (alte Daten bleiben):
   `mysql -u root -p rusher_website < migrate-v4-to-v5.sql`
   Neu: `wall_posts`, `wall_likes`, `wall_reposts`, `feedback_posts`,
   `feedback_likes`, `profile_questions`, `profile_visitors`, `clips`;
   Meldungs-Typen erweitert (`wall`, `feedback`, `frage`); Einstellung
   `site_version` = `5`. Keine Admin-Tabellen nötig — das Admin-Panel wurde
   nur neu gestaltet, die Daten bleiben wie in v4.
3. Danach im Browser einmal hart neu laden (Strg+F5) oder einfach die Seite
   öffnen — alle CSS/JS-Links tragen jetzt `?v=5`, der Browser lädt neu.

## Logins (Demo)

### Admin-Login (Admin-Panel, Tabelle `users`)
- **Benutzer:** `admin`
- **Passwort:** `changeme123`
- **Bitte sofort ändern:** Admin-Panel → Benutzer → Passwort ändern.
  Nach 5 Fehlversuchen sperrt der Login für 5 Minuten.

### Mitglieder-Login (Community, Tabelle `members`)
Alle Demo-Mitglieder haben das Passwort **`demo12345`**:

| Benutzername | Anzeige-Name | Rolle | E-Mail |
|---|---|---|---|
| `pixelpal` | PixelPal | Moderator | pixelpal@beispiel.de |
| `codekatze` | CodeKatze | Mitglied | codekatze@beispiel.de |
| `nachtfalke` | NachtFalke | Mitglied | nachtfalke@beispiel.de |
| `streamqueen` | StreamQueen | Mitglied | streamqueen@beispiel.de |

**Wichtig — Admin vs. Mitglieder-Login (getrennte Systeme):**
- Admins stehen in der Tabelle `users` und loggen sich unter
  `admin/login.php` ein. Mitglieder stehen in der Tabelle `members` und
  loggen sich unter `login.php` ein.
- Ein Admin kann sich **nicht** als Mitglied einloggen (und umgekehrt),
  außer er hat zusätzlich einen eigenen Member-Account.
- Die Mitglieder-Rolle `admin` in der Tabelle `members` ist **kein**
  Admin-Panel-Zugang — sie schaltet nur Moderations-Rechte im Frontend frei
  (Gästebuch freigeben), genau wie die Rolle `moderator`.
- Gesperrte Mitglieder (`status = 'banned'`) können sich nicht einloggen,
  und ihr Profil ist nicht sichtbar.

## Struktur (v3)

```
index.php (Stories-Leiste, neueste Artikel, nächstes Event,
           NEU: Neueste-Mitglieder-Widget + Mitglieder-Statistik),
ueber-mich.php, projekte.php, streams.php, news.php
artikel.php, artikel-detail.php, quiz.php, squad.php, gaestebuch.php,
faq.php, events.php, suche.php, newsletter.php
NEU: registrieren.php, login.php, logout.php, mitglieder.php,
     profil.php?user=NAME, profil-bearbeiten.php, mein-profil.php,
     passwort-vergessen.php, passwort-zuruecksetzen.php?token=...,
     favoriten-toggle.php (POST-Endpunkt für ♥-Buttons)
includes/  config.php, db.php (PDO), functions.php, auth.php (Admin),
           NEU: member_auth.php (Mitglieder-Session, Rollen-Helfer,
           last_activity-Update), header.php, footer.php, admin_nav.php
admin/     login.php, index.php (Dashboard, NEU: Mitglieder-Zähler),
           NEU: mitglieder.php, mitglied-bearbeiten.php,
           artikel.php, artikel-bearbeiten.php, quiz.php, quiz-fragen.php,
           squad.php, squad-bearbeiten.php, gaestebuch.php (Moderation),
           faq.php, faq-bearbeiten.php, events.php, events-bearbeiten.php,
           stories.php, stories-bearbeiten.php, newsletter.php,
           newsletter-export.php (CSV), projekte.php,
           projekt-bearbeiten.php, news.php, feeds.php, links.php,
           einstellungen.php, benutzer.php, logout.php
assets/css/style.css (inkl. Hell/Dunkel-Theme, NEU: Avatar, Rollen-Badges,
           Paginierung, Favoriten-Buttons), assets/css/admin.css
assets/js/ app.js (Menü, Filter, Theme), admin.js
database.sql (v1 + v2 + v3, alle 18 Tabellen + Seeds),
migrate-v1-to-v2.sql, NEU: migrate-v2-to-v3.sql, README.md, .htaccess
cache/     wird automatisch angelegt (RSS-Cache, 30 Minuten, per .htaccess gesperrt)
```

## Neue Funktionen in v3

- **Mitglieder-System:** Registrierung (`registrieren.php`) mit serverseitiger
  Validierung (Benutzername 3–20 Zeichen, nur Buchstaben/Zahlen/`_`/`-`,
  gültige + einmalige E-Mail, Passwort mind. 8 Zeichen + Bestätigung),
  Passwörter nur als `password_hash`, CSRF-Token, nach Registrierung
  automatisch eingeloggt mit Willkommensseite (`mein-profil.php?welcome=1`).
- **Mitglieder-Login/Logout:** `login.php` / `logout.php`, getrennt vom
  Admin-Login. Session-Regenerierung nach Login, Brute-Force-Sperre wie
  beim Admin (5 Fehlversuche → 5 Min.), generische Fehlermeldung ohne zu
  verraten, ob Name oder Passwort falsch war.
- **Mitgliederliste:** `mitglieder.php` — Suche nach Name, Filter nach Rolle,
  Sortierung (neueste / Name A–Z), Paginierung (12 pro Seite), Avatar-
  Initialen, Anzeige-Name, Rolle, Beitrittsdatum, „zuletzt online"
  (`last_login` / `last_activity`). Nur aktive, öffentliche Profile.
- **Profile:** `profil.php?user=NAME` — Avatar-Initialen (oder Avatar-URL),
  Bio, Lieblingsspiel, Links (Twitch/YouTube/Discord/GitHub, optional),
  Beitrittsdatum, Anzahl Gästebuch-Einträge, Rolle-Badge, Profilbesucher-
  Zähler. 404 bei unbekanntem, gesperrtem oder verstecktem Profil
  (Ausnahme: der Inhaber selbst sieht sein verstecktes Profil mit Hinweis).
- **Profil bearbeiten:** `profil-bearbeiten.php` — Anzeige-Name, Bio,
  Lieblingsspiel, Links, Avatar-URL (nur http(s) + Bild-Endung, kein
  Datei-Upload), Profil-Sichtbarkeit (öffentlich/versteckt), Passwort ändern
  (altes Passwort nötig), E-Mail ändern (Eindeutigkeit geprüft).
- **Mein Profil:** `mein-profil.php` — Übersicht (Willkommen, eigene Daten,
  Link zum Bearbeiten, eigene Merkliste, Link zum Gästebuch).
- **Passwort vergessen:** `passwort-vergessen.php` — Token-Version, Token
  als SHA-256-Hash in `password_resets`, Ablauf 1 Stunde, nach dem
  Zurücksetzen verbraucht/gelöscht. **Kein echter Mailversand:** Der
  Reset-Link wird nach der Anfrage auf der Seite angezeigt (Demo-Hinweis).
  Im Produktivbetrieb muss der Link serverseitig per E-Mail verschickt
  werden (z. B. mit `mail()` / SMTP in `passwort-vergessen.php` an die
  Stelle, an der `$resetLink` gesetzt wird).
- **Mitglieder-Rollen:** `member`, `moderator`, `admin` (in der DB, Admin
  kann die Rolle ändern). Moderatoren dürfen das Gästebuch moderieren:
  Eingeloggt als Mitglied mit Rolle `moderator`/`admin` sieht man im
  Gästebuch die wartenden Einträge mit Freigabe-Button.
- **Gästebuch mit Mitglied verknüpft:** Eingeloggte Mitglieder schreiben
  mit ihrem Profil-Namen (`member_id` in `guestbook`), Gäste weiterhin
  als Gast möglich.
- **Favoriten/Merken:** Eingeloggte Mitglieder merken Artikel und Projekte
  (Tabelle `member_favorites`, ♥-Button per Formular auf Artikel- und
  Projektseiten, eigene Merkliste auf `mein-profil.php`).
- **Online-Status / Statistik:** Dashboard-Zähler (Mitglieder gesamt, neu
  diese Woche, gesperrte, online in den letzten 15 Min. über
  `last_activity`), Startseiten-Widget „Neueste Mitglieder".
- **Profilbesucher:** Zähler `profile_views` in `members` — nur eine Zahl,
  kein Tracking über Dritte. Zählt nur, wenn der Besucher nicht der
  Profilinhaber ist.
- **Admin-Verwaltung:** `admin/mitglieder.php` (Liste mit Suche/Filter
  Rolle/Status, Paginierung, Spalten Name/E-Mail/Rolle/Status/Beitritt/
  zuletzt online), `admin/mitglied-bearbeiten.php` (Daten bearbeiten, Rolle
  ändern, Status aktiv/gesperrt, Passwort zurücksetzen mit einmalig
  angezeigtem Temporär-Passwort, Mitglied löschen mit Bestätigung).
  **Löschen:** Favoriten und Reset-Links werden mitgelöscht,
  Gästebuch-Einträge bleiben als Gast-Einträge mit dem alten Namen erhalten
  (`member_id` wird auf NULL gesetzt).
- **Navigation:** Header/Footer verlinken je nach Login-Status auf
  Mitgliederliste, Login/Registrieren bzw. Mein Profil/Logout.

## Neue Funktionen in v2

- **Artikel / Blog:** Liste mit Kategorie-Filter + Detailseite per Slug,
  im Admin anlegen/bearbeiten (Slug automatisch, Duplikate mit -2/-3).
- **Quiz:** Spielbare Fragen aus der DB (eine pro Schritt, Ergebnis-Seite
  mit Auswertung), Fragen im Admin pflegbar.
- **Squad:** Teammitglieder mit Rolle, Spiel und Link, im Admin pflegbar.
- **Gästebuch:** Besucher schreiben Einträge, die erst nach Admin-Freigabe
  sichtbar sind; Moderation im Admin (Freigeben/Sperren/Löschen).
- **FAQ:** Fragen/Antworten aus der DB, aufklappbar, im Admin pflegbar.
- **Events & Gewinnspiele:** Events mit Datum/Ort, Gewinnspiel-Anmeldung
  (Name + E-Mail, in DB gespeichert), Teilnahmen-Zähler im Admin.
- **Suche:** Volltextsuche über Projekte, Artikel und FAQ.
- **Stories-Leiste:** Kleine Story-Karten oben auf der Startseite, aus der DB.
- **Newsletter:** Anmeldung über Formular, Abonnenten-Liste + CSV-Export
  im Admin (kein Double-Opt-in, nur Speichern + Bestätigung).
- **Theme & SEO:** Hell/Dunkel-Umschalter (localStorage, flackerfrei per
  Inline-Script im Head), Meta-Description + Open-Graph aus den Settings
  (Einstellungen → SEO-Beschreibung, je Artikel eigene Description).
- **Dashboard:** Zähler für alle neuen Bereiche + offene Gästebuch-Einträge.

## Funktionen (aus v1)

- **Frontend:** Alle Inhalte kommen aus MySQL. Projekte mit
  Kategorie-Filter (JS), Streams mit Links aus der DB, News aus eigenen
  Beiträgen + RSS-/Atom-Feeds (SimpleXML, 30-Min-Cache, Fallback-Meldung
  wenn kein Feed erreichbar).
- **Admin:** Login mit Session + `password_verify`, Dashboard mit
  Statistiken, CRUD für Projekte, News, RSS-Feeds und Links, Einstellungen
  (Seitentitel, SEO-Beschreibung, Hero, Über-mich, URLs), Passwort ändern.
- **Sicherheit:** Prepared Statements, `htmlspecialchars` bei Ausgaben,
  CSRF-Token bei allen Formularen, `password_hash`/`password_verify`,
  Session-Cookies mit `HttpOnly`.

## Neue Tabellen in v3

| Tabelle | Zweck |
|---|---|
| `members` | Mitglieder (Login, Profil, Rolle, Status, Sichtbarkeit, `last_login`/`last_activity`, `profile_views`) |
| `member_favorites` | Merkliste: Mitglied ↔ Artikel/Projekt (eindeutig pro Kombination) |
| `password_resets` | Passwort-Reset-Tokens (nur SHA-256-Hash, Ablauf 1 Std.) |
| `guestbook.member_id` | Neue Spalte: Verknüpfung Gästebuch-Eintrag ↔ Mitglied (NULL = Gast) |

## Sicherheitshinweise

- Demo-Passwörter sofort ändern (`admin`/`changeme123`,
  Demo-Mitglieder/`demo12345`), `display_errors` in `config.php` im
  Produktivbetrieb auf `0` setzen.
- **Installer:** Nach der Installation den Ordner `install/` löschen (auch
  wenn er sich selbst sperrt). Für eine Neuinstallation nur die Sperrdatei
  `storage/installed.lock` löschen und `includes/config.php` auf den
  Platzhalter-Stand zurücksetzen — nie die Datenbank löschen, ohne zu
  wissen, dass alle Inhalte weg sind. Der Installer gibt keine sensiblen
  Daten aus (DB-Passwort steht nur in `config.php`, wie üblich) und alle
  Installer-Schritte laufen nur per POST mit CSRF-Token.
- Keine echten Zugangsdaten in den Code schreiben — nur `config.php`.
- RSS-Feeds nur von vertrauenswürdigen Quellen eintragen; es werden nur
  Titel, Auszug und Link angezeigt, kein fremder HTML-Code übernommen.
- Gästebuch-Einträge und Gewinnspiel-Teilnahmen immer erst im Admin
  prüfen; E-Mail-Adressen nicht öffentlich anzeigen.
- Passwort-Reset: Der Demo-Link auf der Seite ersetzt keinen Mailversand —
  im Produktivbetrieb den Link per E-Mail versenden (siehe oben) und die
  Demo-Anzeige entfernen.
- Kein Datei-Upload für Avatare: nur eine Avatar-URL (http(s) + Bild-Endung),
  die vor dem Speichern geprüft wird.

---

## Neu in v6

### Seiten-Installer wie bei WordPress (`install/`)
- **5 Schritte mit Fortschrittsanzeige** („Schritt 1 von 5" …), Zurück/Weiter,
  alles auf Deutsch, im dunklen Gaming-Design der Seite (eigene
  `install/install.css`, `install/install.js`, gleiche Farben/Buttons).
- **Schritt 1 — Willkommen:** erklärt, was der Installer macht, und prüft
  zuerst, ob die Seite schon installiert ist (`storage/installed.lock`
  oder `INSTALLED` in der Config). Wenn ja: „Bereits installiert" + Hinweis,
  die Sperrdatei für eine Neuinstallation manuell zu löschen.
- **Schritt 2 — System-Check:** PHP-Version ≥ 8.0, PDO, pdo_mysql, JSON,
  Session, Schreibrechte für `includes/config.php`, `cache/` und
  `storage/`. SimpleXML und mbstring sind nur Warnungen (RSS-Fallback
  bzw. mbstring-Polyfill in `includes/mbstring-polyfill.php`). Weiter nur,
  wenn alle Pflicht-Checks grün sind.
- **Schritt 3 — Datenbank:** Host / Name / Benutzer / Passwort /
  Tabellen-Präfix (Standard leer, z. B. `r2510_`). **„Verbindung testen"**
  per AJAX an `install/test-db.php` (ohne Seiten-Reload, CSRF-geschützt).
  Der Installer legt die Datenbank mit `CREATE DATABASE IF NOT EXISTS` an
  und importiert `database.sql` (in Statements gesplittet, Präfix ersetzt).
- **Schritt 4 — Seite & Admin:** Seitentitel, Seiten-Beschreibung,
  Admin-Benutzername/-E-Mail/-Passwort (mind. 8 Zeichen + Bestätigung),
  Checkbox **„Demo-Inhalte anlegen"** (Standard an). Serverseitige
  Validierung, Fehler klar angezeigt.
- **Schritt 5 — Installation:** Tabellen anlegen, Einstellungen speichern
  (Titel/Beschreibung/Version 6), Admin mit `password_hash` anlegen,
  Demo-Inhalte optional — danach **„Fertig!"** mit Links zur Startseite
  und zum Admin-Panel und dem Hinweis, den `install/`-Ordner zu löschen.

### Config & Sperre
- Der Installer schreibt `includes/config.php` aus der Vorlage
  `includes/config.example.php` (liegt im Projekt, `config.php` selbst
  wird **nicht** mit echten Daten ausgeliefert — im ZIP nur als
  Platzhalter mit `INSTALLED=false`). Darin: `DB_HOST`/`DB_NAME`/`DB_USER`/
  `DB_PASS`, optionaler `DB_PREFIX`, automatisch erkannte `BASE_URL`,
  `SITE_VERSION = '6'`, `ASSET_VERSION = '6'`.
- Nach der Installation legt der Installer `storage/installed.lock` an.
  `install/` ist danach gesperrt (zeigt nur „Bereits installiert").
- **Nicht installiert → Weiterleitung:** Fehlt die Config oder die
  Sperrdatei, leitet die normale Seite automatisch auf `install/` weiter
  (wie WordPress). Ausnahme: die Installer-Seiten selbst und localhost-
  Aufrufe der reinen Config-Prüfung.
- **OPcache-Hinweis (Bug, der beim Testen auffiel):** Nach dem Schreiben
  von `config.php` ruft der Installer `opcache_invalidate()` auf — sonst
  könnte OPcache bis zu 2 Sekunden lang die alte Platzhalter-Config
  ausliefern (falsche DB / kein Präfix), obwohl die Sperrdatei schon
  existiert.

### Tabellen-Präfix
- Alle SQL-Stellen im Code nutzen `{tabelle}`-Platzhalter; die
  `R2510PDO`-Klasse in `includes/db.php` ersetzt sie durch
  `DB_PREFIX . tabelle` (bei leerem Präfix keine Änderung). So läuft die
  Seite auch mit Präfix (z. B. `r2510_`) ohne Code-Änderung — nützlich,
  wenn mehrere Seiten eine Datenbank teilen. Der Installer setzt den
  Präfix beim Import von `database.sql` ebenfalls um.

### Migration v5 → v6
- `migrate-v5-to-v6.sql` setzt nur `site_version` = `6` — keine neuen
  Tabellen, keine Datenänderung. Der Installer legt bei Neuinstallation
  direkt die v6-Datenbank an (31 Tabellen).

### Sonstiges
- Asset-Version auf `?v=6` erhöht (CSS/JS laden nach dem Update neu).

## Neu in v5

### Admin-Panel komplett neu gestaltet
- **Layout:** Sidebar links (Desktop) mit Logo, Menü-Suche und gruppierter
  Navigation (Übersicht / Inhalte / Community / System), Topbar oben
  (Seitentitel, Breadcrumb, „Seite ansehen", Admin-Name, Logout). Auf dem
  Handy: Sidebar als aufklappbares Menü (Hamburger-Button, JS in
  `assets/js/admin.js`), Topbar kompakt.
- **Design:** dunkles, ruhiges Gaming-Design passend zum Frontend, größere
  Abstände, abgerundete Karten, grün/cyan-Akzent, Text-/CSS-Symbole statt
  Icon-Fonts, Status-Badges (offen/freigegeben/gesperrt/…).
- **Gemeinsames Layout:** alle Admin-Seiten nutzen `includes/admin_layout.php`
  (`admin_page_start()` / `admin_page_end()`) — Seitentitel + Aktions-Button
  oben rechts (z. B. „+ Neuer Artikel"). Die alte `includes/admin_nav.php`
  (lange Text-Liste) ist entfernt.
- **Tabellen modern:** Suchfeld (Live-Suche per JS), Filter, Paginierung,
  Zeilen-Hover, Status-Badges, Aktionen als Buttons statt nur Text-Links.
  Formulare mit Labels, Abständen und prominentem Speichern-Button.
- **Login-Seite** (`admin/login.php`) im gleichen modernen Stil.
- **Doppelte Stat-Karten entfernt:** jede Statistik steht nur einmal auf dem
  Dashboard (vorher kamen „Projekte / News" doppelt vor).

### Dashboard-Statistik (v5)
- **14 Stat-Karten, jede einmal:** Mitglieder gesamt, neue Mitglieder
  (7 Tage), Mitglieder online (15 Min.), Projekte, Artikel, News, Gästebuch
  offen, Meldungen offen, Shoutbox heute, Punkte gesamt,
  Newsletter-Abonnenten, Events kommend — plus neu: **Wall-Beiträge heute**
  und **Feedback offen**.
- **3 Diagramme (eigene Canvas-Zeichnung in `assets/js/admin.js`, keine
  externe Bibliothek):** Mitglieder-Wachstum der letzten 14 Tage (Balken),
  Inhalte pro Woche — Artikel/Projekte/News, letzte 8 Wochen (gruppierte
  Balken), Gästebuch + Registrierungen pro Tag, letzte 14 Tage (Linien).
  Daten kommen aus MySQL und stehen als JSON im `data-chart`-Attribut.
- **Moderations-Queue:** offene Gästebuch-Einträge (mit Direkt-Button
  „Freigeben"), offene Meldungen, offenes Feedback, neueste Mitglieder —
  jeweils mit Direkt-Link zum Prüfen.
- **Aktivität:** neueste Mitglieder, Artikel, Projekte, Gästebuch-Einträge
  und Shoutbox-Nachrichten — jeweils mit Datum, Link und Aktion.
- **System-Übersicht:** PHP-Version, MySQL-Version, Datenbank-Größe und
  Tabellen-Anzahl, Version (v5), Feed-Cache-Status, Link zu Einstellungen.
- **Schnellaktionen:** Artikel/Quizfrage/Event anlegen, Mitglied suchen,
  Newsletter exportieren, Seite ansehen.
- **Sidebar-Badges:** offene Gästebuch-Einträge, offene Meldungen und offenes
  Feedback stehen als Zahl direkt am Menü-Eintrag.

### Wall / Pinnwand (`wall.php`, nur eingeloggte Mitglieder)
- Kurze Beiträge (max. 500 Zeichen, optional Bild-URL — **kein Upload**),
  chronologischer Feed mit Paginierung (15 pro Seite).
- **Hashtags:** `#Tag` im Text wird klickbar, Filter-Seite `wall.php?tag=…`.
- **Liken** (ein Like je Mitglied, umschaltbar) und **Reposten** (eigener
  Feed-Eintrag mit Verweis aufs Original, Zähler, einmal je Mitglied,
  zurücknehmbar).
- **Löschen:** eigene Beiträge + Moderatoren/Admins. **Melden:** über
  `melden.php?typ=wall`.
- **Profil-Wall:** auf `profil.php` die neuesten Beiträge des Mitglieds
  (nur wenn das Profil für den Betrachter sichtbar ist).

### Feedback-Board (`feedback.php`, nur eingeloggte Mitglieder)
- Ideen/Feedback posten (Titel + Beschreibung) und liken. Der Admin setzt
  den Status im Admin-Panel (`admin/feedback.php`): offen / in Arbeit /
  umgesetzt / abgelehnt — mit Filter nach Status.

### Profil-AMA — Fragen stellen (`profil.php`)
- Eingeloggte Mitglieder können einem Mitglied eine Frage stellen (max.
  500 Zeichen). Der Profil-Inhaber beantwortet sie (max. 2000 Zeichen,
  +2 Punkte) oder versteckt sie. Fragen/Antworten erscheinen auf dem Profil
  (nur wenn das Profil für den Betrachter sichtbar ist). Melden über
  `melden.php?typ=frage`.

### Profilbesucher-Liste (statt nur Zähler)
- Besuche werden in `profile_visitors` erfasst (ein Eintrag je Besucher,
  Datum wird bei jedem Besuch aktualisiert). Nur der Profil-Inhaber sieht
  die Liste der letzten 10 Besucher auf seinem Profil (`profil.php`) —
  andere Mitglieder sehen sie nicht. Unsichtbare Mitglieder werden gar
  nicht erfasst. Der Zähler (`profile_views`) bleibt wie bisher nur für
  den Inhaber sichtbar.

### Clips-Feed (`clips.php`, nur eingeloggte Mitglieder)
- Nur eine **Link-Liste, kein Upload:** Mitglieder teilen Links zu
  Twitch-/YouTube-Clips u. a. (Plattform wird aus der URL erkannt).
  Eigene Clips löschen, Moderatoren/Admins löschen, Admin kann Einträge
  im Panel (`admin/clips.php`) ein-/ausblenden.

### Neue Admin-Seiten
- `admin/wall.php` — Wall moderieren (ausblenden/einblenden/löschen,
  Suche + Status-Filter).
- `admin/feedback.php` — Feedback-Status setzen und löschen.
- `admin/clips.php` — Clips ein-/ausblenden und löschen.
- `admin/meldungen.php` — Meldungen jetzt auch für Wall, Feedback und
  AMA-Fragen (Ziel-Typen `wall`/`feedback`/`frage`).

### Privatsphäre: Navigation für Gäste (serverseitig)
- Gäste sehen in der Navigation (Desktop UND Handy-Menü), im Footer, auf
  der Startseite und in der Suche **keine Tabs/Links zu Mitglieder-Bereichen**:
  Mitglieder, Profile, Wall, Gästebuch, Squad, Shoutbox, Freunde, Top-Punkte,
  Squad-Suche, Feedback-Board, Mein Profil, Gewinnspiel-Teilnahme. Diese
  Tabs erscheinen nur, wenn ein Mitglied eingeloggt ist (oder wenn der Admin
  den Bereich in den Einstellungen ausdrücklich öffentlich geschaltet hat —
  das gilt für Mitgliederliste, Gästebuch und Squad; Wall, Feedback, Clips
  und AMA sind immer nur für Mitglieder).
- Gäste sehen nur: Start, Über mich, Projekte, Artikel, Quiz, Streams, News,
  FAQ, Events-Termine, Suche (ohne Mitglieder), Newsletter-Anmeldung, plus
  Login / Registrieren. Keine Namen, keine Links, keine Vorschau für Gäste —
  geprüft in PHP (`includes/header.php`, `includes/footer.php`, `index.php`),
  nicht nur per CSS versteckt. Es gibt keine Sitemap-Datei mit
  Mitglieder-Links. Die Suche durchsucht weiterhin nur öffentliche Inhalte
  (Projekte / Artikel / FAQ).

### Übernommen / bewusst weggelassen (Vorbild test.srv-src.de)
- **Übernommen (als Idee aus Dateinamen, Code frisch geschrieben):** Wall,
  Hashtags, Repost, Feedback-Board, Profil-AMA, Profilbesucher-Liste,
  Clips-Feed (als Link-Liste).
- **Bewusst weggelassen:** Telegram-Bridge, Datei-Uploads (Wall-Bilder nur
  als URL, wie Avatare), Echtzeit-Chat (die Shoutbox aus v4 bleibt wie sie
  ist). Das Vorbild-ZIP wurde nicht entpackt und kein Code daraus kopiert.

## Neu in v4

### Privatsphäre — was ist öffentlich, was nur eingeloggt?

**Öffentlich (ohne Login):** Startseite (Hero, Projekte, Artikel-Teaser,
Events-Termine ohne Teilnehmer, News), Über mich, Projekte, Artikel, Quiz,
Streams, News, FAQ, Events-Termine, Suche (nur öffentliche Inhalte:
Projekte / Artikel / FAQ — **keine Mitglieder in der Suche**),
Newsletter-Anmeldung (nur die Anmeldung; die Abonnenten-Liste sieht nur
der Admin im Panel).

**Nur eingeloggt (Mitglied oder Admin, sonst Weiterleitung auf `login.php`
mit „Bitte einloggen"):** Mitgliederliste (`mitglieder.php`), Profilseiten
(`profil.php`), Squad-Details/Links (`squad.php`), Gästebuch lesen UND
schreiben (`gaestebuch.php`), Gewinnspiel-Teilnahme (`events.php` — Name und
E-Mail kommen aus dem Account, kein Eingabefeld mehr), Shoutbox, Freunde,
Top-Punkte, Squad-Suche. Neueste Mitglieder auf der Startseite nur
eingeloggt, sonst Teaser „X Mitglieder — einloggen zum Ansehen".
Die Startseiten-Statistiken zeigen für Gäste nur Zahlen (Mitglieder gesamt,
Beiträge heute, Jetzt online, Top-Punkte) — keine Namen.

**Profil-Sichtbarkeit** (`profil-bearbeiten.php` → Profil-Sichtbarkeit):
- *Für eingeloggte Mitglieder* (Standard) — Profil + Mitgliederliste.
- *Nur für meine Freunde* — nur Freunde (und man selbst) sehen das Profil.
- *Nur für mich (versteckt)* — nur man selbst sieht das Profil.
Gäste sehen Profile **nie**, egal was eingestellt ist. Wer als Gast
`profil.php?user=...` aufruft, bekommt immer die Login-Seite — ohne zu
verraten, ob das Profil existiert (kein Unterschied existiert / existiert
nicht, kein 404 mit Hinweis).

**E-Mail-Adressen werden NIEMALS öffentlich angezeigt** — auch nicht für
eingeloggte Mitglieder. Sie stehen nur im eigenen Profil (`mein-profil.php`)
und im Admin-Panel. „Zuletzt online" nur für eingeloggte Mitglieder (und
gar nicht, wenn das Mitglied unsichtbar ist). Der Profilbesucher-Zähler
ist nur für den Profil-Inhaber (und den Admin im Panel) sichtbar.
Die Sperre ist serverseitig in PHP (`requireMemberArea()` /
`requireMemberLogin()` in `includes/member_auth.php`), nicht nur per
CSS/JS versteckt — auch Suche, Favoriten, RSS und Footer-Links geben keine
Mitglieder-Daten an Gäste heraus.

**Admin-Steuerung** (`admin/einstellungen.php` → Privatsphäre, Tabelle
`settings`): `members_public` (0), `guestbook_public` (0), `squad_public`
(0), `show_new_members_home` (0) — Standard 0 = nur eingeloggt. Der Admin
kann jeden Bereich einzeln öffentlich schalten; die Änderung greift sofort
(kein Cache, Einstellung wird bei jedem Seitenaufruf gelesen). Im Admin
unter Mitglieder sieht man jetzt auch Sichtbarkeits-Status, Unsichtbar-Modus
und Punkte; in `mitglied-bearbeiten.php` kann der Admin einzelne Mitglieder
auf „versteckt" setzen.

**Mein Profil** (`mein-profil.php`) zeigt jetzt eine Übersicht „Was ist von
mir sichtbar?" (öffentlich / nur Mitglieder / nur Freunde / versteckt,
E-Mail, Online-Status, Profilbesucher, Punkte).

### CSS-Fix Handy-Chrome + HTTPS (Ergebnis der Live-Prüfung)

Die Live-Prüfung von `forum.rusher2510.de` ergab: CSS-Dateien laden mit
HTTP 200 und die Seite ist in Android-Chrome gestylt — kein 404, kein
Mixed Content. Ursache war sehr wahrscheinlich **veralteter Cache**:
`style.css` lieferte zuerst eine alte pinke Version, mit Query-String die
aktuelle grüne Version, nach Hard-Reload auch ohne Query die grüne.
Deshalb in v4:
- `includes/config.php` berechnet `BASE_URL` / `ASSET_URL` automatisch aus
  dem Script-Pfad (auch in Unterordnern und unter `admin/` korrekt) und
  `ASSET_VERSION = '4'` (in v6: `'6'`).
- Alle CSS/JS-Links nutzen `asset('assets/css/style.css')` → z. B.
  `href="…/assets/css/style.css?v=5"` (ebenso `admin.css?v=5`,
  `app.js?v=5`, `admin.js?v=5`). Handy-Chrome lädt damit neu statt die
  alte CSS aus dem Cache zu nehmen. Bei der nächsten Version einfach
  `ASSET_VERSION` in `config.php` erhöhen.
- `.htaccess` blockiert `assets/` nicht, setzt `AddType text/css .css`
  (normale `.css`-Datei, kein `.css.php`) und gibt versionierten Assets
  lange Cache-Zeiten (`immutable` — neu laden geht über die neue Version).
- `.htaccess` leitet **HTTP → HTTPS** weiter (301), außer auf
  `localhost` / `127.0.0.1` (lokale XAMPP-Tests bleiben http). Hintergrund:
  `http://` lud in der Live-Prüfung gar nicht
  (`net::ERR_HTTP_RESPONSE_CODE_FAILURE`), es gab keine Weiterleitung.
- Header/Mobile: Logo kleiner auf dem Handy (kein Abschneiden mehr),
  Navi als aufklappbares Menü (`.menu-toggle`, JS in `app.js` — geprüft,
  funktioniert), ONLINE-Pill und Theme-Toggle umbrechen nicht
  (`flex-shrink: 0`). Im Mobil-Menü fehlen keine Einträge mehr: **Suche,
  Newsletter und Admin** sind jetzt auch im Menü (vorher nur auf den
  Seiten selbst erreichbar).
- Links: Die „Ansehen"-Links bei Projekten und der Twitch-Link führen jetzt
  auf das konkrete Profil / den konkreten Kanal — GitHub-Profil
  `https://github.com/rusher2510`, Twitch-Kanal
  `https://www.twitch.tv/Rusher2510_` (Seeds in `database.sql`, Migration
  für bestehende DBs). Die Links kommen aus der DB (`links`-Tabelle bzw.
  `settings`); im Admin unter Links/Einstellungen bitte prüfen, dass dort
  keine allgemeinen Startseiten (`github.com/`, `twitch.tv/`) mehr stehen.
- Offene Unsicherheit aus der Prüfung: Content-Type/Konsole konnten nicht
  direkt abgelesen werden. Dass Chrome die Styles anwendet, spricht für
  einen korrekten Content-Type; die `.htaccess` setzt ihn jetzt zusätzlich
  explizit.

### Primetime-Features (Vorbild test.srv-src.de — übernommen / weggelassen)

Übernommen (passt zu PHP/MySQL/CSS/JS und zur Privatsphäre-Regel):
- **Profil-Anpassung:** Cover-Farbe, Titel, Rahmen (Gold/Neon/Minimal/keiner),
  Bio, Bild als URL (kein Upload) — in `profil-bearbeiten.php`.
- **Freunde** (`freunde.php`): Anfrage senden / annehmen / ablehnen /
  entfernen, Freundesliste im Profil. Wer sein Profil auf „Nur Freunde"
  stellt, zeigt bestimmte Details nur Freunden.
- **Blockieren und Melden:** Mitglied blockieren (`freunde.php`, auch vom
  Profil aus) — beide sehen sich gegenseitig nicht mehr. Inhalt melden
  (`melden.php`, Gästebuch/Profil) — landet im Admin unter
  `admin/meldungen.php` zur Prüfung, Melder bleibt anonym.
- **Online-Status unsichtbar:** „Unsichtbar sein" in `profil-bearbeiten.php`
  — dann kein „Zuletzt online", kein Online-Punkt, nicht im Online-Zähler.
- **Shoutbox** (`shoutbox.php`): nur eingeloggte Mitglieder, max. 200 Zeichen,
  Admin/Moderatoren können löschen (`admin/shoutbox.php`).
- **Punkte / Top-Punkte** (`punkte.php`, nur Mitglieder): Registrierung +10,
  Gästebuch-Eintrag +5, Quiz +2 je richtiger Antwort, Shoutbox +1.
- **Squad-Suche** (`squad-suche.php`): Spiel, Modus Ranked/Casual,
  Ablaufdatum (3/7/14/30 Tage), nur für Mitglieder sichtbar und erstellbar.
- **Startseiten-Statistiken:** Mitglieder gesamt, Beiträge heute,
  Jetzt online, Top-Punkte — nur als Zahlen, keine Namen für Gäste.

Bewusst weggelassen (laut Aufgabe, zu groß / Echtzeit / Moderationsaufwand):
- **Kein Forum** (nur FAQ + Gästebuch + Shoutbox als Kommunikation).
- **Kein Echtzeit-Privatchat** (keine 1:1-Chats, keine Channel-Chats,
  keine Chat-Leiste, keine @Erwähnungen, keine Benachrichtigungen).
- **Keine E-Mail-Bestätigung bei der Registrierung** (kein Mail-Versand
  im Stack; Registrierung bleibt wie in v3 sofort aktiv).
- **Keine Gruppen/Squads als eigene Gruppen-Verwaltung** (nur Squad-Seite
  + Squad-Suche), keine Twitch-Player/Clips-Uploads (kein Datei-Upload
  im Stack), keine Streamplan-Seite wie im Vorbild.
- **Kein Cover-Bild-Upload** (nur Cover-Farbe + Bild-URL, kein Upload).

## Struktur (v4 — Änderungen gegenüber v3)

```
NEU: freunde.php, melden.php, shoutbox.php, punkte.php, squad-suche.php
NEU: admin/meldungen.php, admin/shoutbox.php
NEU: migrate-v3-to-v4.sql
GEÄNDERT: includes/config.php (BASE_URL/ASSET_URL, ASSET_VERSION=4),
  includes/functions.php (asset(), url(), settingBool(), Punkte/Stats),
  includes/member_auth.php (requireMemberArea(), Freunde/Blocken,
  canViewMemberProfile(), Unsichtbar-Modus),
  includes/header.php + footer.php (Privatsphäre-Navi, asset(), Suche/
  Newsletter/Admin im Menü), index.php (Zahlen-Stats, Teaser für Gäste),
  mitglieder.php, profil.php, gaestebuch.php, squad.php, events.php
  (Gewinnspiel nur Mitglieder), login.php (Hinweis + Rücksprung),
  mein-profil.php (Sichtbarkeits-Übersicht), profil-bearbeiten.php
  (Sichtbarkeit/Freunde, Cover/Titel/Rahmen, unsichtbar),
  registrieren.php + quiz.php (Punkte), suche.php (Hinweis),
  admin/einstellungen.php (Privatsphäre-Schalter),
  admin/mitglieder.php + admin/mitglied-bearbeiten.php (Sichtbarkeit,
  Punkte), admin/index.php (Meldungen/Shoutbox/Squad-Suche),
  includes/admin_nav.php (Meldungen, Shoutbox),
  assets/css/style.css (Handy-Header, v4-Klassen),
  assets/js/app.js (data-confirm), .htaccess (HTTPS, CSS-Typ, assets),
  database.sql (v4-Tabellen/Spalten, Privacy-Seeds, konkrete Links)
Datenbank v4: members + profile_visibility, cover_color, profile_title,
  frame_style, invisible_mode, points; neu: friends, blocks, reports,
  shoutbox, points_log, squad_search (insgesamt 24 Tabellen)
```

## Neu in v7.9: Mobiles Menü, Store / Downloads, Menü-Manager, Wall nach Login

### Mobiles Menü neu
- Statt der langen Akkordeon-Liste öffnet das Hamburger-Menü auf dem Handy ein kompaktes Overlay: Suchfeld (filtert live), Schnellzugriffe (Wall, Forum, Nachrichten mit Ungelesen-Badge, Store, Profil), darunter die Gruppen Inhalte / Community / Mein Bereich als Icon-Kacheln (3 Spalten, große Tippflächen), Gruppen ein-/ausklappbar, Schließen-Knopf, Escape schließt. Kein endloses Scrollen mehr.
- Sichtbarkeit wie bisher serverseitig: Gäste sehen keine Community-/Mitglieder-Punkte, der Admin-Link nur für Panel-Admins. Desktop-Navigation unverändert.

### Store / Downloads (store.php, admin/store.php)
- Öffentliche Store-Seite wie ein App-Store: Karten mit Icon, Name, Kategorie-Badge, Kurzbeschreibung, Version, Dateigröße, Download-Zähler, Aktualisierungsdatum; Detailseite mit Beschreibung, Screenshots, Versionsverlauf mit Changelog, Datei-Infos inkl. SHA-256. Suche, Kategorie-Filter, Sortierung (neueste / meistgeladen / Name). ⭐ Empfohlene Einträge stehen oben.
- Dateitypen (Whitelist): apk, zip, rar, 7z, tar, gz, pdf, exe, msi, dmg, jar, txt, md, png, jpg. Scripts (php/html/js …) werden abgelehnt, APKs wie bisher auf echte AndroidManifest.xml geprüft. Max. Größe einstellbar (Standard 200 MB; das PHP-Upload-Limit des Servers muss mindestens so groß sein — steht in der Admin-Seite). Dateien liegen mit Zufallsnamen in `uploads/store/`, Download nur über `store-download.php` (Zähler + Sichtbarkeits-Prüfung, Original-Dateiname, optionaler Hotlink-Schutz). Programme (APK/EXE/…) zeigen eine „Installation auf eigene Gefahr"-Warnung. Downloads zählen nur einen Zähler — keine IP-Adresse, kein Mitglied gespeichert.
- Sichtbarkeit je Eintrag: öffentlich (Gäste), nur Mitglieder oder versteckt. Kategorien im Admin editierbar.
- Bestehende APK-Downloads werden automatisch in den Store übernommen (freigegebene bleiben „nur Mitglieder" wie bisher, nichts wird öffentlich; Dateien bleiben in `uploads/apk/`). Alte Links `apk.php` / `apk-detail.php?id=…` leiten auf den Store um. Mitglieder können weiterhin eigene APKs hochladen (`apk-hochladen.php`, Freigabe durch Moderation) — freigegebene APKs erscheinen dann automatisch im Store.
- Neue Tabellen: `store_items`, `store_files` (Versionen), `store_screenshots`. Store steht im Menü unter Inhalte, im Footer und in der Sitemap (nur öffentliche Einträge).

### Menü-Manager (admin/menue-manager.php)
- Alle Menüpunkte aus der Datenbank (Tabelle `menu_items`, Standard-Menü wird bei der Migration geseedet): Label und Icon ändern, Gruppe wechseln, Reihenfolge per ↑/↓, Sichtbarkeit Alle / Nur Gäste / Nur Mitglieder / Nur Admins, deaktivieren (überall versteckt: Desktop, Handy-Menü, Footer), eigene Punkte hinzufügen (intern `seite.php` oder extern `https://…`, optional neuer Tab; `javascript:`-URLs werden abgelehnt) und löschen, Standard-Menü per Knopf wiederherstellen (eigene Punkte bleiben).
- Standard-Punkte sind nicht löschbar, nur deaktivierbar. Deaktivieren versteckt nur den Menüeintrag — die Seite bleibt über ihre Adresse erreichbar und ihre Zugriffsregeln ändern sich nicht.
- Fehlt die Tabelle (halb aktualisiert), greift die eingebaute Standard-Liste — die Seite bleibt immer bedienbar.

### Wall als Startseite nach Login
- Nach dem Mitglieder-Login (auch nach dem 2FA-Schritt) geht es standardmäßig auf die Wall statt aufs Profil. Ein ausdrückliches Ziel (`?next=…`, z. B. von einem Link, der erst den Login verlangt) hat immer Vorrang. Einstellbar unter System → Einstellungen → „Startseite nach dem Login" (Wall / Startseite / Mein Profil). Gäste sehen weiterhin die normale Startseite, Admin-Login unverändert.

### Technik
- 4 neue Tabellen (110 → 114): `store_items`, `store_files`, `store_screenshots`, `menu_items`. Migrationen `migrate-v7.8-to-v7.9.sql`, `migrate-v7.7-to-v7.9.sql`, `migrate-v7.6-to-v7.9.sql` (alle idempotent, keine ENUM-Verkürzungen, Version wird erst nach erfolgreicher Migration gesetzt). Diagnose: neue Gruppe „v7.9".
