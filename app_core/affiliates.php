<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function ensure_affiliates_table(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS affiliate_offers (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                partner_name VARCHAR(80) NOT NULL DEFAULT 'Blibli Tiket',
                category VARCHAR(40) NOT NULL DEFAULT 'pesawat',
                title VARCHAR(160) NOT NULL,
                subtitle VARCHAR(260) NOT NULL,
                badge_text VARCHAR(60) NOT NULL DEFAULT 'Partner Perjalanan',
                cta_label VARCHAR(60) NOT NULL DEFAULT 'Cek Promo',
                affiliate_url VARCHAR(600) NOT NULL,
                image_url VARCHAR(255) NOT NULL DEFAULT '',
                target_city VARCHAR(80) NOT NULL DEFAULT '',
                clicks_count INT UNSIGNED NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_aff_active (is_active, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $colCheck = $pdo->query("SHOW COLUMNS FROM affiliate_offers LIKE 'image_url'");
        if (!$colCheck || !$colCheck->fetch()) {
            $pdo->exec("ALTER TABLE affiliate_offers ADD COLUMN image_url VARCHAR(255) NOT NULL DEFAULT '' AFTER affiliate_url");
        }
        $colPoster = $pdo->query("SHOW COLUMNS FROM affiliate_offers LIKE 'has_image_text'");
        if (!$colPoster || !$colPoster->fetch()) {
            $pdo->exec("ALTER TABLE affiliate_offers ADD COLUMN has_image_text TINYINT(1) NOT NULL DEFAULT 0 AFTER image_url");
        }
        $colGallery = $pdo->query("SHOW COLUMNS FROM affiliate_offers LIKE 'gallery_images'");
        if (!$colGallery || !$colGallery->fetch()) {
            $pdo->exec("ALTER TABLE affiliate_offers ADD COLUMN gallery_images TEXT NULL AFTER image_url");
        }
        $ready = true;
    } catch (Throwable $e) {
    }
}

function validate_affiliate_url(string $raw): ?string {
    $url = trim($raw);
    if ($url === '' || strlen($url) > 600) {
        return null;
    }
    $parsed = parse_url($url);
    if (!is_array($parsed)) {
        return null;
    }
    $scheme = strtolower((string)($parsed['scheme'] ?? ''));
    $host = strtolower((string)($parsed['host'] ?? ''));
    if ($scheme !== 'https' || $host === '' || !str_contains($host, '.')) {
        return null;
    }
    if (preg_match('/^(localhost|127\.|10\.|192\.168\.|169\.254\.|172\.(1[6-9]|2\d|3[0-1])\.)/', $host)) {
        return null;
    }
    return $url;
}

function affiliate_category_label(string $cat): string {
    return match ($cat) {
        'bus' => 'Tiket Bus & Travel',
        'pesawat' => 'Tiket Pesawat',
        'kereta' => 'Tiket Kereta Api',
        'hotel' => 'Hotel & Vila',
        'atraksi' => 'Atraksi & Wisata',
        'sewa-mobil' => 'Sewa Mobil & Transfer',
        'oleh-oleh' => 'Makanan & Oleh-Oleh Khas',
        'kerajinan' => 'Batik, Kebaya & Kerajinan Daerah',
        'keperluan-hunian' => 'Perlengkapan Kos & Apartemen',
        'kuliner' => 'Kuliner & Voucher Resto',
        'belanja' => 'Belanja & Perlengkapan Wisata',
        default => 'Perjalanan & Oleh-Oleh',
    };
}


function affiliate_category_label_en(string $cat): string {
    return match ($cat) {
        'bus' => 'Bus & Shuttle Tickets',
        'pesawat' => 'Flights',
        'kereta' => 'Trains',
        'hotel' => 'Hotels & Villas',
        'atraksi' => 'Attractions & Tours',
        'sewa-mobil' => 'Car Rental & Transfers',
        'oleh-oleh' => 'Local Food & Specialties',
        'kerajinan' => 'Batik & Regional Crafts',
        'keperluan-hunian' => 'Room & Apartment Essentials',
        'kuliner' => 'Dining & Culinary Vouchers',
        'belanja' => 'Travel Essentials',
        default => 'Travel & Local Specialties',
    };
}

function affiliate_cta_label_en(string $cat): string {
    return match ($cat) {
        'bus' => 'Check Bus Tickets',
        'pesawat' => 'Check Flights',
        'kereta' => 'Check Train Tickets',
        'hotel' => 'Explore Stays',
        'atraksi' => 'Explore Attractions',
        'sewa-mobil' => 'Check Rentals',
        'oleh-oleh' => 'Shop Local Specialties',
        'kerajinan' => 'Shop Regional Crafts',
        'keperluan-hunian' => 'Shop Room Essentials',
        'kuliner' => 'View Culinary Deals',
        default => 'View Partner Offer',
    };
}

function affiliate_consistent_cta_label(array $of, string $lang = 'id'): string {
    $effCat = affiliate_effective_category($of);
    $contentHay = strtolower(trim(
        (string)($of['title'] ?? '') . ' ' .
        (string)($of['subtitle'] ?? '') . ' ' .
        (string)($of['affiliate_url'] ?? '')
    ));
    $rawCta = trim((string)($of['cta_label'] ?? ''));
    $ctaLow = strtolower($rawCta);

    $smartHomeKws = ['bardi', 'smart home', 'smart bulb', 'lampu pintar', 'stop kontak', 'cctv', 'ip cam'];
    $applianceKws = ['rice cooker', 'magic com', 'panci listrik', 'teko listrik', 'setrika', 'kipas angin', 'vacuum', 'dispenser', 'ac portable', 'air cooler', 'humidifier', 'diffuser', 'elektronik', 'kulkas', 'microwave', 'blender', 'charger', 'powerbank'];
    $beddingKws = ['selimut', 'sprei', 'bantal', 'guling', 'kasur', 'matras', 'bedcover'];
    $furnitureKws = ['meja lipat', 'meja laptop', 'meja belajar', 'rak susun', 'rak buku', 'rak sepatu', 'storage box', 'lemari', 'jemuran', 'gantungan baju', 'hanger'];

    $hasAny = static function (string $hay, array $kws): bool {
        foreach ($kws as $kw) {
            if ($kw !== '' && str_contains($hay, $kw)) {
                return true;
            }
        }
        return false;
    };

    $derivedId = match ($effCat) {
        'bus' => 'Cek Tiket Bus',
        'pesawat' => 'Cek Tiket Pesawat',
        'kereta' => 'Cek Tiket Kereta',
        'hotel' => 'Cek Promo Hotel',
        'atraksi' => 'Cek Tiket Wisata',
        'sewa-mobil' => 'Cek Sewa Mobil',
        'oleh-oleh' => 'Cek Oleh-Oleh',
        'kerajinan' => 'Cek Batik & Wastra',
        'kuliner' => 'Cek Promo Kuliner',
        'keperluan-hunian' => (
            $hasAny($contentHay, $smartHomeKws) ? 'Cek Smart Home' : (
                $hasAny($contentHay, $applianceKws) ? 'Cek Elektronik Kos' : (
                    str_contains($contentHay, 'selimut') ? 'Cek Selimut' : (
                        $hasAny($contentHay, $beddingKws) ? 'Cek Perlengkapan Tidur' : (
                            $hasAny($contentHay, $furnitureKws) ? 'Cek Perlengkapan Kamar' : 'Cek Perlengkapan Kos'
                        )
                    )
                )
            )
        ),
        default => 'Lihat Promo',
    };

    $derivedEn = match ($effCat) {
        'keperluan-hunian' => (
            $hasAny($contentHay, $smartHomeKws) ? 'Shop Smart Home' : (
                $hasAny($contentHay, $applianceKws) ? 'Shop Room Appliances' : (
                    $hasAny($contentHay, $beddingKws) ? 'Shop Bedding' : 'Shop Room Essentials'
                )
            )
        ),
        default => affiliate_cta_label_en($effCat),
    };

    if ($lang === 'en') {
        return $derivedEn;
    }

    if ($rawCta === '' || mb_strlen($rawCta) > 40) {
        return $derivedId;
    }

    $hasTextContext = trim((string)($of['title'] ?? '') . ' ' . (string)($of['subtitle'] ?? '')) !== '';

    // Strict contradiction checks: never allow a mismatched product/category CTA to leak
    $beddingCta = $hasAny($ctaLow, ['selimut', 'sprei', 'bantal', 'guling', 'kasur', 'bedcover']);
    if ($beddingCta && ($effCat !== 'keperluan-hunian' || ($hasTextContext && !$hasAny($contentHay, $beddingKws)))) {
        return $derivedId;
    }
    $electronicCta = $hasAny($ctaLow, ['bardi', 'smart home', 'elektronik', 'kipas', 'rice cooker', 'cctv', 'lampu']);
    if ($electronicCta && ($effCat !== 'keperluan-hunian' || ($hasTextContext && !$hasAny($contentHay, array_merge($smartHomeKws, $applianceKws))))) {
        return $derivedId;
    }
    $hotelCta = $hasAny($ctaLow, ['hotel', 'vila', 'menginap', 'stay']);
    if ($hotelCta && $effCat !== 'hotel') {
        return $derivedId;
    }
    $flightCta = $hasAny($ctaLow, ['pesawat', 'flight']);
    if ($flightCta && $effCat !== 'pesawat') {
        return $derivedId;
    }
    $trainCta = $hasAny($ctaLow, ['kereta', 'train']);
    if ($trainCta && $effCat !== 'kereta') {
        return $derivedId;
    }
    $busCta = $hasAny($ctaLow, ['tiket bus', 'shuttle']);
    if ($busCta && $effCat !== 'bus') {
        return $derivedId;
    }
    $souvenirCta = $hasAny($ctaLow, ['oleh-oleh', 'oleh oleh', 'batik', 'wastra', 'kuliner']);
    if ($souvenirCta && !in_array($effCat, ['oleh-oleh', 'kerajinan', 'kuliner'], true)) {
        return $derivedId;
    }
    $livingCta = $hasAny($ctaLow, ['kos', 'kost', 'kamar', 'apartemen', 'hunian']);
    if ($livingCta && $effCat !== 'keperluan-hunian') {
        return $derivedId;
    }

    return $rawCta;
}


function detect_affiliate_category(string $url, string $title = '', string $subtitle = '', string $hint = '', string $fallback = ''): string {
    $hay = strtolower(trim($url . ' ' . $title . ' ' . $subtitle . ' ' . $hint));
    $rules = [
        'bus' => ['tiket bus', 'bus & travel', 'bus travel', 'shuttle', 'redbus', 'cititrans', 'jackal', 'daytrans', 'xtrans', 'primajasa', 'rosalia', 'sinar jaya', 'harapan jaya', 'pahala kencana', 'po bus', '/bus', 'bus-travel', 'sleeper bus', 'bus akap', 'tiket bis'],
        'kereta' => ['tiket kereta', 'kereta api', 'whoosh', 'kcic', 'kai access', 'stasiun', '/kereta', '/train'],
        'pesawat' => ['tiket pesawat', 'pesawat', 'flight', 'maskapai', 'garuda indonesia', 'citilink', 'airasia', 'lion air', 'batik air', 'pelita air', 'super air jet', '/pesawat', '/flight'],
        'sewa-mobil' => ['sewa mobil', 'rental mobil', 'car rental', 'airport transfer', 'antar jemput bandara', '/sewa-mobil'],
        'keperluan-hunian' => ['sprei', 'bantal', 'guling', 'kasur', 'matras', 'selimut', 'bedcover', 'rice cooker', 'magic com', 'panci listrik', 'teko listrik', 'setrika', 'kipas angin', 'meja lipat', 'meja laptop', 'rak susun', 'rak buku', 'rak sepatu', 'storage box', 'jemuran', 'vacuum', 'handuk', 'keset', 'bardi', 'smart home', 'smart bulb', 'lampu pintar', 'lampu tidur', 'lampu meja', 'stop kontak', 'cctv', 'ip cam', 'dispenser', 'galon', 'gantungan baju', 'hanger', 'lemari', 'ac portable', 'air cooler', 'humidifier', 'diffuser', 'perlengkapan kos', 'kebutuhan kos', 'perlengkapan kamar', 'keperluan hunian', 'perlengkapan apartemen', 'keperluan apartemen', 'anak kos', 'kamar kos', 'kost'],
        'hotel' => ['hotel', 'vila', 'villa', 'resort', 'penginapan', 'homestay', 'glamping', 'staycation', '/hotel'],
        'atraksi' => ['atraksi', 'tiket wisata', 'tiket masuk', 'things-to-do', '/to-do', 'dufan', 'waterbom', 'jatim park', 'taman safari', 'open trip', 'snorkeling', 'tur wisata'],
        'kerajinan' => ['batik', 'kebaya', 'songket', 'ulos', 'tenun', 'anyaman', 'kerajinan', 'wastra', 'wayang', 'ukiran'],
        'oleh-oleh' => ['oleh-oleh', 'oleh oleh', 'bakpia', 'pie susu', 'bika ambon', 'pempek', 'bandeng presto', 'amplang', 'klappertaart', 'dodol', 'wingko', 'lapis legit', 'bolu', 'kerupuk', 'keripik', 'sambal', 'kopi', 'madu', 'camilan', 'snack', 'makanan khas', 'kue khas'],
        'kuliner' => ['kuliner', 'voucher makan', 'voucher resto', 'restoran', 'buffet', 'all you can eat', 'dining'],
    ];
    foreach ($rules as $cat => $kws) {
        foreach ($kws as $kw) {
            if (str_contains($hay, $kw)) {
                return $cat;
            }
        }
    }
    if (preg_match('/\b(bus|bis)\b/i', $hay)) {
        return 'bus';
    }
    $valid = ['bus', 'pesawat', 'kereta', 'hotel', 'atraksi', 'sewa-mobil', 'oleh-oleh', 'kerajinan', 'keperluan-hunian', 'kuliner', 'belanja'];
    $fb = strtolower(trim($fallback));
    if ($fb !== '' && $fb !== 'auto' && in_array($fb, $valid, true)) {
        return $fb;
    }
    return 'belanja';
}

function affiliate_effective_category(array $of): string {
    $rawCat = strtolower(trim((string)($of['category'] ?? '')));
    $detected = detect_affiliate_category(
        (string)($of['affiliate_url'] ?? ''),
        (string)($of['title'] ?? ''),
        (string)($of['subtitle'] ?? ''),
        (string)($of['badge_text'] ?? '') . ' ' . (string)($of['cta_label'] ?? ''),
        $rawCat
    );
    $transportCats = ['bus', 'pesawat', 'kereta', 'sewa-mobil', 'hotel', 'atraksi'];
    $foodCraftCats = ['oleh-oleh', 'kuliner', 'kerajinan'];
    if (in_array($detected, $transportCats, true)) {
        return $detected;
    }
    if ($detected === 'keperluan-hunian') {
        return 'keperluan-hunian';
    }
    if (in_array($detected, $foodCraftCats, true)) {
        return $detected;
    }
    return $rawCat !== '' && $rawCat !== 'auto' ? $rawCat : $detected;
}

function active_affiliate_offers(PDO $pdo, int $limit = 12): array {
    ensure_affiliates_table($pdo);
    try {
        $stmt = $pdo->prepare('SELECT * FROM affiliate_offers WHERE is_active = 1 ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, max(1, min(48, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function resolve_public_external_host_ips(string $url): array {
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return [];
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower(trim((string)($parts['host'] ?? ''), '[] '));
    $port = isset($parts['port']) ? (int)$parts['port'] : 443;
    if ($scheme !== 'https' || $host === '' || $port !== 443) {
        return [];
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return [];
    }
    if (
        $host === 'localhost'
        || str_ends_with($host, '.local')
        || str_ends_with($host, '.internal')
        || str_ends_with($host, '.localhost')
        || str_ends_with($host, '.lan')
        || str_ends_with($host, '.home')
    ) {
        return [];
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? [$host] : [];
    }
    $ips = [];
    if (function_exists('dns_get_record')) {
        $recsA = @dns_get_record($host, DNS_A);
        if (is_array($recsA)) {
            foreach ($recsA as $r) {
                if (!empty($r['ip'])) {
                    $ips[] = (string)$r['ip'];
                }
            }
        }
        $recsAAAA = @dns_get_record($host, DNS_AAAA);
        if (is_array($recsAAAA)) {
            foreach ($recsAAAA as $r) {
                if (!empty($r['ipv6'])) {
                    $ips[] = (string)$r['ipv6'];
                }
            }
        }
    }
    if (empty($ips)) {
        $fallbackIps = @gethostbynamel($host);
        if (is_array($fallbackIps)) {
            $ips = $fallbackIps;
        }
    }
    if (empty($ips)) {
        return [];
    }
    $validIps = [];
    foreach (array_unique($ips) as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return [];
        }
        $validIps[] = $ip;
    }
    return $validIps;
}

function is_public_external_url(string $url): bool {
    return !empty(resolve_public_external_host_ips($url));
}

function resolve_safe_redirect_url(string $currentUrl, string $location): ?string {
    $loc = trim($location);
    if ($loc === '' || strlen($loc) > 1000) {
        return null;
    }
    if (str_starts_with($loc, '//')) {
        $loc = 'https:' . $loc;
    } elseif (str_starts_with($loc, '/')) {
        $p = parse_url($currentUrl);
        if (!is_array($p) || empty($p['host'])) {
            return null;
        }
        $loc = 'https://' . $p['host'] . $loc;
    }
    if (!str_starts_with(strtolower($loc), 'https://')) {
        return null;
    }
    return is_public_external_url($loc) ? $loc : null;
}

function unwrap_affiliate_query_url(string $url): string {
    $current = $url;
    $paramKeys = ['af_web_dp', 'deep_link_value', 'url', 'u', 'redirect', 'redirect_url', 'target', 'dest', 'link', 'af_dp', 'web_url'];
    for ($hop = 0; $hop < 3; $hop++) {
        $query = (string)(parse_url($current, PHP_URL_QUERY) ?? '');
        if ($query === '') {
            break;
        }
        parse_str($query, $qs);
        if (!is_array($qs)) {
            break;
        }
        $next = '';
        foreach ($paramKeys as $pk) {
            if (!empty($qs[$pk]) && is_string($qs[$pk])) {
                $cand = trim(rawurldecode($qs[$pk]));
                if (str_starts_with($cand, 'https://') && is_public_external_url($cand)) {
                    $next = $cand;
                    break;
                }
            }
        }
        if ($next === '' || $next === $current) {
            break;
        }
        $current = $next;
    }
    return $current;
}

function extract_url_product_clues(string $url): array {
    $parts = parse_url($url);
    $host = strtolower((string)($parts['host'] ?? ''));
    $path = rawurldecode((string)($parts['path'] ?? ''));
    $query = rawurldecode((string)($parts['query'] ?? ''));
    $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn(string $s): bool => $s !== ''));
    $productName = '';
    $merchant = '';

    foreach ($segments as $idx => $seg) {
        $low = strtolower($seg);
        if (in_array($low, ['p', 'product', 'produk', 'item', 'c', 'cari', 'search', 'wisata', 'to-do', 'things-to-do', 'hotel', 'hotels'], true) && isset($segments[$idx + 1])) {
            $cand = $segments[$idx + 1];
            if (!preg_match('/^(ps--|pc--|is--|MTA-|B[0-9A-Z]{8,})/i', $cand)) {
                $productName = $cand;
                break;
            }
        }
        if (in_array($low, ['merchant', 'brand', 'toko', 'official-store'], true) && isset($segments[$idx + 1])) {
            $merchant = $segments[$idx + 1];
        }
    }

    if ($productName === '') {
        $best = '';
        foreach ($segments as $seg) {
            if (preg_match('/^(ps--|pc--|is--|MTA-|id|en|p|c|s|v|ref|go|r|l)$/i', $seg)) {
                continue;
            }
            if (preg_match('/^[a-z0-9]{1,8}$/i', $seg) && !str_contains($seg, '-')) {
                continue;
            }
            if (strlen($seg) > strlen($best)) {
                $best = $seg;
            }
        }
        $productName = $best;
    }

    $cleanSlug = static function (string $s): string {
        $s = preg_replace('/\.(html?|php|aspx?)$/i', '', $s) ?? $s;
        $s = preg_replace('/[-_]+/', ' ', $s) ?? $s;
        $s = preg_replace('/\b(ps|pc|is|mta|sku|ref|utm)\b.*$/i', '', $s) ?? $s;
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');
        if ($s === '' || mb_strlen($s) < 3) {
            return '';
        }
        return mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    };

    $nameOut = $cleanSlug($productName);
    $merchantOut = $cleanSlug($merchant);

    $cityFound = '';
    $hay = strtolower($path . ' ' . $query);
    $cities = ['Yogyakarta', 'Jogja', 'Bali', 'Bandung', 'Bogor', 'Lombok', 'Labuan Bajo', 'Jakarta', 'Surabaya', 'Malang', 'Semarang', 'Solo', 'Medan', 'Makassar', 'Palembang', 'Padang', 'Manado', 'Batu', 'Garut', 'Cirebon', 'Lampung', 'Pontianak', 'Banjarmasin', 'Raja Ampat', 'Sleman', 'Kaliurang', 'Ubud', 'Seminyak', 'Kuta'];
    foreach ($cities as $c) {
        if (str_contains($hay, strtolower(str_replace(' ', '-', $c))) || str_contains($hay, strtolower($c))) {
            $cityFound = $c === 'Jogja' ? 'Yogyakarta' : $c;
            break;
        }
    }

    return [
        'host' => $host,
        'product' => mb_substr($nameOut, 0, 140),
        'merchant' => mb_substr($merchantOut, 0, 80),
        'city' => $cityFound,
    ];
}

function is_blocked_title(string $title): bool {
    $low = strtolower(trim($title));
    if ($low === '' || mb_strlen($low) < 4) {
        return true;
    }
    foreach (['access denied', 'just a moment', 'attention required', '403 forbidden', '404 not found', 'robot check', 'captcha', 'cloudflare', 'please wait', 'redirecting', 'security check', 'error 403'] as $bad) {
        if (str_contains($low, $bad)) {
            return true;
        }
    }
    return false;
}

function extract_meta_tag(string $html, string $attr, string $val): string {
    $qVal = preg_quote($val, '/');
    if (preg_match('/<meta[^>]+' . $attr . '=["\']' . $qVal . '["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
        return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    if (preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+' . $attr . '=["\']' . $qVal . '["\']/i', $html, $m)) {
        return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return '';
}

function curl_fetch_html_limited(string $url): array {
    $res = ['html' => '', 'final_url' => $url, 'http_code' => 0];
    if (!function_exists('curl_init')) {
        return $res;
    }
    $currentUrl = $url;
    $maxBytes = 327680;
    for ($hop = 0; $hop < 5; $hop++) {
        $ips = resolve_public_external_host_ips($currentUrl);
        if (empty($ips)) {
            break;
        }
        $host = strtolower((string)(parse_url($currentUrl, PHP_URL_HOST) ?? ''));
        $buf = '';
        $nextLoc = '';
        $ch = curl_init($currentUrl);
        if (!$ch) {
            break;
        }
        if (function_exists('pq_curl_harden')) {
            pq_curl_harden($ch);
        }
        $opts = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
                'Cache-Control: no-cache',
                'Upgrade-Insecure-Requests: 1',
            ],
            CURLOPT_HEADERFUNCTION => static function ($chHandle, string $headerLine) use (&$nextLoc): int {
                if (stripos($headerLine, 'location:') === 0) {
                    $nextLoc = trim(substr($headerLine, 9));
                }
                return strlen($headerLine);
            },
            CURLOPT_WRITEFUNCTION => static function ($chHandle, string $chunk) use (&$buf, $maxBytes): int {
                $rem = $maxBytes - strlen($buf);
                if ($rem <= 0) {
                    return 0;
                }
                $buf .= substr($chunk, 0, $rem);
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_RESOLVE') && $host !== '' && !filter_var($host, FILTER_VALIDATE_IP)) {
            $opts[CURLOPT_RESOLVE] = [$host . ':443:' . $ips[0]];
        }
        curl_setopt_array($ch, $opts);
        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $res['final_url'] = $currentUrl;
        $res['http_code'] = $httpCode;
        if (in_array($httpCode, [301, 302, 303, 307, 308], true) && $nextLoc !== '') {
            $safeNext = resolve_safe_redirect_url($currentUrl, $nextLoc);
            if ($safeNext === null) {
                break;
            }
            $currentUrl = $safeNext;
            continue;
        }
        $res['html'] = $buf;
        break;
    }
    return $res;
}

function affiliate_safe_image_path(string $raw): string {
    $p = trim($raw);
    if ($p === '' || strlen($p) > 255) {
        return '';
    }
    if (preg_match('#^/(uploads/affiliates|assets)/[a-zA-Z0-9._/-]+\.(webp|jpe?g|png)$#i', $p) && !str_contains($p, '..')) {
        return $p;
    }
    return '';
}

function affiliate_fallback_image_for_offer(array $ao): string {
    $hay = strtolower(trim(
        (string)($ao['title'] ?? '') . ' ' .
        (string)($ao['subtitle'] ?? '') . ' ' .
        (string)($ao['badge_text'] ?? '') . ' ' .
        (string)($ao['target_city'] ?? '') . ' ' .
        (string)($ao['category'] ?? '')
    ));
    $kwMap = [
        'bakpia' => '/assets/dest/kuliner-bakpia.webp',
        'pie susu' => '/assets/dest/kuliner-pie-susu.webp',
        'bika ambon' => '/assets/dest/kuliner-bika-ambon.webp',
        'bandeng' => '/assets/dest/kuliner-bandeng-presto.webp',
        'amplang' => '/assets/dest/kuliner-amplang.webp',
        'klappertaart' => '/assets/dest/kuliner-klappertaart.webp',
        'kopi' => '/assets/dest/kuliner-kopi-nusantara.webp',
        'pala' => '/assets/dest/kuliner-pala-kenari.webp',
        'kenari' => '/assets/dest/kuliner-pala-kenari.webp',
        'batik' => '/assets/dest/oleh-batik.webp',
        'kebaya' => '/assets/dest/oleh-kebaya.webp',
        'songket' => '/assets/dest/oleh-songket-ulos.webp',
        'ulos' => '/assets/dest/oleh-songket-ulos.webp',
        'tenun' => '/assets/dest/oleh-tenun-anyaman.webp',
        'anyaman' => '/assets/dest/oleh-tenun-anyaman.webp',
        'sprei' => '/assets/dest/hunian-tidur.webp',
        'bantal' => '/assets/dest/hunian-tidur.webp',
        'kasur' => '/assets/dest/hunian-tidur.webp',
        'meja' => '/assets/dest/hunian-meja-organizer.webp',
        'rak' => '/assets/dest/hunian-meja-organizer.webp',
        'kipas' => '/assets/dest/hunian-elektronik.webp',
        'rice cooker' => '/assets/dest/hunian-elektronik.webp',
        'elektronik' => '/assets/dest/hunian-elektronik.webp',
        'laundry' => '/assets/laundry-dryclean-studio.webp',
        'padel' => '/assets/sport-padel-jakarta.webp',
        'mini soccer' => '/assets/sport-minisoccer-turf.webp',
        'jogja' => '/assets/dest/jogja-prambanan.webp',
        'yogyakarta' => '/assets/dest/jogja-prambanan.webp',
        'uluwatu' => '/assets/hero-ubud-villa.webp',
        'ubud' => '/assets/hero-ubud-villa.webp',
        'bali' => '/assets/dest/bali-tanah-lot.webp',
        'lombok' => '/assets/dest/lombok-gili.webp',
        'labuan bajo' => '/assets/dest/labuan-bajo.webp',
        'raja ampat' => '/assets/dest/raja-ampat.webp',
    ];
    foreach ($kwMap as $kw => $path) {
        if (preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $hay)) {
            return $path;
        }
    }
    $cat = strtolower((string)($ao['category'] ?? ''));
    return match ($cat) {
        'oleh-oleh', 'kuliner' => '/assets/dest/kuliner-kopi-nusantara.webp',
        'kerajinan' => '/assets/dest/oleh-batik.webp',
        'keperluan-hunian' => '/assets/dest/hunian-tidur.webp',
        'atraksi' => '/assets/dest/bali-tanah-lot.webp',
        'hotel' => '/assets/dest/outing-resort.webp',
        'bus', 'pesawat', 'kereta', 'sewa-mobil' => '/assets/cat-rental-mpv-bali.webp',
        default => '/assets/dest/yogyakarta.webp',
    };
}

function affiliate_smart_image_for_offer(array $ao): string {
    $own = affiliate_safe_image_path((string)($ao['image_url'] ?? ''));
    if ($own !== '') {
        $absPath = dirname(__DIR__) . '/public_html' . $own;
        if (is_file($absPath) && (@filesize($absPath) ?: 0) > 100) {
            return $own;
        }
    }
    return affiliate_fallback_image_for_offer($ao);
}

function affiliate_resolve_url(string $cand, string $baseUrl): string {
    $c = trim(html_entity_decode($cand, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($c === '' || str_starts_with($c, 'data:')) {
        return '';
    }
    if (str_starts_with($c, '//')) {
        return 'https:' . $c;
    }
    if (str_starts_with($c, 'https://')) {
        return $c;
    }
    if (str_starts_with($c, 'http://')) {
        return 'https://' . substr($c, 7);
    }
    $parts = parse_url($baseUrl);
    if (!is_array($parts) || empty($parts['host'])) {
        return '';
    }
    $origin = 'https://' . $parts['host'];
    if (str_starts_with($c, '/')) {
        return $origin . $c;
    }
    return $origin . '/' . ltrim($c, '/');
}

function affiliate_gemini_detect_photo_box(string $rawImageBytes, string $mime): ?array {
    if ($rawImageBytes === '' || strlen($rawImageBytes) > 2621440 || !function_exists('app_config') || !function_exists('call_gemini_free_cascade')) {
        return null;
    }
    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    if ($apiKey === '' || !function_exists('curl_init')) {
        return null;
    }
    $model = trim((string)($cfg['gemini_model'] ?? 'gemini-4-hydrogen'));
    if ($model === '' || !preg_match('/^[a-zA-Z0-9._\-]+$/', $model)) {
        $model = 'gemini-4-hydrogen';
    }
    $prompt = "Analyze this image. It may be a mobile app screenshot, webpage capture, promotional poster with text, or a regular photograph.\n"
        . "Your ONLY task: locate the SINGLE main clean real-world photograph (the hotel, attraction, destination, or product photo itself) and EXCLUDE all phone status bars, app headers, navigation bars, white UI cards, text overlays, prices, ratings, and CTA buttons.\n"
        . "Return ONLY valid JSON with normalized integer coordinates 0 to 1000:\n"
        . '{"has_clean_photo": true, "is_ui_screenshot": true, "ymin": 40, "xmin": 0, "ymax": 360, "xmax": 1000}';
    $payload = [
        'contents' => [[
            'parts' => [
                ['text' => $prompt],
                ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($rawImageBytes)]],
            ],
        ]],
        'generationConfig' => [
            'temperature' => 0.1,
            'maxOutputTokens' => 256,
            'responseMimeType' => 'application/json',
        ],
    ];
    $validator = static function ($obj): bool {
        return is_array($obj) && isset($obj['ymin'], $obj['xmin'], $obj['ymax'], $obj['xmax']);
    };
    $res = call_gemini_free_cascade($apiKey, $model, $payload, microtime(true) + 8.0, 6, $validator);
    $parsed = !empty($res['parsed']) && is_array($res['parsed']) ? $res['parsed'] : null;
    if (!$parsed || (isset($parsed['has_clean_photo']) && $parsed['has_clean_photo'] === false)) {
        return null;
    }
    $ymin = max(0, min(950, (int)$parsed['ymin']));
    $xmin = max(0, min(950, (int)$parsed['xmin']));
    $ymax = max($ymin + 120, min(1000, (int)$parsed['ymax']));
    $xmax = max($xmin + 200, min(1000, (int)$parsed['xmax']));
    if (($ymax - $ymin) < 120 || ($xmax - $xmin) < 200) {
        return null;
    }
    return [
        'ymin' => $ymin,
        'xmin' => $xmin,
        'ymax' => $ymax,
        'xmax' => $xmax,
        'is_ui_screenshot' => !empty($parsed['is_ui_screenshot']),
    ];
}

function affiliate_save_gd_webp($img, bool $forceFullBleed16x10 = true, ?array $cropBoxNorm = null): string {
    $dir = dirname(__DIR__) . '/public_html/uploads/affiliates';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return '';
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 40 || $h < 40) {
        return '';
    }
    $srcX = 0;
    $srcY = 0;
    $srcW = $w;
    $srcH = $h;

    if (is_array($cropBoxNorm) && isset($cropBoxNorm['ymin'], $cropBoxNorm['xmin'], $cropBoxNorm['ymax'], $cropBoxNorm['xmax'])) {
        $bx = (int)round(($cropBoxNorm['xmin'] / 1000.0) * $w);
        $by = (int)round(($cropBoxNorm['ymin'] / 1000.0) * $h);
        $bw = (int)round((($cropBoxNorm['xmax'] - $cropBoxNorm['xmin']) / 1000.0) * $w);
        $bh = (int)round((($cropBoxNorm['ymax'] - $cropBoxNorm['ymin']) / 1000.0) * $h);
        if ($bw >= 120 && $bh >= 80 && ($bx + $bw) <= $w && ($by + $bh) <= $h) {
            $srcX = $bx;
            $srcY = $by;
            $srcW = $bw;
            $srcH = $bh;
        }
    } elseif ($forceFullBleed16x10 && $w > 0 && ($h / $w) >= 1.45) {
        $srcY = (int)round($h * 0.04);
        $srcH = (int)max(80, min($h - $srcY, round($w * 0.625)));
    }

    if ($forceFullBleed16x10) {
        $targetAspect = 16.0 / 10.0;
        $curAspect = $srcW / max(1, $srcH);
        if ($curAspect > $targetAspect + 0.02) {
            $newW = (int)round($srcH * $targetAspect);
            $srcX += (int)round(($srcW - $newW) / 2);
            $srcW = max(40, $newW);
        } elseif ($curAspect < $targetAspect - 0.02) {
            $newH = (int)round($srcW / $targetAspect);
            $extraH = max(0, $srcH - $newH);
            $srcY += (int)round($extraH * 0.28);
            $srcH = max(40, $newH);
        }
        $targetW = min(960, max(640, $srcW));
        $targetH = (int)round($targetW / $targetAspect);
    } else {
        $maxW = 960;
        $targetW = $srcW > $maxW ? $maxW : $srcW;
        $targetH = (int)max(40, round($srcH * ($targetW / max(1, $srcW))));
    }

    $dst = imagecreatetruecolor($targetW, $targetH);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $bg = imagecolorallocate($dst, 11, 70, 53);
    imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $bg);
    imagealphablending($dst, true);
    imagecopyresampled($dst, $img, 0, 0, $srcX, $srcY, $targetW, $targetH, $srcW, $srcH);
    $name = 'aff_' . bin2hex(random_bytes(8));
    if (function_exists('imagewebp')) {
        $file = $name . '.webp';
        if (@imagewebp($dst, $dir . '/' . $file, 86)) {
            imagedestroy($dst);
            return '/uploads/affiliates/' . $file;
        }
    }
    $file = $name . '.jpg';
    if (@imagejpeg($dst, $dir . '/' . $file, 88)) {
        imagedestroy($dst);
        return '/uploads/affiliates/' . $file;
    }
    imagedestroy($dst);
    return '';
}

function affiliate_download_image(string $imgUrl, bool $useGeminiVisionCrop = true): string {
    $url = trim($imgUrl);
    if (!str_starts_with($url, 'https://') || strlen($url) > 1000 || !is_public_external_url($url) || !function_exists('curl_init') || !function_exists('imagecreatefromstring')) {
        return '';
    }
    $maxBytes = 5 * 1024 * 1024;
    $buf = '';
    $imgHost = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    $referer = 'https://' . $imgHost . '/';
    if (str_contains($imgHost, 'static-src.com') || str_contains($imgHost, 'blibli')) {
        $referer = 'https://www.blibli.com/';
    } elseif (str_contains($imgHost, 'tiket')) {
        $referer = 'https://www.tiket.com/';
    } elseif (str_contains($imgHost, 'tokopedia') || str_contains($imgHost, 'ecs7.tokopedia')) {
        $referer = 'https://www.tokopedia.com/';
    } elseif (str_contains($imgHost, 'shopee') || str_contains($imgHost, 'susercontent')) {
        $referer = 'https://shopee.co.id/';
    } elseif (str_contains($imgHost, 'lazcdn') || str_contains($imgHost, 'lazada')) {
        $referer = 'https://www.lazada.co.id/';
    } elseif (str_contains($imgHost, 'traveloka')) {
        $referer = 'https://www.traveloka.com/';
    }
    $currentUrl = $url;
    $code = 0;
    for ($hop = 0; $hop < 5; $hop++) {
        $ips = resolve_public_external_host_ips($currentUrl);
        if (empty($ips)) {
            return '';
        }
        $hopHost = strtolower((string)(parse_url($currentUrl, PHP_URL_HOST) ?? ''));
        $buf = '';
        $nextLoc = '';
        $ch = curl_init($currentUrl);
        if (!$ch) {
            return '';
        }
        if (function_exists('pq_curl_harden')) {
            pq_curl_harden($ch);
        }
        $imgOpts = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_REFERER => $referer,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
            CURLOPT_HTTPHEADER => [
                'Accept: image/jpeg,image/png,image/webp,*/*;q=0.8',
                'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8',
            ],
            CURLOPT_HEADERFUNCTION => static function ($chHandle, string $headerLine) use (&$nextLoc): int {
                if (stripos($headerLine, 'location:') === 0) {
                    $nextLoc = trim(substr($headerLine, 9));
                }
                return strlen($headerLine);
            },
            CURLOPT_WRITEFUNCTION => static function ($chHandle, string $chunk) use (&$buf, $maxBytes): int {
                $len = strlen($chunk);
                if (strlen($buf) + $len > $maxBytes) {
                    return 0;
                }
                $buf .= $chunk;
                return $len;
            },
        ];
        if (defined('CURLOPT_RESOLVE') && $hopHost !== '' && !filter_var($hopHost, FILTER_VALIDATE_IP)) {
            $imgOpts[CURLOPT_RESOLVE] = [$hopHost . ':443:' . $ips[0]];
        }
        curl_setopt_array($ch, $imgOpts);
        @curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (in_array($code, [301, 302, 303, 307, 308], true) && $nextLoc !== '') {
            $safeNext = resolve_safe_redirect_url($currentUrl, $nextLoc);
            if ($safeNext === null) {
                return '';
            }
            $currentUrl = $safeNext;
            continue;
        }
        break;
    }
    if ($code < 200 || $code >= 400 || strlen($buf) < 1200) {
        return '';
    }
    $info = @getimagesizefromstring($buf);
    $iw = (int)($info[0] ?? 0);
    $ih = (int)($info[1] ?? 0);
    if (!is_array($info) || $iw < 140 || $ih < 90) {
        return '';
    }
    $img = @imagecreatefromstring($buf);
    if (!$img) {
        return '';
    }
    $cropBox = null;
    $detMime = strtolower((string)($info['mime'] ?? 'image/jpeg'));
    if ($useGeminiVisionCrop && $ih > ($iw * 1.18) && in_array($detMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $cropBox = affiliate_gemini_detect_photo_box($buf, $detMime);
    }
    $saved = affiliate_save_gd_webp($img, true, $cropBox);
    imagedestroy($img);
    return $saved;
}

function affiliate_extract_clean_photo_from_local(string $localRelPath): string {
    $safeRel = affiliate_safe_image_path($localRelPath);
    if ($safeRel === '' || !str_starts_with($safeRel, '/uploads/affiliates/') || !function_exists('imagecreatefromstring')) {
        return '';
    }
    $baseDir = realpath(dirname(__DIR__) . '/public_html/uploads/affiliates');
    $full = realpath(dirname(__DIR__) . '/public_html' . $safeRel);
    if (!$baseDir || !$full || !str_starts_with($full, $baseDir) || !is_file($full)) {
        return '';
    }
    $raw = @file_get_contents($full);
    if (!is_string($raw) || strlen($raw) < 256) {
        return '';
    }
    $info = @getimagesizefromstring($raw);
    if (!is_array($info)) {
        return '';
    }
    $iw = (int)($info[0] ?? 0);
    $ih = (int)($info[1] ?? 0);
    if ($iw < 80 || $ih < 80) {
        return '';
    }
    $ratio = $iw / max(1, $ih);
    if ($iw >= 640 && $ratio >= 1.48 && $ratio <= 1.72) {
        return $safeRel;
    }
    $img = @imagecreatefromstring($raw);
    if (!$img) {
        return '';
    }
    $detMime = strtolower((string)($info['mime'] ?? 'image/webp'));
    $cropBox = null;
    if ($ih > ($iw * 1.12) && in_array($detMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $cropBox = affiliate_gemini_detect_photo_box($raw, $detMime);
    }
    $saved = affiliate_save_gd_webp($img, true, $cropBox);
    imagedestroy($img);
    return $saved;
}

function affiliate_upload_image(array $file): array {
    if (empty($file['tmp_name']) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => 'File foto tidak valid.'];
    }
    if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['ok' => false, 'path' => '', 'error' => 'Ukuran foto maksimal 5 MB.'];
    }
    $raw = @file_get_contents((string)$file['tmp_name']);
    if ($raw === false || strlen($raw) < 200) {
        return ['ok' => false, 'path' => '', 'error' => 'Gagal membaca file foto.'];
    }
    $info = @getimagesizefromstring($raw);
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
    if (!is_array($info) || !in_array((int)($info[2] ?? 0), $allowed, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Format foto harus JPG, PNG, atau WebP.'];
    }
    $img = @imagecreatefromstring($raw);
    if (!$img) {
        return ['ok' => false, 'path' => '', 'error' => 'Foto tidak dapat diproses.'];
    }
    $saved = affiliate_save_gd_webp($img);
    imagedestroy($img);
    if ($saved === '') {
        return ['ok' => false, 'path' => '', 'error' => 'Gagal menyimpan foto ke server.'];
    }
    return ['ok' => true, 'path' => $saved, 'error' => ''];
}


function detect_affiliate_partner(string $url, string $fallback = ''): string {
    $host = strtolower((string)(parse_url(trim($url), PHP_URL_HOST) ?? ''));
    $host = preg_replace('/^www\./', '', $host) ?? $host;
    $map = [
        'tokopedia' => 'Tokopedia',
        'shopee' => 'Shopee',
        'shp.ee' => 'Shopee',
        'blibli' => 'Blibli',
        'blib.li' => 'Blibli',
        'tiket.com' => 'tiket.com',
        'tkt.to' => 'tiket.com',
        'traveloka' => 'Traveloka',
        'trv.lk' => 'Traveloka',
        'lazada' => 'Lazada',
        'tiktok' => 'TikTok Shop',
        'agoda' => 'Agoda',
        'booking.com' => 'Booking.com',
        'klook' => 'Klook',
        'redbus' => 'redBus',
        'bukalapak' => 'Bukalapak',
        'zalora' => 'Zalora',
        'sociolla' => 'Sociolla',
        'amazon.' => 'Amazon',
        'amzn.to' => 'Amazon',
        'trip.com' => 'Trip.com',
        'pegipegi' => 'Pegipegi',
        'invol.co' => 'Partner Resmi',
        'invl.io' => 'Partner Resmi',
        'ecosia' => 'Partner Resmi',
    ];
    foreach ($map as $needle => $label) {
        if ($host !== '' && str_contains($host, $needle)) {
            return $label;
        }
    }
    $fb = trim($fallback);
    if ($fb !== '' && !in_array(strtolower($fb), ['auto', 'otomatis', 'partner resmi'], true)) {
        return mb_substr($fb, 0, 80);
    }
    if ($host !== '') {
        $parts = explode('.', $host);
        $core = $parts[0] ?? '';
        if (in_array($core, ['m', 's', 'id', 'go', 'r', 'l', 'shop', 'store', 'app', 'link'], true) && isset($parts[1])) {
            $core = $parts[1];
        }
        $clean = trim(preg_replace('/[^a-z0-9]+/i', ' ', $core) ?? '');
        if (strlen($clean) >= 2) {
            return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
        }
    }
    return 'Partner Resmi';
}

function affiliate_save_base64_image(string $dataUrl): array {
    $raw = trim($dataUrl);
    if (!preg_match('#^data:image/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+/=\r\n]+)$#i', $raw, $m)) {
        return ['ok' => false, 'path' => '', 'error' => 'Format foto share tidak valid.'];
    }
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) < 200 || strlen($bin) > 5 * 1024 * 1024) {
        return ['ok' => false, 'path' => '', 'error' => 'Ukuran foto share tidak valid (maks 5 MB).'];
    }
    $info = @getimagesizefromstring($bin);
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
    if (!is_array($info) || !in_array((int)($info[2] ?? 0), $allowed, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Berkas bukan gambar JPG/PNG/WebP yang sah.'];
    }
    $img = @imagecreatefromstring($bin);
    if (!$img) {
        return ['ok' => false, 'path' => '', 'error' => 'Foto share tidak dapat diproses.'];
    }
    $saved = affiliate_save_gd_webp($img);
    imagedestroy($img);
    if ($saved === '') {
        return ['ok' => false, 'path' => '', 'error' => 'Gagal menyimpan foto share ke server.'];
    }
    return ['ok' => true, 'path' => $saved, 'error' => ''];
}

function affiliate_delete_local_image(string $path): void {
    $safe = affiliate_safe_image_path($path);
    if ($safe !== '' && str_starts_with($safe, '/uploads/affiliates/')) {
        $full = dirname(__DIR__) . '/public_html' . $safe;
        if (is_file($full)) {
            @unlink($full);
        }
    }
}

function fetch_affiliate_page_context(string $url): array {
    $unwrapped = unwrap_affiliate_query_url($url);
    $ctx = [
        'fetched' => false,
        'final_url' => $unwrapped,
        'http_code' => 0,
        'title' => '',
        'description' => '',
        'headings' => '',
        'structured' => '',
        'price_hint' => '',
        'snippet' => '',
        'url_product' => '',
        'url_merchant' => '',
        'url_city' => '',
        'image_url' => '',
        'image_candidates' => [],
    ];

    $fetched = curl_fetch_html_limited($unwrapped);
    $finalUrl = unwrap_affiliate_query_url($fetched['final_url']);
    $html = $fetched['html'];
    $httpCode = (int)$fetched['http_code'];

    if ($html !== '' && preg_match('/<meta[^>]+http-equiv=["\']refresh["\'][^>]+content=["\'][^"\']*url=([^"\';\s]+)/i', $html, $rm)) {
        $metaTarget = trim(html_entity_decode($rm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (str_starts_with($metaTarget, 'https://') && is_public_external_url($metaTarget)) {
            $fetched2 = curl_fetch_html_limited(unwrap_affiliate_query_url($metaTarget));
            if ($fetched2['html'] !== '') {
                $html = $fetched2['html'];
                $finalUrl = unwrap_affiliate_query_url($fetched2['final_url']);
                $httpCode = (int)$fetched2['http_code'];
            }
        }
    } elseif ($html !== '' && preg_match('/(?:window\.)?location(?:\.href|\.replace)?\s*(?:=|\()\s*["\'](https:\/\/[^"\']+)["\']/i', $html, $jm)) {
        $jsTarget = trim(stripslashes($jm[1]));
        if (is_public_external_url($jsTarget) && $jsTarget !== $finalUrl) {
            $fetched2 = curl_fetch_html_limited(unwrap_affiliate_query_url($jsTarget));
            if ($fetched2['html'] !== '') {
                $html = $fetched2['html'];
                $finalUrl = unwrap_affiliate_query_url($fetched2['final_url']);
                $httpCode = (int)$fetched2['http_code'];
            }
        }
    }

    $ctx['final_url'] = $finalUrl;
    $ctx['http_code'] = $httpCode;

    $clues = extract_url_product_clues($finalUrl);
    if ($clues['product'] === '' && $finalUrl !== $url) {
        $clues = extract_url_product_clues($url);
    }
    $ctx['url_product'] = $clues['product'];
    $ctx['url_merchant'] = $clues['merchant'];
    $ctx['url_city'] = $clues['city'];

    if ($html === '' || $httpCode >= 400) {
        return $ctx;
    }

    $title = extract_meta_tag($html, 'property', 'og:title');
    if ($title === '') {
        $title = extract_meta_tag($html, 'name', 'twitter:title');
    }
    if ($title === '' && preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
        $title = html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags($m[1])) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    if (is_blocked_title($title)) {
        $title = '';
    }

    $desc = extract_meta_tag($html, 'property', 'og:description');
    if ($desc === '') {
        $desc = extract_meta_tag($html, 'name', 'description');
    }
    if ($desc === '') {
        $desc = extract_meta_tag($html, 'name', 'twitter:description');
    }

    $heads = [];
    if (preg_match_all('/<h[12][^>]*>(.*?)<\/h[12]>/is', $html, $hm)) {
        foreach (array_slice($hm[1], 0, 5) as $hRaw) {
            $cleanH = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($hRaw), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            if (mb_strlen($cleanH) >= 4 && !is_blocked_title($cleanH)) {
                $heads[] = mb_substr($cleanH, 0, 120);
            }
        }
    }

    $ldNotes = [];
    $priceHint = '';
    $ldImg = '';
    if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $lm)) {
        foreach (array_slice($lm[1], 0, 5) as $ldRaw) {
            $ld = json_decode(trim($ldRaw), true);
            if (!is_array($ld)) {
                continue;
            }
            $nodes = isset($ld['@graph']) && is_array($ld['@graph']) ? $ld['@graph'] : [$ld];
            foreach ($nodes as $node) {
                if (!is_array($node)) {
                    continue;
                }
                $ldName = trim((string)($node['name'] ?? ''));
                $ldDesc = trim((string)($node['description'] ?? ''));
                $ldType = is_string($node['@type'] ?? null) ? $node['@type'] : '';
                $brand = '';
                if (is_array($node['brand'] ?? null) && !empty($node['brand']['name'])) {
                    $brand = (string)$node['brand']['name'];
                } elseif (is_string($node['brand'] ?? null)) {
                    $brand = $node['brand'];
                }
                if (is_array($node['offers'] ?? null)) {
                    $off = isset($node['offers'][0]) && is_array($node['offers'][0]) ? $node['offers'][0] : $node['offers'];
                    $pVal = (string)($off['price'] ?? $off['lowPrice'] ?? '');
                    $pCur = (string)($off['priceCurrency'] ?? 'IDR');
                    if ($pVal !== '' && $priceHint === '') {
                        $priceHint = trim($pCur . ' ' . $pVal);
                    }
                }
                if ($ldImg === '' && isset($node['image'])) {
                    $imgNode = $node['image'];
                    if (is_string($imgNode)) {
                        $ldImg = $imgNode;
                    } elseif (is_array($imgNode)) {
                        if (isset($imgNode['url']) && is_string($imgNode['url'])) {
                            $ldImg = $imgNode['url'];
                        } elseif (isset($imgNode[0])) {
                            $ldImg = is_string($imgNode[0]) ? $imgNode[0] : (is_array($imgNode[0]) && is_string($imgNode[0]['url'] ?? null) ? $imgNode[0]['url'] : '');
                        }
                    }
                }
                if ($ldName !== '') {
                    $part = trim($ldType . ': ' . $ldName . ($brand !== '' ? ' (' . $brand . ')' : '') . ($ldDesc !== '' ? ' - ' . mb_substr($ldDesc, 0, 150) : ''));
                    $ldNotes[] = $part;
                }
            }
        }
    }

    $bodyOnly = preg_replace('/<(script|style|noscript|svg|nav|footer|header)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
    $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($bodyOnly), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

    $ctx['title'] = mb_substr($title, 0, 180);
    $ctx['description'] = mb_substr($desc, 0, 340);
    $ctx['headings'] = implode(' | ', $heads);
    $ctx['structured'] = mb_substr(implode(' ; ', $ldNotes), 0, 420);
    $ctx['price_hint'] = $priceHint;
    $junkImgRe = '/(favicon|apple-touch-icon|sprite|blank\.gif|1x1|logo|icon|avatar|badge|placeholder|qrcode|qr-code|loading|spinner|playstore|appstore|google-play|app-store|\.svg(?:\?|$))/i';
    $candImgs = [];
    $pushImg = static function (string $u) use (&$candImgs, $finalUrl, $junkImgRe): void {
        $u = trim(html_entity_decode(stripslashes($u), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($u === '' || str_starts_with($u, 'data:')) {
            return;
        }
        $res = affiliate_resolve_url($u, $finalUrl);
        if ($res === '' || !str_starts_with($res, 'https://') || strlen($res) > 900 || preg_match($junkImgRe, $res)) {
            return;
        }
        if (!in_array($res, $candImgs, true) && count($candImgs) < 12) {
            $candImgs[] = $res;
        }
    };
    $pushImg(extract_meta_tag($html, 'property', 'og:image:secure_url'));
    $pushImg(extract_meta_tag($html, 'property', 'og:image'));
    $pushImg(extract_meta_tag($html, 'name', 'twitter:image'));
    $pushImg(extract_meta_tag($html, 'name', 'twitter:image:src'));
    if ($ldImg !== '') {
        $pushImg($ldImg);
    }
    if (preg_match('/<link[^>]+rel=["\']image_src["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $im)) {
        $pushImg($im[1]);
    }
    if (preg_match_all('/https?:\\\\?\/\\\\?\/[^\s"\'<>\\\\]+?\.(?:jpg|jpeg|png|webp)(?:\?[^\s"\'<>\\\\]{0,220})?/i', $html, $jmImgs)) {
        foreach (array_slice($jmImgs[0], 0, 40) as $rawU) {
            $cleanU = str_replace('\\/', '/', $rawU);
            if (preg_match('/(tiket\.photos|imagekit\.io|static-src\.com|tokopedia\.net|susercontent|agoda\.net|klook\.com|bstatic\.com|traveloka|cloudinary|imgix|cloudfront|googleusercontent|unsplash|pexels)/i', $cleanU)) {
                $pushImg($cleanU);
            }
        }
    }
    if (preg_match_all('/<img\b[^>]+(?:data-src|data-original|src)=["\']([^"\']+)["\']/i', $html, $imgTags)) {
        foreach (array_slice($imgTags[1], 0, 20) as $imgSrc) {
            $pushImg($imgSrc);
        }
    }
    $ctx['image_candidates'] = $candImgs;
    if (!empty($candImgs)) {
        $ctx['image_url'] = $candImgs[0];
    }
    $ctx['snippet'] = mb_substr($plain, 0, 1000);
    $ctx['fetched'] = ($ctx['title'] !== '' || $ctx['description'] !== '' || $ctx['structured'] !== '' || mb_strlen($ctx['snippet']) > 120);
    return $ctx;
}

function fallback_affiliate_copy(string $url, string $category, string $partnerName, string $hint, ?array $pageCtx = null): array {
    $catLabel = affiliate_category_label($category);
    $productName = '';
    if (is_array($pageCtx)) {
        $productName = trim((string)($pageCtx['title'] ?: $pageCtx['url_product'] ?: ''));
    }
    $city = trim($hint);
    if ($city === '' && is_array($pageCtx) && !empty($pageCtx['url_city'])) {
        $city = (string)$pageCtx['url_city'];
    }
    if ($city === '') {
        $clues = extract_url_product_clues($url);
        $city = $clues['city'];
        if ($productName === '') {
            $productName = $clues['product'];
        }
    }

    if ($productName !== '') {
        $shortProd = mb_substr($productName, 0, 62);
        $title = match ($category) {
            'oleh-oleh' => $shortProd . ' - Oleh-Oleh Khas ' . ($city !== '' ? $city : 'Nusantara'),
            'kuliner' => $shortProd . ' · Kuliner Pilihan ' . ($city !== '' ? $city : 'Indonesia'),
            'kerajinan' => $shortProd . ' - Wastra & Kerajinan Khas ' . ($city !== '' ? $city : 'Nusantara'),
            'keperluan-hunian' => $shortProd . ' - Perlengkapan Kos & Apartemen',
            'belanja' => $shortProd . ' di ' . $partnerName,
            default => $shortProd . ' · ' . $partnerName,
        };
        $subtitle = match ($category) {
            'oleh-oleh' => 'Pesan ' . $shortProd . ' langsung melalui ' . $partnerName . ' - praktis untuk buah tangan perjalanan, kemasan aman, dan pengiriman terpercaya.',
            'kuliner' => 'Nikmati cita rasa ' . $shortProd . ' lebih hemat lewat ' . $partnerName . ', cocok melengkapi rencana liburan atau kunjungan Anda.',
            'kerajinan' => 'Miliki ' . $shortProd . ' karya perajin Nusantara lewat ' . $partnerName . ' - motif autentik, kualitas terjaga, dan praktis untuk koleksi atau buah tangan.',
            'keperluan-hunian' => 'Lengkapi kamar kos atau apartemen Anda dengan ' . $shortProd . ' resmi dari ' . $partnerName . ' - praktis, hemat ruang, dan pengiriman cepat.',
            'belanja' => 'Dapatkan ' . $shortProd . ' asli dan praktis di ' . $partnerName . ' untuk melengkapi kebutuhan perjalanan Anda.',
            default => 'Cek detail dan penawaran resmi ' . $shortProd . ' melalui ' . $partnerName . ' untuk melengkapi perjalanan Anda dengan lebih praktis.',
        };
    } else {
        $locSuffix = $city !== '' ? ' ' . $city : ' Nusantara';
        $title = match ($category) {
            'bus' => 'Pesan ' . $catLabel . ($city !== '' ? ' ke ' . $city : ' Antar Kota Indonesia'),
            'pesawat' => 'Pesan ' . $catLabel . ($city !== '' ? ' ke ' . $city : ' ke Seluruh Indonesia'),
            'kereta' => 'Jadwal & ' . $catLabel . ($city !== '' ? ' ke ' . $city : ' Tanpa Antre'),
            'hotel' => 'Rekomendasi ' . $catLabel . ($city !== '' ? ' di ' . $city : ' Pilihan Nusantara'),
            'atraksi' => 'Tiket ' . $catLabel . ($city !== '' ? ' Populer di ' . $city : ' Seru Nusantara'),
            'sewa-mobil' => 'Layanan ' . $catLabel . ($city !== '' ? ' di ' . $city : ' Siap Antar'),
            'oleh-oleh' => 'Pilihan Makanan & Oleh-Oleh Khas' . $locSuffix . ' di ' . $partnerName,
            'kuliner' => 'Kuliner & Voucher Makan Pilihan' . $locSuffix,
            'kerajinan' => 'Koleksi Batik, Kebaya & Kerajinan Khas' . $locSuffix . ' di ' . $partnerName,
            'keperluan-hunian' => 'Perlengkapan Kos & Apartemen Praktis di ' . $partnerName,
            'belanja' => 'Belanja Perlengkapan Wisata & Kebutuhan Liburan di ' . $partnerName,
            default => 'Promo Pilihan ' . $partnerName . $locSuffix,
        };
        $subtitle = match ($category) {
            'oleh-oleh', 'kuliner' => 'Bawa pulang cita rasa khas daerah tanpa ribet - pesan makanan dan oleh-oleh favorit secara praktis melalui ' . $partnerName . '.',
            'kerajinan' => 'Temukan batik, kebaya, songket, ulos, dan kerajinan asli daerah melalui ' . $partnerName . ' untuk koleksi pribadi maupun buah tangan berkesan.',
            'keperluan-hunian' => 'Siapkan kebutuhan pindah kos atau apartemen mulai dari sprei, rice cooker mini, meja lipat, hingga vacuum portabel resmi di ' . $partnerName . '.',
            'belanja' => 'Lengkapi kebutuhan perjalanan dan liburan Anda dengan produk pilihan resmi di ' . $partnerName . '.',
            default => 'Lengkapi rencana menginap Anda bersama ' . $partnerName . ' - perbandingan cepat, pilihan lengkap, dan transaksi aman.',
        };
    }

    $cta = match ($category) {
        'oleh-oleh' => 'Beli Oleh-Oleh',
        'kuliner' => 'Cek Voucher Kuliner',
        'kerajinan' => 'Lihat Koleksi di ' . $partnerName,
        'keperluan-hunian' => 'Beli di ' . $partnerName,
        'belanja' => 'Belanja di ' . $partnerName,
        default => 'Cek ' . $catLabel,
    };

    return [
        'ok' => true,
        'mode' => 'fallback',
        'has_image_text' => false,
        'detected_product' => $productName,
        'notice' => 'Draft otomatis disiapkan' . ($productName !== '' ? ' dari produk: ' . mb_substr($productName, 0, 50) : '') . '.',
        'title' => mb_substr($title, 0, 150),
        'subtitle' => mb_substr($subtitle, 0, 240),
        'badge_text' => mb_substr($partnerName . ' · ' . $catLabel, 0, 55),
        'cta_label' => mb_substr($cta, 0, 50),
        'target_city' => mb_substr($city, 0, 75),
    ];
}

function gemini_safe_substr(string $str, int $len): string {
    return function_exists('mb_substr') ? mb_substr($str, 0, $len, 'UTF-8') : substr($str, 0, $len);
}

function gemini_is_affiliate_json($obj): bool {
    if (!is_array($obj)) {
        return false;
    }
    if (!empty($obj['has_image_text']) && !empty($obj['cta_label'])) {
        return true;
    }
    return !empty($obj['title']) && !empty($obj['subtitle']);
}

function parse_gemini_json_object(string $rawText, ?callable $validator = null): ?array {
    $clean = ltrim($rawText, "\xEF\xBB\xBF");
    $clean = trim(preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($clean)) ?? $clean);
    if ($clean === '') {
        return null;
    }
    $isValid = $validator ?? static function ($obj): bool {
        return is_array($obj) && !empty($obj) && !array_is_list($obj);
    };
    $parsed = json_decode($clean, true);
    if (is_array($parsed) && isset($parsed[0]) && is_array($parsed[0])) {
        $parsed = $parsed[0];
    }
    if ($isValid($parsed)) {
        return $parsed;
    }
    if (preg_match('/\{[\s\S]*\}/', $clean, $m)) {
        $parsed2 = json_decode($m[0], true);
        if ($isValid($parsed2)) {
            return $parsed2;
        }
    }
    return null;
}

function gemini_build_model_payload(string $model, array $basePayload, bool $includeThinking = true): array {
    $payload = $basePayload;
    if (!isset($payload['generationConfig']) || !is_array($payload['generationConfig'])) {
        $payload['generationConfig'] = [];
    }
    unset($payload['generationConfig']['thinkingConfig']);
    if ($includeThinking) {
        $lowModel = strtolower($model);
        if (str_starts_with($lowModel, 'gemini-4') || str_starts_with($lowModel, 'gemini-helium') || str_starts_with($lowModel, 'gemini-3.')) {
            $payload['generationConfig']['thinkingConfig'] = ['thinkingLevel' => 'LOW'];
        } elseif (str_starts_with($lowModel, 'gemini-2.5')) {
            $payload['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
        }
    }
    return $payload;
}

function call_gemini_affiliate_api(string $endpoint, array $payloadArr, int $timeoutSec = 8, ?callable $validator = null): array {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http_code' => 0, 'parsed' => null, 'raw_text' => '', 'error' => 'cURL unavailable'];
    }
    $ch = curl_init($endpoint);
    if (!$ch) {
        return ['ok' => false, 'http_code' => 0, 'parsed' => null, 'raw_text' => '', 'error' => 'cURL init failed'];
    }
    if (function_exists('pq_curl_harden')) {
        pq_curl_harden($ch);
    }
    $jsonBody = json_encode($payloadArr, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($jsonBody)) {
        curl_close($ch);
        return ['ok' => false, 'http_code' => 0, 'parsed' => null, 'raw_text' => '', 'error' => 'JSON encode failed'];
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $jsonBody,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $rawResp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($rawResp) || $httpCode < 200 || $httpCode >= 300) {
        $apiErr = '';
        if (is_string($rawResp) && $rawResp !== '') {
            $errDec = json_decode($rawResp, true);
            $apiErr = trim((string)($errDec['error']['message'] ?? ''));
        }
        if ($apiErr === '' && $curlErr !== '') {
            $apiErr = $curlErr;
        }
        return ['ok' => false, 'http_code' => $httpCode, 'parsed' => null, 'raw_text' => '', 'error' => gemini_safe_substr($apiErr, 140)];
    }
    $decoded = json_decode($rawResp, true);
    $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
    $textOut = '';
    if (is_array($parts)) {
        foreach ($parts as $p) {
            if (is_array($p) && !empty($p['text']) && empty($p['thought'])) {
                $textOut .= (string)$p['text'];
            }
        }
    }
    $parsed = parse_gemini_json_object($textOut, $validator);
    return ['ok' => $parsed !== null, 'http_code' => $httpCode, 'parsed' => $parsed, 'raw_text' => $textOut, 'error' => $parsed === null ? 'Invalid JSON schema' : ''];
}

function gemini_free_model_cascade(string $preferred): array {
    $retiredOrInvalid = [
        'gemini-1.5-flash', 'gemini-1.5-pro', 'gemini-1.0-pro', 'gemini-pro',
        'gemini-2.0-flash', 'gemini-2.0-flash-lite', 'gemini-2.5-flash', 'gemini-2.5-flash-lite',
    ];
    $list = [];
    if ($preferred !== '' && preg_match('/^[a-zA-Z0-9._\-]+$/', $preferred) && !in_array(strtolower($preferred), $retiredOrInvalid, true)) {
        $list[] = $preferred;
    }
    foreach (['gemini-4-hydrogen', 'gemini-3.8-flash', 'gemini-3.5-flash-lite', 'gemini-3.6-flash', 'gemini-flash-latest'] as $m) {
        if (!in_array($m, $list, true)) {
            $list[] = $m;
        }
    }
    return $list;
}

function gemini_discover_live_models(string $apiKey, int $timeoutSec = 4): array {
    if ($apiKey === '' || !function_exists('curl_init')) {
        return [];
    }
    $url = 'https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode($apiKey);
    $ch = curl_init($url);
    if (!$ch) {
        return [];
    }
    if (function_exists('pq_curl_harden')) {
        pq_curl_harden($ch);
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($raw) || $code < 200 || $code >= 300) {
        return [];
    }
    $dec = json_decode($raw, true);
    $items = is_array($dec['models'] ?? null) ? $dec['models'] : [];
    $found = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $methods = is_array($it['supportedGenerationMethods'] ?? null) ? $it['supportedGenerationMethods'] : [];
        if (!in_array('generateContent', $methods, true)) continue;
        $name = preg_replace('#^models/#', '', (string)($it['name'] ?? '')) ?? '';
        $low = strtolower($name);
        if ($name === '' || !str_contains($low, 'gemini')) continue;
        $isFreeCandidate = str_contains($low, 'hydrogen') || str_contains($low, 'helium') || str_contains($low, 'flash');
        if (!$isFreeCandidate) continue;
        if (str_contains($low, 'image') || str_contains($low, 'audio') || str_contains($low, 'tts') || str_contains($low, 'embedding') || str_contains($low, 'live') || str_contains($low, 'transcribe')) continue;
        $found[] = $name;
    }
    rsort($found);
    return array_slice(array_values(array_unique($found)), 0, 4);
}

function call_gemini_free_cascade(string $apiKey, string $preferredModel, array $basePayload, float $deadline, int $perCallTimeout = 8, ?callable $validator = null): array {
    $models = gemini_free_model_cascade($preferredModel);
    $lastErr = ['ok' => false, 'http_code' => 0, 'parsed' => null, 'raw_text' => '', 'model_used' => '', 'error' => '', 'tried' => []];
    $tried = [];
    foreach ($models as $m) {
        $remaining = (int)floor($deadline - microtime(true));
        if ($remaining < 3) {
            break;
        }
        $timeout = min($perCallTimeout, $remaining);
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($m) . ':generateContent?key=' . rawurlencode($apiKey);
        $payload = gemini_build_model_payload($m, $basePayload, true);
        $res = call_gemini_affiliate_api($endpoint, $payload, $timeout, $validator);
        if (!$res['ok'] && (int)$res['http_code'] === 400 && isset($payload['generationConfig']['thinkingConfig'])) {
            $rem2 = (int)floor($deadline - microtime(true));
            if ($rem2 >= 3) {
                $payloadNoThink = gemini_build_model_payload($m, $basePayload, false);
                $res = call_gemini_affiliate_api($endpoint, $payloadNoThink, min($perCallTimeout, $rem2), $validator);
            }
        }
        $tried[] = $m . ':' . ((int)$res['http_code'] > 0 ? (string)$res['http_code'] : 'timeout');
        if (!empty($res['ok']) && !empty($res['parsed'])) {
            $res['model_used'] = $m;
            $res['tried'] = $tried;
            return $res;
        }
        $lastErr = $res;
        $lastErr['model_used'] = $m;
        $lastErr['tried'] = $tried;
        if (in_array((int)$res['http_code'], [401, 403], true)) {
            break;
        }
    }
    if ((int)($lastErr['http_code'] ?? 0) === 404 && (int)floor($deadline - microtime(true)) >= 5) {
        $liveModels = gemini_discover_live_models($apiKey, 4);
        foreach ($liveModels as $lm) {
            if (in_array($lm, $models, true)) continue;
            $remaining = (int)floor($deadline - microtime(true));
            if ($remaining < 3) break;
            $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($lm) . ':generateContent?key=' . rawurlencode($apiKey);
            $payload = gemini_build_model_payload($lm, $basePayload, false);
            $res = call_gemini_affiliate_api($endpoint, $payload, min($perCallTimeout, $remaining), $validator);
            $tried[] = $lm . ':' . ((int)$res['http_code'] > 0 ? (string)$res['http_code'] : 'timeout');
            if (!empty($res['ok']) && !empty($res['parsed'])) {
                $res['model_used'] = $lm;
                $res['tried'] = $tried;
                return $res;
            }
            $lastErr = $res;
            $lastErr['model_used'] = $lm;
            $lastErr['tried'] = $tried;
        }
    }
    return $lastErr;
}

function gemini_test_connection(): array {
    if (function_exists('set_time_limit')) {
        @set_time_limit(35);
    }
    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'Gemini API Key belum diisi di app_core/config.local.php.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Ekstensi PHP cURL tidak aktif di server.'];
    }
    $preferred = trim((string)($cfg['gemini_model'] ?? 'gemini-4-hydrogen'));
    $start = microtime(true);
    $payload = [
        'contents' => [['parts' => [['text' => 'Balas HANYA JSON valid: {"title":"Koneksi Gemini AI Aktif","subtitle":"Siap menyusun copywriting partner VIST secara otomatis dan adaptif."}']]]],
        'generationConfig' => [
            'temperature' => 0.1,
            'maxOutputTokens' => 256,
            'responseMimeType' => 'application/json',
        ],
    ];
    $res = call_gemini_free_cascade($apiKey, $preferred, $payload, microtime(true) + 18.0, 7);
    $ms = (int)round((microtime(true) - $start) * 1000);
    if (!empty($res['parsed'])) {
        return [
            'ok' => true,
            'model' => (string)($res['model_used'] ?? ''),
            'latency_ms' => $ms,
            'notice' => 'Gemini AI aktif (' . ($res['model_used'] ?? 'model') . ', ' . $ms . ' ms). Siap dipakai!',
            'tried' => $res['tried'] ?? [],
        ];
    }
    $code = (int)($res['http_code'] ?? 0);
    $errMsg = trim((string)($res['error'] ?? ''));
    $triedStr = !empty($res['tried']) ? ' [' . implode(', ', $res['tried']) . ']' : '';
    if ($code === 429) {
        return ['ok' => false, 'error' => 'Kuota gratis Gemini sedang penuh sementara (HTTP 429).' . $triedStr];
    }
    if (in_array($code, [401, 403], true)) {
        return ['ok' => false, 'error' => 'API Key Gemini ditolak (HTTP ' . $code . '): ' . ($errMsg !== '' ? $errMsg : 'Periksa gemini_api_key di config.local.php')];
    }
    return [
        'ok' => false,
        'error' => 'Gemini belum merespons (' . ($code > 0 ? 'HTTP ' . $code : 'koneksi/timeout') . ($errMsg !== '' ? ': ' . $errMsg : '') . ')' . $triedStr,
    ];
}

function affiliate_gemini_select_best_photo(array $candidates, string $url, string $titleHint = '', string $partnerName = '', string $snippet = ''): array {
    $candidates = array_values(array_unique(array_filter($candidates, static fn($u) => is_string($u) && str_starts_with($u, 'https://'))));
    if (count($candidates) <= 1 || !function_exists('app_config') || !function_exists('call_gemini_free_cascade')) {
        return $candidates;
    }
    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    if ($apiKey === '' || !function_exists('curl_init')) {
        return $candidates;
    }
    $model = trim((string)($cfg['gemini_model'] ?? 'gemini-4-hydrogen'));
    if ($model === '' || !preg_match('/^[a-zA-Z0-9._\-]+$/', $model)) {
        $model = 'gemini-4-hydrogen';
    }
    $listLines = [];
    foreach (array_slice($candidates, 0, 10) as $idx => $cu) {
        $listLines[] = $idx . ': ' . $cu;
    }
    $prompt = "You are a visual curator for VIST (Indonesia travel & accommodation directory).\n"
        . "Select the SINGLE best candidate image URL that represents a CLEAN, REAL-WORLD LANDSCAPE PHOTOGRAPH of the actual destination, hotel, attraction, or product.\n"
        . "STRICTLY AVOID: app screenshots, UI mockups, promotional text banners, merchant logos, icons, avatars, or thumbnails.\n"
        . "Context:\n- URL: {$url}\n- Title/Product: {$titleHint}\n- Partner: {$partnerName}\n"
        . ($snippet !== '' ? "- Snippet: " . mb_substr($snippet, 0, 220) . "\n" : '')
        . "Candidates:\n" . implode("\n", $listLines) . "\n"
        . 'Respond ONLY with valid JSON: {"best_index": 0}';
    $payload = [
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => [
            'temperature' => 0.1,
            'maxOutputTokens' => 128,
            'responseMimeType' => 'application/json',
        ],
    ];
    $validator = static fn($obj): bool => is_array($obj) && isset($obj['best_index']) && is_numeric($obj['best_index']);
    $res = call_gemini_free_cascade($apiKey, $model, $payload, microtime(true) + 6.5, 5, $validator);
    $bestIdx = !empty($res['parsed']) && isset($res['parsed']['best_index']) ? (int)$res['parsed']['best_index'] : -1;
    if ($bestIdx > 0 && isset($candidates[$bestIdx])) {
        $best = $candidates[$bestIdx];
        unset($candidates[$bestIdx]);
        array_unshift($candidates, $best);
    }
    return array_values($candidates);
}

function affiliate_parse_gallery_images(array $ao): array {
    $out = [];
    $primary = affiliate_safe_image_path((string)($ao['image_url'] ?? ''));
    if ($primary !== '' && str_starts_with($primary, '/uploads/affiliates/')) {
        $out[] = $primary;
    }
    $rawGal = trim((string)($ao['gallery_images'] ?? ''));
    if ($rawGal !== '') {
        $dec = json_decode($rawGal, true);
        if (is_array($dec)) {
            foreach ($dec as $item) {
                if (!is_string($item)) {
                    continue;
                }
                $safe = affiliate_safe_image_path($item);
                if ($safe !== '' && str_starts_with($safe, '/uploads/affiliates/') && !in_array($safe, $out, true)) {
                    $out[] = $safe;
                }
                if (count($out) >= 6) {
                    break;
                }
            }
        }
    }
    return $out;
}

function affiliate_is_blocked_photo_url(string $url): bool {
    $u = strtolower(trim($url));
    if ($u === '' || !str_starts_with($u, 'https://') || strlen($u) > 950) {
        return true;
    }
    $blockedRe = '/(wikimedia\.org|wikipedia\.org|gstatic\.com|googleusercontent\.com\/proxy|shutterstock|gettyimages|istockphoto|alamy|123rf|dreamstime|depositphotos|vecteezy|freepik|pinterest|pinimg|walikota|wali[-_]?kota|bupati|gubernur|caleg|politisi|pejabat|kandidat|dprd|dpr[-_]?ri|pemkot|pemkab|kantor[-_]?(?:wali|camat|kecamatan|bupati|kelurahan|desa)|balai[-_]?kota|kecamatan|kelurahan|peta[-_]?|[-_]?map[-_]?|locator|dialek|persebaran[-_]?bahasa|lambang|bendera|coat[-_]?of[-_]?arms|emblem|favicon|logo|icon|avatar|badge|portrait|potret|headshot|profil|profile|sprite|blank\.gif|1x1|\.svg(?:\?|$))/i';
    return (bool)preg_match($blockedRe, $u);
}

function affiliate_build_indoor_outdoor_queries(string $url, string $titleHint = '', string $partnerName = '', string $city = '', string $category = ''): array {
    $rawTitle = trim($titleHint);
    if ($rawTitle === '' && $url !== '') {
        $clues = extract_url_product_clues($url);
        $rawTitle = trim((string)($clues['product'] ?? ''));
        if ($city === '' && !empty($clues['city'])) {
            $city = (string)$clues['city'];
        }
    }
    $cleanVenue = preg_replace('/\b(cek|ambil|pesan|beli|tiket|promo|diskon|voucher|murah|terbaik|menginap|nyaman|di|partner|resmi|sekarang|yuk|lihat|detailnya|tiket\.com|traveloka|blibli|tokopedia|shopee|agoda|klook|wisata|hotel|vila|villa)\b/iu', ' ', $rawTitle) ?? $rawTitle;
    $cleanVenue = trim(preg_replace('/[^a-zA-Z0-9\s\-&]/u', ' ', $cleanVenue) ?? $cleanVenue);
    $cleanVenue = trim(preg_replace('/\s{2,}/', ' ', $cleanVenue) ?? $cleanVenue);
    if ($city !== '') {
        $cleanVenueNoCity = trim(preg_replace('/\b' . preg_quote($city, '/') . '\b/iu', '', $cleanVenue) ?? $cleanVenue);
        $cleanVenueNoCity = trim(preg_replace('/\s{2,}/', ' ', $cleanVenueNoCity) ?? $cleanVenueNoCity);
    } else {
        $cleanVenueNoCity = $cleanVenue;
    }

    $cat = strtolower(trim($category));
    if ($cat === '' || $cat === 'auto') {
        $cat = detect_affiliate_category($url, $rawTitle, '', $city, 'wisata');
    }
    $loc = $city !== '' ? $city . ' Indonesia' : 'Indonesia';
    $hasSpecificVenue = mb_strlen($cleanVenueNoCity) >= 3 && !in_array(strtolower($cleanVenueNoCity), ['indonesia', 'nasional', 'selatan', 'utara', 'barat', 'timur', 'pusat', 'kota', 'kabupaten'], true);

    if ($hasSpecificVenue) {
        $venueFull = trim($cleanVenueNoCity . ' ' . $city);
        if (stripos($venueFull, 'bxsea') !== false) {
            return [
                'venue_label' => 'BXSea Oceanarium Bintaro Jaya Xchange Tangerang Selatan (aquarium indoor & outdoor)',
                'indoor' => 'BXSea Bintaro aquarium indoor tunnel underwater fish',
                'outdoor' => 'BXSea Bintaro Jaya Xchange Mall entrance exterior outdoor',
            ];
        }
        if ($cat === 'hotel') {
            return [
                'venue_label' => $venueFull . ' hotel resort (indoor room/lobby & outdoor pool/facade)',
                'indoor' => $venueFull . ' hotel room suite lobby interior',
                'outdoor' => $venueFull . ' hotel swimming pool building exterior',
            ];
        }
        return [
            'venue_label' => $venueFull . ' tourist attraction venue (indoor & outdoor)',
            'indoor' => $venueFull . ' indoor interior attraction',
            'outdoor' => $venueFull . ' outdoor entrance building exterior',
        ];
    }

    if ($cat === 'hotel') {
        return [
            'venue_label' => 'Hotel & Resort di ' . ($city !== '' ? $city : 'Indonesia') . ' (kamar/lobi indoor & kolam renang/fasad outdoor)',
            'indoor' => 'luxury hotel bedroom suite lobby interior ' . $loc,
            'outdoor' => 'modern resort hotel swimming pool building exterior ' . $loc,
        ];
    }
    if (in_array($cat, ['oleh-oleh', 'kuliner'], true)) {
        return [
            'venue_label' => 'Kuliner & Restoran di ' . ($city !== '' ? $city : 'Indonesia') . ' (interior kafe/resto & hidangan)',
            'indoor' => 'modern Indonesian restaurant cafe interior dining ' . $loc,
            'outdoor' => 'Indonesian restaurant garden terrace exterior ' . $loc,
        ];
    }
    if (in_array($cat, ['pesawat', 'kereta', 'bus', 'sewa-mobil'], true)) {
        return [
            'venue_label' => 'Transportasi & Perjalanan ' . ($city !== '' ? $city : 'Indonesia') . ' (kabin indoor & eksterior)',
            'indoor' => 'modern airport lounge cabin interior ' . $loc,
            'outdoor' => 'modern airport terminal scenic travel ' . $loc,
        ];
    }
    return [
        'venue_label' => 'Tempat Wisata & Rekreasi di ' . ($city !== '' ? $city : 'Indonesia') . ' (wahana indoor & area taman/arsitektur outdoor)',
        'indoor' => 'tourist attraction aquarium theme park museum interior indoor ' . $loc,
        'outdoor' => 'recreation theme park resort garden attraction outdoor ' . $loc,
    ];
}

function affiliate_gemini_verify_venue_photo(string $rawBytes, string $mime, string $venueLabel, string $category = ''): array {
    if ($rawBytes === '' || strlen($rawBytes) > 2621440 || !function_exists('app_config') || !function_exists('call_gemini_free_cascade')) {
        return ['approved' => false, 'scene_type' => 'other', 'reason' => 'unavailable'];
    }
    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    if ($apiKey === '' || !function_exists('curl_init')) {
        return ['approved' => false, 'scene_type' => 'other', 'reason' => 'no_api_key'];
    }
    $model = trim((string)($cfg['gemini_model'] ?? 'gemini-4-hydrogen'));
    if ($model === '' || !preg_match('/^[a-zA-Z0-9._\-]+$/', $model)) {
        $model = 'gemini-4-hydrogen';
    }
    $prompt = "You are a STRICT visual quality gatekeeper for VIST (an Indonesian travel & hospitality directory).\n"
        . "Evaluate whether this image is an authentic, aesthetic INDOOR or OUTDOOR photograph of the place/venue described below:\n"
        . "- Target Place/Venue: {$venueLabel}\n"
        . "- Category: {$category}\n\n"
        . "MANDATORY REJECTION RULES (set approved=false IMMEDIATELY if ANY apply):\n"
        . "1. Portrait, headshot, or close-up of a politician, government official, caleg, person wearing a peci/suit, or random person/dancer face.\n"
        . "2. Any map (administrative map, language map, locator map), chart, diagram, flag, coat of arms, emblem, or logo.\n"
        . "3. Any government office building (kantor wali kota, kantor kecamatan, balai kota, DPRD), random highway/toll road traffic, or messy street powerlines.\n"
        . "4. Any mobile app screenshot, webpage UI capture, promotional poster with big text/prices, or heavily watermarked stock image.\n\n"
        . "APPROVAL RULES (set approved=true ONLY if):\n"
        . "- It is a clean, real-world, attractive photograph of an actual INDOOR space (e.g., hotel room, suite, lobby, aquarium tunnel, indoor attraction, restaurant interior) OR OUTDOOR place (e.g., hotel facade, swimming pool, resort exterior, attraction entrance, scenic recreation grounds) that clearly fits the target venue/category.\n"
        . 'Respond ONLY with valid JSON: {"approved": true, "scene_type": "indoor", "reason": "short reason"} (scene_type must be "indoor", "outdoor", or "other").';
    $payload = [
        'contents' => [[
            'parts' => [
                ['text' => $prompt],
                ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($rawBytes)]],
            ],
        ]],
        'generationConfig' => [
            'temperature' => 0.1,
            'maxOutputTokens' => 160,
            'responseMimeType' => 'application/json',
        ],
    ];
    $validator = static fn($obj): bool => is_array($obj) && isset($obj['approved']) && is_bool($obj['approved']);
    $res = call_gemini_free_cascade($apiKey, $model, $payload, microtime(true) + 7.5, 6, $validator);
    $parsed = !empty($res['parsed']) && is_array($res['parsed']) ? $res['parsed'] : null;
    if (!$parsed) {
        return ['approved' => false, 'scene_type' => 'other', 'reason' => 'gemini_parse_fail'];
    }
    $scene = strtolower(trim((string)($parsed['scene_type'] ?? 'other')));
    if (!in_array($scene, ['indoor', 'outdoor'], true)) {
        $scene = 'other';
    }
    $ok = !empty($parsed['approved']) && in_array($scene, ['indoor', 'outdoor'], true);
    return [
        'approved' => $ok,
        'scene_type' => $scene,
        'reason' => mb_substr(trim((string)($parsed['reason'] ?? '')), 0, 120),
    ];
}

function affiliate_download_verified_venue_image(string $imgUrl, string $venueLabel, string $category = '', bool $requireGeminiVision = true): array {
    $url = trim($imgUrl);
    if (affiliate_is_blocked_photo_url($url) || !is_public_external_url($url) || !function_exists('curl_init') || !function_exists('imagecreatefromstring')) {
        return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
    }
    $maxBytes = 4 * 1024 * 1024;
    $buf = '';
    $imgHost = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    $referer = 'https://' . $imgHost . '/';
    if (str_contains($imgHost, 'tiket')) {
        $referer = 'https://www.tiket.com/';
    } elseif (str_contains($imgHost, 'traveloka')) {
        $referer = 'https://www.traveloka.com/';
    } elseif (str_contains($imgHost, 'blibli') || str_contains($imgHost, 'static-src')) {
        $referer = 'https://www.blibli.com/';
    }
    $currentUrl = $url;
    $code = 0;
    for ($hop = 0; $hop < 4; $hop++) {
        $ips = resolve_public_external_host_ips($currentUrl);
        if (empty($ips)) {
            return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
        }
        $hopHost = strtolower((string)(parse_url($currentUrl, PHP_URL_HOST) ?? ''));
        $buf = '';
        $nextLoc = '';
        $ch = curl_init($currentUrl);
        if (!$ch) {
            return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
        }
        if (function_exists('pq_curl_harden')) {
            pq_curl_harden($ch);
        }
        $imgOpts = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_REFERER => $referer,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER => ['Accept: image/jpeg,image/png,image/webp,*/*;q=0.8'],
            CURLOPT_HEADERFUNCTION => static function ($chHandle, string $headerLine) use (&$nextLoc): int {
                if (stripos($headerLine, 'location:') === 0) {
                    $nextLoc = trim(substr($headerLine, 9));
                }
                return strlen($headerLine);
            },
            CURLOPT_WRITEFUNCTION => static function ($chHandle, string $chunk) use (&$buf, $maxBytes): int {
                $len = strlen($chunk);
                if (strlen($buf) + $len > $maxBytes) {
                    return 0;
                }
                $buf .= $chunk;
                return $len;
            },
        ];
        if (defined('CURLOPT_RESOLVE') && $hopHost !== '' && !filter_var($hopHost, FILTER_VALIDATE_IP)) {
            $imgOpts[CURLOPT_RESOLVE] = [$hopHost . ':443:' . $ips[0]];
        }
        curl_setopt_array($ch, $imgOpts);
        @curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (in_array($code, [301, 302, 303, 307, 308], true) && $nextLoc !== '') {
            $safeNext = resolve_safe_redirect_url($currentUrl, $nextLoc);
            if ($safeNext === null || affiliate_is_blocked_photo_url($safeNext)) {
                return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
            }
            $currentUrl = $safeNext;
            continue;
        }
        break;
    }
    if ($code < 200 || $code >= 400 || strlen($buf) < 6000) {
        return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
    }
    $info = @getimagesizefromstring($buf);
    $iw = (int)($info[0] ?? 0);
    $ih = (int)($info[1] ?? 0);
    $detMime = is_array($info) ? strtolower((string)($info['mime'] ?? '')) : '';
    if (!is_array($info) || $iw < 420 || $ih < 260 || !in_array($detMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
    }
    // Reject tall vertical portrait headshots unless from partner page needing crop
    if ($requireGeminiVision && $ih > ($iw * 1.15)) {
        return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
    }

    $sceneType = 'outdoor';
    if ($requireGeminiVision) {
        $vRes = affiliate_gemini_verify_venue_photo($buf, $detMime, $venueLabel, $category);
        if (empty($vRes['approved'])) {
            return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
        }
        $sceneType = (string)($vRes['scene_type'] ?? 'outdoor');
    }

    $img = @imagecreatefromstring($buf);
    if (!$img) {
        return ['ok' => false, 'path' => '', 'scene_type' => 'other'];
    }
    $saved = affiliate_save_gd_webp($img, true, null);
    imagedestroy($img);
    return ['ok' => $saved !== '', 'path' => $saved, 'scene_type' => $sceneType];
}

function affiliate_google_images_official_search(string $query, int $limit = 14): array {
    $q = trim($query);
    if ($q === '' || !function_exists('curl_init')) {
        return [];
    }
    $found = [];
    $pushCand = static function (string $u) use (&$found, $limit): void {
        $u = trim(html_entity_decode(stripslashes($u), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $u = preg_replace('/\\\\u003d/i', '=', $u) ?? $u;
        $u = preg_replace('/\\\\u0026/i', '&', $u) ?? $u;
        if (affiliate_is_blocked_photo_url($u) || !is_public_external_url($u)) {
            return;
        }
        if (!in_array($u, $found, true) && count($found) < $limit) {
            $found[] = $u;
        }
    };

    // 1. Bing Images Photo-Only Wide Search (server-rendered JSON, photo-only filter, landscape filter)
    $bUrl = 'https://www.bing.com/images/search?q=' . rawurlencode($q) . '&qft=+filterui:imagesize-large+filterui:photo-photo+filterui:aspect-wide&form=IRFLTR';
    $bIps = resolve_public_external_host_ips($bUrl);
    if (!empty($bIps)) {
        $ch = curl_init($bUrl);
        if ($ch) {
            if (function_exists('pq_curl_harden')) {
                pq_curl_harden($ch);
            }
            $html = '';
            $maxBytes = 700 * 1024;
            $opts = [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                CURLOPT_HTTPHEADER => [
                    'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8',
                ],
                CURLOPT_WRITEFUNCTION => static function ($h, string $chunk) use (&$html, $maxBytes): int {
                    $len = strlen($chunk);
                    if (strlen($html) + $len > $maxBytes) {
                        return 0;
                    }
                    $html .= $chunk;
                    return $len;
                },
            ];
            if (defined('CURLOPT_RESOLVE')) {
                $opts[CURLOPT_RESOLVE] = ['www.bing.com:443:' . $bIps[0]];
            }
            curl_setopt_array($ch, $opts);
            @curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code >= 200 && $code < 400 && $html !== '') {
                if (preg_match_all('/murl&quot;:&quot;(https:\/\/[^&]+?)&quot;/i', $html, $bm)) {
                    foreach (array_slice($bm[1], 0, 24) as $bu) {
                        $pushCand($bu);
                    }
                }
                if (count($found) < $limit && preg_match_all('/"murl":"(https:\\\\?\/\\\\?\/[^"]+)"/i', $html, $bm2)) {
                    foreach (array_slice($bm2[1], 0, 24) as $bu) {
                        $pushCand(str_replace('\\/', '/', $bu));
                    }
                }
            }
        }
    }

    // 2. Google Images Photo-Only Wide Search (with explicit negative filters against maps/politicians)
    if (count($found) < $limit) {
        $gQuery = $q . ' -peta -map -walikota -bupati -caleg -profil -logo';
        $gUrl = 'https://www.google.com/search?tbm=isch&tbs=itp:photo,iar:w&hl=id&safe=active&q=' . rawurlencode($gQuery);
        $ips = resolve_public_external_host_ips($gUrl);
        if (!empty($ips)) {
            $ch = curl_init($gUrl);
            if ($ch) {
                if (function_exists('pq_curl_harden')) {
                    pq_curl_harden($ch);
                }
                $html = '';
                $maxBytes = 700 * 1024;
                $opts = [
                    CURLOPT_RETURNTRANSFER => false,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 5,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    CURLOPT_HTTPHEADER => [
                        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                        'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8',
                    ],
                    CURLOPT_WRITEFUNCTION => static function ($h, string $chunk) use (&$html, $maxBytes): int {
                        $len = strlen($chunk);
                        if (strlen($html) + $len > $maxBytes) {
                            return 0;
                        }
                        $html .= $chunk;
                        return $len;
                    },
                ];
                if (defined('CURLOPT_RESOLVE')) {
                    $opts[CURLOPT_RESOLVE] = ['www.google.com:443:' . $ips[0]];
                }
                curl_setopt_array($ch, $opts);
                @curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($code >= 200 && $code < 400 && $html !== '') {
                    if (preg_match_all('/\["(https:\/\/[^"\\\\]+?\.(?:jpg|jpeg|png|webp)(?:[^"\\\\]{0,220})?)",\s*(\d{3,4}),\s*(\d{3,4})\]/i', $html, $gm, PREG_SET_ORDER)) {
                        foreach ($gm as $row) {
                            $w = (int)($row[3] ?? 0);
                            $h = (int)($row[2] ?? 0);
                            if ($w >= 500 && $h >= 320 && $w >= $h) {
                                $pushCand((string)$row[1]);
                            }
                        }
                    }
                    if (count($found) < $limit && preg_match_all('/imgurl=(https%3A%2F%2F[^&"\']+)/i', $html, $im)) {
                        foreach (array_slice($im[1], 0, 20) as $encU) {
                            $pushCand(rawurldecode($encU));
                        }
                    }
                }
            }
        }
    }

    // 3. Openverse Public API (strictly photograph-only, wide landscape, zero maps/politicians)
    if (count($found) < 6) {
        $ovUrl = 'https://api.openverse.org/v1/images/?q=' . rawurlencode($q) . '&category=photograph&aspect_ratio=wide&page_size=12';
        $ovIps = resolve_public_external_host_ips($ovUrl);
        if (!empty($ovIps)) {
            $ch = curl_init($ovUrl);
            if ($ch) {
                if (function_exists('pq_curl_harden')) {
                    pq_curl_harden($ch);
                }
                $opts = [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT => 5,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_USERAGENT => 'VIST-Indonesia-Directory/10.100 (https://vist.my.id)',
                ];
                if (defined('CURLOPT_RESOLVE')) {
                    $opts[CURLOPT_RESOLVE] = ['api.openverse.org:443:' . $ovIps[0]];
                }
                curl_setopt_array($ch, $opts);
                $rawJson = @curl_exec($ch);
                curl_close($ch);
                if (is_string($rawJson) && $rawJson !== '') {
                    $j = json_decode($rawJson, true);
                    $items = is_array($j['results'] ?? null) ? $j['results'] : [];
                    foreach ($items as $it) {
                        $w = (int)($it['width'] ?? 0);
                        $h = (int)($it['height'] ?? 0);
                        if ($w >= 500 && $h >= 320 && $w >= $h) {
                            $pushCand((string)($it['url'] ?? ''));
                        }
                    }
                }
            }
        }
    }

    return $found;
}

function affiliate_fetch_gallery_smart(string $url, string $titleHint = '', string $partnerName = '', string $city = '', string $existingLocalPath = '', int $targetCount = 5, string $category = ''): array {
    if (function_exists('set_time_limit')) {
        @set_time_limit(25);
    }
    $deadline = microtime(true) + 16.0;
    $targetCount = max(1, min(6, $targetCount));
    $indoorPhotos = [];
    $outdoorPhotos = [];
    $seenUrls = [];

    $pCtx = $url !== '' ? fetch_affiliate_page_context($url) : [];
    $resolvedTitle = $titleHint !== '' ? $titleHint : (string)($pCtx['title'] ?? $pCtx['url_product'] ?? '');
    $resolvedCity = $city !== '' ? $city : (string)($pCtx['url_city'] ?? '');
    $resolvedCat = $category !== '' ? $category : detect_affiliate_category($url, $resolvedTitle, '', $resolvedCity, 'wisata');
    $qPack = affiliate_build_indoor_outdoor_queries($url, $resolvedTitle, $partnerName, $resolvedCity, $resolvedCat);
    $venueLabel = (string)$qPack['venue_label'];

    $totalSaved = static function () use (&$indoorPhotos, &$outdoorPhotos): int {
        return count($indoorPhotos) + count($outdoorPhotos);
    };

    // 1. Direct photos from the affiliate page itself (verified via Gemini Vision)
    $pageCands = !empty($pCtx['image_candidates']) && is_array($pCtx['image_candidates'])
        ? $pCtx['image_candidates']
        : (!empty($pCtx['image_url']) ? [(string)$pCtx['image_url']] : []);
    if (!empty($pageCands)) {
        $ranked = affiliate_gemini_select_best_photo($pageCands, $url, $resolvedTitle, $partnerName, (string)($pCtx['snippet'] ?? ''));
        foreach (array_slice($ranked, 0, 8) as $candUrl) {
            if ($totalSaved() >= $targetCount || microtime(true) >= $deadline) {
                break;
            }
            if (isset($seenUrls[$candUrl])) {
                continue;
            }
            $seenUrls[$candUrl] = true;
            $dl = affiliate_download_verified_venue_image((string)$candUrl, $venueLabel, $resolvedCat, true);
            if (!empty($dl['ok']) && $dl['path'] !== '') {
                if (($dl['scene_type'] ?? '') === 'indoor') {
                    $indoorPhotos[] = $dl['path'];
                } else {
                    $outdoorPhotos[] = $dl['path'];
                }
            }
        }
    }

    // 2. Harvest balanced INDOOR & OUTDOOR verified venue photos from Bing/Google/Openverse
    $searchPairs = [
        ['scene' => 'indoor', 'query' => (string)$qPack['indoor'], 'goal' => 3],
        ['scene' => 'outdoor', 'query' => (string)$qPack['outdoor'], 'goal' => 3],
    ];
    foreach ($searchPairs as $sp) {
        if ($totalSaved() >= $targetCount || microtime(true) >= $deadline) {
            break;
        }
        $cands = affiliate_google_images_official_search($sp['query'], 12);
        if (empty($cands)) {
            continue;
        }
        $cands = affiliate_gemini_select_best_photo($cands, $url, $venueLabel . ' (' . $sp['scene'] . ')', $partnerName, 'Clean ' . $sp['scene'] . ' venue photograph');
        $tries = 0;
        foreach ($cands as $cUrl) {
            if ($totalSaved() >= $targetCount || $tries >= 6 || microtime(true) >= $deadline) {
                break;
            }
            if ($sp['scene'] === 'indoor' && count($indoorPhotos) >= $sp['goal'] && count($outdoorPhotos) < 2) {
                break;
            }
            if ($sp['scene'] === 'outdoor' && count($outdoorPhotos) >= $sp['goal'] && count($indoorPhotos) < 2) {
                break;
            }
            if (isset($seenUrls[$cUrl])) {
                continue;
            }
            $seenUrls[$cUrl] = true;
            $tries++;
            $dl = affiliate_download_verified_venue_image((string)$cUrl, $venueLabel, $resolvedCat, true);
            if (!empty($dl['ok']) && $dl['path'] !== '') {
                if (($dl['scene_type'] ?? '') === 'indoor') {
                    $indoorPhotos[] = $dl['path'];
                } else {
                    $outdoorPhotos[] = $dl['path'];
                }
            }
        }
    }

    // Interleave outdoor & indoor photos cleanly for Harmonica Mode (outdoor -> indoor -> outdoor -> indoor -> ...)
    $merged = [];
    $maxLen = max(count($outdoorPhotos), count($indoorPhotos));
    for ($i = 0; $i < $maxLen; $i++) {
        if (isset($outdoorPhotos[$i])) {
            $merged[] = $outdoorPhotos[$i];
        }
        if (isset($indoorPhotos[$i])) {
            $merged[] = $indoorPhotos[$i];
        }
    }
    $merged = array_slice($merged, 0, $targetCount);

    // Final safety fallback: if existing local image is already a clean verified photo (e.g. THE SAND), keep it
    if (empty($merged) && $existingLocalPath !== '') {
        $extracted = affiliate_extract_clean_photo_from_local($existingLocalPath);
        if ($extracted !== '') {
            $merged[] = $extracted;
        }
    }

    return [
        'primary' => $merged[0] ?? '',
        'gallery' => $merged,
        'indoor_count' => count($indoorPhotos),
        'outdoor_count' => count($outdoorPhotos),
    ];
}

function affiliate_fetch_photo_smart(string $url, string $titleHint = '', string $partnerName = '', string $existingLocalPath = ''): string {
    $res = affiliate_fetch_gallery_smart($url, $titleHint, $partnerName, '', $existingLocalPath, 1);
    return (string)($res['primary'] ?? '');
}

function affiliate_v2_verified_ids_file(): string {
    $dir = dirname(__DIR__) . '/storage/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir . '/aff_v2_indoor_outdoor_verified.json';
}

function affiliate_v2_is_verified(int $offerId): bool {
    if ($offerId <= 0) {
        return false;
    }
    $f = affiliate_v2_verified_ids_file();
    if (!is_file($f)) {
        return false;
    }
    $j = json_decode((string)@file_get_contents($f), true);
    return is_array($j) && !empty($j[(string)$offerId]);
}

function affiliate_v2_mark_verified(int $offerId, int $indoorCount = 0, int $outdoorCount = 0): void {
    if ($offerId <= 0) {
        return;
    }
    $f = affiliate_v2_verified_ids_file();
    $j = is_file($f) ? json_decode((string)@file_get_contents($f), true) : [];
    if (!is_array($j)) {
        $j = [];
    }
    $j[(string)$offerId] = ['ts' => time(), 'indoor' => $indoorCount, 'outdoor' => $outdoorCount];
    @file_put_contents($f, json_encode($j, JSON_UNESCAPED_SLASHES));
}

function affiliate_local_image_needs_upgrade(string $localRelPath): bool {
    $safe = affiliate_safe_image_path($localRelPath);
    if ($safe === '' || !str_starts_with($safe, '/uploads/affiliates/')) {
        return true;
    }
    $baseDir = realpath(dirname(__DIR__) . '/public_html/uploads/affiliates');
    $full = realpath(dirname(__DIR__) . '/public_html' . $safe);
    if (!$baseDir || !$full || !str_starts_with($full, $baseDir) || !is_file($full)) {
        return true;
    }
    $info = @getimagesize($full);
    if (!is_array($info)) {
        return true;
    }
    $w = (int)($info[0] ?? 0);
    $h = (int)($info[1] ?? 0);
    if ($w < 480 || $h < 280) {
        return true;
    }
    $ratio = $w / max(1, $h);
    return ($ratio < 1.35 || $ratio > 1.85);
}

function affiliate_delete_gallery_images(array $paths, array $keep = []): void {
    foreach ($paths as $path) {
        if (is_string($path) && $path !== '' && !in_array($path, $keep, true)) {
            affiliate_delete_local_image($path);
        }
    }
}

function affiliate_upgrade_online_offers(PDO $pdo, int $maxPerRun = 2, bool $forceAll = false): array {
    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }
    ensure_affiliates_table($pdo);
    $rows = $pdo->query('SELECT id, partner_name, category, title, target_city, affiliate_url, image_url, gallery_images, has_image_text FROM affiliate_offers ORDER BY id DESC LIMIT 100')->fetchAll();
    $checked = 0;
    $upgraded = 0;
    $skipped = 0;
    foreach ($rows as $row) {
        if ($upgraded >= $maxPerRun) {
            break;
        }
        $checked++;
        $id = (int)($row['id'] ?? 0);
        $url = trim((string)($row['affiliate_url'] ?? ''));
        $curImg = trim((string)($row['image_url'] ?? ''));
        $curGal = affiliate_parse_gallery_images($row);
        $isPoster = !empty($row['has_image_text']);
        $isV2 = affiliate_v2_is_verified($id);
        $needsPhoto = !$isV2 || $isPoster || affiliate_local_image_needs_upgrade($curImg) || count($curGal) < 5;
        if (!$forceAll && !$needsPhoto) {
            $skipped++;
            continue;
        }
        $galRes = affiliate_fetch_gallery_smart(
            $url,
            (string)($row['title'] ?? ''),
            (string)($row['partner_name'] ?? ''),
            (string)($row['target_city'] ?? ''),
            '',
            5,
            (string)($row['category'] ?? '')
        );
        $newPrimary = (string)($galRes['primary'] ?? '');
        $newGal = is_array($galRes['gallery'] ?? null) ? $galRes['gallery'] : [];
        if ($newPrimary !== '') {
            $galJson = json_encode($newGal, JSON_UNESCAPED_SLASHES);
            $pdo->prepare('UPDATE affiliate_offers SET image_url = ?, gallery_images = ?, has_image_text = 0 WHERE id = ?')->execute([$newPrimary, $galJson ?: '[]', $id]);
            affiliate_delete_gallery_images($curGal, $newGal);
            affiliate_v2_mark_verified($id, (int)($galRes['indoor_count'] ?? 0), (int)($galRes['outdoor_count'] ?? 0));
            $upgraded++;
        }
    }
    return ['checked' => $checked, 'upgraded' => $upgraded, 'skipped' => $skipped, 'remaining' => max(0, count($rows) - $checked)];
}

function affiliate_auto_heal_online_once(PDO $pdo, array $offers): array {
    $lockDir = dirname(__DIR__) . '/storage/cache';
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0755, true);
    }
    $lockFile = $lockDir . '/aff_photo_heal_v2.lock';
    $lastRun = is_file($lockFile) ? (int)@filemtime($lockFile) : 0;
    if ($lastRun > 0 && (time() - $lastRun) < 45) {
        return $offers;
    }
    foreach ($offers as $idx => $ao) {
        $id = (int)($ao['id'] ?? 0);
        $curImg = trim((string)($ao['image_url'] ?? ''));
        $curGal = affiliate_parse_gallery_images($ao);
        $isPoster = !empty($ao['has_image_text']);
        if (affiliate_v2_is_verified($id) && !$isPoster && !affiliate_local_image_needs_upgrade($curImg) && count($curGal) >= 5) {
            continue;
        }
        @file_put_contents($lockFile, (string)time());
        $url = trim((string)($ao['affiliate_url'] ?? ''));
        $galRes = affiliate_fetch_gallery_smart(
            $url,
            (string)($ao['title'] ?? ''),
            (string)($ao['partner_name'] ?? ''),
            (string)($ao['target_city'] ?? ''),
            '',
            5,
            (string)($ao['category'] ?? '')
        );
        $newPrimary = (string)($galRes['primary'] ?? '');
        $newGal = is_array($galRes['gallery'] ?? null) ? $galRes['gallery'] : [];
        if ($newPrimary !== '' && $id > 0) {
            try {
                $galJson = json_encode($newGal, JSON_UNESCAPED_SLASHES) ?: '[]';
                $pdo->prepare('UPDATE affiliate_offers SET image_url = ?, gallery_images = ?, has_image_text = 0 WHERE id = ?')->execute([$newPrimary, $galJson, $id]);
                affiliate_delete_gallery_images($curGal, $newGal);
                affiliate_v2_mark_verified($id, (int)($galRes['indoor_count'] ?? 0), (int)($galRes['outdoor_count'] ?? 0));
                $offers[$idx]['image_url'] = $newPrimary;
                $offers[$idx]['gallery_images'] = $galJson;
                $offers[$idx]['has_image_text'] = 0;
            } catch (Throwable $e) {
            }
        }
        break;
    }
    return $offers;
}

function affiliate_is_poster_mode(array $ao): bool {
    $img = affiliate_smart_image_for_offer($ao);
    if ($img === '' || !str_starts_with($img, '/uploads/affiliates/')) {
        return false;
    }
    if (!empty($ao['has_image_text'])) {
        return true;
    }
    return trim((string)($ao['title'] ?? '')) === '' && trim((string)($ao['subtitle'] ?? '')) === '';
}

function affiliate_prepare_gemini_inline_image(string $previewDataUrl = '', string $localRelPath = ''): ?array {
    $rawBytes = '';
    $mime = '';
    $trimmed = trim($previewDataUrl);
    if ($trimmed !== '' && preg_match('#^data:image/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+/=\r\n]+)$#i', $trimmed, $m)) {
        $dec = base64_decode($m[2], true);
        if (is_string($dec) && strlen($dec) >= 64 && strlen($dec) <= 2621440) {
            $info = @getimagesizefromstring($dec);
            $detMime = is_array($info) ? strtolower((string)($info['mime'] ?? '')) : '';
            if (in_array($detMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $rawBytes = $dec;
                $mime = $detMime;
            }
        }
    }
    if ($rawBytes === '' && $localRelPath !== '') {
        $safeRel = affiliate_safe_image_path($localRelPath);
        if ($safeRel !== '' && str_starts_with($safeRel, '/uploads/affiliates/')) {
            $baseDir = realpath(dirname(__DIR__) . '/public_html/uploads/affiliates');
            $full = realpath(dirname(__DIR__) . '/public_html' . $safeRel);
            if ($baseDir && $full && str_starts_with($full, $baseDir) && is_file($full)) {
                $sz = @filesize($full);
                if (is_int($sz) && $sz >= 64 && $sz <= 2621440) {
                    $fileBytes = @file_get_contents($full);
                    if (is_string($fileBytes) && $fileBytes !== '') {
                        $info = @getimagesizefromstring($fileBytes);
                        $detMime = is_array($info) ? strtolower((string)($info['mime'] ?? '')) : '';
                        if (in_array($detMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                            $rawBytes = $fileBytes;
                            $mime = $detMime;
                        }
                    }
                }
            }
        }
    }
    if ($rawBytes === '' || $mime === '') {
        return null;
    }
    return [
        'mime_type' => $mime,
        'data' => base64_encode($rawBytes),
    ];
}

function gemini_generate_affiliate_copy(string $url, string $category, string $partnerName, string $hint = '', string $imagePreviewB64 = '', string $existingImageUrl = '', string $sourceImageUrl = ''): array {
    if (function_exists('set_time_limit')) {
        @set_time_limit(45);
    }
    $validUrl = validate_affiliate_url($url);
    if ($validUrl === null) {
        return ['ok' => false, 'error' => 'Pastikan tautan partner valid dan diawali https://'];
    }

    $pageCtx = fetch_affiliate_page_context($validUrl);
    $detectedPartner = detect_affiliate_partner((string)($pageCtx['final_url'] ?: $validUrl), $partnerName);
    if ($partnerName === '' || in_array(strtolower($partnerName), ['auto', 'otomatis', 'partner resmi', 'blibli tiket'], true)) {
        $partnerName = $detectedPartner;
    }
    $autoCat = detect_affiliate_category(
        $validUrl . ' ' . (string)($pageCtx['final_url'] ?? ''),
        (string)($pageCtx['title'] ?: $pageCtx['url_product'] ?: ''),
        (string)($pageCtx['description'] ?? ''),
        $hint,
        $category
    );
    if ($category === '' || $category === 'auto' || in_array($autoCat, ['bus', 'pesawat', 'kereta', 'sewa-mobil', 'hotel', 'atraksi', 'keperluan-hunian', 'kerajinan', 'oleh-oleh', 'kuliner'], true)) {
        $category = $autoCat;
    }
    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    $model = trim((string)($cfg['gemini_model'] ?? 'gemini-4-hydrogen'));
    if ($model === '' || !preg_match('/^[a-zA-Z0-9._\-]+$/', $model)) {
        $model = 'gemini-4-hydrogen';
    }

    $safeExistingImg = affiliate_safe_image_path($existingImageUrl);
    $pastedSrcImg = trim($sourceImageUrl);
    $cachedImg = $safeExistingImg;
    if ($cachedImg === '' && $pastedSrcImg !== '' && str_starts_with($pastedSrcImg, 'https://')) {
        $cachedImg = affiliate_download_image($pastedSrcImg);
    }
    $cachedGallery = [];
    if ($cachedImg !== '') {
        $cachedGallery[] = $cachedImg;
    }
    if (count($cachedGallery) < 5) {
        $galBundle = affiliate_fetch_gallery_smart(
            $validUrl,
            (string)($pageCtx['title'] ?: $pageCtx['url_product'] ?: $hint),
            $partnerName,
            (string)($hint !== '' ? $hint : ($pageCtx['url_city'] ?? '')),
            $cachedImg,
            5
        );
        foreach (($galBundle['gallery'] ?? []) as $gp) {
            if (is_string($gp) && $gp !== '' && !in_array($gp, $cachedGallery, true)) {
                $cachedGallery[] = $gp;
            }
        }
        if ($cachedImg === '' && !empty($cachedGallery)) {
            $cachedImg = $cachedGallery[0];
        }
    }
    $inlineImg = affiliate_prepare_gemini_inline_image($imagePreviewB64, $cachedImg);
    if ($apiKey === '' || !function_exists('curl_init')) {
        $fb = fallback_affiliate_copy($validUrl, $category, $partnerName, $hint, $pageCtx);
        $fb['image_url'] = $cachedImg;
        $fb['gallery_images'] = $cachedGallery;
        $fb['source_image_url'] = (string)($pageCtx['image_url'] ?? '');
        $fb['detected_category'] = $category;
        $fb['detected_partner'] = $partnerName;
        $fb['notice'] = 'Gemini API Key belum diisi - menggunakan draft pintar otomatis' . ($cachedImg !== '' ? ' beserta foto produk asli.' : '.');
        return $fb;
    }

    $catLabel = affiliate_category_label($category);
    $isFood = in_array($category, ['oleh-oleh', 'kuliner'], true);
    $isCraft = ($category === 'kerajinan');
    $isLiving = ($category === 'keperluan-hunian');
    $domainGuide = $isFood
        ? "GAYA KULINER & OLEH-OLEH: Sebutkan nama makanan/merek asli, karakter rasa atau tekstur khas daerahnya, lalu tekankan kepraktisan dipesan/dikirim lewat {$partnerName} untuk buah tangan."
        : ($isCraft
            ? "GAYA WASTRA & KERAJINAN DAERAH: Sebutkan jenis dan motif/bahan khas daerahnya, lalu jelaskan nilai elegannya untuk koleksi atau hadiah melalui {$partnerName}."
            : ($isLiving
                ? "GAYA PERLENGKAPAN KOS & APARTEMEN: Sebutkan nama produk/merek asli dan manfaat praktisnya (hemat ruang, hemat daya, mudah dipakai sehari-hari) bagi penghuni kos atau apartemen lewat {$partnerName}."
                : "GAYA PERJALANAN & ATRAKSI: Sebutkan produk/destinasi/rute asli dan nilai nyatanya (jadwal jelas, akses mudah, transaksi aman di {$partnerName}) untuk melengkapi rencana menginap."));

    $contextBlock = "- URL Awal: {$validUrl}\n"
        . "- URL Tujuan Akhir: {$pageCtx['final_url']}\n"
        . ($pageCtx['url_product'] !== '' ? "- Nama Produk dari URL: {$pageCtx['url_product']}\n" : '')
        . ($pageCtx['url_merchant'] !== '' ? "- Toko/Brand dari URL: {$pageCtx['url_merchant']}\n" : '')
        . ($pageCtx['title'] !== '' ? "- Judul Halaman Asli: {$pageCtx['title']}\n" : '')
        . ($pageCtx['description'] !== '' ? "- Deskripsi Halaman: {$pageCtx['description']}\n" : '')
        . ($pageCtx['headings'] !== '' ? "- Tajuk Utama: {$pageCtx['headings']}\n" : '')
        . ($pageCtx['structured'] !== '' ? "- Data Produk Terstruktur: {$pageCtx['structured']}\n" : '')
        . ($pageCtx['price_hint'] !== '' ? "- Referensi Harga: {$pageCtx['price_hint']}\n" : '')
        . ($pageCtx['snippet'] !== '' ? "- Cuplikan Isi: {$pageCtx['snippet']}\n" : '');

    $prompt = "Kamu adalah Senior Editorial Copywriter untuk VIST (Kunjungi Indonesiaku / vist.my.id), direktori penginapan, wisata, dan oleh-oleh khas Indonesia.\n"
        . "STANDAR COPYWRITING INDUSTRI (WAJIB DIPATUHI):\n"
        . "1. ADAPTIF & SPESIFIK: Sesuaikan gaya bahasa dengan produk asli dari tautan. Wajib sebutkan nama produk, merek, rasa, atau destinasi nyatanya. Dilarang mengarang diskon/harga yang tidak ada di data.\n"
        . "2. PANJANG PAS STANDAR INDUSTRI (TIDAK PENDEK, TIDAK PANJANG):\n"
        . "   - title: WAJIB antara 42 hingga 68 karakter (6-10 kata, pas 2 baris rapi di kartu mobile, tanpa huruf kapital semua, tanpa clickbait berlebihan).\n"
        . "   - subtitle: WAJIB antara 135 hingga 175 karakter (tepat 2 kalimat utuh & natural seperti Traveloka/Booking/Blibli: kalimat 1 menjelaskan keunikan/manfaat nyata produk, kalimat 2 menjelaskan kepraktisan pesan atau kecocokannya untuk perjalanan/hunian).\n"
        . "   - badge_text: 16 hingga 30 karakter (format: {$partnerName} · Kategori/Kota).\n"
        . "   - cta_label: 12 hingga 22 karakter (2-3 kata ajakan klik aktif, contoh: Beli Oleh-Oleh, Cek Tiket Wisata).\n"
        . "3. BAHASA MANUSIAWI & BEBAS JARGON: Gunakan bahasa Indonesia alami yang hangat, sopan, meyakinkan, tanpa jargon teknis.\n"
        . $domainGuide . "\n\n"
        . "Data Partner:\n"
        . "- Nama Partner: {$partnerName}\n"
        . "- Kategori: {$catLabel}\n"
        . "- Catatan/Kota: " . ($hint !== '' ? $hint : ($pageCtx['url_city'] !== '' ? $pageCtx['url_city'] : 'Deteksi otomatis dari produk')) . "\n"
        . $contextBlock . "\n"
        . ($inlineImg !== null
            ? "4. ANALISIS VISUAL GAMBAR (WAJIB DIPATUHI): Periksa gambar yang dilampirkan. Jika gambar tersebut adalah banner/poster promo yang SUDAH MENGANDUNG TEKS promosi/headline/harga/keterangan yang jelas terbaca (bukan sekadar logo kecil), maka WAJIB set has_image_text menjadi true, KOSONGKAN title (string kosong) dan subtitle (string kosong), lalu tulis cta_label (2-4 kata ajakan klik yang SANGAT relevan dengan isi gambar, contoh: Cek Tiket Pesawat, Ambil Promo Hotel, Beli Bakpia Sekarang). Jika gambar adalah foto produk polos tanpa teks promosi dominan, set has_image_text menjadi false dan isi title + subtitle lengkap seperti biasa.\n"
            : "4. Tidak ada gambar terlampir: set has_image_text menjadi false dan isi title + subtitle lengkap.\n")
        . "Balas HANYA satu objek JSON valid tanpa markdown dengan tepat 8 kunci:\n"
        . '{"has_image_text": false, "category": "salah satu dari: bus|pesawat|kereta|hotel|atraksi|sewa-mobil|oleh-oleh|kerajinan|keperluan-hunian|kuliner|belanja", "title": "...", "subtitle": "...", "badge_text": "...", "cta_label": "...", "target_city": "nama kota Indonesia atau string kosong", "image_url": "URL langsung https:// foto produk resmi dari halaman atau string kosong"}';

    $deadline = microtime(true) + 20.0;
    $parts = [['text' => $prompt]];
    if ($inlineImg !== null) {
        $parts[] = ['inline_data' => $inlineImg];
    }
    $stdPayload = [
        'contents' => [['parts' => $parts]],
        'generationConfig' => [
            'temperature' => 0.45,
            'maxOutputTokens' => 2048,
            'responseMimeType' => 'application/json',
        ],
    ];
    $resStd = call_gemini_free_cascade($apiKey, $model, $stdPayload, $deadline, 8, 'gemini_is_affiliate_json');
    $parsed = !empty($resStd['parsed']) ? $resStd['parsed'] : null;
    $modelUsed = (string)($resStd['model_used'] ?? '');
    $lastHttp = (int)($resStd['http_code'] ?? 0);
    $lastApiErr = (string)($resStd['error'] ?? '');

    if (!is_array($parsed)) {
        $fb = fallback_affiliate_copy($validUrl, $category, $partnerName, $hint, $pageCtx);
        $fb['image_url'] = $cachedImg;
        $fb['gallery_images'] = $cachedGallery;
        $fb['source_image_url'] = (string)($pageCtx['image_url'] ?? '');
        $fb['detected_category'] = $category;
        $fb['detected_partner'] = $partnerName;
        $reason = '';
        if ($lastHttp === 429) {
            $reason = ' (kuota gratis Gemini sedang penuh sementara)';
        } elseif (in_array($lastHttp, [401, 403], true)) {
            $reason = ' (periksa kembali Gemini API Key di config.local.php)';
        } elseif ($lastHttp > 0) {
            $reason = ' (HTTP ' . $lastHttp . ($lastApiErr !== '' ? ': ' . mb_substr($lastApiErr, 0, 60) : '') . ')';
        } elseif ($lastApiErr !== '') {
            $reason = ' (' . mb_substr($lastApiErr, 0, 60) . ')';
        }
        $fb['notice'] = 'Draft pintar otomatis disiapkan' . $reason . ($cachedImg !== '' ? ' beserta foto produk asli.' : '.');
        return $fb;
    }

    $sourceImg = (string)($pageCtx['image_url'] ?? '');
    if ($cachedImg === '' && !empty($parsed['image_url']) && is_string($parsed['image_url'])) {
        $candImg = trim($parsed['image_url']);
        if (str_starts_with($candImg, 'https://')) {
            $sourceImg = $candImg;
            $cachedImg = affiliate_download_image($candImg);
        }
    }

    $validCats = ['bus', 'pesawat', 'kereta', 'hotel', 'atraksi', 'sewa-mobil', 'oleh-oleh', 'kerajinan', 'keperluan-hunian', 'kuliner', 'belanja'];
    $aiCat = strtolower(trim((string)($parsed['category'] ?? '')));
    if ($aiCat !== '' && in_array($aiCat, $validCats, true) && ($category === 'belanja' || $category === 'auto' || $inlineImg !== null)) {
        $category = $aiCat;
        $catLabel = affiliate_category_label($category);
    }
    $hasImageText = !empty($parsed['has_image_text']) && $imagePreviewB64 !== '' && $cachedImg === '';
    $outTitle = $hasImageText ? '' : mb_substr(strip_tags(trim((string)($parsed['title'] ?? ''))), 0, 120);
    $outSub = $hasImageText ? '' : mb_substr(strip_tags(trim((string)($parsed['subtitle'] ?? ''))), 0, 210);
    $outCta = mb_substr(strip_tags(trim((string)($parsed['cta_label'] ?? 'Cek Promo'))), 0, 40);
    if ($outCta === '') {
        $outCta = 'Cek Promo';
    }
    $detectedLabel = trim((string)($pageCtx['title'] ?: $pageCtx['url_product'] ?: ''));
    $modelNote = $modelUsed !== '' ? ' (' . $modelUsed . ')' : '';
    if ($hasImageText) {
        $notice = 'Gemini AI' . $modelNote . ' mendeteksi teks pada gambar - keterangan dihilangkan otomatis, cukup tombol CTA relevan.';
        $mode = 'gemini_vision_poster';
    } elseif (!empty($pageCtx['fetched'])) {
        $notice = 'Gemini AI' . $modelNote . ' membaca halaman produk' . ($detectedLabel !== '' ? ': "' . mb_substr($detectedLabel, 0, 48) . '"' : '') . ($cachedImg !== '' ? ' + foto resmi.' : '.');
        $mode = 'gemini_link_aware';
    } else {
        $notice = 'Gemini AI' . $modelNote . ' menyusun copywriting adaptif standar industri' . ($detectedLabel !== '' ? ': "' . mb_substr($detectedLabel, 0, 48) . '"' : '') . '.';
        $mode = 'gemini_slug_aware';
    }

    return [
        'ok' => true,
        'mode' => $mode,
        'has_image_text' => $hasImageText,
        'detected_product' => $detectedLabel,
        'detected_category' => $category,
        'detected_partner' => $partnerName,
        'notice' => $notice,
        'title' => $outTitle,
        'subtitle' => $outSub,
        'badge_text' => mb_substr(strip_tags(trim((string)($parsed['badge_text'] ?? ($partnerName . ' · ' . $catLabel)))), 0, 48),
        'cta_label' => $outCta,
        'target_city' => mb_substr(strip_tags(trim((string)($parsed['target_city'] ?? ($hint !== '' ? $hint : $pageCtx['url_city'])))), 0, 75),
        'image_url' => $cachedImg,
        'gallery_images' => $cachedGallery,
        'source_image_url' => $sourceImg,
    ];
}


function affiliate_partner_domain(string $rawUrl): string {
    $rawUrl = trim($rawUrl);
    if ($rawUrl === '') {
        return '';
    }
    $candidate = function_exists('unwrap_affiliate_query_url') ? unwrap_affiliate_query_url($rawUrl) : $rawUrl;
    $host = strtolower((string)parse_url($candidate, PHP_URL_HOST));
    if ($host === '') {
        $host = strtolower((string)parse_url($rawUrl, PHP_URL_HOST));
    }
    $host = preg_replace('/^www\./i', '', $host) ?? $host;
    return $host;
}

function affiliate_category_fallback_desc(string $cat, string $partnerName, string $lang = 'id'): string {
    $isEn = ($lang === 'en');
    $p = $partnerName !== '' ? $partnerName : ($isEn ? 'our official partner' : 'partner resmi kami');
    return match ($cat) {
        'pesawat' => $isEn
            ? "Compare flight routes, schedules, and transparent fares directly on {$p}."
            : "Bandingkan rute penerbangan, jadwal, dan tarif transparan langsung di {$p}.",
        'kereta' => $isEn
            ? "Check intercity rail schedules, seat availability, and official fares on {$p}."
            : "Cek jadwal kereta antarkota, ketersediaan kursi, dan tarif resmi di {$p}.",
        'hotel' => $isEn
            ? "Explore curated stays, verified guest reviews, and flexible booking rates on {$p}."
            : "Temukan pilihan menginap terkurasi, ulasan tamu, dan tarif fleksibel di {$p}.",
        'wisata' => $isEn
            ? "Book attraction passes, local tours, and instant e-tickets through {$p}."
            : "Pesan tiket wisata, tur lokal, dan e-tiket instan melalui {$p}.",
        'oleh-oleh', 'kuliner' => $isEn
            ? "Order authentic regional treats, specialty coffee, and curated gift boxes via {$p}."
            : "Pesan makanan khas daerah, kopi nusantara, dan paket oleh-oleh resmi melalui {$p}.",
        'kerajinan' => $isEn
            ? "Discover Indonesian batik, handwoven textiles, and local artisan crafts on {$p}."
            : "Temukan batik, tenun, dan kerajinan tangan autentik perajin lokal di {$p}.",
        'keperluan-hunian' => $isEn
            ? "Browse practical room gear, bedding, and compact daily appliances on {$p}."
            : "Lengkapi perlengkapan kamar, sprei, dan alat praktis harian langsung di {$p}.",
        default => $isEn
            ? "Explore curated travel and living offers directly on {$p} with transparent pricing."
            : "Jelajahi penawaran perjalanan dan hunian terkurasi langsung di {$p} dengan harga transparan.",
    };
}



function affiliate_clean_share_noise(string $text): string {
    $t = trim(strip_tags($text));
    if ($t === '') return '';
    $t = preg_replace('/lihat\s+detailnya\s+di\s+[^\s,]+,?\s*yuk\.?/iu', '', $t) ?? $t;
    $t = preg_replace('/buka\s+link-?nya,?\s*deh\.?/iu', '', $t) ?? $t;
    $t = preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', $t) ?? $t;
    $t = preg_replace('/\s{2,}/', ' ', $t) ?? $t;
    return trim($t, " \t\n\r\0\x0B.,-");
}

function affiliate_sanitize_target_city(string $raw): string {
    $clean = affiliate_clean_share_noise($raw);
    if ($clean === '') {
        return '';
    }
    $clean = preg_replace('#https?://\S+#iu', '', $clean) ?? $clean;
    $clean = preg_replace('/\b(?:www\.)?[a-z0-9-]+\.(?:com|co\.id|id|net|org)\b/iu', '', $clean) ?? $clean;
    $clean = preg_replace('/\s{2,}/', ' ', $clean) ?? $clean;
    $clean = trim($clean, " \t\n\r\0\x0B.,-:|/");
    if ($clean === '') {
        return '';
    }
    $low = strtolower($clean);
    if (in_array($low, ['indonesia', 'nasional', 'semua', 'all', 'umum', 'nationwide'], true)) {
        return '';
    }
    if (preg_match('/\b(?:lihat|detailnya|buka|link|yuk|deh|promo|diskon|pesan|kunjungi|klik|selengkapnya|tiket\.com|traveloka|agoda|blibli|shopee|tokopedia)\b/iu', $clean)) {
        return '';
    }
    $len = function_exists('mb_strlen') ? mb_strlen($clean, 'UTF-8') : strlen($clean);
    if ($len > 34 || count(preg_split('/\s+/', $clean) ?: []) > 4) {
        return '';
    }
    return $clean;
}

function affiliate_is_transport_category(string $cat): bool {
    return in_array(strtolower(trim($cat)), ['pesawat', 'kereta', 'bus', 'sewa-mobil'], true);
}

function affiliate_distinct_offer_title(array $ao, string $lang = 'id'): string {
    $aoTitle = trim((string)($ao['title'] ?? ''));
    $aoCtaText = affiliate_consistent_cta_label($ao, $lang);
    $aoPartner = trim((string)($ao['partner_name'] ?? ''));
    if ($aoPartner === '') {
        $aoPartner = ($lang === 'en') ? 'Official Partner' : 'Partner Resmi';
    }
    if ($aoTitle !== '' && strcasecmp($aoTitle, $aoCtaText) !== 0 && strcasecmp($aoTitle, $aoCtaText . ' · ' . $aoPartner) !== 0) {
        return $aoTitle;
    }
    $rawUrl = (string)($ao['affiliate_url'] ?? '');
    if ($rawUrl !== '' && function_exists('extract_url_product_clues')) {
        $clues = extract_url_product_clues($rawUrl);
        $clueTitle = trim((string)($clues['product_hint'] ?? $clues['title'] ?? ''));
        if ($clueTitle !== '' && strlen($clueTitle) >= 4) {
            return $clueTitle;
        }
    }
    $badge = trim((string)($ao['badge_text'] ?? ''));
    $city = affiliate_sanitize_target_city((string)($ao['target_city'] ?? ''));
    if ($city !== '') {
        return $aoCtaText . ' ' . $city;
    }
    if ($badge !== '' && stripos($badge, 'partner') === false) {
        return $badge . ' · ' . $aoPartner;
    }
    $id = (int)($ao['id'] ?? 0);
    return $aoCtaText . ' · ' . $aoPartner . ($id > 0 ? ' #' . $id : '');
}


function affiliate_geo_catalog(): array {
    return [
        ['city' => 'Tangerang', 'region' => 'banten', 'lat' => -6.1783, 'lon' => 106.6319, 'kw' => ['tangerang', 'banten', 'serpong', 'bsd', 'karawaci', 'ganda sari', 'bintaro', 'alam sutera', 'cikupa', 'cilegon', 'serang', 'anyer', 'carita', 'soekarno hatta']],
        ['city' => 'Jakarta', 'region' => 'jakarta', 'lat' => -6.2088, 'lon' => 106.8456, 'kw' => ['jakarta', 'tmii', 'taman mini', 'ancol', 'dufan', 'monas', 'kemang', 'senayan', 'sudirman', 'scbd', 'pik', 'pantai indah kapuk', 'menteng', 'tebet', 'kelapa gading', 'bekasi', 'depok']],
        ['city' => 'Bogor', 'region' => 'jawa-barat', 'lat' => -6.5971, 'lon' => 106.8060, 'kw' => ['bogor', 'puncak', 'cisarua', 'sentul', 'cipanas', 'megamendung', 'taman safari', 'ciawi']],
        ['city' => 'Bandung', 'region' => 'jawa-barat', 'lat' => -6.9175, 'lon' => 107.6191, 'kw' => ['bandung', 'lembang', 'ciwidey', 'dago', 'cihampelas', 'pangalengan', 'garut', 'cirebon', 'pangandaran', 'sukabumi', 'tasikmalaya']],
        ['city' => 'Yogyakarta', 'region' => 'diy-jateng', 'lat' => -7.7956, 'lon' => 110.3695, 'kw' => ['yogyakarta', 'jogja', 'sleman', 'bantul', 'malioboro', 'gunungkidul', 'kulon progo', 'prambanan', 'borobudur', 'magelang', 'solo', 'surakarta', 'semarang', 'dieng', 'karimunjawa']],
        ['city' => 'Surabaya', 'region' => 'jawa-timur', 'lat' => -7.2575, 'lon' => 112.7521, 'kw' => ['surabaya', 'malang', 'batu', 'bromo', 'banyuwangi', 'sidoarjo', 'kediri', 'pacitan', 'blitar']],
        ['city' => 'Bali', 'region' => 'bali', 'lat' => -8.4095, 'lon' => 115.1889, 'kw' => ['bali', 'denpasar', 'kuta', 'seminyak', 'ubud', 'canggu', 'nusa dua', 'sanur', 'jimbaran', 'uluwatu', 'klungkung', 'tamansari jivva', 'wyndham tamansari', 'gianyar', 'tabanan', 'lovina', 'nusa penida']],
        ['city' => 'Lombok', 'region' => 'ntb-ntt', 'lat' => -8.6500, 'lon' => 116.3249, 'kw' => ['lombok', 'mataram', 'mandalika', 'gili', 'senggigi', 'labuan bajo', 'komodo', 'flores', 'sumba']],
        ['city' => 'Medan', 'region' => 'sumatra', 'lat' => 3.5952, 'lon' => 98.6722, 'kw' => ['medan', 'danau toba', 'berastagi', 'padang', 'bukittinggi', 'palembang', 'batam', 'bintan', 'lampung', 'pekanbaru', 'aceh', 'sabang']],
        ['city' => 'Makassar', 'region' => 'sulawesi', 'lat' => -5.1477, 'lon' => 119.4327, 'kw' => ['makassar', 'manado', 'bunaken', 'toraja', 'wakatobi', 'likupang']],
        ['city' => 'Balikpapan', 'region' => 'kalimantan', 'lat' => -1.2379, 'lon' => 116.8529, 'kw' => ['balikpapan', 'samarinda', 'banjarmasin', 'pontianak', 'derawan', 'ibu kota nusantara', 'ikn nusantara']],
    ];
}

function affiliate_resolve_geo_meta(array $ao): array {
    $effCat = affiliate_effective_category($ao);
    if (affiliate_is_transport_category($effCat)) {
        return ['scope' => 'national', 'city' => '', 'region' => 'national'];
    }
    $rawCity = affiliate_sanitize_target_city((string)($ao['target_city'] ?? ''));
    $hay = strtolower($rawCity . ' ' . affiliate_clean_share_noise((string)($ao['title'] ?? '')) . ' ' . affiliate_clean_share_noise((string)($ao['subtitle'] ?? '')) . ' ' . (string)($ao['badge_text'] ?? '') . ' ' . (string)($ao['affiliate_url'] ?? ''));
    foreach (affiliate_geo_catalog() as $g) {
        foreach ($g['kw'] as $kw) {
            if ($kw !== '' && str_contains($hay, $kw)) {
                return [
                    'scope' => 'local',
                    'city' => $rawCity !== '' ? $rawCity : $g['city'],
                    'region' => $g['region'],
                ];
            }
        }
    }
    if ($rawCity !== '') {
        return [
            'scope' => 'local',
            'city' => $rawCity,
            'region' => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $rawCity) ?: 'local'),
        ];
    }
    return ['scope' => 'national', 'city' => '', 'region' => 'national'];
}

function affiliate_balance_by_category(array $offers, int $maxItems = 24): array {
    if (count($offers) <= 1) {
        return $offers;
    }
    $priorityOrder = ['atraksi', 'wisata', 'pesawat', 'kereta', 'bus', 'sewa-mobil', 'hotel', 'belanja'];
    $buckets = [];
    foreach ($offers as $ao) {
        $cat = affiliate_effective_category($ao);
        if ($cat === 'wisata') {
            $cat = 'atraksi';
        }
        if (!isset($buckets[$cat])) {
            $buckets[$cat] = [];
        }
        $buckets[$cat][] = $ao;
    }
    $orderedKeys = [];
    foreach ($priorityOrder as $pk) {
        if (!empty($buckets[$pk])) {
            $orderedKeys[] = $pk;
        }
    }
    foreach (array_keys($buckets) as $k) {
        if (!in_array($k, $orderedKeys, true)) {
            $orderedKeys[] = $k;
        }
    }
    $result = [];
    $round = 0;
    while (true) {
        $addedInRound = false;
        foreach ($orderedKeys as $k) {
            if (isset($buckets[$k][$round])) {
                $result[] = $buckets[$k][$round];
                $addedInRound = true;
                if ($maxItems > 0 && count($result) >= $maxItems) {
                    return $result;
                }
            }
        }
        if (!$addedInRound) {
            break;
        }
        $round++;
    }
    return $result;
}

function affiliate_filter_for_context(array $offers, string $activeCityName = '', bool $strictCityOnly = false, int $maxItems = 4): array {
    $cityNeedle = strtolower(trim($activeCityName));
    $activeRegion = '';
    if ($cityNeedle !== '') {
        foreach (affiliate_geo_catalog() as $g) {
            foreach ($g['kw'] as $kw) {
                if (str_contains($cityNeedle, $kw) || str_contains($kw, $cityNeedle)) {
                    $activeRegion = $g['region'];
                    break 2;
                }
            }
        }
    }
    $localMatches = [];
    $nationalMatches = [];
    $otherLocal = [];
    foreach ($offers as $ao) {
        $geo = affiliate_resolve_geo_meta($ao);
        $isTransport = affiliate_is_transport_category(affiliate_effective_category($ao));
        if ($cityNeedle !== '') {
            $cityHit = $geo['city'] !== '' && (str_contains(strtolower($geo['city']), $cityNeedle) || str_contains($cityNeedle, strtolower($geo['city'])));
            $regionHit = $activeRegion !== '' && $geo['region'] === $activeRegion;
            if ($cityHit || $regionHit) {
                $localMatches[] = $ao;
            } elseif (($geo['scope'] === 'national' || $isTransport) && !$strictCityOnly) {
                $nationalMatches[] = $ao;
            }
        } else {
            if ($geo['scope'] === 'national') {
                $nationalMatches[] = $ao;
            } else {
                $otherLocal[] = $ao;
            }
        }
    }
    if ($cityNeedle !== '') {
        $combined = array_merge($localMatches, $nationalMatches);
        return $maxItems > 0 ? array_slice($combined, 0, $maxItems) : $combined;
    }
    $combined = array_merge($nationalMatches, $otherLocal);
    return $maxItems > 0 ? array_slice($combined, 0, $maxItems) : $combined;
}

function affiliate_render_marketplace_card(array $ao, string $lang = 'id', array $opts = []): string {
    $isEn = ($lang === 'en');
    $id = (int)($ao['id'] ?? 0);
    $aoImg = affiliate_smart_image_for_offer($ao);
    $aoPoster = affiliate_is_poster_mode($ao);
    $aoEffCat = affiliate_effective_category($ao);
    $catLabel = $isEn ? affiliate_category_label_en($aoEffCat) : affiliate_category_label($aoEffCat);
    $aoCtaText = affiliate_consistent_cta_label($ao, $lang);
    $aoPartner = trim((string)($ao['partner_name'] ?? ''));
    if ($aoPartner === '') {
        $aoPartner = $isEn ? 'Official Partner' : 'Partner Resmi';
    }
    $aoTitle = affiliate_clean_share_noise(affiliate_distinct_offer_title($ao, $lang));
    if ($aoTitle === '') { $aoTitle = $aoCtaText . ' · ' . $aoPartner; }
    $aoDesc = affiliate_clean_share_noise((string)($ao['subtitle'] ?? ''));
    if ($aoDesc === '') {
        $aoDesc = affiliate_category_fallback_desc($aoEffCat, $aoPartner, $lang);
    }
    $clicks = (int)($ao['clicks_count'] ?? 0);
    $isPopular = !empty($opts['is_popular']);
    $isFeatured = !empty($opts['is_featured']);
    $domain = affiliate_partner_domain((string)($ao['affiliate_url'] ?? ''));
    $monogram = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $aoPartner) ?: 'VP', 0, 2));
    $href = '/partner/' . $id;
    $clicksFormatted = function_exists('l10n_number')
        ? l10n_number($clicks, 0, $lang)
        : number_format($clicks, 0, $isEn ? '.' : ',', $isEn ? ',' : '.');
    $visitsLabel = $clicks > 0
        ? ($clicksFormatted . ' ' . ($isEn ? ($clicks === 1 ? 'visit' : 'visits') : 'kunjungan'))
        : ($isEn ? 'Verified partner' : 'Partner terverifikasi');
    $extSr = $isEn ? 'opens external partner site in a new tab' : 'membuka situs eksternal partner di tab baru';
    $popularText = $isEn ? 'Most Visited' : 'Paling Ramai';
    $disclosureTag = $isEn ? 'Affiliate link' : 'Tautan afiliasi';
    $geoMeta = affiliate_resolve_geo_meta($ao);
    $cardClass = 'vist-partner-card is-fullbleed' . ($isFeatured ? ' is-featured' : '');

    $affCatAttr = ($aoEffCat === 'wisata') ? 'atraksi' : $aoEffCat;
    $html = '<article class="' . $cardClass . '" data-aff-cat="' . e($affCatAttr) . '" data-aff-scope="' . e($geoMeta['scope']) . '" data-aff-city="' . e($geoMeta['city']) . '" data-aff-region="' . e($geoMeta['region']) . '">';
    $html .= '<a class="vist-partner-media" href="' . e($href) . '" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="' . e($aoPartner) . '" tabindex="-1" aria-hidden="true">';
    $aoFallbackImg = affiliate_fallback_image_for_offer($ao);
    $aoGallery = affiliate_parse_gallery_images($ao);
    if (count($aoGallery) >= 2 && $id > 0 && !affiliate_v2_is_verified($id)) {
        $aoGallery = [];
        $aoImg = $aoFallbackImg;
    }
    if (count($aoGallery) >= 2) {
        $html .= '<div class="vist-partner-harmonica" data-harmonica="1" data-harmonica-interval="3400">';
        foreach ($aoGallery as $gIdx => $gPath) {
            $activeCls = $gIdx === 0 ? ' is-active' : '';
            $html .= '<span class="vist-harmonica-pane' . $activeCls . '" data-pane-idx="' . (int)$gIdx . '">';
            $html .= '<img class="vist-partner-img" src="' . e($gPath) . '" alt="' . e($aoTitle . ' - foto ' . ($gIdx + 1)) . '" loading="lazy" decoding="async" width="640" height="400" onerror="this.onerror=null;this.src=\'' . e($aoFallbackImg) . '\';">';
            $html .= '</span>';
        }
        $html .= '</div>';
        $html .= '<div class="vist-harmonica-dots" aria-hidden="true">';
        foreach ($aoGallery as $gIdx => $_) {
            $html .= '<span class="vist-harmonica-dot' . ($gIdx === 0 ? ' is-active' : '') . '" data-dot-idx="' . (int)$gIdx . '"></span>';
        }
        $html .= '</div>';
    } elseif ($aoImg !== '') {
        $html .= '<img class="vist-partner-img" src="' . e($aoImg) . '" alt="' . e($aoTitle) . '" loading="lazy" decoding="async" width="640" height="400" onerror="this.onerror=null;this.src=\'' . e($aoFallbackImg) . '\';">';
    } else {
        $html .= '<div class="vist-partner-media-fallback" aria-hidden="true">' . e($monogram) . '</div>';
    }
    $html .= '<span class="vist-partner-cat">' . e($catLabel) . '</span>';
    if ($isPopular) {
        $html .= '<span class="vist-partner-popular">' . e($popularText) . '</span>';
    }
    $html .= '</a>';

    $html .= '<div class="vist-partner-body">';
    $html .= '<div class="vist-partner-identity">';
    $html .= '<span class="vist-partner-monogram" aria-hidden="true">' . e($monogram) . '</span>';
    $html .= '<span class="vist-partner-name">' . e($aoPartner) . '</span>';
    if ($domain !== '') {
        $html .= '<span class="vist-partner-domain" title="' . e($domain) . '">' . e($domain) . ' ↗</span>';
    }
    $html .= '</div>';

    $html .= '<h3 class="vist-partner-title"><a href="' . e($href) . '" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="' . e($aoPartner) . '">' . e($aoTitle) . '</a></h3>';
    $html .= '<p class="vist-partner-desc">' . e($aoDesc) . '</p>';

    $locBadgeText = $geoMeta['scope'] === 'local' && $geoMeta['city'] !== ''
        ? $geoMeta['city']
        : ($isEn ? 'Indonesia-wide' : 'Nasional');
    $html .= '<div class="vist-partner-meta">';
    $html .= '<span class="vist-partner-metric">' . e($locBadgeText) . ' · ' . e($visitsLabel) . '</span>';
    $html .= '<span class="vist-partner-tag">' . e($disclosureTag) . '</span>';
    $html .= '</div>';

    $html .= '<div class="vist-partner-foot">';
    $html .= '<a class="vist-partner-cta" href="' . e($href) . '" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="' . e($aoPartner) . '" aria-label="' . e($aoCtaText . ' - ' . $aoPartner . ' (' . $extSr . ')') . '">';
    $html .= '<span>' . e($aoCtaText) . '</span>';
    $html .= '<span class="vist-partner-arrow" aria-hidden="true">↗</span>';
    $html .= '</a>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</article>';
    return $html;
}

function affiliate_travel_journey_schema(string $lang = 'id', string $activeCityName = ''): array {
    $isEn = ($lang === 'en');
    $city = affiliate_sanitize_target_city($activeCityName);
    return [
        [
            'key' => 'atraksi',
            'step' => '01',
            'cats' => ['atraksi', 'wisata'],
            'title' => $isEn ? 'Attractions & Things to Do' : 'Atraksi & Tempat Wisata',
            'sub' => $isEn
                ? ('Pick destinations and entry tickets' . ($city !== '' ? ' in ' . $city : ' across Indonesia'))
                : ('Pilih tempat wisata dan tiket masuk' . ($city !== '' ? ' di ' . $city : ' seluruh Indonesia')),
        ],
        [
            'key' => 'transport',
            'step' => '02',
            'cats' => ['pesawat', 'kereta', 'bus', 'sewa-mobil'],
            'title' => $isEn ? 'Travel Tickets (Flights, Trains & Bus)' : 'Tiket Perjalanan (Pesawat, Kereta & Bus)',
            'sub' => $isEn
                ? ('Book flights, trains, buses, or rentals' . ($city !== '' ? ' to ' . $city : ' nationwide'))
                : ('Cek dan pesan tiket keberangkatan' . ($city !== '' ? ' menuju ' . $city : ' ke seluruh Indonesia')),
        ],
        [
            'key' => 'hotel',
            'step' => '03',
            'cats' => ['hotel'],
            'title' => $isEn ? 'Hotels, Villas & Stays' : 'Hotel, Vila & Penginapan',
            'sub' => $isEn
                ? ('Find comfortable stays near your destination' . ($city !== '' ? ' in ' . $city : ''))
                : ('Cari penginapan nyaman dekat lokasi wisata' . ($city !== '' ? ' di ' . $city : '')),
        ],
    ];
}

function affiliate_build_travel_hub_model(array $travelOffers, string $activeCityName = '', string $lang = 'id', int $maxItems = 24): array {
    $contextItems = affiliate_filter_for_context($travelOffers, $activeCityName, false, 0);
    $ordered = affiliate_balance_by_category($contextItems, $maxItems);
    $topId = 0;
    $topClicks = -1;
    foreach ($travelOffers as $cand) {
        $cc = (int)($cand['clicks_count'] ?? 0);
        if ($cc > $topClicks) {
            $topClicks = $cc;
            $topId = (int)($cand['id'] ?? 0);
        }
    }

    $schema = affiliate_travel_journey_schema($lang, $activeCityName);
    $catToShelf = [];
    $buckets = [];
    foreach ($schema as $s) {
        $buckets[$s['key']] = [];
        foreach ($s['cats'] as $c) {
            $catToShelf[$c] = $s['key'];
        }
    }
    $buckets['other'] = [];

    $catCounts = [];
    foreach ($ordered as $item) {
        $eff = affiliate_effective_category($item);
        if ($eff === 'wisata') {
            $eff = 'atraksi';
        }
        $catCounts[$eff] = ($catCounts[$eff] ?? 0) + 1;
        $shelfKey = $catToShelf[$eff] ?? 'other';
        $buckets[$shelfKey][] = $item;
    }

    $shelves = [];
    foreach ($schema as $s) {
        if (!empty($buckets[$s['key']])) {
            $s['items'] = $buckets[$s['key']];
            $shelves[] = $s;
        }
    }
    if (!empty($buckets['other'])) {
        $isEn = ($lang === 'en');
        $shelves[] = [
            'key' => 'other',
            'step' => '04',
            'cats' => [],
            'title' => $isEn ? 'More Travel Deals' : 'Penawaran Perjalanan Lainnya',
            'sub' => $isEn ? 'Additional verified partner offers' : 'Penawaran tambahan dari partner resmi',
            'items' => $buckets['other'],
        ];
    }

    return [
        'items' => $ordered,
        'total' => count($ordered),
        'category_counts' => $catCounts,
        'filter_order' => ['atraksi', 'pesawat', 'kereta', 'bus', 'sewa-mobil', 'hotel', 'belanja'],
        'shelves' => $shelves,
        'top_id' => $topId,
        'top_clicks' => $topClicks,
    ];
}

function affiliate_render_travel_hub_shelves(array $hubModel, string $lang = 'id', string $activeCityName = ''): string {
    $isEn = ($lang === 'en');
    $shelves = $hubModel['shelves'] ?? [];
    if (empty($shelves)) {
        return '';
    }
    $topId = (int)($hubModel['top_id'] ?? 0);
    $topClicks = (int)($hubModel['top_clicks'] ?? 0);
    $ariaLabel = $isEn ? 'Official travel partner recommendations' : 'Rekomendasi partner perjalanan resmi';
    $unitLbl = $isEn ? 'offers' : 'pilihan';

    $html = '<div class="vist-journey-shelves" id="affStageRail" aria-label="' . e($ariaLabel) . '">';
    foreach ($shelves as $shelf) {
        $items = $shelf['items'] ?? [];
        if (empty($items)) {
            continue;
        }
        $key = (string)($shelf['key'] ?? 'other');
        $headingId = 'vist-shelf-title-' . preg_replace('/[^a-z0-9_-]+/i', '-', $key);
        $html .= '<section class="vist-journey-shelf" data-shelf-group="' . e($key) . '" aria-labelledby="' . e($headingId) . '">';
        $html .= '<header class="vist-shelf-head">';
        $html .= '<div class="vist-shelf-head-left">';
        $html .= '<span class="vist-shelf-step" aria-hidden="true">' . e((string)($shelf['step'] ?? '')) . '</span>';
        $html .= '<div>';
        $html .= '<h3 class="vist-shelf-title" id="' . e($headingId) . '">' . e((string)($shelf['title'] ?? '')) . '</h3>';
        $html .= '<p class="vist-shelf-sub">' . e((string)($shelf['sub'] ?? '')) . '</p>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<span class="vist-shelf-count" aria-live="polite">' . count($items) . ' ' . e($unitLbl) . '</span>';
        $html .= '</header>';
        $singleCls = count($items) === 1 ? ' is-single' : '';
        $html .= '<div class="vist-partner-grid vist-partner-rail' . $singleCls . '" data-geo-filter="1" data-active-city="' . e($activeCityName) . '">';
        foreach ($items as $ao) {
            $isPop = ((int)($ao['id'] ?? 0) === $topId && $topClicks > 0);
            $html .= affiliate_render_marketplace_card($ao, $lang, ['is_popular' => $isPop]);
        }
        $html .= '</div>';
        $html .= '</section>';
    }
    $html .= '</div>';
    return $html;
}
