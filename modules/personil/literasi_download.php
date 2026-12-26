<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_login();
$pdo       = db();
$role      = current_role();
$kabkotaId = (int) (current_kabkota_id() ?? 0);
$id        = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(404);
    exit('Bacaan tidak ditemukan.');
}

$sql = "SELECT * FROM literasi_bacaan WHERE id = :id";
$params = [':id' => $id];

if ($role === 'personil') {
    $sql .= " AND is_active = 1 AND (tingkat = 'PROVINSI' OR kabkota_id = :kab)";
    $params[':kab'] = $kabkotaId;
} elseif ($role === 'admin_kabkota') {
    $sql .= " AND (tingkat = 'PROVINSI' OR kabkota_id = :kab)";
    $params[':kab'] = $kabkotaId;
}
$sql .= " LIMIT 1";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    exit('Bacaan tidak ditemukan atau Anda tidak memiliki akses.');
}

$uploadsRoot = realpath(BASE_PATH . '/public/uploads');
$filePath    = realpath(BASE_PATH . '/public/' . ltrim((string) $row['file_pdf'], '/'));

if (!$uploadsRoot || !$filePath || !str_starts_with($filePath, $uploadsRoot) || !is_file($filePath)) {
    http_response_code(404);
    exit('File PDF tidak ditemukan di server.');
}

$pdo->prepare("UPDATE literasi_bacaan SET total_diunduh = total_diunduh + 1 WHERE id = :id")->execute([':id' => $id]);

$safeName = trim((string) preg_replace('/[^a-zA-Z0-9_-]+/', '_', (string) $row['judul']), '_');
if ($safeName === '') {
    $safeName = 'literasi_pmi_' . $id;
}
$downloadName = substr($safeName, 0, 80) . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($filePath);
exit;
