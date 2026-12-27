<?php
// XML-Sitemap (v7.4: CORE — kein Plugin nötig, v7.4.1: nutzt
// seoSitemapXml()). Nur öffentliche Seiten, Artikel, News, Events und
// öffentlich lesbare Forum-Kategorien. Mitglieder-URLs (Wall,
// Mitglieder, Profile, Nachrichten, Shoutbox, Gruppen, APK …) erscheinen
// hier NICHT. Erreichbar als /sitemap.xml (statische Datei, s. unten)
// und als /sitemap.php (dynamischer Fallback).
// Hinweis: Auf nginx-Servern greift der .htaccess-Rewrite
// sitemap.xml → sitemap.php NICHT — deshalb liegt im Paket-Root eine
// echte sitemap.xml (wird bei jedem Speichern von Artikeln/News/Events/
// Forum-Kategorien und über System → SEO neu erzeugt).
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo.php';
header('Content-Type: application/xml; charset=utf-8');
echo seoSitemapXml();
