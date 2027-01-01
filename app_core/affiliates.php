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
        $stmt->bindValue(1, max(1, min(24, $limit)), PDO::PARAM_INT);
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

function affiliate_save_gd_webp($img): string {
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
    $maxW = 960;
    $targetW = $w > $maxW ? $maxW : $w;
    $targetH = (int)max(40, round($h * ($targetW / $w)));
    $dst = imagecreatetruecolor($targetW, $targetH);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $bg = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $bg);
    imagealphablending($dst, true);
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $targetW, $targetH, $w, $h);
    $name = 'aff_' . bin2hex(random_bytes(8));
    if (function_exists('imagewebp')) {
        $file = $name . '.webp';
        if (@imagewebp($dst, $dir . '/' . $file, 84)) {
            imagedestroy($dst);
            return '/uploads/affiliates/' . $file;
        }
    }
    $file = $name . '.jpg';
    if (@imagejpeg($dst, $dir . '/' . $file, 86)) {
        imagedestroy($dst);
        return '/uploads/affiliates/' . $file;
    }
    imagedestroy($dst);
    return '';
}

function affiliate_download_image(string $imgUrl): string {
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
    if ($code < 200 || $code >= 400 || strlen($buf) < 800) {
        return '';
    }
    $info = @getimagesizefromstring($buf);
    if (!is_array($info) || ($info[0] ?? 0) < 80 || ($info[1] ?? 0) < 80) {
        return '';
    }
    $img = @imagecreatefromstring($buf);
    if (!$img) {
        return '';
    }
    $saved = affiliate_save_gd_webp($img);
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
    $rawImg = extract_meta_tag($html, 'property', 'og:image:secure_url');
    if ($rawImg === '') {
        $rawImg = extract_meta_tag($html, 'property', 'og:image');
    }
    if ($rawImg === '') {
        $rawImg = extract_meta_tag($html, 'name', 'twitter:image');
    }
    if ($rawImg === '') {
        $rawImg = extract_meta_tag($html, 'name', 'twitter:image:src');
    }
    if ($rawImg === '' && $ldImg !== '') {
        $rawImg = $ldImg;
    }
    if ($rawImg === '' && preg_match('/<link[^>]+rel=["\']image_src["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $im)) {
        $rawImg = trim($im[1]);
    }
    $resolvedImg = $rawImg !== '' ? affiliate_resolve_url($rawImg, $finalUrl) : '';
    if ($resolvedImg !== '' && !preg_match('/(favicon|apple-touch-icon|sprite|blank\.gif|1x1)/i', $resolvedImg)) {
        $ctx['image_url'] = $resolvedImg;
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

function affiliate_fetch_photo_smart(string $url, string $titleHint = '', string $partnerName = ''): string {
    if (function_exists('set_time_limit')) {
        @set_time_limit(25);
    }
    $pCtx = fetch_affiliate_page_context($url);
    if (!empty($pCtx['image_url'])) {
        $dl = affiliate_download_image((string)$pCtx['image_url']);
        if ($dl !== '') {
            return $dl;
        }
    }
    return '';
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
    if ($cachedImg === '' && !empty($pageCtx['image_url'])) {
        $cachedImg = affiliate_download_image((string)$pageCtx['image_url']);
    }
    $inlineImg = affiliate_prepare_gemini_inline_image($imagePreviewB64, $cachedImg);
    if ($apiKey === '' || !function_exists('curl_init')) {
        $fb = fallback_affiliate_copy($validUrl, $category, $partnerName, $hint, $pageCtx);
        $fb['image_url'] = $cachedImg;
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
    $hasImageText = !empty($parsed['has_image_text']) && $inlineImg !== null;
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
    return trim($t, " 	

 .,-");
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
    $city = trim((string)($ao['target_city'] ?? ''));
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
        ['city' => 'Balikpapan', 'region' => 'kalimantan', 'lat' => -1.2379, 'lon' => 116.8529, 'kw' => ['balikpapan', 'samarinda', 'banjarmasin', 'pontianak', 'derawan', 'ikn', 'nusantara']],
    ];
}

function affiliate_resolve_geo_meta(array $ao): array {
    $rawCity = trim((string)($ao['target_city'] ?? ''));
    $hay = strtolower($rawCity . ' ' . (string)($ao['title'] ?? '') . ' ' . (string)($ao['subtitle'] ?? '') . ' ' . (string)($ao['badge_text'] ?? '') . ' ' . (string)($ao['affiliate_url'] ?? ''));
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
    if ($rawCity !== '' && !in_array(strtolower($rawCity), ['indonesia', 'nasional', 'semua', 'all', 'umum'], true)) {
        return [
            'scope' => 'local',
            'city' => $rawCity,
            'region' => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $rawCity) ?: 'local'),
        ];
    }
    return ['scope' => 'national', 'city' => '', 'region' => 'national'];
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
        if ($cityNeedle !== '') {
            $cityHit = $geo['city'] !== '' && (str_contains(strtolower($geo['city']), $cityNeedle) || str_contains($cityNeedle, strtolower($geo['city'])));
            $regionHit = $activeRegion !== '' && $geo['region'] === $activeRegion;
            if ($cityHit || $regionHit) {
                $localMatches[] = $ao;
            } elseif ($geo['scope'] === 'national' && !$strictCityOnly) {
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
    $cardClass = 'vist-partner-card' . ($isFeatured ? ' is-featured' : '') . ($aoPoster ? ' is-poster' : '');

    $html = '<article class="' . $cardClass . '" data-aff-scope="' . e($geoMeta['scope']) . '" data-aff-city="' . e($geoMeta['city']) . '" data-aff-region="' . e($geoMeta['region']) . '">';
    $html .= '<a class="vist-partner-media" href="' . e($href) . '" target="_blank" rel="sponsored noopener noreferrer" data-partner-consent="1" data-partner-name="' . e($aoPartner) . '" tabindex="-1" aria-hidden="true">';
    $aoFallbackImg = affiliate_fallback_image_for_offer($ao);
    if ($aoImg !== '') {
        if ($aoPoster) {
            $html .= '<img class="vist-partner-poster-bg" src="' . e($aoImg) . '" alt="" loading="lazy" decoding="async" aria-hidden="true" onerror="this.onerror=null;this.style.display=\'none\';">';
        }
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
