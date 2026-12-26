<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(403);
    exit('Direct access forbidden');
}
$user = current_user();
$role = current_role();
$currentRoute = (string) ($_GET['r'] ?? '');
$pageTitle = $pageTitle ?? 'Panel Admin';
$flashes = flash_get();
require_once BASE_PATH . '/helpers/notifikasi.php';
$notifs     = get_user_notifications($user);
$notifCount = count($notifs);

if ($role === 'superadmin') {
    $navGroups = [
        'SUPERADMIN & RBAC' => [
            ['route' => 'superadmin/dashboard',  'label' => 'Dashboard Superadmin', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ['route' => 'superadmin/rbac',       'label' => 'Matriks RBAC & Izin',  'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
            ['route' => 'superadmin/users',      'label' => 'Pengguna Global',      'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
            ['route' => 'superadmin/settings',   'label' => 'Pengaturan & WA',      'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z'],
            ['route' => 'superadmin/audit_logs', 'label' => 'Audit Log Sistem',     'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
            ['route' => 'superadmin/feedback',   'label' => 'Masukan & Kendala',    'icon' => 'M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z'],
        ],
        'AKSES PROVINSI' => [
            ['route' => 'admin_prov/dashboard',     'label' => 'Ringkasan Provinsi',  'icon' => 'M16 8v8m-4-5v5m-4-2v2m-2 4h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['route' => 'admin_prov/sdm',           'label' => 'Direktori SDM & MIS', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
            ['route' => 'admin_prov/wilayah',       'label' => '35 PMI Kab/Kota',     'icon' => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z'],
            ['route' => 'admin_prov/admin_kabkota', 'label' => 'Pengelola Daerah',    'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1z'],
            ['route' => 'admin_prov/penugasan',     'label' => 'ST Lintas Daerah',    'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            ['route' => 'admin_prov/berita',        'label' => 'Verifikasi Berita',   'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
            ['route' => 'admin_prov/pengumuman',    'label' => 'Pengumuman Jateng',   'icon' => 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z'],
            ['route' => 'admin_prov/agenda',        'label' => 'Agenda Jateng',       'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['route' => 'admin_prov/literasi',      'label' => 'Literasi & Bacaan',   'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'],
            ['route' => 'admin_prov/st_settings',   'label' => 'Kop & Footer ST',     'icon' => 'M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6z'],
        ],
    ];
} elseif ($role === 'kepala_markas') {
    $navGroups = [
        'APPROVAL SURAT TUGAS' => [
            ['route' => 'kepala_markas/dashboard', 'label' => 'Approval Kepala Markas', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
        ],
    ];
} elseif ($role === 'admin_kabkota') {
    $navGroups = [
        'UTAMA' => [
            ['route' => 'admin_kabkota/dashboard', 'label' => 'Ringkasan Wilayah', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
        ],
        'MANAJEMEN SDM' => [
            ['route' => 'admin_kabkota/verifikasi',         'label' => 'Verifikasi Daftar', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['route' => 'admin_kabkota/sdm',                'label' => 'Direktori SDM & MIS', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
            ['route' => 'admin_kabkota/sdm_import',         'label' => 'Import Excel SDM',  'icon' => 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12'],
            ['route' => 'admin_kabkota/units',              'label' => 'Unit & Markas',     'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
            ['route' => 'admin_kabkota/status_keanggotaan', 'label' => 'Status Anggota',    'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['route' => 'admin_kabkota/mutasi',             'label' => 'Mutasi Dual-Appr',  'icon' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4'],
        ],
        'OPERASIONAL' => [
            ['route' => 'admin_kabkota/penugasan',   'label' => 'Penugasan & ST',     'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            ['route' => 'admin_kabkota/st_settings', 'label' => 'Kop & Footer ST',    'icon' => 'M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6z'],
            ['route' => 'admin_kabkota/laporan',     'label' => 'Verifikasi Laporan', 'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            ['route' => 'admin_kabkota/berita',      'label' => 'Verifikasi Berita',  'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
            ['route' => 'admin_kabkota/pengumuman',  'label' => 'Pengumuman Wilayah', 'icon' => 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z'],
            ['route' => 'admin_kabkota/agenda',      'label' => 'Agenda Wilayah',     'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['route' => 'admin_kabkota/literasi',    'label' => 'Literasi Wilayah',   'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'],
        ],
    ];
} else {
    $navGroups = [
        'UTAMA' => [
            ['route' => 'admin_prov/dashboard', 'label' => 'Ringkasan Provinsi', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
        ],
        'MANAJEMEN SDM' => [
            ['route' => 'admin_prov/sdm',           'label' => 'Direktori SDM & MIS', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
            ['route' => 'admin_prov/wilayah',       'label' => '35 PMI Kab/Kota',     'icon' => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z'],
            ['route' => 'admin_prov/admin_kabkota', 'label' => 'Pengelola Daerah',    'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
        ],
        'OPERASIONAL' => [
            ['route' => 'admin_prov/penugasan',   'label' => 'ST Lintas Daerah', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
            ['route' => 'admin_prov/st_settings', 'label' => 'Kop & Footer ST',  'icon' => 'M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6z'],
            ['route' => 'admin_prov/berita',      'label' => 'Verifikasi Berita', 'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
            ['route' => 'admin_prov/pengumuman',  'label' => 'Pengumuman Jateng', 'icon' => 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z'],
            ['route' => 'admin_prov/agenda',      'label' => 'Agenda Jateng',     'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['route' => 'admin_prov/literasi',    'label' => 'Literasi & Bacaan', 'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'],
        ],
    ];
}
$wilayahLabel = ($role === 'admin_kabkota' || ($role === 'kepala_markas' && !empty($user['kabkota_id'])))
    ? ($user['nama_kabkota'] ?? 'Kab/Kota')
    : 'Provinsi Jawa Tengah';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= e(env_val('APP_NAME', 'SIM-SDM PMI Jateng')) ?></title>
  <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css?v=4')) ?>">
</head>
<body class="bg-[#F4F6F9] text-[#011E41] antialiased" x-data="{ sidebarOpen: false }">
<div class="min-h-screen flex">
  <!-- Mobile Backdrop -->
  <div x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false" class="fixed inset-0 bg-[#011E41]/60 backdrop-blur-[1px] z-30 lg:hidden" style="display:none;"></div>

  <!-- IFRC Navy Sidebar -->
  <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-40 w-64 bg-[#011E41] text-[#9BB0C9] flex flex-col border-r border-white/10 transition-transform duration-200 lg:translate-x-0 lg:static lg:inset-auto">
    <div class="h-16 px-5 flex items-center gap-3 border-b border-white/10 shrink-0">
      <img src="<?= e(url('assets/img/logo-siaga-jateng.jpg')) ?>" alt="SIAGA JATENG" width="32" height="32" class="w-8 h-8 rounded-lg bg-white object-cover shrink-0">
      <div class="min-w-0">
        <div class="text-sm font-bold text-white tracking-tight truncate">SIM-SDM PMI</div>
        <div class="text-[11px] font-medium text-[#9BB0C9] truncate"><?= e($wilayahLabel) ?></div>
      </div>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
      <?php foreach ($navGroups as $groupLabel => $items): ?>
        <div>
          <div class="px-3 mb-1.5 text-[10px] font-bold uppercase tracking-wider text-blue-200/50"><?= e($groupLabel) ?></div>
          <div class="space-y-0.5">
            <?php foreach ($items as $item):
                $active = ($currentRoute === $item['route']);
            ?>
              <a href="<?= e(route_url($item['route'])) ?>"
                 class="relative flex items-center gap-2.5 px-3 py-2 rounded-lg text-[13px] font-medium transition-colors <?= $active ? 'bg-white/10 text-white font-semibold' : 'text-[#9BB0C9] hover:bg-white/10 hover:text-white' ?>">
                <?php if ($active): ?>
                  <span class="absolute left-0 top-1.5 bottom-1.5 w-[3px] rounded-r bg-[#EE2436]"></span>
                <?php endif; ?>
                <svg class="w-4 h-4 shrink-0 <?= $active ? 'text-[#FF5A67]' : 'text-blue-200/50' ?>" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                  <path stroke-linecap="round" stroke-linejoin="round" d="<?= e($item['icon']) ?>"/>
                </svg>
                <span class="truncate"><?= e($item['label']) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </nav>

    <div class="p-3 border-t border-white/10 text-[11px] text-blue-200/60 flex items-center justify-between">
      <span>PMI Jawa Tengah</span>
      <span class="font-mono text-blue-200/80">v1.0</span>
    </div>
  </aside>

  <!-- Main Content -->
  <div class="flex-1 flex flex-col min-w-0">
    <header class="h-16 bg-white border-b border-slate-200/90 px-4 lg:px-8 flex items-center justify-between sticky top-0 z-20">
      <div class="flex items-center gap-3 min-w-0">
        <button type="button" @click="sidebarOpen = true" class="lg:hidden p-2 rounded-lg text-slate-600 hover:bg-slate-100" aria-label="Buka menu">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
          </svg>
        </button>
        <div class="min-w-0">
          <h1 class="text-base lg:text-[17px] font-bold text-[#011E41] tracking-tight truncate"><?= e($pageTitle) ?></h1>
        </div>
      </div>

      <!-- Notifikasi Lonceng & User Profile Dropdown -->
      <div class="flex items-center gap-2.5">
        <div class="relative" x-data="{ notifOpen: false }">
          <button type="button" @click="notifOpen = !notifOpen" @click.away="notifOpen = false"
                  class="relative p-2 rounded-xl border border-slate-200 hover:bg-[#EEF3F8]/60 text-[#011E41] transition"
                  aria-label="Notifikasi">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
              <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
            <?php if ($notifCount > 0): ?>
              <span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-[#EE2436] text-white text-[10px] font-extrabold flex items-center justify-center shadow-xs tabular-nums">
                <?= $notifCount > 99 ? '99+' : $notifCount ?>
              </span>
            <?php endif; ?>
          </button>

          <div x-show="notifOpen" x-transition.origin.top.right style="display:none;"
               class="absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden z-40">
            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between bg-[#F8FAFC]">
              <div class="text-xs font-extrabold text-[#011E41]">
                Notifikasi <span class="text-[#EE2436]">(<?= $notifCount ?>)</span>
              </div>
              <?php if ($notifCount > 0): ?>
                <form method="POST" action="<?= e(route_url('notifikasi/buka')) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="read_all">
                  <input type="hidden" name="back" value="<?= e(route_url($currentRoute ?: dashboard_route_for_role((string) $role))) ?>">
                  <button type="submit" class="text-[11px] font-bold text-[#011E41] hover:text-[#EE2436]">
                    Tandai semua dibaca
                  </button>
                </form>
              <?php endif; ?>
            </div>

            <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
              <?php if (!$notifs): ?>
                <div class="p-6 text-center text-xs text-slate-400">
                  Tidak ada notifikasi baru.
                </div>
              <?php else: ?>
                <?php foreach ($notifs as $n):
                    $dotCls = match ($n['color']) {
                        'red'     => 'bg-[#EE2436]',
                        'amber'   => 'bg-amber-500',
                        'emerald' => 'bg-emerald-500',
                        default   => 'bg-[#011E41]',
                    };
                    $catCls = match ($n['color']) {
                        'red'     => 'text-[#EE2436]',
                        'amber'   => 'text-amber-700',
                        'emerald' => 'text-emerald-700',
                        default   => 'text-[#011E41]',
                    };
                ?>
                  <a href="<?= e(route_url('notifikasi/buka', ['key' => $n['key'], 'to' => $n['url']])) ?>"
                     class="flex items-start gap-3 px-4 py-3 hover:bg-slate-50 transition">
                    <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 <?= $dotCls ?>"></span>
                    <div class="min-w-0 flex-1">
                      <div class="text-[10px] font-extrabold uppercase <?= $catCls ?>"><?= e($n['category']) ?></div>
                      <div class="text-xs font-bold text-[#011E41] leading-snug line-clamp-2"><?= e($n['title']) ?></div>
                      <div class="text-[11px] text-slate-500 truncate mt-0.5"><?= e($n['subtitle']) ?></div>
                    </div>
                  </a>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="relative" x-data="{ open: false }">
        <button type="button" @click="open = !open" @click.away="open = false"
                class="flex items-center gap-2.5 pl-2 pr-2.5 py-1.5 rounded-xl border border-slate-200 hover:bg-[#EEF3F8]/60 transition">
          <div class="w-7 h-7 rounded-lg bg-[#EE2436] text-white font-bold text-xs flex items-center justify-center uppercase">
            <?= e(substr((string) ($user['nama_lengkap'] ?? 'A'), 0, 1)) ?>
          </div>
          <div class="hidden sm:block text-left leading-tight">
            <div class="text-xs font-semibold text-[#011E41] max-w-[140px] truncate"><?= e($user['nama_lengkap'] ?? '') ?></div>
            <div class="text-[10px] text-slate-500 font-mono"><?= e($user['nomor_mis'] ?: strtoupper((string) $role)) ?></div>
          </div>
          <svg class="w-3.5 h-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
          </svg>
        </button>

        <div x-show="open" x-transition.origin.top.right style="display:none;"
             class="absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-lg border border-slate-200 py-1.5 z-30">
          <div class="px-3.5 py-2 border-b border-slate-100">
            <div class="text-xs font-semibold text-slate-900 truncate"><?= e($user['nama_lengkap'] ?? '') ?></div>
            <div class="text-[11px] text-slate-500 truncate"><?= e($wilayahLabel) ?></div>
          </div>
          <a href="<?= e(route_url('feedback/index')) ?>" class="flex items-center gap-2 px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
            <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
              <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/>
            </svg>
            Lapor Kendala / Masukan
          </a>
          <a href="<?= e(route_url('auth/ganti_password')) ?>" class="flex items-center gap-2 px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
            <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
            </svg>
            Ganti Password
          </a>
          <form method="POST" action="<?= e(route_url('auth/logout')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="w-full flex items-center gap-2 px-3.5 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 text-left">
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
              </svg>
              Keluar dari Sistem
            </button>
          </form>
        </div>
        </div>
      </div>
    </header>

    <main class="flex-1 p-4 lg:p-7 max-w-7xl w-full mx-auto">
