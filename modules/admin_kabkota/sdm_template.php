<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);

if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
    http_response_code(500);
    exit('PhpSpreadsheet belum terpasang. Jalankan composer install.');
}

$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Template Import SDM');

$headers = ['nik', 'nomor_mis', 'nia', 'nama_lengkap', 'no_wa', 'email', 'unsur_sdm', 'gol_darah', 'instansi_sekolah'];
foreach ($headers as $idx => $h) {
    $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
    $sheet->setCellValue($col . '1', $h);
}

$sample = ['3374112233440099', 'MIS-3374-9001', 'NIA-SMG-9001', 'Contoh Relawan PMI', '081234567890', 'relawan@contoh.id', 'KSR_MARKAS', 'O', 'Markas PMI'];
foreach ($sample as $idx => $val) {
    $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
    $sheet->setCellValueExplicit($col . '2', $val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="template_import_sdm_pmi.xlsx"');
header('Cache-Control: max-age=0');

$writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
$writer->save('php://output');
exit;
