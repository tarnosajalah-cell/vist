<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/security.php';

/**
 * VIST Urban Sports Arena & ISO Auto-Scheduled Anti-Conflict Booking Engine
 * Standards:
 * - ISO 8601 (YYYY-MM-DD, HH:00+07:00)
 * - ISO 4217 (IDR currency)
 * - ISO/IEC 27001 (ACID InnoDB row lock + UNIQUE slot constraint, CSRF, rate limit, XSS escaping)
 * - RFC 5545 (iCalendar .ics export)
 */

function urban_sports_catalog(): array {
    return [
        [
            'slug' => 'senayan-padel-club-jakarta',
            'sport' => 'padel',
            'sport_label_id' => 'Padel & Pickleball',
            'sport_label_en' => 'Padel & Pickleball',
            'name' => 'Senayan Padel & Pickleball Club',
            'city' => 'Jakarta Selatan',
            'city_slug' => 'jakarta',
            'address' => 'Kawasan Gelora Senayan, Tanah Abang, Jakarta Pusat',
            'courts' => 4,
            'court_prefix_id' => 'Court Panoramik',
            'court_prefix_en' => 'Panoramic Court',
            'open_hour' => 6,
            'close_hour' => 22,
            'price_per_hour' => 360000,
            'equipment_fee' => 75000,
            'equipment_label_id' => 'Sewa 4 Raket Karbon + Bola FIP',
            'equipment_label_en' => '4 Carbon Rackets + FIP Balls',
            'max_players' => 4,
            'spec_badge' => 'FIP Panoramic Glass · LED 500 Lux',
            'cover' => '/assets/sport-padel-jakarta.webp',
            'desc_id' => 'Lapangan padel kaca panoramik berstandar federasi internasional dengan pencahayaan anti-silau, ruang ganti shower air hangat, dan lounge atlet urban.',
            'desc_en' => 'International-grade panoramic glass padel courts with anti-glare LED lighting, hot-shower locker rooms, and an urban athlete lounge.',
            'facilities_id' => ['Kaca Panoramik 12mm', 'LED Anti-Silau 500 Lux', 'Locker & Shower', 'Area Parkir Luas', 'Kafe Isotonik'],
            'facilities_en' => ['12mm Panoramic Glass', '500 Lux Anti-Glare LED', 'Locker & Shower', 'Spacious Parking', 'Isotonic Cafe'],
            'whatsapp' => '62895422877128',
            'lat' => -6.2186,
            'lng' => 106.8025,
        ],
        [
            'slug' => 'bsd-indoor-padel-club',
            'sport' => 'padel',
            'sport_label_id' => 'Padel Indoor · Trending',
            'sport_label_en' => 'Indoor Padel · Trending',
            'name' => 'BSD Indoor Panoramic Padel Club',
            'city' => 'Tangerang Selatan',
            'city_slug' => 'tangerang',
            'address' => 'Kawasan BSD City, The Breeze, Tangerang Selatan',
            'courts' => 5,
            'court_prefix_id' => 'Indoor Court',
            'court_prefix_en' => 'Indoor Court',
            'open_hour' => 6,
            'close_hour' => 23,
            'price_per_hour' => 380000,
            'equipment_fee' => 75000,
            'equipment_label_id' => 'Sewa 4 Raket Karbon Pro + Bola FIP',
            'equipment_label_en' => '4 Pro Carbon Rackets + FIP Balls',
            'max_players' => 4,
            'spec_badge' => 'Indoor Full-Roof · FIP Panoramic Glass',
            'cover' => '/assets/sport-padel-indoor-bsd.webp',
            'desc_id' => 'Klub padel indoor beratap penuh bebas hujan dengan 5 lapangan kaca panoramik, lounge kayu hangat, dan jadwal main pagi hingga malam.',
            'desc_en' => 'All-weather indoor padel club featuring 5 panoramic glass courts, warm timber spectator lounge, and early-to-late WIB booking slots.',
            'facilities_id' => ['Atap Penuh Anti-Hujan', 'Kaca Panoramik 12mm', 'Lounge Penonton Kayu', 'Shower & Locker', 'Pro Shop Raket'],
            'facilities_en' => ['All-Weather Roof', '12mm Panoramic Glass', 'Timber Lounge', 'Shower & Locker', 'Racket Pro Shop'],
            'whatsapp' => '62895422877128',
            'lat' => -6.3016,
            'lng' => 106.6531,
        ],
        [
            'slug' => 'canggu-tropical-padel-club',
            'sport' => 'padel',
            'sport_label_id' => 'Padel Tropis · Trending',
            'sport_label_en' => 'Tropical Padel · Trending',
            'name' => 'Canggu Canopy Padel & Social Club',
            'city' => 'Badung, Bali',
            'city_slug' => 'bali',
            'address' => 'Jl. Pantai Berawa, Canggu, Badung, Bali',
            'courts' => 4,
            'court_prefix_id' => 'Canopy Court',
            'court_prefix_en' => 'Canopy Court',
            'open_hour' => 6,
            'close_hour' => 22,
            'price_per_hour' => 340000,
            'equipment_fee' => 70000,
            'equipment_label_id' => 'Sewa 4 Raket Padel + Bola FIP',
            'equipment_label_en' => '4 Padel Rackets + FIP Balls',
            'max_players' => 4,
            'spec_badge' => 'Open-Air Wood Canopy · Bali Padel Hub',
            'cover' => '/assets/sport-padel-bali.webp',
            'desc_id' => 'Lapangan padel kaca panoramik berkanopi kayu tropis di Canggu dengan sirkulasi udara alami, komunitas open-play aktif, dan area pemulihan.',
            'desc_en' => 'Open-air timber-canopy panoramic glass padel courts in Canggu with natural tropical breeze, active open-play community, and recovery deck.',
            'facilities_id' => ['Kanopi Kayu Tropis', 'Komunitas Open-Play', 'LED Anti-Silau', 'Ice Bath & Shower', 'Kafe Sehat'],
            'facilities_en' => ['Tropical Wood Canopy', 'Open-Play Community', 'Anti-Glare LED', 'Ice Bath & Shower', 'Health Cafe'],
            'whatsapp' => '62895422877128',
            'lat' => -8.6589,
            'lng' => 115.1379,
        ],
        [
            'slug' => 'gbk-urban-minisoccer-arena',
            'sport' => 'minisoccer',
            'sport_label_id' => 'Mini Soccer & Futsal',
            'sport_label_en' => 'Mini Soccer & Futsal',
            'name' => 'Senayan Urban Mini Soccer Arena',
            'city' => 'Jakarta Pusat',
            'city_slug' => 'jakarta',
            'address' => 'Koridor Olahraga Senayan, Jakarta Pusat',
            'courts' => 2,
            'court_prefix_id' => 'Lapangan Turf',
            'court_prefix_en' => 'Turf Pitch',
            'open_hour' => 6,
            'close_hour' => 23,
            'price_per_hour' => 950000,
            'equipment_fee' => 120000,
            'equipment_label_id' => 'Rompi Tim + Bola Match + Papan Skor',
            'equipment_label_en' => 'Team Bibs + Match Ball + Scoreboard',
            'max_players' => 16,
            'spec_badge' => 'FIFA Quality Pro Turf · 7v7 / 8v8',
            'cover' => '/assets/sport-minisoccer-turf.webp',
            'desc_id' => 'Rumput sintetis monofilamen bersertifikasi FIFA Quality Pro dengan drainase instan anti-genangan dan tribun penonton urban.',
            'desc_en' => 'FIFA Quality Pro certified monofilament synthetic turf with rapid drainage and urban spectator stands.',
            'facilities_id' => ['Turf FIFA Quality Pro', 'Drainase Instan', 'Bench & Tribun', 'Shower Tim', 'Lampu Stadion 750 Lux'],
            'facilities_en' => ['FIFA Quality Pro Turf', 'Instant Drainage', 'Team Bench & Stands', 'Team Showers', '750 Lux Stadium LED'],
            'whatsapp' => '62895422877128',
            'lat' => -6.2192,
            'lng' => 106.8031,
        ],
        [
            'slug' => 'bouldering-lab-kemang',
            'sport' => 'climbing',
            'sport_label_id' => 'Wall Climbing & Bouldering',
            'sport_label_en' => 'Wall Climbing & Bouldering',
            'name' => 'Bouldering Lab & Urban Wall Kemang',
            'city' => 'Jakarta Selatan',
            'city_slug' => 'jakarta',
            'address' => 'Jl. Kemang Raya, Mampang Prapatan, Jakarta Selatan',
            'courts' => 3,
            'court_prefix_id' => 'Zona Wall',
            'court_prefix_en' => 'Wall Zone',
            'open_hour' => 7,
            'close_hour' => 22,
            'price_per_hour' => 145000,
            'equipment_fee' => 55000,
            'equipment_label_id' => 'Sepatu Panjat + Chalk Bag + Harness',
            'equipment_label_en' => 'Climbing Shoes + Chalk Bag + Harness',
            'max_players' => 6,
            'spec_badge' => 'IFSC Route Grade · Auto-Belay Certified',
            'cover' => '/assets/sport-bouldering-gym.webp',
            'desc_id' => 'Studio bouldering dan panjat dinding dalam ruangan ber-AC dengan rute berganti tiap pekan dari level pemula hingga kompetisi V8.',
            'desc_en' => 'Air-conditioned indoor bouldering and climbing studio featuring weekly route resets from beginner to V8 competition grades.',
            'facilities_id' => ['Matras Impact EN 12572', 'Auto-Belay CE Certified', 'AC & Ventilasi HEPA', 'Area Pemanasan', 'Instruktur Siaga'],
            'facilities_en' => ['EN 12572 Impact Mats', 'CE Auto-Belay', 'AC & HEPA Ventilation', 'Warm-up Campus Board', 'On-Duty Coaches'],
            'whatsapp' => '62895422877128',
            'lat' => -6.2607,
            'lng' => 106.8134,
        ],
        [
            'slug' => 'jogja-urban-badminton-hall',
            'sport' => 'badminton',
            'sport_label_id' => 'Badminton & Squash',
            'sport_label_en' => 'Badminton & Squash',
            'name' => 'Sleman Urban Badminton & Squash Hall',
            'city' => 'Yogyakarta',
            'city_slug' => 'yogyakarta',
            'address' => 'Ringroad Utara, Depok, Sleman, DI Yogyakarta',
            'courts' => 6,
            'court_prefix_id' => 'Court BWF',
            'court_prefix_en' => 'BWF Court',
            'open_hour' => 6,
            'close_hour' => 22,
            'price_per_hour' => 95000,
            'equipment_fee' => 45000,
            'equipment_label_id' => '2 Raket Karbon + 1 Slop Shuttlecock',
            'equipment_label_en' => '2 Carbon Rackets + 1 Tube Shuttles',
            'max_players' => 4,
            'spec_badge' => 'BWF Vinyl 4.5mm · Side-Glare Free',
            'cover' => '/assets/sport-badminton-hall.webp',
            'desc_id' => 'GOR modern berlantai karpet vinyl BWF 4,5 mm anti-selip dengan pencahayaan samping agar tidak menyilaukan saat smash maupun lob tinggi.',
            'desc_en' => 'Modern indoor hall with 4.5mm BWF anti-slip vinyl flooring and side-mounted glare-free lighting for tournament-level play.',
            'facilities_id' => ['Karpet Vinyl BWF', 'Plafon 12 Meter', 'Pencahayaan Samping', 'Kantin Sehat', 'Mushola & Parkir'],
            'facilities_en' => ['BWF Vinyl Flooring', '12m High Ceiling', 'Side-Mounted Lighting', 'Healthy Canteen', 'Prayer Room & Parking'],
            'whatsapp' => '62895422877128',
            'lat' => -7.7568,
            'lng' => 110.3965,
        ],
        [
            'slug' => 'bandung-concrete-skate-bmx',
            'sport' => 'skate',
            'sport_label_id' => 'Skatepark & BMX',
            'sport_label_en' => 'Skatepark & BMX',
            'name' => 'Bandung Concrete Skate & BMX Bowl',
            'city' => 'Bandung',
            'city_slug' => 'bandung',
            'address' => 'Koridor Kreatif Dago – Cihampelas, Bandung',
            'courts' => 3,
            'court_prefix_id' => 'Zona Sesi',
            'court_prefix_en' => 'Session Zone',
            'open_hour' => 7,
            'close_hour' => 21,
            'price_per_hour' => 75000,
            'equipment_fee' => 40000,
            'equipment_label_id' => 'Helm Pro + Pelindung Lutut & Siku',
            'equipment_label_en' => 'Pro Helmet + Knee & Elbow Pads',
            'max_players' => 8,
            'spec_badge' => 'Street Plaza · Deep Concrete Bowl',
            'cover' => '/assets/sport-bouldering-gym.webp',
            'desc_id' => 'Arena skate dan BMX beton halus dengan zona Street Plaza, Funbox, dan Concrete Bowl berkapasitas terjadwal agar ruang manuver tetap aman.',
            'desc_en' => 'Smooth troweled-concrete skate and BMX facility with Street Plaza, Funbox, and Bowl zones under scheduled slot limits for safe riding.',
            'facilities_id' => ['Beton Halus Anti-Retak', 'Rail & Ledge Baja', 'P3K & Safety Marshal', 'Lampu Malam', 'Bengkel Board Ringan'],
            'facilities_en' => ['Smooth Concrete Bowl', 'Steel Rails & Ledges', 'First Aid & Marshal', 'Night Floodlights', 'Board Tune-Up Desk'],
            'whatsapp' => '62895422877128',
            'lat' => -6.8898,
            'lng' => 107.6107,
        ],
        [
            'slug' => 'bsd-urban-velocity-studio',
            'sport' => 'cycling',
            'sport_label_id' => 'Indoor Cycling & Track',
            'sport_label_en' => 'Indoor Cycling & Track',
            'name' => 'BSD Urban Velocity & Pace Studio',
            'city' => 'Tangerang Selatan',
            'city_slug' => 'tangerang',
            'address' => 'Green Office Park, BSD City, Tangerang Selatan',
            'courts' => 4,
            'court_prefix_id' => 'Bay Latihan',
            'court_prefix_en' => 'Training Bay',
            'open_hour' => 6,
            'close_hour' => 21,
            'price_per_hour' => 135000,
            'equipment_fee' => 35000,
            'equipment_label_id' => 'Sepatu Cleat SPD + Handuk Dingin',
            'equipment_label_en' => 'SPD Cleat Shoes + Chilled Towel',
            'max_players' => 6,
            'spec_badge' => 'Smart Power Meter · HEPA Air Quality',
            'cover' => '/assets/sport-padel-jakarta.webp',
            'desc_id' => 'Studio indoor cycling dan interval running dengan monitor watt real-time, filter udara HEPA, dan pemantauan zona detak jantung.',
            'desc_en' => 'Indoor cycling and interval pace studio equipped with real-time wattage meters, HEPA air filtration, and heart-rate zone coaching.',
            'facilities_id' => ['Smart Bike Power Meter', 'Curved Treadmill', 'Air Purifier HEPA', 'Locker Digital', 'Cold Recovery Bar'],
            'facilities_en' => ['Smart Power Meter Bike', 'Curved Treadmill', 'HEPA Air Purifier', 'Digital Lockers', 'Cold Recovery Bar'],
            'whatsapp' => '62895422877128',
            'lat' => -6.3021,
            'lng' => 106.6525,
        ],
        [
            'slug' => 'canggu-urban-tennis-hub',
            'sport' => 'tennis',
            'sport_label_id' => 'Tennis Hardcourt',
            'sport_label_en' => 'Hardcourt Tennis',
            'name' => 'Canggu Urban Tennis & Night Court',
            'city' => 'Badung, Bali',
            'city_slug' => 'bali',
            'address' => 'Jl. Pantai Berawa, Kuta Utara, Badung, Bali',
            'courts' => 4,
            'court_prefix_id' => 'Hardcourt ITF',
            'court_prefix_en' => 'ITF Hardcourt',
            'open_hour' => 6,
            'close_hour' => 22,
            'price_per_hour' => 280000,
            'equipment_fee' => 65000,
            'equipment_label_id' => '2 Raket Pro + 1 Kaleng Bola ITF',
            'equipment_label_en' => '2 Pro Rackets + 1 Can ITF Balls',
            'max_players' => 4,
            'spec_badge' => 'ITF Cushion Acrylic · Night LED',
            'cover' => '/assets/sport-tennis-bali.webp',
            'desc_id' => 'Lapangan tenis akrilik empuk berstandar ITF dengan penerangan malam penuh, ruang istirahat teduh tropis, dan opsi sparring komunitas.',
            'desc_en' => 'ITF-spec cushioned acrylic tennis courts with full night illumination, shaded tropical lounge, and open-play community matching.',
            'facilities_id' => ['ITF Cushion Acrylic', 'LED Malam 500 Lux', 'Ball Boy Opsional', 'Ice Bath Recovery', 'Parkir Mobil & Motor'],
            'facilities_en' => ['ITF Cushion Acrylic', '500 Lux Night LED', 'Optional Ball Boy', 'Ice Bath Recovery', 'Car & Scooter Parking'],
            'whatsapp' => '62895422877128',
            'lat' => -8.6594,
            'lng' => 115.1385,
        ],
        [
            'slug' => 'surabaya-urban-archery-calisthenics',
            'sport' => 'archery',
            'sport_label_id' => 'Archery & Calisthenics',
            'sport_label_en' => 'Archery & Calisthenics',
            'name' => 'Surabaya Urban Archery & Street Park',
            'city' => 'Surabaya',
            'city_slug' => 'surabaya',
            'address' => 'Kawasan Pakuwon & Graha Famili, Surabaya Barat',
            'courts' => 6,
            'court_prefix_id' => 'Lane Target',
            'court_prefix_en' => 'Target Lane',
            'open_hour' => 6,
            'close_hour' => 21,
            'price_per_hour' => 110000,
            'equipment_fee' => 50000,
            'equipment_label_id' => 'Busur Recurve + 12 Anak Panah + Armguard',
            'equipment_label_en' => 'Recurve Bow + 12 Arrows + Armguard',
            'max_players' => 4,
            'spec_badge' => 'World Archery 18m–30m · Safety Net',
            'cover' => '/assets/sport-minisoccer-turf.webp',
            'desc_id' => 'Lintasan panahan urban jarak 18m–30m berstandar keselamatan World Archery yang terintegrasi dengan rig calisthenics profesional.',
            'desc_en' => '18m–30m urban archery range built to World Archery safety lines, paired with a professional outdoor calisthenics rig.',
            'facilities_id' => ['Jaring Pengaman Ganda', 'Target 18m & 30m', 'Rig Calisthenics Baja', 'Range Safety Officer', 'Area Minum & Istirahat'],
            'facilities_en' => ['Dual Safety Netting', '18m & 30m Targets', 'Steel Calisthenics Rig', 'Range Safety Officer', 'Hydration Lounge'],
            'whatsapp' => '62895422877128',
            'lat' => -7.2892,
            'lng' => 112.6756,
        ],
    ];
}

function urban_sports_find_venue(string $slug): ?array {
    $clean = strtolower(trim($slug));
    foreach (urban_sports_catalog() as $v) {
        if ($v['slug'] === $clean) {
            return $v;
        }
    }
    return null;
}

function urban_sports_svg_icon(string $sport): string {
    $icons = [
        'padel' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="13.5" cy="8.5" r="5.5"/><path d="M9.5 12.5 4 18l2 2 5.5-5.5"/><circle cx="12" cy="7.5" r=".6" fill="currentColor"/><circle cx="15" cy="7.5" r=".6" fill="currentColor"/><circle cx="13.5" cy="10" r=".6" fill="currentColor"/></svg>',
        'minisoccer' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polygon points="12 7.5 15.5 10.2 14.2 14.5 9.8 14.5 8.5 10.2"/><path d="M12 3v4.5M15.5 10.2 20.4 8.8M14.2 14.5 17.5 19.1M9.8 14.5 6.5 19.1M8.5 10.2 3.6 8.8"/></svg>',
        'climbing' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 20 10.5 6l4.5 7 3-4.5L21 20H3z"/><circle cx="10.5" cy="4" r="1.2"/></svg>',
        'badminton' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4 9 10l5 5 6-6-5-5z"/><path d="M9 10 5 18l8-4"/><circle cx="6" cy="18" r="2"/></svg>',
        'skate' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="9" width="18" height="3.5" rx="1.75"/><circle cx="7.5" cy="15.5" r="1.75"/><circle cx="16.5" cy="15.5" r="1.75"/></svg>',
        'cycling' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="16" r="3.5"/><circle cx="18" cy="16" r="3.5"/><path d="M6 16 10.5 8h4l3.5 8M10.5 8l3 8h-5"/></svg>',
        'tennis' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M5.6 5.6a9 9 0 0 1 0 12.8M18.4 5.6a9 9 0 0 0 0 12.8"/></svg>',
        'archery' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5" fill="currentColor"/></svg>',
    ];
    return $icons[$sport] ?? $icons['archery'];
}

function ensure_urban_sports_tables(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS urban_sports_bookings (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            booking_code VARCHAR(32) NOT NULL,
            group_code VARCHAR(32) NOT NULL,
            venue_slug VARCHAR(80) NOT NULL,
            court_no TINYINT UNSIGNED NOT NULL,
            booking_date DATE NOT NULL,
            start_hour TINYINT UNSIGNED NOT NULL,
            end_hour TINYINT UNSIGNED NOT NULL,
            customer_name VARCHAR(90) NOT NULL,
            customer_phone VARCHAR(32) NOT NULL,
            customer_phone_last4 CHAR(4) NOT NULL,
            player_count TINYINT UNSIGNED NOT NULL DEFAULT 2,
            with_equipment TINYINT(1) NOT NULL DEFAULT 0,
            open_play TINYINT(1) NOT NULL DEFAULT 0,
            open_play_note VARCHAR(160) NOT NULL DEFAULT '',
            skill_level VARCHAR(24) NOT NULL DEFAULT 'all',
            total_idr INT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
            visitor_hash CHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            cancelled_at DATETIME NULL,
            UNIQUE KEY uq_active_slot (venue_slug, court_no, booking_date, start_hour, status),
            KEY idx_group_code (group_code),
            KEY idx_venue_date (venue_slug, booking_date, status),
            KEY idx_code_phone (booking_code, customer_phone_last4)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS urban_sports_waitlist (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            venue_slug VARCHAR(80) NOT NULL,
            court_no TINYINT UNSIGNED NOT NULL,
            booking_date DATE NOT NULL,
            start_hour TINYINT UNSIGNED NOT NULL,
            customer_name VARCHAR(90) NOT NULL,
            customer_phone VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_wait_slot (venue_slug, court_no, booking_date, start_hour)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS urban_sports_reviews (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            venue_slug VARCHAR(80) NOT NULL,
            author_name VARCHAR(80) NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            comment_body VARCHAR(400) NOT NULL,
            visitor_hash CHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_rev_venue (venue_slug, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $ready = true;
}

function urban_sports_tz(): DateTimeZone {
    return new DateTimeZone('Asia/Jakarta');
}

function urban_sports_valid_date(string $dateStr): ?string {
    $dateStr = trim($dateStr);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr, urban_sports_tz());
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return null;
    }
    $today = new DateTimeImmutable('today', urban_sports_tz());
    $maxDate = $today->modify('+30 days');
    if ($dt < $today || $dt > $maxDate) {
        return null;
    }
    return $dateStr;
}

function urban_sports_generate_code(string $dateStr): string {
    $ymd = str_replace('-', '', $dateStr);
    $rand = strtoupper(bin2hex(random_bytes(3)));
    return 'VST-URB-' . $ymd . '-' . $rand;
}

function urban_sports_get_schedule(PDO $pdo, array $venue, string $dateStr): array {
    ensure_urban_sports_tables($pdo);
    $stmt = $pdo->prepare(
        'SELECT court_no, start_hour, group_code, customer_name, player_count, open_play, open_play_note, skill_level
         FROM urban_sports_bookings
         WHERE venue_slug = ? AND booking_date = ? AND status = 'confirmed''
    );
    $stmt->execute([$venue['slug'], $dateStr]);
    $rows = $stmt->fetchAll();

    $bookedMap = [];
    $openPlayList = [];
    $seenGroups = [];
    foreach ($rows as $r) {
        $c = (int)$r['court_no'];
        $h = (int)$r['start_hour'];
        $bookedMap[$c . ':' . $h] = [
            'open_play' => (int)$r['open_play'] === 1,
            'skill_level' => (string)$r['skill_level'],
            'player_count' => (int)$r['player_count'],
        ];
        if ((int)$r['open_play'] === 1) {
            $gk = (string)$r['group_code'];
            if (!isset($seenGroups[$gk])) {
                $seenGroups[$gk] = true;
                $firstName = explode(' ', trim((string)$r['customer_name']))[0] ?: 'Atlet VIST';
                $openPlayList[] = [
                    'court_no' => $c,
                    'start_hour' => $h,
                    'time_iso' => sprintf('%02d:00–%02d:00 WIB', $h, $h + 1),
                    'host_name' => $firstName,
                    'player_count' => (int)$r['player_count'],
                    'max_players' => (int)$venue['max_players'],
                    'skill_level' => (string)$r['skill_level'],
                    'note' => (string)$r['open_play_note'],
                ];
            }
        }
    }

    $now = new DateTimeImmutable('now', urban_sports_tz());
    $todayStr = $now->format('Y-m-d');
    $currentHour = (int)$now->format('G');

    $hours = [];
    for ($h = (int)$venue['open_hour']; $h < (int)$venue['close_hour']; $h++) {
        $hours[] = $h;
    }

    $courts = [];
    $availableCount = 0;
    $bookedCount = 0;
    for ($c = 1; $c <= (int)$venue['courts']; $c++) {
        $slots = [];
        foreach ($hours as $h) {
            $key = $c . ':' . $h;
            $isPassed = ($dateStr === $todayStr && $h <= $currentHour);
            if (isset($bookedMap[$key])) {
                $status = 'booked';
                $bookedCount++;
            } elseif ($isPassed) {
                $status = 'passed';
            } else {
                $status = 'available';
                $availableCount++;
            }
            $slots[] = [
                'hour' => $h,
                'label' => sprintf('%02d:00', $h),
                'status' => $status,
                'open_play' => isset($bookedMap[$key]) ? $bookedMap[$key]['open_play'] : false,
            ];
        }
        $courts[] = [
            'court_no' => $c,
            'slots' => $slots,
        ];
    }

    // Waitlist counts per slot
    $wStmt = $pdo->prepare(
        'SELECT court_no, start_hour, COUNT(*) AS cnt
         FROM urban_sports_waitlist
         WHERE venue_slug = ? AND booking_date = ?
         GROUP BY court_no, start_hour'
    );
    $wStmt->execute([$venue['slug'], $dateStr]);
    $waitMap = [];
    foreach ($wStmt->fetchAll() as $wr) {
        $waitMap[(int)$wr['court_no'] . ':' . (int)$wr['start_hour']] = (int)$wr['cnt'];
    }

    // Reviews & average rating
    $rStmt = $pdo->prepare(
        'SELECT id, author_name, rating, comment_body, created_at
         FROM urban_sports_reviews
         WHERE venue_slug = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 12'
    );
    $rStmt->execute([$venue['slug']]);
    $reviews = $rStmt->fetchAll();

    $avgStmt = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(AVG(rating), 0) AS avg_r FROM urban_sports_reviews WHERE venue_slug = ?');
    $avgStmt->execute([$venue['slug']]);
    $avgRow = $avgStmt->fetch() ?: ['cnt' => 0, 'avg_r' => 0];

    return [
        'venue_slug' => $venue['slug'],
        'date_iso' => $dateStr,
        'timezone' => 'Asia/Jakarta (UTC+07:00)',
        'hours' => $hours,
        'courts' => $courts,
        'summary' => [
            'available' => $availableCount,
            'booked' => $bookedCount,
            'total_courts' => (int)$venue['courts'],
        ],
        'waitlist_counts' => $waitMap,
        'open_play' => $openPlayList,
        'rating_count' => (int)$avgRow['cnt'],
        'rating_avg' => round((float)$avgRow['avg_r'], 1),
        'reviews' => array_map(static function (array $r): array {
            return [
                'id' => (int)$r['id'],
                'author_name' => (string)$r['author_name'],
                'rating' => (int)$r['rating'],
                'comment_body' => (string)$r['comment_body'],
                'created_at' => (string)$r['created_at'],
            ];
        }, $reviews),
    ];
}

function urban_sports_find_alternatives(PDO $pdo, array $venue, string $dateStr, int $duration, int $preferredHour): array {
    $sched = urban_sports_get_schedule($pdo, $venue, $dateStr);
    $alts = [];
    foreach ($sched['courts'] as $court) {
        $slots = $court['slots'];
        $n = count($slots);
        for ($i = 0; $i <= $n - $duration; $i++) {
            $ok = true;
            for ($k = 0; $k < $duration; $k++) {
                if ($slots[$i + $k]['status'] !== 'available') {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $h = (int)$slots[$i]['hour'];
                $alts[] = [
                    'court_no' => (int)$court['court_no'],
                    'start_hour' => $h,
                    'end_hour' => $h + $duration,
                    'distance' => abs($h - $preferredHour),
                    'label' => sprintf('Court %d · %02d:00–%02d:00 WIB', (int)$court['court_no'], $h, $h + $duration),
                ];
            }
        }
    }
    usort($alts, static fn(array $a, array $b): int => $a['distance'] <=> $b['distance']);
    return array_slice($alts, 0, 4);
}

function urban_sports_create_booking(PDO $pdo, array $venue, array $payload, string $visitorHash): array {
    ensure_urban_sports_tables($pdo);

    $dateStr = urban_sports_valid_date((string)($payload['booking_date'] ?? ''));
    if ($dateStr === null) {
        return ['ok' => false, 'code' => 400, 'error' => 'Tanggal booking tidak valid (maksimal 30 hari ke depan, format ISO YYYY-MM-DD).'];
    }

    $courtNo = (int)($payload['court_no'] ?? 0);
    if ($courtNo < 1 || $courtNo > (int)$venue['courts']) {
        return ['ok' => false, 'code' => 400, 'error' => 'Nomor lapangan tidak valid.'];
    }

    $startHour = (int)($payload['start_hour'] ?? -1);
    $duration = max(1, min(3, (int)($payload['duration'] ?? 1)));
    $endHour = $startHour + $duration;
    if ($startHour < (int)$venue['open_hour'] || $endHour > (int)$venue['close_hour']) {
        return ['ok' => false, 'code' => 400, 'error' => 'Jam sesi berada di luar jam operasional arena.'];
    }

    $now = new DateTimeImmutable('now', urban_sports_tz());
    if ($dateStr === $now->format('Y-m-d') && $startHour <= (int)$now->format('G')) {
        return ['ok' => false, 'code' => 400, 'error' => 'Jam sesi sudah terlewat. Pilih jam berikutnya.'];
    }

    $name = trim(preg_replace('/\s+/', ' ', (string)($payload['customer_name'] ?? '')) ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 85) {
        return ['ok' => false, 'code' => 400, 'error' => 'Nama pemesan wajib diisi (2–85 karakter).'];
    }

    $phoneDigits = preg_replace('/\D+/', '', (string)($payload['customer_phone'] ?? '')) ?? '';
    if (strlen($phoneDigits) < 9 || strlen($phoneDigits) > 16) {
        return ['ok' => false, 'code' => 400, 'error' => 'Nomor WhatsApp tidak valid (9–16 digit).'];
    }
    if (str_starts_with($phoneDigits, '0')) {
        $phoneDigits = '62' . substr($phoneDigits, 1);
    }
    $phoneLast4 = substr($phoneDigits, -4);

    $playerCount = max(1, min((int)$venue['max_players'], (int)($payload['player_count'] ?? 2)));
    $withEquipment = !empty($payload['with_equipment']) ? 1 : 0;
    $openPlay = !empty($payload['open_play']) ? 1 : 0;
    $openPlayNote = mb_substr(trim((string)($payload['open_play_note'] ?? '')), 0, 150);
    $skillLevel = strtolower(trim((string)($payload['skill_level'] ?? 'all')));
    if (!in_array($skillLevel, ['all', 'beginner', 'intermediate', 'advanced'], true)) {
        $skillLevel = 'all';
    }

    $totalIdr = ((int)$venue['price_per_hour'] * $duration) + ($withEquipment ? (int)$venue['equipment_fee'] : 0);
    $bookingCode = urban_sports_generate_code($dateStr);

    // ACID Transaction + Row-Level FOR UPDATE lock to guarantee zero double-booking
    try {
        $pdo->beginTransaction();

        $hoursToBook = [];
        for ($h = $startHour; $h < $endHour; $h++) {
            $hoursToBook[] = $h;
        }
        $placeholders = implode(',', array_fill(0, count($hoursToBook), '?'));
        $checkSql = "SELECT start_hour FROM urban_sports_bookings
                     WHERE venue_slug = ? AND court_no = ? AND booking_date = ? AND status = 'confirmed'
                       AND start_hour IN ($placeholders)
                     FOR UPDATE";
        $checkStmt = $pdo->prepare($checkSql);
        $checkStmt->execute(array_merge([$venue['slug'], $courtNo, $dateStr], $hoursToBook));
        $conflicts = $checkStmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($conflicts)) {
            $pdo->rollBack();
            $alts = urban_sports_find_alternatives($pdo, $venue, $dateStr, $duration, $startHour);
            return [
                'ok' => false,
                'code' => 409,
                'conflict' => true,
                'error' => 'Maaf, jam tersebut baru saja dipesan pengguna lain. Silakan pilih jadwal alternatif yang tersedia di bawah ini.',
                'alternatives' => $alts,
            ];
        }

        $insStmt = $pdo->prepare(
            'INSERT INTO urban_sports_bookings
             (booking_code, group_code, venue_slug, court_no, booking_date, start_hour, end_hour,
              customer_name, customer_phone, customer_phone_last4, player_count, with_equipment,
              open_play, open_play_note, skill_level, total_idr, status, visitor_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'confirmed', ?)'
        );

        foreach ($hoursToBook as $idx => $h) {
            $slotCode = $idx === 0 ? $bookingCode : ($bookingCode . '-H' . ($idx + 1));
            $insStmt->execute([
                $slotCode,
                $bookingCode,
                $venue['slug'],
                $courtNo,
                $dateStr,
                $h,
                $h + 1,
                $name,
                $phoneDigits,
                $phoneLast4,
                $playerCount,
                $withEquipment,
                $openPlay,
                $openPlayNote,
                $skillLevel,
                $idx === 0 ? $totalIdr : 0,
                $visitorHash,
            ]);
        }

        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $sqlState = (string)$ex->getCode();
        if ($sqlState === '23000') {
            $alts = urban_sports_find_alternatives($pdo, $venue, $dateStr, $duration, $startHour);
            return [
                'ok' => false,
                'code' => 409,
                'conflict' => true,
                'error' => 'Maaf, jam tersebut baru saja terisi pemesanan lain. Silakan pilih jadwal alternatif yang masih kosong.',
                'alternatives' => $alts,
            ];
        }
        return ['ok' => false, 'code' => 500, 'error' => 'Gagal menyimpan jadwal booking. Silakan coba lagi.'];
    }

    $splitPerPlayer = (int)ceil($totalIdr / max(1, $playerCount));
    $waText = rawurlencode(
        "Halo Admin VIST Olahraga Urban,\n" .
        "Konfirmasi Booking Auto-Terjadwal:\n" .
        "Kode: {$bookingCode}\n" .
        "Arena: {$venue['name']} ({$venue['city']})\n" .
        "Lapangan: #{$courtNo}\n" .
        "Tanggal: {$dateStr} ({$startHour}:00-" . sprintf('%02d:00', $endHour) . " WIB)\n" .
        "Pemesan: {$name} ({$playerCount} orang)\n" .
        "Total: Rp " . number_format($totalIdr, 0, ',', '.')
    );

    return [
        'ok' => true,
        'code' => 201,
        'booking' => [
            'booking_code' => $bookingCode,
            'venue_slug' => $venue['slug'],
            'venue_name' => $venue['name'],
            'city' => $venue['city'],
            'court_no' => $courtNo,
            'booking_date' => $dateStr,
            'start_hour' => $startHour,
            'end_hour' => $endHour,
            'time_iso' => sprintf('%sT%02d:00:00+07:00', $dateStr, $startHour),
            'customer_name' => $name,
            'phone_last4' => $phoneLast4,
            'player_count' => $playerCount,
            'with_equipment' => $withEquipment === 1,
            'open_play' => $openPlay === 1,
            'total_idr' => $totalIdr,
            'split_per_player_idr' => $splitPerPlayer,
            'ics_url' => '/api/urban-sports?action=ics&code=' . rawurlencode($bookingCode) . '&phone4=' . rawurlencode($phoneLast4),
            'wa_url' => 'https://wa.me/' . $venue['whatsapp'] . '?text=' . $waText,
        ],
    ];
}

function urban_sports_lookup_booking(PDO $pdo, string $code, string $phone4): ?array {
    ensure_urban_sports_tables($pdo);
    $code = strtoupper(trim($code));
    $phone4 = preg_replace('/\D+/', '', $phone4) ?? '';
    if (!preg_match('/^VST-URB-\d{8}-[A-F0-9]{6}$/', $code) || strlen($phone4) !== 4) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT group_code, venue_slug, court_no, booking_date, MIN(start_hour) AS start_hour, MAX(end_hour) AS end_hour,
                MAX(customer_name) AS customer_name, MAX(player_count) AS player_count,
                MAX(with_equipment) AS with_equipment, MAX(open_play) AS open_play,
                SUM(total_idr) AS total_idr, MAX(status) AS status, MIN(created_at) AS created_at
         FROM urban_sports_bookings
         WHERE group_code = ? AND customer_phone_last4 = ?
         GROUP BY group_code, venue_slug, court_no, booking_date'
    );
    $stmt->execute([$code, $phone4]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $venue = urban_sports_find_venue((string)$row['venue_slug']);
    return [
        'booking_code' => (string)$row['group_code'],
        'venue_slug' => (string)$row['venue_slug'],
        'venue_name' => $venue ? (string)$venue['name'] : (string)$row['venue_slug'],
        'address' => $venue ? (string)$venue['address'] : '',
        'city' => $venue ? (string)$venue['city'] : '',
        'court_no' => (int)$row['court_no'],
        'booking_date' => (string)$row['booking_date'],
        'start_hour' => (int)$row['start_hour'],
        'end_hour' => (int)$row['end_hour'],
        'customer_name' => (string)$row['customer_name'],
        'player_count' => (int)$row['player_count'],
        'with_equipment' => (int)$row['with_equipment'] === 1,
        'open_play' => (int)$row['open_play'] === 1,
        'total_idr' => (int)$row['total_idr'],
        'status' => (string)$row['status'],
        'created_at' => (string)$row['created_at'],
        'ics_url' => '/api/urban-sports?action=ics&code=' . rawurlencode($code) . '&phone4=' . rawurlencode($phone4),
    ];
}

function urban_sports_cancel_booking(PDO $pdo, string $code, string $phone4): array {
    ensure_urban_sports_tables($pdo);
    $code = strtoupper(trim($code));
    $phone4 = preg_replace('/\D+/', '', $phone4) ?? '';
    if (!preg_match('/^VST-URB-\d{8}-[A-F0-9]{6}$/', $code) || strlen($phone4) !== 4) {
        return ['ok' => false, 'code' => 404, 'error' => 'Kode booking atau 4 digit terakhir nomor HP tidak cocok.'];
    }
    try {
        $pdo->beginTransaction();
        $chk = $pdo->prepare(
            "SELECT booking_date, MIN(start_hour) AS start_hour, MAX(status) AS status
             FROM urban_sports_bookings
             WHERE group_code = ? AND customer_phone_last4 = ?
             GROUP BY booking_date
             FOR UPDATE"
        );
        $chk->execute([$code, $phone4]);
        $row = $chk->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 404, 'error' => 'Kode booking atau 4 digit terakhir nomor HP tidak cocok.'];
        }
        $now = new DateTimeImmutable('now', urban_sports_tz());
        $todayStr = $now->format('Y-m-d');
        if ((string)$row['booking_date'] < $todayStr || ((string)$row['booking_date'] === $todayStr && (int)$row['start_hour'] <= (int)$now->format('G'))) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 409, 'error' => 'Sesi yang sudah dimulai atau lewat tidak dapat dibatalkan mandiri.'];
        }
        $stmt = $pdo->prepare('DELETE FROM urban_sports_bookings WHERE group_code = ? AND customer_phone_last4 = ?');
        $stmt->execute([$code, $phone4]);
        $deleted = $stmt->rowCount();
        $pdo->commit();
        if ($deleted < 1) {
            return ['ok' => false, 'code' => 404, 'error' => 'Booking sudah dibatalkan sebelumnya.'];
        }
        return [
            'ok' => true,
            'code' => 200,
            'message' => 'Pemesanan berhasil dibatalkan. Jadwal lapangan kini terbuka kembali untuk pengguna lain.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'code' => 500, 'error' => 'Gagal membatalkan booking. Silakan coba lagi.'];
    }
}

function urban_sports_build_ics(array $booking): string {
    $dateClean = str_replace('-', '', $booking['booking_date']);
    $dtStart = sprintf('%sT%02d0000', $dateClean, (int)$booking['start_hour']);
    $dtEnd = sprintf('%sT%02d0000', $dateClean, (int)$booking['end_hour']);
    $dtStamp = gmdate('Ymd\THis\Z');
    $uid = $booking['booking_code'] . '@vist.my.id';
    $summary = str_replace(["\r", "\n", ",", ";"], [' ', ' ', '\,', '\;'], 'VIST Olahraga Urban: ' . $booking['venue_name'] . ' (Court #' . $booking['court_no'] . ')');
    $loc = str_replace(["\r", "\n", ",", ";"], [' ', ' ', '\,', '\;'], $booking['address'] . ', ' . $booking['city']);
    $desc = str_replace(["\r", "\n"], [' ', '\n'], "Kode Booking: {$booking['booking_code']}\nPemesan: {$booking['customer_name']}\nPemain: {$booking['player_count']} orang\nTotal: IDR " . number_format((int)$booking['total_idr'], 0, ',', '.'));

    return "BEGIN:VCALENDAR\r\n"
        . "VERSION:2.0\r\n"
        . "PRODID:-//VIST Indonesia//Urban Sports Auto-Scheduler//ID\r\n"
        . "CALSCALE:GREGORIAN\r\n"
        . "METHOD:PUBLISH\r\n"
        . "BEGIN:VEVENT\r\n"
        . "UID:{$uid}\r\n"
        . "DTSTAMP:{$dtStamp}\r\n"
        . "DTSTART;TZID=Asia/Jakarta:{$dtStart}\r\n"
        . "DTEND;TZID=Asia/Jakarta:{$dtEnd}\r\n"
        . "SUMMARY:{$summary}\r\n"
        . "LOCATION:{$loc}\r\n"
        . "DESCRIPTION:{$desc}\r\n"
        . "STATUS:CONFIRMED\r\n"
        . "END:VEVENT\r\n"
        . "END:VCALENDAR\r\n";
}
