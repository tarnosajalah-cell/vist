# Blueprint Sistem Monetisasi Affiliate & Editorial Commerce VIST (v10.78.0)

Dokumen ini memuat rancangan lengkap A sampai K sebagai acuan strategi bisnis, desain antarmuka, arsitektur teknis, analitik ala Medium, kepatuhan hukum, keamanan, dan model proyeksi pendapatan untuk platform **VIST (vist.my.id)**.

---

## A. Business Model

VIST beroperasi dengan model **Hybrid Destination Discovery & Editorial Commerce** di atas infrastruktur berbiaya Rp 0 (PHP 8.0-8.3 Native, MySQL PDO, cPanel LiteSpeed, Cloudflare Free):

1. **Pilar 1 (Organik & Kepercayaan)**: Direktori hunian, olahraga urban, laundry, serta artikel editorial mendalam bergaya Medium tentang destinasi wisata dan gaya hidup Nusantara.
2. **Pilar 2 (Editorial Commerce & Marketplace Partner)**: Monetisasi rujukan (Cost-Per-Action / Cost-Per-Sale) yang menyematkan rekomendasi akomodasi, transportasi, aktivitas wisata, eSIM perjalanan, oleh-oleh daerah, dan perlengkapan hunian secara kontekstual.
3. **Pilar 3 (Direktori Pemilik UMKM)**: Listing properti dengan komisi pemesanan 0% untuk paket standar agar ekosistem suplai lokal terus bertumbuh tanpa membebani pemilik kecil.

Prinsip utama: **Kepercayaan pembaca dan relevansi produk selalu lebih tinggi daripada besaran komisi.**

---

## B. Affiliate Program Selection Matrix (Domestik & Internasional)

Catatan: Kisaran komisi dan durasi cookie bersifat indikatif sesuai praktik umum industri dan wajib diverifikasi ulang pada dashboard resmi masing-masing jaringan sebelum aktivasi kampanye.

| Kategori | Program / Jaringan | Cakupan | Kisaran Komisi Umum | Durasi Cookie | Metode Pembayaran | Kesesuaian dengan VIST |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| Akomodasi & Hotel | Booking.com (via Awin / CJ) | Internasional & ID | 25%–40% dari bagian komisi platform (~3%–5% nilai booking) | Sesi / berbasis aturan program | Transfer bank / Payoneer | Sangat tinggi untuk wisatawan mancanegara & domestik |
| Akomodasi & Hotel | Agoda Partners | Internasional & APAC | 4%–7% | 30 hari (sesuai ketentuan program) | Transfer bank / USD | Sangat kuat untuk hotel & vila di Bali, Yogyakarta, Bandung |
| Tiket & Transportasi | Tiket.com / Blibli Tiket | Domestik Indonesia | 1%–4% (tergantung vertikal) | 7–30 hari | Transfer bank lokal IDR | Relevan untuk pesawat, kereta, hotel, dan atraksi lokal |
| Tiket & Transportasi | Traveloka (via Involve Asia / Accesstrade) | Domestik & SEA | 1%–4% | 7–30 hari | Transfer bank lokal IDR | Tingkat konversi tinggi untuk pengguna Indonesia |
| Aktivitas & Tur | Klook / GetYourGuide | Internasional & ID | 3%–8% | 30 hari | Transfer bank / PayPal / Payoneer | Cocok untuk artikel itinerary & tiket atraksi wisata |
| Konektivitas Digital | Airalo (eSIM Travel) | Internasional | 10%–15% | 30–45 hari | PayPal / Transfer bank | Ideal untuk pembaca berbahasa Inggris yang hendak ke Indonesia |
| Asuransi Perjalanan | SafetyWing | Internasional | 10% | 365 hari | Wise / Transfer bank | Relevan untuk digital nomad (Bali, Lombok, Yogyakarta) |
| Oleh-Oleh & Perlengkapan Hunian | Tokopedia / Shopee / Blibli Affiliate | Domestik Indonesia | 1%–10% (tergantung kategori & batas maksimum) | 1–7 hari | Transfer bank lokal IDR | Ideal untuk oleh-oleh khas, batik, kopi, dan keperluan kos/apartemen |

Kriteria penolakan merchant: reputasi layanan buruk, syarat komisi tidak transparan, praktik klaim berlebihan, atau tidak menyediakan pelaporan konversi yang dapat direkonsiliasi.

---

## C. Monetization Strategy

1. **Pemetaan Search Intent**:
   - *Informational* (contoh: "Panduan Wisata Liburan Tahun Baru di Yogyakarta"): sisipkan tautan kontekstual ringan dan kartu rekomendasi di akhir bagian relevan.
   - *Commercial Investigation* (contoh: "Perbandingan Hotel Dekat Malioboro" atau "Perlengkapan Wajib Anak Kos"): tampilkan tabel perbandingan responsif dan kartu rekomendasi terkurasi.
   - *Transactional* (halaman kota `/lokasi/...` & hub `#partnerHub`): tampilkan kartu marketplace 16:10 dengan identitas partner dan domain tujuan yang transparan.
2. **Aturan Kepadatan Komersial**: Maksimal 1 blok rekomendasi kontekstual (2–3 kartu) dan 1 tabel perbandingan ringkas per artikel panjang agar kenyamanan membaca tetap terjaga.
3. **Zero Dark Patterns**: Dilarang menggunakan hitung mundur palsu, stok palsu, label urgensi manipulatif, atau menyamarkan tautan afiliasi sebagai tombol sistem.

---

## D. UI/UX Wireframe (Editorial Commerce Ala Medium)

```text
+-------------------------------------------------------------------+
| [Header & Breadcrumb]   Beranda > Artikel > Judul Artikel         |
| [Reading Progress Bar 3px]                                        |
+-------------------------------------------------------------------+
| KATEGORI · TANGGAL · 6 MNT BACA                                   |
| Judul Artikel Editorial (Outfit, clamp fluid scale)               |
| [Hero Image 16:9 WebP, width/height eksplisit, LCP optimized]     |
+-------------------------------------------------------------------+
| [i] Transparansi Editorial: Artikel ini disusun secara independen.|
|     Beberapa tautan rujukan partner dapat memberi komisi tanpa    |
|     biaya tambahan bagi Anda. [Baca ketentuan]                    |
+-------------------------------------------------------------------+
| Paragraf Editorial (lebar baca optimal 65-72 karakter,            |
| line-height 1.72, bebas gangguan pop-up)                          |
| ...                                                               |
+-------------------------------------------------------------------+
| REKOMENDASI PARTNER RELEVAN (Contextual Editorial Commerce)       |
| +---------------------+ +---------------------+ +---------------+ |
| | [16:10 Media]       | | [16:10 Media]       | | [16:10 Media] | |
| | Partner · domain ↗  | | Partner · domain ↗  | | Partner ↗     | |
| | Judul 2 baris       | | Judul 2 baris       | | Judul 2 baris | |
| | Deskripsi 2 baris   | | Deskripsi 2 baris   | | Deskripsi     | |
| | 1.240 kunjungan     | | 890 kunjungan       | | Terverifikasi | |
| | [ Cek Penawaran ↗ ] | | [ Cek Penawaran ↗ ] | | [ Cek... ↗ ]  | |
| +---------------------+ +---------------------+ +---------------+ |
+-------------------------------------------------------------------+
| PERBANDINGAN RINGKAS PARTNER (Responsive Comparison Table)        |
| | Partner | Kategori | Domain Tujuan | Catatan | Aksi |           |
+-------------------------------------------------------------------+
| [Social Dock: Bermanfaat | Diskusi | Simpan | Bagikan]            |
| [Diskusi Pembaca Bebas Spam]                                      |
+-------------------------------------------------------------------+
```

---

## E. Database Schema

Seluruh tabel dirancang kompatibel dengan MySQL/MariaDB PDO (`InnoDB`, `utf8mb4_unicode_ci`) dan terintegrasi langsung dengan tabel eksisting `affiliate_offers` dan `editorial_articles`:

1. **`affiliate_merchants`**: Master merchant & program (`id`, `slug`, `name`, `region` enum `domestic`/`international`, `allowed_domains`, `network_name`, `default_commission_pct`, `cookie_days`, `health_status`, `last_checked_at`, `is_active`).
2. **`affiliate_click_events`**: Log klik terverifikasi bebas bot (`id`, `offer_id`, `article_slug`, `placement`, `visitor_hash`, `traffic_source`, `country_code`, `utm_source`, `utm_campaign`, `created_at`) dengan indeks komposit `(created_at, offer_id)` dan `(article_slug, created_at)`.
3. **`affiliate_conversions`**: Buku besar komisi yang memisahkan estimasi dan konfirmasi (`id`, `offer_id`, `article_slug`, `merchant_name`, `category`, `country_code`, `order_value_idr`, `estimated_commission_idr`, `confirmed_commission_idr`, `status` enum `pending`/`confirmed`/`reversed`, `merchant_ref`, `event_date`, `reconciled_at`).
4. **`article_analytics_events`**: Telemetri baca ala Medium berorientasi privasi (`id`, `article_slug`, `visitor_hash`, `is_returning`, `read_seconds`, `max_scroll_pct`, `is_read`, `traffic_source`, `country_code`, `event_date`) dengan unique/composite index `(article_slug, event_date, visitor_hash)`.

---

## F. Technical Architecture (Modular PHP Native)

Tanpa migrasi framework agar biaya operasional tetap Rp 0 dan TTFB cepat:

- **Content Management**: `app_core/editorial_trends.php`, `public_html/artikel.php`
- **Affiliate Management**: `app_core/affiliates.php` (katalog kartu, deteksi kategori, domain cleaner)
- **Editorial Commerce & Analytics Engine**: `app_core/editorial_commerce.php` (skema, filter bot, renderer commerce kontekstual, agregator metrik Medium, rekonsiliasi komisi)
- **Redirect Service**: `public_html/go.php` (`/partner/{id}` dengan rate limiting, validasi URL publik anti-open-redirect, pencatatan atribusi klik, 302 redirect)
- **Reader Telemetry Endpoint**: `public_html/api_article_telemetry.php` (`sendBeacon` ringan, bebas penyimpanan IP mentah)
- **Admin Dashboard**: `public_html/admin.php?tab=partner` (KPI pendapatan estimasi vs terkonfirmasi, funnel konversi, filter tanggal/kategori/merchant, form rekonsiliasi komisi)

---

## G. Affiliate Link Management Workflow

1. **Registrasi & Validasi**: Admin menempelkan URL afiliasi resmi -> sistem memvalidasi skema HTTPS publik (`validate_affiliate_url` + `is_public_external_url`) sehingga tidak dapat disalahgunakan sebagai open redirect.
2. **Pemetaan Atribusi**: Setiap tautan keluar melalui `/partner/{id}` dapat membawa parameter opsional `art` (slug artikel), `placement` (`editorial_inline`, `editorial_table`, `partner_hub`), `utm_source`, dan `utm_campaign`.
3. **Monitoring Kesehatan Tautan**: Kolom `health_status` dan `last_checked_at` pada `affiliate_merchants` mendukung pengecekan berkala (status HTTP 200/301/302 vs 404/410/timeout) untuk menonaktifkan tautan kedaluwarsa sebelum merugikan pengalaman pembaca.
4. **Rekonsiliasi Komisi**: Pendapatan awal dicatat sebagai `pending` (`estimated_commission_idr`), lalu diperbarui menjadi `confirmed` (`confirmed_commission_idr`) atau `reversed` setelah laporan resmi dari jaringan afiliasi diterbitkan.

---

## H. Analytics Specification (Medium-Grade)

| Metrik | Definisi Operasional | Perlindungan Kualitas Data |
| :--- | :--- | :--- |
| Total Views | Jumlah pemuatan artikel valid | Mengabaikan bot/crawler & sesi admin internal |
| Unique Visitors | Jumlah `visitor_hash` unik per hari | Hash SHA-256 dengan salt harian (tidak menyimpan IP mentah) |
| Reads | Sesi dengan `read_seconds >= 30` DAN `max_scroll_pct >= 60` | Mengukur pembacaan nyata, bukan sekadar klik pantul |
| Read Ratio | `(Reads / Total Views) x 100%` | Indikator utama kualitas editorial |
| Average Reading Time | Rata-rata durasi baca aktif (dibatasi maks. 1800 detik/sesi) | Mencegah distorsi tab terbuka semalaman |
| Scroll Depth | Rata-rata persentase kedalaman gulir maksimum (`0-100%`) | Dikirim sekali saat `pagehide` via `sendBeacon` |
| Affiliate Clicks & CTR | Klik valid `/partner/{id}` dibagi Views (`Clicks / Views x 100%`) | Rate-limit per IP+ID untuk mencegah klik ganda |
| Conversion Rate | `(Konversi Terkonfirmasi / Affiliate Clicks) x 100%` | Diperbarui melalui rekonsiliasi laporan merchant |
| Estimated vs Confirmed Commission | Dua kolom terpisah di database dan dashboard | Tidak pernah mencampur angka estimasi dengan angka terkonfirmasi |
| Revenue per 1.000 Views (RPM) | `(Confirmed Commission / Total Views) x 1000` | Digunakan untuk prioritas optimasi artikel bernilai tinggi |

---

## I. Security & Compliance Checklist

- **UU No. 8 Tahun 1999 (Perlindungan Konsumen)** & **PP No. 80 Tahun 2019 (PMSE)**: Informasi produk/partner jujur, tidak menyesatkan, membedakan konten editorial dan rekomendasi afiliasi.
- **FTC Endorsement Guides (Pasar AS/Global)**: Disclosure jelas di awal/konteks rekomendasi dengan bahasa lugas ("VIST may earn a commission at no extra cost to you").
- **GDPR & UU PDP Indonesia**: Analitik bebas pelacakan lintas-situs, tanpa penyimpanan alamat IP mentah di tabel analitik, retensi data log klik & sesi baca 180 hari (pembersihan terjadwal).
- **SEO & Atribut Tautan**: Seluruh tautan komersial menggunakan `rel="sponsored noopener noreferrer"` dan `target="_blank"`.
- **Keamanan Aplikasi**: Autentikasi admin + RBAC, proteksi CSRF pada seluruh mutasi, output encoding `e()`, prepared statements PDO (`ATTR_EMULATE_PREPARES => false`), rate limiting pada `/partner/{id}` dan `/api_article_telemetry.php`, audit logging, serta validasi anti-open-redirect.

---

## J. Implementation Roadmap

1. **Fase 1 (Selesai di v10.77.0)**: Redesign Marketplace Partner 16:10, transparansi domain eksternal, WCAG 2.2 AA tabs, dan disclosure progresif.
2. **Fase 2 (Selesai di v10.78.0)**: Mesin Editorial Commerce kontekstual di `artikel.php`, tabel perbandingan responsif, telemetri baca ala Medium (`api_article_telemetry.php`), pelacakan atribusi artikel di `go.php`, dan dashboard analitik serta rekonsiliasi komisi di `admin.php`.
3. **Fase 3 (Operasional Lanjutan)**: Aktivasi akun resmi jaringan domestik & internasional, penjadwalan cron cek kesehatan tautan (link health monitor), serta impor CSV laporan komisi bulanan.
4. **Fase 4 (Optimasi Berbasis Data)**: Evaluasi rutin artikel *high-traffic / low-CTR* dan *high-CTR / low-conversion*, serta eksperimen etis variasi penempatan dan salinan CTA.

---

## K. Revenue Forecasting Model (Simulasi Transparan)

> **Pernyataan Penting**: Seluruh angka di bawah ini adalah **model simulasi matematis (proyeksi)** untuk perencanaan kapasitas, **bukan janji atau jaminan pendapatan**. Pendapatan aktual bergantung penuh pada volume trafik organik nyata, kualitas kecocokan intent, tingkat konversi merchant, dan tingkat pembatalan transaksi.

### Rumus Dasar
- $\text{Affiliate Clicks} = \text{Views} \times \text{CTR}$
- $\text{Conversions} = \text{Affiliate Clicks} \times \text{CR}$
- $\text{Projected Commission} = \text{Conversions} \times \text{AOV} \times c$
- $\text{RPM} = \frac{\text{Projected Commission}}{\text{Views}} \times 1.000$

### Skenario Simulasi Bulanan (Ilustrasi Asumsi Campuran Travel & Oleh-Oleh)

| Skenario | Asumsi Views/Bulan | Asumsi CTR | Asumsi CR | Asumsi Rata-Rata Nilai Transaksi (AOV) | Asumsi Komisi Efektif ($c$) | Proyeksi Komisi/Bulan (Simulasi) | Proyeksi RPM |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| Konservatif (Tahap Awal) | 10.000 | 2,0% | 1,5% | Rp 450.000 | 3,0% | Rp 40.500 | Rp 4.050 |
| Moderat (Topical Authority) | 50.000 | 3,0% | 2,0% | Rp 650.000 | 3,5% | Rp 682.500 | Rp 13.650 |
| Pertumbuhan (Domestik + Global) | 200.000 | 3,5% | 2,5% | Rp 950.000 | 4,0% | Rp 6.650.000 | Rp 33.250 |

Status pelaporan di dashboard VIST selalu memisahkan tiga kategori secara tegas: **Proyeksi** (dokumen perencanaan), **Estimasi** (`estimated_commission_idr`, status `pending`), dan **Pendapatan Aktual Terkonfirmasi** (`confirmed_commission_idr`, status `confirmed` setelah rekonsiliasi merchant).
