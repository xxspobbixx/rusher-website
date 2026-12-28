<?php
// v7.4: Zentrales SEO-Modul (CORE — kein Plugin nötig).
// Meta-Description, Title-Suffix, Canonical, Robots, Open Graph,
// Twitter Cards, Favicon/Apple-Touch-Icon, JSON-LD, Sitemap-URLs.
// Wird in includes/header.php geladen und gilt für alle Themes, da
// alle Themes denselben Header nutzen.
// Hintergrund: Seobility-Check 2026-12-10 (On-page 73 %): Meta 87 %,
// Page quality 50 %, Page structure 100 %, Link structure 78 %,
// Server config 100 %, External factors 3 % (Backlinks/Social —
// nicht im Code behebbar, wird hier NICHT geschönt).
declare(strict_types=1);

if (!function_exists('seoDefaultDescription')) {
    /** Standard-Meta-Description der Startseite (Admin: System → SEO). */
    function seoDefaultDescription(): string
    {
        return setting(
            'seo_meta_description',
            'Rusher-Website – Gaming, Coding & Streaming Community: Mitglieder, Wall, Gruppen, Forum, Events und mehr. Jetzt Mitglied werden.'
        );
    }
}

if (!function_exists('seoTitleSuffix')) {
    /** Titel-Suffix (Admin: System → SEO). */
    function seoTitleSuffix(): string
    {
        return setting('seo_title_suffix', 'rusher2510 – Gaming, Coding & Streaming');
    }
}

if (!function_exists('seoSiteUrl')) {
    /**
     * Kanonische Basis-URL der Seite (ohne abschließenden Schrägstrich).
     * Vorrang: Setting site_url (Admin → SEO, Standard
     * https://forum.rusher2510.de). Fallback: aktueller Request-Host.
     */
    function seoSiteUrl(): string
    {
        $configured = trim(setting('site_url', 'https://forum.rusher2510.de'));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '') {
            return '';
        }
        $base = defined('BASE_URL') ? (string) BASE_URL : '';
        return $scheme . '://' . $host . rtrim($base, '/');
    }
}

if (!function_exists('seoCleanText')) {
    /** Text für Meta-Descriptions: Tags raus, Whitespace normalisieren, auf ~155 Zeichen kürzen (Wortgrenze). */
    function seoCleanText(string $text, int $max = 155): string
    {
        $clean = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
        if (mb_strlen($clean) <= $max) {
            return $clean;
        }
        $cut = mb_substr($clean, 0, $max);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > $max - 40) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }
        return rtrim($cut, " .,;:") . ' …';
    }
}

if (!function_exists('seoFullTitle')) {
    /**
     * Vollständiger <title>: „<Seitentitel> | rusher2510 – Gaming, Coding & Streaming".
     * Startseite: „rusher2510 – Gaming, Coding & Streaming Community".
     * 404-/Fehlerseiten behalten ihren Titel (ohne Keyword-Füllung).
     */
    function seoFullTitle(string $pageTitle): string
    {
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($script === 'index.php' || $pageTitle === '' || $pageTitle === 'Start') {
            return 'rusher2510 – Gaming, Coding & Streaming Community';
        }
        return $pageTitle . ' | ' . seoTitleSuffix();
    }
}

if (!function_exists('seoMemberOnlyScripts')) {
    /** Seiten, deren Inhalt nur für eingeloggte Mitglieder bestimmt ist. */
    function seoMemberOnlyScripts(): array
    {
        return [
            'wall.php', 'mitglieder.php', 'profil.php', 'mein-profil.php',
            'profil-bearbeiten.php', 'freunde.php', 'chat.php',
            'squad.php', 'gruppen.php', 'gruppe.php',
            'gruppen.php', 'gruppe.php', 'lesezeichen.php', 'apk-hochladen.php', 'apk-download.php', 'store-download.php',
            'notifications.php', 'neuigkeiten.php',
            'punkte.php', 'shop.php', 'pets.php', 'rad.php', 'games.php',
            'badges.php', 'clips.php', 'feedback.php', 'gaestebuch.php',
            'umfragen.php', 'wettbewerbe.php', 'forum-thema.php',
            'favoriten-toggle.php', 'melden.php', 'daten-export.php',
            'zwei-faktor.php', 'chat-api.php',
        ];
    }
}

if (!function_exists('seoRobotsContent')) {
    /** Robots-Meta je nach Seite und Login-Status. */
    function seoRobotsContent(): string
    {
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        // Login/Registrierung/Passwort-Reset: nicht indexieren, Links folgen.
        if (in_array($script, ['login.php', 'login-2fa.php', 'registrieren.php', 'passwort-vergessen.php', 'passwort-zuruecksetzen.php', 'email-bestaetigen.php', 'willkommen-ausblenden.php'], true)) {
            return 'noindex, follow';
        }
        // Mitglieder-Seiten für Gäste: kein Index, kein Follow (Inhalt ist
        // ohnehin hinter dem Login; Gäste werden zu login.php geleitet).
        if (in_array($script, seoMemberOnlyScripts(), true) && !isMemberLoggedIn()) {
            return 'noindex, nofollow';
        }
        // Forum-Themen in nicht-öffentlichen Kategorien: noindex.
        if ($script === 'forum-thema.php' && !isMemberLoggedIn()) {
            return 'noindex, nofollow';
        }
        return 'index, follow';
    }
}

if (!function_exists('seoCanonicalUrl')) {
    /**
     * Kanonische URL: kanonischer Host + sauberer Pfad, nur sinnvolle
     * Query-Parameter (slug, id, kategorie). ?seite=1 wird entfernt,
     * ?seite=N (>1) bleibt. Tracking-Parameter fallen weg.
     */
    function seoCanonicalUrl(): string
    {
        $base = seoSiteUrl();
        if ($base === '') {
            return '';
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = strtok($uri, '?') ?: '/';
        $path = '/' . ltrim($path, '/');
        // BASE_URL-Pfad (Unterordner-Installation) aus dem Pfad entfernen,
        // damit die kanonische URL auf dem kanonischen Host sauber ist.
        $basePath = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
        if ($basePath !== '' && str_starts_with($path, $basePath . '/')) {
            $path = substr($path, strlen($basePath));
        }
        if ($path === '' || $path === '/' || $path === '/index.php') {
            return $base . '/';
        }
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $allowed = [];
        foreach (['slug', 'id', 'kategorie', 'kat'] as $key) {
            if (isset($query[$key]) && (string) $query[$key] !== '') {
                $allowed[$key] = (string) $query[$key];
            }
        }
        if (isset($query['seite']) && (int) $query['seite'] > 1) {
            $allowed['seite'] = (int) $query['seite'];
        }
        $qs = $allowed !== [] ? '?' . http_build_query($allowed) : '';
        return $base . $path . $qs;
    }
}

if (!function_exists('seoOgImageUrl')) {
    /** Absolute URL des Open-Graph-Bildes. */
    function seoOgImageUrl(): string
    {
        $base = seoSiteUrl();
        $path = (defined('ASSET_URL') ? rtrim((string) ASSET_URL, '/') : '') . '/assets/img/og-image.svg';
        if ($base === '') {
            return $path;
        }
        // ASSET_URL enthält ggf. schon den Unterordner-Pfad — nur anhängen,
        // wenn die Basis-URL ihn nicht schon enthält.
        return $base . '/assets/img/og-image.svg';
    }
}

if (!function_exists('seoJsonLdHomepage')) {
    /** JSON-LD: Organization + WebSite (nur Startseite). */
    function seoJsonLdHomepage(): string
    {
        $base = seoSiteUrl();
        $github = setting('github_url', 'https://github.com/xxspobbixx');
        $twitch = setting('twitch_url', 'https://twitch.tv/rusher2510_');
        $data = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    'name' => 'rusher2510',
                    'url' => $base !== '' ? $base . '/' : 'https://forum.rusher2510.de/',
                    'logo' => seoOgImageUrl(),
                    'sameAs' => array_values(array_filter([$github, $twitch])),
                ],
                [
                    '@type' => 'WebSite',
                    'name' => 'rusher2510 – Gaming, Coding & Streaming Community',
                    'url' => $base !== '' ? $base . '/' : 'https://forum.rusher2510.de/',
                    'inLanguage' => 'de',
                ],
            ],
        ];
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
    }
}

if (!function_exists('seoHeadTags')) {
    /**
     * Alle SEO-Tags für den <head>: Description, Canonical, Robots,
     * Open Graph, Twitter Card, Favicon, Apple-Touch-Icon, JSON-LD.
     * $ogType: 'website' | 'article'. $jsonLd: fertiges JSON-LD (z. B.
     * Artikel/Event aus der Detailseite) oder '' für die Startseite.
     */
    function seoHeadTags(string $title, string $description, string $ogType = 'website', string $jsonLd = ''): string
    {
        $canonical = seoCanonicalUrl();
        $robots = seoRobotsContent();
        $ogImage = seoOgImageUrl();
        $favicon = (defined('ASSET_URL') ? rtrim((string) ASSET_URL, '/') : '') . '/assets/img/favicon.svg';
        $out = '';
        $out .= '<meta name="description" content="' . e($description) . '">' . "\n";
        $out .= '<meta name="robots" content="' . e($robots) . '">' . "\n";
        if ($canonical !== '') {
            $out .= '<link rel="canonical" href="' . e($canonical) . '">' . "\n";
        }
        $out .= '<link rel="icon" type="image/svg+xml" href="' . e($favicon) . '">' . "\n";
        $out .= '<link rel="apple-touch-icon" href="' . e($favicon) . '">' . "\n";
        $out .= '<meta property="og:title" content="' . e($title) . '">' . "\n";
        $out .= '<meta property="og:description" content="' . e($description) . '">' . "\n";
        $out .= '<meta property="og:type" content="' . e($ogType) . '">' . "\n";
        if ($canonical !== '') {
            $out .= '<meta property="og:url" content="' . e($canonical) . '">' . "\n";
        }
        $out .= '<meta property="og:image" content="' . e($ogImage) . '">' . "\n";
        $out .= '<meta property="og:site_name" content="rusher2510">' . "\n";
        $out .= '<meta property="og:locale" content="de_DE">' . "\n";
        $out .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
        $out .= '<meta name="twitter:title" content="' . e($title) . '">' . "\n";
        $out .= '<meta name="twitter:description" content="' . e($description) . '">' . "\n";
        $out .= '<meta name="twitter:image" content="' . e($ogImage) . '">' . "\n";
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($jsonLd === '' && $script === 'index.php') {
            $jsonLd = seoJsonLdHomepage();
        }
        if ($jsonLd !== '') {
            $out .= '<script type="application/ld+json">' . $jsonLd . '</script>' . "\n";
        }
        return $out;
    }
}

if (!function_exists('seoArticleJsonLd')) {
    /** JSON-LD: Article-Schema für Artikel-Detailseiten. */
    function seoArticleJsonLd(array $article): string
    {
        $url = seoCanonicalUrl();
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => (string) $article['title'],
            'description' => seoCleanText((string) ($article['excerpt'] !== '' ? $article['excerpt'] : $article['content'])),
            'datePublished' => (string) $article['published_at'],
            'author' => ['@type' => 'Organization', 'name' => 'rusher2510'],
            'publisher' => ['@type' => 'Organization', 'name' => 'rusher2510'],
            'inLanguage' => 'de',
        ];
        if ($url !== '') {
            $data['url'] = $url;
            $data['mainEntityOfPage'] = $url;
        }
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
    }
}

if (!function_exists('seoEventJsonLd')) {
    /** JSON-LD: Event-Schema für ein Event. */
    function seoEventJsonLd(array $event): string
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => (string) $event['title'],
            'description' => seoCleanText((string) $event['description']),
            'startDate' => date('c', strtotime((string) $event['event_date'])),
            'inLanguage' => 'de',
            'organizer' => ['@type' => 'Organization', 'name' => 'rusher2510'],
        ];
        if (trim((string) ($event['location'] ?? '')) !== '') {
            $data['location'] = ['@type' => 'Place', 'name' => (string) $event['location']];
        }
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
    }
}

if (!function_exists('seoEventsJsonLd')) {
    /** JSON-LD: @graph mit Event-Schema für mehrere Events (events.php). */
    function seoEventsJsonLd(array $events): string
    {
        $graph = [];
        foreach ($events as $ev) {
            $decoded = json_decode(seoEventJsonLd($ev), true);
            if (is_array($decoded)) {
                $graph[] = $decoded;
            }
        }
        if ($graph === []) {
            return '';
        }
        return json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
    }
}

if (!function_exists('seoSitemapUrls')) {
    /**
     * Öffentliche URLs für die Sitemap (Pfad => lastmod Y-m-d).
     * NUR öffentlich lesbare Inhalte — keine Mitglieder-URLs
     * (Wall, Mitglieder, Profile, Chat, Gruppen, APK …).
     * Forum-Kategorien nur, wenn public_read = 1.
     */
    function seoSitemapUrls(): array
    {
        $today = date('Y-m-d');
        $urls = [
            'index.php' => $today,
            'ueber-mich.php' => $today,
            'projekte.php' => $today,
            'artikel.php' => $today,
            'news.php' => $today,
            'streams.php' => $today,
            'quiz.php' => $today,
            'events.php' => $today,
            'faq.php' => $today,
            'suche.php' => $today,
            'newsletter.php' => $today,
            'regeln.php' => $today,
            // v7.4.2: neue öffentliche Seiten (Kontakt + Einspruch).
            'kontakt.php' => $today,
            // v7.9: Store / Downloads (öffentliche Einträge unten).
            'store.php' => $today,
            'einspruch.php' => $today,
            'impressum.php' => $today,
            'datenschutz.php' => $today,
        ];
        try {
            $pdo = getPDO();
            foreach ($pdo->query("SELECT slug, published_at FROM {articles} WHERE visible = 1 ORDER BY published_at DESC LIMIT 200")->fetchAll() as $r) {
                $urls['artikel-detail.php?slug=' . urlencode((string) $r['slug'])] = substr((string) $r['published_at'], 0, 10) ?: $today;
            }
            foreach ($pdo->query('SELECT id, created_at FROM {news_posts} WHERE visible = 1 ORDER BY published_at DESC LIMIT 100')->fetchAll() as $r) {
                $urls['news.php'] = substr((string) ($r['created_at'] ?? ''), 0, 10) ?: $today;
            }
            foreach ($pdo->query('SELECT id, event_date FROM {events} WHERE visible = 1 ORDER BY event_date DESC LIMIT 100')->fetchAll() as $r) {
                $urls['events.php'] = substr((string) $r['event_date'], 0, 10) ?: $today;
            }
            foreach ($pdo->query('SELECT id, created_at FROM {forum_categories} WHERE visible = 1 AND public_read = 1 ORDER BY sort_order LIMIT 100')->fetchAll() as $r) {
                $urls['forum-kategorie.php?id=' . (int) $r['id']] = substr((string) ($r['created_at'] ?? ''), 0, 10) ?: $today;
            }
            // v7.9: Öffentliche Store-Einträge (nur visibility=public —
            // Mitglieder-/versteckte Einträge nie in der Sitemap).
            try {
                foreach ($pdo->query("SELECT slug, updated_at FROM {store_items} WHERE visibility = 'public' ORDER BY updated_at DESC LIMIT 200")->fetchAll() as $r) {
                    $urls['store.php?eintrag=' . urlencode((string) $r['slug'])] = substr((string) $r['updated_at'], 0, 10) ?: $today;
                }
            } catch (Throwable $ex) {
            }
        } catch (Throwable $ex) {
        }
        return $urls;
    }
}

if (!function_exists('seoSitemapXml')) {
    /** Sitemap als XML-String (aus seoSitemapUrls()). */
    function seoSitemapXml(): string
    {
        $base = seoSiteUrl();
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $base = $host !== '' ? $scheme . '://' . $host : '';
        }
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (seoSitemapUrls() as $path => $date) {
            $out .= '  <url><loc>' . e($base . '/' . ltrim($path, '/')) . '</loc><lastmod>' . e($date) . '</lastmod></url>' . "\n";
        }
        $out .= '</urlset>';
        return $out;
    }
}

if (!function_exists('seoWriteStaticSitemap')) {
    /**
     * Statische sitemap.xml im Paket-Root schreiben (v7.4.1).
     * Nötig, weil der Live-Server mit nginx läuft: .htaccess-Rewrites
     * (sitemap.xml → sitemap.php) greifen dort nicht, /sitemap.xml
     * lieferte deshalb die Startseiten-HTML statt XML (Live-Audit
     * 2026-12-10). Die statische Datei wird direkt ausgeliefert;
     * sitemap.php bleibt der dynamische Fallback (Apache mit Rewrite).
     * Schlägt das Schreiben fehl (Rechte), wird false zurückgegeben —
     * das Speichern von Inhalten darf dadurch nie fehlschlagen.
     */
    function seoWriteStaticSitemap(): bool
    {
        try {
            $path = dirname(__DIR__) . '/sitemap.xml';
            $xml = seoSitemapXml();
            if ($xml === '') {
                return false;
            }
            return file_put_contents($path, $xml) !== false;
        } catch (Throwable $ex) {
            return false;
        }
    }
}

if (!function_exists('seoDefaultRobotsTxt')) {
    /** Standard-Inhalt für robots.txt (Admin → SEO kann ihn ändern). */
    function seoDefaultRobotsTxt(string $siteUrl = ''): string
    {
        $base = $siteUrl !== '' ? rtrim($siteUrl, '/') : 'https://forum.rusher2510.de';
        return "User-agent: *\n"
            . "Allow: /\n"
            . "Disallow: /admin/\n"
            . "Disallow: /install/\n"
            . "Disallow: /storage/\n"
            . "Disallow: /cache/\n"
            . "Disallow: /login.php\n"
            . "Disallow: /registrieren.php\n"
            . "Disallow: /passwort-vergessen.php\n"
            . "Disallow: /email-bestaetigen.php\n"
            . "Disallow: /willkommen-ausblenden.php\n"
            . "Disallow: /wall.php\n"
            . "Disallow: /mitglieder.php\n"
            . "Disallow: /profil.php\n"
            . "Disallow: /chat.php\n"
            . "Disallow: /chat-api.php\n"
            . "Disallow: /gruppen.php\n"
            . "Disallow: /store-download.php\n"
            . "Sitemap: " . $base . "/sitemap.xml\n";
    }
}

if (!function_exists('seoHomeAboutDefaultText')) {
    /** v10.2.5: Standard-SEO-Text „Über die Community" (Startseite). Leerzeile = neuer Absatz, Zeile mit ## = Zwischenüberschrift. */
    function seoHomeAboutDefaultText(): string { return 'Die rusher2510-Community ist der Treffpunkt rund um Gaming, Coding und Streaming. Was als persönliche Seite mit ein paar Projekten und Stream-Terminen begann, ist heute ein kleiner, aber aktiver Ort für alle, die gerne spielen, programmieren und sich über Technik austauschen. Hier geht es nicht um Reichweite um jeden Preis, sondern um Leute, die wirklich dabei sind: Sie zocken zusammen, helfen sich bei Code-Problemen, schauen Streams und bringen die Seite mit ihren Ideen weiter voran. Wer neu ist, findet schnell Anschluss, und wer schon länger dabei ist, kennt die Gesichter, die Namen und die laufenden Themen.

## Gaming und gemeinsame Runden

Gaming ist der Kern der Community. In den Gruppen verabreden sich Mitglieder zu festen Runden, suchen Mitspieler über die Mitspieler-Suche oder stellen sich im Forum neue Spiele und Strategien vor. Dazu kommen Mini-Spiele direkt auf der Seite, ein Quiz rund um Gaming und Programmierung, Punkte, Level und Badges für alle, die regelmäßig mitmachen, sowie das Glücksrad und die Tagesquests für alle, die zwischendurch kurz vorbeischauen. Wer lieber zuschaut, findet auf der Streams-Seite die aktuellen Live-Termine und Clips aus der Community. So bleibt immer etwas zu tun, auch wenn gerade keine große Runde ansteht.

## Coding, Projekte und Wissen teilen

Der zweite Schwerpunkt ist das Programmieren. Auf der Projekte-Seite stehen Webseiten, Tools und Bots, die hier entstanden sind — gebaut mit PHP, CSS und JavaScript, von der ersten Idee bis zum laufenden System. In den Artikeln und Tutorials geht es um das, was beim Bauen wirklich passiert: kleine Lösungen für konkrete Probleme, Erfahrungen aus eigenen Projekten und Tipps, die man so in keinem Lehrbuch findet. Im Forum und auf der Wall können Mitglieder Fragen stellen, Code-Schnipsel diskutieren oder eigene Projekte vorstellen. Gerade für alle, die selbst anfangen zu programmieren, ist das ein guter Ort, um Feedback zu bekommen und dranzubleiben.

## Streaming, Forum, Wall und Events

Streaming verbindet beides: Beim Streamen wird gespielt, gebaut und gequatscht, und die Community ist live dabei. Zwischen den Streams läuft der Austausch auf der Wall weiter — kurze Beiträge, Hashtags, Reposts und Kommentare — und im Forum gibt es Platz für längere Diskussionen, Fragen und Ankündigungen. Regelmäßige Events und Gewinnspiele sorgen für Abwechslung, und der Chat ist der schnelle Kanal für zwischendurch, während auf der Wall alles Wichtige sichtbar bleibt. Wer Mitglied wird, kann außerdem private Nachrichten schreiben, Freunde hinzufügen, eigene Gruppen gründen und sein Profil ganz nach seinem Stil gestalten. Das meiste davon bleibt bewusst hinter dem Login: Die Community soll ein geschützter Raum sein, in dem man sich kennt und in dem nicht jeder Gast alles lesen kann.

Wer dazugehören will, kann sich kostenlos registrieren und direkt mitmachen: ein Profil anlegen, im Forum vorbeischauen, die Wall entdecken und beim nächsten Event dabei sein. Wer zuerst nur schauen will, findet auf dieser Seite Projekte, Artikel und News — und kann jederzeit Mitglied werden, wenn es passt.'; }
    function seoHomeAboutText(): string { $t=trim(setting('home_about_text','')); return $t!=='' ? $t : seoHomeAboutDefaultText(); }
    function seoHomeAboutHtml(): string {
        $html='';
        foreach (preg_split('/\R{2,}/', seoHomeAboutText()) ?: [] as $block) {
            $block=trim($block); if ($block==='') continue;
            if (str_starts_with($block,'## ')) $html.='<h3>'.e(trim(substr($block,3))).'</h3>';
            else $html.='<p>'.nl2br(e($block)).'</p>';
        }
        return $html;
    }
}
