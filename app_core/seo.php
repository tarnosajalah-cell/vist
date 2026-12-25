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
    $robots = (string)($meta['robots'] ?? 'index, follow, max-image-preview:large, max-snippet:-1');
    $sep = str_contains($canonical, '?') ? '&' : '?';

    $html = '<meta charset="UTF-8">' . "\n";
    $html .= '<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">' . "\n";
    $html .= '<meta name="theme-color" content="#C84B31">' . "\n";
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
    $html .= '<link rel="manifest" href="/manifest.json">' . "\n";
    $html .= '<meta property="og:site_name" content="' . e($cfg['app_name']) . '">' . "\n";
    $html .= '<meta property="og:type" content="' . e($ogType) . '">' . "\n";
    $html .= '<meta property="og:title" content="' . e($title) . '">' . "\n";
    $html .= '<meta property="og:description" content="' . e($desc) . '">' . "\n";
    $html .= '<meta property="og:url" content="' . e($canonical) . '">' . "\n";
    $html .= '<meta property="og:image" content="' . e($ogImage) . '">' . "\n";
    $html .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
    $html .= '<meta name="twitter:title" content="' . e($title) . '">' . "\n";
    $html .= '<meta name="twitter:description" content="' . e($desc) . '">' . "\n";
    $html .= '<meta name="twitter:image" content="' . e($ogImage) . '">' . "\n";
    $html .= '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
    $html .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
    $html .= '<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">' . "\n";
    $html .= '<link rel="stylesheet" href="/assets/style.css?v=7">' . "\n";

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

    $lodging = [
        '@context' => 'https://schema.org',
        '@type' => 'LodgingBusiness',
        'name' => $prop['title'],
        'description' => mb_substr(strip_tags((string)$prop['description']), 0, 300),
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
                    'text' => 'Berada di ' . $prop['city'] . ', ' . $prop['province'] . ', dekat ' . $prop['landmark'] . '.',
                ],
            ],
        ],
    ];

    return [$lodging, $breadcrumb, $faq];
}
