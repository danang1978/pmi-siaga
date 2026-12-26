-- Migrasi Non-Destruktif: Tipe ST (Satuan/Kelompok), Approval Kepala Markas, & TTD Sekretaris
USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

ALTER TABLE `penugasan`
  ADD COLUMN `tipe_st` ENUM('SATUAN','KELOMPOK') NOT NULL DEFAULT 'KELOMPOK' AFTER `kabkota_id`,
  ADD COLUMN `approved_kamarkas_by` INT UNSIGNED NULL AFTER `approved_by`,
  ADD COLUMN `approved_kamarkas_at` DATETIME NULL AFTER `approved_kamarkas_by`,
  ADD COLUMN `nama_kepala_markas` VARCHAR(150) NULL AFTER `approved_kamarkas_at`,
  ADD COLUMN `nama_sekretaris` VARCHAR(150) NULL AFTER `nama_kepala_markas`,
  ADD COLUMN `catatan_approval` TEXT NULL AFTER `nama_sekretaris`,
  ADD INDEX `idx_penugasan_tingkat_kab_st_id` (`tingkat`, `kabkota_id`, `status_st`, `id`),
  ADD CONSTRAINT `fk_penugasan_kamarkas_by` FOREIGN KEY (`approved_kamarkas_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
