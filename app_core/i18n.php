<?php
declare(strict_types=1);

function current_lang(): string {
    static $lang = null;
    if ($lang !== null) {
        return $lang;
    }

    if (!headers_sent()) {
        header('Vary: Cookie, Accept-Language');
    }

    $reqLang = strtolower(trim((string)($_GET['lang'] ?? '')));
    if (in_array($reqLang, ['id', 'en'], true)) {
        $lang = $reqLang;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_lang'] = $lang;
        }
        if (!headers_sent()) {
            setcookie('__hn_lang', $lang, [
                'expires' => time() + 86400 * 180,
                'path' => '/',
                'secure' => is_https_request(),
                'httponly' => false,
                'samesite' => 'Lax',
            ]);
        }
        return $lang;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $sessLang = strtolower(trim((string)($_SESSION['_lang'] ?? '')));
        if (in_array($sessLang, ['id', 'en'], true)) {
            $lang = $sessLang;
            return $lang;
        }
    }

    $cookieLang = strtolower(trim((string)($_COOKIE['__hn_lang'] ?? '')));
    if (in_array($cookieLang, ['id', 'en'], true)) {
        $lang = $cookieLang;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_lang'] = $lang;
        }
        return $lang;
    }

    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    if ($accept !== '' && str_starts_with($accept, 'en')) {
        $lang = 'en';
        return $lang;
    }

    $lang = 'id';
    return $lang;
}

function lang_switch_url(string $target): string {
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $parts = parse_url($uri);
    $path = (string)($parts['path'] ?? '/');
    $query = [];
    if (!empty($parts['query'])) {
        parse_str((string)$parts['query'], $query);
    }
    $query['lang'] = $target;
    return $path . '?' . http_build_query($query);
}

function t(string $key): string {
    $lang = current_lang();
    $dict = [
        'id' => [
            'eyebrow' => 'Kos, Homestay & Apartemen Indonesia',
            'hero_title' => 'Cari kos & penginapan, langsung ke pemiliknya.',
            'hero_sub' => 'Kos, homestay, apartemen, sampai penginapan dekat kampus, bandara, atau tempat wisata, tanpa biaya perantara.',
            'hero_badge_1' => '0% Komisi · Langsung Pemilik',
            'hero_badge_2' => 'Foto Asli Pemilik',
            'search_placeholder' => 'Cari kota, patokan, atau fasilitas (BSD, Bali, AC)...',
            'all_categories' => 'Semua Kategori',
            'sort_latest' => 'Unggulan & Terbaru',
            'sort_cheapest' => 'Tarif Termurah',
            'sort_popular' => 'Paling Banyak Dilihat',
            'btn_search' => 'Cari',
            'btn_all' => 'Semua',
            'btn_post_short' => '+ Iklan',
            'btn_post_full' => 'Pasang Iklan',
            'btn_dashboard' => 'Dashboard',
            'btn_install' => 'App',
            'rec_title' => 'Cocok untuk Anda',
            'rec_sub' => 'Menyesuaikan kota dan harga yang baru Anda buka.',
            'bento_title' => 'Kota & Area Populer',
            'bento_sub' => 'Pilih kota untuk lihat tempat tinggal di sekitarnya.',
            'catalog_title' => 'Baru Ditambahkan',
            'catalog_available' => 'properti tersedia',
            'reset_filter' => 'Reset Filter',
            'empty_state' => 'Belum ada unit di area ini. Coba ganti filter, atau pasang iklan pertama kalau Anda pemilik properti di sini.',
            'btn_first_post' => 'Pasang Iklan Gratis',
            'btn_detail' => 'Lihat Detail',
            'badge_featured' => 'Unggulan',
            'badge_verified' => 'Terverifikasi',
            'trust_1_title' => 'Kontak Pemilik Langsung',
            'trust_1_desc' => 'Langsung chat WhatsApp pemilik, tanpa potongan komisi.',
            'trust_2_title' => 'Foto Asli & Ringan',
            'trust_2_desc' => 'Foto unit langsung dari pemilik, tetap cepat dibuka di HP.',
            'trust_3_title' => 'Simpan & Bandingkan',
            'trust_3_desc' => 'Simpan yang menarik, lalu bandingkan sampai 3 unit sekaligus.',
            'compare_selected' => 'properti dipilih',
            'compare_btn' => 'Bandingkan',
            'compare_title' => 'Perbandingan Hunian',
            'close' => 'Tutup',
            'share' => 'Bagikan',
            'home' => 'Beranda',
            'start_from' => 'Tarif Mulai',
            'survey_label' => 'Rencana Survei / Check-in (opsional)',
            'wa_cta' => 'Hubungi via WhatsApp',
            'wa_short' => 'Chat WhatsApp',
            'save_fav' => 'Simpan ke Favorit',
            'host_label' => 'Pengelola',
            'safety_tip' => 'Tips aman: cek lokasi langsung atau minta video call unit dulu sebelum transfer DP.',
            'faq_title' => 'Sering Ditanyakan',
            'related_title' => 'Hunian Serupa Lainnya',
            'views_label' => 'Dilihat',
            'updated_label' => 'Diperbarui',
            'cat_kos' => 'Kos',
            'cat_homestay' => 'Homestay',
            'cat_apartemen' => 'Apartemen',
            'cat_penginapan' => 'Penginapan',
            'cat_oleh-oleh' => 'Oleh-Oleh',
            'cat_rental' => 'Rental Kendaraan',
            'cat_olahraga-urban' => 'Olahraga Urban',
            'cat_laundry' => 'Laundry',
            'unit_malam' => 'malam',
            'unit_bulan' => 'bulan',
            'unit_tahun' => 'tahun',
            'unit_hari' => 'hari',
            'unit_jam' => 'jam',
            'unit_paket' => 'paket',
            'unit_sesi' => 'sesi',
            'unit_kg' => 'kg',
        ],
        'en' => [
            'eyebrow' => 'Stays Across Indonesia',
            'hero_title' => 'Book stays straight from local hosts.',
            'hero_sub' => 'Boarding rooms, homestays, apartments, and lodges near campuses, airports, and beaches, with zero middleman fees.',
            'hero_badge_1' => '0% Fee · Direct Host',
            'hero_badge_2' => 'Real Host Photos',
            'search_placeholder' => 'Search city, landmark, or amenity (Bali, BSD, AC)...',
            'all_categories' => 'All Categories',
            'sort_latest' => 'Featured & Newest',
            'sort_cheapest' => 'Lowest Price',
            'sort_popular' => 'Most Viewed',
            'btn_search' => 'Search',
            'btn_all' => 'All',
            'btn_post_short' => '+ List',
            'btn_post_full' => 'List Property',
            'btn_dashboard' => 'Dashboard',
            'btn_install' => 'App',
            'rec_title' => 'Picked For You',
            'rec_sub' => 'Based on the cities and budgets you recently viewed.',
            'bento_title' => 'Popular Cities & Areas',
            'bento_sub' => 'Pick a city to see stays nearby.',
            'catalog_title' => 'Newly Listed',
            'catalog_available' => 'properties available',
            'reset_filter' => 'Reset Filter',
            'empty_state' => 'No listings here yet. Try another filter, or be the first host to list in this area.',
            'btn_first_post' => 'List for Free',
            'btn_detail' => 'View Details',
            'badge_featured' => 'Featured',
            'badge_verified' => 'Verified',
            'trust_1_title' => 'Direct Host Contact',
            'trust_1_desc' => 'Message hosts directly on WhatsApp with zero commission.',
            'trust_2_title' => 'Real, Fast-Loading Photos',
            'trust_2_desc' => 'Genuine host photos that load fast even on mobile data.',
            'trust_3_title' => 'Save & Compare',
            'trust_3_desc' => 'Save your favorites and compare up to 3 places side by side.',
            'compare_selected' => 'properties selected',
            'compare_btn' => 'Compare',
            'compare_title' => 'Property Comparison',
            'close' => 'Close',
            'share' => 'Share',
            'home' => 'Home',
            'start_from' => 'Starting From',
            'survey_label' => 'Planned Visit / Check-in Date (optional)',
            'wa_cta' => 'Chat via WhatsApp',
            'wa_short' => 'WhatsApp',
            'save_fav' => 'Save to Favorites',
            'host_label' => 'Host',
            'safety_tip' => 'Quick tip: visit in person or ask for a live video tour before sending a deposit.',
            'faq_title' => 'Common Questions',
            'related_title' => 'Similar Stays Nearby',
            'views_label' => 'Viewed',
            'updated_label' => 'Updated',
            'cat_kos' => 'Boarding',
            'cat_homestay' => 'Homestay',
            'cat_apartemen' => 'Apartment',
            'cat_penginapan' => 'Lodge',
            'cat_oleh-oleh' => 'Souvenirs & Food',
            'cat_rental' => 'Vehicle Rental',
            'cat_olahraga-urban' => 'Urban Sports',
            'cat_laundry' => 'Laundry',
            'unit_malam' => 'night',
            'unit_bulan' => 'month',
            'unit_tahun' => 'year',
            'unit_hari' => 'day',
            'unit_jam' => 'hour',
            'unit_paket' => 'pack',
            'unit_sesi' => 'session',
            'unit_kg' => 'kg',
        ],
    ];
    return $dict[$lang][$key] ?? $dict['id'][$key] ?? $key;
}
