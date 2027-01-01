<?php
declare(strict_types=1);

require_once __DIR__ . '/affiliates.php';

function ec_ensure_tables(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_merchants (
        id INT AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(80) NOT NULL UNIQUE,
        name VARCHAR(120) NOT NULL,
        region ENUM('domestic','international') NOT NULL DEFAULT 'domestic',
        allowed_domains TEXT NOT NULL,
        network_name VARCHAR(80) NOT NULL DEFAULT 'Direct',
        default_commission_pct DECIMAL(5,2) NOT NULL DEFAULT 3.00,
        cookie_days SMALLINT UNSIGNED NOT NULL DEFAULT 30,
        health_status ENUM('healthy','degraded','broken') NOT NULL DEFAULT 'healthy',
        last_checked_at DATETIME NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_click_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        offer_id INT NOT NULL,
        article_slug VARCHAR(180) NOT NULL DEFAULT '',
        placement VARCHAR(60) NOT NULL DEFAULT 'partner_hub',
        visitor_hash CHAR(64) NOT NULL,
        traffic_source VARCHAR(60) NOT NULL DEFAULT 'direct',
        country_code CHAR(2) NOT NULL DEFAULT 'ID',
        utm_source VARCHAR(60) NOT NULL DEFAULT '',
        utm_campaign VARCHAR(80) NOT NULL DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ec_click_offer_date (offer_id, created_at),
        INDEX idx_ec_click_art_date (article_slug, created_at),
        INDEX idx_ec_click_country (country_code, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_conversions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        offer_id INT NOT NULL DEFAULT 0,
        article_slug VARCHAR(180) NOT NULL DEFAULT '',
        merchant_name VARCHAR(120) NOT NULL,
        category VARCHAR(60) NOT NULL DEFAULT 'travel',
        country_code CHAR(2) NOT NULL DEFAULT 'ID',
        order_value_idr BIGINT UNSIGNED NOT NULL DEFAULT 0,
        estimated_commission_idr BIGINT UNSIGNED NOT NULL DEFAULT 0,
        confirmed_commission_idr BIGINT UNSIGNED NOT NULL DEFAULT 0,
        status ENUM('pending','confirmed','reversed') NOT NULL DEFAULT 'pending',
        merchant_ref VARCHAR(120) NOT NULL DEFAULT '',
        event_date DATE NOT NULL,
        reconciled_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ec_conv_date_status (event_date, status),
        INDEX idx_ec_conv_merchant (merchant_name, event_date),
        INDEX idx_ec_conv_art (article_slug, event_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS article_analytics_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        article_slug VARCHAR(180) NOT NULL,
        visitor_hash CHAR(64) NOT NULL,
        is_returning TINYINT(1) NOT NULL DEFAULT 0,
        read_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        max_scroll_pct TINYINT UNSIGNED NOT NULL DEFAULT 0,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        traffic_source VARCHAR(60) NOT NULL DEFAULT 'direct',
        country_code CHAR(2) NOT NULL DEFAULT 'ID',
        event_date DATE NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_ec_art_day_visitor (article_slug, event_date, visitor_hash),
        INDEX idx_ec_art_date (event_date, article_slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $ready = true;
}

function ec_is_bot_or_internal(): bool {
    $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|curl|wget|python|scrapy|httpclient|monitor|uptime/i', $ua)) {
        return true;
    }
    if (function_exists('current_user')) {
        $u = current_user();
        if (is_array($u) && (($u['role'] ?? '') === 'admin')) {
            return true;
        }
    }
    return false;
}

function ec_daily_visitor_hash(): string {
    $ip = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $day = gmdate('Y-m-d');
    $salt = (string)(app_config()['app_key'] ?? 'vist-ec-privacy-salt');
    return hash('sha256', $day . '|' . $ip . '|' . $ua . '|' . $salt);
}

function ec_detect_country_code(): string {
    $cc = strtoupper(trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? 'ID')));
    if (!preg_match('/^[A-Z]{2}$/', $cc) || $cc === 'XX' || $cc === 'T1') {
        return 'ID';
    }
    return $cc;
}

function ec_detect_traffic_source(string $explicit = ''): string {
    $cand = strtolower(trim($explicit));
    if ($cand !== '' && preg_match('/^[a-z0-9_-]{2,40}$/', $cand)) {
        return $cand;
    }
    $ref = strtolower((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if ($ref === '') {
        return 'direct';
    }
    $host = (string)parse_url($ref, PHP_URL_HOST);
    if ($host === '' || str_contains($host, 'vist.my.id')) {
        return 'internal';
    }
    if (str_contains($host, 'google.') || str_contains($host, 'bing.') || str_contains($host, 'duckduckgo.') || str_contains($host, 'yahoo.')) {
        return 'organic_search';
    }
    if (str_contains($host, 'instagram.') || str_contains($host, 'facebook.') || str_contains($host, 'tiktok.') || str_contains($host, 't.co') || str_contains($host, 'x.com') || str_contains($host, 'whatsapp.')) {
        return 'social';
    }
    return 'referral';
}

function ec_log_click_event(PDO $pdo, int $offerId, array $ctx = []): void {
    if ($offerId <= 0 || ec_is_bot_or_internal()) {
        return;
    }
    try {
        ec_ensure_tables($pdo);
        $artSlug = preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string)($ctx['art'] ?? '')))) ?? '';
        $placement = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($ctx['placement'] ?? 'partner_hub')))) ?? 'partner_hub';
        if ($placement === '') {
            $placement = 'partner_hub';
        }
        $utmSource = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($ctx['utm_source'] ?? '')))) ?? '';
        $utmCampaign = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($ctx['utm_campaign'] ?? '')))) ?? '';
        $source = ec_detect_traffic_source($utmSource);
        $cc = ec_detect_country_code();
        $vHash = ec_daily_visitor_hash();
        $stmt = $pdo->prepare(
            'INSERT INTO affiliate_click_events (offer_id, article_slug, placement, visitor_hash, traffic_source, country_code, utm_source, utm_campaign) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $offerId,
            substr($artSlug, 0, 180),
            substr($placement, 0, 60),
            $vHash,
            substr($source, 0, 60),
            $cc,
            substr($utmSource, 0, 60),
            substr($utmCampaign, 0, 80),
        ]);
    } catch (Throwable $e) {
        // Non-blocking: never interrupt partner redirect on telemetry failure
    }
}

function ec_record_article_telemetry(PDO $pdo, string $slug, int $readSeconds, int $maxScrollPct, bool $isReturning, string $sourceHint = ''): bool {
    $slug = preg_replace('/[^a-z0-9-]/', '', strtolower(trim($slug))) ?? '';
    if ($slug === '' || ec_is_bot_or_internal()) {
        return false;
    }
    ec_ensure_tables($pdo);
    $readSec = max(0, min(1800, $readSeconds));
    $scroll = max(0, min(100, $maxScrollPct));
    $isRead = ($readSec >= 30 && $scroll >= 60) ? 1 : 0;
    $source = ec_detect_traffic_source($sourceHint);
    $cc = ec_detect_country_code();
    $vHash = ec_daily_visitor_hash();
    $today = gmdate('Y-m-d');

    $sql = 'INSERT INTO article_analytics_events (article_slug, visitor_hash, is_returning, read_seconds, max_scroll_pct, is_read, traffic_source, country_code, event_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              read_seconds = GREATEST(read_seconds, VALUES(read_seconds)),
              max_scroll_pct = GREATEST(max_scroll_pct, VALUES(max_scroll_pct)),
              is_read = GREATEST(is_read, VALUES(is_read)),
              is_returning = GREATEST(is_returning, VALUES(is_returning))';
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        substr($slug, 0, 180),
        $vHash,
        $isReturning ? 1 : 0,
        $readSec,
        $scroll,
        $isRead,
        substr($source, 0, 60),
        $cc,
        $today,
    ]);
}

function ec_match_offers_for_article(PDO $pdo, array $article, int $limit = 3): array {
    $all = active_affiliate_offers($pdo, 24);
    if (empty($all)) {
        return [];
    }
    $haystack = strtolower(
        (string)($article['title'] ?? '') . ' ' .
        (string)($article['category'] ?? '') . ' ' .
        (string)($article['summary'] ?? '') . ' ' .
        substr((string)($article['body'] ?? ''), 0, 1200)
    );
    $scored = [];
    foreach ($all as $ao) {
        $score = 10;
        $cat = affiliate_effective_category($ao);
        $partner = strtolower((string)($ao['partner_name'] ?? ''));
        $title = strtolower((string)($ao['title'] ?? ''));
        if (str_contains($haystack, 'kos') || str_contains($haystack, 'apartemen') || str_contains($haystack, 'hunian')) {
            if ($cat === 'keperluan-hunian') $score += 45;
        }
        if (str_contains($haystack, 'oleh-oleh') || str_contains($haystack, 'kuliner') || str_contains($haystack, 'batik') || str_contains($haystack, 'kopi')) {
            if (in_array($cat, ['oleh-oleh', 'kuliner', 'kerajinan'], true)) $score += 45;
        }
        if (str_contains($haystack, 'wisata') || str_contains($haystack, 'liburan') || str_contains($haystack, 'tahun baru') || str_contains($haystack, 'mudik') || str_contains($haystack, 'hotel') || str_contains($haystack, 'tiket')) {
            if (in_array($cat, ['hotel', 'pesawat', 'kereta', 'wisata', 'atraksi', 'bus', 'sewa-mobil'], true)) $score += 40;
        }
        if ($partner !== '' && str_contains($haystack, $partner)) {
            $score += 25;
        }
        if ($title !== '') {
            foreach (['bali', 'yogyakarta', 'jogja', 'bandung', 'jakarta', 'lombok', 'malang', 'surabaya', 'semarang'] as $cityKw) {
                if (str_contains($haystack, $cityKw) && str_contains($title, $cityKw)) {
                    $score += 30;
                }
            }
        }
        $score += min(15, (int)floor(((int)($ao['clicks_count'] ?? 0)) / 10));
        $scored[] = ['score' => $score, 'offer' => $ao];
    }
    usort($scored, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
    return array_map(static fn(array $x): array => $x['offer'], array_slice($scored, 0, max(1, $limit)));
}

function ec_render_article_disclosure(string $lang = 'id'): string {
    $isEn = ($lang === 'en');
    $label = $isEn ? 'Editorial &amp; Affiliate Transparency' : 'Transparansi Editorial &amp; Afiliasi';
    $body = $isEn
        ? 'This article is independently written by VIST Editorial. Some partner links below are affiliate links that may earn VIST a commission at zero extra cost to you.'
        : 'Artikel ini disusun secara independen oleh Redaksi VIST. Sebagian tautan partner di halaman ini adalah tautan afiliasi yang dapat memberi komisi bagi VIST tanpa biaya tambahan untuk Anda.';
    $linkText = $isEn ? 'Read disclosure' : 'Baca ketentuan';
    return '<aside class="vist-ec-disclosure" role="note" aria-label="' . $label . '">'
        . '<span class="vist-ec-disclosure-badge">' . $label . '</span> '
        . '<span>' . $body . ' </span>'
        . '<a href="/disclaimer">' . $linkText . '</a>'
        . '</aside>';
}

function ec_render_article_commerce(PDO $pdo, array $article, string $lang = 'id'): string {
    $offers = ec_match_offers_for_article($pdo, $article, 3);
    if (empty($offers)) {
        return '';
    }
    $isEn = ($lang === 'en');
    $slug = (string)($article['slug'] ?? '');
    $heading = $isEn ? 'Relevant Travel &amp; Stay Partners for This Guide' : 'Rekomendasi Partner Relevan untuk Panduan Ini';
    $sub = $isEn
        ? 'Selected for topical relevance to this article. External partner links open in a new tab after confirmation.'
        : 'Dipilih berdasarkan relevansi topik artikel ini. Tautan eksternal partner akan terbuka di tab baru setelah konfirmasi.';

    $html = '<section class="vist-ec-section" aria-labelledby="vistEcHeading">';
    $html .= '<div class="vist-ec-head">';
    $html .= '<span class="pill pill-ok">' . ($isEn ? 'Contextual Recommendations' : 'Rekomendasi Kontekstual') . '</span>';
    $html .= '<h2 id="vistEcHeading" class="vist-ec-title">' . $heading . '</h2>';
    $html .= '<p class="vist-ec-sub">' . $sub . '</p>';
    $html .= '</div>';

    $html .= '<div class="vist-partner-grid' . (count($offers) === 1 ? ' is-single' : '') . '">';
    foreach ($offers as $idx => $ao) {
        $card = affiliate_render_marketplace_card($ao, $lang, ['is_popular' => ($idx === 0 && (int)($ao['clicks_count'] ?? 0) > 0)]);
        $q = http_build_query([
            'art' => $slug,
            'placement' => 'editorial_inline',
            'utm_source' => 'vist_article',
            'utm_campaign' => substr($slug, 0, 60),
        ]);
        $card = str_replace('href="/partner/' . (int)$ao['id'] . '"', 'href="/partner/' . (int)$ao['id'] . '?' . e($q) . '"', $card);
        $html .= $card;
    }
    $html .= '</div>';

    if (count($offers) >= 2) {
        $html .= '<div class="vist-ec-compare-wrap">';
        $html .= '<h3 class="vist-ec-compare-title">' . ($isEn ? 'Quick Partner Comparison' : 'Perbandingan Ringkas Partner') . '</h3>';
        $html .= '<div class="vist-ec-table-scroll">';
        $html .= '<table class="vist-ec-compare-table">';
        $html .= '<thead><tr>'
            . '<th>' . ($isEn ? 'Partner' : 'Partner') . '</th>'
            . '<th>' . ($isEn ? 'Category' : 'Kategori') . '</th>'
            . '<th>' . ($isEn ? 'Destination' : 'Tujuan') . '</th>'
            . '<th>' . ($isEn ? 'Action' : 'Tautan Resmi') . '</th>'
            . '</tr></thead><tbody>';
        foreach ($offers as $ao) {
            $effCat = affiliate_effective_category($ao);
            $catLbl = $isEn ? affiliate_category_label_en($effCat) : affiliate_category_label($effCat);
            $pName = trim((string)($ao['partner_name'] ?? 'Partner Resmi'));
            $dom = affiliate_partner_domain((string)($ao['affiliate_url'] ?? ''));
            $cta = affiliate_consistent_cta_label($ao, $lang);
            $qTbl = http_build_query([
                'art' => $slug,
                'placement' => 'editorial_table',
                'utm_source' => 'vist_article',
                'utm_campaign' => substr($slug, 0, 60),
            ]);
            $offerLabel = function_exists('affiliate_distinct_offer_title') ? affiliate_distinct_offer_title($ao, $lang) : trim((string)($ao['title'] ?? $pName));
            $html .= '<tr>'
                . '<td><strong>' . e($offerLabel) . '</strong><div style="font-size:.74rem;color:var(--muted);">' . e($pName) . '</div></td>'
                . '<td>' . e($catLbl) . '</td>'
                . '<td>' . e($dom !== '' ? $dom : '-') . '</td>'
                . '<td><a class="btn btn-sm btn-primary" href="/partner/' . (int)$ao['id'] . '?' . e($qTbl) . '" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="' . e($pName) . '">' . e($cta) . ' ↗</a></td>'
                . '</tr>';
        }
        $html .= '</tbody></table></div></div>';
    }

    $html .= '</section>';
    return $html;
}

function ec_admin_analytics_summary(PDO $pdo, array $filters = []): array {
    ec_ensure_tables($pdo);
    $days = max(1, min(365, (int)($filters['days'] ?? 30)));
    $sinceDate = gmdate('Y-m-d', strtotime("-{$days} days"));
    $sinceTs = gmdate('Y-m-d 00:00:00', strtotime("-{$days} days"));
    $catFilter = trim((string)($filters['category'] ?? ''));
    $merchantFilter = trim((string)($filters['merchant'] ?? ''));

    $artStmt = $pdo->prepare(
        'SELECT COUNT(*) AS total_views, COUNT(DISTINCT visitor_hash) AS unique_visitors,
                SUM(is_read) AS total_reads, AVG(read_seconds) AS avg_read_sec,
                AVG(max_scroll_pct) AS avg_scroll_pct, SUM(is_returning) AS returning_visitors
         FROM article_analytics_events WHERE event_date >= ?'
    );
    $artStmt->execute([$sinceDate]);
    $artAgg = $artStmt->fetch() ?: [];

    $clickStmt = $pdo->prepare('SELECT COUNT(*) AS total_clicks FROM affiliate_click_events WHERE created_at >= ?');
    $clickStmt->execute([$sinceTs]);
    $clickAgg = $clickStmt->fetch() ?: [];

    $convWhere = 'event_date >= ?';
    $convParams = [$sinceDate];
    if ($catFilter !== '') {
        $convWhere .= ' AND category = ?';
        $convParams[] = $catFilter;
    }
    if ($merchantFilter !== '') {
        $convWhere .= ' AND merchant_name = ?';
        $convParams[] = $merchantFilter;
    }
    $convStmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_conversions,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN estimated_commission_idr ELSE 0 END), 0) AS est_comm,
                COALESCE(SUM(CASE WHEN status = 'confirmed' THEN confirmed_commission_idr ELSE 0 END), 0) AS conf_comm
         FROM affiliate_conversions WHERE {$convWhere}"
    );
    $convStmt->execute($convParams);
    $convAgg = $convStmt->fetch() ?: [];

    $totalViews = (int)($artAgg['total_views'] ?? 0);
    $totalReads = (int)($artAgg['total_reads'] ?? 0);
    $totalClicks = (int)($clickAgg['total_clicks'] ?? 0);
    $totalConvs = (int)($convAgg['total_conversions'] ?? 0);
    $estComm = (int)($convAgg['est_comm'] ?? 0);
    $confComm = (int)($convAgg['conf_comm'] ?? 0);

    $topArtStmt = $pdo->prepare(
        'SELECT a.article_slug,
                COUNT(*) AS views,
                SUM(a.is_read) AS reads_cnt,
                ROUND(AVG(a.read_seconds)) AS avg_sec,
                ROUND(AVG(a.max_scroll_pct)) AS avg_scroll,
                (SELECT COUNT(*) FROM affiliate_click_events c WHERE c.article_slug = a.article_slug AND c.created_at >= ?) AS clicks
         FROM article_analytics_events a
         WHERE a.event_date >= ?
         GROUP BY a.article_slug
         ORDER BY views DESC LIMIT 10'
    );
    $topArtStmt->execute([$sinceTs, $sinceDate]);
    $topArticles = $topArtStmt->fetchAll() ?: [];

    $topMerchStmt = $pdo->prepare(
        'SELECT merchant_name, category,
                COUNT(*) AS convs,
                COALESCE(SUM(estimated_commission_idr), 0) AS est_idr,
                COALESCE(SUM(confirmed_commission_idr), 0) AS conf_idr
         FROM affiliate_conversions
         WHERE event_date >= ?
         GROUP BY merchant_name, category
         ORDER BY conf_idr DESC, est_idr DESC LIMIT 10'
    );
    $topMerchStmt->execute([$sinceDate]);
    $topMerchants = $topMerchStmt->fetchAll() ?: [];

    $byCountryStmt = $pdo->prepare(
        'SELECT country_code, COUNT(*) AS clicks FROM affiliate_click_events WHERE created_at >= ? GROUP BY country_code ORDER BY clicks DESC LIMIT 8'
    );
    $byCountryStmt->execute([$sinceTs]);
    $byCountry = $byCountryStmt->fetchAll() ?: [];

    return [
        'days' => $days,
        'total_views' => $totalViews,
        'unique_visitors' => (int)($artAgg['unique_visitors'] ?? 0),
        'total_reads' => $totalReads,
        'read_ratio_pct' => $totalViews > 0 ? round(($totalReads / $totalViews) * 100, 1) : 0.0,
        'avg_read_seconds' => (int)round((float)($artAgg['avg_read_sec'] ?? 0)),
        'avg_scroll_pct' => (int)round((float)($artAgg['avg_scroll_pct'] ?? 0)),
        'returning_visitors' => (int)($artAgg['returning_visitors'] ?? 0),
        'total_clicks' => $totalClicks,
        'ctr_pct' => $totalViews > 0 ? round(($totalClicks / $totalViews) * 100, 2) : 0.0,
        'total_conversions' => $totalConvs,
        'conversion_rate_pct' => $totalClicks > 0 ? round(($totalConvs / $totalClicks) * 100, 2) : 0.0,
        'estimated_commission_idr' => $estComm,
        'confirmed_commission_idr' => $confComm,
        'rpm_idr' => $totalViews > 0 ? (int)round(($confComm / $totalViews) * 1000) : 0,
        'top_articles' => $topArticles,
        'top_merchants' => $topMerchants,
        'by_country' => $byCountry,
    ];
}


function ec_is_platform_owner(?array $user = null): bool {
    $u = $user ?? (function_exists('current_user') ? current_user() : null);
    if (!is_array($u) || (($u['role'] ?? '') !== 'admin')) {
        return false;
    }
    if (empty($_SESSION['2fa_verified'])) {
        return false;
    }
    $cfg = app_config();
    $lockedEmail = strtolower(trim((string)($cfg['owner_email'] ?? '')));
    if ($lockedEmail !== '') {
        $userEmail = strtolower(trim((string)($u['email'] ?? '')));
        if ($userEmail === '' || !hash_equals($lockedEmail, $userEmail)) {
            return false;
        }
    }
    return true;
}

function ec_require_platform_owner(): array {
    $u = function_exists('current_user') ? current_user() : null;
    if (!ec_is_platform_owner($u)) {
        if (function_exists('log_security_event')) {
            log_security_event(is_array($u) ? (int)($u['id'] ?? 0) : null, 'unauthorized_article_monitor_access', (string)($_SERVER['REQUEST_URI'] ?? ''));
        }
        http_response_code(403);
        exit('403 Forbidden: Dashboard pantau artikel hanya dapat diakses oleh Owner VIST.');
    }
    return $u;
}
