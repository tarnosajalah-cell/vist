<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function ensure_affiliates_table(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS affiliate_offers (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                partner_name VARCHAR(80) NOT NULL DEFAULT 'Blibli Tiket',
                category VARCHAR(40) NOT NULL DEFAULT 'pesawat',
                title VARCHAR(160) NOT NULL,
                subtitle VARCHAR(260) NOT NULL,
                badge_text VARCHAR(60) NOT NULL DEFAULT 'Partner Perjalanan',
                cta_label VARCHAR(60) NOT NULL DEFAULT 'Cek Promo',
                affiliate_url VARCHAR(600) NOT NULL,
                image_url VARCHAR(255) NOT NULL DEFAULT '',
                target_city VARCHAR(80) NOT NULL DEFAULT '',
                clicks_count INT UNSIGNED NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_aff_active (is_active, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $colCheck = $pdo->query("SHOW COLUMNS FROM affiliate_offers LIKE 'image_url'");
        if (!$colCheck || !$colCheck->fetch()) {
            $pdo->exec("ALTER TABLE affiliate_offers ADD COLUMN image_url VARCHAR(255) NOT NULL DEFAULT '' AFTER affiliate_url");
        }
        $ready = true;
    } catch (Throwable $e) {
    }
}

function validate_affiliate_url(string $raw): ?string {
    $url = trim($raw);
    if ($url === '' || strlen($url) > 600) {
        return null;
    }
    $parsed = parse_url($url);
    if (!is_array($parsed)) {
        return null;
    }
    $scheme = strtolower((string)($parsed['scheme'] ?? ''));
    $host = strtolower((string)($parsed['host'] ?? ''));
    if ($scheme !== 'https' || $host === '' || !str_contains($host, '.')) {
        return null;
    }
    if (preg_match('/^(localhost|127\.|10\.|192\.168\.|169\.254\.|172\.(1[6-9]|2\d|3[0-1])\.)/', $host)) {
        return null;
    }
    return $url;
}

function affiliate_category_label(string $cat): string {
    return match ($cat) {
        'pesawat' => 'Tiket Pesawat',
        'kereta' => 'Tiket Kereta Api',
        'hotel' => 'Hotel & Vila',
        'atraksi' => 'Atraksi & Wisata',
        'sewa-mobil' => 'Sewa Mobil & Transfer',
        'oleh-oleh' => 'Makanan & Oleh-Oleh Khas',
        'kerajinan' => 'Batik, Kebaya & Kerajinan Daerah',
        'keperluan-hunian' => 'Perlengkapan Kos & Apartemen',
        'kuliner' => 'Kuliner & Voucher Resto',
        'belanja' => 'Belanja & Perlengkapan Wisata',
        default => 'Perjalanan & Oleh-Oleh',
    };
}

function active_affiliate_offers(PDO $pdo, int $limit = 12): array {
    ensure_affiliates_table($pdo);
    try {
        $stmt = $pdo->prepare('SELECT * FROM affiliate_offers WHERE is_active = 1 ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, max(1, min(24, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function is_public_external_url(string $url): bool {
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($scheme !== 'https' || $host === '' || $host === 'localhost' || str_ends_with($host, '.local')) {
        return false;
    }
    $ips = @gethostbynamel($host);
    if (!is_array($ips) || empty($ips)) {
        return false;
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }
    return true;
}

function unwrap_affiliate_query_url(string $url): string {
    $current = $url;
    $paramKeys = ['af_web_dp', 'deep_link_value', 'url', 'u', 'redirect', 'redirect_url', 'target', 'dest', 'link', 'af_dp', 'web_url'];
    for ($hop = 0; $hop < 3; $hop++) {
        $query = (string)(parse_url($current, PHP_URL_QUERY) ?? '');
        if ($query === '') {
            break;
        }
        parse_str($query, $qs);
        if (!is_array($qs)) {
            break;
        }
        $next = '';
        foreach ($paramKeys as $pk) {
            if (!empty($qs[$pk]) && is_string($qs[$pk])) {
                $cand = trim(rawurldecode($qs[$pk]));
                if (str_starts_with($cand, 'https://') && is_public_external_url($cand)) {
                    $next = $cand;
                    break;
                }
            }
        }
        if ($next === '' || $next === $current) {
            break;
        }
        $current = $next;
    }
    return $current;
}

function extract_url_product_clues(string $url): array {
    $parts = parse_url($url);
    $host = strtolower((string)($parts['host'] ?? ''));
    $path = rawurldecode((string)($parts['path'] ?? ''));
    $query = rawurldecode((string)($parts['query'] ?? ''));
    $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn(string $s): bool => $s !== ''));
    $productName = '';
    $merchant = '';

    foreach ($segments as $idx => $seg) {
        $low = strtolower($seg);
        if (in_array($low, ['p', 'product', 'produk', 'item', 'c', 'cari', 'search', 'wisata', 'to-do', 'things-to-do', 'hotel', 'hotels'], true) && isset($segments[$idx + 1])) {
            $cand = $segments[$idx + 1];
            if (!preg_match('/^(ps--|pc--|is--|MTA-|B[0-9A-Z]{8,})/i', $cand)) {
                $productName = $cand;
                break;
            }
        }
        if (in_array($low, ['merchant', 'brand', 'toko', 'official-store'], true) && isset($segments[$idx + 1])) {
            $merchant = $segments[$idx + 1];
        }
    }

    if ($productName === '') {
        $best = '';
        foreach ($segments as $seg) {
            if (preg_match('/^(ps--|pc--|is--|MTA-|id|en|p|c|s|v|ref|go|r|l)$/i', $seg)) {
                continue;
            }
            if (preg_match('/^[a-z0-9]{1,8}$/i', $seg) && !str_contains($seg, '-')) {
                continue;
            }
            if (strlen($seg) > strlen($best)) {
                $best = $seg;
            }
        }
        $productName = $best;
    }

    $cleanSlug = static function (string $s): string {
        $s = preg_replace('/\.(html?|php|aspx?)$/i', '', $s) ?? $s;
        $s = preg_replace('/[-_]+/', ' ', $s) ?? $s;
        $s = preg_replace('/\b(ps|pc|is|mta|sku|ref|utm)\b.*$/i', '', $s) ?? $s;
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');
        if ($s === '' || mb_strlen($s) < 3) {
            return '';
        }
        return mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    };

    $nameOut = $cleanSlug($productName);
    $merchantOut = $cleanSlug($merchant);

    $cityFound = '';
    $hay = strtolower($path . ' ' . $query);
    $cities = ['Yogyakarta', 'Jogja', 'Bali', 'Bandung', 'Bogor', 'Lombok', 'Labuan Bajo', 'Jakarta', 'Surabaya', 'Malang', 'Semarang', 'Solo', 'Medan', 'Makassar', 'Palembang', 'Padang', 'Manado', 'Batu', 'Garut', 'Cirebon', 'Lampung', 'Pontianak', 'Banjarmasin', 'Raja Ampat', 'Sleman', 'Kaliurang', 'Ubud', 'Seminyak', 'Kuta'];
    foreach ($cities as $c) {
        if (str_contains($hay, strtolower(str_replace(' ', '-', $c))) || str_contains($hay, strtolower($c))) {
            $cityFound = $c === 'Jogja' ? 'Yogyakarta' : $c;
            break;
        }
    }

    return [
        'host' => $host,
        'product' => mb_substr($nameOut, 0, 140),
        'merchant' => mb_substr($merchantOut, 0, 80),
        'city' => $cityFound,
    ];
}

function is_blocked_title(string $title): bool {
    $low = strtolower(trim($title));
    if ($low === '' || mb_strlen($low) < 4) {
        return true;
    }
    foreach (['access denied', 'just a moment', 'attention required', '403 forbidden', '404 not found', 'robot check', 'captcha', 'cloudflare', 'please wait', 'redirecting', 'security check', 'error 403'] as $bad) {
        if (str_contains($low, $bad)) {
            return true;
        }
    }
    return false;
}

function extract_meta_tag(string $html, string $attr, string $val): string {
    $qVal = preg_quote($val, '/');
    if (preg_match('/<meta[^>]+' . $attr . '=["\']' . $qVal . '["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
        return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    if (preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+' . $attr . '=["\']' . $qVal . '["\']/i', $html, $m)) {
        return html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return '';
}

function curl_fetch_html_limited(string $url): array {
    $res = ['html' => '', 'final_url' => $url, 'http_code' => 0];
    if (!function_exists('curl_init') || !is_public_external_url($url)) {
        return $res;
    }
    $ch = curl_init($url);
    $maxBytes = 327680;
    $buf = '';
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 8,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_TIMEOUT => 9,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        CURLOPT_HTTPHEADER => [
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
            'Cache-Control: no-cache',
            'Upgrade-Insecure-Requests: 1',
        ],
        CURLOPT_WRITEFUNCTION => static function ($chHandle, string $chunk) use (&$buf, $maxBytes): int {
            $rem = $maxBytes - strlen($buf);
            if ($rem <= 0) {
                return 0;
            }
            $buf .= substr($chunk, 0, $rem);
            return strlen($chunk);
        },
    ]);
    curl_exec($ch);
    $finalUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res['html'] = $buf;
    $res['http_code'] = $httpCode;
    if ($finalUrl !== '' && is_public_external_url($finalUrl)) {
        $res['final_url'] = $finalUrl;
    }
    return $res;
}

function affiliate_safe_image_path(string $raw): string {
    $p = trim($raw);
    if ($p === '' || strlen($p) > 255) {
        return '';
    }
    if (preg_match('#^/(uploads/affiliates|assets)/[a-zA-Z0-9._/-]+\.(webp|jpe?g|png)$#i', $p) && !str_contains($p, '..')) {
        return $p;
    }
    return '';
}

function affiliate_resolve_url(string $cand, string $baseUrl): string {
    $c = trim(html_entity_decode($cand, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($c === '' || str_starts_with($c, 'data:')) {
        return '';
    }
    if (str_starts_with($c, '//')) {
        return 'https:' . $c;
    }
    if (str_starts_with($c, 'https://')) {
        return $c;
    }
    if (str_starts_with($c, 'http://')) {
        return 'https://' . substr($c, 7);
    }
    $parts = parse_url($baseUrl);
    if (!is_array($parts) || empty($parts['host'])) {
        return '';
    }
    $origin = 'https://' . $parts['host'];
    if (str_starts_with($c, '/')) {
        return $origin . $c;
    }
    return $origin . '/' . ltrim($c, '/');
}

function affiliate_save_gd_webp($img): string {
    $dir = dirname(__DIR__) . '/public_html/uploads/affiliates';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return '';
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 40 || $h < 40) {
        return '';
    }
    $maxW = 960;
    $targetW = $w > $maxW ? $maxW : $w;
    $targetH = (int)max(40, round($h * ($targetW / $w)));
    $dst = imagecreatetruecolor($targetW, $targetH);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $bg = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $bg);
    imagealphablending($dst, true);
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $targetW, $targetH, $w, $h);
    $name = 'aff_' . bin2hex(random_bytes(8));
    if (function_exists('imagewebp')) {
        $file = $name . '.webp';
        if (@imagewebp($dst, $dir . '/' . $file, 84)) {
            imagedestroy($dst);
            return '/uploads/affiliates/' . $file;
        }
    }
    $file = $name . '.jpg';
    if (@imagejpeg($dst, $dir . '/' . $file, 86)) {
        imagedestroy($dst);
        return '/uploads/affiliates/' . $file;
    }
    imagedestroy($dst);
    return '';
}

function affiliate_download_image(string $imgUrl): string {
    $url = trim($imgUrl);
    if (!str_starts_with($url, 'https://') || strlen($url) > 1000 || !is_public_external_url($url) || !function_exists('curl_init') || !function_exists('imagecreatefromstring')) {
        return '';
    }
    $maxBytes = 5 * 1024 * 1024;
    $buf = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER => ['Accept: image/avif,image/webp,image/apng,image/*,*/*;q=0.8'],
        CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$buf, $maxBytes): int {
            $len = strlen($chunk);
            if (strlen($buf) + $len > $maxBytes) {
                return 0;
            }
            $buf .= $chunk;
            return $len;
        },
    ]);
    @curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 400 || strlen($buf) < 800) {
        return '';
    }
    $info = @getimagesizefromstring($buf);
    if (!is_array($info) || ($info[0] ?? 0) < 80 || ($info[1] ?? 0) < 80) {
        return '';
    }
    $img = @imagecreatefromstring($buf);
    if (!$img) {
        return '';
    }
    $saved = affiliate_save_gd_webp($img);
    imagedestroy($img);
    return $saved;
}

function affiliate_upload_image(array $file): array {
    if (empty($file['tmp_name']) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => 'File foto tidak valid.'];
    }
    if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['ok' => false, 'path' => '', 'error' => 'Ukuran foto maksimal 5 MB.'];
    }
    $raw = @file_get_contents((string)$file['tmp_name']);
    if ($raw === false || strlen($raw) < 200) {
        return ['ok' => false, 'path' => '', 'error' => 'Gagal membaca file foto.'];
    }
    $info = @getimagesizefromstring($raw);
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
    if (!is_array($info) || !in_array((int)($info[2] ?? 0), $allowed, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Format foto harus JPG, PNG, atau WebP.'];
    }
    $img = @imagecreatefromstring($raw);
    if (!$img) {
        return ['ok' => false, 'path' => '', 'error' => 'Foto tidak dapat diproses.'];
    }
    $saved = affiliate_save_gd_webp($img);
    imagedestroy($img);
    if ($saved === '') {
        return ['ok' => false, 'path' => '', 'error' => 'Gagal menyimpan foto ke server.'];
    }
    return ['ok' => true, 'path' => $saved, 'error' => ''];
}

function affiliate_delete_local_image(string $path): void {
    $safe = affiliate_safe_image_path($path);
    if ($safe !== '' && str_starts_with($safe, '/uploads/affiliates/')) {
        $full = dirname(__DIR__) . '/public_html' . $safe;
        if (is_file($full)) {
            @unlink($full);
        }
    }
}

function fetch_affiliate_page_context(string $url): array {
    $unwrapped = unwrap_affiliate_query_url($url);
    $ctx = [
        'fetched' => false,
        'final_url' => $unwrapped,
        'http_code' => 0,
        'title' => '',
        'description' => '',
        'headings' => '',
        'structured' => '',
        'price_hint' => '',
        'snippet' => '',
        'url_product' => '',
        'url_merchant' => '',
        'url_city' => '',
        'image_url' => '',
    ];

    $fetched = curl_fetch_html_limited($unwrapped);
    $finalUrl = unwrap_affiliate_query_url($fetched['final_url']);
    $html = $fetched['html'];
    $httpCode = (int)$fetched['http_code'];

    if ($html !== '' && preg_match('/<meta[^>]+http-equiv=["\']refresh["\'][^>]+content=["\'][^"\']*url=([^"\';\s]+)/i', $html, $rm)) {
        $metaTarget = trim(html_entity_decode($rm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (str_starts_with($metaTarget, 'https://') && is_public_external_url($metaTarget)) {
            $fetched2 = curl_fetch_html_limited(unwrap_affiliate_query_url($metaTarget));
            if ($fetched2['html'] !== '') {
                $html = $fetched2['html'];
                $finalUrl = unwrap_affiliate_query_url($fetched2['final_url']);
                $httpCode = (int)$fetched2['http_code'];
            }
        }
    } elseif ($html !== '' && preg_match('/(?:window\.)?location(?:\.href|\.replace)?\s*(?:=|\()\s*["\'](https:\/\/[^"\']+)["\']/i', $html, $jm)) {
        $jsTarget = trim(stripslashes($jm[1]));
        if (is_public_external_url($jsTarget) && $jsTarget !== $finalUrl) {
            $fetched2 = curl_fetch_html_limited(unwrap_affiliate_query_url($jsTarget));
            if ($fetched2['html'] !== '') {
                $html = $fetched2['html'];
                $finalUrl = unwrap_affiliate_query_url($fetched2['final_url']);
                $httpCode = (int)$fetched2['http_code'];
            }
        }
    }

    $ctx['final_url'] = $finalUrl;
    $ctx['http_code'] = $httpCode;

    $clues = extract_url_product_clues($finalUrl);
    if ($clues['product'] === '' && $finalUrl !== $url) {
        $clues = extract_url_product_clues($url);
    }
    $ctx['url_product'] = $clues['product'];
    $ctx['url_merchant'] = $clues['merchant'];
    $ctx['url_city'] = $clues['city'];

    if ($html === '' || $httpCode >= 400) {
        return $ctx;
    }

    $title = extract_meta_tag($html, 'property', 'og:title');
    if ($title === '') {
        $title = extract_meta_tag($html, 'name', 'twitter:title');
    }
    if ($title === '' && preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
        $title = html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags($m[1])) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    if (is_blocked_title($title)) {
        $title = '';
    }

    $desc = extract_meta_tag($html, 'property', 'og:description');
    if ($desc === '') {
        $desc = extract_meta_tag($html, 'name', 'description');
    }
    if ($desc === '') {
        $desc = extract_meta_tag($html, 'name', 'twitter:description');
    }

    $heads = [];
    if (preg_match_all('/<h[12][^>]*>(.*?)<\/h[12]>/is', $html, $hm)) {
        foreach (array_slice($hm[1], 0, 5) as $hRaw) {
            $cleanH = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($hRaw), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            if (mb_strlen($cleanH) >= 4 && !is_blocked_title($cleanH)) {
                $heads[] = mb_substr($cleanH, 0, 120);
            }
        }
    }

    $ldNotes = [];
    $priceHint = '';
    $ldImg = '';
    if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $lm)) {
        foreach (array_slice($lm[1], 0, 5) as $ldRaw) {
            $ld = json_decode(trim($ldRaw), true);
            if (!is_array($ld)) {
                continue;
            }
            $nodes = isset($ld['@graph']) && is_array($ld['@graph']) ? $ld['@graph'] : [$ld];
            foreach ($nodes as $node) {
                if (!is_array($node)) {
                    continue;
                }
                $ldName = trim((string)($node['name'] ?? ''));
                $ldDesc = trim((string)($node['description'] ?? ''));
                $ldType = is_string($node['@type'] ?? null) ? $node['@type'] : '';
                $brand = '';
                if (is_array($node['brand'] ?? null) && !empty($node['brand']['name'])) {
                    $brand = (string)$node['brand']['name'];
                } elseif (is_string($node['brand'] ?? null)) {
                    $brand = $node['brand'];
                }
                if (is_array($node['offers'] ?? null)) {
                    $off = isset($node['offers'][0]) && is_array($node['offers'][0]) ? $node['offers'][0] : $node['offers'];
                    $pVal = (string)($off['price'] ?? $off['lowPrice'] ?? '');
                    $pCur = (string)($off['priceCurrency'] ?? 'IDR');
                    if ($pVal !== '' && $priceHint === '') {
                        $priceHint = trim($pCur . ' ' . $pVal);
                    }
                }
                if ($ldImg === '' && isset($node['image'])) {
                    $imgNode = $node['image'];
                    if (is_string($imgNode)) {
                        $ldImg = $imgNode;
                    } elseif (is_array($imgNode)) {
                        if (isset($imgNode['url']) && is_string($imgNode['url'])) {
                            $ldImg = $imgNode['url'];
                        } elseif (isset($imgNode[0])) {
                            $ldImg = is_string($imgNode[0]) ? $imgNode[0] : (is_array($imgNode[0]) && is_string($imgNode[0]['url'] ?? null) ? $imgNode[0]['url'] : '');
                        }
                    }
                }
                if ($ldName !== '') {
                    $part = trim($ldType . ': ' . $ldName . ($brand !== '' ? ' (' . $brand . ')' : '') . ($ldDesc !== '' ? ' - ' . mb_substr($ldDesc, 0, 150) : ''));
                    $ldNotes[] = $part;
                }
            }
        }
    }

    $bodyOnly = preg_replace('/<(script|style|noscript|svg|nav|footer|header)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
    $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($bodyOnly), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

    $ctx['title'] = mb_substr($title, 0, 180);
    $ctx['description'] = mb_substr($desc, 0, 340);
    $ctx['headings'] = implode(' | ', $heads);
    $ctx['structured'] = mb_substr(implode(' ; ', $ldNotes), 0, 420);
    $ctx['price_hint'] = $priceHint;
    $rawImg = extract_meta_tag($html, 'property', 'og:image:secure_url');
    if ($rawImg === '') {
        $rawImg = extract_meta_tag($html, 'property', 'og:image');
    }
    if ($rawImg === '') {
        $rawImg = extract_meta_tag($html, 'name', 'twitter:image');
    }
    if ($rawImg === '') {
        $rawImg = extract_meta_tag($html, 'name', 'twitter:image:src');
    }
    if ($rawImg === '' && $ldImg !== '') {
        $rawImg = $ldImg;
    }
    if ($rawImg === '' && preg_match('/<link[^>]+rel=["\']image_src["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $im)) {
        $rawImg = trim($im[1]);
    }
    $resolvedImg = $rawImg !== '' ? affiliate_resolve_url($rawImg, $finalUrl) : '';
    if ($resolvedImg !== '' && !preg_match('/(favicon|apple-touch-icon|sprite|blank\.gif|1x1)/i', $resolvedImg)) {
        $ctx['image_url'] = $resolvedImg;
    }
    $ctx['snippet'] = mb_substr($plain, 0, 1000);
    $ctx['fetched'] = ($ctx['title'] !== '' || $ctx['description'] !== '' || $ctx['structured'] !== '' || mb_strlen($ctx['snippet']) > 120);
    return $ctx;
}

function fallback_affiliate_copy(string $url, string $category, string $partnerName, string $hint, ?array $pageCtx = null): array {
    $catLabel = affiliate_category_label($category);
    $productName = '';
    if (is_array($pageCtx)) {
        $productName = trim((string)($pageCtx['title'] ?: $pageCtx['url_product'] ?: ''));
    }
    $city = trim($hint);
    if ($city === '' && is_array($pageCtx) && !empty($pageCtx['url_city'])) {
        $city = (string)$pageCtx['url_city'];
    }
    if ($city === '') {
        $clues = extract_url_product_clues($url);
        $city = $clues['city'];
        if ($productName === '') {
            $productName = $clues['product'];
        }
    }

    if ($productName !== '') {
        $shortProd = mb_substr($productName, 0, 62);
        $title = match ($category) {
            'oleh-oleh' => $shortProd . ' — Oleh-Oleh Khas ' . ($city !== '' ? $city : 'Nusantara'),
            'kuliner' => $shortProd . ' · Kuliner Pilihan ' . ($city !== '' ? $city : 'Indonesia'),
            'kerajinan' => $shortProd . ' — Wastra & Kerajinan Khas ' . ($city !== '' ? $city : 'Nusantara'),
            'keperluan-hunian' => $shortProd . ' — Perlengkapan Kos & Apartemen',
            'belanja' => $shortProd . ' di ' . $partnerName,
            default => $shortProd . ' · ' . $partnerName,
        };
        $subtitle = match ($category) {
            'oleh-oleh' => 'Pesan ' . $shortProd . ' langsung melalui ' . $partnerName . ' — praktis untuk buah tangan perjalanan, kemasan aman, dan pengiriman terpercaya.',
            'kuliner' => 'Nikmati cita rasa ' . $shortProd . ' lebih hemat lewat ' . $partnerName . ', cocok melengkapi rencana liburan atau kunjungan Anda.',
            'kerajinan' => 'Miliki ' . $shortProd . ' karya perajin Nusantara lewat ' . $partnerName . ' — motif autentik, kualitas terjaga, dan praktis untuk koleksi atau buah tangan.',
            'keperluan-hunian' => 'Lengkapi kamar kos atau apartemen Anda dengan ' . $shortProd . ' resmi dari ' . $partnerName . ' — praktis, hemat ruang, dan pengiriman cepat.',
            'belanja' => 'Dapatkan ' . $shortProd . ' asli dan praktis di ' . $partnerName . ' untuk melengkapi kebutuhan perjalanan Anda.',
            default => 'Cek detail dan penawaran resmi ' . $shortProd . ' melalui ' . $partnerName . ' untuk melengkapi perjalanan Anda dengan lebih praktis.',
        };
    } else {
        $locSuffix = $city !== '' ? ' ' . $city : ' Nusantara';
        $title = match ($category) {
            'pesawat' => 'Pesan ' . $catLabel . ($city !== '' ? ' ke ' . $city : ' ke Seluruh Indonesia'),
            'kereta' => 'Jadwal & ' . $catLabel . ($city !== '' ? ' ke ' . $city : ' Tanpa Antre'),
            'hotel' => 'Rekomendasi ' . $catLabel . ($city !== '' ? ' di ' . $city : ' Pilihan Nusantara'),
            'atraksi' => 'Tiket ' . $catLabel . ($city !== '' ? ' Populer di ' . $city : ' Seru Nusantara'),
            'sewa-mobil' => 'Layanan ' . $catLabel . ($city !== '' ? ' di ' . $city : ' Siap Antar'),
            'oleh-oleh' => 'Pilihan Makanan & Oleh-Oleh Khas' . $locSuffix . ' di ' . $partnerName,
            'kuliner' => 'Kuliner & Voucher Makan Pilihan' . $locSuffix,
            'kerajinan' => 'Koleksi Batik, Kebaya & Kerajinan Khas' . $locSuffix . ' di ' . $partnerName,
            'keperluan-hunian' => 'Perlengkapan Kos & Apartemen Praktis di ' . $partnerName,
            'belanja' => 'Belanja Perlengkapan Wisata & Kebutuhan Liburan di ' . $partnerName,
            default => 'Promo Pilihan ' . $partnerName . $locSuffix,
        };
        $subtitle = match ($category) {
            'oleh-oleh', 'kuliner' => 'Bawa pulang cita rasa khas daerah tanpa ribet — pesan makanan dan oleh-oleh favorit secara praktis melalui ' . $partnerName . '.',
            'kerajinan' => 'Temukan batik, kebaya, songket, ulos, dan kerajinan asli daerah melalui ' . $partnerName . ' untuk koleksi pribadi maupun buah tangan berkesan.',
            'keperluan-hunian' => 'Siapkan kebutuhan pindah kos atau apartemen mulai dari sprei, rice cooker mini, meja lipat, hingga vacuum portabel resmi di ' . $partnerName . '.',
            'belanja' => 'Lengkapi kebutuhan perjalanan dan liburan Anda dengan produk pilihan resmi di ' . $partnerName . '.',
            default => 'Lengkapi rencana menginap Anda bersama ' . $partnerName . ' — perbandingan cepat, pilihan lengkap, dan transaksi aman.',
        };
    }

    $cta = match ($category) {
        'oleh-oleh' => 'Beli Oleh-Oleh',
        'kuliner' => 'Cek Voucher Kuliner',
        'kerajinan' => 'Lihat Koleksi di ' . $partnerName,
        'keperluan-hunian' => 'Beli di ' . $partnerName,
        'belanja' => 'Belanja di ' . $partnerName,
        default => 'Cek ' . $catLabel,
    };

    return [
        'ok' => true,
        'mode' => 'fallback',
        'detected_product' => $productName,
        'notice' => 'Draft otomatis disiapkan' . ($productName !== '' ? ' dari produk: ' . mb_substr($productName, 0, 50) : '') . '.',
        'title' => mb_substr($title, 0, 150),
        'subtitle' => mb_substr($subtitle, 0, 240),
        'badge_text' => mb_substr($partnerName . ' · ' . $catLabel, 0, 55),
        'cta_label' => mb_substr($cta, 0, 50),
        'target_city' => mb_substr($city, 0, 75),
    ];
}

function parse_gemini_json_object(string $rawText): ?array {
    $clean = trim(preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($rawText)) ?? $rawText);
    $parsed = json_decode($clean, true);
    if (is_array($parsed) && !empty($parsed['title']) && !empty($parsed['subtitle'])) {
        return $parsed;
    }
    if (preg_match('/\{[\s\S]*\}/', $clean, $m)) {
        $parsed2 = json_decode($m[0], true);
        if (is_array($parsed2) && !empty($parsed2['title']) && !empty($parsed2['subtitle'])) {
            return $parsed2;
        }
    }
    return null;
}

function call_gemini_affiliate_api(string $endpoint, array $payloadArr): array {
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payloadArr, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 18,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $rawResp = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($rawResp) || $httpCode < 200 || $httpCode >= 300) {
        return ['ok' => false, 'http_code' => $httpCode, 'parsed' => null];
    }
    $decoded = json_decode($rawResp, true);
    $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
    $textOut = '';
    if (is_array($parts)) {
        foreach ($parts as $p) {
            if (is_array($p) && !empty($p['text']) && empty($p['thought'])) {
                $textOut .= (string)$p['text'];
            }
        }
    }
    return ['ok' => true, 'http_code' => $httpCode, 'parsed' => parse_gemini_json_object($textOut)];
}

function gemini_generate_affiliate_copy(string $url, string $category, string $partnerName, string $hint = ''): array {
    $validUrl = validate_affiliate_url($url);
    if ($validUrl === null) {
        return ['ok' => false, 'error' => 'Pastikan tautan partner valid dan diawali https://'];
    }

    $pageCtx = fetch_affiliate_page_context($validUrl);
    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    $model = trim((string)($cfg['gemini_model'] ?? 'gemini-2.5-flash'));
    if ($model === '' || !preg_match('/^[a-zA-Z0-9._\-]+$/', $model)) {
        $model = 'gemini-2.5-flash';
    }

    $cachedImg = !empty($pageCtx['image_url']) ? affiliate_download_image((string)$pageCtx['image_url']) : '';
    if ($apiKey === '' || !function_exists('curl_init')) {
        $fb = fallback_affiliate_copy($validUrl, $category, $partnerName, $hint, $pageCtx);
        $fb['image_url'] = $cachedImg;
        $fb['source_image_url'] = (string)($pageCtx['image_url'] ?? '');
        $fb['notice'] = 'Menggunakan draft pintar dari produk tautan' . ($cachedImg !== '' ? ' beserta foto produk asli.' : '.');
        return $fb;
    }

    $catLabel = affiliate_category_label($category);
    $isFood = in_array($category, ['oleh-oleh', 'kuliner'], true);
    $isCraft = ($category === 'kerajinan');
    $isLiving = ($category === 'keperluan-hunian');
    $domainGuide = $isFood
        ? "FOKUS KULINER & OLEH-OLEH: Tonjolkan nama makanan/minuman aslinya, cita rasa atau keunikan khas daerahnya, kepraktisan dibawa pulang/dikirim sebagai oleh-oleh dari {$partnerName}."
        : ($isCraft
            ? "FOKUS WASTRA & KERAJINAN DAERAH: Tonjolkan nama produk aslinya (batik, kebaya, songket, ulos, tenun, tas anyaman), motif atau bahan khas daerahnya, serta nilai elegannya sebagai koleksi atau buah tangan dari {$partnerName}."
            : ($isLiving
                ? "FOKUS PERLENGKAPAN KOS & APARTEMEN: Tonjolkan nama produk & merek aslinya, keunggulan praktisnya (hemat daya/low watt, hemat ruang, mudah dipasang/dibawa pindah) bagi mahasiswa, pekerja, dan penghuni apartemen yang belanja lewat {$partnerName}."
                : "FOKUS PERJALANAN & PRODUK: Tonjolkan nama produk/rute/atraksi aslinya serta manfaat praktis bagi traveler Indonesia yang memesan lewat {$partnerName}."));

    $contextBlock = "- URL Awal: {$validUrl}\n"
        . "- URL Tujuan Akhir: {$pageCtx['final_url']}\n"
        . ($pageCtx['url_product'] !== '' ? "- Nama Produk dari Slug URL: {$pageCtx['url_product']}\n" : '')
        . ($pageCtx['url_merchant'] !== '' ? "- Toko/Brand dari URL: {$pageCtx['url_merchant']}\n" : '')
        . ($pageCtx['title'] !== '' ? "- Judul Halaman Asli: {$pageCtx['title']}\n" : '')
        . ($pageCtx['description'] !== '' ? "- Deskripsi Meta Halaman: {$pageCtx['description']}\n" : '')
        . ($pageCtx['headings'] !== '' ? "- Tajuk Utama Halaman: {$pageCtx['headings']}\n" : '')
        . ($pageCtx['structured'] !== '' ? "- Data Produk Terstruktur: {$pageCtx['structured']}\n" : '')
        . ($pageCtx['price_hint'] !== '' ? "- Referensi Harga di Halaman: {$pageCtx['price_hint']}\n" : '')
        . ($pageCtx['snippet'] !== '' ? "- Cuplikan Isi Halaman: {$pageCtx['snippet']}\n" : '');

    $prompt = "Kamu adalah senior editorial copywriter untuk VIST (Kunjungi Indonesiaku / vist.my.id), direktori penginapan, wisata, dan oleh-oleh khas Nusantara.\n"
        . "TUGAS UTAMA: Pelajari secara mendalam produk/layanan dari tautan partner berikut. WAJIB sebutkan nama produk, merek, rasa, destinasi, atau keunikan nyatanya agar terasa spesifik, menggugah selera/minat, hangat, dan tidak generik. DILARANG mengarang harga atau diskon yang tidak ada di data.\n"
        . $domainGuide . "\n\n"
        . "Data Partner:\n"
        . "- Nama Partner: {$partnerName}\n"
        . "- Kategori: {$catLabel}\n"
        . "- Catatan/Kota dari Pemilik: " . ($hint !== '' ? $hint : ($pageCtx['url_city'] !== '' ? $pageCtx['url_city'] : 'Deteksi otomatis dari produk/halaman')) . "\n"
        . $contextBlock . "\n"
        . "Balas HANYA satu objek JSON valid tanpa markdown dengan tepat 5 kunci string:\n"
        . "{\"title\": \"maksimal 75 karakter, wajib sebut nama produk/keunggulan nyata dari link, memikat untuk diklik\", \"subtitle\": \"maksimal 185 karakter, jelaskan keunggulan produk/rasa/manfaat nyata bagi pengunjung secara natural\", \"badge_text\": \"maksimal 32 karakter, contoh: Blibli · Oleh-Oleh Jogja\", \"cta_label\": \"maksimal 24 karakter, ajakan klik spesifik\", \"target_city\": \"nama kota Indonesia yang relevan dengan produk atau string kosong\"}";

    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
    $usedSearch = false;
    $parsed = null;

    if (empty($pageCtx['fetched'])) {
        $searchPrompt = $prompt . "\n\nCatatan: Halaman asal membatasi pembacaan langsung, jadi gunakan pencarian web untuk mengenali produk asli dari URL tujuan akhir di atas sebelum menulis JSON.";
        $searchPayload = [
            'contents' => [['parts' => [['text' => $searchPrompt]]]],
            'tools' => [['google_search' => new stdClass()]],
            'generationConfig' => [
                'temperature' => 0.55,
                'maxOutputTokens' => 1536,
                'thinkingConfig' => ['thinkingBudget' => 0],
            ],
        ];
        $resSearch = call_gemini_affiliate_api($endpoint, $searchPayload);
        if (!empty($resSearch['parsed'])) {
            $parsed = $resSearch['parsed'];
            $usedSearch = true;
        }
    }

    if ($parsed === null) {
        $stdPayload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.65,
                'maxOutputTokens' => 1536,
                'responseMimeType' => 'application/json',
                'thinkingConfig' => ['thinkingBudget' => 0],
            ],
        ];
        $resStd = call_gemini_affiliate_api($endpoint, $stdPayload);
        if (!empty($resStd['parsed'])) {
            $parsed = $resStd['parsed'];
        } elseif (!$resStd['ok']) {
            unset($stdPayload['generationConfig']['thinkingConfig']);
            $resRetry = call_gemini_affiliate_api($endpoint, $stdPayload);
            if (!empty($resRetry['parsed'])) {
                $parsed = $resRetry['parsed'];
            }
        }
    }

    if (!is_array($parsed)) {
        $fb = fallback_affiliate_copy($validUrl, $category, $partnerName, $hint, $pageCtx);
        $fb['image_url'] = $cachedImg;
        $fb['source_image_url'] = (string)($pageCtx['image_url'] ?? '');
        $fb['notice'] = 'Draft pintar disiapkan dari detail tautan produk' . ($cachedImg !== '' ? ' beserta foto produk asli.' : '.');
        return $fb;
    }

    $detectedLabel = trim((string)($pageCtx['title'] ?: $pageCtx['url_product'] ?: ''));
    if (!empty($pageCtx['fetched'])) {
        $notice = 'Gemini AI membaca isi halaman produk' . ($detectedLabel !== '' ? ': "' . mb_substr($detectedLabel, 0, 52) . '"' : '') . '.';
        $mode = 'gemini_link_aware';
    } elseif ($usedSearch) {
        $notice = 'Gemini AI menelusuri produk tautan via Google Search dan menyusun copywriting spesifik.';
        $mode = 'gemini_search_grounded';
    } else {
        $notice = 'Gemini AI menyusun copywriting dari detail produk tautan' . ($detectedLabel !== '' ? ': "' . mb_substr($detectedLabel, 0, 52) . '"' : '') . '.';
        $mode = 'gemini_slug_aware';
    }

    return [
        'ok' => true,
        'mode' => $mode,
        'detected_product' => $detectedLabel,
        'notice' => $notice,
        'title' => mb_substr(strip_tags(trim((string)$parsed['title'])), 0, 150),
        'subtitle' => mb_substr(strip_tags(trim((string)$parsed['subtitle'])), 0, 240),
        'badge_text' => mb_substr(strip_tags(trim((string)($parsed['badge_text'] ?? ($partnerName . ' · ' . $catLabel)))), 0, 55),
        'cta_label' => mb_substr(strip_tags(trim((string)($parsed['cta_label'] ?? 'Cek Promo'))), 0, 50),
        'target_city' => mb_substr(strip_tags(trim((string)($parsed['target_city'] ?? ($hint !== '' ? $hint : $pageCtx['url_city'])))), 0, 75),
        'image_url' => $cachedImg,
        'source_image_url' => (string)($pageCtx['image_url'] ?? ''),
    ];
}
