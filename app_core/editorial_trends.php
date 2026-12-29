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
            'trend_source_ref' => 'Redaksi VIST · Tren Indonesia',
            'title_id' => 'Mengapa Desa Wisata Kini Lebih Dicari daripada Hotel Besar di Pusat Kota?',
            'title_en' => 'Why Indonesian Tourism Villages Are Outpacing Big-City Hotels This Season',
            'excerpt_id' => 'Tren pencarian liburan di Indonesia bergeser ke suasana tenang, homestay milik warga, dan pengalaman kuliner lokal tanpa antrean panjang.',
            'excerpt_en' => 'Indonesian travel searches are shifting toward quiet village stays, local-hosted homestays, and authentic culinary trails without crowded queues.',
            'body_id' => "Beberapa bulan terakhir, cara pelancong di Indonesia merencanakan liburan akhir pekan tampak berubah cukup terasa. Jika beberapa tahun lalu banyak orang rela berdesakan di pusat kota besar demi berfoto di spot populer, kini semakin banyak keluarga dan pekerja muda yang justru mencari ketenangan di desa wisata, lereng perbukitan, serta pesisir yang masih asri. Perjalanan singkat dua hingga tiga hari—yang sering disebut sebagai jeda pulih—menjadi pilihan paling masuk akal karena tidak menuntut cuti panjang, namun tetap memberi ruang bernapas dari rutinitas layar dan kemacetan harian.\n\nKawasan penyangga seperti Sleman di lereng Merapi, perbukitan sejuk di sekitar Bandung Utara, hingga sudut-sudut tenang di Ubud dan Lombok mulai kebanjiran pencarian penginapan bernuansa lokal. Daya tariknya bukan lagi sekadar kolam renang megah atau lobi berbintang, melainkan pengalaman yang terasa lebih manusiawi: bangun pagi ditemani udara berkabut, menyeduh kopi sangrai petani setempat, lalu berjalan kaki menyusuri pematang sawah atau jalur sungai yang terawat. Di desa ekowisata, anak-anak pun bisa belajar membatik, mengenal tanaman rempah, hingga melihat langsung proses pengolahan pangan warga tanpa harus terburu-buru mengejar jadwal tur yang kaku.\n\nAgar akhir pekan Anda benar-benar terasa santai dan bebas drama, ada tiga kebiasaan kecil yang layak diterapkan sejak seminggu sebelum berangkat. Pertama, pilih homestay, vila, atau penginapan yang menampilkan informasi jarak nyata ke titik wisata utama, akses parkir kendaraan, serta rincian fasilitas kebersihan dan keselamatan secara terbuka. Jangan ragu menghubungi pengelola secara langsung melalui WhatsApp untuk menanyakan kondisi jalan menuju lokasi—terutama bila Anda membawa orang tua atau balita.\n\nKedua, atur ritme perjalanan secara wajar. Kesalahan paling umum saat liburan singkat adalah memadatkan lima hingga enam destinasi dalam satu hari, sehingga waktu justru habis di perjalanan dan tubuh pulang dalam keadaan lebih lelah. Cukup pilih dua titik utama per hari, sisakan sore hari untuk duduk santai di teras penginapan, dan biarkan waktu mengalir tanpa tekanan.\n\nKetiga, sempatkan mampir ke toko oleh-oleh dan sentra kerajinan warga di sekitar destinasi sebelum pulang. Selain mendapatkan jajanan khas yang masih hangat dan kopi daerah yang segar, setiap rupiah yang Anda belanjakan langsung menggerakkan ekonomi keluarga setempat. Pada akhirnya, liburan terbaik bukanlah tentang seberapa jauh Anda pergi, melainkan seberapa tenang hati Anda saat kembali ke rumah.",
            'body_en' => "Over the past few months, the way travelers across Indonesia plan their weekend escapes has shifted noticeably. Where crowded city landmarks once dominated short itineraries, more families and young professionals are now deliberately seeking quieter tourism villages, cool highland slopes, and unhurried coastal corners. A two-to-three-day restorative break has become the most realistic way to recharge—it requires little or no annual leave, yet offers genuine distance from traffic, notifications, and weekday fatigue.\n\nSurrounding countryside pockets such as Sleman along the slopes of Mount Merapi, the breezy hills north of Bandung, and the calmer edges of Ubud and Lombok are drawing steady interest for locally run homestays and villas. Their appeal no longer rests on grand lobbies or oversized pools, but on an atmosphere that feels personal and grounded: waking up to misty morning air, sipping locally roasted coffee on a wooden terrace, and strolling along rice terraces or clear village streams. For families traveling with children, eco-tourism villages also turn leisure into meaningful discovery—from watching batik artisans work to tasting seasonal farm produce at an unhurried pace.\n\nTo make sure your short getaway stays genuinely relaxing from departure to return, three simple habits go a long way. First, prioritize homestays or lodges that clearly disclose real travel times to nearby landmarks, parking access, and practical cleanliness and safety standards. Take two minutes to message the host directly on WhatsApp to confirm road access, check-in flexibility, and room suitability—especially if you are traveling with elderly parents or young children.\n\nSecond, protect your itinerary from overcrowding. The quickest way to ruin a weekend trip is squeezing five attractions into a single day, leaving everyone exhausted in transit. Limit yourself to two meaningful stops a day, keep the late afternoon open for rest, and let conversations unfold naturally.\n\nThird, set aside an hour before heading home to visit a neighborhood souvenir shop or local craft corner. You will bring back fresher regional pastries, authentic batik, and single-origin coffee while directly supporting local households. In the end, a memorable trip is rarely measured by how many checkpoints you tick off—it is measured by how refreshed you feel when Monday morning arrives.",
            'category_tag' => 'wisata',
            'read_minutes' => 5,
            'cover_image' => '/assets/cat-oleholeh-bakpia.webp',
            'model_used' => 'editorial-seed',
        ],
        [
            'slug' => 'cara-cerdas-pilih-kos-dan-apartemen-dekat-kampus-kantor',
            'trend_keyword' => 'Kos Eksklusif & Apartemen Dekat KRL',
            'trend_traffic' => '20K+ pencarian',
            'trend_source_ref' => 'Redaksi VIST · Tren Indonesia',
            'title_id' => 'Checklist 5 Menit Sebelum Deal Kos atau Apartemen Dekat Kampus & Jalur KRL',
            'title_en' => 'A 5-Minute Checklist Before Signing a Boarding Room or City Apartment Near Transit',
            'excerpt_id' => 'Jangan hanya terpaku pada foto kamar yang terang—cek sirkulasi udara, skema token listrik, hingga jarak jalan kaki ke transportasi umum.',
            'excerpt_en' => 'Look beyond bright listing photos: verify airflow, electricity billing, water pressure, and real walking distance to commuter stations.',
            'body_id' => "Menjelang pergantian semester kuliah dan masa penempatan kerja baru, pencarian kos eksklusif serta apartemen studio di kawasan penyangga seperti BSD, Tangerang Selatan, Sleman, Depok, hingga koridor perkantoran Jakarta kembali meningkat tajam. Namun, di balik foto kamar yang tampak estetik di layar ponsel, tidak sedikit pencari hunian yang baru menyadari kendala nyata setelah kunci diserahkan—mulai dari sirkulasi udara yang pengap, sinyal internet yang tersendat saat rapat daring, hingga biaya tambahan listrik dan parkir yang tidak dijelaskan sejak awal.\n\nKarena tempat tinggal akan memengaruhi kualitas istirahat sekaligus produktivitas Anda setiap hari, memilih kos atau apartemen sebaiknya tidak dilakukan secara tergesa-gesa. Langkah paling krusial adalah mengukur jarak tempuh pada jam sibuk pagi dan sore hari, bukan sekadar melihat angka kilometer di peta. Hunian yang berjarak sepuluh menit dengan berjalan kaki ke stasiun KRL, halte bus trans, atau gerbang kampus sering kali jauh lebih hemat energi dan ongkos bulanan dibandingkan kamar yang sedikit lebih murah namun mengharuskan Anda berganti kendaraan dua kali setiap hari.\n\nSaat melakukan survei langsung maupun panggilan video dengan pengelola, perhatikan detail-detail kecil yang sering luput dari perhatian. Cek tekanan air kamar mandi, pastikan jendela kamar mendapat cahaya matahari yang cukup agar ruangan tidak lembap, dan tanyakan posisi tempat parkir serta keamanan akses keluar-masuk pada malam hari. Pastikan pula apakah hunian menerapkan tata kelola kebersihan area bersama secara rutin, memiliki jalur evakuasi yang jelas, serta menyediakan tempat sampah terpilah yang rapi.\n\nDari sisi keuangan, biasakan meminta rincian biaya secara tertulis sebelum mentransfer uang muka. Tanyakan dengan terang komponen apa saja yang sudah termasuk dalam tarif bulanan—apakah mencakup iuran kebersihan, Wi-Fi, air bersih, parkir kendaraan, atau ada sistem token listrik terpisah serta uang jaminan yang dikembalikan di akhir masa sewa. Kejelasan di awal bukan tanda ketidakpercayaan, melainkan cara paling dewasa untuk menjaga hubungan baik antara penghuni dan pemilik hunian.\n\nTerakhir, hindari terburu-buru mengirim tanda jadi sebelum melihat kamar secara nyata atau memverifikasi identitas pengelola secara langsung. Dengan sedikit ketelitian di minggu pertama, Anda akan mendapatkan ruang pulang yang tenang, aman, dan benar-benar mendukung langkah studi maupun karier Anda sepanjang tahun.",
            'body_en' => "Ahead of new university semesters and annual job relocations, searches for boarding rooms and studio apartments across key commuter hubs—from BSD and South Tangerang to Sleman, Depok, and Jakarta's business districts—rise sharply. Yet behind polished room photos on a phone screen, many newcomers only discover everyday frustrations after moving in: stuffy airflow, unstable Wi-Fi during video calls, or unexpected monthly surcharges for electricity, water, and parking that were never mentioned upfront.\n\nBecause your living space directly shapes both your rest and daily focus, choosing a boarding room or studio deserves calm, methodical attention. Start by checking actual commute times during weekday rush hours rather than relying solely on map distance. A room within a ten-minute walk of a commuter rail station, bus stop, or campus gate frequently saves far more time and monthly transport cost than a slightly cheaper listing that forces two transfers every morning.\n\nDuring an in-person visit or live video walkthrough with the host, inspect the practical details that photos rarely show. Test water pressure in the bathroom, check whether natural daylight reaches the room to prevent dampness, and ask about overnight gate security, CCTV coverage, and parking space. It is equally worth checking whether shared corridors and kitchens are cleaned regularly and whether basic safety essentials—such as clear exit routes and fire extinguishers—are properly maintained.\n\nBefore sending any deposit, request a clear written breakdown of every monthly component. Confirm whether Wi-Fi, trash collection, water, and parking are included in the base rate, how prepaid electricity tokens are metered, and under what exact conditions the security deposit is refunded at move-out. Transparent terms from day one protect both tenant and landlord from avoidable misunderstandings later.\n\nAbove all, resist pressure to transfer booking fees before seeing the actual unit and speaking directly with the verified owner or manager. Spending an extra afternoon verifying these essentials pays off all year long in peace of mind, predictable budgeting, and a genuinely comfortable place to come home to.",
            'category_tag' => 'hunian',
            'read_minutes' => 5,
            'cover_image' => '/assets/card-kos.webp',
            'model_used' => 'editorial-seed',
        ],
        [
            'slug' => 'tips-buru-oleh-oleh-dan-sewa-kendaraan-saat-liburan',
            'trend_keyword' => 'Rental Mobil & Oleh-Oleh Khas Daerah',
            'trend_traffic' => '20K+ pencarian',
            'trend_source_ref' => 'Redaksi VIST · Tren Indonesia',
            'title_id' => 'Strategi Mengatur Sewa Kendaraan & Belanja Oleh-Oleh Agar Liburan Bebas Drama',
            'title_en' => 'Smart Ways to Plan Local Vehicle Rentals and Regional Souvenir Shopping',
            'excerpt_id' => 'Dari memilih lepas kunci atau pakai supir sampai cara memastikan oleh-oleh makanan tetap segar saat dibawa pulang naik pesawat atau kereta.',
            'excerpt_en' => 'From choosing self-drive versus local drivers to keeping regional snacks fresh for flights and train rides home.',
            'body_id' => "Ada dua kebutuhan perjalanan yang hampir selalu baru dicari pada menit-menit terakhir saat liburan, padahal keduanya sangat menentukan kenyamanan rombongan: jasa rental kendaraan lokal dan toko oleh-oleh khas daerah. Ketika dicari secara tergesa-gesa di bandara atau stasiun, pelancong kerap menerima armada yang kurang terawat, rincian tarif yang membingungkan, atau buah tangan yang harganya jauh di atas harga wajar dengan kualitas rasa yang biasa saja.\n\nUntuk urusan rental mobil, motor, maupun minibus wisata, kunci ketenangan ada pada transparansi sejak percakapan pertama. Sebelum menyepakati pesanan, pastikan Anda menanyakan tahun keluaran kendaraan, kondisi kelayakan jalan, status STNK aktif, serta rincian tarif harian secara utuh—apakah lepas kunci atau sudah termasuk jasa pengemudi lokal, bahan bakar, tol, dan uang makan supir. Bagi keluarga besar atau rombongan kerja, memilih minibus wisata dengan pengemudi lokal berpengalaman sering kali jauh lebih efisien karena Anda tidak perlu kelelahan membaca rute pegunungan yang sempit dan bisa langsung mendapat saran jam kunjungan terbaik.\n\nKebiasaan penting lainnya saat serah terima unit adalah mendokumentasikan kondisi bodi kendaraan, indikator bahan bakar, dan kelengkapan helm atau sabuk pengaman bersama pihak pengelola. Langkah sederhana berdurasi dua menit ini melindungi penyewa sekaligus penyedia rental dari kesalahpahaman saat pengembalian unit. Pastikan juga Anda memahami aturan batas waktu pemakaian harian, tarif lembur per jam, serta ketentuan uang jaminan secara tertulis.\n\nSementara itu, saat memilih toko oleh-oleh dan kuliner khas daerah, jangan ragu mencari gerai lokal yang memproduksi atau mengambil langsung dari pengrajin setempat. Periksa selalu tanggal produksi, masa simpan, keutuhan kemasan, serta kejelasan label komposisi dan kehalalan—terutama bila Anda membawa pulang kue basah, bakpia hangat, lapis legit, atau sambal kemasan untuk perjalanan darat dan udara yang panjang.\n\nMenyiapkan daftar toko oleh-oleh dan menghubungi penyedia rental kendaraan terpercaya sejak dua hari sebelum keberangkatan akan menghemat banyak waktu di lapangan. Perjalanan pun terasa lebih tertata: kendaraan nyaman melaju tanpa kendala, dan setiap kotak buah tangan yang Anda bagikan kepada keluarga maupun rekan kerja benar-benar membawa cita rasa asli daerah yang Anda kunjungi.",
            'body_en' => "Two travel essentials are almost always left until the last minute, even though they shape the entire trip experience: a dependable local vehicle rental and an authentic regional souvenir shop. When arranged hastily at an airport curb or train station exit, travelers often end up with poorly maintained vehicles, unclear overtime charges, or overpriced snacks that lack genuine local flavor.\n\nWhen booking a car, scooter, or group tour minibus, peace of mind begins with full transparency in your very first message. Ask for the vehicle year, roadworthiness condition, active registration status, and a complete breakdown of the daily rate—clarifying whether the quote is self-drive or includes a licensed local driver, fuel, tolls, and driver meals. For families or small groups exploring highland routes, hiring a clean tour minibus with an experienced local driver often saves stress and unlocks realistic timing tips that navigation apps rarely know.\n\nAt handover, spend two calm minutes walking around the vehicle with the operator to document existing scratches, tire condition, fuel level, and safety gear such as helmets or seatbelts. This simple habit protects both renter and operator from awkward disputes at drop-off. Make sure daily hour limits, overtime rates, and deposit return terms are also stated clearly in writing.\n\nFor regional souvenirs and local delicacies, seek out established neighborhood shops that bake fresh daily or source directly from regional artisans. Always check production dates, shelf life, sturdy travel packaging, and honest ingredient and halal labeling—especially when carrying warm pastries, layered cakes, roasted Nusantara coffee, or jarred specialties on long drives or flights.\n\nReserving your rental vehicle and bookmarking trusted local souvenir stops two days before departure turns hectic travel hours into smooth enjoyment. You travel safely on well-kept wheels, and every gift box you share back home carries the genuine craftsmanship and warmth of the region you visited.",
            'category_tag' => 'kuliner',
            'read_minutes' => 5,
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
        'news_source' => 'Redaksi VIST',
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

    $sysPrompt = "Kamu adalah jurnalis majalah gaya hidup & perjalanan Indonesia senior (dengan gaya penulisan majalah perjalanan modern) untuk situs VIST (vist.my.id — direktori penginapan, homestay, kos, apartemen, toko oleh-oleh, dan rental kendaraan lokal Indonesia).\n"
        . "ATURAN GAYA PENULISAN MANUSIAWI (WAJIB):\n"
        . "1. Tulis artikel yang hangat, tajam, konkret, dan terasa 100% ditulis manusia berpengalaman.\n"
        . "2. DILARANG KERAS memakai klise AI seperti 'Dalam era digital saat ini', 'Tidak dapat dipungkiri', 'Kesimpulannya', 'Sebagai AI', atau daftar bernomor yang kaku.\n"
        . "3. Gunakan 5 paragraf mengalir yang mendalam dan kaya wawasan praktis (minimal 1.650 karakter / ~260–340 kata per bahasa) dengan tanda baca alami jurnalis majalah profesional (koma, titik, tanda pisah em-dash yang wajar, ritme kalimat bervariasi), hubungkan secara alami antara topik tren Google Trends Indonesia hari ini dengan pengalaman mencari penginapan/homestay/kos/oleh-oleh/rental kendaraan di Indonesia.\n"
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
            'maxOutputTokens' => 2600,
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
    $srcRef = 'Redaksi VIST · ' . $todayLabel;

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
