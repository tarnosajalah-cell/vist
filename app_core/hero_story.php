<?php
declare(strict_types=1);

function vist_story_video_spec(string $videoKey): array {
    $specs = [
        'hero' => ['base' => '/assets/hero-story/frame-', 'count' => 36, 'w' => 720, 'h' => 405, 'portrait' => false],
        'kos' => ['base' => '/assets/story-videos/kos/frame-', 'count' => 24, 'w' => 720, 'h' => 405, 'portrait' => false],
        'train' => ['base' => '/assets/story-videos/train/frame-', 'count' => 24, 'w' => 720, 'h' => 405, 'portrait' => false],
        'oleholeh' => ['base' => '/assets/story-videos/oleholeh/frame-', 'count' => 24, 'w' => 720, 'h' => 405, 'portrait' => false],
        'soccer' => ['base' => '/assets/story-videos/soccer/frame-', 'count' => 24, 'w' => 720, 'h' => 405, 'portrait' => false],
        'laundry' => ['base' => '/assets/story-videos/laundry/frame-', 'count' => 24, 'w' => 720, 'h' => 405, 'portrait' => false],
        'outro' => ['base' => '/assets/story-videos/outro/frame-', 'count' => 24, 'w' => 420, 'h' => 746, 'portrait' => true],
    ];
    return $specs[$videoKey] ?? $specs['hero'];
}

function vist_menu_video_key(string $menuKey, array $ctx = []): string {
    if ($menuKey === 'artikel' && !empty($ctx)) {
        $hay = strtolower(trim((string)($ctx['category'] ?? '') . ' ' . (string)($ctx['slug'] ?? '') . ' ' . (string)($ctx['title'] ?? '')));
        if ($hay !== '') {
            if (preg_match('/(olahraga|padel|soccer|futsal|badminton|tenis|lari|sport)/', $hay)) return 'soccer';
            if (preg_match('/(laundry|cuci|setrika|dry\s*clean)/', $hay)) return 'laundry';
            if (preg_match('/(oleh|kuliner|batik|kopi|kriya|umkm|wastra|camilan)/', $hay)) return 'oleholeh';
            if (preg_match('/(kos|apartemen|hunian|kamar|kontrakan)/', $hay)) return 'kos';
            if (preg_match('/(bali|ubud|vila|villa|homestay|penginapan|pantai|wisata)/', $hay)) return 'hero';
        }
    }
    $map = [
        'city' => 'hero',
        'homestay' => 'hero',
        'penginapan' => 'hero',
        'properti' => 'hero',
        'kos' => 'kos',
        'apartemen' => 'kos',
        'rental' => 'train',
        'artikel' => 'train',
        'olahraga' => 'soccer',
        'laundry' => 'laundry',
        'oleholeh' => 'oleholeh',
        'oleh-oleh' => 'oleholeh',
        'legal' => 'outro',
        'auth' => 'outro',
        'newsletter' => 'outro',
    ];
    return $map[$menuKey] ?? 'hero';
}

function vist_render_story_video_stage(string $videoKey, string $pillId, string $pillEn, array $beats, string $mood, string $lang = 'id'): string {
    $isEn = ($lang === 'en');
    $sp = vist_story_video_spec($videoKey);
    $pill = $isEn ? $pillEn : $pillId;
    $poster = $sp['base'] . '00.webp';
    $cls = 'vist-video-stage' . (!empty($sp['portrait']) ? ' is-portrait' : '');

    $html = '<section class="' . $cls . '" data-story-video="' . e($videoKey) . '" data-frame-count="' . (int)$sp['count'] . '" data-frame-base="' . e($sp['base']) . '" data-story-mood="' . e($mood) . '" aria-label="' . e($pill) . '">';
    $html .= '<div class="vist-video-sticky">';
    $html .= '<div class="vist-video-frame">';
    $html .= '<img class="vist-video-poster" src="' . e($poster) . '" alt="' . e($pill) . '" width="' . (int)$sp['w'] . '" height="' . (int)$sp['h'] . '" loading="lazy" decoding="async">';
    $html .= '<canvas class="vist-video-canvas" width="' . (int)$sp['w'] . '" height="' . (int)$sp['h'] . '" aria-hidden="true"></canvas>';
    $html .= '<div class="vist-video-scrim" aria-hidden="true"></div>';
    $html .= '<div class="vist-video-topbar">';
    $html .= '<span class="vist-video-pill">' . e($pill) . '</span>';
    $html .= '</div>';
    foreach ($beats as $idx => $bt) {
        $act = $idx === 0 ? ' is-active' : '';
        $k = $isEn ? ($bt['k_en'] ?? '') : ($bt['k_id'] ?? '');
        $t = $isEn ? ($bt['t_en'] ?? '') : ($bt['t_id'] ?? '');
        $s = $isEn ? ($bt['s_en'] ?? '') : ($bt['s_id'] ?? '');
        $html .= '<div class="vist-video-beat' . $act . '" data-video-beat="' . $idx . '">';
        if ($k !== '') $html .= '<span class="vist-video-kicker">' . e($k) . '</span>';
        if ($t !== '') $html .= '<h3 class="vist-video-title">' . e($t) . '</h3>';
        if ($s !== '') $html .= '<p class="vist-video-sub">' . e($s) . '</p>';
        $html .= '</div>';
    }
    $html .= '<div class="vist-video-progress" aria-hidden="true"><span class="vist-video-progress-bar"></span></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</section>';
    return $html;
}

function vist_render_scrollytelling_hero(string $lang = 'id'): string {
    $isEn = ($lang === 'en');
    $eyebrow = $isEn ? 'VIST · Visit My Indonesia' : 'VIST · Kunjungi Indonesiaku';
    $title1 = $isEn ? 'Come explore Indonesia with us.' : 'Ayo kunjungi Indonesia bareng kami.';
    $sub1 = $isEn
        ? 'Scroll slowly to join our hosts from a sunlit Ubud terrace across verified stays, scenic rail routes, and local crafts in 38 provinces.'
        : 'Gulir perlahan bersama kedua host VIST dari teras vila Ubud menuju penginapan asli, tiket perjalanan, dan kriya lokal di 38 provinsi.';
    $scrollHint = $isEn ? 'Scroll to play the journey' : 'Gulir untuk menggerakkan cerita';
    $skipLabel = $isEn ? 'Skip to catalog' : 'Langsung ke katalog';

    $s2Kicker = $isEn ? '01 · Curated Destinations' : '01 · Destinasi Terkurasi';
    $s2Title = $isEn ? 'Real views, honest stays.' : 'Pemandangan nyata, foto jujur.';
    $s2Body = $isEn
        ? 'Handpicked attractions, boutique villas, and authentic local stays with transparent links and zero hidden markup.'
        : 'Atraksi pilihan, vila butik, dan penginapan lokal asli dengan tautan transparan tanpa tambahan biaya.';
    $pin1 = $isEn ? 'Curated Villas & Stays' : 'Vila & Penginapan Asli';
    $pin2 = $isEn ? 'Official Travel Tickets' : 'Tiket Wisata & Perjalanan';

    $s3Kicker = $isEn ? '02 · Seamless Travel Flow' : '02 · Alur Perjalanan Utuh';
    $s3Title = $isEn ? 'One calm flow from start to home.' : 'Satu alur dari berangkat sampai pulang.';
    $s3Body = $isEn
        ? 'Pick attractions, book flights, trains, or buses, reserve stays, and bring home regional crafts in one calm flow.'
        : 'Pilih tempat wisata, pesan tiket pesawat, kereta, atau bus, cari penginapan nyaman, lalu pilih oleh-oleh khas daerah.';

    $s4Title = $isEn ? 'Where do you want to start?' : 'Mau mulai liburan dari mana?';
    $s4Sub = $isEn ? 'Choose a step to jump straight in' : 'Pilih satu langkah untuk langsung mulai';
    $s4Cta = $isEn ? 'Continue' : 'Lanjutkan';

    $choices = [
        ['key' => 'atraksi', 'tab' => 'tiket', 'label' => $isEn ? 'Attractions & Tourism' : 'Atraksi & Wisata', 'hint' => $isEn ? 'Tickets & spots' : 'Destinasi & tiket masuk'],
        ['key' => 'pesawat', 'tab' => 'tiket', 'label' => $isEn ? 'Travel Tickets' : 'Tiket Perjalanan', 'hint' => $isEn ? 'Flights, trains, bus' : 'Pesawat, kereta & bus'],
        ['key' => 'hotel', 'tab' => 'tiket', 'label' => $isEn ? 'Hotels & Villas' : 'Hotel & Vila', 'hint' => $isEn ? 'Verified stays' : 'Penginapan nyaman'],
        ['key' => 'oleholeh', 'tab' => 'oleholeh', 'label' => $isEn ? 'Souvenirs & Crafts' : 'Oleh-Oleh & Wastra', 'hint' => $isEn ? 'Regional treats' : 'Kuliner & kriya daerah'],
    ];

    $html = '<section class="vist-story-hero" id="vistStoryHero" data-frame-count="36" data-frame-base="/assets/hero-story/frame-" aria-label="' . e($eyebrow) . '">';
    $html .= '<div class="vist-story-sticky">';
    $html .= '<div class="vist-story-stage">';
    $html .= '<img class="vist-story-poster" src="/assets/hero-story/frame-00.webp" alt="' . e($title1) . '" width="720" height="405" fetchpriority="high" decoding="async">';
    $html .= '<canvas class="vist-story-canvas" width="720" height="405" aria-hidden="true"></canvas>';
    $html .= '<div class="vist-story-scrim" aria-hidden="true"></div>';

    $html .= '<div class="vist-story-topbar">';
    $html .= '<span class="vist-story-brand-pill">' . e($eyebrow) . '</span>';
    $html .= '<a class="vist-story-skip" href="#partnerHub">' . e($skipLabel) . ' ↓</a>';
    $html .= '</div>';

    $html .= '<div class="vist-story-pin vist-story-pin-a" data-pin-stage="1" aria-hidden="true"><span class="vist-pin-dot"></span><span>' . e($pin1) . '</span></div>';
    $html .= '<div class="vist-story-pin vist-story-pin-b" data-pin-stage="1" aria-hidden="true"><span class="vist-pin-dot"></span><span>' . e($pin2) . '</span></div>';

    $html .= '<div class="vist-story-beat is-active" data-story-beat="0">';
    $html .= '<h1 class="vist-story-h1">' . e($title1) . '</h1>';
    $html .= '<p class="vist-story-lead">' . e($sub1) . '</p>';
    $html .= '<div class="vist-story-quickrow">';
    $html .= '<a class="vist-story-quickbtn" href="#partnerHub" data-story-jump="atraksi">' . e($isEn ? 'Attractions' : 'Wisata') . '</a>';
    $html .= '<a class="vist-story-quickbtn" href="#partnerHub" data-story-jump="pesawat">' . e($isEn ? 'Tickets' : 'Tiket') . '</a>';
    $html .= '<a class="vist-story-quickbtn" href="#partnerHub" data-story-jump="hotel">' . e($isEn ? 'Stays' : 'Hotel') . '</a>';
    $html .= '</div>';
    $html .= '<span class="vist-story-scrollcue">' . e($scrollHint) . ' ↓</span>';
    $html .= '</div>';

    $html .= '<div class="vist-story-beat" data-story-beat="1">';
    $html .= '<div class="vist-story-glass">';
    $html .= '<span class="vist-story-kicker">' . e($s2Kicker) . '</span>';
    $html .= '<h2 class="vist-story-h2">' . e($s2Title) . '</h2>';
    $html .= '<p class="vist-story-copy">' . e($s2Body) . '</p>';
    $html .= '</div>';
    $html .= '</div>';

    $html .= '<div class="vist-story-beat" data-story-beat="2">';
    $html .= '<div class="vist-story-glass is-dark">';
    $html .= '<span class="vist-story-kicker">' . e($s3Kicker) . '</span>';
    $html .= '<h2 class="vist-story-h2">' . e($s3Title) . '</h2>';
    $html .= '<p class="vist-story-copy">' . e($s3Body) . '</p>';
    $html .= '</div>';
    $html .= '</div>';

    $html .= '<div class="vist-story-beat" data-story-beat="3">';
    $html .= '<div class="vist-story-planner">';
    $html .= '<h2 class="vist-planner-title">' . e($s4Title) . '</h2>';
    $html .= '<p class="vist-planner-sub">' . e($s4Sub) . '</p>';
    $html .= '<div class="vist-planner-grid" role="radiogroup" aria-label="' . e($s4Title) . '">';
    foreach ($choices as $ci => $ch) {
        $activeCls = $ci === 0 ? ' is-selected' : '';
        $checked = $ci === 0 ? 'true' : 'false';
        $html .= '<button type="button" class="vist-planner-opt' . $activeCls . '" role="radio" aria-checked="' . $checked . '" data-plan-key="' . e($ch['key']) . '" data-plan-tab="' . e($ch['tab']) . '">';
        $html .= '<span class="vist-planner-opt-title">' . e($ch['label']) . '</span>';
        $html .= '<span class="vist-planner-opt-hint">' . e($ch['hint']) . '</span>';
        $html .= '</button>';
    }
    $html .= '</div>';
    $html .= '<button type="button" class="vist-planner-go" id="vistStoryPlanGo">' . e($s4Cta) . ' →</button>';
    $html .= '</div>';
    $html .= '</div>';

    $html .= '<div class="vist-story-progress" aria-hidden="true"><span class="vist-story-progress-bar"></span></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</section>';
    return $html;
}

function vist_render_story_bridge(string $num, string $kickerId, string $kickerEn, string $quoteId, string $quoteEn, string $mood, string $lang = 'id', bool $withVideo = true): string {
    $isEn = ($lang === 'en');
    $kicker = $isEn ? $kickerEn : $kickerId;
    $quote = $isEn ? $quoteEn : $quoteId;
    $html = '<div class="vist-story-bridge" data-story-bridge="' . e($num) . '" data-story-mood="' . e($mood) . '">';
    $html .= '<span class="vist-bridge-glyph" aria-hidden="true">' . e($num) . '</span>';
    $html .= '<svg class="vist-bridge-svg" viewBox="0 0 44 84" aria-hidden="true">';
    $html .= '<path class="vist-bridge-path-bg" d="M22 6 L22 76"></path>';
    $html .= '<path class="vist-bridge-path-fill" d="M22 6 L22 76"></path>';
    $html .= '<circle class="vist-bridge-dot" cx="22" cy="76" r="5"></circle>';
    $html .= '</svg>';
    $html .= '<div class="vist-bridge-inner">';
    $html .= '<span class="vist-bridge-kicker">' . e($num . ' · ' . $kicker) . '</span>';
    $html .= '<p class="vist-bridge-quote">' . e($quote) . '</p>';
    $html .= '</div>';
    $html .= '</div>';

    if ($withVideo) {
        if ($num === '02') {
            $html .= vist_render_story_video_stage('kos', 'Cerita Host VIST · Cek Hunian', 'VIST Hosts · Checking Stays', [
                ['k_id' => '08.00 WIB · Cahaya Pagi', 'k_en' => '08:00 · Morning Light', 't_id' => 'Buka tirai, rasakan kamar yang terang dan tenang.', 't_en' => 'Draw the curtains open to bright, calm mornings.', 's_id' => 'Gulir untuk mengikuti gerak kedua host memeriksa ruang singgah asli.', 's_en' => 'Scroll to watch our hosts inspect verified local rooms.'],
                ['k_id' => 'Hunian Terverifikasi', 'k_en' => 'Verified Stays', 't_id' => 'Vila, homestay, dan kos jujur tanpa perantara gelap.', 't_en' => 'Villas, homestays, and rooms direct from local owners.', 's_id' => 'Lanjut ke katalog hunian pilihan di bawah.', 's_en' => 'Continue to curated stays below.'],
            ], 'morning', $lang);
        } elseif ($num === '04') {
            $html .= vist_render_story_video_stage('train', 'Cerita Host VIST · Kereta Lintas Jawa', 'VIST Hosts · Scenic Rail Journey', [
                ['k_id' => '14.20 WIB · Kursi Tepi Jendela', 'k_en' => '14:20 · Window Seat', 't_id' => 'Sawah terasering melaju di luar kaca kereta.', 't_en' => 'Terraced hills gliding past the train window.', 's_id' => 'Gulir untuk menjalankan laju kereta menuju destinasi berikutnya.', 's_en' => 'Scroll to move the train forward toward your next destination.'],
                ['k_id' => 'Tiga Rak Perjalanan Utuh', 'k_en' => 'Three Ordered Travel Shelves', 't_id' => 'Atraksi, tiket perjalanan, lalu hotel dalam satu alur.', 't_en' => 'Attractions, travel tickets, then hotels in one calm flow.', 's_id' => 'Pilih kebutuhan perjalananmu tepat di bawah ini.', 's_en' => 'Pick your travel steps right below.'],
            ], 'afternoon', $lang);
        } elseif ($num === '05') {
            $html .= vist_render_story_video_stage('oleholeh', 'Cerita Host VIST · Oleh-Oleh UMKM', 'VIST Hosts · Local Artisan Crafts', [
                ['k_id' => '15.30 WIB · Sentra Perajin', 'k_en' => '15:30 · Local Artisans', 't_id' => 'Motif batik halus dan aroma kopi sangrai daerah.', 't_en' => 'Fine batik patterns and freshly roasted regional coffee.', 's_id' => 'Setiap buah tangan terhubung langsung ke gerai UMKM lokal.', 's_en' => 'Every souvenir connects directly to authentic local makers.'],
                ['k_id' => 'Jurnal & Kisah Nusantara', 'k_en' => 'Journal & Local Stories', 't_id' => 'Baca catatan perjalanan warga lokal sebelum berangkat.', 't_en' => 'Read local travel notes before your next trip.', 's_id' => 'Jelajahi artikel pilihan di bawah.', 's_en' => 'Explore curated stories below.'],
            ], 'golden', $lang);
        }
    }
    return $html;
}

function vist_render_scrollytelling_chapter_rail(string $lang = 'id'): string {
    $isEn = ($lang === 'en');
    $steps = [
        ['id' => 'vistStoryHero', 'num' => '01', 'label' => $isEn ? 'Hosts' : 'Hero Host'],
        ['id' => 'katalogHunian', 'num' => '02', 'label' => $isEn ? 'Stays' : 'Singgah'],
        ['id' => 'archipelagoMapSection', 'num' => '03', 'label' => $isEn ? 'Archipelago' : 'Nusantara'],
        ['id' => 'partnerHub', 'num' => '04', 'label' => $isEn ? 'Journey' : 'Perjalanan'],
        ['id' => 'jurnalVist', 'num' => '05', 'label' => $isEn ? 'Stories' : 'Oleh-Oleh'],
        ['id' => 'vistStoryEpilogue', 'num' => '06', 'label' => $isEn ? 'Join' : 'Gabung'],
    ];
    $html = '<nav class="vist-chapter-rail" id="vistChapterRail" aria-label="' . e($isEn ? 'Story chapters' : 'Bab cerita halaman') . '">';
    $html .= '<span class="vist-chapter-track" aria-hidden="true"><span class="vist-chapter-fill" id="vistChapterFill"></span></span>';
    foreach ($steps as $i => $st) {
        $act = $i === 0 ? ' is-active' : '';
        $html .= '<a class="vist-chapter-dot' . $act . '" href="#' . e($st['id']) . '" data-chapter-target="' . e($st['id']) . '">';
        $html .= '<span class="vist-chapter-num">' . e($st['num']) . '</span>';
        $html .= '<span class="vist-chapter-lbl">' . e($st['label']) . '</span>';
        $html .= '</a>';
    }
    $html .= '</nav>';
    return $html;
}

function vist_render_scrollytelling_epilogue(string $lang = 'id'): string {
    $isEn = ($lang === 'en');
    $kicker = $isEn ? 'Bab 06 · Free Listing for Hosts & Owners' : 'Bab 06 · Ajak Gabung Pemilik Hunian';
    $b0 = $isEn ? '"Oh, and if you own a kos, apartment, or homestay..."' : '"Oh ya, buat kamu yang punya kos, apartemen, atau homestay..."';
    $b1 = $isEn ? '"You can list your property for free on VIST so it fills up faster!"' : '"Bisa pasang iklan gratis di tombol Tambah Iklan VIST biar makin cepat penuh!"';
    $sub = $isEn
        ? 'Scroll up or down to watch our VIST hosts guide you live, then list your property or start planning your next trip.'
        : 'Gulir turun dan naik untuk mengikuti gestur asli kedua host VIST, lalu daftarkan propertimu gratis atau mulai rencanakan perjalanan berikutnya.';
    $cta1 = $isEn ? 'Plan Your Next Journey ↑' : 'Rencanakan Perjalanan ↑';
    $cta2 = $isEn ? 'List Your Property Free' : 'Pasang Iklan Gratis';

    $html = '<section class="vist-story-epilogue vist-outro-video" id="vistStoryEpilogue" data-story-epilogue="1" data-story-video="outro" data-frame-count="24" data-frame-base="/assets/story-videos/outro/frame-" data-story-mood="twilight" aria-labelledby="vistEpilogueTitle">';
    $html .= '<div class="vist-outro-sticky">';
    $html .= '<div class="vist-outro-portrait">';
    $html .= '<img class="vist-video-poster" src="/assets/story-videos/outro/frame-00.webp" alt="' . e($kicker) . '" loading="lazy" decoding="async" width="420" height="746">';
    $html .= '<canvas class="vist-video-canvas" width="420" height="746" aria-hidden="true"></canvas>';
    $html .= '</div>';
    $html .= '<div class="vist-epilogue-body">';
    $html .= '<span class="vist-epilogue-kicker">' . e($kicker) . '</span>';
    $html .= '<div class="vist-video-beat is-active" data-video-beat="0"><h2 class="vist-epilogue-title" id="vistEpilogueTitle">' . e($b0) . '</h2></div>';
    $html .= '<div class="vist-video-beat" data-video-beat="1"><h2 class="vist-epilogue-title">' . e($b1) . '</h2></div>';
    $html .= '<p class="vist-epilogue-sub">' . e($sub) . '</p>';
    $html .= '<div class="vist-epilogue-actions">';
    $html .= '<a class="vist-epilogue-btn-primary" href="/daftar">' . e($cta2) . '</a>';
    $html .= '<a class="vist-epilogue-btn-ghost" href="#vistStoryHero">' . e($cta1) . '</a>';
    $html .= '</div>';
    $html .= '<div class="vist-video-progress vist-outro-progress" aria-hidden="true"><span class="vist-video-progress-bar"></span></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</section>';
    return $html;
}

function vist_menu_story_catalog(string $menuKey, string $lang = 'id', array $ctx = []): array {
    $isEn = ($lang === 'en');
    $city = trim((string)($ctx['city'] ?? ''));
    $titleCtx = trim((string)($ctx['title'] ?? ''));

    $map = [
        'city' => [
            'kicker' => $isEn ? ('Destination Story · ' . ($city ?: 'Indonesia')) : ('Kisah Destinasi · ' . ($city ?: 'Indonesia')),
            'title' => $isEn ? ('Feel the rhythm of ' . ($city ?: 'Indonesia') . ', step by step.') : ('Rasakan ritme ' . ($city ?: 'Indonesia') . ', langkah demi langkah.'),
            'sub' => $isEn ? 'From local stays and attractions to flights, trains, and regional crafts curated for your visit.' : 'Dari ruang singgah lokal dan wisata hingga tiket perjalanan serta buah tangan khas yang terkurasi untuk kunjunganmu.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Local Picks' : 'Pilihan Setempat',
            'bridge_quote' => $isEn ? ('Every corner of ' . ($city ?: 'this city') . ' has its own pace. Start with stays, then match your tickets.') : ('Setiap sudut ' . ($city ?: 'kota ini') . ' punya ritmenya sendiri. Mulai dari tempat singgah, lalu selaraskan tiket perjalananmu.'),
            'epi_kicker' => $isEn ? ('Carry ' . ($city ?: 'Indonesia') . ' Home') : ('Bawa Pulang Cerita ' . ($city ?: 'Indonesia')),
            'epi_title' => $isEn ? ('Ready to turn ' . ($city ?: 'your destination') . ' from a bookmark into a real memory?') : ('Siap mengubah rencana ke ' . ($city ?: 'destinasi ini') . ' menjadi kenangan nyata?'),
            'epi_sub' => $isEn ? 'Explore verified stays, travel tickets, and local treasures with zero hidden markup.' : 'Jelajahi penginapan terverifikasi, tiket perjalanan, dan karya lokal tanpa biaya tersembunyi.',
            'cta_label' => $isEn ? 'Check Tickets & Stays ↑' : 'Cek Tiket & Penginapan ↑',
            'cta_href' => '#partnerHub',
            'image' => '/assets/hero-story/frame-17.webp',
            'mood_start' => 'morning',
            'mood_end' => 'twilight',
        ],
        'kos' => [
            'kicker' => $isEn ? 'Living Story · Boarding Rooms' : 'Kisah Hunian · Kos Pilihan',
            'title' => $isEn ? 'A quiet room to return to after every busy day.' : 'Ruang tenang untuk pulang setelah hari yang padat.',
            'sub' => $isEn ? 'Clean rooms, clear monthly rates, and direct chat with verified owners.' : 'Kamar bersih, tarif bulanan transparan, dan komunikasi langsung dengan pemilik terverifikasi.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Daily Comfort' : 'Nyaman Setiap Hari',
            'bridge_quote' => $isEn ? 'Compare rooms close to campus, transit, and offices without middleman fees.' : 'Bandingkan kamar dekat kampus, stasiun, dan kantor tanpa biaya perantara.',
            'epi_kicker' => $isEn ? 'Settle In Comfortably' : 'Mulai Babak Baru dengan Nyaman',
            'epi_title' => $isEn ? 'Found a room that feels right? Reach out directly to the host.' : 'Sudah menemukan kamar yang terasa pas? Hubungi pemiliknya langsung tanpa perantara.',
            'epi_sub' => $isEn ? 'You can also browse room essentials below to make your new space feel like home.' : 'Lengkapi juga keperluan kamar agar ruang barumu langsung terasa seperti rumah.',
            'cta_label' => $isEn ? 'Browse All Rooms ↑' : 'Lihat Semua Kamar ↑',
            'cta_href' => '#katalogHunian',
            'image' => '/assets/hero-bedroom.webp',
            'mood_start' => 'morning',
            'mood_end' => 'afternoon',
        ],
        'homestay' => [
            'kicker' => $isEn ? 'Warm Hospitality · Homestays' : 'Kehangatan Lokal · Homestay',
            'title' => $isEn ? 'Stay with local warmth, wake up like a neighbor.' : 'Menginap dalam kehangatan tuan rumah, bangun serasa di rumah sendiri.',
            'sub' => $isEn ? 'Authentic Indonesian porches, green gardens, and hosts who know every hidden gem.' : 'Teras asri, taman hijau, dan pemilik rumah ramah yang mengenal sudut terbaik kotanya.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Local Hosts' : 'Tuan Rumah Asli',
            'bridge_quote' => $isEn ? 'Every homestay carries the story of its neighborhood.' : 'Setiap homestay membawa cerita hangat dari lingkungannya.',
            'epi_kicker' => $isEn ? 'Warm Memories' : 'Kenangan Hangat',
            'epi_title' => $isEn ? 'Travel feels richer when you stay close to local life.' : 'Perjalanan selalu terasa lebih bermakna saat singgah dekat dengan kehidupan lokal.',
            'epi_sub' => $isEn ? 'Pair your homestay with official travel tickets and local culinary stops.' : 'Padukan homestay pilihanmu dengan tiket perjalanan resmi dan kuliner setempat.',
            'cta_label' => $isEn ? 'Explore Homestays ↑' : 'Jelajahi Homestay ↑',
            'cta_href' => '#katalogHunian',
            'image' => '/assets/hero-story/frame-17.webp',
            'mood_start' => 'dawn',
            'mood_end' => 'golden',
        ],
        'apartemen' => [
            'kicker' => $isEn ? 'Urban Living · Apartments' : 'Gaya Hidup Kota · Apartemen',
            'title' => $isEn ? 'Move-in ready city spaces above the skyline.' : 'Ruang kota siap huni dengan ketenangan di atas cakrawala.',
            'sub' => $isEn ? 'Bright interiors, fast connectivity, and direct access to business and transit hubs.' : 'Interior terang, koneksi cepat, dan akses langsung menuju pusat bisnis maupun transportasi.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'City Access' : 'Akses Pusat Kota',
            'bridge_quote' => $isEn ? 'Curated units designed for both short business trips and long stays.' : 'Unit terkurasi untuk perjalanan dinas singkat maupun hunian jangka panjang.',
            'epi_kicker' => $isEn ? 'City Rhythm' : 'Ritme Kota',
            'epi_title' => $isEn ? 'Step into a calmer routine right in the center of the city.' : 'Mulai rutinitas yang lebih tenang tepat di jantung kota.',
            'epi_sub' => $isEn ? 'All listings connect you directly with verified owners or managers.' : 'Setiap daftar menghubungkanmu langsung dengan pemilik atau pengelola terverifikasi.',
            'cta_label' => $isEn ? 'View Apartment Units ↑' : 'Lihat Unit Apartemen ↑',
            'cta_href' => '#katalogHunian',
            'image' => '/assets/hero-apartemen-skyline.webp',
            'mood_start' => 'morning',
            'mood_end' => 'twilight',
        ],
        'penginapan' => [
            'kicker' => $isEn ? 'Curated Stays · Villas & Resorts' : 'Singgah Berkesan · Penginapan & Vila',
            'title' => $isEn ? 'Unwind close to beaches, hills, and timeless heritage.' : 'Beristirahat dekat pantai, perbukitan, dan warisan budaya Nusantara.',
            'sub' => $isEn ? 'From peaceful boutique lodges to tropical villas across 38 provinces.' : 'Dari penginapan butik yang tenang hingga vila tropis di 38 provinsi Indonesia.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Rest & Recharge' : 'Pulihkan Energi',
            'bridge_quote' => $isEn ? 'Great trips are remembered by the mornings you wake up to.' : 'Perjalanan terbaik selalu diingat dari pagi yang kamu sambut saat bangun.',
            'epi_kicker' => $isEn ? 'Golden Hour Escape' : 'Senja yang Menenangkan',
            'epi_title' => $isEn ? 'Pair your stay with seamless flights, trains, and attractions.' : 'Lengkapi penginapanmu dengan tiket perjalanan dan atraksi pilihan.',
            'epi_sub' => $isEn ? 'Plan everything calmly in one place.' : 'Susun seluruh rencana dengan tenang di satu tempat.',
            'cta_label' => $isEn ? 'Browse Stays ↑' : 'Jelajahi Penginapan ↑',
            'cta_href' => '#katalogHunian',
            'image' => '/assets/hero-story/frame-35.webp',
            'mood_start' => 'day',
            'mood_end' => 'twilight',
        ],
        'oleh-oleh' => [
            'kicker' => $isEn ? 'Regional Craft · Souvenirs & Culinary' : 'Karya Daerah · Oleh-Oleh & Wastra',
            'title' => $isEn ? 'Bring home the flavor, scent, and craft of Nusantara.' : 'Bawa pulang rasa, aroma, dan tenun kisah dari tiap daerah.',
            'sub' => $isEn ? 'Support local artisans, regional coffee roasters, batik makers, and culinary icons directly.' : 'Dukung langsung pengrajin lokal, penyangrai kopi daerah, pembatik, dan kuliner legendaris tanpa perantara.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Artisan Stories' : 'Tangan Pengrajin',
            'bridge_quote' => $isEn ? 'Every souvenir extends the warmth of your journey to the people waiting at home.' : 'Setiap oleh-oleh memanjangkan hangatnya perjalanan untuk orang-orang tercinta di rumah.',
            'epi_kicker' => $isEn ? 'Share the Story' : 'Bagikan Ceritanya',
            'epi_title' => $isEn ? 'A thoughtful local gift turns one trip into many smiles.' : 'Buah tangan lokal yang dipilih dengan hati mengubah satu perjalanan menjadi banyak senyuman.',
            'epi_sub' => $isEn ? 'Discover authentic regional stores across Indonesia.' : 'Temukan toko oleh-oleh asli daerah di seluruh Indonesia.',
            'cta_label' => $isEn ? 'Explore Local Crafts ↑' : 'Jelajahi Oleh-Oleh ↑',
            'cta_href' => '#katalogHunian',
            'image' => '/assets/cat-oleholeh-bakpia.webp',
            'mood_start' => 'golden',
            'mood_end' => 'twilight',
        ],
        'rental' => [
            'kicker' => $isEn ? 'Freedom to Roam · Vehicle Rentals' : 'Bebas Menjelajah · Rental Kendaraan',
            'title' => $isEn ? 'Take the scenic route at your own unhurried pace.' : 'Tempuh jalan paling indah dengan ritme perjalananmu sendiri.',
            'sub' => $isEn ? 'Well-maintained cars, motorbikes, and tour vans directly from trusted local operators.' : 'Mobil, motor, dan minibus wisata terawat langsung dari pengelola lokal tepercaya.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Open Road' : 'Jalan Terbuka',
            'bridge_quote' => $isEn ? 'Transparent daily rates so you can focus on the view ahead.' : 'Tarif harian transparan agar kamu bebas menikmati pemandangan di depan.',
            'epi_kicker' => $isEn ? 'Safe Travels' : 'Selamat di Jalan',
            'epi_title' => $isEn ? 'Every mile between destinations is part of the memory.' : 'Setiap kilometer di antara dua destinasi adalah bagian terbaik dari cerita.',
            'epi_sub' => $isEn ? 'Compare verified local fleets directly with zero middleman fees.' : 'Bandingkan armada lokal terverifikasi langsung tanpa biaya perantara.',
            'cta_label' => $isEn ? 'Browse Vehicles ↑' : 'Lihat Armada Rental ↑',
            'cta_href' => '#katalogHunian',
            'image' => '/assets/cat-rental-mpv-bali.webp',
            'mood_start' => 'day',
            'mood_end' => 'golden',
        ],
        'olahraga' => [
            'kicker' => $isEn ? 'Kinetic Energy · Urban Sports' : 'Energi Gerak · Olahraga Urban',
            'title' => $isEn ? 'Step onto the court, play hard, and share the rally.' : 'Melangkah ke lapangan, nikmati permainan, dan rayakan setiap reli.',
            'sub' => $isEn ? 'Padel, mini soccer, badminton, and tennis arenas with conflict-free atomic scheduling.' : 'Arena padel, mini soccer, badminton, dan tenis dengan jadwal atomik anti-bentrok dan hitung patungan praktis.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Game Time' : 'Waktunya Bermain',
            'bridge_quote' => $isEn ? 'Pick your venue, lock your slot in seconds, and gather the squad.' : 'Pilih arena terbaik, kunci slot dalam hitungan detik, lalu kumpulkan timmu.',
            'epi_kicker' => $isEn ? 'Play Again Soon' : 'Sampai Jumpa di Lapangan',
            'epi_title' => $isEn ? 'Great matches build friendships that outlast the scoreboard.' : 'Pertandingan yang seru selalu melahirkan keakraban yang lebih lama dari papan skor.',
            'epi_sub' => $isEn ? 'Need fresh gear after the game? Visit VIST Laundry Hub or explore weekend stays.' : 'Butuh cuci jersey usai bermain? Cek Laundry Hub atau rencana akhir pekanmu di VIST.',
            'cta_label' => $isEn ? 'Back to Venues ↑' : 'Kembali ke Pilihan Arena ↑',
            'cta_href' => '#mainContent',
            'image' => '/assets/sport-padel-jakarta.webp',
            'mood_start' => 'day',
            'mood_end' => 'twilight',
        ],
        'laundry' => [
            'kicker' => $isEn ? 'Fresh & Effortless · Laundry Hub' : 'Segar Tanpa Repot · Laundry Profesional',
            'title' => $isEn ? 'Crisp, hygienic clothes returned right when you need them.' : 'Pakaian bersih dan higienis kembali tepat saat kamu membutuhkannya.',
            'sub' => $isEn ? '1-machine-1-customer washing, ISO 3758 care, and scheduled pickup & delivery.' : 'Cuci 1 mesin 1 pelanggan, perawatan standar ISO 3758, serta jemput-antar terjadwal otomatis.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Care in Every Fold' : 'Rapi di Setiap Lipatan',
            'bridge_quote' => $isEn ? 'Spend your time living and traveling, not sorting laundry.' : 'Gunakan waktumu untuk berkarya dan menikmati perjalanan, bukan mengurus cucian.',
            'epi_kicker' => $isEn ? 'Ready for Tomorrow' : 'Siap untuk Esok Hari',
            'epi_title' => $isEn ? 'Fresh clothes make every morning start lighter.' : 'Pakaian yang rapi dan segar membuat setiap pagi terasa lebih ringan.',
            'epi_sub' => $isEn ? 'Schedule your pickup directly with verified local laundry studios.' : 'Jadwalkan penjemputan langsung bersama studio laundry lokal terverifikasi.',
            'cta_label' => $isEn ? 'Schedule Pickup ↑' : 'Atur Jadwal Jemput ↑',
            'cta_href' => '#mainContent',
            'image' => '/assets/laundry-dryclean-studio.webp',
            'mood_start' => 'morning',
            'mood_end' => 'afternoon',
        ],
        'artikel' => [
            'kicker' => $isEn ? 'VIST Journal · Stories of Nusantara' : 'Jurnal VIST · Cerita Nusantara',
            'title' => $titleCtx !== '' ? $titleCtx : ($isEn ? 'Stories, itineraries, and quiet corners worth knowing.' : 'Kisah perjalanan, panduan rute, dan sudut tenang yang layak dikenal.'),
            'sub' => $isEn ? 'Read unhurried local guides crafted to inspire your next real trip across Indonesia.' : 'Baca panduan lokal yang ditulis dengan tenang untuk menginspirasi perjalanan nyatamu berikutnya.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Keep Reading' : 'Nikmati Bacaannya',
            'bridge_quote' => $isEn ? 'Good stories are the first ticket to a place you have never visited.' : 'Cerita yang baik adalah tiket pertama menuju tempat yang belum pernah kamu injak.',
            'epi_kicker' => $isEn ? 'From Story to Journey' : 'Dari Bacaan ke Perjalanan Nyata',
            'epi_title' => $isEn ? 'Inspired by what you just read? Turn it into your next trip.' : 'Terinspirasi dari cerita barusan? Wujudkan menjadi perjalanan nyatamu.',
            'epi_sub' => $isEn ? 'Explore verified stays, travel tickets, and local crafts right on VIST.' : 'Temukan penginapan terverifikasi, tiket perjalanan, dan oleh-oleh khas langsung di VIST.',
            'cta_label' => $isEn ? 'Start Exploring VIST →' : 'Mulai Jelajah VIST →',
            'cta_href' => '/#partnerHub',
            'image' => '/assets/hero-story/frame-17.webp',
            'mood_start' => 'dawn',
            'mood_end' => 'golden',
        ],
        'properti' => [
            'kicker' => $isEn ? 'Stay Story · Verified Listing' : 'Kisah Ruang Singgah · Properti Terverifikasi',
            'title' => $titleCtx !== '' ? $titleCtx : ($isEn ? 'Step inside and picture your morning here.' : 'Melangkah masuk dan bayangkan pagimu di sini.'),
            'sub' => $isEn ? 'Review honest details, location context, and connect directly with the host.' : 'Simak detail lengkap, suasana sekitar, dan hubungi pengelola secara langsung tanpa perantara.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Closer Look' : 'Lihat Lebih Dekat',
            'bridge_quote' => $isEn ? 'Every great stay begins with clear details and direct trust.' : 'Pengalaman menginap yang tenang selalu dimulai dari informasi jujur dan komunikasi langsung.',
            'epi_kicker' => $isEn ? 'Complete Your Plan' : 'Lengkapi Rencana Singgahmu',
            'epi_title' => $isEn ? 'Ready to travel here? Match your stay with official tickets.' : 'Siap berangkat ke sini? Padukan tempat singgah ini dengan tiket perjalanan resminya.',
            'epi_sub' => $isEn ? 'Browse flights, trains, buses, and nearby attractions in one seamless flow.' : 'Cek tiket pesawat, kereta, bus, serta wisata sekitar dalam satu alur praktis.',
            'cta_label' => $isEn ? 'Check Travel Tickets →' : 'Cek Tiket Perjalanan →',
            'cta_href' => '/#partnerHub',
            'image' => '/assets/hero-story/frame-35.webp',
            'mood_start' => 'morning',
            'mood_end' => 'twilight',
        ],
        'legal' => [
            'kicker' => $isEn ? 'Trust & Transparency · Legal Charter' : 'Kepercayaan & Transparansi · Piagam Hukum',
            'title' => $isEn ? 'Built on clarity, privacy protection, and honest disclosure.' : 'Dibangun di atas kejelasan, pelindungan data, dan transparansi yang jujur.',
            'sub' => $isEn ? 'Every policy is written clearly under UU PDP No. 27/2022 and Indonesian consumer standards.' : 'Setiap kebijakan disusun terbuka mengacu pada UU PDP No. 27 Tahun 2022 dan perlindungan konsumen Indonesia.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Your Rights' : 'Hak Anda',
            'bridge_quote' => $isEn ? 'Trust grows when every rule is easy to read and genuinely respected.' : 'Kepercayaan tumbuh ketika setiap aturan mudah dibaca dan sungguh-sungguh dijaga.',
            'epi_kicker' => $isEn ? 'Explore with Peace of Mind' : 'Jelajah dengan Tenang',
            'epi_title' => $isEn ? 'Your privacy and clarity always come first on VIST.' : 'Privasi dan kenyamananmu selalu menjadi prioritas utama di VIST.',
            'epi_sub' => $isEn ? 'Return to the homepage to continue planning your journey.' : 'Kembali ke beranda untuk melanjutkan rencana perjalananmu.',
            'cta_label' => $isEn ? 'Back to Homepage →' : 'Kembali ke Beranda →',
            'cta_href' => '/',
            'image' => '/assets/hero-story/frame-00.webp',
            'mood_start' => 'dawn',
            'mood_end' => 'morning',
        ],
        'auth' => [
            'kicker' => $isEn ? 'Welcome to VIST · Host & Traveler Access' : 'Selamat Datang di VIST · Akses Pemilik & Pengguna',
            'title' => $isEn ? 'One calm account to share your place with Indonesia.' : 'Satu akun tenang untuk mengenalkan ruang singgahmu ke seluruh Indonesia.',
            'sub' => $isEn ? 'Manage listings, connect directly with guests, and keep 100% control of your hospitality.' : 'Kelola properti, terima pesan tamu langsung, dan pegang kendali penuh atas layananmu.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Direct Access' : 'Akses Langsung',
            'bridge_quote' => $isEn ? 'Simple, secure sign-in with zero clutter.' : 'Masuk cepat dan aman tanpa kerumitan.',
            'epi_kicker' => $isEn ? 'Part of the Story' : 'Bagian dari Cerita',
            'epi_title' => $isEn ? 'Every great host turns a trip into a story guests remember.' : 'Setiap pemilik yang ramah mengubah kunjungan biasa menjadi kenangan tak terlupakan.',
            'epi_sub' => $isEn ? 'Need help? Reach our team anytime via the contact page.' : 'Butuh bantuan? Tim kami siap membantu lewat halaman kontak.',
            'cta_label' => $isEn ? 'Explore VIST →' : 'Jelajahi VIST →',
            'cta_href' => '/',
            'image' => '/assets/hero-story/frame-35.webp',
            'mood_start' => 'dawn',
            'mood_end' => 'twilight',
        ],
        'newsletter' => [
            'kicker' => $isEn ? 'VIST Dispatch · Curated Travel Notes' : 'Surat Perjalanan VIST · Catatan Terkurasi',
            'title' => $isEn ? 'Quiet travel inspiration delivered right when you need a break.' : 'Inspirasi perjalanan tenang, dikirim tepat saat kamu butuh jeda.',
            'sub' => $isEn ? 'Curated destinations, seasonal promos, and authentic local crafts without spam.' : 'Destinasi terkurasi, promo musiman, dan karya lokal asli tanpa spam.',
            'bridge_num' => '02',
            'bridge_kicker' => $isEn ? 'Curated Notes' : 'Catatan Pilihan',
            'bridge_quote' => $isEn ? 'Read at your own pace, unsubscribe anytime in one click.' : 'Baca dengan santai, berhenti kapan saja cukup satu klik.',
            'epi_kicker' => $isEn ? 'See You in Your Inbox' : 'Sampai Jumpa di Kotak Masuk',
            'epi_title' => $isEn ? 'Let your next Indonesian journey start with a warm note.' : 'Biarkan perjalanan Indonesiamu berikutnya dimulai dari sebuah catatan hangat.',
            'epi_sub' => $isEn ? 'Explore today’s destinations and official partner deals.' : 'Jelajahi destinasi dan promo partner resmi hari ini.',
            'cta_label' => $isEn ? 'Back to VIST →' : 'Kembali ke VIST →',
            'cta_href' => '/',
            'image' => '/assets/hero-story/frame-17.webp',
            'mood_start' => 'dawn',
            'mood_end' => 'golden',
        ],
    ];

    return $map[$menuKey] ?? $map['city'];
}

function vist_render_menu_story_intro(string $menuKey, string $lang = 'id', array $ctx = []): string {
    $d = vist_menu_story_catalog($menuKey, $lang, $ctx);
    $vidKey = vist_menu_video_key($menuKey, $ctx);
    $sp = vist_story_video_spec($vidKey);
    $poster = $sp['base'] . '00.webp';
    $cls = 'vist-menu-story-intro vist-video-stage is-menu-intro' . (!empty($sp['portrait']) ? ' is-portrait' : '');

    $html = '<section class="' . $cls . '" data-menu-story="1" data-story-video="' . e($vidKey) . '" data-frame-count="' . (int)$sp['count'] . '" data-frame-base="' . e($sp['base']) . '" data-story-mood-start="' . e($d['mood_start']) . '" data-story-mood-end="' . e($d['mood_end']) . '" aria-label="' . e($d['kicker']) . '">';
    $html .= '<div class="vist-video-sticky">';
    $html .= '<div class="vist-video-frame">';
    $html .= '<img class="vist-video-poster" src="' . e($poster) . '" alt="' . e($d['title']) . '" width="' . (int)$sp['w'] . '" height="' . (int)$sp['h'] . '" fetchpriority="high" decoding="async">';
    $html .= '<canvas class="vist-video-canvas" width="' . (int)$sp['w'] . '" height="' . (int)$sp['h'] . '" aria-hidden="true"></canvas>';
    $html .= '<div class="vist-video-scrim" aria-hidden="true"></div>';
    $html .= '<div class="vist-video-topbar">';
    $html .= '<span class="vist-video-pill">' . e($d['kicker']) . '</span>';
    $html .= '</div>';
    $html .= '<div class="vist-video-beat is-active" data-video-beat="0">';
    $html .= '<h2 class="vist-video-title">' . e($d['title']) . '</h2>';
    $html .= '<p class="vist-video-sub">' . e($d['sub']) . '</p>';
    $html .= '</div>';
    $html .= '<div class="vist-video-beat" data-video-beat="1">';
    $html .= '<span class="vist-video-kicker">' . e($d['bridge_num'] . ' · ' . $d['bridge_kicker']) . '</span>';
    $html .= '<h2 class="vist-video-title">' . e($d['bridge_quote']) . '</h2>';
    $html .= '</div>';
    $html .= '<div class="vist-video-progress" aria-hidden="true"><span class="vist-video-progress-bar"></span></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</section>';
    $html .= vist_render_story_bridge($d['bridge_num'], $d['bridge_kicker'], $d['bridge_kicker'], $d['bridge_quote'], $d['bridge_quote'], $d['mood_start'], $lang, false);
    return $html;
}

function vist_render_menu_story_outro(string $menuKey, string $lang = 'id', array $ctx = []): string {
    $d = vist_menu_story_catalog($menuKey, $lang, $ctx);
    $isEn = ($lang === 'en');
    $b1 = $isEn
        ? '"Own a stay, venue, or local shop? List it free on VIST so travelers find you directly."'
        : '"Punya kos, penginapan, arena, atau usaha lokal? Pasang iklan gratis di VIST tanpa perantara."';
    $cta2 = $isEn ? 'List Free on VIST' : 'Pasang Iklan Gratis';

    $html = '<section class="vist-story-epilogue vist-outro-video" id="vistStoryEpilogue" data-story-epilogue="1" data-story-video="outro" data-frame-count="24" data-frame-base="/assets/story-videos/outro/frame-" data-story-mood="' . e($d['mood_end']) . '" aria-labelledby="vistMenuEpilogueTitle">';
    $html .= '<div class="vist-outro-sticky">';
    $html .= '<div class="vist-outro-portrait">';
    $html .= '<img class="vist-video-poster" src="/assets/story-videos/outro/frame-00.webp" alt="' . e($d['epi_kicker']) . '" loading="lazy" decoding="async" width="420" height="746">';
    $html .= '<canvas class="vist-video-canvas" width="420" height="746" aria-hidden="true"></canvas>';
    $html .= '</div>';
    $html .= '<div class="vist-epilogue-body">';
    $html .= '<span class="vist-epilogue-kicker">' . e($d['epi_kicker']) . '</span>';
    $html .= '<div class="vist-video-beat is-active" data-video-beat="0"><h2 class="vist-epilogue-title" id="vistMenuEpilogueTitle">' . e($d['epi_title']) . '</h2></div>';
    $html .= '<div class="vist-video-beat" data-video-beat="1"><h2 class="vist-epilogue-title">' . e($b1) . '</h2></div>';
    $html .= '<p class="vist-epilogue-sub">' . e($d['epi_sub']) . '</p>';
    $html .= '<div class="vist-epilogue-actions">';
    $html .= '<a class="vist-epilogue-btn-primary" href="' . e($d['cta_href']) . '">' . e($d['cta_label']) . '</a>';
    $html .= '<a class="vist-epilogue-btn-ghost" href="/daftar">' . e($cta2) . '</a>';
    $html .= '</div>';
    $html .= '<div class="vist-video-progress vist-outro-progress" aria-hidden="true"><span class="vist-video-progress-bar"></span></div>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</section>';
    return $html;
}
