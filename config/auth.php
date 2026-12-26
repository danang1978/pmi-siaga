<?php
declare(strict_types=1);

if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user']['id']);
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function current_role(): ?string
{
    return $_SESSION['user']['role'] ?? null;
}

function current_kabkota_id(): ?int
{
    $id = $_SESSION['user']['kabkota_id'] ?? null;
    return $id !== null ? (int) $id : null;
}

function dashboard_route_for_role(string $role): string
{
    return match ($role) {
        'superadmin'             => 'superadmin/dashboard',
        'admin_prov', 'pimpinan' => 'admin_prov/dashboard',
        'admin_kabkota'          => 'admin_kabkota/dashboard',
        'kepala_markas'          => 'kepala_markas/dashboard',
        default                  => 'personil/dashboard',
    };
}

function load_role_permissions(string $roleKey): array
{
    static $cache = [];
    if (isset($cache[$roleKey])) {
        return $cache[$roleKey];
    }
    try {
        $stmt = db()->prepare("
            SELECT p.perm_key
            FROM rbac_role_permissions rp
            INNER JOIN rbac_permissions p ON p.id = rp.permission_id
            WHERE rp.role_key = :role
        ");
        $stmt->execute([':role' => $roleKey]);
        $cache[$roleKey] = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        $cache[$roleKey] = [];
    }
    return $cache[$roleKey];
}

function user_has_permission(string $permKey): bool
{
    $role = current_role();
    if ($role === null) {
        return false;
    }
    if ($role === 'superadmin') {
        return true;
    }
    return in_array($permKey, load_role_permissions($role), true);
}

function require_permission(string $permKey): void
{
    require_login();
    if (!user_has_permission($permKey)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>403 Akses Ditolak</title><script src="https://cdn.tailwindcss.com"></script></head><body class="bg-[#F4F6F9] min-h-screen flex items-center justify-center p-6"><div class="max-w-md w-full bg-white rounded-2xl shadow-sm p-8 text-center border border-slate-200"><h1 class="text-xl font-bold text-[#011E41] mb-2">403 - Izin Ditolak</h1><p class="text-sm text-slate-600 mb-6">Role Anda tidak memiliki izin <code>' . e($permKey) . '</code>.</p><a href="' . e(route_url(dashboard_route_for_role(current_role() ?? 'personil'))) . '" class="inline-block px-5 py-2.5 rounded-xl bg-[#EE2436] text-white text-sm font-semibold">Kembali</a></div></body></html>';
        exit;
    }
}

function refresh_session_user(PDO $pdo): void
{
    if (empty($_SESSION['user']['id'])) {
        return;
    }

    $stmt = $pdo->prepare("
        SELECT u.id, u.nik, u.nomor_mis, u.nia, u.email, u.no_wa,
               u.must_change_password, u.role, u.kabkota_id, u.unit_id,
               u.unsur_sdm, u.status_keanggotaan, u.foto_profil,
               p.nama_lengkap, w.nama_kabkota, un.nama_unit
        FROM users u
        LEFT JOIN profil_detail p ON p.user_id = u.id
        LEFT JOIN wilayah_kabkota w ON w.id = u.kabkota_id
        LEFT JOIN units un ON un.id = u.unit_id
        WHERE u.id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => (int) $_SESSION['user']['id']]);
    $row = $stmt->fetch();

    if (!$row) {
        $_SESSION = [];
        return;
    }

    $_SESSION['user'] = [
        'id'                   => (int) $row['id'],
        'nik'                  => $row['nik'],
        'nomor_mis'            => $row['nomor_mis'],
        'nia'                  => $row['nia'],
        'email'                => $row['email'],
        'no_wa'                => $row['no_wa'],
        'must_change_password' => (int) $row['must_change_password'],
        'role'                 => $row['role'],
        'kabkota_id'           => $row['kabkota_id'] !== null ? (int) $row['kabkota_id'] : null,
        'unit_id'              => $row['unit_id'] !== null ? (int) $row['unit_id'] : null,
        'unsur_sdm'            => $row['unsur_sdm'],
        'status_keanggotaan'   => $row['status_keanggotaan'],
        'foto_profil'          => $row['foto_profil'],
        'nama_lengkap'         => $row['nama_lengkap'] ?? $row['nik'],
        'nama_kabkota'         => $row['nama_kabkota'] ?? 'Provinsi Jawa Tengah',
        'nama_unit'            => $row['nama_unit'] ?? '-',
    ];
}

function require_login(bool $allowForcePasswordPage = false): void
{
    if (!is_logged_in()) {
        flash_set('warning', 'Silakan login terlebih dahulu.');
        redirect(route_url('auth/login'));
    }

    refresh_session_user(db());
    if (!is_logged_in()) {
        redirect(route_url('auth/login'));
    }

    $user = current_user();
    if ($user && (int) $user['must_change_password'] === 1 && !$allowForcePasswordPage) {
        flash_set('warning', 'Demi keamanan, Anda wajib mengganti password default pada login pertama.');
        redirect(route_url('auth/ganti_password'));
    }
}

function require_role(array $roles): void
{
    require_login();
    $role = current_role();
    if ($role === null || !in_array($role, $roles, true)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>403 Akses Ditolak</title><script src="https://cdn.tailwindcss.com"></script></head><body class="bg-slate-50 min-h-screen flex items-center justify-center p-6"><div class="max-w-md w-full bg-white rounded-2xl shadow-lg p-8 text-center border border-slate-200"><div class="w-14 h-14 mx-auto mb-4 rounded-full bg-red-100 text-red-600 flex items-center justify-center font-bold text-2xl">!</div><h1 class="text-xl font-bold text-slate-900 mb-2">403 - Akses Ditolak</h1><p class="text-sm text-slate-600 mb-6">Anda tidak memiliki hak akses untuk membuka halaman ini.</p><a href="' . e(route_url(dashboard_route_for_role($role ?? 'personil'))) . '" class="inline-block px-5 py-2.5 rounded-xl bg-red-600 text-white text-sm font-semibold hover:bg-red-700">Kembali ke Beranda</a></div></body></html>';
        exit;
    }
}
