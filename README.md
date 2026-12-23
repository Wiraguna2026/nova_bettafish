# Sistem Penjualan Ikan Hias Cupang (SDS Kelompok 4)

Aplikasi web PHP 8+ Native dengan database MySQL untuk dijalankan di XAMPP lokal.

## Cara Menjalankan di XAMPP
1. Salin folder `sistem-cupang` ke `C:\xampp\htdocs\sistem-cupang`.
2. Buka **XAMPP Control Panel**, lalu klik **Start** pada **Apache** dan **MySQL**.
3. Buka phpMyAdmin di `http://localhost/phpmyadmin`.
4. Klik tab **Import**, pilih file `database.sql` dari folder `sistem-cupang`, lalu klik **Go** / **Import**.
   - Database yang dibuat otomatis: `db_ikan_cupang` (8 tabel + data contoh).
5. Buka browser ke `http://localhost/sistem-cupang/`.
   - Jika belum login, otomatis diarahkan ke `login.php`.

## Akun Login Demo
- **Admin**: username `admin` | password `password123` (atau `cupang2026`)
- **Pemilik Toko**: username `pemilik` | password `password123` (atau `cupang2026`)

## Daftar Layar & Kode Keterlacakan
- **UI-00** — `login.php` (Masuk ke Akun)
- **UI-01** — `data_ikan.php` (Kelola Data Ikan)
- **UI-02** — `transaksi.php` (Entry Transaksi Penjualan)
- **UI-03** — `pengiriman.php` (Entry Pengiriman)
- **UI-04 / UI-04B** — `status_pembayaran.php` (Update Status Pembayaran & Konfirmasi Koreksi)
- **UI-05 / UI-05B** — `portal_pembayaran.php` (Entry Pembayaran Online — Portal Pelanggan)
- **UI-06** — `nota.php` (Cetak Nota / Bukti Penjualan)
- **UI-07** — `stok_ikan.php` (Kelola Stok Ikan)
- **UI-08** — `pelanggan.php` (Kelola Data Pelanggan)
- **UI-09** — `portal_klaim.php` (Ajukan Klaim Garansi — Portal Pelanggan)
- **UI-09B** — `klaim_garansi.php` (Kelola Klaim Garansi Ikan Mati — Admin)
- **UI-10** — `validasi_unboxing.php` (Validasi Video Unboxing)
- **UI-11** — `best_seller.php` (Informasi Best Seller)
- **UI-12** — `laporan_penjualan.php` (Laporan Penjualan + Ekspor CSV)
- **UI-13** — `laporan_pembayaran.php` (Laporan Pembayaran + Ekspor CSV)
- **UI-14** — `analisis.php` (Analisis Penjualan dan Stok)
