<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/cms.php';
require_once __DIR__ . '/affiliates.php';
require_once __DIR__ . '/editorial_medium_seeds.php';
require_once __DIR__ . '/editorial_medium_seeds_part2.php';
require_once __DIR__ . '/editorial_calendar_engine.php';

function editorial_safe_substr(string $str, int $len): string {
    return function_exists('mb_substr') ? mb_substr($str, 0, $len, 'UTF-8') : substr($str, 0, $len);
}

function ensure_editorial_articles_table(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS vist_editorial_articles (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(180) NOT NULL UNIQUE,
                trend_keyword VARCHAR(140) NOT NULL DEFAULT '',
                trend_traffic VARCHAR(40) NOT NULL DEFAULT '',
                trend_source_ref VARCHAR(255) NOT NULL DEFAULT 'Redaksi VIST',
                title_id VARCHAR(200) NOT NULL,
                title_en VARCHAR(200) NOT NULL DEFAULT '',
                excerpt_id VARCHAR(320) NOT NULL DEFAULT '',
                excerpt_en VARCHAR(320) NOT NULL DEFAULT '',
                body_id MEDIUMTEXT NOT NULL,
                body_en MEDIUMTEXT NOT NULL,
                category_tag VARCHAR(40) NOT NULL DEFAULT 'wisata',
                read_minutes TINYINT UNSIGNED NOT NULL DEFAULT 3,
                cover_image VARCHAR(255) NOT NULL DEFAULT '/assets/dest/yogyakarta.webp',
                model_used VARCHAR(80) NOT NULL DEFAULT 'gemini-editorial',
                status ENUM('published','draft') NOT NULL DEFAULT 'published',
                views INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_editorial_status_date (status, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM vist_editorial_articles")->fetchColumn();
        if ($cnt === 0) {
            editorial_seed_initial_articles($pdo);
        } else {
            editorial_upgrade_short_seeds($pdo);
        }
        editorial_sync_seasonal_flagship($pdo);
        $ready = true;
    } catch (Throwable $e) {
    }
}

function editorial_all_medium_seeds(): array {
    return array_merge(editorial_medium_seed_catalog(), editorial_medium_seed_catalog_part2());
}

function editorial_calc_read_minutes(string $body): int {
    $plain = preg_replace('/[#*_`>]+/', ' ', $body) ?? $body;
    $words = str_word_count($plain);
    return max(4, min(20, (int)ceil($words / 180)));
}

function editorial_seed_initial_articles(PDO $pdo): void {
    $seeds = editorial_all_medium_seeds();
    $nowStr = editorial_now_wib()->format('Y-m-d H:i:s');
    $ins = $pdo->prepare(
        "INSERT IGNORE INTO vist_editorial_articles
        (slug, trend_keyword, trend_traffic, trend_source_ref, category_tag, title_id, title_en, excerpt_id, excerpt_en, body_id, body_en, cover_image, read_minutes, model_used, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'redaksi-vist-medium', 'published', ?, ?)"
    );
    foreach ($seeds as $s) {
        $readMin = editorial_calc_read_minutes((string)$s['body_id']);
        $ins->execute([
            $s['slug'], $s['trend_keyword'], $s['trend_traffic'], $s['trend_source_ref'],
            $s['category_tag'], $s['title_id'], $s['title_en'], $s['excerpt_id'], $s['excerpt_en'],
            $s['body_id'], $s['body_en'], $s['cover_image'], $readMin, $nowStr, $nowStr,
        ]);
    }
}

function editorial_upgrade_short_seeds(PDO $pdo): void {
    try {
        if (function_exists('cms_get_setting') && cms_get_setting($pdo, 'editorial_medium_upgrade_v1067', '0') === '1') {
            return;
        }
        $seeds = editorial_all_medium_seeds();
        $nowStr = editorial_now_wib()->format('Y-m-d H:i:s');
        $upd = $pdo->prepare(
            "UPDATE vist_editorial_articles
             SET title_id = ?, title_en = ?, excerpt_id = ?, excerpt_en = ?, body_id = ?, body_en = ?, read_minutes = ?, model_used = 'redaksi-vist-medium', updated_at = ?
             WHERE slug = ? AND CHAR_LENGTH(body_id) < 3500"
        );
        $ins = $pdo->prepare(
            "INSERT IGNORE INTO vist_editorial_articles
            (slug, trend_keyword, trend_traffic, trend_source_ref, category_tag, title_id, title_en, excerpt_id, excerpt_en, body_id, body_en, cover_image, read_minutes, model_used, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'redaksi-vist-medium', 'published', ?, ?)"
        );
        foreach ($seeds as $s) {
            $readMin = editorial_calc_read_minutes((string)$s['body_id']);
            $upd->execute([
                $s['title_id'], $s['title_en'], $s['excerpt_id'], $s['excerpt_en'],
                $s['body_id'], $s['body_en'], $readMin, $nowStr, $s['slug'],
            ]);
            $ins->execute([
                $s['slug'], $s['trend_keyword'], $s['trend_traffic'], $s['trend_source_ref'],
                $s['category_tag'], $s['title_id'], $s['title_en'], $s['excerpt_id'], $s['excerpt_en'],
                $s['body_id'], $s['body_en'], $s['cover_image'], $readMin, $nowStr, $nowStr,
            ]);
        }
        if (function_exists('cms_set_setting')) {
            cms_set_setting($pdo, 'editorial_medium_upgrade_v1067', '1');
        }
    } catch (Throwable $e) {
    }
}

function editorial_fetch_google_trends_id(): array {
    $rssUrl = 'https://trends.google.com/trending/rss?geo=ID';
    if (!function_exists('curl_init')) {
        return [];
    }
    $ch = curl_init($rssUrl);
    if (!$ch) {
        return [];
    }
    if (function_exists('pq_curl_harden')) {
        pq_curl_harden($ch);
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; VIST-Editorial/1.0; +https://vist.my.id)',
    ]);
    $xmlStr = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($xmlStr) || $httpCode < 200 || $httpCode >= 300 || strlen($xmlStr) < 120) {
        return [];
    }
    if (str_contains($xmlStr, '<!DOCTYPE') || str_contains($xmlStr, '<!ENTITY')) {
        return [];
    }
    $prevUseErr = libxml_use_internal_errors(true);
    $xml = @simplexml_load_string($xmlStr, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($prevUseErr);
    if (!$xml || !isset($xml->channel->item)) {
        return [];
    }

    $items = [];
    foreach ($xml->channel->item as $item) {
        $title = trim((string)$item->title);
        if ($title === '') {
            continue;
        }
        $ht = $item->children('https://trends.google.com/trending/rss');
        $traffic = trim((string)($ht->approx_traffic ?? ''));
        $newsTitle = '';
        $newsSource = '';
        if (isset($ht->news_item)) {
            $firstNews = $ht->news_item[0];
            $newsTitle = trim((string)($firstNews->news_item_title ?? ''));
            $newsSource = trim((string)($firstNews->news_item_source ?? ''));
        }
        $items[] = [
            'keyword' => editorial_safe_substr(strip_tags($title), 100),
            'traffic' => editorial_safe_substr(strip_tags($traffic), 32),
            'news_title' => editorial_safe_substr(strip_tags($newsTitle), 160),
            'news_source' => editorial_safe_substr(strip_tags($newsSource), 60),
        ];
        if (count($items) >= 20) {
            break;
        }
    }
    return $items;
}

function editorial_pick_relevant_trends(array $trends, int $targetCount = 10, ?array $moment = null): array {
    $activeMoment = $moment ?? editorial_active_calendar_moment();
    $relevantRx = '/(tahun\s*baru|new\s*year|nataru|natal|imlek|ramadan|lebaran|idul\s*fitri|idul\s*adha|kemerdekaan|hut\s*ri|agustus|resolusi|awal\s*tahun|akhir\s*tahun|kembang\s*api|arus\s*balik|libur\s*nasional|cuti\s*bersama|wisata|libur|liburan|staycation|glamping|hotel|vila|villa|kos|apartemen|homestay|mudik|tiket|kereta|pesawat|kuliner|oleh[- ]?oleh|kopi|kafe|batik|rental|mobil|motor|padel|futsal|mini\s*soccer|olahraga|gym|lari|marathon|badminton|tenis|laundry|cuci|sepatu|bali|jogja|yogyakarta|bandung|malang|lombok|bromo|dieng|semarang|surabaya|jakarta|bogor|puncak|pantai|gunung|cuaca|hujan|long\s*weekend|cuti|bandara|stasiun|konser|festival|pameran)/i';
    $sensitiveRx = '/(bunuh|tewas|kecelakaan|korupsi|narkoba|judi|slot|porn|bokep|tawuran|perang|bom|teror|skandal|cerai|kriminal|penjara|pembunuhan|penganiayaan)/i';

    $primary = [];
    $secondary = [];
    $seen = [];
    foreach ($trends as $t) {
        $kw = trim((string)($t['keyword'] ?? ''));
        if ($kw === '') {
            continue;
        }
        $norm = strtolower($kw);
        if (isset($seen[$norm])) {
            continue;
        }
        $hay = $kw . ' ' . (string)($t['news_title'] ?? '');
        if (preg_match($sensitiveRx, $hay)) {
            continue;
        }
        $seen[$norm] = true;
        if (preg_match($relevantRx, $hay)) {
            $primary[] = $t;
        } else {
            $secondary[] = $t;
        }
    }

    $seasonal = is_array($activeMoment['curated_trends'] ?? null) ? $activeMoment['curated_trends'] : [];
    $seasonalClean = [];
    foreach ($seasonal as $st) {
        $skw = trim((string)($st['keyword'] ?? ''));
        if ($skw === '') {
            continue;
        }
        $snorm = strtolower($skw);
        if (isset($seen[$snorm])) {
            continue;
        }
        $seen[$snorm] = true;
        $seasonalClean[] = $st;
    }

    $picked = [];
    if (!empty($activeMoment['is_major_holiday']) && !empty($seasonalClean)) {
        $maxLen = max(count($seasonalClean), count($primary));
        for ($i = 0; $i < $maxLen; $i++) {
            if (isset($seasonalClean[$i])) {
                $picked[] = $seasonalClean[$i];
            }
            if (isset($primary[$i])) {
                $picked[] = $primary[$i];
            }
        }
        $picked = array_merge($picked, $secondary);
    } else {
        $picked = array_merge($primary, $seasonalClean, $secondary);
    }

    if (empty($picked)) {
        $yearWib = editorial_now_wib()->format('Y');
        $picked[] = [
            'keyword' => 'Rekomendasi Wisata & Hunian Nyaman Indonesia ' . $yearWib,
            'traffic' => 'Tren Harian',
            'news_title' => 'Tren perjalanan domestik, homestay lokal, kuliner daerah, olahraga urban, dan layanan harian di Indonesia',
            'news_source' => 'Google Trends Indonesia',
        ];
    }
    return array_slice($picked, 0, max(1, $targetCount));
}

function editorial_pick_best_trend(array $trends): array {
    $list = editorial_pick_relevant_trends($trends, 1);
    return $list[0];
}

function editorial_cover_for_category(string $cat): string {
    return match ($cat) {
        'hunian' => '/assets/card-kos.webp',
        'kuliner' => '/assets/dest/yogyakarta.webp',
        'rental' => '/assets/cat-rental-mpv-bali.webp',
        'olahraga' => '/assets/sport-padel-jakarta.webp',
        'laundry' => '/assets/laundry-dryclean-studio.webp',
        'tips' => '/assets/card-homestay.webp',
        default => '/assets/dest/bali.webp',
    };
}

function editorial_today_wib(): string {
    return editorial_now_wib()->format('Y-m-d');
}

function editorial_pro_tiers(): array {
    return [
        'regular' => [
            'min_chars' => 3000,
            'target_min' => 5000,
            'target_max' => 7000,
            'sections' => '5 sampai 6 bagian esai mendalam dengan subjudul (awalan ## ), masing-masing 2 sampai 3 paragraf utuh',
            'max_tokens' => 12288,
        ],
        'premium' => [
            'min_chars' => 3000,
            'target_min' => 8000,
            'target_max' => 12000,
            'sections' => '7 sampai 8 bagian jurnalisme mendalam dengan subjudul (awalan ## ), masing-masing 2 sampai 4 paragraf utuh',
            'max_tokens' => 16384,
        ],
        'comprehensive' => [
            'min_chars' => 3000,
            'target_min' => 12000,
            'target_max' => 15000,
            'sections' => '8 sampai 10 bagian esai dan panduan komprehensif dengan subjudul (awalan ## ), masing-masing 3 sampai 4 paragraf utuh',
            'max_tokens' => 16384,
        ],
    ];
}

function editorial_pick_tier_for_trend(array $picked, string $overrideTier = ''): string {
    $tiers = editorial_pro_tiers();
    if ($overrideTier !== '' && isset($tiers[$overrideTier])) {
        return $overrideTier;
    }
    $kw = strtolower((string)($picked['keyword'] ?? '') . ' ' . (string)($picked['news_title'] ?? ''));
    $traffic = strtolower((string)($picked['traffic'] ?? ''));
    if (preg_match('/(panduan|lengkap|rute|mudik|road\s*trip|libur\s*panjang|long\s*weekend|arus\s*balik)/i', $kw)) {
        return 'comprehensive';
    }
    if (preg_match('/(50k|100k|200k|500k|1m|50\.000|100\.000|momen\s*nasional)/i', $traffic)
        || preg_match('/(tahun\s*baru|new\s*year|nataru|lebaran|kemerdekaan|resolusi|wisata|liburan|bali|yogyakarta|jogja|bandung|kos|apartemen|padel|laundry)/i', $kw)) {
        return 'premium';
    }
    return 'regular';
}

function editorial_strlen(string $s): int {
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function editorial_generate_single_trend_article(PDO $pdo, string $apiKey, string $preferredModel, array $picked, string $todayIso, string $todayLabel, string $tierOverride = '', ?array $moment = null): array {
    if (function_exists('set_time_limit')) {
        @set_time_limit(75);
    }
    $activeMoment = $moment ?? editorial_active_calendar_moment();
    $kw = (string)($picked['keyword'] ?? '');
    $traffic = (string)(($picked['traffic'] ?? '') ?: 'Trending ID');
    $newsTitle = (string)($picked['news_title'] ?? '');
    $newsSource = (string)(($picked['news_source'] ?? '') ?: 'Google Trends Indonesia');
    $preferredCat = trim((string)($picked['preferred_category'] ?? ''));

    $tierKey = editorial_pick_tier_for_trend($picked, $tierOverride);
    $tiers = editorial_pro_tiers();
    $spec = $tiers[$tierKey];
    $minFloor = (int)$spec['min_chars'];
    $targetMin = (int)$spec['target_min'];
    $targetMax = (int)$spec['target_max'];
    $sectionsRule = (string)$spec['sections'];
    $maxTokens = (int)$spec['max_tokens'];

    $sysPrompt = "Kamu adalah jurnalis fitur dan editor senior esai panjang bergaya Medium untuk situs VIST (vist.my.id - direktori wisata, hunian, kos, apartemen, homestay, penginapan, oleh-oleh, rental kendaraan, olahraga urban, dan laundry di Indonesia).\n"
        . "STANDAR PRODUKSI EDITORIAL PRO MEDIUM VIST INDONESIA (WAJIB DIPATUHI):\n"
        . "1. Standar minimum mutlak body_id: minimal {$minFloor} karakter. Untuk edisi kelas '{$tierKey}' ini, target panjang ideal body_id adalah {$targetMin} sampai {$targetMax} karakter (maksimal 15.000 karakter) agar seimbang antara kedalaman informasi, keterbacaan, dan kualitas SEO.\n"
        . "2. DILARANG menulis gaya daftar 'tips dan trik' singkat atau permukaan. Tulis sebagai ESAI PANJANG BERGAYA MEDIUM: buka dengan adegan atau observasi nyata kehidupan masyarakat Indonesia, bedah konteks sosial-ekonomi dan kebiasaan di lapangan, bandingkan pilihan keputusan beserta konsekuensinya, sajikan studi skenario konkret, dan tutup dengan refleksi matang.\n"
        . "3. Susun isi artikel menjadi {$sectionsRule}. Gunakan awalan '## ' untuk setiap subjudul bagian, dan sisipkan 1 sampai 2 kutipan refleksi editorial tajam berawalan '> ' di tengah artikel, semua dipisahkan baris kosong (\\n\\n).\n"
        . "4. DILARANG KERAS memakai klise AI seperti 'Dalam era digital saat ini', 'Tidak dapat dipungkiri', 'Kesimpulannya', 'Sebagai AI', atau pengulangan kalimat basa-basi sekadar memperpanjang tulisan.\n"
        . "5. DILARANG KERAS memakai tanda em-dash (—). Gunakan koma, titik, atau tanda hubung biasa (-) saja.\n"
        . "6. Hubungkan topik Google Trends Indonesia hari ini secara alami dan cerdas dengan dunia wisata, hunian, kuliner/oleh-oleh, rental, olahraga urban, atau layanan harian di Indonesia tanpa mengarang angka statistik atau berita palsu.\n"
        . "7. Sertakan juga versi Bahasa Inggris (body_en) yang terstruktur rapi dengan subjudul '## ' dan kutipan '> '.\n"
        . "8. KEPEKAAN KALENDER & MOMEN INDONESIA (WAJIB): Baca blok KALENDER_DAN_MOMEN_INDONESIA dengan cermat. Jika hari ini bertepatan dengan momen besar nasional (seperti Tahun Baru, Nataru, Imlek, Ramadan/Mudik Lebaran, Libur Sekolah/Maba, atau HUT RI), jadikan suasana, tanggal, dan kebutuhan nyata pembaca pada momen tersebut sebagai benang merah utama esai.\n"
        . 'Balas HANYA JSON murni valid dengan kunci: {"title_id":"judul esai tajam bergaya Medium","title_en":"Medium-style editorial title","excerpt_id":"1-2 kalimat ringkas maks 190 karakter","excerpt_en":"1-2 concise sentences max 190 chars","body_id":"esai panjang terstruktur dengan ## Subjudul dan > Kutipan dipisah \\n\\n","body_en":"structured English editorial version with ## Headings and > Pull quote separated by \\n\\n","category_tag":"wisata|hunian|kuliner|rental|olahraga|laundry|tips","read_minutes":7}';

    $userData = "DATA_GOOGLE_TRENDS_DAN_KALENDER_INDONESIA ({$todayLabel} WIB):\n" . json_encode([
        'kalender_dan_momen_indonesia' => [
            'tanggal_wib' => $todayIso,
            'label_momen' => (string)($activeMoment['moment_label_id'] ?? ''),
            'momen_besar_nasional' => !empty($activeMoment['is_major_holiday']),
            'konteks_musiman' => (string)($activeMoment['seasonal_brief'] ?? ''),
            'psikologi_pembaca' => (string)($activeMoment['reader_mindset'] ?? ''),
        ],
        'editorial_tier' => $tierKey,
        'target_chars_id' => "{$targetMin}-{$targetMax}",
        'min_chars_id' => $minFloor,
        'trend_keyword' => $kw,
        'approx_traffic' => $traffic,
        'related_headline' => $newsTitle,
        'source' => $newsSource,
        'preferred_category' => $preferredCat !== '' ? $preferredCat : 'auto',
    ], JSON_UNESCAPED_UNICODE);

    $payload = [
        'systemInstruction' => ['parts' => [['text' => $sysPrompt]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => $userData]]]],
        'generationConfig' => [
            'temperature' => 0.65,
            'maxOutputTokens' => $maxTokens,
            'responseMimeType' => 'application/json',
        ],
    ];

    $validator = static fn ($obj): bool => is_array($obj)
        && !empty($obj['title_id']) && is_string($obj['title_id'])
        && !empty($obj['body_id']) && is_string($obj['body_id'])
        && editorial_strlen(trim((string)$obj['body_id'])) >= $minFloor;

    $res = call_gemini_free_cascade($apiKey, $preferredModel, $payload, microtime(true) + 55.0, 35, $validator);
    if (empty($res['ok']) || !is_array($res['parsed'])) {
        $httpCode = (int)($res['http_code'] ?? 0);
        $errDetail = trim((string)($res['error'] ?? ''));
        $triedStr = !empty($res['tried']) ? (' [' . implode(', ', (array)$res['tried']) . ']') : '';
        return [
            'ok' => false,
            'http_code' => $httpCode,
            'tried' => (array)($res['tried'] ?? []),
            'error' => 'Gemini belum dapat menyusun artikel standar >= ' . number_format($minFloor, 0, ',', '.') . ' karakter'
                . ($httpCode > 0 ? ' (HTTP ' . $httpCode . ($errDetail !== '' ? ': ' . $errDetail : '') . ')' : ($errDetail !== '' ? ' (' . $errDetail . ')' : ''))
                . $triedStr,
        ];
    }

    $p = $res['parsed'];
    $cleanHuman = static function (string $s): string {
        return trim(str_replace([' — ', '—'], [' - ', '-'], strip_tags($s)));
    };
    $titleId = editorial_safe_substr($cleanHuman((string)$p['title_id']), 190);
    $titleEn = editorial_safe_substr($cleanHuman((string)($p['title_en'] ?? $titleId)), 190);
    $excerptId = editorial_safe_substr($cleanHuman((string)($p['excerpt_id'] ?? '')), 300);
    $excerptEn = editorial_safe_substr($cleanHuman((string)($p['excerpt_en'] ?? $excerptId)), 300);
    $bodyId = editorial_safe_substr($cleanHuman((string)$p['body_id']), 15500);
    $bodyEn = editorial_safe_substr($cleanHuman((string)($p['body_en'] ?? $bodyId)), 15500);
    $catTag = strtolower(trim((string)($p['category_tag'] ?? ($preferredCat !== '' ? $preferredCat : 'wisata'))));
    if (!in_array($catTag, ['wisata', 'hunian', 'kuliner', 'rental', 'olahraga', 'laundry', 'tips'], true)) {
        $catTag = $preferredCat !== '' ? $preferredCat : 'wisata';
    }
    $wordCount = str_word_count(preg_replace('/[#*_`]+/', ' ', $bodyId) ?? $bodyId);
    $readMin = max(4, min(20, (int)ceil($wordCount / 180)));
    if ($excerptId === '') {
        $excerptId = editorial_safe_substr(preg_replace('/\s+/', ' ', $bodyId) ?? $bodyId, 175) . '...';
    }
    if ($excerptEn === '') {
        $excerptEn = editorial_safe_substr(preg_replace('/\s+/', ' ', $bodyEn) ?? $bodyEn, 175) . '...';
    }

    $baseSlug = make_slug($titleId);
    if ($baseSlug === '') {
        $baseSlug = 'artikel-vist-' . editorial_now_wib()->format('Ymd-His');
    }
    $slug = editorial_safe_substr($baseSlug, 150) . '-' . str_replace('-', '', $todayIso);
    $chk = $pdo->prepare('SELECT id FROM vist_editorial_articles WHERE slug = ? LIMIT 1');
    $chk->execute([$slug]);
    if ($chk->fetch()) {
        $slug = editorial_safe_substr($baseSlug, 140) . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    }

    $cover = editorial_cover_for_category($catTag);
    if (($activeMoment['moment_key'] ?? '') === 'new_year'
        || preg_match('/(tahun\s*baru|new\s*year|kembang\s*api|nataru)/i', $titleId . ' ' . $kw)) {
        $cover = '/assets/artikel-tahun-baru-fireworks.webp';
    }
    $momentBadge = !empty($activeMoment['is_major_holiday']) && !empty($activeMoment['moment_label_id'])
        ? (' · ' . (string)$activeMoment['moment_label_id'])
        : '';
    $srcRef = editorial_safe_substr('Google Trends ID' . $momentBadge . ' · ' . $todayLabel, 250);
    $actualModel = trim((string)($res['model_used'] ?? '')) ?: 'gemini-4-hydrogen';
    $modelLabel = editorial_safe_substr($actualModel . ':' . $tierKey, 80);
    $nowWibStr = editorial_now_wib()->format('Y-m-d H:i:s');

    $ins = $pdo->prepare(
        "INSERT INTO vist_editorial_articles
        (slug, trend_keyword, trend_traffic, trend_source_ref, category_tag, title_id, title_en, excerpt_id, excerpt_en, body_id, body_en, cover_image, read_minutes, model_used, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', ?, ?)"
    );
    $ins->execute([
        $slug, $kw, $traffic, $srcRef, $catTag,
        $titleId, $titleEn, $excerptId, $excerptEn, $bodyId, $bodyEn, $cover, $readMin, $modelLabel,
        $nowWibStr, $nowWibStr,
    ]);

    return [
        'ok' => true,
        'id' => (int)$pdo->lastInsertId(),
        'slug' => $slug,
        'title_id' => $titleId,
        'trend_keyword' => $kw,
        'tier' => $tierKey,
        'chars_id' => editorial_strlen($bodyId),
        'model_used' => $actualModel,
        'tried' => (array)($res['tried'] ?? []),
        'moment' => (string)($activeMoment['moment_key'] ?? 'regular'),
    ];
}

function editorial_generate_from_trends(PDO $pdo, bool $force = false, int $maxPerCall = 1, string $tierOverride = ''): array {
    ensure_editorial_articles_table($pdo);
    $nowWib = editorial_now_wib();
    $todayIso = $nowWib->format('Y-m-d');
    $todayLabel = $nowWib->format('d M Y');
    $activeMoment = editorial_active_calendar_moment($nowWib);
    $targetDaily = 10;

    $stToday = $pdo->prepare(
        "SELECT trend_keyword FROM vist_editorial_articles
         WHERE status = 'published' AND trend_source_ref LIKE 'Google Trends ID%' AND DATE(created_at) = ?"
    );
    $stToday->execute([$todayIso]);
    $todayKeywords = [];
    foreach ($stToday->fetchAll() as $r) {
        $todayKeywords[strtolower(trim((string)($r['trend_keyword'] ?? '')))] = true;
    }

    $alreadyToday = count($todayKeywords);
    if (!$force && $alreadyToday >= $targetDaily) {
        return ['ok' => true, 'skipped' => true, 'today_count' => $alreadyToday, 'notice' => '10 artikel tren Gemini hari ini sudah lengkap.'];
    }

    $lastCallTs = (int)cms_get_setting($pdo, 'editorial_last_batch_ts', '0');
    if (!$force && $lastCallTs > 0 && (time() - $lastCallTs) < 45) {
        return ['ok' => true, 'skipped' => true, 'today_count' => $alreadyToday, 'notice' => 'Batch artikel harian sedang diperbarui.'];
    }

    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    if ($apiKey === '' || !function_exists('curl_init') || !function_exists('call_gemini_free_cascade')) {
        return ['ok' => false, 'error' => 'Gemini API Key belum aktif untuk membuat artikel otomatis.'];
    }

    if (function_exists('cms_set_setting')) {
        cms_set_setting($pdo, 'editorial_last_batch_ts', (string)time());
    }

    $trends = editorial_fetch_google_trends_id();
    $candidates = editorial_pick_relevant_trends($trends, 20, $activeMoment);
    $preferred = trim((string)($cfg['gemini_model'] ?? 'gemini-4-hydrogen'));

    $created = [];
    $lastError = '';
    $lastTried = [];
    $needed = $force ? max(1, $maxPerCall) : max(1, min($maxPerCall, $targetDaily - $alreadyToday));
    foreach ($candidates as $cand) {
        if (count($created) >= $needed) {
            break;
        }
        $normKw = strtolower(trim((string)($cand['keyword'] ?? '')));
        if ($normKw === '' || (!$force && isset($todayKeywords[$normKw]))) {
            continue;
        }
        $one = editorial_generate_single_trend_article($pdo, $apiKey, $preferred, $cand, $todayIso, $todayLabel, $tierOverride, $activeMoment);
        if (!empty($one['ok'])) {
            $created[] = $one;
            $todayKeywords[$normKw] = true;
        } else {
            $lastError = (string)($one['error'] ?? '');
            $lastTried = (array)($one['tried'] ?? []);
            if ($force) {
                break;
            }
        }
    }

    if (empty($created)) {
        return [
            'ok' => false,
            'today_count' => $alreadyToday,
            'tried' => $lastTried,
            'error' => $lastError !== '' ? $lastError : 'Belum ada artikel tren baru yang dapat dibuat saat ini.',
        ];
    }

    if (function_exists('cms_set_setting')) {
        cms_set_setting($pdo, 'editorial_last_gen_ts', (string)time());
    }

    return [
        'ok' => true,
        'created_count' => count($created),
        'today_count' => $alreadyToday + count($created),
        'target_daily' => $targetDaily,
        'moment' => (string)($activeMoment['moment_label_id'] ?? ''),
        'articles' => $created,
        'title_id' => $created[0]['title_id'],
        'slug' => $created[0]['slug'],
        'trend_keyword' => $created[0]['trend_keyword'],
        'model_used' => (string)($created[0]['model_used'] ?? ''),
        'chars_id' => (int)($created[0]['chars_id'] ?? 0),
        'tier' => (string)($created[0]['tier'] ?? ''),
        'tried' => (array)($created[0]['tried'] ?? []),
    ];
}

function editorial_get_latest(PDO $pdo, int $limit = 12): array {
    ensure_editorial_articles_table($pdo);
    try {
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM vist_editorial_articles WHERE status = 'published'")->fetchColumn();
        if ($cnt < 12) {
            editorial_seed_initial_articles($pdo);
        }
    } catch (Throwable $e) {
    }

    $limit = max(1, min(30, $limit));
    $nowWib = editorial_now_wib();
    $todayIso = $nowWib->format('Y-m-d');
    $activeMoment = editorial_active_calendar_moment($nowWib);
    $momentPattern = !empty($activeMoment['is_major_holiday']) && !empty($activeMoment['moment_label_id'])
        ? ('%' . (string)$activeMoment['moment_label_id'] . '%')
        : '';

    if ($momentPattern !== '') {
        $stTrend = $pdo->prepare(
            "SELECT * FROM vist_editorial_articles
             WHERE status = 'published' AND trend_source_ref LIKE 'Google Trends ID%' AND CHAR_LENGTH(body_id) >= 3000
             ORDER BY (trend_source_ref LIKE ?) DESC, (DATE(created_at) = ?) DESC, created_at DESC, id DESC
             LIMIT 20"
        );
        $stTrend->execute([$momentPattern, $todayIso]);
    } else {
        $stTrend = $pdo->prepare(
            "SELECT * FROM vist_editorial_articles
             WHERE status = 'published' AND trend_source_ref LIKE 'Google Trends ID%' AND CHAR_LENGTH(body_id) >= 3000
             ORDER BY (DATE(created_at) = ?) DESC, created_at DESC, id DESC
             LIMIT 20"
        );
        $stTrend->execute([$todayIso]);
    }
    $trendRows = $stTrend->fetchAll();

    $usedIds = [];
    foreach ($trendRows as $tr) {
        $usedIds[(int)$tr['id']] = true;
    }

    $stAll = $pdo->query("SELECT * FROM vist_editorial_articles WHERE status = 'published' ORDER BY (CHAR_LENGTH(body_id) >= 3000) DESC, created_at DESC, id DESC LIMIT 40");
    $fallbackRows = [];
    if ($stAll) {
        foreach ($stAll->fetchAll() as $r) {
            if (!isset($usedIds[(int)$r['id']])) {
                $fallbackRows[] = $r;
            }
        }
    }

    if (!empty($fallbackRows)) {
        $daySeed = ((int)$nowWib->format('Y') * 366) + (int)$nowWib->format('z');
        $offset = $daySeed % count($fallbackRows);
        $fallbackRows = array_merge(array_slice($fallbackRows, $offset), array_slice($fallbackRows, 0, $offset));
    }

    $combined = array_merge($trendRows, $fallbackRows);
    return array_slice($combined, 0, $limit);
}

function editorial_get_by_slug(PDO $pdo, string $slug): ?array {
    ensure_editorial_articles_table($pdo);
    $clean = sanitize_url_slug($slug);
    if ($clean === '') {
        return null;
    }
    $st = $pdo->prepare("SELECT * FROM vist_editorial_articles WHERE slug = ? AND status = 'published' LIMIT 1");
    $st->execute([$clean]);
    $row = $st->fetch();
    if ($row) {
        try {
            $pdo->prepare('UPDATE vist_editorial_articles SET views = views + 1 WHERE id = ?')->execute([(int)$row['id']]);
        } catch (Throwable $e) {
        }
        return $row;
    }
    return null;
}

function editorial_category_badge(string $tag, string $lang = 'id'): string {
    return match ($tag) {
        'hunian' => $lang === 'en' ? 'Living & Boarding' : 'Hunian & Kos',
        'kuliner' => $lang === 'en' ? 'Food & Souvenirs' : 'Kuliner & Oleh-Oleh',
        'rental' => $lang === 'en' ? 'Transport & Rental' : 'Rental & Transportasi',
        'olahraga' => $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban',
        'laundry' => $lang === 'en' ? 'Laundry & Care' : 'Laundry & Perawatan',
        'tips' => $lang === 'en' ? 'Travel Tips' : 'Tips Perjalanan',
        default => $lang === 'en' ? 'Destinations' : 'Wisata Nusantara',
    };
}

function editorial_clean_trend_badge(string $kw, string $catTag = 'wisata', string $lang = 'id'): string {
    $t = trim(strip_tags($kw));
    $low = strtolower($t);
    $offTopic = ['waktu jumat', 'jadwal sholat', 'jadwal salat', 'sholat', 'imsak', 'togel', 'slot', 'gacor', 'skor bola', 'prediksi bola', 'live score', 'gempa hari ini'];
    foreach ($offTopic as $bad) {
        if (str_contains($low, $bad)) {
            $t = '';
            break;
        }
    }
    if ($t === '') {
        return $lang === 'en' ? 'VIST Editorial Pick' : 'Pilihan Redaksi VIST';
    }
    return $t;
}

function editorial_resolve_article_cover(array $art, array &$usedCovers = []): string {
    $cat = strtolower(trim((string)($art['category_tag'] ?? 'wisata')));
    $slug = strtolower(trim((string)($art['slug'] ?? '')));
    $title = strtolower(trim((string)($art['title_id'] ?? '') . ' ' . (string)($art['trend_keyword'] ?? '')));
    $hay = $title . ' ' . $slug;

    $pools = [
        'laundry' => [
            '/assets/laundry-dryclean-studio.webp',
            '/assets/laundry-folded-linen.webp',
            '/assets/laundry-wash-machines.webp',
            '/assets/laundry-courier-delivery.webp',
        ],
        'laundry_sneaker' => [
            '/assets/laundry-sneaker-spa.webp',
        ],
        'olahraga' => [
            '/assets/sport-padel-jakarta.webp',
            '/assets/sport-minisoccer-turf.webp',
            '/assets/sport-padel-indoor-bsd.webp',
            '/assets/sport-padel-bali.webp',
            '/assets/sport-badminton-hall.webp',
            '/assets/sport-tennis-bali.webp',
            '/assets/sport-bouldering-gym.webp',
        ],
        'rental_mobil' => [
            '/assets/cat-rental-mpv-bali.webp',
            '/assets/cat-rental-hiace-wisata.webp',
            '/assets/dest/bogor-sentul.webp',
        ],
        'rental_motor' => [
            '/assets/cat-rental-motor-scooter.webp',
        ],
        'hunian' => [
            '/assets/card-kos.webp',
            '/assets/hero-bedroom.webp',
            '/assets/hero-apartemen-skyline.webp',
            '/assets/card-homestay.webp',
            '/assets/hero-homestay-terrace.webp',
            '/assets/dest/apt-scbd.webp',
            '/assets/dest/apt-kcic-bandung.webp',
            '/assets/dest/apt-kuningan.webp',
            '/assets/dest/apt-dukuh-atas.webp',
            '/assets/dest/apt-tunjungan.webp',
        ],
        'kuliner' => [
            '/assets/cat-oleholeh-kopi-batik.webp',
            '/assets/cat-oleholeh-bakpia.webp',
            '/assets/cat-oleholeh-kue-tradisional.webp',
            '/assets/dest/kuliner-kopi-nusantara.webp',
            '/assets/dest/kuliner-bakpia.webp',
            '/assets/dest/oleh-batik.webp',
            '/assets/dest/kuliner-pie-susu.webp',
            '/assets/dest/kuliner-bika-ambon.webp',
        ],
        'wisata' => [
            '/assets/dest/bali.webp',
            '/assets/dest/bromo.webp',
            '/assets/dest/yogyakarta.webp',
            '/assets/dest/bali-nusa-penida.webp',
            '/assets/dest/danau-toba.webp',
            '/assets/dest/bogor-kebun-raya.webp',
            '/assets/dest/belitung.webp',
            '/assets/dest/banyuwangi.webp',
            '/assets/dest/bali-tanah-lot.webp',
            '/assets/dest/banda-neira.webp',
            '/assets/dest/labuan-bajo.webp',
            '/assets/dest/raja-ampat.webp',
        ],
        'tips' => [
            '/assets/dest/bogor-sentul.webp',
            '/assets/card-homestay.webp',
            '/assets/dest/bali-tanah-lot.webp',
            '/assets/dest/banyuwangi.webp',
            '/assets/dest/belitung.webp',
        ],
    ];

    $chosenPool = $pools['wisata'];
    // 1. Respect explicit vertical categories first (prevents slug keywords from hijacking category)
    if ($cat === 'laundry' || preg_match('/\b(laundry|setrika|dry\s*clean|cuci\s*pakaian|usia\s*pakaian|sneaker\s*spa)\b/i', $title)) {
        $chosenPool = preg_match('/\b(sepatu|sneaker|tas\s*kulit)\b/i', $title) ? $pools['laundry_sneaker'] : $pools['laundry'];
    } elseif ($cat === 'olahraga' || preg_match('/\b(padel|mini\s*soccer|olahraga\s*urban|badminton|tenis|futsal|lapangan)\b/i', $title)) {
        $chosenPool = $pools['olahraga'];
    } elseif ($cat === 'kuliner' || preg_match('/\b(oleh-?oleh|kopi|bakpia|kuliner|batik|wastra)\b/i', $title)) {
        $chosenPool = $pools['kuliner'];
    } elseif ($cat === 'rental' || preg_match('/\b(road\s*trip|sewa\s*mobil|rental\s*mobil|lepas\s*kunci|pengemudi|supir|roda|sewa\s*motor|skuter)\b/i', $title)) {
        if (preg_match('/\b(motor|skuter|scooter|vespa)\b/i', $title) && !preg_match('/\b(mobil|hiace|mpv|pengemudi|supir|keluarga)\b/i', $title)) {
            $chosenPool = $pools['rental_motor'];
        } else {
            $chosenPool = $pools['rental_mobil'];
        }
    } elseif ($cat === 'hunian' || preg_match('/\b(kos|apartemen|hunian|kontrakan|pindah\s*kos|ruang\s*hidup)\b/i', $title)) {
        $chosenPool = $pools['hunian'];
    } elseif (preg_match('/\b(desa\s*wisata|pancoh|yogyakarta|jogja|sleman|malioboro|prambanan)\b/i', $hay)) {
        $chosenPool = ['/assets/dest/pancoh-sleman.webp', '/assets/dest/yogyakarta.webp', '/assets/dest/jogja-prambanan.webp', '/assets/dest/bali.webp'];
    } elseif (preg_match('/\b(bali|ubud|uluwatu|nusa\s*penida|tanah\s*lot)\b/i', $hay)) {
        $chosenPool = ['/assets/dest/bali.webp', '/assets/hero-ubud-villa.webp', '/assets/dest/bali-tanah-lot.webp', '/assets/dest/bali-nusa-penida.webp'];
    } elseif (preg_match('/\b(bromo|malang|batu)\b/i', $hay)) {
        $chosenPool = ['/assets/dest/bromo.webp', '/assets/dest/banyuwangi.webp'];
    } elseif (preg_match('/\b(lombok|gili)\b/i', $hay)) {
        $chosenPool = ['/assets/dest/lombok.webp', '/assets/dest/lombok-gili.webp'];
    } elseif (preg_match('/\b(labuan\s*bajo|komodo)\b/i', $hay)) {
        $chosenPool = ['/assets/dest/labuan-bajo.webp'];
    } elseif (preg_match('/\b(raja\s*ampat|papua)\b/i', $hay)) {
        $chosenPool = ['/assets/dest/raja-ampat.webp'];
    } elseif (preg_match('/\b(danau\s*toba|toba|samosir)\b/i', $hay)) {
        $chosenPool = ['/assets/dest/danau-toba.webp'];
    } elseif (isset($pools[$cat])) {
        $chosenPool = $pools[$cat];
    }

    if (preg_match('/(tahun\s*baru|new\s*year|kembang\s*api)/i', $title) && empty($usedCovers['/assets/artikel-tahun-baru-fireworks.webp']) && $cat === 'wisata') {
        $chosenPool = array_merge(['/assets/artikel-tahun-baru-fireworks.webp'], $chosenPool);
    }

    $pubDir = dirname(__DIR__) . '/public_html';
    $validPool = array_values(array_filter($chosenPool, static fn (string $p): bool => is_file($pubDir . $p)));
    if (empty($validPool)) {
        $validPool = ['/assets/dest/bali.webp', '/assets/card-homestay.webp', '/assets/card-kos.webp'];
    }

    $seed = abs(crc32($slug !== '' ? $slug : $title));
    $n = count($validPool);
    for ($i = 0; $i < $n; $i++) {
        $cand = $validPool[($seed + $i) % $n];
        if (empty($usedCovers[$cand])) {
            $usedCovers[$cand] = true;
            return $cand;
        }
    }
    $fallback = $validPool[$seed % $n];
    $usedCovers[$fallback] = true;
    return $fallback;
}

