<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

$route = trim((string) ($_GET['r'] ?? ''));

// Endpoint SVG CAPTCHA publik (tanpa login)
if ($route === 'captcha/image') {
    require_once BASE_PATH . '/helpers/captcha.php';
    $code = generate_captcha_code('login', 5);
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo render_captcha_svg($code);
    exit;
}

// Endpoint JSON publik/internal untuk dropdown Unit berdasarkan Kab/Kota & Unsur
if ($route === 'api/units') {
    header('Content-Type: application/json; charset=utf-8');
    $kabkotaId = (int) ($_GET['kabkota_id'] ?? 0);
    $unsur     = trim((string) ($_GET['unsur'] ?? ''));

    if ($kabkotaId <= 0) {
        echo json_encode([]);
        exit;
    }

    try {
        if ($unsur !== '') {
            $stmt = db()->prepare("SELECT * FROM units WHERE kabkota_id = :kab AND jenis_unsur = :unsur ORDER BY nama_unit ASC");
            $stmt->execute([':kab' => $kabkotaId, ':unsur' => $unsur]);
        } else {
            $stmt = db()->prepare("SELECT * FROM units WHERE kabkota_id = :kab ORDER BY nama_unit ASC");
            $stmt->execute([':kab' => $kabkotaId]);
        }
        $rows = array_map(static fn (array $r): array => [
            'id'               => (int) $r['id'],
            'nomor_induk_unit' => $r['nomor_induk_unit'] ?? null,
            'nama_unit'        => (string) $r['nama_unit'],
            'jenis_unsur'      => (string) $r['jenis_unsur'],
        ], $stmt->fetchAll());
        echo json_encode($rows, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode([]);
    }
    exit;
}

// Default redirect
if ($route === '') {
    if (is_logged_in()) {
        $role = current_role() ?? 'personil';
        redirect(route_url(dashboard_route_for_role($role)));
    }
    $route = 'auth/login';
}

$routes = [
    // Auth
    'auth/login'          => BASE_PATH . '/modules/auth/login.php',
    'auth/logout'         => BASE_PATH . '/modules/auth/logout.php',
    'auth/ganti_password' => BASE_PATH . '/modules/auth/ganti_password.php',
    'auth/proses_daftar'  => BASE_PATH . '/modules/auth/proses_daftar.php',

    // API Server-Side DataTables
    'api/sdm_table'       => BASE_PATH . '/modules/api/sdm_table.php',
    'api/sdm_export'      => BASE_PATH . '/modules/api/sdm_export.php',
    'api/personil_search' => BASE_PATH . '/modules/api/personil_search.php',
    'api/penugasan_table' => BASE_PATH . '/modules/api/penugasan_table.php',
    'api/cetak_kartu'     => BASE_PATH . '/modules/api/cetak_kartu.php',
    'notifikasi/buka'     => BASE_PATH . '/modules/api/notifikasi_buka.php',

    // Superadmin & RBAC
    'superadmin/dashboard'  => BASE_PATH . '/modules/superadmin/dashboard.php',
    'superadmin/rbac'       => BASE_PATH . '/modules/superadmin/rbac.php',
    'superadmin/users'      => BASE_PATH . '/modules/superadmin/users.php',
    'superadmin/settings'   => BASE_PATH . '/modules/superadmin/settings.php',
    'superadmin/audit_logs' => BASE_PATH . '/modules/superadmin/audit_logs.php',
    'superadmin/feedback'   => BASE_PATH . '/modules/superadmin/feedback.php',

    // Feedback / Lapor Kendala ke Developer (Semua Role)
    'feedback/index'        => BASE_PATH . '/modules/feedback/index.php',

    // Admin Provinsi & Pimpinan
    'admin_prov/dashboard'     => BASE_PATH . '/modules/admin_prov/dashboard.php',
    'admin_prov/wilayah'       => BASE_PATH . '/modules/admin_prov/wilayah.php',
    'admin_prov/admin_kabkota' => BASE_PATH . '/modules/admin_prov/admin_kabkota.php',
    'admin_prov/sdm'           => BASE_PATH . '/modules/admin_prov/sdm.php',
    'admin_prov/sdm_form'      => BASE_PATH . '/modules/admin_prov/sdm_form.php',
    'admin_prov/sdm_detail'    => BASE_PATH . '/modules/admin_prov/sdm_detail.php',
    'admin_prov/penugasan'     => BASE_PATH . '/modules/admin_prov/penugasan.php',
    'admin_prov/penugasan_form'=> BASE_PATH . '/modules/admin_prov/penugasan_form.php',
    'admin_prov/penugasan_pdf' => BASE_PATH . '/modules/admin_prov/penugasan_pdf.php',
    'admin_prov/st_settings'   => BASE_PATH . '/modules/admin_prov/st_settings.php',
    'admin_prov/berita'        => BASE_PATH . '/modules/admin_prov/berita.php',
    'admin_prov/pengumuman'    => BASE_PATH . '/modules/admin_prov/pengumuman.php',
    'admin_prov/agenda'        => BASE_PATH . '/modules/admin_prov/agenda.php',
    'admin_prov/literasi'      => BASE_PATH . '/modules/admin_prov/literasi.php',

    // Kepala Markas (Approval Surat Tugas)
    'kepala_markas/dashboard'     => BASE_PATH . '/modules/kepala_markas/dashboard.php',
    'kepala_markas/penugasan_pdf' => BASE_PATH . '/modules/kepala_markas/penugasan_pdf.php',

    // Admin Kab/Kota
    'admin_kabkota/dashboard'          => BASE_PATH . '/modules/admin_kabkota/dashboard.php',
    'admin_kabkota/units'              => BASE_PATH . '/modules/admin_kabkota/units.php',
    'admin_kabkota/verifikasi'         => BASE_PATH . '/modules/admin_kabkota/verifikasi.php',
    'admin_kabkota/sdm'                => BASE_PATH . '/modules/admin_kabkota/sdm.php',
    'admin_kabkota/sdm_form'           => BASE_PATH . '/modules/admin_kabkota/sdm_form.php',
    'admin_kabkota/sdm_detail'         => BASE_PATH . '/modules/admin_kabkota/sdm_detail.php',
    'admin_kabkota/sdm_template'       => BASE_PATH . '/modules/admin_kabkota/sdm_template.php',
    'admin_kabkota/sdm_import'         => BASE_PATH . '/modules/admin_kabkota/sdm_import.php',
    'admin_kabkota/status_keanggotaan' => BASE_PATH . '/modules/admin_kabkota/status_keanggotaan.php',
    'admin_kabkota/mutasi'             => BASE_PATH . '/modules/admin_kabkota/mutasi.php',
    'admin_kabkota/penugasan'          => BASE_PATH . '/modules/admin_kabkota/penugasan.php',
    'admin_kabkota/penugasan_form'     => BASE_PATH . '/modules/admin_kabkota/penugasan_form.php',
    'admin_kabkota/penugasan_pdf'      => BASE_PATH . '/modules/admin_kabkota/penugasan_pdf.php',
    'admin_kabkota/st_settings'        => BASE_PATH . '/modules/admin_kabkota/st_settings.php',
    'admin_kabkota/berita'             => BASE_PATH . '/modules/admin_kabkota/berita.php',
    'admin_kabkota/pengumuman'         => BASE_PATH . '/modules/admin_kabkota/pengumuman.php',
    'admin_kabkota/agenda'             => BASE_PATH . '/modules/admin_kabkota/agenda.php',
    'admin_kabkota/literasi'           => BASE_PATH . '/modules/admin_kabkota/literasi.php',
    'admin_kabkota/laporan'            => BASE_PATH . '/modules/admin_kabkota/laporan.php',

    // Personil Mobile
    'personil/dashboard'     => BASE_PATH . '/modules/personil/dashboard.php',
    'personil/agenda'        => BASE_PATH . '/modules/personil/agenda.php',
    'personil/pengumuman'    => BASE_PATH . '/modules/personil/pengumuman.php',
    'personil/kta'           => BASE_PATH . '/modules/personil/kta.php',
    'personil/penugasan'     => BASE_PATH . '/modules/personil/penugasan.php',
    'personil/penugasan_pdf' => BASE_PATH . '/modules/personil/penugasan_pdf.php',
    'personil/presensi'      => BASE_PATH . '/modules/personil/presensi.php',
    'personil/berita'        => BASE_PATH . '/modules/personil/berita.php',
    'personil/literasi'      => BASE_PATH . '/modules/personil/literasi.php',
    'literasi/baca'          => BASE_PATH . '/modules/personil/literasi_baca.php',
    'literasi/download'      => BASE_PATH . '/modules/personil/literasi_download.php',
    'personil/laporan'       => BASE_PATH . '/modules/personil/laporan.php',
    'personil/mutasi'        => BASE_PATH . '/modules/personil/mutasi.php',
    'personil/profil'        => BASE_PATH . '/modules/personil/profil.php',
];

if (!array_key_exists($route, $routes) || !file_exists($routes[$route])) {
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>404 Tidak Ditemukan</title><script src="https://cdn.tailwindcss.com"></script></head><body class="bg-slate-50 min-h-screen flex items-center justify-center p-6"><div class="max-w-md w-full bg-white rounded-2xl shadow p-8 text-center"><h1 class="text-2xl font-bold text-slate-900 mb-2">404</h1><p class="text-sm text-slate-600 mb-6">Halaman tidak ditemukan.</p><a href="' . e(url('index.php')) . '" class="px-5 py-2.5 rounded-xl bg-red-600 text-white text-sm font-semibold">Kembali</a></div></body></html>';
    exit;
}

require $routes[$route];
