<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/ui_components.php';
require_once __DIR__ . '/i18n.php';

function seo_base_url(): string {
    return rtrim((string)app_config()['app_url'], '/');
}

function seo_category_label(string $cat): string {
    $key = 'cat_' . $cat;
    $label = t($key);
    return $label !== $key ? $label : 'Hunian';
}

function seo_unit_label(string $unit): string {
    $key = 'unit_' . $unit;
    $label = t($key);
    return $label !== $key ? $label : $unit;
}

function seo_render_head(array $meta): string {
    $cfg = app_config();
    $base = seo_base_url();
    $title = (string)($meta['title'] ?? $cfg['app_name']);
    $desc = (string)($meta['description'] ?? $cfg['app_tagline']);
    $canonical = (string)($meta['canonical'] ?? ($base . '/'));
    $ogImage = (string)($meta['image'] ?? ($base . '/assets/og-default.webp'));
    $ogType = (string)($meta['type'] ?? 'website');
    $robots = (string)($meta['robots'] ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1');
    $cleanCanonical = (string)preg_replace('/([?&])lang=[a-zA-Z_-]+(&?)/', '$1', $canonical);
    $cleanCanonical = rtrim($cleanCanonical, '?&');
    $sep = str_contains($cleanCanonical, '?') ? '&' : '?';
    $activeLang = current_lang();
    $localeMeta = function_exists('i18n_locale_meta') ? i18n_locale_meta($activeLang) : ['og_locale' => ($activeLang === 'en' ? 'en_US' : 'id_ID')];
    $ogLocale = (string)($localeMeta['og_locale'] ?? ($activeLang === 'en' ? 'en_US' : 'id_ID'));
    $ogLocaleAlt = $ogLocale === 'en_US' ? 'id_ID' : 'en_US';

    $html = '<meta charset="UTF-8">' . "\n";
    $html .= '<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">' . "\n";
    $html .= '<meta name="theme-color" content="#FFFFFF">' . "\n";
    $html .= '<meta name="robots" content="' . e($robots) . '">' . "\n";
    $html .= '<meta name="csrf-token" content="' . e(csrf_token()) . '">' . "\n";
    if (!empty($cfg['google_site_verification'])) {
        $html .= '<meta name="google-site-verification" content="' . e((string)$cfg['google_site_verification']) . '">' . "\n";
    }
    if (!empty($cfg['bing_site_verification'])) {
        $html .= '<meta name="msvalidate.01" content="' . e((string)$cfg['bing_site_verification']) . '">' . "\n";
    }
    $html .= '<title>' . e($title) . '</title>' . "\n";
    $html .= '<meta name="description" content="' . e($desc) . '">' . "\n";
    $html .= '<meta http-equiv="Content-Language" content="' . e($activeLang) . '">' . "\n";
    $html .= '<link rel="canonical" href="' . e($cleanCanonical) . '">' . "\n";
    $html .= '<link rel="alternate" hreflang="id-ID" href="' . e($cleanCanonical . $sep . 'lang=id') . '">' . "\n";
    $html .= '<link rel="alternate" hreflang="id" href="' . e($cleanCanonical . $sep . 'lang=id') . '">' . "\n";
    $html .= '<link rel="alternate" hreflang="en" href="' . e($cleanCanonical . $sep . 'lang=en') . '">' . "\n";
    $html .= '<link rel="alternate" hreflang="x-default" href="' . e($cleanCanonical) . '">' . "\n";
    $html .= '<link rel="alternate" type="application/rss+xml" title="' . e($cfg['app_name']) . ' RSS" href="' . e($base . '/feed.xml') . '">' . "\n";
    $html .= '<link rel="icon" href="/favicon.ico?v=4" sizes="48x48">' . "\n";
    $html .= '<link rel="icon" type="image/svg+xml" href="/assets/icon.svg?v=4">' . "\n";
    $html .= '<link rel="icon" type="image/png" sizes="48x48" href="/assets/favicon-48x48.png?v=4">' . "\n";
    $html .= '<link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32x32.png?v=4">' . "\n";
    $html .= '<link rel="apple-touch-icon" sizes="180x180" href="/assets/apple-touch-icon.png?v=4">' . "\n";
    $html .= '<link rel="manifest" href="/manifest.json">' . "\n";
    $html .= '<meta property="og:site_name" content="' . e($cfg['app_name']) . '">' . "\n";
    $html .= '<meta property="og:type" content="' . e($ogType) . '">' . "\n";
    $html .= '<meta property="og:title" content="' . e($title) . '">' . "\n";
    $html .= '<meta property="og:description" content="' . e($desc) . '">' . "\n";
    $html .= '<meta property="og:url" content="' . e($canonical) . '">' . "\n";
    $html .= '<meta property="og:locale" content="' . e($ogLocale) . '">' . "\n";
    $html .= '<meta property="og:locale:alternate" content="' . e($ogLocaleAlt) . '">' . "\n";
    $html .= '<meta property="og:image" content="' . e($ogImage) . '">' . "\n";
    $html .= '<meta property="og:image:secure_url" content="' . e($ogImage) . '">' . "\n";
    $html .= '<meta property="og:image:type" content="image/webp">' . "\n";
    $html .= '<meta property="og:image:width" content="1344">' . "\n";
    $html .= '<meta property="og:image:height" content="756">' . "\n";
    $html .= '<meta property="og:image:alt" content="' . e($title) . '">' . "\n";
    $html .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
    $html .= '<meta name="twitter:title" content="' . e($title) . '">' . "\n";
    $html .= '<meta name="twitter:description" content="' . e($desc) . '">' . "\n";
    $html .= '<meta name="twitter:image" content="' . e($ogImage) . '">' . "\n";
    $html .= '<meta name="twitter:image:alt" content="' . e($title) . '">' . "\n";
    $html .= '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
    $html .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
    if (!empty($meta['preload_image'])) {
        $html .= '<link rel="preload" as="image" href="' . e((string)$meta['preload_image']) . '" fetchpriority="high">' . "\n";
    }
    $fontUrl = 'https://fonts.googleapis.com/css2?family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap';
    $html .= '<link rel="preload" as="style" href="' . $fontUrl . '">' . "\n";
    $html .= '<link rel="stylesheet" href="' . $fontUrl . '" media="print" data-async-font="1">' . "\n";
    $html .= '<noscript><link rel="stylesheet" href="' . $fontUrl . '"></noscript>' . "\n";
    $html .= '<link rel="stylesheet" href="/assets/style.css?v=127">
<link rel="stylesheet" href="/assets/vist-awwwards.css?v=10" media="print" data-async-font="1">
<link rel="stylesheet" href="/assets/vist-hero-story.css?v=8">
<link rel="stylesheet" href="/assets/vist-brand-3d.css?v=11" media="print" data-async-font="1">
<link rel="stylesheet" href="/assets/vist-nav-motion.css?v=2" media="print" data-async-font="1">
<link rel="stylesheet" href="/assets/vist-ui-motion-10.css?v=1" media="print" data-async-font="1">
<link rel="stylesheet" href="/assets/vist-ui-styles.css?v=5" media="print" data-async-font="1">
<link rel="stylesheet" href="/assets/vist-pro-ux.css?v=1" media="print" data-async-font="1">
<script src="/assets/vist-nav-motion.js?v=1" defer></script>
<script src="/assets/vist-ui-motion-10.js?v=3" defer></script>
<script src="/assets/vist-ui-styles.js?v=5" defer></script>
<script src="/assets/vist-pro-ux.js?v=5" defer></script>' . "\n";
    $html .= '<script nonce="' . e(csp_nonce()) . '">(function(){var m=localStorage.getItem("vist_sky_mode_v1")||"auto";var d=new Date(),h=d.getHours()+d.getMinutes()/60;var s=(h>=5&&h<8)?"dawn":(h>=8&&h<16)?"day":(h>=16&&h<18.25)?"dusk":"night";var r=document.documentElement;var ui=localStorage.getItem("vist_ui_style_v1")||"claymorphism";r.setAttribute("data-ui-style",ui);var pal=localStorage.getItem("vist_ui_palette_v1")||"default";if(pal!=="default")r.setAttribute("data-ui-palette",pal);if(m==="dark"){r.setAttribute("data-theme","dark");r.setAttribute("data-sky","night");}else if(m==="light"){r.removeAttribute("data-theme");r.setAttribute("data-sky",s==="night"?"day":s);}else{r.setAttribute("data-sky",s);if(s==="night")r.setAttribute("data-theme","dark");else r.removeAttribute("data-theme");}})();</script>' . "\n";
    $html .= '<script nonce="' . e(csp_nonce()) . '">document.querySelectorAll("link[data-async-font]").forEach(function(l){l.media="all";});</script>' . "\n";

    if (!empty($meta['schemas']) && is_array($meta['schemas'])) {
        foreach ($meta['schemas'] as $schema) {
            $json = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($json !== false) {
                $html .= '<script type="application/ld+json" nonce="' . e(csp_nonce()) . '">' . $json . '</script>' . "\n";
            }
        }
    }
    $orgSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        '@id' => $base . '/#organization',
        'name' => (string)($cfg['app_name'] ?? 'VIST'),
        'alternateName' => ['Kunjungi Indonesiaku', 'Visit My Indonesia'],
        'url' => $base . '/',
        'logo' => $base . '/assets/apple-touch-icon.png',
        'description' => (string)($cfg['app_tagline'] ?? 'Direktori wisata, penginapan, homestay, kos, apartemen, dan gaya hidup Nusantara.'),
        'areaServed' => ['@type' => 'Country', 'name' => 'Indonesia'],
        'publishingPrinciples' => $base . '/disclaimer',
        'termsOfService' => $base . '/syarat-ketentuan',
        'privacyPolicy' => $base . '/kebijakan-privasi',
        'contactPoint' => [[
            '@type' => 'ContactPoint',
            'contactType' => 'customer support',
            'url' => $base . '/kontak',
            'availableLanguage' => ['Indonesian', 'English'],
        ]],
    ];
    if (!empty($cfg['social_same_as']) && is_array($cfg['social_same_as'])) {
        $sameAs = array_values(array_filter(array_map('strval', $cfg['social_same_as'])));
        if (!empty($sameAs)) {
            $orgSchema['sameAs'] = $sameAs;
        }
    }
    $html .= '<script type="application/ld+json" nonce="' . e(csp_nonce()) . '">' . json_encode($orgSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
    $localBizSchema = [
        '@context' => 'https://schema.org',
        '@type' => ['LocalBusiness', 'TravelAgency'],
        '@id' => $base . '/#localbusiness',
        'name' => 'VIST - Kunjungi Indonesiaku',
        'url' => $base . '/',
        'image' => $base . '/assets/hero-story/frame-00.webp',
        'logo' => $base . '/assets/apple-touch-icon.png',
        'description' => 'Direktori wisata, penginapan, homestay, kos, apartemen, oleh-oleh UMKM, olahraga urban, dan laundry di 38 provinsi Indonesia.',
        'priceRange' => 'Rp',
        'address' => [
            '@type' => 'PostalAddress',
            'addressLocality' => 'Tangerang',
            'addressRegion' => 'Banten',
            'addressCountry' => 'ID',
        ],
        'areaServed' => ['@type' => 'Country', 'name' => 'Indonesia'],
        'openingHoursSpecification' => [[
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
            'opens' => '00:00',
            'closes' => '23:59',
        ]],
        'contactPoint' => [[
            '@type' => 'ContactPoint',
            'contactType' => 'customer support',
            'url' => $base . '/kontak',
            'availableLanguage' => ['Indonesian', 'English'],
        ]],
    ];
    $html .= '<script type="application/ld+json" nonce="' . e(csp_nonce()) . '">' . json_encode($localBizSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
    return $html;
}

function seo_property_schemas(array $prop, array $photos): array {
    $base = seo_base_url();
    $catLabel = seo_category_label((string)$prop['category']);
    $url = $base . '/properti/' . $prop['slug'];
    $images = [];
    foreach ($photos as $ph) {
        $images[] = $base . '/' . ltrim((string)$ph['file_path'], '/');
    }
    if (empty($images)) {
        $images[] = $base . '/assets/studio-vist.webp';
    }
    $amenities = [];
    $rawFac = array_filter(array_map('trim', explode(',', (string)($prop['facilities'] ?? ''))));
    foreach ($rawFac as $fac) {
        $amenities[] = [
            '@type' => 'LocationFeatureSpecification',
            'name' => $fac,
            'value' => true,
        ];
    }

    $schemaType = match ((string)($prop['category'] ?? '')) {
        'oleh-oleh' => 'Store',
        'rental' => 'AutoRental',
        'olahraga-urban' => 'SportsActivityLocation',
        'laundry' => 'DryCleaningOrLaundry',
        default => 'LodgingBusiness',
    };
    $lodging = [
        '@context' => 'https://schema.org',
        '@type' => $schemaType,
        'name' => $prop['title'],
        'description' => (function_exists('mb_substr') ? mb_substr(strip_tags((string)$prop['description']), 0, 300) : substr(strip_tags((string)$prop['description']), 0, 300)),
        'url' => $url,
        'priceRange' => format_rupiah((int)$prop['price_amount']) . '/' . $prop['price_unit'],
        'image' => $images,
        'address' => [
            '@type' => 'PostalAddress',
            'addressLocality' => $prop['city'],
            'addressRegion' => $prop['province'],
            'addressCountry' => 'ID',
        ],
    ];
    if (!empty($amenities)) {
        $lodging['amenityFeature'] = $amenities;
    }

    $breadcrumb = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => t('home'), 'item' => $base . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $catLabel, 'item' => $base . '/kategori/' . $prop['category']],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $prop['city'], 'item' => $base . '/lokasi/' . make_slug((string)$prop['city'])],
            ['@type' => 'ListItem', 'position' => 4, 'name' => $prop['title'], 'item' => $url],
        ],
    ];

    $faq = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => [
            [
                '@type' => 'Question',
                'name' => 'Berapa tarif sewa di ' . $prop['title'] . '?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Tarif mulai ' . format_rupiah((int)$prop['price_amount']) . ' per ' . $prop['price_unit'] . '.',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'Di mana lokasi ' . $prop['title'] . '?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Berada di ' . $prop['city'] . ', ' . $prop['province'] . ', dekat ' . ($prop['landmark'] ?? '') . '.',
                ],
            ],
        ],
    ];

    return [$lodging, $breadcrumb, $faq];
}

function seo_category_default_cover(string $cat, int $seed = 0): string {
    $c = strtolower(trim($cat));
    $pools = [
        'oleh-oleh' => [
            '/assets/cat-oleholeh-bakpia.webp',
            '/assets/cat-oleholeh-kopi-batik.webp',
            '/assets/cat-oleholeh-kue-tradisional.webp',
        ],
        'rental' => [
            '/assets/cat-rental-mpv-bali.webp',
            '/assets/cat-rental-motor-scooter.webp',
            '/assets/cat-rental-hiace-wisata.webp',
        ],
        'olahraga-urban' => [
            '/assets/sport-padel-bali.webp',
            '/assets/sport-padel-jakarta.webp',
            '/assets/sport-minisoccer-turf.webp',
        ],
        'laundry' => [
            '/assets/laundry-dryclean-studio.webp',
            '/assets/card-homestay.webp',
            '/assets/laundry-sneaker-spa.webp',
        ],
        'kos' => ['/assets/card-kos.webp'],
        'apartemen' => ['/assets/hero-apartemen-skyline.webp'],
        'homestay' => ['/assets/card-homestay.webp'],
        'villa' => ['/assets/hero-ubud-villa.webp'],
    ];
    $list = $pools[$c] ?? ['/assets/studio-vist.webp'];
    return $list[abs($seed) % count($list)];
}
function render_verified_security_emblems(string $lang = 'id'): string {
    $isEn = ($lang === 'en');
    $host = strtolower((string)(parse_url(seo_base_url(), PHP_URL_HOST) ?? 'vist.my.id'));
    if ($host === '' || $host === 'localhost' || $host === '127.0.0.1') {
        $host = 'vist.my.id';
    }
    $hostEnc = rawurlencode($host);
    $aria = $isEn ? 'Security standards' : 'Standar keamanan';

    $items = [
        [
            'href' => 'https://www.ssllabs.com/ssltest/analyze.html?d=' . $hostEnc,
            'external' => true,
            'title' => 'Qualys SSL Labs · TLS 1.3',
            'svg' => '<svg class="sec-flat-svg" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.5 11V8.2a3.5 3.5 0 0 1 7 0V11" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="15.5" r="1.2" fill="currentColor"/></svg>',
            'strong' => 'SSL Labs',
            'small' => 'TLS 1.3',
        ],
        [
            'href' => 'https://developer.mozilla.org/en-US/observatory/analyze?host=' . $hostEnc,
            'external' => true,
            'title' => 'MDN HTTP Observatory',
            'svg' => '<svg class="sec-flat-svg" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.5 18.5 6.2v5c0 4.2-2.7 7.6-6.5 9.1-3.8-1.5-6.5-4.9-6.5-9.1v-5L12 3.5Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m9.2 12.1 2 2 3.8-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'strong' => 'HTTP Observatory',
            'small' => 'CSP Strict',
        ],
        [
            'href' => 'https://hstspreload.org/?domain=' . $hostEnc,
            'external' => true,
            'title' => 'HSTS Preload',
            'svg' => '<svg class="sec-flat-svg" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m8.8 12.2 2.2 2.2 4.4-4.6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'strong' => 'HSTS Preload',
            'small' => 'Strict HTTPS',
        ],
        [
            'href' => 'https://internet.nl/site/' . $hostEnc . '/',
            'external' => true,
            'title' => 'Internet.nl',
            'svg' => '<svg class="sec-flat-svg" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" stroke-width="1.8"/><ellipse cx="12" cy="12" rx="3.8" ry="8.5" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M3.8 12h16.4" stroke="currentColor" stroke-width="1.5"/></svg>',
            'strong' => 'Internet.nl',
            'small' => 'DNSSEC · IPv6',
        ],
        [
            'href' => 'https://transparencyreport.google.com/safe-browsing/search?url=' . $hostEnc,
            'external' => true,
            'title' => 'Google Safe Browsing',
            'svg' => '<svg class="sec-flat-svg" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.8 18.2 6.4v4.8c0 4-2.6 7.3-6.2 8.7-3.6-1.4-6.2-4.7-6.2-8.7V6.4L12 3.8Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="12" cy="11.5" r="2.2" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>',
            'strong' => 'Safe Browsing',
            'small' => 'Google Verified',
        ],
        [
            'href' => 'https://www.virustotal.com/gui/domain/' . $hostEnc,
            'external' => true,
            'title' => 'VirusTotal',
            'svg' => '<svg class="sec-flat-svg" viewBox="0 0 24 24" aria-hidden="true"><path d="M5.5 6.5h13v11h-13l5-5.5-5-5.5Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>',
            'strong' => 'VirusTotal',
            'small' => 'Domain Clean',
        ],
        [
            'href' => '/.well-known/security.txt',
            'external' => true,
            'title' => 'IETF RFC 9116 security.txt',
            'svg' => '<svg class="sec-flat-svg" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5h7l4 4v11a1.2 1.2 0 0 1-1.2 1.2H7A1.2 1.2 0 0 1 5.8 19.5V5.7A1.2 1.2 0 0 1 7 4.5Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 12.5h6M9 16h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>',
            'strong' => 'RFC 9116',
            'small' => 'security.txt',
        ],
        [
            'href' => '/syarat-ketentuan#hak-cipta',
            'external' => false,
            'title' => $isEn ? 'Copyright &amp; DMCA' : 'Hak Cipta &amp; DMCA',
            'svg' => '<svg class="sec-flat-svg" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M14.7 9.5a3.7 3.7 0 1 0 0 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
            'strong' => 'DMCA',
            'small' => $isEn ? 'Copyright' : 'Hak Cipta',
        ],
    ];

    $out = '<div class="container footer-trust-wrap">' . "
";
    $out .= '  <div class="footer-trust-row footer-trust-flat" role="list" aria-label="' . $aria . '">' . "
";
    foreach ($items as $it) {
        $attrs = $it['external'] ? ' target="_blank" rel="noopener noreferrer"' : '';
        $out .= '    <a class="sec-badge sec-badge-flat" role="listitem" href="' . e($it['href']) . '"' . $attrs . ' title="' . $it['title'] . '">' . "
";
        $out .= '      ' . $it['svg'] . "
";
        $out .= '      <span class="sec-badge-text"><strong>' . $it['strong'] . '</strong><small>' . $it['small'] . '</small></span>' . "
";
        $out .= '    </a>' . "
";
    }
    $out .= '  </div>' . "
";
    $out .= '</div>' . "
";
    return $out;
}


function render_unified_service_tabs(string $lang = 'id', string $activeSlug = ''): string {
    return vist_render_service_tabs($lang, $activeSlug);
}

function render_site_footer(string $lang = 'id', array $cfg = []): string {
    $isEn = ($lang === 'en');
    $base = rtrim(seo_base_url(), '/');
    $year = date('Y');
    $shareText = $isEn
        ? 'Discover curated stays, vehicle rentals, urban sports, and laundry across Indonesia: '
        : 'Temukan kos, homestay, rental kendaraan, olahraga urban, dan laundry pilihan di Indonesia: ';
    $tweetText = $isEn
        ? 'VIST, Visit My Indonesia: Curated Stays, Urban Sports & Laundry Directory'
        : 'VIST, Kunjungi Indonesiaku: Direktori Hunian, Olahraga Urban & Laundry Pilihan';

    $socialsHtml = '';
    foreach ([
        'social_instagram' => 'Instagram',
        'social_tiktok' => 'TikTok',
        'social_facebook' => ($isEn ? 'Facebook Page' : 'Halaman FB'),
        'social_youtube' => 'YouTube',
    ] as $sk => $sl) {
        $surl = trim((string)($cfg[$sk] ?? ''));
        if ($surl !== '' && str_starts_with($surl, 'https://')) {
            $socialsHtml .= '<a class="social-pill" href="' . e($surl) . '" target="_blank" rel="noopener noreferrer">' . e($sl) . '</a>';
        }
    }

    $tagline = $isEn
        ? 'Direct Indonesian directory for stays, souvenirs, vehicle rentals, urban sports, and laundry across 38 provinces with 0% commission.'
        : 'Direktori langsung hunian, oleh-oleh, rental kendaraan, olahraga urban, dan laundry di 38 provinsi Indonesia tanpa komisi perantara.';

    $html = '<footer class="footer">';
    $html .= '<div class="container footer-top">';
    $html .= '<div class="footer-brand-col">';
    $html .= '<a class="brand" href="/">';
    $html .= '<span class="brand-dot"></span><span>VIST</span>';
    $html .= '<span class="brand-sub">' . ($isEn ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku') . '</span>';
    $html .= '</a>';
    $html .= '<p class="footer-tagline">' . e($tagline) . '</p>';
    $html .= '</div>';
    $html .= '<div class="footer-tags" aria-label="' . ($isEn ? 'Popular categories' : 'Kategori populer') . '">';
    $html .= '<a class="footer-tag" href="/kategori/kos">' . ($isEn ? 'Boarding Rooms' : 'Kos') . '</a>';
    $html .= '<a class="footer-tag" href="/kategori/apartemen">' . ($isEn ? 'Apartments' : 'Apartemen') . '</a>';
    $html .= '<a class="footer-tag" href="/kategori/homestay">Homestay</a>';
    $html .= '<a class="footer-tag" href="/kategori/penginapan">' . ($isEn ? 'Stays &amp; Villas' : 'Penginapan') . '</a>';
    $html .= '<a class="footer-tag" href="/kategori/oleh-oleh">' . ($isEn ? 'Souvenir Shops' : 'Toko Oleh-Oleh') . '</a>';
    $html .= '<a class="footer-tag" href="/kategori/rental">' . ($isEn ? 'Vehicle Rental' : 'Rental Kendaraan') . '</a>';
    $html .= '<a class="footer-tag" href="/olahraga-urban">' . ($isEn ? 'Urban Sports' : 'Olahraga Urban') . '</a>';
    $html .= '<a class="footer-tag" href="/laundry">' . ($isEn ? 'Laundry Delivery' : 'Tempat Laundry') . '</a>';
    $html .= '<a class="footer-tag" href="/artikel">' . ($isEn ? 'Articles' : 'Artikel') . '</a>';
    $html .= '<a class="footer-tag" href="/#destinasiNusantara">' . ($isEn ? 'Destinations' : 'Destinasi Nusantara') . '</a>';
    $html .= '<a class="footer-tag" href="/masuk" data-open-monetize-modal="1">' . ($isEn ? 'List Free' : 'Pasang Iklan Gratis') . '</a>';
    $html .= '<a class="footer-tag" href="/#pasangIklanSorotan" data-open-monetize-modal="1">' . ($isEn ? 'Featured Ads' : 'Iklan Sorotan') . '</a>';
    $html .= '</div></div>';
    $nlTitle = $isEn ? 'Stay Updated with VIST' : 'Dapatkan Info & Kurasi Terbaru VIST';
    $nlSub = $isEn
        ? 'Curated Indonesian stays and travel guides in your inbox. One-click unsubscribe anytime.'
        : 'Rekomendasi hunian dan destinasi pilihan Nusantara langsung ke email Anda. Bisa berhenti kapan saja dalam satu klik.';
    $nlPlaceholder = $isEn ? 'Enter your email address...' : 'Masukkan alamat email Anda...';
    $nlBtn = $isEn ? 'Subscribe' : 'Berlangganan';
    $nlManage = $isEn ? 'Manage / Unsubscribe' : 'Kelola / Berhenti Langganan';
    $html .= '<div class="container"><section class="vist-footer-newsletter" aria-label="' . e($nlTitle) . '">';
    $html .= '<div class="vist-fn-copy"><h3 class="vist-fn-title">' . e($nlTitle) . '</h3><p class="vist-fn-sub">' . e($nlSub) . ' <a href="/berhenti-langganan" style="text-decoration:underline;">' . e($nlManage) . '</a></p></div>';
    $html .= '<form id="vistFooterNewsForm" class="vist-fn-form" method="post" action="/newsletter" data-no-auto-loading="1">';
    $html .= csrf_field() . honeypot_field();
    $html .= '<input type="hidden" name="act" value="subscribe">';
    $html .= '<label class="sr-only" for="vistFooterNewsEmail">' . e($nlPlaceholder) . '</label>';
    $html .= '<input id="vistFooterNewsEmail" class="input" type="email" name="email" required maxlength="185" placeholder="' . e($nlPlaceholder) . '">';
    $html .= '<button type="submit" class="btn btn-primary btn-sm">' . e($nlBtn) . '</button>';
    $html .= '<div id="vistFooterNewsStatus" class="vist-fn-status" role="status" aria-live="polite"></div>';
    $html .= '</form></section></div>';
    $html .= render_verified_security_emblems($lang);
    $html .= '<div class="container footer-share">';
    $html .= '<a class="social-pill" href="https://wa.me/?text=' . rawurlencode($shareText . $base . '/') . '" target="_blank" rel="noopener noreferrer">' . ($isEn ? 'Share on WhatsApp' : 'Bagikan ke WhatsApp') . '</a>';
    $html .= '<a class="social-pill" href="https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($base . '/') . '" target="_blank" rel="noopener noreferrer">Facebook</a>';
    $html .= '<a class="social-pill" href="https://twitter.com/intent/tweet?text=' . rawurlencode($tweetText) . '&amp;url=' . rawurlencode($base . '/') . '" target="_blank" rel="noopener noreferrer">X</a>';
    $html .= '<button type="button" class="social-pill" data-copy-link="' . e($base . '/') . '">' . ($isEn ? 'Copy Link' : 'Salin Tautan') . '</button>';
    $html .= $socialsHtml;
    $html .= '</div>';
    $html .= '<div class="container footer-bottom">';
    $html .= '<div class="footer-copy">&copy; ' . $year . ' <strong>VIST</strong>, ' . ($isEn ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku') . ' (vist.my.id). ' . ($isEn ? 'All rights reserved.' : 'Seluruh hak cipta dilindungi.') . '</div>';
    $html .= '<nav class="footer-legal" aria-label="' . ($isEn ? 'Legal links' : 'Tautan hukum') . '">';
    $html .= '<a href="/syarat-ketentuan">' . ($isEn ? 'Terms' : 'Syarat &amp; Ketentuan') . '</a>';
    $html .= '<a href="/kebijakan-privasi">' . ($isEn ? 'Privacy' : 'Privasi') . '</a>';
    $html .= '<a href="/disclaimer">Disclaimer</a>';
    $html .= '<a href="/kontak">' . ($isEn ? 'Contact Us' : 'Hubungi Kami') . '</a>';
    $html .= '<a href="/newsletter">' . ($isEn ? 'Newsletter' : 'Buletin') . '</a>';
    $html .= '<a href="/laporkan">' . ($isEn ? 'Report' : 'Laporkan') . '</a>';
    $html .= '<a href="#cookie-settings" data-open-cookie-settings="1">' . ($isEn ? 'Cookie Settings' : 'Pengaturan Cookie') . '</a>';
    $html .= '<a href="/sitemap.xml">Sitemap</a>';
    $html .= '</nav></div></footer>';
    return $html;
}
