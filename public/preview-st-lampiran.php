<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once BASE_PATH . '/helpers/pdf_qr.php';

$st = [
    'id'                 => 999,
    'nomor_surat'        => '099/ST-PMI-JTG/12/2026',
    'tingkat'            => 'PROVINSI',
    'kabkota_id'         => null,
    'tipe_st'            => 'KELOMPOK',
    'judul_kegiatan'     => 'Operasi Tanggap Darurat Banjir & Tanah Longsor Wilayah Pantura Jawa Tengah',
    'jenis_tugas'        => 'Tanggap Darurat Bencana',
    'tanggal_mulai'      => '2026-12-27',
    'tanggal_selesai'    => '2026-12-31',
    'lokasi_nama'        => 'Posko Terpadu PMI Kab. Demak & Kab. Kudus',
    'deskripsi'          => 'Melaksanakan kaji cepat dampak bencana, pelayanan pertolongan pertama, evakuasi warga terdampak, layanan dapur umum, serta distribusi logistik dan air bersih.',
    'status_st'          => 'TERBIT',
    'nama_kepala_markas' => 'Drs. Hendro Kusumo, M.Si',
    'nama_sekretaris'    => 'Prof. Dr. FX. Adji Samekto, S.H., M.Hum.',
    'approved_kamarkas_at' => '2026-12-26 17:30:00',
    'qr_token'           => 'demo_preview_st_lampiran_25_personil_2026',
    'created_at'         => '2026-12-26 17:00:00',
];

$dummyPool = [
    ['Andi Pratama, S.Kep', 'MIS-3374-0001', 'KSR_MARKAS', 'KSR Markas Kota Semarang', 'Koordinator Lapangan / Ketua Tim'],
    ['Siti Rahmawati', 'MIS-3374-0002', 'KSR_MARKAS', 'KSR Markas Kota Semarang', 'Tim Pertolongan Pertama (PP)'],
    ['Budi Santoso', 'MIS-3321-0003', 'KSR_MARKAS', 'KSR Markas Kab. Demak', 'Tim Evakuasi / SAR'],
    ['Dewi Lestari, A.Md.Kep', 'MIS-3374-0004', 'TSR', 'TSR Kesehatan PMI Jateng', 'Tim Medis / Ambulans'],
    ['Rizky Maulana', 'MIS-3321-0005', 'KSR_PT', 'KSR PMI Unit UNDIP', 'Tim Asesmen / Kaji Cepat'],
    ['Nadia Putri Utami', 'MIS-3374-0006', 'KSR_PT', 'KSR PMI Unit UNNES', 'Tim Psikososial (PSP)'],
    ['Hendra Wijaya', 'MIS-3322-0007', 'PEGAWAI', 'Markas PMI Provinsi Jateng', 'Tim Logistik & Distribusi'],
    ['Fajar Nugroho', 'MIS-3374-0008', 'PEGAWAI', 'Markas PMI Provinsi Jateng', 'Driver / Pengemudi'],
    ['Kartika Sari', 'MIS-3319-0009', 'KSR_MARKAS', 'KSR Markas Kab. Kudus', 'Tim Dapur Umum'],
    ['Agung Prasetyo', 'MIS-3321-0010', 'TSR', 'TSR Logistik Kab. Demak', 'Tim WASH (Air & Sanitasi)'],
    ['Lina Marlina', 'MIS-3374-0011', 'KSR_MARKAS', 'KSR Markas Kota Semarang', 'Tim Humas & Dokumentasi'],
    ['Bagus Setiawan', 'MIS-3324-0012', 'KSR_MARKAS', 'KSR Markas Kab. Kendal', 'Tim Evakuasi / SAR'],
    ['Wahyu Hidayat', 'MIS-3318-0013', 'TSR', 'TSR Kab. Pati', 'Tim Dapur Umum'],
    ['Ratna Kumalasari', 'MIS-3374-0014', 'KSR_PT', 'KSR PMI Unit UDINUS', 'Tim Pertolongan Pertama (PP)'],
    ['Dimas Aditya', 'MIS-3321-0015', 'KSR_MARKAS', 'KSR Markas Kab. Demak', 'Tim Logistik & Distribusi'],
    ['Eko Supriyanto', 'MIS-3374-0016', 'PEGAWAI', 'Markas PMI Provinsi Jateng', 'Driver / Pengemudi'],
    ['Maya Puspitasari', 'MIS-3319-0017', 'KSR_MARKAS', 'KSR Markas Kab. Kudus', 'Tim Psikososial (PSP)'],
    ['Teguh Santoso', 'MIS-3320-0018', 'TSR', 'TSR Kab. Jepara', 'Tim WASH (Air & Sanitasi)'],
    ['Indah Permatasari', 'MIS-3374-0019', 'KSR_PT', 'KSR PMI Unit UIN Walisongo', 'Tim Asesmen / Kaji Cepat'],
    ['Arif Rahman Hakim', 'MIS-3322-0020', 'KSR_MARKAS', 'KSR Markas Kab. Semarang', 'Tim Evakuasi / SAR'],
    ['Yuniarti', 'MIS-3321-0021', 'KSR_MARKAS', 'KSR Markas Kab. Demak', 'Tim Dapur Umum'],
    ['Galih Permadi', 'MIS-3374-0022', 'TSR', 'TSR IT & Infokom Jateng', 'Tim Humas & Dokumentasi'],
    ['Fitriani', 'MIS-3319-0023', 'KSR_MARKAS', 'KSR Markas Kab. Kudus', 'Tim Pertolongan Pertama (PP)'],
    ['Bayu Segara', 'MIS-3324-0024', 'KSR_MARKAS', 'KSR Markas Kab. Kendal', 'Tim Logistik & Distribusi'],
    ['Surya Darmawan', 'MIS-3374-0025', 'KSR_MARKAS', 'KSR Markas Kota Semarang', 'Anggota Tim'],
];

$personilList = [];
foreach ($dummyPool as $d) {
    $personilList[] = [
        'nama_lengkap'      => $d[0],
        'nomor_mis'         => $d[1],
        'unsur_sdm'         => $d[2],
        'nama_unit'         => $d[3],
        'peran_dalam_tugas' => $d[4],
    ];
}

$qrUrl    = url('cek-st.php?token=' . urlencode($st['qr_token']));
$qrBase64 = generate_qr_base64($qrUrl, 160);

ob_start();
require BASE_PATH . '/templates/pdf_surat_tugas.php';
$html = (string) ob_get_clean();

render_pdf_from_html($html, 'Preview_ST_Lampiran_25_Personil.pdf', false);
