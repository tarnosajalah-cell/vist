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

function gemini_generate_affiliate_copy(string $url, string $category, string $partnerName, string $hint = ''): array {
    $validUrl = validate_affiliate_url($url);
    if ($validUrl === null) {
        return ['ok' => false, 'error' => 'Pastikan tautan partner valid dan diawali https://'];
    }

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
    $prompt = "Kamu adalah copywriter editorial premium untuk VIST (Kunjungi Indonesiaku / vist.my.id), direktori penginapan, homestay, vila, dan wisata Indonesia bertema bersih dan tropis.\n" .
        "Buatkan copywriting promosi afiliasi berbahasa Indonesia yang natural, elegan, tidak clickbait, dan selaras dengan tema VIST berdasarkan data berikut:\n" .
        "- Partner: {$partnerName}\n" .
        "- Kategori: {$catLabel}\n" .
        "- URL Afiliasi: {$validUrl}\n" .
        "- Catatan / Kota tujuan: " . ($hint !== '' ? $hint : 'Umum Nusantara') . "\n\n" .
        "Balas HANYA dalam JSON valid dengan tepat 5 kunci string:\n" .
        "{\"title\": \"maksimal 75 karakter, menarik & elegan\", \"subtitle\": \"maksimal 180 karakter, informatif dan membantu traveler\", \"badge_text\": \"maksimal 32 karakter, contoh: Blibli Tiket · Pesawat\", \"cta_label\": \"maksimal 24 karakter, contoh: Cek Tiket Pesawat\", \"target_city\": \"nama kota jika relevan atau string kosong\"}";

    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
    $payload = json_encode([
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => [
            'temperature' => 0.55,
            'maxOutputTokens' => 400,
            'responseMimeType' => 'application/json',
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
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

    return [
        'ok' => true,
        'mode' => 'gemini',
        'notice' => 'Teks promosi berhasil disusun otomatis oleh Gemini AI.',
        'title' => mb_substr(strip_tags(trim((string)$parsed['title'])), 0, 150),
        'subtitle' => mb_substr(strip_tags(trim((string)$parsed['subtitle'])), 0, 240),
        'badge_text' => mb_substr(strip_tags(trim((string)($parsed['badge_text'] ?? ($partnerName . ' · ' . $catLabel)))), 0, 55),
        'cta_label' => mb_substr(strip_tags(trim((string)($parsed['cta_label'] ?? 'Cek Promo'))), 0, 50),
        'target_city' => mb_substr(strip_tags(trim((string)($parsed['target_city'] ?? $hint))), 0, 75),
    ];
}
