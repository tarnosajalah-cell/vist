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
            'eyebrow' => 'Direktori Hunian Global & Nusantara',
            'hero_title' => 'Temukan hunian tepat, langsung dari pemiliknya.',
            'hero_sub' => 'Jelajahi kos, homestay, apartemen, dan penginapan pilihan dekat kampus, bandara, kawasan bisnis, hingga destinasi wisata tanpa komisi perantara.',
            'hero_badge_1' => '0% Komisi · Langsung Pemilik',
            'hero_badge_2' => 'Foto Asli Terverifikasi',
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
            'rec_title' => 'Rekomendasi Untuk Anda',
            'rec_sub' => 'Disesuaikan otomatis dengan kota, kategori, dan kisaran tarif yang baru saja Anda lihat.',
            'bento_title' => 'Eksplorasi Destinasi Populer',
            'bento_sub' => 'Pilih area strategis untuk langsung menyaring hunian terdekat.',
            'catalog_title' => 'Katalog Hunian Terbaru',
            'catalog_available' => 'properti tersedia',
            'reset_filter' => 'Reset Filter',
            'empty_state' => 'Belum ada hunian yang cocok dengan pencarian ini. Ubah filter atau jadilah pemilik pertama yang menayangkan properti di area ini.',
            'btn_first_post' => 'Pasang Iklan Gratis Sekarang',
            'btn_detail' => 'Lihat Detail',
            'badge_featured' => 'Unggulan',
            'badge_verified' => 'Terverifikasi',
            'trust_1_title' => 'Kontak Pemilik Langsung',
            'trust_1_desc' => 'Terhubung ke WhatsApp pengelola tanpa potongan komisi atau biaya tersembunyi.',
            'trust_2_title' => 'Foto Asli & Jernih',
            'trust_2_desc' => 'Setiap foto dioptimasi otomatis agar tajam namun tetap super cepat dibuka di HP.',
            'trust_3_title' => 'Simpan & Bandingkan',
            'trust_3_desc' => 'Tandai hunian favorit lalu bandingkan hingga 3 properti berdampingan dalam satu klik.',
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
            'safety_tip' => 'Tips aman: lakukan survei lokasi atau video call unit sebelum membayar uang muka.',
            'faq_title' => 'Pertanyaan Umum',
            'related_title' => 'Hunian Serupa Lainnya',
            'views_label' => 'Dilihat',
            'updated_label' => 'Diperbarui',
            'cat_kos' => 'Kos',
            'cat_homestay' => 'Homestay',
            'cat_apartemen' => 'Apartemen',
            'cat_penginapan' => 'Penginapan',
            'unit_malam' => 'malam',
            'unit_bulan' => 'bulan',
            'unit_tahun' => 'tahun',
        ],
        'en' => [
            'eyebrow' => 'Curated Global & Local Stays',
            'hero_title' => 'Find the right stay, directly from the host.',
            'hero_sub' => 'Explore curated boarding rooms, homestays, apartments, and lodges near campuses, airports, business hubs, and travel spots with zero broker fees.',
            'hero_badge_1' => '0% Fee · Direct Host',
            'hero_badge_2' => 'Verified Real Photos',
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
            'rec_sub' => 'Automatically tailored to the cities, categories, and price range you recently browsed.',
            'bento_title' => 'Explore Popular Destinations',
            'bento_sub' => 'Tap a strategic area to filter nearby stays right away.',
            'catalog_title' => 'Latest Stays Catalog',
            'catalog_available' => 'properties available',
            'reset_filter' => 'Reset Filter',
            'empty_state' => 'No properties match this filter yet. Try adjusting your search or be the first host to list in this area.',
            'btn_first_post' => 'List Your Property Free',
            'btn_detail' => 'View Details',
            'badge_featured' => 'Featured',
            'badge_verified' => 'Verified',
            'trust_1_title' => 'Direct Host Contact',
            'trust_1_desc' => 'Chat directly with property owners on WhatsApp with zero commission or hidden fees.',
            'trust_2_title' => 'Crisp Real Photos',
            'trust_2_desc' => 'Every uploaded photo is auto-optimized for sharp mobile viewing and instant loading.',
            'trust_3_title' => 'Save & Compare',
            'trust_3_desc' => 'Bookmark your favorite stays and compare up to 3 properties side by side.',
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
            'safety_tip' => 'Safety tip: visit the property or request a live video tour before sending any deposit.',
            'faq_title' => 'Frequently Asked Questions',
            'related_title' => 'Similar Stays Nearby',
            'views_label' => 'Viewed',
            'updated_label' => 'Updated',
            'cat_kos' => 'Boarding',
            'cat_homestay' => 'Homestay',
            'cat_apartemen' => 'Apartment',
            'cat_penginapan' => 'Lodge',
            'unit_malam' => 'night',
            'unit_bulan' => 'month',
            'unit_tahun' => 'year',
        ],
    ];
    return $dict[$lang][$key] ?? $dict['id'][$key] ?? $key;
}
