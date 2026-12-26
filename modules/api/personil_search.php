<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'admin_kabkota']);
header('Content-Type: application/json; charset=utf-8');

$pdo  = db();
$role = current_role();

// Isolasi wilayah wajib untuk admin_kabkota
$kabkotaId = ($role === 'admin_kabkota')
    ? (int) current_kabkota_id()
    : (int) ($_GET['kabkota_id'] ?? 0);

$q = trim((string) ($_GET['q'] ?? ''));

$where  = ["u.role = 'personil'", "u.status_keanggotaan = 'AKTIF'"];
$params = [];

if ($kabkotaId > 0) {
    $where[] = "u.kabkota_id = :kab";
    $params[':kab'] = $kabkotaId;
}

if ($q !== '') {
    $prefix = $q . '%';
    $where[] = "(u.nik LIKE :q1 OR u.nomor_mis LIKE :q2 OR u.nia LIKE :q3 OR p.nama_lengkap LIKE :q4)";
    $params[':q1'] = $prefix;
    $params[':q2'] = $prefix;
    $params[':q3'] = $prefix;
    $params[':q4'] = $prefix;
}

$sql = "
    SELECT u.id, u.nik, u.nomor_mis, u.nia, u.unsur_sdm,
           p.nama_lengkap, w.nama_kabkota, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY u.id DESC
    LIMIT 20
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$out = [];
foreach ($stmt->fetchAll() as $r) {
    $out[] = [
        'id'           => (int) $r['id'],
        'nik'          => $r['nik'],
        'nomor_mis'    => $r['nomor_mis'] ?: '-',
        'nia'          => $r['nia'] ?: '-',
        'nama_lengkap' => $r['nama_lengkap'] ?: $r['nik'],
        'unsur_label'  => unsur_label($r['unsur_sdm']),
        'nama_kabkota' => $r['nama_kabkota'] ?: '-',
        'nama_unit'    => $r['nama_unit'] ?: '-',
    ];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
exit;
