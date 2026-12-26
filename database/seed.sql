-- Seed Data SIM-SDM PMI Provinsi Jawa Tengah
-- Password default seluruh akun sampel: PmiJateng2026!

USE `sim_sdm_pmi`;
SET NAMES utf8mb4;

INSERT INTO `wilayah_kabkota` (`id`, `kode_wilayah`, `nama_kabkota`, `alamat_markas`, `logo_url`, `kop_surat_url`) VALUES
(1, '3374', 'PMI Kota Semarang', 'Jl. Mgr. Soegijapranata No. 31, Kota Semarang, Jawa Tengah 50245', NULL, NULL),
(2, '3321', 'PMI Kabupaten Demak', 'Jl. Bhayangkara Baru No. 18, Kabupaten Demak, Jawa Tengah 59515', NULL, NULL),
(3, '3372', 'PMI Kota Surakarta', 'Jl. Kolonel Sutarto No. 58, Jebres, Kota Surakarta, Jawa Tengah 57126', NULL, NULL),
(4, '3302', 'PMI Kabupaten Banyumas', 'Jl. Pekih No. 10, Purwokerto, Kabupaten Banyumas, Jawa Tengah 53115', NULL, NULL);

INSERT INTO `units` (`id`, `kabkota_id`, `nomor_induk_unit`, `nama_unit`, `jenis_unsur`) VALUES
(1, 1, '33.74.04.001', 'KSR Markas PMI Kota Semarang', 'KSR_MARKAS'),
(2, 1, '33.74.05.001', 'KSR PMI Unit UNDIP Semarang', 'KSR_PT'),
(3, 1, '33.74.03.001', 'PMR Wira SMAN 1 Semarang', 'PMR_WIRA'),
(4, 1, '33.74.06.001', 'TSR Kesehatan & Medis Kota Semarang', 'TSR'),
(5, 1, '33.74.07.001', 'Markas PMI Kota Semarang (Pegawai)', 'PEGAWAI'),
(6, 2, '33.21.04.001', 'KSR Markas PMI Kabupaten Demak', 'KSR_MARKAS'),
(7, 2, '33.21.03.001', 'PMR Wira SMAN 1 Demak', 'PMR_WIRA'),
(8, 2, '33.21.06.001', 'TSR Siaga Bencana Kabupaten Demak', 'TSR'),
(9, 3, '33.72.04.001', 'KSR Markas PMI Kota Surakarta', 'KSR_MARKAS'),
(10, 4, '33.02.04.001', 'KSR Markas PMI Kabupaten Banyumas', 'KSR_MARKAS');

-- Hash bcrypt untuk 'PmiJateng2026!'
INSERT INTO `users` (`id`, `nik`, `nomor_mis`, `nia`, `email`, `no_wa`, `password`, `must_change_password`, `role`, `kabkota_id`, `unit_id`, `unsur_sdm`, `status_keanggotaan`, `foto_profil`) VALUES
(1, '3374010101850001', 'MIS-3300-0001', 'NIA-JTG-0001', 'admin.prov@pmi-jateng.or.id', '628112700001', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'admin_prov', NULL, NULL, 'PEGAWAI', 'AKTIF', NULL),
(2, '3374010202780002', 'MIS-3300-0002', 'NIA-JTG-0002', 'pimpinan@pmi-jateng.or.id', '628112700002', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'pimpinan', NULL, NULL, 'PENGURUS', 'AKTIF', NULL),
(3, '3374020303900003', 'MIS-3374-0001', 'NIA-SMG-0001', 'admin.smg@pmi-jateng.or.id', '628122800003', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'admin_kabkota', 1, 5, 'PEGAWAI', 'AKTIF', NULL),
(4, '3321030404910004', 'MIS-3321-0001', 'NIA-DMK-0001', 'admin.dmk@pmi-jateng.or.id', '628122800004', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'admin_kabkota', 2, 6, 'PEGAWAI', 'AKTIF', NULL),
(5, '3374051505990005', 'MIS-3374-1001', 'NIA-SMG-1001', 'andi.pratama@pmi-jateng.or.id', '628564000005', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'personil', 1, 1, 'KSR_MARKAS', 'AKTIF', NULL),
(6, '3374062006000006', NULL, 'NIA-SMG-1002', 'siti.rahma@pmi-jateng.or.id', '628564000006', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'personil', 1, 2, 'KSR_PT', 'AKTIF', NULL),
(7, '3321071007980007', 'MIS-3321-1001', 'NIA-DMK-1001', 'budi.santoso@pmi-jateng.or.id', '628564000007', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'personil', 2, 6, 'KSR_MARKAS', 'AKTIF', NULL),
(8, '3321081208010008', NULL, NULL, 'dewi.lestari@pmi-jateng.or.id', '628564000008', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'personil', 2, 8, 'TSR', 'MENUNGGU_VERIFIKASI', NULL),
(9, '3374091409970009', 'MIS-3374-1003', 'NIA-SMG-1003', 'hendra.wijaya@pmi-jateng.or.id', '628564000009', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'personil', 1, 4, 'TSR', 'CUTI', NULL),
(10, '3374102510060010', NULL, 'NIA-SMG-1004', 'nadia.putri@pmi-jateng.or.id', '628564000010', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 1, 'personil', 1, 3, 'PMR_WIRA', 'AKTIF', NULL);

INSERT INTO `profil_detail` (`user_id`, `nama_lengkap`, `tempat_lahir`, `tgl_lahir`, `gol_darah`, `ukuran_baju`, `alamat`, `instansi_sekolah`, `angkatan_diklat`, `profesi_keahlian`) VALUES
(1, 'Rizal Kurniawan', 'Semarang', '1985-01-01', 'O', 'L', 'Jl. Arteri Soekarno Hatta No. 1, Semarang', 'Markas PMI Provinsi Jawa Tengah', '2010', 'Manajemen Bencana & SDM'),
(2, 'Dr. H. Imam Triyanto', 'Surakarta', '1978-02-02', 'A', 'XL', 'Jl. Veteran No. 12, Semarang', 'Pengurus PMI Provinsi Jawa Tengah', '2005', 'Kebijakan Publik'),
(3, 'Ahmad Fauzi', 'Semarang', '1990-03-03', 'B', 'L', 'Jl. Pandanaran No. 45, Semarang', 'Markas PMI Kota Semarang', '2014', 'Administrasi SDM'),
(4, 'Nur Hidayah', 'Demak', '1991-04-04', 'AB', 'M', 'Jl. Sultan Fatah No. 22, Demak', 'Markas PMI Kabupaten Demak', '2015', 'Administrasi SDM'),
(5, 'Andi Pratama', 'Semarang', '1999-05-15', 'O', 'L', 'Jl. Majapahit No. 101, Semarang', 'KSR Markas Kota Semarang', '2021', 'Pertolongan Pertama & Evakuasi'),
(6, 'Siti Rahma', 'Kendal', '2000-06-20', 'A', 'M', 'Tembalang, Kota Semarang', 'Universitas Diponegoro', '2022', 'Logistik & Dapur Umum'),
(7, 'Budi Santoso', 'Demak', '1998-07-10', 'B', 'XL', 'Jl. Pemuda No. 88, Demak', 'KSR Markas Kab. Demak', '2020', 'Water Rescue & Evakuasi'),
(8, 'Dewi Lestari', 'Demak', '2001-08-12', 'O', 'M', 'Mranggen, Kabupaten Demak', 'RSUD Sunan Kalijaga', '2024', 'Perawat / Kesehatan Lapangan'),
(9, 'Hendra Wijaya', 'Semarang', '1997-09-14', 'A', 'L', 'Banyumanik, Semarang', 'Freelance IT', '2019', 'Komunikasi Radio & IT'),
(10, 'Nadia Putri', 'Semarang', '2006-10-25', 'B', 'S', 'Jl. Menteri Supeno, Semarang', 'SMAN 1 Semarang', '2025', 'Pertolongan Pertama Remaja');

INSERT INTO `log_status_keanggotaan` (`user_id`, `status_lama`, `status_baru`, `alasan`, `changed_by`) VALUES
(5, 'MENUNGGU_VERIFIKASI', 'AKTIF', 'Verifikasi berkas & diklat KSR Dasar lengkap', 3),
(9, 'AKTIF', 'CUTI', 'Izin tugas belajar luar kota 6 bulan', 3);

INSERT INTO `penugasan` (`id`, `nomor_surat`, `tingkat`, `kabkota_id`, `judul_kegiatan`, `jenis_tugas`, `tanggal_mulai`, `tanggal_selesai`, `lokasi_nama`, `latitude`, `longitude`, `radius_meter`, `deskripsi`, `status_st`, `approved_by`, `qr_token`, `created_by`) VALUES
(1, '001/ST-PMI-JTG/XII/2026', 'PROVINSI', NULL, 'Siaga Tanggap Darurat Banjir Pantura Demak-Semarang', 'Tanggap Darurat Bencana', '2026-12-24', '2026-12-30', 'Posko Terpadu Alun-Alun Demak', -6.8946000, 110.6386000, 500, 'Penugasan tim gabungan evakuasi, pertolongan pertama, dan distribusi logistik warga terdampak banjir.', 'TERBIT', 1, 'pmijateng-demo-st-2026-001', 1);

INSERT INTO `penugasan_personil` (`id`, `penugasan_id`, `user_id`, `peran_dalam_tugas`) VALUES
(1, 1, 5, 'Komandan Regu Evakuasi'),
(2, 1, 7, 'Tim Water Rescue & Logistik');

-- Superadmin, RBAC, & System Settings
INSERT IGNORE INTO `rbac_roles` (`role_key`, `nama_role`, `deskripsi`, `is_system`) VALUES
('superadmin',    'Super Administrator',   'Akses penuh sistem, pengelolaan RBAC, pengguna global, pengaturan, dan audit log.', 1),
('admin_prov',    'Admin PMI Provinsi',    'Pengelola wilayah 35 Kab/Kota, direktori SDM provinsi, dan ST lintas daerah.', 1),
('pimpinan',      'Pimpinan PMI Provinsi', 'Akses pemantauan agregat provinsi, direktori SDM, dan daftar ST provinsi (read-only).', 1),
('admin_kabkota', 'Admin PMI Kab/Kota',    'Verifikasi pendaftar, kelola SDM & MIS wilayah, mutasi dual-approval, dan ST Kab/Kota.', 1),
('personil',      'Personil / Relawan',    'Akses mobile-first untuk KTA Digital, Surat Tugas, presensi GPS, laporan, dan mutasi.', 1);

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

INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'admin_prov', `id` FROM `rbac_permissions` WHERE `grup_modul` = 'Provinsi';
INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'pimpinan', `id` FROM `rbac_permissions` WHERE `perm_key` IN ('prov.dashboard', 'prov.sdm', 'prov.wilayah', 'prov.penugasan');
INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'admin_kabkota', `id` FROM `rbac_permissions` WHERE `grup_modul` = 'Kab/Kota';
INSERT IGNORE INTO `rbac_role_permissions` (`role_key`, `permission_id`)
SELECT 'personil', `id` FROM `rbac_permissions` WHERE `grup_modul` = 'Personil';

INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`, `label`) VALUES
('app_name',               'SIM-SDM PMI Jawa Tengah', 'Nama Aplikasi'),
('default_radius_meter',   '500',                     'Radius Presensi Default (Meter)'),
('allow_self_registration','1',                       'Izinkan Pendaftaran Mandiri Publik (1=Ya, 0=Tidak)'),
('support_contact',        'Markas PMI Provinsi Jawa Tengah', 'Kontak Bantuan');

INSERT IGNORE INTO `users` (`id`, `nik`, `nomor_mis`, `nia`, `email`, `no_wa`, `password`, `must_change_password`, `role`, `kabkota_id`, `unit_id`, `unsur_sdm`, `status_keanggotaan`)
VALUES (11, '3300000000000001', 'MIS-SUPER-0001', 'NIA-SUPER-0001', 'superadmin@pmi-jateng.or.id', '628112700000', '$2y$12$FqVAfSAA0J0tUD95csgsQeiVvjiu1MWBnJ7weRkJKv3j9q2/Mvw3C', 0, 'superadmin', NULL, NULL, 'PEGAWAI', 'AKTIF');

INSERT IGNORE INTO `profil_detail` (`user_id`, `nama_lengkap`, `tempat_lahir`, `gol_darah`, `instansi_sekolah`, `profesi_keahlian`)
VALUES (11, 'Super Administrator SIM-SDM', 'Semarang', 'O', 'Markas PMI Provinsi Jawa Tengah', 'System & RBAC Administrator');
