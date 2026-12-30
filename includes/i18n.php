<?php
declare(strict_types=1);
// v10.3.0: Mehrsprachigkeit Deutsch/Englisch (UI-Übersetzung).
// Sprache je Mitglied (Profil-Einstellung "language") bzw. Gast-Cookie
// "r2510_lang" (1 Jahr). Umschalter: sprache.php + Header/Footer.
// Übersetzt werden Navigation, Header/Footer, Suche, Benachrichtigungen,
// Einstellungen-Tabs, Wall-Umfragen und Kern-Seiten-Texte. Eigene
// Menü-Labels (Menü-Manager) und Inhalte (Beiträge, Artikel) bleiben
// unverändert — nur die UI wird übersetzt.

function i18nBuiltinLanguages(): array { return [
 'de'=>['code'=>'de','name'=>'Deutsch','flag'=>'🇩🇪','active'=>1,'builtin'=>1],
 'en'=>['code'=>'en','name'=>'English','flag'=>'🇬🇧','active'=>1,'builtin'=>1],
 'fr'=>['code'=>'fr','name'=>'Français','flag'=>'🇫🇷','active'=>1,'builtin'=>1],
 'es'=>['code'=>'es','name'=>'Español','flag'=>'🇪🇸','active'=>1,'builtin'=>1],
 'nl'=>['code'=>'nl','name'=>'Nederlands','flag'=>'🇳🇱','active'=>1,'builtin'=>1],
 'pl'=>['code'=>'pl','name'=>'Polski','flag'=>'🇵🇱','active'=>1,'builtin'=>1],
 'tr'=>['code'=>'tr','name'=>'Türkçe','flag'=>'🇹🇷','active'=>1,'builtin'=>1],
];}
function i18nNormalize(?string $lang): string { $lang=strtolower(trim((string)$lang)); return preg_match('/^[a-z]{2}(-[a-z]{2})?$/',$lang)?$lang:'de'; }
function i18nCookieName(): string { return 'r2510_lang'; }
function i18nSetting(string $key,string $default=''): string { try{return function_exists('setting')?setting($key,$default):$default;}catch(Throwable $e){return $default;} }
function i18nEnabled(): bool { return i18nSetting('i18n_enabled','1')==='1'; }
function i18nAllLanguages(): array {
 $langs=i18nBuiltinLanguages(); $raw=i18nSetting('i18n_languages','');
 if($raw!==''){ $data=json_decode($raw,true); if(is_array($data)){ foreach($data as $row){ if(!is_array($row))continue; $code=i18nNormalize((string)($row['code']??'')); if($code==='de'&&empty($row['code']))continue;
   $langs[$code]=['code'=>$code,'name'=>trim((string)($row['name']??strtoupper($code)))?:strtoupper($code),'flag'=>trim((string)($row['flag']??'🌐'))?:'🌐','active'=>!empty($row['active'])?1:0,'builtin'=>isset($langs[$code])?1:0]; } } }
 return $langs;
}
function i18nLanguages(bool $all=false): array { $out=[]; foreach(i18nAllLanguages() as $code=>$row){ if($all||!empty($row['active']))$out[$code]=$row['name']; } return $out?:['de'=>'Deutsch']; }
function i18nDefaultLang(): string { $d=i18nNormalize(i18nSetting('i18n_default','de')); $langs=i18nAllLanguages(); return !empty($langs[$d]['active'])?$d:'de'; }
function i18nIsActive(string $lang): bool { $langs=i18nAllLanguages(); return !empty($langs[i18nNormalize($lang)]['active']); }

/** Aktuelle UI-Sprache. Explizite Wahl gewinnt; deaktiviert = Standard. */
function currentLang(): string
{
    if(!i18nEnabled()) return i18nDefaultLang();
    $candidates=[];
    if(!empty($_GET['lang']))$candidates[]=(string)$_GET['lang'];
    if(!empty($_SESSION['r2510_lang']))$candidates[]=(string)$_SESSION['r2510_lang'];
    if(!empty($_COOKIE[i18nCookieName()]))$candidates[]=(string)$_COOKIE[i18nCookieName()];
    foreach($candidates as $c){$c=i18nNormalize($c); if(i18nIsActive($c))return $c;}
    try { $member=function_exists('currentMember')?currentMember():null;
      if($member!==null&&function_exists('profileSettingsGet')){$c=i18nNormalize((string)(profileSettingsGet((int)$member['id'])['language']??'')); if(i18nIsActive($c))return $c;}
    } catch(Throwable $ex){}
    return i18nDefaultLang();
}
function i18nRemember(string $lang): void { $lang=i18nNormalize($lang); if(!i18nIsActive($lang))$lang=i18nDefaultLang(); if(session_status()===PHP_SESSION_ACTIVE)$_SESSION['r2510_lang']=$lang; i18nSetCookie($lang); }

function i18nSetCookie(string $lang): void
{
    $lang=i18nNormalize($lang);
    if(!headers_sent()){ setcookie(i18nCookieName(),$lang,['expires'=>time()+365*86400,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>false,'samesite'=>'Lax']); }
    $_COOKIE[i18nCookieName()]=$lang;
}

/** Wörterbuch: Schlüssel => [de, en]. Platzhalter {name}. */
function i18nDict(): array
{
    static $dict = null;
    if ($dict !== null) return $dict;
    $dict = [
        // Navigation / Header / Footer
        'nav.home' => ['Start', 'Home'],
        'nav.content' => ['Inhalte', 'Content'],
        'nav.community' => ['Community', 'Community'],
        'nav.my_area' => ['Mein Bereich', 'My area'],
        'nav.account' => ['Konto', 'Account'],
        'nav.menu' => ['Menü', 'Menu'],
        'nav.open_menu' => ['Menü öffnen', 'Open menu'],
        'nav.close_menu' => ['Menü schließen', 'Close menu'],
        'nav.main_menu' => ['Hauptmenü', 'Main menu'],
        'nav.mobile_menu' => ['Mobiles Menü', 'Mobile menu'],
        'nav.search_menu' => ['Menü durchsuchen …', 'Search menu …'],
        'nav.no_menu_item' => ['Kein Menüpunkt gefunden.', 'No menu item found.'],
        'nav.to_wall' => ['Zur Wall', 'Go to wall'],
        'nav.to_home' => ['Zur Startseite', 'Go to homepage'],
        'nav.online' => ['ONLINE', 'ONLINE'],
        'nav.new' => ['neu', 'new'],
        'nav.language' => ['Sprache', 'Language'],
        'nav.switch_language' => ['Sprache wechseln', 'Switch language'],
        'footer.discover' => ['Entdecken', 'Discover'],
        'footer.legal' => ['Rechtliches', 'Legal'],
        'footer.imprint' => ['Impressum', 'Imprint'],
        'footer.privacy' => ['Datenschutz', 'Privacy'],
        'footer.contact' => ['Kontakt', 'Contact'],
        'footer.rules' => ['Regeln', 'Rules'],
        'footer.appeal' => ['Einspruch gegen Sperre', 'Appeal a ban'],
        'footer.members_online' => ['Mitglieder online', 'members online'],
        'footer.register' => ['Registrieren', 'Register'],
        'footer.merry' => ['🎄 Frohe Weihnachten von Rusher2510 🎁', '🎄 Merry Christmas from Rusher2510 🎁'],
        'demo.member_banner' => ['👀 Demo-Mitglied — eingeschränkter Testmodus', '👀 Demo member — restricted test mode'],
        // Menüpunkte (nach item_key)
        'menu.start' => ['Start', 'Home'],
        'menu.projekte' => ['Projekte', 'Projects'],
        'menu.artikel' => ['Artikel', 'Articles'],
        'menu.news' => ['News', 'News'],
        'menu.streams' => ['Streams', 'Streams'],
        'menu.quiz' => ['Quiz', 'Quiz'],
        'menu.events' => ['Events', 'Events'],
        'menu.faq' => ['FAQ', 'FAQ'],
        'menu.store' => ['Store', 'Store'],
        'menu.partner' => ['Partner', 'Partners'],
        'menu.wall' => ['Wall', 'Wall'],
        'menu.forum' => ['Forum', 'Forum'],
        'menu.mitglieder' => ['Mitglieder', 'Members'],
        'menu.freunde' => ['Freunde', 'Friends'],
        'menu.squad' => ['Team', 'Team'],
        'menu.squad-suche' => ['Mitspieler-Suche', 'Find players'],
        'menu.squads' => ['Gruppen', 'Groups'],
        'menu.chat' => ['Chat', 'Chat'],
        'menu.neuigkeiten' => ['Was ist neu', "What's new"],
        'menu.neuigkeiten-konto' => ['Was ist neu', "What's new"],
        'menu.punkte' => ['Top-Punkte', 'Top points'],
        'menu.quests' => ['Quests', 'Quests'],
        'menu.gaestebuch' => ['Gästebuch', 'Guestbook'],
        'menu.feedback' => ['Feedback', 'Feedback'],
        'menu.clips' => ['Clips', 'Clips'],
        'menu.punkte-shop' => ['Punkte-Shop', 'Points shop'],
        'menu.pets' => ['Haustiere', 'Pets'],
        'menu.rad' => ['Glücksrad', 'Wheel of fortune'],
        'menu.games' => ['Mini-Spiele', 'Mini games'],
        'menu.badges' => ['Badges', 'Badges'],
        'menu.inventar' => ['Inventar', 'Inventory'],
        'menu.umfragen' => ['Umfragen', 'Polls'],
        'menu.wettbewerbe' => ['Wettbewerbe', 'Competitions'],
        'menu.neu' => ['Neuigkeiten', 'News'],
        'menu.ueber-mich' => ['Über mich', 'About me'],
        'menu.suche' => ['Suche', 'Search'],
        'menu.mein-profil' => ['Mein Profil', 'My profile'],
        'menu.notifications' => ['Benachrichtigungen', 'Notifications'],
        'menu.meine-downloads' => ['Meine Downloads', 'My downloads'],
        'menu.favoriten' => ['Favoriten', 'Favourites'],
        'menu.lesezeichen' => ['Lesezeichen', 'Bookmarks'],
        'menu.regeln' => ['Regeln', 'Rules'],
        'menu.daten-export' => ['Meine Daten exportieren (JSON)', 'Export my data (JSON)'],
        'menu.profil-bearbeiten' => ['Profil bearbeiten', 'Edit profile'],
        'menu.einstellungen' => ['Einstellungen', 'Settings'],
        'menu.logout' => ['Logout', 'Log out'],
        'menu.login' => ['Login', 'Log in'],
        'menu.registrieren' => ['Registrieren', 'Register'],
        'menu.admin' => ['Admin', 'Admin'],
        'menu.profil' => ['Profil', 'Profile'],
        // Suche
        'search.title' => ['Suche', 'Search'],
        'search.results' => ['Suchergebnisse', 'Search results'],
        'search.term' => ['Suchbegriff', 'Search term'],
        'search.button' => ['Suchen', 'Search'],
        'search.placeholder' => ['Wall, Forum, Gruppen, Clips, Mitglieder …', 'Wall, forum, groups, clips, members …'],
        'search.hint_guest' => ['Gib oben einen Suchbegriff ein — durchsucht werden Artikel, Projekte und FAQ. Melde dich an, um auch Wall, Forum, Gruppen, Clips und Mitglieder zu durchsuchen.', 'Enter a search term above — articles, projects and FAQ are searched. Log in to also search the wall, forum, groups, clips and members.'],
        'search.hint_member' => ['Gib oben einen Suchbegriff ein — durchsucht werden Wall, Forum, Gruppen, Clips, Mitglieder, Artikel, Projekte und FAQ. Private Inhalte siehst du nur, wenn du sie auch sonst sehen darfst.', 'Enter a search term above — wall, forum, groups, clips, members, articles, projects and FAQ are searched. Private content only appears if you may see it anyway.'],
        'search.no_results' => ['Keine Treffer für „{q}“ gefunden.', 'No results found for “{q}”.'],
        'search.count' => ['{n} Treffer für „{q}“', '{n} results for “{q}”'],
        'search.all' => ['Alle', 'All'],
        'search.type.wall' => ['Wall', 'Wall'],
        'search.type.forum' => ['Forum', 'Forum'],
        'search.type.gruppe' => ['Gruppen', 'Groups'],
        'search.type.clip' => ['Clips', 'Clips'],
        'search.type.mitglied' => ['Mitglieder', 'Members'],
        'search.type.artikel' => ['Artikel', 'Articles'],
        'search.type.projekt' => ['Projekte', 'Projects'],
        'search.type.faq' => ['FAQ', 'FAQ'],
        'search.min_length' => ['Bitte mindestens 2 Zeichen eingeben.', 'Please enter at least 2 characters.'],
        'search.anonymous_post' => ['Anonymer Wall-Beitrag', 'Anonymous wall post'],
        'search.wall_by' => ['Wall-Beitrag von {name}', 'Wall post by {name}'],
        'search.poll' => ['Umfrage', 'Poll'],
        'search.group_post' => ['Gruppenbeitrag in {group}', 'Group post in {group}'],
        'search.members_count' => ['{n} Mitglieder', '{n} members'],
        // Benachrichtigungen
        'notif.title' => ['Benachrichtigungen', 'Notifications'],
        'notif.view_all' => ['Alle ansehen →', 'View all →'],
        'notif.none' => ['Keine Benachrichtigungen.', 'No notifications.'],
        'notif.mark_all_read' => ['Alle als gelesen markieren', 'Mark all as read'],
        'notif.mark_read' => ['Als gelesen', 'Mark read'],
        'notif.delete' => ['Löschen', 'Delete'],
        'notif.unread' => ['ungelesen', 'unread'],
        'notif.my_area' => ['Mein Bereich · Nur für Mitglieder', 'My area · Members only'],
        'notif.intro' => ['Gleiche Benachrichtigungen werden gruppiert (z. B. mehrere Likes auf denselben Beitrag).', 'Similar notifications are grouped (e.g. several likes on the same post).'],
        'notif.marked_all' => ['Alle Benachrichtigungen als gelesen markiert.', 'All notifications marked as read.'],
        'notif.marked' => ['Als gelesen markiert.', 'Marked as read.'],
        'notif.deleted' => ['Benachrichtigung gelöscht.', 'Notification deleted.'],
        'notif.group_marked' => ['Gruppe als gelesen markiert.', 'Group marked as read.'],
        'notif.group_deleted' => ['Gruppe gelöscht.', 'Group deleted.'],
        'notif.settings' => ['🔔 Benachrichtigungs-Einstellungen', '🔔 Notification settings'],
        'notif.settings_hint' => ['(pro Typ ein/aus)', '(on/off per type)'],
        'notif.settings_save' => ['Einstellungen speichern', 'Save settings'],
        'notif.settings_saved' => ['Benachrichtigungs-Einstellungen gespeichert.', 'Notification settings saved.'],
        'notif.and_others' => ['{names} und {n} weitere', '{names} and {n} others'],
        'notif.and_one_other' => ['{names} und 1 weitere Person', '{names} and 1 other person'],
        // Gruppen-Sätze je Typ: {actors} = Namen
        'notif.group.wall_like' => ['{actors} haben deinen Wall-Beitrag gelikt.', '{actors} liked your wall post.'],
        'notif.group.wall_comment' => ['{actors} haben deinen Wall-Beitrag kommentiert.', '{actors} commented on your wall post.'],
        'notif.group.wall_repost' => ['{actors} haben deinen Wall-Beitrag gerepostet.', '{actors} reposted your wall post.'],
        'notif.group.comment_like' => ['{actors} haben deinen Kommentar gelikt.', '{actors} liked your comment.'],
        'notif.group.forum_reply' => ['{actors} haben im Forum geantwortet.', '{actors} replied in the forum.'],
        'notif.group.forum_mention' => ['{actors} haben dich im Forum erwähnt.', '{actors} mentioned you in the forum.'],
        'notif.group.chat_mention' => ['{actors} haben dich im Chat erwähnt.', '{actors} mentioned you in chat.'],
        'notif.group.private_message' => ['{actors} haben dir Nachrichten geschickt.', '{actors} sent you messages.'],
        'notif.group.friend_request' => ['{actors} haben dir Freundschaftsanfragen geschickt.', '{actors} sent you friend requests.'],
        'notif.group.follow' => ['{actors} folgen dir jetzt.', '{actors} now follow you.'],
        'notif.group.poll' => ['{actors} haben in deiner Umfrage abgestimmt.', '{actors} voted in your poll.'],
        'notif.group.group_post' => ['{actors} haben in deiner Gruppe gepostet.', '{actors} posted in your group.'],
        'notif.group.group_comment' => ['{actors} haben in deiner Gruppe kommentiert.', '{actors} commented in your group.'],
        'notif.group.gallery_like' => ['{actors} haben dein Foto gelikt.', '{actors} liked your photo.'],
        'notif.group.gallery_comment' => ['{actors} haben dein Foto kommentiert.', '{actors} commented on your photo.'],
        'notif.group.story_reaction' => ['{actors} haben auf deine Story reagiert.', '{actors} reacted to your story.'],
        'notif.group.generic' => ['{actors} — {n} Benachrichtigungen', '{actors} — {n} notifications'],
        // Wall-Umfragen
        'poll.create' => ['📊 Umfrage hinzufügen (optional)', '📊 Add a poll (optional)'],
        'poll.question' => ['Umfrage-Frage', 'Poll question'],
        'poll.question_placeholder' => ['z. B. Welches Spiel spielen wir am Freitag?', 'e.g. Which game do we play on Friday?'],
        'poll.option' => ['Antwort {n}', 'Option {n}'],
        'poll.options_hint' => ['Mindestens 2, höchstens 10 Antworten — leere Felder werden ignoriert.', 'At least 2, at most 10 options — empty fields are ignored.'],
        'poll.duration' => ['Laufzeit', 'Duration'],
        'poll.duration_1h' => ['1 Stunde', '1 hour'],
        'poll.duration_1d' => ['1 Tag', '1 day'],
        'poll.duration_3d' => ['3 Tage', '3 days'],
        'poll.duration_7d' => ['7 Tage', '7 days'],
        'poll.duration_never' => ['Kein Ende', 'No end date'],
        'poll.allow_multiple' => ['Mehrfachauswahl erlauben', 'Allow multiple choices'],
        'poll.show_results' => ['Ergebnisse zeigen', 'Show results'],
        'poll.results_always' => ['Immer', 'Always'],
        'poll.results_after_vote' => ['Nach dem Abstimmen', 'After voting'],
        'poll.results_after_end' => ['Erst nach Ende', 'Only after it ends'],
        'poll.vote' => ['Abstimmen', 'Vote'],
        'poll.change_vote' => ['Stimme ändern', 'Change vote'],
        'poll.votes' => ['{n} Stimmen', '{n} votes'],
        'poll.voters' => ['{n} Teilnehmer', '{n} participants'],
        'poll.ended' => ['Umfrage beendet', 'Poll ended'],
        'poll.ends_at' => ['Endet {date}', 'Ends {date}'],
        'poll.end_now' => ['Umfrage beenden', 'End poll'],
        'poll.winner' => ['🏆 Gewinner', '🏆 Winner'],
        'poll.your_vote' => ['Deine Stimme', 'Your vote'],
        'poll.results_hidden' => ['Ergebnisse siehst du nach dem Abstimmen.', 'Results are shown after you vote.'],
        'poll.results_after_end_hint' => ['Ergebnisse gibt es nach dem Ende der Umfrage.', 'Results will be shown when the poll ends.'],
        'poll.voted_msg' => ['Stimme gezählt! 📊', 'Vote counted! 📊'],
        'poll.ended_msg' => ['Umfrage beendet — Ergebnisse sind sichtbar.', 'Poll ended — results are visible.'],
        'poll.error_options' => ['Umfrage braucht eine Frage und mindestens 2 verschiedene Antworten.', 'A poll needs a question and at least 2 different options.'],
        'poll.error_closed' => ['Diese Umfrage ist schon beendet.', 'This poll has already ended.'],
        'poll.error_choice' => ['Bitte eine Antwort auswählen.', 'Please choose an option.'],
        'poll.notify_vote' => ['{name} hat in deiner Umfrage abgestimmt.', '{name} voted in your poll.'],
        'poll.notify_ended' => ['Die Umfrage „{question}“ ist beendet — Ergebnisse ansehen.', 'The poll “{question}” has ended — see the results.'],
        // Einstellungen
        'settings.title' => ['Einstellungen', 'Settings'],
        'settings.tab.profil' => ['Profil', 'Profile'],
        'settings.tab.privatsphaere' => ['Privatsphäre', 'Privacy'],
        'settings.tab.benachrichtigungen' => ['Benachrichtigungen', 'Notifications'],
        'settings.tab.sicherheit' => ['Sicherheit', 'Security'],
        'settings.tab.darstellung' => ['Darstellung', 'Appearance'],
        'settings.tab.medien' => ['Medien', 'Media'],
        'settings.tab.beitraege' => ['Beiträge & Gruppen', 'Posts & groups'],
        'settings.tab.daten' => ['Daten & Konto', 'Data & account'],
        'settings.language' => ['Sprache', 'Language'],
        'settings.language_hint' => ['Die Oberfläche (Navigation, Suche, Benachrichtigungen, Einstellungen) erscheint in dieser Sprache.', 'The interface (navigation, search, notifications, settings) is shown in this language.'],
        // Allgemein / Kern-Seiten
        'common.save' => ['Speichern', 'Save'],
        'common.cancel' => ['Abbrechen', 'Cancel'],
        'common.back' => ['Zurück', 'Back'],
        'common.login' => ['Login', 'Log in'],
        'common.register' => ['Registrieren', 'Register'],
        'common.logout' => ['Logout', 'Log out'],
        'common.members_only' => ['Nur für Mitglieder', 'Members only'],
        'common.welcome_back' => ['Willkommen zurück, {name}!', 'Welcome back, {name}!'],
        'wall.title' => ['Community Wall', 'Community Wall'],
        'wall.subtitle' => ['Teile Neuigkeiten, Bilder und Videos mit der Community.', 'Share news, pictures and videos with the community.'],
        'wall.your_story' => ['Deine Story', 'Your story'],
        'wall.post' => ['Posten', 'Post'],
        'wall.comment' => ['Kommentar', 'Comment'],
        'wall.comments' => ['Kommentare', 'Comments'],
        'wall.share' => ['Teilen', 'Share'],
        'wall.report' => ['Melden', 'Report'],
        'wall.delete' => ['Löschen', 'Delete'],
        'wall.open_post' => ['Beitrag öffnen', 'Open post'],
        'wall.audience' => ['Zielgruppe', 'Audience'],
        'wall.audience_members' => ['Mitglieder', 'Members'],
        'wall.audience_friends' => ['Nur Freunde', 'Friends only'],
        'wall.audience_only_me' => ['Nur ich', 'Only me'],
        'login.title' => ['Login', 'Log in'],
        'login.intro' => ['Melde dich mit deinem Mitglieder-Konto an.', 'Sign in with your member account.'],
        'login.username' => ['Benutzername', 'Username'],
        'login.password' => ['Passwort', 'Password'],
        'login.submit' => ['Einloggen', 'Log in'],
        'login.forgot' => ['Passwort vergessen?', 'Forgot password?'],
        'login.no_account' => ['Noch kein Konto?', 'No account yet?'],
        'register.title' => ['Registrieren', 'Register'],
        'home.members' => ['Mitglieder', 'Members'],
        'home.articles' => ['Artikel', 'Articles'],
        'home.projects' => ['Projekte', 'Projects'],
        'home.events' => ['Events', 'Events'],
    ];
    return $dict;
}

/** Übersetzung mit Platzhaltern {name}. Unbekannter Schlüssel = Schlüssel selbst. */
function t(string $key, array $params = []): string
{
    $dict = i18nDict();
    if (!isset($dict[$key])) return $key;
    $lang=currentLang(); $text=$lang==='de'?$dict[$key][0]:(i18nPhrases($lang)[$dict[$key][0]] ?? $dict[$key][1]);
    foreach ($params as $k => $v) {
        $text = str_replace('{' . $k . '}', (string) $v, $text);
    }
    return $text;
}

/** Menü-Label übersetzen (nur Standard-Punkte; eigene Labels bleiben). */
function i18nMenuLabel(array $item): string
{
    $key = 'menu.' . (string) ($item['item_key'] ?? '');
    if (currentLang() !== 'de' && isset(i18nDict()[$key])) return t($key);
    return (string) ($item['label'] ?? '');
}

function i18nGroupLabel(string $groupKey, string $fallback): string
{
    $map = ['inhalte' => 'nav.content', 'community' => 'nav.community', 'mein-bereich' => 'nav.my_area', 'konto' => 'nav.account'];
    if (isset($map[$groupKey])) return t($map[$groupKey]);
    return $fallback;
}


/** v10.3.1: Statische UI-Phrasen der Kernseiten (Homepage/Login/Wall/
 * Einstellungen/Forum/Shop/Gruppen/Mitglieder/Footer). Inhalte bleiben. */
function i18nPhrases(?string $lang=null): array { static $cache=[]; $lang=$lang===null?currentLang():i18nNormalize($lang); if(isset($cache[$lang]))return $cache[$lang]; if($lang==='de')return $cache[$lang]=[]; $m=[
'Über die Community'=>'About the community','Was gibt’s Neues?'=>"What's new?",'Was gibt\'s Neues?'=>"What's new?",
'Die Wall ist nur für Mitglieder'=>'The wall is for members only','Diskussionen nur für Mitglieder'=>'Discussions for members only',
'Hilfe & Support, Gaming, Coding und Community-Themen — bewusst hinter dem Login.'=>'Help & support, gaming, coding and community topics — intentionally behind login.',
'Namen sehen nur Mitglieder —'=>'Names are visible to members only —','Noch keine Beiträge auf der Wall —'=>'No wall posts yet —','schreib den ersten!'=>'write the first one!',
'Noch keine Forum-Themen —'=>'No forum topics yet —','starte das erste!'=>'start the first one!','Zum Forum ↗'=>'Go to forum ↗','Zur Wall ↗'=>'Go to wall ↗',
'Community in Zahlen'=>'Community in numbers','Beiträge heute'=>'Posts today','Mitglieder'=>'Members','Spieler online'=>'Players online','Jetzt online'=>'Online now',
'Neueste Artikel'=>'Latest articles','Alle Artikel'=>'All articles','Noch keine Artikel vorhanden.'=>'No articles yet.','Artikel & Blog'=>'Articles & blog','Lesen ↗'=>'Read ↗',
'Meine Projekte'=>'My projects','Alle Projekte'=>'All projects','Noch keine Projekte eingetragen.'=>'No projects yet.','Projekte & Code'=>'Projects & code',
'Punkte-Shop & Badges'=>'Points shop & badges','Sammeln, freischalten, zeigen'=>'Collect, unlock, show off','Zum Shop ↗'=>'Go to shop ↗','Alle Badges ansehen ↗'=>'View all badges ↗',
'Top-Punkte'=>'Top points','Diese Woche wurden noch keine Punkte vergeben.'=>'No points awarded this week yet.','Quests & Rangliste →'=>'Quests & leaderboard →',
'Neueste Mitglieder'=>'Newest members','Alle Mitglieder'=>'All members','dabei seit'=>'member since','Mitglied werden'=>'Become a member','Einloggen'=>'Log in','einloggen'=>'log in',
'Unser Discord für Gaming, Coding und Community — komm dazu und sag Hallo!'=>'Our Discord for gaming, coding and community — join us and say hello!','Discord beitreten ↗'=>'Join Discord ↗',
'Partner werden?'=>'Become a partner?','Community, Server oder Projekt? Stell dich hier vor und werde Teil des Netzwerks.'=>'Community, server or project? Introduce yourself and become part of the network.',
'Jetzt bewerben'=>'Apply now','Unsere Partner'=>'Our partners','Alle Partner ↗'=>'All partners ↗','Alle Events ↗'=>'All events ↗','Countdown läuft …'=>'Countdown running …',
'Noch … bis zum Event.'=>'… until the event.','Adresse kopieren'=>'Copy address','Der Server ist gerade nicht erreichbar — versuch es später noch einmal.'=>'The server is currently unreachable — please try again later.',
'Von der Community-Wall'=>'From the community wall','Forum-Highlights'=>'Forum highlights','News entdecken ↗'=>'Discover news ↗','Streams auch auf Kick'=>'Streams also on Kick',
'Zum Kanal ↗'=>'Go to channel ↗','Kanal ansehen ↗'=>'Watch channel ↗','Clip ansehen ↗'=>'Watch clip ↗','ist gerade live — jetzt zuschauen ↗'=>'is live now — watch now ↗',
'Frohe Weihnachten von Rusher2510'=>'Merry Christmas from Rusher2510','Programmieren'=>'Coding','Live & Community'=>'Live & community','Antworten'=>'Replies','Punkte'=>'Points','erledigt'=>'done',
'Nichts Neues seit deinem letzten Login — du bist auf dem Laufenden!'=>'Nothing new since your last login — you are up to date!','neue Einträge seit deinem letzten Login.'=>'new entries since your last login.',
'Benutzername oder Passwort falsch.'=>'Username or password incorrect.','Melde dich mit deinem Mitglieder-Konto an.'=>'Sign in with your member account.','Benutzername'=>'Username','Passwort vergessen?'=>'Forgot password?','Noch kein Konto?'=>'No account yet?',
'Registrieren'=>'Register','Passwort'=>'Password','E-Mail'=>'Email','Aktuelles Passwort'=>'Current password','Neues Passwort'=>'New password','Wiederholen'=>'Repeat','Bestätigung'=>'Confirmation',
'Teile Neuigkeiten, Bilder und Videos mit der Community.'=>'Share news, pictures and videos with the community.','Deine Story'=>'Your story','Was gibt es Neues?'=>"What's new?",
'Beitrag posten'=>'Post','Posten'=>'Post','Kommentieren'=>'Comment','Kommentare'=>'Comments','Gefällt mir'=>'Like','Teilen'=>'Share','Melden'=>'Report','Löschen'=>'Delete','Bearbeiten'=>'Edit','Speichern'=>'Save','Abbrechen'=>'Cancel','Zurück'=>'Back','Weiter'=>'Next','Suchen'=>'Search','Suche'=>'Search',
'Einstellungen'=>'Settings','Profil'=>'Profile','Privatsphäre'=>'Privacy','Benachrichtigungen'=>'Notifications','Sicherheit'=>'Security','Darstellung'=>'Appearance','Medien'=>'Media','Beiträge & Gruppen'=>'Posts & groups','Daten & Konto'=>'Data & account',
'Profil speichern'=>'Save profile','Privatsphäre speichern'=>'Save privacy','Benachrichtigungen speichern'=>'Save notifications','Darstellung speichern'=>'Save appearance','Medien speichern'=>'Save media','Bereiche speichern'=>'Save sections','Standards speichern'=>'Save defaults',
'Anzeige-Name'=>'Display name','Ort'=>'Location','Geburtstag'=>'Birthday','Geschlecht (optional)'=>'Gender (optional)','Pronomen (optional)'=>'Pronouns (optional)','Interessen'=>'Interests','Plattformen'=>'Platforms','Lieblingsspiel'=>'Favourite game','Verbundene Konten / Links'=>'Connected accounts / links',
'Avatar, Banner/Cover und Profil-Design bearbeiten'=>'Edit avatar, banner/cover and profile design','Profil ansehen'=>'View profile','Benutzername & Profil-URL'=>'Username & profile URL','Neuer Benutzername'=>'New username','Benutzername ändern'=>'Change username','Änderung alle 30 Tage.'=>'Can be changed every 30 days.',
'Profil-Bereiche'=>'Profile sections','Reihenfolge mit Zahlen, Sichtbarkeit per Häkchen. Hervorgehobene IDs kommagetrennt.'=>'Order with numbers, visibility via checkboxes. Featured IDs comma-separated.',
'Hervorgehobene Freunde (IDs)'=>'Featured friends (IDs)','Hervorgehobene Gruppen (IDs)'=>'Featured groups (IDs)','Hervorgehobene Fotos (IDs)'=>'Featured photos (IDs)',
'Blockiert & stummgeschaltet'=>'Blocked & muted','Niemand blockiert oder stummgeschaltet.'=>'Nobody blocked or muted.','Entblocken'=>'Unblock','Stumm aufheben'=>'Unmute','Markierungen zur Prüfung'=>'Tags to review','Keine offenen Markierungen.'=>'No open tags.','Ablehnen'=>'Decline','Anzeigen'=>'Show',
'E-Mail ändern'=>'Change email','Passwort ändern'=>'Change password','Sitzungen & Geräte'=>'Sessions & devices','Abmelden'=>'Log out','Login-Verlauf'=>'Login history','Kein Verlauf verfügbar.'=>'No history available.','Aktuell:'=>'Current:','2FA verwalten'=>'Manage 2FA',
'Farbmodus'=>'Colour mode','Automatisch'=>'Automatic','Hell'=>'Light','Dunkel'=>'Dark','Schriftgröße'=>'Font size','Klein'=>'Small','Normal'=>'Normal','Groß'=>'Large','Sehr groß'=>'Extra large','Zeitzone'=>'Time zone','Datumsformat'=>'Date format','Zeitformat'=>'Time format','24 Stunden'=>'24 hours','12 Stunden'=>'12 hours',
'Medienqualität'=>'Media quality','Niedrig'=>'Low','Mittel'=>'Medium','Hoch'=>'High','Standard-Zielgruppe Wall'=>'Default wall audience','Standard-Zielgruppe Gruppenbeiträge'=>'Default group post audience','Eingeloggte Mitglieder'=>'Logged-in members','Nur Freunde'=>'Friends only','Nur ich'=>'Only me',
'Meine Daten als JSON exportieren'=>'Export my data as JSON','Konto deaktivieren'=>'Deactivate account','Profil wird versteckt und Login gesperrt, bis ein Admin es reaktiviert.'=>'Profile is hidden and login locked until an admin reactivates it.','Konto löschen / anonymisieren'=>'Delete / anonymise account','Konto endgültig anonymisieren'=>'Permanently anonymise account',
'Forum'=>'Forum','Gruppen'=>'Groups','Freunde'=>'Friends','Chat'=>'Chat','Clips'=>'Clips','Punkte-Shop'=>'Points shop','Glücksrad'=>'Wheel of fortune','Inventar'=>'Inventory','Badges'=>'Badges','Lesezeichen'=>'Bookmarks','Mein Profil'=>'My profile','Profil bearbeiten'=>'Edit profile','Was ist neu'=>"What's new",
'Impressum'=>'Imprint','Datenschutz'=>'Privacy','Kontakt'=>'Contact','Regeln'=>'Rules','Einspruch gegen Sperre'=>'Appeal a ban','Entdecken'=>'Discover','Rechtliches'=>'Legal','Mitglieder online'=>'members online',
'Menü öffnen'=>'Open menu','Menü schließen'=>'Close menu','Hauptmenü'=>'Main menu','Mobiles Menü'=>'Mobile menu','Menü durchsuchen …'=>'Search menu …','Kein Menüpunkt gefunden.'=>'No menu item found.','Schnellzugriff'=>'Quick access',
'Farbmodus: Automatisch. Klicken zum Wechseln'=>'Colour mode: Automatic. Click to change','Farbmodus: Hell. Klicken zum Wechseln'=>'Colour mode: Light. Click to change','Farbmodus: Dunkel. Klicken zum Wechseln'=>'Colour mode: Dark. Click to change',
'Chats'=>'Chats','Chat-Seite'=>'Chat page','Online'=>'Online','Neuer Chat'=>'New chat','Räume & private Chats — synchron zur Chat-Seite'=>'Rooms & private chats — synced with the chat page','Räume'=>'Rooms','Neu'=>'New','Chats, Mitglieder, Texte suchen …'=>'Search chats, members, messages …','Texte'=>'Messages','Chats werden geladen …'=>'Loading chats …','Erwähnungen'=>'Mentions','Chat-Leiste schließen'=>'Close chat bar','Chat-Seite öffnen (synchron mit dieser Leiste)'=>'Open chat page (synced with this bar)',
'Jetzt Mitglied werden.'=>'Become a member now.','Mitglieder, Wall, Squads, Forum, Events und mehr.'=>'Members, wall, groups, forum, events and more.','Melde dich bei der rusher2510-Community an: Wall, Forum, Gruppen, Chat und Events warten auf dich.'=>'Sign in to the rusher2510 community: wall, forum, groups, chat and events are waiting for you.','Glückwunsch — du hast Level'=>'Congratulations — you reached level','erreicht!'=>'!',
];
 // v10.3.6: grosses Zusatz-Woerterbuch + Kernsprachen + Admin-Overrides.
 $extraFile=__DIR__.'/i18n_extra.php'; if(is_file($extraFile)){ require_once $extraFile; if(function_exists('i18nExtraPhrases')) $m=array_merge($m,i18nExtraPhrases($lang)); }
 foreach(i18nOverrides($lang) as $src=>$dst){ if($dst!=='')$m[$src]=$dst; }
 uksort($m,fn($a,$b)=>mb_strlen($b)<=>mb_strlen($a)); return $cache[$lang]=$m; }
function i18nOverrides(string $lang): array { static $cache=[]; if(isset($cache[$lang]))return $cache[$lang]; $out=[];
 try{ if(function_exists('getPDO')){ $st=getPDO()->prepare('SELECT source_text,translation FROM {i18n_translations} WHERE lang=:l'); $st->execute([':l'=>$lang]); foreach($st->fetchAll() as $r)$out[(string)$r['source_text']]=(string)$r['translation']; } }catch(Throwable $e){}
 return $cache[$lang]=$out; }
function i18nDynamicPatterns(string $lang): array { if($lang!=='en')return [];
 return [
  ['/(\d+) Mitglieder\b/','$1 members'],['/(\d+) Mitglied\b/','$1 member'],['/(\d+) Beiträge\b/','$1 posts'],['/(\d+) Beitrag\b/','$1 post'],
  ['/(\d+) Kommentare\b/','$1 comments'],['/(\d+) Kommentar\b/','$1 comment'],['/(\d+) Antworten\b/','$1 replies'],['/(\d+) Antwort\b/','$1 reply'],
  ['/(\d+) Themen\b/','$1 topics'],['/(\d+) Thema\b/','$1 topic'],['/(\d+) Gruppen\b/','$1 groups'],['/(\d+) Freunde\b/','$1 friends'],
  ['/(\d+) Punkte\b/','$1 points'],['/(\d+) Stimmen\b/','$1 votes'],['/(\d+) Teilnehmer\b/','$1 participants'],['/(\d+) Treffer\b/','$1 results'],
  ['/(\d+) Nachrichten\b/','$1 messages'],['/(\d+) Nachricht\b/','$1 message'],['/(\d+) Benachrichtigungen\b/','$1 notifications'],
  ['/vor (\d+) Minuten\b/','$1 minutes ago'],['/vor (\d+) Minute\b/','$1 minute ago'],['/vor (\d+) Stunden\b/','$1 hours ago'],['/vor (\d+) Stunde\b/','$1 hour ago'],
  ['/vor (\d+) Tagen\b/','$1 days ago'],['/vor (\d+) Tag\b/','$1 day ago'],['/vor (\d+) Wochen\b/','$1 weeks ago'],['/vor (\d+) Monaten\b/','$1 months ago'],['/vor (\d+) Jahren\b/','$1 years ago'],
  ['/\bgerade eben\b/','just now'],['/\bHeute\b/','Today'],['/\bGestern\b/','Yesterday'],['/\bMorgen\b/','Tomorrow'],
  ['/Seite (\d+) von (\d+)/','Page $1 of $2'],['/(\d+) Zeichen\b/','$1 characters'],['/Level (\d+) erreicht/','Level $1 reached'],
 ]; }
function i18nTranslateText(string $text,string $lang): string { static $regexCache=[]; static $cache=[]; $ck=$lang.'\0'.$text; if(isset($cache[$ck]))return $cache[$ck]; if(trim($text)===''||!preg_match('/[A-Za-zÄÖÜäöüß]/u',$text))return $cache[$ck]=$text;
 $map=i18nPhrases($lang); foreach($map as $k=>$v){$ek=htmlspecialchars($k,ENT_QUOTES,'UTF-8'); if($ek!==$k&&!isset($map[$ek]))$map[$ek]=htmlspecialchars($v,ENT_QUOTES,'UTF-8');}
 if(!isset($regexCache[$lang])){ $regexCache[$lang]=[];
   foreach(array_chunk(array_keys($map),250) as $chunk){ $alts=array_map(fn($k)=>preg_quote($k,'/'),$chunk);
     $regexCache[$lang][]='/(?<![\p{L}\p{N}_])(?:'.implode('|',$alts).')(?![\p{L}\p{N}_])/u'; } }
 $out=$text; foreach($regexCache[$lang] as $re){ $out=preg_replace_callback($re,fn($m)=>$map[$m[0]]??$m[0],$out)??$out; }
 foreach(i18nDynamicPatterns($lang) as [$re,$rep])$out=preg_replace($re,$rep,$out)??$out; return $cache[$ck]=$out; }
function i18nTranslateHtml(string $html): string {
 $lang=currentLang(); if($lang==='de')return $html;
 foreach(headers_list() as $h){ if(stripos($h,'Content-Type:')===0 && stripos($h,'text/html')===false) return $html; }
 $protected=[]; $html=preg_replace_callback('/<(script|style|textarea|code|pre)\b[^>]*>.*?<\/\1\s*>/is',function($m)use(&$protected){$protected[]=$m[0];return "\x00I18N".(count($protected)-1)."\x00";},$html)??$html;
 $parts=preg_split('/(<[^>]+>)/',$html,-1,PREG_SPLIT_DELIM_CAPTURE); if($parts===false)return $html;
 $skipStack=[]; $void=['br','hr','img','input','meta','link','source','wbr','col','area','base','embed','track','param'];
 $skipClass='/(^|\s)(user-content|post-content|wall-post-text|comment-text|article-content|message-text|chat-message-text|forum-post-text|group-post-text|clip-caption|bio-text|profile-bio|i18n-skip)(\s|$)/';
 foreach($parts as $i=>$part){ if($part==='')continue;
  if($part[0]==='<'){
   if(preg_match('/^<\s*\/\s*([a-z0-9]+)/i',$part,$mm)){ $tag=strtolower($mm[1]); for($j=count($skipStack)-1;$j>=0;$j--){ if($skipStack[$j]===$tag){array_splice($skipStack,$j);break;} } continue; }
   if(preg_match('/^<\s*([a-z0-9]+)([^>]*)>/is',$part,$mm)){ $tag=strtolower($mm[1]); $attrs=$mm[2];
     $isSkip=in_array($tag,['script','style','textarea','code','pre'],true)||preg_match('/data-i18n-skip/i',$attrs)||(preg_match('/class="([^"]*)"/i',$attrs,$cm)&&preg_match($skipClass,$cm[1]));
     if($isSkip&&!in_array($tag,$void,true))$skipStack[]=$tag;
     if(!$skipStack){ $parts[$i]=preg_replace_callback('/\b(title|placeholder|aria-label|alt)="([^"]*)"/',fn($x)=>$x[1].'="'.i18nTranslateText($x[2],$lang).'"',$part);
       if($tag==='input'&&preg_match('/type="(submit|button)"/i',$attrs))$parts[$i]=preg_replace_callback('/\bvalue="([^"]*)"/',fn($x)=>'value="'.i18nTranslateText($x[1],$lang).'"',$parts[$i]); }
   }
   continue; }
  if(!$skipStack)$parts[$i]=i18nTranslateText($part,$lang); }
 $html=implode('',$parts); foreach($protected as $pi=>$pv)$html=str_replace("\x00I18N".$pi."\x00",$pv,$html);
 // Dynamische JS-Texte (Chat/Wall) clientseitig nachuebersetzen.
 if(str_contains($html,'</body>')&&!str_contains($html,'R2510_I18N')){
  $json=json_encode(i18nPhrases($lang),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  $js='<script>window.R2510_I18N='.$json.';(function(){var M=window.R2510_I18N,K=Object.keys(M).sort(function(a,b){return b.length-a.length}),skip="script,style,textarea,code,pre,.user-content,.post-content,.wall-post-text,.comment-text,.article-content,.message-text,.chat-message-text,.forum-post-text,.group-post-text,.clip-caption,.bio-text,.profile-bio,.i18n-skip,[data-i18n-skip]";function esc(x){return x.replace(/[.*+?^${}()|[\]\\]/g,"\\$&")}var RE=[];for(var j=0;j<K.length;j+=250)RE.push(new RegExp("(?<![\\p{L}\\p{N}_])(?:"+K.slice(j,j+250).map(esc).join("|")+")(?![\\p{L}\\p{N}_])","gu"));function tr(s){RE.forEach(function(re){s=s.replace(re,function(m){return M[m]||m})});return s}function walk(n){if(n.nodeType===3){if(n.parentElement&&!n.parentElement.closest(skip)){var v=tr(n.nodeValue);if(v!==n.nodeValue)n.nodeValue=v}return}if(n.nodeType!==1||n.closest&&n.closest(skip))return;["title","placeholder","aria-label","alt"].forEach(function(a){if(n.hasAttribute&&n.hasAttribute(a))n.setAttribute(a,tr(n.getAttribute(a)))});n.childNodes.forEach(walk)}walk(document.body);new MutationObserver(function(ms){ms.forEach(function(m){m.addedNodes.forEach(walk);if(m.type==="characterData")walk(m.target)})}).observe(document.body,{childList:true,subtree:true,characterData:true});})();</script>';
  $html=str_replace('</body>',$js.'</body>',$html);
 }
 return $html;
}
function i18nStartBuffer(): void { $script=basename((string)($_SERVER['SCRIPT_NAME']??''));
 if(currentLang()!=='de'&&!isset($GLOBALS['i18nBuffer'])&&!preg_match('/(api|cron|download|export)/i',$script)){$GLOBALS['i18nBuffer']=true; ob_start('i18nTranslateHtml',0);} }

/** Sprach-Umschalter (DE | EN) als kleine Links, Rücksprung auf diese Seite. */
function i18nSwitcherHtml(): string
{
    if(!i18nEnabled())return '';
    $langs=i18nAllLanguages(); $active=array_filter($langs,fn($r)=>!empty($r['active'])); if(count($active)<2)return '';
    $current=currentLang(); $back=basename((string)($_SERVER['SCRIPT_NAME']??'index.php')); $qs=(string)($_SERVER['QUERY_STRING']??'');
    parse_str($qs,$q); unset($q['lang']); if($q)$back.='?'.http_build_query($q);
    $out='<span class="lang-switch"><label class="sr-only">'.e(t('nav.switch_language')).'</label><select class="lang-switch-select" aria-label="'.e(t('nav.switch_language')).'" onchange="if(this.value)location.href=this.value">';
    foreach($active as $code=>$row){ $sel=$code===$current?' selected':'';
      $out.='<option value="sprache.php?lang='.e($code).'&amp;back='.urlencode($back).'"'.$sel.'>'.e($row['flag']).' '.strtoupper(e($code)).'</option>'; }
    return $out.'</select></span>';
}
