<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

require_role(['superadmin', 'admin_prov', 'pimpinan', 'admin_kabkota']);
header('Content-Type: application/json; charset=utf-8');

$tStart = microtime(true);
$pdo    = db();
$role   = current_role();

$isKabkota = ($role === 'admin_kabkota');
$kabkotaId = $isKabkota ? (int) current_kabkota_id() : 0;

$statusSt = trim((string) ($_GET['status_st'] ?? ''));
$tipeSt   = trim((string) ($_GET['tipe_st'] ?? ''));
$q        = trim((string) ($_GET['q'] ?? ''));

$allowedPerPage = [10, 25, 50, 100];
$perPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($perPage, $allowedPerPage, true)) {
    $perPage = 25;
}
$page = max(1, (int) ($_GET['page'] ?? 1));

$sortAllowlist = [
    'id'            => 'p.id',
    'nomor_surat'   => 'p.nomor_surat',
    'judul_kegiatan'=> 'p.judul_kegiatan',
    'tanggal_mulai' => 'p.tanggal_mulai',
    'status_st'     => 'p.status_st',
];
$sortBy  = (string) ($_GET['sort_by'] ?? 'id');
$sortCol = $sortAllowlist[$sortBy] ?? 'p.id';
$sortDir = strtoupper((string) ($_GET['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

$where  = [];
$params = [];

if ($isKabkota) {
    $where[] = "p.tingkat = 'KABKOTA' AND p.kabkota_id = :kab";
    $params[':kab'] = $kabkotaId;
} else {
    $where[] = "p.tingkat = 'PROVINSI'";
}

if ($statusSt !== '') {
    $where[] = "p.status_st = :st";
    $params[':st'] = $statusSt;
}

if ($tipeSt !== '' && in_array($tipeSt, ['SATUAN', 'KELOMPOK'], true)) {
    $where[] = "p.tipe_st = :tipe";
    $params[':tipe'] = $tipeSt;
}

if ($q !== '') {
    $prefix = $q . '%';
    $where[] = "(p.nomor_surat LIKE :q1 OR p.judul_kegiatan LIKE :q2 OR p.lokasi_nama LIKE :q3)";
    $params[':q1'] = $prefix;
    $params[':q2'] = $prefix;
    $params[':q3'] = $prefix;
}

// Per-column filters
$colNomor    = trim((string) ($_GET['col_nomor'] ?? ''));
$colKegiatan = trim((string) ($_GET['col_kegiatan'] ?? ''));
$colTanggal  = trim((string) ($_GET['col_tanggal'] ?? ''));
$colStatus   = trim((string) ($_GET['col_status'] ?? ''));

if ($colNomor !== '') {
    $where[] = "p.nomor_surat LIKE :cnom";
    $params[':cnom'] = '%' . $colNomor . '%';
}
if ($colKegiatan !== '') {
    $where[] = "(p.judul_kegiatan LIKE :ckeg1 OR p.lokasi_nama LIKE :ckeg2)";
    $params[':ckeg1'] = '%' . $colKegiatan . '%';
    $params[':ckeg2'] = '%' . $colKegiatan . '%';
}
if ($colTanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $colTanggal)) {
    $where[] = "(p.tanggal_mulai <= :ctgl1 AND p.tanggal_selesai >= :ctgl2)";
    $params[':ctgl1'] = $colTanggal;
    $params[':ctgl2'] = $colTanggal;
}
if ($colStatus !== '' && in_array($colStatus, ['DRAFT', 'MENUNGGU_APPROVAL', 'TERBIT', 'SELESAI'], true)) {
    $where[] = "p.status_st = :cstatus";
    $params[':cstatus'] = $colStatus;
}

$colPersonil = trim((string) ($_GET['col_personil'] ?? ''));
if ($colPersonil !== '') {
    $where[] = "EXISTS (SELECT 1 FROM penugasan_personil ppf LEFT JOIN profil_detail prf ON prf.user_id = ppf.user_id WHERE ppf.penugasan_id = p.id AND prf.nama_lengkap LIKE :cpers)";
    $params[':cpers'] = '%' . $colPersonil . '%';
}

$whereSql = implode(' AND ', $where);

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM penugasan p WHERE {$whereSql}");
$cntStmt->execute($params);
$totalFiltered = (int) $cntStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalFiltered / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$dataSql = "
    SELECT p.*,
           (SELECT COUNT(*) FROM penugasan_personil pp WHERE pp.penugasan_id = p.id) AS jml_personil
    FROM penugasan p
    WHERE {$whereSql}
    ORDER BY {$sortCol} {$sortDir}, p.id DESC
    LIMIT {$perPage} OFFSET {$offset}
";
$stmt = $pdo->prepare($dataSql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Batch-fetch personil per Surat Tugas agar bisa ditampilkan di dropdown tabel
$personilBySt = [];
if (!empty($rows)) {
    $stIds = array_map(static fn($row) => (int) $row['id'], $rows);
    $inPh  = implode(',', array_fill(0, count($stIds), '?'));
    $stmtPers = $pdo->prepare("
        SELECT pp.penugasan_id, pp.peran_dalam_tugas, u.unsur_sdm, u.nomor_mis, pr.nama_lengkap
        FROM penugasan_personil pp
        INNER JOIN users u ON u.id = pp.user_id
        LEFT JOIN profil_detail pr ON pr.user_id = u.id
        WHERE pp.penugasan_id IN ({$inPh})
        ORDER BY pr.nama_lengkap ASC
    ");
    $stmtPers->execute($stIds);
    foreach ($stmtPers->fetchAll() as $pRow) {
        $personilBySt[(int) $pRow['penugasan_id']][] = [
            'nama'  => $pRow['nama_lengkap'] ?: '-',
            'peran' => $pRow['peran_dalam_tugas'] ?: 'Anggota Tim',
            'unsur' => unsur_label((string) $pRow['unsur_sdm']),
            'mis'   => $pRow['nomor_mis'] ?: '-',
        ];
    }
}

$canApprove = in_array($role, ['superadmin', 'admin_prov', 'admin_kabkota'], true);
$pdfRoute   = $isKabkota ? 'admin_kabkota/penugasan_pdf' : 'admin_prov/penugasan_pdf';
$formRoute  = $isKabkota ? 'admin_kabkota/penugasan_form' : 'admin_prov/penugasan_form';

$formatted = [];
foreach ($rows as $r) {
    $sid = (int) $r['id'];
    $st  = (string) $r['status_st'];
    $formatted[] = [
        'id'                 => $sid,
        'nomor_surat'        => $r['nomor_surat'],
        'tipe_st'            => $r['tipe_st'] ?? 'KELOMPOK',
        'judul_kegiatan'     => $r['judul_kegiatan'],
        'jenis_tugas'        => $r['jenis_tugas'],
        'tanggal_label'      => format_tanggal_id($r['tanggal_mulai']) . ' - ' . format_tanggal_id($r['tanggal_selesai']),
        'lokasi_nama'        => $r['lokasi_nama'],
        'jml_personil'       => (int) $r['jml_personil'],
        'personil_list'      => $personilBySt[$sid] ?? [],
        'status_st'          => $st,
        'status_badge_class' => status_badge_class($st),
        'nama_kepala_markas' => $r['nama_kepala_markas'] ?? '-',
        'nama_sekretaris'    => $r['nama_sekretaris'] ?? '-',
        'can_approve'        => $canApprove && in_array($st, ['DRAFT', 'MENUNGGU_APPROVAL'], true),
        'can_edit'           => $canApprove && !in_array($st, ['SELESAI', 'DIBATALKAN'], true),
        'can_complete'       => $canApprove && $st === 'TERBIT',
        'can_cancel'         => $canApprove && !in_array($st, ['SELESAI', 'DIBATALKAN'], true),
        'can_delete'         => $canApprove,
        'edit_url'           => route_url($formRoute, ['id' => $sid]),
        'pdf_url'            => route_url($pdfRoute, ['id' => $sid]),
        'qr_url'             => url('cek-st.php?token=' . urlencode($r['qr_token'])),
    ];
}

$queryMs = round((microtime(true) - $tStart) * 1000, 2);

echo json_encode([
    'data' => $formatted,
    'meta' => [
        'page'           => $page,
        'per_page'       => $perPage,
        'total_filtered' => $totalFiltered,
        'total_pages'    => $totalPages,
        'has_next'       => $page < $totalPages,
        'has_prev'       => $page > 1,
        'query_ms'       => $queryMs,
    ],
], JSON_UNESCAPED_UNICODE);
exit;
