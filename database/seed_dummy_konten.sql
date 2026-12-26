-- ============================================================================
-- Seed Dummy Konten: Pengumuman, Agenda Kegiatan, & Berita Kegiatan
-- Idempotent (aman dijalankan berulang kali tanpa duplikasi)
-- ============================================================================

SET NAMES utf8mb4;
USE sim_sdm_pmi;

-- ============================================================================
-- 1. PENGUMUMAN (2 Provinsi se-Jawa Tengah + 1 Kota Semarang)
-- ============================================================================

INSERT INTO pengumuman (tingkat, kabkota_id, judul, isi, prioritas, tanggal_mulai, tanggal_selesai, is_active, created_by)
SELECT
    'PROVINSI',
    NULL,
    'Siaga Darurat Hidrometeorologi & Banjir Jawa Tengah',
    'Seluruh relawan KSR, TSR, dan Pegawai PMI se-Jawa Tengah diharapkan meningkatkan kesiapsiagaan menghadapi potensi cuaca ekstrem dan banjir. Pastikan perlengkapan pertolongan pertama, alat komunikasi, dan data kontak darurat pada profil selalu mutakhir.',
    'DARURAT',
    CURDATE(),
    DATE_ADD(CURDATE(), INTERVAL 14 DAY),
    1,
    (SELECT id FROM users WHERE role IN ('admin_prov', 'superadmin') ORDER BY id ASC LIMIT 1)
WHERE NOT EXISTS (
    SELECT 1 FROM pengumuman WHERE judul = 'Siaga Darurat Hidrometeorologi & Banjir Jawa Tengah'
);

INSERT INTO pengumuman (tingkat, kabkota_id, judul, isi, prioritas, tanggal_mulai, tanggal_selesai, is_active, created_by)
SELECT
    'PROVINSI',
    NULL,
    'Pemutakhiran Data Nomor MIS & Masa Bakti Pengurus 2026',
    'Dimohon kepada seluruh relawan dan pengurus PMI Kabupaten/Kota se-Jawa Tengah untuk melengkapi Nomor MIS, riwayat diklat, serta data masa bakti secara mandiri melalui menu Profil agar sinkronisasi database nasional berjalan lancar.',
    'PENTING',
    CURDATE(),
    DATE_ADD(CURDATE(), INTERVAL 30 DAY),
    1,
    (SELECT id FROM users WHERE role IN ('admin_prov', 'superadmin') ORDER BY id ASC LIMIT 1)
WHERE NOT EXISTS (
    SELECT 1 FROM pengumuman WHERE judul = 'Pemutakhiran Data Nomor MIS & Masa Bakti Pengurus 2026'
);

INSERT INTO pengumuman (tingkat, kabkota_id, judul, isi, prioritas, tanggal_mulai, tanggal_selesai, is_active, created_by)
SELECT
    'KABKOTA',
    1,
    'Piket Kesiapsiagaan Posko PMI Kota Semarang Akhir Pekan',
    'Diberitahukan kepada seluruh anggota KSR Markas dan KSR Perguruan Tinggi wilayah Kota Semarang bahwa jadwal piket posko tanggap darurat akhir pekan dibuka mulai pukul 08.00 WIB. Konfirmasi kehadiran melalui koordinator piket masing-masing.',
    'INFO',
    CURDATE(),
    DATE_ADD(CURDATE(), INTERVAL 7 DAY),
    1,
    (SELECT id FROM users WHERE role = 'admin_kabkota' AND kabkota_id = 1 ORDER BY id ASC LIMIT 1)
WHERE NOT EXISTS (
    SELECT 1 FROM pengumuman WHERE judul = 'Piket Kesiapsiagaan Posko PMI Kota Semarang Akhir Pekan'
);

-- ============================================================================
-- 2. AGENDA KEGIATAN (2 Provinsi se-Jawa Tengah + 2 Kota Semarang)
-- ============================================================================

INSERT INTO agenda_kegiatan (tingkat, kabkota_id, judul, tanggal_mulai, tanggal_selesai, waktu_mulai, lokasi, deskripsi, is_active, created_by)
SELECT
    'PROVINSI',
    NULL,
    'Rapat Koordinasi Teknis Penanggulangan Bencana PMI se-Jateng',
    DATE_ADD(CURDATE(), INTERVAL 2 DAY),
    DATE_ADD(CURDATE(), INTERVAL 2 DAY),
    '09.00 WIB',
    'Markas PMI Provinsi Jawa Tengah, Semarang',
    'Koordinasi kesiapan logistik, armada tangki air bersih, dan pemetaan personil siaga bencana lintas kabupaten/kota.',
    1,
    (SELECT id FROM users WHERE role IN ('admin_prov', 'superadmin') ORDER BY id ASC LIMIT 1)
WHERE NOT EXISTS (
    SELECT 1 FROM agenda_kegiatan WHERE judul = 'Rapat Koordinasi Teknis Penanggulangan Bencana PMI se-Jateng'
);

INSERT INTO agenda_kegiatan (tingkat, kabkota_id, judul, tanggal_mulai, tanggal_selesai, waktu_mulai, lokasi, deskripsi, is_active, created_by)
SELECT
    'PROVINSI',
    NULL,
    'Orientasi & Pelatihan Manajemen Posko Lapangan (Daring/Hybrid)',
    DATE_ADD(CURDATE(), INTERVAL 6 DAY),
    DATE_ADD(CURDATE(), INTERVAL 7 DAY),
    '08.30 WIB',
    'Pusdiklat PMI Provinsi Jawa Tengah & Zoom Meeting',
    'Pembekalan standar pelaporan asesmen cepat, distribusi bantuan, dan koordinasi klaster kebencanaan.',
    1,
    (SELECT id FROM users WHERE role IN ('admin_prov', 'superadmin') ORDER BY id ASC LIMIT 1)
WHERE NOT EXISTS (
    SELECT 1 FROM agenda_kegiatan WHERE judul = 'Orientasi & Pelatihan Manajemen Posko Lapangan (Daring/Hybrid)'
);

INSERT INTO agenda_kegiatan (tingkat, kabkota_id, judul, tanggal_mulai, tanggal_selesai, waktu_mulai, lokasi, deskripsi, is_active, created_by)
SELECT
    'KABKOTA',
    1,
    'Apel Kesiapsiagaan & Simulasi Pertolongan Pertama KSR Kota Semarang',
    DATE_ADD(CURDATE(), INTERVAL 1 DAY),
    DATE_ADD(CURDATE(), INTERVAL 1 DAY),
    '07.30 WIB',
    'Halaman Markas PMI Kota Semarang',
    'Latihan gabungan evakuasi medis darurat, triase lapangan, dan pengecekan peralatan ambulans.',
    1,
    (SELECT id FROM users WHERE role = 'admin_kabkota' AND kabkota_id = 1 ORDER BY id ASC LIMIT 1)
WHERE NOT EXISTS (
    SELECT 1 FROM agenda_kegiatan WHERE judul = 'Apel Kesiapsiagaan & Simulasi Pertolongan Pertama KSR Kota Semarang'
);

INSERT INTO agenda_kegiatan (tingkat, kabkota_id, judul, tanggal_mulai, tanggal_selesai, waktu_mulai, lokasi, deskripsi, is_active, created_by)
SELECT
    'KABKOTA',
    1,
    'Aksi Donor Darah Sukarela & Sosialisasi Kesiapsiagaan PMR Wira',
    DATE_ADD(CURDATE(), INTERVAL 4 DAY),
    DATE_ADD(CURDATE(), INTERVAL 4 DAY),
    '08.00 WIB',
    'Balai Kota Semarang',
    'Kegiatan donor darah massal bekerja sama dengan UDD PMI Kota Semarang sekaligus pembinaan anggota PMR Wira.',
    1,
    (SELECT id FROM users WHERE role = 'admin_kabkota' AND kabkota_id = 1 ORDER BY id ASC LIMIT 1)
WHERE NOT EXISTS (
    SELECT 1 FROM agenda_kegiatan WHERE judul = 'Aksi Donor Darah Sukarela & Sosialisasi Kesiapsiagaan PMR Wira'
);

-- ============================================================================
-- 3. BERITA KEGIATAN (4 TERBIT untuk Slider & Feed + 1 MENUNGGU_VERIFIKASI)
-- ============================================================================

INSERT INTO berita_kegiatan (user_id, kabkota_id, judul, kategori, tanggal_kegiatan, lokasi, isi_berita, foto_utama, status_berita, verified_by, verified_at)
SELECT
    (SELECT id FROM users WHERE role = 'personil' ORDER BY id ASC LIMIT 1),
    1,
    'PMI Jawa Tengah Kerahkan Tim Wash & Distribusi Air Bersih ke Wilayah Terdampak Kekeringan',
    'KEBENCANAAN',
    DATE_SUB(CURDATE(), INTERVAL 1 DAY),
    'Kabupaten Grobogan & Demak',
    'Tim Tanggap Darurat PMI Provinsi Jawa Tengah bersama relawan KSR Kabupaten/Kota menyalurkan puluhan ribu liter air bersih kepada warga terdampak musim kemarau panjang. Selain distribusi air, tim juga melakukan edukasi perilaku hidup bersih dan sehat di posko warga.',
    NULL,
    'TERBIT',
    (SELECT id FROM users WHERE role IN ('admin_prov', 'superadmin') ORDER BY id ASC LIMIT 1),
    NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM berita_kegiatan WHERE judul = 'PMI Jawa Tengah Kerahkan Tim Wash & Distribusi Air Bersih ke Wilayah Terdampak Kekeringan'
);

INSERT INTO berita_kegiatan (user_id, kabkota_id, judul, kategori, tanggal_kegiatan, lokasi, isi_berita, foto_utama, status_berita, verified_by, verified_at)
SELECT
    (SELECT id FROM users WHERE role = 'personil' ORDER BY id ASC LIMIT 1),
    1,
    'Ratusan Pendonor Antusias Ikuti Gebyar Donor Darah Sukarela di Markas PMI Kota Semarang',
    'DONOR_DARAH',
    DATE_SUB(CURDATE(), INTERVAL 3 DAY),
    'UDD PMI Kota Semarang',
    'Sebanyak 240 kantong darah berhasil dihimpun dalam kegiatan donor darah sukarela yang melibatkan unsur KSR, TSR, mahasiswa, dan masyarakat umum. Stok darah tersebut langsung disalurkan untuk memenuhi kebutuhan rumah sakit rujukan di wilayah Semarang dan sekitarnya.',
    NULL,
    'TERBIT',
    (SELECT id FROM users WHERE role = 'admin_kabkota' AND kabkota_id = 1 ORDER BY id ASC LIMIT 1),
    NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM berita_kegiatan WHERE judul = 'Ratusan Pendonor Antusias Ikuti Gebyar Donor Darah Sukarela di Markas PMI Kota Semarang'
);

INSERT INTO berita_kegiatan (user_id, kabkota_id, judul, kategori, tanggal_kegiatan, lokasi, isi_berita, foto_utama, status_berita, verified_by, verified_at)
SELECT
    (SELECT id FROM users WHERE role = 'personil' ORDER BY id ASC LIMIT 1),
    1,
    'Diklat Spesialisasi Pertolongan Pertama & Evakuasi Medis Darurat Angkatan 2026 Resmi Dibuka',
    'DIKLAT',
    DATE_SUB(CURDATE(), INTERVAL 5 DAY),
    'Pusdiklat PMI Provinsi Jawa Tengah',
    'Sebanyak 45 peserta perwakilan KSR Markas dan Perguruan Tinggi mengikuti Pendidikan dan Latihan Spesialisasi Pertolongan Pertama selama lima hari. Materi mencakup penanganan trauma, resusitasi jantung paru, serta simulasi evakuasi korban bencana.',
    NULL,
    'TERBIT',
    (SELECT id FROM users WHERE role IN ('admin_prov', 'superadmin') ORDER BY id ASC LIMIT 1),
    NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM berita_kegiatan WHERE judul = 'Diklat Spesialisasi Pertolongan Pertama & Evakuasi Medis Darurat Angkatan 2026 Resmi Dibuka'
);

INSERT INTO berita_kegiatan (user_id, kabkota_id, judul, kategori, tanggal_kegiatan, lokasi, isi_berita, foto_utama, status_berita, verified_by, verified_at)
SELECT
    (SELECT id FROM users WHERE role = 'personil' ORDER BY id ASC LIMIT 1),
    1,
    'FORPIS Kota Semarang Gelar Bakti Sosial & Pemeriksaan Kesehatan Gratis untuk Lansia',
    'KEGIATAN',
    DATE_SUB(CURDATE(), INTERVAL 7 DAY),
    'Kecamatan Banyumanik, Kota Semarang',
    'Forum Remaja Palang Merah Indonesia (FORPIS) Kota Semarang berkolaborasi dengan tim medis TSR mengadakan pemeriksaan tekanan darah, konsultasi kesehatan ringan, serta pembagian paket sembako bagi warga lanjut usia.',
    NULL,
    'TERBIT',
    (SELECT id FROM users WHERE role = 'admin_kabkota' AND kabkota_id = 1 ORDER BY id ASC LIMIT 1),
    NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM berita_kegiatan WHERE judul = 'FORPIS Kota Semarang Gelar Bakti Sosial & Pemeriksaan Kesehatan Gratis untuk Lansia'
);

INSERT INTO berita_kegiatan (user_id, kabkota_id, judul, kategori, tanggal_kegiatan, lokasi, isi_berita, foto_utama, status_berita, verified_by, verified_at)
SELECT
    (SELECT id FROM users WHERE role = 'personil' ORDER BY id ASC LIMIT 1),
    1,
    'Laporan Kegiatan Sosialisasi Siaga Bencana Gempa Bumi di SMAN 1 Semarang',
    'KEGIATAN',
    CURDATE(),
    'SMAN 1 Semarang',
    'Anggota PMR Wira bersama fasilitator KSR melaksanakan sosialisasi jalur evakuasi dan simulasi perlindungan diri saat gempa bumi kepada 350 siswa kelas X.',
    NULL,
    'MENUNGGU_VERIFIKASI',
    NULL,
    NULL
WHERE NOT EXISTS (
    SELECT 1 FROM berita_kegiatan WHERE judul = 'Laporan Kegiatan Sosialisasi Siaga Bencana Gempa Bumi di SMAN 1 Semarang'
);
