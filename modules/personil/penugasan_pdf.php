<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['personil']);
require_once BASE_PATH . '/helpers/pdf_qr.php';

$userId = (int) current_user()['id'];
$stId   = (int) ($_GET['id'] ?? 0);
$pdo    = db();

// Pastikan personil benar-benar ditugaskan di ST ini
$stmt = $pdo->prepare("
    SELECT p.*, w.nama_kabkota, w.alamat_markas
    FROM penugasan p
    INNER JOIN penugasan_personil pp ON pp.penugasan_id = p.id
    LEFT JOIN wilayah_kabkota w ON w.id = p.kabkota_id
    WHERE p.id = :id AND pp.user_id = :uid AND p.status_st IN ('TERBIT','SELESAI')
    LIMIT 1
");
$stmt->execute([':id' => $stId, ':uid' => $userId]);
$st = $stmt->fetch();

if (!$st) {
    http_response_code(403);
    exit('Surat Tugas tidak ditemukan atau Anda tidak termasuk dalam surat tugas ini.');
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
$stmtP->execute([':pid' => $stId]);
$personilList = $stmtP->fetchAll();

$qrUrl    = url('cek-st.php?token=' . urlencode($st['qr_token']));
$qrBase64 = generate_qr_base64($qrUrl, 160);

ob_start();
require BASE_PATH . '/templates/pdf_surat_tugas.php';
$html = (string) ob_get_clean();

$safeFile = 'ST_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $st['nomor_surat']) . '.pdf';
render_pdf_from_html($html, $safeFile, false);
