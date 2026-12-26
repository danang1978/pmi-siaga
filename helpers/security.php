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
        'DITOLAK', 'DIBEKUKAN', 'LUAR_RADIUS'                             => 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20 border-transparent',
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
