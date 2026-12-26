<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function null_if_empty(?string $value): ?string
{
    if ($value === null) {
        return null;
    }
    $trimmed = trim($value);
    return $trimmed === '' ? null : $trimmed;
}

function normalize_wa(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    if (str_starts_with($digits, '8')) {
        return '62' . $digits;
    }
    return $digits;
}

function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function flash_get(): array
{
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($items) ? $items : [];
}

function old_input(string $key, string $default = ''): string
{
    return (string) ($_POST[$key] ?? $default);
}

function haversine_meters(float $lat1, float $lon1, float $lat2, float $lon2): int
{
    $earthRadius = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return (int) round($earthRadius * $c);
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'AKTIF', 'TERBIT', 'DISETUJUI', 'DITERIMA_TUJUAN', 'DALAM_RADIUS' => 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 border-transparent',
        'MENUNGGU_VERIFIKASI', 'MENUNGGU_APPROVAL', 'PENGAJUAN'           => 'bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 border-transparent',
        'REVISI', 'CUTI', 'PROSES_MUTASI', 'DILEPAS_ASAL'                 => 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20 border-transparent',
        'DITOLAK', 'DIBEKUKAN', 'LUAR_RADIUS', 'DIBATALKAN'                 => 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20 border-transparent',
        'SELESAI'                                                         => 'bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-600/20 border-transparent',
        default                                                           => 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-500/20 border-transparent',
    };
}

function unsur_label(?string $unsur): string
{
    return match ($unsur) {
        'PMR_MULA'   => 'PMR Mula',
        'PMR_MADYA'  => 'PMR Madya',
        'PMR_WIRA'   => 'PMR Wira',
        'KSR_PT'     => 'KSR Perguruan Tinggi',
        'KSR_MARKAS' => 'KSR Markas',
        'TSR'        => 'Tenaga Sukarela (TSR)',
        'PEGAWAI'    => 'Pegawai PMI',
        'PENGURUS'   => 'Pengurus PMI',
        default      => $unsur ?: '-',
    };
}

function format_tanggal_id(?string $date): string
{
    if (!$date) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    return (int) date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function audit_log(string $action, ?string $targetType = null, ?string $targetId = null, ?string $details = null): void
{
    try {
        $user = function_exists('current_user') ? current_user() : null;
        $stmt = db()->prepare("
            INSERT INTO audit_logs (user_id, role_key, action, target_type, target_id, details, ip_address)
            VALUES (:uid, :role, :act, :ttype, :tid, :det, :ip)
        ");
        $stmt->execute([
            ':uid'   => $user ? (int) $user['id'] : null,
            ':role'  => $user['role'] ?? null,
            ':act'   => $action,
            ':ttype' => $targetType,
            ':tid'   => $targetId,
            ':det'   => $details,
            ':ip'    => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // Abaikan jika tabel audit_logs belum dimigrasi
    }
}

function get_system_setting(string $key, ?string $default = null): ?string
{
    try {
        $stmt = db()->prepare("SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1");
        $stmt->execute([':k' => $key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (string) $val : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function keahlian_options(): array
{
    return [
        'Pertolongan Pertama (PP)',
        'Evakuasi & Water Rescue',
        'Medis / Kesehatan / Perawat',
        'Logistik & Distribusi',
        'Dapur Umum (DU)',
        'WASH (Air & Sanitasi)',
        'Shelter / Hunian Darurat',
        'Dukungan Psikososial (PSS)',
        'Assessment / Kaji Cepat',
        'Komunikasi Radio & IT',
        'Pengemudi Ambulans / Operasional',
        'Administrasi & Manajemen Posko',
    ];
}

function parse_keahlian_input(array $checked, string $lainnya = ''): ?string
{
    $items = [];
    foreach ($checked as $c) {
        $c = trim((string) $c);
        if ($c !== '') {
            $items[] = $c;
        }
    }
    if (trim($lainnya) !== '') {
        foreach (explode(',', $lainnya) as $part) {
            $p = trim($part);
            if ($p !== '') {
                $items[] = $p;
            }
        }
    }
    $items = array_values(array_unique($items));
    return $items ? implode(', ', $items) : null;
}

function split_keahlian(?string $stored): array
{
    $options = keahlian_options();
    $checked = [];
    $other   = [];
    if ($stored !== null && trim($stored) !== '') {
        foreach (explode(',', $stored) as $part) {
            $p = trim($part);
            if ($p === '') {
                continue;
            }
            if (in_array($p, $options, true)) {
                $checked[] = $p;
            } else {
                $other[] = $p;
            }
        }
    }
    return ['checked' => $checked, 'lainnya' => implode(', ', $other)];
}

function unit_tingkatan_code(string $unsur): string
{
    return match ($unsur) {
        'PMR_MULA'   => '01',
        'PMR_MADYA'  => '02',
        'PMR_WIRA'   => '03',
        'KSR_MARKAS' => '04',
        'KSR_PT'     => '05',
        'TSR'        => '06',
        'PEGAWAI'    => '07',
        'PENGURUS'   => '08',
        default      => '99',
    };
}

function generate_nomor_induk_unit(PDO $pdo, int $kabkotaId, string $unsur, int $excludeUnitId = 0): string
{
    $stW = $pdo->prepare("SELECT kode_wilayah FROM wilayah_kabkota WHERE id = :kab LIMIT 1");
    $stW->execute([':kab' => $kabkotaId]);
    $kodeWilayah = (string) ($stW->fetchColumn() ?: '');

    $digits = preg_replace('/\D+/', '', $kodeWilayah);
    $prov   = strlen($digits) >= 2 ? substr($digits, 0, 2) : '33';
    $kab    = strlen($digits) >= 4 ? substr($digits, 2, 2) : str_pad((string) $kabkotaId, 2, '0', STR_PAD_LEFT);
    $prefix = "{$prov}.{$kab}." . unit_tingkatan_code($unsur) . '.';

    $sql = "SELECT nomor_induk_unit FROM units WHERE kabkota_id = :kab AND jenis_unsur = :unsur";
    $params = [':kab' => $kabkotaId, ':unsur' => $unsur];
    if ($excludeUnitId > 0) {
        $sql .= " AND id <> :ex";
        $params[':ex'] = $excludeUnitId;
    }

    $stU = $pdo->prepare($sql);
    $stU->execute($params);

    $maxSeq = 0;
    foreach ($stU->fetchAll(PDO::FETCH_COLUMN) as $existing) {
        $existing = (string) $existing;
        if (str_starts_with($existing, $prefix)) {
            $tail = substr($existing, strlen($prefix));
            if (ctype_digit($tail)) {
                $maxSeq = max($maxSeq, (int) $tail);
            }
        }
    }

    return $prefix . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
}

function get_pmi_logo_url(): string
{
    $custom = trim((string) (get_system_setting('pmi_logo_path', '') ?? ''));
    if ($custom !== '' && is_file(BASE_PATH . '/public/' . ltrim($custom, '/'))) {
        return url($custom);
    }
    return url('assets/img/logo-pmi.svg?v=2');
}

function generate_nia(
    PDO $pdo,
    ?int $kabkotaId,
    ?string $tglLahir = null,
    ?string $kodeWilayahDesa = null,
    int $excludeUserId = 0
): string {
    // 1. Kode Wilayah 10 digit: PP (2) + KK (2) + KEC (3) + DESA (3)
    $rawDigits = preg_replace('/\D+/', '', (string) ($kodeWilayahDesa ?? ''));
    if (strlen($rawDigits) >= 10) {
        $wilayah10 = substr($rawDigits, 0, 10);
    } elseif (strlen($rawDigits) >= 4) {
        $wilayah10 = str_pad(substr($rawDigits, 0, 10), 10, '0', STR_PAD_RIGHT);
    } else {
        $kodeKab = '3300';
        if ($kabkotaId !== null && $kabkotaId > 0) {
            $stW = $pdo->prepare("SELECT kode_wilayah FROM wilayah_kabkota WHERE id = :kab LIMIT 1");
            $stW->execute([':kab' => $kabkotaId]);
            $kw = preg_replace('/\D+/', '', (string) ($stW->fetchColumn() ?: ''));
            if ($kw !== '') {
                $kodeKab = str_pad(substr($kw, 0, 4), 4, '0', STR_PAD_RIGHT);
            }
        }
        $wilayah10 = str_pad($kodeKab, 10, '0', STR_PAD_RIGHT);
    }

    // 2. Tanggal Lahir 8 digit: DDMMYYYY
    $dob8 = '00000000';
    if ($tglLahir !== null && trim($tglLahir) !== '') {
        $ts = strtotime($tglLahir);
        if ($ts !== false) {
            $dob8 = date('dmY', $ts);
        }
    }

    // 3. Nomor Urut 4 digit per Kab/Kota
    $sql = "SELECT nia FROM users WHERE " . ($kabkotaId !== null && $kabkotaId > 0 ? "kabkota_id = :kab" : "kabkota_id IS NULL");
    $params = ($kabkotaId !== null && $kabkotaId > 0) ? [':kab' => $kabkotaId] : [];
    if ($excludeUserId > 0) {
        $sql .= " AND id <> :ex";
        $params[':ex'] = $excludeUserId;
    }

    $stU = $pdo->prepare($sql);
    $stU->execute($params);
    $existingList = $stU->fetchAll(PDO::FETCH_COLUMN);

    $maxSeq = count($existingList);
    foreach ($existingList as $exNia) {
        $exDigits = preg_replace('/\D+/', '', (string) $exNia);
        if (strlen($exDigits) >= 22) {
            $tail = (int) substr($exDigits, -4);
            $maxSeq = max($maxSeq, $tail);
        }
    }

    $seq = $maxSeq + 1;
    $chk = $pdo->prepare("SELECT 1 FROM users WHERE nia = :nia LIMIT 1");
    do {
        $candidate = $wilayah10 . $dob8 . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        $chk->execute([':nia' => $candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
        $seq++;
    } while ($seq < 99999);

    return $wilayah10 . $dob8 . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
}

function pmi_stempel_svg_data_uri(string $wilayahNama, string $bottomLabel = 'PENGURUS'): string
{
    $topText = trim((string) preg_replace('/^pmi\s+/i', '', trim($wilayahNama)));
    $topText = mb_strtoupper($topText !== '' ? $topText : 'PROVINSI JAWA TENGAH', 'UTF-8');

    $botText = trim($bottomLabel);
    $botText = mb_strtoupper($botText !== '' ? $botText : 'PENGURUS', 'UTF-8');

    $topChars = preg_split('//u', $topText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $topLen = count($topChars);
    $topFontSize = $topLen <= 18 ? 20 : ($topLen <= 24 ? 18 : 16);
    $topStep = $topLen > 1 ? min(11.5, 200.0 / ($topLen - 1)) : 0.0;
    $topStart = -($topStep * ($topLen - 1)) / 2.0;

    $topSvg = '';
    foreach ($topChars as $i => $ch) {
        $angle = round($topStart + $i * $topStep, 2);
        $esc = htmlspecialchars($ch, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $topSvg .= '<text x="120" y="38" text-anchor="middle" font-family="DejaVu Sans, Arial, Helvetica, sans-serif" font-size="' . $topFontSize . '" font-weight="bold" fill="#DC0A17" transform="rotate(' . $angle . ' 120 120)">' . $esc . '</text>';
    }

    $botChars = preg_split('//u', $botText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $botLen = count($botChars);
    $botStep = $botLen > 1 ? min(12.5, 110.0 / ($botLen - 1)) : 0.0;
    $botStart = +($botStep * ($botLen - 1)) / 2.0;

    $botSvg = '';
    foreach ($botChars as $i => $ch) {
        $angle = round($botStart - $i * $botStep, 2);
        $esc = htmlspecialchars($ch, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $botSvg .= '<text x="120" y="214" text-anchor="middle" font-family="DejaVu Sans, Arial, Helvetica, sans-serif" font-size="19" font-weight="bold" fill="#DC0A17" transform="rotate(' . $angle . ' 120 120)">' . $esc . '</text>';
    }

    $petals = '';
    foreach ([-90, -18, 54, 126, 198] as $deg) {
        $rad = deg2rad($deg);
        $px = round(120 + 23 * cos($rad), 2);
        $py = round(120 + 23 * sin($rad), 2);
        $petals .= '<circle cx="' . $px . '" cy="' . $py . '" r="17.5" fill="#FFFFFF" stroke="#DC0A17" stroke-width="2.5"/>';
    }

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 240" width="240" height="240">'
        . '<circle cx="120" cy="120" r="113" fill="none" stroke="#DC0A17" stroke-width="5.5"/>'
        . '<circle cx="120" cy="120" r="105" fill="none" stroke="#DC0A17" stroke-width="2"/>'
        . '<circle cx="120" cy="120" r="68" fill="none" stroke="#DC0A17" stroke-width="3"/>'
        . $petals
        . '<circle cx="120" cy="120" r="26" fill="#FFFFFF"/>'
        . '<rect x="110.5" y="93" width="19" height="54" fill="#DC0A17"/>'
        . '<rect x="93" y="110.5" width="54" height="19" fill="#DC0A17"/>'
        . $topSvg
        . $botSvg
        . '</svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

function check_unique_jabatan_wilayah(
    PDO $pdo,
    ?int $kabkotaId,
    string $unsur,
    ?string $jabatanStruktural,
    int $excludeUserId = 0,
    ?string $masaBaktiSelesai = null
): ?string {
    $jab = trim((string) $jabatanStruktural);
    if ($jab === '') {
        return null;
    }

    $singleSeatMap = [
        'PENGURUS' => [
            'ketua'      => 'Ketua',
            'sekretaris' => 'Sekretaris',
            'bendahara'  => 'Bendahara',
        ],
        'PEGAWAI' => [
            'kepala markas' => 'Kepala Markas',
        ],
    ];

    $jabLower = mb_strtolower($jab, 'UTF-8');
    if (!isset($singleSeatMap[$unsur][$jabLower])) {
        return null;
    }

    if ($unsur === 'PENGURUS' && $masaBaktiSelesai !== null && $masaBaktiSelesai !== '' && $masaBaktiSelesai < date('Y-m-d')) {
        return null;
    }

    $jabLabel = $singleSeatMap[$unsur][$jabLower];
    $wilCond  = ($kabkotaId === null || $kabkotaId <= 0) ? 'u.kabkota_id IS NULL' : 'u.kabkota_id = :kab';
    $mbCond   = ($unsur === 'PENGURUS') ? ' AND (p.masa_bakti_selesai IS NULL OR p.masa_bakti_selesai >= CURDATE())' : '';
    $exCond   = ($excludeUserId > 0) ? ' AND u.id <> :ex' : '';

    $sql = "
        SELECT u.id, p.nama_lengkap
        FROM users u
        INNER JOIN profil_detail p ON p.user_id = u.id
        WHERE u.status_keanggotaan = 'AKTIF'
          AND u.unsur_sdm = :unsur
          AND LOWER(TRIM(p.jabatan_struktural)) = :jab
          AND {$wilCond}{$mbCond}{$exCond}
        LIMIT 1
    ";
    $params = [
        ':unsur' => $unsur,
        ':jab'   => $jabLower,
    ];
    if ($kabkotaId !== null && $kabkotaId > 0) {
        $params[':kab'] = $kabkotaId;
    }
    if ($excludeUserId > 0) {
        $params[':ex'] = $excludeUserId;
    }

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $found = $st->fetch();
    if ($found) {
        $holder = trim((string) ($found['nama_lengkap'] ?? ''));
        return "Jabatan {$jabLabel} aktif di wilayah tersebut sudah ditempati oleh "
            . ($holder !== '' ? $holder : 'pejabat lain')
            . '. Nonaktifkan atau ubah jabatan pejabat sebelumnya terlebih dahulu.';
    }

    return null;
}
