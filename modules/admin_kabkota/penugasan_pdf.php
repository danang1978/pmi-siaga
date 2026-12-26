<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['admin_kabkota']);
require_once BASE_PATH . '/helpers/pdf_qr.php';

$kabkotaId = current_kabkota_id();
$id = (int) ($_GET['id'] ?? 0);
$pdo = db();

$stmt = $pdo->prepare("
    SELECT p.*, w.nama_kabkota, w.alamat_markas
    FROM penugasan p
    LEFT JOIN wilayah_kabkota w ON w.id = p.kabkota_id
    WHERE p.id = :id AND p.tingkat = 'KABKOTA' AND p.kabkota_id = :kab
    LIMIT 1
");
$stmt->execute([':id' => $id, ':kab' => $kabkotaId]);
$st = $stmt->fetch();

if (!$st) {
    http_response_code(404);
    exit('Surat Tugas tidak ditemukan di wilayah Anda.');
}

$stmtP = $pdo->prepare("
    SELECT pp.peran_dalam_tugas, u.nomor_mis, u.nia, u.unsur_sdm, pr.nama_lengkap, w.nama_kabkota, un.nama_unit
    FROM penugasan_personil pp
    INNER JOIN users u ON u.id = pp.user_id
    LEFT JOIN profil_detail pr ON pr.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE pp.penugasan_id = :pid
    ORDER BY pr.nama_lengkap ASC
");
$stmtP->execute([':pid' => $id]);
$personilList = $stmtP->fetchAll();

$qrUrl    = url('cek-st.php?token=' . urlencode($st['qr_token']));
$qrBase64 = generate_qr_base64($qrUrl, 160);

ob_start();
require BASE_PATH . '/templates/pdf_surat_tugas.php';
$html = (string) ob_get_clean();

$safeFile = 'ST_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $st['nomor_surat']) . '.pdf';
render_pdf_from_html($html, $safeFile, false);
