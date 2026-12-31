<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/cms.php';
require_once __DIR__ . '/affiliates.php';

function editorial_safe_substr(string $str, int $len): string {
    return function_exists('mb_substr') ? mb_substr($str, 0, $len, 'UTF-8') : substr($str, 0, $len);
}

function ensure_editorial_articles_table(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS vist_editorial_articles (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(180) NOT NULL UNIQUE,
                trend_keyword VARCHAR(140) NOT NULL DEFAULT '',
                trend_traffic VARCHAR(40) NOT NULL DEFAULT '',
                trend_source_ref VARCHAR(255) NOT NULL DEFAULT 'Redaksi VIST',
                title_id VARCHAR(200) NOT NULL,
                title_en VARCHAR(200) NOT NULL DEFAULT '',
                excerpt_id VARCHAR(320) NOT NULL DEFAULT '',
                excerpt_en VARCHAR(320) NOT NULL DEFAULT '',
                body_id MEDIUMTEXT NOT NULL,
                body_en MEDIUMTEXT NOT NULL,
                category_tag VARCHAR(40) NOT NULL DEFAULT 'wisata',
                read_minutes TINYINT UNSIGNED NOT NULL DEFAULT 3,
                cover_image VARCHAR(255) NOT NULL DEFAULT '/assets/dest/yogyakarta.webp',
                model_used VARCHAR(80) NOT NULL DEFAULT 'gemini-editorial',
                status ENUM('published','draft') NOT NULL DEFAULT 'published',
                views INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_editorial_status_date (status, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM vist_editorial_articles")->fetchColumn();
        if ($cnt === 0) {
            editorial_seed_initial_articles($pdo);
        }
        $ready = true;
    } catch (Throwable $e) {
    }
}

function editorial_seed_initial_articles(PDO $pdo): void {
    $seeds = [
        [
            'slug' => 'panduan-liburan-hemat-desa-wisata-yogyakarta-dan-bali',
            'trend_keyword' => 'Desa Wisata Yogyakarta dan Bali',
            'trend_traffic' => '12.500+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'wisata',
            'title_id' => 'Panduan Liburan Hemat ke Desa Wisata Yogyakarta dan Bali Tanpa Mengorbankan Kenyamanan',
            'title_en' => 'Budget-Friendly Guide to Tourism Villages in Yogyakarta and Bali Without Sacrificing Comfort',
            'excerpt_id' => 'Cara memilih homestay warga yang tenang, mengatur rute kunjungan desa wisata, dan menyusun anggaran liburan akhir pekan agar tetap efisien.',
            'excerpt_en' => 'How to pick peaceful local homestays, plan village routes, and keep weekend travel budgets realistic.',
            'cover_image' => '/assets/dest/desa-wisata-pancoh-sleman.webp',
            'body_id' => "Tren perjalanan singkat di Indonesia bergeser ke arah pengalaman yang lebih lambat dan autentik. Alih-alih berpindah-pindah pusat keramaian dalam satu hari, banyak pelancong kini memilih menginap di desa wisata sekitar Sleman, Kulon Progo, atau dataran tinggi Bali untuk menikmati udara pagi, sawah, dan interaksi langsung dengan warga setempat.\n\nLangkah paling menentukan dalam menekan biaya tanpa menurunkan kualitas istirahat adalah memilih homestay yang dikelola langsung oleh pemilik lokal. Selain tarifnya lebih bersahabat dibandingkan hotel jaringan, pemilik rumah biasanya bersedia berbagi rekomendasi warung sarapan, jam sepi kunjungan wisata, hingga akses parkir yang aman.\n\nAgar perjalanan tidak habis di jalan, kelompokkan tujuan berdasarkan satu koridor wilayah per hari. Misalnya, satu hari penuh untuk kawasan lereng Merapi dan sekitarnya, lalu hari berikutnya untuk area pantai atau sentra kerajinan. Pola ini menghemat bahan bakar sekaligus memberi ruang istirahat yang cukup bagi keluarga.\n\nSebelum berangkat, pastikan Anda mengonfirmasi fasilitas dasar seperti air hangat, koneksi Wi-Fi stabil bila masih perlu bekerja, serta jam masuk penginapan melalui kontak langsung pemilik. Transparansi sejak awal menghindarkan biaya tambahan tak terduga saat tiba di lokasi.",
            'body_en' => "Short getaways across Indonesia are shifting toward slower, more authentic stays. Rather than rushing through crowded city spots in a single day, travelers increasingly stay in tourism villages around Sleman, Kulon Progo, or Bali highlands for crisp mornings and direct interaction with local communities.\n\nChoosing an owner-managed homestay is the smartest way to balance comfort and budget. Beyond fair nightly rates without intermediary fees, local hosts often share practical tips on neighborhood dining, quieter visiting hours, and safe parking.\n\nGroup your itinerary by one geographic corridor per day so you spend more time enjoying destinations instead of sitting in traffic. Confirm essentials like hot water, Wi-Fi stability, and check-in hours directly with the host before departure.",
        ],
        [
            'slug' => 'cara-cerdas-pilih-kos-dan-apartemen-dekat-kampus-kantor',
            'trend_keyword' => 'Tips Memilih Kos dan Apartemen',
            'trend_traffic' => '18.000+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'hunian',
            'title_id' => 'Cara Cerdas Memilih Kos dan Apartemen Dekat Kampus atau Kawasan Kantor',
            'title_en' => 'Smart Ways to Choose Boarding Rooms and Apartments Near Campuses or Offices',
            'excerpt_id' => 'Hal-hal penting yang sering terlewat saat survei hunian bulanan, mulai dari sirkulasi udara, pola tagihan listrik, hingga jarak tempuh di jam sibuk.',
            'excerpt_en' => 'Essential details often missed during monthly housing inspections, from airflow and utility billing to rush-hour commute times.',
            'cover_image' => '/assets/card-kos.webp',
            'body_id' => "Mencari kos atau apartemen di kota besar seperti Jakarta, Bandung, Yogyakarta, dan Surabaya sering kali terasa melelahkan karena foto iklan tidak selalu menggambarkan kondisi lingkungan sehari-hari. Survei lapangan di jam yang tepat menjadi kunci utama sebelum membayar uang muka.\n\nUsahakan datang melihat kamar pada siang hari untuk memeriksa sirkulasi udara dan pencahayaan alami, lalu sempatkan melintas di sekitar lokasi pada malam hari untuk menilai penerangan jalan serta tingkat kebisingan. Kamar yang sedikit lebih kecil namun memiliki jendela menghadap ruang terbuka jauh lebih sehat untuk ditempati jangka panjang.\n\nSelain harga sewa pokok, tanyakan rincian komponen biaya bulanan secara tertulis: apakah listrik menggunakan token prabayar atau iuran tetap, bagaimana biaya air, parkir kendaraan, serta ketentuan deposit saat masa sewa berakhir. Kejelasan ini membantu Anda menyusun anggaran bulanan dengan tenang.\n\nPerhatikan pula ekosistem pendukung dalam radius jalan kaki, seperti tempat makan bersih, minimarket, akses transportasi umum, dan layanan laundry. Hunian yang dekat dengan kebutuhan harian secara nyata menghemat waktu dan ongkos transportasi setiap bulan.",
            'body_en' => "Finding a reliable boarding room or apartment in major Indonesian cities takes more than browsing listing photos. Visiting the property at the right time of day helps reveal ventilation, natural light, neighborhood safety, and evening noise levels.\n\nClarify all recurring costs in writing before paying a deposit, including electricity billing, water fees, parking, and refund terms. Prioritize walking access to everyday essentials such as food stalls, transit stops, and laundry services to save both time and monthly expenses.",
        ],
        [
            'slug' => 'tips-buru-oleh-oleh-dan-sewa-kendaraan-saat-liburan',
            'trend_keyword' => 'Oleh-Oleh Khas Daerah',
            'trend_traffic' => '9.800+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'kuliner',
            'title_id' => 'Strategi Membeli Oleh-Oleh Khas Daerah agar Tetap Segar Sampai di Rumah',
            'title_en' => 'How to Buy Regional Indonesian Souvenirs So They Stay Fresh Until You Get Home',
            'excerpt_id' => 'Mengatur waktu belanja buah tangan, memilih kemasan vakum yang tepat, dan membedakan produk tahan lama dengan jajanan basah.',
            'excerpt_en' => 'Timing your souvenir shopping, choosing vacuum-sealed packs, and separating dry treats from perishable delicacies.',
            'cover_image' => '/assets/cat-oleholeh-bakpia.webp',
            'body_id' => "Belanja oleh-oleh sering kali dilakukan terburu-buru beberapa jam sebelum jadwal pesawat atau kereta, padahal perencanaan sederhana bisa membuat kualitas buah tangan jauh lebih terjaga. Langkah pertama adalah membedakan makanan basah berdaya tahan singkat dengan produk kering atau kemasan vakum.\n\nUntuk jajanan basah seperti bakpia basah, kue lapis, atau pempek segar, belilah di hari kepulangan dan pastikan toko menyediakan kemasan rapi yang aman masuk kabin. Sementara untuk kopi biji sangrai, keripik, abon, sambal botol, dan kain batik, Anda bisa membelinya lebih awal di hari pertama atau kedua agar tidak berdesakan.\n\nPeriksa selalu tanggal produksi, izin edar P-IRT atau BPOM, serta label halal pada kemasan. Toko oleh-oleh yang baik juga biasanya menyediakan layanan kirim paket langsung ke alamat rumah apabila bagasi Anda sudah penuh.\n\nDengan memisahkan belanja barang tahan lama dan makanan segar, perjalanan pulang terasa lebih ringan dan penerima buah tangan pun bisa menikmati cita rasa asli daerah dalam kondisi terbaik.",
            'body_en' => "Souvenir shopping works best when you separate shelf-stable goods from fresh delicacies. Pick up roasted coffee, vacuum-packed snacks, bottled sambal, and batik earlier in your trip, and save perishable pastries for departure day.\n\nAlways check production dates, food safety labels, and cabin-friendly packaging. Reputable regional shops also offer direct shipping when luggage space runs tight.",
        ],
        [
            'slug' => 'sewa-mobil-lepas-kunci-atau-dengan-supir-untuk-keluarga',
            'trend_keyword' => 'Rental Mobil Keluarga',
            'trend_traffic' => '14.200+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'rental',
            'title_id' => 'Sewa Mobil Lepas Kunci atau dengan Pengemudi: Mana Lebih Tepat untuk Liburan Keluarga?',
            'title_en' => 'Self-Drive vs. Chauffeur Car Rental: Which Fits a Family Trip Better?',
            'excerpt_id' => 'Perbandingan praktis biaya, kenyamanan, rute pegunungan, dan syarat dokumen saat menyewa kendaraan di kota wisata.',
            'excerpt_en' => 'A practical comparison of cost, comfort, mountain routes, and paperwork when renting a vehicle on vacation.',
            'cover_image' => '/assets/cat-rental-mpv-bali.webp',
            'body_id' => "Menentukan antara sewa mobil lepas kunci dan paket dengan pengemudi bergantung pada karakter rute serta komposisi rombongan. Untuk perjalanan di dalam kota dengan jalan datar dan jadwal fleksibel, opsi lepas kunci memberi privasi penuh dan biaya harian yang lebih ekonomis.\n\nSebaliknya, jika tujuan Anda mencakup jalur menanjak seperti Dieng, Bromo, Kintamani, atau Lembang bersama orang tua dan anak kecil, menyewa kendaraan bersama pengemudi lokal jauh lebih menghemat tenaga. Pengemudi yang menguasai medan juga mengetahui jalur alternatif saat akhir pekan padat.\n\nSebelum serah terima kendaraan lepas kunci, dokumentasikan kondisi bodi mobil, indikator bahan bakar, serta kelengkapan STNK dan ban cadangan. Pastikan pula aturan jam lembur dan batas wilayah pemakaian disepakati jelas sejak pemesanan.\n\nDengan memilih skema sewa yang sesuai kebutuhan rombongan, liburan keluarga berjalan lebih santai dan aman sejak keluar dari bandara atau stasiun.",
            'body_en' => "Choosing between self-drive and chauffeur-driven rentals depends on your route and travel group. Self-drive works great for flat urban routes and flexible schedules, while a local driver is far more relaxing for steep highland roads and family trips with seniors or young children.\n\nInspect vehicle condition, fuel levels, registration papers, and overtime policies clearly before handover so the entire journey stays stress-free.",
        ],
        [
            'slug' => 'panduan-memilih-lapangan-padel-dan-mini-soccer-akhir-pekan',
            'trend_keyword' => 'Olahraga Urban Padel dan Mini Soccer',
            'trend_traffic' => '16.400+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'olahraga',
            'title_id' => 'Panduan Memilih Lapangan Padel dan Mini Soccer yang Nyaman untuk Komunitas Akhir Pekan',
            'title_en' => 'How to Choose Comfortable Padel and Mini Soccer Venues for Weekend Communities',
            'excerpt_id' => 'Hal penting sebelum memesan lapangan bersama teman kantor atau komunitas, dari pencahayaan malam, permukaan lapangan, hingga fasilitas bilas.',
            'excerpt_en' => 'Key factors to check before booking courts with friends or colleagues, from evening lighting and turf quality to shower rooms.',
            'cover_image' => '/assets/sport-padel-jakarta.webp',
            'body_id' => "Olahraga komunitas seperti padel, mini soccer, badminton, dan panjat dinding kini menjadi agenda rutin pekerja urban sepulang kantor maupun akhir pekan. Namun kualitas pengalaman bermain sangat ditentukan oleh kondisi arena yang dipilih.\n\nUntuk permainan malam hari, perhatikan distribusi lampu lapangan agar tidak menyilaukan pandangan saat bola melambung. Pada lapangan padel atau mini soccer luar ruangan, cek apakah tersedia kanopi atau sistem drainase yang cepat kering saat musim hujan tiba.\n\nFasilitas pendukung seperti ruang bilas bersih, loker barang, area parkir memadai, serta opsi penyewaan raket atau rompi tim juga sangat membantu anggota baru yang belum membawa perlengkapan sendiri.\n\nAgar pembagian biaya tim transparan, sepakati jumlah pemain dan durasi sewa sejak awal minggu sebelum mengunci jadwal lapangan bersama pengelola arena.",
            'body_en' => "Weekend and after-work community sports like padel, mini soccer, and badminton have become staples of urban life. Court surface grip, glare-free night lighting, and good drainage or roof cover make a noticeable difference in play quality.\n\nClean shower rooms, secure lockers, parking space, and on-site equipment rentals also make it much easier for newcomers to join regular sessions.",
        ],
        [
            'slug' => 'cara-memilih-layanan-laundry-profesional-untuk-pakaian-kerja',
            'trend_keyword' => 'Laundry Profesional dan Dry Clean',
            'trend_traffic' => '11.300+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'laundry',
            'title_id' => 'Cara Memilih Layanan Laundry Profesional untuk Pakaian Kerja, Batik, dan Linen Harian',
            'title_en' => 'How to Pick a Reliable Laundry Service for Workwear, Batik, and Daily Linens',
            'excerpt_id' => 'Mengenali standar kebersihan mesin terpisah, perawatan kain sensitif, serta cara memastikan pakaian kembali rapi tepat waktu.',
            'excerpt_en' => 'Spotting separate-machine hygiene standards, delicate fabric care, and dependable turnaround schedules.',
            'cover_image' => '/assets/laundry-dryclean-studio.webp',
            'body_id' => "Bagi penghuni kos, apartemen, maupun pelancong yang tinggal lebih dari tiga hari, layanan laundry yang tepercaya adalah penyelamat waktu. Tidak semua cucian bisa diperlakukan sama, terutama kemeja kerja, jas, kain batik tulis, dan pakaian olahraga berbahan khusus.\n\nPilihlah tempat laundry yang menerapkan prinsip satu mesin untuk satu pelanggan agar pakaian tidak tercampur dan kebersihannya tetap terjaga. Untuk bahan sensitif seperti wol, sutra, atau batik, pastikan tersedia layanan cuci satuan atau dry clean dengan pengeringan suhu terkendali.\n\nTransparansi timbangan di awal, catatan jumlah potong pakaian pada nota, serta pilihan pewangi lembut atau tanpa parfum menjadi tanda pengelola laundry yang teliti. Jika jadwal harian Anda padat, layanan jemput dan antar terjadwal sangat membantu menjaga rutinitas tetap rapi.",
            'body_en' => "For apartment residents, boarding tenants, and multi-day travelers, a dependable laundry partner saves hours every week. Look for outlets that wash each customer's order in a dedicated machine and offer gentle care for work shirts, suits, and hand-drawn batik.\n\nTransparent weighing, itemized order notes, fragrance-free options, and punctual pickup-delivery windows are clear signs of a well-run laundry service.",
        ],
        [
            'slug' => 'rute-akhir-pekan-bandung-utara-alam-kuliner-dan-penginapan',
            'trend_keyword' => 'Wisata Akhir Pekan Bandung Utara',
            'trend_traffic' => '15.100+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'wisata',
            'title_id' => 'Rute Akhir Pekan di Bandung Utara: Keseimbangan Alam, Kuliner, dan Penginapan Tenang',
            'title_en' => 'A Balanced Weekend Route in North Bandung: Nature, Dining, and Quiet Stays',
            'excerpt_id' => 'Menyusun jadwal dua hari satu malam di kawasan Dago, Ciumbuleuit, dan Lembang tanpa terjebak kemacetan panjang.',
            'excerpt_en' => 'Planning a smooth two-day itinerary across Dago, Ciumbuleuit, and Lembang while avoiding peak weekend gridlock.',
            'cover_image' => '/assets/hero-ubud-villa.webp',
            'body_id' => "Bandung Utara selalu menjadi magnet utama setiap akhir pekan, namun pemilihan waktu berangkat dan lokasi menginap menentukan apakah liburan terasa menyegarkan atau justru habis di kemacetan. Memilih penginapan di area Dago Atas atau Ciumbuleuit memberi akses cepat ke ruang hijau sekaligus dekat ke pusat kuliner kota.\n\nMulailah pagi hari lebih awal sekitar pukul tujuh untuk menikmati jalan santai di hutan kota atau kedai kopi berpanorama lembah sebelum arus kendaraan siang meningkat. Siang hari bisa dimanfaatkan untuk bersantai di penginapan atau mengunjungi galeri seni dan toko buku independen.\n\nPada sore hingga malam hari, jelajahi kuliner lokal di kawasan kota bawah yang jaraknya relatif singkat. Pola kunjungan terbalik seperti ini membuat akhir pekan di Bandung terasa jauh lebih lega dan berkesan.",
            'body_en' => "North Bandung remains a favorite weekend escape, and timing is everything. Staying around upper Dago or Ciumbuleuit places you close to pine-shaded trails while keeping downtown dining within easy reach.\n\nHead outdoors early in the morning before peak traffic builds, spend midday relaxing at your stay or visiting independent galleries, and save neighborhood culinary spots for the evening.",
        ],
        [
            'slug' => 'daftar-periksa-sebelum-sewa-apartemen-bulanan-kota-besar',
            'trend_keyword' => 'Sewa Apartemen Bulanan',
            'trend_traffic' => '13.700+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'hunian',
            'title_id' => 'Daftar Periksa Wajib Sebelum Menandatangani Sewa Apartemen Bulanan di Kota Besar',
            'title_en' => 'Essential Checklist Before Signing a Monthly Apartment Lease in Major Cities',
            'excerpt_id' => 'Panduan ringkas memeriksa biaya IPL, kondisi perabot, tekanan air, dan klausul pengembalian jaminan sewa.',
            'excerpt_en' => 'A concise guide to checking maintenance fees, appliance condition, water pressure, and security deposit terms.',
            'cover_image' => '/assets/hero-apartemen-skyline.webp',
            'body_id' => "Menyewa apartemen secara bulanan menawarkan kepraktisan tinggi bagi pekerja proyek, mahasiswa pascasarjana, maupun keluarga muda. Sebelum menandatangani perjanjian, pastikan Anda mengetahui apakah iuran pengelolaan lingkungan (IPL) sudah termasuk dalam harga sewa atau ditagihkan terpisah.\n\nUji langsung fungsi pendingin ruangan, pemanas air, kompor, saluran pembuangan kamar mandi, serta sinyal telepon di dalam unit. Catat dan foto setiap goresan atau kerusakan kecil yang sudah ada sebelum hari pindahan agar tidak menimbulkan kesalahpahaman saat masa sewa selesai.\n\nPeriksa pula akses kartu lift, ketersediaan parkir penghuni, serta aturan penerimaan paket di resepsionis. Detail operasional seperti ini sangat memengaruhi kenyamanan tinggal dari hari ke hari.",
            'body_en' => "Monthly apartment rentals offer strong convenience for project stays and young professionals. Before signing, verify whether building maintenance fees are included in the rent or billed separately.\n\nTest air conditioning, water heaters, drainage, and mobile signal inside the unit, and document any pre-existing wear in photos prior to moving in.",
        ],
        [
            'slug' => 'menjelajahi-labuan-bajo-dan-flores-dengan-anggaran-terukur',
            'trend_keyword' => 'Wisata Labuan Bajo Hemat',
            'trend_traffic' => '14.900+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'wisata',
            'title_id' => 'Menjelajahi Labuan Bajo dan Sekitarnya dengan Anggaran Terukur',
            'title_en' => 'Exploring Labuan Bajo and Nearby Islands on a Sensible Budget',
            'excerpt_id' => 'Tips memilih musim kunjungan, penginapan dekat pelabuhan, dan kombinasi tur laut satu hari agar biaya tetap masuk akal.',
            'excerpt_en' => 'Tips on choosing the right season, stays near the harbor, and day-trip boat combinations to keep costs balanced.',
            'cover_image' => '/assets/hero-beach.webp',
            'body_id' => "Labuan Bajo tidak selalu identik dengan biaya liburan super mahal jika direncanakan dengan cermat. Kunci utamanya adalah memesan tiket dan penginapan di luar puncak libur sekolah serta memilih homestay atau penginapan bersih di kawasan bukit dekat pelabuhan.\n\nUntuk menjelajahi Pulau Padar, Pink Beach, dan spot snorkeling di Taman Nasional Komodo, opsi perjalanan gabungan satu hari dengan kapal cepat jauh lebih hemat dibandingkan menyewa kapal pribadi, terutama bagi pelancong solo atau pasangan.\n\nSisihkan satu hari di daratan Flores untuk mengunjungi gua alam, pasar ikan malam di tepi pelabuhan, atau menikmati matahari terbenam dari bukit sekitar kota. Kombinasi laut dan darat memberi pengalaman menyeluruh tanpa membengkakkan anggaran.",
            'body_en' => "Labuan Bajo can be surprisingly approachable with smart planning. Traveling outside peak school holidays and booking a clean hillside guesthouse near the harbor keeps nightly costs reasonable.\n\nShared full-day speedboat trips cover Padar Island, Pink Beach, and snorkeling spots at a fraction of private charter prices, leaving room in your schedule for mainland viewpoints and the harbor night market.",
        ],
        [
            'slug' => 'checklist-persiapan-road-trip-lintas-jawa-aman-dan-efisien',
            'trend_keyword' => 'Persiapan Road Trip Jawa',
            'trend_traffic' => '10.600+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'tips',
            'title_id' => 'Checklist Persiapan Road Trip Lintas Jawa agar Perjalanan Tetap Aman dan Efisien',
            'title_en' => 'Road Trip Preparation Checklist Across Java for a Safe and Smooth Journey',
            'excerpt_id' => 'Persiapan kendaraan, pembagian etape istirahat, saldo kartu tol, dan strategi memesan penginapan transit di tengah rute.',
            'excerpt_en' => 'Vehicle checks, rest-stop pacing, toll card readiness, and booking transit stays along the route.',
            'cover_image' => '/assets/cat-rental-hiace-wisata.webp',
            'body_id' => "Ketersediaan jaringan tol Trans-Jawa membuat perjalanan darat dari Jakarta menuju Semarang, Solo, Yogyakarta, hingga Malang semakin nyaman. Meski demikian, persiapan teknis kendaraan dan manajemen stamina pengemudi tetap menjadi prioritas utama.\n\nSeminggu sebelum berangkat, periksa tekanan keempat ban termasuk ban serep, kondisi kampas rem, air radiator, serta sapuan wiper. Siapkan dua kartu uang elektronik dengan saldo cukup agar antrean gerbang tol berjalan lancar.\n\nRencanakan berhenti istirahat setiap dua setengah hingga tiga jam berkendara. Bila jarak tempuh melebihi delapan jam, pertimbangkan menginap semalam di kota transit seperti Cirebon, Semarang, atau Solo agar seluruh anggota keluarga tiba di kota tujuan dalam kondisi bugar.",
            'body_en' => "The Trans-Java toll network makes overland road trips between Jakarta, Semarang, Yogyakarta, and East Java smooth and rewarding. Still, checking tire pressure, brakes, coolant, wipers, and toll card balances a week ahead is essential.\n\nPlan rest breaks every two to three hours, and consider an overnight transit stay in Cirebon, Semarang, or Solo on longer drives so everyone arrives refreshed.",
        ],
        [
            'slug' => 'peta-kopi-nusantara-dari-aceh-hingga-toraja',
            'trend_keyword' => 'Kopi Khas Nusantara',
            'trend_traffic' => '12.100+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'kuliner',
            'title_id' => 'Peta Kopi Nusantara dari Gayo hingga Toraja untuk Penikmat Wisata Rasa',
            'title_en' => 'A Coffee Map of Indonesia from Gayo to Toraja for Culinary Travelers',
            'excerpt_id' => 'Mengenal karakter rasa biji kopi daerah populer Indonesia serta tips membeli kopi sangrai segar sebagai buah tangan.',
            'excerpt_en' => 'Understanding flavor profiles of iconic Indonesian coffee regions and tips for buying freshly roasted beans.',
            'cover_image' => '/assets/cat-oleholeh-kopi-batik.webp',
            'body_id' => "Menjelajahi Indonesia lewat secangkir kopi daerah selalu menghadirkan cerita berbeda di tiap pulau. Kopi Arabika Gayo dari Aceh dikenal memiliki aroma rempah yang hangat dengan keasaman seimbang, sementara Kintamani Bali menonjolkan sentuhan segar menyerupai jeruk.\n\nBergeser ke timur, kopi Toraja dan Flores Bajawa menawarkan karakter rasa cokelat pekat serta akhir rasa yang bersih dan panjang. Banyak kedai sangrai lokal kini membuka sesi seduh langsung sehingga wisatawan dapat mencicipi sebelum membeli kemasan bawa pulang.\n\nJika ingin membawa kopi sebagai oleh-oleh, pilihlah kemasan dengan katup satu arah dan cantuman tanggal sangrai yang jelas. Biji utuh umumnya menjaga aroma lebih lama dibandingkan kopi bubuk.",
            'body_en' => "Exploring Indonesia through regional coffee reveals distinct flavors on every island, from spicy, balanced Aceh Gayo and citrusy Bali Kintamani to chocolate-noted Toraja and Flores Bajawa.\n\nWhen buying beans as souvenirs, look for clear roast dates and one-way valve bags, and opt for whole beans whenever possible to preserve aroma.",
        ],
        [
            'slug' => 'mengatur-biaya-tinggal-anak-rantau-kos-makan-dan-laundry',
            'trend_keyword' => 'Anggaran Bulanan Anak Rantau',
            'trend_traffic' => '17.300+',
            'trend_source_ref' => 'Redaksi VIST',
            'category_tag' => 'tips',
            'title_id' => 'Mengatur Biaya Tinggal Anak Rantau: Simulasi Kos, Makan, Transportasi, dan Laundry',
            'title_en' => 'Managing Monthly Living Costs Away From Home: Rent, Meals, Transit, and Laundry',
            'excerpt_id' => 'Cara realistis membagi pos pengeluaran bulanan agar hidup merantau di kota baru tetap nyaman dan terkendali.',
            'excerpt_en' => 'A realistic framework for balancing monthly rent, meals, commuting, and laundry expenses in a new city.',
            'cover_image' => '/assets/card-homestay.webp',
            'body_id' => "Bulan-bulan pertama merantau untuk kuliah atau bekerja di kota baru biasanya menjadi fase penyesuaian anggaran paling menantang. Pengeluaran kecil yang berulang seperti ongkos ojek harian, jajan kopi, dan biaya cuci pakaian sering kali membengkak tanpa disadari.\n\nMulailah dengan mengunci pos tempat tinggal maksimal 30 hingga 35 persen dari anggaran bulanan, sudah termasuk perkiraan listrik dan internet. Memilih kos yang agak lebih dekat ke kampus atau stasiun transportasi umum sering kali lebih hemat secara total dibandingkan kos murah yang jauh.\n\nUntuk kebutuhan harian seperti makan dan laundry, buatlah jadwal rutin mingguan dan bandingkan paket langganan kiloan agar pengeluaran mudah diprediksi. Sisihkan dana cadangan minimal 10 persen setiap bulan untuk keperluan mendadak atau pulang kampung.",
            'body_en' => "The first few months living in a new city for study or work are often the trickiest for budgeting. Small recurring costs like daily rides, snacks, and laundry add up quickly if untracked.\n\nAim to keep housing plus utilities within 30 to 35 percent of your monthly budget, factor commute costs into rent comparisons, and set aside at least 10 percent each month as an emergency buffer.",
        ],
    ];

    $ins = $pdo->prepare(
        "INSERT IGNORE INTO vist_editorial_articles
        (slug, trend_keyword, trend_traffic, trend_source_ref, category_tag, title_id, title_en, excerpt_id, excerpt_en, body_id, body_en, cover_image, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', NOW())"
    );
    foreach ($seeds as $s) {
        $ins->execute([
            $s['slug'], $s['trend_keyword'], $s['trend_traffic'], $s['trend_source_ref'],
            $s['category_tag'], $s['title_id'], $s['title_en'], $s['excerpt_id'], $s['excerpt_en'],
            $s['body_id'], $s['body_en'], $s['cover_image'],
        ]);
    }
}

function editorial_fetch_google_trends_id(): array {
    $rssUrl = 'https://trends.google.com/trending/rss?geo=ID';
    if (!function_exists('curl_init')) {
        return [];
    }
    $ch = curl_init($rssUrl);
    if (!$ch) {
        return [];
    }
    if (function_exists('pq_curl_harden')) {
        pq_curl_harden($ch);
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; VIST-Editorial/1.0; +https://vist.my.id)',
    ]);
    $xmlStr = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($xmlStr) || $httpCode < 200 || $httpCode >= 300 || strlen($xmlStr) < 120) {
        return [];
    }
    if (str_contains($xmlStr, '<!DOCTYPE') || str_contains($xmlStr, '<!ENTITY')) {
        return [];
    }
    $prevUseErr = libxml_use_internal_errors(true);
    $xml = @simplexml_load_string($xmlStr, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($prevUseErr);
    if (!$xml || !isset($xml->channel->item)) {
        return [];
    }

    $items = [];
    foreach ($xml->channel->item as $item) {
        $title = trim((string)$item->title);
        if ($title === '') {
            continue;
        }
        $ht = $item->children('https://trends.google.com/trending/rss');
        $traffic = trim((string)($ht->approx_traffic ?? ''));
        $newsTitle = '';
        $newsSource = '';
        if (isset($ht->news_item)) {
            $firstNews = $ht->news_item[0];
            $newsTitle = trim((string)($firstNews->news_item_title ?? ''));
            $newsSource = trim((string)($firstNews->news_item_source ?? ''));
        }
        $items[] = [
            'keyword' => editorial_safe_substr(strip_tags($title), 100),
            'traffic' => editorial_safe_substr(strip_tags($traffic), 32),
            'news_title' => editorial_safe_substr(strip_tags($newsTitle), 160),
            'news_source' => editorial_safe_substr(strip_tags($newsSource), 60),
        ];
        if (count($items) >= 20) {
            break;
        }
    }
    return $items;
}

function editorial_pick_relevant_trends(array $trends, int $targetCount = 10): array {
    $relevantRx = '/(wisata|libur|liburan|staycation|glamping|hotel|vila|villa|kos|apartemen|homestay|mudik|tiket|kereta|pesawat|kuliner|oleh[- ]?oleh|kopi|kafe|batik|rental|mobil|motor|padel|futsal|mini\s*soccer|olahraga|gym|lari|marathon|badminton|tenis|laundry|cuci|sepatu|bali|jogja|yogyakarta|bandung|malang|lombok|bromo|dieng|semarang|surabaya|jakarta|bogor|puncak|pantai|gunung|cuaca|hujan|long\s*weekend|cuti|bandara|stasiun|konser|festival|pameran)/i';
    $sensitiveRx = '/(bunuh|tewas|kecelakaan|korupsi|narkoba|judi|slot|porn|bokep|tawuran|perang|bom|teror|skandal|cerai|kriminal|penjara|pembunuhan|penganiayaan)/i';

    $primary = [];
    $secondary = [];
    $seen = [];
    foreach ($trends as $t) {
        $kw = trim((string)($t['keyword'] ?? ''));
        if ($kw === '') {
            continue;
        }
        $norm = strtolower($kw);
        if (isset($seen[$norm])) {
            continue;
        }
        $hay = $kw . ' ' . (string)($t['news_title'] ?? '');
        if (preg_match($sensitiveRx, $hay)) {
            continue;
        }
        $seen[$norm] = true;
        if (preg_match($relevantRx, $hay)) {
            $primary[] = $t;
        } else {
            $secondary[] = $t;
        }
    }

    $picked = array_merge($primary, $secondary);
    if (empty($picked)) {
        $picked[] = [
            'keyword' => 'Rekomendasi Wisata & Hunian Nyaman Indonesia ' . date('Y'),
            'traffic' => 'Tren Harian',
            'news_title' => 'Tren perjalanan domestik, homestay lokal, kuliner daerah, olahraga urban, dan layanan harian di Indonesia',
            'news_source' => 'Google Trends Indonesia',
        ];
    }
    return array_slice($picked, 0, max(1, $targetCount));
}

function editorial_pick_best_trend(array $trends): array {
    $list = editorial_pick_relevant_trends($trends, 1);
    return $list[0];
}

function editorial_cover_for_category(string $cat): string {
    return match ($cat) {
        'hunian' => '/assets/card-kos.webp',
        'kuliner' => '/assets/dest/yogyakarta.webp',
        'rental' => '/assets/cat-rental-mpv-bali.webp',
        'olahraga' => '/assets/sport-padel-jakarta.webp',
        'laundry' => '/assets/laundry-dryclean-studio.webp',
        'tips' => '/assets/card-homestay.webp',
        default => '/assets/dest/bali.webp',
    };
}

function editorial_today_wib(): string {
    try {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    } catch (Throwable $e) {
        return date('Y-m-d');
    }
}

function editorial_pro_tiers(): array {
    return [
        'regular' => [
            'min_chars' => 3000,
            'target_min' => 5000,
            'target_max' => 7000,
            'sections' => '5 sampai 6 bagian dengan subjudul (awalan ## )',
            'max_tokens' => 6144,
        ],
        'premium' => [
            'min_chars' => 3000,
            'target_min' => 8000,
            'target_max' => 12000,
            'sections' => '7 sampai 8 bagian mendalam dengan subjudul (awalan ## )',
            'max_tokens' => 8192,
        ],
        'comprehensive' => [
            'min_chars' => 3000,
            'target_min' => 12000,
            'target_max' => 15000,
            'sections' => '8 sampai 10 bagian panduan komprehensif dengan subjudul (awalan ## )',
            'max_tokens' => 8192,
        ],
    ];
}

function editorial_pick_tier_for_trend(array $picked, string $overrideTier = ''): string {
    $tiers = editorial_pro_tiers();
    if ($overrideTier !== '' && isset($tiers[$overrideTier])) {
        return $overrideTier;
    }
    $kw = strtolower((string)($picked['keyword'] ?? '') . ' ' . (string)($picked['news_title'] ?? ''));
    $traffic = strtolower((string)($picked['traffic'] ?? ''));
    if (preg_match('/(panduan|lengkap|rute|mudik|road\s*trip|libur\s*panjang|long\s*weekend)/i', $kw)) {
        return 'comprehensive';
    }
    if (preg_match('/(50k|100k|200k|500k|1m|50\.000|100\.000)/i', $traffic)
        || preg_match('/(wisata|liburan|bali|yogyakarta|jogja|bandung|kos|apartemen|padel|laundry)/i', $kw)) {
        return 'premium';
    }
    return 'regular';
}

function editorial_strlen(string $s): int {
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function editorial_generate_single_trend_article(PDO $pdo, string $apiKey, string $preferredModel, array $picked, string $todayIso, string $todayLabel, string $tierOverride = ''): array {
    $kw = (string)($picked['keyword'] ?? '');
    $traffic = (string)(($picked['traffic'] ?? '') ?: 'Trending ID');
    $newsTitle = (string)($picked['news_title'] ?? '');
    $newsSource = (string)(($picked['news_source'] ?? '') ?: 'Google Trends Indonesia');

    $tierKey = editorial_pick_tier_for_trend($picked, $tierOverride);
    $tiers = editorial_pro_tiers();
    $spec = $tiers[$tierKey];
    $minFloor = (int)$spec['min_chars'];
    $targetMin = (int)$spec['target_min'];
    $targetMax = (int)$spec['target_max'];
    $sectionsRule = (string)$spec['sections'];
    $maxTokens = (int)$spec['max_tokens'];

    $sysPrompt = "Kamu adalah editor senior majalah gaya hidup, perjalanan, dan hunian Indonesia untuk situs VIST (vist.my.id - direktori hunian, kos, apartemen, homestay, penginapan, oleh-oleh, rental kendaraan, olahraga urban, dan laundry di Indonesia).\n"
        . "STANDAR PRODUKSI EDITORIAL PRO VIST INDONESIA (WAJIB DIPATUHI):\n"
        . "1. Standar minimum mutlak body_id: minimal {$minFloor} karakter. Untuk edisi kelas '{$tierKey}' ini, target panjang ideal body_id adalah {$targetMin} sampai {$targetMax} karakter (maksimal 15.000 karakter) agar seimbang antara kedalaman informasi, keterbacaan, dan kualitas SEO.\n"
        . "2. Susun isi artikel menjadi {$sectionsRule} yang mengalir seperti tulisan editor manusia berpengalaman. Gunakan awalan '## ' untuk setiap subjudul bagian, dipisahkan baris kosong (\\n\\n).\n"
        . "3. DILARANG KERAS memakai klise AI seperti 'Dalam era digital saat ini', 'Tidak dapat dipungkiri', 'Kesimpulannya', 'Sebagai AI', atau pengulangan kalimat basa-basi sekadar memperpanjang tulisan.\n"
        . "4. DILARANG KERAS memakai tanda em-dash (—). Gunakan koma, titik, atau tanda hubung biasa (-) saja.\n"
        . "5. Setiap bagian wajib berisi wawasan konkret, konteks lokal Indonesia, tips praktis yang bisa langsung diterapkan pembaca, dan tautan natural antara topik Google Trends Indonesia hari ini dengan kebutuhan wisata, hunian, kuliner/oleh-oleh, rental, olahraga urban, atau laundry.\n"
        . "6. JANGAN mengarang angka statistik atau berita palsu di luar data tren yang diberikan.\n"
        . "7. Sertakan juga versi Bahasa Inggris (body_en) yang rapi, informatif, dan terstruktur dengan subjudul '## '.\n"
        . 'Balas HANYA JSON murni valid dengan kunci: {"title_id":"...","title_en":"...","excerpt_id":"1-2 kalimat maks 180 karakter","excerpt_en":"1-2 sentences max 180 chars","body_id":"artikel panjang terstruktur dengan ## Subjudul dipisah \\n\\n","body_en":"structured English version with ## Headings separated by \\n\\n","category_tag":"wisata|hunian|kuliner|rental|olahraga|laundry|tips","read_minutes":6}';

    $userData = "DATA_GOOGLE_TRENDS_INDONESIA ({$todayLabel}):\n" . json_encode([
        'editorial_tier' => $tierKey,
        'target_chars_id' => "{$targetMin}-{$targetMax}",
        'min_chars_id' => $minFloor,
        'trend_keyword' => $kw,
        'approx_traffic' => $traffic,
        'related_headline' => $newsTitle,
        'source' => $newsSource,
    ], JSON_UNESCAPED_UNICODE);

    $payload = [
        'systemInstruction' => ['parts' => [['text' => $sysPrompt]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => $userData]]]],
        'generationConfig' => [
            'temperature' => 0.65,
            'maxOutputTokens' => $maxTokens,
            'responseMimeType' => 'application/json',
        ],
    ];

    $validator = static fn ($obj): bool => is_array($obj)
        && !empty($obj['title_id']) && is_string($obj['title_id'])
        && !empty($obj['body_id']) && is_string($obj['body_id'])
        && editorial_strlen(trim((string)$obj['body_id'])) >= $minFloor;

    $res = call_gemini_free_cascade($apiKey, $preferredModel, $payload, microtime(true) + 22.0, 12, $validator);
    if (empty($res['ok']) || !is_array($res['parsed'])) {
        return ['ok' => false, 'error' => 'Gemini belum dapat menyusun artikel sesuai standar minimum 3.000 karakter saat ini.'];
    }

    $p = $res['parsed'];
    $cleanHuman = static function (string $s): string {
        return trim(str_replace([' — ', '—'], [' - ', '-'], strip_tags($s)));
    };
    $titleId = editorial_safe_substr($cleanHuman((string)$p['title_id']), 190);
    $titleEn = editorial_safe_substr($cleanHuman((string)($p['title_en'] ?? $titleId)), 190);
    $excerptId = editorial_safe_substr($cleanHuman((string)($p['excerpt_id'] ?? '')), 300);
    $excerptEn = editorial_safe_substr($cleanHuman((string)($p['excerpt_en'] ?? $excerptId)), 300);
    $bodyId = editorial_safe_substr($cleanHuman((string)$p['body_id']), 15500);
    $bodyEn = editorial_safe_substr($cleanHuman((string)($p['body_en'] ?? $bodyId)), 15500);
    $catTag = strtolower(trim((string)($p['category_tag'] ?? 'wisata')));
    if (!in_array($catTag, ['wisata', 'hunian', 'kuliner', 'rental', 'olahraga', 'laundry', 'tips'], true)) {
        $catTag = 'wisata';
    }
    $wordCount = str_word_count(preg_replace('/[#*_`]+/', ' ', $bodyId) ?? $bodyId);
    $readMin = max(3, min(20, (int)ceil($wordCount / 200)));
    if ($excerptId === '') {
        $excerptId = editorial_safe_substr(preg_replace('/\s+/', ' ', $bodyId) ?? $bodyId, 175) . '...';
    }
    if ($excerptEn === '') {
        $excerptEn = editorial_safe_substr(preg_replace('/\s+/', ' ', $bodyEn) ?? $bodyEn, 175) . '...';
    }

    $baseSlug = make_slug($titleId);
    if ($baseSlug === '') {
        $baseSlug = 'artikel-vist-' . date('Ymd-His');
    }
    $slug = editorial_safe_substr($baseSlug, 150) . '-' . str_replace('-', '', $todayIso);
    $chk = $pdo->prepare('SELECT id FROM vist_editorial_articles WHERE slug = ? LIMIT 1');
    $chk->execute([$slug]);
    if ($chk->fetch()) {
        $slug = editorial_safe_substr($baseSlug, 140) . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    }

    $cover = editorial_cover_for_category($catTag);
    $srcRef = 'Google Trends ID · ' . $todayLabel;
    $modelLabel = editorial_safe_substr('gemini-editorial-pro:' . $tierKey, 80);
    $ins = $pdo->prepare(
        "INSERT INTO vist_editorial_articles
        (slug, trend_keyword, trend_traffic, trend_source_ref, category_tag, title_id, title_en, excerpt_id, excerpt_en, body_id, body_en, cover_image, read_minutes, model_used, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', NOW())"
    );
    $ins->execute([
        $slug, $kw, $traffic, $srcRef, $catTag,
        $titleId, $titleEn, $excerptId, $excerptEn, $bodyId, $bodyEn, $cover, $readMin, $modelLabel,
    ]);

    return [
        'ok' => true,
        'id' => (int)$pdo->lastInsertId(),
        'slug' => $slug,
        'title_id' => $titleId,
        'trend_keyword' => $kw,
        'tier' => $tierKey,
        'chars_id' => editorial_strlen($bodyId),
    ];
}

function editorial_generate_from_trends(PDO $pdo, bool $force = false, int $maxPerCall = 1, string $tierOverride = ''): array {
    ensure_editorial_articles_table($pdo);
    $todayIso = editorial_today_wib();
    $todayLabel = date('d M Y');
    $targetDaily = 10;

    $stToday = $pdo->prepare(
        "SELECT trend_keyword FROM vist_editorial_articles
         WHERE status = 'published' AND trend_source_ref LIKE 'Google Trends ID%' AND DATE(created_at) = ?"
    );
    $stToday->execute([$todayIso]);
    $todayKeywords = [];
    foreach ($stToday->fetchAll() as $r) {
        $todayKeywords[strtolower(trim((string)($r['trend_keyword'] ?? '')))] = true;
    }

    $alreadyToday = count($todayKeywords);
    if (!$force && $alreadyToday >= $targetDaily) {
        return ['ok' => true, 'skipped' => true, 'today_count' => $alreadyToday, 'notice' => '10 artikel tren Gemini hari ini sudah lengkap.'];
    }

    $lastCallTs = (int)cms_get_setting($pdo, 'editorial_last_batch_ts', '0');
    if (!$force && $lastCallTs > 0 && (time() - $lastCallTs) < 45) {
        return ['ok' => true, 'skipped' => true, 'today_count' => $alreadyToday, 'notice' => 'Batch artikel harian sedang diperbarui.'];
    }

    $cfg = app_config();
    $apiKey = trim((string)($cfg['gemini_api_key'] ?? ''));
    if ($apiKey === '' || !function_exists('curl_init') || !function_exists('call_gemini_free_cascade')) {
        return ['ok' => false, 'error' => 'Gemini API Key belum aktif untuk membuat artikel otomatis.'];
    }

    if (function_exists('cms_set_setting')) {
        cms_set_setting($pdo, 'editorial_last_batch_ts', (string)time());
    }

    $trends = editorial_fetch_google_trends_id();
    $candidates = editorial_pick_relevant_trends($trends, 20);
    $preferred = trim((string)($cfg['gemini_model'] ?? 'gemini-2.5-flash-lite'));

    $created = [];
    $needed = max(1, min($maxPerCall, $targetDaily - $alreadyToday));
    foreach ($candidates as $cand) {
        if (count($created) >= $needed) {
            break;
        }
        $normKw = strtolower(trim((string)($cand['keyword'] ?? '')));
        if ($normKw === '' || isset($todayKeywords[$normKw])) {
            continue;
        }
        $one = editorial_generate_single_trend_article($pdo, $apiKey, $preferred, $cand, $todayIso, $todayLabel, $tierOverride);
        if (!empty($one['ok'])) {
            $created[] = $one;
            $todayKeywords[$normKw] = true;
        }
    }

    if (empty($created)) {
        return ['ok' => false, 'today_count' => $alreadyToday, 'error' => 'Belum ada artikel tren baru yang dapat dibuat saat ini.'];
    }

    if (function_exists('cms_set_setting')) {
        cms_set_setting($pdo, 'editorial_last_gen_ts', (string)time());
    }

    return [
        'ok' => true,
        'created_count' => count($created),
        'today_count' => $alreadyToday + count($created),
        'target_daily' => $targetDaily,
        'articles' => $created,
        'title_id' => $created[0]['title_id'],
        'slug' => $created[0]['slug'],
        'trend_keyword' => $created[0]['trend_keyword'],
    ];
}

function editorial_get_latest(PDO $pdo, int $limit = 12): array {
    ensure_editorial_articles_table($pdo);
    try {
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM vist_editorial_articles WHERE status = 'published'")->fetchColumn();
        if ($cnt < 12) {
            editorial_seed_initial_articles($pdo);
        }
    } catch (Throwable $e) {
    }

    $limit = max(1, min(30, $limit));
    $todayIso = editorial_today_wib();

    // 1. Prioritize live Gemini Google Trends articles generated today, then recent Gemini trend articles
    $stTrend = $pdo->prepare(
        "SELECT * FROM vist_editorial_articles
         WHERE status = 'published' AND trend_source_ref LIKE 'Google Trends ID%'
         ORDER BY (DATE(created_at) = ?) DESC, created_at DESC, id DESC
         LIMIT 20"
    );
    $stTrend->execute([$todayIso]);
    $trendRows = $stTrend->fetchAll();

    // 2. Fill remaining slots (up to $limit, minimum 10+) with daily-rotated editor-grade articles
    $usedIds = [];
    foreach ($trendRows as $tr) {
        $usedIds[(int)$tr['id']] = true;
    }

    $stAll = $pdo->query("SELECT * FROM vist_editorial_articles WHERE status = 'published' ORDER BY created_at DESC, id DESC LIMIT 40");
    $fallbackRows = [];
    if ($stAll) {
        foreach ($stAll->fetchAll() as $r) {
            if (!isset($usedIds[(int)$r['id']])) {
                $fallbackRows[] = $r;
            }
        }
    }

    if (!empty($fallbackRows)) {
        try {
            $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
            $daySeed = ((int)$now->format('Y') * 366) + (int)$now->format('z');
        } catch (Throwable $e) {
            $daySeed = (int)date('z');
        }
        $offset = $daySeed % count($fallbackRows);
        $fallbackRows = array_merge(array_slice($fallbackRows, $offset), array_slice($fallbackRows, 0, $offset));
    }

    $combined = array_merge($trendRows, $fallbackRows);
    return array_slice($combined, 0, $limit);
}

function editorial_get_by_slug(PDO $pdo, string $slug): ?array {
    ensure_editorial_articles_table($pdo);
    $clean = sanitize_url_slug($slug);
    if ($clean === '') {
        return null;
    }
    $st = $pdo->prepare("SELECT * FROM vist_editorial_articles WHERE slug = ? AND status = 'published' LIMIT 1");
    $st->execute([$clean]);
    $row = $st->fetch();
    if ($row) {
        try {
            $pdo->prepare('UPDATE vist_editorial_articles SET views = views + 1 WHERE id = ?')->execute([(int)$row['id']]);
        } catch (Throwable $e) {
        }
        return $row;
    }
    return null;
}

function editorial_category_badge(string $tag, string $lang = 'id'): string {
    return match ($tag) {
        'hunian' => $lang === 'en' ? 'Living & Boarding' : 'Hunian & Kos',
        'kuliner' => $lang === 'en' ? 'Food & Souvenirs' : 'Kuliner & Oleh-Oleh',
        'rental' => $lang === 'en' ? 'Transport & Rental' : 'Rental & Transportasi',
        'olahraga' => $lang === 'en' ? 'Urban Sports' : 'Olahraga Urban',
        'laundry' => $lang === 'en' ? 'Laundry & Care' : 'Laundry & Perawatan',
        'tips' => $lang === 'en' ? 'Travel Tips' : 'Tips Perjalanan',
        default => $lang === 'en' ? 'Destinations' : 'Wisata Nusantara',
    };
}
