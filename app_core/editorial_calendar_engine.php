<?php
declare(strict_types=1);

function editorial_now_wib(): DateTimeImmutable {
    try {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    } catch (Throwable $e) {
        return new DateTimeImmutable('now');
    }
}

function editorial_active_calendar_moment(?DateTimeImmutable $now = null): array {
    $dt = $now ?? editorial_now_wib();
    $month = (int)$dt->format('n');
    $day = (int)$dt->format('j');
    $year = (int)$dt->format('Y');
    $dow = (int)$dt->format('N');

    if (($month === 12 && $day >= 28) || ($month === 1 && $day <= 7)) {
        $targetYear = ($month === 12) ? ($year + 1) : $year;
        return [
            'moment_key' => 'new_year',
            'is_major_holiday' => true,
            'target_year' => $targetYear,
            'moment_label_id' => 'Tahun Baru ' . $targetYear,
            'moment_label_en' => 'New Year ' . $targetYear,
            'seasonal_brief' => 'Puncak pergantian tahun dan libur awal Tahun Baru ' . $targetYear . ' di Indonesia. Pembaca sedang berada di antara arus liburan keluarga, arus balik dari destinasi wisata, evaluasi hunian (pindah kos atau apartemen di awal tahun), pencarian oleh-oleh daerah, penyewaan kendaraan, serta resolusi hidup sehat dan penataan ulang rumah pascalibur.',
            'reader_mindset' => 'Reflektif, praktis, ingin memulai tahun baru dengan keputusan perjalanan, hunian, dan kebiasaan harian yang lebih tenang dan terencana.',
            'curated_trends' => [
                [
                    'keyword' => 'Libur Tahun Baru ' . $targetYear . ' & Arus Balik Wisata Nusantara',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Pola perjalanan wisata domestik, homestay lokal, dan arus balik libur Tahun Baru ' . $targetYear . ' di Indonesia',
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'wisata',
                ],
                [
                    'keyword' => 'Resolusi Hunian ' . $targetYear . ': Strategi Pindah Kos & Apartemen Awal Tahun',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Gelombang survei kos, apartemen bulanan, dan hunian kerja baru di kota-kota besar Indonesia awal ' . $targetYear,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'hunian',
                ],
                [
                    'keyword' => 'Road Trip Awal Tahun ' . $targetYear . ' & Panduan Rental Kendaraan Aman',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Lonjakan permintaan sewa mobil keluarga dan motor wisata selama pekan libur Tahun Baru ' . $targetYear,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'rental',
                ],
                [
                    'keyword' => 'Oleh-Oleh Daerah & Kuliner Lokal Buruan Wisatawan Tahun Baru ' . $targetYear,
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Sentra kuliner dan buah tangan khas Nusantara yang ramai dikunjungi pelancong awal tahun ' . $targetYear,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'kuliner',
                ],
                [
                    'keyword' => 'Tren Olahraga Urban Awal Tahun ' . $targetYear . ': Padel, Lari Pagi & Mini Soccer',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Antusiasme masyarakat urban Indonesia memulai resolusi kebugaran di lapangan padel, futsal, dan ruang olahraga kota pada ' . $targetYear,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'olahraga',
                ],
                [
                    'keyword' => 'Ritual Reset Rumah & Perawatan Pakaian Pascaliburan Tahun Baru ' . $targetYear,
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Lonjakan kebutuhan laundry kiloan, cuci sepatu, dan perawatan kain setelah perjalanan libur Tahun Baru ' . $targetYear,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'laundry',
                ],
            ],
        ];
    }

    if ($month === 12 && $day >= 18 && $day <= 27) {
        return [
            'moment_key' => 'nataru',
            'is_major_holiday' => true,
            'target_year' => $year,
            'moment_label_id' => 'Libur Natal & Akhir Tahun ' . $year,
            'moment_label_en' => 'Christmas & Year-End Holidays ' . $year,
            'seasonal_brief' => 'Puncak libur Natal dan akhir tahun (Nataru) di Indonesia. Fokus pembaca ada pada ketersediaan homestay dan penginapan keluarga, sewa kendaraan jarak jauh, sentra oleh-oleh, serta rencana perjalanan anti-macet.',
            'reader_mindset' => 'Antusias merencanakan liburan bersama keluarga sambil menjaga anggaran dan kenyamanan di tengah musim ramai.',
            'curated_trends' => [
                [
                    'keyword' => 'Persiapan Libur Natal & Akhir Tahun ' . $year . ': Memilih Penginapan Nyaman',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Lonjakan okupansi homestay, vila, dan penginapan keluarga jelang Natal dan akhir tahun ' . $year,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'wisata',
                ],
                [
                    'keyword' => 'Sewa Mobil Libur Akhir Tahun ' . $year . ' & Rute Wisata Keluarga',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Strategi reservasi rental kendaraan dan rute alternatif menghadapi kepadatan Nataru ' . $year,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'rental',
                ],
            ],
        ];
    }

    if (($month === 1 && $day >= 20) || ($month === 2 && $day <= 15)) {
        return [
            'moment_key' => 'imlek_rainy',
            'is_major_holiday' => true,
            'target_year' => $year,
            'moment_label_id' => 'Musim Imlek & Libur Awal Tahun ' . $year,
            'moment_label_en' => 'Lunar New Year & Early Year Season ' . $year,
            'seasonal_brief' => 'Periode libur Tahun Baru Imlek dan puncak musim hujan di berbagai kota Indonesia. Pembaca mencari wisata kuliner pecinan, staycation indoor yang hangat, penginapan strategis, serta layanan laundry pengering cepat.',
            'reader_mindset' => 'Mencari kehangatan kuliner keluarga, perjalanan singkat yang aman dari hujan, dan efisiensi urusan rumah tangga.',
            'curated_trends' => [
                [
                    'keyword' => 'Wisata Kuliner & Kawasan Pecinan Indonesia Saat Libur Imlek ' . $year,
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Daya tarik wisata sejarah, kuliner legendaris, dan oleh-oleh khas perayaan Imlek di berbagai kota Nusantara',
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'kuliner',
                ],
                [
                    'keyword' => 'Bertahan Nyaman di Puncak Musim Hujan: Hunian, Mobilitas & Laundry',
                    'traffic' => 'Momen Musiman',
                    'news_title' => 'Adaptasi warga urban dan pelancong menghadapi intensitas hujan tinggi pada awal ' . $year,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'laundry',
                ],
            ],
        ];
    }

    if ($month === 3 || ($month === 4 && $day <= 20)) {
        return [
            'moment_key' => 'ramadan_mudik',
            'is_major_holiday' => true,
            'target_year' => $year,
            'moment_label_id' => 'Musim Ramadan & Mudik ' . $year,
            'moment_label_en' => 'Ramadan & Homecoming Season ' . $year,
            'seasonal_brief' => 'Periode Ramadan, persiapan mudik, dan libur Lebaran di Indonesia. Pembaca sangat memperhatikan rental mobil mudik, penginapan transit lintas kota, pusat oleh-oleh kampung halaman, dan perawatan rumah atau kos yang ditinggal mudik.',
            'reader_mindset' => 'Hangat, fokus pada silaturahmi keluarga, keamanan perjalanan jauh, dan perencanaan waktu yang cermat.',
            'curated_trends' => [
                [
                    'keyword' => 'Persiapan Mudik & Wisata Lebaran ' . $year . ': Rute, Transit & Rental Mobil',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Dinamika perjalanan mudik keluarga, penginapan transit, dan penyewaan kendaraan lintas kota di Indonesia',
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'rental',
                ],
                [
                    'keyword' => 'Peta Oleh-Oleh Kampung Halaman & Kuliner Ramadan Nusantara ' . $year,
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Ragam buah tangan khas daerah yang selalu menjadi bagian tak terpisahkan dari tradisi mudik Indonesia',
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'kuliner',
                ],
            ],
        ];
    }

    if ($month === 6 || $month === 7) {
        return [
            'moment_key' => 'maba_holiday',
            'is_major_holiday' => true,
            'target_year' => $year,
            'moment_label_id' => 'Libur Sekolah & Musim Mahasiswa Baru ' . $year,
            'moment_label_en' => 'School Break & New Student Season ' . $year,
            'seasonal_brief' => 'Puncak libur kenaikan kelas sekaligus gelombang pencarian kos dan apartemen bagi mahasiswa baru di kota pelajar seperti Yogyakarta, Bandung, Malang, Semarang, Surabaya, dan Jabodetabek.',
            'reader_mindset' => 'Keluarga merencanakan liburan sekolah sekaligus orang tua dan mahasiswa baru mencari hunian aman dan dekat kampus.',
            'curated_trends' => [
                [
                    'keyword' => 'Musim Mahasiswa Baru ' . $year . ': Memilih Kos & Apartemen Aman Dekat Kampus',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Lonjakan pencarian hunian mahasiswa baru dan panduan mengecek fasilitas kos secara objektif',
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'hunian',
                ],
                [
                    'keyword' => 'Libur Sekolah ' . $year . ': Wisata Edukasi Keluarga & Homestay Ramah Anak',
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Destinasi liburan keluarga dan homestay lokal favorit selama masa libur kenaikan kelas di Indonesia',
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'wisata',
                ],
            ],
        ];
    }

    if ($month === 8 && $day <= 25) {
        return [
            'moment_key' => 'independence_day',
            'is_major_holiday' => true,
            'target_year' => $year,
            'moment_label_id' => 'Bulan Kemerdekaan RI ' . $year,
            'moment_label_en' => 'Indonesia Independence Month ' . $year,
            'seasonal_brief' => 'Semarak HUT Kemerdekaan RI di bulan Agustus. Pembaca tertarik pada wisata sejarah Nusantara, perjalanan lintas kota di musim kemarau yang cerah, kuliner legendaris, dan olahraga komunitas.',
            'reader_mindset' => 'Bangga pada kekayaan lokal, senang mengeksplorasi destinasi budaya dan alam di cuaca kemarau yang bersahabat.',
            'curated_trends' => [
                [
                    'keyword' => 'Jelajah Wisata Sejarah & Budaya Nusantara di Bulan Kemerdekaan ' . $year,
                    'traffic' => 'Momen Nasional',
                    'news_title' => 'Menyusuri jejak sejarah, kota tua, dan penginapan lokal Indonesia pada semarak Agustus ' . $year,
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'wisata',
                ],
            ],
        ];
    }

    if ($month === 10 || ($month === 11 && $day <= 15)) {
        return [
            'moment_key' => 'batik_autumn',
            'is_major_holiday' => false,
            'target_year' => $year,
            'moment_label_id' => 'Musim Festival Budaya & Batik Nusantara ' . $year,
            'moment_label_en' => 'Indonesian Cultural & Batik Festival Season ' . $year,
            'seasonal_brief' => 'Bulan Hari Batik Nasional dan rangkaian festival seni budaya di Jawa, Bali, dan Sumatra. Pembaca menggemari wisata kriya, sentra batik dan oleh-oleh autentik, serta persiapan liburan akhir tahun.',
            'reader_mindset' => 'Apresiatif terhadap budaya lokal, mencari pengalaman wisata autentik yang lebih tenang sebelum puncak akhir tahun.',
            'curated_trends' => [
                [
                    'keyword' => 'Wisata Sentra Batik & Oleh-Oleh Kriya Nusantara ' . $year,
                    'traffic' => 'Momen Budaya',
                    'news_title' => 'Mengenal ekosistem perajin batik, desa wisata, dan buah tangan autentik di berbagai daerah Indonesia',
                    'news_source' => 'Kalender Redaksi VIST',
                    'preferred_category' => 'kuliner',
                ],
            ],
        ];
    }

    if ($dow >= 5) {
        return [
            'moment_key' => 'weekend_escape',
            'is_major_holiday' => false,
            'target_year' => $year,
            'moment_label_id' => 'Akhir Pekan Nusantara',
            'moment_label_en' => 'Indonesian Weekend Escape',
            'seasonal_brief' => 'Menjelang dan selama akhir pekan di Indonesia. Pembaca aktif mencari ide staycation singkat, lapangan olahraga urban untuk mabar akhir pekan, kuliner daerah, dan rental kendaraan harian.',
            'reader_mindset' => 'Ingin melepas penat dari rutinitas kerja dengan perjalanan singkat atau aktivitas sosial yang menyegarkan.',
            'curated_trends' => [],
        ];
    }

    return [
        'moment_key' => 'regular_weekday',
        'is_major_holiday' => false,
        'target_year' => $year,
        'moment_label_id' => 'Ritme Urban & Wisata Indonesia ' . $year,
        'moment_label_en' => 'Indonesia Urban Living & Travel ' . $year,
        'seasonal_brief' => 'Hari kerja aktif di kota-kota Indonesia. Pembaca membutuhkan wawasan mendalam tentang efisiensi hunian kos/apartemen, perencanaan perjalanan mendatang, kuliner lokal, olahraga sepulang kerja, dan layanan laundry harian.',
        'reader_mindset' => 'Pragmatis, analitis, mencari bacaan bermutu yang membantu mengambil keputusan nyata sehari-hari.',
        'curated_trends' => [],
    ];
}

function editorial_new_year_flagship_seed(int $year): array {
    $slug = 'tahun-baru-' . $year . '-ritme-perjalanan-hunian-indonesia';

    $bodyId = <<<TXT
Pagi tanggal 1 Januari {$year} di banyak kota Indonesia selalu memiliki suasana yang ganjil sekaligus menenangkan. Jalan protokol yang beberapa jam sebelumnya padat oleh suara terompet dan iring-iringan kendaraan mendadak lengang, menyisakan bau hujan tipis di aspal, kepulan uap soto dari warung yang buka lebih awal, dan deretan koper di lobi penginapan yang bersiap pulang. Di balik euforia pergantian angka di kalender, awal tahun sebenarnya adalah cermin paling jujur tentang bagaimana masyarakat kita memperlakukan waktu luang, ruang tinggal, dan ritme keseharian.

Selama bertahun-tahun, pergantian tahun identik dengan satu pola yang seragam: berburu keramaian kembang api di titik pusat kota, mengantre berjam-jam di jalur wisata populer, lalu pulang dalam keadaan lebih lelah daripada sebelum berangkat. Namun memasuki {$year}, pergeseran sikap mulai terasa nyata. Banyak pelancong domestik, pekerja muda, hingga keluarga urban kini menilai ulang arti kata "liburan" dan "memulai dari awal". Alih-alih mengejar keramaian yang menguras energi, mereka memilih pengalaman yang lebih tenang, fungsional, dan dekat dengan keseharian warga setempat.

## Pergeseran dari Wisata Keramaian ke Perjalanan yang Lebih Tenang

Jika kita mengamati arus wisatawan domestik pada pergantian tahun kali ini, kecenderungan memilih hunian berbasis komunitas semakin menguat. Banyak keluarga dari Jakarta, Surabaya, maupun Medan tidak lagi memusatkan seluruh anggaran mereka pada satu malam di hotel berbintang di tengah kemacetan. Mereka mulai melirik homestay dan penginapan lokal di pinggiran Yogyakarta, lereng Bandung utara, kawasan sejuk Malang, atau desa wisata di Bali yang menawarkan halaman terbuka, dapur bersama, dan ruang bercengkerama tanpa jadwal yang terburu-buru.

Perubahan ini bukan sekadar soal menghemat biaya akomodasi. Ada kesadaran baru bahwa kualitas perjalanan diukur dari seberapa jernih pikiran kita saat kembali bekerja, bukan dari berapa banyak titik foto yang berhasil disinggahi dalam tiga hari. Memilih penginapan yang dikelola langsung oleh pemilik lokal juga menghadirkan percakapan yang jauh lebih hangat: tuan rumah tahu jam berapa pasar pagi mulai ramai, warung mana yang tetap mempertahankan resep lama, serta jalur tikus mana yang aman dilalui saat jalur utama padat oleh arus balik awal tahun.

> Liburan awal tahun yang paling berkesan jarang lahir dari jadwal yang penuh sesak. Ia justru muncul ketika kita memberi ruang bagi pagi yang lambat, kopi hangat di teras penginapan, dan obrolan tanpa tergesa.

## Awal Tahun sebagai Momentum Evaluasi Kos dan Hunian Kerja

Di luar sektor pariwisata, pekan pertama Januari {$year} selalu memicu gelombang pergerakan senyap di pasar hunian jangka panjang. Bagi pekerja rantau, profesional muda, dan mahasiswa tingkat lanjut, pergantian tahun sering kali berbarengan dengan pembaruan kontrak kerja, penempatan kantor baru, atau sekadar tekad untuk tinggal di lingkungan yang lebih sehat. Tidak sedikit penghuni kos yang baru menyadari di penghujung Desember bahwa kamar yang selama ini mereka tempati terlalu lembap, sirkulasi udaranya buruk, atau jarak tempuhnya terlalu menyita dua jam setiap hari di jalan.

Memilih kos atau apartemen di awal tahun menuntut ketelitian yang berbeda dibandingkan musim mahasiswa baru di pertengahan tahun. Ketersediaan unit umumnya lebih longgar pada Januari, sehingga calon penyewa memiliki posisi tawar yang lebih baik untuk membandingkan detail mendasar: apakah tagihan listrik sudah transparan menggunakan token mandiri, bagaimana kualitas tekanan air pada jam sibuk pagi hari, serta apakah aturan tamu dan jam malam benar-benar jelas sejak awal. Keputusan hunian yang matang di bulan Januari akan langsung memengaruhi kualitas tidur, fokus kerja, dan ketenangan finansial selama dua belas bulan ke depan.

## Menata Ulang Mobilitas, Oleh-Oleh, dan Arus Balik Tanpa Panik

Salah satu ujian klasik setiap awal tahun di Indonesia adalah arus balik liburan yang sering bertemu dengan cuaca musim hujan. Pelancong yang menggunakan jasa rental kendaraan, baik mobil keluarga untuk perjalanan lintas kota maupun motor harian di destinasi wisata, kini dituntut lebih disiplin memeriksa kondisi fisik armada sebelum meninggalkan garasi penyedia. Cek sederhana pada ketebalan ban, fungsi wiper, lampu kabut, serta kejelasan ketentuan denda keterlambatan dan batas wilayah pemakaian jauh lebih menentukan ketenangan perjalanan dibandingkan sekadar mengejar tarif sewa paling murah.

Hal serupa berlaku pada tradisi membawa oleh-oleh sebelum pulang ke kota asal. Sentra buah tangan legendaris biasanya memuncak kepadatannya pada tanggal 1 dan 2 Januari siang. Pembeli yang lebih berpengalaman mulai mengubah kebiasaan dengan berbelanja langsung di rumah produksi UMKM lokal atau toko oleh-oleh di jalur pinggir kota sehari lebih awal. Selain menghindari antrean panjang, membeli langsung dari perajin lokal membantu perputaran ekonomi daerah tetap merata dan memastikan produk pangan yang dibawa pulang berada dalam kondisi paling segar.

## Kebiasaan Baru: Olahraga Urban dan Ritual Reset Pascalibur

Begitu koper selesai dibongkar di rumah atau kamar kos, tantangan pertama memasuki minggu kerja perdana {$year} adalah mengembalikan keteraturan. Di banyak kota besar Indonesia, resolusi kesehatan awal tahun kini tidak lagi berhenti pada niat berolahraga sendirian. Ekosistem olahraga urban tumbuh pesat menjadi ruang sosial baru: komunitas lari pagi akhir pekan, penyewaan lapangan padel dan badminton bersama rekan kerja, hingga jadwal rutin mini soccer yang dipesan jauh-jauh hari agar konsistensi tetap terjaga sampai bulan-bulan berikutnya.

Pada saat yang sama, tumpukan pakaian liburan, jaket basah terkena hujan perjalanan, dan sepatu yang kotor selepas menyusuri rute wisata sering kali menjadi penghambat semangat di hari pertama masuk kantor. Di sinilah peran layanan harian seperti laundry kiloan yang rapi, cuci sepatu profesional, dan perawatan kain khusus menjadi penyelamat waktu yang nyata. Menyerahkan cucian berat kepada penyedia layanan yang terpercaya di sekitar tempat tinggal membuat akhir pekan pertama tahun baru benar-benar bisa digunakan untuk beristirahat dan menata agenda, bukan habis di depan mesin cuci yang kewalahan oleh cucian lembap musim hujan.

> Memulai tahun baru dengan baik tidak selalu membutuhkan perubahan besar yang dramatis. Sering kali cukup dimulai dari kamar yang lega, perjalanan yang lebih sadar, dan kebiasaan kecil yang sanggup kita rawat hingga Desember nanti.

## Menyambut {$year} dengan Pilihan yang Lebih Sadar

Pada akhirnya, Tahun Baru {$year} bukan perlombaan untuk langsung menjadi versi paling sempurna dalam semalam. Ia adalah kesempatan untuk mengambil keputusan sehari-hari dengan kepala yang lebih dingin: memilih destinasi wisata yang menghargai ritme alam dan warga lokal, menempati kos atau apartemen yang benar-benar mendukung kesehatan mental, berkendara dengan aman, menjaga tubuh tetap aktif lewat komunitas olahraga, serta memanfaatkan layanan sekitar secara bijak. Dengan cara pandang seperti itu, setiap perjalanan dan ruang tinggal yang kita pilih di Indonesia sepanjang {$year} akan terasa jauh lebih bermakna.
TXT;

    $bodyEn = <<<TXT
The morning of January 1, {$year} across Indonesian cities carries a quiet contrast. Main avenues that echoed with fireworks and traffic just hours earlier suddenly turn calm, leaving the scent of light rain on asphalt, warm soup steaming from early neighborhood stalls, and suitcases lined up in guesthouse lobbies ready for the journey home. Beneath the celebration of a new calendar year, early January is often the most honest mirror of how people treat their leisure, their living spaces, and their daily routines.

For years, New Year's Eve followed a predictable script: chasing crowded fireworks displays in city centers, waiting in long lines along popular tourist corridors, and returning home more exhausted than before leaving. Entering {$year}, however, a visible shift is underway. Domestic travelers, young professionals, and urban families are rethinking what rest and fresh starts actually mean. Rather than chasing high-stress crowds, more people are choosing calmer, more functional experiences rooted in local hospitality.

## Moving From Crowded Spectacles to Slower Travel

Across Indonesia's holiday corridors this season, community-based stays continue to gain quiet momentum. Families traveling from Jakarta, Surabaya, or Medan are increasingly looking beyond packed downtown hotels toward locally hosted homestays and guesthouses on the edges of Yogyakarta, northern Bandung, Malang, or Bali's quieter villages. Open courtyards, shared kitchens, and unhurried mornings allow families to reconnect without watching the clock.

This shift goes deeper than budget discipline. Travelers increasingly measure a trip by how restored they feel when returning to work rather than how many landmarks they squeezed into seventy-two hours. Staying with local hosts also opens practical insights that no generic brochure offers: which morning market opens first, which family eatery still uses heritage recipes, and which back roads stay clear during peak New Year return traffic.

> The most memorable New Year trips rarely come from packed itineraries. They happen when we leave room for slow mornings, warm coffee on a quiet porch, and unhurried conversations.

## Early January as a Reset for Boarding Houses and Urban Living

Beyond tourism, the first week of January {$year} triggers a quieter wave across Indonesia's long-term rental market. For commuters, remote workers, and university students, the turn of the year often aligns with new job placements or a simple decision to move into a healthier environment. Many tenants realize at the end of December that their current room lacks proper ventilation, feels damp during rainy season, or costs two hours of daily traffic.

House-hunting in January offers distinct advantages over the mid-year student rush. Vacancy rates are slightly wider, giving renters room to inspect fundamentals carefully: transparent prepaid electricity meters, reliable morning water pressure, and clearly stated house rules. A thoughtful housing choice in January directly shapes sleep quality, work focus, and financial calm for the next twelve months.

## Navigating Return Traffic, Local Souvenirs, and Daily Resets

Return travel during Indonesia's rainy season rewards preparation. Travelers renting family cars or scooters during the New Year week benefit from checking tire tread, windshield wipers, fog lights, and clear rental terms before leaving the depot rather than choosing purely on the lowest daily rate. Likewise, buying regional souvenirs a day early directly from local artisan workshops avoids peak afternoon queues while keeping regional economies thriving.

Once bags are unpacked, regaining rhythm for the first workweek of {$year} often comes down to small practical habits. Urban sports communities, from weekend running clubs to padel, badminton, and mini soccer groups, turn fitness resolutions into sustainable social routines. Meanwhile, reliable neighborhood laundry and shoe-care services take the burden off post-trip rainy-season chores so the first weekend of the year can genuinely be spent resting and planning ahead.

> Starting a new year well rarely requires dramatic overnight transformation. It often begins with a healthier room, calmer travel choices, and small routines we can still sustain when December returns.

## Welcoming {$year} With More Intentional Choices

Ultimately, New Year {$year} is not a race to achieve perfection overnight. It is an invitation to make everyday decisions with greater clarity: choosing destinations that respect local communities, living in spaces that genuinely support well-being, traveling safely, staying active with friends, and relying on trusted neighborhood services. With that mindset, every journey and stay across Indonesia in {$year} becomes far more rewarding.
TXT;

    return [
        'slug' => $slug,
        'trend_keyword' => 'Tahun Baru ' . $year,
        'trend_traffic' => 'Edisi Tahun Baru',
        'trend_source_ref' => 'Google Trends ID · Edisi Tahun Baru ' . $year,
        'category_tag' => 'wisata',
        'title_id' => 'Tahun Baru ' . $year . ': Membaca Ulang Ritme Perjalanan, Hunian, dan Cara Kita Menikmati Indonesia',
        'title_en' => 'New Year ' . $year . ': Rethinking How We Travel, Live, and Experience Indonesia',
        'excerpt_id' => 'Refleksi awal Tahun Baru ' . $year . ' tentang pergeseran liburan yang lebih tenang, momentum evaluasi kos dan apartemen, arus balik aman, hingga kebiasaan olahraga urban.',
        'excerpt_en' => 'A New Year ' . $year . ' reflection on calmer domestic travel, early-year housing resets, safe return journeys, local souvenirs, and sustainable urban habits across Indonesia.',
        'body_id' => trim($bodyId),
        'body_en' => trim($bodyEn),
        'cover_image' => '/assets/artikel-tahun-baru-fireworks.webp',
    ];
}

function editorial_sync_seasonal_flagship(PDO $pdo): void {
    try {
        $nowWib = editorial_now_wib();
        $moment = editorial_active_calendar_moment($nowWib);
        if (($moment['moment_key'] ?? '') !== 'new_year') {
            return;
        }
        $targetYear = (int)($moment['target_year'] ?? (int)$nowWib->format('Y'));
        $flagKey = 'editorial_flagship_new_year_v2_' . $targetYear;
        if (function_exists('cms_get_setting') && cms_get_setting($pdo, $flagKey, '0') === '1') {
            return;
        }

        $seed = editorial_new_year_flagship_seed($targetYear);
        $readMin = function_exists('editorial_calc_read_minutes')
            ? editorial_calc_read_minutes((string)$seed['body_id'])
            : 6;
        $nowStr = $nowWib->format('Y-m-d H:i:s');

        $chk = $pdo->prepare('SELECT id FROM vist_editorial_articles WHERE slug = ? LIMIT 1');
        $chk->execute([$seed['slug']]);
        if ($chk->fetch()) {
            $upd = $pdo->prepare(
                "UPDATE vist_editorial_articles
                 SET trend_keyword = ?, trend_traffic = ?, trend_source_ref = ?, title_id = ?, title_en = ?, excerpt_id = ?, excerpt_en = ?, body_id = ?, body_en = ?, cover_image = ?, read_minutes = ?, updated_at = ?
                 WHERE slug = ?"
            );
            $upd->execute([
                $seed['trend_keyword'], $seed['trend_traffic'], $seed['trend_source_ref'],
                $seed['title_id'], $seed['title_en'], $seed['excerpt_id'], $seed['excerpt_en'],
                $seed['body_id'], $seed['body_en'], $seed['cover_image'], $readMin, $nowStr, $seed['slug'],
            ]);
        } else {
            $ins = $pdo->prepare(
                "INSERT IGNORE INTO vist_editorial_articles
                (slug, trend_keyword, trend_traffic, trend_source_ref, category_tag, title_id, title_en, excerpt_id, excerpt_en, body_id, body_en, cover_image, read_minutes, model_used, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'redaksi-vist-seasonal', 'published', ?, ?)"
            );
            $ins->execute([
                $seed['slug'], $seed['trend_keyword'], $seed['trend_traffic'], $seed['trend_source_ref'],
                $seed['category_tag'], $seed['title_id'], $seed['title_en'], $seed['excerpt_id'], $seed['excerpt_en'],
                $seed['body_id'], $seed['body_en'], $seed['cover_image'], $readMin, $nowStr, $nowStr,
            ]);
        }

        if (function_exists('cms_set_setting')) {
            cms_set_setting($pdo, $flagKey, '1');
        }
    } catch (Throwable $e) {
    }
}
