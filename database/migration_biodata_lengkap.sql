-- Migrasi Non-Destruktif: Penambahan Field Biodata Lengkap (Jenis Kelamin, Agama, Disabilitas, Kontak Darurat)
USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

ALTER TABLE `profil_detail`
  ADD COLUMN `jenis_kelamin` ENUM('L','P') NULL AFTER `nama_lengkap`,
  ADD COLUMN `agama` ENUM('ISLAM','KRISTEN','KATOLIK','HINDU','BUDDHA','KONGHUCU','LAINNYA') NULL AFTER `jenis_kelamin`,
  ADD COLUMN `status_pernikahan` ENUM('BELUM_MENIKAH','MENIKAH','CERAI_HIDUP','CERAI_MATI') NULL AFTER `agama`,
  ADD COLUMN `pendidikan_terakhir` VARCHAR(40) NULL AFTER `status_pernikahan`,
  ADD COLUMN `rhesus` ENUM('+','-','TIDAK_TAHU') NULL DEFAULT 'TIDAK_TAHU' AFTER `gol_darah`,
  ADD COLUMN `status_disabilitas` ENUM('TIDAK','YA') NOT NULL DEFAULT 'TIDAK' AFTER `rhesus`,
  ADD COLUMN `jenis_disabilitas` VARCHAR(160) NULL AFTER `status_disabilitas`,
  ADD COLUMN `kontak_darurat_nama` VARCHAR(120) NULL AFTER `profesi_keahlian`,
  ADD COLUMN `kontak_darurat_hp` VARCHAR(25) NULL AFTER `kontak_darurat_nama`,
  ADD COLUMN `kontak_darurat_hubungan` VARCHAR(50) NULL AFTER `kontak_darurat_hp`;
