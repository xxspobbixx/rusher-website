<?php
// v9.3.0: Partner-Seite im Kern (ersetzt/ergänzt das alte
// Partner-Seiten-Plugin). Daten: partners + partner_applications.
// Pflege: Admin → Community → Partner. Öffentlich: partner.php.
declare(strict_types=1);

function partnerCategories(): array
{
    return ['Community', 'Gaming', 'Streaming', 'Coding', 'Server', 'Shop', 'Sonstiges'];
}

/** Nur http/https-URLs, sonst ''. */
function partnerValidUrl(string $url): string
{
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return '';
    }
    return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : '';
}

/** Anzeigbare Bildquelle: Upload aus uploads/partner/ oder http/https. */
function partnerImageSrc(string $path): string
{
    $path = trim($path);
    if (str_starts_with($path, 'uploads/partner/') && !str_contains($path, '..')
        && preg_match('#^uploads/partner/[A-Za-z0-9._-]+$#', $path) === 1) {
        return $path;
    }
    return partnerValidUrl($path);
}

function partnerTableExists(string $table): bool
{
    try {
        $stmt = getPDO()->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute([':t' => R2510PDO::rewriteSql('{' . $table . '}')]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $ex) {
        return false;
    }
}

/** Aktive Partner (featured zuerst, dann Reihenfolge). */
function partnerList(bool $onlyActive = true, string $search = '', string $category = '', int $limit = 200): array
{
    if (!partnerTableExists('partners')) {
        return [];
    }
    try {
        $where = $onlyActive ? ['active = 1'] : ['1 = 1'];
        $params = [];
        if (trim($search) !== '') {
            $where[] = '(name LIKE :q OR description LIKE :q OR category LIKE :q)';
            $params[':q'] = '%' . trim($search) . '%';
        }
        if ($category !== '') {
            $where[] = 'category = :cat';
            $params[':cat'] = $category;
        }
        $stmt = getPDO()->prepare('SELECT * FROM {partners} WHERE ' . implode(' AND ', $where)
            . ' ORDER BY featured DESC, sort_order ASC, id ASC LIMIT :lim');
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $ex) {
        return [];
    }
}

function partnerFeatured(int $limit = 6): array
{
    $all = partnerList(true, '', '', 50);
    $featured = array_values(array_filter($all, static fn(array $p): bool => !empty($p['featured'])));
    return array_slice($featured !== [] ? $featured : $all, 0, max(1, $limit));
}

function partnerStats(): array
{
    $stats = ['total' => 0, 'active' => 0, 'featured' => 0, 'clicks' => 0, 'applications_open' => 0];
    try {
        if (partnerTableExists('partners')) {
            $row = getPDO()->query('SELECT COUNT(*) total, COALESCE(SUM(active),0) active, COALESCE(SUM(featured),0) featured, COALESCE(SUM(clicks),0) clicks FROM {partners}')->fetch();
            if (is_array($row)) {
                foreach (['total', 'active', 'featured', 'clicks'] as $k) {
                    $stats[$k] = (int) ($row[$k] ?? 0);
                }
            }
        }
        if (partnerTableExists('partner_applications')) {
            $stats['applications_open'] = (int) getPDO()->query("SELECT COUNT(*) FROM {partner_applications} WHERE status = 'offen'")->fetchColumn();
        }
    } catch (Throwable $ex) {
    }
    return $stats;
}

/** Partner-Karte (Startseite + Partner-Seite). */
function partnerCardHtml(array $p, bool $compact = false): string
{
    $logo = partnerImageSrc((string) ($p['logo'] ?? ''));
    $banner = partnerImageSrc((string) ($p['banner'] ?? ''));
    $initial = mb_strtoupper(mb_substr(trim((string) $p['name']), 0, 1));
    $links = [];
    foreach ([
        ['website_url', '🌐 Website'], ['discord_url', '💬 Discord'], ['twitch_url', '🟣 Twitch'],
        ['youtube_url', '▶️ YouTube'], ['kick_url', '🟢 Kick'],
    ] as [$field, $label]) {
        $url = partnerValidUrl((string) ($p[$field] ?? ''));
        if ($url !== '') {
            $links[] = [$field, $label, $url];
        }
    }
    ob_start();
    ?>
    <article class="partner-card<?php echo !empty($p['featured']) ? ' is-featured' : ''; ?><?php echo $compact ? ' is-compact' : ''; ?>">
      <?php if ($banner !== ''): ?><div class="partner-banner"><img src="<?php echo e($banner); ?>" alt="" loading="lazy"></div><?php endif; ?>
      <div class="partner-card-body">
        <div class="partner-card-head">
          <?php if ($logo !== ''): ?><img class="partner-logo" src="<?php echo e($logo); ?>" alt="Logo von <?php echo e((string) $p['name']); ?>" loading="lazy">
          <?php else: ?><span class="partner-logo partner-logo-initial" aria-hidden="true"><?php echo e($initial !== '' ? $initial : '🤝'); ?></span><?php endif; ?>
          <div class="partner-card-title">
            <h3><?php echo e((string) $p['name']); ?><?php echo !empty($p['featured']) ? ' <span class="partner-featured-badge">★ Partner</span>' : ''; ?></h3>
            <?php if (trim((string) ($p['category'] ?? '')) !== ''): ?><p class="partner-category"><?php echo e((string) $p['category']); ?></p><?php endif; ?>
          </div>
        </div>
        <?php if (trim((string) ($p['description'] ?? '')) !== ''): ?><p class="partner-desc"><?php echo e((string) $p['description']); ?></p><?php endif; ?>
        <?php if ($links !== []): ?>
        <p class="partner-links">
          <?php foreach ($links as [$field, $label, $url]): ?>
          <a class="btn btn-small<?php echo $field === 'website_url' ? '' : ' btn-ghost'; ?>" href="partner.php?klick=<?php echo (int) $p['id']; ?>&amp;ziel=<?php echo e($field); ?>" target="_blank" rel="noopener"><?php echo e($label); ?> ↗</a>
          <?php endforeach; ?>
        </p>
        <?php endif; ?>
      </div>
    </article>
    <?php
    return (string) ob_get_clean();
}

/**
 * Bild-Upload (Logo/Banner): JPG/PNG/GIF/WebP per getimagesize,
 * max. 4 MB, Zufallsname, uploads/partner/ + .htaccess-Schutz.
 * Rückgabe ['ok'=>bool,'path'=>string,'error'=>string].
 */
function partnerHandleImageUpload(array $file, string $kind): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => '', 'error' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) > 4 * 1024 * 1024) {
        return ['ok' => false, 'path' => '', 'error' => 'Bild-Upload fehlgeschlagen oder größer als 4 MB.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    $info = $tmp !== '' && is_uploaded_file($tmp) ? @getimagesize($tmp) : false;
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if ($info === false || !isset($allowed[$info['mime']])) {
        return ['ok' => false, 'path' => '', 'error' => 'Nur Bilder als JPG, PNG, GIF oder WebP sind erlaubt.'];
    }
    $dir = dirname(__DIR__) . '/uploads/partner';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Upload-Ordner konnte nicht angelegt werden.'];
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "php_flag engine off\nOptions -ExecCGI -Indexes\n<FilesMatch \"\\.(php[0-9]*|phtml|phar|cgi|pl|py|rb|sh|html?|js|shtml|exe|com|bat|htaccess)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    $name = ($kind === 'banner' ? 'banner_' : 'logo_') . bin2hex(random_bytes(8)) . '.' . $allowed[$info['mime']];
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return ['ok' => false, 'path' => '', 'error' => 'Bild konnte nicht gespeichert werden.'];
    }
    return ['ok' => true, 'path' => 'uploads/partner/' . $name, 'error' => ''];
}

function partnerDeleteImageFile(string $path): void
{
    if (preg_match('#^uploads/partner/[A-Za-z0-9._-]+$#', $path) === 1) {
        $file = dirname(__DIR__) . '/' . $path;
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
