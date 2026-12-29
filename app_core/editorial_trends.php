<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/cms.php';
require_once __DIR__ . '/affiliates.php';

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
                trend_source_ref VARCHAR(255) NOT NULL DEFAULT 'Google Trends Indonesia',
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
        }
        $ready = true;
    } catch (Throwable $e) {
    }
}

function editorial_seed_initial_articles(PDO $pdo): void {
    $seeds = [
        [
            'slug' => 'panduan-liburan-hemat-desa-wisata-yogyakarta-dan-bali',
            'trend_keyword' => 'Liburan Desa Wisata Nusantara',
            'trend_traffic' => '50K+ pencarian',
            'trend_source_ref' => 'Google Trends Indonesia (ID)',
            'title_id' => 'Mengapa Desa Wisata Kini Lebih Dicari daripada Hotel Besar di Pusat Kota?',
            'title_en' => 'Why Indonesian Tourism Villages Are Outpacing Big-City Hotels This Season',
            'excerpt_id' => 'Tren pencarian liburan di Indonesia bergeser ke suasana tenang, homestay milik warga, dan pengalaman kuliner lokal tanpa antrean panjang.',
            'excerpt_en' => 'Indonesian travel searches are shifting toward quiet village stays, local-hosted homestays, and authentic culinary trails without crowded queues.',
            'body_id' => "Beberapa bulan terakhir, pola pencarian wisata di Google Trends Indonesia menunjukkan perubahan yang cukup jelas. Alih-alih hanya mencari hotel berbintang di titik macet pusat kota, banyak keluarga dan pekerja jarak jauh mulai melirik desa wisata seperti Pancoh di Sleman, pinggiran Ubud, hingga kawasan sejuk Dieng dan Batu.\n\nAlasannya sederhana dan sangat masuk akal: ritme liburan terasa jauh lebih manusiawi. Bangun pagi dengan udara sawah, ngobrol langsung bersama pemilik homestay, lalu mencicipi sarapan rumahan memberi pengalaman yang sulit ditiru kamar hotel standar. Dari sisi anggaran, menginap di homestay atau penginapan lokal langsung ke pemilik juga menghemat selisih biaya perantara hingga puluhan persen.\n\nAgar perjalanan tetap nyaman, ada tiga hal praktis yang layak disiapkan sebelum berangkat. Pertama, pastikan akses kendaraan dari stasiun atau bandara sudah jelas—jika membawa keluarga, menyewa mobil lokal dengan supir yang hafal jalur desa jauh lebih hemat tenaga. Kedua, tanyakan ketersediaan parkir, sinyal internet, dan jam check-in langsung ke pengelola lewat WhatsApp sebelum transfer uang muka. Ketiga, sisihkan waktu setengah hari untuk mampir ke toko oleh-oleh dan sentra kerajinan warga setempat agar perjalanan membawa pulang cerita sekaligus mendukung ekonomi lokal.",
            'body_en' => "Over the past few months, search patterns on Google Trends Indonesia reveal a clear shift in how travelers plan their getaways. Rather than crowding into big-city hotels surrounded by traffic, families and remote workers are increasingly searching for tranquil tourism villages such as Pancoh in Sleman, the outskirts of Ubud, and the cool highlands of Dieng and Batu.\n\nThe appeal is refreshingly practical: the pace feels genuinely human. Waking up to rice-field air, chatting directly with local hosts, and enjoying home-cooked breakfasts offer warmth that cookie-cutter rooms rarely match. Booking directly with homestay and lodge owners also avoids steep third-party platform commissions.\n\nTo make the most of a village stay, prepare three simple details ahead of time. Confirm your transport from the nearest station or airport—hiring a local rental car with a driver who knows rural roads saves hours. Verify parking, Wi-Fi stability, and check-in hours directly with the host before sending any deposit. Finally, leave half a day to visit neighborhood souvenir shops and craft studios so your trip supports the community directly.",
            'category_tag' => 'wisata',
            'read_minutes' => 3,
            'cover_image' => '/assets/dest/yogyakarta.webp',
            'model_used' => 'editorial-seed',
        ],
        [
            'slug' => 'cara-cerdas-pilih-kos-dan-apartemen-dekat-kampus-kantor',
            'trend_keyword' => 'Kos Eksklusif & Apartemen Dekat KRL',
            'trend_traffic' => '20K+ pencarian',
            'trend_source_ref' => 'Google Trends Indonesia (ID)',
            'title_id' => 'Checklist 5 Menit Sebelum Deal Kos atau Apartemen Dekat Kampus & Jalur KRL',
            'title_en' => 'A 5-Minute Checklist Before Signing a Boarding Room or City Apartment Near Transit',
            'excerpt_id' => 'Jangan hanya terpaku pada foto kamar yang terang—cek sirkulasi udara, skema token listrik, hingga jarak jalan kaki ke transportasi umum.',
            'excerpt_en' => 'Look beyond bright listing photos: verify airflow, electricity billing, water pressure, and real walking distance to commuter stations.',
            'body_id' => "Menjelang semester baru dan rotasi kerja tahunan, pencarian kos eksklusif dan apartemen studio di sekitar BSD, Tangerang, Depok, Yogyakarta, dan Bandung selalu melonjak tajam di Google Trends. Masalahnya, banyak calon penghuni baru menyesal setelah minggu pertama karena terburu-buru memilih hanya dari foto kamar.\n\nSebelum memutuskan membayar uang muka, luangkan lima menit untuk memeriksa empat hal yang paling memengaruhi kenyamanan harian. Pertama, cek biaya tersembunyi seperti listrik token versus bulanan, IPL apartemen, iuran sampah, serta aturan parkir motor atau mobil. Tarif dasar yang terlihat sedikit lebih murah sering kali justru lebih mahal setelah semua komponen digabung.\n\nKedua, uji sinyal seluler dan kecepatan WiFi di sudut kamar tempat meja kerja diletakkan—bukan di lobi. Ketiga, perhatikan ventilasi cahaya alami serta jam akses keluar-masuk gerbang agar sesuai dengan jadwal kuliah atau lembur kantor. Terakhir, selalu komunikasikan detail kamar dan minta video singkat kondisi terbaru langsung ke pemilik kos melalui kontak terverifikasi sebelum mentransfer dana.",
            'body_en' => "Ahead of new university semesters and job relocations, searches for boarding rooms and studio apartments around BSD, Tangerang, Depok, Yogyakarta, and Bandung consistently climb on Google Trends. Yet many renters still regret rushing a decision based solely on bright listing photos.\n\nBefore paying a deposit, take five minutes to verify four everyday essentials. First, clarify recurring extras such as prepaid electricity tokens, apartment maintenance fees (IPL), and parking rates—a lower base rent can easily cost more once utilities are added.\n\nSecond, check cellular reception and Wi-Fi speed right at the desk corner inside the room, not in the lobby. Third, inspect natural airflow and gate access hours so they fit late shifts or evening classes. Finally, confirm current room availability via a quick live video tour directly with the verified host before transferring any payment.",
            'category_tag' => 'hunian',
            'read_minutes' => 3,
            'cover_image' => '/assets/card-kos.webp',
            'model_used' => 'editorial-seed',
        ],
        [
            'slug' => 'tips-buru-oleh-oleh-dan-sewa-kendaraan-saat-liburan',
            'trend_keyword' => 'Rental Mobil & Oleh-Oleh Khas Daerah',
            'trend_traffic' => '20K+ pencarian',
            'trend_source_ref' => 'Google Trends Indonesia (ID)',
            'title_id' => 'Strategi Mengatur Sewa Kendaraan & Belanja Oleh-Oleh Agar Liburan Bebas Drama',
            'title_en' => 'Smart Ways to Plan Local Vehicle Rentals and Regional Souvenir Shopping',
            'excerpt_id' => 'Dari memilih lepas kunci atau pakai supir sampai cara memastikan oleh-oleh makanan tetap segar saat dibawa pulang naik pesawat atau kereta.',
            'excerpt_en' => 'From choosing self-drive versus local drivers to keeping regional snacks fresh for flights and train rides home.',
            'body_id' => "Dua hal yang paling sering baru dicari di menit-menit terakhir saat berlibur adalah jasa rental kendaraan dan toko oleh-oleh yang autentik. Data pencarian harian Google Trends Indonesia memperlihatkan lonjakan tinggi setiap akhir pekan untuk kata kunci sewa mobil bandara, rental motor stasiun, hingga bakpia dan kopi khas daerah.\n\nUntuk urusan transportasi, tentukan dulu karakter rute perjalanan. Bila hanya berkeliling di dalam kota yang padat seperti Malioboro, Bandung, atau Canggu, rental motor matic jauh lebih gesit dan bebas pusing mencari parkir. Namun untuk rombongan keluarga atau rute perbukitan dan antar-kabupaten, menyewa mobil bersama pengemudi lokal sering kali lebih aman dan menghemat waktu karena mereka sudah paham jam macet serta jalur alternatif.\n\nSementara untuk belanja buah tangan, pilih toko oleh-oleh lokal yang mencantumkan tanggal produksi jelas, opsi kemasan vakum, atau layanan kirim luar kota. Jangan ragu menanyakan varian favorit dan jam buka toko lewat WhatsApp sebelum meluncur agar tidak kehabisan produk unggulan di sore hari.",
            'body_en' => "Two travel essentials are almost always searched at the last minute: reliable local vehicle rentals and authentic regional souvenir shops. Daily Indonesian search spikes every weekend reflect surging demand for airport car rentals, station scooters, and local delicacies from bakpia to single-origin coffee.\n\nStart by matching your vehicle to the route. For dense heritage centers like Yogyakarta, Bandung, or Canggu, an automatic scooter saves hours of traffic and parking stress. For families or highland routes across districts, booking a car with a local driver keeps the trip relaxed and avoids unfamiliar mountain detours.\n\nWhen picking up souvenirs, prioritize established local shops that offer clear production dates, vacuum-sealed packaging, or nationwide shipping. Messaging the shop owner beforehand via WhatsApp ensures your favorite items are still warm and in stock when you arrive.",
            'category_tag' => 'kuliner',
            'read_minutes' => 3,
            'cover_image' => '/assets/hero-beach.webp',
            'model_used' => 'editorial-seed',
        ],
    ];
    $stmt = $pdo->prepare(
        "INSERT IGNORE INTO vist_editorial_articles
         (slug, trend_keyword, trend_traffic, trend_source_ref, title_id, title_en, excerpt_id, excerpt_en, body_id, body_en, category_tag, read_minutes, cover_image, model_used, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published')"
    );
    foreach ($seeds as $s) {
        $stmt->execute([
            $s['slug'], $s['trend_keyword'], $s['trend_traffic'], $s['trend_source_ref'],
            $s['title_id'], $s['title_en'], $s['excerpt_id'], $s['excerpt_en'],
            $s['body_id'], $s['body_en'], $s['category_tag'], $s['read_minutes'],
            $s['cover_image'], $s['model_used'],
        ]);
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

function editorial_pick_best_trend(array $trends): array {
    $travelRx = '/(wisata|libur|liburan|hotel|vila|villa|kos|apartemen|homestay|mudik|tiket|kereta|pesawat|kuliner|oleh[- ]?oleh|kopi|batik|rental|mobil|motor|bali|jogja|yogyakarta|bandung|malang|lombok|bromo|dieng|semarang|surabaya|jakarta|bogor|puncak|pantai|gunung|cuaca|hujan|long\s*weekend|cuti|bandara|stasiun)/i';
    $sensitiveRx = '/(bunuh|tewas|kecelakaan|korupsi|narkoba|judi|slot|porn|bokep|tawuran|perang|bom|teror|skandal|cerai|kriminal|penjara)/i';

    foreach ($trends as $t) {
        $hay = $t['keyword'] . ' ' . $t['news_title'];
        if (preg_match($sensitiveRx, $hay)) {
            continue;
        }
        if (preg_match($travelRx, $hay)) {
            return $t;
        }
    }
    foreach ($trends as $t) {
        $hay = $t['keyword'] . ' ' . $t['news_title'];
        if (!preg_match($sensitiveRx, $hay)) {
            return $t;
        }
    }
    return [
        'keyword' => 'Rekomendasi Wisata & Hunian Nyaman Indonesia ' . date('Y'),
        'traffic' => 'Tren Musiman',
        'news_title' => 'Tren perjalanan domestik, homestay lokal, kuliner daerah, dan rental kendaraan di Indonesia',
        'news_source' => 'Google Trends Indonesia',
    ];
}

function editorial_cover_for_category(string $cat): string {
    return match ($cat) {
        'hunian' => '/assets/card-kos.webp',
        'kuliner' => '/assets/dest/yogyakarta.webp',
        'rental' => '/assets/hero-beach.webp',
        'tips' => '/assets/card-homestay.webp',
        default => '/assets/dest/bali.webp',
    };
}

function editorial_generate_from_trends(PDO $pdo, bool $force = false): array {
    ensure_editorial_articles_table($pdo);
    $lastGen = (int)cms_get_setting($pdo, 'editorial_last_gen_ts', '0');
    if (!$force && $lastGen > 0 && (time() - $lastGen) < 86400) {
        return ['ok' => true, 'skipped' => true, 'notice' => 'Artikel tren terbaru hari ini sudah tersedia.'];
    }

    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    if ($apiKey === '' || !function_exists('curl_init') || !function_exists('call_gemini_free_cascade')) {
        return ['ok' => false, 'error' => 'Gemini API Key belum aktif untuk membuat artikel otomatis.'];
    }

    // Lock immediately to prevent concurrent generation bursts
    if (function_exists('cms_set_setting')) {
        cms_set_setting($pdo, 'editorial_last_gen_ts', (string)time());
    }

    $trends = editorial_fetch_google_trends_id();
    $picked = editorial_pick_best_trend($trends);
    $kw = (string)$picked['keyword'];
    $traffic = (string)($picked['traffic'] ?: 'Trending ID');
    $newsTitle = (string)$picked['news_title'];
    $newsSource = (string)($picked['news_source'] ?: 'Google Trends Indonesia');
    $todayLabel = date('d M Y');

    $sysPrompt = "Kamu adalah jurnalis majalah gaya hidup & perjalanan Indonesia senior (seperti Kompas Travel / Manual Jakarta) untuk situs VIST (vist.my.id — direktori penginapan, homestay, kos, apartemen, toko oleh-oleh, dan rental kendaraan lokal Indonesia).\n"
        . "ATURAN GAYA PENULISAN MANUSIAWI (WAJIB):\n"
        . "1. Tulis artikel yang hangat, tajam, konkret, dan terasa 100% ditulis manusia berpengalaman.\n"
        . "2. DILARANG KERAS memakai klise AI seperti 'Dalam era digital saat ini', 'Tidak dapat dipungkiri', 'Kesimpulannya', 'Sebagai AI', atau daftar bernomor yang kaku.\n"
        . "3. Gunakan 3 paragraf mengalir yang padat wawasan praktis (220–320 kata per bahasa), hubungkan secara alami antara topik tren Google Trends Indonesia hari ini dengan pengalaman mencari penginapan/homestay/kos/oleh-oleh/rental kendaraan di Indonesia.\n"
        . "4. JANGAN mengarang statistik atau berita palsu di luar referensi tren yang diberikan.\n"
        . "5. Buat versi Bahasa Indonesia (EYD V) dan terjemahan Bahasa Inggris yang sama-sama natural.\n"
        . 'Balas HANYA JSON murni valid dengan kunci: {"title_id":"...","title_en":"...","excerpt_id":"1-2 kalimat maks 180 karakter","excerpt_en":"1-2 sentences max 180 chars","body_id":"3 paragraf dipisah \\n\\n","body_en":"3 paragraphs separated by \\n\\n","category_tag":"wisata|hunian|kuliner|rental|tips","read_minutes":3}';

    $userData = "DATA_GOOGLE_TRENDS_INDONESIA ({$todayLabel}):\n" . json_encode([
        'trend_keyword' => $kw,
        'approx_traffic' => $traffic,
        'related_headline' => $newsTitle,
        'source' => $newsSource,
    ], JSON_UNESCAPED_UNICODE);

    $payload = [
        'systemInstruction' => ['parts' => [['text' => $sysPrompt]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => $userData]]]],
        'generationConfig' => [
            'temperature' => 0.65,
            'maxOutputTokens' => 2048,
            'responseMimeType' => 'application/json',
        ],
    ];

    $preferred = trim((string)($cfg['gemini_model'] ?? 'gemini-2.5-flash-lite'));
    $validator = static fn ($obj): bool => is_array($obj)
        && !empty($obj['title_id']) && is_string($obj['title_id'])
        && !empty($obj['body_id']) && is_string($obj['body_id'])
        && strlen(trim($obj['body_id'])) >= 180;

    $res = call_gemini_free_cascade($apiKey, $preferred, $payload, microtime(true) + 18.0, 9, $validator);
    if (empty($res['ok']) || !is_array($res['parsed'])) {
        return ['ok' => false, 'error' => 'Gemini belum dapat menyusun artikel saat ini. Coba beberapa saat lagi.'];
    }

    $p = $res['parsed'];
    $titleId = editorial_safe_substr(trim(strip_tags((string)$p['title_id'])), 190);
    $titleEn = editorial_safe_substr(trim(strip_tags((string)($p['title_en'] ?? $titleId))), 190);
    $excerptId = editorial_safe_substr(trim(strip_tags((string)($p['excerpt_id'] ?? ''))), 300);
    $excerptEn = editorial_safe_substr(trim(strip_tags((string)($p['excerpt_en'] ?? $excerptId))), 300);
    $bodyId = trim(strip_tags((string)$p['body_id']));
    $bodyEn = trim(strip_tags((string)($p['body_en'] ?? $bodyId)));
    $catTag = strtolower(trim((string)($p['category_tag'] ?? 'wisata')));
    if (!in_array($catTag, ['wisata', 'hunian', 'kuliner', 'rental', 'tips'], true)) {
        $catTag = 'wisata';
    }
    $readMin = max(2, min(8, (int)($p['read_minutes'] ?? 3)));
    if ($excerptId === '') {
        $excerptId = editorial_safe_substr(preg_replace('/\s+/', ' ', $bodyId) ?? $bodyId, 175) . '…';
    }
    if ($excerptEn === '') {
        $excerptEn = editorial_safe_substr(preg_replace('/\s+/', ' ', $bodyEn) ?? $bodyEn, 175) . '…';
    }

    $baseSlug = make_slug($titleId);
    if ($baseSlug === '') {
        $baseSlug = 'jurnal-vist-' . date('Ymd-His');
    }
    $slug = editorial_safe_substr($baseSlug, 150) . '-' . date('ymd');
    $chk = $pdo->prepare('SELECT id FROM vist_editorial_articles WHERE slug = ? LIMIT 1');
    $chk->execute([$slug]);
    if ($chk->fetchColumn()) {
        $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    }

    $cover = editorial_cover_for_category($catTag);
    $modelUsed = (string)($res['model_used'] ?? 'gemini-2.5-flash-lite');
    $srcRef = 'Google Trends Indonesia · ' . $todayLabel . ($newsSource !== '' && $newsSource !== 'Google Trends Indonesia' ? ' (' . $newsSource . ')' : '');

    $ins = $pdo->prepare(
        "INSERT INTO vist_editorial_articles
         (slug, trend_keyword, trend_traffic, trend_source_ref, title_id, title_en, excerpt_id, excerpt_en, body_id, body_en, category_tag, read_minutes, cover_image, model_used, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published')"
    );
    $ins->execute([
        $slug, $kw, $traffic, editorial_safe_substr($srcRef, 250),
        $titleId, $titleEn, $excerptId, $excerptEn, $bodyId, $bodyEn,
        $catTag, $readMin, $cover, $modelUsed,
    ]);

    return [
        'ok' => true,
        'slug' => $slug,
        'title' => $titleId,
        'trend' => $kw,
        'model' => $modelUsed,
        'notice' => 'Artikel baru berhasil disusun dari tren "' . $kw . '" (' . $modelUsed . ').',
    ];
}

function editorial_get_latest(PDO $pdo, int $limit = 3): array {
    ensure_editorial_articles_table($pdo);
    $lim = max(1, min(12, $limit));
    $st = $pdo->prepare("SELECT * FROM vist_editorial_articles WHERE status = 'published' ORDER BY created_at DESC, id DESC LIMIT ?");
    $st->bindValue(1, $lim, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll() ?: [];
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
        'tips' => $lang === 'en' ? 'Travel Tips' : 'Tips Perjalanan',
        default => $lang === 'en' ? 'Destinations' : 'Wisata Nusantara',
    };
}
