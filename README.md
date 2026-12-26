# VIST — Kunjungi Indonesiaku (*Visit My Indonesia*)

[![Website](https://img.shields.io/badge/Website-vist.my.id-0F766E?style=flat-square)](https://vist.my.id)
[![License: MIT](https://img.shields.io/badge/Code%20License-MIT-0369A1?style=flat-square)](./LICENSES.md)
[![Android App](https://img.shields.io/badge/Android-VIST%20Owner%20v1.1.0-047857?style=flat-square)](./android_owner_app)
[![Languages](https://img.shields.io/badge/Language-ID%20%7C%20EN-0F172A?style=flat-square)](https://vist.my.id/?lang=en)

**VIST (`vist.my.id`)** adalah direktori hunian, penginapan, destinasi wisata, serta kuliner dan oleh-oleh khas Nusantara yang dirancang cepat, ringan, bebas pelacak pihak ketiga, dan mendukung penuh dua bahasa (**Bahasa Indonesia & English**).

> *VIST (Visit My Indonesia) is a lightweight, privacy-first Indonesian lodging, travel destination, and local souvenir directory built with native PHP, MySQL, PWA, and a companion Android Owner App.*

## Fitur Utama

- **Direktori Hunian & Penginapan Lengkap:** Kategori Kos, Homestay, Apartemen, Vila, dan Penginapan di berbagai kawasan populer Indonesia dengan filter wilayah, harga, fasilitas, favorit, dan perbandingan properti.
- **Dwibahasa Penuh (ID / EN):** Seluruh antarmuka utama, navigasi, halaman legal, autentikasi, kartu destinasi, dan tautan partner mendukung perpindahan Bahasa Indonesia dan Bahasa Inggris secara konsisten.
- **100% Tanpa Pelacak Pihak Ketiga:** Tidak menggunakan skrip pelacakan pihak ketiga (nol Google Analytics, Meta Pixel, atau tracker eksternal). Statistik kunjungan dasar dikelola mandiri di server sendiri.
- **Progressive Web App (PWA) & Mode Gelap/Terang:** Mendukung instalasi langsung di ponsel, *service worker caching*, navigasi responsif, dan peralihan tema terang/gelap.
- **Keamanan Berlapis & Perlindungan Hak Cipta:** Dilengkapi verifikasi Cloudflare Turnstile, perlindungan CSRF, sanitasi input, proteksi anti-kloning/anti-hotlink open-source, serta kepatuhan halaman legal terhadap UU PDP No. 27/2022 dan UU ITE.
- **Aplikasi Android Pendamping (`VIST Owner`):** Aplikasi native Android (Kotlin + AndroidX + Material Components) untuk memudahkan pemilik properti mengelola listing dan memantau performa langsung dari ponsel.

## Arsitektur & Teknologi

| Komponen | Teknologi | Lisensi |
| :--- | :--- | :--- |
| **Backend Web** | PHP Native + MySQL (PDO) | MIT |
| **Frontend Web** | Vanilla JavaScript + Pure CSS (Zero Framework/NPM) | MIT |
| **Tipografi Web** | Plus Jakarta Sans & Outfit | SIL OFL 1.1 |
| **Identitas Visual & Ikon** | Vektor Geometri Kustom (`#30-L`) + Inter | Komersial Bebas / SIL OFL 1.1 |
| **Aplikasi Android** | Kotlin, AndroidX, Material Components | Apache 2.0 |
| **Proteksi Anti-Kloning** | Domain-Lock Guard, Host Check, `.htaccess` Anti-Hotlink | MIT |

## Struktur Repositori

```text
.
├── app_core/              Konfigurasi inti, koneksi basis data, keamanan, SEO, i18n, dan modul partner
├── public_html/           Halaman publik, aset CSS/JS/WebP, PWA manifest, dan service worker
├── android_owner_app/     Proyek Android native VIST Owner (Kotlin / Gradle)
├── scripts/               Skrip pemeriksaan sintaks dan deployment
├── .github/workflows/     Alur build otomatis APK VIST Owner
└── LICENSES.md            Manifest lengkap lisensi open-source komersial
```

## Instalasi Singkat

1. Salin `app_core/config.local.example.php` menjadi `app_core/config.local.php`, lalu isi kredensial basis data MySQL dan konfigurasi lingkungan lokal Anda (file `config.local.php` diabaikan oleh Git demi keamanan).
2. Arahkan *document root* web server ke direktori `public_html/`.
3. Pastikan ekstensi PHP `pdo_mysql`, `gd`, `fileinfo`, `mbstring`, dan `curl` aktif.
4. Untuk panduan deployment cPanel & Termux, lihat `PANDUAN_CPANEL.txt` dan `PANDUAN_TERMUX_GITHUB_CPANEL.txt`.

## Lisensi

Seluruh kode sumber inti VIST dirilis di bawah **MIT License**, komponen Android menggunakan **Apache License 2.0**, dan seluruh tipografi menggunakan **SIL Open Font License 1.1**. Rincian lengkap atribusi dan kepatuhan komersial tersedia di [`LICENSES.md`](./LICENSES.md) serta halaman [Spesifikasi Terbuka](https://vist.my.id/disclaimer#spesifikasi-terbuka).
