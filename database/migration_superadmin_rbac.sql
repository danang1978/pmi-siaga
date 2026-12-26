-- Migrasi Non-Destruktif: Penambahan Role Superadmin, RBAC, System Settings, & Audit Logs
USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('superadmin','admin_prov','admin_kabkota','pimpinan','personil') NOT NULL DEFAULT 'personil';

CREATE TABLE IF NOT EXISTS `rbac_roles` (
  `role_key` VARCHAR(32) NOT NULL,
  `nama_role` VARCHAR(80) NOT NULL,
  `deskripsi` TEXT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`role_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rbac_permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `perm_key` VARCHAR(80) NOT NULL,
  `nama_permission` VARCHAR(120) NOT NULL,
  `grup_modul` VARCHAR(50) NOT NULL,
  `deskripsi` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rbac_perm_key` (`perm_key`),
  KEY `idx_rbac_perm_grup` (`grup_modul`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rbac_role_permissions` (
  `role_key` VARCHAR(32) NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_key`, `permission_id`),
  CONSTRAINT `fk_rrp_role` FOREIGN KEY (`role_key`) REFERENCES `rbac_roles` (`role_key`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rrp_perm` FOREIGN KEY (`permission_id`) REFERENCES `rbac_permissions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `system_settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT NULL,
  `label` VARCHAR(120) NOT NULL,
  `updated_by` INT UNSIGNED NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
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

INSERT IGNORE INTO `rbac_roles` (`role_key`, `nama_role`, `deskripsi`, `is_system`) VALUES
('superadmin',    'Super Administrator',       'Akses penuh sistem, pengelolaan RBAC, pengguna global, pengaturan, dan audit log.', 1),
('admin_prov',    'Admin PMI Provinsi',        'Pengelola wilayah 35 Kab/Kota, direktori SDM provinsi, dan ST lintas daerah.', 1),
('pimpinan',      'Pimpinan PMI Provinsi',     'Akses pemantauan agregat provinsi, direktori SDM, dan daftar ST provinsi (read-only).', 1),
('admin_kabkota', 'Admin PMI Kab/Kota',        'Verifikasi pendaftar, kelola SDM & MIS wilayah, mutasi dual-approval, dan ST Kab/Kota.', 1),
('personil',      'Personil / Relawan',        'Akses mobile-first untuk KTA Digital, Surat Tugas, presensi GPS, laporan, dan mutasi.', 1);

INSERT IGNORE INTO `rbac_permissions` (`perm_key`, `nama_permission`, `grup_modul`, `deskripsi`) VALUES
('superadmin.rbac',         'Kelola Matriks RBAC',            'Superadmin', 'Mengubah izin role dan menambah permission'),
('superadmin.users',        'Kelola Pengguna Global',         'Superadmin', 'Buat akun, ubah role, dan reset password lintas wilayah'),
('superadmin.settings',     'Pengaturan Sistem & WA',         'Superadmin', 'Mengubah konfigurasi global dan uji WA Gateway'),
('superadmin.audit',        'Lihat Audit Log',                'Superadmin', 'Memantau log aktivitas keamanan sistem'),
('prov.dashboard',          'Dashboard Provinsi',             'Provinsi',   'Melihat ringkasan KPI provinsi'),
('prov.wilayah',            'Kelola Wilayah 35 Kab/Kota',     'Provinsi',   'Tambah dan ubah data markas Kab/Kota'),
('prov.admin_kabkota',      'Kelola Admin Kab/Kota',          'Provinsi',   'Membuat dan membekukan akun pengelola daerah'),
('prov.sdm',                'Direktori SDM Se-Jateng',        'Provinsi',   'Melihat dan memfilter SDM & Nomor MIS se-Jateng'),
('prov.penugasan',          'ST Lintas Daerah (Provinsi)',    'Provinsi',   'Menerbitkan Surat Tugas lintas Kab/Kota'),
('kabkota.dashboard',       'Dashboard Kab/Kota',             'Kab/Kota',   'Melihat ringkasan KPI dan tembusan ST Provinsi'),
('kabkota.verifikasi',      'Verifikasi Pendaftar Mandiri',   'Kab/Kota',   'Setujui, revisi, atau tolak pendaftar + input MIS'),
('kabkota.sdm',             'Kelola SDM & Import Excel',      'Kab/Kota',   'CRUD SDM dan import massal spreadsheet'),
('kabkota.units',           'Kelola Unit & Markas',           'Kab/Kota',   'Mengelola unit PMR/KSR/TSR/Markas'),
('kabkota.status',          'Ubah Status Keanggotaan',        'Kab/Kota',   'Mengubah status AKTIF/CUTI/ALUMNI/DIBEKUKAN'),
('kabkota.mutasi',          'Mutasi Dual-Approval',           'Kab/Kota',   'Lepas anggota keluar & terima anggota masuk'),
('kabkota.penugasan',       'ST Tingkat Kab/Kota',            'Kab/Kota',   'Menerbitkan Surat Tugas tingkat Kab/Kota'),
('kabkota.laporan',         'Verifikasi Laporan Tugas',       'Kab/Kota',   'Menyetujui laporan kegiatan personil'),
('personil.dashboard',      'Beranda Mobile Personil',        'Personil',   'Akses beranda mobile-first relawan'),
('personil.kta',            'KTA Digital & QR',               'Personil',   'Melihat KTA Digital dan QR verifikasi'),
('personil.penugasan',      'Daftar ST & Cetak PDF',          'Personil',   'Melihat daftar penugasan dan unduh PDF ST'),
('personil.presensi',       'Presensi GPS & Kamera',          'Personil',   'Check-in dan check-out berbasis GPS'),
('personil.laporan',        'Buat Laporan Tugas',             'Personil',   'Mengirim laporan dan dokumentasi foto'),
('personil.mutasi',         'Ajukan Mutasi Wilayah',          'Personil',   'Mengajukan pindah wilayah Kab/Kota');

-- Mapping default untuk admin_prov
INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'admin_prov', `id` FROM `rbac_permissions` WHERE `grup_modul` = 'Provinsi';

-- Mapping default untuk pimpinan
INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'pimpinan', `id` FROM `rbac_permissions` WHERE `perm_key` IN ('prov.dashboard', 'prov.sdm', 'prov.wilayah', 'prov.penugasan');

-- Mapping default untuk admin_kabkota
INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'admin_kabkota', `id` FROM `rbac_permissions` WHERE `grup_modul` = 'Kab/Kota';

-- Mapping default untuk personil
INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'personil', `id` FROM `rbac_permissions` WHERE `grup_modul` = 'Personil';

INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `label`) VALUES
('app_name',               'SIM-SDM PMI Jawa Tengah', 'Nama Aplikasi'),
('default_radius_meter',   '500',                     'Radius Presensi Default (Meter)'),
('allow_self_registration','1',                       'Izinkan Pendaftaran Mandiri Publik (1=Ya, 0=Tidak)'),
('support_contact',        'Markas PMI Provinsi Jawa Tengah', 'Kontak Bantuan');

-- Akun Superadmin Default (Password: PmiJateng2026!)
INSERT IGNORE INTO `users` (`nik`, `nomor_mis`, `nia`, `email`, `no_wa`, `password`, `must_change_password`, `role`, `kabkota_id`, `unit_id`, `unsur_sdm`, `status_keanggotaan`)
VALUES ('3300000000000001', 'MIS-SUPER-0001', 'NIA-SUPER-0001', 'superadmin@pmi-jateng.or.id', '628112700000', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'superadmin', NULL, NULL, 'PEGAWAI', 'AKTIF');

INSERT IGNORE INTO `profil_detail` (`user_id`, `nama_lengkap`, `tempat_lahir`, `gol_darah`, `instansi_sekolah`, `profesi_keahlian`)
SELECT `id`, 'Super Administrator SIM-SDM', 'Semarang', 'O', 'Markas PMI Provinsi Jawa Tengah', 'System & RBAC Administrator'
FROM `users` WHERE `nik` = '3300000000000001' LIMIT 1;
