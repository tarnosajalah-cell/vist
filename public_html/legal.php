<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/cms.php';
boot_security();
track_page_visit('legal');

$cfg = app_config();
$lang = current_lang();
$page = sanitize_url_slug((string)($_GET['doc'] ?? 'syarat-ketentuan'));
$refSlug = sanitize_url_slug((string)($_GET['ref'] ?? ''));

$docs = [
    'syarat-ketentuan' => [
        'title' => 'Syarat & Ketentuan Layanan',
        'desc' => 'Ketentuan penggunaan platform direktori hunian dan penginapan VIST (vist.my.id), batasan tanggung jawab, kewajiban pemilik iklan, dan penyelesaian sengketa.',
        'updated' => '26-12-2026',
    ],
    'kebijakan-privasi' => [
        'title' => 'Kebijakan Privasi & Perlindungan Data Pribadi',
        'desc' => 'Kebijakan pengelolaan data pribadi pengguna dan pemilik properti VIST (vist.my.id) selaras dengan UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.',
        'updated' => '26-12-2026',
    ],
    'disclaimer' => [
        'title' => 'Disclaimer & Panduan Transaksi Aman',
        'desc' => 'Sangkalan tanggung jawab platform direktori VIST (vist.my.id) serta panduan verifikasi dan transaksi aman antara calon penyewa dan pemilik properti.',
        'updated' => '26-12-2026',
    ],
    'laporkan' => [
        'title' => 'Laporan Pelanggaran & Keluhan Iklan',
        'desc' => 'Prosedur resmi pelaporan iklan palsu, indikasi penipuan, atau klaim pelanggaran hak cipta foto pada direktori VIST (vist.my.id).',
        'updated' => '26-12-2026',
    ],
];

if (!isset($docs[$page])) {
    $page = 'syarat-ketentuan';
}
$meta = $docs[$page];
$cmsLegalDoc = in_array($page, ['syarat-ketentuan', 'kebijakan-privasi', 'disclaimer'], true) ? cms_get_legal_doc(db(), $page) : null;
if ($cmsLegalDoc) {
    $meta['title'] = (string)$cmsLegalDoc['title'];
    $meta['updated'] = date('d-m-Y', strtotime((string)$cmsLegalDoc['updated_at']) ?: time());
}
$reportSuccess = '';
$reportError = '';

if ($page === 'laporkan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot('hp_website', true);
    if (!check_rate_limit('legal_report', client_ip(), 5, 1800)) {
        $reportError = 'Terlalu banyak pengiriman laporan. Coba lagi 30 menit mendatang.';
    } elseif (function_exists('verify_turnstile') && !verify_turnstile()) {
        $reportError = 'Verifikasi keamanan anti-bot belum selesai. Silakan ulangi kembali.';
    } else {
        $rTarget = sanitize_search_input((string)($_POST['target_url'] ?? ''));
        $rType = sanitize_url_slug((string)($_POST['report_type'] ?? 'lainnya'));
        $rContact = sanitize_search_input((string)($_POST['reporter_contact'] ?? ''));
        $rDetail = sanitize_search_input((string)($_POST['report_detail'] ?? ''));
        if (mb_strlen($rTarget) < 3 || mb_strlen($rDetail) < 15 || mb_strlen($rContact) < 5) {
            $reportError = 'Lengkapi tautan/nama properti, kontak pelapor, dan uraian laporan minimal 15 karakter.';
        } else {
            log_security_event(
                null,
                'legal_takedown_report',
                substr($rType . '|' . $rTarget . '|' . $rContact . '|' . $rDetail, 0, 250)
            );
            $reportSuccess = 'Laporan Anda telah tercatat dalam log moderasi resmi VIST untuk ditinjau dalam 1x24 jam kerja.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $meta['title'] . ' — ' . $cfg['app_name'],
    'description' => $meta['desc'],
    'canonical' => seo_base_url() . '/' . $page,
]) ?>
</head>
<body>
<a class="skip-link" href="#legalMain">Lewati ke konten utama</a>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="/">
      <span class="brand-dot"></span>
      <span><?= e($cfg['app_name']) ?></span>
      <span class="brand-sub"><?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
    </a>
    <div class="nav-actions">
      <div class="lang-pill" aria-label="Language">
        <a href="<?= e(lang_switch_url('id')) ?>" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
        <a href="<?= e(lang_switch_url('en')) ?>" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
      </div>
      <button type="button" id="themeToggleBtn" class="btn btn-icon" aria-label="Theme">☾</button>
      <a class="btn btn-sm" href="/"><?= $lang === 'en' ? 'Home' : 'Beranda' ?></a>
      <a class="btn btn-primary btn-sm" href="/masuk"><?= $lang === 'en' ? 'Host Portal' : 'Portal Pemilik' ?></a>
    </div>
  </div>
</header>

<main id="legalMain" class="container section" style="max-width:860px;">
  <nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="/"><?= $lang === 'en' ? 'Home' : 'Beranda' ?></a><span>/</span><span><?= e($meta['title']) ?></span>
  </nav>

  <div class="chip-row" style="margin-bottom:18px;">
    <a class="chip <?= $page === 'syarat-ketentuan' ? 'active' : '' ?>" href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms & Conditions' : 'Syarat & Ketentuan' ?></a>
    <a class="chip <?= $page === 'kebijakan-privasi' ? 'active' : '' ?>" href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy Policy' : 'Kebijakan Privasi (UU PDP)' ?></a>
    <a class="chip <?= $page === 'disclaimer' ? 'active' : '' ?>" href="/disclaimer"><?= $lang === 'en' ? 'Disclaimer & Safety' : 'Disclaimer & Transaksi Aman' ?></a>
    <a class="chip <?= $page === 'laporkan' ? 'active' : '' ?>" href="/laporkan"><?= $lang === 'en' ? 'Report Listing' : 'Laporkan Iklan' ?></a>
  </div>

  <article class="panel legal-doc">
    <div class="guide-meta"><?= $lang === 'en' ? 'Official Document · Last Updated' : 'Dokumen Resmi · Pembaruan Terakhir' ?> <?= e($meta['updated']) ?></div>
    <?php if ($lang === 'en' && $page !== 'laporkan'): ?><div class="alert alert-ok" style="margin-top:10px;">This legal document is governed by Indonesian law and presented in its official Indonesian text below.</div><?php endif; ?>
    <h1 class="section-title" style="margin:8px 0 18px;font-size:clamp(1.5rem,3vw,2.1rem);"><?= e($meta['title']) ?></h1>

    <?php if ($cmsLegalDoc): ?>
      <?= cms_render_safe_body((string)$cmsLegalDoc['body']) ?>
    <?php elseif ($page === 'syarat-ketentuan'): ?>
      <h3>1. Kedudukan Platform & Ruang Lingkup</h3>
      <p>VIST (<strong>vist.my.id</strong>) adalah platform direktori informasi dan papan iklan daring untuk kos, homestay, apartemen, dan penginapan di Indonesia. VIST bertindak semata-mata sebagai penyedia ruang publikasi informasi (<em>user-generated content platform</em>) dan <strong>bukan</strong> agen properti, broker, pemilik unit, maupun pihak dalam perjanjian sewa-menyewa antara penyewa dan pengelola properti.</p>
      <p><?= $lang === 'en'
        ? 'In alignment with Indonesia Law No. 27 of 2022 (UU PDP) and ISO/IEC 27701 privacy principles, every user holds the right to access, correct, update, withdraw consent, or request permanent deletion of personal data (DSAR). Visitor analytics operate without third-party tracking cookies or cross-site profiling.'
        : 'Selaras dengan UU PDP No. 27 Tahun 2022 dan prinsip privasi ISO/IEC 27701, setiap pengguna berhak mengakses, memperbaiki, memperbarui, menarik persetujuan, serta meminta penghapusan permanen data pribadi. Statistik kunjungan situs bekerja tanpa cookie pelacakan pihak ketiga.' ?></p>

      <h3>2. Transaksi Langsung & Pembatasan Tanggung Jawab</h3>
      <p>Seluruh komunikasi, negosiasi harga, survei lokasi, penandatanganan perjanjian sewa, serta pembayaran (uang muka, sewa bulanan, atau pelunasan) dilakukan secara langsung antara calon penyewa dan pemilik/pengelola properti melalui kontak yang tercantum. VIST tidak menerima, menampung, atau memproses dana sewa dan tidak bertanggung jawab atas kerugian langsung maupun tidak langsung yang timbul dari transaksi antar pengguna.</p>

      <h3>3. Pernyataan & Kewajiban Pemilik Properti</h3>
      <p>Dengan mendaftarkan akun dan menayangkan iklan di vist.my.id, pemilik/pengelola menyatakan dan menjamin bahwa:</p>
      <ul>
        <li>Memiliki hak hukum yang sah untuk menyewakan dan mempublikasikan properti yang diiklankan.</li>
        <li>Seluruh teks, harga, alamat, fasilitas, serta foto yang diunggah adalah benar, akurat, dan merupakan karya milik sendiri atau memiliki izin sah sesuai UU Hak Cipta No. 28 Tahun 2014.</li>
        <li>Tidak mengunggah konten penipuan, menyesatkan, melanggar kesusilaan, SARA, perjudian, narkotika, atau melanggar UU ITE dan peraturan perundang-undangan Republik Indonesia.</li>
      </ul>

      <h3>4. Ganti Rugi & Pembebasan Tuntutan (Indemnifikasi)</h3>
      <p>Pemilik iklan sepakat untuk membebaskan dan melindungi pengelola VIST dari segala klaim, gugatan, tuntutan ganti rugi, atau biaya hukum dari pihak ketiga yang timbul akibat ketidakbenaran data iklan, pelanggaran hak cipta foto, maupun sengketa sewa-menyewa yang berkaitan dengan iklan yang ditayangkan.</p>

      <h3>5. Hak Moderasi, Penurunan Iklan & Keamanan</h3>
      <p>Pengelola VIST berhak menolak, menyembunyikan, atau menghapus iklan serta membekukan akun dan memblokir alamat IP secara sepihak tanpa pemberitahuan sebelumnya apabila ditemukan indikasi penipuan, laporan pelanggaran yang valid, percobaan peretasan, atau pelanggaran Syarat & Ketentuan ini.</p>

      <h3>6. Kekayaan Intelektual Situs</h3>
      <p>Desain antarmuka, kode sumber, struktur basis data, merek nama VIST, serta aset visual orisinal pada situs vist.my.id dilindungi hukum hak cipta. Dilarang menyalin, melakukan <em>scraping</em> massal, atau memproduksi ulang konten situs tanpa izin tertulis dari pengelola.</p>

      <h3>7. Batas Usia, Keadaan Kahar &amp; Perubahan Ketentuan</h3>
      <p>Pendaftaran akun pemilik properti diperuntukkan bagi individu berusia minimal 18 (delapan belas) tahun atau badan usaha yang cakap hukum menurut hukum Indonesia. VIST tidak bertanggung jawab atas gangguan layanan akibat keadaan kahar (<em>force majeure</em>) seperti bencana alam, gangguan jaringan global, atau kebijakan otoritas. Pengelola dapat memperbarui ketentuan ini sewaktu-waktu dengan mencantumkan tanggal pembaruan terbaru di bagian atas halaman.</p>

      <h3>8. Hukum yang Berlaku &amp; Penyelesaian Sengketa</h3>
      <p>Syarat &amp; Ketentuan ini diatur dan ditafsirkan berdasarkan hukum Negara Kesatuan Republik Indonesia, termasuk UU ITE (UU No. 11/2008 jo. UU No. 1/2024) dan PP No. 71 Tahun 2019 tentang Penyelenggaraan Sistem dan Transaksi Elektronik (PSE). Setiap perselisihan diupayakan terlebih dahulu melalui musyawarah mufakat dalam 30 (tiga puluh) hari kalender; apabila belum tercapai kesepakatan, diselesaikan melalui Pengadilan Negeri yang berwenang sesuai domisili pengelola.</p>

    <?php elseif ($page === 'kebijakan-privasi'): ?>
      <h3>1. Komitmen Pelindungan Data Pribadi</h3>
      <p>VIST (<strong>vist.my.id</strong>) menghormati privasi setiap pengunjung dan pemilik properti serta mengelola data pribadi sesuai prinsip transparansi dan keamanan dalam Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP).</p>

      <h3>2. Data yang Dikumpulkan</h3>
      <ul>
        <li><strong>Data Akun Pemilik Properti</strong>: Nama pengelola, alamat email, nomor WhatsApp aktif, dan kata sandi terenkripsi (terenkripsi aman).</li>
        <li><strong>Data Iklan Properti</strong>: Judul, kategori, lokasi, tarif, fasilitas, deskripsi, serta foto properti (data lokasi kamera dihapus otomatis saat unggah).</li>
        <li><strong>Data Keamanan Sistem</strong>: Alamat IP dan log aktivitas keamanan untuk menjaga keamanan situs dan mencegah penyalahgunaan.</li>
        <li><strong>Penyimpanan Lokal Perangkat</strong>: Pengunjung umum tidak diwajibkan mendaftar. Fitur favorit, perbandingan, dan tema gelap/terang disimpan hanya di penyimpanan lokal browser perangkat Anda tanpa pelacak iklan pihak ketiga.</li>
      </ul>

      <h3>3. Dasar & Tujuan Pemrosesan Data</h3>
      <p>Data diproses berdasarkan persetujuan eksplisit saat pendaftaran akun serta kepentingan sah untuk menampilkan direktori hunian, menghubungkan calon penyewa ke WhatsApp pemilik, menjaga keamanan server dari penyalahgunaan, dan memenuhi kewajiban hukum yang berlaku.</p>

      <h3>4. Penyimpanan & Perlindungan Data</h3>
      <p>Data disimpan selama akun aktif atau selama diperlukan untuk tujuan keamanan dan pembuktian log audit. Kami menerapkan enkripsi koneksi penuh, perlindungan akun berlapis, serta pembatasan akses ketat untuk melindungi seluruh data pengguna.</p>

      <h3>5. Minimisasi Data, Retensi &amp; Notifikasi Insiden (UU PDP)</h3>
      <ul>
        <li><strong>Tanpa Pengumpulan KTP/NIK</strong>: Proses verifikasi properti tidak meminta unggahan KTP atau nomor identitas kependudukan. Foto bukti lokasi/unit yang diunggah untuk peninjauan akan dihapus otomatis dari server segera setelah status verifikasi diputuskan.</li>
        <li><strong>Pemberitahuan Insiden (Pasal 46 UU PDP)</strong>: Apabila terjadi kegagalan pelindungan data pribadi yang berdampak pada akun pengguna, pengelola menyampaikan pemberitahuan tertulis paling lambat 3×24 jam sejak insiden terverifikasi beserta langkah penanganannya.</li>
      </ul>

      <h3>6. Hak Subjek Data</h3>
      <p>Pemilik akun berhak mengakses, memperbarui, mengoreksi, menarik persetujuan, atau meminta penghapusan permanen data pribadi sesuai UU PDP No. 27 Tahun 2022 melalui halaman <a href="/dashboard" style="color:var(--accent);text-decoration:underline;">Dashboard</a> atau formulir resmi <a href="/laporkan" style="color:var(--accent);text-decoration:underline;">Laporan &amp; Kontak Resmi</a>.</p>

    <?php elseif ($page === 'disclaimer'): ?>
      <h3>1. Sangkalan Tanggung Jawab (Safe Harbor)</h3>
      <p>Seluruh informasi hunian (harga, ketersediaan kamar, fasilitas, foto, dan deskripsi) pada <strong>vist.my.id</strong> diunggah dan diperbarui langsung oleh masing-masing pemilik atau pengelola properti. Meskipun kami melakukan moderasi dan penyaringan keamanan, VIST tidak menjamin keakuratan absolut atas ketersediaan kamar secara <em>real-time</em> atau kondisi fisik properti di lapangan.</p>

      <h3>2. Panduan Transaksi Aman bagi Calon Penyewa</h3>
      <ul>
        <li><strong>Survei Lokasi Langsung</strong>: Selalu cek kondisi kamar, lingkungan sekitar, dan kecocokan foto sebelum menyerahkan uang muka (DP) atau pembayaran sewa.</li>
        <li><strong>Verifikasi Identitas & Kepemilikan</strong>: Pastikan Anda bertransaksi langsung dengan pemilik atau pengelola resmi di lokasi properti, dan simpan bukti pembayaran yang sah.</li>
        <li><strong>Waspada Penipuan</strong>: VIST <strong>tidak pernah</strong> meminta kode OTP, biaya komisi, atau transfer pembayaran ke rekening pribadi atas nama VIST.</li>
        <li><strong>Perjanjian Sewa Tertulis</strong>: Disarankan membuat kesepakatan tertulis mengenai biaya listrik/air, deposit jaminan, dan aturan tata tertib hunian.</li>
      </ul>

      <h3>3. Tautan Eksternal</h3>
      <p>Tombol WhatsApp pada halaman properti mengarahkan Anda ke layanan pesan pihak ketiga di luar kendali VIST. Segala percakapan dan kesepakatan di luar situs menjadi tanggung jawab masing-masing pihak.</p>

      <h3>4. Keterbukaan Tautan Afiliasi &amp; Perlindungan Konsumen</h3>
      <p>Sebagian tautan menuju layanan tiket pesawat, kereta api, atraksi wisata, atau akomodasi partner (seperti Blibli Tiket) yang diberi label <strong>Partner Perjalanan · Tautan Afiliasi</strong> merupakan tautan afiliasi resmi. VIST dapat menerima komisi dari transaksi yang terjadi melalui tautan tersebut tanpa menambah biaya apa pun bagi pengguna. Seluruh pemesanan, pembayaran, pembatalan, pengembalian dana (<em>refund</em>), dan layanan pelanggan atas produk partner tunduk sepenuhnya pada syarat dan kebijakan privasi penyedia layanan partner terkait.</p>
      <h3><?= $lang === 'en' ? 'Open-Source Data & Media Attribution' : 'Atribusi Data & Foto Sumber Terbuka (Open Source)' ?></h3>
      <p><?= $lang === 'en'
        ? 'Destination, campus, business district, tourism village, and regional culinary photographs displayed on this directory are sourced from Wikimedia Commons under Creative Commons (CC BY-SA) or Public Domain licenses, with visual clarity enhancements where needed. Geographic coordinates and interactive map links use OpenStreetMap data under the Open Database License (ODbL), and Indonesia’s 38 provinces, 514 cities/regencies, and 7,265 districts via open-source Kepmendagri No. 300.2.2-2138 (2025, MIT License).'
        : 'Foto destinasi wisata, kampus, kawasan industri, pusat bisnis, desa wisata, dan kuliner tradisional pada direktori ini bersumber dari Wikimedia Commons di bawah lisensi Creative Commons (CC BY-SA) atau Domain Publik, dengan peningkatan kejernihan visual seperlunya. Koordinat dan tautan peta interaktif menggunakan data OpenStreetMap (lisensi ODbL), serta daftar 38 provinsi, 514 kabupaten/kota, dan 7.265 kecamatan Indonesia dari data terbuka Kepmendagri No. 300.2.2-2138 Tahun 2025 (lisensi MIT).' ?></p>
    <?php else: ?>
      <h3>Prosedur Pelaporan &amp; Notice &amp; Takedown (UU ITE &amp; PP 71/2019 PSE)</h3>
      <p>Apabila Anda menemukan iklan palsu, indikasi penipuan, pelanggaran hak cipta foto, atau ingin mengajukan permintaan penghapusan data pribadi (UU PDP), silakan kirimkan laporan resmi melalui formulir di bawah ini. Tim moderasi VIST akan memverifikasi dan menindaklanjuti dalam <strong>1×24 jam kerja</strong>.</p>

      <?php if ($reportSuccess !== ''): ?>
        <div class="alert alert-ok" role="status" aria-live="polite"><?= e($reportSuccess) ?></div>
      <?php endif; ?>
      <?php if ($reportError !== ''): ?>
        <div class="alert alert-err" role="alert" aria-live="assertive"><?= e($reportError) ?></div>
      <?php endif; ?>

      <form method="post" action="/laporkan" style="display:flex;flex-direction:column;gap:14px;margin-top:16px;">
        <?= csrf_field() ?>
        <?= honeypot_field() ?><?= turnstile_widget() ?>

        <div>
          <label class="stat-label" for="repType">Jenis Laporan</label>
          <select id="repType" class="select" name="report_type">
            <option value="penipuan">Indikasi Penipuan / Iklan Palsu</option>
            <option value="hak-cipta">Pelanggaran Hak Cipta Foto / Konten</option>
            <option value="privasi-pdp">Permintaan Penghapusan Data Pribadi (UU PDP)</option>
            <option value="konten-terlarang">Konten Melanggar Hukum / Tidak Pantas</option>
          </select>
        </div>

        <div>
          <label class="stat-label" for="repTarget">Tautan atau Nama Properti Terkait</label>
          <div class="field-wrap">
            <input id="repTarget" class="input" type="text" name="target_url" required value="<?= $refSlug !== '' ? e(seo_base_url() . '/properti/' . $refSlug) : '' ?>" placeholder="https://vist.my.id/properti/...">
            <button type="button" class="clear-btn hidden" data-clear-target="repTarget">×</button>
          </div>
        </div>

        <div>
          <label class="stat-label" for="repContact">Email atau WhatsApp Pelapor</label>
          <div class="field-wrap">
            <input id="repContact" class="input" type="text" name="reporter_contact" required placeholder="nama@email.com atau 0812xxxxxxxx">
            <button type="button" class="clear-btn hidden" data-clear-target="repContact">×</button>
          </div>
        </div>

        <div>
          <label class="stat-label" for="repDetail">Uraian Bukti & Alasan Laporan</label>
          <textarea id="repDetail" class="textarea" name="report_detail" required placeholder="Jelaskan kronologi, bukti kepemilikan hak cipta, atau detail pelanggaran..."></textarea>
        </div>

        <button class="btn btn-primary" type="submit" style="align-self:flex-start;">Kirim Laporan Resmi</button>
      </form>
    <?php endif; ?>
  </article>
</main>

<footer class="footer">
  <div class="container footer-top">
    <div class="footer-brand-col">
      <a class="brand" href="/">
        <span class="brand-dot"></span>
        <span>VIST</span>
        <span class="brand-sub"><?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?></span>
      </a>
      <p class="footer-tagline"><?= $lang === 'en'
        ? 'Direct Indonesian directory for boarding rooms, apartments, homestays, and stays across 38 provinces with 0% booking commission.'
        : 'Direktori langsung kos, apartemen, homestay, dan penginapan di 38 provinsi Indonesia tanpa komisi perantara.' ?></p>
    </div>
    <div class="footer-tags" aria-label="<?= $lang === 'en' ? 'Popular categories' : 'Kategori populer' ?>">
      <a class="footer-tag" href="/kategori/kos"><?= $lang === 'en' ? 'Boarding Rooms' : 'Kos' ?></a>
      <a class="footer-tag" href="/kategori/apartemen"><?= $lang === 'en' ? 'Apartments' : 'Apartemen' ?></a>
      <a class="footer-tag" href="/kategori/homestay">Homestay</a>
      <a class="footer-tag" href="/kategori/penginapan"><?= $lang === 'en' ? 'Stays & Villas' : 'Penginapan' ?></a>
      <a class="footer-tag" href="/#destinasiNusantara"><?= $lang === 'en' ? 'Destinations' : 'Destinasi Nusantara' ?></a>
      <a class="footer-tag" href="/masuk"><?= $lang === 'en' ? 'List Free' : 'Pasang Iklan Gratis' ?></a>
    </div>
  </div>

  <div class="container footer-trust-wrap">
    <div class="footer-trust-row" aria-label="<?= $lang === 'en' ? 'Active security & protection' : 'Teknologi keamanan aktif' ?>">
      <span class="sec-badge" title="HTTPS TLS 1.3 &amp; HSTS Preload">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0F766E"/><path d="M7.5 9V7.5a2.5 2.5 0 0 1 5 0V9" fill="none" stroke="#FFFFFF" stroke-width="1.6" stroke-linecap="round"/><rect x="6" y="9" width="8" height="5.5" rx="1.5" fill="#FFFFFF"/></svg>
        <span class="sec-badge-text"><strong>HTTPS TLS 1.3</strong><small>HSTS Enkripsi</small></span>
      </span>
      <span class="sec-badge" title="Cloudflare DNS, WAF &amp; DDoS Protection">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0369A1"/><path d="M6.5 13h7.2a2.3 2.3 0 0 0 .3-4.58A3.5 3.5 0 0 0 7.2 7.8 2.6 2.6 0 0 0 6.5 13Z" fill="#FFFFFF"/></svg>
        <span class="sec-badge-text"><strong>Cloudflare</strong><small>Proteksi DDoS &amp; WAF</small></span>
      </span>
      <span class="sec-badge" title="Cloudflare Turnstile Anti-Bot Verification">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#047857"/><path d="M10 4.5 14.5 6.5v3.3c0 2.7-1.9 4.9-4.5 5.7-2.6-.8-4.5-3-4.5-5.7V6.5L10 4.5Z" fill="#FFFFFF"/><path d="m8 10.1 1.4 1.4 2.8-2.8" fill="none" stroke="#047857" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span class="sec-badge-text"><strong>Turnstile</strong><small>Anti-Bot Aktif</small></span>
      </span>
      <span class="sec-badge" title="TOTP Two-Factor Authentication for Hosts &amp; Admin">
        <svg class="sec-svg" viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="5" fill="#0F766E"/><circle cx="8.2" cy="10" r="2.4" fill="none" stroke="#FFFFFF" stroke-width="1.7"/><path d="M10.6 10h4.2m-1.5 0v2m-1.5-2v1.4" fill="none" stroke="#FFFFFF" stroke-width="1.6" stroke-linecap="round"/></svg>
        <span class="sec-badge-text"><strong>Proteksi 2FA</strong><small>Autentikator Akun</small></span>
      </span>
    </div>
  </div>

  <div class="container footer-bottom">
    <div class="footer-copy">
      &copy; <?= date('Y') ?> <strong>VIST</strong> — <?= $lang === 'en' ? 'Visit My Indonesia' : 'Kunjungi Indonesiaku' ?> (vist.my.id). <?= $lang === 'en' ? 'All rights reserved.' : 'Seluruh hak cipta dilindungi.' ?>
    </div>
    <nav class="footer-legal" aria-label="<?= $lang === 'en' ? 'Legal links' : 'Tautan hukum' ?>">
      <a href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms' : 'Syarat &amp; Ketentuan' ?></a>
      <a href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy' : 'Privasi' ?></a>
      <a href="/disclaimer">Disclaimer</a>
      <a href="/laporkan"><?= $lang === 'en' ? 'Report' : 'Laporkan' ?></a>
      <a href="/sitemap.xml">Sitemap</a>
    </nav>
  </div>
</footer>

<script src="/assets/app.js?v=40" defer></script>
</body>
</html>
