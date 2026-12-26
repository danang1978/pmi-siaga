-- Migrasi Non-Destruktif: Tabel Riwayat Diklat & Penghargaan Anggota
USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `riwayat_diklat` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `nama_diklat` VARCHAR(160) NOT NULL,
  `kategori_diklat` ENUM('DASAR','SPESIALISASI','MANAJEMEN','KEPEMIMPINAN','LAINNYA') NOT NULL DEFAULT 'DASAR',
  `penyelenggara` VARCHAR(160) NOT NULL,
  `tanggal_mulai` DATE NULL,
  `tanggal_selesai` DATE NULL,
  `nomor_sertifikat` VARCHAR(100) NULL,
  `keterangan` TEXT NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_diklat_user` (`user_id`),
  CONSTRAINT `fk_diklat_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_diklat_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `riwayat_penghargaan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `nama_penghargaan` VARCHAR(160) NOT NULL,
  `tingkat` ENUM('UNIT','KABKOTA','PROVINSI','NASIONAL','INTERNASIONAL') NOT NULL DEFAULT 'KABKOTA',
  `pemberi` VARCHAR(160) NOT NULL,
  `tanggal_terima` DATE NULL,
  `nomor_piagam` VARCHAR(100) NULL,
  `keterangan` TEXT NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_penghargaan_user` (`user_id`),
  CONSTRAINT `fk_penghargaan_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_penghargaan_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data sampel untuk personil demo (Andi Pratama, id = 5)
INSERT INTO `riwayat_diklat` (`user_id`, `nama_diklat`, `kategori_diklat`, `penyelenggara`, `tanggal_mulai`, `tanggal_selesai`, `nomor_sertifikat`)
SELECT `id`, 'Diklat Dasar KSR PMI', 'DASAR', 'PMI Kota Semarang', '2021-06-10', '2021-06-15', 'SERT-KSR-2021-045'
FROM `users` WHERE `id` = 5 LIMIT 1;

INSERT INTO `riwayat_diklat` (`user_id`, `nama_diklat`, `kategori_diklat`, `penyelenggara`, `tanggal_mulai`, `tanggal_selesai`, `nomor_sertifikat`)
SELECT `id`, 'Pelatihan Pertolongan Pertama & Evakuasi Bencana', 'SPESIALISASI', 'PMI Provinsi Jawa Tengah', '2023-08-01', '2023-08-05', 'SERT-PP-JTG-2023-112'
FROM `users` WHERE `id` = 5 LIMIT 1;

INSERT INTO `riwayat_penghargaan` (`user_id`, `nama_penghargaan`, `tingkat`, `pemberi`, `tanggal_terima`, `nomor_piagam`, `keterangan`)
SELECT `id`, 'Piagam Relawan Siaga Bencana Banjir Pantura', 'PROVINSI', 'PMI Provinsi Jawa Tengah', '2024-03-20', 'PIAGAM-JTG-2024-018', 'Kontribusi aktif evakuasi dan pelayanan posko banjir.'
FROM `users` WHERE `id` = 5 LIMIT 1;
