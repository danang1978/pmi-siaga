-- SIM-SDM & Penugasan Relawan PMI Provinsi Jawa Tengah
-- MySQL 8.0+ / MariaDB 10.6+

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `sim_sdm_pmi`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `sim_sdm_pmi`;

DROP TABLE IF EXISTS `laporan_dokumentasi`;
DROP TABLE IF EXISTS `laporan_tugas`;
DROP TABLE IF EXISTS `presensi_tugas`;
DROP TABLE IF EXISTS `penugasan_personil`;
DROP TABLE IF EXISTS `penugasan`;
DROP TABLE IF EXISTS `riwayat_mutasi`;
DROP TABLE IF EXISTS `log_status_keanggotaan`;
DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `profil_detail`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `units`;
DROP TABLE IF EXISTS `wilayah_kabkota`;

CREATE TABLE `wilayah_kabkota` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_wilayah` VARCHAR(10) NOT NULL,
  `nama_kabkota` VARCHAR(120) NOT NULL,
  `alamat_markas` TEXT NULL,
  `logo_url` VARCHAR(255) NULL,
  `kop_surat_url` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wilayah_kode` (`kode_wilayah`),
  KEY `idx_wilayah_nama` (`nama_kabkota`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `units` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kabkota_id` INT UNSIGNED NOT NULL,
  `nomor_induk_unit` VARCHAR(50) NULL,
  `nama_unit` VARCHAR(160) NOT NULL,
  `jenis_unsur` ENUM('PMR_MULA','PMR_MADYA','PMR_WIRA','KSR_PT','KSR_MARKAS','TSR','PEGAWAI','PENGURUS') NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_units_kabkota` (`kabkota_id`),
  KEY `idx_units_niu` (`nomor_induk_unit`),
  KEY `idx_units_unsur` (`jenis_unsur`),
  CONSTRAINT `fk_units_kabkota` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nik` VARCHAR(20) NOT NULL,
  `nomor_mis` VARCHAR(50) NULL,
  `nia` VARCHAR(50) NULL,
  `email` VARCHAR(150) NULL,
  `no_wa` VARCHAR(25) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `role` ENUM('superadmin','admin_prov','admin_kabkota','kepala_markas','pimpinan','personil') NOT NULL DEFAULT 'personil',
  `kabkota_id` INT UNSIGNED NULL,
  `unit_id` INT UNSIGNED NULL,
  `unsur_sdm` ENUM('PMR_MULA','PMR_MADYA','PMR_WIRA','KSR_PT','KSR_MARKAS','TSR','PEGAWAI','PENGURUS') NULL,
  `status_keanggotaan` ENUM('MENUNGGU_VERIFIKASI','REVISI','DITOLAK','AKTIF','CUTI','TIDAK_AKTIF_ALUMNI','PROSES_MUTASI','DIBEKUKAN') NOT NULL DEFAULT 'MENUNGGU_VERIFIKASI',
  `foto_profil` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_nik` (`nik`),
  UNIQUE KEY `uq_users_nomor_mis` (`nomor_mis`),
  UNIQUE KEY `uq_users_nia` (`nia`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_nomor_mis` (`nomor_mis`),
  KEY `idx_users_role_status` (`role`, `status_keanggotaan`),
  KEY `idx_users_kabkota` (`kabkota_id`),
  KEY `idx_users_unit` (`unit_id`),
  KEY `idx_users_role_unsur_id` (`role`, `unsur_sdm`, `id`),
  KEY `idx_users_kab_role_unsur_id` (`kabkota_id`, `role`, `unsur_sdm`, `id`),
  KEY `idx_users_role_status_id` (`role`, `status_keanggotaan`, `id`),
  CONSTRAINT `fk_users_kabkota` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_users_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `profil_detail` (
  `user_id` INT UNSIGNED NOT NULL,
  `nama_lengkap` VARCHAR(150) NOT NULL,
  `jenis_kelamin` ENUM('L','P') NULL,
  `agama` ENUM('ISLAM','KRISTEN','KATOLIK','HINDU','BUDDHA','KONGHUCU','LAINNYA') NULL,
  `status_pernikahan` ENUM('BELUM_MENIKAH','MENIKAH','CERAI_HIDUP','CERAI_MATI') NULL,
  `pendidikan_terakhir` VARCHAR(40) NULL,
  `tempat_lahir` VARCHAR(100) NULL,
  `tgl_lahir` DATE NULL,
  `gol_darah` ENUM('A','B','AB','O','TIDAK_TAHU') NULL DEFAULT 'TIDAK_TAHU',
  `rhesus` ENUM('+','-','TIDAK_TAHU') NULL DEFAULT 'TIDAK_TAHU',
  `status_disabilitas` ENUM('TIDAK','YA') NOT NULL DEFAULT 'TIDAK',
  `jenis_disabilitas` VARCHAR(160) NULL,
  `ukuran_baju` VARCHAR(15) NULL,
  `alamat` TEXT NULL,
  `alamat_provinsi` VARCHAR(100) NULL,
  `alamat_kabkota` VARCHAR(100) NULL,
  `alamat_kecamatan` VARCHAR(100) NULL,
  `alamat_desa` VARCHAR(120) NULL,
  `instansi_sekolah` VARCHAR(160) NULL,
  `angkatan_diklat` VARCHAR(50) NULL,
  `profesi_keahlian` VARCHAR(160) NULL,
  `kategori_tsr` ENUM('SIBAT','DDS','LAINNYA') NULL,
  `jabatan_struktural` VARCHAR(100) NULL,
  `kontak_darurat_nama` VARCHAR(120) NULL,
  `kontak_darurat_hp` VARCHAR(25) NULL,
  `kontak_darurat_hubungan` VARCHAR(50) NULL,
  `masa_bakti_selesai` DATE NULL,
  `file_ktp` VARCHAR(255) NULL,
  `file_sertifikat` VARCHAR(255) NULL,
  `catatan_verifikasi` TEXT NULL,
  PRIMARY KEY (`user_id`),
  KEY `idx_profil_nama` (`nama_lengkap`),
  CONSTRAINT `fk_profil_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `otp_code` VARCHAR(10) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `is_used` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pr_user_otp` (`user_id`, `otp_code`, `is_used`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `log_status_keanggotaan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `status_lama` VARCHAR(40) NULL,
  `status_baru` VARCHAR(40) NOT NULL,
  `alasan` TEXT NULL,
  `changed_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_log_status_user` (`user_id`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_log_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `riwayat_mutasi` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `kabkota_asal_id` INT UNSIGNED NOT NULL,
  `unit_asal_id` INT UNSIGNED NULL,
  `unsur_asal` VARCHAR(30) NULL,
  `kabkota_tujuan_id` INT UNSIGNED NOT NULL,
  `unit_tujuan_id` INT UNSIGNED NULL,
  `unsur_tujuan` VARCHAR(30) NULL,
  `alasan` TEXT NOT NULL,
  `bukti_dokumen` VARCHAR(255) NULL,
  `status_mutasi` ENUM('PENGAJUAN','DILEPAS_ASAL','DITERIMA_TUJUAN','DITOLAK') NOT NULL DEFAULT 'PENGAJUAN',
  `approved_asal_by` INT UNSIGNED NULL,
  `approved_tujuan_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mutasi_user` (`user_id`),
  KEY `idx_mutasi_asal_status` (`kabkota_asal_id`, `status_mutasi`),
  KEY `idx_mutasi_tujuan_status` (`kabkota_tujuan_id`, `status_mutasi`),
  CONSTRAINT `fk_mutasi_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_kabkota_asal` FOREIGN KEY (`kabkota_asal_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_kabkota_tujuan` FOREIGN KEY (`kabkota_tujuan_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_unit_asal` FOREIGN KEY (`unit_asal_id`) REFERENCES `units` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_unit_tujuan` FOREIGN KEY (`unit_tujuan_id`) REFERENCES `units` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_app_asal` FOREIGN KEY (`approved_asal_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_app_tujuan` FOREIGN KEY (`approved_tujuan_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `penugasan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nomor_surat` VARCHAR(100) NOT NULL,
  `tingkat` ENUM('PROVINSI','KABKOTA') NOT NULL,
  `kabkota_id` INT UNSIGNED NULL,
  `tipe_st` ENUM('SATUAN','KELOMPOK') NOT NULL DEFAULT 'KELOMPOK',
  `judul_kegiatan` VARCHAR(200) NOT NULL,
  `jenis_tugas` VARCHAR(100) NOT NULL,
  `tanggal_mulai` DATE NOT NULL,
  `tanggal_selesai` DATE NOT NULL,
  `lokasi_nama` VARCHAR(200) NOT NULL,
  `latitude` DECIMAL(10,7) NULL,
  `longitude` DECIMAL(10,7) NULL,
  `radius_meter` INT UNSIGNED NOT NULL DEFAULT 500,
  `deskripsi` TEXT NULL,
  `status_st` ENUM('DRAFT','MENUNGGU_APPROVAL','TERBIT','SELESAI','DIBATALKAN') NOT NULL DEFAULT 'DRAFT',
  `approved_by` INT UNSIGNED NULL,
  `approved_kamarkas_by` INT UNSIGNED NULL,
  `approved_kamarkas_at` DATETIME NULL,
  `nama_kepala_markas` VARCHAR(150) NULL,
  `nama_sekretaris` VARCHAR(150) NULL,
  `catatan_approval` TEXT NULL,
  `qr_token` VARCHAR(80) NOT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_penugasan_nomor` (`nomor_surat`),
  UNIQUE KEY `uq_penugasan_qr_token` (`qr_token`),
  KEY `idx_penugasan_tingkat_kab` (`tingkat`, `kabkota_id`),
  KEY `idx_penugasan_tingkat_kab_st_id` (`tingkat`, `kabkota_id`, `status_st`, `id`),
  KEY `idx_penugasan_status` (`status_st`),
  CONSTRAINT `fk_penugasan_kabkota` FOREIGN KEY (`kabkota_id`) REFERENCES `wilayah_kabkota` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_penugasan_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_penugasan_kamarkas_by` FOREIGN KEY (`approved_kamarkas_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_penugasan_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `penugasan_personil` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `penugasan_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `peran_dalam_tugas` VARCHAR(120) NOT NULL DEFAULT 'Anggota Tim',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pp_penugasan_user` (`penugasan_id`, `user_id`),
  KEY `idx_pp_user` (`user_id`),
  CONSTRAINT `fk_pp_penugasan` FOREIGN KEY (`penugasan_id`) REFERENCES `penugasan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `presensi_tugas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `penugasan_personil_id` INT UNSIGNED NOT NULL,
  `waktu_checkin` DATETIME NULL,
  `lat_checkin` DECIMAL(10,7) NULL,
  `lng_checkin` DECIMAL(10,7) NULL,
  `foto_checkin` VARCHAR(255) NULL,
  `waktu_checkout` DATETIME NULL,
  `lat_checkout` DECIMAL(10,7) NULL,
  `lng_checkout` DECIMAL(10,7) NULL,
  `foto_checkout` VARCHAR(255) NULL,
  `validasi_jarak` ENUM('DALAM_RADIUS','LUAR_RADIUS','TANPA_KOORDINAT') NOT NULL DEFAULT 'TANPA_KOORDINAT',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_presensi_pp` (`penugasan_personil_id`),
  CONSTRAINT `fk_presensi_pp` FOREIGN KEY (`penugasan_personil_id`) REFERENCES `penugasan_personil` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `laporan_tugas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `penugasan_personil_id` INT UNSIGNED NOT NULL,
  `ringkasan_kegiatan` TEXT NOT NULL,
  `jumlah_layanan` INT UNSIGNED NOT NULL DEFAULT 0,
  `kendala` TEXT NULL,
  `saran` TEXT NULL,
  `status_laporan` ENUM('DRAFT','MENUNGGU_VERIFIKASI','DISETUJUI') NOT NULL DEFAULT 'MENUNGGU_VERIFIKASI',
  `catatan_admin` TEXT NULL,
  `verified_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_laporan_pp` (`penugasan_personil_id`),
  CONSTRAINT `fk_laporan_pp` FOREIGN KEY (`penugasan_personil_id`) REFERENCES `penugasan_personil` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_laporan_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `laporan_dokumentasi` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `laporan_id` INT UNSIGNED NOT NULL,
  `file_foto` VARCHAR(255) NOT NULL,
  `keterangan` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lapdok_laporan` (`laporan_id`),
  CONSTRAINT `fk_lapdok_laporan` FOREIGN KEY (`laporan_id`) REFERENCES `laporan_tugas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rbac_roles` (
  `role_key` VARCHAR(32) NOT NULL,
  `nama_role` VARCHAR(80) NOT NULL,
  `deskripsi` TEXT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`role_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rbac_permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `perm_key` VARCHAR(80) NOT NULL,
  `nama_permission` VARCHAR(120) NOT NULL,
  `grup_modul` VARCHAR(50) NOT NULL,
  `deskripsi` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rbac_perm_key` (`perm_key`),
  KEY `idx_rbac_perm_grup` (`grup_modul`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rbac_role_permissions` (
  `role_key` VARCHAR(32) NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_key`, `permission_id`),
  CONSTRAINT `fk_rrp_role` FOREIGN KEY (`role_key`) REFERENCES `rbac_roles` (`role_key`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rrp_perm` FOREIGN KEY (`permission_id`) REFERENCES `rbac_permissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `system_settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT NULL,
  `label` VARCHAR(120) NOT NULL,
  `updated_by` INT UNSIGNED NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `role_key` VARCHAR(32) NULL,
  `action` VARCHAR(80) NOT NULL,
  `target_type` VARCHAR(50) NULL,
  `target_id` VARCHAR(60) NULL,
  `details` TEXT NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `riwayat_diklat` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `nama_diklat` VARCHAR(160) NOT NULL,
  `kategori_diklat` ENUM('DASAR','SPESIALISASI','MANAJEMEN','KEPEMIMPINAN','LAINNYA') NOT NULL DEFAULT 'DASAR',
  `penyelenggara` VARCHAR(160) NOT NULL,
  `tanggal_mulai` DATE NULL,
  `tanggal_selesai` DATE NULL,
  `nomor_sertifikat` VARCHAR(100) NULL,
  `keterangan` TEXT NULL,
  `status_verifikasi` ENUM('MENUNGGU_VERIFIKASI','TERVERIFIKASI','DITOLAK') NOT NULL DEFAULT 'TERVERIFIKASI',
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_diklat_user` (`user_id`),
  CONSTRAINT `fk_diklat_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_diklat_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `riwayat_penghargaan` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `nama_penghargaan` VARCHAR(160) NOT NULL,
  `tingkat` ENUM('UNIT','KABKOTA','PROVINSI','NASIONAL','INTERNASIONAL') NOT NULL DEFAULT 'KABKOTA',
  `pemberi` VARCHAR(160) NOT NULL,
  `tanggal_terima` DATE NULL,
  `nomor_piagam` VARCHAR(100) NULL,
  `keterangan` TEXT NULL,
  `status_verifikasi` ENUM('MENUNGGU_VERIFIKASI','TERVERIFIKASI','DITOLAK') NOT NULL DEFAULT 'TERVERIFIKASI',
  `created_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_penghargaan_user` (`user_id`),
  CONSTRAINT `fk_penghargaan_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_penghargaan_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `riwayat_kepengurusan` (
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

CREATE TABLE `berita_kegiatan` (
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

CREATE TABLE `laporan_developer` (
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

CREATE TABLE `pengumuman` (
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

CREATE TABLE `agenda_kegiatan` (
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

CREATE TABLE `literasi_bacaan` (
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

CREATE TABLE `notifikasi_dibaca` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `notif_key` VARCHAR(100) NOT NULL,
  `read_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notif_user_key` (`user_id`, `notif_key`),
  KEY `idx_notif_user` (`user_id`),
  CONSTRAINT `fk_notif_read_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `riwayat_cetak_kartu` (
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

SET FOREIGN_KEY_CHECKS = 1;
