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
                target_city VARCHAR(80) NOT NULL DEFAULT '',
                clicks_count INT UNSIGNED NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_aff_active (is_active, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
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
        default => 'Perjalanan Nusantara',
    };
}

function active_affiliate_offers(PDO $pdo, int $limit = 6): array {
    ensure_affiliates_table($pdo);
    try {
        $stmt = $pdo->prepare('SELECT * FROM affiliate_offers WHERE is_active = 1 ORDER BY id DESC LIMIT ?');
        $stmt->bindValue(1, max(1, min(12, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function fallback_affiliate_copy(string $url, string $category, string $partnerName, string $hint): array {
    $catLabel = affiliate_category_label($category);
    $city = trim($hint);
    if ($city === '') {
        $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?? '') . ' ' . (string)(parse_url($url, PHP_URL_QUERY) ?? ''));
        foreach (['Bali', 'Yogyakarta', 'Bandung', 'Jakarta', 'Lombok', 'Labuan Bajo', 'Surabaya', 'Malang', 'Raja Ampat', 'Medan', 'Makassar'] as $c) {
            if (str_contains($path, strtolower(str_replace(' ', '-', $c))) || str_contains($path, strtolower($c))) {
                $city = $c;
                break;
            }
        }
    }
    $locSuffix = $city !== '' ? ' ke ' . $city : ' di Seluruh Indonesia';
    $title = match ($category) {
        'pesawat' => 'Pesan ' . $catLabel . $locSuffix . ' Lebih Praktis',
        'kereta' => 'Jadwal & ' . $catLabel . $locSuffix . ' Tanpa Antre',
        'hotel' => 'Rekomendasi ' . $catLabel . ($city !== '' ? ' di ' . $city : ' Pilihan Nusantara'),
        'atraksi' => 'Tiket ' . $catLabel . ($city !== '' ? ' Populer di ' . $city : ' Seru Nusantara'),
        'sewa-mobil' => 'Layanan ' . $catLabel . ($city !== '' ? ' di ' . $city : ' Siap Antar'),
        default => 'Promo Perjalanan ' . $partnerName . $locSuffix,
    };
    $subtitle = 'Lengkapi rencana menginap Anda bersama ' . $partnerName . ' — perbandingan jadwal cepat, pilihan rute lengkap, dan transaksi aman untuk perjalanan yang lebih tenang.';
    return [
        'ok' => true,
        'mode' => 'fallback',
        'notice' => 'Draft teks otomatis siap digunakan dan bisa langsung Anda sesuaikan.',
        'title' => mb_substr($title, 0, 150),
        'subtitle' => mb_substr($subtitle, 0, 240),
        'badge_text' => $partnerName . ' · ' . $catLabel,
        'cta_label' => 'Cek ' . $catLabel,
        'target_city' => mb_substr($city, 0, 75),
    ];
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

function fetch_affiliate_page_context(string $url): array {
    $ctx = [
        'fetched' => false,
        'final_url' => $url,
        'title' => '',
        'description' => '',
        'headings' => '',
        'structured' => '',
        'snippet' => '',
    ];
    if (!function_exists('curl_init') || !is_public_external_url($url)) {
        return $ctx;
    }
    $ch = curl_init($url);
    $maxBytes = 262144;
    $buf = '';
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_TIMEOUT => 7,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36',
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.8', 'Accept-Language: id-ID,id;q=0.9,en;q=0.8'],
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

    if ($finalUrl !== '' && is_public_external_url($finalUrl)) {
        $ctx['final_url'] = $finalUrl;
    }
    if ($buf === '' || $httpCode >= 500) {
        return $ctx;
    }

    $html = $buf;
    $title = '';
    if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
        $title = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    } elseif (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
        $title = html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags($m[1])) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    $desc = '';
    if (preg_match('/<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
        $desc = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    } elseif (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
        $desc = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    $heads = [];
    if (preg_match_all('/<h[12][^>]*>(.*?)<\/h[12]>/is', $html, $hm)) {
        foreach (array_slice($hm[1], 0, 4) as $hRaw) {
            $cleanH = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($hRaw), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            if (mb_strlen($cleanH) >= 4) {
                $heads[] = mb_substr($cleanH, 0, 120);
            }
        }
    }

    $ldNotes = [];
    if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $lm)) {
        foreach (array_slice($lm[1], 0, 3) as $ldRaw) {
            $ld = json_decode(trim($ldRaw), true);
            if (is_array($ld)) {
                $ldName = trim((string)($ld['name'] ?? ''));
                $ldDesc = trim((string)($ld['description'] ?? ''));
                $ldType = is_string($ld['@type'] ?? null) ? $ld['@type'] : '';
                if ($ldName !== '') {
                    $ldNotes[] = trim($ldType . ': ' . $ldName . ($ldDesc !== '' ? ' - ' . mb_substr($ldDesc, 0, 140) : ''));
                }
            }
        }
    }

    $bodyOnly = preg_replace('/<(script|style|noscript|svg|nav|footer|header)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
    $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($bodyOnly), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

    $ctx['title'] = mb_substr($title, 0, 180);
    $ctx['description'] = mb_substr($desc, 0, 320);
    $ctx['headings'] = implode(' | ', $heads);
    $ctx['structured'] = mb_substr(implode(' ; ', $ldNotes), 0, 360);
    $ctx['snippet'] = mb_substr($plain, 0, 900);
    $ctx['fetched'] = ($ctx['title'] !== '' || $ctx['description'] !== '' || mb_strlen($ctx['snippet']) > 80);
    return $ctx;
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

    if ($apiKey === '' || !function_exists('curl_init')) {
        return fallback_affiliate_copy($validUrl, $category, $partnerName, $hint);
    }

    $catLabel = affiliate_category_label($category);
    $contextBlock = "- URL Awal: {$validUrl}\n"
        . "- URL Tujuan Akhir: {$pageCtx['final_url']}\n"
        . ($pageCtx['title'] !== '' ? "- Judul Halaman Asli: {$pageCtx['title']}\n" : '')
        . ($pageCtx['description'] !== '' ? "- Deskripsi Meta Halaman: {$pageCtx['description']}\n" : '')
        . ($pageCtx['headings'] !== '' ? "- Tajuk Utama Halaman: {$pageCtx['headings']}\n" : '')
        . ($pageCtx['structured'] !== '' ? "- Data Produk/Layanan Terstruktur: {$pageCtx['structured']}\n" : '')
        . ($pageCtx['snippet'] !== '' ? "- Cuplikan Isi Halaman: {$pageCtx['snippet']}\n" : '');

    $prompt = "Kamu adalah senior editorial copywriter untuk VIST (Kunjungi Indonesiaku / vist.my.id), direktori penginapan, vila, homestay, dan wisata Nusantara.\n"
        . "TUGAS UTAMA: Pelajari isi halaman tautan partner di bawah ini secara cermat (nama produk, destinasi, atraksi, paket, rute, atau keunggulan nyata yang tertulis pada halaman tersebut), lalu susun copywriting berbahasa Indonesia yang SANGAT MENARIK, spesifik, hangat, persuasif, elegan, dan jujur (DILARANG mengarang harga/diskon fiktif yang tidak tertulis di halaman).\n\n"
        . "Data Partner:\n"
        . "- Nama Partner: {$partnerName}\n"
        . "- Kategori: {$catLabel}\n"
        . "- Catatan/Kota dari Pemilik: " . ($hint !== '' ? $hint : 'Deteksi otomatis dari isi halaman') . "\n"
        . $contextBlock . "\n"
        . "Balas HANYA JSON valid dengan tepat 5 kunci string:\n"
        . "{\"title\": \"maksimal 75 karakter, spesifik menyebut keunggulan/nama nyata dari link, memikat untuk diklik\", \"subtitle\": \"maksimal 185 karakter, jelaskan manfaat nyata dari isi halaman tersebut bagi traveler secara natural & menggugah\", \"badge_text\": \"maksimal 32 karakter, contoh: Blibli Tiket · Wisata Jogja\", \"cta_label\": \"maksimal 24 karakter, kata ajakan spesifik & kuat\", \"target_city\": \"nama kota Indonesia yang terdeteksi dari halaman atau string kosong\"}";

    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
    $payload = json_encode([
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => [
            'temperature' => 0.65,
            'maxOutputTokens' => 500,
            'responseMimeType' => 'application/json',
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 14,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $rawResp = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($rawResp) || $httpCode < 200 || $httpCode >= 300) {
        $fb = fallback_affiliate_copy($validUrl, $category, $partnerName, $hint);
        $fb['notice'] = 'Gemini AI sedang sibuk, draft teks otomatis telah disiapkan untuk Anda.';
        return $fb;
    }

    $decoded = json_decode($rawResp, true);
    $textOut = (string)($decoded['candidates'][0]['content']['parts'][0]['text'] ?? '');
    $textOut = trim(preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $textOut) ?? $textOut);
    $parsed = json_decode($textOut, true);
    if (!is_array($parsed) || empty($parsed['title']) || empty($parsed['subtitle'])) {
        $fb = fallback_affiliate_copy($validUrl, $category, $partnerName, $hint);
        $fb['notice'] = 'Draft teks otomatis telah disiapkan dan siap Anda tinjau.';
        return $fb;
    }

    $notice = !empty($pageCtx['fetched'])
        ? 'Gemini AI berhasil membaca isi halaman tujuan dan menyusun copywriting spesifik.'
        : 'Teks promosi berhasil disusun Gemini AI dari struktur URL tujuan.';

    return [
        'ok' => true,
        'mode' => !empty($pageCtx['fetched']) ? 'gemini_link_aware' : 'gemini',
        'notice' => $notice,
        'title' => mb_substr(strip_tags(trim((string)$parsed['title'])), 0, 150),
        'subtitle' => mb_substr(strip_tags(trim((string)$parsed['subtitle'])), 0, 240),
        'badge_text' => mb_substr(strip_tags(trim((string)($parsed['badge_text'] ?? ($partnerName . ' · ' . $catLabel)))), 0, 55),
        'cta_label' => mb_substr(strip_tags(trim((string)($parsed['cta_label'] ?? 'Cek Promo'))), 0, 50),
        'target_city' => mb_substr(strip_tags(trim((string)($parsed['target_city'] ?? $hint))), 0, 75),
    ];
}
