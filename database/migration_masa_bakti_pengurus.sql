-- Migrasi Non-Destruktif: Tabel Riwayat Kepengurusan & Masa Bakti Pengurus PMI
-- Jalankan: /Applications/MAMP/Library/bin/mysql80/bin/mysql -u root -proot --socket=/Applications/MAMP/tmp/mysql/mysql.sock < /Applications/MAMP/htdocs/siagapmi/database/migration_masa_bakti_pengurus.sql

USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `riwayat_kepengurusan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `kabkota_id` INT UNSIGNED NULL,
  `label_periode` VARCHAR(40) NOT NULL,
  `periode_mulai` DATE NULL,
  `periode_selesai` DATE NOT NULL,
  `jabatan` VARCHAR(100) NOT NULL,
  `nomor_sk` VARCHAR(120) NULL,
  `status_periode` ENUM('AKTIF','DEMISIONER','PAW_BERHENTI','PAW_PENGGANTI') NOT NULL DEFAULT 'AKTIF',
  `catatan` TEXT NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_kepengurusan_user` (`user_id`),
  KEY `idx_kepengurusan_kab_status` (`kabkota_id`, `status_periode`, `periode_selesai`),
  CONSTRAINT `fk_kepengurusan_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_kepengurusan_kab` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_kepengurusan_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed masa bakti aktif (2025-2030) untuk sampel Sekretaris Provinsi & Kota Semarang
UPDATE `profil_detail` p
INNER JOIN `users` u ON u.id = p.user_id
SET p.`masa_bakti_selesai` = '2030-12-31'
WHERE u.`unsur_sdm` = 'PENGURUS' AND p.`masa_bakti_selesai` IS NULL;

INSERT INTO `riwayat_kepengurusan` (`user_id`, `kabkota_id`, `label_periode`, `periode_mulai`, `periode_selesai`, `jabatan`, `nomor_sk`, `status_periode`, `catatan`)
SELECT u.id, u.kabkota_id, '2025-2030', '2025-01-01', '2030-12-31', COALESCE(p.jabatan_struktural, 'Sekretaris'), 'SK-PMI-2025-001', 'AKTIF', 'Periode Kepengurusan Aktif'
FROM `users` u
LEFT JOIN `profil_detail` p ON p.user_id = u.id
WHERE u.nik IN ('3374010202760002', '3374020404790004')
  AND NOT EXISTS (
    SELECT 1 FROM `riwayat_kepengurusan` rk WHERE rk.user_id = u.id AND rk.periode_selesai = '2030-12-31'
  );
