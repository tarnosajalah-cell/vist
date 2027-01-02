<?php
declare(strict_types=1);

require_once __DIR__ . '/analytics.php';

function vist_owner_cf_dashboard_data(PDO $pdo, array $user, array $myProps, array $myInquiries, bool $totpEnabled, string $range = '7d'): array
{
    $allowedRanges = ['24h', '7d', '30d', 'all'];
    if (!in_array($range, $allowedRanges, true)) {
        $range = '7d';
    }

    $days = match ($range) {
        '24h' => 1,
        '7d' => 7,
        '30d' => 30,
        default => 90,
    };

    $propPaths = [];
    $propBySlug = [];
    $totalViews = 0;
    $totalWa = 0;
    $totalMap = 0;
    $verifiedCount = 0;
    $publishedCount = 0;
    $photoCounts = [];

    $propIds = [];
    foreach ($myProps as $p) {
        $pid = (int)($p['id'] ?? 0);
        if ($pid > 0) {
            $propIds[] = $pid;
        }
        $slug = trim((string)($p['slug'] ?? ''));
        if ($slug !== '') {
            $path = '/properti/' . $slug;
            $propPaths[] = $path;
            $propBySlug[$slug] = $p;
        }
        $totalViews += (int)($p['views_count'] ?? 0);
        $totalWa += (int)($p['wa_clicks'] ?? 0);
        $totalMap += (int)($p['map_clicks'] ?? 0);
        if (!empty($p['is_verified'])) {
            $verifiedCount++;
        }
        if ((string)($p['status'] ?? '') === 'published') {
            $publishedCount++;
        }
    }

    if (!empty($propIds)) {
        try {
            $ph = implode(',', array_fill(0, count($propIds), '?'));
            $pStmt = $pdo->prepare("SELECT property_id, COUNT(*) AS cnt FROM property_photos WHERE property_id IN ({$ph}) GROUP BY property_id");
            $pStmt->execute($propIds);
            foreach ($pStmt->fetchAll() as $pr) {
                $photoCounts[(int)$pr['property_id']] = (int)$pr['cnt'];
            }
        } catch (Throwable $e) {
        }
    }

    $inqByProp = [];
    $repliedInq = 0;
    foreach ($myInquiries as $iq) {
        $pid = (int)($iq['property_id'] ?? 0);
        $inqByProp[$pid] = ($inqByProp[$pid] ?? 0) + 1;
        if (!empty($iq['owner_replied']) || ((int)($iq['reply_count'] ?? 0) > 0) || ((string)($iq['status'] ?? '') === 'replied')) {
            $repliedInq++;
        }
    }
    $totalInq = count($myInquiries);
    $replyRatePct = $totalInq > 0 ? round(($repliedInq / $totalInq) * 100, 1) : 100.0;

    // Real site_visits telemetry for owner's properties
    $humanViews = 0;
    $botCrawls = 0;
    $uniqueVisitors = 0;
    $sessions = 0;
    $sources = ['organic' => 0, 'social' => 0, 'direct' => 0, 'referral' => 0];
    $devices = ['mobile' => 0, 'desktop' => 0, 'tablet' => 0];
    $topReferrers = [];
    $topBots = [];
    $seriesMap = [];

    if ($range === '24h') {
        for ($h = 23; $h >= 0; $h--) {
            $ts = time() - ($h * 3600);
            $k = date('Y-m-d H', $ts);
            $seriesMap[$k] = ['label' => date('H:00', $ts), 'views' => 0, 'uniques' => 0, 'bots' => 0];
        }
    } else {
        $plotDays = ($range === 'all') ? 30 : $days;
        for ($d = $plotDays - 1; $d >= 0; $d--) {
            $ts = strtotime("-{$d} days");
            $k = date('Y-m-d', $ts);
            $seriesMap[$k] = ['label' => date('d M', $ts), 'views' => 0, 'uniques' => 0, 'bots' => 0];
        }
    }

    if (!empty($propPaths)) {
        try {
            ensure_analytics_table($pdo);
            $inPh = implode(',', array_fill(0, count($propPaths), '?'));
            $timeCond = match ($range) {
                '24h' => 'created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)',
                '7d' => 'created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)',
                '30d' => 'created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
                default => '1=1',
            };

            $sumSql = "SELECT
                SUM(CASE WHEN is_bot = 0 THEN 1 ELSE 0 END) AS h_views,
                SUM(CASE WHEN is_bot = 1 THEN 1 ELSE 0 END) AS b_crawls,
                COUNT(DISTINCT CASE WHEN is_bot = 0 THEN visitor_hash ELSE NULL END) AS u_vis,
                COUNT(DISTINCT CASE WHEN is_bot = 0 AND session_id <> '' THEN session_id ELSE NULL END) AS sess
                FROM site_visits
                WHERE page_path IN ({$inPh}) AND {$timeCond}";
            $sStmt = $pdo->prepare($sumSql);
            $sStmt->execute($propPaths);
            $sRow = $sStmt->fetch() ?: [];
            $humanViews = (int)($sRow['h_views'] ?? 0);
            $botCrawls = (int)($sRow['b_crawls'] ?? 0);
            $uniqueVisitors = (int)($sRow['u_vis'] ?? 0);
            $sessions = (int)($sRow['sess'] ?? 0);

            $bucketExpr = ($range === '24h') ? "DATE_FORMAT(created_at, '%Y-%m-%d %H')" : "DATE(created_at)";
            $serTimeCond = ($range === 'all') ? 'created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)' : $timeCond;
            $serSql = "SELECT {$bucketExpr} AS bkt,
                SUM(CASE WHEN is_bot = 0 THEN 1 ELSE 0 END) AS h_views,
                COUNT(DISTINCT CASE WHEN is_bot = 0 THEN visitor_hash ELSE NULL END) AS u_vis,
                SUM(CASE WHEN is_bot = 1 THEN 1 ELSE 0 END) AS b_crawls
                FROM site_visits
                WHERE page_path IN ({$inPh}) AND {$serTimeCond}
                GROUP BY bkt ORDER BY bkt ASC";
            $serStmt = $pdo->prepare($serSql);
            $serStmt->execute($propPaths);
            foreach ($serStmt->fetchAll() as $sr) {
                $bk = (string)($sr['bkt'] ?? '');
                if (isset($seriesMap[$bk])) {
                    $seriesMap[$bk]['views'] = (int)$sr['h_views'];
                    $seriesMap[$bk]['uniques'] = (int)$sr['u_vis'];
                    $seriesMap[$bk]['bots'] = (int)$sr['b_crawls'];
                }
            }

            $srcSql = "SELECT traffic_source, COUNT(*) AS cnt FROM site_visits WHERE is_bot = 0 AND page_path IN ({$inPh}) AND {$timeCond} GROUP BY traffic_source";
            $srcStmt = $pdo->prepare($srcSql);
            $srcStmt->execute($propPaths);
            foreach ($srcStmt->fetchAll() as $r) {
                $k = (string)($r['traffic_source'] ?? 'direct');
                if (isset($sources[$k])) {
                    $sources[$k] = (int)$r['cnt'];
                }
            }

            $devSql = "SELECT device_type, COUNT(*) AS cnt FROM site_visits WHERE is_bot = 0 AND page_path IN ({$inPh}) AND {$timeCond} GROUP BY device_type";
            $devStmt = $pdo->prepare($devSql);
            $devStmt->execute($propPaths);
            foreach ($devStmt->fetchAll() as $r) {
                $k = (string)($r['device_type'] ?? 'mobile');
                if (isset($devices[$k])) {
                    $devices[$k] = (int)$r['cnt'];
                }
            }

            $refSql = "SELECT CASE WHEN referrer_domain = '' THEN 'Direct / Langsung' ELSE referrer_domain END AS ref_dom, COUNT(*) AS cnt
                FROM site_visits WHERE is_bot = 0 AND page_path IN ({$inPh}) AND {$timeCond}
                GROUP BY ref_dom ORDER BY cnt DESC LIMIT 6";
            $refStmt = $pdo->prepare($refSql);
            $refStmt->execute($propPaths);
            $topReferrers = $refStmt->fetchAll();

            $botSql = "SELECT CASE WHEN bot_name = '' THEN 'Search Crawler' ELSE bot_name END AS bname, COUNT(*) AS cnt
                FROM site_visits WHERE is_bot = 1 AND page_path IN ({$inPh}) AND {$timeCond}
                GROUP BY bname ORDER BY cnt DESC LIMIT 6";
            $botStmt = $pdo->prepare($botSql);
            $botStmt->execute($propPaths);
            $topBots = $botStmt->fetchAll();
        } catch (Throwable $e) {
        }
    }

    // Per-property SEO & Listing Health Score + Actionable Checklist
    $propMatrix = [];
    $healthSum = 0;
    $recommendations = [];

    foreach ($myProps as $p) {
        $pid = (int)($p['id'] ?? 0);
        $pTitle = (string)($p['title'] ?? 'Properti');
        $pSlug = (string)($p['slug'] ?? '');
        $pViews = (int)($p['views_count'] ?? 0);
        $pWa = (int)($p['wa_clicks'] ?? 0);
        $pMap = (int)($p['map_clicks'] ?? 0);
        $pInq = (int)($inqByProp[$pid] ?? 0);
        $pPhotos = (int)($photoCounts[$pid] ?? 0);
        $pDescLen = mb_strlen(trim((string)($p['description'] ?? '')));
        $hasCoords = !empty($p['latitude']) && !empty($p['longitude']);
        $isVer = !empty($p['is_verified']);
        $hasPriceWa = ((int)($p['price_monthly'] ?? 0) > 0 || (int)($p['price_daily'] ?? 0) > 0 || trim((string)($p['price_display'] ?? '')) !== '') && trim((string)($p['whatsapp'] ?? '')) !== '';

        $score = 0;
        $score += ($pPhotos >= 4 ? 25 : ($pPhotos >= 2 ? 15 : ($pPhotos >= 1 ? 8 : 0)));
        $score += ($pDescLen >= 120 ? 20 : ($pDescLen >= 50 ? 12 : 4));
        $score += ($hasCoords ? 20 : 0);
        $score += ($isVer ? 20 : 0);
        $score += ($hasPriceWa ? 15 : 5);
        $score = min(100, $score);
        $healthSum += $score;

        $leads = $pWa + $pInq;
        $ctrPct = $pViews > 0 ? round(($leads / $pViews) * 100, 1) : 0.0;

        $propMatrix[] = [
            'id' => $pid,
            'title' => $pTitle,
            'slug' => $pSlug,
            'category' => (string)($p['category'] ?? ''),
            'status' => (string)($p['status'] ?? ''),
            'views' => $pViews,
            'wa' => $pWa,
            'map' => $pMap,
            'inquiries' => $pInq,
            'ctr_pct' => $ctrPct,
            'photos' => $pPhotos,
            'is_verified' => $isVer,
            'health_score' => $score,
            'rooms_available' => (int)($p['rooms_available'] ?? 0),
        ];

        if ($pPhotos < 3 && count($recommendations) < 6) {
            $recommendations[] = [
                'priority' => 'high',
                'title' => 'Tambah foto untuk ' . $pTitle,
                'desc' => 'Saat ini baru ada ' . $pPhotos . ' foto. Properti dengan minimal 4 foto memperoleh interaksi lebih tinggi.',
                'url' => '/dashboard?edit=' . $pid . '#formPropertiPemilik',
                'cta' => 'Tambah Foto',
            ];
        }
        if (!$hasCoords && count($recommendations) < 6) {
            $recommendations[] = [
                'priority' => 'med',
                'title' => 'Lengkapi titik peta untuk ' . $pTitle,
                'desc' => 'Koordinat lokasi membantu tamu menemukan rute langsung lewat Google Maps.',
                'url' => '/dashboard?edit=' . $pid . '#formPropertiPemilik',
                'cta' => 'Atur Peta',
            ];
        }
        if (!$isVer && count($recommendations) < 6) {
            $recommendations[] = [
                'priority' => 'med',
                'title' => 'Ajukan verifikasi untuk ' . $pTitle,
                'desc' => 'Lencana Terverifikasi meningkatkan kepercayaan calon tamu dan peringkat pencarian.',
                'url' => '#daftarPropertiPemilik',
                'cta' => 'Verifikasi',
            ];
        }
    }

    if (!$totpEnabled) {
        array_unshift($recommendations, [
            'priority' => 'high',
            'title' => 'Aktifkan Verifikasi 2 Langkah (2FA)',
            'desc' => 'Lindungi akun pemilik dan kotak masuk Anda dari akses tidak sah dengan kode autentikator.',
            'url' => '/2fa',
            'cta' => 'Aktifkan 2FA',
        ]);
    }

    usort($propMatrix, static fn(array $a, array $b): int => $b['views'] <=> $a['views']);
    $avgHealth = count($myProps) > 0 ? (int)round($healthSum / count($myProps)) : 0;

    $totalLeadsAll = $totalWa + $totalInq;
    $intentRatePct = $totalViews > 0 ? round(($totalLeadsAll / $totalViews) * 100, 1) : 0.0;

    $secScore = 55 + ($totpEnabled ? 35 : 0) + ($verifiedCount > 0 ? 10 : 0);
    $secScore = min(100, $secScore);

    return [
        'range' => $range,
        'human_views' => $humanViews,
        'bot_crawls' => $botCrawls,
        'total_hits' => $humanViews + $botCrawls,
        'unique_visitors' => $uniqueVisitors,
        'sessions' => $sessions,
        'all_time_views' => $totalViews,
        'all_time_wa' => $totalWa,
        'all_time_map' => $totalMap,
        'total_inquiries' => $totalInq,
        'reply_rate_pct' => $replyRatePct,
        'intent_rate_pct' => $intentRatePct,
        'avg_health_score' => $avgHealth,
        'security_score' => $secScore,
        'published_count' => $publishedCount,
        'verified_count' => $verifiedCount,
        'series' => array_values($seriesMap),
        'sources' => $sources,
        'devices' => $devices,
        'top_referrers' => $topReferrers,
        'top_bots' => $topBots,
        'prop_matrix' => $propMatrix,
        'recommendations' => array_slice($recommendations, 0, 5),
    ];
}

function vist_owner_cf_render_svg_chart(array $series, string $lang = 'id'): string
{
    $n = count($series);
    if ($n === 0) {
        return '<div class="small" style="padding:18px;text-align:center;color:var(--muted);">Belum ada data grafik.</div>';
    }
    $w = 760;
    $h = 220;
    $padL = 42;
    $padR = 16;
    $padT = 16;
    $padB = 34;
    $plotW = $w - $padL - $padR;
    $plotH = $h - $padT - $padB;

    $maxVal = 4;
    foreach ($series as $pt) {
        $maxVal = max($maxVal, (int)$pt['views'], (int)$pt['uniques'], (int)$pt['bots']);
    }
    $maxVal = (int)(ceil($maxVal / 4) * 4);

    $stepX = $n > 1 ? ($plotW / ($n - 1)) : 0;
    $ptsViews = [];
    $ptsUniq = [];
    $ptsBots = [];
    $circles = '';
    $xLabels = '';
    $labelStride = $n > 14 ? (int)ceil($n / 7) : ($n > 8 ? 2 : 1);

    foreach ($series as $i => $pt) {
        $x = round($padL + ($i * $stepX), 1);
        $yV = round($padT + $plotH - (((int)$pt['views'] / $maxVal) * $plotH), 1);
        $yU = round($padT + $plotH - (((int)$pt['uniques'] / $maxVal) * $plotH), 1);
        $yB = round($padT + $plotH - (((int)$pt['bots'] / $maxVal) * $plotH), 1);
        $ptsViews[] = $x . ',' . $yV;
        $ptsUniq[] = $x . ',' . $yU;
        $ptsBots[] = $x . ',' . $yB;

        $tip = htmlspecialchars(
            $pt['label'] . ' · ' . ($lang === 'en' ? 'Views' : 'Tayangan') . ': ' . (int)$pt['views']
            . ' · ' . ($lang === 'en' ? 'Unique' : 'Unik') . ': ' . (int)$pt['uniques']
            . ' · Bot: ' . (int)$pt['bots'],
            ENT_QUOTES,
            'UTF-8'
        );
        $circles .= '<circle cx="' . $x . '" cy="' . $yV . '" r="3.6" fill="#0D9488" stroke="#0B1F1E" stroke-width="1.4"><title>' . $tip . '</title></circle>';

        if ($i === 0 || $i === $n - 1 || ($i % $labelStride === 0)) {
            $xLabels .= '<text x="' . $x . '" y="' . ($h - 10) . '" text-anchor="middle" font-size="10.5" fill="currentColor" opacity="0.68">'
                . htmlspecialchars((string)$pt['label'], ENT_QUOTES, 'UTF-8') . '</text>';
        }
    }

    $areaPath = 'M ' . $padL . ',' . ($padT + $plotH) . ' L ' . implode(' L ', $ptsViews) . ' L ' . round($padL + (($n - 1) * $stepX), 1) . ',' . ($padT + $plotH) . ' Z';
    $grid = '';
    for ($g = 0; $g <= 4; $g++) {
        $gy = round($padT + ($plotH * ($g / 4)), 1);
        $gv = (int)round($maxVal * (1 - ($g / 4)));
        $grid .= '<line x1="' . $padL . '" y1="' . $gy . '" x2="' . ($w - $padR) . '" y2="' . $gy . '" stroke="currentColor" stroke-opacity="0.12" stroke-dasharray="3 3"/>';
        $grid .= '<text x="' . ($padL - 8) . '" y="' . ($gy + 3.5) . '" text-anchor="end" font-size="10" fill="currentColor" opacity="0.6">' . $gv . '</text>';
    }

    return '<svg viewBox="0 0 ' . $w . ' ' . $h . '" width="100%" height="220" role="img" aria-label="' . ($lang === 'en' ? 'Traffic time-series chart' : 'Grafik trafik harian pemilik') . '" style="display:block;overflow:visible;">'
        . '<defs><linearGradient id="vistCfAreaGrad" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0%" stop-color="#0D9488" stop-opacity="0.34"/>'
        . '<stop offset="100%" stop-color="#0D9488" stop-opacity="0.02"/>'
        . '</linearGradient></defs>'
        . $grid
        . '<path d="' . $areaPath . '" fill="url(#vistCfAreaGrad)"/>'
        . '<polyline fill="none" stroke="#818CF8" stroke-width="1.6" stroke-dasharray="4 3" points="' . implode(' ', $ptsBots) . '"/>'
        . '<polyline fill="none" stroke="#F59E0B" stroke-width="2" points="' . implode(' ', $ptsUniq) . '"/>'
        . '<polyline fill="none" stroke="#0D9488" stroke-width="2.5" points="' . implode(' ', $ptsViews) . '"/>'
        . $circles
        . $xLabels
        . '</svg>';
}
function vist_cf_format_bytes(float $bytes): string
{
    if ($bytes >= 1073741824.0) {
        return number_format($bytes / 1073741824.0, 2, '.', '') . ' GB';
    }
    if ($bytes >= 1048576.0) {
        return number_format($bytes / 1048576.0, 2, '.', '') . ' MB';
    }
    if ($bytes >= 1024.0) {
        return number_format($bytes / 1024.0, 1, '.', '') . ' KB';
    }
    return number_format(max(0.0, $bytes), 0, '.', '') . ' B';
}

function vist_cf_delta_pct(float $curr, float $prev): float
{
    if ($prev <= 0.0) {
        return $curr > 0.0 ? 100.0 : 0.0;
    }
    return round((($curr - $prev) / $prev) * 100.0, 1);
}

function vist_render_cf_sparkline_svg(array $series, string $uid): string
{
    $vals = array_values(array_map('floatval', $series));
    $n = count($vals);
    if ($n < 2) {
        $vals = [0.0, 0.0];
        $n = 2;
    }
    $maxV = max($vals);
    $w = 320.0;
    $h = 56.0;
    $padY = 5.0;
    $baseY = $h - 2.0;
    $stepX = $w / max(1, $n - 1);
    $pts = [];
    foreach ($vals as $i => $v) {
        $x = round($i * $stepX, 2);
        $ratio = $maxV > 0.0 ? ($v / $maxV) : 0.0;
        $y = round($baseY - ($ratio * ($baseY - $padY)), 2);
        $pts[] = $x . ',' . $y;
    }
    $line = implode(' ', $pts);
    $poly = '0,' . $baseY . ' ' . $line . ' ' . $w . ',' . $baseY;
    $gradId = 'cfSparkGrad_' . preg_replace('/[^a-zA-Z0-9_]/', '', $uid);
    return '<svg class="cf-spark-svg" viewBox="0 0 320 56" preserveAspectRatio="none" aria-hidden="true">'
        . '<defs><linearGradient id="' . $gradId . '" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0%" stop-color="#3B82F6" stop-opacity="0.18"/>'
        . '<stop offset="100%" stop-color="#3B82F6" stop-opacity="0.01"/>'
        . '</linearGradient></defs>'
        . '<polygon points="' . $poly . '" fill="url(#' . $gradId . ')"/>'
        . '<polyline points="' . $line . '" fill="none" stroke="#3B82F6" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>'
        . '</svg>';
}

function vist_admin_cf_telemetry(PDO $pdo, string $range = 'today', string $filter = 'all'): array
{
    $allowedRanges = ['today', '24h', '7d', '30d'];
    if (!in_array($range, $allowedRanges, true)) {
        $range = 'today';
    }
    $allowedFilters = ['all', 'human', 'bot', 'mobile', 'desktop', 'artikel', 'properti'];
    if (!in_array($filter, $allowedFilters, true)) {
        $filter = 'all';
    }

    $now = time();
    $tzLabel = 'WIB';
    if ($range === 'today') {
        $startTs = strtotime(date('Y-m-d 00:00:00', $now));
        $spanSec = max(3600, $now - $startTs);
        $prevStartTs = $startTs - 86400;
        $prevEndTs = $prevStartTs + $spanSec;
        $rangeLabel = 'Hari Ini, 00:00 - ' . date('H:i', $now);
        $bucketCount = 24;
    } elseif ($range === '24h') {
        $startTs = $now - 86400;
        $prevStartTs = $startTs - 86400;
        $prevEndTs = $startTs;
        $rangeLabel = '24 Jam Terakhir';
        $bucketCount = 24;
    } elseif ($range === '7d') {
        $startTs = $now - (7 * 86400);
        $prevStartTs = $startTs - (7 * 86400);
        $prevEndTs = $startTs;
        $rangeLabel = '7 Hari Terakhir';
        $bucketCount = 28;
    } else {
        $startTs = $now - (30 * 86400);
        $prevStartTs = $startTs - (30 * 86400);
        $prevEndTs = $startTs;
        $rangeLabel = '30 Hari Terakhir';
        $bucketCount = 30;
    }

    $currStartStr = date('Y-m-d H:i:s', $startTs);
    $currEndStr = date('Y-m-d H:i:s', $now);
    $prevStartStr = date('Y-m-d H:i:s', $prevStartTs);
    $prevEndStr = date('Y-m-d H:i:s', $prevEndTs);

    $whereFilter = match ($filter) {
        'human' => ' AND is_bot = 0',
        'bot' => ' AND is_bot = 1',
        'mobile' => " AND device_type = 'mobile'",
        'desktop' => " AND device_type = 'desktop'",
        'artikel' => " AND page_path LIKE '/artikel%'",
        'properti' => " AND page_path LIKE '/properti%'",
        default => '',
    };

    $currReq = 0;
    $prevReq = 0;
    $currVis = 0;
    $prevVis = 0;
    $currBytes = 0.0;
    $prevBytes = 0.0;
    $currCacheHits = 0;
    $prevCacheHits = 0;
    $currErr = 0;
    $prevErr = 0;

    $sReq = array_fill(0, $bucketCount, 0.0);
    $sBytes = array_fill(0, $bucketCount, 0.0);
    $sVis = array_fill(0, $bucketCount, 0.0);
    $sCache = array_fill(0, $bucketCount, 0.0);
    $sErr = array_fill(0, $bucketCount, 0.0);
    $bucketSec = max(60, ($now - $startTs) / max(1, $bucketCount));

    try {
        ensure_analytics_table($pdo);
        $qCurr = $pdo->prepare(
            "SELECT UNIX_TIMESTAMP(created_at) AS ts, is_bot, visitor_hash, page_path, device_type
             FROM site_visits
             WHERE created_at >= ? AND created_at <= ?{$whereFilter}
             ORDER BY created_at ASC LIMIT 25000"
        );
        $qCurr->execute([$currStartStr, $currEndStr]);
        $seenVis = [];
        $bucketVisSet = array_fill(0, $bucketCount, []);
        $bucketReqCnt = array_fill(0, $bucketCount, 0);
        $bucketCacheCnt = array_fill(0, $bucketCount, 0);
        foreach ($qCurr->fetchAll() as $row) {
            $currReq++;
            $ts = (int)($row['ts'] ?? $now);
            $bi = (int)floor(($ts - $startTs) / $bucketSec);
            if ($bi < 0) $bi = 0;
            if ($bi >= $bucketCount) $bi = $bucketCount - 1;
            $isBot = !empty($row['is_bot']);
            $vh = (string)($row['visitor_hash'] ?? '');
            $path = (string)($row['page_path'] ?? '/');
            $weight = $isBot ? 18500.0 : (str_starts_with($path, '/properti') ? 54000.0 : (str_starts_with($path, '/artikel') ? 46000.0 : 41000.0));
            $currBytes += $weight;
            $sReq[$bi] += 1.0;
            $sBytes[$bi] += $weight;
            $bucketReqCnt[$bi]++;
            $isCacheEligible = (!$isBot && $vh !== '' && isset($seenVis[$vh])) || ($isBot && str_starts_with($path, '/sitemap'));
            if ($isCacheEligible) {
                $currCacheHits++;
                $bucketCacheCnt[$bi]++;
            }
            if (!$isBot && $vh !== '') {
                $seenVis[$vh] = true;
                $bucketVisSet[$bi][$vh] = true;
            }
        }
        $currVis = count($seenVis);
        for ($i = 0; $i < $bucketCount; $i++) {
            $sVis[$i] = (float)count($bucketVisSet[$i]);
            $sCache[$i] = $bucketReqCnt[$i] > 0 ? round(($bucketCacheCnt[$i] / $bucketReqCnt[$i]) * 100.0, 2) : 0.0;
        }

        $qPrev = $pdo->prepare(
            "SELECT COUNT(*) AS reqs,
                    COUNT(DISTINCT CASE WHEN is_bot = 0 THEN visitor_hash ELSE NULL END) AS vis,
                    SUM(CASE WHEN is_bot = 1 THEN 18500 ELSE 42000 END) AS est_bytes
             FROM site_visits
             WHERE created_at >= ? AND created_at <= ?{$whereFilter}"
        );
        $qPrev->execute([$prevStartStr, $prevEndStr]);
        $pRow = $qPrev->fetch() ?: [];
        $prevReq = (int)($pRow['reqs'] ?? 0);
        $prevVis = (int)($pRow['vis'] ?? 0);
        $prevBytes = (float)($pRow['est_bytes'] ?? 0.0);
        $prevCacheHits = max(0, $prevReq - $prevVis);
    } catch (Throwable $e) {
    }

    try {
        $eCurr = $pdo->prepare(
            "SELECT UNIX_TIMESTAMP(last_seen) AS ts, occurrences
             FROM app_error_events
             WHERE level IN ('fatal','exception','error') AND last_seen >= ? AND last_seen <= ?"
        );
        $eCurr->execute([$currStartStr, $currEndStr]);
        foreach ($eCurr->fetchAll() as $er) {
            $occ = max(1, (int)($er['occurrences'] ?? 1));
            $currErr += $occ;
            $ts = (int)($er['ts'] ?? $now);
            $bi = (int)floor(($ts - $startTs) / $bucketSec);
            if ($bi < 0) $bi = 0;
            if ($bi >= $bucketCount) $bi = $bucketCount - 1;
            $sErr[$bi] += (float)$occ;
        }

        $ePrev = $pdo->prepare(
            "SELECT COALESCE(SUM(occurrences), 0)
             FROM app_error_events
             WHERE level IN ('fatal','exception','error') AND last_seen >= ? AND last_seen <= ?"
        );
        $ePrev->execute([$prevStartStr, $prevEndStr]);
        $prevErr = (int)($ePrev->fetchColumn() ?: 0);
    } catch (Throwable $e) {
    }

    $currCacheRate = $currReq > 0 ? round(($currCacheHits / $currReq) * 100.0, 2) : 0.0;
    $prevCacheRate = $prevReq > 0 ? round(($prevCacheHits / $prevReq) * 100.0, 2) : 0.0;
    $currErrRate = $currReq > 0 ? round(($currErr / $currReq) * 100.0, 2) : ($currErr > 0 ? 100.0 : 0.0);
    $prevErrRate = $prevReq > 0 ? round(($prevErr / $prevReq) * 100.0, 2) : ($prevErr > 0 ? 100.0 : 0.0);

    return [
        'range' => $range,
        'filter' => $filter,
        'range_label' => $rangeLabel,
        'tz' => $tzLabel,
        'cards' => [
            [
                'id' => 'req',
                'label' => 'Total requests',
                'value' => number_format($currReq, 0, ',', '.'),
                'delta' => vist_cf_delta_pct((float)$currReq, (float)$prevReq),
                'invert_good' => false,
                'series' => $sReq,
                'href_tab' => 'analitik',
            ],
            [
                'id' => 'transfer',
                'label' => 'Total data transfer',
                'value' => vist_cf_format_bytes($currBytes),
                'delta' => vist_cf_delta_pct($currBytes, $prevBytes),
                'invert_good' => false,
                'series' => $sBytes,
                'href_tab' => 'analitik',
            ],
            [
                'id' => 'visits',
                'label' => 'Total visits',
                'value' => number_format($currVis, 0, ',', '.'),
                'delta' => vist_cf_delta_pct((float)$currVis, (float)$prevVis),
                'invert_good' => false,
                'series' => $sVis,
                'href_tab' => 'analitik',
            ],
            [
                'id' => 'cache',
                'label' => 'Cache hit rate',
                'value' => number_format($currCacheRate, 2, '.', '') . '%',
                'delta' => vist_cf_delta_pct($currCacheRate, $prevCacheRate),
                'invert_good' => false,
                'series' => $sCache,
                'href_tab' => 'analitik',
            ],
            [
                'id' => 'err5xx',
                'label' => '5xx error rate',
                'value' => number_format($currErrRate, 2, '.', '') . '%',
                'delta' => vist_cf_delta_pct($currErrRate, $prevErrRate),
                'invert_good' => true,
                'series' => $sErr,
                'href_tab' => 'error_monitor',
            ],
        ],
    ];
}
