-- Migrasi Non-Destruktif: Penambahan Kolom Alamat Wilayah (Provinsi, Kab/Kota, Kecamatan, Desa/Kelurahan)
USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

ALTER TABLE `profil_detail`
  ADD COLUMN `alamat_provinsi` VARCHAR(100) NULL AFTER `alamat`,
  ADD COLUMN `alamat_kabkota` VARCHAR(100) NULL AFTER `alamat_provinsi`,
  ADD COLUMN `alamat_kecamatan` VARCHAR(100) NULL AFTER `alamat_kabkota`,
  ADD COLUMN `alamat_desa` VARCHAR(120) NULL AFTER `alamat_kecamatan`;
