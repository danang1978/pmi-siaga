-- Migration: Tambah Role Kepala Markas, Jabatan Struktural (Kepala Markas / Sekretaris), & Sampel Data
-- Jalankan: /Applications/MAMP/Library/bin/mysql80/bin/mysql -u root -proot --socket=/Applications/MAMP/tmp/mysql/mysql.sock < /Applications/MAMP/htdocs/siagapmi/database/migration_kepala_markas.sql

USE `sim_sdm_pmi`;

-- 1. Tambah 'kepala_markas' ke ENUM users.role
ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('superadmin','admin_prov','admin_kabkota','kepala_markas','pimpinan','personil') NOT NULL DEFAULT 'personil';

-- 2. Tambah kolom jabatan_struktural di profil_detail (untuk PEGAWAI / PENGURUS)
ALTER TABLE `profil_detail`
  ADD COLUMN `jabatan_struktural` VARCHAR(100) NULL AFTER `profesi_keahlian`;

-- 3. Tambah role kepala_markas ke RBAC
INSERT IGNORE INTO `rbac_roles` (`role_key`, `nama_role`, `deskripsi`, `is_system`) VALUES
  ('kepala_markas', 'Kepala Markas', 'Menyetujui (approval) penerbitan Surat Tugas Provinsi/Kabupaten-Kota sesuai wilayah', 1);

INSERT IGNORE INTO `rbac_permissions` (`perm_key`, `nama_permission`, `grup_modul`, `deskripsi`) VALUES
  ('st.approve', 'Approve / Terbitkan Surat Tugas (Kepala Markas)', 'Penugasan', 'Persetujuan dan penerbitan Surat Tugas oleh Kepala Markas');

INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'kepala_markas', `id` FROM `rbac_permissions` WHERE `perm_key` IN ('st.approve', 'st.view', 'sdm.view');

-- 4. Sampel Pegawai (Kepala Markas) & Pengurus (Sekretaris) untuk Provinsi Jawa Tengah & Kota Semarang
-- Password semua akun demo: PmiJateng2026!
INSERT IGNORE INTO `users` (`nik`, `nomor_mis`, `nia`, `email`, `no_wa`, `password`, `must_change_password`, `role`, `kabkota_id`, `unit_id`, `unsur_sdm`, `status_keanggotaan`) VALUES
  ('3374010101750001', 'MIS-3300-0010', 'NIA-3300-KM01', 'kamarkas.prov@pmi-jateng.or.id', '08112900010', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'kepala_markas', NULL, NULL, 'PEGAWAI', 'AKTIF'),
  ('3374010202760002', 'MIS-3300-0011', 'NIA-3300-SK01', 'sekretaris.prov@pmi-jateng.or.id', '08112900011', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'pimpinan', NULL, NULL, 'PENGURUS', 'AKTIF'),
  ('3374020303780003', 'MIS-3374-0010', 'NIA-3374-KM01', 'kamarkas.smg@pmi-jateng.or.id', '08112900012', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'kepala_markas', 1, 5, 'PEGAWAI', 'AKTIF'),
  ('3374020404790004', 'MIS-3374-0011', 'NIA-3374-SK01', 'sekretaris.smg@pmi-jateng.or.id', '08112900013', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'pimpinan', 1, 5, 'PENGURUS', 'AKTIF');

INSERT IGNORE INTO `profil_detail` (`user_id`, `nama_lengkap`, `jabatan_struktural`, `jenis_kelamin`, `agama`, `alamat`, `instansi_sekolah`)
SELECT id, 'Drs. Hendro Kusumo, M.Si', 'Kepala Markas', 'L', 'Islam', 'Jl. Arumsari No. 12 Semarang', 'Markas PMI Provinsi Jawa Tengah'
FROM `users` WHERE `nik` = '3374010101750001';

INSERT IGNORE INTO `profil_detail` (`user_id`, `nama_lengkap`, `jabatan_struktural`, `jenis_kelamin`, `agama`, `alamat`, `instansi_sekolah`)
SELECT id, 'Ir. Bambang Sutrisno, M.M', 'Sekretaris', 'L', 'Islam', 'Jl. S. Parman No. 40 Semarang', 'Pengurus PMI Provinsi Jawa Tengah'
FROM `users` WHERE `nik` = '3374010202760002';

INSERT IGNORE INTO `profil_detail` (`user_id`, `nama_lengkap`, `jabatan_struktural`, `jenis_kelamin`, `agama`, `alamat`, `instansi_sekolah`)
SELECT id, 'Agus Wibowo, S.Sos', 'Kepala Markas', 'L', 'Islam', 'Jl. Mgr. Sugiyopranoto No. 31 Semarang', 'Markas PMI Kota Semarang'
FROM `users` WHERE `nik` = '3374020303780003';

INSERT IGNORE INTO `profil_detail` (`user_id`, `nama_lengkap`, `jabatan_struktural`, `jenis_kelamin`, `agama`, `alamat`, `instansi_sekolah`)
SELECT id, 'Dra. Siti Aminah, M.Pd', 'Sekretaris', 'P', 'Islam', 'Jl. Pandanaran No. 72 Semarang', 'Pengurus PMI Kota Semarang'
FROM `users` WHERE `nik` = '3374020404790004';
