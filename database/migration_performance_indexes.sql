-- Migrasi Index Performa untuk Skala Ratusan Juta Baris
USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

ALTER TABLE `users`
  ADD INDEX `idx_users_role_unsur_id` (`role`, `unsur_sdm`, `id`),
  ADD INDEX `idx_users_kab_role_unsur_id` (`kabkota_id`, `role`, `unsur_sdm`, `id`),
  ADD INDEX `idx_users_role_status_id` (`role`, `status_keanggotaan`, `id`);

ALTER TABLE `profil_detail`
  ADD INDEX `idx_profil_nama` (`nama_lengkap`);
