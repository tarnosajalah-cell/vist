<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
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
    $sep = str_contains($canonical, '?') ? '&' : '?';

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
    $html .= '<link rel="canonical" href="' . e($canonical) . '">' . "\n";
    $html .= '<link rel="alternate" hreflang="id" href="' . e($canonical . $sep . 'lang=id') . '">' . "\n";
    $html .= '<link rel="alternate" hreflang="en" href="' . e($canonical . $sep . 'lang=en') . '">' . "\n";
    $html .= '<link rel="alternate" hreflang="x-default" href="' . e($canonical) . '">' . "\n";
    $html .= '<link rel="alternate" type="application/rss+xml" title="' . e($cfg['app_name']) . ' RSS" href="' . e($base . '/feed.xml') . '">' . "\n";
    $html .= '<link rel="icon" href="/favicon.ico?v=3" sizes="48x48">' . "\n";
    $html .= '<link rel="icon" type="image/svg+xml" href="/assets/icon.svg?v=3">' . "\n";
    $html .= '<link rel="icon" type="image/png" sizes="48x48" href="/assets/favicon-48x48.png?v=3">' . "\n";
    $html .= '<link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32x32.png?v=3">' . "\n";
    $html .= '<link rel="apple-touch-icon" sizes="180x180" href="/assets/apple-touch-icon.png?v=3">' . "\n";
    $html .= '<link rel="manifest" href="/manifest.json">' . "\n";
    $html .= '<meta property="og:site_name" content="' . e($cfg['app_name']) . '">' . "\n";
    $html .= '<meta property="og:type" content="' . e($ogType) . '">' . "\n";
    $html .= '<meta property="og:title" content="' . e($title) . '">' . "\n";
    $html .= '<meta property="og:description" content="' . e($desc) . '">' . "\n";
    $html .= '<meta property="og:url" content="' . e($canonical) . '">' . "\n";
    $html .= '<meta property="og:locale" content="' . (current_lang() === 'en' ? 'en_US' : 'id_ID') . '">' . "\n";
    $html .= '<meta property="og:locale:alternate" content="' . (current_lang() === 'en' ? 'id_ID' : 'en_US') . '">' . "\n";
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
    $html .= '<link rel="stylesheet" href="/assets/style.css?v=110">' . "\n";
    $html .= '<script nonce="' . e(csp_nonce()) . '">(function(){var m=localStorage.getItem("vist_sky_mode_v1")||"auto";var d=new Date(),h=d.getHours()+d.getMinutes()/60;var s=(h>=5&&h<8)?"dawn":(h>=8&&h<16)?"day":(h>=16&&h<18.25)?"dusk":"night";var r=document.documentElement;if(m==="dark"){r.setAttribute("data-theme","dark");r.setAttribute("data-sky","night");}else if(m==="light"){r.removeAttribute("data-theme");r.setAttribute("data-sky",s==="night"?"day":s);}else{r.setAttribute("data-sky",s);if(s==="night")r.setAttribute("data-theme","dark");else r.removeAttribute("data-theme");}})();</script>' . "\n";
    $html .= '<script nonce="' . e(csp_nonce()) . '">document.querySelectorAll("link[data-async-font]").forEach(function(l){l.media="all";});</script>' . "\n";

    if (!empty($meta['schemas']) && is_array($meta['schemas'])) {
        foreach ($meta['schemas'] as $schema) {
            $json = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($json !== false) {
                $html .= '<script type="application/ld+json" nonce="' . e(csp_nonce()) . '">' . $json . '</script>' . "\n";
            }
        }
    }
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
    $host = strtolower((string)(parse_url(site_base_url(), PHP_URL_HOST) ?? 'vist.my.id'));
    if ($host === '' || $host === 'localhost' || $host === '127.0.0.1') {
        $host = 'vist.my.id';
    }
    $hostEnc = rawurlencode($host);
    $aria = $isEn ? 'Verified open-source &amp; public web security standards' : 'Standar &amp; verifikasi keamanan web terbuka';
    $extArrow = '<span class="sec-badge-ext" aria-hidden="true">↗</span>';

    $items = [
        [
            'href' => 'https://www.ssllabs.com/ssltest/analyze.html?d=' . $hostEnc,
            'external' => true,
            'title' => $isEn ? 'Verify live TLS 1.3 &amp; SSL certificate grade on Qualys SSL Labs' : 'Verifikasi langsung nilai TLS 1.3 &amp; sertifikat SSL di Qualys SSL Labs',
            'svg' => '<svg class="sec-svg" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="6" fill="#0F766E"/><path d="M8.5 10.5V8.8a3.5 3.5 0 0 1 7 0v1.7" fill="none" stroke="#FFFFFF" stroke-width="1.8" stroke-linecap="round"/><rect x="7" y="10.5" width="10" height="6.8" rx="1.8" fill="#FFFFFF"/><circle cx="12" cy="13.9" r="1.15" fill="#0F766E"/></svg>',
            'strong' => 'SSL Labs · TLS 1.3',
            'small' => $isEn ? 'Verify Live Audit' : 'Cek Audit Langsung',
        ],
        [
            'href' => 'https://developer.mozilla.org/en-US/observatory/analyze?host=' . $hostEnc,
            'external' => true,
            'title' => $isEn ? 'Verify live CSP &amp; HTTP security headers on MDN HTTP Observatory (Open Source)' : 'Verifikasi langsung CSP &amp; header keamanan di MDN HTTP Observatory (Open Source)',
            'svg' => '<svg class="sec-svg" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="6" fill="#0369A1"/><path d="M12 5.2 17.4 7.5v4.1c0 3.4-2.3 6.1-5.4 7.1-3.1-1-5.4-3.7-5.4-7.1V7.5L12 5.2Z" fill="#FFFFFF"/><path d="m9.6 12.1 1.7 1.7 3.3-3.4" fill="none" stroke="#0369A1" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'strong' => 'HTTP Observatory',
            'small' => $isEn ? 'Open-Source CSP &amp; Headers' : 'Audit Header Open Source',
        ],
        [
            'href' => 'https://hstspreload.org/?domain=' . $hostEnc,
            'external' => true,
            'title' => $isEn ? 'Verify HTTPS-only HSTS Preload policy for major browsers' : 'Verifikasi kebijakan HSTS Preload wajib HTTPS di browser utama',
            'svg' => '<svg class="sec-svg" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="6" fill="#047857"/><path d="M7.2 12.4 10.4 15.6 16.8 8.8" fill="none" stroke="#FFFFFF" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'strong' => 'HSTS Preload',
            'small' => $isEn ? 'Strict HTTPS Enforced' : 'Wajib HTTPS Browser',
        ],
        [
            'href' => 'https://internet.nl/site/' . $hostEnc . '/',
            'external' => true,
            'title' => $isEn ? 'Verify IPv6, DNSSEC, HTTPS, RPKI &amp; modern open internet standards on Internet.nl' : 'Verifikasi IPv6, DNSSEC, HTTPS, RPKI &amp; standar internet modern di Internet.nl',
            'svg' => '<svg class="sec-svg" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="6" fill="#0E7490"/><circle cx="12" cy="12" r="5.5" fill="none" stroke="#FFFFFF" stroke-width="1.7"/><ellipse cx="12" cy="12" rx="2.6" ry="5.5" fill="none" stroke="#FFFFFF" stroke-width="1.4"/><path d="M6.8 12h10.4" stroke="#FFFFFF" stroke-width="1.4"/></svg>',
            'strong' => 'Internet.nl',
            'small' => $isEn ? 'Open Web Standards' : 'Standar Web Terbuka',
        ],
        [
            'href' => '/.well-known/security.txt',
            'external' => true,
            'title' => $isEn ? 'Open official IETF RFC 9116 vulnerability disclosure file (security.txt)' : 'Buka file resmi pelaporan celah keamanan IETF RFC 9116 (security.txt)',
            'svg' => '<svg class="sec-svg" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="6" fill="#1E293B"/><path d="M8 6.8h5.6l3 3v7.4a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V7.8a1 1 0 0 1 1-1Z" fill="none" stroke="#FFFFFF" stroke-width="1.6" stroke-linejoin="round"/><path d="M9.6 12.2h4.8M9.6 15h3.2" stroke="#5EEAD4" stroke-width="1.6" stroke-linecap="round"/></svg>',
            'strong' => 'RFC 9116 security.txt',
            'small' => $isEn ? 'Vulnerability Disclosure' : 'Kontak Keamanan Resmi',
        ],
        [
            'href' => '/syarat-ketentuan#hak-cipta',
            'external' => false,
            'title' => $isEn ? 'Protected against site cloning under Copyright Law and DMCA' : 'Dilindungi dari kloning situs berdasarkan UU Hak Cipta dan DMCA',
            'svg' => '<svg class="sec-svg" viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="6" fill="#0F172A"/><circle cx="12" cy="12" r="5.3" fill="none" stroke="#FFFFFF" stroke-width="1.7"/><path d="M13.9 10.1a2.8 2.8 0 1 0 0 3.8" fill="none" stroke="#FFFFFF" stroke-width="1.7" stroke-linecap="round"/></svg>',
            'strong' => $isEn ? 'Copyright &amp; DMCA' : 'Hak Cipta &amp; DMCA',
            'small' => $isEn ? 'Anti-Cloning Policy' : 'Anti-Kloning Resmi',
        ],
    ];

    $out = '<div class="container footer-trust-wrap">' . "\n";
    $out .= '  <div class="footer-trust-head">' . "\n";
    $out .= '    <span class="footer-trust-label">' . ($isEn ? 'Live Verifiable Security Standards (Click to Audit)' : 'Standar Keamanan Terverifikasi (Klik untuk Audit Langsung)') . '</span>' . "\n";
    $out .= '  </div>' . "\n";
    $out .= '  <div class="footer-trust-row" role="list" aria-label="' . $aria . '">' . "\n";
    foreach ($items as $it) {
        $attrs = $it['external'] ? ' target="_blank" rel="noopener noreferrer"' : '';
        $out .= '    <a class="sec-badge sec-badge-link" role="listitem" href="' . e($it['href']) . '"' . $attrs . ' title="' . $it['title'] . '">' . "\n";
        $out .= '      ' . $it['svg'] . "\n";
        $out .= '      <span class="sec-badge-text"><strong>' . $it['strong'] . '</strong><small>' . $it['small'] . '</small></span>' . "\n";
        $out .= '      ' . $extArrow . "\n";
        $out .= '    </a>' . "\n";
    }
    $out .= '  </div>' . "\n";
    $out .= '</div>' . "\n";
    return $out;
}
