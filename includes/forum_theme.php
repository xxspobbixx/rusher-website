<?php
declare(strict_types=1);
// v10.3.2: Forum-Themes, unabhaengig vom Site-Theme/Farbmodus.
function forumThemes(): array { return [
 'discord-dark'=>['Discord Dark','Dunkel, kompakt, lila Akzente','#313338','#1e1f22','#5865f2','#f2f3f5'],
 'facebook-light'=>['Facebook Light','Hell, rund, blau','#ffffff','#f0f2f5','#1877f2','#050505'],
 'reddit-cards'=>['Reddit Cards','Karten, orange Akzente','#ffffff','#dae0e6','#ff4500','#1a1a1b'],
 'modern-glass'=>['Modern Glass','Glas, Verlauf, weiche Schatten','#ffffffcc','#eef2ff','#7c3aed','#0f172a'],
 'gaming-neon'=>['Gaming Neon','Schwarz, Neon-Cyan/Magenta','#070816','#02020a','#00f5ff','#f8fafc'],
 'minimal-clean'=>['Minimal Clean','Ruhig, viel Weissraum','#ffffff','#fafafa','#111827','#111827'],
];}
function forumThemeCurrent(): string { $t=(string)setting('forum_theme','modern-glass'); return isset(forumThemes()[$t])?$t:'modern-glass'; }
function forumThemeBodyClass(): string { return 'forum-page forum-theme-'.forumThemeCurrent(); }
function forumThemeCss(): array { return ['assets/css/forum.css','assets/css/forum-themes.css']; }
