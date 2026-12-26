-- Sinkronisasi Idempoten Seluruh Migrasi SIM-SDM PMI Jawa Tengah (MySQL 8.0+)
-- Aman dijalankan berulang kali tanpa error jika kolom/tabel/index sudah ada.
-- Jalankan:
-- /Applications/MAMP/Library/bin/mysql80/bin/mysql -u root -proot --socket=/Applications/MAMP/tmp/mysql/mysql.sock < /Applications/MAMP/htdocs/siagapmi/database/sync_all_migrations.sql

USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS `_sim_add_col`;
DROP PROCEDURE IF EXISTS `_sim_add_idx`;

DELIMITER $$

CREATE PROCEDURE `_sim_add_col`(IN p_tbl VARCHAR(64), IN p_col VARCHAR(64), IN p_def TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_tbl AND COLUMN_NAME = p_col
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', p_tbl, '` ADD COLUMN `', p_col, '` ', p_def);
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END$$

CREATE PROCEDURE `_sim_add_idx`(IN p_tbl VARCHAR(64), IN p_idx VARCHAR(64), IN p_cols TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_tbl AND INDEX_NAME = p_idx
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', p_tbl, '` ADD INDEX `', p_idx, '` (', p_cols, ')');
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END$$

DELIMITER ;

-- 1. Pastikan ENUM users.role mencakup 'kepala_markas'
ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('superadmin','admin_prov','admin_kabkota','kepala_markas','pimpinan','personil') NOT NULL DEFAULT 'personil';

-- 2. Sinkronkan seluruh kolom tambahan di profil_detail
CALL `_sim_add_col`('profil_detail', 'jenis_kelamin', "ENUM('L','P') NULL AFTER `nama_lengkap`");
CALL `_sim_add_col`('profil_detail', 'agama', "ENUM('ISLAM','KRISTEN','KATOLIK','HINDU','BUDDHA','KONGHUCU','LAINNYA') NULL AFTER `jenis_kelamin`");
CALL `_sim_add_col`('profil_detail', 'status_pernikahan', "ENUM('BELUM_MENIKAH','MENIKAH','CERAI_HIDUP','CERAI_MATI') NULL AFTER `agama`");
CALL `_sim_add_col`('profil_detail', 'pendidikan_terakhir', "VARCHAR(40) NULL AFTER `status_pernikahan`");
CALL `_sim_add_col`('profil_detail', 'rhesus', "ENUM('+','-','TIDAK_TAHU') NULL DEFAULT 'TIDAK_TAHU' AFTER `gol_darah`");
CALL `_sim_add_col`('profil_detail', 'status_disabilitas', "ENUM('TIDAK','YA') NOT NULL DEFAULT 'TIDAK' AFTER `rhesus`");
CALL `_sim_add_col`('profil_detail', 'jenis_disabilitas', "VARCHAR(160) NULL AFTER `status_disabilitas`");
CALL `_sim_add_col`('profil_detail', 'alamat_provinsi', "VARCHAR(100) NULL AFTER `alamat`");
CALL `_sim_add_col`('profil_detail', 'alamat_kabkota', "VARCHAR(100) NULL AFTER `alamat_provinsi`");
CALL `_sim_add_col`('profil_detail', 'alamat_kecamatan', "VARCHAR(100) NULL AFTER `alamat_kabkota`");
CALL `_sim_add_col`('profil_detail', 'alamat_desa', "VARCHAR(120) NULL AFTER `alamat_kecamatan`");
CALL `_sim_add_col`('profil_detail', 'jabatan_struktural', "VARCHAR(100) NULL AFTER `profesi_keahlian`");
CALL `_sim_add_col`('profil_detail', 'kontak_darurat_nama', "VARCHAR(120) NULL AFTER `jabatan_struktural`");
CALL `_sim_add_col`('profil_detail', 'kontak_darurat_hp', "VARCHAR(25) NULL AFTER `kontak_darurat_nama`");
CALL `_sim_add_col`('profil_detail', 'kontak_darurat_hubungan', "VARCHAR(50) NULL AFTER `kontak_darurat_hp`");

-- 3. Sinkronkan seluruh kolom tambahan di penugasan
CALL `_sim_add_col`('penugasan', 'tipe_st', "ENUM('SATUAN','KELOMPOK') NOT NULL DEFAULT 'KELOMPOK' AFTER `kabkota_id`");
CALL `_sim_add_col`('penugasan', 'approved_kamarkas_by', "INT UNSIGNED NULL AFTER `approved_by`");
CALL `_sim_add_col`('penugasan', 'approved_kamarkas_at', "DATETIME NULL AFTER `approved_kamarkas_by`");
CALL `_sim_add_col`('penugasan', 'nama_kepala_markas', "VARCHAR(150) NULL AFTER `approved_kamarkas_at`");
CALL `_sim_add_col`('penugasan', 'nama_sekretaris', "VARCHAR(150) NULL AFTER `nama_kepala_markas`");
CALL `_sim_add_col`('penugasan', 'catatan_approval', "TEXT NULL AFTER `nama_sekretaris`");

-- 4. Buat tabel riwayat_diklat & riwayat_penghargaan jika belum ada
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

CREATE TABLE IF NOT EXISTS `berita_kegiatan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `kabkota_id` INT UNSIGNED NULL,
  `judul` VARCHAR(200) NOT NULL,
  `kategori` ENUM('KEGIATAN','KEBENCANAAN','DONOR_DARAH','DIKLAT','LAINNYA') NOT NULL DEFAULT 'KEGIATAN',
  `tanggal_kegiatan` DATE NOT NULL,
  `lokasi` VARCHAR(160) NULL,
  `isi_berita` TEXT NOT NULL,
  `foto_utama` VARCHAR(255) NULL,
  `status_berita` ENUM('MENUNGGU_VERIFIKASI','TERBIT','REVISI','DITOLAK') NOT NULL DEFAULT 'MENUNGGU_VERIFIKASI',
  `catatan_admin` TEXT NULL,
  `verified_by` INT UNSIGNED NULL,
  `verified_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_berita_status_kab` (`status_berita`, `kabkota_id`, `created_at`),
  KEY `idx_berita_user` (`user_id`),
  CONSTRAINT `fk_berita_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_berita_kab` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_berita_ver` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `laporan_developer` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `role_pelapor` VARCHAR(32) NOT NULL,
  `kabkota_id` INT UNSIGNED NULL,
  `kategori` ENUM('BUG_ERROR','MASUKAN_FITUR','TAMPILAN_UI','PERFORMA','LAINNYA') NOT NULL DEFAULT 'BUG_ERROR',
  `prioritas` ENUM('RENDAH','SEDANG','TINGGI') NOT NULL DEFAULT 'SEDANG',
  `judul` VARCHAR(200) NOT NULL,
  `halaman_url` VARCHAR(255) NULL,
  `deskripsi` TEXT NOT NULL,
  `lampiran_foto` VARCHAR(255) NULL,
  `status_tiket` ENUM('BARU','DIPROSES','SELESAI','DITOLAK') NOT NULL DEFAULT 'BARU',
  `tanggapan_developer` TEXT NULL,
  `handled_by` INT UNSIGNED NULL,
  `handled_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lapdev_status` (`status_tiket`, `prioritas`, `created_at`),
  KEY `idx_lapdev_user` (`user_id`),
  CONSTRAINT `fk_lapdev_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_lapdev_kab` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_lapdev_handled` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pengumuman` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tingkat` ENUM('PROVINSI','KABKOTA') NOT NULL DEFAULT 'KABKOTA',
  `kabkota_id` INT UNSIGNED NULL,
  `judul` VARCHAR(200) NOT NULL,
  `isi` TEXT NOT NULL,
  `prioritas` ENUM('INFO','PENTING','DARURAT') NOT NULL DEFAULT 'INFO',
  `tanggal_mulai` DATE NOT NULL,
  `tanggal_selesai` DATE NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pengumuman_aktif` (`is_active`, `tingkat`, `kabkota_id`, `tanggal_mulai`),
  CONSTRAINT `fk_pengumuman_kab` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pengumuman_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agenda_kegiatan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tingkat` ENUM('PROVINSI','KABKOTA') NOT NULL DEFAULT 'KABKOTA',
  `kabkota_id` INT UNSIGNED NULL,
  `judul` VARCHAR(200) NOT NULL,
  `tanggal_mulai` DATE NOT NULL,
  `tanggal_selesai` DATE NULL,
  `waktu_mulai` VARCHAR(20) NULL,
  `lokasi` VARCHAR(160) NOT NULL,
  `deskripsi` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_agenda_aktif` (`is_active`, `tingkat`, `kabkota_id`, `tanggal_mulai`),
  CONSTRAINT `fk_agenda_kab` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_agenda_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `literasi_bacaan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tingkat` ENUM('PROVINSI','KABKOTA') NOT NULL DEFAULT 'PROVINSI',
  `kabkota_id` INT UNSIGNED NULL,
  `judul` VARCHAR(200) NOT NULL,
  `kategori` ENUM('MODUL_DIKLAT','PEDOMAN_PMI','KEBENCANAAN','KESEHATAN_PP','KEPALANGMERAHAN','LAINNYA') NOT NULL DEFAULT 'PEDOMAN_PMI',
  `penulis` VARCHAR(120) NULL,
  `tahun_terbit` SMALLINT UNSIGNED NULL,
  `deskripsi` TEXT NULL,
  `cover_image` VARCHAR(255) NULL,
  `file_pdf` VARCHAR(255) NOT NULL,
  `ukuran_file` INT UNSIGNED NULL,
  `total_dibaca` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_diunduh` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_literasi_aktif` (`is_active`, `tingkat`, `kabkota_id`, `kategori`),
  CONSTRAINT `fk_literasi_kab` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_literasi_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifikasi_dibaca` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `notif_key` VARCHAR(100) NOT NULL,
  `read_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notif_user_key` (`user_id`, `notif_key`),
  KEY `idx_notif_user` (`user_id`),
  CONSTRAINT `fk_notif_read_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `riwayat_cetak_kartu` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `jenis_kartu` ENUM('KTA','IDCARD') NOT NULL,
  `dicetak_oleh` INT UNSIGNED NULL,
  `dicetak_pada` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cetak_user_jenis` (`user_id`, `jenis_kartu`, `dicetak_pada`),
  CONSTRAINT `fk_cetak_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cetak_by` FOREIGN KEY (`dicetak_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Index performa & kolom tambahan
CALL `_sim_add_col`('profil_detail', 'kategori_tsr', "ENUM('SIBAT','DDS','LAINNYA') NULL AFTER `profesi_keahlian`");
CALL `_sim_add_col`('units', 'nomor_induk_unit', "VARCHAR(50) NULL AFTER `kabkota_id`");
CALL `_sim_add_idx`('units', 'idx_units_niu', '`nomor_induk_unit`');

UPDATE `units` u
INNER JOIN (
    SELECT
        u2.id,
        CONCAT(
            IF(CHAR_LENGTH(w.kode_wilayah) >= 2, LEFT(w.kode_wilayah, 2), '33'), '.',
            IF(CHAR_LENGTH(w.kode_wilayah) >= 4, SUBSTRING(w.kode_wilayah, 3, 2), LPAD(u2.kabkota_id, 2, '0')), '.',
            CASE u2.jenis_unsur
                WHEN 'PMR_MULA'   THEN '01'
                WHEN 'PMR_MADYA'  THEN '02'
                WHEN 'PMR_WIRA'   THEN '03'
                WHEN 'KSR_MARKAS' THEN '04'
                WHEN 'KSR_PT'     THEN '05'
                WHEN 'TSR'        THEN '06'
                WHEN 'PEGAWAI'    THEN '07'
                WHEN 'PENGURUS'   THEN '08'
                ELSE '99'
            END, '.',
            LPAD(ROW_NUMBER() OVER (PARTITION BY u2.kabkota_id, u2.jenis_unsur ORDER BY u2.id ASC), 3, '0')
        ) AS generated_code
    FROM `units` u2
    INNER JOIN `wilayah_kabkota` w ON w.id = u2.kabkota_id
) seq ON seq.id = u.id
SET u.nomor_induk_unit = seq.generated_code
WHERE u.nomor_induk_unit IS NULL OR u.nomor_induk_unit = '' OR u.nomor_induk_unit REGEXP '[A-Za-z]';
CALL `_sim_add_col`('riwayat_diklat', 'status_verifikasi', "ENUM('MENUNGGU_VERIFIKASI','TERVERIFIKASI','DITOLAK') NOT NULL DEFAULT 'TERVERIFIKASI' AFTER `keterangan`");
CALL `_sim_add_col`('riwayat_penghargaan', 'status_verifikasi', "ENUM('MENUNGGU_VERIFIKASI','TERVERIFIKASI','DITOLAK') NOT NULL DEFAULT 'TERVERIFIKASI' AFTER `keterangan`");
CALL `_sim_add_idx`('users', 'idx_users_role_unsur_id', '`role`, `unsur_sdm`, `id`');
CALL `_sim_add_idx`('users', 'idx_users_kab_role_unsur_id', '`kabkota_id`, `role`, `unsur_sdm`, `id`');
CALL `_sim_add_idx`('users', 'idx_users_role_status_id', '`role`, `status_keanggotaan`, `id`');
CALL `_sim_add_idx`('profil_detail', 'idx_profil_nama', '`nama_lengkap`');
CALL `_sim_add_idx`('penugasan', 'idx_penugasan_tingkat_kab_st_id', '`tingkat`, `kabkota_id`, `status_st`, `id`');
ALTER TABLE `penugasan` MODIFY COLUMN `status_st` ENUM('DRAFT','MENUNGGU_APPROVAL','TERBIT','SELESAI','DIBATALKAN') NOT NULL DEFAULT 'DRAFT';

-- 6. RBAC Kepala Markas
INSERT IGNORE INTO `rbac_roles` (`role_key`, `nama_role`, `deskripsi`, `is_system`) VALUES
  ('kepala_markas', 'Kepala Markas', 'Menyetujui (approval) penerbitan Surat Tugas Provinsi/Kabupaten-Kota sesuai wilayah', 1);

INSERT IGNORE INTO `rbac_permissions` (`perm_key`, `nama_permission`, `grup_modul`, `deskripsi`) VALUES
  ('st.approve', 'Approve / Terbitkan Surat Tugas (Kepala Markas)', 'Penugasan', 'Persetujuan dan penerbitan Surat Tugas oleh Kepala Markas');

INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'kepala_markas', `id` FROM `rbac_permissions` WHERE `perm_key` IN ('st.approve', 'st.view', 'sdm.view');

-- 7. Sampel Kepala Markas & Sekretaris (Password: PmiJateng2026!)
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

-- 8. Bersihkan prosedur sementara
DROP PROCEDURE IF EXISTS `_sim_add_col`;
DROP PROCEDURE IF EXISTS `_sim_add_idx`;
