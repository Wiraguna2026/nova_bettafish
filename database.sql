-- Database: db_ikan_cupang
-- Sistem Penjualan Ikan Hias Cupang (SDS Kelompok 4)

CREATE DATABASE IF NOT EXISTS `db_ikan_cupang`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_ikan_cupang`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `klaim_garansi`;
DROP TABLE IF EXISTS `notifikasi_pembayaran`;
DROP TABLE IF EXISTS `pembayaran`;
DROP TABLE IF EXISTS `pengiriman`;
DROP TABLE IF EXISTS `detail_transaksi`;
DROP TABLE IF EXISTS `transaksi`;
DROP TABLE IF EXISTS `ikan`;
DROP TABLE IF EXISTS `pelanggan`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel pelanggan
CREATE TABLE `pelanggan` (
  `idPelanggan` INT NOT NULL AUTO_INCREMENT,
  `kodePelanggan` VARCHAR(20) NOT NULL UNIQUE,
  `nama` VARCHAR(100) NOT NULL,
  `noKontak` VARCHAR(25) NOT NULL UNIQUE,
  `alamat` TEXT NOT NULL,
  PRIMARY KEY (`idPelanggan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel ikan
CREATE TABLE `ikan` (
  `idIkan` INT NOT NULL AUTO_INCREMENT,
  `kodeIkan` VARCHAR(20) NOT NULL UNIQUE,
  `jenis` VARCHAR(100) NOT NULL,
  `ukuran` INT NOT NULL COMMENT 'Ukuran dalam cm',
  `harga` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `hargaModal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `jumlahStok` INT NOT NULL DEFAULT 0,
  `status` ENUM('siap dijual', 'dipesan', 'terjual') NOT NULL DEFAULT 'siap dijual',
  `foto` VARCHAR(255) DEFAULT NULL,
  `video` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`idIkan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel transaksi
CREATE TABLE `transaksi` (
  `idTransaksi` INT NOT NULL AUTO_INCREMENT,
  `noTransaksi` VARCHAR(30) NOT NULL UNIQUE,
  `idPelanggan` INT NOT NULL,
  `tglTransaksi` DATE NOT NULL,
  `penyerahan` ENUM('Ambil di tempat', 'Dikirim') NOT NULL DEFAULT 'Ambil di tempat',
  `totalPembayaran` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`idTransaksi`),
  KEY `idx_transaksi_pelanggan` (`idPelanggan`),
  CONSTRAINT `fk_transaksi_pelanggan`
    FOREIGN KEY (`idPelanggan`) REFERENCES `pelanggan` (`idPelanggan`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel detail_transaksi
CREATE TABLE `detail_transaksi` (
  `idDetail` INT NOT NULL AUTO_INCREMENT,
  `idTransaksi` INT NOT NULL,
  `idIkan` INT NOT NULL,
  `jumlah` INT NOT NULL,
  `hargaSatuan` DECIMAL(12,2) NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`idDetail`),
  KEY `idx_detail_transaksi` (`idTransaksi`),
  KEY `idx_detail_ikan` (`idIkan`),
  CONSTRAINT `fk_detail_transaksi`
    FOREIGN KEY (`idTransaksi`) REFERENCES `transaksi` (`idTransaksi`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_detail_ikan`
    FOREIGN KEY (`idIkan`) REFERENCES `ikan` (`idIkan`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel pengiriman
CREATE TABLE `pengiriman` (
  `idPengiriman` INT NOT NULL AUTO_INCREMENT,
  `idTransaksi` INT NOT NULL,
  `alamatTujuan` TEXT NOT NULL,
  `jasaPengiriman` VARCHAR(80) NOT NULL,
  `biayaOngkir` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `biayaPacking` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `nomorResi` VARCHAR(60) DEFAULT NULL,
  `statusPengiriman` ENUM('dikemas', 'dikirim', 'diterima') NOT NULL DEFAULT 'dikemas',
  PRIMARY KEY (`idPengiriman`),
  UNIQUE KEY `uniq_pengiriman_transaksi` (`idTransaksi`),
  CONSTRAINT `fk_pengiriman_transaksi`
    FOREIGN KEY (`idTransaksi`) REFERENCES `transaksi` (`idTransaksi`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel pembayaran
CREATE TABLE `pembayaran` (
  `idPembayaran` INT NOT NULL AUTO_INCREMENT,
  `idTransaksi` INT NOT NULL,
  `tglPembayaran` DATETIME DEFAULT NULL,
  `metode` ENUM('GoPay', 'BRImo') NOT NULL DEFAULT 'GoPay',
  `jumlah` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('menunggu', 'lunas', 'gagal') NOT NULL DEFAULT 'menunggu',
  `batasWaktu` DATETIME DEFAULT NULL,
  PRIMARY KEY (`idPembayaran`),
  UNIQUE KEY `uniq_pembayaran_transaksi` (`idTransaksi`),
  CONSTRAINT `fk_pembayaran_transaksi`
    FOREIGN KEY (`idTransaksi`) REFERENCES `transaksi` (`idTransaksi`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel notifikasi_pembayaran
CREATE TABLE `notifikasi_pembayaran` (
  `idNotifikasi` INT NOT NULL AUTO_INCREMENT,
  `idTransaksi` INT NOT NULL,
  `tglDiterima` DATETIME NOT NULL,
  `sumber` VARCHAR(50) NOT NULL,
  `referensiGateway` VARCHAR(80) NOT NULL,
  `keterangan` TEXT,
  `status` VARCHAR(30) NOT NULL,
  PRIMARY KEY (`idNotifikasi`),
  KEY `idx_notifikasi_transaksi` (`idTransaksi`),
  CONSTRAINT `fk_notifikasi_transaksi`
    FOREIGN KEY (`idTransaksi`) REFERENCES `transaksi` (`idTransaksi`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel klaim_garansi
CREATE TABLE `klaim_garansi` (
  `idKlaim` INT NOT NULL AUTO_INCREMENT,
  `noKlaim` VARCHAR(30) NOT NULL UNIQUE,
  `idTransaksi` INT NOT NULL,
  `tglKlaim` DATE NOT NULL,
  `keterangan` TEXT NOT NULL,
  `videoUnboxing` VARCHAR(255) DEFAULT NULL,
  `statusValidasiVideo` ENUM('Belum diperiksa', 'Valid', 'Tidak valid') NOT NULL DEFAULT 'Belum diperiksa',
  `statusKlaim` ENUM('menunggu validasi', 'layak', 'tidak layak', 'menunggu bukti') NOT NULL DEFAULT 'menunggu validasi',
  `tindakLanjut` ENUM('Pengembalian dana', 'Penggantian ikan', '-') NOT NULL DEFAULT '-',
  `hasilValidasi` TEXT,
  `nominalPengembalian` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`idKlaim`),
  KEY `idx_klaim_transaksi` (`idTransaksi`),
  CONSTRAINT `fk_klaim_transaksi`
    FOREIGN KEY (`idTransaksi`) REFERENCES `transaksi` (`idTransaksi`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- DATA CONTOH (Sesuai Rancangan Desain SDS Kelompok 4)
-- ============================================================

-- Data Pelanggan
INSERT INTO `pelanggan` (`idPelanggan`, `kodePelanggan`, `nama`, `noKontak`, `alamat`) VALUES
(1, 'PLG-001', 'Rina Wulandari', '081200000001', 'Jl. Melati No. 12, Bandung'),
(2, 'PLG-002', 'Dimas Pratama', '081200000002', 'Bandung'),
(3, 'PLG-003', 'Ayu Lestari', '081200000003', 'Cimahi');

-- Data Ikan
INSERT INTO `ikan` (`idIkan`, `kodeIkan`, `jenis`, `ukuran`, `harga`, `hargaModal`, `jumlahStok`, `status`, `foto`, `video`) VALUES
(1, 'CPG-001', 'Halfmoon Blue', 6, 85000.00, 45000.00, 5, 'siap dijual', NULL, NULL),
(2, 'CPG-002', 'Plakat Red Dragon', 5, 95000.00, 50000.00, 3, 'siap dijual', NULL, NULL),
(3, 'CPG-003', 'Crowntail Black Samurai', 6, 120000.00, 65000.00, 1, 'dipesan', NULL, NULL),
(4, 'CPG-004', 'Giant Copper', 8, 150000.00, 80000.00, 0, 'terjual', NULL, NULL);

-- Data Transaksi
INSERT INTO `transaksi` (`idTransaksi`, `noTransaksi`, `idPelanggan`, `tglTransaksi`, `penyerahan`, `totalPembayaran`) VALUES
(1, 'TRX-2026-017', 3, '2026-12-10', 'Ambil di tempat', 150000.00),
(2, 'TRX-2026-018', 1, '2026-12-15', 'Dikirim', 205000.00),
(3, 'TRX-2026-019', 2, '2026-12-20', 'Ambil di tempat', 95000.00);

-- Data Detail Transaksi
INSERT INTO `detail_transaksi` (`idDetail`, `idTransaksi`, `idIkan`, `jumlah`, `hargaSatuan`, `subtotal`) VALUES
(1, 1, 4, 1, 150000.00, 150000.00),
(2, 2, 1, 2, 85000.00, 170000.00),
(3, 3, 2, 1, 95000.00, 95000.00);

-- Data Pengiriman
INSERT INTO `pengiriman` (`idPengiriman`, `idTransaksi`, `alamatTujuan`, `jasaPengiriman`, `biayaOngkir`, `biayaPacking`, `nomorResi`, `statusPengiriman`) VALUES
(1, 2, 'Jl. Melati No. 12, Bandung', 'JNE YES', 25000.00, 10000.00, 'JNE8829104451', 'diterima');

-- Data Pembayaran
INSERT INTO `pembayaran` (`idPembayaran`, `idTransaksi`, `tglPembayaran`, `metode`, `jumlah`, `status`, `batasWaktu`) VALUES
(1, 1, '2026-12-10 14:20:00', 'GoPay', 150000.00, 'lunas', '2026-12-11 14:00:00'),
(2, 2, '2026-12-15 10:12:00', 'BRImo', 205000.00, 'lunas', '2026-12-16 09:30:00'),
(3, 3, NULL, 'GoPay', 95000.00, 'menunggu', '2026-12-22 23:59:00');

-- Data Notifikasi Pembayaran
INSERT INTO `notifikasi_pembayaran` (`idNotifikasi`, `idTransaksi`, `tglDiterima`, `sumber`, `referensiGateway`, `keterangan`, `status`) VALUES
(1, 1, '2026-12-10 14:20:15', 'GoPay Gateway', 'GP-20261210-0017', 'Pembayaran otomatis terverifikasi lunas.', 'lunas'),
(2, 2, '2026-12-15 10:12:08', 'BRImo Webhook', 'BRI-20261215-0018', 'Transfer virtual account BRImo diterima penuh.', 'lunas'),
(3, 3, '2026-12-20 09:05:00', 'Sistem', 'INV-20261220-0019', 'Tagihan dibuat, menunggu pembayaran pelanggan.', 'menunggu');

-- Data Klaim Garansi
INSERT INTO `klaim_garansi` (`idKlaim`, `noKlaim`, `idTransaksi`, `tglKlaim`, `keterangan`, `videoUnboxing`, `statusValidasiVideo`, `statusKlaim`, `tindakLanjut`, `hasilValidasi`, `nominalPengembalian`) VALUES
(1, 'KLM-2026-003', 2, '2026-12-17', 'Satu ekor Halfmoon Blue ditemukan mati saat paket dibuka setelah pengiriman JNE YES.', NULL, 'Belum diperiksa', 'menunggu validasi', '-', NULL, 170000.00);
