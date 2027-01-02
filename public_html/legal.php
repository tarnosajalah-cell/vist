<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app_core/analytics.php';
require_once dirname(__DIR__) . '/app_core/hero_story.php';
require_once dirname(__DIR__) . '/app_core/seo.php';
require_once dirname(__DIR__) . '/app_core/cms.php';
boot_security();
track_page_visit('legal');

$cfg = app_config();
$lang = current_lang();
$page = sanitize_url_slug((string)($_GET['doc'] ?? 'syarat-ketentuan'));
$refSlug = sanitize_url_slug((string)($_GET['ref'] ?? ''));

$docs = $lang === 'en' ? [
    'syarat-ketentuan' => [
        'title' => 'Terms & Conditions of Service',
        'desc' => 'Clear, plain-language terms for using the VIST (vist.my.id) Indonesian stays and housing directory, host responsibilities, and dispute resolution.',
        'updated' => '26-12-2026',
    ],
    'kebijakan-privasi' => [
        'title' => 'Privacy Policy & Personal Data Protection',
        'desc' => 'How VIST (vist.my.id) protects visitor and host personal data in compliance with Indonesia Law No. 27 of 2022 (UU PDP).',
        'updated' => '26-12-2026',
    ],
    'disclaimer' => [
        'title' => 'Disclaimer & Safe Booking Guide',
        'desc' => 'Platform responsibility notice for VIST (vist.my.id) along with practical steps for safe direct booking with property hosts.',
        'updated' => '26-12-2026',
    ],
    'laporkan' => [
        'title' => 'Report a Listing or Issue',
        'desc' => 'Official channel to report fake listings, suspected scams, copyright concerns, or personal data deletion requests on VIST (vist.my.id).',
        'updated' => '26-12-2026',
    ],
    'kontak' => [
        'title' => 'Contact Us',
        'desc' => 'Reach the VIST team for partnerships, support, press inquiries, or general questions.',
        'updated' => '01-01-2027',
    ],
] : [
    'syarat-ketentuan' => [
        'title' => 'Syarat & Ketentuan Layanan',
        'desc' => 'Ketentuan penggunaan direktori hunian dan penginapan VIST (vist.my.id) yang jelas, transparan, dan sesuai hukum Indonesia.',
        'updated' => '26-12-2026',
    ],
    'kebijakan-privasi' => [
        'title' => 'Kebijakan Privasi & Pelindungan Data Pribadi',
        'desc' => 'Cara VIST (vist.my.id) menjaga data pribadi pengunjung dan pemilik properti sesuai UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.',
        'updated' => '26-12-2026',
    ],
    'disclaimer' => [
        'title' => 'Disclaimer & Panduan Transaksi Aman',
        'desc' => 'Penjelasan batas tanggung jawab VIST (vist.my.id) beserta panduan praktis agar transaksi langsung dengan pemilik tetap aman.',
        'updated' => '26-12-2026',
    ],
    'laporkan' => [
        'title' => 'Laporan Pelanggaran & Keluhan Iklan',
        'desc' => 'Saluran resmi untuk melaporkan iklan palsu, dugaan penipuan, hak cipta foto, atau permintaan penghapusan data pribadi di VIST (vist.my.id).',
        'updated' => '26-12-2026',
    ],
    'kontak' => [
        'title' => 'Hubungi Tim VIST',
        'desc' => 'Saluran resmi untuk pertanyaan umum, kerja sama mitra, dukungan akun, atau masukan pengembangan VIST (vist.my.id).',
        'updated' => '01-01-2027',
    ],
];

if (!isset($docs[$page])) {
    $page = 'syarat-ketentuan';
}
$meta = $docs[$page];
$cmsLegalDoc = ($lang === 'id' && in_array($page, ['syarat-ketentuan', 'kebijakan-privasi', 'disclaimer'], true)) ? cms_get_legal_doc(db(), $page) : null;
if ($cmsLegalDoc) {
    $meta['title'] = (string)$cmsLegalDoc['title'];
    $meta['updated'] = date('d-m-Y', strtotime((string)$cmsLegalDoc['updated_at']) ?: time());
}
$reportSuccess = '';
$reportError = '';

function vist_save_legal_attachment(string $fieldName, string $lang): array {
    if (empty($_FILES[$fieldName]) || !is_array($_FILES[$fieldName]) || (int)($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'url' => '', 'name' => ''];
    }
    $f = $_FILES[$fieldName];
    if ((int)($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => $lang === 'en' ? 'Failed to upload attachment. Please try again.' : 'Gagal mengunggah berkas bukti. Silakan coba lagi.'];
    }
    if ((int)($f['size'] ?? 0) > 4 * 1024 * 1024) {
        return ['ok' => false, 'error' => $lang === 'en' ? 'Attachment size must be 4 MB or smaller.' : 'Ukuran berkas bukti maksimal 4 MB.'];
    }
    $tmp = (string)($f['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => $lang === 'en' ? 'Invalid uploaded file.' : 'Berkas unggahan tidak valid.'];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = @finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = (string)@finfo_file($fi, $tmp);
            @finfo_close($fi);
        }
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => $lang === 'en' ? 'Only JPG, PNG, WebP images or PDF files are allowed.' : 'Format bukti hanya mendukung gambar JPG, PNG, WebP, atau berkas PDF.'];
    }
    $dir = __DIR__ . '/uploads/laporan';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|py|sh)$\">\nRequire all denied\n</FilesMatch>\n");
    }
    $safeName = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $dest = $dir . '/' . $safeName;
    if (!@move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'error' => $lang === 'en' ? 'Could not save uploaded file.' : 'Tidak dapat menyimpan berkas bukti di server.'];
    }
    $url = rtrim((string)(app_config()['app_url'] ?? 'https://vist.my.id'), '/') . '/uploads/laporan/' . $safeName;
    return ['ok' => true, 'url' => $url, 'name' => $safeName];
}

if ($page === 'laporkan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot('hp_website', false);
    if (!check_rate_limit('legal_report', client_ip(), 8, 1800)) {
        $reportError = $lang === 'en' ? 'You have sent several reports recently. Please try again in 30 minutes.' : 'Anda baru saja mengirim beberapa laporan. Silakan coba lagi dalam 30 menit.';
    } else {
        $rTarget = sanitize_search_input((string)($_POST['target_url'] ?? ''));
        if ($rTarget === '') {
            $rTarget = 'Laporan Umum VIST';
        }
        $rType = sanitize_url_slug((string)($_POST['report_type'] ?? 'lainnya'));
        $rContact = sanitize_search_input((string)($_POST['reporter_contact'] ?? ''));
        $rDetail = sanitize_search_input((string)($_POST['report_detail'] ?? ''));
        $upRes = vist_save_legal_attachment('evidence_file', $lang);
        if (function_exists('verify_turnstile') && !verify_turnstile()) {
            $reportError = $lang === 'en' ? 'Please complete the security check before submitting.' : 'Mohon tunggu centang verifikasi keamanan selesai terlebih dahulu.';
        } elseif (mb_strlen($rDetail) < 10 || mb_strlen($rContact) < 5) {
            $reportError = $lang === 'en' ? 'Please fill in your contact info and a short description (at least 10 characters).' : 'Mohon isi kontak Anda serta penjelasan singkat minimal 10 karakter.';
        } elseif (empty($upRes['ok'])) {
            $reportError = (string)$upRes['error'];
        } else {
            $evUrl = (string)($upRes['url'] ?? '');
            log_security_event(
                null,
                'legal_takedown_report',
                substr($rType . '|' . $rTarget . '|' . $rContact . ($evUrl !== '' ? '|bukti=' . $evUrl : '') . '|' . $rDetail, 0, 250)
            );
            try {
                $admEmail = (string)(db()->query("SELECT email FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: '');
                if ($admEmail !== '' && filter_var($admEmail, FILTER_VALIDATE_EMAIL)) {
                    $repSubj = '[VIST Moderasi] Laporan Baru: ' . $rType;
                    $repBody = "Laporan moderasi baru diterima di VIST.\n\n"
                        . "Jenis Laporan: " . $rType . "\n"
                        . "Target / Tautan: " . $rTarget . "\n"
                        . "Kontak Pelapor: " . $rContact . "\n"
                        . ($evUrl !== '' ? ("Lampiran Bukti: " . $evUrl . "\n") : "")
                        . "Alamat IP: " . client_ip() . "\n"
                        . "Waktu: " . date('d-m-Y H:i:s') . "\n\n"
                        . "Detail Laporan:\n" . $rDetail . "\n";
                    vist_send_email($admEmail, $repSubj, $repBody);
                }
            } catch (Throwable $eRepMail) {
                error_log('VIST legal report mail error: ' . $eRepMail->getMessage());
            }
            $reportSuccess = $lang === 'en' ? 'Thank you. Your report has been received and our team will review it within 1×24 business hours.' : 'Terima kasih. Laporan Anda telah kami terima dan akan ditinjau tim moderasi VIST dalam 1×24 jam kerja.';
            $_POST = [];
        }
    }
} elseif ($page === 'kontak' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    verify_honeypot('hp_website', false);
    if (!check_rate_limit('contact_form', client_ip(), 8, 1800)) {
        $reportError = $lang === 'en' ? 'You have sent several messages recently. Please try again in 30 minutes.' : 'Anda baru saja mengirim beberapa pesan. Silakan coba lagi dalam 30 menit.';
    } else {
        $cName = trim(strip_tags((string)($_POST['contact_name'] ?? '')));
        $cEmail = strtolower(trim((string)($_POST['contact_email'] ?? '')));
        $cTopic = sanitize_url_slug((string)($_POST['contact_topic'] ?? 'umum'));
        $cMsg = trim(strip_tags((string)($_POST['contact_message'] ?? '')));
        $upRes = vist_save_legal_attachment('contact_file', $lang);
        if (mb_strlen($cName) < 2 || !filter_var($cEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($cMsg) < 10) {
            $reportError = $lang === 'en' ? 'Please enter your name, a valid email address, and a message of at least 10 characters.' : 'Mohon lengkapi nama, alamat email yang valid, serta pesan minimal 10 karakter.';
        } elseif (empty($upRes['ok'])) {
            $reportError = (string)$upRes['error'];
        } else {
            $evUrl = (string)($upRes['url'] ?? '');
            log_security_event(null, 'contact_message', substr($cTopic . '|' . $cEmail . '|' . $cName . ($evUrl !== '' ? '|file=' . $evUrl : '') . '|' . $cMsg, 0, 250));
            try {
                $admEmail = (string)(db()->query("SELECT email FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: '');
                if ($admEmail !== '' && filter_var($admEmail, FILTER_VALIDATE_EMAIL)) {
                    vist_send_email(
                        $admEmail,
                        '[VIST Kontak] ' . $cTopic . ' dari ' . $cName,
                        "Pesan baru dari halaman Hubungi Kami VIST.\n\nNama: " . $cName . "\nEmail: " . $cEmail . "\nTopik: " . $cTopic . "\n" . ($evUrl !== '' ? ("Lampiran Bukti: " . $evUrl . "\n") : "") . "Waktu: " . date('d-m-Y H:i:s') . "\n\nPesan:\n" . $cMsg . "\n"
                    );
                }
                $autoSubj = $lang === 'en' ? 'We Received Your Message | VIST' : 'Pesan Anda Telah Kami Terima | VIST';
                $autoBody = $lang === 'en'
                    ? "Hello " . $cName . ",\n\nThank you for contacting VIST. We have received your message regarding \"" . $cTopic . "\" and our team will reply as soon as possible.\n\nVIST Team"
                    : "Halo " . $cName . ",\n\nTerima kasih telah menghubungi VIST. Pesan Anda mengenai \"" . $cTopic . "\" sudah kami terima dan tim kami akan segera membalas ke email ini.\n\nTim VIST";
                vist_send_email($cEmail, $autoSubj, $autoBody);
            } catch (Throwable $eContact) {
                error_log('VIST contact mail error: ' . $eContact->getMessage());
            }
            $reportSuccess = $lang === 'en'
                ? 'Thank you! Your message has been sent and an automatic confirmation email has been delivered to your inbox.'
                : 'Terima kasih! Pesan Anda berhasil dikirim dan email konfirmasi otomatis telah masuk ke kotak masuk Anda.';
            $_POST = [];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<?= seo_render_head([
    'title' => $meta['title'] . ' | ' . $cfg['app_name'],
    'description' => $meta['desc'],
    'canonical' => seo_base_url() . '/' . $page,
]) ?>
<link rel="stylesheet" href="/assets/vist-hero-story.css?v=5">
</head>
<body class="has-bottom-nav">
<a class="skip-link" href="#legalMain"><?= $lang === 'en' ? 'Skip to main content' : 'Lewati ke konten utama' ?></a>
<?= vist_render_topbar($lang, current_user()) ?>

<main id="mainContent" class="container section" style="max-width:860px;">
  <?= vist_render_menu_story_intro('legal', isset($lang) ? (string)$lang : 'id') ?>

  <?= vist_render_service_tabs($lang, '') ?>
  <nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="/"><?= $lang === 'en' ? 'Home' : 'Beranda' ?></a><span>/</span><span><?= e($meta['title']) ?></span>
  </nav>

  <div class="chip-row" style="margin-bottom:18px;">
    <a class="chip <?= $page === 'syarat-ketentuan' ? 'active' : '' ?>" href="/syarat-ketentuan"><?= $lang === 'en' ? 'Terms & Conditions' : 'Syarat & Ketentuan' ?></a>
    <a class="chip <?= $page === 'kebijakan-privasi' ? 'active' : '' ?>" href="/kebijakan-privasi"><?= $lang === 'en' ? 'Privacy Policy' : 'Kebijakan Privasi (UU PDP)' ?></a>
    <a class="chip <?= $page === 'disclaimer' ? 'active' : '' ?>" href="/disclaimer"><?= $lang === 'en' ? 'Disclaimer & Safety' : 'Disclaimer & Transaksi Aman' ?></a>
    <a class="chip <?= $page === 'laporkan' ? 'active' : '' ?>" href="/laporkan"><?= $lang === 'en' ? 'Report Listing' : 'Laporkan Iklan' ?></a>
    <a class="chip <?= $page === 'kontak' ? 'active' : '' ?>" href="/kontak"><?= $lang === 'en' ? 'Contact Us' : 'Hubungi Kami' ?></a>
  </div>

  <article class="panel legal-doc">
    <div class="guide-meta"><?= $lang === 'en' ? 'Official Document · Last Updated' : 'Dokumen Resmi · Pembaruan Terakhir' ?> <?= e($meta['updated']) ?></div>
    <?php if ($lang === 'en' && $page !== 'laporkan'): ?><div class="alert alert-ok" style="margin-top:10px;">Written in clear everyday English for your convenience. This service is governed by the laws of the Republic of Indonesia.</div><?php endif; ?>
    <h1 class="section-title" style="margin:8px 0 18px;font-size:clamp(1.5rem,3vw,2.1rem);"><?= e($meta['title']) ?></h1>

    <?php if ($cmsLegalDoc): ?>
      <?= cms_render_safe_body((string)$cmsLegalDoc['body']) ?>
      <?php if ($page === 'syarat-ketentuan' && stripos((string)$cmsLegalDoc['body'], 'ketentuan-olahraga-urban') === false): ?>
        <?php if ($lang === 'en'): ?>
          <h2 id="ketentuan-olahraga-urban">5. Strict Legal Terms for Padel Courts &amp; Urban Sports Reservations</h2>
          <ul>
            <li><strong>Intermediary Scheduling Role (Safe Harbor):</strong> VIST operates solely as a real-time court scheduling directory under Indonesia Electronic Information Law (UU ITE) and Government Regulation No. 80 of 2019 (PMSE). VIST does not own or operate the physical sports venues.</li>
            <li><strong>Physical Safety &amp; Assumption of Risk:</strong> Participants acknowledge that padel, mini soccer, climbing, cycling, and other urban sports carry inherent physical risks. Venue safety standards, equipment suitability, insurance, and on-site payments remain the direct responsibility of each participating sports venue and participant.</li>
            <li><strong>Self-Cancellation &amp; Data Deletion (UU PDP):</strong> Confirmed court slots may be canceled directly online only before the scheduled start hour. Upon cancellation, booking contact records are removed from the active schedule immediately in line with data minimization principles under Law No. 27 of 2022.</li>
          </ul>
          <h2 id="ketentuan-laundry-iso">6. Strict Legal Terms for Professional Laundry Pickup &amp; Delivery (ISO 3758 &amp; UUPK)</h2>
          <ul>
            <li><strong>Service Responsibility &amp; Garment Care:</strong> VIST provides courier slot scheduling and order tracking. Actual washing, dry cleaning, stain treatment, delicate fabric handling (ISO 3758 care symbols), loss or damage claims, and re-wash guarantees are the full responsibility of the respective laundry partner under Indonesia Consumer Protection Law No. 8 of 1999 (UUPK).</li>
            <li><strong>Cancellation Cutoff:</strong> Self-cancellation is available only while the order remains in the initial scheduled pickup stage. Once a courier is dispatched or garments enter processing, modifications must be coordinated directly via the outlet's official WhatsApp.</li>
            <li><strong>Address &amp; Contact Protection:</strong> Pickup addresses and WhatsApp numbers are collected strictly to fulfill courier dispatch and return delivery under Indonesia Personal Data Protection Law No. 27 of 2022.</li>
          </ul>
        <?php else: ?>
          <h2 id="ketentuan-olahraga-urban">5. Ketentuan Hukum Ketat Reservasi Lapangan Padel &amp; Wahana Olahraga Urban</h2>
          <ul>
            <li><strong>Peran Perantara Penjadwalan (Safe Harbor):</strong> VIST berperan sebagai direktori penjadwalan lapangan sesuai UU ITE (UU No. 11/2008 jo. UU No. 1/2024) dan PP No. 80 Tahun 2019 tentang PMSE. VIST bukan pemilik fisik maupun operator harian arena olahraga.</li>
            <li><strong>Keselamatan Fisik &amp; Tanggung Jawab Peserta:</strong> Aktivitas olahraga urban seperti padel, mini soccer, panjat dinding, dan bersepeda memiliki risiko cedera fisik. Standar keselamatan fasilitas, kelayakan perlengkapan, pembayaran sewa, serta penanganan insiden di lokasi menjadi tanggung jawab langsung antara peserta dan pengelola arena terkait.</li>
            <li><strong>Batas Pembatalan &amp; Penghapusan Data (UU PDP):</strong> Pembatalan mandiri hanya dapat dilakukan sebelum jam sesi dimulai. Saat dibatalkan, data kontak pemesanan langsung dihapus dari jadwal aktif sesuai prinsip minimisasi data UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.</li>
          </ul>
          <h2 id="ketentuan-laundry-iso">6. Ketentuan Hukum Ketat Layanan Jemput-Antar Tempat Laundry (ISO 3758 &amp; UUPK)</h2>
          <ul>
            <li><strong>Tanggung Jawab Pencucian &amp; Klaim Konsumen:</strong> VIST menyediakan penjadwalan slot kurir dan pelacakan status pengerjaan. Proses pencucian, perawatan kain sensitif sesuai simbol ISO 3758, klaim kehilangan atau kerusakan pakaian, serta garansi cuci ulang sepenuhnya menjadi tanggung jawab mitra gerai laundry terkait sesuai UU No. 8 Tahun 1999 tentang Perlindungan Konsumen (UUPK).</li>
            <li><strong>Batas Waktu Pembatalan Mandiri:</strong> Pembatalan mandiri hanya berlaku selama pesanan masih berstatus terjadwal jemput. Setelah kurir berangkat atau pakaian masuk tahap pencucian, perubahan jadwal wajib dikoordinasikan langsung melalui WhatsApp resmi gerai.</li>
            <li><strong>Pelindungan Alamat &amp; Kontak (UU PDP):</strong> Alamat penjemputan dan nomor WhatsApp hanya digunakan untuk keperluan penjemputan serta pengantaran cucian sesuai UU No. 27 Tahun 2022.</li>
          </ul>
        <?php endif; ?>
      <?php endif; ?>
    <?php elseif ($page === 'syarat-ketentuan' && $lang === 'en'): ?>
      <h3>1. About VIST &amp; Our Role</h3>
      <p>VIST (<strong>vist.my.id</strong>) is an open Indonesian directory for boarding rooms, homestays, apartments, villas, regional souvenir shops, and local vehicle rentals. We provide a clear space for property owners to share their listings directly with travelers and tenants. VIST is <strong>not</strong> a property broker, landlord, or party to any rental contract.</p>
      <p>Following Indonesia Law No. 27 of 2022 on Personal Data Protection (UU PDP), you always remain in control of your personal data, including viewing, update, or request permanent deletion at any time. We do not use third-party advertising trackers.</p>

      <h3>2. Direct Communication &amp; Payment</h3>
      <p>All inquiries, price discussions, room viewings, rental agreements, and payments happen directly between you and the property owner or manager. VIST never collects, holds, or processes rental payments, and is not responsible for losses resulting from direct transactions between users.</p>

      <h3>3. Responsibilities of Property Owners</h3>
      <p>When creating a host account and publishing a listing on vist.my.id, you confirm that:</p>
      <ul>
        <li>You have the legal right to rent out and advertise the property.</li>
        <li><strong>Statistik Teknis Perangkat Anonim (Pasal 20 UU PDP):</strong> VIST mencatat informasi teknis non-pribadi secara anonim dan teragregasi (jenis perangkat, sistem operasi, profil prosesor/CPU, dan browser) di latar belakang semata-mata untuk keamanan sistem, pencegahan bot, dan optimasi kecepatan situs. Data ini tidak mengidentifikasi pribadi Anda dan tidak pernah dijual ke pihak ketiga. Pemilik properti juga dapat mengunduh salinan data atau menghapus akun secara permanen langsung dari Dashboard (Pasal 13 &amp; Pasal 43 UU PDP).</li>
        <li>All descriptions, rates, locations, facilities, and photos are truthful, up to date, and owned by you or used with lawful permission under Indonesia Copyright Law No. 28 of 2014.</li>
        <li>Your listing contains no scams, misleading claims, offensive material, gambling, narcotics, or unlawful content under Indonesian law.</li>
      </ul>

      <h3>4. Protection Against Third-Party Claims</h3>
      <p>Property owners agree to take full responsibility for their listings and to protect VIST from third-party claims, legal costs, or disputes arising from inaccurate details, photo copyright issues, or rental disagreements.</p>

      <h3>5. Moderation &amp; Safety Actions</h3>
      <p>To keep VIST safe and trustworthy, we may pause, hide, or remove listings and restrict accounts without prior notice if we detect fraud, valid takedown reports, security abuse, or violations of these terms.</p>

      <h3 id="hak-cipta">6. Original Design, Anti-Cloning &amp; DMCA Protection</h3>
      <p>The VIST name, logo, visual layout, and original content on <strong>vist.my.id</strong> are protected under Indonesia Copyright Law No. 28 of 2014 and international DMCA copyright standards. Site cloning, mirroring on unauthorized domains, automated bulk copying, or direct reuse of hosted images without written permission is prohibited and actively blocked. If you believe any content infringes copyright or spot an unauthorized clone of VIST, please submit a report through our <a href="/laporkan" style="color:var(--accent);text-decoration:underline;">Official Report Form</a> for review within <strong>1×24 business hours</strong>.</p>

      <h3>7. Age Requirement, Unforeseen Events &amp; Updates</h3>
      <p>Host accounts are intended for individuals aged 18 or older or legally registered businesses. VIST is not liable for temporary interruptions caused by events beyond reasonable control, such as natural disasters, network outages, or official directives. When these terms are updated, the latest date will appear at the top of this page.</p>

      <h3>8. Governing Law &amp; Resolving Disputes</h3>
      <p>These terms follow the laws of the Republic of Indonesia, including the Electronic Information and Transactions Law (Law No. 11/2008 as amended by Law No. 1/2024) and Government Regulation No. 71/2019. If a disagreement arises, we aim to resolve it amicably within 30 calendar days before referring it to the competent District Court in Indonesia.</p>

      <h3 id="paket-berbayar">9. Paid Listing Plans, Expiry Reminders, Auto-Downgrade &amp; H+7 Permanent Removal</h3>
      <p>For property owners subscribing to non-free promotional packages (<strong>Sorotan</strong> or <strong>Pro Video</strong>, valid per 30-day billing period):</p>
      <ul>
        <li><strong>H-7 Expiry Reminder</strong>: Starting 7 days before the subscription expires, a countdown notice appears in the Owner Dashboard and Admin Panel so you can confirm renewal via official WhatsApp.</li>
        <li><strong>H+0 Automatic Downgrade (Grace Period)</strong>: Once the 30-day period ends without confirmed payment from the VIST Owner/Admin, priority placement is automatically lowered while a 7-day grace countdown (H+0 to H+7) is shown.</li>
        <li><strong>H+7 Automatic Permanent Deletion &amp; Ban</strong>: If payment is still unpaid or unconfirmed by the VIST Owner/Admin after <strong>H+7</strong> past the due date, the system automatically and permanently deletes all listing data, room tiers, statistics, uploaded photos, and the non-admin host account without residue, and permanently bans the associated email address and WhatsApp number from re-registering on <strong>vist.my.id</strong>.</li>
      </ul>

    <?php elseif ($page === 'syarat-ketentuan'): ?>
      <h3>1. Peran &amp; Ruang Lingkup VIST</h3>
      <p>VIST (<strong>vist.my.id</strong>) adalah direktori terbuka untuk menemukan kos, homestay, apartemen, dan penginapan di seluruh Indonesia. Kami menyediakan ruang bagi pemilik hunian untuk menayangkan informasi propertinya secara langsung kepada calon penyewa. VIST <strong>bukan</strong> agen properti, perantara transaksi, pemilik unit, maupun pihak dalam perjanjian sewa-menyewa.</p>
      <p>Sesuai Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP), Anda memegang kendali penuh atas data pribadi Anda, mulai dari melihat, memperbarui, hingga meminta penghapusan permanen. Situs ini juga bekerja tanpa pelacak iklan pihak ketiga.</p>

      <h3>2. Transaksi Langsung &amp; Batas Tanggung Jawab</h3>
      <p>Seluruh komunikasi, diskusi harga, survei lokasi, kesepakatan sewa, hingga pembayaran (uang muka maupun pelunasan) dilakukan langsung antara calon penyewa dan pemilik atau pengelola properti. VIST tidak menerima, menampung, atau memproses dana sewa, sehingga tidak bertanggung jawab atas kerugian yang timbul dari transaksi langsung antar pengguna.</p>

      <h3>3. Kewajiban Pemilik Properti</h3>
      <p>Dengan mendaftar akun dan menayangkan iklan di vist.my.id, pemilik atau pengelola menyatakan dan menjamin bahwa:</p>
      <ul>
        <li>Memiliki kewenangan yang sah secara hukum untuk menyewakan dan mempublikasikan properti tersebut.</li>
        <li>Seluruh informasi harga, alamat, fasilitas, serta foto yang diunggah adalah jujur, akurat, dan merupakan karya sendiri atau memiliki izin sah sesuai UU Hak Cipta No. 28 Tahun 2014.</li>
        <li>Tidak memuat konten penipuan, informasi menyesatkan, muatan yang melanggar kesusilaan, SARA, perjudian, narkotika, maupun konten lain yang melanggar hukum Republik Indonesia.</li>
      </ul>

      <h3>4. Tanggung Jawab atas Klaim Pihak Ketiga</h3>
      <p>Pemilik iklan bertanggung jawab penuh atas isi iklannya dan sepakat membebaskan pengelola VIST dari tuntutan, gugatan, atau biaya hukum dari pihak lain yang timbul akibat ketidakbenaran data, sengketa hak cipta foto, maupun perselisihan sewa-menyewa.</p>

      <h3>5. Hak Moderasi &amp; Menjaga Keamanan Situs</h3>
      <p>Demi menjaga kenyamanan seluruh pengunjung, pengelola VIST berhak menolak, menyembunyikan, atau menghapus iklan serta menonaktifkan akun apabila ditemukan indikasi penipuan, laporan pelanggaran yang terverifikasi, gangguan keamanan, atau pelanggaran terhadap ketentuan ini.</p>

      <h3 id="hak-cipta">6. Hak Cipta, Anti-Kloning &amp; Perlindungan DMCA</h3>
      <p>Nama merek VIST, logo, tampilan antarmuka, dan materi orisinal di <strong>vist.my.id</strong> dilindungi oleh UU Hak Cipta No. 28 Tahun 2014 serta ketentuan pelindungan hak cipta internasional (DMCA). Kloning situs, penayangan ulang di domain tidak resmi, penyalinan massal otomatis, maupun pengambilan langsung gambar tanpa izin tertulis dilarang dan diblokir secara aktif. Jika Anda menemukan pelanggaran hak cipta atau situs tiruan yang mengatasnamakan VIST, silakan laporkan melalui <a href="/laporkan" style="color:var(--accent);text-decoration:underline;">Formulir Laporan Resmi</a> untuk ditindaklanjuti dalam <strong>1×24 jam kerja</strong>.</p>

      <h3>7. Batas Usia, Keadaan Kahar &amp; Pembaruan Ketentuan</h3>
      <p>Pendaftaran akun pemilik ditujukan bagi individu berusia minimal 18 tahun atau badan usaha yang sah menurut hukum Indonesia. VIST tidak bertanggung jawab atas gangguan layanan sementara akibat keadaan di luar kendali wajar (keadaan kahar) seperti bencana alam, gangguan jaringan global, atau ketentuan pemerintah. Jika ketentuan ini diperbarui, tanggal pembaruan terbaru akan dicantumkan di bagian atas halaman.</p>

      <h3>8. Hukum yang Berlaku &amp; Penyelesaian Perselisihan</h3>
      <p>Ketentuan ini tunduk pada hukum Negara Kesatuan Republik Indonesia, termasuk UU ITE (UU No. 11/2008 jo. UU No. 1/2024) dan PP No. 71 Tahun 2019 tentang Penyelenggaraan Sistem dan Transaksi Elektronik. Setiap perselisihan diutamakan untuk diselesaikan secara musyawarah dalam 30 hari kalender; jika belum tercapai kesepakatan, diselesaikan melalui Pengadilan Negeri yang berwenang di Indonesia.</p>

      <h3 id="paket-berbayar">9. Paket Berbayar, Pengingat Jatuh Tempo, Auto-Down &amp; Penghapusan Permanen H+7</h3>
      <p>Khusus bagi pemilik hunian yang menggunakan paket berbayar (<strong>Sorotan</strong> atau <strong>Pro Video</strong> dengan masa aktif 30 hari):</p>
      <ul>
        <li><strong>Pengingat Otomatis H-7</strong>: Mulai 7 hari sebelum masa aktif berakhir, pemberitahuan hitungan mundur muncul di Dashboard Pemilik dan Panel Admin untuk memudahkan konfirmasi perpanjangan via WhatsApp resmi VIST.</li>
        <li><strong>Penurunan Posisi Otomatis (Masa Tenggang H+0 s.d. H+7)</strong>: Apabila masa aktif 30 hari berakhir dan belum ada konfirmasi pembayaran dari pemilik/admin VIST, posisi prioritas iklan otomatis diturunkan sementara dan masa tenggang 7 hari mulai berjalan.</li>
        <li><strong>Penghapusan Permanen Tanpa Sisa &amp; Pemblokiran Permanen (H+7)</strong>: Apabila hingga <strong>H+7</strong> setelah jatuh tempo tagihan tetap belum dibayar atau belum dikonfirmasi oleh pemilik/admin VIST, sistem secara otomatis menghapus permanen seluruh data iklan, daftar tipe kamar, statistik, foto fisik di server, serta akun pemilik (non-admin) tanpa sisa, sekaligus memblokir permanen email dan nomor WhatsApp terkait agar tidak dapat mendaftar ulang di <strong>vist.my.id</strong>.</li>
      </ul>

    <?php elseif ($page === 'kebijakan-privasi' && $lang === 'en'): ?>
      <h3>1. Our Commitment to Your Privacy</h3>
      <p>VIST (<strong>vist.my.id</strong>) respects your privacy and handles personal data transparently and responsibly in compliance with Indonesia Law No. 27 of 2022 on Personal Data Protection (UU PDP).</p>

      <h3>2. Information We Collect</h3>
      <ul>
        <li><strong>Host Account Details</strong>: Host name, email address, active WhatsApp number, and a safely protected password.</li>
        <li><strong>Listing Details</strong>: Property title, category, location, rate, facilities, description, and photos (camera location tags are removed automatically on upload).</li>
        <li><strong>Basic Security Records</strong>: Access and security logs kept strictly to prevent abuse and keep the site reliable.</li>
        <li><strong>Your Device Preferences</strong>: Visitors do not need an account. Your favorites, comparisons, and light/dark theme choice stay on your own device without third-party ad trackers.</li>
      </ul>

      <h3>3. Why We Use This Information</h3>
      <p>We use your information only with your consent and for clear purposes: showing property listings, connecting guests with hosts on WhatsApp, protecting accounts from misuse, and fulfilling legal obligations.</p>

      <h3>4. Keeping Your Data Safe</h3>
      <p>We store data only as long as your account is active or needed for security records. Every connection is kept private, and host accounts are protected with layered security controls.</p>

      <p><strong>Essential Cookies, LocalStorage &amp; Opt-In Geolocation:</strong> VIST uses strictly necessary session and CSRF cookies for security, browser <code>localStorage</code> solely to save your interface preferences (language, theme, wishlist, and partner link consent), and optional browser geolocation only when you explicitly grant permission to personalize nearby travel recommendations without storing precise coordinates on our servers.</p>
      <h3>5. Data Minimization &amp; Incident Notice (UU PDP)</h3>
      <ul>
        <li><strong>No National ID (KTP/NIK) Required</strong>: Property verification never asks for your ID card or national identification number. Verification proof photos are deleted automatically as soon as review is completed.</li>
        <li><strong>Timely Incident Notification (Article 46 UU PDP)</strong>: If a confirmed data incident ever affects user accounts, we will send written notice within 3×24 hours along with clear steps to stay safe.</li>
      </ul>

      <h3>6. Your Rights Over Your Data</h3>
      <p>Under Law No. 27 of 2022, you may review, update, correct, withdraw consent, or request permanent deletion of your personal data anytime through your <a href="/dashboard" style="color:var(--accent);text-decoration:underline;">Dashboard</a> or our <a href="/laporkan" style="color:var(--accent);text-decoration:underline;">Official Contact &amp; Report Form</a>.</p>

    <?php elseif ($page === 'kebijakan-privasi'): ?>
      <h3>1. Komitmen Pelindungan Data Pribadi</h3>
      <p>VIST (<strong>vist.my.id</strong>) menghormati privasi setiap pengunjung dan pemilik properti, serta mengelola data pribadi secara terbuka dan bertanggung jawab sesuai Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP).</p>

      <h3>2. Data yang Kami Kumpulkan</h3>
      <ul>
        <li><strong>Data Akun Pemilik</strong>: Nama pengelola, alamat email, nomor WhatsApp aktif, dan kata sandi yang tersimpan secara aman.</li>
        <li><strong>Data Iklan Properti</strong>: Judul, kategori, lokasi, tarif, fasilitas, deskripsi, dan foto hunian (informasi lokasi kamera dihapus otomatis saat foto diunggah).</li>
        <li><strong>Catatan Keamanan Dasar</strong>: Catatan akses singkat untuk menjaga keamanan layanan dan mencegah penyalahgunaan.</li>
        <li><strong>Preferensi di Perangkat Anda</strong>: Pengunjung umum tidak perlu mendaftar. Daftar favorit, perbandingan properti, serta pilihan tema terang/gelap hanya tersimpan di perangkat Anda sendiri tanpa pelacak iklan pihak ketiga.</li>
      </ul>

      <h3>3. Tujuan Penggunaan Data</h3>
      <p>Data digunakan berdasarkan persetujuan Anda untuk menayangkan informasi hunian, menghubungkan calon penyewa ke WhatsApp pemilik, menjaga keamanan akun dari penyalahgunaan, serta memenuhi kewajiban hukum yang berlaku.</p>

      <h3>4. Penyimpanan &amp; Keamanan Data</h3>
      <p>Data disimpan selama akun masih aktif atau selama dibutuhkan untuk catatan keamanan. Seluruh koneksi dijaga keamanannya dengan perlindungan berlapis dan pembatasan akses yang ketat.</p>

      <p><strong>Cookie Esensial, Penyimpanan Lokal &amp; Geolokasi Opsional:</strong> VIST hanya menggunakan cookie sesi dan token CSRF yang esensial untuk keamanan, <code>localStorage</code> peramban untuk menyimpan preferensi antarmuka Anda (bahasa, tema, daftar favorit, dan persetujuan tautan partner), serta geolokasi opsional hanya atas izin aktif Anda untuk menampilkan rekomendasi terdekat tanpa menyimpan koordinat presisi di server kami.</p>
      <h3>5. Minimisasi Data &amp; Pemberitahuan Insiden (UU PDP)</h3>
      <ul>
        <li><strong>Tanpa Unggah KTP/NIK</strong>: Verifikasi properti tidak pernah meminta foto KTP atau nomor induk kependudukan. Foto bukti lokasi yang dikirim untuk peninjauan otomatis dihapus dari sistem kami segera setelah status verifikasi selesai.</li>
        <li><strong>Pemberitahuan Insiden (Pasal 46 UU PDP)</strong>: Jika suatu saat terjadi insiden data pribadi yang terverifikasi dan berdampak pada akun pengguna, kami menyampaikan pemberitahuan tertulis paling lambat 3×24 jam beserta langkah penanganannya.</li>
      </ul>

      <h3>6. Hak Anda atas Data Pribadi</h3>
      <p>Sesuai UU PDP No. 27 Tahun 2022, pemilik akun berhak melihat, memperbarui, memperbaiki, menarik persetujuan, atau meminta penghapusan permanen data pribadi kapan saja melalui halaman <a href="/dashboard" style="color:var(--accent);text-decoration:underline;">Dashboard</a> atau formulir <a href="/laporkan" style="color:var(--accent);text-decoration:underline;">Laporan &amp; Kontak Resmi</a>.</p>

    <?php elseif ($page === 'disclaimer' && $lang === 'en'): ?>
      <h3>1. Platform Responsibility Notice</h3>
      <p>All listing details on <strong>vist.my.id</strong>, including rates, room availability, facilities, photos, and descriptions, are provided and updated directly by each property owner or manager. While our team monitors listing quality and safety, we cannot guarantee real-time room availability or on-site physical conditions.</p>

      <h3>2. Practical Tips for Safe Booking</h3>
      <ul>
        <li><strong>Visit or Video-Call First</strong>: Always inspect the room, neighborhood, and photo accuracy before sending any deposit or rental payment.</li>
        <li><strong>Confirm the Host</strong>: Make sure you communicate directly with the legitimate owner or manager on site and keep clear payment receipts.</li>
        <li><strong>Stay Alert to Scams</strong>: VIST <strong>never</strong> asks for verification codes, booking commissions, or transfers to personal accounts on VIST's behalf.</li>
        <li><strong>Put Terms in Writing</strong>: Note utility charges, security deposits, and house rules clearly in writing before moving in.</li>
      </ul>

      <h3>3. External Links</h3>
      <p>WhatsApp buttons on property pages open an external messaging app outside VIST's control. All conversations and agreements made outside vist.my.id remain between you and the host.</p>

      <h3>4. Official Partner Links &amp; Consumer Transparency</h3>
      <p>Selected links to flights, trains, attractions, regional specialties, or home essentials labeled as <strong>Partner · Affiliate Links</strong> (such as Blibli and Blibli Tiket) are official partner referrals. VIST may receive a small commission if you complete a purchase, at no extra cost to you. Booking, payment, cancellation, refund, and customer support for partner products follow the respective partner's own policies in line with Indonesia's Consumer Protection Law (Law No. 8/1999).</p>

      <h3 id="spesifikasi-terbuka">5. Open-Source Specifications &amp; Attribution Table</h3>
      <p>VIST is built with transparent open-source components and public data sources licensed for commercial use. Complete technical specifications are listed in the table below:</p>
      <div class="table-wrap" style="margin-top:10px;">
        <table class="table">
          <thead>
            <tr>
              <th>Component</th>
              <th>Open-Source Basis</th>
              <th>License</th>
              <th>Commercial Use</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>Website Source Code</td>
              <td>PHP Native, Vanilla JavaScript, CSS</td>
              <td>MIT License</td>
              <td>Permitted</td>
            </tr>
            <tr>
              <td>Website Typography</td>
              <td>Plus Jakarta Sans &amp; Outfit</td>
              <td>SIL Open Font License 1.1</td>
              <td>Permitted</td>
            </tr>
            <tr>
              <td>Brand Logo &amp; Wordmark</td>
              <td>Original Vector Emblem (#30-L) &amp; Inter</td>
              <td>Original Work &amp; SIL OFL 1.1</td>
              <td>Permitted</td>
            </tr>
            <tr>
              <td>Live Weather Atmosphere</td><td>Layanan Cuaca Open-Meteo</td><td>CC BY 4.0</td><td>Permitted</td></tr><tr><td>Indonesia Flat Map Vector</td><td>Natural Earth 1:50m</td><td>Public Domain</td><td>Permitted</td></tr><tr><td>Destination Descriptions</td>
              <td>Wikipedia &amp; Wikivoyage / UNESCO Public Summaries</td>
              <td>CC BY-SA 4.0</td>
              <td>Permitted</td>
            </tr>
            <tr>
              <td>Maps &amp; Regional Data</td>
              <td>OpenStreetMap &amp; Kepmendagri 300.2.2-2138/2025</td>
              <td>ODbL &amp; Public Administrative Data</td>
              <td>Permitted</td>
            </tr>
            <tr>
              <td>Destination &amp; Culinary Photos</td>
              <td>Wikimedia Commons</td>
              <td>Creative Commons (CC BY-SA) / Public Domain</td>
              <td>Permitted with attribution</td>
            </tr>
            <tr>
              <td>VIST Owner Android App</td>
              <td>Kotlin, AndroidX, Material Components</td>
              <td>Apache License 2.0</td>
              <td>Permitted</td>
            </tr>
            <tr>
              <td>Anti-Cloning &amp; Copyright Guard</td>
              <td>Original PHP, JavaScript &amp; Access Rules</td>
              <td>MIT License</td>
              <td>Permitted</td>
            </tr>
            <tr>
              <td>Accessibility &amp; Language Standards</td>
              <td>W3C WCAG 2.2 AA &amp; ISO 24495-1 Plain Language</td>
              <td>Open Standards</td>
              <td>Applied</td>
            </tr>
          </tbody>
        </table>
      </div>

    <?php elseif ($page === 'disclaimer'): ?>
      <h3>1. Penjelasan Batas Tanggung Jawab</h3>
      <p>Seluruh informasi hunian di <strong>vist.my.id</strong>, mulai dari tarif, ketersediaan kamar, fasilitas, foto, hingga deskripsi, diunggah dan diperbarui langsung oleh masing-masing pemilik atau pengelola properti. Meskipun kami melakukan moderasi dan pengecekan rutin, VIST tidak dapat menjamin ketersediaan kamar setiap detik maupun kondisi fisik lokasi secara langsung.</p>

      <h3>2. Panduan Praktis Transaksi Aman</h3>
      <ul>
        <li><strong>Survei Langsung atau Video Call</strong>: Pastikan kondisi kamar, lingkungan sekitar, dan kesesuaian foto sebelum membayar uang muka (DP) atau sewa.</li>
        <li><strong>Pastikan Identitas Pengelola</strong>: Bertransaksilah langsung dengan pemilik atau pengelola resmi di lokasi, lalu simpan bukti pembayaran Anda.</li>
        <li><strong>Waspada Penipuan</strong>: VIST <strong>tidak pernah</strong> meminta kode verifikasi, biaya komisi, atau transfer ke rekening pribadi atas nama VIST.</li>
        <li><strong>Buat Kesepakatan Tertulis</strong>: Catat dengan jelas biaya listrik, air, deposit jaminan, dan tata tertib hunian sebelum menempati kamar.</li>
      </ul>

      <h3>3. Tautan ke Layanan Luar</h3>
      <p>Tombol WhatsApp di halaman properti mengarahkan Anda ke aplikasi pesan pihak ketiga di luar kendali VIST. Segala percakapan dan kesepakatan di luar situs menjadi tanggung jawab masing-masing pihak.</p>

      <h3>4. Keterbukaan Tautan Partner &amp; Perlindungan Konsumen</h3>
      <p>Sebagian tautan menuju tiket pesawat, kereta api, atraksi wisata, oleh-oleh daerah, atau perlengkapan hunian yang bertanda <strong>Partner · Tautan Afiliasi</strong> (seperti Blibli dan Blibli Tiket) merupakan tautan rujukan resmi. VIST dapat menerima komisi dari transaksi melalui tautan tersebut tanpa menambah biaya apa pun bagi Anda. Seluruh pemesanan, pembayaran, pembatalan, pengembalian dana, dan layanan pelanggan atas produk partner tunduk sepenuhnya pada ketentuan partner terkait selaras dengan UU Perlindungan Konsumen No. 8 Tahun 1999.</p>

      <h3 id="spesifikasi-terbuka">5. Tabel Spesifikasi Sumber Terbuka &amp; Atribusi</h3>
      <p>VIST dibangun menggunakan komponen sumber terbuka dan data publik yang sah untuk penggunaan komersial. Rincian spesifikasi teknis terbuka tercantum pada tabel berikut:</p>
      <div class="table-wrap" style="margin-top:10px;">
        <table class="table">
          <thead>
            <tr>
              <th>Komponen</th>
              <th>Basis Sumber Terbuka</th>
              <th>Lisensi</th>
              <th>Status Komersial</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>Kode Sumber Situs</td>
              <td>PHP Native, Vanilla JavaScript, CSS</td>
              <td>MIT License</td>
              <td>Diizinkan</td>
            </tr>
            <tr>
              <td>Tipografi Website</td>
              <td>Plus Jakarta Sans &amp; Outfit</td>
              <td>SIL Open Font License 1.1</td>
              <td>Diizinkan</td>
            </tr>
            <tr>
              <td>Logo &amp; Tipografi Merek</td>
              <td>Vektor Orisinal (#30-L) &amp; Inter</td>
              <td>Karya Orisinal &amp; SIL OFL 1.1</td>
              <td>Diizinkan</td>
            </tr>
            <tr>
              <td>Sinkronisasi Cuaca Langit</td><td>Layanan Cuaca Open-Meteo</td><td>CC BY 4.0</td><td>Diizinkan</td></tr><tr><td>Vektor Peta Flat Indonesia</td><td>Natural Earth 1:50m</td><td>Public Domain</td><td>Diizinkan</td></tr><tr><td>Deskripsi Destinasi</td>
              <td>Wikipedia &amp; Wikivoyage / Ringkasan Publik UNESCO</td>
              <td>CC BY-SA 4.0</td>
              <td>Diizinkan</td>
            </tr>
            <tr>
              <td>Data Peta &amp; Wilayah Indonesia</td>
              <td>OpenStreetMap &amp; Kepmendagri 300.2.2-2138/2025</td>
              <td>ODbL &amp; Data Wilayah Resmi</td>
              <td>Diizinkan</td>
            </tr>
            <tr>
              <td>Foto Destinasi &amp; Kuliner Daerah</td>
              <td>Wikimedia Commons</td>
              <td>Creative Commons (CC BY-SA) / Domain Publik</td>
              <td>Diizinkan dengan atribusi</td>
            </tr>
            <tr>
              <td>Aplikasi Pemilik Android</td>
              <td>Kotlin, AndroidX, Material Components</td>
              <td>Apache License 2.0</td>
              <td>Diizinkan</td>
            </tr>
            <tr>
              <td>Perlindungan Anti-Kloning &amp; Hak Cipta</td>
              <td>Kode Orisinal PHP, JavaScript &amp; Aturan Akses</td>
              <td>MIT License</td>
              <td>Diizinkan</td>
            </tr>
            <tr>
              <td>Standar Aksesibilitas &amp; Bahasa</td>
              <td>W3C WCAG 2.2 AA &amp; ISO 24495-1 Plain Language</td>
              <td>Standar Terbuka</td>
              <td>Diterapkan</td>
            </tr>
          </tbody>
        </table>
      </div>
    
      <h3 id="ketentuan-mitra-usaha">10. Strict Legal Terms for Souvenir &amp; Local Culinary Merchants</h3>
      <ul>
        <li><strong>Food Safety, Consumer Protection &amp; Halal Compliance:</strong> Every Souvenir &amp; Culinary partner must comply with Indonesian Law No. 18/2012 on Food (<em>UU Pangan</em>), Law No. 8/1999 on Consumer Protection (<em>UU Perlindungan Konsumen</em>), and Law No. 33/2014 on Halal Product Assurance (<em>UU JPH</em>), including holding valid BPOM / P-IRT / NIB permits where required by law.</li>
        <li><strong>Honest Labeling &amp; Prohibited Goods:</strong> Merchants must state ingredients, net weight, expiry dates, and prices honestly. Selling expired, unsafe, counterfeit, illegal, or trademark/geographical-indication infringing products is strictly prohibited.</li>
      </ul>

      <h3>11. Strict Legal Terms for Vehicle Rental Partners (Cars, Motorbikes &amp; Tour Vans)</h3>
      <ul>
        <li><strong>Roadworthiness &amp; Traffic Law Compliance:</strong> Every Vehicle Rental partner must comply with Indonesian Law No. 22/2009 on Road Traffic and Land Transport (<em>UU LLAJ</em>). All listed vehicles must be legally owned or authorized (no disputed, stolen, or undocumented units), carry active vehicle registration (STNK) and tax, hold valid roadworthiness/KIR inspection where required for commercial transport, and meet safety standards (brakes, tires, lights, SNI helmets/seatbelts). Drivers provided by partners must hold a valid Indonesian driver's license (SIM) matching the vehicle class.</li>
        <li><strong>Transparent Rates &amp; Full Party Liability:</strong> Partners must disclose rental rates, security deposits, overtime fees, and damage/insurance terms clearly upfront. Under Government Regulation No. 80/2019 (PMSE) and Indonesia's Electronic Information and Transactions Law (UU ITE), VIST acts solely as an intermediary directory; rental contracts, unit handovers, traffic fines (including ETLE), accidents, damages, or theft remain the sole legal responsibility of the rental provider and renter.</li>
        <li><strong>Zero-Tolerance Enforcement:</strong> VIST reserves the right to immediately remove listings, suspend accounts permanently without refund, and cooperate with law enforcement authorities if any fraud, illegal product, or unlawful vehicle activity is reported or detected.</li>
      </ul>
      <h3 id="standar-pariwisata">12. Tourism Standards (Permenpar No. 6/2025, SNI CHSE) &amp; Platform Operator Identity</h3>
      <ul>
        <li><strong>Ministry of Tourism Compliance:</strong> In alignment with Indonesian Minister of Tourism Regulation No. 6/2025 on Risk-Based Tourism Business Licensing Standards (PBBR) and Minister of Tourism and Creative Economy Regulation No. 12/2022 on SNI CHSE (<em>Cleanliness, Health, Safety, Environment Sustainability</em>), tourism partners are encouraged to hold a valid NIB via OSS, Tourism Business Standard Certificate (via LSUP/SISUPAR where applicable by risk tier), and maintain CHSE &amp; disability-accessible hospitality standards.</li>
        <li><strong>Platform Operator &amp; Consumer Complaint Desk:</strong> Managed by <strong>VIST (Kunjungi Indonesiaku)</strong> (<code>vist.my.id</code>), Yogyakarta / Tangerang, Indonesia. Official consumer complaints, legal notices, and data-protection requests (UU PDP): Email <strong>solajogja@gmail.com</strong> · WhatsApp <strong>+62 895-4228-77128</strong>.</li>
      </ul>
          <h3 id="ketentuan-olahraga-urban">13. Strict Legal Terms for Padel Courts &amp; Urban Sports Reservations</h3>
          <ul>
            <li><strong>Intermediary Scheduling Role (Safe Harbor):</strong> VIST operates solely as a real-time court scheduling directory under Indonesia Electronic Information Law (UU ITE) and Government Regulation No. 80 of 2019 (PMSE). VIST does not own or operate the physical sports venues.</li>
            <li><strong>Physical Safety &amp; Assumption of Risk:</strong> Participants acknowledge that padel, mini soccer, climbing, cycling, and other urban sports carry inherent physical risks. Venue safety standards, equipment suitability, insurance, and on-site payments remain the direct responsibility of each participating sports venue and participant.</li>
            <li><strong>Self-Cancellation &amp; Data Deletion (UU PDP):</strong> Confirmed court slots may be canceled directly online only before the scheduled start hour. Upon cancellation, booking contact records are removed from the active schedule immediately in line with data minimization principles under Law No. 27 of 2022.</li>
          </ul>
          <h3 id="ketentuan-laundry-iso">14. Strict Legal Terms for Professional Laundry Pickup &amp; Delivery (ISO 3758 &amp; UUPK)</h3>
          <ul>
            <li><strong>Service Responsibility &amp; Garment Care:</strong> VIST provides courier slot scheduling and order tracking. Actual washing, dry cleaning, stain treatment, delicate fabric handling (ISO 3758 care symbols), loss or damage claims, and re-wash guarantees are the full responsibility of the respective laundry partner under Indonesia Consumer Protection Law No. 8 of 1999 (UUPK).</li>
            <li><strong>Cancellation Cutoff:</strong> Self-cancellation is available only while the order remains in the initial scheduled pickup stage. Once a courier is dispatched or garments enter processing, modifications must be coordinated directly via the outlet's official WhatsApp.</li>
            <li><strong>Address &amp; Contact Protection:</strong> Pickup addresses and WhatsApp numbers are collected strictly to fulfill courier dispatch and return delivery under Indonesia Personal Data Protection Law No. 27 of 2022.</li>
          </ul>


      <?php elseif ($page === 'laporkan'): ?>
      <h3><?= $lang === 'en' ? 'How to Report a Listing or Request Data Removal' : 'Cara Melaporkan Iklan atau Meminta Penghapusan Data' ?></h3>
      <p><?= $lang === 'en'
        ? 'If you spot a fake listing, suspected scam, photo copyright issue, or want to request personal data deletion under Indonesia Law No. 27/2022 (UU PDP), please let us know below. Our moderation team reviews every report within <strong>1×24 business hours</strong>.'
        : 'Jika Anda menemukan iklan palsu, dugaan penipuan, pelanggaran hak cipta foto, atau ingin mengajukan penghapusan data pribadi sesuai UU PDP, silakan sampaikan melalui formulir di bawah ini. Tim moderasi VIST meninjau setiap laporan dalam <strong>1×24 jam kerja</strong>.' ?></p>

      <?php if ($reportSuccess !== ''): ?>
        <div class="alert alert-ok" role="status" aria-live="polite"><?= e($reportSuccess) ?></div>
      
      <h3 id="ketentuan-mitra-usaha">10. Ketentuan Hukum Ketat Mitra Toko Oleh-Oleh &amp; Kuliner Khas</h3>
      <ul>
        <li><strong>Kepatuhan UU Pangan, Perlindungan Konsumen &amp; Halal:</strong> Setiap mitra Toko Oleh-Oleh &amp; Kuliner wajib mematuhi <strong>UU No. 18 Tahun 2012 tentang Pangan</strong>, <strong>UU No. 8 Tahun 1999 tentang Perlindungan Konsumen</strong>, serta <strong>UU No. 33 Tahun 2014 tentang Jaminan Produk Halal</strong>, termasuk memiliki izin usaha/edar yang berlaku (NIB, P-IRT, atau BPOM sesuai ketentuan jenis produk).</li>
        <li><strong>Kejujuran Informasi &amp; Larangan Barang Terlarang:</strong> Mitra wajib mencantumkan harga, komposisi, status kehalalan, dan tanggal kedaluwarsa secara jujur. Dilarang keras memperdagangkan produk kedaluwarsa, mengandung bahan berbahaya, barang ilegal/palsu, atau melanggar hak merek dan indikasi geografis.</li>
      </ul>

      <h3>11. Ketentuan Hukum Ketat Mitra Rental Kendaraan (Mobil, Motor &amp; Minibus Wisata)</h3>
      <ul>
        <li><strong>Kepatuhan UU LLAJ &amp; Kelayakan Jalan:</strong> Setiap mitra Rental Kendaraan wajib mematuhi <strong>UU No. 22 Tahun 2009 tentang Lalu Lintas dan Angkutan Jalan (UU LLAJ)</strong>. Seluruh unit yang diiklankan wajib berstatus kepemilikan atau kuasa sah (dilarang keras memasarkan unit bodong, sengketa leasing/hukum, atau hasil tindak pidana), memiliki <strong>STNK dan pajak aktif</strong>, lulus uji berkala (<strong>KIR</strong> bila dipersyaratkan untuk angkutan wisata/komersial), berada dalam kondisi laik jalan (rem, ban, lampu, helm/sabuk pengaman SNI), serta pengemudi yang disediakan wajib memiliki <strong>SIM aktif</strong> sesuai golongan kendaraan.</li>
        <li><strong>Transparansi Tarif &amp; Tanggung Jawab Mutlak Para Pihak:</strong> Mitra wajib menyampaikan rincian tarif sewa, syarat lepas kunci/supir, uang jaminan (<em>deposit</em>), denda keterlambatan, dan ketentuan risiko kerusakan secara transparan sebelum transaksi. Sesuai <strong>PP No. 80 Tahun 2019 (PMSE)</strong> dan <strong>UU ITE</strong>, VIST hanya bertindak sebagai direktori informasi perantara; segala perjanjian sewa, serah terima unit, pelanggaran lalu lintas (termasuk tilang elektronik/ETLE), kecelakaan, kerusakan, maupun kehilangan unit sepenuhnya menjadi tanggung jawab hukum antara penyedia rental dan penyewa.</li>
        <li><strong>Tindakan Tegas Tanpa Toleransi:</strong> VIST berhak menurunkan iklan seketika, memblokir akun secara permanen tanpa pengembalian biaya paket, serta bekerja sama dengan aparat penegak hukum apabila ditemukan indikasi penipuan, pelanggaran hukum, atau laporan konsumen yang terverifikasi.</li>
      </ul>
      <h3 id="standar-pariwisata">12. Standar Usaha Pariwisata (Permenpar No. 6/2025, SNI CHSE) &amp; Identitas Pengelola</h3>
      <ul>
        <li><strong>Keselarasan Standar Kementerian Pariwisata RI:</strong> Mengacu pada <strong>Peraturan Menteri Pariwisata RI Nomor 6 Tahun 2025</strong> tentang Standar Kegiatan Usaha PBBR Sektor Pariwisata serta <strong>Permenparekraf Nomor 12 Tahun 2022</strong> tentang Sertifikasi <strong>SNI CHSE</strong> (Kebersihan, Kesehatan, Keselamatan, dan Kelestarian Lingkungan), setiap mitra usaha pariwisata didorong memiliki NIB melalui sistem OSS, Sertifikat Standar Usaha Pariwisata (melalui LSUP/SISUPAR sesuai tingkat risiko), serta menerapkan standar CHSE dan aksesibilitas ramah difabel.</li>
        <li><strong>Identitas Pengelola &amp; Layanan Pengaduan Konsumen:</strong> Dikelola oleh <strong>VIST (Kunjungi Indonesiaku)</strong> (<code>vist.my.id</code>), Indonesia. Kanal resmi pengaduan konsumen, verifikasi mitra, pemberitahuan hukum, dan permintaan penghapusan data pribadi (UU PDP): Email <strong>solajogja@gmail.com</strong> · WhatsApp <strong>0895-4228-77128</strong>.</li>
      </ul>
          <h3 id="ketentuan-olahraga-urban">13. Ketentuan Hukum Ketat Reservasi Lapangan Padel &amp; Wahana Olahraga Urban</h3>
          <ul>
            <li><strong>Peran Perantara Penjadwalan (Safe Harbor):</strong> VIST berperan sebagai direktori penjadwalan lapangan sesuai UU ITE (UU No. 11/2008 jo. UU No. 1/2024) dan PP No. 80 Tahun 2019 tentang PMSE. VIST bukan pemilik fisik maupun operator harian arena olahraga.</li>
            <li><strong>Keselamatan Fisik &amp; Tanggung Jawab Peserta:</strong> Aktivitas olahraga urban seperti padel, mini soccer, panjat dinding, dan bersepeda memiliki risiko cedera fisik. Standar keselamatan fasilitas, kelayakan perlengkapan, pembayaran sewa, serta penanganan insiden di lokasi menjadi tanggung jawab langsung antara peserta dan pengelola arena terkait.</li>
            <li><strong>Batas Pembatalan &amp; Penghapusan Data (UU PDP):</strong> Pembatalan mandiri hanya dapat dilakukan sebelum jam sesi dimulai. Saat dibatalkan, data kontak pemesanan langsung dihapus dari jadwal aktif sesuai prinsip minimisasi data UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.</li>
          </ul>
          <h3 id="ketentuan-laundry-iso">14. Ketentuan Hukum Ketat Layanan Jemput-Antar Tempat Laundry (ISO 3758 &amp; UUPK)</h3>
          <ul>
            <li><strong>Tanggung Jawab Pencucian &amp; Klaim Konsumen:</strong> VIST menyediakan penjadwalan slot kurir dan pelacakan status pengerjaan. Proses pencucian, perawatan kain sensitif sesuai simbol ISO 3758, klaim kehilangan atau kerusakan pakaian, serta garansi cuci ulang sepenuhnya menjadi tanggung jawab mitra gerai laundry terkait sesuai UU No. 8 Tahun 1999 tentang Perlindungan Konsumen (UUPK).</li>
            <li><strong>Batas Waktu Pembatalan Mandiri:</strong> Pembatalan mandiri hanya berlaku selama pesanan masih berstatus terjadwal jemput. Setelah kurir berangkat atau pakaian masuk tahap pencucian, perubahan jadwal wajib dikoordinasikan langsung melalui WhatsApp resmi gerai.</li>
            <li><strong>Pelindungan Alamat &amp; Kontak (UU PDP):</strong> Alamat penjemputan dan nomor WhatsApp hanya digunakan untuk keperluan penjemputan serta pengantaran cucian sesuai UU No. 27 Tahun 2022.</li>
          </ul>


    <?php endif; ?>
      <?php if ($reportError !== ''): ?>
        <div class="alert alert-err" role="alert" aria-live="assertive"><?= e($reportError) ?></div>
      <?php endif; ?>

      <?php
        $repProps = [];
        try {
            $repProps = db()->query("SELECT title, city, slug FROM properties WHERE status = 'published' ORDER BY title ASC LIMIT 200")->fetchAll();
        } catch (Throwable $eRp) {
            $repProps = [];
        }
        $prefillTarget = $reportSuccess !== '' ? '' : ($refSlug !== '' ? (seo_base_url() . '/properti/' . $refSlug) : trim((string)($_POST['target_url'] ?? '')));
      ?>
      <form method="post" action="/laporkan" enctype="multipart/form-data"<?= $reportSuccess !== '' ? ' data-submit-success="1"' : '' ?> style="display:flex;flex-direction:column;gap:14px;margin-top:16px;">
        <?= csrf_field() ?>
        <?= honeypot_field() ?><?= turnstile_widget() ?>

        <div>
          <label class="stat-label" for="repType"><?= $lang === 'en' ? 'What would you like to report?' : 'Jenis Laporan' ?></label>
          <select id="repType" class="select" name="report_type">
            <option value="penipuan"><?= $lang === 'en' ? 'Suspected Scam / Fake Listing' : 'Dugaan Penipuan / Iklan Palsu' ?></option>
            <option value="hak-cipta"><?= $lang === 'en' ? 'Photo / Content Copyright Issue' : 'Pelanggaran Hak Cipta Foto / Konten' ?></option>
            <option value="privasi-pdp"><?= $lang === 'en' ? 'Personal Data Deletion Request (UU PDP)' : 'Permintaan Penghapusan Data Pribadi (UU PDP)' ?></option>
            <option value="konten-terlarang"><?= $lang === 'en' ? 'Inappropriate or Unlawful Content' : 'Konten Melanggar Hukum / Tidak Pantas' ?></option>
          </select>
        </div>

        <div>
          <label class="stat-label" for="repTarget"><?= $lang === 'en' ? 'Related Property / Item (Optional - select or type name)' : 'Nama Properti / Iklan Terkait (Opsional - pilih atau ketik nama saja)' ?></label>
          <input id="repTarget" class="input" type="text" name="target_url" list="repPropList" value="<?= e($prefillTarget) ?>" placeholder="<?= $lang === 'en' ? 'Optional: pick from list or type property name' : 'Opsional: pilih dari daftar atau cukup ketik nama properti' ?>">
          <datalist id="repPropList">
            <?php foreach ($repProps as $rp): ?>
              <option value="<?= e((string)$rp['title'] . ' (' . (string)$rp['city'] . ') - /properti/' . (string)$rp['slug']) ?>"></option>
            <?php endforeach; ?>
          </datalist>
        </div>

        <div>
          <label class="stat-label" for="repContact"><?= $lang === 'en' ? 'Your Email or WhatsApp' : 'Email atau WhatsApp Anda' ?></label>
          <div class="field-wrap">
            <input id="repContact" class="input" type="text" name="reporter_contact" required placeholder="<?= $lang === 'en' ? 'name@email.com or +62812xxxxxxxx' : 'nama@email.com atau 0812xxxxxxxx' ?>">
            <button type="button" class="clear-btn hidden" data-clear-target="repContact" aria-label="Bersihkan isian">×</button>
          </div>
        </div>

        <div>
          <label class="stat-label" for="repDetail"><?= $lang === 'en' ? 'Details &amp; Supporting Information' : 'Penjelasan &amp; Bukti Pendukung' ?></label>
          <textarea id="repDetail" class="textarea" name="report_detail" required placeholder="<?= $lang === 'en' ? 'Briefly describe the issue, copyright ownership, or reason for your request...' : 'Jelaskan singkat kronologi, bukti kepemilikan foto, atau alasan laporan Anda...' ?>"></textarea>
        </div>

        <div>
          <label class="stat-label" for="repEvidence"><?= $lang === 'en' ? 'Upload Evidence (Screenshot / Photo / PDF, max 4 MB - optional)' : 'Unggah Bukti (Screenshot / Foto / PDF, maks. 4 MB - opsional)' ?></label>
          <input id="repEvidence" class="input" type="file" name="evidence_file" accept="image/jpeg,image/png,image/webp,application/pdf" style="padding:10px;">
        </div>

        <button class="btn btn-primary" type="submit" style="align-self:flex-start;"><?= $lang === 'en' ? 'Send Report' : 'Kirim Laporan' ?></button>
      </form>
    <?php elseif ($page === 'kontak'): ?>
      <p><?= $lang === 'en'
        ? 'Have a question about listing your property, partnerships, or using VIST? Send us a message below and we will reply directly to your email.'
        : 'Punya pertanyaan seputar pemasangan iklan properti, kerja sama mitra, atau penggunaan VIST? Kirim pesan Anda di bawah ini dan tim kami akan membalas langsung ke email Anda.' ?></p>
      <?php if ($reportSuccess !== ''): ?>
        <div class="alert alert-ok" role="status" style="margin:14px 0;"><?= e($reportSuccess) ?></div>
      <?php endif; ?>
      <?php if ($reportError !== ''): ?>
        <div class="alert alert-err" role="alert" style="margin:14px 0;"><?= e($reportError) ?></div>
      <?php endif; ?>
      <form method="post" action="/kontak" enctype="multipart/form-data"<?= $reportSuccess !== '' ? ' data-submit-success="1"' : '' ?> style="display:flex;flex-direction:column;gap:14px;margin-top:16px;">
        <?= csrf_field() ?>
        <?= honeypot_field() ?>
        <div>
          <label class="stat-label" for="ctName"><?= $lang === 'en' ? 'Full Name' : 'Nama Lengkap' ?></label>
          <input id="ctName" class="input" type="text" name="contact_name" required maxlength="80" value="<?= e((string)($_POST['contact_name'] ?? '')) ?>" placeholder="<?= $lang === 'en' ? 'Your name' : 'Nama lengkap Anda' ?>">
        </div>
        <div>
          <label class="stat-label" for="ctEmail"><?= $lang === 'en' ? 'Email Address' : 'Alamat Email' ?></label>
          <input id="ctEmail" class="input" type="email" name="contact_email" required maxlength="185" value="<?= e((string)($_POST['contact_email'] ?? '')) ?>" placeholder="nama@email.com">
        </div>
        <div>
          <label class="stat-label" for="ctTopic"><?= $lang === 'en' ? 'Topic' : 'Topik Pesan' ?></label>
          <select id="ctTopic" class="select" name="contact_topic">
            <option value="umum"><?= $lang === 'en' ? 'General Question' : 'Pertanyaan Umum' ?></option>
            <option value="kemitraan"><?= $lang === 'en' ? 'Property Partner / Advertising' : 'Kemitraan Pemilik / Pasang Iklan' ?></option>
            <option value="dukungan"><?= $lang === 'en' ? 'Account & Technical Support' : 'Bantuan Akun & Layanan' ?></option>
            <option value="masukan"><?= $lang === 'en' ? 'Feedback & Suggestions' : 'Saran & Masukan' ?></option>
          </select>
        </div>
        <div>
          <label class="stat-label" for="ctMsg"><?= $lang === 'en' ? 'Message' : 'Isi Pesan' ?></label>
          <textarea id="ctMsg" class="textarea" name="contact_message" required maxlength="1500" placeholder="<?= $lang === 'en' ? 'Write your message here...' : 'Tulis pesan atau pertanyaan Anda di sini...' ?>"><?= e((string)($_POST['contact_message'] ?? '')) ?></textarea>
        </div>
        <div>
          <label class="stat-label" for="ctEvidence"><?= $lang === 'en' ? 'Attach Screenshot / Evidence (JPG, PNG, WebP, PDF, max 4 MB - optional)' : 'Unggah Bukti / Lampiran (JPG, PNG, WebP, PDF, maks. 4 MB - opsional)' ?></label>
          <input id="ctEvidence" class="input" type="file" name="contact_file" accept="image/jpeg,image/png,image/webp,application/pdf" style="padding:10px;">
        </div>
        <button class="btn btn-primary" type="submit" style="align-self:flex-start;"><?= $lang === 'en' ? 'Send Message' : 'Kirim Pesan' ?></button>
      </form>
    <?php endif; ?>
  </article>

  <?= vist_render_menu_story_outro('legal', isset($lang) ? (string)$lang : 'id') ?>
</main>

<?= render_site_footer($lang, $cfg ?? []) ?>
<?= vist_render_mobile_nav($lang, current_user(), '') ?>

<script src="/assets/app.js?v=116" defer></script>
<script src="/assets/hero-story.js?v=6" defer></script>
</body>
</html>
