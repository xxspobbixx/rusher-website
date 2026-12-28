<?php
// v7.4 Admin: SEO-Einstellungen (System → SEO). Nur Panel-Admins.
// Meta-Description (Standard), Titel-Suffix, Seiten-URL (kanonischer
// Host), robots.txt (bearbeitbar, wird in die Datei im Paket-Root
// geschrieben — mit Schreibbarkeits-Prüfung) und Sitemap-Hinweis.
// Änderungen werden im Audit-Log protokolliert.
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/seo.php';
requireLogin();
$pdo = getPDO();
$msg = '';
$msgError = '';
$robotsPath = __DIR__ . '/../robots.txt';
$robotsCurrent = is_file($robotsPath) ? (string) file_get_contents($robotsPath) : seoDefaultRobotsTxt(seoSiteUrl());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // v7.4.1: Sitemap neu erzeugen (statische Datei — s. seoWriteStaticSitemap()).
    if ((string) ($_POST['action'] ?? '') === 'sitemap_regen') {
        $ok = seoWriteStaticSitemap();
        auditLog('seo_sitemap', 'Statische Sitemap neu erzeugt (' . ($ok ? 'OK' : 'FEHLER — Datei nicht beschreibbar?') . ').');
        $msg = $ok ? 'Sitemap neu erzeugt (sitemap.xml im Paket-Root).' : 'Sitemap konnte nicht geschrieben werden — Datei-Rechte für sitemap.xml prüfen.';
        if (!$ok) {
            $msgError = 'Hinweis: sitemap.xml ist nicht beschreibbar. Datei-Rechte prüfen oder sitemap.xml per FTP ersetzen.';
        }
    } else {
    $desc = seoCleanText(trim((string) ($_POST['seo_meta_description'] ?? '')), 155);
    $suffix = trim((string) ($_POST['seo_title_suffix'] ?? ''));
    $siteUrl = rtrim(trim((string) ($_POST['site_url'] ?? '')), '/');
    if ($desc === '') {
        $desc = 'Rusher-Website – Gaming, Coding & Streaming Community: Mitglieder, Wall, Gruppen, Forum, Events und mehr. Jetzt Mitglied werden.';
    }
    if ($suffix === '') {
        $suffix = 'rusher2510 – Gaming, Coding & Streaming';
    }
    if ($siteUrl === '' || !preg_match('#^https?://[a-z0-9.\-]+(:\d+)?$#i', $siteUrl)) {
        $siteUrl = 'https://forum.rusher2510.de';
    }
    setSetting('seo_meta_description', $desc);
    setSetting('seo_title_suffix', $suffix);
    setSetting('site_url', $siteUrl);
    $aboutText = trim((string) ($_POST['home_about_text'] ?? ''));
    if ($aboutText === '') { $aboutText = seoHomeAboutDefaultText(); }
    setSetting('home_about_text', mb_substr($aboutText, 0, 20000));
    // robots.txt speichern (nur wenn die Datei beschreibbar ist).
    $robotsNew = (string) ($_POST['robots_txt'] ?? '');
    $robotsSaved = null;
    if ($robotsNew !== '' && $robotsNew !== $robotsCurrent) {
        if (is_writable($robotsPath) || (!is_file($robotsPath) && is_writable(dirname($robotsPath)))) {
            $written = file_put_contents($robotsPath, $robotsNew);
            $robotsSaved = $written !== false;
            if ($robotsSaved) {
                $robotsCurrent = $robotsNew;
            }
        } else {
            $robotsSaved = false;
        }
    }
    auditLog('seo_geaendert', 'SEO-Einstellungen gespeichert (Meta-Description, Titel-Suffix, Seiten-URL, Über-die-Community-Text' . ($robotsSaved === true ? ', robots.txt' : '') . ').');
    $msg = 'SEO-Einstellungen gespeichert.';
    if ($robotsSaved === false) {
        $msgError = 'Hinweis: robots.txt konnte nicht geschrieben werden (Datei nicht beschreibbar) — die SEO-Einstellungen sind trotzdem gespeichert. Datei-Rechte prüfen oder robots.txt per FTP ersetzen.';
    }
    } // else: kein sitemap_regen — normale SEO-Einstellungen
}
$values = [];
foreach ($pdo->query('SELECT `key`, `value` FROM {settings}')->fetchAll() as $row) {
    $values[$row['key']] = (string) $row['value'];
}
$seoDesc = (string) ($values['seo_meta_description'] ?? seoDefaultDescription());
$seoSuffix = (string) ($values['seo_title_suffix'] ?? seoTitleSuffix());
$seoSiteUrl = (string) ($values['site_url'] ?? 'https://forum.rusher2510.de');
$homeAboutText = trim((string) ($values['home_about_text'] ?? '')) !== '' ? (string) $values['home_about_text'] : seoHomeAboutDefaultText();
$base = rtrim($seoSiteUrl, '/');
?>
<?php admin_page_start('SEO', 'seo', ['subtitle' => 'Meta-Description, Titel, kanonische URL, robots.txt und Sitemap — die SEO-Grundlagen aus v7.4 (Seobility-Check 2026-12-10: On-page 73 %).']); ?>
<?php if ($msg !== ''): ?><p class="alert"><?php echo e($msg); ?></p><?php endif; ?>
<?php if ($msgError !== ''): ?><p class="alert" style="border-color:#f59e0b"><?php echo e($msgError); ?></p><?php endif; ?>
<div class="card">
<form method="post" action="seo.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
  <label>Standard-Meta-Description (Startseite, max. 155 Zeichen)
    <textarea name="seo_meta_description" rows="3" maxlength="160"><?php echo e($seoDesc); ?></textarea>
  </label>
  <p class="muted small">Andere Seiten bekommen ihre Description aus ihrem Inhalt (Artikel, Projekte, News, Events, Forum) bzw. eine kurze eigene (Login, Registrieren). Mitglieder-Seiten erhalten <code>noindex</code>.</p>
  <label>SEO-Titel-Suffix (wird an jeden Seitentitel angehängt)
    <input type="text" name="seo_title_suffix" value="<?php echo e($seoSuffix); ?>">
  </label>
  <p class="muted small">Format: „&lt;Seitentitel&gt; | rusher2510 – Gaming, Coding &amp; Streaming". Startseite: „rusher2510 – Gaming, Coding &amp; Streaming Community".</p>
  <label>Seiten-URL (kanonischer Host für Canonical, Open Graph und Sitemap)
    <input type="text" name="site_url" value="<?php echo e($seoSiteUrl); ?>" placeholder="https://forum.rusher2510.de">
  </label>
  <label>SEO-Text „Über die Community“ (Startseite, unten)
    <textarea name="home_about_text" rows="16"><?php echo e($homeAboutText); ?></textarea>
  </label>
  <p class="muted small">Leerzeile = neuer Absatz, Zeile mit <code>## </code> am Anfang = Zwischenüberschrift. HTML wird nicht übernommen. Leer speichern setzt den Standardtext zurück.</p>
  <label>robots.txt (wird in die Datei <code>robots.txt</code> im Paket-Root geschrieben)
    <textarea name="robots_txt" rows="18" spellcheck="false"><?php echo e($robotsCurrent); ?></textarea>
  </label>
  <?php if (!is_writable($robotsPath) && !(!is_file($robotsPath) && is_writable(dirname($robotsPath)))): ?>
    <p class="alert">robots.txt ist nicht beschreibbar — Änderungen hier werden nicht gespeichert. Datei-Rechte prüfen.</p>
  <?php endif; ?>
  <h2>Sitemap</h2>
  <p>Die Sitemap liegt als echte Datei <code>sitemap.xml</code> im Paket-Root — sie wird bei jedem Speichern von Artikeln, News, Events und Forum-Kategorien automatisch neu erzeugt. Auf nginx-Servern greift der .htaccess-Rewrite nicht, deshalb ist die statische Datei Pflicht (v7.4.1-Fix: /sitemap.xml lieferte vorher die Startseiten-HTML statt XML). Sie enthält nur öffentliche Seiten, Artikel, News, Events und öffentlich lesbare Forum-Kategorien (keine Mitglieder-URLs).</p>
  <?php
    // v7.4.1: Status der statischen Sitemap.
    $sitemapPath = __DIR__ . '/../sitemap.xml';
    $sitemapInfo = is_file($sitemapPath) ? ('vorhanden, ' . number_format(filesize($sitemapPath), 0, ',', '.') . ' Bytes, Stand ' . date('d.m.Y H:i', (int) filemtime($sitemapPath)) . ' Uhr') : 'FEHLT — bitte unten neu erzeugen';
  ?>
  <p class="muted">Status: <?php echo e($sitemapInfo); ?></p>
  <p><a class="btn btn-ghost" href="<?php echo e($base); ?>/sitemap.xml" target="_blank" rel="noopener">sitemap.xml ansehen ↗</a>
     <a class="btn btn-ghost" href="<?php echo e($base); ?>/robots.txt" target="_blank" rel="noopener">robots.txt ansehen ↗</a>
     <button class="btn btn-secondary" type="submit" name="action" value="sitemap_regen">Sitemap neu erzeugen</button></p>
  <h2>Favicon &amp; Open-Graph-Bild</h2>
  <p class="muted">Favicon: <code>assets/img/favicon.svg</code> (wird auch als Apple-Touch-Icon genutzt). Open-Graph-Bild: <code>assets/img/og-image.svg</code>. Beide Dateien liegen im Paket und werden auf jeder Seite im <code>&lt;head&gt;</code> verlinkt — hier gibt es nichts zu konfigurieren.</p>
  <button class="btn" type="submit">Speichern</button>
</form>
</div>
<?php admin_page_end(); ?>
