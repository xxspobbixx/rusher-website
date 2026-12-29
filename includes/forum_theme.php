<?php
declare(strict_types=1);
// v10.3.3: Forum-Themes an Haupt-Themes angepasst (dezent, Site-Farben/Schrift/Header bleiben).
function forumThemeGroups(): array { return ['auto'=>'Automatisch','site'=>'Passend zum Haupt-Theme','classic'=>'Forum-Klassiker (abgestimmt)']; }
function forumThemes(): array { return [
 'auto'=>['Automatisch (Haupt-Theme)','Folgt dem aktiven Site-Theme, empfohlen','#ffffff','#eef2ff','#7c3aed','#0f172a','auto'],
 'site-primetime'=>['Primetime','Wie Haupt-Theme Primetime','#ffffff','#eef2ff','#2563eb','#0f172a','site'],
 'site-weihnachten'=>['Weihnachten','Tannengruen, Rot und Gold dezent','#1e3a28','#14261a','#c0392b','#f0ead8','site'],
 'site-neon-arcade'=>['Neon Arcade','Dunkel mit Neon-Pink/Cyan','#12122b','#070714','#ff2e9e','#f2f2ff','site'],
 'site-pixel-quest'=>['Pixel Quest','Retro-Kanten, warmes Gelb','#ffffff','#fff7d6','#e63b2e','#1d1d2b','site'],
 'site-community-hub'=>['Community Hub','Weich, violett, rund','#ffffff','#f5f3ff','#7c3aed','#241b3a','site'],
 'site-creator-blog'=>['Creator Blog','Ruhig, warm, editorial','#ffffff','#faf9f6','#9a3412','#1c1a17','site'],
 'site-cyberpunk-overdrive'=>['Cyberpunk Overdrive','Dunkel, Gelb/Pink/Cyan dezent','#1a0533','#0a0014','#ffea00','#fff5ff','site'],
 'site-streamer-nature'=>['Streamer Nature','Frisch, gruen, natuerlich','#ffffff','#f0f7f0','#15803d','#14261a','site'],
 'discord-dark'=>['Discord Dark','Abgestimmt dunkel, lila Akzente','#313338','#1e1f22','#5865f2','#f2f3f5','classic'],
 'facebook-light'=>['Facebook Light','Abgestimmt hell, rund, blau','#ffffff','#f0f2f5','#1877f2','#050505','classic'],
 'reddit-cards'=>['Reddit Cards','Karten, orange Akzente','#ffffff','#dae0e6','#ff4500','#1a1a1b','classic'],
 'modern-glass'=>['Modern Glass','Glas, Verlauf, weiche Schatten','#ffffffcc','#eef2ff','#7c3aed','#0f172a','classic'],
 'gaming-neon'=>['Gaming Neon','Neon-Akzente, Site bleibt sichtbar','#070816','#02020a','#00f5ff','#f8fafc','classic'],
 'minimal-clean'=>['Minimal Clean','Ruhig, viel Weissraum','#ffffff','#fafafa','#111827','#111827','classic'],
];}
function forumThemeSiteMap(): array { return ['primetime'=>'site-primetime','weihnachten'=>'site-weihnachten','neon-arcade'=>'site-neon-arcade','pixel-quest'=>'site-pixel-quest','community-hub'=>'site-community-hub','creator-blog'=>'site-creator-blog','cyberpunk-overdrive'=>'site-cyberpunk-overdrive','streamer-nature'=>'site-streamer-nature','discord-night'=>'discord-dark','modern-cards'=>'modern-glass','classic-board'=>'minimal-clean','halloween'=>'gaming-neon','sommer'=>'site-streamer-nature','winter'=>'site-primetime','fruehling'=>'site-streamer-nature']; }
function forumThemeSetting(): string { $t=(string)setting('forum_theme','auto'); return isset(forumThemes()[$t])?$t:'auto'; }
function forumThemeCurrent(): string { $t=forumThemeSetting(); if($t!=='auto')return $t; $site=function_exists('activeThemeSlug')?activeThemeSlug():(string)setting('active_theme','primetime'); return forumThemeSiteMap()[$site]??'site-primetime'; }
function forumThemeBodyClass(): string { $site=function_exists('activeThemeSlug')?activeThemeSlug():'primetime'; return 'forum-page forum-theme-'.forumThemeCurrent().' forum-theme-setting-'.forumThemeSetting().' forum-site-'.$site; }
function forumThemeCss(): array { return ['assets/css/forum.css','assets/css/forum-themes.css']; }
