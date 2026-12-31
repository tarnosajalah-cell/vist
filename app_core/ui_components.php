<?php
declare(strict_types=1);

/**
 * VIST Modular Semantic UI Components & Category Registry (SSOT)
 * Clean, accessible (WCAG 2.2 AA), scalable shell shared across all public pages.
 */

if (!function_exists('vist_category_registry')) {
    function vist_category_registry(string $lang = 'id'): array {
        $isEn = ($lang === 'en');
        return [
            [
                'key' => 'kos',
                'href' => '/kategori/kos',
                'label' => $isEn ? 'Boarding' : 'Kos',
                'schema' => 'LodgingBusiness',
                'unit' => 'bulan',
                'color' => '#0D9488',
            ],
            [
                'key' => 'homestay',
                'href' => '/kategori/homestay',
                'label' => 'Homestay',
                'schema' => 'LodgingBusiness',
                'unit' => 'malam',
                'color' => '#0284C7',
            ],
            [
                'key' => 'apartemen',
                'href' => '/kategori/apartemen',
                'label' => $isEn ? 'Apartment' : 'Apartemen',
                'schema' => 'LodgingBusiness',
                'unit' => 'bulan',
                'color' => '#059669',
            ],
            [
                'key' => 'penginapan',
                'href' => '/kategori/penginapan',
                'label' => $isEn ? 'Lodge' : 'Penginapan',
                'schema' => 'LodgingBusiness',
                'unit' => 'malam',
                'color' => '#06B6D4',
            ],
            [
                'key' => 'oleh-oleh',
                'href' => '/kategori/oleh-oleh',
                'label' => $isEn ? 'Souvenirs' : 'Oleh-Oleh',
                'schema' => 'Store',
                'unit' => 'paket',
                'color' => '#D97706',
            ],
            [
                'key' => 'rental',
                'href' => '/kategori/rental',
                'label' => $isEn ? 'Vehicle Rental' : 'Rental Kendaraan',
                'schema' => 'AutoRental',
                'unit' => 'hari',
                'color' => '#4F46E5',
            ],
            [
                'key' => 'olahraga-urban',
                'href' => '/olahraga-urban',
                'label' => $isEn ? 'Urban Sports' : 'Olahraga Urban',
                'schema' => 'SportsActivityLocation',
                'unit' => 'jam',
                'color' => '#E11D48',
            ],
            [
                'key' => 'laundry',
                'href' => '/laundry',
                'label' => 'Laundry',
                'schema' => 'DryCleaningOrLaundry',
                'unit' => 'kg',
                'color' => '#0EA5E9',
            ],
            [
                'key' => 'artikel',
                'href' => '/artikel',
                'label' => $isEn ? 'Articles' : 'Artikel',
                'schema' => 'Article',
                'unit' => '',
                'color' => '#0F172A',
            ],
        ];
    }
}

if (!function_exists('vist_render_topbar')) {
    function vist_render_topbar(string $lang = 'id', ?array $user = null, array $opts = []): string {
        $isEn = ($lang === 'en');
        $brandName = (string)($opts['brand_name'] ?? 'VIST');
        $brandSub = $isEn ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku';
        $ctaHref = $user ? '/dashboard' : '/masuk';
        $ctaLabel = $user
            ? (function_exists('t') ? (string)t('btn_dashboard') : 'Dashboard')
            : ($isEn ? 'Sign In' : 'Masuk');
        $navAria = $isEn ? 'Primary navigation' : 'Navigasi utama';
        $themeAria = $isEn ? 'Toggle dark mode' : 'Ubah mode gelap';
        $homeLabel = $isEn ? 'Home' : 'Beranda';
        $idUrl = function_exists('lang_switch_url') ? lang_switch_url('id') : '/?lang=id';
        $enUrl = function_exists('lang_switch_url') ? lang_switch_url('en') : '/?lang=en';

        $html = '<header class="topbar" role="banner">';
        $html .= '<div class="container topbar-inner">';
        $html .= '<a class="brand" href="/">';
        $html .= '<span class="brand-dot" aria-hidden="true"></span>';
        $html .= '<span>' . e($brandName) . '</span>';
        $html .= '<span class="brand-sub">' . e($brandSub) . '</span>';
        $html .= '</a>';
        $html .= '<nav class="nav-actions" aria-label="' . e($navAria) . '">';
        $html .= '<a class="btn btn-sm topbar-home-btn" href="/">' . e($homeLabel) . '</a>';
        $langGroupAria = $isEn ? 'Language selector' : 'Pilihan bahasa';
        $html .= '<div class="lang-pill" role="group" aria-label="' . e($langGroupAria) . '">';
        $html .= '<a href="' . e($idUrl) . '" class="' . ($lang === 'id' ? 'active' : '') . '" hreflang="id" lang="id" title="Bahasa Indonesia" aria-label="Bahasa Indonesia"' . ($lang === 'id' ? ' aria-current="true"' : '') . '>ID</a>';
        $html .= '<a href="' . e($enUrl) . '" class="' . ($lang === 'en' ? 'active' : '') . '" hreflang="en" lang="en" title="English" aria-label="English"' . ($lang === 'en' ? ' aria-current="true"' : '') . '>EN</a>';
        $html .= '</div>';
        $html .= '<button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="' . e($themeAria) . '">';
        $html .= '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
        $html .= '</button>';
        $html .= '<a class="btn btn-primary btn-sm" href="' . e($ctaHref) . '" rel="nofollow">' . e($ctaLabel) . '</a>';
        $html .= '</nav></div></header>';
        return $html;
    }
}

if (!function_exists('vist_render_service_tabs')) {
    function vist_render_service_tabs(string $lang = 'id', string $activeKey = '', string $citySlug = ''): string {
        $isEn = ($lang === 'en');
        $aria = $isEn ? 'VIST Categories and Services' : 'Kategori dan Layanan VIST';
        $allHref = $citySlug !== '' ? '/lokasi/' . rawurlencode($citySlug) : '/';
        $isAll = ($activeKey === '' || $activeKey === 'home');

        $html = '<nav class="search-tabs us-subnav-tabs" aria-label="' . e($aria) . '">';
        $html .= '<a class="search-tab' . ($isAll ? ' active' : '') . '" href="' . e($allHref) . '"' . ($isAll ? ' aria-current="page"' : '') . '>' . ($isEn ? 'All' : 'Semua') . '</a>';
        foreach (vist_category_registry($lang) as $item) {
            $k = $item['key'];
            $href = $item['href'];
            if ($citySlug !== '' && !in_array($k, ['olahraga-urban', 'laundry', 'artikel'], true)) {
                $href = '/?cat=' . rawurlencode($k) . '&city_slug=' . rawurlencode($citySlug);
            }
            $isAct = ($activeKey === $k);
            $html .= '<a class="search-tab' . ($isAct ? ' active' : '') . '" href="' . e($href) . '"' . ($isAct ? ' aria-current="page"' : '') . '>' . e($item['label']) . '</a>';
        }
        $html .= '</nav>';
        return $html;
    }
}

if (!function_exists('vist_render_mobile_nav')) {
    function vist_render_mobile_nav(string $lang = 'id', ?array $user = null, string $activeKey = '', string $pasangCat = ''): string {
        $isEn = ($lang === 'en');
        $aria = $isEn ? 'Bottom navigation' : 'Navigasi bawah';
        $pasangHref = $user
            ? ('/dashboard' . ($pasangCat !== '' ? '?cat=' . rawurlencode($pasangCat) : ''))
            : '/masuk';

        $items = [
            [
                'key' => 'home',
                'href' => '/',
                'label' => $isEn ? 'Home' : 'Beranda',
                'svg' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/>',
            ],
            [
                'key' => 'explore',
                'href' => '/#katalogHunian',
                'label' => $isEn ? 'Explore' : 'Jelajah',
                'svg' => '<circle cx="12" cy="12" r="9"/><polygon points="10 10 16 8 14 14 8 16 10 10"/>',
            ],
            [
                'key' => 'artikel',
                'href' => '/artikel',
                'label' => $isEn ? 'Articles' : 'Artikel',
                'svg' => '<path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h8M8 17h5"/>',
            ],
            [
                'key' => 'saved',
                'href' => '/#katalogHunian',
                'label' => $isEn ? 'Saved' : 'Tersimpan',
                'svg' => '<path d="M12 20.5 4.8 13.7a4.8 4.8 0 0 1 6.8-6.8L12 7.3l.4-.4a4.8 4.8 0 0 1 6.8 6.8L12 20.5Z"/>',
            ],
            [
                'key' => 'pasang',
                'href' => $pasangHref,
                'label' => $isEn ? 'Post' : 'Pasang',
                'svg' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
            ],
        ];

        $html = '<nav id="mobileAppNav" class="mobile-app-nav" aria-label="' . e($aria) . '">';
        foreach ($items as $it) {
            $isAct = ($activeKey === $it['key']);
            $html .= '<a class="mnav-item' . ($isAct ? ' active' : '') . '" href="' . e($it['href']) . '"' . ($isAct ? ' aria-current="page"' : '') . '>';
            $html .= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' . $it['svg'] . '</svg>';
            $html .= '<span>' . e($it['label']) . '</span></a>';
        }
        $html .= '</nav>';
        return $html;
    }
}

if (!function_exists('vist_render_empty_state')) {
    function vist_render_empty_state(array $cfg): string {
        $id = (string)($cfg['heading_id'] ?? 'emptyStateHeading');
        $badge = (string)($cfg['badge'] ?? '');
        $title = (string)($cfg['title'] ?? '');
        $body = (string)($cfg['body'] ?? '');
        $primaryHref = (string)($cfg['primary_href'] ?? '/masuk');
        $primaryLabel = (string)($cfg['primary_label'] ?? 'Pasang Iklan');
        $secondaryHref = (string)($cfg['secondary_href'] ?? '/syarat-ketentuan');
        $secondaryLabel = (string)($cfg['secondary_label'] ?? 'Baca Aturan Pasang Iklan');

        $html = '<section class="us-empty-state" role="status" aria-labelledby="' . e($id) . '">';
        if ($badge !== '') {
            $html .= '<div class="us-empty-badge">' . e($badge) . '</div>';
        }
        $html .= '<h2 id="' . e($id) . '">' . e($title) . '</h2>';
        $html .= '<p>' . e($body) . '</p>';
        $html .= '<div class="us-empty-actions">';
        $html .= '<a class="btn btn-primary" href="' . e($primaryHref) . '">' . e($primaryLabel) . '</a>';
        $html .= '<a class="btn btn-ghost" href="' . e($secondaryHref) . '">' . e($secondaryLabel) . '</a>';
        $html .= '</div></section>';
        return $html;
    }
}
