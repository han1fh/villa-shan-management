# Villa Shan Property Management System

Proyek Mata Kuliah Basis Data (KOM120F)

Kelompok 8 – Paralel P6
Program Studi Statistika dan Sains Data
IPB University – 2026

## Deskripsi Proyek
Villa Shan Property Management System merupakan aplikasi berbasis web untuk mendukung pengelolaan operasional penyewaan villa secara terintegrasi menggunakan PHP dan PostgreSQL.

## Proses Bisnis Utama
Pengelolaan Reservasi Penyewaan Villa, mulai dari pencatatan data tamu, pengecekan ketersediaan villa, pembuatan reservasi, perhitungan tagihan, hingga pencatatan pembayaran.

## Fitur Utama
- CRUD data reservasi
- CRUD data tamu
- Pengelolaan tamu langsung dan tamu broker
- Kalender reservasi mingguan dan bulanan
- Pencegahan double booking
- Perhitungan tagihan dan denda kapasitas otomatis
- Pencatatan pembayaran DP dan pelunasan
- Pengelolaan tarif, fasilitas, dan layanan tambahan
- Pencatatan pengeluaran dan laporan operasional

## Teknologi
- PHP Native
- HTML, CSS, JavaScript
- PostgreSQL
- PDO PostgreSQL
- XAMPP
- DBeaver

## Struktur Folder
```text
villa-shan-management/
├── assets/
├── config/
├── pages/
├── database/
│   └── db_penyewaan_villa.sql
├── index.php
└── README.md
```

## Cara Menjalankan Aplikasi
1. Download atau clone repository ini.
2. Ubah nama folder menjadi villa_shan dan pindahkan ke direktori htdocs XAMPP.
3. Jalankan PostgreSQL.
4. Buat database db_penyewaan_villa.
5. Import file SQL pada folder database menggunakan psql atau fasilitas restore yang mendukung plain SQL.
6. Sesuaikan host, port, username, dan password pada config/database.php.
7. Pastikan ekstensi PDO PostgreSQL aktif.
8. Jalankan Apache melalui XAMPP.
9. Buka http://localhost/villa_shan/ melalui browser.

## Catatan
Repository ini digunakan untuk dokumentasi dan penilaian proyek Basis Data. Konfigurasi kredensial dan data pribadi tidak disertakan dalam versi publik.
