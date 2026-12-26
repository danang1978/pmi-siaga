<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan', 'admin_kabkota']);
require_once BASE_PATH . '/helpers/pdf_qr.php';

$pdo    = db();
$role   = current_role();
$format = strtolower(trim((string) ($_GET['format'] ?? 'excel')));
if (!in_array($format, ['excel', 'pdf'], true)) {
    $format = 'excel';
}

// Isolasi wilayah wajib untuk admin_kabkota
$kabRaw    = ($role === 'admin_kabkota')
    ? (string) current_kabkota_id()
    : trim((string) ($_GET['kabkota_id'] ?? '0'));
$kabkotaId = is_numeric($kabRaw) ? (int) $kabRaw : 0;

$tab       = trim((string) ($_GET['tab'] ?? 'semua'));
$status    = trim((string) ($_GET['status'] ?? ''));
$misFilter = trim((string) ($_GET['mis_filter'] ?? 'all'));
$q         = trim((string) ($_GET['q'] ?? ''));

$sortAllowlist = [
    'id'                 => 'u.id',
    'nama_lengkap'       => 'p.nama_lengkap',
    'nik'                => 'u.nik',
    'nomor_mis'          => 'u.nomor_mis',
    'unsur_sdm'          => 'u.unsur_sdm',
    'status_keanggotaan' => 'u.status_keanggotaan',
];
$sortBy  = (string) ($_GET['sort_by'] ?? 'id');
$sortCol = $sortAllowlist[$sortBy] ?? 'u.id';
$sortDir = strtoupper((string) ($_GET['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

$where  = ["u.role IN ('personil', 'kepala_markas', 'pimpinan')"];
$params = [];

if ($kabRaw === 'prov' && $role !== 'admin_kabkota') {
    $where[] = "u.kabkota_id IS NULL";
} elseif ($kabkotaId > 0) {
    $where[] = "u.kabkota_id = :kab";
    $params[':kab'] = $kabkotaId;
}

match ($tab) {
    'pengurus' => $where[] = "u.unsur_sdm = 'PENGURUS'",
    'pegawai'  => $where[] = "u.unsur_sdm = 'PEGAWAI'",
    'pmr'      => $where[] = "u.unsur_sdm IN ('PMR_MULA','PMR_MADYA','PMR_WIRA')",
    'ksr'      => $where[] = "u.unsur_sdm IN ('KSR_PT','KSR_MARKAS')",
    'tsr'      => $where[] = "u.unsur_sdm = 'TSR'",
    default    => null,
};

if ($status !== '') {
    $where[] = "u.status_keanggotaan = :status";
    $params[':status'] = $status;
}

if ($misFilter === 'has_mis') {
    $where[] = "(u.nomor_mis IS NOT NULL AND u.nomor_mis <> '')";
} elseif ($misFilter === 'no_mis') {
    $where[] = "(u.nomor_mis IS NULL OR u.nomor_mis = '')";
}

if ($q !== '') {
    $prefix = $q . '%';
    $where[] = "(u.nik LIKE :q1 OR u.nomor_mis LIKE :q2 OR u.nia LIKE :q3 OR p.nama_lengkap LIKE :q4)";
    $params[':q1'] = $prefix;
    $params[':q2'] = $prefix;
    $params[':q3'] = $prefix;
    $params[':q4'] = $prefix;
}

$colNama   = trim((string) ($_GET['col_nama'] ?? ''));
$colMis    = trim((string) ($_GET['col_mis'] ?? ''));
$colNia    = trim((string) ($_GET['col_nia'] ?? ''));
$colUnit   = trim((string) ($_GET['col_unit'] ?? ''));
$colWa     = trim((string) ($_GET['col_wa'] ?? ''));
$colUnsur  = trim((string) ($_GET['col_unsur'] ?? ''));
$colStatus = trim((string) ($_GET['col_status'] ?? ''));

if ($colNama !== '') {
    $where[] = "(p.nama_lengkap LIKE :cn1 OR u.nik LIKE :cn2)";
    $params[':cn1'] = '%' . $colNama . '%';
    $params[':cn2'] = $colNama . '%';
}
if ($colMis !== '') {
    $where[] = "u.nomor_mis LIKE :cmis";
    $params[':cmis'] = $colMis . '%';
}
if ($colNia !== '') {
    $where[] = "u.nia LIKE :cnia";
    $params[':cnia'] = $colNia . '%';
}
if ($colUnit !== '') {
    $where[] = "(w.nama_kabkota LIKE :cu1 OR un.nama_unit LIKE :cu2)";
    $params[':cu1'] = '%' . $colUnit . '%';
    $params[':cu2'] = '%' . $colUnit . '%';
}
if ($colWa !== '') {
    $where[] = "u.no_wa LIKE :cwa";
    $params[':cwa'] = $colWa . '%';
}
$allowedUnsur = ['PEGAWAI', 'PENGURUS', 'PMR_MULA', 'PMR_MADYA', 'PMR_WIRA', 'KSR_PT', 'KSR_MARKAS', 'TSR'];
if ($colUnsur !== '' && in_array($colUnsur, $allowedUnsur, true)) {
    $where[] = "u.unsur_sdm = :cunsur";
    $params[':cunsur'] = $colUnsur;
}
if ($colStatus !== '') {
    $where[] = "u.status_keanggotaan = :cstatus";
    $params[':cstatus'] = $colStatus;
}

$masaBaktiFilter = trim((string) ($_GET['masa_bakti_filter'] ?? ''));
if ($masaBaktiFilter === 'aktif') {
    $where[] = "(p.masa_bakti_selesai IS NOT NULL AND p.masa_bakti_selesai >= CURDATE())";
} elseif ($masaBaktiFilter === 'segera_habis') {
    $where[] = "(p.masa_bakti_selesai IS NOT NULL AND p.masa_bakti_selesai >= CURDATE() AND p.masa_bakti_selesai <= DATE_ADD(CURDATE(), INTERVAL 90 DAY))";
} elseif ($masaBaktiFilter === 'habis') {
    $where[] = "(p.masa_bakti_selesai IS NOT NULL AND p.masa_bakti_selesai < CURDATE())";
}

$limit = ($format === 'pdf') ? 2000 : 20000;
$sql = "
    SELECT u.id, u.nik, u.nomor_mis, u.nia, u.email, u.no_wa, u.unsur_sdm, u.status_keanggotaan,
           w.nama_kabkota, un.nama_unit, p.*
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY {$sortCol} {$sortDir}, u.id DESC
    LIMIT {$limit}
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Label wilayah untuk judul laporan
$wilayahTitle = 'Seluruh Provinsi & Kab/Kota Jawa Tengah';
if ($kabRaw === 'prov' && $role !== 'admin_kabkota') {
    $wilayahTitle = 'PMI Provinsi Jawa Tengah';
} elseif ($kabkotaId > 0) {
    $stW = $pdo->prepare("SELECT nama_kabkota FROM wilayah_kabkota WHERE id = :id LIMIT 1");
    $stW->execute([':id' => $kabkotaId]);
    $wilayahTitle = (string) ($stW->fetchColumn() ?: 'PMI Kab/Kota');
}

$tabLabels = [
    'semua'    => 'Semua Unsur',
    'pengurus' => 'Pengurus',
    'pegawai'  => 'Pegawai',
    'pmr'      => 'PMR',
    'ksr'      => 'KSR',
    'tsr'      => 'TSR',
];
$kategoriTitle = $tabLabels[$tab] ?? 'Semua Unsur';
$printedAt     = date('d/m/Y H:i') . ' WIB';
$fileBase      = 'data_sdm_pmi_' . preg_replace('/[^a-z0-9_]/i', '_', $tab) . '_' . date('Ymd_His');

audit_log('SDM_EXPORTED', 'users', $format, "Export {$format} data SDM (wilayah={$wilayahTitle}, tab={$tab}, total=" . count($rows) . ')');

if ($format === 'excel') {
    if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
        http_response_code(500);
        exit('Library PhpSpreadsheet belum terpasang. Jalankan composer install.');
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet       = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Data Relawan PMI');

    // Judul & Subjudul
    $sheet->mergeCells('A1:O1');
    $sheet->setCellValue('A1', 'DATA SDM & RELAWAN PALANG MERAH INDONESIA');
    $sheet->getStyle('A1')->applyFromArray([
        'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '011E41']],
    ]);

    $sheet->mergeCells('A2:O2');
    $sheet->setCellValue('A2', "Wilayah: {$wilayahTitle} | Kategori: {$kategoriTitle} | Total: " . count($rows) . " data | Dicetak: {$printedAt}");
    $sheet->getStyle('A2')->applyFromArray([
        'font' => ['size' => 10, 'color' => ['rgb' => '475569']],
    ]);

    $headers = [
        'No', 'NIK', 'Nomor MIS', 'NIA', 'Nama Lengkap', 'L/P',
        'Gol. Darah', 'Unsur SDM', 'Jabatan / Peran', 'Wilayah Kab/Kota',
        'Unit / Markas', 'No. WA', 'Email', 'Status Keanggotaan', 'Masa Bakti Selesai',
    ];
    foreach ($headers as $idx => $h) {
        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
        $sheet->setCellValue($col . '4', $h);
    }
    $sheet->getStyle('A4:O4')->applyFromArray([
        'font'      => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
        'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '011E41']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
    ]);
    $sheet->getRowDimension(4)->setRowHeight(24);

    $rowNum = 5;
    foreach ($rows as $i => $r) {
        $jk = (string) ($r['jenis_kelamin'] ?? '-');
        if ($jk === 'LAKI_LAKI' || $jk === 'L') {
            $jk = 'L';
        } elseif ($jk === 'PEREMPUAN' || $jk === 'P') {
            $jk = 'P';
        }
        $jabatan = trim((string) ($r['jabatan_struktural'] ?? ''));
        if ($jabatan === '') {
            $jabatan = '-';
        }
        $wilayahRow = !empty($r['nama_kabkota']) ? (string) $r['nama_kabkota'] : 'PMI Provinsi Jawa Tengah';

        $sheet->setCellValue('A' . $rowNum, $i + 1);
        $sheet->setCellValueExplicit('B' . $rowNum, (string) ($r['nik'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C' . $rowNum, (string) ($r['nomor_mis'] ?: '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D' . $rowNum, (string) ($r['nia'] ?: '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('E' . $rowNum, (string) ($r['nama_lengkap'] ?? '-'));
        $sheet->setCellValue('F' . $rowNum, $jk);
        $sheet->setCellValue('G' . $rowNum, (string) ($r['gol_darah'] ?: '-'));
        $sheet->setCellValue('H' . $rowNum, unsur_label((string) ($r['unsur_sdm'] ?? '')));
        $sheet->setCellValue('I' . $rowNum, $jabatan);
        $sheet->setCellValue('J' . $rowNum, $wilayahRow);
        $sheet->setCellValue('K' . $rowNum, (string) ($r['nama_unit'] ?: '-'));
        $sheet->setCellValueExplicit('L' . $rowNum, (string) ($r['no_wa'] ?: '-'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('M' . $rowNum, (string) ($r['email'] ?: '-'));
        $sheet->setCellValue('N' . $rowNum, (string) ($r['status_keanggotaan'] ?? '-'));
        $sheet->setCellValue('O' . $rowNum, !empty($r['masa_bakti_selesai']) ? format_tanggal_id((string) $r['masa_bakti_selesai']) : '-');
        $rowNum++;
    }

    $lastRow = max(4, $rowNum - 1);
    $sheet->getStyle("A4:O{$lastRow}")->applyFromArray([
        'borders' => [
            'allBorders' => [
                'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                'color'       => ['rgb' => 'CBD5E1'],
            ],
        ],
    ]);
    for ($colIdx = 1; $colIdx <= 15; $colIdx++) {
        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
    $sheet->freezePane('A5');

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

// Format PDF (A4 Landscape)
$tbodyHtml = '';
if (!$rows) {
    $tbodyHtml = '<tr><td colspan="8" style="text-align:center;padding:18px;color:#64748b;">Tidak ada data relawan sesuai filter.</td></tr>';
} else {
    foreach ($rows as $i => $r) {
        $bg = ($i % 2 === 1) ? '#f8fafc' : '#ffffff';
        $wilayahRow = !empty($r['nama_kabkota']) ? (string) $r['nama_kabkota'] : 'PMI Provinsi Jawa Tengah';
        $jabatan = trim((string) ($r['jabatan_struktural'] ?? ''));
        $unsurTxt = unsur_label((string) ($r['unsur_sdm'] ?? '')) . ($jabatan !== '' ? '<br><span style="color:#475569;font-size:8pt;">' . e($jabatan) . '</span>' : '');
        $misNia = e($r['nomor_mis'] ?: 'Belum MIS') . '<br><span style="color:#475569;font-size:8pt;">NIA: ' . e($r['nia'] ?: '-') . '</span>';
        $unitTxt = e($wilayahRow) . '<br><span style="color:#475569;font-size:8pt;">' . e($r['nama_unit'] ?: '-') . '</span>';

        $tbodyHtml .= '<tr style="background:' . $bg . ';">'
            . '<td style="text-align:center;">' . ($i + 1) . '</td>'
            . '<td><strong>' . e($r['nama_lengkap'] ?? '-') . '</strong></td>'
            . '<td style="font-family:monospace;">' . e($r['nik'] ?? '-') . '</td>'
            . '<td style="font-family:monospace;">' . $misNia . '</td>'
            . '<td>' . $unsurTxt . '</td>'
            . '<td>' . $unitTxt . '</td>'
            . '<td>' . e($r['no_wa'] ?: '-') . '</td>'
            . '<td style="text-align:center;"><strong>' . e($r['status_keanggotaan'] ?? '-') . '</strong></td>'
            . '</tr>';
    }
}

$limitNotice = (count($rows) >= $limit)
    ? '<p style="margin-top:8px;font-size:8pt;color:#b91c1c;">Catatan: Tampilan PDF dibatasi maksimal 2.000 baris. Gunakan Export Excel untuk mengunduh hingga 20.000 baris.</p>'
    : '';

$html = '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><style>
body { font-family: "Trebuchet MS", Arial, sans-serif; font-size: 9pt; color: #011E41; margin: 14px 18px; }
.header { border-bottom: 3px solid #EE2436; padding-bottom: 8px; margin-bottom: 12px; }
.header h1 { margin: 0; font-size: 14pt; color: #011E41; letter-spacing: 0.3px; }
.header .meta { margin-top: 3px; font-size: 8.5pt; color: #475569; }
table { width: 100%; border-collapse: collapse; }
th { background: #011E41; color: #ffffff; font-size: 8.5pt; padding: 6px 6px; border: 1px solid #011E41; text-align: left; }
td { padding: 5px 6px; border: 1px solid #cbd5e1; vertical-align: top; font-size: 8.5pt; }
</style></head><body>
<div class="header">
  <h1>REKAP DATA SDM &amp; RELAWAN PALANG MERAH INDONESIA</h1>
  <div class="meta">Wilayah: <strong>' . e($wilayahTitle) . '</strong> &bull; Kategori: <strong>' . e($kategoriTitle) . '</strong> &bull; Total: <strong>' . count($rows) . ' data</strong> &bull; Dicetak: ' . e($printedAt) . '</div>
</div>
<table>
  <thead>
    <tr>
      <th style="width:28px;text-align:center;">No</th>
      <th>Nama Lengkap</th>
      <th style="width:110px;">NIK</th>
      <th style="width:120px;">Nomor MIS / NIA</th>
      <th>Unsur &amp; Jabatan</th>
      <th>Wilayah &amp; Unit</th>
      <th style="width:90px;">No. WA</th>
      <th style="width:95px;text-align:center;">Status</th>
    </tr>
  </thead>
  <tbody>' . $tbodyHtml . '</tbody>
</table>
' . $limitNotice . '
</body></html>';

$download = (($_GET['download'] ?? '0') === '1');
render_pdf_from_html($html, $fileBase . '.pdf', $download, 'landscape');
