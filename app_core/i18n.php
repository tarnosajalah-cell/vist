<?php
declare(strict_types=1);

function i18n_supported_locales(): array {
    return [
        'id' => [
            'code' => 'id',
            'bcp47' => 'id-ID',
            'og_locale' => 'id_ID',
            'native_name' => 'Bahasa Indonesia',
            'short_label' => 'ID',
            'dir' => 'ltr',
            'currency' => 'IDR',
            'currency_symbol' => 'Rp',
            'decimal_sep' => ',',
            'thousands_sep' => '.',
            'timezone' => 'Asia/Jakarta',
            'tz_short' => 'WIB',
            'active' => true,
        ],
        'en' => [
            'code' => 'en',
            'bcp47' => 'en-US',
            'og_locale' => 'en_US',
            'native_name' => 'English',
            'short_label' => 'EN',
            'dir' => 'ltr',
            'currency' => 'IDR',
            'currency_symbol' => 'Rp',
            'decimal_sep' => '.',
            'thousands_sep' => ',',
            'timezone' => 'Asia/Jakarta',
            'tz_short' => 'WIB',
            'active' => true,
        ],
    ];
}

function i18n_active_codes(): array {
    $codes = [];
    foreach (i18n_supported_locales() as $code => $meta) {
        if (!empty($meta['active'])) {
            $codes[] = (string)$code;
        }
    }
    return $codes ?: ['id', 'en'];
}

function i18n_locale_meta(?string $lang = null): array {
    $code = $lang ?? current_lang();
    $locales = i18n_supported_locales();
    return $locales[$code] ?? $locales['id'];
}

function i18n_is_rtl(?string $lang = null): bool {
    $code = strtolower(trim((string)($lang ?? current_lang())));
    if (in_array($code, ['ar', 'he', 'fa', 'ur'], true)) {
        return true;
    }
    $meta = i18n_locale_meta($code);
    return ($meta['dir'] ?? 'ltr') === 'rtl';
}

function i18n_dir(?string $lang = null): string {
    return i18n_is_rtl($lang) ? 'rtl' : 'ltr';
}

function i18n_negotiate_accept_language(string $header, array $supported, string $default = 'id'): string {
    $header = trim($header);
    if ($header === '') {
        return $default;
    }
    $candidates = [];
    foreach (explode(',', $header) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $segments = explode(';', $part);
        $tag = strtolower(trim((string)$segments[0]));
        if ($tag === '' || $tag === '*') {
            continue;
        }
        $q = 1.0;
        foreach (array_slice($segments, 1) as $param) {
            $param = trim($param);
            if (str_starts_with(strtolower($param), 'q=')) {
                $val = (float)substr($param, 2);
                $q = max(0.0, min(1.0, $val));
            }
        }
        if ($q <= 0.0) {
            continue;
        }
        $primary = explode('-', str_replace('_', '-', $tag))[0];
        if ($primary === 'ms') {
            $primary = 'id';
        }
        if (in_array($primary, $supported, true)) {
            if (!isset($candidates[$primary]) || $q > $candidates[$primary]) {
                $candidates[$primary] = $q;
            }
        }
    }
    if (empty($candidates)) {
        return $default;
    }
    arsort($candidates, SORT_NUMERIC);
    return (string)array_key_first($candidates);
}

function current_lang(): string {
    static $lang = null;
    if ($lang !== null) {
        return $lang;
    }

    $supported = i18n_active_codes();
    if (!headers_sent()) {
        header('Vary: Cookie, Accept-Language');
    }

    $reqLang = strtolower(trim((string)($_GET['lang'] ?? '')));
    if (in_array($reqLang, $supported, true)) {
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
            header('Content-Language: ' . i18n_locale_meta($lang)['bcp47']);
        }
        return $lang;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $sessLang = strtolower(trim((string)($_SESSION['_lang'] ?? '')));
        if (in_array($sessLang, $supported, true)) {
            $lang = $sessLang;
            if (!headers_sent()) {
                header('Content-Language: ' . i18n_locale_meta($lang)['bcp47']);
            }
            return $lang;
        }
    }

    $cookieLang = strtolower(trim((string)($_COOKIE['__hn_lang'] ?? '')));
    if (in_array($cookieLang, $supported, true)) {
        $lang = $cookieLang;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_lang'] = $lang;
        }
        if (!headers_sent()) {
            header('Content-Language: ' . i18n_locale_meta($lang)['bcp47']);
        }
        return $lang;
    }

    $accept = (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    $lang = i18n_negotiate_accept_language($accept, $supported, 'id');
    if (!headers_sent()) {
        header('Content-Language: ' . i18n_locale_meta($lang)['bcp47']);
    }
    return $lang;
}

function lang_switch_url(string $target): string {
    $supported = i18n_active_codes();
    $cleanTarget = in_array($target, $supported, true) ? $target : 'id';
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $parts = parse_url($uri);
    $path = (string)($parts['path'] ?? '/');
    $query = [];
    if (!empty($parts['query'])) {
        parse_str((string)$parts['query'], $query);
    }
    $query['lang'] = $cleanTarget;
    return $path . '?' . http_build_query($query);
}

function i18n_catalog(): array {
    static $dict = null;
    if ($dict !== null) {
        return $dict;
    }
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
            'catalog_available_one' => '{count} properti tersedia',
            'catalog_available_many' => '{count} properti tersedia',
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
            'compare_selected_one' => '{count} properti dipilih',
            'compare_selected_many' => '{count} properti dipilih',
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
            'read_minutes_one' => '{count} mnt baca',
            'read_minutes_many' => '{count} mnt baca',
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
            'catalog_available_one' => '{count} property available',
            'catalog_available_many' => '{count} properties available',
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
            'compare_selected_one' => '{count} property selected',
            'compare_selected_many' => '{count} properties selected',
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
            'read_minutes_one' => '{count} min read',
            'read_minutes_many' => '{count} mins read',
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
    return $dict;
}

function t(string $key, array $params = [], ?string $forceLang = null): string {
    $lang = $forceLang ?? current_lang();
    $dict = i18n_catalog();
    $text = $dict[$lang][$key] ?? $dict['en'][$key] ?? $dict['id'][$key] ?? $key;
    if (!empty($params)) {
        foreach ($params as $pKey => $pVal) {
            $text = str_replace('{' . $pKey . '}', (string)$pVal, $text);
        }
    }
    return $text;
}

function t_plural(string $singularKey, string $pluralKey, int $count, array $params = [], ?string $forceLang = null): string {
    $lang = $forceLang ?? current_lang();
    $params['count'] = l10n_number($count, 0, $lang);
    $key = ($count === 1) ? $singularKey : $pluralKey;
    return t($key, $params, $lang);
}

function l10n_number(float|int $value, int $decimals = 0, ?string $lang = null): string {
    $meta = i18n_locale_meta($lang);
    return number_format((float)$value, $decimals, (string)$meta['decimal_sep'], (string)$meta['thousands_sep']);
}

function l10n_currency(int|float $amount, ?string $lang = null): string {
    $code = $lang ?? current_lang();
    $formatted = l10n_number((int)round((float)$amount), 0, $code);
    return $code === 'en' ? ('IDR ' . $formatted) : ('Rp ' . $formatted);
}

function l10n_date(int|string $timestamp, string $style = 'medium', ?string $lang = null, string $tz = 'Asia/Jakarta'): string {
    $code = $lang ?? current_lang();
    $ts = is_int($timestamp) ? $timestamp : (strtotime((string)$timestamp) ?: time());
    try {
        $dt = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone($tz));
    } catch (Throwable $e) {
        $dt = new DateTimeImmutable('@' . $ts);
    }
    $m = (int)$dt->format('n');
    $d = (int)$dt->format('j');
    $y = $dt->format('Y');

    $monthsIdShort = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $monthsIdLong = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $monthsEnShort = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $monthsEnLong = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    if ($code === 'en') {
        $mon = ($style === 'long') ? ($monthsEnLong[$m] ?? $dt->format('F')) : ($monthsEnShort[$m] ?? $dt->format('M'));
        return $mon . ' ' . $d . ', ' . $y;
    }
    $mon = ($style === 'long') ? ($monthsIdLong[$m] ?? $dt->format('F')) : ($monthsIdShort[$m] ?? $dt->format('M'));
    return $d . ' ' . $mon . ' ' . $y;
}

function l10n_distance(float $km, ?string $lang = null): string {
    if ($km < 1.0) {
        $meters = max(10, (int)round($km * 1000));
        return l10n_number($meters, 0, $lang) . ' m';
    }
    return l10n_number($km, 1, $lang) . ' km';
}
