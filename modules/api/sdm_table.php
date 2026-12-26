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

// Isolasi wilayah wajib untuk admin_kabkota
$kabRaw    = ($role === 'admin_kabkota')
    ? (string) current_kabkota_id()
    : trim((string) ($_GET['kabkota_id'] ?? '0'));
$kabkotaId = is_numeric($kabRaw) ? (int) $kabRaw : 0;

$tab       = trim((string) ($_GET['tab'] ?? 'semua'));
$status    = trim((string) ($_GET['status'] ?? ''));
$misFilter = trim((string) ($_GET['mis_filter'] ?? 'all'));
$q         = trim((string) ($_GET['q'] ?? ''));

$allowedPerPage = [10, 25, 50, 100];
$perPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($perPage, $allowedPerPage, true)) {
    $perPage = 25;
}
$page     = max(1, (int) ($_GET['page'] ?? 1));
$cursorId = (int) ($_GET['cursor_id'] ?? 0);
$dir      = (string) ($_GET['dir'] ?? '');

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

$needProfileJoinForCount = false;
$needUnitJoinForCount    = false;
if ($q !== '') {
    $needProfileJoinForCount = true;
    $prefix = $q . '%';
    $where[] = "(u.nik LIKE :q1 OR u.nomor_mis LIKE :q2 OR u.nia LIKE :q3 OR p.nama_lengkap LIKE :q4)";
    $params[':q1'] = $prefix;
    $params[':q2'] = $prefix;
    $params[':q3'] = $prefix;
    $params[':q4'] = $prefix;
}

// Per-column filters
$colNama   = trim((string) ($_GET['col_nama'] ?? ''));
$colMis    = trim((string) ($_GET['col_mis'] ?? ''));
$colNia    = trim((string) ($_GET['col_nia'] ?? ''));
$colUnit   = trim((string) ($_GET['col_unit'] ?? ''));
$colWa     = trim((string) ($_GET['col_wa'] ?? ''));
$colUnsur  = trim((string) ($_GET['col_unsur'] ?? ''));
$colStatus = trim((string) ($_GET['col_status'] ?? ''));

if ($colNama !== '') {
    $needProfileJoinForCount = true;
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
    $needUnitJoinForCount = true;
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
    $needProfileJoinForCount = true;
    $where[] = "(p.masa_bakti_selesai IS NOT NULL AND p.masa_bakti_selesai >= CURDATE())";
} elseif ($masaBaktiFilter === 'segera_habis') {
    $needProfileJoinForCount = true;
    $where[] = "(p.masa_bakti_selesai IS NOT NULL AND p.masa_bakti_selesai >= CURDATE() AND p.masa_bakti_selesai <= DATE_ADD(CURDATE(), INTERVAL 90 DAY))";
} elseif ($masaBaktiFilter === 'habis') {
    $needProfileJoinForCount = true;
    $where[] = "(p.masa_bakti_selesai IS NOT NULL AND p.masa_bakti_selesai < CURDATE())";
}

$whereSql = implode(' AND ', $where);

// Count query (hanya join jika filter kolom membutuhkan agar cepat di jutaan baris)
$countSql = "SELECT COUNT(*) FROM users u "
    . ($needProfileJoinForCount ? "LEFT JOIN profil_detail p ON p.user_id = u.id " : "")
    . ($needUnitJoinForCount ? "LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id LEFT JOIN units un ON un.id = u.unit_id " : "")
    . "WHERE {$whereSql}";
$cntStmt = $pdo->prepare($countSql);
$cntStmt->execute($params);
$totalFiltered = (int) $cntStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalFiltered / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}

// Keyset Pagination O(log N) jika sort default u.id DESC dan ada cursor_id
$useKeyset = ($sortBy === 'id' && $sortDir === 'DESC' && $cursorId > 0 && in_array($dir, ['next', 'prev'], true));
$dataWhere = $whereSql;
$dataParams = $params;
$orderSql = "{$sortCol} {$sortDir}, u.id DESC";
$limitSql = "LIMIT " . $perPage;

if ($useKeyset) {
    if ($dir === 'next') {
        $dataWhere .= " AND u.id < :cursor_id";
        $dataParams[':cursor_id'] = $cursorId;
        $orderSql = "u.id DESC";
    } else {
        $dataWhere .= " AND u.id > :cursor_id";
        $dataParams[':cursor_id'] = $cursorId;
        $orderSql = "u.id ASC";
    }
} else {
    $offset = ($page - 1) * $perPage;
    $limitSql = "LIMIT " . $perPage . " OFFSET " . $offset;
}

$dataSql = "
    SELECT u.id, u.nik, u.nomor_mis, u.nia, u.no_wa, u.unsur_sdm, u.status_keanggotaan,
           p.nama_lengkap, p.masa_bakti_selesai, w.nama_kabkota, un.nama_unit
    FROM users u
    LEFT JOIN profil_detail p ON p.user_id = u.id
    LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
    LEFT JOIN units un ON un.id = u.unit_id
    WHERE {$dataWhere}
    ORDER BY {$orderSql}
    {$limitSql}
";
$stmt = $pdo->prepare($dataSql);
$stmt->execute($dataParams);
$rows = $stmt->fetchAll();

if ($useKeyset && $dir === 'prev') {
    $rows = array_reverse($rows);
}

$canEdit     = in_array($role, ['superadmin', 'admin_prov', 'admin_kabkota'], true);
$editRoute   = ($role === 'admin_kabkota') ? 'admin_kabkota/sdm_form' : 'admin_prov/sdm_form';
$detailRoute = ($role === 'admin_kabkota') ? 'admin_kabkota/sdm_detail' : 'admin_prov/sdm_detail';

$todayStr  = date('Y-m-d');
$soonLimit = date('Y-m-d', strtotime('+90 days'));

$alasanMap = [];
$nonAktifIds = [];
foreach ($rows as $r) {
    if (($r['status_keanggotaan'] ?? '') !== 'AKTIF') {
        $nonAktifIds[] = (int) $r['id'];
    }
}
if (!empty($nonAktifIds)) {
    $inP = implode(',', array_fill(0, count($nonAktifIds), '?'));
    $stAl = $pdo->prepare("SELECT user_id, alasan FROM log_status_keanggotaan WHERE user_id IN ({$inP}) ORDER BY id DESC");
    $stAl->execute($nonAktifIds);
    foreach ($stAl->fetchAll() as $alRow) {
        $uKey = (int) $alRow['user_id'];
        if (!isset($alasanMap[$uKey]) && trim((string) ($alRow['alasan'] ?? '')) !== '') {
            $alasanMap[$uKey] = trim((string) $alRow['alasan']);
        }
    }
}

$formatted = [];
foreach ($rows as $r) {
    $mbStatus = '';
    if (($r['unsur_sdm'] ?? '') === 'PENGURUS' && !empty($r['masa_bakti_selesai'])) {
        if ($r['masa_bakti_selesai'] < $todayStr) {
            $mbStatus = 'HABIS';
        } elseif ($r['masa_bakti_selesai'] <= $soonLimit) {
            $mbStatus = 'SEGERA_HABIS';
        } else {
            $mbStatus = 'AKTIF';
        }
    }
    $formatted[] = [
        'id'                 => (int) $r['id'],
        'nik'                => $r['nik'],
        'nomor_mis'          => $r['nomor_mis'] ?: null,
        'nia'                => $r['nia'] ?: '-',
        'no_wa'              => $r['no_wa'],
        'nama_lengkap'       => $r['nama_lengkap'] ?: $r['nik'],
        'nama_kabkota'       => $r['nama_kabkota'] ?: 'PMI Provinsi Jawa Tengah',
        'nama_unit'          => $r['nama_unit'] ?: '-',
        'unsur_label'        => unsur_label($r['unsur_sdm']),
        'masa_bakti_selesai' => $r['masa_bakti_selesai'] ?? null,
        'masa_bakti_status'  => $mbStatus,
        'status_keanggotaan' => $r['status_keanggotaan'],
        'status_badge_class' => status_badge_class($r['status_keanggotaan']),
        'alasan_status'      => $alasanMap[(int) $r['id']] ?? null,
        'detail_url'         => route_url($detailRoute, ['id' => (int) $r['id']]),
        'edit_url'           => $canEdit ? route_url($editRoute, ['id' => (int) $r['id']]) : null,
    ];
}

$firstId = $formatted ? $formatted[0]['id'] : null;
$lastId  = $formatted ? $formatted[count($formatted) - 1]['id'] : null;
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
        'first_id'       => $firstId,
        'last_id'        => $lastId,
        'query_ms'       => $queryMs,
    ],
], JSON_UNESCAPED_UNICODE);
exit;
