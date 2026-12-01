-- Database: pengaduan_sekolah
-- Sistem Pengaduan Layanan Sekolah (Versi 1.0)
-- Aman dijalankan pada database yang belum ada tanpa menimpa tabel/data yang sudah ada.
-- Catatan akun dummy (kata sandi sebelum hash):
--   admin    : admin123
--   petugas  : petugas123
--   pelapor1 : pelapor123
--   pelapor2 : pelapor123

CREATE DATABASE IF NOT EXISTS `pengaduan_sekolah`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `pengaduan_sekolah`;

-- Tabel users
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nama` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'petugas', 'pelapor') NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel categories
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nama_kategori` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_nama` (`nama_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel complaints
CREATE TABLE IF NOT EXISTS `complaints` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nomor_pengaduan` VARCHAR(30) NOT NULL,
  `user_id` INT NOT NULL,
  `category_id` INT NOT NULL,
  `judul` VARCHAR(150) NOT NULL,
  `isi` TEXT NOT NULL,
  `foto` VARCHAR(255) DEFAULT NULL,
  `tanggal` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` ENUM('Baru', 'Diproses', 'Selesai') NOT NULL DEFAULT 'Baru',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_complaints_nomor` (`nomor_pengaduan`),
  KEY `idx_complaints_user_id` (`user_id`),
  KEY `idx_complaints_category_id` (`category_id`),
  KEY `idx_complaints_status` (`status`),
  CONSTRAINT `fk_complaints_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_complaints_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data Awal: Users
INSERT IGNORE INTO `users` (`id`, `nama`, `username`, `password`, `role`) VALUES
(1, 'Administrator Sekolah', 'admin', '$2y$12$aEbpMDahGn4Cfi6b6kthG.xbjjIaRRfw1sbKK33z5caq8nuGMAO9G', 'admin'),
(2, 'Budi Santoso', 'petugas', '$2y$12$WA5S.pkHhiSYaoVWRzLIGO08VaeapPVDCroutqtJFujJJqq.pnZJO', 'petugas'),
(3, 'Siti Rahmawati', 'pelapor1', '$2y$12$qdBKdgC/G.dTWi/hO.S7ueLfzRWYmzIJ1gnDR6CImy1Y1cbWHsAdu', 'pelapor'),
(4, 'Andi Pratama', 'pelapor2', '$2y$12$qdBKdgC/G.dTWi/hO.S7ueLfzRWYmzIJ1gnDR6CImy1Y1cbWHsAdu', 'pelapor');

-- Data Awal: Categories
INSERT IGNORE INTO `categories` (`id`, `nama_kategori`) VALUES
(1, 'Sarana & Prasarana'),
(2, 'Kebersihan'),
(3, 'Layanan Akademik'),
(4, 'Keamanan');

-- Data Awal: Complaints (contoh uji awal)
INSERT IGNORE INTO `complaints` (`id`, `nomor_pengaduan`, `user_id`, `category_id`, `judul`, `isi`, `tanggal`, `status`) VALUES
(1, 'PGD-20261201-001', 3, 1, 'Proyektor Ruang XI RPL 2 Redup', 'Lampu proyektor di ruang XI RPL 2 terlihat sangat redup sejak pagi sehingga materi presentasi sulit dibaca dari bangku belakang.', '2026-12-01 07:15:00', 'Baru'),
(2, 'PGD-20261201-002', 3, 2, 'Keran Air Toilet Lantai 2 Bocor', 'Keran pada bilik kedua toilet siswa lantai 2 gedung B menetes terus-menerus dan membuat lantai licin.', '2026-12-01 07:30:00', 'Diproses'),
(3, 'PGD-20261201-003', 4, 3, 'Sinkronisasi Data Kartu Pelajar', 'Nama pada draf kartu pelajar belum sesuai dengan ejaan akta kelahiran. Mohon dibantu pembaruan di bagian tata usaha.', '2026-12-01 07:45:00', 'Selesai');
